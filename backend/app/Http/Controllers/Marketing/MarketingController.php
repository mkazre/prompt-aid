<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Marketing\Click;
use App\Models\Marketing\Enrollment;
use App\Models\Marketing\Message;
use App\Models\Marketing\SignupForm;
use App\Models\Marketing\Suppression;
use App\Models\NewsletterSubscriber;
use App\Services\Crm\Crm;
use App\Services\Marketing\Attribution;
use App\Services\Marketing\FormService;
use App\Services\Marketing\Marketing;
use App\Services\Marketing\MarketingMailer;
use App\Services\Marketing\SequenceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Public marketing endpoints: open pixel, tracked links, unsubscribe, and the /join/{slug} sign-up forms. */
class MarketingController extends Controller
{
    private const PIXEL = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    private function message(string $token): ?Message
    {
        return Marketing::ready() && strlen($token) === 40 ? Message::query()->where('token', $token)->first() : null;
    }

    public function open(string $token)
    {
        if ($m = $this->message($token)) {
            $m->forceFill(['opened_at' => $m->opened_at ?? now(), 'opens' => $m->opens + 1])->saveQuietly();
        }

        return response(base64_decode(self::PIXEL), 200, ['Content-Type' => 'image/gif', 'Cache-Control' => 'no-store, no-cache, must-revalidate', 'Pragma' => 'no-cache']);
    }

    public function click(Request $request, string $token)
    {
        $url = (string) $request->query('u', '');
        $sig = (string) $request->query('s', '');
        // Only links we signed into the email (never an open redirect).
        if (! preg_match('#^https?://#i', $url) || ! hash_equals(MarketingMailer::signature($token, $url), $sig)) {
            return redirect('/');
        }
        if ($m = $this->message($token)) {
            DB::transaction(function () use ($m, $url) {
                Click::query()->create(['message_id' => $m->id, 'url' => mb_substr($url, 0, 1000), 'clicked_at' => now()]);
                $m->forceFill(['clicked_at' => $m->clicked_at ?? now(), 'opened_at' => $m->opened_at ?? now(), 'clicks' => $m->clicks + 1, 'opens' => max(1, $m->opens)])->saveQuietly();
            });
            $campaignId = $m->campaign_id ?? $m->enrollment?->sequence?->campaign_id;
            if ($campaignId) {
                Attribution::remember($campaignId);
            }
        }

        return redirect()->away($url);
    }

    public function unsubscribeForm(string $token)
    {
        $m = $this->message($token);

        return view('marketing.unsubscribe', ['m' => $m, 'done' => $m && Suppression::has($m->email)]);
    }

    /** Also the one-click POST mail apps send (List-Unsubscribe-Post), so no CSRF token is needed here. */
    public function unsubscribe(Request $request, string $token)
    {
        $m = $this->message($token);
        if ($m) {
            DB::transaction(function () use ($m) {
                Suppression::add($m->email, 'unsubscribed', $m->campaign ? 'Campaign: '.$m->campaign->name : ($m->enrollment ? 'Sequence: '.$m->enrollment->sequence?->name : 'Email'));
                $m->forceFill(['unsubscribed_at' => $m->unsubscribed_at ?? now()])->saveQuietly();
                NewsletterSubscriber::query()->where('email', $m->email)->whereNull('unsubscribed_at')->update(['unsubscribed_at' => now()]);
                if ($m->lead_id) {
                    $seq = app(SequenceService::class);
                    Enrollment::query()->where('lead_id', $m->lead_id)->where('status', 'active')->get()->each(fn (Enrollment $e) => $seq->stop($e, 'Unsubscribed'));
                }
            });
        }
        if ($request->expectsJson() || $request->has('List-Unsubscribe')) {
            return response()->noContent();
        }

        return view('marketing.unsubscribe', ['m' => $m, 'done' => true]);
    }

    private function form(string $slug): SignupForm
    {
        abort_unless(Marketing::ready(), 404);
        $f = SignupForm::query()->where('slug', $slug)->first();
        abort_unless($f && $f->is_active, 404);

        return $f;
    }

    public function showForm(string $slug)
    {
        $f = $this->form($slug);
        if (! session()->has('mkt_form_seen_'.$f->id)) {
            SignupForm::query()->whereKey($f->id)->increment('views');
            session()->put('mkt_form_seen_'.$f->id, 1);
        }
        if ($f->campaign_id) {
            Attribution::remember($f->campaign_id);
        }

        return view('marketing.form', ['f' => $f, 'segments' => Crm::SEGMENTS, 'provinces' => Crm::PROVINCES]);
    }

    public function submitForm(Request $request, string $slug, FormService $svc)
    {
        $f = $this->form($slug);
        if (filled($request->input('website'))) { // honeypot
            return redirect()->route('mkt.form.thanks', $f->slug);
        }
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'company' => ['required', 'string', 'max:160'], 'email' => ['required', 'email:rfc', 'max:190'],
            'title' => ['nullable', 'string', 'max:80'], 'phone' => ['nullable', 'string', 'max:30'],
            'segment' => ['nullable', 'in:'.implode(',', array_keys(Crm::SEGMENTS))], 'city' => ['nullable', 'string', 'max:80'],
            'province' => ['nullable', 'in:'.implode(',', array_keys(Crm::PROVINCES))], 'message' => ['nullable', 'string', 'max:3000'],
            'consent' => ['accepted'],
        ], ['consent.accepted' => 'Please tick the box so we may contact you.']);
        $svc->submit($f, $d);

        return redirect()->route('mkt.form.thanks', $f->slug);
    }

    public function thanks(string $slug)
    {
        return view('marketing.form', ['f' => $this->form($slug), 'thanks' => true, 'segments' => [], 'provinces' => []]);
    }
}

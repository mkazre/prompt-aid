<?php

namespace App\Http\Controllers;

use App\Models\Accounting\AccountingSetting;
use App\Models\Hr\Vacancy;
use App\Providers\AccountingServiceProvider;
use App\Services\Hr\RecruitmentService;
use Illuminate\Http\Request;

/** Public careers page: open, public vacancies and the online application form. */
class CareersController extends Controller
{
    private function settings(): AccountingSetting
    {
        abort_unless(AccountingServiceProvider::ready(), 404);
        $s = AccountingSetting::current();
        abort_unless($s->careers_enabled ?? true, 404);

        return $s;
    }

    public function index(Request $request)
    {
        $s = $this->settings();
        $vacancies = Vacancy::query()->advertised()->with('department')
            ->orderByRaw('closing_date IS NULL')->orderBy('closing_date')->orderByDesc('published_at')->get();

        return view('pages.careers', ['vacancies' => $vacancies, 'intro' => $s->careers_intro]);
    }

    public function show(string $slug)
    {
        $this->settings();
        $v = Vacancy::query()->with('department')->where('slug', $slug)->where('is_public', true)->whereIn('status', ['open', 'on_hold', 'closed', 'filled'])->firstOrFail();

        return view('pages.career-single', ['v' => $v, 'open' => $v->isAcceptingApplications()]);
    }

    public function apply(Request $request, string $slug, RecruitmentService $svc)
    {
        $this->settings();
        $v = Vacancy::query()->where('slug', $slug)->firstOrFail();
        // Honeypot: bots fill every field; people never see this one.
        if (filled($request->input('website'))) {
            return redirect()->route('careers.show', $v->slug)->with('applied', true);
        }
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['required', 'string', 'max:30'],
            'location' => ['nullable', 'string', 'max:120'],
            'current_employer' => ['nullable', 'string', 'max:120'],
            'current_title' => ['nullable', 'string', 'max:120'],
            'notice_period' => ['nullable', 'string', 'max:60'],
            'expected_salary' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'cover_letter' => ['nullable', 'string', 'max:5000'],
            'gender' => ['nullable', 'in:male,female,other'],
            'race' => ['nullable', 'in:african,coloured,indian,white,other'],
            'has_disability' => ['nullable', 'boolean'],
            'cv' => ['required', 'file', 'max:5120', 'mimes:pdf,doc,docx'],
            'popia_consent' => ['accepted'],
        ], [
            'cv.required' => 'Please attach your CV.',
            'cv.mimes' => 'Upload your CV as a PDF or Word document.',
            'cv.max' => 'Your CV must be 5 MB or smaller.',
            'popia_consent.accepted' => 'Please agree to us processing your information for this application.',
        ]);
        unset($data['cv'], $data['popia_consent']);
        $data['has_disability'] = $request->boolean('has_disability');

        [, $new] = $svc->applyOnline($v, $data, $request->file('cv'));

        return redirect()->route('careers.show', $v->slug)->with('applied', $new ? 'new' : 'updated');
    }
}

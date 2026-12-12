<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Accounting\PrintController;
use App\Models\Accounting\Employee;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\Payslip;
use App\Models\DsrRequest;
use App\Models\Team\Message;
use App\Models\User;
use App\Services\Crm\PortalService;
use App\Services\Payroll\PayslipPdf;
use App\Services\Privacy\DataExportService;
use App\Services\Team\TeamChat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Documents opened from the mobile app in the phone's browser. The app asks the API for a 10-minute signed link
 * (after checking access); the link names the user (?u=) and access is checked again here, so a forwarded link
 * stops working when it expires and never shows anything the user couldn't see in the app.
 */
class AppDocController extends Controller
{
    private function user(Request $request): User
    {
        $u = User::query()->find((int) $request->query('u'));
        abort_unless($u && $u->status === 'active', 403);

        return $u;
    }

    private static function headers(array $more = []): array
    {
        return $more + ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer'];
    }

    public function payslip(Request $request, int $payslip)
    {
        $u = $this->user($request);
        $e = Employee::forUser($u);
        $p = Payslip::query()->with('run')->whereKey($payslip)->whereHas('run', fn ($q) => $q->where('status', 'finalised'))->first();
        abort_unless($e && $p && $p->employee_id === $e->id, 404);

        return response(app(PayslipPdf::class)->render($p), 200, self::headers(['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Payslip-'.str_replace(' ', '-', $p->run->label()).'.pdf"']));
    }

    public function teamFile(Request $request, int $message)
    {
        $u = $this->user($request);
        $m = Message::query()->with('conversation')->findOrFail($message);

        return TeamChat::fileResponse($m, $u);
    }

    public function invoice(Request $request, int $invoice)
    {
        $u = $this->user($request);
        $inv = Invoice::query()->whereKey($invoice)->whereNotIn('status', ['draft', 'void'])->firstOrFail();
        $person = PortalService::person($u, $inv->contact_id);
        abort_unless($person && $person->seesFinance(), 404);

        return response(app(PrintController::class)->documentView('invoice', $inv->id))->withHeaders(self::headers());
    }

    public function statement(Request $request, int $contact)
    {
        $u = $this->user($request);
        $person = PortalService::person($u, $contact);
        abort_unless($person && $person->seesFinance(), 404);

        return response(app(PrintController::class)->statementView($request, $contact))->withHeaders(self::headers());
    }

    /** POPIA "copy of my data" export: the owner only, while the export has not expired. */
    public function dataExport(Request $request, int $dsr)
    {
        $u = $this->user($request);
        $r = DsrRequest::query()->find($dsr);
        abort_unless($r && (int) $r->user_id === $u->id, 404);
        abort_unless($r->hasDownloadableExport(), 410, 'This download has expired.');
        $disk = Storage::disk(DataExportService::DISK);
        abort_unless($disk->exists($r->export_path), 410, 'This download has expired.');
        $ext = pathinfo($r->export_path, PATHINFO_EXTENSION) ?: 'json';

        return $disk->download($r->export_path, 'prompt-aid-my-data.'.$ext, self::headers());
    }
}

<?php

namespace App\Services\Payroll;

use App\Http\Controllers\Accounting\PrintController;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\PayrollRun;
use App\Models\Accounting\Payslip;
use App\Services\Accounting\DocumentMailer;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Emails payslips as PDF attachments, protected with the employee's ID / passport number when that setting is on. */
class PayslipMailer
{
    public function send(Payslip $p): bool
    {
        $p->loadMissing(['employee', 'run']);
        $e = $p->employee;
        $to = $e?->personal_email ?: $e?->email;
        if (! $to || ! DocumentMailer::mailConfigured() || $p->run?->status !== 'finalised') {
            return false;
        }
        $s = AccountingSetting::current();
        $password = $s->payslip_password ? preg_replace('/\s+/', '', (string) ($e->id_number ?: $e->passport_number)) : null;
        $pdf = app(PayslipPdf::class)->render($p, $password ?: null);
        $company = app(PrintController::class)->company();
        $name = $company['company_name'] ?: 'Prompt Aid';
        $body = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#101012;line-height:1.6">'
            .'<p>Hi '.e($e->preferred_name ?: $e->first_name ?: $e->name).',</p>'
            .'<p>'.nl2br(e($s->payslip_message ?: 'Your payslip for '.$p->run->label().' is attached.')).'</p>'
            .($password ? '<p style="color:#6b7280;font-size:13px">The PDF opens with your ID or passport number.</p>' : '')
            .'<p>Kind regards,<br>'.e($name).'</p></div>';
        try {
            Mail::send([], [], function ($m) use ($to, $name, $p, $body, $pdf, $s) {
                $m->to($to)->subject('Payslip · '.$p->run->label().' · '.$name)->html($body)
                    ->attachData($pdf, 'Payslip-'.str_replace(' ', '-', $p->run->label()).'.pdf', ['mime' => 'application/pdf']);
                if ($s->payroll_contact_email) {
                    $m->replyTo($s->payroll_contact_email);
                }
            });
        } catch (\Throwable $ex) {
            Log::warning('Payslip email failed', ['payslip' => $p->id, 'error' => $ex->getMessage()]);

            return false;
        }
        $p->update(['emailed_at' => now()]);

        return true;
    }

    /** @return array{sent:int, skipped:int} */
    public function sendRun(PayrollRun $run): array
    {
        $sent = 0;
        $skipped = 0;
        foreach ($run->payslips()->with(['employee', 'run', 'lines'])->get() as $p) {
            $this->send($p) ? $sent++ : $skipped++;
        }

        return ['sent' => $sent, 'skipped' => $skipped];
    }
}

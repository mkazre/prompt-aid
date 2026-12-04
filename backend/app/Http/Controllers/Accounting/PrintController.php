<?php

namespace App\Http\Controllers\Accounting;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Http\Controllers\Controller;
use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingSetting;
use App\Models\Accounting\Bill;
use App\Models\Accounting\Contact;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\JournalLine;
use App\Models\Accounting\PayrollRun;
use App\Models\Accounting\Payslip;
use App\Support\CommerceSettings;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Printable (browser → PDF) invoice / bill, contact statement and payslips. */
class PrintController extends Controller
{
    protected function company(): array
    {
        $c = CommerceSettings::invoiceDetails();
        $s = AccountingSetting::current();
        if ($s->vat_registered && $s->vat_number) {
            $c['vat_number'] = $s->vat_number;
        }
        if (! $s->vat_registered) {
            $c['vat_number'] = '';
        }
        $c['footer'] = $s->invoice_footer ?: ($c['footer_note'] ?? '');

        return $c;
    }

    public function document(string $kind, int $id)
    {
        abort_unless(Acc::can('view'), 403);
        $class = $kind === 'bill' ? Bill::class : Invoice::class;
        $doc = $class::query()->with(['lines.taxRate', 'contact', 'allocations.payment'])->findOrFail($id);

        return view('accounting.print.document', [
            'doc' => $doc, 'kind' => $kind, 'company' => $this->company(), 'vat' => AccountingSetting::current()->vat_registered || (float) $doc->vat_total > 0,
        ]);
    }

    public function statement(Request $request, int $contact)
    {
        abort_unless(Acc::can('view'), 403);
        $c = Contact::query()->findOrFail($contact);
        $settings = AccountingSetting::current();
        $from = $this->date($request->query('from')) ?? $settings->yearStart(now())->toDateString();
        $to = $this->date($request->query('to')) ?? now()->toDateString();

        $sections = [];
        foreach ([['They owe Prompt Aid', ['ar'], 1], ['Prompt Aid owes them', ['ap', 'provider_payables', 'payouts_in_transit'], -1]] as [$title, $keys, $sign]) {
            $ids = Account::query()->whereIn('system_key', $keys)->pluck('id');
            $base = JournalLine::query()->join('acc_journal_entries as je', 'je.id', '=', 'acc_journal_lines.journal_entry_id')
                ->where('je.status', 'posted')->where('acc_journal_lines.contact_id', $c->id)->whereIn('acc_journal_lines.account_id', $ids);
            $opening = round($sign * (float) (clone $base)->where('je.date', '<', $from)->selectRaw('COALESCE(SUM(acc_journal_lines.debit - acc_journal_lines.credit), 0) as b')->value('b'), 2);
            $running = $opening;
            $lines = (clone $base)->whereBetween('je.date', [$from, $to])->orderBy('je.date')->orderBy('je.id')
                ->select('acc_journal_lines.*', 'je.date as je_date', 'je.number as je_number', 'je.reference as je_reference', 'je.memo as je_memo')
                ->get()->map(function ($l) use (&$running, $sign) {
                    $running = round($running + $sign * ((float) $l->debit - (float) $l->credit), 2);

                    return ['date' => $l->je_date, 'ref' => $l->je_reference ?: $l->je_number, 'description' => $l->description ?: $l->je_memo,
                        'debit' => (float) $l->debit, 'credit' => (float) $l->credit, 'balance' => $running];
                });
            if ($lines->isNotEmpty() || abs($opening) >= 0.005) {
                $sections[] = ['title' => $title, 'opening' => $opening, 'lines' => $lines, 'closing' => $running, 'sign' => $sign];
            }
        }

        return view('accounting.print.statement', ['contact' => $c, 'sections' => $sections, 'from' => $from, 'to' => $to, 'company' => $this->company()]);
    }

    public function payslip(int $payslip)
    {
        abort_unless(Acc::can('payroll'), 403);
        $p = Payslip::query()->with(['employee', 'run.taxTable'])->findOrFail($payslip);

        return view('accounting.print.payslips', ['slips' => collect([$p]), 'company' => $this->company()]);
    }

    public function payroll(int $run)
    {
        abort_unless(Acc::can('payroll'), 403);
        $r = PayrollRun::query()->with(['payslips.employee', 'taxTable'])->findOrFail($run);
        $r->payslips->each->setRelation('run', $r);

        return view('accounting.print.payslips', ['slips' => $r->payslips->sortBy(fn ($p) => $p->employee?->name)->values(), 'company' => $this->company()]);
    }

    protected function date($v): ?string
    {
        try {
            return $v ? Carbon::parse((string) $v)->toDateString() : null;
        } catch (\Throwable) {
            return null;
        }
    }
}

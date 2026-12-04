@php
    $fmt = fn ($v) => $v ? 'R '.number_format((float) $v, 2, '.', ' ') : '';
    $th = 'text-align:left;padding:6px 8px;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#6b7280;border-bottom:1px solid rgba(127,127,127,.25)';
    $td = 'padding:6px 8px;border-bottom:1px solid rgba(127,127,127,.12);font-size:13px;vertical-align:top';
    $tdr = $td.';text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap';
@endphp
<div>
    @if (! $entry)
        <p style="color:#6b7280">Nothing posted to the books.</p>
    @else
        <div style="display:flex;flex-wrap:wrap;gap:16px;margin-bottom:10px;font-size:13px">
            <div><span style="color:#6b7280">Journal</span> <b>{{ $entry->number }}</b></div>
            <div><span style="color:#6b7280">Date</span> {{ $entry->date?->format('d M Y') }}</div>
            <div><span style="color:#6b7280">Source</span> {{ $entry->sourceLabel() }}</div>
            @if ($entry->reference)<div><span style="color:#6b7280">Ref</span> {{ $entry->reference }}</div>@endif
            <div><span style="color:#6b7280">Status</span>
                <b style="color:{{ $entry->status === 'void' ? '#C8102E' : '#1F7A4C' }}">{{ ucfirst($entry->status) }}</b></div>
        </div>
        @if ($entry->memo)<div style="margin-bottom:10px;font-size:13px">{{ $entry->memo }}</div>@endif
        <table style="width:100%;border-collapse:collapse">
            <thead><tr><th style="{{ $th }}">Account</th><th style="{{ $th }}">Description</th><th style="{{ $th }}">Contact</th><th style="{{ $th }};text-align:right">Debit</th><th style="{{ $th }};text-align:right">Credit</th></tr></thead>
            <tbody>
            @foreach ($entry->lines as $l)
                <tr>
                    <td style="{{ $td }}">{{ $l->account?->code }} · {{ $l->account?->name }}</td>
                    <td style="{{ $td }}">{{ $l->description }}</td>
                    <td style="{{ $td }}">{{ $l->contact?->name }}</td>
                    <td style="{{ $tdr }}">{{ $fmt($l->debit) }}</td>
                    <td style="{{ $tdr }}">{{ $fmt($l->credit) }}</td>
                </tr>
            @endforeach
            <tr>
                <td style="{{ $td }};font-weight:700" colspan="3">Total</td>
                <td style="{{ $tdr }};font-weight:700">{{ $fmt($entry->lines->sum('debit')) }}</td>
                <td style="{{ $tdr }};font-weight:700">{{ $fmt($entry->lines->sum('credit')) }}</td>
            </tr>
            </tbody>
        </table>
    @endif
    @if (! empty($payment) && $payment->allocations->isNotEmpty())
        <div style="margin-top:14px;font-weight:700;font-size:13px">Paid against</div>
        <ul style="margin:4px 0 0 18px;font-size:13px;list-style:disc">
            @foreach ($payment->allocations as $a)
                <li>{{ $a->document?->number ?? 'Document #'.$a->document_id }} — R {{ number_format((float) $a->amount, 2, '.', ' ') }}</li>
            @endforeach
        </ul>
    @endif
</div>

<x-layout title="Invoices · {{ $customer->name }} · Prompt Aid">
<x-business-shell active="invoices" :customer="$customer" :me="$me" :people="$people">
  <div class="pa-spread" style="margin-bottom:22px;flex-wrap:wrap;gap:12px">
    <div><h1 style="font-size:32px">Invoices &amp; statement</h1><p class="pa-muted" style="margin:6px 0 0">Invoices from Prompt Aid to {{ $customer->name }}.</p></div>
    <a class="pa-btn-ghost pa-btn-sm" href="{{ route('account.business.statement') }}" target="_blank" rel="noopener">Statement of account</a>
  </div>
  @php
    $due = round($open->sum(fn ($i) => $i->balanceDue()), 2);
    $late = $open->filter(fn ($i) => $i->isOverdue());
    $iBadge = ['approved' => 'is-wait', 'partial' => 'is-wait', 'paid' => 'is-go'];
  @endphp
  <div class="pa-grid" style="grid-template-columns:repeat(auto-fit,minmax(190px,1fr));margin-bottom:24px">
    <div class="pa-stat"><div class="k">Balance due</div><div class="v">R{{ number_format($due, 2) }}</div><div class="d {{ $due > 0 ? 'stop' : 'go' }}">{{ $open->count() }} open invoice(s)</div></div>
    <div class="pa-stat"><div class="k">Overdue</div><div class="v">R{{ number_format($late->sum(fn ($i) => $i->balanceDue()), 2) }}</div><div class="d {{ $late->count() ? 'stop' : 'go' }}">{{ $late->count() ? $late->count().' invoice(s)' : 'nothing overdue' }}</div></div>
  </div>
  <div class="pa-tablewrap"><table class="pa-table">
    <thead><tr><th>Invoice</th><th>Due</th><th>Total</th><th>Still to pay</th><th>Status</th><th></th></tr></thead>
    <tbody>
      @forelse ($invoices as $inv)
        <tr>
          <td><div class="t-main">{{ $inv->number }}</div><div class="t-sub">{{ $inv->date->format('j M Y') }}{{ $inv->reference ? ' · '.$inv->reference : '' }}</div></td>
          <td>{{ $inv->due_date?->format('j M Y') }}@if ($inv->isOverdue())<div class="t-sub" style="color:var(--pa-signal)">overdue</div>@endif</td>
          <td>R{{ number_format($inv->total, 2) }}</td>
          <td>R{{ number_format($inv->balanceDue(), 2) }}</td>
          <td><span class="pa-badge {{ $iBadge[$inv->status] ?? '' }}">{{ \App\Models\Accounting\Invoice::STATUSES[$inv->status] ?? $inv->status }}</span></td>
          <td class="t-right"><a class="pa-btn-ghost pa-btn-sm" href="{{ route('account.business.invoice', $inv->id) }}" target="_blank" rel="noopener">View / print</a></td>
        </tr>
      @empty
        <tr><td colspan="6"><p class="pa-muted" style="padding:24px;text-align:center;font-size:14px">No invoices yet.</p></td></tr>
      @endforelse
    </tbody>
  </table></div>
  @include('account.business._pager', ['items' => $invoices])
  @if ($payInfo)
    <div class="pa-card pa-card-pad" style="margin-top:22px"><div style="font-weight:700;margin-bottom:6px">How to pay</div><p style="margin:0;white-space:pre-line;font-size:14px">{{ $payInfo }}</p>
      <p class="pa-muted" style="margin:8px 0 0;font-size:13px">Use the invoice number as your payment reference.</p></div>
  @endif
</x-business-shell>
</x-layout>

<x-layout title="Commission · Agent portal · Prompt Aid">
<x-agent-shell active="commission" :agent="$agent">
  <div class="pa-spread" style="margin-bottom:22px;flex-wrap:wrap;gap:12px">
    <div><h1 style="font-size:32px">Commission</h1><p class="pa-muted" style="margin:6px 0 0">Earned as your referred customers pay their invoices (excluding VAT), paid monthly.</p></div>
    @if (count($years) > 1)
      <form method="GET" action="{{ route('account.agent.commission') }}">
        <select class="pa-field" name="year" onchange="this.form.submit()" aria-label="Year" style="width:auto">@foreach ($years as $y)<option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>@endforeach</select>
        <noscript><button class="pa-btn-ghost pa-btn-sm" type="submit">Show</button></noscript>
      </form>
    @endif
  </div>
  <div class="pa-grid" style="grid-template-columns:repeat(auto-fit,minmax(190px,1fr));margin-bottom:24px">
    <div class="pa-stat"><div class="k">Earned this month</div><div class="v">R{{ number_format($totals['month'], 2) }}</div><div class="d flat">{{ now()->format('F Y') }}</div></div>
    <div class="pa-stat"><div class="k">Not paid out yet</div><div class="v">R{{ number_format($totals['unpaid'], 2) }}</div><div class="d {{ $totals['unpaid'] > 0 ? 'wait' : 'flat' }}">goes into the next payout</div></div>
    <div class="pa-stat"><div class="k">Paid out this year</div><div class="v">R{{ number_format($totals['year'], 2) }}</div><div class="d go">{{ now()->year }}</div></div>
  </div>

  @if ($payouts->isNotEmpty())
    <h2 style="font-size:22px;margin:8px 0 12px">Payouts</h2>
    <div class="pa-tablewrap" style="margin-bottom:24px"><table class="pa-table">
      <thead><tr><th>Payout</th><th>Month</th><th class="t-right">Amount (excl. VAT)</th><th>Status</th></tr></thead>
      <tbody>
        @foreach ($payouts as $p)
          @php $st = $p->stateLabel(); @endphp
          <tr>
            <td><div class="t-main">{{ $p->number }}</div><div class="t-sub">{{ $p->created_at->format('j M Y') }}</div></td>
            <td>{{ $p->period->format('F Y') }}</td>
            <td class="t-right">R{{ number_format($p->amount, 2) }}</td>
            <td><span class="pa-badge {{ $st === 'Paid' ? 'is-go' : 'is-wait' }}">{{ $st === 'Bill to pay' ? 'Being paid' : $st }}</span></td>
          </tr>
        @endforeach
      </tbody>
    </table></div>
  @endif

  <h2 style="font-size:22px;margin:8px 0 12px">Statement {{ $year }}</h2>
  @forelse ($months as $ym => $rows)
    <div class="pa-tablewrap" style="margin-bottom:16px"><table class="pa-table">
      <thead><tr><th colspan="3">{{ \Carbon\Carbon::parse($ym.'-01')->format('F Y') }}</th><th class="t-right">R{{ number_format($rows->sum('amount'), 2) }}</th></tr></thead>
      <tbody>
        @foreach ($rows as $c)
          <tr>
            <td><div class="t-main">{{ $c->opportunity?->customer?->name ?? 'Customer' }}</div><div class="t-sub">{{ $c->earned_on->format('j M Y') }}{{ $c->invoice ? ' · invoice '.$c->invoice->number : '' }}</div></td>
            <td>{{ $c->amount < 0 ? 'Payment reversed' : 'Paid R'.number_format($c->base, 2) }}<div class="t-sub">{{ rtrim(rtrim(number_format($c->rate, 2), '0'), '.') }}%</div></td>
            <td><span class="pa-badge {{ $c->status === 'paid' ? 'is-go' : 'is-wait' }}">{{ $c->status === 'paid' ? 'Paid out' : 'To be paid' }}</span></td>
            <td class="t-right" style="{{ $c->amount < 0 ? 'color:var(--pa-signal)' : '' }}">R{{ number_format($c->amount, 2) }}</td>
          </tr>
        @endforeach
      </tbody>
    </table></div>
  @empty
    <div class="pa-card pa-card-pad"><p class="pa-muted" style="margin:0;text-align:center">No commission in {{ $year }} yet. It appears here as soon as a customer you referred pays.</p></div>
  @endforelse
</x-agent-shell>
</x-layout>

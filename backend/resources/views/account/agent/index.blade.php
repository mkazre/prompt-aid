<x-layout title="Agent portal · Prompt Aid">
<x-agent-shell active="overview" :agent="$agent">
  <div class="pa-spread" style="margin-bottom:22px;flex-wrap:wrap;gap:12px">
    <div>
      <h1 style="font-size:32px">Welcome, {{ \Illuminate\Support\Str::before($agent->name, ' ') ?: $agent->name }}</h1>
      <p class="pa-muted" style="margin:6px 0 0;max-width:640px">Refer practices, pharmacies and other healthcare businesses to Prompt Aid. When they sign up and pay, you earn commission.</p>
    </div>
    <a class="pa-btn" href="{{ route('account.agent.refer') }}">Refer a business</a>
  </div>

  <div class="pa-grid" style="grid-template-columns:repeat(auto-fit,minmax(180px,1fr));margin-bottom:24px">
    <a class="pa-stat" href="{{ route('account.agent.referrals') }}" style="color:inherit">
      <div class="k">Referrals</div><div class="v">{{ $referrals }}</div><div class="d flat">{{ $open }} in progress</div>
    </a>
    <a class="pa-stat" href="{{ route('account.agent.referrals') }}" style="color:inherit">
      <div class="k">Signed up</div><div class="v">{{ $won }}</div><div class="d {{ $won ? 'go' : 'flat' }}">{{ $referrals ? round($won / $referrals * 100).'% of referrals' : 'none yet' }}</div>
    </a>
    <a class="pa-stat" href="{{ route('account.agent.commission') }}" style="color:inherit">
      <div class="k">Earned this month</div><div class="v">R{{ number_format($totals['month'], 2) }}</div><div class="d flat">as customers pay</div>
    </a>
    <a class="pa-stat" href="{{ route('account.agent.commission') }}" style="color:inherit">
      <div class="k">Not paid out yet</div><div class="v">R{{ number_format($totals['unpaid'], 2) }}</div><div class="d {{ $totals['unpaid'] > 0 ? 'wait' : 'flat' }}">paid monthly</div>
    </a>
    <a class="pa-stat" href="{{ route('account.agent.commission') }}" style="color:inherit">
      <div class="k">Paid out this year</div><div class="v">R{{ number_format($totals['year'], 2) }}</div><div class="d go">{{ now()->year }}</div>
    </a>
  </div>

  @if ($recent->isNotEmpty())
    <h2 style="font-size:22px;margin:8px 0 12px">Latest referrals</h2>
    <div class="pa-card" style="margin-bottom:24px">
      @foreach ($recent as $l)
        @php [$state, $tone] = \App\Services\Sales\AgentService::referralState($l); @endphp
        <a class="pa-sup-row" href="{{ route('account.agent.referrals') }}">
          <div style="min-width:0;flex:1"><div class="pa-sup-subject">{{ $l->company ?: $l->name }}</div>
            <div class="pa-sup-meta">{{ $l->reference }} · referred {{ $l->created_at->format('j M Y') }}</div></div>
          <span class="pa-badge is-{{ $tone }}">{{ $state }}</span>
        </a>
      @endforeach
    </div>
  @endif

  <div class="pa-card pa-card-pad">
    <div style="font-weight:700;margin-bottom:6px">How you earn</div>
    @if ($plan && $plan->is_active)
      @php $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.').'%'; @endphp
      <p style="margin:0;font-size:15px">{{ $pct($plan->rate_new) }} of what a new customer you referred pays us (excluding VAT){{ (float) $plan->rate_upsell > 0 ? ', '.$pct($plan->rate_upsell).' on upsells' : '' }}{{ (float) $plan->rate_renewal > 0 ? ' and '.$pct($plan->rate_renewal).' on renewals' : '' }}.</p>
      <p class="pa-muted" style="margin:6px 0 0;font-size:14px">Commission is earned as the customer pays their invoice (a part-payment earns part) and is paid to you monthly. Businesses already in contact with us can't be registered as referrals.</p>
    @else
      <p class="pa-muted" style="margin:0;font-size:14px">Your commission plan is being set up. Speak to your Prompt Aid contact{{ $agent->manager ? ' ('.$agent->manager->name.')' : '' }}.</p>
    @endif
    @if ($agent->manager)
      <p class="pa-muted" style="margin:10px 0 0;font-size:14px">Your contact: {{ $agent->manager->name }}@if ($agent->manager->email) · <a href="mailto:{{ $agent->manager->email }}">{{ $agent->manager->email }}</a>@endif</p>
    @endif
  </div>
</x-agent-shell>
</x-layout>

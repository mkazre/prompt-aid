@props(['active' => 'overview', 'agent'])
{{-- Sales agent portal (/account/agent): its own sidebar. --}}
@php
    $agInitials = collect(explode(' ', trim($agent->name)))->filter()->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->take(2)->implode('');
    $agLinks = [
        'overview' => ['Overview', route('account.agent.index')],
        'refer' => ['Refer a business', route('account.agent.refer')],
        'referrals' => ['My referrals', route('account.agent.referrals')],
        'commission' => ['Commission', route('account.agent.commission')],
    ];
@endphp
<div class="pa-account">
<aside class="pa-acctnav">
  <div class="who">
    <div class="pa-avatar" style="width:42px;height:42px;font-size:14px">{{ $agInitials }}</div>
    <div style="min-width:0">
      <div style="font-size:14px;font-weight:700;overflow-wrap:anywhere">{{ $agent->name }}</div>
      <div style="font-size:11px;color:var(--pa-muted)">Sales agent{{ $agent->company ? ' · '.$agent->company : '' }}</div>
    </div>
  </div>
  <div class="grp">Agent portal</div>
  @foreach ($agLinks as $key => [$label, $url])
    <a href="{{ $url }}" class="{{ $active === $key ? 'is-on' : '' }}"><span class="d"></span>{{ $label }}</a>
  @endforeach
  @if (\App\Services\Crm\PortalService::hasAccess(auth()->user()))
    <a href="{{ route('account.business.index') }}"><span class="d"></span>Business portal</a>
  @endif
  @if (auth()->user()->patientProfile)
    <div class="grp">My login</div>
    <a href="{{ route('dashboard') }}"><span class="d"></span>My personal account</a>
    <a href="{{ route('account.notifications') }}"><span class="d"></span>Notifications</a>
  @endif
  <div style="padding:14px 16px;border-top:1px solid var(--pa-line)">
    <form method="POST" action="{{ route('logout') }}">
      @csrf
      <button class="pa-btn-ghost pa-btn-block pa-btn-sm" type="submit">Log out</button>
    </form>
  </div>
</aside>
<div style="min-width:0">
  @if (session('success'))
    <div class="pa-note" style="margin-bottom:18px">{{ session('success') }}</div>
  @endif
  {{ $slot }}
</div>
</div>

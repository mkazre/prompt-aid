@props(['active' => 'overview', 'customer', 'me', 'people'])
{{-- Business customer portal (/account/business): its own sidebar, for every role that has portal access. --}}
@php
    $bizInitials = collect(explode(' ', trim($customer->name)))->filter()->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->take(2)->implode('');
    $bizLinks = [
        'overview' => ['Overview', route('account.business.index')],
        'proposals' => ['Proposals', route('account.business.proposals')],
        'contracts' => ['Contracts', route('account.business.contracts')],
    ];
    if ($me->seesFinance()) {
        $bizLinks['invoices'] = ['Invoices & statement', route('account.business.invoices')];
    }
    $bizLinks += [
        'projects' => ['Projects', route('account.business.projects')],
        'credentials' => ['Registrations & licences', route('account.business.credentials')],
        'support' => ['Support', route('account.business.support')],
        'help' => ['Knowledge base', route('account.business.help')],
    ];
@endphp
<div class="pa-account">
<aside class="pa-acctnav">
  <div class="who">
    <div class="pa-avatar" style="width:42px;height:42px;font-size:14px">{{ $bizInitials }}</div>
    <div style="min-width:0">
      <div style="font-size:14px;font-weight:700;overflow-wrap:anywhere">{{ $customer->name }}</div>
      <div style="font-size:11px;color:var(--pa-muted)">Business portal · {{ $me->name }}</div>
    </div>
  </div>
  @if ($people->count() > 1)
    <form method="GET" action="{{ route('account.business.index') }}" style="padding:10px 16px;border-bottom:1px solid var(--pa-line)">
      <label class="pa-label" for="biz-switch" style="font-size:11px">Switch business</label>
      <select class="pa-field" id="biz-switch" name="c" onchange="this.form.submit()" style="font-size:13px;padding:6px 8px">
        @foreach ($people as $p)
          <option value="{{ $p->contact_id }}" @selected($p->contact_id === $customer->id)>{{ $p->customer->name }}</option>
        @endforeach
      </select>
      <noscript><button class="pa-btn-ghost pa-btn-sm" type="submit" style="margin-top:6px">Switch</button></noscript>
    </form>
  @endif
  <div class="grp">Business</div>
  @foreach ($bizLinks as $key => [$label, $url])
    <a href="{{ $url }}" class="{{ $active === $key ? 'is-on' : '' }}"><span class="d"></span>{{ $label }}</a>
  @endforeach
  @if (\App\Services\Sales\AgentService::forUser(auth()->user()))
    <a href="{{ route('account.agent.index') }}"><span class="d"></span>Agent portal</a>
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

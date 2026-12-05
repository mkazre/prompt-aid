<x-layout title="Business portal · {{ $customer->name }} · Prompt Aid">
<x-business-shell active="overview" :customer="$customer" :me="$me" :people="$people">
  @php $cr = $stats['credentials']; @endphp
  <div class="pa-spread" style="margin-bottom:22px;flex-wrap:wrap;gap:12px">
    <div>
      <h1 style="font-size:32px">{{ $customer->name }}</h1>
      <p class="pa-muted" style="margin:6px 0 0;max-width:640px">Your business with Prompt Aid in one place: proposals, contracts, invoices, projects, registrations and support.</p>
    </div>
  </div>

  <div class="pa-grid" style="grid-template-columns:repeat(auto-fit,minmax(180px,1fr));margin-bottom:24px">
    <a class="pa-stat" href="{{ route('account.business.proposals') }}" style="color:inherit">
      <div class="k">Proposals to decide</div><div class="v">{{ $stats['proposals_waiting'] }}</div>
      <div class="d {{ $stats['proposals_waiting'] ? 'stop' : 'flat' }}">{{ $stats['proposals_waiting'] ? 'Waiting for you' : 'Nothing waiting' }}</div>
    </a>
    <a class="pa-stat" href="{{ route('account.business.contracts') }}" style="color:inherit">
      <div class="k">Contracts</div><div class="v">{{ $stats['contracts_active'] }}</div>
      <div class="d {{ $stats['contracts_waiting'] ? 'stop' : 'flat' }}">{{ $stats['contracts_waiting'] ? $stats['contracts_waiting'].' to sign' : 'active' }}</div>
    </a>
    @if ($stats['balance'] !== null)
      <a class="pa-stat" href="{{ route('account.business.invoices') }}" style="color:inherit">
        <div class="k">Balance due</div><div class="v">R{{ number_format($stats['balance'], 2) }}</div>
        <div class="d {{ $stats['overdue'] ? 'stop' : 'go' }}">{{ $stats['overdue'] ? $stats['overdue'].' overdue' : 'Nothing overdue' }}</div>
      </a>
    @endif
    <a class="pa-stat" href="{{ route('account.business.projects') }}" style="color:inherit">
      <div class="k">Projects in progress</div><div class="v">{{ $stats['projects_open'] }}</div><div class="d flat">see progress</div>
    </a>
    <a class="pa-stat" href="{{ route('account.business.credentials') }}" style="color:inherit">
      <div class="k">Registrations</div><div class="v">{{ $cr['score'] !== null ? $cr['score'].'%' : '—' }}</div>
      <div class="d {{ $cr['expired'] + $cr['missing'] ? 'stop' : ($cr['expiring'] ? 'wait' : 'go') }}">
        @if ($cr['expired'] + $cr['missing']) {{ $cr['expired'] + $cr['missing'] }} need attention @elseif ($cr['expiring']) {{ $cr['expiring'] }} expiring soon @else up to date @endif
      </div>
    </a>
    <a class="pa-stat" href="{{ route('account.business.support') }}" style="color:inherit">
      <div class="k">Support tickets</div><div class="v">{{ $stats['tickets_open'] }}</div>
      <div class="d {{ $stats['tickets_waiting'] ? 'stop' : 'flat' }}">{{ $stats['tickets_waiting'] ? $stats['tickets_waiting'].' waiting for your reply' : 'open' }}</div>
    </a>
  </div>

  @if ($proposals->isNotEmpty() || $contracts->isNotEmpty() || $cr['expired'] + $cr['missing'] > 0)
    <h2 style="font-size:22px;margin:8px 0 12px">Needs your attention</h2>
    <div class="pa-card" style="margin-bottom:24px">
      @foreach ($proposals as $p)
        <a class="pa-sup-row" href="{{ $p->publicUrl() }}" target="_blank" rel="noopener">
          <div style="min-width:0;flex:1"><div class="pa-sup-subject">Proposal {{ $p->number }}: {{ $p->subject }}</div>
            <div class="pa-sup-meta">R{{ number_format($p->total, 2) }}{{ $p->valid_until ? ' · valid until '.$p->valid_until->format('j M Y') : '' }} · read it and accept or decline</div></div>
          <span class="pa-badge is-wait">Decide</span>
        </a>
      @endforeach
      @foreach ($contracts as $k)
        <a class="pa-sup-row" href="{{ $k->publicUrl() }}" target="_blank" rel="noopener">
          <div style="min-width:0;flex:1"><div class="pa-sup-subject">Contract {{ $k->number }}: {{ $k->subject }}</div>
            <div class="pa-sup-meta">Starts {{ $k->start_date->format('j M Y') }} · read and sign online</div></div>
          <span class="pa-badge is-stop">Sign</span>
        </a>
      @endforeach
      @foreach ($cr['items'] as $item)
        @if (in_array($item['state'], ['missing', 'expired'], true))
          <a class="pa-sup-row" href="{{ route('account.business.credentials') }}">
            <div style="min-width:0;flex:1"><div class="pa-sup-subject">{{ $item['label'] }}</div>
              <div class="pa-sup-meta">{{ $item['state'] === 'missing' ? 'We do not have this on file yet' : 'Expired: please upload the renewed document' }}</div></div>
            <span class="pa-badge is-stop">Upload</span>
          </a>
        @endif
      @endforeach
    </div>
  @endif

  <div class="pa-card pa-card-pad">
    <div style="font-weight:700;margin-bottom:6px">Your Prompt Aid contact</div>
    @if ($owner)
      <p style="margin:0">{{ $owner->name }}@if ($owner->email) · <a href="mailto:{{ $owner->email }}">{{ $owner->email }}</a>@endif</p>
    @endif
    <p class="pa-muted" style="margin:6px 0 0;font-size:14px">Questions about your account? <a href="{{ route('account.business.support') }}">Open a support ticket</a> or browse the <a href="{{ route('account.business.help') }}">knowledge base</a>.</p>
  </div>
</x-business-shell>
</x-layout>

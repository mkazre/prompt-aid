<x-layout title="Contracts · {{ $customer->name }} · Prompt Aid">
<x-business-shell active="contracts" :customer="$customer" :me="$me" :people="$people">
  <h1 style="font-size:32px">Contracts</h1>
  <p class="pa-muted" style="margin:6px 0 22px;max-width:640px">Your agreements with Prompt Aid. Contracts waiting for a signature can be read and signed online.</p>
  @php $kBadge = ['sent' => 'is-stop', 'not_started' => 'is-wait', 'active' => 'is-go', 'expiring' => 'is-wait', 'expired' => 'is-ink', 'terminated' => 'is-ink']; @endphp
  <div class="pa-tablewrap"><table class="pa-table">
    <thead><tr><th>Contract</th><th>Period</th><th>Status</th><th></th></tr></thead>
    <tbody>
      @forelse ($contracts as $k)
        @php $st = $k->state(); @endphp
        <tr>
          <td><div class="t-main">{{ $k->number }}</div><div class="t-sub">{{ $k->subject }}{{ $k->type ? ' · '.$k->type->name : '' }}</div></td>
          <td>{{ $k->start_date->format('j M Y') }} – {{ $k->end_date ? $k->end_date->format('j M Y') : 'ongoing' }}@if ($k->auto_renew && $k->end_date)<div class="t-sub">renews automatically</div>@endif</td>
          <td><span class="pa-badge {{ $kBadge[$st] ?? '' }}">{{ \App\Models\Crm\Contract::STATES[$st] ?? $st }}</span>@if ($k->signed_at)<div class="t-sub">signed {{ $k->signed_at->format('j M Y') }} by {{ $k->signer_name }}</div>@endif</td>
          <td class="t-right"><a class="pa-btn{{ $k->status === 'sent' ? '' : '-ghost' }} pa-btn-sm" href="{{ $k->publicUrl() }}" target="_blank" rel="noopener">{{ $k->status === 'sent' ? 'Read & sign' : 'View' }}</a></td>
        </tr>
      @empty
        <tr><td colspan="4"><p class="pa-muted" style="padding:24px;text-align:center;font-size:14px">No contracts yet.</p></td></tr>
      @endforelse
    </tbody>
  </table></div>
  @include('account.business._pager', ['items' => $contracts])
</x-business-shell>
</x-layout>

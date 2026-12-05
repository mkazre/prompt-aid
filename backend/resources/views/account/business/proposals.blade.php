<x-layout title="Proposals · {{ $customer->name }} · Prompt Aid">
<x-business-shell active="proposals" :customer="$customer" :me="$me" :people="$people">
  <h1 style="font-size:32px">Proposals</h1>
  <p class="pa-muted" style="margin:6px 0 22px;max-width:640px">Proposals we have sent to {{ $customer->name }}. Open one to read it, then accept (with a signature) or decline it online.</p>
  @php $pBadge = ['sent' => 'is-wait', 'viewed' => 'is-wait', 'accepted' => 'is-go', 'declined' => 'is-stop', 'expired' => 'is-ink']; @endphp
  <div class="pa-tablewrap"><table class="pa-table">
    <thead><tr><th>Proposal</th><th>Date</th><th>Total</th><th>Status</th><th></th></tr></thead>
    <tbody>
      @forelse ($proposals as $p)
        <tr>
          <td><div class="t-main">{{ $p->number }}</div><div class="t-sub">{{ $p->subject }}</div></td>
          <td>{{ $p->date->format('j M Y') }}@if ($p->valid_until && in_array($p->status, ['sent', 'viewed'], true))<div class="t-sub">valid until {{ $p->valid_until->format('j M Y') }}</div>@endif</td>
          <td>R{{ number_format($p->total, 2) }}</td>
          <td><span class="pa-badge {{ $pBadge[$p->status] ?? '' }}">{{ in_array($p->status, ['sent', 'viewed'], true) ? 'Waiting for you' : (\App\Models\Crm\Proposal::STATUSES[$p->status] ?? $p->status) }}</span></td>
          <td class="t-right"><a class="pa-btn{{ in_array($p->status, ['sent', 'viewed'], true) ? '' : '-ghost' }} pa-btn-sm" href="{{ $p->publicUrl() }}" target="_blank" rel="noopener">{{ in_array($p->status, ['sent', 'viewed'], true) ? 'Read & decide' : 'View' }}</a></td>
        </tr>
      @empty
        <tr><td colspan="5"><p class="pa-muted" style="padding:24px;text-align:center;font-size:14px">No proposals yet.</p></td></tr>
      @endforelse
    </tbody>
  </table></div>
  @include('account.business._pager', ['items' => $proposals])
</x-business-shell>
</x-layout>

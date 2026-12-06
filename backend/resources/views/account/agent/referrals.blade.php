<x-layout title="My referrals · Agent portal · Prompt Aid">
<x-agent-shell active="referrals" :agent="$agent">
  <div class="pa-spread" style="margin-bottom:22px;flex-wrap:wrap;gap:12px">
    <div><h1 style="font-size:32px">My referrals</h1><p class="pa-muted" style="margin:6px 0 0">Every business you referred and how it is going.</p></div>
    <a class="pa-btn pa-btn-sm" href="{{ route('account.agent.refer') }}">Refer a business</a>
  </div>
  <div class="pa-tablewrap"><table class="pa-table">
    <thead><tr><th>Business</th><th>Referred</th><th>Status</th><th class="t-right">Your commission</th></tr></thead>
    <tbody>
      @forelse ($leads as $l)
        @php [$state, $tone] = \App\Services\Sales\AgentService::referralState($l); @endphp
        <tr>
          <td><div class="t-main">{{ $l->company ?: $l->name }}</div><div class="t-sub">{{ $l->reference }}{{ $l->company ? ' · '.$l->name : '' }}{{ $l->city ? ' · '.$l->city : '' }}</div></td>
          <td>{{ $l->created_at->format('j M Y') }}</td>
          <td><span class="pa-badge is-{{ $tone }}">{{ $state }}</span></td>
          <td class="t-right">{{ isset($earned[$l->id]) ? 'R'.number_format((float) $earned[$l->id], 2) : '—' }}</td>
        </tr>
      @empty
        <tr><td colspan="4"><p class="pa-muted" style="padding:24px;text-align:center;font-size:14px">No referrals yet. <a href="{{ route('account.agent.refer') }}">Refer your first business</a>.</p></td></tr>
      @endforelse
    </tbody>
  </table></div>
  @include('account.business._pager', ['items' => $leads])
</x-agent-shell>
</x-layout>

<x-layout title="Projects · {{ $customer->name }} · Prompt Aid">
<x-business-shell active="projects" :customer="$customer" :me="$me" :people="$people">
  <h1 style="font-size:32px">Projects</h1>
  <p class="pa-muted" style="margin:6px 0 22px;max-width:640px">Work Prompt Aid is doing for {{ $customer->name }}: progress and milestones.</p>
  @php $prBadge = ['not_started' => 'is-ink', 'in_progress' => 'is-wait', 'on_hold' => 'is-stop', 'completed' => 'is-go']; @endphp
  @forelse ($projects as $pr)
    @php $pct = $pr->tasks_count ? (int) round(100 * $pr->done_count / $pr->tasks_count) : ($pr->status === 'completed' ? 100 : 0); @endphp
    <div class="pa-card pa-card-pad" style="margin-bottom:16px">
      <div class="pa-spread" style="gap:12px;flex-wrap:wrap">
        <div style="min-width:0"><div style="font-weight:700;font-size:17px">{{ $pr->name }}</div>
          <div class="pa-muted" style="font-size:13px">{{ $pr->number }}@if ($pr->start_date) · started {{ $pr->start_date->format('j M Y') }}@endif @if ($pr->due_date) · due {{ $pr->due_date->format('j M Y') }}@endif</div></div>
        <span class="pa-badge {{ $prBadge[$pr->status] ?? '' }}">{{ \App\Models\Crm\Project::STATUSES[$pr->status] ?? $pr->status }}</span>
      </div>
      <div style="margin:14px 0 4px;height:8px;background:var(--pa-line);border-radius:4px;overflow:hidden" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="Progress">
        <div style="height:100%;width:{{ $pct }}%;background:#D0211C;border-radius:4px"></div>
      </div>
      <div class="pa-muted" style="font-size:12px">{{ $pct }}% done{{ $pr->tasks_count ? ' · '.$pr->done_count.' of '.$pr->tasks_count.' tasks' : '' }}</div>
      @if ($pr->milestones->isNotEmpty())
        <div style="margin-top:14px;font-weight:600;font-size:14px">Milestones</div>
        <ul style="list-style:none;padding:0;margin:6px 0 0">
          @foreach ($pr->milestones as $m)
            <li style="display:flex;gap:10px;align-items:baseline;padding:6px 0;border-top:1px solid var(--pa-line);font-size:14px">
              <span aria-hidden="true" style="width:16px;color:{{ $m->completed_at ? '#1a7f37' : 'var(--pa-muted)' }}">{{ $m->completed_at ? '✓' : '○' }}</span>
              <span style="flex:1">{{ $m->name }}</span>
              <span class="pa-muted" style="font-size:12px">{{ $m->completed_at ? 'reached '.$m->completed_at->format('j M Y') : ($m->due_date ? 'due '.$m->due_date->format('j M Y') : '') }}</span>
            </li>
          @endforeach
        </ul>
      @endif
    </div>
  @empty
    <div class="pa-card pa-card-pad" style="text-align:center;padding:40px"><p class="pa-muted" style="margin:0">No projects yet.</p></div>
  @endforelse
</x-business-shell>
</x-layout>

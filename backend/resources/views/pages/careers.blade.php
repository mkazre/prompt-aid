<x-layout title="Careers · Prompt Aid">
<section class="pa-dark">
  <div class="pa-container" style="padding-top:64px;padding-bottom:64px;max-width:900px">
    <div class="pa-row" style="margin-bottom:22px"><span class="pa-tick"></span><span class="pa-eyebrow" style="color:var(--pa-beacon)">Careers</span></div>
    <h1 style="font-size:52px;margin-bottom:20px">Work with us.</h1>
    <p style="font-size:18px;color:#B8B3A8;max-width:620px;margin:0;white-space:pre-line">{{ $intro ?: 'We are building the easiest way for South Africans to get care. Come and help.' }}</p>
  </div>
</section>
<div class="pa-container" style="padding-top:48px;padding-bottom:80px;max-width:900px">
  <h2 style="margin-bottom:20px">Open positions</h2>
  @forelse ($vacancies as $v)
    <a href="{{ route('careers.show', $v->slug) }}" style="display:block;border-top:1px solid var(--pa-line);padding:20px 0;color:inherit;text-decoration:none">
      <div style="display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap;align-items:baseline">
        <div style="font-size:18px;font-weight:700">{{ $v->title }}</div>
        <span class="pa-btn-ghost pa-btn-sm">View and apply</span>
      </div>
      <div style="font-size:14px;color:var(--pa-ink-soft);margin-top:6px">
        {{ collect([$v->department?->name, $v->location, \App\Models\Accounting\Employee::EMPLOYMENT_TYPES[$v->employment_type] ?? null, $v->show_salary ? $v->salaryText() : null])->filter()->implode(' · ') }}
      </div>
      @if ($v->closing_date)<div style="font-size:13px;color:var(--pa-muted);margin-top:4px">Closes {{ $v->closing_date->format('j F Y') }}</div>@endif
    </a>
  @empty
    <div class="pa-note">There are no open positions right now. Please check again soon.</div>
  @endforelse
  <p style="font-size:13px;color:var(--pa-muted);margin-top:32px">We only ask for what we need to consider your application. See our <a href="{{ route('legal-popia') }}">POPIA notice</a>.</p>
</div>
</x-layout>

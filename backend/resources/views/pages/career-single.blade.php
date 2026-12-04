<x-layout title="{{ $v->title }} · Careers · Prompt Aid">
@php $months = (int) (\App\Models\Accounting\AccountingSetting::current()->applicant_retention_months ?: 12); @endphp
<section class="pa-dark">
  <div class="pa-container" style="padding-top:56px;padding-bottom:56px;max-width:1000px">
    <div class="pa-row" style="margin-bottom:18px"><span class="pa-tick"></span><a class="pa-eyebrow" style="color:var(--pa-beacon)" href="{{ route('careers.index') }}">Careers</a></div>
    <h1 style="font-size:44px;margin-bottom:14px">{{ $v->title }}</h1>
    <p style="font-size:16px;color:#B8B3A8;margin:0">
      {{ collect([$v->department?->name, $v->location, \App\Models\Accounting\Employee::EMPLOYMENT_TYPES[$v->employment_type] ?? null, $v->show_salary ? $v->salaryText() : null, $v->closing_date ? 'Closes '.$v->closing_date->format('j F Y') : null])->filter()->implode(' · ') }}
    </p>
  </div>
</section>
<div class="pa-container" style="padding-top:40px;padding-bottom:80px;max-width:1000px">
  <div style="display:grid;grid-template-columns:minmax(0,1fr) 400px;gap:40px;align-items:start" class="pa-career-grid">
    <div>
      @if ($v->description)
        <h2 style="margin-bottom:12px">About the role</h2>
        <div style="white-space:pre-line;font-size:15px;color:var(--pa-ink-soft);margin-bottom:28px">{{ $v->description }}</div>
      @endif
      @if ($v->requirements)
        <h2 style="margin-bottom:12px">What you need</h2>
        <div style="white-space:pre-line;font-size:15px;color:var(--pa-ink-soft);margin-bottom:28px">{{ $v->requirements }}</div>
      @endif
      @if ($v->ee_preference)
        <div class="pa-note" style="font-size:13px">We are an equal-opportunity employer. In line with our employment equity plan, preference may be given to candidates from designated groups.</div>
      @endif
    </div>
    <div class="pa-pop" style="padding:26px">
      @if (session('applied'))
        <div class="pa-note" style="border-color:var(--pa-go);color:var(--pa-go)">
          {{ session('applied') === 'updated' ? 'We already had your application, so we updated it with these details.' : 'Thank you, your application has been sent. We will be in touch if you are shortlisted.' }}
        </div>
      @elseif (! $open)
        <h3 style="margin-bottom:8px">Applications closed</h3>
        <p style="font-size:14px;color:var(--pa-ink-soft)">This position is no longer taking applications. <a href="{{ route('careers.index') }}">See open positions</a>.</p>
      @else
        <h3 style="margin-bottom:16px">Apply for this position</h3>
        @if ($errors->any())
          <div class="pa-note" style="margin-bottom:14px;border-color:var(--pa-signal);color:var(--pa-signal)">{{ $errors->first() }}</div>
        @endif
        <form method="POST" action="{{ route('careers.apply', $v->slug) }}" enctype="multipart/form-data">
          @csrf
          <div style="position:absolute;left:-9999px" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
            <div class="pa-formrow"><label class="pa-label">First name</label><input class="pa-field" name="first_name" required maxlength="80" value="{{ old('first_name') }}"></div>
            <div class="pa-formrow"><label class="pa-label">Surname</label><input class="pa-field" name="last_name" required maxlength="80" value="{{ old('last_name') }}"></div>
          </div>
          <div class="pa-formrow"><label class="pa-label">Email</label><input class="pa-field" type="email" name="email" required value="{{ old('email') }}"></div>
          <div class="pa-formrow"><label class="pa-label">Mobile</label><input class="pa-field" name="phone" required value="{{ old('phone') }}" placeholder="082 000 0000"></div>
          <div class="pa-formrow"><label class="pa-label">Where do you live?</label><input class="pa-field" name="location" value="{{ old('location') }}" placeholder="Town or suburb"></div>
          <div class="pa-formrow"><label class="pa-label">Current job title and employer</label>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px"><input class="pa-field" name="current_title" value="{{ old('current_title') }}" placeholder="Job title"><input class="pa-field" name="current_employer" value="{{ old('current_employer') }}" placeholder="Employer"></div></div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
            <div class="pa-formrow"><label class="pa-label">Notice period</label><input class="pa-field" name="notice_period" value="{{ old('notice_period') }}" placeholder="e.g. 1 month"></div>
            <div class="pa-formrow"><label class="pa-label">Expected salary (R / month)</label><input class="pa-field" type="number" min="0" step="100" name="expected_salary" value="{{ old('expected_salary') }}"></div>
          </div>
          <div class="pa-formrow"><label class="pa-label">CV (PDF or Word, up to 5 MB)</label><input class="pa-field" type="file" name="cv" required accept=".pdf,.doc,.docx"></div>
          <div class="pa-formrow"><label class="pa-label">Cover note (optional)</label><textarea class="pa-field" name="cover_letter" rows="4" maxlength="5000">{{ old('cover_letter') }}</textarea></div>
          <details style="margin:6px 0 14px;font-size:13px">
            <summary style="cursor:pointer;color:var(--pa-ink-soft)">Employment equity information (optional)</summary>
            <p style="color:var(--pa-muted);margin:8px 0">Voluntary. Used only for our employment equity reporting and never to exclude you.</p>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
              <select class="pa-field" name="gender"><option value="">Gender: prefer not to say</option>@foreach (['female' => 'Female', 'male' => 'Male', 'other' => 'Other'] as $k => $l)<option value="{{ $k }}" @selected(old('gender') === $k)>{{ $l }}</option>@endforeach</select>
              <select class="pa-field" name="race"><option value="">Race: prefer not to say</option>@foreach (['african' => 'African', 'coloured' => 'Coloured', 'indian' => 'Indian', 'white' => 'White', 'other' => 'Other'] as $k => $l)<option value="{{ $k }}" @selected(old('race') === $k)>{{ $l }}</option>@endforeach</select>
            </div>
            <label class="pa-check" style="margin-top:8px"><input type="checkbox" name="has_disability" value="1" @checked(old('has_disability')) style="margin-right:6px">I have a disability</label>
          </details>
          <label class="pa-check"><input type="checkbox" name="popia_consent" value="1" required style="margin-right:6px">I agree that Prompt Aid may process my information to consider this application, and keep it for up to {{ $months }} months if I am not appointed (<a href="{{ route('legal-popia') }}">POPIA notice</a>).</label>
          <button type="submit" class="pa-btn pa-btn-block pa-btn-lg" style="margin-top:16px">Send application</button>
        </form>
      @endif
    </div>
  </div>
</div>
<style>@media (max-width:860px){.pa-career-grid{grid-template-columns:1fr!important}}</style>
</x-layout>

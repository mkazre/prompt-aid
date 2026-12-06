<x-layout title="Refer a business · Agent portal · Prompt Aid">
<x-agent-shell active="refer" :agent="$agent">
  <h1 style="font-size:32px">Refer a business</h1>
  <p class="pa-muted" style="margin:6px 0 22px;max-width:640px">Tell us who to contact. The referral is registered to you straight away; when the business signs up and pays, you earn commission.</p>
  <div class="pa-card pa-card-pad" style="max-width:720px">
    @if ($errors->any())
      <div class="pa-note" style="margin-bottom:14px;border-color:var(--pa-signal);color:var(--pa-signal)">{{ $errors->first() }}</div>
    @endif
    <form method="POST" action="{{ route('account.agent.refer.store') }}" data-pa-once>
      @csrf
      <div class="pa-formrow"><label class="pa-label" for="ag-company">Business name</label><input class="pa-field" id="ag-company" name="company" required maxlength="160" value="{{ old('company') }}"></div>
      <div class="pa-formrow"><label class="pa-label" for="ag-seg">Type of business</label>
        <select class="pa-field" id="ag-seg" name="segment"><option value="">Choose…</option>@foreach ($segments as $k => $l)<option value="{{ $k }}" @selected(old('segment') === $k)>{{ $l }}</option>@endforeach</select></div>
      <div class="pa-ag-2">
        <div class="pa-formrow"><label class="pa-label" for="ag-name">Person to speak to</label><input class="pa-field" id="ag-name" name="name" required maxlength="120" value="{{ old('name') }}"></div>
        <div class="pa-formrow"><label class="pa-label" for="ag-title">Their position</label><input class="pa-field" id="ag-title" name="title" maxlength="80" value="{{ old('title') }}" placeholder="e.g. Practice manager"></div>
      </div>
      <div class="pa-ag-2">
        <div class="pa-formrow"><label class="pa-label" for="ag-email">Their email</label><input class="pa-field" id="ag-email" type="email" name="email" maxlength="190" value="{{ old('email') }}"></div>
        <div class="pa-formrow"><label class="pa-label" for="ag-phone">Their phone</label><input class="pa-field" id="ag-phone" name="phone" maxlength="30" value="{{ old('phone') }}" placeholder="011 000 0000"></div>
      </div>
      <div class="pa-ag-2">
        <div class="pa-formrow"><label class="pa-label" for="ag-city">Town / city</label><input class="pa-field" id="ag-city" name="city" maxlength="80" value="{{ old('city') }}"></div>
        <div class="pa-formrow"><label class="pa-label" for="ag-prov">Province</label>
          <select class="pa-field" id="ag-prov" name="province"><option value="">Choose…</option>@foreach ($provinces as $k => $l)<option value="{{ $k }}" @selected(old('province') === $k)>{{ $l }}</option>@endforeach</select></div>
      </div>
      <div class="pa-formrow"><label class="pa-label" for="ag-notes">What are they interested in? (optional)</label><textarea class="pa-field" id="ag-notes" name="notes" rows="4" maxlength="3000" placeholder="e.g. online bookings for 3 doctors, best time to call">{{ old('notes') }}</textarea></div>
      <label class="pa-check"><input type="checkbox" name="consent" value="1" required @checked(old('consent')) style="margin-right:6px">The business agreed that Prompt Aid may contact them about this (<a href="{{ route('legal-popia') }}">POPIA notice</a>).</label>
      <button type="submit" class="pa-btn pa-btn-lg" style="margin-top:16px">Register referral</button>
    </form>
  </div>
  <style>.pa-ag-2{display:grid;grid-template-columns:1fr 1fr;gap:10px}@media (max-width:640px){.pa-ag-2{grid-template-columns:1fr}}</style>
</x-agent-shell>
</x-layout>

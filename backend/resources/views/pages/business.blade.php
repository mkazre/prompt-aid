<x-layout title="Work with Prompt Aid · For practices, pharmacies and companies">
<section class="pa-dark">
  <div class="pa-container" style="padding-top:56px;padding-bottom:56px;max-width:1000px">
    <div class="pa-row" style="margin-bottom:18px"><span class="pa-tick"></span><span class="pa-eyebrow" style="color:var(--pa-beacon)">For business</span></div>
    <h1 style="font-size:44px;margin-bottom:14px">Let's work together</h1>
    <p style="font-size:17px;color:#B8B3A8;margin:0;max-width:680px">Practices, pharmacies, labs, transport operators, employers and medical schemes: tell us what you need and our team will get back to you within one working day.</p>
  </div>
</section>
<div class="pa-container" style="padding-top:40px;padding-bottom:80px;max-width:1000px">
  <div style="display:grid;grid-template-columns:minmax(0,1fr) 460px;gap:40px;align-items:start" class="pa-biz-grid">
    <div style="font-size:15px;color:var(--pa-ink-soft)">
      <h2 style="margin-bottom:12px;color:var(--pa-ink)">What we offer</h2>
      <ul style="padding-left:20px;line-height:1.9;margin:0 0 24px">
        <li><b>Practices and clinics:</b> online bookings, virtual consults and a listing patients can find.</li>
        <li><b>Pharmacies:</b> prescription orders, delivery and click-and-collect.</li>
        <li><b>Labs and radiology:</b> referrals and results in one place.</li>
        <li><b>Transport:</b> patient shuttle trips for your fleet.</li>
        <li><b>Employers:</b> employee wellness and on-demand care for your teams.</li>
        <li><b>Medical schemes and partners:</b> integrations and member programmes.</li>
      </ul>
      <p>Joining as an individual doctor or pharmacist? <a href="{{ route('for-providers') }}">Apply as a provider</a> instead.</p>
    </div>
    <div class="pa-pop" style="padding:26px">
      @if (session('sent'))
        <div class="pa-note" style="border-color:var(--pa-go);color:var(--pa-go)">Thank you, we have your enquiry. Someone from our team will contact you soon.</div>
      @else
        <h3 style="margin-bottom:16px">Tell us about your business</h3>
        @if ($errors->any())
          <div class="pa-note" style="margin-bottom:14px;border-color:var(--pa-signal);color:var(--pa-signal)">{{ $errors->first() }}</div>
        @endif
        <form method="POST" action="{{ route('business.submit') }}">
          @csrf
          <div style="position:absolute;left:-9999px" aria-hidden="true"><label>Website <input name="website_url" tabindex="-1" autocomplete="off"></label></div>
          <div class="pa-formrow"><label class="pa-label">Business name</label><input class="pa-field" name="company" required maxlength="160" value="{{ old('company') }}"></div>
          <div class="pa-formrow"><label class="pa-label">Type of business</label>
            <select class="pa-field" name="segment" required><option value="">Choose…</option>@foreach ($segments as $k => $l)<option value="{{ $k }}" @selected(old('segment') === $k)>{{ $l }}</option>@endforeach</select></div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
            <div class="pa-formrow"><label class="pa-label">Your name</label><input class="pa-field" name="name" required maxlength="120" value="{{ old('name') }}"></div>
            <div class="pa-formrow"><label class="pa-label">Your position</label><input class="pa-field" name="title" maxlength="80" value="{{ old('title') }}"></div>
          </div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
            <div class="pa-formrow"><label class="pa-label">Email</label><input class="pa-field" type="email" name="email" required maxlength="190" value="{{ old('email') }}"></div>
            <div class="pa-formrow"><label class="pa-label">Phone</label><input class="pa-field" name="phone" required maxlength="30" value="{{ old('phone') }}" placeholder="011 000 0000"></div>
          </div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
            <div class="pa-formrow"><label class="pa-label">Town / city</label><input class="pa-field" name="city" maxlength="80" value="{{ old('city') }}"></div>
            <div class="pa-formrow"><label class="pa-label">Province</label>
              <select class="pa-field" name="province"><option value="">Choose…</option>@foreach ($provinces as $k => $l)<option value="{{ $k }}" @selected(old('province') === $k)>{{ $l }}</option>@endforeach</select></div>
          </div>
          <div class="pa-formrow"><label class="pa-label">Interested in</label><input class="pa-field" name="interest" maxlength="120" value="{{ old('interest') }}" placeholder="e.g. online bookings for 3 doctors"></div>
          <div class="pa-formrow"><label class="pa-label">Anything else? (optional)</label><textarea class="pa-field" name="message" rows="4" maxlength="3000">{{ old('message') }}</textarea></div>
          <label class="pa-check"><input type="checkbox" name="consent" value="1" required style="margin-right:6px">I agree that Prompt Aid may contact me about this enquiry and keep these details for that purpose (<a href="{{ route('legal-popia') }}">POPIA notice</a>).</label>
          <button type="submit" class="pa-btn pa-btn-block pa-btn-lg" style="margin-top:16px">Send enquiry</button>
        </form>
      @endif
    </div>
  </div>
</div>
<style>@media (max-width:860px){.pa-biz-grid{grid-template-columns:1fr!important}}</style>
</x-layout>

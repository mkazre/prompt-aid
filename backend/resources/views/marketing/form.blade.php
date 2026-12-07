<x-layout :title="$f->title.' · Prompt Aid'">
<div class="pa-container" style="padding-top:56px;padding-bottom:80px;max-width:640px">
  <div class="pa-row" style="margin-bottom:14px"><span class="pa-tick"></span><span class="pa-eyebrow">Prompt Aid for business</span></div>
  @if (! empty($thanks))
    <h1 style="font-size:30px;margin-bottom:10px">Thank you</h1>
    <p class="pa-muted" style="font-size:16px;white-space:pre-line">{{ $f->thank_you ?: 'We have your details and someone from our team will be in touch soon.' }}</p>
    <p style="margin-top:22px"><a class="pa-btn" href="{{ url('/') }}">Back to Prompt Aid</a></p>
  @else
    <h1 style="font-size:30px;margin-bottom:10px">{{ $f->title }}</h1>
    @if ($f->intro)<p class="pa-muted" style="margin-bottom:24px;font-size:16px;white-space:pre-line">{{ $f->intro }}</p>@endif
    <form method="POST" action="{{ route('mkt.form.store', $f->slug) }}" class="pa-pop" style="padding:28px" data-pa-once>
      @csrf
      @if ($errors->any())<div class="pa-note" style="margin-bottom:16px;border-color:var(--pa-signal);color:var(--pa-signal)">{{ $errors->first() }}</div>@endif
      <div style="position:absolute;left:-9999px" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>
      <div class="pa-formrow"><label class="pa-label" for="mf-name">Your name</label><input class="pa-field" id="mf-name" name="name" required maxlength="120" value="{{ old('name') }}" autocomplete="name"></div>
      <div class="pa-formrow"><label class="pa-label" for="mf-company">Business / practice name</label><input class="pa-field" id="mf-company" name="company" required maxlength="160" value="{{ old('company') }}" autocomplete="organization"></div>
      @if ($f->shows('title'))
        <div class="pa-formrow"><label class="pa-label" for="mf-title">Your position</label><input class="pa-field" id="mf-title" name="title" maxlength="80" value="{{ old('title') }}" placeholder="e.g. Practice manager"></div>
      @endif
      <div class="pa-formrow"><label class="pa-label" for="mf-email">Email</label><input class="pa-field" id="mf-email" type="email" name="email" required maxlength="190" value="{{ old('email') }}" autocomplete="email"></div>
      @if ($f->shows('phone'))
        <div class="pa-formrow"><label class="pa-label" for="mf-phone">Phone</label><input class="pa-field" id="mf-phone" name="phone" maxlength="30" value="{{ old('phone') }}" autocomplete="tel"></div>
      @endif
      @if ($f->shows('segment'))
        <div class="pa-formrow"><label class="pa-label" for="mf-seg">Type of business</label>
          <select class="pa-field" id="mf-seg" name="segment"><option value="">Choose…</option>@foreach ($segments as $k => $l)<option value="{{ $k }}" @selected(old('segment', $f->default_segment) === $k)>{{ $l }}</option>@endforeach</select></div>
      @endif
      @if ($f->shows('city'))
        <div class="pa-formrow"><label class="pa-label" for="mf-city">Town / city</label><input class="pa-field" id="mf-city" name="city" maxlength="80" value="{{ old('city') }}"></div>
      @endif
      @if ($f->shows('province'))
        <div class="pa-formrow"><label class="pa-label" for="mf-prov">Province</label>
          <select class="pa-field" id="mf-prov" name="province"><option value="">Choose…</option>@foreach ($provinces as $k => $l)<option value="{{ $k }}" @selected(old('province') === $k)>{{ $l }}</option>@endforeach</select></div>
      @endif
      @if ($f->shows('message'))
        <div class="pa-formrow"><label class="pa-label" for="mf-msg">Message (optional)</label><textarea class="pa-field" id="mf-msg" name="message" rows="4" maxlength="3000">{{ old('message') }}</textarea></div>
      @endif
      <label class="pa-check" style="display:block;margin-bottom:16px"><input type="checkbox" name="consent" value="1" required @checked(old('consent')) style="margin-right:6px">Prompt Aid may contact me about its services by email and phone. I can unsubscribe at any time (<a href="{{ route('legal-popia') }}">POPIA notice</a>).</label>
      <button type="submit" class="pa-btn pa-btn-block">{{ $f->button_label ?: 'Send' }}</button>
    </form>
  @endif
</div>
</x-layout>

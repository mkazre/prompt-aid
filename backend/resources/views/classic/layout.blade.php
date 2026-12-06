<!DOCTYPE html>
<html lang="en-ZA">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>{{ $title ?? 'Prompt Aid — Find a doctor, connect virtually and get a lift' }}</title>
<meta name="csrf-token" content="{{ csrf_token() }}">
@php
    $themeColors = \App\Models\ThemeSetting::get('colors', []);
    $themeShape = \App\Models\ThemeSetting::get('shape', []);
    $themeBrand = \App\Models\ThemeSetting::get('brand', []);
    $logoUrl = ! empty($themeBrand['logo']) ? \Illuminate\Support\Facades\Storage::disk('public')->url($themeBrand['logo']) : asset('assets/img/logo.png');
    $faviconUrl = ! empty($themeBrand['favicon']) ? \Illuminate\Support\Facades\Storage::disk('public')->url($themeBrand['favicon']) : asset('assets/img/favicon.ico');
@endphp
<link rel="icon" href="{{ $faviconUrl }}" />
<link rel="stylesheet" href="{{ asset('assets/css/promptaid.css') }}" />
@php $a11yToolbar = \App\Filament\Pages\FeatureSettings::a11yToolbarOn(); @endphp
@if ($a11yToolbar)
<link rel="stylesheet" href="{{ asset('assets/css/pa-a11y.css') }}" />
<script src="{{ asset('assets/js/pa-a11y.js') }}"></script>
@endif
<link rel="stylesheet" href="{{ asset('assets/css/pa-support.css') }}" />
@if ($themeColors || $themeShape)
<style>
  :root{
    @if(!empty($themeColors['signal'])) --pa-signal:{{ $themeColors['signal'] }}; @endif
    @if(!empty($themeColors['beacon'])) --pa-beacon:{{ $themeColors['beacon'] }}; @endif
    @if(!empty($themeColors['ink'])) --pa-ink:{{ $themeColors['ink'] }}; @endif
    @if(!empty($themeColors['paper'])) --pa-paper:{{ $themeColors['paper'] }}; @endif
    @if(!empty($themeShape['container_width'])) --pa-container:{{ (int) $themeShape['container_width'] }}px; @endif
    @if(!empty($themeShape['radius'])) --pa-radius:{{ (int) $themeShape['radius'] }}px; @endif
  }
</style>
@endif
@stack('meta')
@include('partials.map-config')
</head>
<body data-pa-root="{{ url('/') }}"{{ isset($noTriage) && $noTriage ? ' data-pa-no-triage' : '' }}>
@include('partials.support.announcements')
<div class="pa-alertbar"><div class="inner">
  <span class="pa-row"><span class="pa-blip"></span>24-hour emergency line <strong style="color:var(--pa-beacon)">{{ \App\Models\Setting::get('support_phone', '0800 776 678') }}</strong></span>
  <span class="pa-row" style="gap:22px;color:#A9A49A">
    <span>Claims submitted to your scheme for you</span>
    <a href="{{ route('for-providers') }}">List your practice</a>
    @if ($a11yToolbar)
    {{-- Accessibility toolbar (public/assets/js/pa-a11y.js); admin toggle: Staff → System → Features. --}}
    <span class="pa-a11y" data-pa-a11y>
      <button type="button" class="pa-a11y-btn" aria-expanded="false" aria-controls="pa-a11y-panel" title="Accessibility options">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="4.5" r="1.8"/><path d="M5 8.5l7 1.5 7-1.5M12 10v5M9 21l3-6 3 6"/></svg>
        <span>Accessibility</span>
      </button>
      <span class="pa-a11y-panel" id="pa-a11y-panel" role="dialog" aria-label="Accessibility options" hidden>
        <h2>Accessibility</h2>
        <span class="pa-a11y-row"><span>Text size</span><span class="pa-a11y-steps" role="group" aria-label="Text size">
          <button type="button" data-pa-a11y-text="0" aria-label="Normal text size">A</button>
          <button type="button" data-pa-a11y-text="1" aria-label="Larger text" style="font-size:15px">A+</button>
          <button type="button" data-pa-a11y-text="2" aria-label="Even larger text" style="font-size:17px">A++</button>
          <button type="button" data-pa-a11y-text="3" aria-label="Largest text" style="font-size:19px">A+++</button>
        </span></span>
        <span class="pa-a11y-row"><span>High contrast</span><button type="button" data-pa-a11y-toggle="contrast" aria-pressed="false">Off</button></span>
        <span class="pa-a11y-row"><span>Underline links</span><button type="button" data-pa-a11y-toggle="links" aria-pressed="false">Off</button></span>
        <span class="pa-a11y-row"><span>Reduce motion</span><button type="button" data-pa-a11y-toggle="motion" aria-pressed="false">Off</button></span>
        <button type="button" class="pa-a11y-reset" data-pa-a11y-reset>Reset to default</button>
      </span>
    </span>
    @endif
  </span>
</div></div>

<header class="pa-header"><div class="inner">
  <a class="logo" href="{{ url('/') }}"><img src="{{ $logoUrl }}" alt="Prompt Aid" /></a>
  <button type="button" class="pa-nav-toggle" id="pa-nav-toggle" aria-label="Menu" aria-expanded="false" aria-controls="pa-nav">
    <span></span><span></span><span></span>
  </button>
  <nav class="pa-nav" id="pa-nav">
    @php
      $headerLinks = array_values(array_filter(\App\Models\Menu::tree('header'), fn ($l) => \App\Support\Features::allowsLink($l['route'] ?? null, $l['url'] ?? null)));
      $featOn = \App\Support\Features::all();
    @endphp
    @forelse ($headerLinks as $link)
      <a href="{{ $link['route'] && \Illuminate\Support\Facades\Route::has($link['route']) ? route($link['route']) : ($link['url'] ?? '#') }}" target="{{ $link['target'] ?? '_self' }}">{{ $link['label'] }}</a>
    @empty
      <a href="{{ route('doctors.index') }}" class="{{ request()->routeIs('doctors.*') ? 'is-on' : '' }}">Find care</a>
      @if ($featOn['shop'])<a href="{{ route('shop.index') }}" class="{{ request()->routeIs('shop.*', 'pharmacies.*') ? 'is-on' : '' }}">Pharmacy</a>@endif
      @if ($featOn['labs'])
      <a href="{{ route('radiology.index') }}" class="{{ request()->routeIs('radiology.*') ? 'is-on' : '' }}">Radiology</a>
      <a href="{{ route('laboratories.index') }}" class="{{ request()->routeIs('laboratories.*', 'labs.*') ? 'is-on' : '' }}">Laboratory</a>
      @endif
      @if ($featOn['shuttle'])<a href="{{ route('shuttle') }}" class="{{ request()->routeIs('shuttle') ? 'is-on' : '' }}">Shuttle</a>@endif
      <a href="{{ route('how-it-works') }}" class="{{ request()->routeIs('how-it-works') ? 'is-on' : '' }}">How it works</a>
      <a href="{{ route('about') }}" class="{{ request()->routeIs('about') ? 'is-on' : '' }}">About</a>
    @endforelse
  </nav>
  <div class="actions">
    @auth
      @php
        try {
            $layoutUnread = \App\Models\UserNotification::query()->where('user_id', auth()->id())->whereNull('read_at')->count();
        } catch (\Throwable $e) {
            $layoutUnread = 0;
        }
      @endphp
      <a class="pa-bell" data-pa-alerts="{{ route('account.notifications.poll') }}" data-pa-alerts-count="{{ $layoutUnread }}" href="{{ route('account.notifications') }}" aria-label="Notifications{{ $layoutUnread ? ' ('.$layoutUnread.' unread)' : '' }}" title="Notifications">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 10-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 01-3.46 0"/></svg>
        @if ($layoutUnread > 0)<span class="pa-bell-count">{{ $layoutUnread > 99 ? '99+' : $layoutUnread }}</span>@endif
      </a>
      <a class="pa-btn-ghost" href="{{ route('dashboard') }}">My account</a>
      <form method="POST" action="{{ route('logout') }}" style="display:inline">
        @csrf
        <button class="pa-btn-ghost" type="submit">Log out</button>
      </form>
    @else
      <a class="pa-btn-ghost" href="{{ route('login') }}">Log in</a>
    @endauth
    {{-- Opens the PromptAid Emergency Scale popup (public/assets/js/promptaid.js). --}}
    <a class="pa-btn" href="{{ route('emergency') }}" data-pa-open-triage>Emergency</a>
  </div>
</div></header>

{{ $slot }}

<footer class="pa-footer"><div class="inner">
  <div>
    <img src="{{ $logoUrl }}" alt="Prompt Aid" />
    <p style="font-size:14px;color:var(--pa-muted);max-width:300px">Doctors, pharmacies, labs and specialists — with a medical shuttle to get you there and home.</p>
    <div style="font-size:13px;color:var(--pa-muted)">{{ \App\Models\Setting::get('support_phone', '0800 776 678') }} · {{ \App\Models\Setting::get('support_email', 'help@promptaid.health') }}</div>
    @include('partials.app-download-badges')
  </div>
  <div>
    <div class="ft">Patients</div>
    <div class="fl"><a href="{{ route('doctors.index') }}">Find a doctor</a>@if ($featOn['shop'])<a href="{{ route('shop.index') }}">Pharmacy</a>@endif
@if ($featOn['labs'])<a href="{{ route('radiology.index') }}">Radiology</a><a href="{{ route('laboratories.index') }}">Laboratory</a>@endif
@if ($featOn['video'])<a href="{{ route('virtual-consult') }}">Virtual consult</a>@endif
@if ($featOn['shuttle'])<a href="{{ route('shuttle') }}">Book a shuttle</a>@endif
<a href="{{ route('dashboard') }}">My record</a></div>
  </div>
  <div>
    <div class="ft">Providers</div>
    <div class="fl"><a href="{{ route('for-providers') }}">List your practice</a><a href="{{ route('login') }}">Provider login</a></div>
  </div>
  <div>
    <div class="ft">Company</div>
    <div class="fl"><a href="{{ route('about') }}">About</a><a href="{{ route('how-it-works') }}">How it works</a>@if ($featOn['topic'])<a href="{{ route('topic.show') }}">Topic of the month</a>@endif
@if ($featOn['testimonials'])<a href="{{ route('testimonials.create') }}">Submit a testimonial</a>@endif
@if (\Illuminate\Support\Facades\Route::has('careers.index'))<a href="{{ route('careers.index') }}">Careers</a>@endif @if (\Illuminate\Support\Facades\Route::has('business'))<a href="{{ route('business') }}">For business</a>@endif<a href="{{ route('help') }}">Help centre</a><a href="{{ route('contact') }}">Contact</a><a href="{{ route('legal-popia') }}">POPIA notice</a></div>
  </div>
</div>
@include('partials.support.newsletter')
<div class="legal"><div class="inner2">
  <span>&copy; {{ date('Y') }} Prompt Aid (Pty) Ltd. Registered with the HPCSA and SAPC.</span>
  <span><a href="{{ route('legal-popia') }}">POPIA</a> · <a href="{{ route('terms') }}">Terms</a> · <a href="{{ route('privacy') }}">Privacy</a></span>
</div>
@php
  $footerIo = null;
  try {
      $footerIo = \App\Support\PrivacySettings::bool('privacy_io_show_in_footer') ? \App\Support\PrivacySettings::informationOfficer() : null;
  } catch (\Throwable $e) {
      $footerIo = null;
  }
@endphp
@if ($footerIo)
<div class="inner2 pa-footer-io">Information Officer: {{ $footerIo['name'] }}@if ($footerIo['email']) · <a href="mailto:{{ $footerIo['email'] }}">{{ $footerIo['email'] }}</a>@endif @if ($footerIo['phone']) · {{ $footerIo['phone'] }}@endif</div>
@endif
</div>
</footer>
@include('privacy.partials.cookie-notice')
@include('partials.support.whatsapp-fab')
@php
  $layoutEmergencyContactsForJs = \App\Models\EmergencyContact::activeOrdered()
    ->map(fn ($c) => ['label' => $c->label, 'phone' => $c->phone, 'tel' => $c->tel_url, 'isPrimary' => (bool) $c->is_primary])
    ->values();
@endphp
<script>window.PromptAidEmergencyContacts = @json($layoutEmergencyContactsForJs);</script>
<script>window.PromptAidConfig = @json(\App\Support\SiteLinks::forJs());</script>
<script>
(function () {
  'use strict';
  var toggle = document.getElementById('pa-nav-toggle');
  var nav = document.getElementById('pa-nav');
  if (!toggle || !nav) return;
  toggle.addEventListener('click', function () {
    var open = nav.classList.toggle('is-open');
    toggle.classList.toggle('is-open', open);
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
  nav.addEventListener('click', function (e) {
    if (e.target.tagName === 'A') {
      nav.classList.remove('is-open');
      toggle.classList.remove('is-open');
      toggle.setAttribute('aria-expanded', 'false');
    }
  });
})();
</script>
<script src="{{ asset('assets/js/promptaid.js') }}"></script>
<script src="{{ asset('assets/js/pa-support.js') }}" defer></script>
@auth<script src="{{ asset('assets/js/pa-alerts.js') }}" defer></script>@endauth
@if (auth()->user()?->isPatient())
@php
  // "Dr X is calling you" — incoming video consult on any page (logic: assets/js/pa-consult-ring.js).
  $paRingCfg = [
      'ringUrl' => route('account.consult-ring'),
      'answerUrl' => url('/account/consults/__ID__/ring/answer'),
      'declineUrl' => url('/account/consults/__ID__/ring/decline'),
      'soundUrl' => asset('assets/sounds/request-alert.mp3'),
      'csrf' => csrf_token(),
  ];
@endphp
<script>window.PA_RING = @json($paRingCfg);</script>
<script src="{{ asset('assets/js/pa-consult-ring.js') }}?v=2" defer></script>
{{-- "Your practice is calling you" (orange practice call) on any page. --}}
@include('practice-calls.ring-poller')
@endif
@stack('scripts')
</body>
</html>

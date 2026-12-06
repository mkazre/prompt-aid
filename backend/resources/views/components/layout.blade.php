@if (! \App\Support\SiteTheme::premium())
@include('classic.layout')
@else
{{-- Premium website shell (2026). The classic design is resources/views/classic/layout.blade.php;
     switch at /staff → Site → Theme → Website design. --}}
<!DOCTYPE html>
<html lang="en-ZA">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>{{ $title ?? 'Prompt Aid — Find a doctor, connect virtually and get a lift' }}</title>
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#0A1F4D">
@php
    $themeColors = \App\Models\ThemeSetting::get('colors', []);
    $themeShape = \App\Models\ThemeSetting::get('shape', []);
    $themeBrand = \App\Models\ThemeSetting::get('brand', []);
    $logoUrl = ! empty($themeBrand['logo']) ? \Illuminate\Support\Facades\Storage::disk('public')->url($themeBrand['logo']) : asset('assets/img/logo.png');
    $faviconUrl = ! empty($themeBrand['favicon']) ? \Illuminate\Support\Facades\Storage::disk('public')->url($themeBrand['favicon']) : asset('assets/img/favicon.ico');
    $a11yToolbar = \App\Filament\Pages\FeatureSettings::a11yToolbarOn();
    $featOn = \App\Support\Features::all();
    $supportPhone = \App\Models\Setting::get('support_phone', '0800 776 678');
    $supportEmail = \App\Models\Setting::get('support_email', 'help@promptaid.health');
    $care = array_values(array_filter(\App\Support\SiteNav::care(), fn ($c) => $c['in_menu']));
    $searchTargets = \App\Support\SiteNav::searchTargets();
    $searchKey = request()->routeIs('clinics.*') ? 'clinics' : (request()->routeIs('pharmacies.*') ? 'pharmacies' : (request()->routeIs('shop.*') ? 'shop' : (request()->routeIs('laboratories.*', 'labs.*') ? 'laboratories' : (request()->routeIs('radiology.*') ? 'radiology' : (request()->routeIs('allied.*') ? 'allied' : 'doctors')))));
    if (! isset($searchTargets[$searchKey])) { $searchKey = array_key_first($searchTargets); }
    $headerLinks = array_values(array_filter(\App\Models\Menu::tree('header'), fn ($l) => \App\Support\Features::allowsLink($l['route'] ?? null, $l['url'] ?? null)));
    $ico = fn (string $n, string $cls = '') => svg($n, $cls)->toHtml();
@endphp
<link rel="icon" href="{{ $faviconUrl }}" />
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="{{ asset('assets/css/promptaid.css') }}" />
<link rel="stylesheet" href="{{ asset('assets/css/pa-site.css') }}?v={{ @filemtime(public_path('assets/css/pa-site.css')) }}" />
@if ($a11yToolbar)
<link rel="stylesheet" href="{{ asset('assets/css/pa-a11y.css') }}" />
<script src="{{ asset('assets/js/pa-a11y.js') }}"></script>
@endif
<link rel="stylesheet" href="{{ asset('assets/css/pa-support.css') }}" />
{{-- Admin brand colours still apply; paper/ink/radius belong to the classic design only. --}}
@if (! empty($themeColors['signal']) || ! empty($themeColors['beacon']) || ! empty($themeShape['container_width']))
<style>
  :root{
    @if(!empty($themeColors['signal'])) --pa-signal:{{ $themeColors['signal'] }}; @endif
    @if(!empty($themeColors['beacon'])) --pa-beacon:{{ $themeColors['beacon'] }}; @endif
    @if(!empty($themeShape['container_width'])) --pa-container:{{ max(1100, (int) $themeShape['container_width']) }}px; @endif
  }
</style>
@endif
<script>(function(){var r=document.documentElement;var m=window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches;if(!m){r.classList.add('pa-motion');}})();</script>
@stack('meta')
@include('partials.map-config')
</head>
<body data-pa-root="{{ url('/') }}"{{ isset($noTriage) && $noTriage ? ' data-pa-no-triage' : '' }} class="pa-site{{ isset($paper) && $paper ? ' pa-site-paper' : '' }}">
@include('partials.support.announcements')

{{-- Top bar --}}
<div class="sx-top"><div class="inner">
  <span class="sx-pill"><span class="sx-blip"></span>24-hour emergency line <a href="tel:{{ preg_replace('/[^0-9+]/', '', $supportPhone) }}"><b>{{ $supportPhone }}</b></a></span>
  <span class="sx-pill sx-mid">{!! $ico('heroicon-o-shield-check', 'w-4') !!}<span style="display:inline-flex;align-items:center;gap:8px">Claims submitted to your medical scheme for you</span></span>
  <span class="sx-right">
    <a href="{{ route('for-providers') }}">List your practice</a>
    <a href="{{ route('help') }}">Help centre</a>
    @if ($a11yToolbar)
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

{{-- Header --}}
<header class="sx-head"><div class="inner">
  <a class="sx-logo" href="{{ url('/') }}"><img src="{{ $logoUrl }}" alt="Prompt Aid" /></a>
  @if ($searchTargets)
  <form class="sx-search" method="GET" action="{{ $searchTargets[$searchKey][1] }}" role="search" data-sx-search>
    <label class="pa-hide" for="sx-search-in">Search</label>
    <select aria-label="What to search" data-sx-search-target>
      @foreach ($searchTargets as $k => [$label, $url])
        <option value="{{ $url }}" @selected($k === $searchKey)>{{ $label }}</option>
      @endforeach
    </select>
    <span class="sep"></span>
    <input id="sx-search-in" name="search" value="{{ request()->query('search') }}" placeholder="Search a doctor, speciality, clinic or pharmacy…" autocomplete="off" />
    <button type="submit" aria-label="Search">{!! $ico('heroicon-o-magnifying-glass') !!}</button>
  </form>
  @endif
  <div class="sx-help">Need help?<b>{{ $supportPhone }}</b></div>
  <div class="sx-icons">
    @auth
      @php
        try { $layoutUnread = \App\Models\UserNotification::query()->where('user_id', auth()->id())->whereNull('read_at')->count(); } catch (\Throwable $e) { $layoutUnread = 0; }
        $meName = (string) auth()->user()->name;
      @endphp
      <a class="sx-ic pa-bell" data-pa-alerts="{{ route('account.notifications.poll') }}" data-pa-alerts-count="{{ $layoutUnread }}" href="{{ route('account.notifications') }}" aria-label="Notifications{{ $layoutUnread ? ' ('.$layoutUnread.' unread)' : '' }}" title="Notifications">
        {!! $ico('heroicon-o-bell') !!}
        @if ($layoutUnread > 0)<span class="pa-bell-count">{{ $layoutUnread > 99 ? '99+' : $layoutUnread }}</span>@endif
      </a>
      <a class="sx-acct" href="{{ route('dashboard') }}" title="My account"><span class="av">{{ \App\Support\SiteNav::initials($meName) }}</span><span class="t">My account</span></a>
      <form method="POST" action="{{ route('logout') }}" style="display:inline">@csrf<button class="sx-ic" type="submit" title="Log out" aria-label="Log out" style="border:0;background:none;cursor:pointer">{!! $ico('heroicon-o-arrow-right-on-rectangle') !!}</button></form>
    @else
      <a class="sx-acct" href="{{ route('login') }}"><span class="av">{!! $ico('heroicon-o-user', 'w-4') !!}</span><span class="t">Log in</span></a>
    @endauth
    <button type="button" class="sx-burger" data-sx-burger aria-label="Menu" aria-expanded="false" aria-controls="sx-nav"><span></span><span></span><span></span></button>
  </div>
</div></header>

{{-- Navigation bar --}}
<nav class="sx-nav" id="sx-nav" data-sx-nav aria-label="Main"><div class="inner">
  @if ($care)
  <div class="sx-cat" data-sx-cat>
    <button type="button" aria-expanded="false">{!! $ico('heroicon-o-bars-3') !!}Find care{!! $ico('heroicon-o-chevron-down', 'chev') !!}</button>
    <div class="sx-catmenu">
      @foreach ($care as $c)
        <a href="{{ $c['url'] }}"><span class="ic" style="background:{{ $c['grad'] }}">{!! $ico($c['icon']) !!}</span><span>{{ $c['label'] }}<small>{{ \Illuminate\Support\Str::limit($c['desc'], 48) }}</small></span></a>
      @endforeach
    </div>
  </div>
  @endif
  <div class="sx-links">
    @forelse ($headerLinks as $link)
      @php $href = $link['route'] && \Illuminate\Support\Facades\Route::has($link['route']) ? route($link['route']) : ($link['url'] ?? '#'); @endphp
      <a href="{{ $href }}" target="{{ $link['target'] ?? '_self' }}" class="{{ ($link['route'] ?? null) && request()->routeIs($link['route']) ? 'is-on' : '' }}">{{ $link['label'] }}</a>
    @empty
      <a href="{{ url('/') }}" class="{{ request()->routeIs('home') ? 'is-on' : '' }}">Home</a>
      <a href="{{ route('doctors.index') }}" class="{{ request()->routeIs('doctors.*', 'care.*', 'specialists.*') ? 'is-on' : '' }}">Doctors</a>
      @if ($featOn['shop'])<a href="{{ route('shop.index') }}" class="{{ request()->routeIs('shop.*', 'pharmacies.*') ? 'is-on' : '' }}">Pharmacy</a>@endif
      @if ($featOn['labs'])<a href="{{ route('laboratories.index') }}" class="{{ request()->routeIs('laboratories.*', 'labs.*', 'radiology.*') ? 'is-on' : '' }}">Labs &amp; scans</a>@endif
      @if ($featOn['shuttle'])<a href="{{ route('shuttle') }}" class="{{ request()->routeIs('shuttle') ? 'is-on' : '' }}">Shuttle</a>@endif
      @if (($featOn['articles'] ?? false) && \Illuminate\Support\Facades\Route::has('health-articles.index'))<a href="{{ route('health-articles.index') }}" class="{{ request()->routeIs('health-articles.*') ? 'is-on' : '' }}">Health articles</a>@endif
      <a href="{{ route('how-it-works') }}" class="{{ request()->routeIs('how-it-works') ? 'is-on' : '' }}">How it works</a>
      <a href="{{ route('about') }}" class="{{ request()->routeIs('about') ? 'is-on' : '' }}">About</a>
    @endforelse
  </div>
  {{-- Opens the PromptAid Emergency Scale popup (public/assets/js/promptaid.js). --}}
  <a class="sx-cta" href="{{ route('emergency') }}" data-pa-open-triage><span class="sx-dot"></span>Emergency? Get help now</a>
</div></nav>

{{ $slot }}

{{-- Assurances + footer --}}
<section class="sx-assure" aria-label="Why patients trust Prompt Aid"><div class="inner">
  <div class="it" data-reveal>{!! $ico('heroicon-o-check-badge') !!}<div><b>Verified practitioners</b><small>Registrations checked before listing</small></div></div>
  <div class="it" data-reveal style="--d:.08s">{!! $ico('heroicon-o-document-check') !!}<div><b>Billed to your scheme</b><small>We submit the claim for you</small></div></div>
  <div class="it" data-reveal style="--d:.16s">{!! $ico('heroicon-o-phone-arrow-down-left') !!}<div><b>24-hour emergency line</b><small>{{ $supportPhone }}</small></div></div>
  <div class="it" data-reveal style="--d:.24s">{!! $ico('heroicon-o-lock-closed') !!}<div><b>Secure &amp; POPIA-compliant</b><small>Your health data stays private</small></div></div>
</div></section>
<footer class="sx-foot">
  <div class="inner">
    <div>
      <a class="logo" href="{{ url('/') }}"><img src="{{ $logoUrl }}" alt="Prompt Aid" /></a>
      <div class="lbl">24/7 support centre</div>
      <a class="tel" href="tel:{{ preg_replace('/[^0-9+]/', '', $supportPhone) }}">{{ $supportPhone }}</a>
      <div class="lbl"><a href="mailto:{{ $supportEmail }}" style="color:#E2E8F5">{{ $supportEmail }}</a></div>
      <p style="font-size:13.5px;color:#93A3C7;margin-top:14px;max-width:300px">Doctors, pharmacies, labs and specialists, with a medical shuttle to get you there and home.</p>
    </div>
    <div>
      <h4>Patients</h4>
      <ul>
        <li><a href="{{ route('doctors.index') }}">Find a doctor</a></li>
        @if ($featOn['video'])<li><a href="{{ route('virtual-consult') }}">Virtual consult</a></li>@endif
        @if ($featOn['shop'])<li><a href="{{ route('shop.index') }}">Pharmacy</a></li>@endif
        @if ($featOn['labs'])<li><a href="{{ route('laboratories.index') }}">Laboratory</a></li><li><a href="{{ route('radiology.index') }}">Radiology</a></li>@endif
        @if ($featOn['shuttle'])<li><a href="{{ route('shuttle') }}">Book a shuttle</a></li>@endif
        <li><a href="{{ route('dashboard') }}">My record</a></li>
      </ul>
    </div>
    <div>
      <h4>Providers</h4>
      <ul>
        <li><a href="{{ route('for-providers') }}">List your practice</a></li>
        <li><a href="{{ route('login') }}">Provider login</a></li>
        @if (\Illuminate\Support\Facades\Route::has('business'))<li><a href="{{ route('business') }}">For business</a></li>@endif
      </ul>
    </div>
    <div>
      <h4>Company</h4>
      <ul>
        <li><a href="{{ route('about') }}">About</a></li>
        <li><a href="{{ route('how-it-works') }}">How it works</a></li>
        @if ($featOn['topic'])<li><a href="{{ route('topic.show') }}">Topic of the month</a></li>@endif
        @if ($featOn['testimonials'])<li><a href="{{ route('testimonials.create') }}">Submit a testimonial</a></li>@endif
        @if (\Illuminate\Support\Facades\Route::has('careers.index'))<li><a href="{{ route('careers.index') }}">Careers</a></li>@endif
        <li><a href="{{ route('help') }}">Help centre</a></li>
        <li><a href="{{ route('contact') }}">Contact</a></li>
      </ul>
    </div>
    <div>
      @include('partials.support.newsletter')
      @include('partials.app-download-badges')
    </div>
  </div>
  <div class="legal"><div class="in">
    <span>&copy; {{ date('Y') }} Prompt Aid (Pty) Ltd. Registered with the HPCSA and SAPC.</span>
    <span><a href="{{ route('legal-popia') }}">POPIA notice</a> · <a href="{{ route('terms') }}">Terms</a> · <a href="{{ route('privacy') }}">Privacy</a></span>
  </div>
  @php
    $footerIo = null;
    try { $footerIo = \App\Support\PrivacySettings::bool('privacy_io_show_in_footer') ? \App\Support\PrivacySettings::informationOfficer() : null; } catch (\Throwable $e) { $footerIo = null; }
  @endphp
  @if ($footerIo)
  <div class="pa-footer-io">Information Officer: {{ $footerIo['name'] }}@if ($footerIo['email']) · <a href="mailto:{{ $footerIo['email'] }}">{{ $footerIo['email'] }}</a>@endif @if ($footerIo['phone']) · {{ $footerIo['phone'] }}@endif</div>
  @endif
  </div>
</footer>
<button type="button" class="sx-totop" data-sx-totop aria-label="Back to top">{!! $ico('heroicon-o-arrow-up') !!}</button>
@include('privacy.partials.cookie-notice')
@include('partials.support.whatsapp-fab')
@php
  $layoutEmergencyContactsForJs = \App\Models\EmergencyContact::activeOrdered()
    ->map(fn ($c) => ['label' => $c->label, 'phone' => $c->phone, 'tel' => $c->tel_url, 'isPrimary' => (bool) $c->is_primary])
    ->values();
@endphp
<script>window.PromptAidEmergencyContacts = @json($layoutEmergencyContactsForJs);</script>
<script>window.PromptAidConfig = @json(\App\Support\SiteLinks::forJs());</script>
<script src="{{ asset('assets/js/promptaid.js') }}"></script>
<script src="{{ asset('assets/js/pa-site.js') }}?v={{ @filemtime(public_path('assets/js/pa-site.js')) }}" defer></script>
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
@include('practice-calls.ring-poller')
@endif
@stack('scripts')
</body>
</html>
@endif

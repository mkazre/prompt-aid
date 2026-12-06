@if (! \App\Support\SiteTheme::premium())
@include('classic.home')
@else
@php
  $c = \App\Support\SiteContent::get('home');
  $feat = \App\Support\Features::all();
  $em = fn ($s) => preg_replace('/\*(.+?)\*/u', '<em>$1</em>', e((string) $s));
  $plain = fn ($s) => str_replace('*', '', (string) $s);
  $ico = fn (string $n) => svg($n)->toHtml();
  $img = fn (string $n) => \App\Support\SiteTheme::img($n);
  $heroTabs = array_filter(['care' => $c['tab_care'], 'virtual' => $feat['video'] ? $c['tab_virtual'] : null, 'ride' => $feat['shuttle'] ? $c['tab_shuttle'] : null]);
  $tabIcons = ['care' => 'heroicon-o-magnifying-glass', 'virtual' => 'heroicon-o-video-camera', 'ride' => 'heroicon-o-truck'];
  $topServices = $topServices->filter(fn ($s) => $s['kind'] === 'Pharmacy' ? $feat['shop'] : $feat['labs'])->values();
  $topDoc = $topDoctors->first();

  // Slides: each only when its feature is on. Text comes from Site content → Home page.
  $slides = [[
    'key' => 'care', 'kick' => $c['eyebrow'], 'title' => $c['title'], 'text' => $c['lead'],
    'cta' => [$c['slide_care_button'] ?: 'Find a doctor', route('doctors.index')],
    'bg' => 'linear-gradient(120deg,#E3EEFF 0%,#F2F7FF 55%,#FFFFFF 100%)', 'c1' => '#93C5FD', 'c2' => '#FDE68A',
    'core' => 'linear-gradient(135deg,#E0362F,#F43F5E)', 'icon' => 'heroicon-s-heart', 'hl' => 'linear-gradient(90deg,#D0211C,#F97316)',
  ]];
  if ($feat['video']) $slides[] = ['key' => 'video', 'kick' => $c['slide_virtual_kicker'], 'title' => $c['slide_virtual_title'], 'text' => $c['slide_virtual_text'],
    'cta' => ['Start a video consult', route('virtual-consult')], 'bg' => 'linear-gradient(120deg,#FFEBD2 0%,#FFF5E8 55%,#FFFFFF 100%)', 'c1' => '#FDBA74', 'c2' => '#FDA4AF',
    'core' => 'linear-gradient(135deg,#F59E0B,#F97316)', 'icon' => 'heroicon-s-video-camera', 'hl' => 'linear-gradient(90deg,#EA580C,#D0211C)', 'k' => '#C2410C'];
  if ($feat['shuttle']) $slides[] = ['key' => 'shuttle', 'kick' => $c['slide_shuttle_kicker'], 'title' => $c['slide_shuttle_title'], 'text' => $c['slide_shuttle_text'],
    'cta' => ['Book a shuttle', route('shuttle')], 'bg' => 'linear-gradient(120deg,#E7E9FF 0%,#F3F2FF 55%,#FFFFFF 100%)', 'c1' => '#A5B4FC', 'c2' => '#7DD3FC',
    'core' => 'linear-gradient(135deg,#2563EB,#7C3AED)', 'icon' => 'heroicon-s-truck', 'hl' => 'linear-gradient(90deg,#2563EB,#7C3AED)', 'k' => '#4338CA'];
  if ($feat['shop']) $slides[] = ['key' => 'pharmacy', 'kick' => $c['slide_pharmacy_kicker'], 'title' => $c['slide_pharmacy_title'], 'text' => $c['slide_pharmacy_text'],
    'cta' => ['Shop the pharmacy', route('shop.index')], 'bg' => 'linear-gradient(120deg,#DDF7EE 0%,#F0FBF7 55%,#FFFFFF 100%)', 'c1' => '#6EE7B7', 'c2' => '#93C5FD',
    'core' => 'linear-gradient(135deg,#0D9488,#10B981)', 'icon' => 'heroicon-s-shopping-bag', 'hl' => 'linear-gradient(90deg,#0D9488,#2563EB)', 'k' => '#0F766E'];

  $benefitIcons = ['heroicon-o-signal', 'heroicon-o-bolt', 'heroicon-o-user-group', 'heroicon-o-truck', 'heroicon-o-clock', 'heroicon-o-beaker', 'heroicon-o-hand-thumb-up', 'heroicon-o-arrow-path', 'heroicon-o-chat-bubble-left-right', 'heroicon-o-book-open'];
  $benefitTones = [['#FDEEED', '#D0211C', 'linear-gradient(135deg,#E0362F,#F43F5E)'], ['#E0ECFF', '#2563EB', 'linear-gradient(135deg,#2563EB,#0EA5E9)'], ['#FFF4D6', '#B45309', 'linear-gradient(135deg,#F59E0B,#FBBF24)'], ['#DDF7EE', '#0F766E', 'linear-gradient(135deg,#0D9488,#2DD4BF)'], ['#EDE9FE', '#6D28D9', 'linear-gradient(135deg,#7C3AED,#A78BFA)']];
  $live = array_filter([
    [$stats['providers'], 'providers listed'],
    [$stats['openToday'], 'doctors open today'],
    $feat['shuttle'] ? [$stats['tripsToday'], 'shuttle trips today'] : null,
    $feat['shop'] ? [(int) $stats['scriptsThisWeek'], 'items dispensed this week'] : null,
    [$stats['schemes'], 'medical schemes billed direct'],
  ], fn ($x) => $x && (int) $x[0] > 0);
  $live = array_slice(array_values($live), 0, 4);
  $levels = (array) \App\Support\SiteContent::get('emergency.levels', []);
  $levelColours = ['red' => '#FF6B6B', 'orange' => '#FDBA74', 'yellow' => '#FDE047', 'green' => '#4ADE80'];
  $dispatch = (string) \App\Support\SiteContent::get('emergency.dispatch_phone');
@endphp
<x-layout :title="$plain($c['title']).' · Prompt Aid'">

{{-- ===================== Hero slider ===================== --}}
<section class="sx-hero" aria-label="Highlights">
  <div class="sx-hs" data-sx-slider data-interval="6500" tabindex="0" aria-roledescription="carousel">
    <div class="sx-hs-track">
      @foreach ($slides as $n => $s)
        @php $photo = $img('hero-'.$s['key']); $cut = $img('hero-'.$s['key'].'-cutout'); @endphp
        <div class="sx-slide" role="group" aria-roledescription="slide" aria-label="{{ $n + 1 }} of {{ count($slides) }}"
             style="--bg:{{ $s['bg'] }};--c1:{{ $s['c1'] }};--c2:{{ $s['c2'] }};--hl:{{ $s['hl'] }};{{ isset($s['k']) ? '--k:'.$s['k'].';' : '' }}--core:{{ $s['core'] }}">
          <span class="blob b1"></span><span class="blob b2"></span><span class="grid"></span>
          <div class="copy">
            @if (filled($s['kick']))<span class="kick"><i></i>{{ $s['kick'] }}</span>@else<span></span>@endif
            @if ($n === 0)<h1 class="sx-h">{!! $em($s['title']) !!}</h1>@else<h2 class="sx-h">{!! $em($s['title']) !!}</h2>@endif
            @if (filled($s['text']))<p>{{ $plain($s['text']) }}</p>@endif
            <div class="ctas">
              <a class="pa-btn pa-btn-lg" href="{{ $s['cta'][1] }}">{{ $s['cta'][0] }} {!! $ico('heroicon-m-arrow-right') !!}</a>
              @if ($n === 0)
                @if ($c['app_store_url'])<a class="pa-btn-ghost pa-btn-lg" href="{{ $c['app_store_url'] }}" target="_blank" rel="noopener">App Store</a>@endif
                @if ($c['play_store_url'])<a class="pa-btn-ghost pa-btn-lg" href="{{ $c['play_store_url'] }}" target="_blank" rel="noopener">Google Play</a>@endif
                @if (! $c['app_store_url'] && ! $c['play_store_url'])<a class="pa-btn-ghost pa-btn-lg" href="{{ route('emergency') }}" data-pa-open-triage>{{ \App\Support\SiteContent::get('care.see_now_button') ?: 'See a doctor now' }}</a>@endif
              @endif
            </div>
          </div>
          <div class="art">
            @if ($photo)
              <img class="photo" src="{{ $photo }}" alt="" @if ($n > 0) loading="lazy" @endif />
            @elseif ($cut)
              <img class="cut" src="{{ $cut }}" alt="" @if ($n > 0) loading="lazy" @endif />
            @else
              <div class="sx-orbit" aria-hidden="true">
                <span class="ring r2"><span class="sat"></span></span>
                <span class="ring"><span class="sat" style="background:var(--c1)"></span></span>
                <div class="core">{!! $ico($s['icon']) !!}</div>
                @if ($s['key'] === 'care')
                  @if ($stats['openToday'])<div class="sx-float f1"><span class="i" style="background:linear-gradient(135deg,#16A34A,#4ADE80)">{!! $ico('heroicon-o-check') !!}</span><span><b>{{ number_format($stats['openToday']) }} doctors</b>open for bookings</span></div>@endif
                  @if ($topDoc && $topDoc->rating_count)<div class="sx-float f2"><span class="i" style="background:linear-gradient(135deg,#F59E0B,#FBBF24)">{!! $ico('heroicon-s-star') !!}</span><span><b>{{ number_format($topDoc->rating_avg, 1) }} rating</b>{{ \Illuminate\Support\Str::limit($topDoc->displayName(), 22) }}</span></div>@endif
                  @if ($stats['schemes'])<div class="sx-float f3"><span class="i" style="background:linear-gradient(135deg,#2563EB,#0EA5E9)">{!! $ico('heroicon-o-document-check') !!}</span><span><b>{{ $stats['schemes'] }} medical schemes</b>billed for you</span></div>@endif
                @elseif ($s['key'] === 'video')
                  <div class="sx-float f1"><span class="i" style="background:linear-gradient(135deg,#16A34A,#4ADE80)">{!! $ico('heroicon-o-video-camera') !!}</span><span><b>Video consult</b>from home or work</span></div>
                  <div class="sx-float f2"><span class="i" style="background:linear-gradient(135deg,#E0362F,#F43F5E)">{!! $ico('heroicon-o-document-text') !!}</span><span><b>e-Script</b>sent to your pharmacy</span></div>
                @elseif ($s['key'] === 'shuttle')
                  <div class="sx-float f1"><span class="i" style="background:linear-gradient(135deg,#2563EB,#0EA5E9)">{!! $ico('heroicon-o-map-pin') !!}</span><span><b>Live tracking</b>watch your driver arrive</span></div>
                  <div class="sx-float f2"><span class="i" style="background:linear-gradient(135deg,#7C3AED,#A78BFA)">{!! $ico('heroicon-o-arrow-path') !!}</span><span><b>Return trip</b>booked in one go</span></div>
                @else
                  <div class="sx-float f1"><span class="i" style="background:linear-gradient(135deg,#0D9488,#2DD4BF)">{!! $ico('heroicon-o-truck') !!}</span><span><b>Delivery</b>to your door</span></div>
                  <div class="sx-float f2"><span class="i" style="background:linear-gradient(135deg,#E0362F,#F43F5E)">{!! $ico('heroicon-o-document-arrow-up') !!}</span><span><b>Upload a script</b>at checkout</span></div>
                @endif
              </div>
            @endif
          </div>
        </div>
      @endforeach
    </div>
    @if (count($slides) > 1)
      <button type="button" class="sx-hs-nav prev" aria-label="Previous slide">{!! $ico('heroicon-m-chevron-left') !!}</button>
      <button type="button" class="sx-hs-nav next" aria-label="Next slide">{!! $ico('heroicon-m-chevron-right') !!}</button>
      <div class="sx-dots">@foreach ($slides as $n => $s)<button type="button" aria-label="Show slide {{ $n + 1 }}" @class(['is-on' => $n === 0])></button>@endforeach</div>
    @endif
  </div>
</section>

{{-- ===================== Quick search ===================== --}}
<section class="sx-quick" aria-label="Find care">
  <div class="box" data-pa-tabs data-reveal>
    <div class="tabs" role="tablist">
      @foreach ($heroTabs as $tabKey => $tabLabel)
        <button type="button" @class(['pa-tab', 'is-on' => $loop->first]) data-pa-target="{{ $tabKey }}" role="tab">{!! $ico($tabIcons[$tabKey]) !!}{{ $tabLabel }}</button>
      @endforeach
    </div>
    @foreach (array_filter(['care' => 'doctors.index', 'virtual' => $feat['video'] ? 'virtual-consult' : null]) as $panel => $target)
      <form method="GET" action="{{ route($target) }}" data-pa-panel="{{ $panel }}" @class(['pa-hide' => $panel !== 'care'])>
        <div class="fld">{!! $ico('heroicon-o-magnifying-glass') !!}<div style="flex:1"><label for="q-{{ $panel }}">{{ $c['search_label'] }}</label><input id="q-{{ $panel }}" name="search" placeholder="{{ $c['search_placeholder'] }}" /></div></div>
        <button type="submit" class="pa-btn pa-btn-lg">{{ $panel === 'care' ? 'Search '.number_format($stats['providers']).' providers' : 'Find a video consult' }}</button>
      </form>
    @endforeach
    @if ($feat['shuttle'])
      <form method="POST" action="{{ route('shuttle.quote') }}" data-pa-panel="ride" class="pa-hide">
        @csrf
        <div class="fld">{!! $ico('heroicon-o-map-pin') !!}<div style="flex:1"><label for="hero-pickup">Pick up</label>
          <input id="hero-pickup" name="pickup_address" required maxlength="255" placeholder="Start typing your address" data-pa-address-autocomplete />
          <input type="hidden" name="pickup_lat" value=""><input type="hidden" name="pickup_lng" value=""></div>
          <button type="button" class="pa-ac-locate" data-pa-geolocate="pickup_address">Use my location</button></div>
        <div class="fld">{!! $ico('heroicon-o-flag') !!}<div style="flex:1"><label for="hero-dropoff">Drop off</label>
          <input id="hero-dropoff" name="dropoff_address" required maxlength="255" placeholder="Clinic, pharmacy or lab address" data-pa-address-autocomplete />
          <input type="hidden" name="dropoff_lat" value=""><input type="hidden" name="dropoff_lng" value=""></div></div>
        <button type="submit" class="pa-btn pa-btn-lg">Get a fare estimate</button>
      </form>
    @endif
    @if ($stats['openToday'])<div class="note"><i></i>{{ number_format($stats['openToday']) }} doctors are taking bookings right now</div>@endif
  </div>
</section>

{{-- ===================== Trust strip ===================== --}}
<section class="sx-sec tight">
  <div class="sx-trust">
    <div data-reveal><span class="ic" style="--g:linear-gradient(135deg,#2563EB,#0EA5E9)">{!! $ico('heroicon-o-check-badge') !!}</span><div><b>Verified practitioners</b><span>Registrations checked before listing</span></div></div>
    <div data-reveal style="--d:.08s"><span class="ic" style="--g:linear-gradient(135deg,#E0362F,#F43F5E)">{!! $ico('heroicon-o-clock') !!}</span><div><b>Live availability</b><span>See who can see you today</span></div></div>
    <div data-reveal style="--d:.16s"><span class="ic" style="--g:linear-gradient(135deg,#F59E0B,#FBBF24)">{!! $ico('heroicon-o-document-check') !!}</span><div><b>Billed to your scheme</b><span>We submit the claim for you</span></div></div>
    <div data-reveal style="--d:.24s"><span class="ic" style="--g:linear-gradient(135deg,#0D9488,#2DD4BF)">{!! $ico('heroicon-o-lock-closed') !!}</span><div><b>Private &amp; secure</b><span>POPIA-compliant health records</span></div></div>
  </div>
</section>

{{-- ===================== Care categories ===================== --}}
<section class="sx-sec">
  <div class="sx-head2" data-reveal><div><h2>Find the right care</h2><p>Everything you need for your health, in one place.</p></div><a class="sx-link" href="{{ route('doctors.index') }}">All providers {!! $ico('heroicon-m-arrow-right') !!}</a></div>
  <x-site.circles active="__none__" />
</section>

{{-- ===================== Live numbers ===================== --}}
@if (count($live) >= 2)
<section class="sx-sec tight">
  <div class="sx-live" data-reveal="zoom">
    <div class="tag"><span class="sx-blip"></span>Live on Prompt Aid</div>
    @foreach ($live as [$n, $label])
      <div><div class="n" data-count-to="{{ (int) $n }}">{{ number_format((int) $n) }}</div><div class="l">{{ $label }}</div></div>
    @endforeach
  </div>
</section>
@endif

{{-- ===================== Top picks ===================== --}}
@if ($topDoctors->count() || $topServices->count())
<section class="sx-sec" data-sx-pills-scope>
  <div class="sx-head2" data-reveal>
    <div><h2>{{ $topDoctors->count() ? $c['top_doctors_heading'] : $c['top_services_heading'] }}</h2><p>Highly rated by patients on Prompt Aid.</p></div>
    @if ($topDoctors->count() && $topServices->count())
      <div class="sx-pills" data-sx-pills role="tablist">
        <button type="button" class="is-on" data-sx-show="doctors" role="tab" aria-selected="true">Doctors</button>
        <button type="button" data-sx-show="services" role="tab" aria-selected="false">Services</button>
      </div>
    @endif
  </div>
  @if ($topDoctors->count())
    <div class="sx-cards" data-sx-pane="doctors">
      @foreach ($topDoctors as $i => $doctor)
        @php $st = $doctor->liveStatus(); $clinic = $doctor->clinics->first(); @endphp
        <x-site.card :href="route('doctors.show', $doctor)" :title="$doctor->displayName()" :eyebrow="$doctor->specialization"
          :photo="\App\Support\Widgets\WidgetDataService::mediaUrl($doctor->user?->avatar)" :initials="\App\Support\SiteNav::initials($doctor->user?->name ?? $doctor->displayName())"
          :flags="[[$doctor->liveStatusLabel(), ['green' => 'green', 'orange' => 'amber', 'red' => 'red'][$st] ?? '']]"
          :rating="$doctor->rating_avg" :rating-count="(int) $doctor->rating_count"
          :meta="[[$clinic ? 'heroicon-o-map-pin' : 'heroicon-o-video-camera', $clinic?->name ?? 'Video consultation available']]"
          :price="'R '.number_format((float) $doctor->consultation_fee, 0, '.', ' ')" price-note="per consult" cta="Book appointment" :delay="$i" />
      @endforeach
    </div>
  @endif
  @if ($topServices->count())
    <div class="sx-cards" data-sx-pane="services" @if ($topDoctors->count()) hidden @endif>
      @foreach ($topServices as $i => $service)
        @php $m = $service['model']; $name = $m->company_name ?? $m->name; @endphp
        <x-site.card :href="route($service['route'], $m)" :title="$name" :eyebrow="$service['kind']"
          :photo="\App\Support\Widgets\WidgetDataService::mediaUrl($m->logo ?? null)"
          :rating="$m->rating_avg" :rating-count="(int) $m->rating_count" cta="View" :delay="$i" />
      @endforeach
    </div>
  @endif
</section>
@endif

{{-- ===================== Promo banners ===================== --}}
@if ($feat['shuttle'] || $feat['shop'] || $feat['labs'])
<section class="sx-sec">
  <div class="sx-banners">
    @if ($feat['shuttle'])
      <a class="sx-banner" href="{{ route('shuttle') }}" style="--bg:linear-gradient(125deg,#DCE8FF 0%,#EEF3FF 60%,#E0F2FE 100%);--g:linear-gradient(135deg,#2563EB,#0EA5E9);--k:#1D4ED8" data-reveal>
        <span class="eb">Medical shuttle</span>
        <h3>Never miss an appointment again</h3>
        <p>Request a vehicle from home, watch it arrive and book the return leg at the same time.</p>
        @if ($rateCards->count())
          <div class="rates">@foreach ($rateCards->take(4) as $rc)<span>{{ ucfirst(str_replace('_', ' ', $rc->vehicle_type)) }} <b>R {{ rtrim(rtrim(number_format((float) $rc->per_km_rate, 2, '.', ''), '0'), '.') }}/km</b></span>@endforeach</div>
        @endif
        <span class="pa-btn-white pa-btn go" style="background:#fff;color:var(--pa-ink)">Get a fare estimate</span>
        <span class="art">@if ($b = $img('banner-shuttle'))<img src="{{ $b }}" alt="" loading="lazy" />@else<span class="big">{!! $ico('heroicon-o-truck') !!}</span>@endif</span>
      </a>
    @endif
    @if ($feat['shop'])
      <a class="sx-banner" href="{{ route('shop.index') }}" style="--bg:linear-gradient(125deg,#E8E4FF 0%,#F3F0FF 60%,#FCE7F3 100%);--g:linear-gradient(135deg,#7C3AED,#EC4899);--k:#6D28D9;--d:.1s" data-reveal>
        <span class="eb">Pharmacy &amp; tests</span>
        <h3>Medicine and lab tests, without the queue</h3>
        <p>Order from licensed partner pharmacies, upload a script and get it delivered.</p>
        <span class="pa-btn go" style="background:#fff;color:var(--pa-ink);box-shadow:none">Shop now</span>
        <span class="art">@if ($b = $img('banner-pharmacy'))<img src="{{ $b }}" alt="" loading="lazy" />@else<span class="big">{!! $ico('heroicon-o-beaker') !!}</span>@endif</span>
      </a>
    @elseif ($feat['labs'])
      <a class="sx-banner" href="{{ route('laboratories.index') }}" style="--bg:linear-gradient(125deg,#E8E4FF 0%,#F3F0FF 60%,#FCE7F3 100%);--g:linear-gradient(135deg,#7C3AED,#EC4899);--k:#6D28D9" data-reveal>
        <span class="eb">Labs &amp; scans</span>
        <h3>Blood tests and scans, results in your record</h3>
        <p>Find laboratories and radiology centres and book in minutes.</p>
        <span class="pa-btn go" style="background:#fff;color:var(--pa-ink);box-shadow:none">Find a lab</span>
        <span class="art"><span class="big">{!! $ico('heroicon-o-beaker') !!}</span></span>
      </a>
    @endif
  </div>
</section>
@endif

{{-- ===================== Benefits ===================== --}}
<div class="sx-band">
<section class="sx-sec">
  <div class="sx-head2 center" data-reveal>
    @if ($c['benefits_eyebrow'])<div class="pa-eyebrow">{{ $c['benefits_eyebrow'] }}</div>@endif
    @php $bh = (string) $c['benefits_heading']; if ($bh !== '' && mb_strtoupper($bh) === $bh) { $bh = preg_replace('/promptaid/i', 'PromptAid', \Illuminate\Support\Str::ucfirst(mb_strtolower($bh))); } @endphp
    <h2>{{ $bh }}</h2>
  </div>
  <div class="sx-benefits">
    @foreach (\App\Support\SiteContent::get('benefits') as $i => $benefit)
      @php [$soft, $ink, $g] = $benefitTones[$i % count($benefitTones)]; @endphp
      <a href="{{ route('about') }}#benefit-{{ $i + 1 }}" class="sx-benefit" style="--soft:{{ $soft }};--ink:{{ $ink }};--g:{{ $g }};--d:{{ number_format(($i % 5) * 0.06, 2) }}s" data-reveal>
        <span class="no">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
        <span class="ic">{!! $ico($benefitIcons[$i % count($benefitIcons)]) !!}</span>
        <b>{{ $benefit['title'] }}</b>
        @if (! empty($benefit['summary']))<span>{{ $benefit['summary'] }}</span>@endif
      </a>
    @endforeach
  </div>
</section>
</div>

{{-- ===================== Emergency scale ===================== --}}
<section class="sx-sec">
  <div class="sx-emerg" data-reveal="zoom">
    <div>
      <h2>{{ \App\Support\SiteContent::get('emergency.title') ?: 'Do you have an emergency?' }}</h2>
      <p>{{ \App\Support\SiteContent::get('emergency.intro') }} The PromptAid Emergency Scale tells you how urgently you need to be seen and where to go.</p>
      <div class="levels">
        @foreach (['red', 'orange', 'yellow', 'green'] as $lv)
          @if (! empty($levels[$lv]['title']))<span><i style="background:{{ $levelColours[$lv] }}"></i>{{ $levels[$lv]['title'] }}</span>@endif
        @endforeach
      </div>
    </div>
    <div class="acts">
      @if ($dispatch)<a class="call" href="tel:{{ preg_replace('/[^0-9+]/', '', $dispatch) }}">{!! $ico('heroicon-o-phone') !!}{{ $dispatch }}</a>@endif
      <a class="pa-btn pa-btn-lg" href="{{ route('emergency') }}" data-pa-open-triage style="background:#fff;color:#B3140F;box-shadow:0 14px 30px -12px rgba(0,0,0,.35)">Check how urgent it is</a>
    </div>
  </div>
</section>

{{-- ===================== Health articles ===================== --}}
@if (($feat['articles'] ?? false) && $articles->count())
<section class="sx-sec">
  <div class="sx-head2" data-reveal><div><h2>Health insights &amp; tips</h2><p>Practical advice from medical professionals.</p></div><a class="sx-link" href="{{ route('health-articles.index') }}">All articles {!! $ico('heroicon-m-arrow-right') !!}</a></div>
  <div class="sx-articles">
    @foreach ($articles as $i => $a)
      <a class="sx-article" href="{{ route('health-articles.show', $a->slug) }}" data-reveal style="--d:{{ $i * 0.08 }}s">
        <div class="img">@if ($a->imageUrl())<img src="{{ $a->imageUrl() }}" alt="" loading="lazy" />@else<span class="ph">{!! $ico('heroicon-o-heart') !!}</span>@endif
          @if ($a->category)<span class="tag">{{ $a->category }}</span>@endif</div>
        <small>{{ optional($a->published_at)->format('j F Y') }}@if ($a->read_minutes) · {{ $a->read_minutes }} min read @endif</small>
        <h3>{{ $a->title }}</h3>
      </a>
    @endforeach
  </div>
</section>
@endif

{{-- ===================== Schemes ===================== --}}
@if ($schemeNames->count())
<section class="sx-sec tight">
  <div class="sx-head2 center" style="margin-bottom:20px"><div class="pa-eyebrow" style="color:var(--pa-muted)">Billed directly to</div></div>
  <div class="sx-marquee"><div class="rail">
    @foreach ([1, 2] as $loopNo)@foreach ($schemeNames as $name)<span @if ($loopNo === 2) aria-hidden="true" @endif><i></i>{{ $name }}</span>@endforeach @endforeach
  </div></div>
</section>
@endif

{{-- ===================== Topic of the month ===================== --}}
@if ($feat['topic'] && $topic)
<section class="sx-sec">
  <div class="sx-topic" data-reveal>
    <span class="blob"></span>
    <div>
      <div class="pa-eyebrow" style="margin-bottom:10px">{{ $c['topic_heading'] }}</div>
      <h2>{{ $topic->title }}</h2>
      @if (! empty($topic->summary ?? null))<p>{{ $topic->summary }}</p>@endif
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <a class="pa-btn pa-btn-lg" href="{{ route('topic.show') }}">{{ $c['topic_read_label'] }}</a>
      @if ($feat['testimonials'])<a class="pa-btn-ghost pa-btn-lg" href="{{ route('testimonials.create', ['topic' => $topic->id]) }}">{{ $c['topic_testimonial_label'] }}</a>@endif
    </div>
  </div>
</section>
@endif
<div style="height:90px"></div>
</x-layout>
@endif

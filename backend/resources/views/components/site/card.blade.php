{{-- Listing card for doctors, clinics, pharmacies, labs and products. Works in grid and list mode. --}}
@props([
  'href', 'title', 'eyebrow' => null, 'sub' => null, 'photo' => null, 'initials' => null, 'icon' => null, 'tint' => null,
  'flags' => [], 'rating' => null, 'ratingCount' => 0, 'meta' => [], 'lines' => [],
  'price' => null, 'priceNote' => null, 'cta' => 'View', 'ctaHref' => null,
  'secondary' => null, 'secondaryHref' => null, 'delay' => 0,
])
@php
  $grad = $tint ?: \App\Support\SiteNav::gradFor($title);
  $ini = $initials ?: \App\Support\SiteNav::initials($title);
  $stars = $rating !== null && $ratingCount ? (float) $rating : null;
  $star = svg('heroicon-s-star')->toHtml();
  $priceBlock = $price !== null ? '<div class="price"><b>'.e($price).'</b>'.($priceNote ? '<small>'.e($priceNote).'</small>' : '').'</div>' : '';
@endphp
<article class="sx-card" data-reveal style="--d:{{ number_format(min((int) $delay, 8) * 0.05, 2) }}s">
  <a href="{{ $href }}" class="media" style="--g:{{ $grad }}" tabindex="-1" aria-hidden="true">
    @if ($photo)
      <img src="{{ $photo }}" alt="" loading="lazy" />
    @else
      <span class="ring"></span><span class="ring r2"></span>
      <span class="ini{{ $icon ? ' is-icon' : '' }}">@if ($icon){!! svg($icon)->toHtml() !!}@else{{ $ini }}@endif</span>
    @endif
  </a>
  @if ($flags)
    <div class="flags">@foreach ($flags as $f)<span class="sx-flag {{ $f[1] ?? '' }}" @if (! empty($f[2])) title="{{ $f[2] }}" @endif>{{ $f[0] }}</span>@endforeach</div>
  @endif
  <div class="body" style="display:flex;flex-direction:column;flex:1;min-width:0">
    @if ($eyebrow)<div class="eb">{{ $eyebrow }}</div>@endif
    <a href="{{ $href }}" class="ttl">{{ $title }}</a>
    @if ($stars !== null)
      <div class="rate"><span class="sx-stars" aria-label="{{ number_format($stars, 1) }} out of 5">@for ($s = 1; $s <= 5; $s++)<span class="{{ $s <= round($stars) ? '' : 'off' }}">{!! $star !!}</span>@endfor</span>({{ $ratingCount }})</div>
    @endif
    @if ($sub)<div class="sub">{{ $sub }}</div>@endif
    @if ($meta)
      <div class="meta">@foreach ($meta as $m)<div>{!! svg($m[0])->toHtml() !!}<span>{{ $m[1] }}</span></div>@endforeach</div>
    @endif
    @if ($lines)
      <div class="lines">@foreach ($lines as $l)<div><i></i>{{ $l }}</div>@endforeach</div>
    @endif
    {!! $priceBlock !!}
    <div class="acts">
      <a class="pa-btn-ghost primary" href="{{ $ctaHref ?? $href }}">{{ $cta }}</a>
      @if ($secondary)<a class="pa-btn-ghost pa-btn-sm" href="{{ $secondaryHref }}" style="border-style:dashed">{{ $secondary }}</a>@endif
    </div>
  </div>
  <div class="side">
    {!! $priceBlock !!}
    <a class="pa-btn" href="{{ $ctaHref ?? $href }}">{{ $cta }}</a>
    @if ($secondary)<a class="pa-btn-ghost pa-btn-sm" href="{{ $secondaryHref }}">{{ $secondary }}</a>@endif
  </div>
</article>

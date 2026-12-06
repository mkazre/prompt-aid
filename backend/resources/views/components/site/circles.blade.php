{{-- Care category circles (Site content labels, feature switches respected). --}}
@props(['active' => null, 'only' => null])
@php
  $items = \App\Support\SiteNav::care();
  if ($only) { $items = array_values(array_filter($items, fn ($c) => in_array($c['key'], $only, true))); }
@endphp
@if ($items)
<div class="sx-circles">
  @foreach ($items as $i => $c)
    @php $on = $active === $c['key'] || ($active === null && ($c['routes'] ? request()->routeIs(...$c['routes']) : rtrim(url()->current(), '/') === rtrim(strtok($c['url'], '?'), '/'))); @endphp
    <a href="{{ $c['url'] }}" @class(['sx-circle', 'is-on' => $on]) style="--g:{{ $c['grad'] }};--d:{{ number_format(min($i, 10) * 0.04, 2) }}s" data-reveal @if ($on) aria-current="page" @endif>
      <span class="disc">
        @if ($img = $c['image'])
          <img src="{{ $img }}" alt="" loading="lazy" />
        @else
          <span class="glyph">{!! svg($c['icon'])->toHtml() !!}</span>
        @endif
      </span>
      <span><b>{{ $c['label'] }}</b></span>
    </a>
  @endforeach
</div>
@endif

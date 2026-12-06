{{-- Listing toolbar: result count, optional filters toggle, quick search, grid/list switch. --}}
@props(['total' => 0, 'noun' => 'results', 'filters' => false, 'search' => true, 'placeholder' => 'Search…', 'for' => '.sx-cards'])
<div class="sx-toolbar">
  @if ($filters)
    <button type="button" class="sx-filterbtn" data-sx-filters-toggle="#sx-filters" aria-expanded="false" aria-controls="sx-filters">{!! svg('heroicon-o-adjustments-horizontal')->toHtml() !!}Show filters</button>
  @endif
  <span class="count"><b>{{ number_format($total) }}</b> {{ $noun }}</span>
  <span class="grow"></span>
  @if ($search)
    <form class="sx-quicksearch" method="GET" role="search">
      @foreach (request()->except(['search', 'page']) as $k => $v)
        @if (is_scalar($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
      @endforeach
      <input name="search" value="{{ request('search') }}" placeholder="{{ $placeholder }}" aria-label="{{ $placeholder }}" />
      <button type="submit" aria-label="Search">{!! svg('heroicon-o-magnifying-glass')->toHtml() !!}</button>
    </form>
  @endif
  <div class="sx-views" role="group" aria-label="Layout">
    <button type="button" data-sx-view="grid" data-sx-for="{{ $for }}" class="is-on" aria-pressed="true" title="Grid">{!! svg('heroicon-o-squares-2x2')->toHtml() !!}</button>
    <button type="button" data-sx-view="list" data-sx-for="{{ $for }}" aria-pressed="false" title="List">{!! svg('heroicon-o-list-bullet')->toHtml() !!}</button>
  </div>
</div>
{{ $slot }}

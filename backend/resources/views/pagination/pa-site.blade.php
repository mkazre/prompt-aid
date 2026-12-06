@if ($paginator->hasPages())
<nav class="sx-pages" role="navigation" aria-label="Pagination">
  @if ($paginator->onFirstPage())
    <span class="off" aria-hidden="true">{!! svg('heroicon-m-chevron-left')->toHtml() !!}</span>
  @else
    <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous page">{!! svg('heroicon-m-chevron-left')->toHtml() !!}</a>
  @endif
  @foreach ($elements as $element)
    @if (is_string($element))<span class="off">{{ $element }}</span>@endif
    @if (is_array($element))
      @foreach ($element as $page => $url)
        @if ($page == $paginator->currentPage())<span class="on" aria-current="page">{{ $page }}</span>@else<a href="{{ $url }}">{{ $page }}</a>@endif
      @endforeach
    @endif
  @endforeach
  @if ($paginator->hasMorePages())
    <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next page">{!! svg('heroicon-m-chevron-right')->toHtml() !!}</a>
  @else
    <span class="off" aria-hidden="true">{!! svg('heroicon-m-chevron-right')->toHtml() !!}</span>
  @endif
</nav>
@endif

{{-- Premium page head: breadcrumbs, title, lead and an optional slot (e.g. care circles). --}}
@props(['crumbs' => [], 'title', 'lead' => null])
<section class="sx-pagehead"><div class="inner">
  <nav class="sx-crumb" aria-label="Breadcrumb">
    <a href="{{ url('/') }}">Home</a>
    @foreach ($crumbs as $label => $href)
      {!! svg('heroicon-m-chevron-right')->toHtml() !!}
      @if ($href)<a href="{{ $href }}">{{ $label }}</a>@else<span>{{ $label }}</span>@endif
    @endforeach
  </nav>
  <h1 data-reveal>{{ $title }}</h1>
  @if ($lead)<p class="lead" data-reveal style="--d:.06s">{{ $lead }}</p>@endif
  {{ $slot }}
</div></section>

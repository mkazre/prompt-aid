@props(['title' => 'Nothing found', 'icon' => 'heroicon-o-magnifying-glass'])
<div class="sx-empty" data-reveal>
  <div class="ic">{!! svg($icon)->toHtml() !!}</div>
  <h3>{{ $title }}</h3>
  <p class="pa-muted" style="margin:0 auto 18px;max-width:440px">{{ $slot }}</p>
  @if (request()->query())<a class="pa-btn-ghost" href="{{ url()->current() }}">Clear search</a>@endif
</div>

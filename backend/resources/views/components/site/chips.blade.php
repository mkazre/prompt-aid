{{-- Active filter chips: each removes one query parameter. --}}
@props(['labels' => []])
@php $active = collect($labels)->filter(fn ($l, $k) => filled(request()->query($k))); @endphp
@if ($active->isNotEmpty())
<div class="sx-chips">
  @foreach ($active as $k => $label)
    <a class="sx-chip" href="{{ request()->fullUrlWithoutQuery([$k, 'page']) }}">{!! svg('heroicon-m-x-mark')->toHtml() !!}{{ $label }}: {{ \Illuminate\Support\Str::limit((string) request()->query($k), 40) }}</a>
  @endforeach
  <a class="sx-chip clear" href="{{ url()->current() }}">{!! svg('heroicon-m-x-mark')->toHtml() !!}Clear all</a>
</div>
@endif

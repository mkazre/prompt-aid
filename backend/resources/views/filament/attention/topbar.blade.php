@php
    $pa_items = [];
    foreach (\App\Support\Attention\Attention::topbar() as $pa_key => [$pa_class, $pa_icon, $pa_label, $pa_tone]) {
        if (class_exists($pa_class) && ($pa_path = \App\Support\Attention\Attention::path($pa_class))) {
            $pa_items[] = compact('pa_key', 'pa_icon', 'pa_label', 'pa_tone', 'pa_path');
        }
    }
    $pa_counts = [];
    try {
        $pa_counts = auth()->user() ? (app(\App\Support\Attention\Attention::class)->payload(auth()->user())['top'] ?? []) : [];
    } catch (\Throwable $e) {
        report($e);
    }
@endphp
@if ($pa_items)
    <nav class="pa-topicons" aria-label="Things waiting for you" data-endpoint="{{ \Illuminate\Support\Facades\Route::has('filament.admin.attention') ? route('filament.admin.attention') : url('staff/attention') }}">
        @foreach ($pa_items as $it)
            @php $n = (int) ($pa_counts[$it['pa_key']] ?? 0); @endphp
            <a href="{{ url($it['pa_path']) }}" class="pa-topicon pa-tone-{{ $it['pa_tone'] }}" data-key="{{ $it['pa_key'] }}"
               title="{{ $it['pa_label'] }}" aria-label="{{ $it['pa_label'] }}: {{ $n }}">
                <x-filament::icon :icon="$it['pa_icon']" class="pa-topicon-svg" />
                <span class="pa-topicon-count" @if (! $n) hidden @endif>{{ $n > 99 ? '99+' : $n }}</span>
            </a>
        @endforeach
    </nav>
@endif

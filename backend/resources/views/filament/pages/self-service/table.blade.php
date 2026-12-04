<x-filament-panels::page>
    <div style="display:flex;flex-direction:column;gap:16px">
        @if ($intro = $this->intro())
            <div>{!! $intro !!}</div>
        @endif
        {{ $this->table }}
    </div>
</x-filament-panels::page>

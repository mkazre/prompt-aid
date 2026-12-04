<x-filament-panels::page>
@php
    $card = 'border:1px solid rgba(127,127,127,.18);border-radius:14px;padding:14px 16px';
    $lab = 'font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#6b7280';
    $row = fn ($k, $v) => $v ? '<div style="display:flex;justify-content:space-between;gap:12px;padding:5px 0;border-bottom:1px solid rgba(127,127,127,.1)"><span style="color:#6b7280">'.e($k).'</span><span style="font-weight:600;text-align:right">'.e($v).'</span></div>' : '';
@endphp
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:12px">
    <div style="{{ $card }}">
        <div style="{{ $lab }}">Employment</div>
        <div style="font-size:18px;font-weight:800;margin:4px 0 8px">{{ $e->name }}</div>
        {!! $row('Employee no.', $e->employee_number) !!}
        {!! $row('Position', $e->job_title ?: $e->position?->title) !!}
        {!! $row('Department', $e->department?->name) !!}
        {!! $row('Reports to', $e->manager?->name) !!}
        {!! $row('Started', $e->start_date?->format('j M Y')) !!}
        {!! $row('Paid', \App\Models\Accounting\Employee::FREQUENCIES[$e->pay_frequency ?? 'monthly'] ?? null) !!}
    </div>
    <div style="{{ $card }}">
        <div style="{{ $lab }}">Banking</div>
        <div style="margin-top:8px">
            {!! $row('Bank', $e->bank_name) !!}
            {!! $row('Account', $e->bank_account_number ? '···· '.substr((string) $e->bank_account_number, -4) : null) !!}
            {!! $row('Holder', $e->bank_account_holder ?: $e->name) !!}
        </div>
        @if ($pendingBank)
            <div style="margin-top:10px;font-size:13px;color:#B7791F;font-weight:700">A change to your bank details is waiting for HR.</div>
        @else
            <div style="margin-top:10px;font-size:12px;color:#6b7280">Use "Change bank details" above; HR checks it before it's used.</div>
        @endif
    </div>
</div>
<form wire:submit="save" style="display:flex;flex-direction:column;gap:16px">
    {{ $this->form }}
    <div><x-filament::button type="submit">Save my details</x-filament::button></div>
</form>
</x-filament-panels::page>

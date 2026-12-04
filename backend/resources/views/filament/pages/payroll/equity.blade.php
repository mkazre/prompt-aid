<x-filament-panels::page>
@php extract(\App\Filament\Pages\Payroll\PayrollPage::styles()); @endphp
@php
    $groups = ['african' => 'A', 'coloured' => 'C', 'indian' => 'I', 'white' => 'W'];
    $table = function (string $key, string $title, bool $money = false) use ($d, $groups, $th, $thr, $td, $tr, $m) {
        $fmt = fn ($v) => $money ? $m($v) : (string) (int) $v;
        $h = '<div style="font-weight:800;margin:4px 0 10px">'.e($title).'</div><table style="width:100%;border-collapse:collapse;min-width:900px"><thead><tr><th style="'.$th.'">Occupational level</th>';
        foreach (['Male', 'Female'] as $g) { foreach ($groups as $code) { $h .= '<th style="'.$thr.'">'.$g[0].' '.$code.'</th>'; } }
        $h .= '<th style="'.$thr.'">Foreign M</th><th style="'.$thr.'">Foreign F</th><th style="'.$thr.'">Total</th></tr></thead><tbody>';
        $tot = null;
        foreach ($d['levels'] as $lvl => $label) {
            $r = $d[$key][$lvl];
            if ($lvl === 'unassigned' && $r['total'] == 0) { continue; }
            $h .= '<tr><td style="'.$td.'">'.e($label).'</td>';
            foreach (['male', 'female'] as $g) { foreach ($groups as $race => $code) { $h .= '<td style="'.$tr.'">'.e($fmt($r[$g][$race])).'</td>'; } }
            $h .= '<td style="'.$tr.'">'.e($fmt($r['foreign_male'])).'</td><td style="'.$tr.'">'.e($fmt($r['foreign_female'])).'</td><td style="'.$tr.';font-weight:700">'.e($fmt($r['total'])).'</td></tr>';
        }

        return $h.'</tbody></table>';
    };
@endphp
<div style="display:flex;flex-direction:column;gap:16px">
    <div style="{{ $bar }}">
        <label style="{{ $flab }}">Workforce as at<input type="date" wire:model.live.debounce.700ms="asAt" style="{{ $input }}"></label>
        <label style="{{ $flab }}">Remuneration from<input type="date" wire:model.live.debounce.700ms="from" style="{{ $input }}"></label>
        <label style="{{ $flab }}">to<input type="date" wire:model.live.debounce.700ms="to" style="{{ $input }}"></label>
        <div style="margin-left:auto;font-size:13px;color:#6b7280">{{ $d['headcount'] }} people
            @if ($d['missing_demographics']) · <span style="color:#C8102E;font-weight:700">{{ $d['missing_demographics'] }} missing race / gender</span>@endif</div>
    </div>
    <div style="{{ $panel }}">{!! $table('profile', 'EEA2 — workforce profile (permanent employees)') !!}
        <div style="font-size:12px;color:#6b7280;margin-top:8px">Temporary / casual employees: {{ (int) $d['temporary']['total'] }}. Employees without a position (or a position without an occupational level) appear under "No occupational level set".</div></div>
    <div style="{{ $panel }}">{!! $table('disabled', 'EEA2 — people with disabilities') !!}</div>
    <div style="{{ $panel }}">{!! $table('income', 'EEA4 — income differentials (total remuneration in the period)', true) !!}</div>
    <div style="{{ $panel }}">
        <div style="font-weight:800;margin-bottom:10px">Workplace Skills Plan — age profile</div>
        <div style="display:flex;gap:24px;flex-wrap:wrap">@foreach ($d['age_bands'] as $band => $n)<div><div style="{{ $lab }}">{{ $band }}</div><div style="{{ $val }}">{{ $n }}</div></div>@endforeach</div>
    </div>
</div>
</x-filament-panels::page>

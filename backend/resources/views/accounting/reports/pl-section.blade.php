{{-- One P&L section with a column per period. Variables come from body.blade.php. --}}
<tr><td colspan="{{ $span }}" style="{{ $secHead }}">{{ $s['title'] }}</td></tr>
@forelse ($s['rows'] as $r)
    <tr>
        <td style="{{ $td }};width:80px;{{ $muted }}">{{ $r['code'] }}</td>
        <td style="{{ $td }}">{!! $link($r['account_id'], $r['name']) !!}</td>
        @foreach ($r['amounts'] as $v)<td style="{{ $tdr }}">{{ $fmtz($v) }}</td>@endforeach
        @if ($variance){!! $vcell($r['amounts'][0], $r['amounts'][1]) !!}@endif
    </tr>
@empty
    <tr><td></td><td colspan="{{ $span - 1 }}" style="{{ $td }};{{ $muted }}">Nothing in this period</td></tr>
@endforelse
{!! $totalRow('Total '.strtolower($s['title']), $s['totals']) !!}

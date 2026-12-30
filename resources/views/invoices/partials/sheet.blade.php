{{-- One output sheet as a table. Shared by the on-screen preview and the PDF. --}}
@php
    $spans = $covered = [];
    foreach ($sheet['merges'] as [$r, $c, $rr, $cc]) {
        $spans["$r.$c"] = [$rr - $r + 1, $cc - $c + 1];
        for ($y = $r; $y <= $rr; $y++) for ($x = $c; $x <= $cc; $x++) if ($y !== $r || $x !== $c) $covered["$y.$x"] = true;
    }
    $width = array_sum($sheet['widths']);
    $formulas = $formulas ?? false;
@endphp
<table data-no-column-resize class="ra-sheet {{ $sheet['portrait'] ? 'ra-sheet-portrait' : '' }}">
    <colgroup>@foreach ($sheet['widths'] as $w)<col style="width: {{ round($w * 100 / $width, 3) }}%">@endforeach</colgroup>
    @foreach (['thead' => array_slice($sheet['rows'], 0, $sheet['head'], true), 'tbody' => array_slice($sheet['rows'], $sheet['head'], null, true)] as $tag => $rows)
        @continue($rows === [])
        <{{ $tag }}>
        {{-- Dompdf takes fixed column widths from the first row, not from <col>. --}}
        @if (($sizer ?? false) && array_key_first($rows) === 0)<tr>@foreach ($sheet['widths'] as $w)<td class="sizer" style="width: {{ round($w * 100 / $width, 3) }}%"></td>@endforeach</tr>@endif
        @foreach ($rows as $r => $row)
            <tr>
            @foreach ($row as $c => $cell)
                @continue(isset($covered["$r.$c"]))
                <td class="c-{{ $cell[1] }}" @if (isset($sheet['heights'][$r]) && ($spans["$r.$c"][0] ?? 1) === 1) style="height: {{ $sheet['heights'][$r] }}pt" @endif @isset($spans["$r.$c"]) rowspan="{{ $spans["$r.$c"][0] }}" colspan="{{ $spans["$r.$c"][1] }}" @endisset @if ($formulas && isset($cell[2])) title="={{ $cell[2] }}" @endif>{!! str_starts_with($cell[1], 'num') && $cell[0] !== '' ? \App\Support\IndianNumber::format($cell[0]) : nl2br(e($cell[0])) !!}</td>
            @endforeach
            </tr>
        @endforeach
        </{{ $tag }}>
    @endforeach
</table>

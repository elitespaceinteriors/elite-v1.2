<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>RA billing package</title>
<style>
    @page { margin: 24pt; }
    body { margin: 0; font: 7.5pt "DejaVu Sans", sans-serif; color: #000; }
    .page + .page { page-break-before: always; }
    .ra-sheet { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .ra-sheet-portrait { width: 547pt; }
    .ra-sheet td { border: .5pt solid #333; padding: 2.5pt 3pt; vertical-align: middle; word-wrap: break-word; }
    .ra-sheet thead { display: table-header-group; }
    .ra-sheet tr { page-break-inside: avoid; }
    .ra-sheet td.c-gap { border: 0; height: 8pt; }
    .ra-sheet td.sizer { border: 0; padding: 0; height: 0; line-height: 0; font-size: 0; }
    .c-head, .c-bold, .c-numb, .c-title { font-weight: bold; }
    .c-head, .c-center, .c-title { text-align: center; }
    .c-num, .c-numb { text-align: right; }
    .c-title { font-size: 12pt; }
</style>
</head>
<body>
@foreach ($sheets as $sheet)<div class="page">@include('invoices.partials.sheet', ['sheet' => $sheet, 'sizer' => true])</div>@endforeach
</body>
</html>

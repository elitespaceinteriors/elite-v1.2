<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Quotation {{ $export['quotationNumber'] }} — {{ $export['company']['name'] }}</title>
<style>
@page { size: A4 {{ $revision->customColumns->count() > 3 ? 'landscape' : 'portrait' }}; margin: 14mm 0 16mm; }
* { box-sizing: border-box; }
body { margin: 0; color: #252329; font: 10pt/1.45 'Plus Jakarta Sans', Arial, sans-serif; }
.document { margin: 0 18mm; border-top: 4px solid #1e2022; }
.top-accent { height: 4px; width: 150px; margin-left: auto; margin-top: -4px; background: #932428; }
.header { padding: 20px 18px 14px; }
.header-table, .details, .items, .totals, .terms, .footer { width: 100%; border-collapse: collapse; }
.header-table td { border: 0; padding: 0; vertical-align: top; }
.brand { width: 164px; height: auto; display: block; }
.company-meta { margin-top: 7px; color: #475569; font-size: 8pt; }
.meta-right { text-align: right; }
.title { font-size: 22pt; line-height: 1.1; font-weight: 800; }
.number { display: inline-block; margin-top: 10px; padding: 4px 9px; border: 1px solid #e2e8f0; border-radius: 5px; background: #f8fafc; font-weight: 700; }
.date { margin-top: 5px; color: #64748b; }
.details { margin: 0 18px 16px; width: calc(100% - 36px); border: 1px solid #e2e8f0; border-radius: 8px; }
.details td { width: 50%; padding: 12px 14px; vertical-align: top; }
.details td + td { border-left: 1px solid #e2e8f0; background: #fff; }
.eyebrow { margin-bottom: 8px; color: #64748b; font-size: 8pt; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
.detail { margin: 0 0 6px; }
.label { display: block; color: #64748b; font-size: 8pt; }
.value { font-weight: 600; }
.address { color: #475569; font-size: 9pt; }
.section-head { margin:0 18px 8px; display:flex; justify-content:space-between; align-items:center; }
.section { margin:0; font-size:14pt; font-weight:700; }
.section-chips { text-align:right; color:#475569; font-size:8pt; }
.chip { display:inline-block; margin-left:5px; padding:2px 7px; border:1px solid #e2e8f0; border-radius:9px; background:#f8fafc; }
.items { width: calc(100% - 36px); margin: 0 18px; table-layout: fixed; }
.items th, .items td { border-bottom: 1px solid #e2e8f0; padding: 8px; text-align: left; vertical-align: top; }
.items th { background: #f4f1ee; color: #475569; font-size: 8pt; text-transform: uppercase; }
.items .col-num { white-space: nowrap; }
.category { page-break-inside:avoid; }
.item-row { page-break-inside:avoid; }
.category-first-item { page-break-before:avoid; }
.category td { background:#f1f5f9; border-bottom:1px solid #e2e8f0; font-weight:700; padding:9px 10px; }
.category-bar { display:table; width:100%; }
.category-left,.category-subtotal { display:table-cell; vertical-align:middle; }
.category-left { width:65%; }
.category-accent { display:inline-block; width:3px; height:14px; margin-right:7px; background:#932428; vertical-align:middle; }
.category-count { display:inline-block; margin-left:6px; padding:1px 7px; border:1px solid #dbe3ef; border-radius:9px; background:#fff; color:#475569; font-size:8pt; font-weight:400; }
.category-subtotal { text-align:right !important; white-space:nowrap; color:#64748b; font-size:8pt; font-weight:400; }
.category-subtotal strong { margin-left:7px; color:#27364a; font-size:9pt; }
.category-desc { display:block; margin:5px 0 0 10px; color:#64748b; font-size:8.5pt; font-weight:400; }
.item-index { white-space: nowrap; font-variant-numeric: tabular-nums; }
.item-title { display: block; font-weight: 700; }
.item-description { margin-top: 4px; color: #475569; white-space: pre-wrap; }
.numeric { text-align: right !important; white-space: nowrap; font-variant-numeric: tabular-nums; }
.totals { width: 45%; margin: 14px 18px 0 auto; }
.totals td { padding: 5px 7px; border-bottom: 1px solid #e2e8f0; }
.totals .grand td { border:0; background:#1e2022; color:#fff; font-size:12pt; font-weight:800; }
.extra { margin: 18px; page-break-inside: avoid; }
.extra h2 { margin: 0 0 7px; color: #252329; font-size: 12pt; }
.term-list { width:100%; margin:0; border-collapse:collapse; }
.term-list > tbody > tr > td { width:50%; padding:0 12px 8px 0; border:0; vertical-align:top; color:#475569; }
.term-list > tbody > tr > td.full-term { width:100%; padding-right:0; }
.term-row { width:100%; border-collapse:collapse; }
.term-row td { padding:0; border:0; vertical-align:top; }
.term-number-cell { width:26px; padding-right:6px !important; }
.term-index { display:block; width:21px; padding:1px 2px; border:1px solid #e2e8f0; border-radius:4px; color:#932428; text-align:center; font-size:7pt; font-weight:700; }
.plain-text { margin: 0; white-space: pre-wrap; }
.custom { font-size: 8.5pt; color: #475569; }
.custom img { max-width: 68px; max-height: 54px; }
.footer { margin-top:20px; border-top:1px solid #e2e8f0; color:#64748b; font-size:8pt; }
.footer td { border: 0; padding: 8px 18px 0; }
.dots { color: #802e31; letter-spacing: 2px; }
</style>
</head>
<body>
<article class="document">
  <div class="top-accent"></div>
  <header class="header">
    <table class="header-table"><tr>
      <td>
        <img class="brand" src="data:image/jpeg;base64,{{ base64_encode(file_get_contents(public_path('images/elite-space-interiors-logo.jpeg'))) }}" alt="{{ $export['company']['name'] }}">
        <div class="company-meta">
          @if($export['company']['address'])@foreach(preg_split('/\r\n|\r|\n/', $export['company']['address']) as $addressLine)<div>{{ $addressLine }}</div>@endforeach @endif
          @if($export['company']['phone'])<div>{{ $export['company']['phone'] }}</div>@endif
          @if($export['company']['email'])<div>{{ $export['company']['email'] }}</div>@endif
          @if($export['company']['website'])<div>{{ $export['company']['website'] }}</div>@endif
          @if($export['company']['gstin'])<div>GSTIN: {{ $export['company']['gstin'] }}</div>@endif
        </div>
      </td>
      <td class="meta-right">
        <div class="title">Quotation</div>
        <div class="number">{{ $export['quotationNumber'] }}</div>
        <div class="date">Issued {{ $export['issuedAt'] }}</div>
      </td>
    </tr></table>
  </header>

  <table class="details"><tr>
    <td>
      <div class="eyebrow">Client Details</div>
      <p class="detail"><span class="value">{{ $export['client']['name'] }}</span>@if($export['client']['gstin'])<span style="float:right" class="label">GSTIN: <strong style="color:#27364a">{{ $export['client']['gstin'] }}</strong></span>@endif</p>
      @if($export['client']['address'])<p class="detail address">{{ $export['client']['address'] }}</p>@endif
      <p class="detail"><span class="label" style="display:inline-block;width:18%">PROJECT</span><span class="value">{{ filled($export['client']['project']) ? $export['client']['project'] : '—' }}</span>@if($export['client']['location'])<span style="float:right" class="number">{{ $export['client']['location'] }}</span>@endif</p>
      <p class="detail"><span class="label" style="display:inline-block;width:18%">SUBJECT</span>{{ filled($export['client']['subject']) ? $export['client']['subject'] : '—' }}</p>
      <p class="detail"><span class="label" style="display:inline-block;width:18%">REFERENCE</span><span class="value">{{ filled($export['client']['reference']) ? $export['client']['reference'] : '—' }}</span></p>
    </td>
    <td>
      <div class="eyebrow">Our Details</div>
      <p class="detail"><span class="label">Prepared by</span><span class="value">{{ $export['preparedBy']['name'] }}</span></p>
      @if($export['preparedBy']['phone'])<p class="detail">☎ {{ $export['preparedBy']['phone'] }}</p>@endif
      @if($export['preparedBy']['email'])<p class="detail address">✉ {{ $export['preparedBy']['email'] }}</p>@endif
      <p class="detail"><span class="label">Reviewed by</span><span class="value">{{ $export['reviewedBy']['name'] }}</span></p>
      @if($export['reviewedBy']['phone'])<p class="detail">☎ {{ $export['reviewedBy']['phone'] }}</p>@endif
      @if($export['reviewedBy']['email'])<p class="detail address">✉ {{ $export['reviewedBy']['email'] }}</p>@endif
    </td>
  </tr></table>

  <div class="section-head"><h1 class="section">Bill of Quantities</h1><div class="section-chips"><span class="chip">{{ count($export['categories']) }} Categories</span><span class="chip">{{ collect($export['categories'])->sum('item_count') }} Items</span></div></div>
  @php
    $docCustomColumnCount = $revision->customColumns->count();
    $docColumnWidths = $docCustomColumnCount === 0
      ? [5, 40, 10, 10, 17.5, 17.5]
      : [5, 40, 8, 7, 10, 10, ...array_fill(0, $docCustomColumnCount, 20 / $docCustomColumnCount)];
  @endphp
  <table class="items">
    <colgroup>@foreach($docColumnWidths as $docColumnWidth)<col width="{{ $docColumnWidth }}%" style="width:{{ $docColumnWidth }}%">@endforeach</colgroup>
    <thead><tr><th class="col-num" style="width:{{ $docColumnWidths[0] }}%">#</th><th class="col-spec" style="width:{{ $docColumnWidths[1] }}%">Item / Specification</th><th class="col-unit" style="width:{{ $docColumnWidths[2] }}%">Unit</th><th class="col-qty numeric" style="width:{{ $docColumnWidths[3] }}%">Qty</th><th class="col-rate numeric" style="width:{{ $docColumnWidths[4] }}%">Rate (₹)</th><th class="col-amount numeric" style="width:{{ $docColumnWidths[5] }}%">Amount (₹)</th>@foreach($revision->customColumns as $column)<th class="custom" style="width:{{ $docColumnWidths[$loop->index + 6] }}%">{{ $column->label }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach($export['categories'] as $category)
      <tr class="category"><td colspan="{{ 6 + $revision->customColumns->count() }}"><div class="category-bar"><div class="category-left"><span class="category-accent"></span>{{ $category['name'] }}<span class="category-count">{{ $category['item_count'] }} items</span></div><div class="category-subtotal">SUBTOTAL <strong>₹ {{ $category['subtotal'] }}</strong></div></div>@if($category['description'])<div class="category-desc">{{ $category['description'] }}</div>@endif</td></tr>
      @foreach($category['items'] as $item)
        <tr class="item-row @if($loop->first)category-first-item @endif">
          <td class="item-index" style="width:{{ $docColumnWidths[0] }}%">{{ $item['index'] }}</td>
          <td style="width:{{ $docColumnWidths[1] }}%"><span class="item-title">{{ $item['title'] }}</span>@if($item['description'])<div class="item-description">{{ $item['description'] }}</div>@endif</td>
          <td style="width:{{ $docColumnWidths[2] }}%">{{ $item['unit'] }}</td><td class="numeric" style="width:{{ $docColumnWidths[3] }}%">{{ $item['qty'] }}</td><td class="numeric" style="width:{{ $docColumnWidths[4] }}%">{{ $item['rate'] }}</td><td class="numeric" style="width:{{ $docColumnWidths[5] }}%">{{ $item['amount'] }}</td>
          @foreach($revision->customColumns as $column)
            @php
              $value = $item['line']->customValues->firstWhere('quotation_custom_column_id', $column->id);
            @endphp
            <td class="custom" style="width:{{ $docColumnWidths[$loop->index + 6] }}%">
              @if($column->value_type === 'image' && $value?->image_data_uri)
                @if($value?->image_url)<a href="{{ $value->image_url }}" target="_blank"><img src="{{ $value->image_data_uri }}" alt="Open attached image in browser"></a>@else<img src="{{ $value->image_data_uri }}" alt="Attached image">@endif
              @elseif($column->value_type === 'image' && $value?->image_url)
                <a href="{{ $value->image_url }}" target="_blank">Open image</a>
              @elseif($column->value_type !== 'image')
                {{ $value?->text_value }}
              @endif
            </td>
          @endforeach
        </tr>
      @endforeach
    @endforeach
    </tbody>
  </table>

  <table class="totals"><tr><td>Subtotal</td><td class="numeric">₹ {{ $export['subtotal'] }}</td></tr><tr><td>Tax ({{ $export['taxPercent'] }}%)</td><td class="numeric">₹ {{ $export['taxAmount'] }}</td></tr><tr class="grand"><td>Grand Total</td><td class="numeric">₹ {{ $export['grandTotal'] }}</td></tr></table>

  @foreach(['Terms & Conditions' => 'terms', 'Inclusions' => 'inclusions', 'Exclusions' => 'exclusions'] as $heading => $field)
    @if(filled($export[$field]))
      <section class="extra">
        <h2>{{ $heading }}</h2>
        @if($field === 'terms')
          @php
            $termsRows = array_chunk($export['termsItems'], 2);
          @endphp
          <table class="term-list"><tbody>@foreach($termsRows as $pairIndex => $pair)<tr>@foreach($pair as $termOffset => $term)
            @php
              $termNumber = ($pairIndex * 2) + $termOffset + 1;
            @endphp
            <td @if(count($pair) === 1)class="full-term" colspan="2"@endif><table class="term-row"><tr><td class="term-number-cell"><span class="term-index">{{ str_pad((string) $termNumber, 2, '0', STR_PAD_LEFT) }}</span></td><td>{{ $term }}</td></tr></table></td>
          @endforeach</tr>@endforeach</tbody></table>
        @else<p class="plain-text">{{ $export[$field] }}</p>@endif
      </section>
    @endif
  @endforeach

  <table class="footer"><tr><td><span class="dots">● ● ●</span> {{ $export['company']['name'] }} · {{ $export['quotationNumber'] }}</td><td class="numeric">Page <span style="mso-field-code: PAGE">1</span> of <span style="mso-field-code: NUMPAGES">1</span></td></tr></table>
</article>
</body>
</html>

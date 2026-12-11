<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Quotation {{ $export['quotationNumber'] }} — {{ $export['company']['name'] }}</title>
<style>
@page { size: A4; margin: 14mm 13mm 16mm; }
* { box-sizing: border-box; }
body { margin: 0; color: #252329; font: 10pt/1.45 'Plus Jakarta Sans', Arial, sans-serif; }
.document { border-top: 4px solid #1e2022; }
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
.section { margin: 0 18px 8px; font-size: 14pt; font-weight: 700; }
.items { width: calc(100% - 36px); margin: 0 18px; table-layout: fixed; }
.items th, .items td { border-bottom: 1px solid #e2e8f0; padding: 8px; text-align: left; vertical-align: top; }
.items th { background: #f4f1ee; color: #475569; font-size: 8pt; text-transform: uppercase; }
.items .col-num { width: 7%; white-space: nowrap; }
.items .col-spec { width: 39%; }
.items .col-unit { width: 12%; }
.items .col-qty { width: 10%; }
.items .col-rate, .items .col-amount { width: 16%; }
.category td { background: #f8eeee; border-bottom: 1px solid #e2e8f0; font-weight: 700; }
.category-info { width: 60%; }
.category-subtotal { text-align: right !important; white-space: nowrap; }
.category-desc { display: block; margin-top: 3px; color: #64748b; font-size: 8.5pt; font-weight: 400; }
.item-index { white-space: nowrap; font-variant-numeric: tabular-nums; }
.item-title { display: block; font-weight: 700; }
.item-description { margin-top: 4px; color: #475569; white-space: pre-wrap; }
.numeric { text-align: right !important; white-space: nowrap; font-variant-numeric: tabular-nums; }
.totals { width: 45%; margin: 14px 18px 0 auto; }
.totals td { padding: 5px 7px; border-bottom: 1px solid #e2e8f0; }
.totals .grand td { border-top: 2px solid #802e31; color: #802e31; font-size: 12pt; font-weight: 800; }
.extra { margin: 18px; page-break-inside: avoid; }
.extra h2 { margin: 0 0 7px; color: #252329; font-size: 12pt; }
.term-list { margin: 0; padding-left: 22px; column-count: 2; column-gap: 26px; }
.term-list li { margin: 0 0 6px; padding-left: 3px; break-inside: avoid; }
.plain-text { margin: 0; white-space: pre-wrap; }
.custom { font-size: 8.5pt; color: #475569; }
.footer { margin-top: 20px; border-top: 1px solid #e2e8f0; color: #64748b; font-size: 8pt; }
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
          @if($export['company']['address'])<div>{{ $export['company']['address'] }}</div>@endif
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
      <p class="detail"><span class="value">{{ $export['client']['name'] }}</span></p>
      <p class="detail"><span class="label">GSTIN</span>{{ $export['client']['gstin'] ?: '—' }}</p>
      @if($export['client']['address'])<p class="detail address">{{ $export['client']['address'] }}</p>@endif
      @foreach(['Project' => 'project', 'Location' => 'location', 'Subject' => 'subject', 'Reference' => 'reference'] as $label => $field)
        <p class="detail"><span class="label">{{ $label }}</span>{{ filled($export['client'][$field]) ? $export['client'][$field] : '—' }}</p>
      @endforeach
    </td>
    <td>
      <div class="eyebrow">Our Details</div>
      <p class="detail"><span class="label">Prepared by</span><span class="value">{{ $export['preparedBy']['name'] }}</span></p>
      @if($export['preparedBy']['email'])<p class="detail address">{{ $export['preparedBy']['email'] }}</p>@endif
      <p class="detail"><span class="label">Reviewed by</span><span class="value">{{ $export['reviewedBy']['name'] }}</span></p>
      @if($export['reviewedBy']['email'])<p class="detail address">{{ $export['reviewedBy']['email'] }}</p>@endif
    </td>
  </tr></table>

  <h1 class="section">Bill of Quantities</h1>
  <table class="items">
    <thead><tr><th class="col-num">#</th><th class="col-spec">Item / Specification</th><th class="col-unit">Unit</th><th class="col-qty numeric">Qty</th><th class="col-rate numeric">Rate (₹)</th><th class="col-amount numeric">Amount (₹)</th>@foreach($revision->customColumns as $column)<th class="custom">{{ $column->label }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach($export['categories'] as $category)
      <tr class="category">
        <td colspan="3" class="category-info">{{ $category['name'] }} · {{ $category['item_count'] }} items @if($category['description'])<span class="category-desc">{{ $category['description'] }}</span>@endif</td>
        <td colspan="2" class="category-subtotal">Subtotal</td><td class="numeric">₹ {{ $category['subtotal'] }}</td>
      </tr>
      @foreach($category['items'] as $item)
        <tr>
          <td class="item-index">{{ $item['index'] }}</td>
          <td><span class="item-title">{{ $item['title'] }}</span>@if($item['description'])<div class="item-description">{{ $item['description'] }}</div>@endif</td>
          <td>{{ $item['unit'] }}</td><td class="numeric">{{ $item['qty'] }}</td><td class="numeric">{{ $item['rate'] }}</td><td class="numeric">{{ $item['amount'] }}</td>
          @foreach($revision->customColumns as $column)@php($value = $item['line']->customValues->firstWhere('quotation_custom_column_id', $column->id))<td class="custom">{{ $column->value_type === 'image' ? ($value?->private_image_path ? '[Image attached]' : '') : ($value?->text_value ?? '') }}</td>@endforeach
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
        @if($field === 'terms')<ol class="term-list">@foreach(preg_split('/\r\n|\r|\n/', $export[$field]) as $term)@if(filled(trim($term)))<li>{{ trim(preg_replace('/^\s*\d+[.)]\s*/', '', $term)) }}</li>@endif @endforeach</ol>
        @else<p class="plain-text">{{ $export[$field] }}</p>@endif
      </section>
    @endif
  @endforeach

  <table class="footer"><tr><td><span class="dots">● ● ●</span> {{ $export['company']['name'] }} · {{ $export['quotationNumber'] }}</td><td class="numeric">Page <span style="mso-field-code: PAGE">1</span></td></tr></table>
</article>
</body>
</html>

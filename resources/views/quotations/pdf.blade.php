<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Quotation {{ $export['quotationNumber'] }} — {{ $export['company']['name'] }}</title>
<style>
@page { size: A4 portrait; margin: 14mm 12mm 18mm; }
body { margin:0; color:#252329; font:9px/1.45 'Plus Jakarta Sans','DejaVu Sans',sans-serif; }
.document { border-top:4px solid #1e2022; position:relative; }
.accent { height:4px; width:130px; margin:-4px 0 0 auto; background:#932428; }
.header { padding:16px 12px 12px; }
.header-table,.details,.items,.totals,.terms-table,.footer { width:100%; border-collapse:collapse; }
.header-table td { border:0; padding:0; vertical-align:top; }
.logo { width:155px; height:auto; }
.company-meta { margin-top:5px; color:#475569; font-size:8px; line-height:1.5; }
.right { text-align:right; }
.title { font-size:22px; font-weight:bold; line-height:1.1; }
.number { display:inline-block; margin-top:7px; padding:4px 8px; background:#f8fafc; border:1px solid #e2e8f0; font-size:10px; font-weight:bold; }
.date { margin-top:4px; color:#64748b; }
.details { margin:0 12px 12px; width:calc(100% - 24px); border:1px solid #e2e8f0; }
.details td { width:50%; padding:10px 12px; vertical-align:top; }
.details td+td { border-left:1px solid #e2e8f0; }
.eyebrow { margin-bottom:6px; color:#64748b; font-size:8px; font-weight:bold; letter-spacing:.08em; }
.detail { margin:0 0 5px; }
.label { color:#64748b; font-size:8px; }
.value { font-weight:bold; }
.client-address { margin:3px 0 6px; color:#475569; }
.section { margin:0 12px 6px; font-size:13px; }
.items { width:calc(100% - 24px); margin:0 12px; table-layout:fixed; }
.items thead { display:table-header-group; }
.items th,.items td { border-bottom:1px solid #e2e8f0; padding:7px 6px; vertical-align:top; overflow-wrap:anywhere; line-height:19px; }
.items th { background:#f4f1ee; color:#475569; font-size:7px; text-align:left; text-transform:uppercase; }
.items .col-num { width:7%; white-space:nowrap; }
.items .col-spec { width:39%; }
.items .col-unit { width:12%; }
.items .col-qty { width:10%; }
.items .col-rate,.items .col-amount { width:16%; }
.category { page-break-inside:avoid; }
.category td { background:#f8eeee; font-weight:bold; }
.category-info { width:60%; }
.category-desc { display:block; margin-top:2px; color:#64748b; font-weight:normal; font-size:8px; line-height:1.35; }
.category-subtotal { text-align:right; white-space:nowrap; }
.item-row { page-break-inside:avoid; }
.index { white-space:nowrap; font-variant-numeric:tabular-nums; }
.item-title { font-weight:bold; }
.description { display:block; margin-top:3px; color:#475569; white-space:pre-wrap; font-weight:normal; }
.num { text-align:right; white-space:nowrap; font-variant-numeric:tabular-nums; }
.custom { color:#475569; font-size:8px; }
.custom-image { max-width:68px; max-height:54px; }
.totals { width:47%; margin:12px 12px 0 auto; }
.totals td { padding:5px 7px; border-bottom:1px solid #e2e8f0; }
.grand td { border-top:2px solid #802e31; color:#802e31; font-size:11px; font-weight:bold; }
.extra { margin:14px 12px 0; page-break-inside:avoid; }
.extra h2 { margin:0 0 6px; font-size:11px; }
.terms-table td { width:50%; padding:0 10px 0 0; vertical-align:top; }
.term { margin:0 0 5px; }
.plain { white-space:pre-wrap; }
.footer { position:fixed; bottom:-11mm; left:0; color:#64748b; font-size:8px; }
.footer td { border:0; padding:5px 12px 0; }
.dots { color:#802e31; }
.page-counter:after { content:counter(page); }
.draft-watermark { position:fixed; top:38%; left:-10%; width:120%; transform:rotate(-38deg); text-align:center; color:#7f2930; opacity:.14; font-size:82px; font-weight:bold; letter-spacing:18px; white-space:nowrap; }
</style>
</head>
<body>
@if($isDraftDownload ?? false)<div class="draft-watermark">DRAFT</div>@endif
<article class="document">
  <div class="accent"></div>
  <header class="header">
    <table class="header-table"><tr>
      <td>
        <img class="logo" src="data:image/jpeg;base64,{{ base64_encode(file_get_contents(public_path('images/elite-space-interiors-logo.jpeg'))) }}" alt="{{ $export['company']['name'] }}">
        <div class="company-meta">
          @if($export['company']['address'])<div>{{ $export['company']['address'] }}</div>@endif
          @if($export['company']['phone'])<div>{{ $export['company']['phone'] }}</div>@endif
          @if($export['company']['email'])<div>{{ $export['company']['email'] }}</div>@endif
          @if($export['company']['website'])<div>{{ $export['company']['website'] }}</div>@endif
          @if($export['company']['gstin'])<div>GSTIN: {{ $export['company']['gstin'] }}</div>@endif
        </div>
      </td>
      <td class="right"><div class="title">Quotation</div><div class="number">{{ $export['quotationNumber'] }}</div><div class="date">Issued {{ $export['issuedAt'] }}</div></td>
    </tr></table>
  </header>

  <table class="details"><tr>
    <td>
      <div class="eyebrow">CLIENT DETAILS</div>
      <p class="detail"><span class="value">{{ $export['client']['name'] }}</span></p>
      <p class="detail"><span class="label">GSTIN</span><br>{{ $export['client']['gstin'] ?: '—' }}</p>
      @if($export['client']['address'])<p class="client-address">{{ $export['client']['address'] }}</p>@endif
      @foreach(['Project' => 'project', 'Location' => 'location', 'Subject' => 'subject', 'Reference' => 'reference'] as $label => $field)
        <p class="detail"><span class="label">{{ strtoupper($label) }}</span><br>{{ filled($export['client'][$field]) ? $export['client'][$field] : '—' }}</p>
      @endforeach
    </td>
    <td>
      <div class="eyebrow">OUR DETAILS</div>
      <p class="detail"><span class="label">Prepared by</span><br><span class="value">{{ $export['preparedBy']['name'] }}</span></p>
      @if($export['preparedBy']['email'])<p class="detail">{{ $export['preparedBy']['email'] }}</p>@endif
      <p class="detail"><span class="label">Reviewed by</span><br><span class="value">{{ $export['reviewedBy']['name'] }}</span></p>
      @if($export['reviewedBy']['email'])<p class="detail">{{ $export['reviewedBy']['email'] }}</p>@endif
    </td>
  </tr></table>

  @if(count($revision->custom_fields ?? []))
    @php($quotationCustomFieldDefinitions = app(\App\Services\ModuleConfigurationService::class)->fields('quotations'))
    <table class="details"><tr>@foreach($revision->custom_fields as $fieldId => $value)<td><span class="label">{{ $quotationCustomFieldDefinitions[$fieldId]['label'] ?? 'Additional field' }}</span><br>{{ is_bool($value) ? ($value ? 'Yes' : 'No') : ($value ?: '—') }}</td>@if($loop->iteration % 2 === 0 && !$loop->last)</tr><tr>@endif @endforeach</tr></table>
  @endif

  <h1 class="section">Bill of Quantities</h1>
  <table class="items">
    <thead><tr><th class="col-num">#</th><th class="col-spec">Item / Specification</th><th class="col-unit">Unit</th><th class="col-qty num">Qty</th><th class="col-rate num">Rate (₹)</th><th class="col-amount num">Amount (₹)</th>@foreach($revision->customColumns as $column)<th class="custom">{{ $column->label }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach($export['categories'] as $category)
      <tr class="category"><td colspan="3" class="category-info">{{ $category['name'] }} · {{ $category['item_count'] }} items @if($category['description'])<span class="category-desc">{{ $category['description'] }}</span>@endif</td><td colspan="2" class="category-subtotal">Subtotal</td><td class="num">₹ {{ $category['subtotal'] }}</td></tr>
      @foreach($category['items'] as $item)
        <tr class="item-row">
          <td class="index">{{ $item['index'] }}</td>
          <td><span class="item-title">{{ $item['title'] }}</span>@if($item['description'])<span class="description">{{ $item['description'] }}</span>@endif</td>
          <td>{{ $item['unit'] }}</td><td class="num">{{ $item['qty'] }}</td><td class="num">{{ $item['rate'] }}</td><td class="num">{{ $item['amount'] }}</td>
          @foreach($revision->customColumns as $column)@php($customValue = $item['line']->customValues->firstWhere('quotation_custom_column_id', $column->id))<td class="custom">@if($column->value_type === 'image' && $customValue?->image_data_uri)<img class="custom-image" src="{{ $customValue->image_data_uri }}">@elseif($column->value_type === 'image')Image unavailable @else{{ $customValue?->text_value }}@endif</td>@endforeach
        </tr>
      @endforeach
    @endforeach
    </tbody>
  </table>

  <table class="totals"><tr><td>Subtotal</td><td class="num">₹ {{ $export['subtotal'] }}</td></tr><tr><td>Tax ({{ $export['taxPercent'] }}%)</td><td class="num">₹ {{ $export['taxAmount'] }}</td></tr><tr class="grand"><td>Grand Total</td><td class="num">₹ {{ $export['grandTotal'] }}</td></tr></table>

  @if($export['termsItems'])
    <section class="extra"><h2>Terms &amp; Conditions</h2><table class="terms-table"><tr>
      @foreach(array_chunk($export['termsItems'], (int) ceil(count($export['termsItems']) / 2)) as $columnTerms)
        <td>@foreach($columnTerms as $term)<p class="term">• {{ $term }}</p>@endforeach</td>
      @endforeach
    </tr></table></section>
  @endif
  @if(filled($export['inclusions']))<section class="extra"><h2>Inclusions</h2><div class="plain">{{ $export['inclusions'] }}</div></section>@endif
  @if(filled($export['exclusions']))<section class="extra"><h2>Exclusions</h2><div class="plain">{{ $export['exclusions'] }}</div></section>@endif

  <table class="footer"><tr><td><span class="dots">● ● ●</span> {{ $export['company']['name'] }} · {{ $export['quotationNumber'] }}</td><td class="right">Page <span class="page-counter"></span></td></tr></table>
</article>
</body>
</html>

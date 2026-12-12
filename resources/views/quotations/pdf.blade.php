<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Quotation {{ $export['quotationNumber'] }} — {{ $export['company']['name'] }}</title>
<style>
@page { size: A4 {{ $revision->customColumns->count() > 3 ? 'landscape' : 'portrait' }}; margin: 12mm 0 3mm; }
* { box-sizing: border-box; }
html, body { width: 100%; margin: 0; background: #fff; color: #0f172a; font: 10px/1.4 'DejaVu Sans', sans-serif; }
.document { position: relative; margin-left: 3mm; margin-right: 3mm; }
.top-accent, .header-table, .details, .section-head, .items, .totals-wrap, .terms-box, .footer { width: 100%; border-collapse: collapse; }
.top-accent { margin: 0 0 16px; }
.top-accent td { height: 4px; padding: 0; font-size: 0; line-height: 0; border: 0; }
.top-accent-dark { width: 80%; background: #1e2022; }
.top-accent-red { width: 20%; background: #932428; }

.header-table { margin-bottom: 14px; border-bottom: 1px solid #e2e8f0; }
.header-table td { padding: 0 0 14px; border: 0; vertical-align: top; }
.header-left { width: 65%; }
.header-right { width: 35%; text-align: right; }
.logo { width: 164px; height: auto; margin-bottom: 8px; }
.company-meta { color: #475569; font-size: 9px; line-height: 1.45; }
.company-meta-line { margin: 0 0 2px; }
.company-meta-item { display: inline-block; margin-right: 6px; white-space: nowrap; }
.company-gstin { display: inline-block; padding: 1px 5px; border: 1px solid #e2e8f0; background: #f8fafc; color: #334155; font-size: 8.5px; font-weight: bold; white-space: nowrap; }
.title { margin-bottom: 16px; color: #0f172a; font-size: 22px; font-weight: bold; }
.number { display: inline-block; margin-bottom: 5px; padding: 5px 9px; border: 1px solid #e2e8f0; border-radius: 5px; background: #f8fafc; color: #1e293b; font-size: 10.5px; font-weight: bold; }
.doc-badge-dot { display: inline-block; width: 6px; height: 6px; margin-right: 5px; border-radius: 3px; background: #932428; vertical-align: middle; font-size: 0; line-height: 0; }
.date { color: #64748b; font-size: 9px; }

/* Details Grid: scoped to panel classes so nested tables never inherit borders or 50% widths */
.details { margin-bottom: 18px; border: 1px solid #e2e8f0; }
.details td.client-panel { width: 55%; padding: 13px 15px; background: #f8fafc; vertical-align: top; border: 0; }
.details td.our-panel { width: 45%; padding: 13px 15px; background: #fff; vertical-align: top; border: 0; border-left: 1px solid #e2e8f0; }
.details td.custom-field-panel { width: 50%; padding: 8px 12px; background: #f8fafc; vertical-align: top; border: 0; border-bottom: 1px solid #e2e8f0; }
.details td.custom-field-panel + td.custom-field-panel { border-left: 1px solid #e2e8f0; }

.eyebrow { margin-bottom: 7px; color: #64748b; font-size: 8.5px; font-weight: bold; letter-spacing: .06em; text-transform: uppercase; }
.eyebrow-bar { display: inline-block; width: 9px; height: 2px; margin-right: 5px; background: #932428; vertical-align: middle; font-size: 0; line-height: 0; }

.client-head { width: 100%; margin-bottom: 3px; border-collapse: collapse; table-layout: fixed; }
.client-head td { padding: 0; border: 0; vertical-align: baseline; }
.client-head td.client-name { width: 56%; color: #0f172a; font-size: 12px; font-weight: bold; }
.client-head td.client-gstin { width: 44%; color: #64748b; font-size: 8.5px; text-align: right; white-space: nowrap; }
.client-gstin strong { color: #334155; }
.client-address { margin: 3px 0 7px; color: #475569; font-size: 9px; line-height: 1.4; }
.details-divider { margin-top: 7px; padding-top: 7px; border-top: 1px dashed #cbd5e1; }

.kv-table { width: 100%; border-collapse: collapse; }
.kv-table td { padding: 2.5px 0; border: none; vertical-align: top; font-size: 9px; line-height: 1.4; }
.kv-label { width: 66px; color: #64748b; font-size: 7.5px !important; font-weight: bold; text-transform: uppercase; }
.kv-value { color: #1e293b; }
.location-pill { display: inline-block; margin-left: 5px; padding: 1px 6px; border: 1px solid #e2e8f0; border-radius: 8px; background: #fff; color: #475569; font-size: 7.5px; }

.contact-role { color: #64748b; font-size: 8px; font-weight: bold; }
.contact-name { margin: 1px 0 3px; color: #0f172a; font-size: 12px; font-weight: bold; }
.contact-channel { color: #334155; font-size: 9px; line-height: 1.4; }
.contact-channel div { margin: 0 0 2px; }

.section-head { margin-bottom: 7px; padding-left: 2px; }
.section-head td { padding: 0; border: 0; vertical-align: middle; }
.section-title { font-size: 10px; font-weight: bold; margin-bottom: 0; }
.section-chips { text-align: right; white-space: nowrap; }
.chip { display: inline-block; margin-left: 4px; padding: 2px 6px; border: 1px solid #e2e8f0; border-radius: 4px; background: #f1f5f9; color: #475569; font-size: 8.5px; font-weight: bold; }

.items { table-layout: fixed; border: 1px solid #e2e8f0; }
.items thead { display: table-header-group; }
.items th { padding: 8px 7px; border: 1px solid #1e2022; background-color: #1e2022; color: #e2e8f0; font-size: 8px; font-weight: bold; text-align: left; text-transform: uppercase; }
.items td { padding: 9px 7px; border-bottom: 1px solid #e2e8f0; background: #fff; vertical-align: top; color: #334155; font-size: 9px; line-height: 1.45; }
.items .col-num { text-align: center; }
.items .col-qty, .items .col-rate, .items .col-amount { text-align: right; }
.num { text-align: right !important; white-space: nowrap; font-variant-numeric: tabular-nums; }

.category-row { page-break-inside: avoid; }
.category-row > td { padding: 7px 8px; border-top: 1px solid #cbd5e1; border-bottom: 1px solid #e2e8f0; background: #f1f5f9; }
.category-bar { width: 100%; border-collapse: collapse; }
.category-bar td { padding: 0; border: 0; background: transparent; vertical-align: middle; }
.category-main { width: 68%; }
.category-accent { display: inline-block; width: 3px; height: 11px; margin-right: 5px; background: #932428; vertical-align: middle; font-size: 0; line-height: 0; }
.category-name { color: #0f172a; font-size: 10px; font-weight: bold; vertical-align: middle; }
.category-count { display: inline-block; margin-left: 5px; padding: 1px 5px; border: 1px solid #e2e8f0; border-radius: 8px; background: #fff; color: #64748b; font-size: 7px; font-weight: bold; vertical-align: middle; }
.category-subtotal { color: #334155; font-size: 8px; font-weight: bold; text-align: right; white-space: nowrap; }
.category-subtotal span { margin-right: 4px; color: #64748b; font-size: 7px; font-weight: normal; text-transform: uppercase; }
.category-desc { margin: 4px 0 0 8px; color: #475569; font-size: 8.5px; line-height: 1.4; font-weight: normal; }

.item-row { page-break-inside: avoid; }
.category-first-item { page-break-before: avoid; }
.cell-num { color: #64748b !important; font-weight: bold; text-align: center; white-space: nowrap; }
.item-title { margin: 0 0 3px; color: #0f172a; font-size: 10.5px; font-weight: bold; }
.item-desc { margin: 0; color: #475569; font-size: 8.5px; line-height: 1.45; white-space: pre-wrap; }
.cell-amount { color: #0f172a !important; font-weight: bold; text-align: right; white-space: nowrap; }
.custom { color: #475569 !important; font-size: 7.5px !important; overflow-wrap: anywhere; word-wrap: break-word; }
.items th.custom { color: #e2e8f0 !important; white-space: normal; }
.custom-image { max-width: 68px; max-height: 54px; }

.totals-wrap { margin-top: 10px; margin-bottom: 12px; page-break-inside: avoid; }
.totals-wrap > tbody > tr > td { padding: 0; border: 0; text-align: right; }
.totals { width: 45%; margin-left: auto; border-collapse: collapse; border: 1px solid #e2e8f0; background: #f8fafc; }
.totals td { padding: 6px 8px; border: 0; border-bottom: 1px solid #e2e8f0; color: #475569; font-size: 9px; }
.totals td:last-child { color: #1e293b; font-weight: bold; text-align: right; white-space: nowrap; }
.totals tr.grand td { padding: 8px; border: 0 !important; background-color: #1e2022; color: #fff !important; font-size: 10px; font-weight: bold; }

.terms-box { margin-top: 12px; border-collapse: collapse; page-break-inside: avoid; }
.terms-box > tbody > tr > td { padding: 10px 12px; border: 1px solid #e2e8f0; background-color: #f8fafc; }
.terms-grid { width: 100%; margin-top: 6px; border-collapse: collapse; }
.terms-grid > tbody > tr > td { width: 50%; padding: 3px 10px 3px 0; border: none; vertical-align: top; }
.terms-grid > tbody > tr > td.full-term { width: 100%; padding-right: 0; }
.term-row { width: 100%; border-collapse: collapse; }
.term-row td { padding: 0; border: none; vertical-align: top; color: #475569; font-size: 8.5px; line-height: 1.45; }
.term-number-cell { width: 26px; padding-right: 5px !important; }
.term-index { display: block; width: 21px; padding: 1px 2px; border: 1px solid #e2e8f0; border-radius: 3px; background: #fff; color: #932428; font-size: 7px; font-weight: bold; text-align: center; }

.extra { margin-top: 12px; page-break-inside: avoid; }
.extra h2 { margin: 0 0 5px; color: #1e293b; font-size: 10px; }
.plain { margin: 0; color: #475569; font-size: 8px; line-height: 1.45; white-space: pre-wrap; }

.footer { position: fixed; bottom: -11mm; left: 18mm; right: 18mm; height: 16px; border-top: 1px solid #e2e8f0; color: #64748b; font-size: 8px; }
.footer td { padding-top: 4px; border: 0; }
.bottom-dot { display: inline-block; width: 5px; height: 5px; margin-right: 2px; border-radius: 3px; font-size: 0; line-height: 0; vertical-align: middle; }
.draft-watermark { position: fixed; z-index: 9999; top: 38%; left: -10%; width: 120%; transform: rotate(-38deg); color: #7f2930; font-size: 82px; font-weight: bold; letter-spacing: 18px; opacity: .14; text-align: center; white-space: nowrap; }
</style>
</head>
<body>
<table class="footer">
  <tr>
    <td>
      <span class="bottom-dot" style="background:#18181b">&nbsp;</span>
      <span class="bottom-dot" style="background:#932428">&nbsp;</span>
      <span class="bottom-dot" style="background:#64748b;margin-right:5px">&nbsp;</span>
      <strong>{{ $export['company']['name'] }}</strong> &middot; {{ $export['quotationNumber'] }}
    </td>
    <td></td>
  </tr>
</table>

<div class="document">
  <table class="top-accent"><tr><td class="top-accent-dark">&nbsp;</td><td class="top-accent-red">&nbsp;</td></tr></table>

  <table class="header-table">
    <tr>
      <td class="header-left">
        <img class="logo" src="data:image/jpeg;base64,{{ base64_encode(file_get_contents(public_path('images/elite-space-interiors-logo.jpeg'))) }}" alt="{{ $export['company']['name'] }}">
        <div class="company-meta">
          @if($export['company']['address'])
            @foreach(preg_split('/\r\n|\r|\n/', $export['company']['address']) as $addressLine)
              <div class="company-meta-line">{{ $addressLine }}</div>
            @endforeach
          @endif
          @if($export['company']['phone'] || $export['company']['email'])
            <div class="company-meta-line">
              @if($export['company']['phone'])<span class="company-meta-item">{{ $export['company']['phone'] }}</span>@endif
              @if($export['company']['phone'] && $export['company']['email'])&middot; @endif
              @if($export['company']['email'])<span class="company-meta-item">{{ $export['company']['email'] }}</span>@endif
            </div>
          @endif
          @if($export['company']['website'] || $export['company']['gstin'])
            <div class="company-meta-line">
              @if($export['company']['website'])<span class="company-meta-item">{{ $export['company']['website'] }}</span>@endif
              @if($export['company']['website'] && $export['company']['gstin'])&middot; @endif
              @if($export['company']['gstin'])<span class="company-gstin">GSTIN: {{ $export['company']['gstin'] }}</span>@endif
            </div>
          @endif
        </div>
      </td>
      <td class="header-right">
        <div class="title">Quotation</div>
        <div><span class="number"><span class="doc-badge-dot">&nbsp;</span>{{ $export['quotationNumber'] }}</span></div>
        <div class="date">Issued <strong>{{ $export['issuedAt'] }}</strong></div>
      </td>
    </tr>
  </table>

  <table class="details">
    <tr>
      <td class="client-panel">
        <div class="eyebrow"><span class="eyebrow-bar">&nbsp;</span>Client Details</div>
        <table class="client-head">
          <tr>
            <td class="client-name">{{ $export['client']['name'] }}</td>
            @if($export['client']['gstin'])<td class="client-gstin">GSTIN: <strong>{{ $export['client']['gstin'] }}</strong></td>@endif
          </tr>
        </table>
        @if($export['client']['address'])<div class="client-address">{{ $export['client']['address'] }}</div>@endif
        <div class="details-divider">
          <table class="kv-table">
            <tr>
              <td class="kv-label">Project</td>
              <td class="kv-value">
                <strong>{{ filled($export['client']['project']) ? $export['client']['project'] : '—' }}</strong>
                @if($export['client']['location']) <span class="location-pill">{{ $export['client']['location'] }}</span>@endif
              </td>
            </tr>
            <tr>
              <td class="kv-label">Subject</td>
              <td class="kv-value">{{ filled($export['client']['subject']) ? $export['client']['subject'] : '—' }}</td>
            </tr>
            <tr>
              <td class="kv-label">Reference</td>
              <td class="kv-value"><strong>{{ filled($export['client']['reference']) ? $export['client']['reference'] : '—' }}</strong></td>
            </tr>
          </table>
        </div>
      </td>
      <td class="our-panel">
        <div class="eyebrow"><span class="eyebrow-bar">&nbsp;</span>Our Details</div>
        <div class="contact-role">Prepared by</div>
        <div class="contact-name">{{ $export['preparedBy']['name'] }}</div>
        <div class="contact-channel">
          @if($export['preparedBy']['phone'])<div>{{ $export['preparedBy']['phone'] }}</div>@endif
          @if($export['preparedBy']['email'])<div>{{ $export['preparedBy']['email'] }}</div>@endif
        </div>
        <div class="details-divider">
          <div class="contact-role">Reviewed by</div>
          <div class="contact-name">{{ $export['reviewedBy']['name'] }}</div>
          <div class="contact-channel">
            @if($export['reviewedBy']['phone'])<div>{{ $export['reviewedBy']['phone'] }}</div>@endif
            @if($export['reviewedBy']['email'])<div>{{ $export['reviewedBy']['email'] }}</div>@endif
          </div>
        </div>
      </td>
    </tr>
  </table>

  @if(count($revision->custom_fields ?? []))
    @php
      $quotationCustomFieldDefinitions = app(\App\Services\ModuleConfigurationService::class)->fields('quotations');
    @endphp
    <table class="details">
      <tr>
        @foreach($revision->custom_fields as $fieldId => $value)
          <td class="custom-field-panel">
            <span class="kv-label">{{ $quotationCustomFieldDefinitions[$fieldId]['label'] ?? 'Additional field' }}</span><br>
            {{ is_bool($value) ? ($value ? 'Yes' : 'No') : ($value ?: '—') }}
          </td>
          @if($loop->iteration % 2 === 0 && !$loop->last)</tr><tr>@endif
        @endforeach
      </tr>
    </table>
  @endif

  <table class="section-head">
    <tr>
      <td><div class="eyebrow section-title"><span class="eyebrow-bar">&nbsp;</span>Bill of Quantities</div></td>
      <td class="section-chips">
        <span class="chip">{{ count($export['categories']) }} Categories</span>
        <span class="chip">{{ collect($export['categories'])->sum('item_count') }} Items</span>
      </td>
    </tr>
  </table>

  @php
    $pdfCustomColumnCount = $revision->customColumns->count();
    if ($pdfCustomColumnCount === 0) {
      $pdfColumnWidths = [5, 40, 10, 10, 17.5, 17.5];
    } else {
      $pdfColumnWidths = [5, 40, 8, 7, 10, 10];
      $pdfColumnWidths = [...$pdfColumnWidths, ...array_fill(0, $pdfCustomColumnCount, 20 / $pdfCustomColumnCount)];
    }
  @endphp
  <table class="items">
    <colgroup>
      @foreach($pdfColumnWidths as $pdfColumnWidth)<col width="{{ $pdfColumnWidth }}%" style="width: {{ $pdfColumnWidth }}%">@endforeach
    </colgroup>
    <thead>
      <tr>
        <th class="col-num" style="width:{{ $pdfColumnWidths[0] }}%">#</th>
        <th class="col-spec" style="width:{{ $pdfColumnWidths[1] }}%">Item / Specification</th>
        <th class="col-unit" style="width:{{ $pdfColumnWidths[2] }}%">Unit</th>
        <th class="col-qty" style="width:{{ $pdfColumnWidths[3] }}%">Qty</th>
        <th class="col-rate" style="width:{{ $pdfColumnWidths[4] }}%">Rate (₹)</th>
        <th class="col-amount" style="width:{{ $pdfColumnWidths[5] }}%">Amount (₹)</th>
        @foreach($revision->customColumns as $column)<th class="custom" style="width:{{ $pdfColumnWidths[$loop->index + 6] }}%">{{ $column->label }}</th>@endforeach
      </tr>
    </thead>
    <tbody>
    @foreach($export['categories'] as $category)
      <tr class="category-row">
        <td colspan="{{ 6 + $revision->customColumns->count() }}">
          <table class="category-bar">
            <tr>
              <td class="category-main">
                <span class="category-accent">&nbsp;</span>
                <span class="category-name">{{ $category['name'] }}</span>
                <span class="category-count">{{ $category['item_count'] }} items</span>
              </td>
              <td class="category-subtotal"><span>Subtotal</span>₹ {{ $category['subtotal'] }}</td>
            </tr>
          </table>
          @if($category['description'])<div class="category-desc">{{ $category['description'] }}</div>@endif
        </td>
      </tr>
      @foreach($category['items'] as $item)
        <tr class="item-row @if($loop->first)category-first-item @endif">
          <td class="cell-num" style="width:{{ $pdfColumnWidths[0] }}%">{{ $item['index'] }}</td>
          <td style="width:{{ $pdfColumnWidths[1] }}%">
            <div class="item-title">{{ $item['title'] }}</div>
            @if($item['description'])
              @php
                $itemDescription = preg_replace('/\R{2,}/', "\n", trim((string) $item['description']));
              @endphp
              <div class="item-desc">{{ $itemDescription }}</div>
            @endif
          </td>
          <td style="width:{{ $pdfColumnWidths[2] }}%">{{ $item['unit'] }}</td>
          <td class="num" style="width:{{ $pdfColumnWidths[3] }}%">{{ $item['qty'] }}</td>
          <td class="num" style="width:{{ $pdfColumnWidths[4] }}%">{{ $item['rate'] }}</td>
          <td class="cell-amount" style="width:{{ $pdfColumnWidths[5] }}%">{{ $item['amount'] }}</td>
          @foreach($revision->customColumns as $column)
            @php
              $customValue = $item['line']->customValues->firstWhere('quotation_custom_column_id', $column->id);
            @endphp
            <td class="custom" style="width:{{ $pdfColumnWidths[$loop->index + 6] }}%">
              @if($column->value_type === 'image' && $customValue?->image_data_uri)
                @if($customValue?->image_url)<a href="{{ $customValue->image_url }}" target="_blank"><img class="custom-image" src="{{ $customValue->image_data_uri }}" alt="Open attached image in browser"></a>@else<img class="custom-image" src="{{ $customValue->image_data_uri }}" alt="Attached image">@endif
              @elseif($column->value_type === 'image')
                Image unavailable
              @else
                {{ $customValue?->text_value }}
              @endif
            </td>
          @endforeach
        </tr>
      @endforeach
    @endforeach
    </tbody>
  </table>

  <table class="totals-wrap">
    <tr>
      <td>
        <table class="totals">
          <tr><td>Subtotal</td><td>₹ {{ $export['subtotal'] }}</td></tr>
          <tr><td>Tax ({{ $export['taxPercent'] }}%)</td><td>₹ {{ $export['taxAmount'] }}</td></tr>
          <tr class="grand"><td>Grand Total</td><td>₹ {{ $export['grandTotal'] }}</td></tr>
        </table>
      </td>
    </tr>
  </table>

  @if($export['termsItems'])
    @php
      $termsRows = array_chunk($export['termsItems'], 2);
    @endphp
    <table class="terms-box">
      <tr>
        <td>
          <div class="eyebrow"><span class="eyebrow-bar">&nbsp;</span>Terms &amp; Conditions</div>
          <table class="terms-grid">
            <tbody>
              @foreach($termsRows as $pairIndex => $pair)
                <tr>
                  @foreach($pair as $termOffset => $term)
                    @php
                      $termNumber = ($pairIndex * 2) + $termOffset + 1;
                    @endphp
                    <td @if(count($pair) === 1)class="full-term" colspan="2"@endif><table class="term-row"><tr><td class="term-number-cell"><span class="term-index">{{ str_pad((string) $termNumber, 2, '0', STR_PAD_LEFT) }}</span></td><td>{{ $term }}</td></tr></table></td>
                  @endforeach
                </tr>
              @endforeach
            </tbody>
          </table>
        </td>
      </tr>
    </table>
  @endif

  @if(filled($export['inclusions']))
    <section class="extra"><p class="plain">{{ $export['inclusions'] }}</p></section>
  @endif
  @if(filled($export['exclusions']))
    <section class="extra"><h2>Exclusions</h2><p class="plain">{{ $export['exclusions'] }}</p></section>
  @endif
</div>
@if($isDraftDownload ?? false)<div class="draft-watermark">DRAFT</div>@endif
</body>
</html>

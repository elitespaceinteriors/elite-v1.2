<?php

namespace App\Services;

use App\Models\RaBill;
use App\Models\RaBillingItem;
use App\Support\IndianNumber;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/**
 * Builds the five output sheets (Invoice, Abstract, MS, NT MS, Variation st) once. The screen preview,
 * the PDF and the Excel file all render this same data. A cell is [value, style, ?formula]; numeric
 * values are decimal strings with a numeric style ('num', 'numb').
 */
final class RaBillWorkbook
{
    private RaBill $bill;
    private array $context;
    private array $particulars;
    private array $abstractRows = [];
    private array $refs = [];

    public function __construct(private readonly RaBillingCalculator $calculator) {}

    /** @return array<string, array<string, mixed>> keyed by sheet name */
    public function build(array $context, RaBill $bill): array
    {
        $this->context = $context;
        $this->bill = $bill;
        // A submitted bill prints the particulars saved at submission, whatever was edited since.
        $this->particulars = $bill->submitted_particulars ?? $context['particulars'];
        $this->abstractRows = $this->refs = [];
        $abstractLayout = $this->layoutAbstract();
        $ms = $this->measurementSheet(false);
        $nt = $this->measurementSheet(true);
        $abstract = $this->abstractSheet($abstractLayout);
        $sheets = [$this->invoiceSheet($abstract), $abstract, $ms, $nt, $this->variationSheet()];

        return array_column($sheets, null, 'name');
    }

    private function figure(RaBillingItem $item): array
    {
        return $this->context['figures'][$item->id][$this->bill->id];
    }

    private function items(bool $extra)
    {
        return $this->context['items']->where('is_extra', $extra);
    }

    /** @return array{0: string, 1: string} */
    private function billLabels(): array
    {
        $older = $this->context['bills']->where('sequence', '<', $this->bill->sequence)->pluck('sequence')->map(fn ($n) => 'RA'.$n)->values();
        $range = match ($older->count()) { 0 => 'None', 1 => $older->first(), default => $older->first().'–'.$older->last() };

        return ["Previous Bills ($range)", 'This Bill (RA'.$this->bill->sequence.')'];
    }

    /** Fix the Abstract row of every item first, because MS and NT MS formulas refer to its rate. */
    private function layoutAbstract(): array
    {
        $layout = [];
        $section = null;
        foreach ($this->context['items'] as $item) {
            if ($item->section !== $section) {
                $layout[] = $section = $item->section;
            }
            $layout[] = $item;
            $this->abstractRows[$item->id] = 3 + count($layout);
        }

        return $layout;
    }

    private function abstractSheet(array $layout): array
    {
        [$previous, $current] = $this->billLabels();
        $rows = [
            $this->row(14, 'head', [1 => 'BOQ']),
            $this->row(14, 'head', [0 => 'BOQ for '.$this->particulars['profile']['project'], 7 => $previous, 9 => $current, 11 => 'Cumulative', 13 => 'Remarks']),
            $this->row(14, 'head', ['PO Pg No.', 'S.Nos', 'Description of Items', 'UOM', 'Quantity', 'Rate', 'Amount', 'Qty', 'Amount', 'Qty', 'Amount', 'Qty', 'Amount', '']),
        ];
        $sums = array_fill_keys([6, 8, 10, 12], BigDecimal::zero());
        foreach ($layout as $entry) {
            if (! $entry instanceof RaBillingItem) {
                $rows[] = $this->row(14, 'text', [2 => [mb_strtoupper((string) $entry), 'bold']]);
                continue;
            }
            $r = count($rows) + 1;
            $f = $this->figure($entry);
            $ref = $this->refs[$entry->id];
            $amount = $this->product($entry->approved_quantity, $entry->rate);
            $rows[] = [
                ['', 'center'], [$entry->item_no, 'center'], [$this->specification($entry), 'text'], [$entry->uom, 'center'],
                [(string) $entry->approved_quantity, 'num'], [(string) $entry->rate, 'num'], [$amount, 'num', "ROUND(E{$r}*F{$r},2)"],
                [$f['previous'], 'num', $ref['previous']], [$f['previous_amount'], 'num', $ref['previous_amount']],
                [$f['claim'], 'num', $ref['claim']], [$f['amount'], 'num', $ref['amount']],
                [$f['cumulative'], 'num', "H{$r}+J{$r}"], [$f['cumulative_amount'], 'num', "I{$r}+K{$r}"],
                [$this->pendingNote($f, $entry), 'text'],
            ];
            foreach ([6 => $amount, 8 => $f['previous_amount'], 10 => $f['amount'], 12 => $f['cumulative_amount']] as $c => $value) $sums[$c] = $sums[$c]->plus($value);
        }
        $last = count($rows);
        $total = $this->row(14, 'bold', [3 => ['TOTAL AMOUNT', 'head']]);
        foreach ($sums as $c => $sum) $total[$c] = [(string) $sum, 'numb', 'SUM('.$this->col($c)."4:".$this->col($c).$last.')'];
        $rows[] = $total;

        return ['name' => 'Abstract', 'rows' => $rows, 'head' => 3, 'portrait' => false,
            'widths' => [8, 8, 46, 9, 12, 12, 16, 12, 16, 12, 16, 12, 16, 24],
            'merges' => [[0, 1, 0, 6], [1, 0, 1, 6], [1, 7, 1, 8], [1, 9, 1, 10], [1, 11, 1, 12], [$last, 3, $last, 5]],
            'total' => (string) $sums[10], 'totalRow' => $last + 1];
    }

    private function measurementSheet(bool $extra): array
    {
        $name = $extra ? 'NT MS' : 'MS';
        [$previous, $current] = $this->billLabels();
        $heads = $extra
            ? ['S.No', 'Description of location', 'UOM', 'Nos', 'Length (mm)', 'Breadth / Height (mm)', 'Depth (mm)', 'Quantity', $previous, '', $current, '', 'Remarks']
            : ['PO Pg No.', 'S.no', 'Description of location', 'UOM', 'No', 'Length (mm)', 'Breadth / Height (mm)', 'Depth (mm)', 'As Per Work Done', 'PO Qty', $previous, '', $current, '', 'Remarks'];
        $o = $extra ? 0 : 1; // column offset of the PO page column
        $q = 7 + $o;
        $p = $extra ? 8 : 10;
        $t = $p + 2;
        $n = count($heads);
        $rows = [$this->row($n, 'head', $heads), $this->row($n, 'head', [$p => 'Qty', $p + 1 => 'Amount', $t => 'Qty', $t + 1 => 'Amount'])];
        $merges = array_map(fn (int $c): array => [0, $c, 1, $c], range(0, $p - 1));
        array_push($merges, [0, $p, 0, $p + 1], [0, $t, 0, $t + 1], [0, $n - 1, 1, $n - 1]);
        $bills = $this->context['bills']->where('sequence', '<=', $this->bill->sequence);
        $sequences = $bills->pluck('sequence', 'id');

        foreach ($this->items($extra) as $item) {
            $rows[] = $this->row($n, 'text', [$o => [$item->item_no, 'center'], $o + 1 => [$item->title, 'bold'], $n - 1 => $extra ? (string) $item->reference : '']);
            $metricUnit = match ($item->mode) { 'area' => 'SQM', 'length' => 'RMT', 'volume' => 'CUM', default => $item->uom };
            $factor = RaBillingCalculator::factor($item->uom);
            $cellsByBill = [];
            $metric = BigDecimal::zero();
            $lines = $this->context['measurements']->where('ra_billing_item_id', $item->id)
                ->filter(fn ($line): bool => isset($sequences[$line->ra_bill_id]))
                ->sortBy(fn ($line): array => [$sequences[$line->ra_bill_id], $line->position, $line->id]);
            foreach ($lines as $line) {
                $r = count($rows) + 1;
                $value = $this->calculator->metric($line, $item);
                $metric = $metric->plus($value);
                $breadth = $item->mode === 'volume' || ($item->mode === 'area' && $this->calculator->basis($line) === 'width') ? $line->width_mm : $line->height_mm;
                [$cn, $cl, $cb, $ch] = array_map(fn (int $c): string => $this->col($c + $o).$r, [3, 4, 5, 6]);
                $formula = match ($item->mode) {
                    'length' => "$cn*$cl/1000", 'area' => "$cn*$cl*$cb/1000000", 'volume' => "$cn*$cl*$cb*$ch/1000000000", default => $cn,
                };
                $located = trim($line->location) !== '';
                $remark = 'RA'.$sequences[$line->ra_bill_id].(BigDecimal::of($line->count)->isNegative() ? ' · Deduction' : '').($located ? '' : ' · Location pending');
                $rows[] = $this->row($n, 'text', [
                    1 + $o => $line->location, 2 + $o => [$metricUnit, 'center'], 3 + $o => [(string) $line->count, 'num'],
                    4 + $o => $item->mode === 'count' ? '' : [(string) $line->length_mm, 'num'],
                    5 + $o => in_array($item->mode, ['area', 'volume'], true) ? [(string) $breadth, 'num'] : '',
                    6 + $o => $item->mode === 'volume' ? [(string) $line->height_mm, 'num'] : '',
                    $q => [(string) $value, 'num', $formula], $n - 1 => $remark,
                ]);
                $cellsByBill[$line->ra_bill_id][] = $this->col($q).$r;
            }

            $all = array_merge([], ...array_values($cellsByBill));
            $sum = $all === [] ? '0' : 'SUM('.implode(',', $all).')';
            $sub = $this->row($n, 'bold', [1 + $o => 'Sub-Total', 2 + $o => [$metricUnit, 'head'],
                $q => $factor === '1' ? [$this->two($metric), 'numb', "ROUND($sum,2)"] : [(string) $metric, 'numb', $sum]]);
            if ($factor !== '1') {
                $rows[] = $sub;
                $sub = $this->row($n, 'bold', [1 + $o => 'Sub-Total', 2 + $o => [$item->uom, 'head'],
                    $q => [$this->two($metric->multipliedBy($factor)), 'numb', 'ROUND('.$this->col($q).count($rows)."*$factor,2)"]]);
            }
            $r = count($rows) + 1;
            $f = $this->figure($item);
            $rate = "'Abstract'!F".$this->abstractRows[$item->id];

            // Eligible quantity after each earlier bill, so past claims and their rounded amounts stay traceable.
            $cumulative = [];
            $eligible = [];
            foreach ($bills as $bill) {
                $cumulative = array_merge($cumulative, $cellsByBill[$bill->id] ?? []);
                $limit = $this->number($this->context['figures'][$item->id][$bill->id]['limit']);
                $eligible[] = $cumulative === [] ? '0' : 'MIN(MAX(0,ROUND(SUM('.implode(',', $cumulative).")*$factor,2)),$limit)";
            }
            $earlier = array_slice($eligible, 0, -1);
            $amounts = [];
            foreach ($earlier as $i => $formula) $amounts[] = "ROUND(($formula-".($earlier[$i - 1] ?? '0').")*$rate,2)";
            $limit = $this->number($f['limit']);
            if (! $extra) $sub[9] = [$f['limit'], 'numb'];
            $sub[$p] = [$f['previous'], 'numb', $earlier === [] ? '0' : end($earlier)];
            $sub[$p + 1] = [$f['previous_amount'], 'numb', $amounts === [] ? '0' : 'SUM('.implode(',', $amounts).')'];
            $sub[$t] = [$f['claim'], 'numb', 'MIN(MAX(0,'.$this->col($q)."$r),$limit)-".$this->col($p).$r];
            $sub[$t + 1] = [$f['amount'], 'numb', 'ROUND('.$this->col($t)."$r*$rate,2)"];
            $sub[$n - 1] = [$this->pendingNote($f, $item), 'text'];
            $rows[] = $sub;
            $link = fn (int $c): string => "'$name'!".$this->col($c).$r;
            $this->refs[$item->id] = ['measured' => $link($q), 'previous' => $link($p), 'previous_amount' => $link($p + 1), 'claim' => $link($t), 'amount' => $link($t + 1)];
            $rows[] = $this->row($n, 'gap');
        }
        if (count($rows) === 2) $rows[] = $this->row($n, 'text', [1 + $o => $extra ? 'No NT measurements entered.' : 'No BOQ items.']);

        return ['name' => $name, 'rows' => $rows, 'head' => 2, 'portrait' => false, 'merges' => $merges,
            'widths' => $extra ? [8, 46, 9, 8, 12, 15, 12, 15, 14, 17, 14, 17, 27] : [8, 8, 42, 9, 8, 12, 15, 12, 17, 13, 14, 17, 14, 17, 27]];
    }

    private function variationSheet(): array
    {
        $rows = [
            $this->row(12, 'head', [1 => 'BOQ']),
            $this->row(12, 'head', [1 => 'BOQ for '.$this->particulars['profile']['project'], 7 => 'As Per Work Done', 9 => 'Variation Statement', 11 => 'Remarks']),
            $this->row(12, 'head', ['PO Pg. No.', 'S NO', 'Description of Items', 'UOM', 'Quantity', 'Rate', 'Amount', 'Quantity', 'Amount', 'Quantity', 'Amount', '']),
        ];
        $sums = array_fill_keys([6, 8, 10], BigDecimal::zero());
        $section = null;
        foreach ($this->items(false) as $item) {
            if ($item->section !== $section) $rows[] = $this->row(12, 'text', [2 => [mb_strtoupper($section = (string) $item->section), 'bold']]);
            $r = count($rows) + 1;
            $f = $this->figure($item);
            $difference = (string) BigDecimal::of($f['measured'])->minus($item->approved_quantity);
            $values = [6 => $this->product($item->approved_quantity, $item->rate), 8 => $this->product($f['measured'], $item->rate), 10 => $this->product($difference, $item->rate)];
            foreach ($values as $c => $value) $sums[$c] = $sums[$c]->plus($value);
            $rows[] = [
                ['', 'center'], [$item->item_no, 'center'], [$this->specification($item), 'text'], [$item->uom, 'center'],
                [(string) $item->approved_quantity, 'num'], [(string) $item->rate, 'num'], [$values[6], 'num', "ROUND(E{$r}*F{$r},2)"],
                [$f['measured'], 'num', $this->refs[$item->id]['measured']], [$values[8], 'num', "ROUND(H{$r}*F{$r},2)"],
                [$difference, 'num', "H{$r}-E{$r}"], [$values[10], 'num', "ROUND(J{$r}*F{$r},2)"],
                [BigDecimal::of($f['pending'])->isPositive() ? 'Amendment pending' : '', 'text'],
            ];
        }
        $last = count($rows);
        $total = $this->row(12, 'bold', [3 => ['TOTAL AMOUNT', 'head']]);
        foreach ($sums as $c => $sum) $total[$c] = [(string) $sum, 'numb', 'SUM('.$this->col($c).'4:'.$this->col($c).$last.')'];
        array_push($rows, $total, $this->row(12, 'gap'), $this->row(12, 'text', [2 => ['NT Items', 'bold']]));
        $start = count($rows) + 1;
        $extraTotal = BigDecimal::zero();
        foreach ($this->items(true) as $item) {
            $r = count($rows) + 1;
            $measured = $this->figure($item)['measured'];
            $amount = $this->product($measured, $item->rate);
            $extraTotal = $extraTotal->plus($amount);
            $rows[] = $this->row(12, 'text', [['NT', 'center'], [$item->item_no, 'center'], $item->title, [$item->uom, 'center'],
                5 => [(string) $item->rate, 'num'], 7 => [$measured, 'num', $this->refs[$item->id]['measured']], 8 => [$amount, 'num', "ROUND(H{$r}*F{$r},2)"],
                11 => $item->reference ? 'Historical rate reference: '.$item->reference : '']);
        }
        $end = count($rows);
        $rows[] = $this->row(12, 'bold', [2 => ['Total NT Items', 'head'], 8 => [(string) $extraTotal, 'numb', $end >= $start ? "SUM(I{$start}:I{$end})" : '0']]);

        return ['name' => 'Variation st', 'rows' => $rows, 'head' => 3, 'portrait' => false,
            'widths' => [8, 8, 50, 9, 12, 12, 16, 12, 16, 12, 16, 27],
            'merges' => [[0, 1, 0, 6], [1, 1, 1, 6], [1, 7, 1, 8], [1, 9, 1, 10], [$last, 3, $last, 5]]];
    }

    private function invoiceSheet(array $abstract): array
    {
        $profile = (object) $this->particulars['profile'];
        $label = 'RA'.$this->bill->sequence;
        $tax = $this->calculator->tax($abstract['total'], $this->particulars['tax_percent'], $this->bill->gst_type === 'igst');
        $half = $tax['half_rate'];
        $full = IndianNumber::format($this->particulars['tax_percent'], 4);
        $company = $this->particulars['company'];
        $source = "'Abstract'!K".$abstract['totalRow'];
        $rows = [];
        $merges = [];
        $add = function (array $cells, array $spans = []) use (&$rows, &$merges): void {
            foreach ($spans as [$from, $to, $down]) $merges[] = [count($rows), $from, count($rows) + $down, $to];
            $rows[] = $this->row(11, 'text', $cells);
        };
        $blank = function () use (&$rows, &$merges): void {
            $merges[] = [count($rows), 0, count($rows), 10];
            $rows[] = $this->row(11, 'gap');
        };
        $total = function (string $title, ?string $value, ?string $formula, array $left, array $leftSpan = [0, 6, 0]) use ($add): void {
            $add($left + [7 => [$title, 'bold'], 10 => $value === null ? '' : [$value, 'numb', $formula]], array_filter([$leftSpan, [7, 9, 0]]));
        };

        $blank(); // letterhead space
        $add([['INVOICE', 'title']], [[0, 10, 0]]);
        $add([['Invoice No.: '.$this->bill->invoice_number, 'bold'], 8 => 'Original for Recipient'], [[0, 6, 0], [7, 7, 1], [8, 10, 1]]);
        $add([['Invoice Date: '.$this->bill->invoice_date?->format('d-m-Y'), 'bold']], [[0, 6, 0]]);
        $add([['Version No.: '.$label.($this->bill->is_final ? ' (Final)' : ''), 'bold'], 8 => 'Duplicate for Supplier/Transporter'], [[0, 6, 0], [7, 7, 1], [8, 10, 1]]);
        $add(['Due: On Receipt'], [[0, 6, 0]]);
        $add([['PO No.: '.$this->particulars['po_number'], 'bold'], 8 => 'Triplicate for Supplier'], [[0, 6, 0], [7, 7, 1], [8, 10, 1]]);
        $add([['PO Date: '.date('d-m-Y', strtotime($this->particulars['po_date'])), 'bold']], [[0, 6, 0]]);
        $blank();
        $add([
            "Bill From:\n\nM/S $company\n\n{$profile->supplier_address}", 4 => "Billed To:\n\n{$profile->bill_to}\n\n{$profile->client_address}",
            7 => "Place of Supply & Service:\n\n{$profile->project}\n\n{$profile->client_address}",
        ], [[0, 3, 0], [4, 6, 0], [7, 10, 0]]);
        $add([['GSTIN: '.$profile->supplier_gstin, 'bold'], 4 => ['Party GSTIN: '.$profile->client_gstin, 'bold']], [[0, 3, 0], [4, 6, 0], [7, 10, 3]]);
        $add([['Contact: '.$profile->supplier_contact, 'bold'], 4 => ['Contact: '.$profile->client_contact, 'bold']], [[0, 3, 0], [4, 6, 0]]);
        $add([['Vendor Code: '.$profile->vendor_code, 'bold']], [[0, 3, 0], [4, 6, 1]]);
        $add([['LUT No.: NA', 'bold']], [[0, 3, 0]]);
        $blank();
        $add([['Bill Details: '.$profile->project, 'bold']], [[0, 10, 0]]);
        // Only the GST that applies to this bill is printed: CGST and SGST, or IGST alone.
        $igst = $tax['igst'] !== null;
        $lines = $igst
            ? [[7, "IGST @ $full%", $tax['igst'], $full]]
            : [[7, "CGST @ $half%", $tax['half'], $half], [8, "SGST @ $half%", $tax['half'], $half]];
        $taxSpan = $igst ? [[7, 9, 0]] : [[8, 9, 0]];
        $r = count($rows) + 2;
        $heads = ['S. No.', 'Name of the Product / Service', 'UOM', 'HSN/SAC', 'Qty', 'Rate', 'Amount', 10 => 'Amount'];
        $values = [['1', 'center'], (string) $profile->project, ['AU', 'center'], ['995413', 'center'], ['1', 'num'], [$tax['amount'], 'num', $source],
            [$tax['amount'], 'num', "E{$r}*F{$r}"], 10 => [$tax['amount'], 'num', "G{$r}"]];
        foreach ($lines as [$c, $title, $value, $rate]) {
            $heads[$c] = $title;
            $values[$c] = [$value, 'num', "ROUND(G{$r}*$rate%,2)"];
        }
        $add(array_map(fn (string $head): array => [$head, 'head'], $heads), $taxSpan);
        $add($values, $taxSpan);
        $words = [['Total Invoice amount in words: '.IndianNumber::words($tax['total']), 'bold']];
        $bank = [['Bank Details: '.$profile->bank_name, 'bold']];
        $account = [['A/c Number: '.$profile->bank_account, 'bold']];
        $net = $r + 3;
        // IGST needs one row fewer, so the left-hand details start one row higher.
        $total('Sub Total', $tax['amount'], "SUM(K{$r}:K{$r})", $igst ? $words : [], $igst ? [0, 6, 1] : [0, 6, 0]);
        $total('Round Off', '0', null, $igst ? [] : $words, $igst ? [] : [0, 6, 1]);
        $total('Total Non-GST Amount', $tax['amount'], 'K'.($r + 1).'+K'.($r + 2), $igst ? $bank : [], $igst ? [0, 6, 0] : []);
        foreach ($lines as $n => [, $title, $value, $rate]) {
            $total($title, $value, "ROUND(K{$net}*$rate%,2)", $igst || $n === 1 ? $account : $bank);
        }
        $total('Total Amount (Incl. GST)', $tax['total'], "SUM(K{$net}:K".($net + count($lines)).')', [['IFSC Code: '.$profile->bank_ifsc, 'bold']]);
        $blank();
        $add([['Terms and Conditions:', 'bold'], 7 => ['Certified that the particulars given above are true and correct', 'head']], [[0, 6, 0], [7, 10, 0]]);
        $add([], [[0, 6, 1], [7, 10, 0]]);
        $tall = count($rows) - 1;
        $add([7 => ['Authorized Signatory', 'head']], [[7, 10, 0]]);

        return ['name' => 'Invoice '.$label, 'rows' => $rows, 'head' => 0, 'portrait' => true, 'merges' => $merges,
            'widths' => [7, 15, 8, 12, 7, 13, 15, 15, 5, 10, 15], 'heights' => [0 => 70, 9 => 110, $tall => 110]];
    }

    /** @param array<int, string|array> $cells sparse cells; a plain string takes the row style */
    private function row(int $columns, string $style, array $cells = []): array
    {
        $row = array_fill(0, $columns, ['', $style]);
        foreach ($cells as $c => $cell) $row[$c] = is_array($cell) ? $cell : [$cell, $style];

        return $row;
    }

    private function specification(RaBillingItem $item): string
    {
        $description = trim((string) $item->description);

        return $description === '' || $description === $item->title ? $item->title : $item->title."\n".$description;
    }

    private function pendingNote(array $figure, RaBillingItem $item): string
    {
        return BigDecimal::of($figure['pending'])->isPositive() ? $this->number($figure['pending']).' '.$item->uom.' awaiting amendment' : '';
    }

    private function product(string $quantity, string $rate): string
    {
        return $this->two(BigDecimal::of($quantity)->multipliedBy($rate));
    }

    private function two(BigDecimal $value): string
    {
        return (string) $value->toScale(2, RoundingMode::HalfUp);
    }

    /** Plain number for formulas and notes: no grouping, no trailing zeros. */
    private function number(string $value): string
    {
        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }

    private function col(int $index): string
    {
        return Coordinate::stringFromColumnIndex($index + 1);
    }
}

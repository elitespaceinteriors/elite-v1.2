<?php

namespace App\Services;

use App\Models\QuotationRevision;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\Hyperlink;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use Illuminate\Support\Facades\Storage;

final class QuotationSpreadsheetExporter
{
    /** @param array<string, mixed> $export */
    public function make(QuotationRevision $revision, array $export): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Quotation');
        $sheet->setShowGridlines(false);

        $columnCount = 6 + $revision->customColumns->count();
        $lastColumn = Coordinate::stringFromColumnIndex($columnCount);
        $burgundy = '802E31';
        $ink = '252329';
        $muted = '6E6970';
        $border = 'D9D4D0';

        $sheet->mergeCells('A1:C1');
        $this->setText($sheet, 'A1', (string) $export['company']['name']);
        $sheet->mergeCells('D1:'.$lastColumn.'1');
        $sheet->setCellValue('D1', 'QUOTATION');
        $sheet->getStyle('A1:'.$lastColumn.'1')->applyFromArray([
            'font' => ['name' => 'Plus Jakarta Sans', 'bold' => true, 'size' => 18, 'color' => ['rgb' => $ink]],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => $burgundy]]],
        ]);
        $sheet->getStyle('D1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getRowDimension(1)->setRowHeight(30);

        $logoPath = public_path('images/elite-space-interiors-logo.jpeg');
        if (is_file($logoPath)) {
            $logo = new Drawing();
            $logo->setName('Elite Space Interiors');
            $logo->setDescription('Elite Space Interiors logo');
            $logo->setPath($logoPath);
            $logo->setHeight(44);
            $logo->setCoordinates('A2');
            $logo->setWorksheet($sheet);
        }
        $sheet->mergeCells('C2:'.$lastColumn.'2');
        $this->setText($sheet, 'C2', $export['quotationNumber'].'    |    Issued '.$export['issuedAt']);
        $sheet->getStyle('C2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getRowDimension(2)->setRowHeight(38);

        $companyMeta = array_filter([
            $export['company']['address'],
            $export['company']['phone'],
            $export['company']['email'],
            $export['company']['website'],
            $export['company']['gstin'] ? 'GSTIN: '.$export['company']['gstin'] : null,
        ]);
        $sheet->mergeCells('A4:'.$lastColumn.'4');
        $this->setText($sheet, 'A4', implode('  |  ', $companyMeta));
        $sheet->getStyle('A4')->getFont()->setColor(new Color($muted))->setSize(9);

        $sheet->mergeCells('A6:C6');
        $sheet->mergeCells('D6:'.$lastColumn.'6');
        $this->setText($sheet, 'A6', 'CLIENT DETAILS');
        $this->setText($sheet, 'D6', 'OUR DETAILS');
        $sheet->getStyle('A6:'.$lastColumn.'6')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $burgundy]],
        ]);

        $detailRows = [
            ['Client', $export['client']['name'], 'Prepared by', $export['preparedBy']['name']],
            ['GSTIN', $export['client']['gstin'] ?: '—', 'Phone', $export['preparedBy']['phone'] ?: '—'],
            ['Address', $export['client']['address'] ?: '—', 'Email', $export['preparedBy']['email'] ?: '—'],
            ['Project', $export['client']['project'] ?: '—', 'Reviewed by', $export['reviewedBy']['name']],
            ['Location', $export['client']['location'] ?: '—', '', ''],
            ['Subject', $export['client']['subject'] ?: '—', '', ''],
            ['Reference', $export['client']['reference'] ?: '—', 'Phone', $export['reviewedBy']['phone'] ?: '—'],
            ['', '', 'Email', $export['reviewedBy']['email'] ?: '—'],
        ];
        foreach ($detailRows as $offset => $values) {
            $row = 7 + $offset;
            $this->setText($sheet, 'A'.$row, $values[0]);
            $this->setText($sheet, 'B'.$row, (string) $values[1]);
            $sheet->mergeCells('B'.$row.':C'.$row);
            $this->setText($sheet, 'D'.$row, $values[2]);
            $this->setText($sheet, 'E'.$row, (string) $values[3]);
            $sheet->mergeCells('E'.$row.':'.$lastColumn.$row);
        }
        $sheet->getStyle('A7:'.$lastColumn.'14')->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_HAIR, 'color' => ['rgb' => $border]]],
            'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
        ]);
        $sheet->getStyle('A7:A14')->getFont()->setBold(true)->setColor(new Color($muted));
        $sheet->getStyle('D7:D14')->getFont()->setBold(true)->setColor(new Color($muted));

        $row = 16;
        $sheet->mergeCells('A'.$row.':D'.$row);
        $this->setText($sheet, 'A'.$row, 'BILL OF QUANTITIES');
        $this->setText($sheet, 'E'.$row, count($export['categories']).' Categories');
        $this->setText($sheet, 'F'.$row, collect($export['categories'])->sum('item_count').' Items');
        $sheet->getStyle('A'.$row.':'.$lastColumn.$row)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => $ink], 'size' => 12],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(25);
        $row++;
        $headings = ['#', 'Item / Specification', 'Unit', 'Qty', 'Rate', 'Amount'];
        foreach ($revision->customColumns as $column) $headings[] = $column->label;
        foreach ($headings as $index => $heading) {
            $this->setText($sheet, Coordinate::stringFromColumnIndex($index + 1).$row, (string) $heading);
        }
        $sheet->getStyle('A'.$row.':'.$lastColumn.$row)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $burgundy]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(28);

        foreach ($export['categories'] as $category) {
            $row++;
            $sheet->mergeCells('A'.$row.':B'.$row);
            $this->setText($sheet, 'A'.$row, $category['name'].($category['description'] ? "\n".$category['description'] : ''));
            $this->setText($sheet, 'C'.$row, $category['item_count'].' items');
            $sheet->mergeCells('D'.$row.':E'.$row);
            $this->setText($sheet, 'D'.$row, 'Category subtotal');
            $sheet->setCellValue('F'.$row, $category['numeric_subtotal']);
            $sheet->getStyle('A'.$row.':'.$lastColumn.$row)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => $ink]],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F8EEEE']],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => $border]]],
                'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
            ]);
            $sheet->getStyle('F'.$row)->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->getStyle('F'.$row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getRowDimension($row)->setRowHeight($category['description'] ? 34 : 24);

            foreach ($category['items'] as $item) {
                $row++;
                $this->setText($sheet, 'A'.$row, $item['index']);
                $this->setText($sheet, 'B'.$row, trim($item['title'].($item['description'] ? "\n".$item['description'] : '')));
                $this->setText($sheet, 'C'.$row, $item['unit']);
                $sheet->setCellValue('D'.$row, $item['numeric_qty']);
                $sheet->setCellValue('E'.$row, $item['numeric_rate']);
                $sheet->setCellValue('F'.$row, $item['numeric_amount']);
                foreach ($revision->customColumns as $columnIndex => $column) {
                    $value = $item['line']->customValues->firstWhere('quotation_custom_column_id', $column->id);
                    $coordinate = Coordinate::stringFromColumnIndex(7 + $columnIndex).$row;
                    if ($column->value_type === 'image') {
                        $this->setText($sheet, $coordinate, $value?->image_url ? 'Open image' : ($value?->private_image_path ? 'Image unavailable' : ''));
                        if ($value?->image_url) {
                            $sheet->getCell($coordinate)->setHyperlink(new Hyperlink($value->image_url, 'Open image in browser'));
                            $sheet->getStyle($coordinate)->getFont()->setUnderline(true)->getColor()->setRGB('0563C1');

                            if ($value->private_image_path && Storage::disk('local')->exists($value->private_image_path)) {
                                $imagePath = Storage::disk('local')->path($value->private_image_path);
                                if (is_file($imagePath)) {
                                    $drawing = new Drawing();
                                    $drawing->setName('Quotation image');
                                    $drawing->setDescription('Click to open the attached image in a browser');
                                    $drawing->setPath($imagePath);
                                    $drawing->setHeight(42);
                                    $maxImageWidth = max(12, (20 / $revision->customColumns->count()) * 7);
                                    if ($drawing->getWidth() > $maxImageWidth) $drawing->setWidth((int) $maxImageWidth);
                                    $drawing->setCoordinates($coordinate);
                                    $drawing->setHyperlink(new Hyperlink($value->image_url, 'Open image in browser'));
                                    $drawing->setWorksheet($sheet);
                                }
                            }
                        }
                    } else {
                        $this->setText($sheet, $coordinate, (string) ($value?->text_value ?? ''));
                    }
                }
                $sheet->getStyle('A'.$row.':'.$lastColumn.$row)->applyFromArray([
                    'font' => ['color' => ['rgb' => $ink]],
                    'borders' => ['bottom' => ['borderStyle' => Border::BORDER_HAIR, 'color' => ['rgb' => $border]]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
                ]);
                $sheet->getStyle('A'.$row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle('D'.$row.':F'.$row)->getNumberFormat()->setFormatCode('#,##0.00');
                $sheet->getStyle('D'.$row.':F'.$row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getRowDimension($row)->setRowHeight(48);
            }
        }

        $row += 2;
        foreach ([['Subtotal', $export['numericSubtotal']], ['Tax ('.$export['taxPercent'].'%)', $export['numericTaxAmount']], ['Grand Total', $export['numericGrandTotal']]] as [$label, $amount]) {
            $sheet->mergeCells('A'.$row.':E'.$row);
            $this->setText($sheet, 'A'.$row, $label);
            $sheet->setCellValue('F'.$row, $amount);
            $sheet->getStyle('A'.$row.':F'.$row)->applyFromArray(['borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => $border]]]]);
            $sheet->getStyle('F'.$row)->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->getStyle('F'.$row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            if ($label === 'Grand Total') {
                $sheet->getStyle('A'.$row.':F'.$row)->applyFromArray([
                    'font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E2022']],
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_NONE]],
                ]);
            }
            $row++;
        }

        foreach (['Terms and Conditions' => $export['terms'], 'Inclusions' => $export['inclusions'], 'Exclusions' => $export['exclusions']] as $label => $text) {
            if (! filled($text)) continue;
            $row++;
            $sheet->mergeCells('A'.$row.':'.$lastColumn.$row);
            $this->setText($sheet, 'A'.$row, $label);
            $sheet->getStyle('A'.$row)->getFont()->setBold(true)->setColor(new Color($burgundy));
            if ($label === 'Terms and Conditions') {
                foreach (array_chunk($export['termsItems'], 2) as $pairIndex => $termPair) {
                    $row++;
                    $leftIndex = ($pairIndex * 2) + 1;
                    $this->setText($sheet, 'A'.$row, str_pad((string) $leftIndex, 2, '0', STR_PAD_LEFT));
                    $this->setText($sheet, 'B'.$row, (string) ($termPair[0] ?? ''));

                    if (isset($termPair[1])) {
                        $sheet->mergeCells('B'.$row.':C'.$row);
                        $sheet->mergeCells('E'.$row.':'.$lastColumn.$row);
                        $this->setText($sheet, 'D'.$row, str_pad((string) ($leftIndex + 1), 2, '0', STR_PAD_LEFT));
                        $this->setText($sheet, 'E'.$row, $termPair[1]);
                        $sheet->getStyle('D'.$row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                        $sheet->getStyle('D'.$row)->getFont()->setBold(true)->setColor(new Color($burgundy));
                        $sheet->getStyle('D'.$row)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('DBE3EF');
                    } else {
                        $sheet->mergeCells('B'.$row.':'.$lastColumn.$row);
                    }

                    $sheet->getStyle('A'.$row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle('A'.$row)->getFont()->setBold(true)->setColor(new Color($burgundy));
                    $sheet->getStyle('A'.$row)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('DBE3EF');
                    $sheet->getStyle('A'.$row.':'.$lastColumn.$row)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
                    $sheet->getRowDimension($row)->setRowHeight(30);
                }
            } else {
                $row++;
                $sheet->mergeCells('A'.$row.':'.$lastColumn.$row);
                $this->setText($sheet, 'A'.$row, (string) $text);
                $sheet->getStyle('A'.$row)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
                $sheet->getRowDimension($row)->setRowHeight(min(120, 18 * max(1, substr_count((string) $text, "\n") + 1)));
            }
        }

        $sheet->getColumnDimension('A')->setWidth(5);
        $sheet->getColumnDimension('B')->setWidth(40);
        $sheet->getColumnDimension('C')->setWidth(8);
        $sheet->getColumnDimension('D')->setWidth(7);
        $sheet->getColumnDimension('E')->setWidth(10);
        $sheet->getColumnDimension('F')->setWidth(10);
        $customWidth = $revision->customColumns->isEmpty() ? 0 : 20 / $revision->customColumns->count();
        for ($columnIndex = 7; $columnIndex <= $columnCount; $columnIndex++) $sheet->getColumnDimensionByColumn($columnIndex)->setWidth($customWidth);
        $sheet->freezePane('A18');
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageSetup()->setFitToPage(true);
        $sheet->getPageMargins()->setTop(0.35)->setRight(0.7)->setBottom(0.45)->setLeft(0.7);
        $sheet->getHeaderFooter()->setOddFooter('&L'.$export['company']['name'].' · '.$export['quotationNumber'].'&RPage &P of &N');

        return $spreadsheet;
    }

    private function setText(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, string $coordinate, string $value): void
    {
        $sheet->setCellValueExplicit($coordinate, $value, DataType::TYPE_STRING);
    }
}

<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

final class RaBillSpreadsheetExporter
{
    /** @param array<string, array<string, mixed>> $sheets from RaBillWorkbook */
    public function make(array $sheets): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->removeSheetByIndex(0);
        $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(9);
        foreach ($sheets as $data) {
            $sheet = $spreadsheet->createSheet();
            $sheet->setTitle($data['name']);
            $sheet->setShowGridlines(false);
            foreach ($data['widths'] as $c => $width) $sheet->getColumnDimensionByColumn($c + 1)->setWidth($width);
            foreach ($data['rows'] as $r => $row) {
                foreach ($row as $c => $cell) {
                    [$value, $style] = $cell;
                    $at = Coordinate::stringFromColumnIndex($c + 1).($r + 1);
                    if (isset($cell[2])) $sheet->setCellValue($at, '='.$cell[2]);
                    elseif ($value !== '' && str_starts_with($style, 'num')) $sheet->setCellValueExplicit($at, $value, DataType::TYPE_NUMERIC);
                    // Always explicit text: user-entered locations must never be read as formulas.
                    elseif ($value !== '') $sheet->setCellValueExplicit($at, $value, DataType::TYPE_STRING);
                    if ($style === 'gap') continue;
                    $format = ['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
                        'font' => ['bold' => in_array($style, ['head', 'bold', 'numb', 'title'], true), 'size' => $style === 'title' ? 13 : 9],
                        'alignment' => ['wrapText' => true, 'vertical' => Alignment::VERTICAL_CENTER, 'horizontal' => match (true) {
                            str_starts_with($style, 'num') => Alignment::HORIZONTAL_RIGHT,
                            in_array($style, ['head', 'center', 'title'], true) => Alignment::HORIZONTAL_CENTER,
                            default => Alignment::HORIZONTAL_LEFT,
                        }]];
                    if (str_starts_with($style, 'num')) $format['numberFormat'] = ['formatCode' => '#,##0.00##'];
                    $sheet->getStyle($at)->applyFromArray($format);
                }
            }
            foreach ($data['merges'] as [$r, $c, $rr, $cc]) {
                if ($r !== $rr || $c !== $cc) $sheet->mergeCells([$c + 1, $r + 1, $cc + 1, $rr + 1]);
            }
            foreach ($data['heights'] ?? [] as $r => $height) $sheet->getRowDimension($r + 1)->setRowHeight($height);
            $setup = $sheet->getPageSetup();
            $setup->setPaperSize($data['portrait'] ? PageSetup::PAPERSIZE_A4 : PageSetup::PAPERSIZE_A3);
            $setup->setOrientation($data['portrait'] ? PageSetup::ORIENTATION_PORTRAIT : PageSetup::ORIENTATION_LANDSCAPE);
            $setup->setFitToWidth(1)->setFitToHeight(0);
            if ($data['head'] > 0) $setup->setRowsToRepeatAtTopByStartAndEnd(1, $data['head']);
        }
        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }
}

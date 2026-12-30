<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;

final class RaBillPdfExporter
{
    private const A4 = [0, 0, 595.28, 841.89];

    /** @param array<string, array<string, mixed>> $sheets from RaBillWorkbook */
    public function make(array $sheets): string
    {
        $invoiceOnly = count($sheets) === 1 && reset($sheets)['portrait'];
        $pdf = $this->render($sheets, $invoiceOnly);
        if ($invoiceOnly || ! reset($sheets)['portrait']) return $pdf->output();

        // The package mixes sizes. A4 portrait is the left half of A3 landscape, so the invoice pages are cropped to it.
        $invoice = $this->render(array_slice($sheets, 0, 1, true), true);
        $pages = $invoice->getDomPDF()->getCanvas()->get_page_count();
        $cpdf = $pdf->getDomPDF()->getCanvas()->get_cpdf();
        foreach ($cpdf->objects as $id => $object) {
            if ($object['t'] === 'page' && $object['info']['pageNum'] <= $pages) $cpdf->objects[$id]['info']['mediaBox'] = self::A4;
        }

        return $pdf->output();
    }

    private function render(array $sheets, bool $portrait): \Barryvdh\DomPDF\PDF
    {
        $pdf = Pdf::loadView('invoices.pdf', ['sheets' => $sheets])
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans'])
            ->setPaper($portrait ? 'a4' : 'a3', $portrait ? 'portrait' : 'landscape');
        $pdf->render();

        return $pdf;
    }
}

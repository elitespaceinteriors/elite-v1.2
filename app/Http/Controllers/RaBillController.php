<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Models\RaBill;
use App\Services\AuditLogger;
use App\Services\RaBillDirectory;
use App\Services\RaBillPdfExporter;
use App\Services\RaBillService;
use App\Services\RaBillSpreadsheetExporter;
use App\Services\RaBillWorkbook;
use App\Services\RaBillingService;
use App\Support\TablePagination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

class RaBillController extends Controller
{
    public function index(Request $request, RaBillDirectory $directory): Response
    {
        $query = $directory->bills(auth()->user(), (string) $request->query('q'))->with(['client', 'purchaseOrder', 'revision.family', 'creator']);

        return response()->view('invoices.index', [
            'raBills' => $query->latest('id')->paginate(TablePagination::fromRequest($request))->withQueryString(),
        ]);
    }

    public function create(Request $request, RaBillDirectory $directory): Response
    {
        $query = $directory->billablePurchaseOrders(auth()->user(), (string) $request->query('q'))->with(['client', 'revision.family']);

        return response()->view('invoices.create', [
            'purchaseOrders' => $query->latest('id')->paginate(TablePagination::fromRequest($request))->withQueryString(),
        ]);
    }

    public function store(Request $request, RaBillDirectory $directory): RedirectResponse
    {
        $data = $request->validate([
            'purchase_order_id' => ['required', 'integer', 'exists:purchase_orders,id'],
            'creation_token' => ['nullable', 'uuid'],
        ]);
        $purchaseOrder = PurchaseOrder::query()->findOrFail($data['purchase_order_id']);
        [$raBill, $existed] = $directory->draft(auth()->user(), $purchaseOrder, $data['creation_token'] ?? null);

        return $existed
            ? redirect()->route('invoices.show', $raBill)->with('status', 'This RA bill was already drafted. To add another, open New RA bill again.')
            : $this->draftedRedirect($raBill);
    }

    private function draftedRedirect(RaBill $raBill): RedirectResponse
    {
        return redirect()->route('invoices.show', $raBill)->with('status', 'RA bill drafted from the approved purchase order.');
    }

    public function show(RaBill $raBill, RaBillingService $billing): Response
    {
        $billing->assertMayView(auth()->user(), $raBill);
        $billing->prepare($raBill->purchaseOrder);
        $raBill->load(['client', 'purchaseOrder', 'statusHistory.changedBy']);

        return response()->view('invoices.show', ['raBill' => $raBill]);
    }

    public function submit(Request $request, RaBill $raBill, RaBillService $service): RedirectResponse
    {
        $data = $request->validate([
            'lock_version' => ['required', 'integer'],
            'remark' => ['nullable', 'string', 'max:2000'],
        ]);
        $service->submit(auth()->user(), $raBill, (int) $data['lock_version'], $data['remark'] ?? null);

        return redirect()->route('invoices.show', $raBill)->with('status', 'RA bill submitted for review.');
    }

    /** Excel workbook of all five sheets, or a PDF of the whole package / one sheet. */
    public function download(Request $request, RaBill $raBill, string $format, RaBillingService $billing, RaBillWorkbook $workbook): Response
    {
        $billing->assertMayView(auth()->user(), $raBill);
        $billing->prepare($raBill->purchaseOrder);
        $sheets = $workbook->build($billing->context($raBill->purchaseOrder), $raBill->refresh());
        $only = $format === 'pdf' ? $request->query('sheet') : null;
        if ($only !== null) {
            abort_unless(is_string($only) && isset($sheets[$only]), 404);
            $sheets = [$only => $sheets[$only]];
        }
        $name = Str::slug($raBill->purchaseOrder->po_number).'-RA'.$raBill->sequence.'-'.($only === null ? 'Billing-Workbook' : Str::slug($only)).'.'.$format;
        app(AuditLogger::class)->record('ra_bill.downloaded', $raBill, [], [], ['format' => $format, 'sheet' => $only]);

        if ($format === 'pdf') {
            return response(app(RaBillPdfExporter::class)->make($sheets), 200, [
                'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$name.'"',
                'Cache-Control' => 'private, no-store',
            ]);
        }
        $spreadsheet = app(RaBillSpreadsheetExporter::class)->make($sheets);

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'private, no-store']);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Models\BillingUnit;
use App\Models\QuotationRevision;
use App\Services\PurchaseOrderService;
use App\Services\QuotationAccessService;
use App\Support\TablePagination;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Storage;
use App\Services\ModuleConfigurationService;
use Symfony\Component\HttpFoundation\Response;

class PurchaseOrderController extends Controller
{
    public function create(QuotationRevision $revision, QuotationAccessService $access, ModuleConfigurationService $modules): Response
    {
        abort_unless($modules->isEnabled('purchase_orders'), 404);
        abort_unless(auth()->user()->hasPermission('add_po_details'), 403);
        $access->assertMayView(auth()->user(), $revision);
        $access->assertMayModifyRevision(auth()->user(), $revision);
        abort_unless($revision->review_status === 'approved' && ! $revision->purchaseOrders()->exists(), 409);
        $revision->load('family');
        return response()->view('purchase-orders.create', ['revision' => $revision]);
    }

    public function index(Request $request): Response
    {
        $user = auth()->user();
        abort_unless($user->hasPermission('view_po_details') || $user->hasPermission('purchase_orders.view'), 403);
        abort_unless(app(ModuleConfigurationService::class)->isEnabled('purchase_orders'), 404);
        $query = PurchaseOrder::query()->with(['client', 'revision.family', 'recorder']);
        if (! $user->hasPermission('quotations.view_all')) {
            if (! $user->hasPermission('quotations.view_own')) $query->whereRaw('1 = 0');
            else $query->whereHas('revision', fn ($revision) => $revision->where('prepared_by', $user->id));
        }
        if ($request->filled('q')) {
            $term = trim((string) $request->query('q'));
            $query->where(fn ($q) => $q->where('normalized_po_number', 'like', '%'.mb_strtoupper($term).'%')
                ->orWhereHas('client', fn ($client) => $client->where('company_name', 'like', '%'.$term.'%'))
                ->orWhereHas('revision.family', fn ($family) => $family->where('quotation_number', 'like', '%'.$term.'%')));
        }
        return response()->view('purchase-orders.index', ['purchaseOrders' => $query->latest('received_date')->paginate(TablePagination::fromRequest($request))->withQueryString()]);
    }

    public function store(Request $request, QuotationRevision $revision, PurchaseOrderService $orders, QuotationAccessService $access): RedirectResponse
    {
        $access->assertMayView(auth()->user(), $revision);
        $access->assertMayModifyRevision(auth()->user(), $revision);
        $data = $request->validate([
            'po_number' => ['required', 'string', 'max:100'],
            'received_date' => ['required', 'date_format:d/m/Y'],
            'po_value' => ['required', 'numeric', 'min:0', 'decimal:0,2', 'max:9999999999999999.99'],
            'gst_percentage' => ['required', 'in:0,5,18,28,40'],
            'gst_included' => ['required', 'boolean'],
            'customer_attachment' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);
        $purchaseOrder = $orders->record(auth()->user(), $revision, $data['po_number'], $this->normalizePurchaseOrderDate($data['received_date']), $request->file('customer_attachment'), (string) $data['po_value'], (string) $data['gst_percentage'], (bool) $data['gst_included']);
        return redirect()->route('purchase-orders.show', $purchaseOrder)->with('status', 'Customer PO recorded against the selected quotation revision.');
    }

    public function transition(Request $request, PurchaseOrder $purchaseOrder, string $action, PurchaseOrderService $orders): RedirectResponse
    {
        abort_unless(in_array($action, ['submit', 'approve', 'reject', 'return'], true), 404);
        $data = $request->validate(['note' => [$action === 'reject' || $action === 'return' ? 'required' : 'nullable', 'string', 'max:2000']]);
        $this->authorizeView($purchaseOrder);
        $orders->transition(auth()->user(), $purchaseOrder, $action, $data['note'] ?? null);
        return back()->with('status', 'Purchase order '.match ($action) { 'submit' => 'submitted for approval.', 'approve' => 'approved.', 'reject' => 'rejected.', 'return' => 'returned for correction.' });
    }

    public function show(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderService $orders, QuotationAccessService $access): Response
    {
        $this->authorizeView($purchaseOrder);
        $purchaseOrder->load(['client', 'revision.family', 'recorder', 'amendments.actor']);
        $billingUnits = BillingUnit::query()->where('is_active', true)->orderBy('label')->get(['code', 'label']);
        $user = auth()->user();
        $approverMayEditLines = $purchaseOrder->status === 'submitted' && ($purchaseOrder->commercial_snapshot['lines'] ?? []) !== []
            && $orders->mayEditLines($user, $purchaseOrder) && $access->mayModifyRevision($user, $purchaseOrder->revision);
        return response()->view('purchase-orders.show', [
            'purchaseOrder' => $purchaseOrder,
            'mayApprove' => $purchaseOrder->status === 'submitted' && $orders->mayDecideApproval($user, $purchaseOrder),
            'approverMayEditLines' => $approverMayEditLines,
            'approverEditingLines' => $approverMayEditLines && $request->boolean('edit_lines'),
            'billingUnits' => $billingUnits,
            'lineReconciliationState' => $orders->lineReconciliationValueState($purchaseOrder),
        ]);
    }

    public function amend(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderService $orders): RedirectResponse
    {
        $data = $request->validate(['po_number' => ['required', 'string', 'max:100'], 'received_date' => ['required', 'date_format:d/m/Y'], 'reason' => ['required', 'string', 'max:500']]);
        $data['received_date'] = $this->normalizePurchaseOrderDate($data['received_date']);
        $orders->amend(auth()->user(), $purchaseOrder, $data, $data['reason']);
        return back()->with('status', 'PO amendment recorded.');
    }

    public function updateDetails(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderService $orders): RedirectResponse
    {
        // Imported POs can carry a rate outside the standard list; it stays valid for that PO.
        $gstRates = ['0', '5', '18', '28', '40'];
        if ($purchaseOrder->gst_percentage !== null) $gstRates[] = (string) (float) $purchaseOrder->gst_percentage;
        $data = $request->validate([
            'po_number' => ['required', 'string', 'max:100'],
            'received_date' => ['required', 'date_format:d/m/Y'],
            'po_value' => ['required', 'numeric', 'min:0', 'decimal:0,2', 'max:9999999999999999.99'],
            'gst_percentage' => ['required', Rule::in($gstRates)],
            'gst_included' => ['required', 'boolean'],
            'customer_attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);
        $data['received_date'] = $this->normalizePurchaseOrderDate($data['received_date']);
        $orders->updateDetails(auth()->user(), $purchaseOrder, $data, $request->file('customer_attachment'));
        return back()->with('status', 'PO details updated.');
    }

    public function updateReconciliation(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderService $orders): RedirectResponse
    {
        $data = $request->validate([
            'line_reconciliation' => ['required', 'array'],
            'line_reconciliation.*' => ['required', 'array:unit,quantity,rate'],
            'line_reconciliation.*.unit' => ['required', 'string', 'max:80'],
            'line_reconciliation.*.quantity' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:9999999999999.99'],
            'line_reconciliation.*.rate' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:9999999999999.99'],
        ]);
        $orders->saveLineReconciliation(auth()->user(), $purchaseOrder, $data['line_reconciliation']);
        return redirect()->route('purchase-orders.show', $purchaseOrder)->with('status', $purchaseOrder->status === 'submitted' ? 'PO line details updated. The line total matches the customer PO value.' : 'PO line details saved for approval review.');
    }

    public function pdf(PurchaseOrder $purchaseOrder): Response
    {
        abort_unless(auth()->user()->hasPermission('purchase_orders.download') || auth()->user()->hasPermission('view_po_details'), 403);
        $this->authorizeView($purchaseOrder);
        $purchaseOrder->load(['revision.family']);
        $pdf = Pdf::loadView('purchase-orders.pdf', ['purchaseOrder' => $purchaseOrder])->setPaper('a4', 'portrait');
        $pdf->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
        if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record('purchase_order.record_pdf_downloaded', $purchaseOrder, [], [], ['format' => 'internal-record-pdf']);
        return $pdf->download('PO-record-'.$purchaseOrder->id.'.pdf');
    }

    public function download(PurchaseOrder $purchaseOrder, string $format): Response
    {
        abort_unless(auth()->user()->hasPermission('purchase_orders.download') || auth()->user()->hasPermission('view_po_details'), 403);
        $this->authorizeView($purchaseOrder);
        abort_unless(in_array($format, ['pdf', 'xls'], true), 404);
        if ($format === 'pdf') return $this->pdf($purchaseOrder);
        if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record('purchase_order.record_downloaded', $purchaseOrder, [], [], ['format' => 'xls']);
        $snapshot = $purchaseOrder->commercial_snapshot;
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Purchase order');
        $rows = [
            ['Internal Purchase Order Record'],
            ['Customer PO', $purchaseOrder->po_number],
            ['Received date', $purchaseOrder->received_date->format('Y-m-d')],
            ['Client', $snapshot['client']['company_name'] ?? $purchaseOrder->client->company_name],
            ['Quotation', $snapshot['quotation_number'] ?? ''],
            ['Project', $snapshot['project_name'] ?? ''],
            ['Customer PO value', $purchaseOrder->po_value ?? ''],
            ['GST percentage', $purchaseOrder->gst_percentage ?? ''],
            ['GST included', $purchaseOrder->gst_included === null ? '' : ($purchaseOrder->gst_included ? 'Yes' : 'No')],
            ['PO subtotal', $purchaseOrder->po_subtotal ?? ''],
            ['PO GST amount', $purchaseOrder->po_gst_amount ?? ''],
            ['PO total value', $purchaseOrder->po_total_value ?? ''],
            [],
            ['#', 'Item code', 'Item / specification', 'Description', 'Unit', 'Quantity', 'Rate', 'Amount'],
        ];
        foreach (($snapshot['lines'] ?? []) as $index => $line) $rows[] = [$index + 1, $line['item_code'] ?? '', $line['title'] ?? '', $line['description'] ?? '', $line['unit'] ?? '', $line['quantity'] ?? '', $line['selling_rate'] ?? '', $line['amount'] ?? ''];
        $rows[] = [];
        $rows[] = ['Subtotal', $snapshot['subtotal'] ?? ''];
        $rows[] = ['Tax', $snapshot['tax_amount'] ?? ''];
        $rows[] = ['Accepted total', $snapshot['grand_total'] ?? ''];
        foreach ($rows as $rowIndex => $row) foreach (array_values($row) as $columnIndex => $value) {
            $coordinate = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($columnIndex + 1).($rowIndex + 1);
            $sheet->setCellValueExplicit($coordinate, (string) ($value ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        }
        $headerRow = 14;
        $sheet->getStyle('A'.$headerRow.':H'.$headerRow)->getFont()->setBold(true);
        for ($columnIndex = 1; $columnIndex <= \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestColumn()); $columnIndex++) $sheet->getColumnDimensionByColumn($columnIndex)->setAutoSize(true);
        return response()->streamDownload(function () use ($spreadsheet): void {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xls($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, 'PO-record-'.$purchaseOrder->id.'.xls', ['Content-Type' => 'application/vnd.ms-excel']);
    }

    public function customerAttachment(PurchaseOrder $purchaseOrder): Response
    {
        abort_unless(auth()->user()->hasPermission('purchase_orders.download') || auth()->user()->hasPermission('view_po_details'), 403);
        $this->authorizeView($purchaseOrder);
        abort_unless($purchaseOrder->customer_attachment_path && Storage::disk('local')->exists($purchaseOrder->customer_attachment_path), 404);
        if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record('purchase_order.customer_attachment_downloaded', $purchaseOrder, [], [], ['format' => 'customer-original']);
        return Storage::disk('local')->response($purchaseOrder->customer_attachment_path);
    }

    private function authorizeView(PurchaseOrder $purchaseOrder): void
    {
        abort_unless(auth()->user()->hasPermission('view_po_details') || auth()->user()->hasPermission('purchase_orders.view'), 403);
        abort_unless(app(ModuleConfigurationService::class)->isEnabled('purchase_orders'), 404);
        $canSeeQuote = auth()->user()->hasPermission('quotations.view_all')
            || (auth()->user()->hasPermission('quotations.view_own') && (int) $purchaseOrder->revision->prepared_by === (int) auth()->id());
        abort_unless($canSeeQuote, 403);
    }

    private function normalizePurchaseOrderDate(string $date): string
    {
        return CarbonImmutable::createFromFormat('!d/m/Y', $date)->toDateString();
    }
}

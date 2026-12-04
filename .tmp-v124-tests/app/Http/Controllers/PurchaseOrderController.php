<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Models\QuotationRevision;
use App\Services\PurchaseOrderService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class PurchaseOrderController extends Controller
{
    public function index(Request $request): Response
    {
        $user = auth()->user();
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
        return response()->view('purchase-orders.index', ['purchaseOrders' => $query->latest('received_date')->paginate(25)->withQueryString()]);
    }

    public function store(Request $request, QuotationRevision $revision, PurchaseOrderService $orders): RedirectResponse
    {
        $data = $request->validate([
            'po_number' => ['required', 'string', 'max:100'],
            'received_date' => ['required', 'date'],
            'customer_attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);
        $purchaseOrder = $orders->record(auth()->user(), $revision, $data['po_number'], $data['received_date'], $request->file('customer_attachment'));
        return redirect()->route('purchase-orders.show', $purchaseOrder)->with('status', 'Customer PO recorded against the selected quotation revision.');
    }

    public function show(PurchaseOrder $purchaseOrder): Response
    {
        $this->authorizeView($purchaseOrder);
        $purchaseOrder->load(['client', 'revision.family', 'recorder', 'amendments.actor']);
        return response()->view('purchase-orders.show', ['purchaseOrder' => $purchaseOrder]);
    }

    public function amend(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderService $orders): RedirectResponse
    {
        $data = $request->validate(['po_number' => ['required', 'string', 'max:100'], 'received_date' => ['required', 'date'], 'reason' => ['required', 'string', 'max:500']]);
        $orders->amend(auth()->user(), $purchaseOrder, $data, $data['reason']);
        return back()->with('status', 'PO amendment recorded.');
    }

    public function pdf(PurchaseOrder $purchaseOrder): Response
    {
        abort_unless(auth()->user()->hasPermission('purchase_orders.download'), 403);
        $this->authorizeView($purchaseOrder);
        $purchaseOrder->load(['revision.family']);
        $pdf = Pdf::loadView('purchase-orders.pdf', ['purchaseOrder' => $purchaseOrder])->setPaper('a4', 'portrait');
        $pdf->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
        if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record('purchase_order.record_pdf_downloaded', $purchaseOrder, [], [], ['format' => 'internal-record-pdf']);
        return $pdf->download('PO-record-'.$purchaseOrder->id.'.pdf');
    }

    public function customerAttachment(PurchaseOrder $purchaseOrder): Response
    {
        abort_unless(auth()->user()->hasPermission('purchase_orders.download'), 403);
        $this->authorizeView($purchaseOrder);
        abort_unless($purchaseOrder->customer_attachment_path && Storage::disk('local')->exists($purchaseOrder->customer_attachment_path), 404);
        if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record('purchase_order.customer_attachment_downloaded', $purchaseOrder, [], [], ['format' => 'customer-original']);
        return Storage::disk('local')->response($purchaseOrder->customer_attachment_path);
    }

    private function authorizeView(PurchaseOrder $purchaseOrder): void
    {
        abort_unless(auth()->user()->hasPermission('purchase_orders.view'), 403);
        $canSeeQuote = auth()->user()->hasPermission('quotations.view_all')
            || (auth()->user()->hasPermission('quotations.view_own') && (int) $purchaseOrder->revision->prepared_by === (int) auth()->id());
        abort_unless($canSeeQuote, 403);
    }
}

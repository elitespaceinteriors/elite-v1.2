<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Models\RaBill;
use App\Services\AuditLogger;
use App\Services\RaBillPdfExporter;
use App\Services\RaBillService;
use App\Services\RaBillSpreadsheetExporter;
use App\Services\RaBillWorkbook;
use App\Services\RaBillingService;
use App\Support\TablePagination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

class RaBillController extends Controller
{
    public function index(Request $request): Response
    {
        $query = $this->scopeToUser(RaBill::query()->with(['client', 'purchaseOrder', 'revision.family', 'creator']));
        if ($request->filled('q')) {
            $term = trim((string) $request->query('q'));
            $query->where(fn ($q) => $q->where('normalized_ra_number', 'like', '%'.mb_strtoupper($term).'%')
                ->orWhereHas('client', fn ($client) => $client->where('company_name', 'like', '%'.$term.'%')));
        }

        return response()->view('invoices.index', [
            'raBills' => $query->latest('id')->paginate(TablePagination::fromRequest($request))->withQueryString(),
        ]);
    }

    public function create(Request $request): Response
    {
        $query = $this->scopeToPurchaseOrders(PurchaseOrder::query()->with(['client', 'revision.family'])->where('status', 'approved'));
        if ($request->filled('q')) {
            $term = trim((string) $request->query('q'));
            $query->where(fn ($q) => $q->where('normalized_po_number', 'like', '%'.mb_strtoupper($term).'%')
                ->orWhereHas('client', fn ($client) => $client->where('company_name', 'like', '%'.$term.'%')));
        }

        return response()->view('invoices.create', [
            'purchaseOrders' => $query->latest('id')->paginate(TablePagination::fromRequest($request))->withQueryString(),
        ]);
    }

    public function store(Request $request, RaBillService $service): RedirectResponse
    {
        $data = $request->validate([
            'purchase_order_id' => ['required', 'integer', 'exists:purchase_orders,id'],
            'creation_token' => ['nullable', 'uuid'],
        ]);
        $purchaseOrder = PurchaseOrder::query()->findOrFail($data['purchase_order_id']);
        $create = fn (): RaBill => $service->createDraftFromPurchaseOrder(auth()->user(), $purchaseOrder);
        if (empty($data['creation_token'])) {
            return $this->draftedRedirect($create());
        }

        // Each rendered form carries one token, so a repeated submission opens the first bill instead of drafting another.
        $key = 'ra-bill-draft:'.auth()->id().':'.$purchaseOrder->id.':'.$data['creation_token'];

        return Cache::lock($key.':lock', 30)->block(15, function () use ($key, $create): RedirectResponse {
            $existing = RaBill::query()->find(Cache::get($key));
            if ($existing !== null) {
                return redirect()->route('invoices.show', $existing)->with('status', 'This RA bill was already drafted. To add another, open New RA bill again.');
            }
            $raBill = $create();
            Cache::put($key, $raBill->id, now()->addDay());

            return $this->draftedRedirect($raBill);
        });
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

    /** Scope RA bills to the user's quotation visibility, mirroring the purchase-order register. */
    private function scopeToUser(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        $user = auth()->user();
        if (! $user->hasPermission('quotations.view_all')) {
            if (! $user->hasPermission('quotations.view_own')) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas('revision', fn ($revision) => $revision->where('prepared_by', $user->id));
            }
        }

        return $query;
    }

    private function scopeToPurchaseOrders(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        $user = auth()->user();
        if (! $user->hasPermission('quotations.view_all')) {
            if (! $user->hasPermission('quotations.view_own')) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas('revision', fn ($revision) => $revision->where('prepared_by', $user->id));
            }
        }

        return $query;
    }
}

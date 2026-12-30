<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Models\RaBill;
use App\Services\RaBillService;
use App\Support\TablePagination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        ]);
        $purchaseOrder = PurchaseOrder::query()->findOrFail($data['purchase_order_id']);
        $raBill = $service->createDraftFromPurchaseOrder(auth()->user(), $purchaseOrder);

        return redirect()->route('invoices.show', $raBill)->with('status', 'RA bill drafted from the approved purchase order.');
    }

    public function show(RaBill $raBill): Response
    {
        $raBill->load(['client', 'purchaseOrder', 'revision.family', 'creator', 'submitter', 'items', 'statusHistory.changedBy']);

        return response()->view('invoices.show', ['raBill' => $raBill]);
    }

    public function updateItems(Request $request, RaBill $raBill, RaBillService $service): RedirectResponse
    {
        $data = $request->validate([
            'lock_version' => ['required', 'integer'],
            'items' => ['array'],
            'items.*.this_bill_quantity' => ['nullable', 'numeric', 'min:0'],
        ]);
        $service->updateItems(auth()->user(), $raBill, (int) $data['lock_version'], $data['items'] ?? []);

        return redirect()->route('invoices.show', $raBill)->with('status', 'RA bill quantities saved.');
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

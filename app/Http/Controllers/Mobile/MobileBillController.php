<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use App\Models\RaBill;
use App\Services\RaBillDirectory;
use App\Services\RaBillingService;
use App\Services\RaBillService;
use App\Support\MobileBillPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** JSON for the Android and iPhone apps. Every rule and figure comes from the billing services. */
class MobileBillController extends Controller
{
    public function __construct(private readonly RaBillingService $billing, private readonly MobileBillPresenter $present) {}

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'can' => [
            'view' => $user->hasPermission('invoices.view'), 'create' => $user->hasPermission('invoices.create'),
        ]]);
    }

    public function index(Request $request, RaBillDirectory $directory): JsonResponse
    {
        $page = $directory->bills($request->user(), $this->term($request))->with(['client', 'purchaseOrder'])->latest('id')->paginate(25);

        return response()->json(['data' => collect($page->items())->map(MobileBillPresenter::listed(...)), 'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null, 'total' => $page->total()]);
    }

    public function purchaseOrders(Request $request, RaBillDirectory $directory): JsonResponse
    {
        $page = $directory->billablePurchaseOrders($request->user(), $this->term($request))->with('client')->latest('id')->paginate(25);

        return response()->json(['data' => collect($page->items())->map(MobileBillPresenter::purchaseOrder(...)), 'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null, 'total' => $page->total()]);
    }

    public function store(Request $request, RaBillDirectory $directory): JsonResponse
    {
        $data = $request->validate(['purchase_order_id' => ['required', 'integer', 'exists:purchase_orders,id'], 'creation_token' => ['required', 'uuid']]);
        [$bill, $existed] = $directory->draft($request->user(), PurchaseOrder::query()->findOrFail($data['purchase_order_id']), $data['creation_token']);

        return $this->bill($request, $bill, $existed ? 200 : 201);
    }

    public function show(Request $request, RaBill $raBill): JsonResponse
    {
        return $this->bill($request, $raBill);
    }

    public function saveMeasurement(Request $request, RaBill $raBill, string $uuid): JsonResponse
    {
        $this->billing->assertMayView($request->user(), $raBill);
        $data = $request->validate(['item_id' => ['required', 'integer'], 'base_revision' => ['present', 'nullable', 'integer', 'min:1']]);
        $this->billing->saveMeasurement($request->user(), $raBill, (int) $data['item_id'], strtolower($uuid),
            $request->only(['location', 'count', 'length', 'width', 'height', 'basis']), isset($data['base_revision']) ? (int) $data['base_revision'] : null);

        return $this->bill($request, $raBill);
    }

    public function deleteMeasurement(Request $request, RaBill $raBill, string $uuid): JsonResponse
    {
        $this->billing->assertMayView($request->user(), $raBill);
        $data = $request->validate(['base_revision' => ['required', 'integer', 'min:1']]);
        $this->billing->deleteMeasurementByUuid($request->user(), $raBill, strtolower($uuid), (int) $data['base_revision']);

        return $this->bill($request, $raBill);
    }

    public function sheet(Request $request, RaBill $raBill, string $sheet): JsonResponse
    {
        $this->billing->assertMayView($request->user(), $raBill);
        $this->billing->prepare($raBill->purchaseOrder);
        $data = $this->present->sheet($raBill->refresh(), $sheet);
        abort_if($data === null, 404);

        return response()->json($data);
    }

    public function submit(Request $request, RaBill $raBill, RaBillService $service): JsonResponse
    {
        $this->billing->assertMayView($request->user(), $raBill);
        $data = $request->validate(['lock_version' => ['required', 'integer'], 'remark' => ['nullable', 'string', 'max:2000']]);
        $service->submit($request->user(), $raBill, (int) $data['lock_version'], $data['remark'] ?? null);

        return $this->bill($request, $raBill);
    }

    private function bill(Request $request, RaBill $bill, int $status = 200): JsonResponse
    {
        $this->billing->assertMayView($request->user(), $bill);
        $this->billing->prepare($bill->purchaseOrder);

        return response()->json($this->present->bill($request->user(), $bill), $status);
    }

    private function term(Request $request): string
    {
        return (string) ($request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? '');
    }
}

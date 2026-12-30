<?php

namespace App\Livewire;

use App\Models\RaBill;
use App\Models\RaBillingItem;
use App\Models\RaBillingProfile;
use App\Services\RaBillingCalculator;
use App\Services\RaBillingService;
use App\Services\RaBillService;
use App\Services\RaBillWorkbook;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Measurement-to-invoice workspace of one RA bill. All writes go through the permission-checked services. */
class RaBillWorkspace extends Component
{
    #[Locked]
    public int $billId;

    #[Locked]
    public ?int $itemId = null;

    /** @var array<string, mixed>|null last deleted line, for undo */
    #[Locked]
    public ?array $deleted = null;

    public string $search = '';
    public string $tab = 'Invoice';
    public string $dialog = '';
    public array $form = [];

    public function mount(RaBill $raBill): void
    {
        app(RaBillingService::class)->assertMayView(auth()->user(), $raBill);
        $this->billId = $raBill->id;
        $items = RaBillingItem::query()->where('purchase_order_id', $raBill->purchase_order_id)->orderBy('display_order');
        $requested = (int) request()->query('item');
        $this->itemId = (clone $items)->whereKey($requested)->value('id') ?? $items->value('id');
    }

    public function selectItem(int $itemId): void
    {
        $this->itemId = RaBillingItem::query()->where('purchase_order_id', $this->bill()->purchase_order_id)->findOrFail($itemId)->id;
        $this->deleted = null;
        $this->resetErrorBag();
    }

    public function addLine(): void
    {
        app(RaBillingService::class)->addMeasurement(auth()->user(), $this->bill(), (int) $this->itemId);
    }

    public function updateLine(int $lineId, string $field, mixed $value): void
    {
        $this->resetErrorBag();
        try {
            app(RaBillingService::class)->updateMeasurement(auth()->user(), $this->bill(), $lineId, $field, $value);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['line' => $exception->validator?->errors()->first() ?: $exception->getMessage()]);
        }
    }

    public function deleteLine(int $lineId): void
    {
        $this->deleted = app(RaBillingService::class)->deleteMeasurement(auth()->user(), $this->bill(), $lineId);
    }

    public function undoDelete(): void
    {
        if ($this->deleted === null) return;
        app(RaBillingService::class)->restoreMeasurement(auth()->user(), $this->bill(), $this->deleted);
        $this->deleted = null;
    }

    public function openDialog(string $dialog): void
    {
        abort_unless(in_array($dialog, ['bill', 'amendment', 'extra', 'details', 'submit'], true), 404);
        $bill = $this->bill();
        $this->resetErrorBag();
        $this->form = match ($dialog) {
            'bill' => ['invoice_number' => '', 'invoice_date' => now()->toDateString(), 'is_final' => '0'],
            'amendment' => ['item_id' => (string) $this->itemId, 'ra_bill_id' => $bill->status === 'draft' ? (string) $bill->id : '', 'quantity' => '', 'reference' => ''],
            'extra' => ['title' => '', 'uom' => 'SQM', 'rate' => '', 'reference' => ''],
            'submit' => ['remark' => '', 'lock_version' => $bill->lock_version],
            'details' => RaBillingProfile::query()->where('purchase_order_id', $bill->purchase_order_id)->firstOrFail()->only(RaBillingProfile::FIELDS)
                + ['invoice_number' => $bill->invoice_number, 'invoice_date' => $bill->invoice_date?->toDateString(), 'gst_type' => $bill->gst_type],
        };
        $this->dialog = $dialog;
    }

    /** Completing either GSTIN picks the GST type; the user may still change it afterwards. */
    public function updatedForm(mixed $value, ?string $key = null): void
    {
        if ($this->dialog !== 'details' || ! in_array($key, ['client_gstin', 'supplier_gstin'], true)) return;
        $this->form['gst_type'] = RaBillingService::gstTypeFor($this->form['client_gstin'] ?? null, $this->form['supplier_gstin'] ?? null) ?? $this->form['gst_type'];
    }

    public function closeDialog(): void
    {
        $this->dialog = '';
        $this->form = [];
        $this->resetErrorBag();
    }

    public function saveDialog(): void
    {
        $user = auth()->user();
        $bill = $this->bill();
        $billing = app(RaBillingService::class);
        switch ($this->dialog) {
            case 'bill':
                $new = app(RaBillService::class)->createDraftFromPurchaseOrder($user, $bill->purchaseOrder,
                    (string) ($this->form['invoice_number'] ?? ''), ($this->form['invoice_date'] ?? null) ?: null, (bool) ($this->form['is_final'] ?? false));
                $this->redirectRoute('invoices.show', ['raBill' => $new, 'item' => $this->itemId]);

                return;
            case 'submit':
                app(RaBillService::class)->submit($user, $bill, (int) ($this->form['lock_version'] ?? 0), ($this->form['remark'] ?? null) ?: null);
                session()->flash('status', 'RA bill submitted for review.');
                $this->redirectRoute('invoices.show', $bill);

                return;
            case 'amendment':
                $this->itemId = $billing->recordAmendment($user, $bill, $this->form)->ra_billing_item_id;
                break;
            case 'extra':
                $this->itemId = $billing->addExtraItem($user, $bill, $this->form)->id;
                $this->search = '';
                break;
            case 'details':
                $billing->updateDetails($user, $bill, $this->form);
                break;
            default:
                return;
        }
        $this->closeDialog();
    }

    public function render(RaBillingService $billing, RaBillWorkbook $workbook, RaBillingCalculator $calculator): View
    {
        $user = auth()->user();
        $bill = $this->bill();
        $billing->assertMayView($user, $bill);
        $context = $billing->context($bill->purchaseOrder()->with('client')->firstOrFail());
        $sheets = $workbook->build($context, $bill);
        $sheet = $sheets[$this->tab] ?? reset($sheets);
        $items = $context['items'];
        $item = $items->firstWhere('id', $this->itemId) ?? $items->first();
        $claim = $cumulative = $excess = BigDecimal::zero();
        foreach ($items as $row) {
            $figure = $context['figures'][$row->id][$bill->id];
            $claim = $claim->plus($figure['amount']);
            $cumulative = $cumulative->plus($figure['cumulative_amount']);
            $excess = $excess->plus(BigDecimal::of($figure['pending'])->multipliedBy($row->rate));
        }
        $term = mb_strtolower(trim($this->search));
        $current = $context['measurements']->where('ra_bill_id', $bill->id);
        $editable = $billing->mayEdit($user, $bill);
        $hasDraft = $context['bills']->contains('status', 'draft');

        return view('livewire.ra-bill-workspace', $context + [
            'bill' => $bill, 'item' => $item, 'sheets' => $sheets, 'sheet' => $sheet, 'calculator' => $calculator,
            'visibleItems' => $term === '' ? $items : $items->filter(fn ($row): bool => str_contains(mb_strtolower("$row->item_no $row->item_code $row->title $row->uom $row->description"), $term)),
            'lines' => $current->where('ra_billing_item_id', $item?->id)->values(),
            'lineCounts' => $current->countBy('ra_billing_item_id'),
            'kpis' => ['claim' => (string) $claim, 'cumulative' => (string) $cumulative, 'excess' => (string) $excess,
                'lines' => $current->filter(fn ($line): bool => trim($line->location) !== '')->count()],
            'editable' => $editable,
            'canCreate' => $user->hasPermission('invoices.create'),
            'canAmend' => $hasDraft && $user->hasPermission('purchase_orders.amend'),
            'canSubmit' => $bill->status === 'draft' && $user->hasPermission('invoices.submit'),
            'canDownload' => $user->hasPermission('invoices.download'),
        ]);
    }

    private function bill(): RaBill
    {
        return RaBill::query()->findOrFail($this->billId);
    }
}

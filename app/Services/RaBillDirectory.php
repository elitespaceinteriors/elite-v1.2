<?php

namespace App\Services;

use App\Models\PurchaseOrder;
use App\Models\RaBill;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/** Lists of RA bills and billable POs in the user's scope, and one-draft-per-form creation. Shared by web and mobile. */
final class RaBillDirectory
{
    public function __construct(private readonly RaBillService $bills) {}

    public function bills(User $user, string $search = ''): Builder
    {
        return $this->search($this->scope($user, RaBill::query()), 'normalized_ra_number', $search);
    }

    public function billablePurchaseOrders(User $user, string $search = ''): Builder
    {
        return $this->search($this->scope($user, PurchaseOrder::query())->where('status', 'approved'), 'normalized_po_number', $search);
    }

    /**
     * Each form carries one token, so a repeated submission opens the first bill instead of drafting another (D-053).
     *
     * @return array{0: RaBill, 1: bool} the bill, and whether it already existed
     */
    public function draft(User $user, PurchaseOrder $purchaseOrder, ?string $token): array
    {
        $create = fn (): RaBill => $this->bills->createDraftFromPurchaseOrder($user, $purchaseOrder);
        if (blank($token)) return [$create(), false];
        $key = 'ra-bill-draft:'.$user->id.':'.$purchaseOrder->id.':'.$token;

        return Cache::lock($key.':lock', 30)->block(15, function () use ($key, $create): array {
            $existing = RaBill::query()->find(Cache::get($key));
            if ($existing !== null) return [$existing, true];
            $raBill = $create();
            Cache::put($key, $raBill->id, now()->addDay());

            return [$raBill, false];
        });
    }

    /** Mirrors the quotation visibility of the purchase-order register. */
    private function scope(User $user, Builder $query): Builder
    {
        if ($user->hasPermission('quotations.view_all')) return $query;
        if (! $user->hasPermission('quotations.view_own')) return $query->whereRaw('1 = 0');

        return $query->whereHas('revision', fn ($revision) => $revision->where('prepared_by', $user->id));
    }

    private function search(Builder $query, string $numberColumn, string $search): Builder
    {
        $term = trim($search);

        return $term === '' ? $query : $query->where(fn ($q) => $q->where($numberColumn, 'like', '%'.mb_strtoupper($term).'%')
            ->orWhereHas('client', fn ($client) => $client->where('company_name', 'like', '%'.$term.'%')));
    }
}

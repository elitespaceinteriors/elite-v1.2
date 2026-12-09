<?php

namespace App\Livewire;

use App\Models\AuditEvent;
use App\Models\QuotationRevision;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class DashboardScreen extends Component
{
    public function render()
    {
        $user = auth()->user();
        $canSeeCatalog = $user->can('mboq.items.view');
        $quotePermission = $user->can('quotations.view_all')
            ? 'all'
            : ($user->can('quotations.view_own') ? 'own' : null);
        $draftPermission = ($user->can('quotations.view_all') || $user->can('quotations.edit_all'))
            ? 'all'
            : (($user->can('quotations.view_own') || $user->can('quotations.edit_own')) ? 'own' : null);

        $canSeeRates = $user->can('mboq.rates.view');
        $items = $approvedItems = $pendingRates = null;
        if ($canSeeCatalog || $canSeeRates) {
            $counts = DB::table('mboq_items')->whereNull('archived_at')
                ->selectRaw("COUNT(*) AS total, SUM(CASE WHEN approval_status = 'approved' THEN 1 ELSE 0 END) AS approved, SUM(CASE WHEN approval_status = 'pending' THEN 1 ELSE 0 END) AS pending")
                ->first();
            $items = $canSeeCatalog ? (int) $counts->total : null;
            $approvedItems = $canSeeRates ? (int) $counts->approved : null;
            $pendingRates = $canSeeRates ? (int) $counts->pending : null;
        }

        $draftQuery = $draftPermission
            ? DB::table('quotation_drafts')
            : null;
        if ($draftQuery) {
            $draftQuery->whereNull('committed_revision_id');
            if ($draftPermission === 'own') $draftQuery->where('created_by', $user->id);
        }
        $drafts = $draftQuery?->count();

        $revisionQuery = $quotePermission
            ? QuotationRevision::query()
            : null;
        if ($revisionQuery && $quotePermission === 'own') {
            $revisionQuery->whereHas('family', fn ($family) => $family->where('created_by', $user->id));
        }
        $commercial = [];
        if ($revisionQuery) {
            $counts = (clone $revisionQuery)->whereNotNull('committed_at')
                ->selectRaw('review_status, COUNT(*) AS total')->groupBy('review_status')
                ->pluck('total', 'review_status');
            foreach (['draft', 'submitted', 'approved', 'returned', 'po_received'] as $status) {
                $commercial[$status] = (int) ($counts[$status] ?? 0);
            }
        }

        $purchaseOrders = null;
        if ($user->can('purchase_orders.view') && $quotePermission) {
            $purchaseOrderQuery = DB::table('purchase_orders')
                ->join('quotation_revisions', 'quotation_revisions.id', '=', 'purchase_orders.quotation_revision_id');
            if ($quotePermission === 'own') {
                $purchaseOrderQuery->where('quotation_revisions.prepared_by', $user->id);
            }
            $purchaseOrders = $purchaseOrderQuery->count();
        }
        $recentQuotes = collect();
        if ($revisionQuery) {
            $recentQuotes = (clone $revisionQuery)
                ->with(['client:id,company_name', 'family:id,quotation_number'])
                ->whereNotNull('committed_at')
                ->orderByDesc('committed_at')->limit(6)->get();
        }

        $activityQuery = AuditEvent::query()->latest('created_at')->limit(6);
        if (! $user->can('administration.audit.view')) {
            $activityQuery->where('actor_id', $user->id);
        }
        $recentActivity = $activityQuery->get();

        return view('livewire.dashboard-screen', compact(
            'items', 'approvedItems', 'pendingRates', 'drafts', 'commercial', 'purchaseOrders', 'recentQuotes', 'recentActivity',
        ))->layout('components.layouts.app', ['title' => 'Dashboard']);
    }
}

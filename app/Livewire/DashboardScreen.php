<?php

namespace App\Livewire;

use App\Models\AuditEvent;
use App\Models\QuotationRevision;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

        $items = $this->count('mboq_items', $canSeeCatalog ? fn ($query) => $query->whereNull('archived_at') : null);
        $approvedItems = $user->can('mboq.rates.view')
            ? $this->count('mboq_items', fn ($query) => $query->whereNull('archived_at')->where('approval_status', 'approved'))
            : null;
        $pendingRates = $user->can('mboq.rates.view')
            ? $this->count('mboq_items', fn ($query) => $query->whereNull('archived_at')->where('approval_status', 'pending'))
            : null;

        $draftQuery = Schema::hasTable('quotation_drafts') && $draftPermission
            ? DB::table('quotation_drafts')
            : null;
        if ($draftQuery && $draftPermission === 'own') {
            $draftQuery->where('created_by', $user->id);
        }
        $drafts = $draftQuery?->count();

        $revisionQuery = Schema::hasTable('quotation_revisions') && $quotePermission
            ? QuotationRevision::query()
            : null;
        if ($revisionQuery && $quotePermission === 'own') {
            $revisionQuery->where('prepared_by', $user->id);
        }
        $commercial = [];
        if ($revisionQuery) {
            foreach (['Prepared', 'Submitted', 'Negotiating', 'PO Received', 'Other'] as $status) {
                $commercial[$status] = (clone $revisionQuery)->where('commercial_status', $status)->whereNotNull('committed_at')->count();
            }
        }

        $purchaseOrders = null;
        if ($user->can('purchase_orders.view') && $quotePermission && Schema::hasTable('purchase_orders')) {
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

        $recentActivity = collect();
        if ($user->can('administration.audit.view') || Schema::hasTable('audit_events')) {
            $activityQuery = AuditEvent::query()->latest('created_at')->limit(6);
            if (! $user->can('administration.audit.view')) {
                $activityQuery->where('actor_id', $user->id);
            }
            $recentActivity = $activityQuery->get();
        }

        return view('livewire.dashboard-screen', compact(
            'items', 'approvedItems', 'pendingRates', 'drafts', 'commercial', 'purchaseOrders', 'recentQuotes', 'recentActivity',
        ))->layout('components.layouts.app', ['title' => 'Dashboard']);
    }

    private function count(string $table, ?callable $constraint = null): ?int
    {
        if (! Schema::hasTable($table)) {
            return null;
        }

        $query = DB::table($table);
        if ($constraint) {
            $constraint($query);
        }

        return $query->count();
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\QuotationCustomValue;
use App\Models\QuotationDraft;
use App\Models\QuotationFamilyMember;
use App\Models\QuotationFamily;
use App\Models\QuotationRevision;
use App\Models\User;
use App\Services\QuotationAccessService;
use App\Services\QuotationDraftService;
use App\Services\QuotationExportPresenter;
use App\Services\QuotationSpreadsheetExporter;
use App\Services\QuotationWorkflowService;
use App\Support\TablePagination;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class QuotationController extends Controller
{
    public function index(Request $request): Response
    {
        $request->validate(['status' => ['nullable', 'in:draft,submitted,approved,returned,waiting_for_approval,po_received'], 'q' => ['nullable', 'string', 'max:200']]);
        $user = auth()->user();
        $hasShareTable = Schema::hasTable('quotation_family_members');
        abort_unless($user->hasPermission('quotations.view_all') || $user->hasPermission('quotations.view_own') || $user->hasPermission('quotations.edit_own')
            || $user->hasPermission('quotations.review') || $user->hasPermission('quotations.approve')
            || ($hasShareTable && QuotationFamilyMember::query()->where('user_id', $user->id)->exists()), 403);
        $query = QuotationFamily::query()->with([
            'creator', 'client', 'openDraft.creator', 'openDraft.client', 'openDraft.sourceRevision',
            'latestRevision.preparer', 'latestRevision.reviewer', 'members',
        ]);
        if (! $user->hasPermission('quotations.view_all')) {
            $query->where(function ($scope) use ($user, $hasShareTable): void {
                if ($user->hasPermission('quotations.view_own') || $user->hasPermission('quotations.edit_own')) $scope->where('created_by', $user->id);
                if ($hasShareTable) {
                    $sharedFamilyIds = QuotationFamilyMember::query()->select('quotation_family_id')->where('user_id', $user->id);
                    $scope->orWhereIn('quotation_family_id', $sharedFamilyIds);
                }
                if ($user->hasPermission('quotations.review') || $user->hasPermission('quotations.approve')) {
                    $scope->orWhereHas('latestRevision', fn ($revision) => $revision->where('review_status', 'submitted')->orWhere('reviewed_by', $user->id));
                }
            });
        }
        if ($request->filled('q')) {
            $term = trim((string) $request->query('q'));
            $query->where(fn ($q) => $q->where('quotation_number', 'like', '%'.$term.'%')
                ->orWhereHas('client', fn ($client) => $client->where('company_name', 'like', '%'.$term.'%'))
                ->orWhereHas('latestRevision', fn ($revision) => $revision->where('subject', 'like', '%'.$term.'%')->orWhere('project_name', 'like', '%'.$term.'%'))
                ->orWhereHas('openDraft', fn ($draft) => $draft->where('payload->subject', 'like', '%'.$term.'%')->orWhere('payload->project_name', 'like', '%'.$term.'%')));
        }
        $query->where(fn ($scope) => $scope->whereHas('openDraft')->orWhereHas('latestRevision'));
        if ($request->filled('status')) {
            $status = $request->query('status');
            if ($status === 'draft') {
                $query->whereHas('openDraft', fn ($draft) => $draft->whereDoesntHave('sourceRevision', fn ($revision) => $revision->where('review_status', 'returned')));
            } elseif ($status === 'returned') {
                $query->where(fn ($scope) => $scope->whereHas('openDraft.sourceRevision', fn ($revision) => $revision->where('review_status', 'returned'))
                    ->orWhere(fn ($scope) => $scope->whereDoesntHave('openDraft')->whereHas('latestRevision', fn ($revision) => $revision->where('review_status', 'returned'))));
            } else {
                $revisionStatus = $status === 'waiting_for_approval' ? 'submitted' : $status;
                $query->whereDoesntHave('openDraft')->whereHas('latestRevision', fn ($revision) => $revision->where('review_status', $revisionStatus));
            }
        }
        $records = $query->orderByDesc('updated_at')->paginate(TablePagination::fromRequest($request))->withQueryString();
        return response()->view('quotations.index', ['mode' => 'all', 'records' => $records]);
    }

    public function show(QuotationRevision $revision, QuotationAccessService $access): Response
    {
        $access->assertMayView(auth()->user(), $revision);
        abort_if($revision->committed_at === null, 404);
        $revision->load(['family', 'client', 'preparer', 'reviewer', 'lines.customValues.column', 'customColumns', 'history.actor']);
        if (Schema::hasTable('quotation_family_members')) $revision->family->setRelation('members', $revision->family->members()->with('user')->get());
        else $revision->family->setRelation('members', collect());
        $user = auth()->user();
        $poModuleEnabled = app(\App\Services\ModuleConfigurationService::class)->isEnabled('purchase_orders');
        $linkedPurchaseOrder = $poModuleEnabled ? $revision->purchaseOrders()->latest('id')->first() : null;
        $canViewLinkedPurchaseOrder = $linkedPurchaseOrder !== null
            && ($user->hasPermission('view_po_details') || $user->hasPermission('purchase_orders.view'))
            && ($user->hasPermission('quotations.view_all')
                || ($user->hasPermission('quotations.view_own') && (int) $revision->prepared_by === (int) $user->id));
        $canManageMembers = $access->mayManageMembers($user, (int) $revision->quotation_family_id);
        return response()->view('quotations.show', [
            'revision' => $revision,
            'linkedPurchaseOrder' => $linkedPurchaseOrder,
            'canViewLinkedPurchaseOrder' => $canViewLinkedPurchaseOrder,
            'canManageMembers' => $canManageMembers,
            'canEditRevision' => $access->mayEditRevision($user, $revision),
            'canReviewQuotation' => $user->hasPermission('quotations.review') || $user->hasPermission('quotations.approve'),
            'poModuleEnabled' => $poModuleEnabled,
            'canMarkPoReceived' => $revision->review_status === 'approved'
                && ($poModuleEnabled
                    ? ($user->hasPermission('add_po_details') && ! $revision->purchaseOrders()->exists())
                    : ((int) $revision->family->created_by === (int) $user->id
                    || ((int) $revision->reviewed_by === (int) $user->id
                        && ($user->hasPermission('quotations.review') || $user->hasPermission('quotations.approve'))))),
            'hasViewOnlyShare' => $revision->family->members->contains(fn ($member) => (int) $member->user_id === (int) $user->id && $member->access_level === 'view'),
            'teamMembers' => $canManageMembers ? User::query()->where('status', 'active')
                ->whereNotIn('id', array_values(array_unique([$user->id, (int) $revision->family->created_by])))
                ->where(fn ($query) => $query->where('local_admin', true)->orWhere(fn ($entra) => $entra->whereNotNull('entra_tenant_id')->whereNotNull('entra_object_id')))
                ->orderBy('name')->get(['id', 'name', 'email']) : collect(),
        ]);
    }

    public function correctReturned(QuotationRevision $revision, QuotationAccessService $access, QuotationDraftService $drafts): RedirectResponse
    {
        abort_unless($revision->review_status === 'returned', 404);
        $access->assertMayEditRevision(auth()->user(), $revision);
        $draft = $drafts->revise(auth()->user(), $revision, null);

        return redirect()->route('quotations.draft', $draft)->with('status', 'Returned quotation opened for correction.');
    }

    public function deleteDrafts(Request $request, QuotationAccessService $access): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('quotations.drafts.delete'), 403);
        $data = $request->validate([
            'draft_ids' => ['required', 'array', 'min:1', 'max:100'],
            'draft_ids.*' => ['required', 'integer', 'distinct', 'exists:quotation_drafts,id'],
        ]);

        $imagePaths = DB::transaction(function () use ($data, $access): array {
            $drafts = QuotationDraft::query()->whereIn('id', $data['draft_ids'])->lockForUpdate()->get();
            if ($drafts->count() !== count($data['draft_ids'])) abort(404);
            $images = [];
            foreach ($drafts as $draft) {
                if ($draft->committed_revision_id !== null) abort(409, 'Committed quotations cannot be deleted as drafts.');
                if ($draft->sourceRevision?->review_status === 'returned') abort(409, 'Returned quotations must be corrected or retained, not deleted as drafts.');
                $access->assertMayEditDraft(auth()->user(), $draft);
                foreach (($draft->payload['lines'] ?? []) as $line) {
                    foreach (($line['custom_images'] ?? []) as $path) {
                        $prefix = 'private/quotation-drafts/'.$draft->id.'/';
                        if (is_string($path) && str_starts_with($path, $prefix)) $images[] = $path;
                    }
                }
                app(\App\Services\AuditLogger::class)->record('quotation.draft.deleted', $draft, [], [], ['draft_id' => $draft->id, 'family_id' => $draft->quotation_family_id]);
            }
            QuotationDraft::query()->whereIn('id', $drafts->modelKeys())->delete();

            return $images;
        });

        if ($imagePaths !== []) Storage::disk('local')->delete($imagePaths);

        return back()->with('status', count($data['draft_ids']) === 1 ? 'Draft quotation deleted.' : 'Selected draft quotations deleted.');
    }

    public function draftPdf(QuotationRevision $revision, QuotationAccessService $access): Response
    {
        abort_unless(auth()->user()->hasPermission('quotations.download'), 403);
        $access->assertMayView(auth()->user(), $revision);
        abort_if($revision->committed_at === null, 404);
        $revision->load(['family', 'preparer', 'reviewer', 'lines.customValues.column', 'customColumns']);
        $this->hydrateExportImages($revision);
        $export = app(QuotationExportPresenter::class)->present($revision);
        $pdf = Pdf::loadView('quotations.pdf', ['revision' => $revision, 'export' => $export, 'isDraftDownload' => true])->setPaper('a4', $revision->customColumns->count() > 3 ? 'landscape' : 'portrait');
        $pdf->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
        app(\App\Services\AuditLogger::class)->record('quotation.draft_pdf_downloaded', $revision, [], [], ['format' => 'pdf']);
        $filename = str_replace(['/', '\\'], '-', $revision->family->quotation_number.'-R'.$revision->revision_number).'-DRAFT.pdf';
        return $this->downloadRenderedPdf($pdf, $filename);
    }

    public function draftImage(int $draftId, int $line, int $column, QuotationAccessService $access): Response
    {
        $draft = QuotationDraft::query()->whereNull('committed_revision_id')->findOrFail($draftId);
        $access->assertMayViewDraft(auth()->user(), $draft);
        $path = $draft->payload['lines'][$line]['custom_images'][$column] ?? null;
        abort_unless(is_string($path) && str_starts_with($path, 'private/quotation-drafts/'.$draft->id.'/') && Storage::disk('local')->exists($path), 404);
        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function addMember(Request $request, QuotationRevision $revision, QuotationAccessService $access): RedirectResponse
    {
        $access->assertMayManageMembers(auth()->user(), (int) $revision->quotation_family_id);
        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id'], 'access_level' => ['required', 'in:view,edit']]);
        $member = User::query()->where('status', 'active')
            ->where(fn ($query) => $query->where('local_admin', true)->orWhere(fn ($entra) => $entra->whereNotNull('entra_tenant_id')->whereNotNull('entra_object_id')))
            ->findOrFail($data['user_id']);
        abort_if((int) $member->id === (int) $revision->family->created_by || (int) $member->id === (int) auth()->id(), 422, 'The quotation creator and current user cannot be added as members.');
        $share = QuotationFamilyMember::query()->firstOrNew(
            ['quotation_family_id' => $revision->quotation_family_id, 'user_id' => $member->id],
        );
        $previousLevel = $share->exists ? $share->access_level : null;
        $share->fill(['access_level' => $data['access_level'], 'granted_by' => auth()->id()]);
        $share->save();
        $event = $previousLevel === null ? 'quotation.member_access_granted' : 'quotation.member_access_updated';
        app(\App\Services\AuditLogger::class)->record($event, $share, $previousLevel === null ? [] : ['access_level' => $previousLevel], ['access_level' => $share->access_level], ['family_id' => $revision->quotation_family_id, 'member_id' => $member->id]);
        $message = $previousLevel === null ? 'Quotation access granted to ' : 'Quotation access updated for ';
        return back()->with('status', $message.$member->name.'.');
    }

    public function removeMember(QuotationRevision $revision, User $member, QuotationAccessService $access): RedirectResponse
    {
        $access->assertMayManageMembers(auth()->user(), (int) $revision->quotation_family_id);
        $share = QuotationFamilyMember::query()->where('quotation_family_id', $revision->quotation_family_id)->where('user_id', $member->id)->firstOrFail();
        app(\App\Services\AuditLogger::class)->record('quotation.member_access_revoked', $share, ['access_level' => $share->access_level], [], ['family_id' => $revision->quotation_family_id, 'member_id' => $member->id]);
        $share->delete();
        return back()->with('status', 'Quotation access removed.');
    }

    public function revise(Request $request, QuotationRevision $revision, QuotationDraftService $drafts): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $draft = $drafts->revise(auth()->user(), $revision, $data['reason'] ?? null);
        return redirect()->route('quotations.draft', $draft->id);
    }

    public function duplicate(QuotationRevision $revision, QuotationDraftService $drafts): RedirectResponse
    {
        $draft = $drafts->duplicate(auth()->user(), $revision);
        return redirect()->route('quotations.draft', $draft->id)->with('status', 'Quotation duplicated as a new working draft.');
    }

    public function duplicateDraft(int $draftId, QuotationDraftService $drafts): RedirectResponse
    {
        $source = QuotationDraft::query()->whereNull('committed_revision_id')->findOrFail($draftId);
        $draft = $drafts->duplicateDraft(auth()->user(), $source);
        return redirect()->route('quotations.draft', $draft->id)->with('status', 'Working draft duplicated.');
    }

    public function submit(QuotationRevision $revision, QuotationWorkflowService $workflow): RedirectResponse
    {
        $workflow->submitForReview(auth()->user(), $revision);
        return back()->with('status', 'Quotation submitted for review.');
    }

    public function approve(Request $request, QuotationRevision $revision, QuotationWorkflowService $workflow): RedirectResponse
    {
        $data = $request->validate(['comment' => ['nullable', 'string', 'max:2000']]);
        $workflow->approve(auth()->user(), $revision, $data['comment'] ?? null);
        return back()->with('status', 'Quotation approved.');
    }

    public function returnForCorrection(Request $request, QuotationRevision $revision, QuotationWorkflowService $workflow): RedirectResponse
    {
        $data = $request->validate(['comment' => ['required', 'string', 'max:2000']]);
        $workflow->returnForCorrection(auth()->user(), $revision, $data['comment']);
        return back()->with('status', 'Quotation returned for correction.');
    }

    public function markPoReceived(QuotationRevision $revision, QuotationWorkflowService $workflow, \App\Services\ModuleConfigurationService $modules): RedirectResponse
    {
        if ($modules->isEnabled('purchase_orders')) {
            abort_unless(auth()->user()->hasPermission('add_po_details'), 403);
            return redirect()->route('quotations.purchase-orders.create', $revision);
        }
        $workflow->markPoReceived(auth()->user(), $revision);
        return back()->with('status', 'Quotation status updated to PO Received.');
    }

    public function pdf(QuotationRevision $revision, QuotationAccessService $access): Response
    {
        abort_unless(auth()->user()->hasPermission('quotations.download'), 403);
        $access->assertMayView(auth()->user(), $revision);
        abort_if($revision->committed_at === null, 404);
        abort_unless(in_array($revision->review_status, ['approved', 'po_received'], true), 403, 'Only approved quotations can be downloaded.');
        $revision->load(['family', 'preparer', 'reviewer', 'lines.customValues.column', 'customColumns']);
        $this->hydrateExportImages($revision);
        $export = app(QuotationExportPresenter::class)->present($revision);
        $pdf = Pdf::loadView('quotations.pdf', ['revision' => $revision, 'export' => $export])->setPaper('a4', $revision->customColumns->count() > 3 ? 'landscape' : 'portrait');
        $pdf->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
        if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record('quotation.pdf_downloaded', $revision, [], [], ['format' => 'pdf']);
        $filename = str_replace(['/', '\\'], '-', $revision->family->quotation_number.'-R'.$revision->revision_number).'.pdf';
        return $this->downloadRenderedPdf($pdf, $filename);
    }

    public function download(QuotationRevision $revision, string $format, QuotationAccessService $access): Response
    {
        abort_unless(auth()->user()->hasPermission('quotations.download'), 403);
        $access->assertMayView(auth()->user(), $revision);
        abort_if($revision->committed_at === null, 404);
        abort_unless(in_array($revision->review_status, ['approved', 'po_received'], true), 403, 'Only approved quotations can be downloaded.');
        abort_unless(in_array($format, ['doc', 'xlsx', 'pdf'], true), 404);
        if ($format === 'pdf') return $this->pdf($revision, $access);

        $revision->load(['family', 'client', 'preparer', 'reviewer', 'lines.customValues.column', 'customColumns']);
        $this->hydrateExportImages($revision);
        $export = app(QuotationExportPresenter::class)->present($revision);
        $baseName = str_replace(['/', '\\'], '-', $revision->family->quotation_number.'-R'.$revision->revision_number);
        if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record('quotation.downloaded', $revision, [], [], ['format' => $format]);
        if ($format === 'doc') {
            return response()->streamDownload(
                fn () => print(view('quotations.doc', ['revision' => $revision, 'export' => $export])->render()),
                $baseName.'.doc',
                ['Content-Type' => 'application/msword; charset=UTF-8'],
            );
        }

        $spreadsheet = app(QuotationSpreadsheetExporter::class)->make($revision, $export);
        return response()->streamDownload(function () use ($spreadsheet): void {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $baseName.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function image(QuotationRevision $revision, QuotationCustomValue $value, QuotationAccessService $access): Response
    {
        abort_unless(auth()->user()->hasPermission('quotations.download'), 403);
        $access->assertMayView(auth()->user(), $revision);
        abort_unless((int) $value->line->quotation_revision_id === (int) $revision->id && $value->private_image_path, 404);
        abort_unless(Storage::disk('local')->exists($value->private_image_path), 404);
        if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record('quotation.custom_image_downloaded', $revision, [], [], ['format' => 'image']);
        return Storage::disk('local')->response($value->private_image_path);
    }

    private function hydrateExportImages(QuotationRevision $revision): void
    {
        foreach ($revision->lines as $line) {
            foreach ($line->customValues as $value) {
                if ($value->private_image_path && Storage::disk('local')->exists($value->private_image_path)) {
                    $extension = strtolower(pathinfo($value->private_image_path, PATHINFO_EXTENSION));
                    $mime = match ($extension) { 'png' => 'image/png', 'webp' => 'image/webp', default => 'image/jpeg' };
                    $value->setAttribute('image_data_uri', 'data:'.$mime.';base64,'.base64_encode(Storage::disk('local')->get($value->private_image_path)));
                }
                if ($value->exists && $value->getKey() && $value->private_image_path && Storage::disk('local')->exists($value->private_image_path)) {
                    $value->setAttribute('image_url', route('quotations.image', [$revision->getKey(), $value->getKey()]));
                }
            }
        }
    }

    private function downloadRenderedPdf(\Barryvdh\DomPDF\PDF $pdf, string $filename): Response
    {
        $this->stampRenderedPdf($pdf);

        $response = $pdf->download($filename);
        $response->headers->set('Cache-Control', 'private, no-store, no-cache, must-revalidate');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');

        return $response;
    }

    private function stampRenderedPdf(\Barryvdh\DomPDF\PDF $pdf): void
    {
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $fontMetrics = $dompdf->getFontMetrics();
        $font = $fontMetrics->getFont('DejaVu Sans', 'normal');
        $fontSize = 8.5;
        $rightMargin = 18 * 72 / 25.4;
        $text = 'Page {PAGE_NUM} of {PAGE_COUNT}';
        $textWidth = $fontMetrics->getTextWidth('Page 999 of 999', $font, $fontSize);
        $canvas->page_text(
            $canvas->get_width() - $rightMargin - $textWidth,
            $canvas->get_height() - 36,
            $text,
            $font,
            $fontSize,
            [0.39, 0.45, 0.55],
        );

    }
}

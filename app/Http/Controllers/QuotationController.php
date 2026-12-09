<?php

namespace App\Http\Controllers;

use App\Models\QuotationCustomValue;
use App\Models\QuotationDraft;
use App\Models\QuotationFamilyMember;
use App\Models\QuotationRevision;
use App\Models\User;
use App\Services\QuotationAccessService;
use App\Services\QuotationDraftService;
use App\Services\QuotationWorkflowService;
use App\Support\TablePagination;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class QuotationController extends Controller
{
    public function index(Request $request): Response
    {
        $request->validate(['status' => ['nullable', 'in:Prepared,Submitted,Negotiating,PO Received,Other'], 'q' => ['nullable', 'string', 'max:200']]);
        $user = auth()->user();
        $hasShareTable = Schema::hasTable('quotation_family_members');
        abort_unless($user->hasPermission('quotations.view_all') || $user->hasPermission('quotations.view_own') || ($hasShareTable && QuotationFamilyMember::query()->where('user_id', $user->id)->exists()), 403);
        $query = QuotationRevision::query()->with(['family', 'client', 'preparer'])->whereNotNull('committed_at');
        if (! $user->hasPermission('quotations.view_all')) {
            $query->where(function ($scope) use ($user, $hasShareTable): void {
                if ($user->hasPermission('quotations.view_own')) $scope->whereHas('family', fn ($family) => $family->where('created_by', $user->id));
                if ($hasShareTable) {
                    $sharedFamilyIds = QuotationFamilyMember::query()->select('quotation_family_id')->where('user_id', $user->id);
                    $scope->orWhereIn('quotation_family_id', $sharedFamilyIds);
                }
            });
        }
        if ($request->filled('q')) {
            $term = trim((string) $request->query('q'));
            $query->where(fn ($q) => $q->where('subject', 'like', '%'.$term.'%')
                ->orWhereHas('family', fn ($family) => $family->where('quotation_number', 'like', '%'.$term.'%'))
                ->orWhereHas('client', fn ($client) => $client->where('company_name', 'like', '%'.$term.'%')));
        }
        if ($request->filled('status')) $query->where('commercial_status', $request->query('status'));
        return response()->view('quotations.index', ['mode' => 'saved', 'records' => $query->orderByDesc('committed_at')->paginate(TablePagination::fromRequest($request))->withQueryString()]);
    }

    public function drafts(Request $request): Response
    {
        if (! auth()->user()->hasPermission('quotations.view_own') && ! auth()->user()->hasPermission('quotations.view_all')
            && ! auth()->user()->hasPermission('quotations.edit_own') && ! auth()->user()->hasPermission('quotations.edit_all')) abort(403);
        $user = auth()->user();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'owner' => ['nullable', 'in:mine,all'],
            'client' => ['nullable', 'in:selected,missing'],
            'saved' => ['nullable', 'in:7,30,90,all'],
        ]);
        $query = QuotationDraft::query()->with(['client', 'creator', 'family', 'sourceRevision.family'])->whereNull('committed_revision_id');
        $ownerFilter = $filters['owner'] ?? 'mine';
        if (! $user->hasPermission('quotations.edit_all') || $ownerFilter !== 'all') $query->where('created_by', $user->id);
        if (filled($filters['q'] ?? null)) {
            $term = trim($filters['q']);
            $query->where(function ($query) use ($term): void {
                $query->whereHas('family', fn ($family) => $family->where('quotation_number', 'like', '%'.$term.'%'))
                    ->orWhereHas('sourceRevision.family', fn ($family) => $family->where('quotation_number', 'like', '%'.$term.'%'))
                    ->orWhereHas('client', fn ($client) => $client->where('company_name', 'like', '%'.$term.'%'))
                    ->orWhere('payload->subject', 'like', '%'.$term.'%')
                    ->orWhere('payload->project_name', 'like', '%'.$term.'%');
            });
        }
        if (($filters['client'] ?? null) === 'selected') $query->whereNotNull('client_id');
        if (($filters['client'] ?? null) === 'missing') $query->whereNull('client_id');
        if (in_array($filters['saved'] ?? null, ['7', '30', '90'], true)) $query->where('updated_at', '>=', now()->subDays((int) $filters['saved']));

        $records = $query->latest('updated_at')->paginate(TablePagination::fromRequest($request))->withQueryString();
        $records->load(['family', 'sourceRevision.family']);

        return response()->view('quotations.index', ['mode' => 'drafts', 'records' => $records]);
    }

    public function deleteDraft(int $draftId, QuotationAccessService $access): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('quotations.drafts.delete'), 403);
        $draft = QuotationDraft::query()->whereNull('committed_revision_id')->findOrFail($draftId);
        $access->assertMayEditDraft(auth()->user(), $draft);
        $this->deleteDraftRecords(collect([$draft]));
        if ((int) session('quotation.last_opened_draft_id') === $draft->id) session()->forget('quotation.last_opened_draft_id');
        return back()->with('status', 'Working draft deleted.');
    }

    public function deleteDrafts(Request $request, QuotationAccessService $access): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('quotations.drafts.delete'), 403);
        $ids = $request->validate(['draft_ids' => ['required', 'array', 'min:1', 'max:100'], 'draft_ids.*' => ['required', 'integer', 'distinct']])['draft_ids'];
        $drafts = QuotationDraft::query()->whereNull('committed_revision_id')->whereIn('id', $ids)->get();
        abort_unless($drafts->count() === count($ids), 404);
        foreach ($drafts as $draft) $access->assertMayEditDraft(auth()->user(), $draft);
        $this->deleteDraftRecords($drafts);
        if (in_array((int) session('quotation.last_opened_draft_id'), $drafts->modelKeys(), true)) session()->forget('quotation.last_opened_draft_id');
        return back()->with('status', count($ids).' working draft(s) deleted.');
    }

    private function deleteDraftRecords(\Illuminate\Support\Collection $drafts): void
    {
        $paths = [];
        foreach ($drafts as $draft) {
            foreach (($draft->payload['lines'] ?? []) as $line) {
                foreach (($line['custom_images'] ?? []) as $path) {
                    if (is_string($path) && str_starts_with($path, 'private/quotation-drafts/'.$draft->id.'/')) $paths[] = $path;
                }
            }
        }
        \Illuminate\Support\Facades\DB::transaction(fn () => QuotationDraft::query()->whereIn('id', $drafts->modelKeys())->whereNull('committed_revision_id')->delete());
        Storage::disk('local')->delete(array_values(array_unique($paths)));
    }

    public function show(QuotationRevision $revision, QuotationAccessService $access): Response
    {
        $access->assertMayView(auth()->user(), $revision);
        abort_if($revision->committed_at === null, 404);
        $revision->load(['family', 'client', 'preparer', 'reviewer', 'lines.customValues.column', 'customColumns', 'history.actor']);
        if (Schema::hasTable('quotation_family_members')) $revision->family->setRelation('members', $revision->family->members()->with('user')->get());
        else $revision->family->setRelation('members', collect());
        $user = auth()->user();
        $canManageMembers = $access->mayManageMembers($user, (int) $revision->quotation_family_id);
        return response()->view('quotations.show', [
            'revision' => $revision,
            'canManageMembers' => $canManageMembers,
            'canEditRevision' => $access->mayEditRevision($user, $revision),
            'hasViewOnlyShare' => $revision->family->members->contains(fn ($member) => (int) $member->user_id === (int) $user->id && $member->access_level === 'view'),
            'teamMembers' => $canManageMembers ? User::query()->where('status', 'active')
                ->whereNotIn('id', array_values(array_unique([$user->id, (int) $revision->family->created_by])))
                ->where(fn ($query) => $query->where('local_admin', true)->orWhere(fn ($entra) => $entra->whereNotNull('entra_tenant_id')->whereNotNull('entra_object_id')))
                ->orderBy('name')->get(['id', 'name', 'email']) : collect(),
        ]);
    }

    public function draftPdf(QuotationRevision $revision, QuotationAccessService $access): Response
    {
        abort_unless(auth()->user()->hasPermission('quotations.download'), 403);
        $access->assertMayView(auth()->user(), $revision);
        abort_if($revision->committed_at === null, 404);
        $revision->load(['family', 'lines.customValues.column', 'customColumns']);
        $this->hydratePdfImages($revision);
        $pdf = Pdf::loadView('quotations.pdf', ['revision' => $revision, 'isDraftDownload' => true])->setPaper('a4', 'portrait');
        $pdf->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
        app(\App\Services\AuditLogger::class)->record('quotation.draft_pdf_downloaded', $revision, [], [], ['format' => 'pdf']);
        $filename = str_replace(['/', '\\'], '-', $revision->family->quotation_number.'-R'.$revision->revision_number).'-DRAFT.pdf';
        return $pdf->download($filename);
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

    public function commercialStatus(Request $request, QuotationRevision $revision, QuotationWorkflowService $workflow): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'in:Prepared,Submitted,Negotiating,Other'], 'remark' => ['nullable', 'string', 'max:2000']]);
        $workflow->changeCommercialStatus(auth()->user(), $revision, $data['status'], $data['remark'] ?? null);
        return back()->with('status', 'Commercial status updated.');
    }

    public function pdf(QuotationRevision $revision, QuotationAccessService $access): Response
    {
        abort_unless(auth()->user()->hasPermission('quotations.download'), 403);
        $access->assertMayView(auth()->user(), $revision);
        abort_if($revision->committed_at === null, 404);
        abort_unless($revision->review_status === 'approved', 403, 'Only approved quotations can be downloaded.');
        $revision->load(['family', 'lines.customValues.column', 'customColumns']);
        $this->hydratePdfImages($revision);
        $pdf = Pdf::loadView('quotations.pdf', ['revision' => $revision])->setPaper('a4', 'portrait');
        $pdf->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
        if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record('quotation.pdf_downloaded', $revision, [], [], ['format' => 'pdf']);
        $filename = str_replace(['/', '\\'], '-', $revision->family->quotation_number.'-R'.$revision->revision_number).'.pdf';
        return $pdf->download($filename);
    }

    public function download(QuotationRevision $revision, string $format, QuotationAccessService $access): Response
    {
        abort_unless(auth()->user()->hasPermission('quotations.download'), 403);
        $access->assertMayView(auth()->user(), $revision);
        abort_if($revision->committed_at === null, 404);
        abort_unless($revision->review_status === 'approved', 403, 'Only approved quotations can be downloaded.');
        abort_unless(in_array($format, ['doc', 'xlsx', 'pdf'], true), 404);
        if ($format === 'pdf') return $this->pdf($revision, $access);

        $revision->load(['family', 'client', 'lines.customValues.column', 'customColumns']);
        $baseName = str_replace(['/', '\\'], '-', $revision->family->quotation_number.'-R'.$revision->revision_number);
        if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record('quotation.downloaded', $revision, [], [], ['format' => $format]);
        if ($format === 'doc') {
            return response()->streamDownload(
                fn () => print(view('quotations.doc', ['revision' => $revision])->render()),
                $baseName.'.doc',
                ['Content-Type' => 'application/msword; charset=UTF-8'],
            );
        }

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Quotation');
        $metadata = [
            ['Quotation', $revision->family->quotation_number.'-R'.$revision->revision_number],
            ['Client', $revision->client_snapshot['company_name'] ?? ''],
            ['Project', $revision->project_name ?? ''],
            ['Subject', $revision->subject ?? ''],
            ['Date', $revision->quotation_date?->format('Y-m-d') ?? ''],
            [],
        ];
        $headings = ['#', 'Item / specification', 'Unit', 'Quantity', 'Rate', 'Amount'];
        foreach ($revision->customColumns as $column) $headings[] = $column->label;
        $rows = [...$metadata, $headings];
        $lineNumber = 0;
        foreach ($revision->lines->groupBy(fn ($line) => $line->category_name ?: 'Uncategorized') as $category => $lines) {
            $rows[] = [$category.($lines->first()->category_description ? ' — '.$lines->first()->category_description : '')];
            foreach ($lines as $line) {
                $lineNumber++;
                $row = [$lineNumber, $line->title.($line->description ? "\n".$line->description : ''), $line->unit_name, $line->quantity, $line->selling_rate, $line->amount];
                foreach ($revision->customColumns as $column) {
                    $value = $line->customValues->firstWhere('quotation_custom_column_id', $column->id);
                    $row[] = $column->value_type === 'image' ? ($value?->private_image_path ? 'Private image attached' : '') : ($value?->text_value ?? '');
                }
                $rows[] = $row;
            }
        }
        $rows[] = [];
        $rows[] = ['Subtotal', $revision->subtotal];
        $rows[] = ['Tax '.$revision->tax_percent.'%', $revision->tax_amount];
        $rows[] = ['Grand total', $revision->grand_total];
        foreach ($rows as $rowIndex => $row) {
            foreach (array_values($row) as $columnIndex => $value) {
                $coordinate = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($columnIndex + 1).($rowIndex + 1);
                $sheet->setCellValueExplicit($coordinate, (string) ($value ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
        }
        $sheet->getStyle('A7:'.$sheet->getHighestColumn().'7')->getFont()->setBold(true);
        for ($columnIndex = 1; $columnIndex <= \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestColumn()); $columnIndex++) $sheet->getColumnDimensionByColumn($columnIndex)->setAutoSize(true);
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

    private function hydratePdfImages(QuotationRevision $revision): void
    {
        foreach ($revision->lines as $line) {
            foreach ($line->customValues as $value) {
                if ($value->private_image_path && Storage::disk('local')->exists($value->private_image_path)) {
                    $extension = strtolower(pathinfo($value->private_image_path, PATHINFO_EXTENSION));
                    $mime = match ($extension) { 'png' => 'image/png', 'webp' => 'image/webp', default => 'image/jpeg' };
                    $value->setAttribute('image_data_uri', 'data:'.$mime.';base64,'.base64_encode(Storage::disk('local')->get($value->private_image_path)));
                }
            }
        }
    }
}

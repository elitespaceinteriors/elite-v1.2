<?php

namespace App\Http\Controllers;

use App\Models\QuotationCustomValue;
use App\Models\QuotationDraft;
use App\Models\QuotationRevision;
use App\Services\QuotationAccessService;
use App\Services\QuotationDraftService;
use App\Services\QuotationWorkflowService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class QuotationController extends Controller
{
    public function index(Request $request): Response
    {
        $request->validate(['status' => ['nullable', 'in:Prepared,Submitted,Negotiating,PO Received,Other'], 'q' => ['nullable', 'string', 'max:200']]);
        $user = auth()->user();
        abort_unless($user->hasPermission('quotations.view_all') || $user->hasPermission('quotations.view_own'), 403);
        $query = QuotationRevision::query()->with(['family', 'client', 'preparer'])->whereNotNull('committed_at');
        if (! $user->hasPermission('quotations.view_all')) $query->where('prepared_by', $user->id);
        if ($request->filled('q')) {
            $term = trim((string) $request->query('q'));
            $query->where(fn ($q) => $q->where('subject', 'like', '%'.$term.'%')
                ->orWhereHas('family', fn ($family) => $family->where('quotation_number', 'like', '%'.$term.'%'))
                ->orWhereHas('client', fn ($client) => $client->where('company_name', 'like', '%'.$term.'%')));
        }
        if ($request->filled('status')) $query->where('commercial_status', $request->query('status'));
        return response()->view('quotations.index', ['mode' => 'saved', 'records' => $query->orderByDesc('committed_at')->paginate(25)->withQueryString()]);
    }

    public function drafts(): Response
    {
        if (! auth()->user()->hasPermission('quotations.view_own') && ! auth()->user()->hasPermission('quotations.view_all')
            && ! auth()->user()->hasPermission('quotations.edit_own') && ! auth()->user()->hasPermission('quotations.edit_all')) abort(403);
        $user = auth()->user();
        $query = QuotationDraft::query()->with(['client', 'creator'])->whereNull('committed_revision_id');
        if (! $user->hasPermission('quotations.edit_all')) $query->where('created_by', $user->id);
        if (request()->filled('q')) {
            $term = trim((string) request()->query('q'));
            $query->whereHas('client', fn ($client) => $client->where('company_name', 'like', '%'.$term.'%'));
        }
        return response()->view('quotations.index', ['mode' => 'drafts', 'records' => $query->latest('updated_at')->paginate(25)->withQueryString()]);
    }

    public function show(QuotationRevision $revision, QuotationAccessService $access): Response
    {
        $access->assertMayView(auth()->user(), $revision);
        abort_if($revision->committed_at === null, 404);
        $revision->load(['family', 'client', 'preparer', 'reviewer', 'lines.customValues.column', 'customColumns', 'history.actor']);
        return response()->view('quotations.show', ['revision' => $revision]);
    }

    public function revise(Request $request, QuotationRevision $revision, QuotationDraftService $drafts): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $draft = $drafts->revise(auth()->user(), $revision, $data['reason'] ?? null);
        return redirect()->route('quotations.draft', $draft->id);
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
        $revision->load(['family', 'lines.customValues.column', 'customColumns']);
        foreach ($revision->lines as $line) {
            foreach ($line->customValues as $value) {
                if ($value->private_image_path && Storage::disk('local')->exists($value->private_image_path)) {
                    $extension = strtolower(pathinfo($value->private_image_path, PATHINFO_EXTENSION));
                    $mime = match ($extension) { 'png' => 'image/png', 'webp' => 'image/webp', default => 'image/jpeg' };
                    $value->setAttribute('image_data_uri', 'data:'.$mime.';base64,'.base64_encode(Storage::disk('local')->get($value->private_image_path)));
                }
            }
        }
        $pdf = Pdf::loadView('quotations.pdf', ['revision' => $revision])->setPaper('a4', 'portrait');
        $pdf->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
        if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record('quotation.pdf_downloaded', $revision, [], [], ['format' => 'pdf']);
        $filename = str_replace(['/', '\\'], '-', $revision->family->quotation_number.'-R'.$revision->revision_number).'.pdf';
        return $pdf->download($filename);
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
}

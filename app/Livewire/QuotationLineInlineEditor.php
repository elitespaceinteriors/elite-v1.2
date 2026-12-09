<?php

namespace App\Livewire;

use App\Models\QuotationDraft;
use App\Models\QuotationRevision;
use App\Services\QuotationAccessService;
use App\Services\QuotationDraftService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class QuotationLineInlineEditor extends Component
{
    #[Locked]
    public int $revisionId;
    public bool $editing = false;
    public array $lines = [];

    public function mount(QuotationRevision $revision): void
    {
        app(QuotationAccessService::class)->assertMayView(auth()->user(), $revision);
        $this->revisionId = $revision->id;
        $this->loadLines($revision);
    }

    public function startEditing(): void
    {
        $revision = QuotationRevision::query()->with('lines')->findOrFail($this->revisionId);
        app(QuotationAccessService::class)->assertMayEditRevision(auth()->user(), $revision);
        $this->loadLines($revision);
        $this->editing = true;
    }

    public function cancelEditing(): void
    {
        $revision = QuotationRevision::query()->findOrFail($this->revisionId);
        app(QuotationAccessService::class)->assertMayEditRevision(auth()->user(), $revision);
        $this->editing = false;
        $this->resetValidation();
        $this->loadLines(QuotationRevision::query()->with('lines')->findOrFail($this->revisionId));
    }

    public function saveAsRevision(QuotationDraftService $drafts): mixed
    {
        $revision = QuotationRevision::query()->with(['family', 'lines'])->findOrFail($this->revisionId);
        app(QuotationAccessService::class)->assertMayEditRevision(auth()->user(), $revision);
        $data = $this->validate([
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.source_line_id' => ['required', 'integer'],
            'lines.*.title' => ['required', 'string', 'max:240'],
            'lines.*.description' => ['nullable', 'string', 'max:10000'],
            'lines.*.unit_name' => ['nullable', 'string', 'max:40'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'lines.*.selling_rate' => ['required', 'numeric', 'gte:0', 'decimal:0,2'],
        ]);
        $expectedIds = $revision->lines->pluck('id')->map(fn ($id): int => (int) $id)->sort()->values()->all();
        $submittedIds = collect($data['lines'])->pluck('source_line_id')->map(fn ($id): int => (int) $id)->sort()->values()->all();
        if ($expectedIds !== $submittedIds) {
            throw ValidationException::withMessages(['lines' => 'The quotation lines changed. Reload this page before preparing an edit.']);
        }
        try {
            $draft = $drafts->revise(auth()->user(), $revision, 'Inline quotation line edit');
            $payload = $draft->payload;
            $edits = collect($data['lines'])->keyBy(fn (array $line) => (int) $line['source_line_id']);
            foreach ($payload['lines'] as &$line) {
                $edited = $edits->get((int) ($line['source_line_id'] ?? 0));
                if (! $edited) continue;
                foreach (['title', 'description', 'unit_name', 'quantity', 'selling_rate'] as $field) $line[$field] = $edited[$field] ?? null;
            }
            unset($line);
            $saved = $drafts->save(auth()->user(), $draft, $draft->lock_version, $payload);
            session(['quotation.last_opened_draft_id' => $saved->id]);
            return $this->redirect(route('quotations.draft', $saved), navigate: true);
        } catch (ValidationException $exception) {
            $this->dispatch('application-toast', message: collect($exception->errors())->flatten()->first() ?? 'The quotation revision could not be prepared.', tone: 'error');
            return null;
        } catch (AuthorizationException $exception) {
            $this->dispatch('application-toast', message: $exception->getMessage(), tone: 'error');
            return null;
        }
    }

    public function render(): mixed
    {
        $revision = QuotationRevision::query()->with('lines')->findOrFail($this->revisionId);
        app(QuotationAccessService::class)->assertMayView(auth()->user(), $revision);
        return view('livewire.quotation-line-inline-editor', [
            'revision' => $revision,
            'canEdit' => app(QuotationAccessService::class)->mayEditRevision(auth()->user(), $revision),
        ]);
    }

    private function loadLines(QuotationRevision $revision): void
    {
        $this->lines = $revision->lines->map(fn ($line): array => [
            'source_line_id' => $line->id,
            'title' => $line->title,
            'description' => $line->description,
            'unit_name' => $line->unit_name,
            'quantity' => (string) $line->quantity,
            'selling_rate' => (string) $line->selling_rate,
        ])->all();
    }
}

<?php

namespace App\Livewire;

use App\Livewire\Concerns\MarketingScreen;
use App\Models\MarketingContact;
use App\Models\MarketingList;
use App\Models\MarketingRecipient;
use App\Models\MarketingSuppression;
use App\Services\AuditLogger;
use App\Services\CsvTransferService;
use App\Services\DataTransferWizardService;
use App\Services\MarketingContactService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class MarketingContactList extends Component
{
    use MarketingScreen, WithFileUploads, WithPagination;

    private const PERMISSION = 'marketing.contacts.view';

    #[Locked]
    public int $listId;
    public string $search = '';
    public string $status = '';
    public $upload = null;
    /** @var array{headers?:list<string>,rows?:list<list<?string>>,total?:int} */
    #[Locked]
    public array $preview = [];
    public string $phoneColumn = '';
    public string $emailColumn = '';
    #[Locked]
    public ?int $editingId = null;
    public bool $editing = false;
    public string $phone = '';
    public string $email = '';
    /** @var array<int, string> */
    public array $values = [];

    public function mount(int $list): void
    {
        $this->listId = MarketingList::query()->findOrFail($list)->id;
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) $this->resetPage();
    }

    public function updatedUpload(DataTransferWizardService $reader): void
    {
        Gate::authorize('marketing.contacts.manage');
        $this->preview = [];
        $this->validate(['upload' => ['required', 'file', 'max:10240', 'extensions:csv,xlsx']]);
        $file = $this->read($reader);
        $this->preview = ['headers' => $file['headers'], 'rows' => array_slice($file['rows'], 0, 5), 'total' => $file['total']];
        $this->phoneColumn = MarketingContactService::guessColumn($file['headers'], '/phone|mobile|whats ?app|contact ?(no|number)|^number$/i');
        $this->emailColumn = MarketingContactService::guessColumn($file['headers'], '/e-?mail/i');
    }

    public function import(DataTransferWizardService $reader, MarketingContactService $contacts): void
    {
        Gate::authorize('marketing.contacts.manage');
        $this->validate(['upload' => ['required', 'file', 'max:10240', 'extensions:csv,xlsx']]);
        $result = $contacts->import($this->list(), $this->read($reader), $this->phoneColumn, $this->emailColumn);
        $this->cancelImport();
        $this->resetPage();
        $this->tell(number_format($result['added']).' added.'.($result['rejected'] ? ' '.number_format($result['rejected']).' rows were not added. Download the error report for details.' : ''), $result['rejected'] ? 'warning' : 'success');
    }

    public function cancelImport(): void
    {
        $this->reset(['upload', 'preview', 'phoneColumn', 'emailColumn']);
        $this->resetValidation();
    }

    public function edit(?int $id = null): void
    {
        Gate::authorize('marketing.contacts.manage');
        $contact = $id ? $this->list()->contacts()->findOrFail($id) : null;
        $this->resetValidation();
        $this->editingId = $contact?->id;
        $this->phone = (string) $contact?->phone;
        $this->email = (string) $contact?->email;
        $this->values = array_map(fn (string $column): string => (string) ($contact?->fields[$column] ?? ''), $this->list()->columns ?? []);
        $this->editing = true;
    }

    public function saveContact(MarketingContactService $contacts): void
    {
        $list = $this->list();
        $fields = [];
        foreach ($list->columns ?? [] as $index => $column) $fields[$column] = (string) ($this->values[$index] ?? '');
        $contacts->save($list, $this->editingId, $this->phone, $this->email, $fields);
        $this->editing = false;
        $this->tell('Contact saved.');
    }

    public function deleteContact(int $id, AuditLogger $audit): void
    {
        Gate::authorize('marketing.contacts.manage');
        $contact = $this->list()->contacts()->findOrFail($id);
        $contact->delete();
        $audit->record('marketing.contact_deleted', $contact);
        $this->tell('Contact deleted.');
    }

    public function export(CsvTransferService $csv, AuditLogger $audit)
    {
        Gate::authorize('marketing.contacts.export');
        $list = $this->list();
        $columns = $list->columns ?? [];
        $audit->record('marketing.contacts_exported', $list, [], [], ['status' => $this->status ?: 'all']);
        $rows = (function () use ($columns) {
            foreach ($this->contacts()->lazyById(500) as $contact) {
                yield [...array_map(fn (string $column): string => (string) ($contact->fields[$column] ?? ''), $columns), $contact->phone, $contact->email,
                    $contact->latestRecipient ? MarketingRecipient::STATUSES[$contact->latestRecipient->status] : 'Not sent yet'];
            }
        })();

        return $csv->download('contacts-'.$list->id.'.csv', [...$columns, 'Checked phone', 'Checked email', 'Latest result'], $rows);
    }

    public function downloadErrors(CsvTransferService $csv)
    {
        Gate::authorize('marketing.contacts.manage');

        return $csv->download('import-errors-'.$this->listId.'.csv', ['Row', 'Problem'], array_map(fn (array $error): array => [$error['row'], $error['problem']], $this->list()->import_errors ?? []));
    }

    /** @return array{headers:list<string>,rows:list<list<?string>>,row_numbers:list<int>,total:int} */
    private function read(DataTransferWizardService $reader): array
    {
        return $reader->readImportFile($this->upload->getRealPath(), $this->upload->getClientOriginalExtension(), 1);
    }

    private function list(): MarketingList
    {
        return MarketingList::query()->findOrFail($this->listId);
    }

    private function contacts()
    {
        $term = '%'.addcslashes(trim($this->search), '%_\\').'%';

        return MarketingContact::query()->where('marketing_list_id', $this->listId)->with('latestRecipient')
            ->when(trim($this->search) !== '', fn ($query) => $query->where(fn ($query) => $query->where('phone', 'like', $term)->orWhere('email', 'like', $term)->orWhere('fields', 'like', $term)))
            ->when($this->status === 'none', fn ($query) => $query->doesntHave('latestRecipient'))
            ->when(array_key_exists($this->status, MarketingRecipient::STATUSES), fn ($query) => $query->whereHas('latestRecipient', fn ($query) => $query->where('status', $this->status)));
    }

    public function render()
    {
        $list = $this->list();
        $contacts = $this->contacts()->orderBy('id')->paginate(25);
        $addresses = $contacts->getCollection()->flatMap(fn (MarketingContact $contact): array => array_filter([$contact->phone, $contact->email]));

        return view('livewire.marketing-contact-list', [
            'list' => $list, 'contacts' => $contacts,
            'optedOut' => MarketingSuppression::query()->whereIn('address', $addresses)->pluck('address')->flip(),
            'shownColumns' => array_slice(array_values(array_diff($list->columns ?? [], [$list->phone_column, $list->email_column])), 0, 3),
        ])->layout('components.layouts.app', ['title' => $list->name]);
    }
}

<?php

namespace App\Livewire;

use App\Models\Client;
use App\Services\ClientDirectoryService;
use App\Services\ModuleConfigurationService;
use App\Support\TablePagination;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class ClientManager extends Component
{
    use WithPagination;

    public string $search = '';
    public string $status = 'active';
    #[\Livewire\Attributes\Url(as: 'per_page', except: 10)]
    public int $perPage = 10;
    public bool $editing = false;
    public ?int $editingId = null;
    public string $company_name = '';
    public string $billing_address = '';
    public string $site_address = '';
    public string $gstin = '';
    public string $internal_remarks = '';
    /** @var array<string, mixed> */
    public array $customValues = [];
    /** @var list<array{id:?int,name:string,email:string,phone:string,is_primary:bool,notes:string}> */
    public array $contacts = [];
    /** @var list<array{id:int,name:string,gstin:?string}> */
    public array $duplicateCandidates = [];
    public string $notice = '';

    public function updatedPerPage(): void
    {
        $this->perPage = TablePagination::normalize($this->perPage);
        $this->resetPage();
    }

    public function updatedSearch(): void { $this->resetPage(); }

    public function updatedStatus(): void { $this->resetPage(); }

    public function updatedCompanyName(ClientDirectoryService $directory): void
    {
        Gate::authorize('clients.view');
        $this->duplicateCandidates = mb_strlen(trim($this->company_name)) >= 3
            ? $directory->likelyDuplicates($this->company_name, $this->gstin ?: null, $this->editingId)
            : [];
    }

    public function updatedGstin(ClientDirectoryService $directory): void
    {
        Gate::authorize('clients.view');
        $this->duplicateCandidates = $this->company_name !== ''
            ? $directory->likelyDuplicates($this->company_name, $this->gstin ?: null, $this->editingId)
            : [];
    }

    public function create(): void
    {
        Gate::authorize('clients.manage');
        $this->resetForm();
        $this->editing = true;
    }

    public function edit(int $id, ModuleConfigurationService $configuration): void
    {
        Gate::authorize('clients.manage');
        $client = Client::with('contacts')->findOrFail($id);
        $this->editingId = $client->id;
        $this->company_name = $client->company_name;
        $this->billing_address = $client->billing_address ?? '';
        $this->site_address = $client->site_address ?? '';
        $this->gstin = $client->gstin ?? '';
        $this->internal_remarks = $client->internal_remarks ?? '';
        $visibleCustomFields = $configuration->fields('clients');
        $this->customValues = array_intersect_key($client->custom_fields ?? [], $visibleCustomFields);
        $this->contacts = $client->contacts->map(fn ($contact): array => [
            'id' => $contact->id, 'name' => $contact->name, 'email' => $contact->email ?? '',
            'phone' => $contact->phone ?? '', 'is_primary' => $contact->is_primary,
            'notes' => $contact->notes ?? '',
        ])->all();
        if ($this->contacts === []) $this->addContact();
        $this->editing = true;
    }

    public function addContact(): void
    {
        Gate::authorize('clients.manage');
        $this->contacts[] = ['id' => null, 'name' => '', 'email' => '', 'phone' => '', 'is_primary' => count($this->contacts) === 0, 'notes' => ''];
    }

    public function removeContact(int $index): void
    {
        Gate::authorize('clients.manage');
        unset($this->contacts[$index]);
        $this->contacts = array_values($this->contacts);
    }

    public function save(ClientDirectoryService $directory, ModuleConfigurationService $configuration): void
    {
        Gate::authorize('clients.manage');
        $this->gstin = mb_strtoupper(trim($this->gstin));
        $fieldDefinitions = $configuration->formFields('clients');
        $required = array_filter($fieldDefinitions, static fn (array $field): bool => $field['required']);
        $data = $this->validate([
            'company_name' => [isset($required['company_name']) ? 'required' : 'nullable', 'string', 'max:180'],
            'billing_address' => [isset($required['billing_address']) ? 'required' : 'nullable', 'string', 'max:4000'],
            'site_address' => [isset($required['site_address']) ? 'required' : 'nullable', 'string', 'max:4000'],
            'gstin' => [isset($required['gstin']) ? 'required' : 'nullable', 'string', 'regex:/^[0-9A-Z]{15}$/', Rule::unique('clients', 'gstin')->ignore($this->editingId)],
            'internal_remarks' => [isset($required['internal_remarks']) ? 'required' : 'nullable', 'string', 'max:5000'],
            'contacts' => ['array', 'max:20'],
            'contacts.*.id' => ['nullable', 'integer'],
            'contacts.*.name' => ['nullable', 'string', 'max:140'],
            'contacts.*.email' => ['nullable', 'email', 'max:254'],
            'contacts.*.phone' => ['nullable', 'string', 'max:40'],
            'contacts.*.is_primary' => ['boolean'],
            'contacts.*.notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $record = $this->editingId ? Client::findOrFail($this->editingId) : null;
        $customFields = $configuration->validatedValues('clients', $this->customValues, $record?->custom_fields ?? []);
        $attributes = collect($data)->only(['company_name', 'billing_address', 'site_address', 'gstin', 'internal_remarks'])->map(fn ($value) => $value === '' ? null : $value)->all();
        $attributes['custom_fields'] = $customFields;
        $contacts = collect($data['contacts'] ?? [])->filter(fn (array $contact): bool => filled($contact['name'] ?? null))->values()->all();
        $this->duplicateCandidates = $directory->likelyDuplicates($attributes['company_name'], $attributes['gstin'] ?? null, $record?->id);
        $directory->save($attributes, $contacts, $record);
        $this->notice = $record ? 'Client details saved. Existing quotation snapshots remain unchanged.' : 'Client created.';
        $this->editing = false;
        $this->resetForm();
    }

    public function deactivate(int $id, ClientDirectoryService $directory): void
    {
        $directory->deactivate(Client::findOrFail($id));
        $this->notice = 'Client marked inactive. Historical quotations are unchanged.';
    }

    public function render(): mixed
    {
        Gate::authorize('clients.view');
        $clients = Client::query()->withCount('contacts')->with('contacts')
            ->when($this->status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($this->status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when(trim($this->search) !== '', function ($query): void {
                $needle = '%'.trim($this->search).'%';
                $query->where(function ($where) use ($needle): void {
                    $where->where('company_name', 'like', $needle)->orWhere('gstin', 'like', $needle)
                        ->orWhereHas('contacts', fn ($contacts) => $contacts->where('name', 'like', $needle)->orWhere('email', 'like', $needle));
                });
            })->orderBy('company_name')->paginate(TablePagination::normalize($this->perPage));
        return view('livewire.client-manager', ['clients' => $clients, 'formFields' => app(ModuleConfigurationService::class)->formFields('clients')])->layout('components.layouts.app', ['title' => 'Clients']);
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'company_name', 'billing_address', 'site_address', 'gstin', 'internal_remarks', 'contacts', 'duplicateCandidates', 'customValues']);
    }
}

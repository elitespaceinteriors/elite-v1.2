<?php

namespace App\Livewire;

use App\Livewire\Concerns\MarketingScreen;
use App\Models\MarketingList;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

class MarketingContactLists extends Component
{
    use MarketingScreen, WithPagination;

    private const PERMISSION = 'marketing.contacts.view';

    public string $search = '';
    public bool $creating = false;
    public string $name = '';
    public string $channel = 'combined';
    public string $consentSource = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function create(AuditLogger $audit): void
    {
        Gate::authorize('marketing.contacts.manage');
        $values = $this->validate([
            'name' => ['required', 'string', 'max:150'], 'channel' => ['required', Rule::in(array_keys(MarketingList::CHANNELS))], 'consentSource' => ['required', 'string', 'min:5', 'max:500'],
        ], attributes: ['consentSource' => 'agreement']);
        $list = MarketingList::query()->create(['name' => trim($values['name']), 'channel' => $values['channel'], 'consent_source' => trim($values['consentSource']), 'created_by' => auth()->id()]);
        $audit->record('marketing.list_created', $list, [], $list->only(['name', 'channel', 'consent_source']));
        $this->redirectRoute('marketing.list', $list->id);
    }

    public function delete(int $id, AuditLogger $audit): void
    {
        Gate::authorize('marketing.contacts.manage');
        $list = MarketingList::query()->withCount('contacts')->findOrFail($id);
        $list->delete();
        $audit->record('marketing.list_deleted', $list, ['name' => $list->name, 'contacts' => $list->contacts_count]);
        $this->tell('List deleted.');
    }

    public function render()
    {
        return view('livewire.marketing-contact-lists', [
            'lists' => MarketingList::query()->withCount('contacts')->when(trim($this->search) !== '', fn ($query) => $query->where('name', 'like', '%'.addcslashes(trim($this->search), '%_\\').'%'))->latest('id')->paginate(10),
        ])->layout('components.layouts.app', ['title' => 'Contact lists']);
    }
}

<?php

namespace App\Services;

use App\Models\Client;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ClientDirectoryService
{
    /** @param array<string, mixed> $attributes @param list<array<string, mixed>> $contacts */
    public function save(array $attributes, array $contacts = [], ?Client $client = null): Client
    {
        abort_unless(auth()->user()?->hasPermission('clients.manage'), 403);
        $attributes['company_name'] = preg_replace('/\s+/', ' ', trim((string) $attributes['company_name']));
        if (filled($attributes['gstin'] ?? null)) $attributes['gstin'] = mb_strtoupper(trim($attributes['gstin']));

        return DB::transaction(function () use ($attributes, $contacts, $client): Client {
            $record = $client ? Client::with('contacts')->lockForUpdate()->findOrFail($client->id) : new Client();
            $before = $client ? $record->only(['company_name', 'billing_address', 'site_address', 'gstin', 'is_active']) : [];
            $record->fill($attributes);
            if (! $client) $record->created_by = auth()->id();
            $record->updated_by = auth()->id();
            $record->save();

            $hasPrimary = collect($contacts)->contains(fn (array $contact): bool => (bool) ($contact['is_primary'] ?? false));
            if ($hasPrimary) {
                $primarySeen = false;
                foreach ($contacts as &$contact) {
                    $contact['is_primary'] = (bool) ($contact['is_primary'] ?? false) && ! $primarySeen;
                    $primarySeen = $primarySeen || $contact['is_primary'];
                }
                unset($contact);
                $record->contacts()->update(['is_primary' => false]);
            }

            foreach ($contacts as $contact) {
                $contactId = $contact['id'] ?? null;
                unset($contact['id']);
                if ($contactId) {
                    $owned = $record->contacts()->whereKey($contactId)->first();
                    if (! $owned) {
                        throw ValidationException::withMessages(['contacts' => 'A selected contact does not belong to this client.']);
                    }
                    $owned->update($contact);
                } elseif (filled($contact['name'] ?? null)) {
                    $record->contacts()->create($contact);
                }
            }

            if (class_exists(AuditLogger::class)) {
                app(AuditLogger::class)->record($client ? 'client.updated' : 'client.created', $record, $before, $record->only(['company_name', 'billing_address', 'site_address', 'gstin', 'is_active']));
            }
            return $record->load('contacts');
        });
    }

    public function deactivate(Client $client): Client
    {
        abort_unless(auth()->user()?->hasPermission('clients.manage'), 403);
        return DB::transaction(function () use ($client): Client {
            $record = Client::query()->lockForUpdate()->findOrFail($client->id);
            $before = $record->is_active;
            $record->is_active = false;
            $record->updated_by = auth()->id();
            $record->save();
            if (class_exists(AuditLogger::class)) {
                app(AuditLogger::class)->record('client.deactivated', $record, ['is_active' => $before], ['is_active' => false]);
            }
            return $record;
        });
    }

    /** @return list<array{id:int,name:string,gstin:?string}> */
    public function likelyDuplicates(string $name, ?string $gstin = null, ?int $exceptId = null): array
    {
        $normalized = mb_strtolower(preg_replace('/\s+/', ' ', trim($name)) ?? trim($name));
        $query = Client::query()->select(['id', 'company_name', 'gstin'])->where(function ($matches) use ($normalized, $gstin): void {
            $matches->whereRaw('LOWER(TRIM(company_name)) = ?', [$normalized]);
            if ($gstin) $matches->orWhere('gstin', mb_strtoupper(trim($gstin)));
        });
        if ($exceptId) $query->where('id', '!=', $exceptId);
        return $query->limit(6)->get()->map(fn (Client $client): array => ['id' => $client->id, 'name' => $client->company_name, 'gstin' => $client->gstin])->all();
    }
}

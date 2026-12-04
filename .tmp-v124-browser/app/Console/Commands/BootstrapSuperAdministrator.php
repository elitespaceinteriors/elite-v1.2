<?php

namespace App\Console\Commands;

use App\Models\AuthenticationEvent;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BootstrapSuperAdministrator extends Command
{
    protected $signature = 'app:bootstrap-super-administrator {tenant_id} {object_id} {email} {name}';

    protected $description = 'Provision the first approved Entra-linked Super Administrator.';

    public function handle(): int
    {
        $tenant = strtolower((string) $this->argument('tenant_id'));
        $object = strtolower((string) $this->argument('object_id'));
        $allowlist = array_map('strtolower', config('services.microsoft.tenant_ids', []));

        $guid = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';
        if (! in_array($tenant, $allowlist, true) || ! preg_match($guid, $tenant) || ! preg_match($guid, $object)) {
            $this->components->error('The tenant and object IDs must be valid UUIDs and the tenant must be allowlisted.');
            return self::FAILURE;
        }

        $role = Role::query()->where('is_super_admin', true)->first();
        if (! $role) {
            $this->components->error('Run database seeders before bootstrapping the administrator.');
            return self::FAILURE;
        }

        try {
            DB::transaction(function () use ($tenant, $object, $role): void {
                $user = User::query()->firstOrNew(['entra_tenant_id' => $tenant, 'entra_object_id' => $object]);
                if ($user->exists && $user->status === 'disabled') {
                    throw ValidationException::withMessages(['account' => 'A disabled account cannot be reactivated through initial bootstrap.']);
                }

                $user->name = (string) $this->argument('name');
                $user->email = (string) $this->argument('email');
                $user->status = 'active';
                $user->save();
                $user->roles()->syncWithoutDetaching([$role->id => ['assigned_by' => $user->id]]);

                AuthenticationEvent::query()->create([
                    'user_id' => $user->id,
                    'event' => 'super_admin_bootstrap',
                    'tenant_id' => $tenant,
                    'correlation_id' => (string) Str::uuid(),
                    'created_at' => now(),
                ]);
            });
        } catch (ValidationException $exception) {
            $this->components->error($exception->getMessage());
            return self::FAILURE;
        }

        $this->components->info('Super Administrator provisioned for the immutable Entra identity.');
        return self::SUCCESS;
    }
}

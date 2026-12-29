<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use JsonException;

final class UtilityToolCatalog
{
    private const SETTING_KEY = 'utility_tools.catalog';

    /** @return Collection<int, array{id:string,label:string,url:string,icon:string,is_enabled:bool,sort_order:int}> */
    public function all(): Collection
    {
        $defaults = collect(config('utility-tools.defaults', []))
            ->values()
            ->map(fn (array $tool, int $index): array => ['id' => 'default-'.($index + 1), ...$tool]);
        if (! Schema::hasTable('system_settings')) {
            return $defaults;
        }

        $stored = SystemSetting::query()->where('key', self::SETTING_KEY)->value('value');
        if (! is_string($stored)) {
            return $defaults;
        }

        try {
            $decoded = json_decode($stored, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return collect();
        }

        if (! is_array($decoded) || ! array_is_list($decoded)) {
            return collect();
        }

        return collect($decoded)->filter(fn (mixed $tool): bool => is_array($tool)
            && isset($tool['id'], $tool['label'], $tool['url'], $tool['icon'])
            && is_string($tool['id']) && is_string($tool['label']) && is_string($tool['url']) && is_string($tool['icon'])
            && filter_var($tool['url'], FILTER_VALIDATE_URL) !== false
            && str_starts_with(strtolower($tool['url']), 'https://')
            && preg_match('/^[a-z][a-z0-9_]{1,59}$/', $tool['icon']) === 1
            && is_bool($tool['is_enabled'] ?? null)
            && is_numeric($tool['sort_order'] ?? null))
            ->values();
    }

    /** @return array{id:string,label:string,url:string,icon:string,is_enabled:bool,sort_order:int} */
    public function save(array $attributes, ?string $id = null): array
    {
        Gate::authorize('administration.system.manage');
        abort_unless(Schema::hasTable('system_settings'), 503, 'Application settings storage is not available yet.');
        $before = $this->all()->all();
        $tools = collect($before);
        $existing = $id === null ? null : $tools->firstWhere('id', $id);
        abort_if($id !== null && $existing === null, 404);
        $tool = [
            'id' => $id ?? bin2hex(random_bytes(8)),
            'label' => trim($attributes['label']),
            'url' => trim($attributes['url']),
            'icon' => trim($attributes['icon']),
            'is_enabled' => (bool) $attributes['is_enabled'],
            'sort_order' => (int) $attributes['sort_order'],
        ];
        $after = $id === null
            ? [...$before, $tool]
            : $tools->map(fn (array $row): array => $row['id'] === $id ? $tool : $row)->all();

        DB::transaction(function () use ($before, $after, $tool, $id): void {
            $setting = SystemSetting::query()->where('key', self::SETTING_KEY)->lockForUpdate()->first();
            $setting ??= new SystemSetting(['key' => self::SETTING_KEY]);
            $setting->fill([
                'value' => json_encode($after, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'value_type' => 'json',
                'is_encrypted' => false,
                'updated_by' => auth()->id(),
            ])->save();
            app(AuditLogger::class)->record($id === null ? 'utility_tool.created' : 'utility_tool.updated', $setting, ['tools' => $before], ['tool' => $tool]);
        });

        return $tool;
    }

    public function remove(string $id): void
    {
        Gate::authorize('administration.system.manage');
        abort_unless(Schema::hasTable('system_settings'), 503, 'Application settings storage is not available yet.');
        DB::transaction(function () use ($id): void {
            $setting = SystemSetting::query()->where('key', self::SETTING_KEY)->lockForUpdate()->first();
            abort_if($setting === null, 404);
            $before = $this->all()->all();
            $tool = collect($before)->firstWhere('id', $id);
            abort_if($tool === null, 404);
            $after = collect($before)->reject(fn (array $row): bool => $row['id'] === $id)->values()->all();
            $setting->update([
                'value' => json_encode($after, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'updated_by' => auth()->id(),
            ]);
            app(AuditLogger::class)->record('utility_tool.deleted', $setting, ['tool' => $tool], []);
        });
    }

    /** @return Collection<int, array{id:string,label:string,url:string,icon:string,is_enabled:bool,sort_order:int}> */
    public function enabledForLauncher(): Collection
    {
        return $this->all()
            ->filter(fn (array $tool): bool => $tool['is_enabled'])
            ->sortBy([['sort_order', 'asc'], ['label', 'asc']])
            ->values();
    }

    /** @return Collection<int, array{id:string,label:string,url:string,icon:string,is_enabled:bool,sort_order:int}> */
    public function personalFor(User $user): Collection
    {
        abort_unless(auth()->id() === $user->getKey(), 403);
        if (! Schema::hasTable('system_settings')) {
            return collect();
        }

        $stored = SystemSetting::query()->where('key', $this->personalSettingKey($user))->value('value');
        return is_string($stored) ? $this->decodeTools($stored) : collect();
    }

    /** @param array{label:string,url:string,icon:string,is_enabled:bool} $attributes
     *  @return array{id:string,label:string,url:string,icon:string,is_enabled:bool,sort_order:int}
     */
    public function savePersonal(User $user, array $attributes, ?string $id = null): array
    {
        abort_unless(auth()->id() === $user->getKey(), 403);
        abort_unless(Schema::hasTable('system_settings'), 503, 'Application settings storage is not available yet.');

        return DB::transaction(function () use ($user, $attributes, $id): array {
            $setting = SystemSetting::query()->where('key', $this->personalSettingKey($user))->lockForUpdate()->first();
            $before = is_string($setting?->value) ? $this->decodeTools((string) $setting->value)->all() : [];
            $tools = collect($before);
            $existing = $id === null ? null : $tools->firstWhere('id', $id);
            abort_if($id !== null && $existing === null, 404);

            $tool = [
                'id' => $id ?? bin2hex(random_bytes(8)),
                'label' => trim($attributes['label']),
                'url' => trim($attributes['url']),
                'icon' => trim($attributes['icon']),
                'is_enabled' => (bool) $attributes['is_enabled'],
                'sort_order' => $existing['sort_order'] ?? ((int) ($tools->max('sort_order') ?? 0) + 10),
            ];
            $after = $id === null
                ? [...$before, $tool]
                : $tools->map(fn (array $row): array => $row['id'] === $id ? $tool : $row)->all();

            $setting ??= new SystemSetting(['key' => $this->personalSettingKey($user)]);
            $setting->fill([
                'value' => json_encode($after, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'value_type' => 'json',
                'is_encrypted' => false,
                'updated_by' => $user->getKey(),
            ])->save();
            app(AuditLogger::class)->record($id === null ? 'utility_tool.personal_created' : 'utility_tool.personal_updated', $setting, ['tools' => $before], ['tool' => $tool]);

            return $tool;
        });
    }

    public function removePersonal(User $user, string $id): void
    {
        abort_unless(auth()->id() === $user->getKey(), 403);
        abort_unless(Schema::hasTable('system_settings'), 503, 'Application settings storage is not available yet.');

        DB::transaction(function () use ($user, $id): void {
            $setting = SystemSetting::query()->where('key', $this->personalSettingKey($user))->lockForUpdate()->first();
            abort_if($setting === null, 404);
            $before = $this->decodeTools((string) $setting->value)->all();
            $tool = collect($before)->firstWhere('id', $id);
            abort_if($tool === null, 404);
            $after = collect($before)->reject(fn (array $row): bool => $row['id'] === $id)->values()->all();
            $setting->update([
                'value' => json_encode($after, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'updated_by' => $user->getKey(),
            ]);
            app(AuditLogger::class)->record('utility_tool.personal_deleted', $setting, ['tool' => $tool], []);
        });
    }

    private function personalSettingKey(User $user): string
    {
        return 'utility_tools.user.'.$user->getKey();
    }

    /** @return Collection<int, array{id:string,label:string,url:string,icon:string,is_enabled:bool,sort_order:int}> */
    private function decodeTools(string $stored): Collection
    {
        try {
            $decoded = json_decode($stored, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return collect();
        }

        if (! is_array($decoded) || ! array_is_list($decoded)) {
            return collect();
        }

        return collect($decoded)->filter(fn (mixed $tool): bool => is_array($tool)
            && isset($tool['id'], $tool['label'], $tool['url'], $tool['icon'])
            && is_string($tool['id']) && is_string($tool['label']) && is_string($tool['url']) && is_string($tool['icon'])
            && filter_var($tool['url'], FILTER_VALIDATE_URL) !== false
            && str_starts_with(strtolower($tool['url']), 'https://')
            && preg_match('/^[a-z][a-z0-9_]{1,59}$/', $tool['icon']) === 1
            && is_bool($tool['is_enabled'] ?? null)
            && is_numeric($tool['sort_order'] ?? null))
            ->values();
    }
}

<?php

namespace App\Services;

use App\Models\SystemSetting;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class SettingsService
{
    private ?bool $settingsTableExists = null;

    /** @var array<string, SystemSetting|null> */
    private array $settingRows = [];

    public function settingsTableExists(): bool
    {
        if ($this->settingsTableExists === true) {
            return true;
        }

        $exists = Schema::hasTable('system_settings');
        if ($exists) {
            $this->settingsTableExists = true;
        }

        return $exists;
    }

    public function get(string $key): mixed
    {
        $definition = SettingsCatalog::definitions()[$key] ?? null;
        abort_if($definition === null, 404, 'Unknown setting.');

        $row = $this->settingRow($key);
        if ($row === null) {
            return $definition['default'];
        }
        if ($row->value === null) {
            return ($definition['secret'] ?? false) ? null : $definition['default'];
        }

        try {
            $value = $row->is_encrypted ? Crypt::decryptString((string) $row->value) : (string) $row->value;
        } catch (\Throwable) {
            return null;
        }

        return match ($definition['type']) {
            'boolean' => $value === '1',
            'integer' => (int) $value,
            'decimal' => $value,
            'secret', 'string', 'email', 'choice', 'textarea' => $value,
            default => null,
        };
    }

    public function hasSecret(string $key): bool
    {
        $definition = SettingsCatalog::definitions()[$key] ?? null;
        abort_if($definition === null || ! ($definition['secret'] ?? false), 404);

        $row = $this->settingRow($key);
        if (! $row || $row->value === null) {
            return false;
        }
        try {
            Crypt::decryptString((string) $row->value);
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function hasStoredSecret(string $key): bool
    {
        $definition = SettingsCatalog::definitions()[$key] ?? null;
        abort_if($definition === null || ! ($definition['secret'] ?? false), 404);
        $row = $this->settingRow($key);

        return $row !== null && $row->value !== null;
    }

    public function configurationFingerprint(string $service): string
    {
        $keys = match ($service) {
            'smtp' => ['email.host', 'email.port', 'email.username', 'email.password', 'email.encryption', 'email.timeout'],
            'redis' => ['redis.host', 'redis.port', 'redis.username', 'redis.password', 'redis.scheme', 'redis.database', 'redis.cache_database', 'redis.prefix', 'redis.timeout'],
            default => abort(404, 'Unknown diagnostic service.'),
        };
        $values = [];
        foreach ($keys as $key) {
            $values[$key] = $this->get($key);
        }

        return hash_hmac('sha256', (string) json_encode($values, JSON_UNESCAPED_SLASHES), (string) config('app.key'));
    }

    public function set(string $key, mixed $value): void
    {
        $definition = SettingsCatalog::definitions()[$key] ?? null;
        abort_if($definition === null, 404, 'Unknown setting.');
        $this->authorizeWrite($key);
        if (($definition['secret'] ?? false) && ($value === null || $value === '')) {
            return; // An empty secret field preserves the configured credential.
        }
        $previous = $this->get($key);
        $normalized = $this->normalize($key, $value, $definition);
        if (($definition['secret'] ?? false) && $previous === $normalized) {
            return;
        }
        $encrypted = (bool) ($definition['secret'] ?? false);
        $stored = $normalized === null ? null : (string) $normalized;
        if ($encrypted && $stored !== null) {
            $stored = Crypt::encryptString($stored);
        }

        DB::transaction(function () use ($key, $definition, $encrypted, $stored, $previous, $normalized): void {
            $setting = SystemSetting::query()->updateOrCreate(
                ['key' => $key],
                [
                    'value' => $stored,
                    'value_type' => $definition['type'],
                    'is_encrypted' => $encrypted,
                    'updated_by' => auth()->id(),
                ],
            );
            if (($definition['secret'] ?? false) === true) {
                app(AuditLogger::class)->record('system_setting.updated', $setting, ['configured' => $previous !== null && $previous !== ''], ['configured' => true], ['setting_key' => $key]);
            } elseif ($previous !== $normalized) {
                app(AuditLogger::class)->record('system_setting.updated', $setting, ['value' => $previous], ['value' => $normalized], ['setting_key' => $key]);
            }
        });
        $this->forget($key);
    }

    public function clearSecret(string $key): void
    {
        $definition = SettingsCatalog::definitions()[$key] ?? null;
        abort_if($definition === null || ! ($definition['secret'] ?? false), 404);
        $this->authorizeWrite($key);
        $setting = $this->settingRow($key);
        if (! $setting) {
            return;
        }
        DB::transaction(function () use ($setting, $key): void {
            $setting->update(['value' => null, 'updated_by' => auth()->id()]);
            app(AuditLogger::class)->record('system_setting.secret_cleared', $setting, ['configured' => true], ['configured' => false], ['setting_key' => $key]);
        });
        $this->forget($key);
    }

    public function reset(string $key): void
    {
        $definition = SettingsCatalog::definitions()[$key] ?? null;
        abort_if($definition === null, 404, 'Unknown setting.');
        $this->authorizeWrite($key);
        $row = $this->settingRow($key);
        if (! $row) {
            return;
        }

        $secret = (bool) ($definition['secret'] ?? false);
        $before = $secret ? ['configured' => $this->hasSecret($key)] : ['value' => $this->get($key)];
        DB::transaction(function () use ($row, $key, $secret, $before, $definition): void {
            $row->delete();
            $after = $secret ? ['configured' => false] : ['value' => $definition['default']];
            app(AuditLogger::class)->record('system_setting.reset', $row, $before, $after, ['setting_key' => $key]);
        });
        $this->forget($key);
    }

    private function settingRow(string $key): ?SystemSetting
    {
        if (array_key_exists($key, $this->settingRows)) {
            return $this->settingRows[$key];
        }

        return $this->settingRows[$key] = $this->settingsTableExists()
            ? SystemSetting::query()->where('key', $key)->first()
            : null;
    }

    private function forget(string $key): void
    {
        unset($this->settingRows[$key]);
    }

    /** @param array<string,mixed> $definition */
    private function normalize(string $key, mixed $value, array $definition): bool|int|string|null
    {
        $type = $definition['type'];
        if ($type === 'secret' && ($value === null || $value === '')) {
            return null;
        }

        if ($type === 'boolean') {
            if (! in_array($value, [true, false, 0, 1, '0', '1'], true)) {
                throw ValidationException::withMessages([$key => 'Choose a valid on or off value.']);
            }
            return filter_var($value, FILTER_VALIDATE_BOOL);
        }

        if ($type === 'integer') {
            $parsed = filter_var($value, FILTER_VALIDATE_INT);
            if ($parsed === false || $parsed < ($definition['minimum'] ?? PHP_INT_MIN) || $parsed > ($definition['maximum'] ?? PHP_INT_MAX)) {
                throw ValidationException::withMessages([$key => 'Enter a value in the allowed range.']);
            }
            return $parsed;
        }

        if ($type === 'decimal') {
            if (! is_string($value) && ! is_int($value)) {
                throw ValidationException::withMessages([$key => 'Enter a percentage from 0 to 100 with up to two decimal places.']);
            }
            $text = (string) $value;
            if (! preg_match('/^\d{1,3}(?:\.\d{1,2})?$/', $text)) {
                throw ValidationException::withMessages([$key => 'Enter a percentage from 0 to 100 with up to two decimal places.']);
            }
            $decimal = BigDecimal::of($text);
            if ($decimal->compareTo('0') < 0 || $decimal->compareTo('100') > 0) {
                throw ValidationException::withMessages([$key => 'Enter a percentage from 0 to 100 with up to two decimal places.']);
            }
            return (string) $decimal->toScale(2, RoundingMode::Unnecessary);
        }

        $text = trim((string) ($value ?? ''));
        if ($type === 'textarea') {
            if (str_contains($text, "\0")) {
                throw ValidationException::withMessages([$key => 'Null characters are not allowed in this setting.']);
            }

            return str_replace(["\r\n", "\r"], "\n", $text);
        }

        if (mb_strlen($text) > 500) {
            throw ValidationException::withMessages([$key => 'Keep this value under 500 characters.']);
        }
        if (strpbrk($text, "\r\n\0") !== false) {
            throw ValidationException::withMessages([$key => 'Line breaks and null characters are not allowed in this setting.']);
        }
        if ($type === 'email' && $text !== '' && filter_var($text, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages([$key => 'Enter a valid email address.']);
        }
        if ($type === 'choice' && ! array_key_exists($text, $definition['choices'] ?? [])) {
            throw ValidationException::withMessages([$key => 'Select one of the listed values.']);
        }

        return $text;
    }

    private function authorizeWrite(string $key): void
    {
        if (str_starts_with($key, 'company.')) {
            abort_unless(auth()->user()?->isSuperAdministrator(), 403);
            return;
        }

        $permission = match (true) {
            str_starts_with($key, 'email.') => 'administration.smtp.manage',
            str_starts_with($key, 'redis.') => 'administration.redis.manage',
            str_starts_with($key, 'marketing.') => 'marketing.settings.manage',
            default => 'administration.system.manage',
        };

        Gate::authorize($permission);
    }
}

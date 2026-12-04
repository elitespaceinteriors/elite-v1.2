<?php

namespace App\Services;

use Illuminate\Support\Facades\Schema;

/** Applies persisted mail settings at application/worker boot, never edits .env. */
final class RuntimeMailConfiguration
{
    public function __construct(private readonly HostAddressResolver $resolver) {}

    public function apply(): string
    {
        try {
            $hasSettings = Schema::hasTable('system_settings');
        } catch (\Throwable) {
            return 'deployment';
        }
        if (! $hasSettings) {
            config(['operations.mail_status' => 'deployment']);
            return 'deployment';
        }

        try {
            $settings = app(SettingsService::class);
            if (! $settings->get('email.enabled')) {
                return $this->suppress('disabled');
            }

            if ($settings->hasStoredSecret('email.password') && ! $settings->hasSecret('email.password')) {
                return $this->suppress('degraded');
            }

            $host = strtolower(trim((string) $settings->get('email.host')));
            $ready = in_array($host, config('operations.approved_smtp_hosts', []), true)
                && in_array($settings->get('email.encryption'), ['tls', 'starttls'], true)
                && $settings->hasSecret('email.password')
                && filter_var((string) $settings->get('email.from_address'), FILTER_VALIDATE_EMAIL) !== false;
            $lastTest = \App\Models\OperationalCheck::query()->where('service', 'smtp')->latest('created_at')->latest('id')->first();
            $ready = $ready && $lastTest?->outcome === 'passed'
                && $lastTest?->resolved_address !== null
                && $this->resolver->isPublicAddress((string) $lastTest?->resolved_address)
                && hash_equals((string) $lastTest->configuration_fingerprint, $settings->configurationFingerprint('smtp'));
            if (! $ready) {
                return $this->suppress('pending');
            }

            $mode = (string) $settings->get('email.encryption');
            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp.transport' => 'operations-smtp-pinned',
                'mail.mailers.smtp.scheme' => $mode === 'tls' ? 'smtps' : 'smtp',
                'mail.mailers.smtp.host' => $host,
                'mail.mailers.smtp.resolved_address' => $lastTest->resolved_address,
                'mail.mailers.smtp.port' => (int) $settings->get('email.port'),
                'mail.mailers.smtp.username' => (string) $settings->get('email.username'),
                'mail.mailers.smtp.password' => (string) $settings->get('email.password'),
                'mail.mailers.smtp.timeout' => (int) $settings->get('email.timeout'),
                'mail.from.address' => (string) $settings->get('email.from_address'),
                'mail.from.name' => (string) $settings->get('email.from_name'),
                'operations.mail_status' => 'active',
            ]);
            return 'active';
        } catch (\Throwable) {
            return $this->suppress('degraded');
        }
    }

    private function suppress(string $status): string
    {
        config(['mail.default' => 'operations-suppressed', 'operations.mail_status' => $status]);
        return $status;
    }
}

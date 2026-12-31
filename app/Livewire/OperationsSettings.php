<?php

namespace App\Livewire;

use App\Models\OperationalCheck;
use App\Services\AuditLogger;
use App\Services\RedisConnectionTester;
use App\Services\SettingsCatalog;
use App\Services\SettingsService;
use App\Services\SmtpConnectionTester;
use App\Services\WebsiteBlogClient;
use App\Services\WebsiteBlogException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class OperationsSettings extends Component
{
    public string $section = 'General';
    public array $form = [];
    public array $secretConfigured = [];
    public string $notice = '';
    public string $noticeTone = 'info';
    public string $testRecipient = '';

    public function mount(): void
    {
        $this->section = request()->routeIs('admin.my-company') ? 'My Company' : ($this->allowedSections()[0] ?? abort(403));
        if (request()->query('section') === 'blog' && in_array('Website blog', $this->allowedSections(), true)) $this->section = 'Website blog';
        $this->authorizeSection($this->section);
        $this->loadSection();
    }

    public function selectSection(string $section): void
    {
        abort_unless(in_array($section, $this->allowedSections(), true), 404);
        $this->authorizeSection($section);
        $this->section = $section;
        $this->notice = '';
        $this->resetValidation();
        $this->loadSection();
    }

    public function save(): void
    {
        $this->authorizeSection($this->section);
        $service = app(SettingsService::class);
        $definitions = $this->currentDefinitions();
        $rules = [];
        foreach ($definitions as $key => $definition) {
            $property = $this->propertyKey($key);
            $rules['form.'.$property] = match ($definition['type']) {
                'boolean' => ['required', 'boolean'],
                'integer' => ['required', 'integer', 'min:'.$definition['minimum'], 'max:'.$definition['maximum']],
                'decimal' => ['required', 'numeric', 'between:0,100', 'regex:/^\d{1,3}(?:\.\d{1,2})?$/'],
                'email' => ['nullable', 'email:rfc', 'max:254'],
                'choice' => ['required', 'in:'.implode(',', array_keys($definition['choices'] ?? []))],
                default => ['nullable', 'string', 'max:500'],
            };
        }
        $this->validate($rules);

        $this->validateHostAllowlist($definitions);
        DB::transaction(function () use ($definitions, $service): void {
            foreach ($definitions as $key => $definition) {
                $value = $this->form[$this->propertyKey($key)] ?? null;
                $service->set($key, $value);
            }
        });

        $this->notice = 'Settings saved. Runtime status is shown below each group.';
        $this->noticeTone = 'success';
        $this->loadSection();
    }

    public function restoreDefaults(): void
    {
        $this->authorizeSection($this->section);
        $service = app(SettingsService::class);
        DB::transaction(function () use ($service): void {
            foreach ($this->currentDefinitions() as $key => $definition) {
                $service->reset($key);
            }
        });
        $this->notice = 'Stored overrides were removed. Registered defaults are active for this settings group.';
        $this->noticeTone = 'success';
        $this->loadSection();
    }

    public function clearSecret(string $key): void
    {
        $this->authorizeSection($this->section);
        $definition = SettingsCatalog::definitions()[$key] ?? null;
        abort_unless($definition && ($definition['secret'] ?? false) && $definition['group'] === $this->section, 404);
        app(SettingsService::class)->clearSecret($key);
        $this->notice = 'Stored credential cleared.';
        $this->noticeTone = 'success';
        $this->loadSection();
    }

    public function testSmtpConnection(): void
    {
        Gate::authorize('administration.smtp.manage');
        abort_if(RateLimiter::tooManyAttempts('ops-smtp-test:'.auth()->id(), 5), 429, 'SMTP diagnostics are rate limited.');
        RateLimiter::hit('ops-smtp-test:'.auth()->id(), 60);
        $settings = app(SettingsService::class);
        $result = app(SmtpConnectionTester::class)->test(
            (string) $settings->get('email.host'),
            (int) $settings->get('email.port'),
            (string) $settings->get('email.encryption'),
            (int) $settings->get('email.timeout'),
        );
        $this->storeCheck('smtp', $result['ok'], $result['message'], $result['ip'] ?? null);
        $this->notice = $result['message'];
        $this->noticeTone = $result['ok'] ? 'success' : 'warning';
    }

    public function sendTestEmail(): void
    {
        Gate::authorize('administration.smtp.manage');
        abort_if(RateLimiter::tooManyAttempts('ops-smtp-send:'.auth()->id(), 3), 429, 'SMTP test email sending is rate limited.');
        RateLimiter::hit('ops-smtp-send:'.auth()->id(), 3600);
        $this->validate(['testRecipient' => ['required', 'email:rfc', 'max:254']]);
        $settings = app(SettingsService::class);
        if (! $settings->get('email.enabled') || ! $settings->hasSecret('email.password')) {
            throw ValidationException::withMessages(['testRecipient' => 'Enable SMTP and configure its password before sending a test email.']);
        }
        if (! filter_var((string) $settings->get('email.from_address'), FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['testRecipient' => 'Configure a valid sender address first.']);
        }
        $connection = app(SmtpConnectionTester::class)->test(
            (string) $settings->get('email.host'), (int) $settings->get('email.port'),
            (string) $settings->get('email.encryption'), (int) $settings->get('email.timeout'),
        );
        if (! $connection['ok']) {
            $this->storeCheck('smtp', false, $connection['message'], $connection['ip'] ?? null);
            $this->notice = $connection['message'];
            $this->noticeTone = 'warning';
            return;
        }

        $mode = (string) $settings->get('email.encryption');
        $host = (string) $settings->get('email.host');
        $original = [
            'mail.default' => config('mail.default'),
            'mail.mailers.smtp' => config('mail.mailers.smtp'),
            'mail.from' => config('mail.from'),
        ];
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.transport' => 'operations-smtp-pinned',
            'mail.mailers.smtp.scheme' => $mode === 'tls' ? 'smtps' : 'smtp',
            'mail.mailers.smtp.host' => $host,
            'mail.mailers.smtp.resolved_address' => $connection['ip'] ?? null,
            'mail.mailers.smtp.port' => (int) $settings->get('email.port'),
            'mail.mailers.smtp.username' => (string) $settings->get('email.username'),
            'mail.mailers.smtp.password' => (string) $settings->get('email.password'),
            'mail.mailers.smtp.timeout' => (int) $settings->get('email.timeout'),
            'mail.from.address' => (string) $settings->get('email.from_address'),
            'mail.from.name' => (string) $settings->get('email.from_name'),
        ]);
        Mail::purge('smtp');
        try {
            Mail::mailer('smtp')->raw('This is an administrator-requested Elite MBOQ SMTP test.', function ($message): void {
                $message->to($this->testRecipient, 'SMTP test recipient');
                $replyTo = app(SettingsService::class)->get('email.reply_to');
                if (is_string($replyTo) && $replyTo !== '') {
                    $message->replyTo($replyTo);
                }
                $message->subject('Elite MBOQ SMTP test');
            });
            $result = ['ok' => true, 'message' => 'Test email accepted by the configured SMTP transport.'];
        } catch (\Throwable) {
            $result = ['ok' => false, 'message' => 'SMTP test email failed. Server details and credentials were suppressed.'];
        } finally {
            Mail::purge('smtp');
            config($original);
        }
        $this->storeCheck('smtp', $result['ok'], $result['message'], $connection['ip'] ?? null);
        app(AuditLogger::class)->record('smtp.test_email.'.($result['ok'] ? 'accepted' : 'failed'), null, [], [], ['recipient_domain' => substr(strrchr($this->testRecipient, '@') ?: '', 1)]);
        $this->notice = $result['message'];
        $this->noticeTone = $result['ok'] ? 'success' : 'warning';
    }

    public function testBlog(): void
    {
        Gate::authorize('administration.system.manage');
        abort_if(RateLimiter::tooManyAttempts('ops-blog-test:'.auth()->id(), 5), 429, 'Connection checks are rate limited.');
        RateLimiter::hit('ops-blog-test:'.auth()->id(), 60);
        try {
            app(WebsiteBlogClient::class)->ping();
            $this->notice = 'Connected. The website accepted the saved key.';
            $this->noticeTone = 'success';
        } catch (WebsiteBlogException $exception) {
            $this->notice = $exception->getMessage();
            $this->noticeTone = 'warning';
        }
    }

    public function testRedis(): void
    {
        Gate::authorize('administration.redis.manage');
        abort_if(RateLimiter::tooManyAttempts('ops-redis-test:'.auth()->id(), 5), 429, 'Redis diagnostics are rate limited.');
        RateLimiter::hit('ops-redis-test:'.auth()->id(), 60);
        $result = app(RedisConnectionTester::class)->test(app(SettingsService::class));
        $this->storeCheck('redis', $result['ok'], $result['message'], $result['ip'] ?? null);
        $this->notice = $result['message'];
        $this->noticeTone = $result['ok'] ? 'success' : 'warning';
    }

    public function render(): mixed
    {
        $checks = OperationalCheck::query()->whereIn('service', ['smtp', 'redis'])->latest('created_at')->get()->unique('service')->keyBy('service');
        $saved = $this->sectionSavedState();
        $readOnly = match ($this->section) {
            'General' => [
                ['Application name', config('app.name')], ['Environment', config('app.env')], ['Application URL', config('app.url')],
                ['Debug mode', config('app.debug') ? 'Enabled' : 'Disabled'], ['Database driver', config('database.default')],
                ['Session driver', config('session.driver')], ['Cache driver', config('cache.default')], ['Queue driver', config('queue.default')],
            ],
            'Authentication' => [
                ['Provider', 'Microsoft Entra OpenID Connect'],
                ['Approved tenant count', count(config('services.microsoft.tenant_ids', []))],
                ['Client ID configured', filled(config('services.microsoft.client_id')) ? 'Yes' : 'No'],
                ['Callback URI', (string) config('services.microsoft.redirect')],
                ['Microsoft Graph permissions', 'None requested; sign-in scopes only'],
                ['Pending accounts', \App\Models\User::query()->where('status', 'pending')->count()],
            ],
            'Users and permissions' => [
                ['Users', \App\Models\User::query()->count()], ['Roles', \App\Models\Role::query()->count()],
                ['Pending accounts', \App\Models\User::query()->where('status', 'pending')->count()],
            ],
            'Storage and documents' => [
                ['Filesystem disk', config('filesystems.default')], ['Private storage directory writable', is_writable(storage_path('app/private')) ? 'Yes' : 'No'],
                ['Document access', 'Use authenticated download routes and private storage only'],
            ],
            'Backup and maintenance' => [
                ['Backup status', \Illuminate\Support\Facades\Schema::hasTable('backup_runs') ? (\App\Models\BackupDestination::query()->where('enabled', true)->count().' enabled external destinations; '.\App\Models\BackupRun::query()->count().' recorded runs.') : 'Backup database update is required.'],
                ['Management', 'Open Backups in the Administration navigation to configure schedules, retention, and external destinations.'],
                ['Restore evidence', 'No isolated restore drill has been run.'],
                ['Maintenance mode', app()->isDownForMaintenance() ? 'Enabled' : 'Disabled'],
            ],
            default => [],
        };
        return view('livewire.operations-settings', [
            'sections' => $this->allowedSections(),
            'definitions' => $this->currentDefinitions(),
            'checks' => $checks,
            'saved' => $saved,
            'approvedSmtpHosts' => config('operations.approved_smtp_hosts', []),
            'approvedRedisHosts' => config('operations.approved_redis_hosts', []),
            'readOnly' => $readOnly,
        ])->layout('components.layouts.app', ['title' => 'Administration settings']);
    }

    /** @return list<string> */
    private function allowedSections(): array
    {
        $sections = [];
        if (auth()->user()->can('administration.system.manage')) {
            $sections = ['General', 'Commercial', 'Authentication', 'Users and permissions', 'Storage and documents', 'Security and audit', 'Backup and maintenance', 'Website blog'];
        }
        if (auth()->user()->isSuperAdministrator()) {
            array_unshift($sections, 'My Company');
        }
        if (auth()->user()->can('administration.smtp.manage')) {
            $sections[] = 'Email / SMTP';
        }
        if (auth()->user()->can('administration.redis.manage')) {
            $sections[] = 'Redis and caching';
        }
        return $sections;
    }

    private function authorizeSection(string $section): void
    {
        match ($section) {
            'My Company' => abort_unless(auth()->user()->isSuperAdministrator(), 403),
            'Email / SMTP' => Gate::authorize('administration.smtp.manage'),
            'Redis and caching' => Gate::authorize('administration.redis.manage'),
            default => Gate::authorize('administration.system.manage'),
        };
    }

    /** @return array<string, array<string,mixed>> */
    private function currentDefinitions(): array
    {
        return array_filter(SettingsCatalog::definitions(), fn (array $definition): bool => $definition['group'] === $this->section);
    }

    private function loadSection(): void
    {
        $settings = app(SettingsService::class);
        foreach ($this->currentDefinitions() as $key => $definition) {
            $property = $this->propertyKey($key);
            $secret = (bool) ($definition['secret'] ?? false);
            $this->secretConfigured[$key] = $secret && $settings->hasSecret($key);
            $this->form[$property] = $secret ? '' : $settings->get($key);
        }
    }

    private function propertyKey(string $key): string
    {
        return str_replace('.', '__', $key);
    }

    /** @param array<string, array<string,mixed>> $definitions */
    private function validateHostAllowlist(array $definitions): void
    {
        $settings = app(SettingsService::class);
        if (array_key_exists('email.host', $definitions) && (bool) ($this->form[$this->propertyKey('email.enabled')] ?? false)) {
            $host = strtolower(trim((string) ($this->form[$this->propertyKey('email.host')] ?? '')));
            if ($host === '' || ! in_array($host, config('operations.approved_smtp_hosts', []), true)) {
                throw ValidationException::withMessages(['form.email__host' => 'The SMTP host must be on the deployment-managed allowlist before SMTP can be enabled.']);
            }
        }
        if (array_key_exists('redis.host', $definitions) && (bool) ($this->form[$this->propertyKey('redis.enabled')] ?? false)) {
            $host = strtolower(trim((string) ($this->form[$this->propertyKey('redis.host')] ?? '')));
            if ($host === '' || ! in_array($host, config('operations.approved_redis_hosts', []), true)) {
                throw ValidationException::withMessages(['form.redis__host' => 'The Redis host must be on the deployment-managed allowlist before Redis can be enabled.']);
            }
        }
    }

    /** @return array<string,bool> */
    private function sectionSavedState(): array
    {
        $definitions = SettingsCatalog::definitions();
        $stored = \App\Models\SystemSetting::query()->pluck('key')->flip();
        return collect($definitions)->filter(fn (array $definition): bool => $definition['group'] === $this->section)
            ->mapWithKeys(fn (array $definition, string $key): array => [$key => isset($stored[$key])])->all();
    }

    private function storeCheck(string $service, bool $ok, string $message, ?string $resolvedAddress = null): void
    {
        OperationalCheck::query()->create([
            'service' => $service,
            'outcome' => $ok ? 'passed' : 'failed',
            'message' => Str::limit($message, 240, ''),
            'configuration_fingerprint' => app(SettingsService::class)->configurationFingerprint($service),
            'resolved_address' => $resolvedAddress,
            'actor_id' => auth()->id(),
            'created_at' => now(),
        ]);
    }
}

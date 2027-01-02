<?php

namespace App\Livewire;

use App\Livewire\Concerns\MarketingScreen;
use App\Services\GraphMailClient;
use App\Services\MarketingCampaignService;
use App\Services\MarketingContactService;
use App\Services\MarketingSendResult;
use App\Services\SettingsCatalog;
use App\Services\SettingsService;
use App\Services\WhatsAppClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;

class MarketingSettings extends Component
{
    use MarketingScreen;

    private const PERMISSION = 'marketing.settings.manage';

    /** @var array<string, mixed> */
    public array $form = [];
    public string $testPhone = '';
    public string $testEmail = '';

    public function mount(SettingsService $settings): void
    {
        $this->load($settings);
    }

    public function save(SettingsService $settings): void
    {
        $rules = [];
        foreach ($this->definitions() as $key => $definition) {
            $rules['form.'.$key] = match ($definition['type']) {
                'integer' => ['required', 'integer', 'min:'.$definition['minimum'], 'max:'.$definition['maximum']],
                'email' => ['required', 'email:rfc', 'max:254'],
                default => ['nullable', 'string', 'max:500'],
            };
        }
        $rules['form.graph_tenant_id'] = $rules['form.graph_client_id'] = ['nullable', 'uuid'];
        $rules['form.max_gap_seconds'][] = 'gte:form.min_gap_seconds';
        $this->validate($rules, ['form.max_gap_seconds.gte' => 'The longest gap must not be shorter than the shortest gap.'], collect($this->definitions())->mapWithKeys(fn (array $definition, string $key): array => ['form.'.$key => mb_strtolower($definition['label'])])->all());
        DB::transaction(function () use ($settings): void {
            foreach (array_keys($this->definitions()) as $key) $settings->set('marketing.'.$key, $this->form[$key] ?? null);
        });
        $this->load($settings);
        $this->tell('Settings saved.');
    }

    public function clearSecret(string $key, SettingsService $settings): void
    {
        abort_unless($this->definitions()[$key]['secret'] ?? false, 404);
        $settings->clearSecret('marketing.'.$key);
        $this->tell('Saved credential cleared.');
    }

    public function checkMicrosoft(GraphMailClient $mail): void
    {
        $this->limitTests();
        $this->show($mail->check(), 'Microsoft accepted the sign-in details. Send a test email to check the mailbox too.');
    }

    public function sendTestEmail(GraphMailClient $mail): void
    {
        $this->validate(['testEmail' => ['required', 'email:rfc', 'max:254']]);
        $this->limitTests();
        $this->show($mail->sendMail($this->testEmail, 'Elite Marketing test', '<p>This is a test from Elite Marketing settings.</p>'), 'Microsoft accepted the test email. Check that it arrives.');
    }

    public function sendTestWhatsApp(WhatsAppClient $whatsApp, MarketingContactService $contacts): void
    {
        $phone = $contacts->phone($this->testPhone);
        if ($phone === null) {
            $this->addError('testPhone', 'Enter a valid phone number with its country code.');

            return;
        }
        $this->resetValidation();
        $this->limitTests();
        $this->show($whatsApp->sendMessage($phone, 'This is a test from Elite Marketing settings.'), 'The WhatsApp service accepted the test message. Check that it arrives.');
    }

    private function show(MarketingSendResult $result, string $success): void
    {
        $result->status === 'accepted' ? $this->tell($success) : $this->tell($result->message, 'warning');
    }

    private function limitTests(): void
    {
        abort_if(RateLimiter::tooManyAttempts('marketing-test:'.auth()->id(), 5), 429, 'Wait a minute before testing again.');
        RateLimiter::hit('marketing-test:'.auth()->id(), 60);
    }

    /** @return array<string, array<string, mixed>> Keyed without the "marketing." prefix. */
    private function definitions(): array
    {
        $definitions = [];
        foreach (SettingsCatalog::definitions() as $key => $definition) {
            if ($definition['group'] === 'Elite Marketing') $definitions[substr($key, 10)] = $definition;
        }

        return $definitions;
    }

    private function load(SettingsService $settings): void
    {
        foreach ($this->definitions() as $key => $definition) {
            $this->form[$key] = ($definition['secret'] ?? false) ? '' : $settings->get('marketing.'.$key);
        }
    }

    public function render(SettingsService $settings, WhatsAppClient $whatsApp, GraphMailClient $mail)
    {
        $definitions = $this->definitions();
        $pick = fn (string ...$keys): array => array_replace(array_flip($keys), array_intersect_key($definitions, array_flip($keys)));

        return view('livewire.marketing-settings', [
            'groups' => [
                'WhatsApp' => $pick('whatsapp_app_key', 'whatsapp_auth_key', 'country_code'),
                'WhatsApp pacing for new campaigns' => $pick('min_gap_seconds', 'max_gap_seconds', 'batch_size', 'batch_minutes'),
                'Outlook email' => $pick('sender_email', 'graph_tenant_id', 'graph_client_id', 'graph_client_secret'),
            ],
            'configured' => collect($definitions)->filter(fn (array $definition): bool => $definition['secret'] ?? false)->map(fn (array $definition, string $key): bool => $settings->hasSecret('marketing.'.$key)),
            'whatsAppHost' => parse_url((string) config('services.whatsapp.url'), PHP_URL_HOST), 'whatsAppReady' => $whatsApp->isConfigured(), 'mailReady' => $mail->isConfigured(),
            'schedulerRunning' => MarketingCampaignService::schedulerIsRunning(), 'publicHttps' => str_starts_with((string) config('app.url'), 'https://'),
            'cron' => '* * * * * /usr/bin/php '.base_path('artisan').' schedule:run',
        ])->layout('components.layouts.app', ['title' => 'Marketing settings']);
    }
}

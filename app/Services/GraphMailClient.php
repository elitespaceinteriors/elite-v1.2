<?php

namespace App\Services;

use App\Models\MarketingAttachment;
use App\Models\MarketingCampaign;
use App\Models\MarketingRecipient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/** Sends campaign email from one Outlook mailbox through Microsoft Graph, using the app's own sign-in. */
final class GraphMailClient
{
    private const ID_PATTERN = '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i';

    public function __construct(private readonly SettingsService $settings) {}

    public function isConfigured(): bool
    {
        return preg_match(self::ID_PATTERN, (string) $this->settings->get('marketing.graph_tenant_id')) === 1
            && preg_match(self::ID_PATTERN, (string) $this->settings->get('marketing.graph_client_id')) === 1
            && $this->settings->hasSecret('marketing.graph_client_secret') && filled($this->settings->get('marketing.sender_email'));
    }

    public function parts(MarketingCampaign $campaign): int
    {
        return 1;
    }

    public function send(MarketingCampaign $campaign, MarketingRecipient $recipient, int $part): MarketingSendResult
    {
        [$images, $files] = $campaign->attachments->partition('inline');
        [$html, $inline] = MarketingMessage::withInlineImages(MarketingMessage::html($campaign, $recipient), $images);
        $attachments = [];
        foreach ($files as $file) {
            $attachments[] = $this->attachment($file);
        }
        foreach ($inline as $id => $image) {
            $attachments[] = ['isInline' => true, 'contentId' => $id] + $this->attachment($image);
        }

        return $this->sendMail($recipient->address, MarketingMessage::subject($campaign, $recipient), $html, $attachments);
    }

    /** @param list<array<string, mixed>> $attachments */
    public function sendMail(string $to, string $subject, string $html, array $attachments = []): MarketingSendResult
    {
        $token = $this->token();
        if ($token instanceof MarketingSendResult) {
            return $token;
        }

        try {
            $response = Http::withToken($token)->acceptJson()->asJson()->withoutRedirecting()->connectTimeout(5)->timeout(45)
                ->post('https://graph.microsoft.com/v1.0/users/'.rawurlencode((string) $this->settings->get('marketing.sender_email')).'/sendMail', [
                    'message' => [
                        'subject' => $subject,
                        'body' => ['contentType' => 'HTML', 'content' => $html],
                        'toRecipients' => [['emailAddress' => ['address' => $to]]],
                        'attachments' => $attachments,
                    ],
                    'saveToSentItems' => true,
                ]);
        } catch (ConnectionException $exception) {
            return WhatsAppClient::connectionFailure($exception, 'Microsoft mail service');
        }

        $code = $response->status();
        $excerpt = WhatsAppClient::excerpt($response->body(), [$token]);
        $reason = WhatsAppClient::excerpt((string) $response->json('error.message'), [$token], 200);
        if ($code === 401) {
            Cache::forget($this->tokenKey());
        }

        return match (true) {
            $response->successful() => new MarketingSendResult('accepted', '', $code, $excerpt),
            in_array($code, [401, 403], true) => new MarketingSendResult('refused', 'Microsoft refused to send from this mailbox. Check the app registration and its mailbox access.', $code, $excerpt),
            $code === 429, $code === 503 && $response->header('Retry-After') !== '' => new MarketingSendResult('throttled', 'Microsoft asked to wait.', $code, $excerpt, WhatsAppClient::retryAfter($response->header('Retry-After'))),
            $response->clientError() => new MarketingSendResult('rejected', $reason !== '' ? $reason : "Microsoft rejected the email (code {$code}).", $code, $excerpt),
            default => new MarketingSendResult('unknown', "Microsoft gave no clear answer (code {$code}), so the email may have been sent.", $code, $excerpt),
        };
    }

    /** Signs in without sending anything. */
    public function check(): MarketingSendResult
    {
        Cache::forget($this->tokenKey());
        $token = $this->token();

        return $token instanceof MarketingSendResult ? $token : new MarketingSendResult('accepted');
    }

    private function token(): string|MarketingSendResult
    {
        if (! $this->isConfigured()) {
            return new MarketingSendResult('refused', 'Outlook email is not connected yet.');
        }
        $cached = Cache::get($this->tokenKey());
        if (is_string($cached)) {
            return Crypt::decryptString($cached);
        }

        try {
            $response = Http::asForm()->acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(15)
                ->post('https://login.microsoftonline.com/'.$this->settings->get('marketing.graph_tenant_id').'/oauth2/v2.0/token', [
                    'client_id' => $this->settings->get('marketing.graph_client_id'),
                    'client_secret' => $this->settings->get('marketing.graph_client_secret'),
                    'scope' => 'https://graph.microsoft.com/.default',
                    'grant_type' => 'client_credentials',
                ]);
        } catch (ConnectionException) {
            // No email has been attempted yet, so waiting and trying again is safe.
            return new MarketingSendResult('throttled', 'Microsoft sign-in could not be reached.');
        }
        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token)) {
            return $response->clientError() && $response->status() !== 429
                ? new MarketingSendResult('refused', 'Microsoft refused the sign-in details. Check the tenant ID, client ID and secret.', $response->status())
                : new MarketingSendResult('throttled', 'Microsoft sign-in is busy.', $response->status(), '', WhatsAppClient::retryAfter($response->header('Retry-After')));
        }
        Cache::put($this->tokenKey(), Crypt::encryptString($token), max(60, (int) $response->json('expires_in') - 300));

        return $token;
    }

    private function tokenKey(): string
    {
        return 'marketing.graph_token.'.hash('sha256', $this->settings->get('marketing.graph_tenant_id').'|'.$this->settings->get('marketing.graph_client_id'));
    }

    /** @return array<string, mixed> */
    private function attachment(MarketingAttachment $file): array
    {
        return ['@odata.type' => '#microsoft.graph.fileAttachment', 'name' => $file->name, 'contentType' => $file->mime, 'contentBytes' => base64_encode((string) Storage::disk('local')->get($file->path))];
    }
}

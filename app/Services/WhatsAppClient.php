<?php

namespace App\Services;

use App\Models\MarketingCampaign;
use App\Models\MarketingRecipient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Sends through the configured WhatsApp service. Each extra file is a separate message. */
final class WhatsAppClient
{
    public function __construct(private readonly SettingsService $settings) {}

    public function isConfigured(): bool
    {
        return str_starts_with((string) config('services.whatsapp.url'), 'https://')
            && $this->settings->hasSecret('marketing.whatsapp_app_key') && $this->settings->hasSecret('marketing.whatsapp_auth_key');
    }

    public function parts(MarketingCampaign $campaign): int
    {
        return max(1, $campaign->attachments->count());
    }

    public function send(MarketingCampaign $campaign, MarketingRecipient $recipient, int $part): MarketingSendResult
    {
        $file = $campaign->attachments->get($part);

        return $this->sendMessage($recipient->address, $part === 0 ? MarketingMessage::text($campaign, $recipient) : (string) $file?->name, $file?->url());
    }

    public function sendMessage(string $phone, string $message, ?string $fileUrl = null): MarketingSendResult
    {
        if (! $this->isConfigured()) {
            return new MarketingSendResult('refused', 'WhatsApp is not connected yet.');
        }
        $keys = ['appkey' => (string) $this->settings->get('marketing.whatsapp_app_key'), 'authkey' => (string) $this->settings->get('marketing.whatsapp_auth_key')];

        try {
            // Redirects are not followed because the keys would go to the new address. Sends are never repeated here.
            $response = Http::acceptJson()->asForm()->withoutRedirecting()->connectTimeout(5)->timeout(45)
                ->post((string) config('services.whatsapp.url'), $keys + ['to' => $phone, 'message' => $message] + ($fileUrl ? ['file' => $fileUrl] : []));
        } catch (ConnectionException $exception) {
            return self::connectionFailure($exception, 'WhatsApp service');
        }

        $code = $response->status();
        $body = $response->json();
        $excerpt = self::excerpt($response->body(), array_values($keys));
        $flag = is_array($body) ? ($body['message_status'] ?? $body['status'] ?? $body['success'] ?? null) : null;
        $refusedInBody = is_array($body) && (! empty($body['error']) || ! empty($body['errors']) || $flag === false
            || (is_string($flag) && preg_match('/^(false|fail|failed|error|rejected)$/i', $flag) === 1));
        $reason = is_array($body) ? self::excerpt(collect([$body['message'] ?? null, $body['error'] ?? null])->first(fn ($value) => is_string($value) && $value !== '') ?? '', array_values($keys), 200) : '';

        return match (true) {
            in_array($code, [401, 403], true) => new MarketingSendResult('refused', 'The WhatsApp service refused the keys.', $code, $excerpt),
            $code === 429 => new MarketingSendResult('throttled', 'The WhatsApp service asked to wait.', $code, $excerpt, self::retryAfter($response->header('Retry-After'))),
            $response->clientError(), $response->successful() && $refusedInBody => new MarketingSendResult('rejected', $reason !== '' ? $reason : "The WhatsApp service rejected the message (code {$code}).", $code, $excerpt),
            $response->successful() && is_array($body) => new MarketingSendResult('accepted', '', $code, $excerpt),
            default => new MarketingSendResult('unknown', "The WhatsApp service gave no clear answer (code {$code}), so the message may have been sent.", $code, $excerpt),
        };
    }

    /** A request that never connected was certainly not sent. Any other failure might have been. */
    public static function connectionFailure(ConnectionException $exception, string $service): MarketingSendResult
    {
        $previous = $exception->getPrevious();
        $error = $previous instanceof \GuzzleHttp\Exception\ConnectException ? ($previous->getHandlerContext()['errno'] ?? null) : null;

        return in_array($error, [CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT], true)
            ? new MarketingSendResult('rejected', "The {$service} could not be reached. Nothing was sent.")
            : new MarketingSendResult('unknown', "The {$service} did not answer in time, so the message may have been sent.");
    }

    public static function retryAfter(?string $header): int
    {
        return max(5, min(3600, is_numeric($header) ? (int) $header : 60));
    }

    /** @param list<string> $secrets */
    public static function excerpt(string $body, array $secrets, int $limit = 1000): string
    {
        return Str::limit(trim(str_replace(array_filter($secrets), '[hidden]', strip_tags(mb_scrub($body)))), $limit);
    }
}

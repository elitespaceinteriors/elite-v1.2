<?php

namespace App\Services;

use App\Models\AuditEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

final class AuditLogger
{
    private const SECRET_KEY_PATTERN = '/password|secret|token|credential|private.?key|authorization|cookie|app.?key|auth.?key/i';

    /**
     * Append a sanitized audit record. Never pass raw credentials or request payloads here.
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @param array<string, mixed> $metadata
     */
    public function record(
        string $action,
        ?Model $subject = null,
        array $before = [],
        array $after = [],
        array $metadata = [],
    ): AuditEvent {
        $requestId = request()?->attributes->get('request_id');
        $correlationId = is_string($requestId) && Str::isUuid($requestId)
            ? $requestId
            : (string) Str::uuid();

        return AuditEvent::query()->create([
            'actor_id' => Auth::id(),
            'action' => Str::limit(trim($action), 150, ''),
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject ? (string) $subject->getKey() : null,
            'before_values' => $this->redact($before),
            'after_values' => $this->redact($after),
            'metadata' => $this->redact($metadata),
            'correlation_id' => $correlationId,
            'created_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $values
     *  @return array<string, mixed>
     */
    private function redact(array $values): array
    {
        $safe = [];
        foreach ($values as $key => $value) {
            if (preg_match(self::SECRET_KEY_PATTERN, (string) $key) === 1) {
                $safe[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $safe[$key] = $this->redact($value);
            } elseif (is_scalar($value) || $value === null) {
                $safe[$key] = $value;
            } else {
                $safe[$key] = '[OMITTED]';
            }
        }

        return $safe;
    }
}

<?php

namespace App\Services;

/** What a sending service answered. Status is one of MarketingApiLog::STATUSES. */
final class MarketingSendResult
{
    public function __construct(
        public readonly string $status,
        public readonly string $message = '',
        public readonly ?int $httpCode = null,
        public readonly string $response = '',
        public readonly int $retryAfter = 60,
    ) {}
}

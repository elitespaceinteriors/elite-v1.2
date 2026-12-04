<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_browser_responses_include_security_headers_and_a_valid_request_id(): void
    {
        $response = $this->withHeader('X-Request-ID', 'not-a-uuid')->get('/login');

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $requestId = (string) $response->headers->get('X-Request-ID');
        $this->assertTrue(Str::isUuid($requestId));
    }

    public function test_valid_request_id_is_preserved_for_log_correlation(): void
    {
        $requestId = '9a53e360-f91a-4b3b-86bd-2b9722f10012';
        $this->withHeader('X-Request-ID', $requestId)->get('/login')->assertHeader('X-Request-ID', $requestId);
    }
}

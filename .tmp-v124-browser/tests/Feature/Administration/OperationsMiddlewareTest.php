<?php

namespace Tests\Feature\Administration;

use App\Http\Middleware\RequestCorrelationId;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class OperationsMiddlewareTest extends TestCase
{
    public function test_correlation_id_accepts_only_a_valid_uuid_and_returns_it(): void
    {
        $requestId = (string) Str::uuid();
        $request = Request::create('/health', 'GET', [], [], [], ['HTTP_X_REQUEST_ID' => $requestId]);
        $response = app(RequestCorrelationId::class)->handle($request, fn () => new Response('ok'));

        $this->assertSame($requestId, $request->attributes->get('request_id'));
        $this->assertSame($requestId, $response->headers->get('X-Request-ID'));

        $request = Request::create('/health', 'GET', [], [], [], ['HTTP_X_REQUEST_ID' => "bad\r\nInjected: yes"]);
        $response = app(RequestCorrelationId::class)->handle($request, fn () => new Response('ok'));
        $this->assertTrue(Str::isUuid($response->headers->get('X-Request-ID')));
    }

    public function test_security_headers_are_attached_to_responses(): void
    {
        $request = Request::create('/health', 'GET');
        $response = app(SecurityHeaders::class)->handle($request, fn () => new Response('ok'));

        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));
        $this->assertStringContainsString('camera=()', $response->headers->get('Permissions-Policy'));
    }
}

<?php

namespace Tests\Feature\Auth;

use App\Models\AuthenticationEvent;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MicrosoftAuthTest extends TestCase
{
    use RefreshDatabase;

    private const TENANT = '11111111-1111-4111-8111-111111111111';
    private const OBJECT = '22222222-2222-4222-8222-222222222222';
    private const CLIENT = 'synthetic-client-id';
    private const KID = 'synthetic-test-key';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.microsoft.client_id' => self::CLIENT,
            'services.microsoft.client_secret' => 'synthetic-secret',
            'services.microsoft.tenant_id' => self::TENANT,
            'services.microsoft.tenant_ids' => [self::TENANT],
            'services.microsoft.redirect' => 'http://localhost/auth/microsoft/callback',
        ]);
        $this->seed();
    }

    public function test_redirect_uses_allowlisted_tenant_state_nonce_and_pkce(): void
    {
        $response = $this->get(route('auth.microsoft.redirect'));

        $response->assertRedirect();
        $url = $response->headers->get('Location');
        $this->assertStringContainsString('/'.self::TENANT.'/oauth2/v2.0/authorize?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame(self::CLIENT, $query['client_id']);
        $this->assertSame('openid profile email', $query['scope']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertSame($query['state'], session('entra.oauth.state'));
        $this->assertSame($query['nonce'], session('entra.oauth.nonce'));
        $this->assertNotEmpty(session('entra.oauth.verifier'));
    }

    public function test_callback_rejects_state_mismatch_before_contacting_microsoft(): void
    {
        Http::fake();
        $response = $this->withSession(['entra.oauth' => ['state' => 'expected', 'nonce' => 'n', 'verifier' => 'v']])
            ->get(route('auth.microsoft.callback', ['state' => 'attacker-controlled', 'code' => 'synthetic-code']));

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('auth_error');
        $this->assertGuest();
        Http::assertNothingSent();
        $this->assertDatabaseHas('authentication_events', ['event' => 'signin_failed']);
    }

    public function test_new_verified_identity_remains_pending_and_cannot_enter_workspace(): void
    {
        $this->fakeMicrosoftIdentity();
        $response = $this->callbackWithValidSession();

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('auth_status');
        $this->assertGuest();
        $this->assertDatabaseHas('users', ['entra_tenant_id' => self::TENANT, 'entra_object_id' => self::OBJECT, 'status' => 'pending']);
        $this->assertDatabaseHas('authentication_events', ['event' => 'signin_pending', 'tenant_id' => self::TENANT]);
    }

    public function test_disabled_existing_identity_remains_denied_after_valid_microsoft_sign_in(): void
    {
        $user = $this->identityUser('disabled');
        $this->fakeMicrosoftIdentity();
        $response = $this->callbackWithValidSession();

        $response->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame('disabled', $user->fresh()->status);
        $this->assertDatabaseHas('authentication_events', ['event' => 'signin_disabled', 'user_id' => $user->id]);
    }

    public function test_active_account_authenticates_and_rotates_session_token(): void
    {
        $user = $this->identityUser('active');
        $this->fakeMicrosoftIdentity();
        $this->withSession([
            'entra.oauth' => ['state' => 'expected-state', 'nonce' => 'expected-nonce', 'verifier' => 'synthetic-verifier'],
            '_token' => 'old-csrf-token',
        ]);

        $response = $this->get(route('auth.microsoft.callback', ['state' => 'expected-state', 'code' => 'synthetic-code']));

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame('old-csrf-token', session()->token());
        $this->assertNotNull($user->fresh()->last_successful_login_at);
        $this->assertDatabaseHas('authentication_events', ['event' => 'signin_succeeded', 'user_id' => $user->id]);
    }

    public function test_callback_rejects_signed_token_with_wrong_nonce(): void
    {
        $this->fakeMicrosoftIdentity(['nonce' => 'another-nonce']);
        $response = $this->callbackWithValidSession();

        $response->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['entra_tenant_id' => self::TENANT, 'entra_object_id' => self::OBJECT]);
        $this->assertDatabaseHas('authentication_events', ['event' => 'signin_failed']);
    }

    public function test_logout_invalidates_authenticated_session_and_records_event(): void
    {
        $user = $this->identityUser('active');
        $this->actingAs($user)->withSession(['private-marker' => 'must be cleared']);

        $response = $this->post(route('logout'));

        $response->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertFalse(session()->has('private-marker'));
        $this->assertDatabaseHas('authentication_events', ['event' => 'signout_succeeded', 'user_id' => $user->id]);
    }

    private function callbackWithValidSession(): \Illuminate\Testing\TestResponse
    {
        return $this->withSession([
            'entra.oauth' => ['state' => 'expected-state', 'nonce' => 'expected-nonce', 'verifier' => 'synthetic-verifier'],
        ])->get(route('auth.microsoft.callback', ['state' => 'expected-state', 'code' => 'synthetic-code']));
    }

    private function identityUser(string $status): User
    {
        return User::factory()->create([
            'name' => 'Synthetic User',
            'email' => 'synthetic.user@example.test',
            'status' => $status,
            'entra_tenant_id' => self::TENANT,
            'entra_object_id' => self::OBJECT,
        ]);
    }

    private function fakeMicrosoftIdentity(array $claimOverrides = []): void
    {
        $opensslConfig = dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'extras'.DIRECTORY_SEPARATOR.'ssl'.DIRECTORY_SEPARATOR.'openssl.cnf';
        $private = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048, 'config' => $opensslConfig]);
        $this->assertNotFalse($private, 'Synthetic JWT key generation requires the PHP distribution OpenSSL configuration.');
        $details = openssl_pkey_get_details($private);
        $claims = array_merge([
            'iss' => 'https://login.microsoftonline.com/'.self::TENANT.'/v2.0',
            'aud' => self::CLIENT,
            'tid' => self::TENANT,
            'oid' => self::OBJECT,
            'nonce' => 'expected-nonce',
            'name' => 'Synthetic User',
            'preferred_username' => 'synthetic.user@example.test',
            'iat' => time() - 5,
            'nbf' => time() - 5,
            'exp' => time() + 300,
        ], $claimOverrides);
        $idToken = JWT::encode($claims, $private, 'RS256', self::KID);
        $jwks = ['keys' => [[
            'kty' => 'RSA', 'use' => 'sig', 'alg' => 'RS256', 'kid' => self::KID,
            'n' => $this->base64Url($details['rsa']['n']), 'e' => $this->base64Url($details['rsa']['e']),
        ]]];

        Http::fake([
            'https://login.microsoftonline.com/'.self::TENANT.'/v2.0/.well-known/openid-configuration' => Http::response([
                'issuer' => 'https://login.microsoftonline.com/'.self::TENANT.'/v2.0',
                'jwks_uri' => 'https://login.microsoftonline.com/'.self::TENANT.'/discovery/v2.0/keys',
            ]),
            'https://login.microsoftonline.com/'.self::TENANT.'/oauth2/v2.0/token' => Http::response(['id_token' => $idToken, 'token_type' => 'Bearer']),
            'https://login.microsoftonline.com/'.self::TENANT.'/discovery/v2.0/keys' => Http::response($jwks),
        ]);
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}

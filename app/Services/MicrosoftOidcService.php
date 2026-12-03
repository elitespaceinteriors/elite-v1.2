<?php

namespace App\Services;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

final class MicrosoftOidcService
{
    public function authorizationUrl(string $state, string $nonce, string $verifier): string
    {
        $tenant = $this->tenant();
        $parameters = http_build_query([
            'client_id' => config('services.microsoft.client_id'),
            'response_type' => 'code',
            'redirect_uri' => config('services.microsoft.redirect'),
            'response_mode' => 'query',
            'scope' => 'openid profile email',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $this->base64Url(hash('sha256', $verifier, true)),
            'code_challenge_method' => 'S256',
        ]);

        return "https://login.microsoftonline.com/{$tenant}/oauth2/v2.0/authorize?{$parameters}";
    }

    /** @return array<string, mixed> */
    public function identityFromCode(string $code, string $verifier, string $expectedNonce): array
    {
        $tenant = $this->tenant();
        $root = "https://login.microsoftonline.com/{$tenant}/v2.0";
        $http = Http::acceptJson()->timeout(8)->withOptions(['allow_redirects' => false]);
        $metadata = $http->get("{$root}/.well-known/openid-configuration")->throw()->json();
        $expectedIssuer = "https://login.microsoftonline.com/{$tenant}/v2.0";

        if (($metadata['issuer'] ?? null) !== $expectedIssuer || ! $this->trustedJwksUri($metadata['jwks_uri'] ?? null, $tenant)) {
            throw new RuntimeException('Microsoft identity metadata is not trusted.');
        }

        $tokens = $http->asForm()->post("https://login.microsoftonline.com/{$tenant}/oauth2/v2.0/token", [
            'client_id' => config('services.microsoft.client_id'),
            'client_secret' => config('services.microsoft.client_secret'),
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => config('services.microsoft.redirect'),
            'code_verifier' => $verifier,
            'scope' => 'openid profile email',
        ])->throw()->json();

        $idToken = $tokens['id_token'] ?? null;
        if (! is_string($idToken)) {
            throw new RuntimeException('Microsoft did not return an ID token.');
        }

        $parts = explode('.', $idToken);
        $header = count($parts) === 3 ? json_decode($this->base64UrlDecode($parts[0]), true) : null;
        if (! is_array($header) || ($header['alg'] ?? null) !== 'RS256' || ! is_string($header['kid'] ?? null)) {
            throw new RuntimeException('Microsoft returned an unsupported ID token.');
        }

        $jwks = $http->get($metadata['jwks_uri'])->throw()->json();
        if (! is_array($jwks)) {
            throw new RuntimeException('Microsoft signing keys could not be loaded.');
        }

        $keys = JWK::parseKeySet($jwks, 'RS256');
        if (! isset($keys[$header['kid']])) {
            throw new RuntimeException('Microsoft signing key was not found.');
        }

        $claims = (array) JWT::decode($idToken, $keys[$header['kid']]);
        $audiences = is_array($claims['aud'] ?? null) ? $claims['aud'] : [$claims['aud'] ?? null];
        $now = time();

        if (($claims['iss'] ?? null) !== $expectedIssuer
            || ! in_array(config('services.microsoft.client_id'), $audiences, true)
            || (count($audiences) > 1 && ($claims['azp'] ?? null) !== config('services.microsoft.client_id'))
            || ($claims['tid'] ?? null) !== $tenant
            || ! is_string($claims['oid'] ?? null)
            || ! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $claims['oid'])
            || ! is_string($claims['nonce'] ?? null)
            || ! hash_equals($expectedNonce, $claims['nonce'])
            || (isset($claims['iat']) && $claims['iat'] > $now + 60)) {
            throw new RuntimeException('Microsoft identity claims did not pass validation.');
        }

        return $claims;
    }

    public function tenant(): string
    {
        $tenant = (string) config('services.microsoft.tenant_id');
        $allowlist = config('services.microsoft.tenant_ids', []);
        if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $tenant)
            || ! in_array(strtolower($tenant), array_map('strtolower', $allowlist), true)
            || ! filled(config('services.microsoft.client_id'))
            || ! filled(config('services.microsoft.client_secret'))
            || ! filled(config('services.microsoft.redirect'))) {
            throw new RuntimeException('Microsoft sign-in is not configured for an approved tenant.');
        }

        return strtolower($tenant);
    }

    private function trustedJwksUri(mixed $uri, string $tenant): bool
    {
        if (! is_string($uri)) {
            return false;
        }

        $parts = parse_url($uri);
        return ($parts['scheme'] ?? null) === 'https'
            && strtolower((string) ($parts['host'] ?? '')) === 'login.microsoftonline.com'
            && strtolower((string) ($parts['path'] ?? '')) === '/'.strtolower($tenant).'/discovery/v2.0/keys';
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $value): string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);
        if ($decoded === false) {
            throw new RuntimeException('Malformed Microsoft ID token.');
        }

        return $decoded;
    }
}

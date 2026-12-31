<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuthenticationEvent;
use App\Models\User;
use App\Services\MicrosoftOidcService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Throwable;

class MicrosoftAuthController extends Controller
{
    public function login(): mixed
    {
        return view('auth.login', ['devAuthEnabled' => app()->environment('local') && config('app.dev_auth_enabled')]);
    }

    public function redirect(Request $request, MicrosoftOidcService $oidc): RedirectResponse
    {
        $state = Str::random(64);
        $nonce = Str::random(64);
        $verifier = Str::random(96);
        $request->session()->put('entra.oauth', compact('state', 'nonce', 'verifier'));

        try {
            return redirect()->away($oidc->authorizationUrl($state, $nonce, $verifier));
        } catch (Throwable) {
            $request->session()->forget('entra.oauth');
            return redirect()->route('login')->with('auth_error', 'Microsoft sign-in is not configured yet.');
        }
    }

    public function callback(Request $request, MicrosoftOidcService $oidc): RedirectResponse
    {
        if ($request->session()->has('installation.oauth')) {
            return app(\App\Http\Controllers\InstallationController::class)->entraCallback($request, app(\App\Services\InstallationService::class), $oidc);
        }
        $correlationId = (string) Str::uuid();
        $oauth = $request->session()->pull('entra.oauth', []);
        $state = (string) $request->query('state', '');

        if (! isset($oauth['state'], $oauth['nonce'], $oauth['verifier'])
            || $state === ''
            || ! hash_equals($oauth['state'], $state)
            || $request->filled('error')) {
            $this->recordEvent(null, 'signin_failed', null, $correlationId);
            return redirect()->route('login')->with('auth_error', 'Microsoft sign-in could not be verified. Please try again.');
        }

        try {
            $claims = $oidc->identityFromCode((string) $request->query('code', ''), $oauth['verifier'], $oauth['nonce']);
            $tenant = strtolower($claims['tid']);
            $user = User::query()->firstOrNew(['entra_tenant_id' => $tenant, 'entra_object_id' => strtolower($claims['oid'])]);
            $isNew = ! $user->exists;
            if (! $isNew && $user->status === 'disabled') {
                $this->recordEvent($user, 'signin_disabled', $tenant, $correlationId);
                return redirect()->route('login')->with('auth_status', 'Workspace access is not active for this account.');
            }
            $user->name = (string) ($claims['name'] ?? 'Microsoft user');
            $email = $claims['preferred_username'] ?? $claims['email'] ?? null;
            $user->email = is_string($email) ? $email : null;
            if ($isNew) {
                $user->status = 'pending';
            }
            $user->save();

            if (! $user->isApproved()) {
                $this->recordEvent($user, $user->status === 'disabled' ? 'signin_disabled' : 'signin_pending', $tenant, $correlationId);
                return redirect()->route('login')->with('auth_status', 'Your organization account is awaiting workspace approval.');
            }

            Auth::login($user, false);
            $request->session()->regenerate();
            $user->forceFill(['last_successful_login_at' => now()])->save();
            $this->recordEvent($user, 'signin_succeeded', $tenant, $correlationId);

            return redirect()->intended(route('dashboard'));
        } catch (Throwable) {
            $this->recordEvent(null, 'signin_failed', null, $correlationId);
            return redirect()->route('login')->with('auth_error', 'Microsoft sign-in could not be completed. Please try again.');
        }
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->recordEvent($user, 'signout_succeeded', $user?->entra_tenant_id, (string) Str::uuid());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('auth_status', 'You have signed out.');
    }

    public function developmentLogin(Request $request): RedirectResponse
    {
        abort_unless(app()->environment('local') && config('app.dev_auth_enabled'), 404);

        $tenant = strtolower((string) (config('services.microsoft.tenant_id') ?: '11111111-1111-4111-8111-111111111111'));
        $objectId = '22222222-2222-4222-8222-222222222222';
        $user = User::query()->firstOrCreate(
            ['entra_tenant_id' => $tenant, 'entra_object_id' => $objectId],
            ['name' => 'Demo Workspace Admin', 'email' => 'demo.admin@example.test', 'status' => 'active'],
        );
        abort_if($user->status === 'disabled', 403, 'The local demonstration account is disabled.');
        $role = \App\Models\Role::query()->where('is_super_admin', true)->firstOrFail();
        $user->roles()->syncWithoutDetaching([$role->id => ['assigned_by' => $user->id]]);

        Auth::login($user, false);
        $request->session()->regenerate();
        $this->recordEvent($user, 'dev_signin_succeeded', $tenant, (string) Str::uuid());

        return redirect()->intended(route('dashboard'));
    }

    private function recordEvent(?User $user, string $event, ?string $tenantId, string $correlationId): void
    {
        AuthenticationEvent::query()->create([
            'user_id' => $user?->id,
            'event' => $event,
            'tenant_id' => $tenantId,
            'correlation_id' => $correlationId,
            'created_at' => now(),
        ]);
    }
}

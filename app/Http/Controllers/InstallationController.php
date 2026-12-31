<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Services\InstallationService;
use App\Services\MicrosoftOidcService;
use App\Services\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Throwable;

final class InstallationController extends Controller
{
    private function authorized(Request $request, InstallationService $setup): array
    {
        abort_unless($request->isSecure() || app()->environment(['local', 'testing']), 403, 'Installation requires HTTPS.');
        $state = $setup->state();
        abort_unless(hash_equals($state['token_hash'], (string) $request->session()->get('installation.authorization', '')), 403, 'This installer session is not authorized. Open setup in the browser that claimed it.');
        return $state;
    }

    public function show(Request $request, InstallationService $setup): mixed
    {
        abort_unless($request->isSecure() || app()->environment(['local', 'testing']), 403, 'Installation requires HTTPS.');
        // Browser identity must survive proxy/IP rotation during a long installer session.
        $fingerprint = hash_hmac('sha256', (string) $request->userAgent(), (string) config('app.key'));
        $state = $setup->claimForWeb($fingerprint, (string) $request->session()->get('installation.authorization', ''));
        $unlocked = hash_equals($state['token_hash'], (string) $request->session()->get('installation.authorization', ''));
        if (! $unlocked) {
            $request->session()->regenerate();
            $request->session()->put('installation.authorization', $state['token_hash']);
            $unlocked = true;
        }
        if ($state['_recovered_from_key_mismatch'] ?? false) {
            $request->session()->flash('setup_status', 'The previous installer progress could not be decrypted with the current application key, so setup has restarted. No database records were changed. If an earlier database step completed, the installer will require a new empty database.');
        }
        return view('installation.wizard', ['step' => $unlocked ? $state['step'] : 0, 'requirements' => $unlocked ? $setup->requirements() : [], 'entraTested' => (bool) ($state['entra_tested'] ?? false)]);
    }

    public function unlock(Request $request, InstallationService $setup): mixed
    {
        abort_unless($request->isSecure() || app()->environment(['local', 'testing']), 403);
        $request->validate(['token' => 'required|string|max:128']);
        $state = $setup->state();
        abort_unless(hash_equals($state['token_hash'], hash('sha256', $request->string('token')->toString())), 403, 'Invalid setup token.');
        $request->session()->regenerate();
        $request->session()->put('installation.authorization', $state['token_hash']);
        return redirect()->route('installation.show');
    }

    public function advance(Request $request, InstallationService $setup): mixed
    {
        $this->authorized($request, $setup);
        return $setup->exclusively(function () use ($request, $setup) {
            $state = $this->authorized($request, $setup);
            $request->validate(['step' => 'required|integer|min:1|max:6']);
            abort_unless((int) $request->input('step') === $state['step'], 409, 'The setup step has changed. Reload this page.');
            if ($state['step'] === 1) {
                if (in_array(false, $setup->requirements(), true)) { return back()->with('setup_error', 'Resolve the failed requirements before continuing.'); }
                $state['step'] = 2;
            } elseif ($state['step'] === 2) {
                $data = $request->validate(['host' => ['required', 'string', 'max:253', 'regex:/^[a-zA-Z0-9.:-]+$/'], 'port' => 'required|integer|min:1|max:65535', 'database' => ['required', 'string', 'max:64', 'regex:/^[a-zA-Z0-9_]+$/'], 'username' => 'required|string|max:128', 'password' => 'nullable|string|max:1024', 'ca' => 'nullable|string|max:1024']);
                $data['password'] = $data['password'] ?? '';
                try { $setup->database($data, $state); } catch (Throwable) { return back()->with('setup_error', 'Database setup failed. Check connectivity, credentials, CA trust, database permissions, and that this is an empty database. You can safely retry an interrupted setup on the same database.'); }
            } elseif (in_array($state['step'], [3, 4], true)) {
                $service = $state['step'] === 3 ? 'redis' : 'email';
                $request->validate(['skip' => 'nullable|boolean']);
                if (! $request->boolean('skip')) {
                    $data = $request->validate(['host' => ['required', 'string', 'max:253', 'regex:/^[a-zA-Z0-9.-]+$/'], 'port' => 'required|integer|min:1|max:65535', 'username' => 'nullable|string|max:255', 'password' => 'nullable|string|max:1024', 'from_address' => ($service === 'email' ? 'required' : 'nullable').'|email|max:255', 'encryption' => 'nullable|in:tls,starttls']);
                    foreach (['host', 'port', 'username', 'password'] as $key) { $state['settings'][$service.'.'.$key] = $data[$key] ?? ''; }
                    if ($service === 'email') { $state['settings']['email.from_address'] = $data['from_address']; $state['settings']['email.encryption'] = $data['encryption'] ?? 'starttls'; }
                    // Persist configuration disabled. Runtime enablement requires the existing admin diagnostic and endpoint allowlist.
                }
                $state['step']++;
            } elseif ($state['step'] === 5) {
                $data = $request->validate(['name' => 'required|string|max:255', 'email' => 'required|email|max:255', 'password' => ['required', 'string', 'max:1024', 'confirmed', Password::min(14)->mixedCase()->numbers()->symbols()]]);
                if (User::query()->exists()) { return back()->with('setup_error', 'This database already has user accounts. Setup will not replace an administrator.'); }
                $state['admin'] = ['name' => $data['name'], 'email' => strtolower($data['email']), 'password' => Hash::make($data['password'])];
                $state['step'] = 6;
            } elseif ($request->input('action') === 'finish') {
                abort_unless($state['entra_tested'] ?? false, 422, 'Complete the Microsoft sign-in connection test first.');
                $lockPath = $setup->path('installed.lock');
                try {
                    DB::transaction(function () use ($state, $lockPath) {
                        abort_if(User::query()->lockForUpdate()->exists(), 409, 'This database already has a user.');
                        $user = new User;
                        $user->forceFill($state['admin'] + ['status' => 'active', 'local_admin' => true, 'entra_tenant_id' => $state['identity']['tenant'], 'entra_object_id' => $state['identity']['object']])->save();
                        $user->roles()->attach(Role::query()->where('is_super_admin', true)->sole()->id, ['assigned_by' => $user->id]);
                        Auth::setUser($user);
                        foreach ($state['settings'] ?? [] as $key => $value) { app(SettingsService::class)->set($key, $value); }

                        $handle = fopen($lockPath, 'x');
                        if (! $handle) { throw new \RuntimeException('Could not create the permanent installation lock.'); }
                        try {
                            $written = fwrite($handle, now()->toIso8601String());
                            if ($written === false || ! fflush($handle)) { throw new \RuntimeException('Could not write the permanent installation lock.'); }
                            if (function_exists('fsync')) { fsync($handle); }
                        } finally { fclose($handle); }
                        @chmod($lockPath, 0600);
                    });
                } catch (Throwable $exception) {
                    @unlink($lockPath);
                    throw $exception;
                }
                @unlink($setup->path('state'));
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                return redirect()->route('installation.local-login')->with('auth_status', 'Installation completed. Sign in with your administrator credentials.');
            } else {
                $data = $request->validate(['tenant_id' => 'required|uuid', 'client_id' => 'required|uuid', 'client_secret' => 'required|string|max:2048', 'app_url' => 'required|url:https|max:1024']);
                $url = rtrim($data['app_url'], '/');
                if ($url !== $request->getSchemeAndHttpHost()) {
                    return back()->with('setup_error', 'Application URL must match the HTTPS origin currently serving this installer. Configure trusted proxies correctly if HTTPS terminates at a proxy.');
                }
                // No arbitrary metadata endpoints: the OIDC service uses Microsoft's fixed origin and the validated tenant UUID.
                $setup->writeEnvironment(['APP_URL' => $url, 'MICROSOFT_TENANT_ID' => strtolower($data['tenant_id']), 'MICROSOFT_TENANT_IDS' => strtolower($data['tenant_id']), 'MICROSOFT_CLIENT_ID' => $data['client_id'], 'MICROSOFT_CLIENT_SECRET' => $data['client_secret'], 'MICROSOFT_REDIRECT_URI' => $url.'/auth/microsoft/callback']);
                config(['services.microsoft.tenant_id' => strtolower($data['tenant_id']), 'services.microsoft.tenant_ids' => [strtolower($data['tenant_id'])], 'services.microsoft.client_id' => $data['client_id'], 'services.microsoft.client_secret' => $data['client_secret'], 'services.microsoft.redirect' => $url.'/auth/microsoft/callback']);
                $state['entra_tested'] = false;
                $setup->save($state);
                $oauth = ['state' => Str::random(64), 'nonce' => Str::random(64), 'verifier' => Str::random(96)];
                $request->session()->put('installation.oauth', $oauth);
                return redirect()->away(app(MicrosoftOidcService::class)->authorizationUrl($oauth['state'], $oauth['nonce'], $oauth['verifier']));
            }
            $setup->save($state);
            return redirect()->route('installation.show');
        });
    }

    public function entraCallback(Request $request, InstallationService $setup, MicrosoftOidcService $oidc): mixed
    {
        $state = $this->authorized($request, $setup);
        abort_unless($state['step'] === 6, 409);
        $oauth = $request->session()->pull('installation.oauth', []);
        try {
            if (! isset($oauth['state'], $oauth['nonce'], $oauth['verifier']) || ! hash_equals($oauth['state'], (string) $request->query('state', '')) || $request->filled('error')) { throw new \RuntimeException; }
            $claims = $oidc->identityFromCode((string) $request->query('code', ''), $oauth['verifier'], $oauth['nonce']);
            $email = strtolower((string) ($claims['preferred_username'] ?? $claims['email'] ?? ''));
            if (! hash_equals($state['admin']['email'], $email)) { throw new \RuntimeException; }
            $state['identity'] = ['tenant' => strtolower($claims['tid']), 'object' => strtolower($claims['oid'])];
            $state['entra_tested'] = true;
            $setup->exclusively(function () use ($setup, $state) { $fresh = $setup->state(); abort_unless($fresh['token_hash'] === $state['token_hash'] && $fresh['step'] === 6, 409); $setup->save($state); });
            return redirect()->route('installation.show')->with('setup_status', 'Microsoft tenant, application credentials, callback, and administrator identity verified.');
        } catch (Throwable) { return redirect()->route('installation.show')->with('setup_error', 'Microsoft connection test failed. Verify tenant, app credentials, callback URI, and sign in with the administrator email entered in step 5.'); }
    }

    public function localLogin(Request $request): mixed
    {
        abort_unless($request->isSecure() || app()->environment(['local', 'testing']), 403, 'Administrator sign-in requires HTTPS.');
        abort_unless(is_file(app(InstallationService::class)->path('installed.lock')), 404);
        return view('installation.local-login');
    }

    public function authenticate(Request $request): mixed
    {
        abort_unless($request->isSecure() || app()->environment(['local', 'testing']), 403, 'Administrator sign-in requires HTTPS.');
        abort_unless(app(InstallationService::class)->installed(), 404);
        $data = $request->validate(['email' => 'required|email|max:255', 'password' => 'required|string|max:1024']);
        $user = User::query()->where('email', strtolower($data['email']))->where('local_admin', true)->where('status', 'active')->first();
        if (! $user || ! Hash::check($data['password'], $user->password) || ! $user->isSuperAdministrator()) { return back()->with('auth_error', 'The administrator credentials could not be verified.'); }
        Auth::login($user, false);
        $request->session()->regenerate();
        return redirect()->intended(route('dashboard'));
    }
}

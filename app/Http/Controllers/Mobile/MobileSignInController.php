<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\AuthenticationEvent;
use App\Models\User;
use App\Services\MobileTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** Connects the Android app to a website account. The app opens these pages in the phone's browser and never sees a password. */
class MobileSignInController extends Controller
{
    public const RETURN_URL = 'eliterabills://signed-in';

    public function show(Request $request): Response|RedirectResponse
    {
        $data = $this->validated($request);
        if (! $request->user()) {
            // Straight to Microsoft, which returns here afterwards.
            $request->session()->put('url.intended', $request->fullUrl());

            return redirect()->route('auth.microsoft.redirect');
        }

        return response()->view('mobile.connect', $data + ['user' => $request->user()])->header('Cache-Control', 'no-store');
    }

    public function approve(Request $request, MobileTokenService $tokens): RedirectResponse
    {
        $data = $this->validated($request);
        $code = $tokens->issueCode($request->user(), $data['challenge'], $data['device']);

        return redirect()->away(self::RETURN_URL.'?'.http_build_query(['code' => $code, 'state' => $data['state']]));
    }

    /** Lets a shared phone choose another account. */
    public function switchAccount(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('mobile.connect', $data);
    }

    public function token(Request $request, MobileTokenService $tokens): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'size:64'], 'verifier' => ['required', 'string', 'between:43,128']]);
        $result = $tokens->exchange($data['code'], $data['verifier']);
        if ($result === null) {
            $this->event(null, 'mobile_signin_failed');

            return response()->json(['message' => 'This sign-in has expired. Please sign in again.'], 422);
        }
        $this->event($result['user'], 'mobile_signin_succeeded');

        return response()->json(['token' => $result['token'], 'name' => $result['user']->name]);
    }

    public function signOut(Request $request): JsonResponse
    {
        $this->event($request->user(), 'mobile_signout_succeeded');
        $request->attributes->get('mobile_token')->delete();

        return response()->json(['message' => 'Signed out.']);
    }

    /** @return array{challenge: string, state: string, device: string} */
    private function validated(Request $request): array
    {
        return $request->validate([
            'challenge' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{43}$/'],
            'state' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{20,128}$/'],
            'device' => ['required', 'string', 'max:80'],
        ]);
    }

    private function event(?User $user, string $event): void
    {
        AuthenticationEvent::query()->create([
            'user_id' => $user?->id, 'event' => $event, 'tenant_id' => $user?->entra_tenant_id,
            'correlation_id' => (string) Str::uuid(), 'created_at' => now(),
        ]);
    }
}

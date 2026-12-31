<?php

namespace App\Services;

use App\Models\MobileAccessToken;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Sign-in of the Android app: a one-minute code bound to the phone (PKCE), exchanged for a revocable token. */
final class MobileTokenService
{
    public const IDLE_DAYS = 30;

    public const MAX_DAYS = 90;

    public function issueCode(User $user, string $challenge, string $device): string
    {
        $code = Str::random(64);
        Cache::put($this->codeKey($code), ['user_id' => $user->id, 'challenge' => $challenge, 'device' => $device], 60);

        return $code;
    }

    /** @return array{token: string, user: User}|null null when the code is unknown, used, expired or from another phone */
    public function exchange(string $code, string $verifier): ?array
    {
        $key = $this->codeKey($code);
        // The lock makes the code single-use even when two requests arrive together. A failed attempt also uses it up.
        $grant = Cache::lock($key.':lock', 10)->block(5, fn () => Cache::pull($key));
        if (! is_array($grant)) return null;
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $user = User::query()->find($grant['user_id']);
        if (! hash_equals($grant['challenge'], $challenge) || ! $user?->isApproved()) return null;

        $token = Str::random(64);
        MobileAccessToken::query()->where('expires_at', '<', now())->delete();
        MobileAccessToken::query()->create([
            'user_id' => $user->id, 'token_hash' => hash('sha256', $token), 'device_name' => $grant['device'],
            'last_used_at' => now(), 'expires_at' => now()->addDays(self::MAX_DAYS),
        ]);

        return ['token' => $token, 'user' => $user];
    }

    public function find(?string $token): ?MobileAccessToken
    {
        if (blank($token)) return null;
        $record = MobileAccessToken::query()->with('user')->where('token_hash', hash('sha256', $token))->first();
        if ($record === null) return null;
        if ($record->expires_at->isPast() || $record->last_used_at->addDays(self::IDLE_DAYS)->isPast()) {
            $record->delete();

            return null;
        }
        if ($record->last_used_at->addHour()->isPast()) $record->forceFill(['last_used_at' => now()])->save();

        return $record;
    }

    private function codeKey(string $code): string
    {
        return 'mobile-sign-in:'.hash('sha256', $code);
    }
}

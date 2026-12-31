<?php

namespace App\Http\Middleware;

use App\Services\MobileTokenService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signs in the owner of the phone's token for this request only. Website cookies are never accepted here. */
final class AuthenticateMobileToken
{
    public function __construct(private readonly MobileTokenService $tokens) {}

    public function handle(Request $request, Closure $next): Response
    {
        $record = $this->tokens->find($request->bearerToken());
        if ($record?->user === null) return response()->json(['message' => 'Sign in again to continue.'], 401);
        Auth::setUser($record->user);
        $request->attributes->set('mobile_token', $record);

        return $next($request);
    }
}

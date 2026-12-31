<?php

namespace App\Http\Middleware;

use App\Services\ModuleConfigurationService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Account approval and module checks for the mobile apps, answered as JSON instead of a redirect. */
final class EnsureMobileAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isApproved()) return response()->json(['message' => 'Workspace access is not active for this account.'], 401);
        if (! app(ModuleConfigurationService::class)->isEnabled('invoices')) return response()->json(['message' => 'RA Bills & Invoices is switched off.'], 404);
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}

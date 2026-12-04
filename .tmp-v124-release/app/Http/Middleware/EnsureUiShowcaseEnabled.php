<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureUiShowcaseEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('app.ui_showcase_enabled'), 404);

        return $next($request);
    }
}

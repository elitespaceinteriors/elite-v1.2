<?php

namespace App\Http\Middleware;

use App\Services\ModuleConfigurationService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureApplicationModuleEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $configuration = app(ModuleConfigurationService::class);
        $module = $configuration->moduleForPath('/'.$request->path());
        if ($module !== null && ! $configuration->isEnabled($module)) {
            abort(404);
        }

        return $next($request);
    }
}

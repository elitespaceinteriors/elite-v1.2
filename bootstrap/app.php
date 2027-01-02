<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\AuthenticateMobileToken;
use App\Http\Middleware\EnsureApprovedAccount;
use App\Http\Middleware\EnsureMobileAccess;
use App\Http\Middleware\EnsureApplicationModuleEnabled;
use App\Http\Middleware\RequestCorrelationId;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Console\Scheduling\Schedule;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->call(fn () => app(\App\Services\BackupManagerService::class)->runDue())
            ->everyMinute()->name('elite-backup-schedules')->withoutOverlapping(1440); // The name must come first.
        // Starts no extra processes, because the host may not allow them. Ends early when nothing is due.
        $schedule->call(fn () => app(\App\Services\MarketingDispatcher::class)->run())->everyMinute()->name('elite-marketing');
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['approved' => EnsureApprovedAccount::class, 'mobile.token' => AuthenticateMobileToken::class, 'mobile.access' => EnsureMobileAccess::class]);
        // Check the phone's token before looking up any record named in the address.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: AuthenticateMobileToken::class);
        $middleware->append(RequestCorrelationId::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->append(EnsureApplicationModuleEnabled::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['token', 'client_secret']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

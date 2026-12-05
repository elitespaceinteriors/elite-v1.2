<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\EnsureApprovedAccount;
use App\Http\Middleware\EnsureApplicationModuleEnabled;
use App\Http\Middleware\RequestCorrelationId;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Http\Request;
use Illuminate\Console\Scheduling\Schedule;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->call(fn () => app(\App\Services\BackupManagerService::class)->runDue())
            ->everyMinute()->withoutOverlapping(1440)->name('elite-backup-schedules');
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['approved' => EnsureApprovedAccount::class]);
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

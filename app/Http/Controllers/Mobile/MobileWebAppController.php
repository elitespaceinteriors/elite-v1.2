<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\AuthenticationEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;

/** The installable iPhone web app: its page, manifest, service worker and sign-in. */
class MobileWebAppController extends Controller
{
    public function shell(): Response
    {
        return response()->view('mobile.app')->header('Cache-Control', 'no-cache');
    }

    public function signIn(Request $request): RedirectResponse
    {
        if ($request->user()) return redirect()->route('invoices.app.shell');
        $request->session()->put('url.intended', route('invoices.app.shell'));

        return redirect()->route($request->boolean('administrator') ? 'installation.local-login' : 'login');
    }

    public function signOut(Request $request): JsonResponse
    {
        $user = $request->user();
        AuthenticationEvent::query()->create(['user_id' => $user->id, 'event' => 'signout_succeeded', 'tenant_id' => $user->entra_tenant_id, 'correlation_id' => (string) Str::uuid(), 'created_at' => now()]);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Signed out.']);
    }

    public function manifest(): JsonResponse
    {
        $scope = route('invoices.app.shell', [], false);

        return response()->json([
            'id' => $scope, 'name' => 'Elite RA Bills', 'short_name' => 'RA Bills', 'description' => 'Measure on site and submit RA bills.',
            'start_url' => $scope, 'scope' => $scope, 'display' => 'standalone', 'orientation' => 'portrait',
            'background_color' => '#F7F6F4', 'theme_color' => '#F7F6F4', 'lang' => 'en',
            'icons' => [
                ['src' => '/images/ra-bills-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => '/images/ra-bills-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
                ['src' => '/images/ra-bills-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES);
    }

    /** Keeps the app's own page, script and style on the phone. Bill data is never cached here. */
    public function worker(): Response
    {
        $shell = route('invoices.app.shell', [], false);
        $path = fn (string $asset): string => (string) parse_url(Vite::asset($asset), PHP_URL_PATH);
        $files = [$shell, $path('resources/js/mobile/app.js'), $path('resources/css/mobile.css'), '/images/ra-bills-180.png'];
        $script = 'const SHELL='.json_encode($shell, JSON_UNESCAPED_SLASHES).',FILES='.json_encode($files, JSON_UNESCAPED_SLASHES).',CACHE="ra-bills-'.substr(hash('sha256', implode('|', $files).filemtime(resource_path('views/mobile/app.blade.php'))), 0, 12).'";'
            .<<<'JS'

self.addEventListener('install', (event) => event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(FILES)).then(() => self.skipWaiting())));
self.addEventListener('activate', (event) => event.waitUntil(caches.keys()
    .then((keys) => Promise.all(keys.filter((key) => key.startsWith('ra-bills-') && key !== CACHE).map((key) => caches.delete(key)))).then(() => self.clients.claim())));
self.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);
    if (event.request.method !== 'GET' || url.origin !== location.origin) return;
    if (event.request.mode === 'navigate' && url.pathname === SHELL) {
        event.respondWith(fetch(event.request).catch(() => caches.match(SHELL)));
    } else if (FILES.includes(url.pathname) && url.pathname !== SHELL) {
        event.respondWith(caches.match(event.request).then((saved) => saved ?? fetch(event.request)));
    }
});
JS;

        return response($script, 200, ['Content-Type' => 'text/javascript; charset=utf-8', 'Cache-Control' => 'no-cache', 'Service-Worker-Allowed' => route('invoices.app.shell', [], false)]);
    }
}

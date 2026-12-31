<!doctype html>
<html lang="en">
<head>
    {{-- Saved on the phone for offline use: never put anything about the signed-in user in this page. --}}
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Elite RA Bills</title>
    <meta name="theme-color" content="#F7F6F4">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="RA Bills">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="format-detection" content="telephone=no">
    <link rel="manifest" href="{{ route('invoices.app.manifest', [], false) }}">
    <link rel="apple-touch-icon" href="/images/ra-bills-180.png">
    <link rel="icon" href="/images/ra-bills-192.png">
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600&family=Manrope:wght@600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/mobile.css', 'resources/js/mobile/app.js'])
</head>
<body>
    <div id="app"><noscript>Turn on JavaScript to use Elite RA Bills.</noscript></div>
    <div id="toast" role="status" hidden></div>
</body>
</html>

<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Sign in · Elite MBOQ</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600&family=JetBrains+Mono:wght@400;500&family=Manrope:wght@600;700&display=swap" rel="stylesheet">@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="login-body"><main class="login-card">
    <div class="login-brand"><span class="brand-mark brand-mark-large">E</span><p>ELITE SPACE INTERIORS</p><h1>BOQ & Quotations</h1><span>Private workspace</span></div>
    @if(session('auth_error'))<div class="alert alert-danger" role="alert">{{ session('auth_error') }}</div>@endif
    @if(session('auth_status'))<div class="alert alert-info" role="status">{{ session('auth_status') }}</div>@endif
    <a href="{{ route('auth.microsoft.redirect') }}" class="ui-button button button-primary login-button"><span class="microsoft-mark" aria-hidden="true"><i></i><i></i><i></i><i></i></span>Continue with Microsoft</a>
    <p class="login-note">Sign in with your organization account. Workspace access requires administrator approval.</p>
    @if($devAuthEnabled)<div class="dev-preview"><strong>Local development only</strong><p>Uses synthetic preview data and a temporary local administrator role. No commercial records are saved.</p><form method="POST" action="{{ route('dev.login') }}">@csrf<button class="ui-button button button-secondary login-button" type="submit">Open demo workspace</button></form></div>@endif
</main><x-app-version /></body></html>

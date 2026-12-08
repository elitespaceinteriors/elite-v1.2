<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Administrator sign in · Elite MBOQ</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600&family=JetBrains+Mono:wght@400;500&family=Manrope:wght@600;700&display=swap" rel="stylesheet">@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="login-body"><main class="login-card"><h1>Administrator sign in</h1><p class="mt-2 mb-6 text-muted">Use the recovery administrator credentials created during installation.</p>
@if(session('auth_error'))<p role="alert" class="alert alert-danger">{{ session('auth_error') }}</p>@endif
@if(session('auth_status'))<p role="status" class="alert alert-info">{{ session('auth_status') }}</p>@endif
@if($errors->any())<div role="alert" class="alert alert-danger">{{ $errors->first() }}</div>@endif
<form method="POST" action="{{ route('installation.authenticate') }}" class="space-y-4">@csrf
<label class="block">Email<input class="input mt-2 w-full" type="email" name="email" required autocomplete="username"></label>
<label class="block">Password<input class="input mt-2 w-full" type="password" name="password" required autocomplete="current-password"></label>
<button class="ui-button button button-primary" type="submit">Sign in</button></form><a class="block mt-6" href="{{ route('login') }}">Microsoft sign in</a></main><x-app-version /></body></html>

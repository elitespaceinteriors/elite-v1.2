<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Connect Elite RA Bills</title>@vite(['resources/css/app.css'])</head>
<body class="login-body"><main class="login-card">
    <div class="login-brand"><span class="brand-mark brand-mark-large">E</span><p>ELITE SPACE INTERIORS</p><h1>Elite RA Bills</h1><span>Connect {{ $device }}</span></div>
    @if ($user)
        <p class="login-note">You are signed in as <strong>{{ $user->name }}</strong>. Only continue if you opened this page from the Elite RA Bills app.</p>
        <form method="POST" action="{{ route('mobile.connect.approve') }}">@csrf
            @foreach (compact('challenge', 'state', 'device') as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
            <button class="ui-button button button-primary login-button" style="min-height:48px" type="submit">Continue as {{ $user->name }}</button>
        </form>
        <form method="POST" action="{{ route('mobile.connect.switch') }}" style="margin-top:12px">@csrf
            @foreach (compact('challenge', 'state', 'device') as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
            <button class="ui-button button button-secondary login-button" style="min-height:48px" type="submit">Use another account</button>
        </form>
    @else
        <a href="{{ route('login') }}" class="ui-button button button-primary login-button" style="min-height:48px">Sign in with Microsoft</a>
        <a href="{{ route('installation.local-login') }}" class="ui-button button button-secondary login-button" style="min-height:48px;margin-top:12px">Administrator sign-in</a>
        <p class="login-note">You will return to the app after signing in.</p>
    @endif
</main></body></html>

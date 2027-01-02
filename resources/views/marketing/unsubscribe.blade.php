<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><meta name="referrer" content="no-referrer">
    <title>Stop messages</title>
    @vite(['resources/css/app.css'])
</head>
<body class="login-body">
<main style="display:grid;min-height:100vh;place-items:center;padding:20px">
    <section class="panel" style="width:100%;max-width:440px;padding:28px">
        @if($done)
            <h1 class="page-title">You're unsubscribed</h1>
            <p style="margin-top:10px">{{ $address }} won't get any more {{ $channel === 'email' ? 'campaign emails' : 'WhatsApp campaigns' }} from Elite Space Interiors.</p>
        @else
            <h1 class="page-title">Stop {{ $channel === 'email' ? 'these emails' : 'these WhatsApp messages' }}?</h1>
            <p style="margin:10px 0 18px">We'll stop sending campaigns to {{ $address }}.</p>
            <form method="post">@csrf<button class="ui-button button button-primary" type="submit">Unsubscribe</button></form>
        @endif
    </section>
</main>
</body>
</html>

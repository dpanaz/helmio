<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Opening the secure portal · Helmio</title>
    <style>
        body { margin:0; min-height:100vh; display:grid; place-items:center; background:#020617; color:#f8fafc; font-family:Inter, ui-sans-serif, system-ui, sans-serif; }
        main { max-width:32rem; padding:2rem; text-align:center; }
        .spinner { width:2.5rem; height:2.5rem; margin:0 auto 1.5rem; border:3px solid #1e293b; border-top-color:#60a5fa; border-radius:50%; animation:spin .8s linear infinite; }
        h1 { margin:0; font-size:1.6rem; letter-spacing:-.03em; }
        p { color:#94a3b8; line-height:1.7; }
        a { color:#93c5fd; font-weight:600; }
        @keyframes spin { to { transform:rotate(360deg); } }
    </style>
    <noscript><meta http-equiv="refresh" content="1;url={{ $portalUrl }}"></noscript>
</head>
<body>
    <main>
        <div class="spinner" role="status" aria-label="Loading"></div>
        <h1>Opening the secure connection portal</h1>
        <p>You’ll leave Helmio for a moment to choose your brokerage and sign in. That page can take a few seconds to appear. Helmio never sees your brokerage password, and the connection is read-only.</p>
        <p><a href="{{ $portalUrl }}">Continue to the secure portal</a></p>
    </main>
    <script>
        window.setTimeout(function () {
            window.location.replace(@json($portalUrl));
        }, 700);
    </script>
</body>
</html>

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>School Manager</title>
        <link rel="icon" type="image/x-icon" href="/favicon.ico">
        <link rel="icon" type="image/png" href="/logo.png">
        @routes
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @inertiaHead
        <style>
            #app-loading { display:flex; align-items:center; justify-content:center; height:100vh; background:#f3f4f6; }
            #app-loading .spinner { width:40px; height:40px; border:4px solid #e5e7eb; border-top-color:#2c5f2d; border-radius:50%; animation:spin .8s linear infinite; }
            @keyframes spin { to { transform:rotate(360deg); } }
        </style>
    </head>
    <body class="font-sans antialiased">
        <div id="app-loading"><div class="spinner"></div></div>
        @inertia
        <script>
            // Hide loading spinner once Vue app mounts
            const observer = new MutationObserver(() => {
                const appEl = document.getElementById('app');
                if (appEl && appEl.children.length > 0) {
                    const loader = document.getElementById('app-loading');
                    if (loader) loader.remove();
                    observer.disconnect();
                }
            });
            observer.observe(document.body, { childList: true, subtree: true });
        </script>
    </body>
</html>

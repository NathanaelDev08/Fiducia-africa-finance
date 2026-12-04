<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="theme-color" content="#1a3a6a">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        <meta name="apple-mobile-web-app-title" content="Fiducia Africa">
        <link rel="manifest" href="/manifest.json">
        <link rel="apple-touch-icon" href="/icons/icon-192.png">
        <link rel="icon" type="image/png" href="/images/logo.png">

        <title inertia>FIDUCIA AFRIC</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @routes
        @viteReactRefresh
        @vite(['resources/js/app.tsx', "resources/js/Pages/{$page['component']}.tsx"])
        @inertiaHead
        <!-- L'attribut hidden est prioritaire sur le display inline du panneau :
             sans cette règle, l'alerte restait visible par-dessus l'application. -->
        <style>
            #boot-alert[hidden] { display: none !important; }
        </style>
    </head>
    <body class="font-sans antialiased">
        @inertia

        <div id="boot-alert" hidden style="position:fixed;inset:0;z-index:9999;display:grid;place-items:center;padding:1.5rem;background:#f3f4f6;font-family:system-ui,sans-serif;color:#1f2937;text-align:center">
            <div style="max-width:28rem">
                <h1 style="color:#1a3a6a;font-size:1.35rem;margin:0 0 .5rem">L'application n'a pas pu démarrer</h1>
                <p style="line-height:1.6;margin:0 0 1rem">Un fichier en cache est probablement obsolète. Cliquez ci-dessous pour nettoyer et réessayer.</p>
                <a href="/reparer" style="display:inline-block;border-radius:.5rem;background:#1a3a6a;padding:.85rem 1.1rem;color:#fff;text-decoration:none;font-weight:600">Réparer et se connecter</a>
            </div>
        </div>

        <script>
            (function () {
                // 1. Purge un éventuel service worker hérité (une seule fois par session).
                try {
                    if ('serviceWorker' in navigator && !sessionStorage.getItem('fiducia-sw-clean')) {
                        navigator.serviceWorker.getRegistrations().then(function (regs) {
                            if (!regs.length) {
                                return;
                            }

                            sessionStorage.setItem('fiducia-sw-clean', '1');

                            Promise.all(regs.map(function (r) { return r.unregister(); }))
                                .then(function () { return window.caches ? caches.keys() : []; })
                                .then(function (keys) {
                                    return Promise.all(keys.map(function (k) { return caches.delete(k); }));
                                })
                                .then(function () { window.location.reload(); })
                                .catch(function () {});
                        }).catch(function () {});
                    }
                } catch (e) {}

                // 2. Filet de sécurité : n'afficher le recours que si React ne
                //    monte vraiment pas, et le retirer dès que l'application est là.
                //    Un premier chargement lent (mobile) ne doit pas bloquer l'accès.
                (function () {
                    var alert = document.getElementById('boot-alert');
                    var started = Date.now();

                    var timer = setInterval(function () {
                        var app = document.getElementById('app');
                        var mounted = !!(app && app.children.length > 0);

                        if (mounted) {
                            if (alert) {
                                alert.hidden = true;
                            }
                            clearInterval(timer);
                            return;
                        }

                        if (alert && Date.now() - started > 15000) {
                            alert.hidden = false;
                        }

                        if (Date.now() - started > 90000) {
                            clearInterval(timer);
                        }
                    }, 1000);
                })();
            })();
        </script>
    </body>
</html>

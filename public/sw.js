// Service worker d'auto-désinstallation.
//
// L'ancien service worker mettait en cache une page « Connexion indisponible »
// et pouvait y bloquer les utilisateurs dès qu'une requête échouait
// (DNS opérateur instable, coupure réseau, cache corrompu).
//
// Ce fichier purge tous les caches, retire le service worker puis recharge
// une seule fois les onglets ouverts. Il ne réinstalle rien.

self.addEventListener('install', () => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        try {
            const keys = await caches.keys();
            await Promise.all(keys.map((key) => caches.delete(key)));
        } catch (error) {
            // Rien à purger.
        }

        try {
            await self.registration.unregister();
        } catch (error) {
            // Déjà désinscrit.
        }

        try {
            const clients = await self.clients.matchAll({ type: 'window' });
            clients.forEach((client) => {
                try {
                    client.navigate(client.url);
                } catch (error) {
                    // Navigation impossible : l'onglet se rechargera seul.
                }
            });
        } catch (error) {
            // Aucun client à recharger.
        }
    })());
});

// Aucune interception : tout passe directement au réseau.
self.addEventListener('fetch', () => {});

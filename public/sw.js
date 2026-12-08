/* Suivora360 — service worker minimal.
   - Ne met JAMAIS en cache les pages de l'application (données privées).
   - Garde en cache les images/styles/scripts pour un affichage plus rapide.
   - Hors connexion : affiche une page claire au lieu de l'erreur du navigateur. */
const VERSION = 'suivora-v1';
const STATIQUES = ['/hors-ligne.html', '/assets/img/icon-192.png', '/assets/img/logo-full.png'];

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(VERSION).then((c) => c.addAll(STATIQUES)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches.keys().then((cles) => Promise.all(cles.filter((c) => c !== VERSION).map((c) => caches.delete(c)))).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (e) => {
  const req = e.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).catch(() => caches.match('/hors-ligne.html')));
    return;
  }
  if (url.pathname.startsWith('/assets/')) {
    e.respondWith(
      caches.open(VERSION).then((cache) =>
        cache.match(req).then((hit) => {
          const reseau = fetch(req).then((rep) => { if (rep.ok) cache.put(req, rep.clone()); return rep; }).catch(() => hit);
          return hit || reseau;
        })
      )
    );
  }
});

/* Notifications "push" : le serveur envoie un simple signal, on va lire la dernière alerte non lue puis on l'affiche. */
self.addEventListener('push', (e) => {
  e.waitUntil(
    fetch('/index.php?r=push/derniere', { credentials: 'same-origin', cache: 'no-store' })
      .then((r) => r.json())
      .catch(() => ({ titre: 'Suivora360', message: 'Vous avez une nouvelle notification.', lien: '/index.php?r=notifications', id: 0 }))
      .then((n) =>
        self.registration.showNotification(n.titre || 'Suivora360', {
          body: n.message || '',
          icon: '/assets/img/icon-192.png',
          badge: '/assets/img/icon-192.png',
          tag: 'suivora-' + (n.id || 'x'),
          data: { lien: n.lien || '/index.php?r=notifications' },
        })
      )
  );
});

self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  const lien = (e.notification.data && e.notification.data.lien) || '/index.php?r=notifications';
  e.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((fenetres) => {
      for (const f of fenetres) {
        if ('focus' in f) { f.navigate(lien).catch(() => {}); return f.focus(); }
      }
      return self.clients.openWindow(lien);
    })
  );
});

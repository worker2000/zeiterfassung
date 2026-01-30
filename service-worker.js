/**
 * Service Worker für Zeiterfassung PWA
 * Ermöglicht Offline-Funktionalität und schnelles Laden
 */

const CACHE_NAME = 'zeiterfassung-v9';
const urlsToCache = [
  '/zeiterfassung/',
  '/zeiterfassung/index.html',
  '/zeiterfassung/assets/css/style.css',
  '/zeiterfassung/assets/js/app.js',
  '/zeiterfassung/manifest.json'
];

// Installation - Cache wichtige Dateien
self.addEventListener('install', event => {
  console.log('Service Worker: Installing...');
  event.waitUntil(
    caches.open(CACHE_NAME)
      .then(cache => {
        console.log('Service Worker: Caching files');
        return cache.addAll(urlsToCache);
      })
      .then(() => self.skipWaiting())
  );
});

// Aktivierung - Alte Caches löschen
self.addEventListener('activate', event => {
  console.log('Service Worker: Activating...');
  event.waitUntil(
    caches.keys().then(cacheNames => {
      return Promise.all(
        cacheNames.map(cache => {
          if (cache !== CACHE_NAME) {
            console.log('Service Worker: Clearing old cache');
            return caches.delete(cache);
          }
        })
      );
    }).then(() => self.clients.claim())
  );
});

// Fetch - Network First, Cache Fallback für API
// Cache First für statische Assets
self.addEventListener('fetch', event => {
  const { request } = event;
  const url = new URL(request.url);

  // API Requests: Network First
  if (url.pathname.includes('/api/')) {
    event.respondWith(
      fetch(request)
        .then(response => {
          // Session-Checks und Auth NIEMALS cachen!
          if (url.pathname.includes('/auth.php')) {
            console.log('[ServiceWorker] Auth Request - NICHT cachen');
            return response;
          }

          // Speichere nur andere erfolgreiche GET Requests im Cache
          if (request.method === 'GET' && response.status === 200) {
            const responseClone = response.clone();
            caches.open(CACHE_NAME).then(cache => {
              cache.put(request, responseClone);
            });
          }
          return response;
        })
        .catch(() => {
          // Session-Checks NICHT aus Cache - immer Fehler zeigen
          if (url.pathname.includes('/auth.php')) {
            console.log('[ServiceWorker] Auth Request offline - kein Cache');
            return new Response(
              JSON.stringify({
                success: false,
                error: 'Offline - keine Verbindung zum Server',
                offline: true
              }),
              {
                headers: { 'Content-Type': 'application/json' },
                status: 503
              }
            );
          }

          // Bei Offline: Nutze Cache für andere Requests
          return caches.match(request).then(response => {
            return response || new Response(
              JSON.stringify({
                success: false,
                error: 'Offline - keine Verbindung zum Server',
                offline: true
              }),
              {
                headers: { 'Content-Type': 'application/json' },
                status: 503
              }
            );
          });
        })
    );
    return;
  }

  // Statische Assets: Cache First
  event.respondWith(
    caches.match(request)
      .then(response => {
        if (response) {
          return response;
        }
        return fetch(request).then(response => {
          // Nur erfolgreiche Responses cachen
          if (!response || response.status !== 200 || response.type === 'error') {
            return response;
          }
          const responseClone = response.clone();
          caches.open(CACHE_NAME).then(cache => {
            cache.put(request, responseClone);
          });
          return response;
        });
      })
  );
});

// Background Sync für offline erstellte Einträge (optional)
self.addEventListener('sync', event => {
  if (event.tag === 'sync-time-entries') {
    event.waitUntil(syncTimeEntries());
  }
});

async function syncTimeEntries() {
  // Hier könnte man offline gespeicherte Einträge synchronisieren
  console.log('Service Worker: Syncing time entries...');
}

// Push Notifications (optional für zukünftige Erweiterungen)
self.addEventListener('push', event => {
  const options = {
    body: event.data ? event.data.text() : 'Neue Benachrichtigung',
    icon: '/zeiterfassung/assets/icons/icon-192x192.png',
    badge: '/zeiterfassung/assets/icons/icon-72x72.png',
    vibrate: [200, 100, 200]
  };

  event.waitUntil(
    self.registration.showNotification('Zeiterfassung', options)
  );
});

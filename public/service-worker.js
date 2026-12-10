const CACHE_NAME = 'rincon-ganadero-static-v6';
// Páginas autenticadas para abrir formularios sin conexión. Se borra al cerrar sesión.
const PAGES_CACHE = 'rincon-ganadero-pages-v1';
// Teselas Sentinel-2 2016 (CC BY 4.0) de las fincas descargadas y fotos de los animales.
const TILES_CACHE = 'rincon-ganadero-tiles-v1';
const PHOTOS_CACHE = 'rincon-ganadero-photos-v1';
const OFFLINE_PAGES = /\/(dashboard|offline|animals|farms|calendar|weights|milk-production|reproduction|animal-movements|finance\/transactions)(?:\/|$)/;
const NAVIGATION_TIMEOUT_MS = 6000;
const SYNC_TAG = 'rincon-ganadero-sync';
const OFFLINE_URL = new URL('./offline.html', self.location).href;
const BUILD_MANIFEST_URL = new URL('./build/manifest.json', self.location).href;
const PRECACHE_URLS = [
	OFFLINE_URL,
	new URL('./manifest.json', self.location).href,
	new URL('./favicon.ico', self.location).href,
	new URL('./images/rincon-ganadero.png', self.location).href,
	new URL('./images/pwa/apple-touch-icon.png', self.location).href,
	new URL('./images/pwa/icon-192.png', self.location).href,
	new URL('./images/pwa/icon-512.png', self.location).href,
	new URL('./images/cattle/gir-cabeza.webp', self.location).href,
];
const CDN_ASSET = /^https:\/\/unpkg\.com\/(leaflet@|@geoman-io\/leaflet-geoman-free@)/;
const SATELLITE_TILE = /^https:\/\/tiles\.maps\.eox\.at\/wmts\/1\.0\.0\/s2cloudless_3857\//;

/** Todos los archivos del build de Vite, para que cualquier pantalla abra sin conexión. */
const buildFiles = async () => {
	const response = await fetch(BUILD_MANIFEST_URL, { cache: 'no-store' });
	if (!response.ok) return [];
	const manifest = await response.json();
	const files = new Set();
	Object.values(manifest).forEach((entry) => {
		if (entry.file) files.add(entry.file);
		(entry.css || []).forEach((file) => files.add(file));
	});

	return [...files].map((file) => new URL(`./build/${file}`, self.location).href);
};

self.addEventListener('install', (event) => {
	event.waitUntil((async () => {
		const cache = await caches.open(CACHE_NAME);
		await cache.addAll(PRECACHE_URLS);
		try {
			await cache.addAll(await buildFiles());
		} catch { /* si falla, los archivos se guardan al usarlos */ }
		await self.skipWaiting();
	})());
});

self.addEventListener('activate', (event) => {
	event.waitUntil((async () => {
		const cacheNames = await caches.keys();
		await Promise.all(cacheNames
			.filter((cacheName) => (cacheName.startsWith('rincon-ganadero-static-') && cacheName !== CACHE_NAME)
				|| (cacheName.startsWith('rincon-ganadero-pages-') && cacheName !== PAGES_CACHE))
			.map((cacheName) => caches.delete(cacheName)));

		// Archivos de builds anteriores ya no se usan: se borran para no llenar el teléfono.
		try {
			const current = new Set(await buildFiles());
			const cache = await caches.open(CACHE_NAME);
			const keys = await cache.keys();
			await Promise.all(keys
				.filter((request) => request.url.includes('/build/assets/') && current.size && !current.has(request.url))
				.map((request) => cache.delete(request)));
		} catch { /* sin conexión: se limpia en la próxima activación */ }

		await self.clients.claim();
	})());
});

const cacheFirst = async (request, cacheName) => {
	const cached = await caches.match(request, { cacheName });
	if (cached) return cached;

	const response = await fetch(request);
	if (response.ok || response.type === 'opaque') {
		const cache = await caches.open(cacheName);
		await cache.put(request, response.clone());
	}

	return response;
};

const staleWhileRevalidate = async (request, cacheName) => {
	const cache = await caches.open(cacheName);
	const cached = await cache.match(request);
	const network = fetch(request).then((response) => {
		if (response.ok) cache.put(request, response.clone());

		return response;
	}).catch(() => cached || Response.error());

	return cached || network;
};

/**
 * Páginas: primero la red, pero si la señal es tan débil que no responde en 6 s y hay copia
 * guardada, se muestra la copia (los datos se sincronizan aparte).
 */
const navigate = async (event, requestUrl) => {
	const cacheKey = requestUrl.pathname + requestUrl.search;
	const cached = await caches.match(cacheKey, { cacheName: PAGES_CACHE })
		|| await caches.match(requestUrl.pathname, { cacheName: PAGES_CACHE, ignoreSearch: true });

	const network = fetch(event.request).then(async (response) => {
		if (response.ok && !response.redirected && OFFLINE_PAGES.test(requestUrl.pathname)) {
			const cache = await caches.open(PAGES_CACHE);
			await cache.put(cacheKey, response.clone());
		}

		return response;
	});

	const timeout = cached ? new Promise((resolve) => { setTimeout(() => resolve(cached), NAVIGATION_TIMEOUT_MS); }) : null;

	try {
		return await (timeout ? Promise.race([network, timeout]) : network);
	} catch {
		return cached || await caches.match(OFFLINE_URL) || Response.error();
	}
};

self.addEventListener('fetch', (event) => {
	const { request } = event;

	if (request.method !== 'GET') return;

	const requestUrl = new URL(request.url);

	if (SATELLITE_TILE.test(request.url)) {
		event.respondWith(cacheFirst(request, TILES_CACHE).catch(() => Response.error()));

		return;
	}

	if (CDN_ASSET.test(request.url)) {
		event.respondWith(cacheFirst(request, CACHE_NAME).catch(() => Response.error()));

		return;
	}

	if (requestUrl.origin !== self.location.origin) return;

	if (request.mode === 'navigate') {
		event.respondWith(navigate(event, requestUrl));

		return;
	}

	if (requestUrl.pathname.includes('/storage/') && request.destination === 'image') {
		event.respondWith(staleWhileRevalidate(request, PHOTOS_CACHE));

		return;
	}

	if (requestUrl.pathname.includes('/build/assets/') && /\.(?:css|js|woff2?|ttf|svg)$/i.test(requestUrl.pathname)) {
		event.respondWith(cacheFirst(request, CACHE_NAME).catch(() => Response.error()));
	}
});

/* ---------------------------------------------------------------- Background Sync */

const idbRequest = (request) => new Promise((resolve, reject) => {
	request.onsuccess = () => resolve(request.result);
	request.onerror = () => reject(request.error);
});

/**
 * Envía la cola cuando el sistema recupera la conexión aunque la app esté cerrada (Chrome y Android).
 * Si hay una pestaña abierta, ella se encarga (tiene la lógica completa). Las operaciones que dependen
 * de un animal aún no sincronizado esperan a que se abra la app.
 */
const replayQueue = async () => {
	const windows = await self.clients.matchAll({ type: 'window' });
	if (windows.length) {
		windows.forEach((client) => client.postMessage({ type: SYNC_TAG }));

		return;
	}

	const status = await fetch(new URL('./offline/status', self.location).href, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
	if (!status.ok) return;
	const { csrf_token: token, user_id: userId } = await status.json();

	const database = await idbRequest(indexedDB.open('rincon-ganadero'));
	if (!database.objectStoreNames.contains('operations')) return;
	const all = await idbRequest(database.transaction('operations').objectStore('operations').getAll());
	const deviceId = (await idbRequest(database.transaction('meta').objectStore('meta').get('device-id')))?.value;
	const queue = all
		.filter((operation) => operation.kind === 'replay' && operation.status === 'pending' && !operation.depends_on && !operation.creates && operation.user_id === userId && deviceId)
		.sort((a, b) => String(a.created_at).localeCompare(String(b.created_at)));

	for (const operation of queue) {
		const body = new FormData();
		(operation.fields || []).forEach(([key, value]) => (value?.blob instanceof Blob ? body.append(key, value.blob, value.name || 'foto.jpg') : body.append(key, value ?? '')));
		Object.entries(operation.original || {}).forEach(([key, value]) => body.append(`_offline_original[${key}]`, value ?? ''));
		if (operation.force) body.append('_offline_force', '1');

		const response = await fetch(new URL(operation.url, self.location).href, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token, 'X-Offline-Operation': operation.id, 'X-Offline-Device': deviceId, 'X-Offline-Farm': String(operation.farm_id), 'X-Offline-Captured-At': operation.created_at },
			body,
		});

		if (response.status >= 500 || [401, 419, 429].includes(response.status)) throw new Error('retry');
		const result = await response.json().catch(() => ({}));
		const store = database.transaction('operations', 'readwrite').objectStore('operations');

		if (result.status === 'synced') {
			await idbRequest(store.delete(operation.id));
		} else {
			await idbRequest(store.put({ ...operation, status: result.status === 'conflict' ? 'conflict' : 'needs_review', last_error: result.message || null, conflict_fields: result.fields || null, attempts: (operation.attempts || 0) + 1 }));
		}
	}
};

self.addEventListener('sync', (event) => {
	if (event.tag === SYNC_TAG) event.waitUntil(replayQueue());
});

/* ---------------------------------------------------------------- Notificaciones */

self.addEventListener('push', (event) => {
	let data = {};
	try { data = event.data ? event.data.json() : {}; } catch { data = { title: 'Rincón Ganadero', body: event.data?.text() || 'Tienes un nuevo recordatorio.' }; }
	event.waitUntil(self.registration.showNotification(data.title || 'Rincón Ganadero', {
		body: data.body || 'Tienes un nuevo recordatorio ganadero.',
		icon: '/images/pwa/icon-192.png',
		badge: '/images/pwa/icon-192.png',
		data: { url: data.url || '/notifications' },
	}));
});

self.addEventListener('notificationclick', (event) => {
	event.notification.close();
	event.waitUntil(clients.openWindow(event.notification.data?.url || '/notifications'));
});

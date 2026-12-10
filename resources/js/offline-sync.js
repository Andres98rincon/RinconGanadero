import Swal from 'sweetalert2';
import { db, deviceId, getMeta, isTempId, setMeta, uuid } from './offline/db';
import { hideLoading, resetSubmitting, startSubmitLoading } from './loading';

/**
 * Modo sin conexión de Rincón Ganadero (Offline First).
 *
 * Captura: los formularios marcados con data-offline-form se guardan tal cual en IndexedDB cuando no
 * hay conexión (las fotos se comprimen antes). Envío: al volver la conexión cada formulario se reenvía
 * a su ruta de siempre con la cabecera X-Offline-Operation, así el servidor aplica las mismas
 * validaciones y permisos y, con el UUID, nunca lo aplica dos veces. Descarga: cada finca elegida se
 * copia al dispositivo (completa la primera vez, luego solo los cambios) para consultarla sin internet.
 *
 * Disparadores de sincronización: abrir la app, volver a la pestaña, recuperar la conexión, el botón
 * manual, un latido periódico y Background Sync del service worker donde exista.
 */

const SYNC_LOCK = 'rincon-ganadero-sync';
const PAGES_CACHE = 'rincon-ganadero-pages-v1';
const TILES_CACHE = 'rincon-ganadero-tiles-v1';
const REQUEST_TIMEOUT_MS = 8000;
const SEND_TIMEOUT_MS = 45000;
const HEARTBEAT_ONLINE_MS = 120000;
const HEARTBEAT_OFFLINE_MS = 20000;
const PULL_INTERVAL_MS = 5 * 60000;
const FULL_REFRESH_MS = 24 * 3600000;
const HISTORY_DAYS = 400;
const STORAGE_WARNING_RATIO = 0.8;
const IMAGE_MAX_SIDE = 1600;
const IMAGE_QUALITY = 0.8;

const LEGACY_LABELS = { animal_event: 'Evento de bitácora', weight: 'Pesaje', milk_production: 'Producción de leche' };
const FORM_LABELS = {
	'animal-event': 'Evento de bitácora',
	weight: 'Pesaje',
	'milk-production': 'Producción de leche',
	'animal-create': 'Registro de animal',
	'animal-update': 'Edición de animal',
	reproduction: 'Evento reproductivo',
	movement: 'Movimiento de animal',
	transaction: 'Movimiento financiero',
	landmark: 'Punto del mapa',
	paddock: 'Potrero del mapa',
	boundary: 'Lindero de la finca',
};

const meta = (name) => document.querySelector(`meta[name="${name}"]`)?.content || null;

const config = {
	statusUrl: meta('offline-status-url'),
	legacyUrl: meta('offline-sync-url'),
	snapshotUrl: meta('offline-snapshot-url'),
	operationsUrl: meta('offline-operations-url'),
	appUrl: meta('offline-app-url'),
	userId: Number(meta('offline-user-id')) || null,
};

const state = {
	connection: navigator.onLine ? 'checking' : 'offline',
	syncing: false,
	downloading: null,
	sessionExpired: false,
	lastError: null,
	operations: [],
	farms: [],
	downloadedFarms: [],
	lastSyncAt: null,
	storage: null,
	retryDelayMs: 0,
	retryTimer: null,
	heartbeatTimer: null,
};

const channel = 'BroadcastChannel' in window ? new BroadcastChannel('rincon-ganadero-offline') : null;

const emit = () => window.dispatchEvent(new CustomEvent('rg-offline-change', { detail: state }));
const notifyOtherTabs = () => channel?.postMessage({ type: 'changed' });
const now = () => new Date().toISOString();

/* ------------------------------------------------------------------- Cola */

const refreshOperations = async () => {
	state.operations = await db.operations.where('user_id').equals(config.userId ?? 0).sortBy('created_at').catch(() => []);
	state.downloadedFarms = await db.farms.where('user_id').equals(config.userId ?? 0).toArray().catch(() => []);
	state.lastSyncAt = await getMeta(`last-sync-${config.userId}`);

	return state.operations;
};

const pendingOperations = () => state.operations.filter((operation) => operation.status === 'pending');
const reviewOperations = () => state.operations.filter((operation) => operation.status !== 'pending');
const hasPhotos = (operation) => (operation.fields || []).some(([, value]) => value?.blob instanceof Blob);

export const activeFarmId = () => Number(localStorage.getItem(`rg-active-farm-${config.userId}`)) || state.downloadedFarms[0]?.id || null;
export const setActiveFarm = (farmId) => localStorage.setItem(`rg-active-farm-${config.userId}`, String(farmId));

/**
 * Guarda una operación en la cola. La usan los formularios del sitio y las vistas sin conexión.
 *
 * @param {{url: string, method?: string, fields: Array<[string, any]>, farmId: number, label: string, summary?: string, creates?: string, dependsOn?: string, original?: Record<string, any>}} operation
 */
export const queueOperation = async ({ url, method = 'POST', fields, farmId, label, summary = '', creates = null, dependsOn = null, original = null }) => {
	if (!farmId) throw new Error('missing-farm');

	const record = {
		id: uuid(),
		kind: 'replay',
		user_id: config.userId,
		farm_id: Number(farmId),
		url: new URL(url, window.location.origin).pathname,
		method,
		fields,
		original,
		label,
		summary,
		creates,
		depends_on: dependsOn,
		status: 'pending',
		attempts: 0,
		created_at: now(),
		updated_at: now(),
	};

	await db.operations.put(record);
	await refreshOperations();
	render();
	notifyOtherTabs();
	registerBackgroundSync();

	return record;
};

/* --------------------------------------------------------- Conectividad */

const fetchWithTimeout = (url, options = {}, timeout = REQUEST_TIMEOUT_MS) => {
	const controller = new AbortController();
	const timer = window.setTimeout(() => controller.abort(), timeout);

	return fetch(url, { credentials: 'same-origin', cache: 'no-store', ...options, signal: controller.signal })
		.finally(() => window.clearTimeout(timer));
};

const csrfToken = () => meta('csrf-token');

const updateCsrfToken = (token) => {
	if (!token) return;
	document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', token);
	document.querySelectorAll('input[name="_token"]').forEach((input) => { input.value = token; });
};

/**
 * navigator.onLine solo indica que hay red, no que el servidor responda (wifi sin internet,
 * datos móviles sin señal). Por eso se confirma con una petición real y liviana al servidor.
 */
export const checkConnectivity = async (timeout = REQUEST_TIMEOUT_MS) => {
	if (!navigator.onLine || !config.statusUrl) {
		setConnection('offline');

		return false;
	}

	try {
		const response = await fetchWithTimeout(config.statusUrl, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }, timeout);

		if (response.status === 401 || response.status === 419) {
			state.sessionExpired = true;
			setConnection('online');

			return false;
		}

		if (!response.ok) {
			setConnection('offline');

			return false;
		}

		const data = await response.json();
		state.sessionExpired = false;
		state.farms = data.farms || [];
		setMeta(`farms-${config.userId}`, state.farms).catch(() => {});
		updateCsrfToken(data.csrf_token);
		setConnection('online');

		return true;
	} catch {
		setConnection('offline');

		return false;
	}
};

function setConnection(connection) {
	const changed = state.connection !== connection;
	state.connection = connection;
	render();

	if (changed) scheduleHeartbeat();
}

const scheduleHeartbeat = () => {
	window.clearTimeout(state.heartbeatTimer);
	state.heartbeatTimer = window.setTimeout(async () => {
		const wasOffline = state.connection !== 'online';
		const isReachable = await checkConnectivity();

		if (isReachable && (wasOffline || pendingOperations().length > 0)) await syncNow({ silent: !wasOffline });

		scheduleHeartbeat();
	}, state.connection === 'online' ? HEARTBEAT_ONLINE_MS : HEARTBEAT_OFFLINE_MS);
};

const scheduleRetry = () => {
	window.clearTimeout(state.retryTimer);
	state.retryDelayMs = Math.min(state.retryDelayMs ? state.retryDelayMs * 2 : 15000, 600000);
	state.retryTimer = window.setTimeout(() => syncNow({ silent: true }), state.retryDelayMs);
};

const registerBackgroundSync = () => {
	navigator.serviceWorker?.ready
		.then((registration) => registration.sync?.register('rincon-ganadero-sync'))
		.catch(() => {});
};

/* -------------------------------------------------------------- Envío */

const withSyncLock = (callback) => (navigator.locks?.request
	? navigator.locks.request(SYNC_LOCK, { ifAvailable: true }, (lock) => (lock ? callback() : null))
	: callback());

const buildBody = (operation) => {
	const body = new FormData();
	(operation.fields || []).forEach(([key, value]) => {
		if (value?.blob instanceof Blob) {
			body.append(key, value.blob, value.name || 'foto.jpg');
		} else if (key !== '_token') {
			body.append(key, value ?? '');
		}
	});
	Object.entries(operation.original || {}).forEach(([key, value]) => body.append(`_offline_original[${key}]`, value ?? ''));
	if (operation.force) body.append('_offline_force', '1');

	return body;
};

const sendOperation = async (operation, hasRetriedToken = false) => {
	const response = await fetchWithTimeout(operation.url, {
		method: 'POST',
		headers: {
			Accept: 'application/json',
			'X-Requested-With': 'XMLHttpRequest',
			'X-CSRF-TOKEN': csrfToken(),
			'X-Offline-Operation': operation.id,
			'X-Offline-Device': deviceId(),
			'X-Offline-Farm': String(operation.farm_id),
			'X-Offline-Captured-At': operation.created_at,
		},
		body: buildBody(operation),
	}, SEND_TIMEOUT_MS);

	if (response.status === 419 && !hasRetriedToken && await checkConnectivity()) return sendOperation(operation, true);

	if (response.status === 401 || response.status === 419) {
		state.sessionExpired = true;
		throw new Error('session-expired');
	}

	if (response.status === 429 || response.status >= 500) throw new Error(`retry-${response.status}`);

	const data = await response.json().catch(() => ({}));

	return {
		status: data.status || ({ 403: 'denied', 404: 'denied', 409: 'conflict', 422: 'invalid' }[response.status] ?? (response.ok ? 'synced' : 'invalid')),
		...data,
	};
};

/** Cuando un animal registrado sin conexión ya existe en el servidor, sus operaciones dependientes usan el id real. */
const replaceTemporaryId = async (tempId, realId) => {
	const dependents = await db.operations.where('depends_on').equals(tempId).toArray();

	await db.transaction('rw', db.operations, db.animals, db.events, async () => {
		for (const operation of dependents) {
			await db.operations.put({
				...operation,
				url: operation.url.replace(tempId, String(realId)),
				fields: operation.fields.map(([key, value]) => [key, value === tempId ? String(realId) : value]),
				depends_on: null,
			});
		}

		const local = await db.animals.get(tempId);
		if (local) {
			await db.animals.delete(tempId);
			await db.animals.put({ ...local, id: realId, _pending: false });
		}
		await db.events.where('animal_id').equals(tempId).modify({ animal_id: realId });
	});
};

const applyResult = async (operation, result) => {
	if (result.status === 'synced') {
		await db.operations.delete(operation.id);

		if (operation.creates && result.resource_id) await replaceTemporaryId(operation.creates, result.resource_id);

		return 'synced';
	}

	if (result.status === 'retry') throw new Error('retry');

	await db.operations.put({
		...operation,
		status: result.status === 'conflict' ? 'conflict' : 'needs_review',
		force: false,
		result_status: result.status,
		last_error: result.message || null,
		errors: result.errors || null,
		conflict_fields: result.fields || null,
		attempts: (operation.attempts || 0) + 1,
		updated_at: now(),
	});

	return 'review';
};

const sendLegacy = async (operations) => {
	const response = await fetchWithTimeout(config.legacyUrl, {
		method: 'POST',
		headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken() },
		body: JSON.stringify({ operations: operations.map(({ id, type, animal_id: animalId, payload }) => ({ id, type, animal_id: animalId, payload })) }),
	}, SEND_TIMEOUT_MS);

	if (!response.ok) throw new Error(`retry-${response.status}`);

	return (await response.json()).results || [];
};

/**
 * Envía la cola en orden. Un candado (Web Locks) evita que dos pestañas la envíen a la vez; aun así
 * el UUID único protege en el servidor. Las operaciones de un animal creado sin conexión esperan a que
 * el animal exista en el servidor.
 */
export const syncNow = async ({ silent = false, pull = true } = {}) => withSyncLock(async () => {
	if (state.syncing || !config.statusUrl) return;

	await refreshOperations();

	if (!await checkConnectivity()) {
		render();

		return;
	}

	state.syncing = true;
	state.lastError = null;
	render();

	const totals = { synced: 0, review: 0 };
	let failed = false;

	try {
		const queue = pendingOperations();
		const legacy = queue.filter((operation) => operation.kind === 'legacy');

		if (legacy.length) {
			for (const result of await sendLegacy(legacy)) {
				const operation = legacy.find((candidate) => candidate.id === result.id);
				if (operation) totals[await applyResult(operation, result) === 'synced' ? 'synced' : 'review'] += 1;
			}
		}

		for (const operation of queue.filter((candidate) => candidate.kind !== 'legacy')) {
			const current = await db.operations.get(operation.id);

			if (!current || current.status !== 'pending' || (current.depends_on && isTempId(current.depends_on))) continue;

			totals[await applyResult(current, await sendOperation(current)) === 'synced' ? 'synced' : 'review'] += 1;
			state.operations = await db.operations.where('user_id').equals(config.userId ?? 0).sortBy('created_at');
			render();
		}

		state.retryDelayMs = 0;
		if (pull) await pullChanges();
		await setMeta(`last-sync-${config.userId}`, now());
	} catch (error) {
		failed = true;
		state.lastError = error.message === 'session-expired' ? 'Tu sesión expiró.' : 'La sincronización se interrumpió; se reintentará automáticamente.';

		if (error.name === 'AbortError' || error instanceof TypeError) setConnection('offline');
		if (error.message !== 'session-expired') scheduleRetry();
	} finally {
		state.syncing = false;
		await refreshOperations();
		render();
		notifyOtherTabs();
	}

	if (silent) return;

	if (totals.synced > 0) toast('success', `${totals.synced} registro${totals.synced === 1 ? '' : 's'} sincronizado${totals.synced === 1 ? '' : 's'}.`);
	if (totals.review > 0) toast('warning', `${totals.review} registro${totals.review === 1 ? '' : 's'} requiere${totals.review === 1 ? '' : 'n'} revisión. Ábrelos desde el indicador de conexión.`);
	else if (failed && state.sessionExpired) toast('warning', 'Tu sesión expiró. Inicia sesión para terminar de sincronizar; los registros siguen guardados.');
});

/* ----------------------------------------------------------- Descarga */

const withFarm = (rows, farmId) => (rows || []).map((row) => ({ ...row, farm_id: farmId }));

/**
 * Copia una finca al dispositivo. La primera vez (o una vez al día) descarga todo; después solo los
 * cambios desde la última descarga. Los animales con ediciones pendientes conservan la copia local.
 */
export const downloadFarm = async (farmId, { full = false } = {}) => {
	const stored = await db.farms.get(Number(farmId));
	const isFull = full || !stored?.server_time || (Date.now() - new Date(stored.full_at || 0).getTime()) > FULL_REFRESH_MS;
	const url = new URL(config.snapshotUrl, window.location.origin);
	url.searchParams.set('farm_id', farmId);
	if (!isFull) url.searchParams.set('since', stored.server_time);

	const response = await fetchWithTimeout(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }, 60000);
	if (!response.ok) throw new Error(response.status === 403 ? 'forbidden' : `snapshot-${response.status}`);

	const data = await response.json();
	const id = data.farm_id;
	const pendingAnimalIds = new Set((await db.operations.where('farm_id').equals(id).toArray())
		.filter((operation) => operation.label === FORM_LABELS['animal-update'])
		.map((operation) => Number(operation.url.split('/').at(-1))));
	const historyFrom = new Date(Date.now() - HISTORY_DAYS * 86400000).toISOString().slice(0, 10);

	await db.transaction('rw', [db.farms, db.animals, db.paddocks, db.landmarks, db.events, db.reproductive, db.movements], async () => {
		await db.farms.put({
			...(stored || {}),
			...data.farm,
			id,
			user_id: config.userId,
			permissions: data.permissions,
			server_time: data.server_time,
			full_at: data.full ? data.server_time : stored?.full_at,
			catalogs: data.catalogs ?? stored?.catalogs,
			map: data.map ?? stored?.map,
		});

		if (data.full) {
			await Promise.all([db.events, db.reproductive, db.movements].map((table) => table.where('farm_id').equals(id).delete()));
		}

		await db.animals.bulkPut(withFarm(data.animals, id).filter((animal) => !pendingAnimalIds.has(animal.id)));
		await db.paddocks.bulkPut(withFarm(data.paddocks, id));
		await db.landmarks.bulkPut(withFarm(data.landmarks, id));
		await db.events.bulkPut(withFarm(data.events, id));
		await db.reproductive.bulkPut(withFarm(data.reproductive_events, id));
		await db.movements.bulkPut(withFarm(data.movements, id));

		for (const [table, ids] of [[db.animals, data.current_ids.animals], [db.paddocks, data.current_ids.paddocks], [db.landmarks, data.current_ids.landmarks]]) {
			const current = new Set(ids);
			await table.where('farm_id').equals(id).filter((row) => !isTempId(row.id) && !current.has(row.id)).delete();
		}

		await db.events.where('event_date').below(historyFrom).delete();
	});

	await refreshOperations();
	render();
	notifyOtherTabs();

	return data;
};

const pullChanges = async () => {
	const farms = state.downloadedFarms;

	for (const farm of farms) {
		if (Date.now() - new Date(farm.server_time || 0).getTime() < PULL_INTERVAL_MS) continue;
		try {
			await downloadFarm(farm.id);
		} catch (error) {
			if (error.message === 'forbidden') await removeFarm(farm.id);
		}
	}
};

/** El usuario perdió acceso a la finca o la quitó del dispositivo: se borra su copia local. */
export const removeFarm = async (farmId) => {
	const id = Number(farmId);
	await db.transaction('rw', [db.farms, db.animals, db.paddocks, db.landmarks, db.events, db.reproductive, db.movements], () => Promise.all([
		db.farms.delete(id),
		...[db.animals, db.paddocks, db.landmarks, db.events, db.reproductive, db.movements].map((table) => table.where('farm_id').equals(id).delete()),
	]));
	await refreshOperations();
	render();
};

/** Teselas Sentinel-2 2016 (CC BY 4.0) del recuadro de la finca, hasta su zoom nativo. */
const tileRange = (bbox, zoom) => {
	const toTile = (lng, lat) => {
		const n = 2 ** zoom;
		const latRad = lat * Math.PI / 180;

		return [Math.floor((lng + 180) / 360 * n), Math.floor((1 - Math.log(Math.tan(latRad) + 1 / Math.cos(latRad)) / Math.PI) / 2 * n)];
	};
	const [minX, maxY] = toTile(bbox[0], bbox[1]);
	const [maxX, minY] = toTile(bbox[2], bbox[3]);
	const tiles = [];
	for (let x = minX; x <= maxX; x += 1) for (let y = minY; y <= maxY; y += 1) tiles.push([zoom, x, y]);

	return tiles;
};

export const downloadMapTiles = async (farmId, onProgress = () => {}) => {
	const farm = await db.farms.get(Number(farmId));
	if (!farm?.map?.bbox || !('caches' in window)) return 0;

	const cache = await caches.open(TILES_CACHE);
	const urls = [];
	for (let zoom = farm.map.min_zoom; zoom <= farm.map.max_zoom; zoom += 1) {
		tileRange(farm.map.bbox, zoom).forEach(([z, x, y]) => urls.push(farm.map.tile_url.replace('{z}', z).replace('{x}', x).replace('{y}', y)));
	}
	if (urls.length > 1500) throw new Error('map-too-large');

	let done = 0;
	const queue = [...urls];
	const worker = async () => {
		while (queue.length) {
			const url = queue.shift();
			if (!await cache.match(url)) {
				try {
					const response = await fetch(url, { mode: 'cors', credentials: 'omit' });
					if (response.ok) await cache.put(url, response);
				} catch { /* la tesela se intentará en la próxima descarga */ }
			}
			done += 1;
			onProgress(done, urls.length);
		}
	};
	await Promise.all([worker(), worker(), worker(), worker()]);
	await db.farms.update(farm.id, { map_downloaded_at: now(), map_tiles: urls.length });

	return urls.length;
};

/** Páginas y librerías que el modo campo necesita sin conexión. */
const OFFLINE_PAGES = ['/offline', '/animals/create', '/weights/create', '/reproduction/create', '/animal-movements/create', '/finance/transactions/create', '/milk-production/create'];

const cacheOfflinePages = async () => {
	if (!('caches' in window)) return;
	const cache = await caches.open(PAGES_CACHE);
	await Promise.all(OFFLINE_PAGES.map(async (path) => {
		try {
			const response = await fetch(path, { credentials: 'same-origin' });
			if (response.ok && !response.redirected) await cache.put(path, response);
		} catch { /* sin conexión: se intentará en la próxima descarga */ }
	}));
};

const cacheAnimalPhotos = async (farmId) => {
	if (!('caches' in window)) return;
	const cache = await caches.open('rincon-ganadero-photos-v1');
	const urls = (await db.animals.where('farm_id').equals(Number(farmId)).toArray()).map((animal) => animal.photo_url).filter(Boolean);
	for (const url of urls) {
		if (await cache.match(url)) continue;
		try {
			const response = await fetch(url, { credentials: 'same-origin' });
			if (response.ok) await cache.put(url, response);
		} catch { break; }
	}
};

export const prepareFarmForOffline = async (farmId) => {
	state.downloading = 'Descargando datos de la finca…';
	render();

	try {
		await downloadFarm(farmId, { full: true });
		setActiveFarm(farmId);
		state.downloading = 'Guardando pantallas para usar sin conexión…';
		render();
		await cacheOfflinePages();
		state.downloading = 'Descargando el mapa satelital de la finca…';
		render();
		const tiles = await downloadMapTiles(farmId, (done, total) => {
			state.downloading = `Descargando mapa: ${done} de ${total} teselas…`;
			render();
		}).catch(() => 0);
		state.downloading = 'Guardando fotos de los animales…';
		render();
		await cacheAnimalPhotos(farmId);
		await updateStorageEstimate();
		toast('success', `Finca lista para usar sin conexión${tiles ? ` (mapa de ${tiles} teselas)` : ''}.`);
	} catch (error) {
		Swal.fire({ icon: 'error', title: 'No se pudo descargar la finca', text: error.message === 'forbidden' ? 'No tienes acceso a esta finca.' : 'Revisa la conexión e inténtalo de nuevo.', confirmButtonColor: '#183d32' });
	} finally {
		state.downloading = null;
		render();
	}
};

/* --------------------------------------------------------- Almacenamiento */

const updateStorageEstimate = async () => {
	if (!navigator.storage?.estimate) return;
	const { usage = 0, quota = 0 } = await navigator.storage.estimate();
	state.storage = { usage, quota, low: quota > 0 && usage / quota > STORAGE_WARNING_RATIO };

	if (state.storage.low && !sessionStorage.getItem('rg-storage-warned')) {
		sessionStorage.setItem('rg-storage-warned', '1');
		toast('warning', 'El almacenamiento del navegador está casi lleno. Sincroniza y libera espacio para seguir trabajando sin conexión.');
	}

	navigator.storage.persist?.().catch(() => {});
	render();
};

/* ------------------------------------------------------------ Formularios */

/** Comprime una foto (máx. 1600 px, JPEG 80 %) antes de guardarla en el dispositivo. */
export const compressImage = async (file) => {
	if (!(file instanceof File) || !file.type.startsWith('image/') || file.size < 300 * 1024) return file;

	try {
		const bitmap = await createImageBitmap(file);
		const scale = Math.min(1, IMAGE_MAX_SIDE / Math.max(bitmap.width, bitmap.height));
		const canvas = document.createElement('canvas');
		canvas.width = Math.round(bitmap.width * scale);
		canvas.height = Math.round(bitmap.height * scale);
		canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
		const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', IMAGE_QUALITY));

		return blob && blob.size < file.size ? new File([blob], file.name.replace(/\.\w+$/, '.jpg'), { type: 'image/jpeg' }) : file;
	} catch {
		return file;
	}
};

export const serializeFields = async (entries) => {
	const fields = [];
	for (const [key, value] of entries) {
		if (value instanceof File) {
			if (!value.size) continue;
			const file = await compressImage(value);
			fields.push([key, { blob: file, name: file.name, type: file.type }]);
		} else if (!['_token', 'offline_id'].includes(key)) {
			fields.push([key, value]);
		}
	}

	return fields;
};

/** Valores originales (los que trajo la página) de los campos que el usuario cambió. */
const changedOriginals = (form) => {
	const original = {};
	[...form.elements].forEach((element) => {
		if (!element.name || element.type === 'file' || element.name.startsWith('_')) return;
		if (element instanceof HTMLSelectElement) {
			const before = [...element.options].find((option) => option.defaultSelected)?.value ?? '';
			if (before !== element.value) original[element.name] = before;
		} else if (['checkbox', 'radio'].includes(element.type)) {
			if (element.defaultChecked !== element.checked && element.type === 'checkbox') original[element.name] = element.defaultChecked ? element.value : '';
		} else if (element.defaultValue !== element.value) {
			original[element.name] = element.defaultValue;
		}
	});

	return Object.keys(original).length ? original : { __none: '' };
};

const formFarmId = async (form, values) => {
	const explicit = Number(form.dataset.offlineFarmId || values.farm_id || values.to_farm_id);
	const animalId = Number(form.dataset.offlineAnimalId || values.animal_id);
	const animal = animalId ? await db.animals.get(animalId) : null;

	return animal?.farm_id || explicit || activeFarmId() || (state.farms.length === 1 ? state.farms[0].id : null);
};

const describeForm = (form, values) => {
	const select = form.querySelector('select[name="animal_id"]');
	const animal = form.dataset.offlineAnimalLabel || select?.selectedOptions?.[0]?.textContent?.trim() || values.ear_tag || '';
	const detail = values.title || (values.weight_kg ? `${values.weight_kg} kg` : '') || values.description || values.name || '';

	return [animal, detail, values.event_date || values.record_date || values.movement_date || values.transaction_date || ''].filter(Boolean).join(' · ');
};

const queueForm = async (form) => {
	const entries = [...new FormData(form)];
	const values = Object.fromEntries(entries.filter(([, value]) => typeof value === 'string'));
	const farmId = await formFarmId(form, values);

	if (!farmId) {
		await Swal.fire({ icon: 'warning', title: 'Descarga una finca primero', text: 'Para guardar sin conexión, descarga la finca desde el indicador de conexión mientras tengas internet.', confirmButtonColor: '#183d32' });

		return;
	}

	try {
		await queueOperation({
			url: form.action,
			fields: await serializeFields(entries),
			farmId,
			label: FORM_LABELS[form.dataset.offlineForm] || 'Registro',
			summary: describeForm(form, values),
			original: form.matches('[data-offline-edit]') ? changedOriginals(form) : null,
		});
	} catch {
		await Swal.fire({ icon: 'error', title: 'No se pudo guardar', text: 'Este navegador no permite guardar datos sin conexión. Revisa que no estés en modo incógnito o con el almacenamiento lleno.', confirmButtonColor: '#183d32' });

		return;
	}

	form.reset();
	form.querySelectorAll('select').forEach((select) => select.dispatchEvent(new Event('change', { bubbles: true })));
	toast('info', 'Guardado en este dispositivo. Se enviará solo al volver la conexión.');
	updateStorageEstimate();
};

const handleOfflineFormSubmit = async (form, submitter = null) => {
	if (form.dataset.offlineBusy === 'true') return;
	form.dataset.offlineBusy = 'true';
	startSubmitLoading(form, submitter);

	try {
		const isReachable = state.connection !== 'offline' && await checkConnectivity(4000);

		if (isReachable && !state.sessionExpired) {
			HTMLFormElement.prototype.submit.call(form);

			return;
		}

		hideLoading();
		resetSubmitting(form);
		await queueForm(form);
	} catch (error) {
		hideLoading();
		resetSubmitting(form);
		throw error;
	} finally {
		window.setTimeout(() => { delete form.dataset.offlineBusy; }, 800);
	}
};

const handleLogoutSubmit = async (form) => {
	await refreshOperations();
	const pending = state.operations.length;

	if (pending > 0) {
		const result = await Swal.fire({
			icon: 'warning',
			title: 'Hay registros sin sincronizar',
			text: `Tienes ${pending} registro${pending === 1 ? '' : 's'} en este dispositivo. Seguirán aquí y se enviarán cuando vuelvas a iniciar sesión con este usuario.`,
			showCancelButton: true,
			confirmButtonText: 'Cerrar sesión',
			cancelButtonText: 'Cancelar',
			confirmButtonColor: '#183d32',
		});

		if (!result.isConfirmed) return;
	}

	startSubmitLoading(form);
	await window.caches?.delete(PAGES_CACHE).catch(() => {});
	HTMLFormElement.prototype.submit.call(form);
};

document.addEventListener('submit', (event) => {
	const form = event.target;

	if (!(form instanceof HTMLFormElement) || event.defaultPrevented) return;

	if (form.matches('[data-offline-form]')) {
		event.preventDefault();
		handleOfflineFormSubmit(form, event.submitter);
	} else if (form.matches('[data-logout-form]')) {
		event.preventDefault();
		handleLogoutSubmit(form);
	}
});

/** En una pantalla guardada sin conexión, el animal de la URL (?animal_id=) se preselecciona. */
const preselectFromQuery = () => {
	const animalId = new URLSearchParams(window.location.search).get('animal_id');
	const select = animalId && document.querySelector('form[data-offline-form] select[name="animal_id"]');
	if (select && !select.value && [...select.options].some((option) => option.value === animalId)) {
		select.value = animalId;
		select.dispatchEvent(new Event('change', { bubbles: true }));
	}
};

/* ------------------------------------------------------------- Conflictos */

const resolveConflict = async (operation, keepDevice) => {
	if (keepDevice) {
		await db.operations.put({ ...operation, status: 'pending', force: true, updated_at: now() });
		await refreshOperations();
		render();
		await syncNow();

		return;
	}

	if (state.connection === 'online' && config.operationsUrl) {
		await fetchWithTimeout(`${config.operationsUrl}/${operation.id}/resolve`, {
			method: 'POST',
			headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken() },
		}).catch(() => {});
	}

	await db.operations.delete(operation.id);
	await refreshOperations();
	render();
	notifyOtherTabs();
	if (operation.farm_id) downloadFarm(operation.farm_id).catch(() => {});
};

/* ---------------------------------------------------------------- Interfaz */

const elements = {
	indicator: document.querySelector('[data-offline-indicator]'),
	label: document.querySelector('[data-offline-indicator-label]'),
	count: document.querySelector('[data-offline-indicator-count]'),
	panel: document.querySelector('[data-offline-panel]'),
	panelState: document.querySelector('[data-offline-panel-state]'),
	stats: document.querySelector('[data-offline-stats]'),
	farms: document.querySelector('[data-offline-farms]'),
	list: document.querySelector('[data-offline-list]'),
	syncButton: document.querySelector('[data-offline-sync-now]'),
	banner: document.querySelector('[data-offline-status]'),
};

const plural = (count, singular, pluralText) => `${count} ${count === 1 ? singular : pluralText}`;
const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
const formatDate = (value) => {
	try {
		return new Intl.DateTimeFormat('es-CO', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(value));
	} catch {
		return value;
	}
};
const formatBytes = (bytes) => (bytes > 1e9 ? `${(bytes / 1e9).toFixed(1)} GB` : `${Math.max(0.1, bytes / 1e6).toFixed(1)} MB`);

/** Estados visibles: EN LÍNEA, SIN CONEXIÓN, SINCRONIZANDO, PENDIENTE y ERROR. */
export const indicatorState = () => {
	const pending = pendingOperations().length;
	const review = reviewOperations().length;

	if (state.syncing) return { key: 'syncing', label: 'Sincronizando…', detail: `Enviando ${plural(pending, 'registro', 'registros')} y descargando cambios.` };
	if (state.connection === 'offline') return { key: 'offline', label: 'Sin conexión', detail: pending ? `${plural(pending, 'registro guardado', 'registros guardados')} en este dispositivo. Se enviarán al volver la conexión.` : 'Puedes seguir registrando; los datos se guardan en este dispositivo.' };
	if (state.sessionExpired) return { key: 'error', label: 'Sesión expirada', detail: 'Hay conexión, pero debes iniciar sesión de nuevo para sincronizar.' };
	if (state.connection === 'checking') return { key: 'checking', label: 'Comprobando…', detail: 'Verificando la conexión con el servidor.' };
	if (review || state.lastError) return { key: 'error', label: 'Revisar', detail: review ? `${plural(review, 'registro requiere', 'registros requieren')} tu revisión.` : state.lastError };
	if (pending) return { key: 'pending', label: 'Pendiente', detail: `${plural(pending, 'registro pendiente', 'registros pendientes')} de sincronizar.` };

	return { key: 'online', label: 'En línea', detail: 'Todo está sincronizado.' };
};

const conflictHtml = (operation) => (operation.conflict_fields || []).map((field) => `
	<tr><th>${escapeHtml(field.field)}</th><td>${escapeHtml(field.server ?? '—')}</td><td>${escapeHtml(field.device ?? '—')}</td></tr>`).join('');

const renderList = () => {
	if (!elements.list) return;

	if (!state.operations.length) {
		elements.list.innerHTML = '<li class="offline-queue-empty">No hay registros pendientes en este dispositivo.</li>';

		return;
	}

	elements.list.innerHTML = state.operations.map((operation) => {
		const isConflict = operation.status === 'conflict';
		const isReview = operation.status !== 'pending';
		const label = operation.label || LEGACY_LABELS[operation.type] || 'Registro';

		return `<li class="offline-queue-item ${isReview ? 'is-review' : ''}" data-operation-id="${escapeHtml(operation.id)}">
			<div class="offline-queue-head">
				<strong>${escapeHtml(label)}${hasPhotos(operation) ? ' · 📷' : ''}</strong>
				<span class="offline-queue-badge">${isConflict ? 'Conflicto' : (isReview ? 'Requiere revisión' : (operation.depends_on ? 'Espera al animal' : 'Pendiente'))}</span>
			</div>
			<p>${escapeHtml(operation.summary || '')}</p>
			<small>Guardado ${escapeHtml(formatDate(operation.created_at))}${operation.attempts ? ` · ${plural(operation.attempts, 'intento', 'intentos')}` : ''}</small>
			${operation.last_error ? `<p class="offline-queue-error">${escapeHtml(operation.last_error)}</p>` : ''}
			${isConflict ? `<table class="offline-conflict"><thead><tr><th>Campo</th><th>Servidor</th><th>Este dispositivo</th></tr></thead><tbody>${conflictHtml(operation)}</tbody></table>` : ''}
			<div class="offline-queue-actions">
				${isConflict ? '<button type="button" class="button button-secondary button-small" data-offline-keep-server>Conservar servidor</button><button type="button" class="button button-primary button-small" data-offline-keep-device>Aplicar mis cambios</button>' : ''}
				${isReview && !isConflict ? '<button type="button" class="button button-secondary button-small" data-offline-retry>Reintentar</button>' : ''}
				${!isConflict ? '<button type="button" class="button button-secondary button-small" data-offline-discard>Descartar</button>' : ''}
			</div>
		</li>`;
	}).join('');
};

const renderFarms = () => {
	if (!elements.farms) return;

	const downloaded = new Map(state.downloadedFarms.map((farm) => [farm.id, farm]));
	const farms = state.farms.length ? state.farms : state.downloadedFarms.map(({ id, name }) => ({ id, name }));
	const disabled = state.downloading || state.connection !== 'online' ? 'disabled' : '';

	elements.farms.innerHTML = state.downloading
		? `<p class="offline-farm-progress">${escapeHtml(state.downloading)}</p>`
		: farms.map((farm) => {
			const local = downloaded.get(farm.id);

			return `<div class="offline-farm" data-farm-id="${farm.id}">
				<div><strong>${escapeHtml(farm.name)}</strong><small>${local ? `Descargada · ${escapeHtml(formatDate(local.server_time))}${local.map_downloaded_at ? ' · mapa listo' : ''}` : 'No disponible sin conexión'}</small></div>
				<div class="offline-farm-actions">
					<button type="button" class="button button-secondary button-small" data-offline-download ${disabled}>${local ? 'Actualizar' : 'Descargar'}</button>
					${local ? '<button type="button" class="button button-secondary button-small" data-offline-remove aria-label="Quitar del dispositivo" title="Quitar del dispositivo">✕</button>' : ''}
				</div>
			</div>`;
		}).join('') + (state.downloadedFarms.length && config.appUrl ? `<a class="button button-primary button-small offline-field-link" href="${escapeHtml(config.appUrl)}">Abrir modo campo</a>` : '');
};

function render() {
	const current = indicatorState();
	const pending = pendingOperations().length;
	const review = reviewOperations().length;
	const photos = state.operations.filter(hasPhotos).length;

	if (elements.indicator) {
		elements.indicator.dataset.state = current.key;
		elements.indicator.title = current.detail;
		elements.indicator.setAttribute('aria-label', `Estado de conexión: ${current.label}. ${current.detail}`);
	}

	if (elements.label) elements.label.textContent = current.label;

	if (elements.count) {
		const total = pending + review;
		elements.count.hidden = total === 0;
		elements.count.textContent = String(total);
		elements.count.classList.toggle('is-review', review > 0);
	}

	if (elements.panelState) elements.panelState.textContent = current.detail;

	if (elements.stats) {
		elements.stats.innerHTML = `
			<div><dt>Pendientes</dt><dd>${pending}</dd></div>
			<div><dt>Fotos por subir</dt><dd>${photos}</dd></div>
			<div><dt>Con error</dt><dd>${review}</dd></div>
			<div><dt>Última sincronización</dt><dd>${state.lastSyncAt ? escapeHtml(formatDate(state.lastSyncAt)) : 'Nunca'}</dd></div>
			${state.storage ? `<div class="${state.storage.low ? 'is-low' : ''}"><dt>Almacenamiento</dt><dd>${formatBytes(state.storage.usage)} de ${formatBytes(state.storage.quota)}</dd></div>` : ''}`;
	}

	if (elements.syncButton) {
		elements.syncButton.disabled = state.syncing || state.connection === 'offline';
		elements.syncButton.textContent = state.syncing ? 'Sincronizando…' : 'Sincronizar ahora';
	}

	if (elements.banner) {
		const showBanner = state.connection === 'offline' || state.sessionExpired;
		elements.banner.hidden = !showBanner;
		elements.banner.classList.toggle('is-offline', state.connection === 'offline');
		elements.banner.classList.toggle('is-session', state.sessionExpired && state.connection !== 'offline');
		elements.banner.textContent = state.connection === 'offline'
			? `Sin conexión. Puedes seguir trabajando: los registros se guardan en este dispositivo${pending ? ` (${pending} pendiente${pending === 1 ? '' : 's'})` : ''} y se sincronizan solos al volver la conexión.`
			: 'Tu sesión expiró. Inicia sesión de nuevo para sincronizar los registros guardados en este dispositivo; no se perderán.';
	}

	renderList();
	renderFarms();
	emit();
}

function toast(icon, title) {
	Swal.fire({ toast: true, position: 'top-end', icon, title, showConfirmButton: false, timer: 4500, timerProgressBar: true });
}

const togglePanel = (open = elements.panel?.hidden) => {
	if (!elements.panel || !elements.indicator) return;
	elements.panel.hidden = !open;
	elements.indicator.setAttribute('aria-expanded', String(open));
	if (open) updateStorageEstimate();
};

elements.indicator?.addEventListener('click', (event) => {
	event.stopPropagation();
	togglePanel();
});

document.addEventListener('click', (event) => {
	if (!elements.panel || elements.panel.hidden) return;
	if (elements.panel.contains(event.target) || event.target.closest?.('.swal2-container')) return;
	togglePanel(false);
});

document.addEventListener('keydown', (event) => {
	if (event.key === 'Escape') togglePanel(false);
});

elements.syncButton?.addEventListener('click', () => syncNow());

elements.farms?.addEventListener('click', async (event) => {
	const farmId = Number(event.target.closest('[data-farm-id]')?.dataset.farmId);
	if (!farmId) return;

	if (event.target.closest('[data-offline-download]')) {
		await prepareFarmForOffline(farmId);
	} else if (event.target.closest('[data-offline-remove]')) {
		const result = await Swal.fire({ icon: 'question', title: 'Quitar finca del dispositivo', text: 'Se borra la copia local de la finca. Los registros pendientes no se tocan y se enviarán igual.', showCancelButton: true, confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar', confirmButtonColor: '#183d32' });
		if (result.isConfirmed) await removeFarm(farmId);
	}
});

elements.list?.addEventListener('click', async (event) => {
	const item = event.target.closest('[data-operation-id]');
	const operation = item && state.operations.find((candidate) => candidate.id === item.dataset.operationId);

	if (!operation) return;
	event.stopPropagation();

	if (event.target.closest('[data-offline-keep-device]')) {
		await resolveConflict(operation, true);
	} else if (event.target.closest('[data-offline-keep-server]')) {
		await resolveConflict(operation, false);
	} else if (event.target.closest('[data-offline-retry]')) {
		await db.operations.put({ ...operation, status: 'pending', updated_at: now() });
		await refreshOperations();
		render();
		syncNow();
	} else if (event.target.closest('[data-offline-discard]')) {
		const result = await Swal.fire({
			icon: 'warning',
			title: 'Descartar registro',
			text: 'Este registro no se ha enviado al servidor. Si lo descartas se perderá definitivamente.',
			showCancelButton: true,
			confirmButtonText: 'Descartar',
			cancelButtonText: 'Cancelar',
			confirmButtonColor: '#a44c43',
		});

		if (!result.isConfirmed) return;

		await db.operations.delete(operation.id);
		if (operation.creates) await db.animals.delete(operation.creates);
		await refreshOperations();
		render();
		notifyOtherTabs();
	}
});

/* ---------------------------------------------------------------- Inicio */

/** La cola de la versión anterior (base hato-soft-offline) se traslada una sola vez a la nueva. */
const migrateLegacyQueue = () => new Promise((resolve) => {
	if (localStorage.getItem('rg-legacy-migrated') || !('indexedDB' in window)) {
		resolve();

		return;
	}

	const request = indexedDB.open('hato-soft-offline', 1);
	request.onupgradeneeded = () => request.transaction.abort();
	request.onerror = () => {
		localStorage.setItem('rg-legacy-migrated', '1');
		resolve();
	};
	request.onsuccess = () => {
		const legacyDb = request.result;
		const read = legacyDb.transaction('operations', 'readonly').objectStore('operations').getAll();
		read.onsuccess = async () => {
			const rows = read.result.map((operation) => ({
				...operation,
				kind: 'legacy',
				user_id: operation.user_id ?? config.userId,
				farm_id: null,
				status: 'pending',
				label: LEGACY_LABELS[operation.type],
			}));
			if (rows.length) await db.operations.bulkPut(rows);
			legacyDb.close();
			indexedDB.deleteDatabase('hato-soft-offline');
			localStorage.setItem('rg-legacy-migrated', '1');
			resolve();
		};
		read.onerror = () => resolve();
	};
});

const start = async () => {
	if (!config.statusUrl || !config.userId) return;

	await migrateLegacyQueue().catch(() => {});
	setMeta('device-id', deviceId()).catch(() => {});
	state.farms = await getMeta(`farms-${config.userId}`, []).catch(() => []);
	await refreshOperations().catch(() => []);
	render();
	preselectFromQuery();

	window.addEventListener('online', () => { setConnection('checking'); syncNow(); });
	window.addEventListener('offline', () => setConnection('offline'));
	document.addEventListener('visibilitychange', () => {
		if (document.visibilityState === 'visible') syncNow({ silent: pendingOperations().length === 0 });
	});
	channel?.addEventListener('message', async () => { await refreshOperations(); render(); });
	navigator.serviceWorker?.addEventListener('message', (event) => {
		if (event.data?.type === 'rincon-ganadero-sync') syncNow({ silent: true });
	});

	await checkConnectivity();
	scheduleHeartbeat();
	await syncNow({ silent: pendingOperations().length === 0 });
	updateStorageEstimate();
};

start();

export { state, refreshOperations, render, FORM_LABELS };

import Dexie from 'dexie';

/**
 * Base de datos local de Rincón Ganadero (IndexedDB vía Dexie).
 *
 * - operations: cola de formularios capturados sin conexión (con sus fotos comprimidas como Blob).
 * - farms, animals, paddocks, landmarks, events, reproductive, movements: copia de solo lectura de las
 *   fincas descargadas, para consultar sin conexión. Cada registro guarda farm_id para no mezclar fincas.
 * - meta: valores sueltos del dispositivo (fecha de la última sincronización, etc.).
 *
 * No se guardan contraseñas, tokens ni la sesión: solo datos del hato que el usuario ya puede ver.
 */
export const db = new Dexie('rincon-ganadero');

db.version(1).stores({
	operations: 'id, user_id, status, farm_id, created_at, depends_on',
	farms: 'id, user_id',
	animals: 'id, farm_id, ear_tag, status',
	paddocks: 'id, farm_id',
	landmarks: 'id, farm_id',
	events: 'id, animal_id, farm_id, event_date',
	reproductive: 'id, animal_id, farm_id, event_date',
	movements: 'id, animal_id, farm_id, movement_date',
	meta: 'key',
});

/** crypto.randomUUID solo existe en contextos seguros; en http de red local se genera un UUID v4 manualmente. */
export const uuid = () => {
	if (window.crypto?.randomUUID) return window.crypto.randomUUID();

	const bytes = window.crypto.getRandomValues(new Uint8Array(16));
	bytes[6] = (bytes[6] & 0x0f) | 0x40;
	bytes[8] = (bytes[8] & 0x3f) | 0x80;
	const hex = [...bytes].map((byte) => byte.toString(16).padStart(2, '0')).join('');

	return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
};

/** Identificador anónimo y estable de este navegador; viaja con cada operación para el historial. */
export const deviceId = () => {
	let id = localStorage.getItem('rg-device-id');

	if (!id) {
		id = `dev-${uuid()}`;
		localStorage.setItem('rg-device-id', id);
	}

	return id;
};

export const getMeta = async (key, fallback = null) => (await db.meta.get(key))?.value ?? fallback;
export const setMeta = (key, value) => db.meta.put({ key, value });

/** Id temporal para un animal registrado sin conexión; se reemplaza por el real al sincronizar. */
export const TEMP_PREFIX = 'tmp-';
export const isTempId = (id) => String(id).startsWith(TEMP_PREFIX);

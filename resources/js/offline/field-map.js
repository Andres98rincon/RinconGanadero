import Swal from 'sweetalert2';
import { geometryArea, geometryPerimeter, lineLength } from '../geo';
import { db, uuid } from './db';

/**
 * Mapa de la finca sin conexión.
 *
 * Fondo: teselas Sentinel-2 2016 (CC BY 4.0) guardadas al descargar la finca. Linderos, potreros e
 * infraestructura llegan como vectores, así se ven nítidos a cualquier zoom. Permite ubicarse con
 * GPS, marcar bebederos, corrales, cercas o caminos, medir distancias y áreas y redibujar potreros;
 * cada cambio queda en la cola y se envía al servidor al volver la conexión.
 */

const ICONS = {
	water_point: '💧', feeder: '🌾', salt_lick: '🧂', corral: '🐄', stable: '🏚️', tank: '🛢️', water_source: '🚰', stream: '〰️',
	river: '🌊', electric_fence: '⚡', road: '🛤️', building: '🏠', crop: '🌱', grazing_zone: '🌿', irrigation: '💦', gate: '🚪', other: '📍',
};

const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
const number = (value, decimals = 0) => Number(value ?? 0).toLocaleString('es-CO', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
const length = (meters) => (meters >= 1000 ? `${number(meters / 1000, 2)} km` : `${number(meters, 1)} m`);
const area = (squareMeters) => `${number(squareMeters / 10000, 2)} ha (${number(squareMeters)} m²)`;

const layerGeometry = (layer) => {
	const geojson = layer.toGeoJSON(7);

	return geojson.type === 'FeatureCollection' ? geojson.features[0]?.geometry : geojson.geometry;
};

const measureText = (geometry) => {
	if (!geometry) return '';
	if (geometry.type === 'LineString') return `Distancia: ${length(lineLength(geometry.coordinates))}`;

	return `Área: ${area(geometryArea(geometry))} · Perímetro: ${length(geometryPerimeter(geometry))}`;
};

export const mountFieldMap = async (host, farm, { save, can }) => {
	if (!window.L) {
		host.innerHTML = '<p class="field-muted">El mapa necesita abrirse una vez con internet para guardarse en este dispositivo.</p>';

		return;
	}

	const L = window.L;
	const canManage = can('farm-maps.manage');
	host.innerHTML = `
		<header class="fm-head"><a class="fm-back" href="#/" aria-label="Volver"><svg class="fm-icon" viewBox="0 0 24 24"><path d="M15 18l-6-6 6-6"/></svg></a><div><span class="fm-eyebrow">Mapa de la finca</span><h2>${escapeHtml(farm.name)}</h2></div></header>
		<div class="field-map-tools">
			<button type="button" class="button button-primary button-small" data-map-gps>📍 Mi ubicación</button>
			<button type="button" class="button button-secondary button-small" data-map-measure="line">📏 Distancia</button>
			<button type="button" class="button button-secondary button-small" data-map-measure="polygon">⬠ Área</button>
			${canManage ? '<button type="button" class="button button-secondary button-small" data-map-landmark>➕ Marcar punto</button>' : ''}
		</div>
		<div class="field-map" data-map-canvas></div>
		<p class="field-map-readout" data-map-readout>Toca un potrero o un punto para ver sus datos.</p>
		<p class="field-muted">Imagen satelital Sentinel-2 2016 de 10 m guardada en el teléfono; los linderos y puntos se ven nítidos a cualquier zoom.</p>`;

	const readout = host.querySelector('[data-map-readout]');
	const map = L.map(host.querySelector('[data-map-canvas]'), { maxZoom: 19, zoomControl: true });

	if (farm.map?.tile_url) {
		L.tileLayer(farm.map.tile_url, { maxZoom: 19, maxNativeZoom: farm.map.max_zoom, attribution: farm.map.attribution, crossOrigin: true }).addTo(map);
	}

	const vectors = L.featureGroup().addTo(map);

	if (farm.boundary) {
		L.geoJSON(farm.boundary, { style: { color: '#f4d35e', weight: 3, fill: false }, interactive: false }).addTo(vectors);
	}

	const paddocks = await db.paddocks.where('farm_id').equals(farm.id).toArray();
	const animals = await db.animals.where('farm_id').equals(farm.id).toArray();
	const paddockLayers = new Map();

	paddocks.filter((paddock) => paddock.boundary_geojson).forEach((paddock) => {
		const count = animals.filter((animal) => animal.paddock_id === paddock.id && animal.status === 'active').length;
		const layer = L.geoJSON(paddock.boundary_geojson, { style: { color: paddock.color || '#4d9a4f', weight: 2, fillOpacity: 0.18 } })
			.bindTooltip(`${escapeHtml(paddock.name)} · ${count} animales`, { sticky: true })
			.on('click', () => {
				const geometry = layerGeometry(layer);
				readout.innerHTML = `<strong>${escapeHtml(paddock.name)}</strong> · ${count} animal${count === 1 ? '' : 'es'} · ${measureText(geometry)}${canManage && map.pm ? ` <button type="button" class="button button-secondary button-small" data-edit-paddock="${paddock.id}">Editar forma</button>` : ''}${paddock._pending ? ' · <b class="field-badge">Pendiente</b>' : ''}`;
			})
			.addTo(vectors);
		paddockLayers.set(paddock.id, layer);
	});

	(await db.landmarks.where('farm_id').equals(farm.id).toArray()).forEach((landmark) => {
		const label = `${ICONS[landmark.type] || '📍'} ${escapeHtml(landmark.name)}`;
		const geometry = landmark.geometry_geojson;
		const layer = geometry && geometry.type !== 'Point'
			? L.geoJSON(geometry, { style: { color: '#2f7fb5', weight: 3, fillOpacity: 0.15 } })
			: L.marker([landmark.latitude, landmark.longitude], { icon: L.divIcon({ className: 'field-map-icon', html: ICONS[landmark.type] || '📍', iconSize: [28, 28] }) });
		layer.bindTooltip(label).on('click', () => { readout.innerHTML = `${label}${geometry && geometry.type !== 'Point' ? ` · ${measureText(geometry)}` : ''}${landmark._pending ? ' · <b class="field-badge">Pendiente</b>' : ''}`; }).addTo(vectors);
	});

	if (vectors.getLayers().length) {
		map.fitBounds(vectors.getBounds(), { padding: [20, 20], maxZoom: 17 });
	} else {
		map.setView([farm.latitude ?? 4.6, farm.longitude ?? -74.1], farm.latitude ? 15 : 6);
	}

	/* GPS */
	let position = null;
	let gpsMarker = null;
	let watchId = null;

	host.querySelector('[data-map-gps]').addEventListener('click', () => {
		if (!navigator.geolocation) {
			readout.textContent = 'Este dispositivo no tiene GPS disponible en el navegador.';

			return;
		}

		readout.textContent = 'Buscando señal GPS…';
		navigator.geolocation.clearWatch(watchId);
		watchId = navigator.geolocation.watchPosition((result) => {
			position = result.coords;
			const latLng = [position.latitude, position.longitude];
			gpsMarker?.remove();
			gpsMarker = L.circle(latLng, { radius: Math.max(position.accuracy, 3), color: '#2f6f9c', weight: 2, fillOpacity: 0.15 }).addTo(map);
			if (!map.getBounds().contains(latLng)) map.setView(latLng, Math.max(map.getZoom(), 16));
			readout.textContent = `Estás en ${position.latitude.toFixed(6)}, ${position.longitude.toFixed(6)} (precisión ±${Math.round(position.accuracy)} m).`;
		}, () => { readout.textContent = 'No se pudo obtener la ubicación. Revisa el permiso de ubicación y que el GPS esté encendido.'; }, { enableHighAccuracy: true, maximumAge: 5000, timeout: 20000 });
	});

	/* Mediciones y dibujo (Leaflet-Geoman, guardado junto con el mapa) */
	const draw = (shape) => new Promise((resolve) => {
		if (!map.pm) {
			readout.textContent = 'Las herramientas de dibujo necesitan abrir el mapa una vez con internet.';
			resolve(null);

			return;
		}

		map.pm.setLang?.('es');
		map.pm.enableDraw(shape === 'line' ? 'Line' : (shape === 'point' ? 'Marker' : 'Polygon'), { snappable: true });
		map.once('pm:create', ({ layer }) => resolve(layer));
	});

	host.querySelectorAll('[data-map-measure]').forEach((button) => button.addEventListener('click', async () => {
		readout.textContent = button.dataset.mapMeasure === 'line' ? 'Toca los puntos del recorrido y termina tocando el último otra vez.' : 'Toca las esquinas del área y cierra en el primer punto.';
		const layer = await draw(button.dataset.mapMeasure);
		if (!layer) return;
		readout.textContent = measureText(layerGeometry(layer));
		layer.setStyle?.({ color: '#e76f51', dashArray: '6 4' });
		layer.on('click', () => layer.remove());
	}));

	/* Nuevo punto de infraestructura */
	host.querySelector('[data-map-landmark]')?.addEventListener('click', async () => {
		const types = farm.catalogs?.landmark_types || { water_point: 'Bebedero', corral: 'Corral', electric_fence: 'Cerca eléctrica', road: 'Camino', other: 'Otro elemento' };
		const { value } = await Swal.fire({
			title: 'Marcar en el mapa',
			html: `<select id="field-landmark-type" class="swal2-select">${Object.entries(types).map(([key, label]) => `<option value="${key}">${ICONS[key] || ''} ${escapeHtml(label)}</option>`).join('')}</select>
				<input id="field-landmark-name" class="swal2-input" placeholder="Nombre (ej. Bebedero del bajo)" maxlength="120">
				<label style="display:flex;gap:6px;justify-content:center;margin-top:10px;font-size:14px"><input type="checkbox" id="field-landmark-gps" ${position ? 'checked' : ''}> Usar mi ubicación GPS actual</label>`,
			showCancelButton: true,
			confirmButtonText: 'Continuar',
			cancelButtonText: 'Cancelar',
			confirmButtonColor: '#183d32',
			preConfirm: () => {
				const name = document.getElementById('field-landmark-name').value.trim();
				if (!name) Swal.showValidationMessage('Escribe un nombre.');

				return { type: document.getElementById('field-landmark-type').value, name, useGps: document.getElementById('field-landmark-gps').checked };
			},
		});
		if (!value) return;

		const shape = farm.catalogs?.landmark_geometries?.[value.type] || 'point';
		let fields;
		let local;

		if (shape === 'point' && value.useGps && position) {
			fields = [['latitude', String(position.latitude)], ['longitude', String(position.longitude)]];
			local = { latitude: position.latitude, longitude: position.longitude };
		} else {
			readout.textContent = shape === 'point' ? 'Toca el lugar en el mapa.' : 'Dibuja el elemento tocando sus puntos; termina en el último.';
			const layer = await draw(shape);
			if (!layer) return;
			const geometry = layerGeometry(layer);
			layer.remove();
			if (geometry.type === 'Point') {
				fields = [['latitude', String(geometry.coordinates[1])], ['longitude', String(geometry.coordinates[0])]];
				local = { latitude: geometry.coordinates[1], longitude: geometry.coordinates[0] };
			} else {
				fields = [['geometry', JSON.stringify(geometry)]];
				local = { geometry_geojson: geometry };
			}
		}

		if (await save({ url: `/farms/${farm.id}/landmarks`, fields: [['type', value.type], ['name', value.name], ...fields], label: 'Punto del mapa', summary: `${types[value.type]} · ${value.name}` })) {
			await db.landmarks.put({ id: `local-${uuid()}`, farm_id: farm.id, type: value.type, name: value.name, _pending: true, ...local });
			mountFieldMap(host, farm, { save, can });
		}
	});

	/* Redibujar un potrero */
	readout.addEventListener('click', async (event) => {
		const button = event.target.closest('[data-edit-paddock]');
		if (!button) return;

		const id = Number(button.dataset.editPaddock);
		const layer = paddockLayers.get(id);
		const paddock = paddocks.find((candidate) => candidate.id === id);
		layer.pm.enable({ allowSelfIntersection: false });
		readout.innerHTML = `Mueve los vértices de <strong>${escapeHtml(paddock.name)}</strong>. <button type="button" class="button button-primary button-small" data-save-paddock>Guardar forma</button> <button type="button" class="button button-secondary button-small" data-cancel-paddock>Cancelar</button>`;

		readout.querySelector('[data-cancel-paddock]').addEventListener('click', () => mountFieldMap(host, farm, { save, can }), { once: true });
		readout.querySelector('[data-save-paddock]').addEventListener('click', async () => {
			layer.pm.disable();
			const geometry = layerGeometry(layer);
			if (await save({ url: `/farms/${farm.id}/map/paddocks/${id}`, fields: [['_method', 'PUT'], ['geometry', JSON.stringify(geometry)]], label: 'Potrero del mapa', summary: `${paddock.name} · ${measureText(geometry)}` })) {
				await db.paddocks.update(id, { boundary_geojson: geometry, boundary_area_m2: geometryArea(geometry), _pending: true });
				mountFieldMap(host, farm, { save, can });
			}
		}, { once: true });
	});
};

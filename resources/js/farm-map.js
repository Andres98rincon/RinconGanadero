import Swal from 'sweetalert2';

/**
 * Mapa inteligente de fincas: capas libres, catastro IGAC, linderos, potreros,
 * infraestructura, relieve, suelos y mediciones. Leaflet y Leaflet-Geoman llegan por CDN.
 */

const EARTH_RADIUS = 6378137;
const SWAL_COLOR = '#183d32';

const LANDMARK_ICONS = {
	water_point: '💧', feeder: '🌾', salt_lick: '🧂', corral: '🐄', stable: '🏚️', tank: '🛢️',
	water_source: '🚰', stream: '〰️', river: '🌊', electric_fence: '⚡', road: '🛤️', building: '🏠',
	crop: '🌱', grazing_zone: '🌿', irrigation: '💦', gate: '🚪', other: '📍',
};

const LANDMARK_COLORS = {
	stream: '#2f7fb5', river: '#1f5f9e', electric_fence: '#f0b429', road: '#8b6b4a', irrigation: '#38a3d1',
	building: '#7c5c3b', crop: '#6b8e23', grazing_zone: '#4d9a4f',
};

const OCCUPANCY_LABELS = { occupied: 'Ocupado', resting: 'En descanso', inactive: 'Inactivo' };

const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({
	'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
}[character]));

const numberFormat = (value, decimals = 0) => Number(value ?? 0).toLocaleString('es-CO', {
	minimumFractionDigits: decimals,
	maximumFractionDigits: decimals,
});

const formatArea = (squareMeters) => squareMeters >= 10000
	? `${numberFormat(squareMeters / 10000, 2)} ha <small>(${numberFormat(squareMeters)} m²)</small>`
	: `${numberFormat(squareMeters)} m² <small>(${numberFormat(squareMeters / 10000, 4)} ha)</small>`;

const formatLength = (meters) => meters >= 1000 ? `${numberFormat(meters / 1000, 2)} km` : `${numberFormat(meters, 1)} m`;

/* ---------- Geometría en el navegador (misma fórmula que el servidor) ---------- */

const toRadians = (degrees) => degrees * Math.PI / 180;

function haversine([lng1, lat1], [lng2, lat2]) {
	const dLat = toRadians(lat2 - lat1);
	const dLng = toRadians(lng2 - lng1);
	const a = Math.sin(dLat / 2) ** 2 + Math.cos(toRadians(lat1)) * Math.cos(toRadians(lat2)) * Math.sin(dLng / 2) ** 2;

	return 2 * EARTH_RADIUS * Math.asin(Math.min(1, Math.sqrt(a)));
}

function ringArea(ring) {
	let area = 0;
	for (let index = 0; index < ring.length - 1; index += 1) {
		area += toRadians(ring[index + 1][0] - ring[index][0]) * (2 + Math.sin(toRadians(ring[index][1])) + Math.sin(toRadians(ring[index + 1][1])));
	}

	return Math.abs(area * EARTH_RADIUS * EARTH_RADIUS / 2);
}

const polygonsOf = (geometry) => geometry?.type === 'Polygon' ? [geometry.coordinates] : (geometry?.type === 'MultiPolygon' ? geometry.coordinates : []);

const lineLength = (positions) => positions.slice(1).reduce((total, position, index) => total + haversine(positions[index], position), 0);

function geometryArea(geometry) {
	return polygonsOf(geometry).reduce((total, polygon) => total + polygon.reduce((sum, ring, index) => sum + (index === 0 ? ringArea(ring) : -ringArea(ring)), 0), 0);
}

const geometryPerimeter = (geometry) => polygonsOf(geometry).reduce((total, polygon) => total + lineLength(polygon[0]), 0);

function layerGeometry(layer) {
	const geojson = layer.toGeoJSON(7);

	return geojson.type === 'FeatureCollection' ? geojson.features[0]?.geometry : geojson.geometry;
}

/* ---------- Utilidades de red ---------- */

function csrfToken() {
	return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
}

async function request(url, { method = 'GET', body = null, query = null } = {}) {
	const target = new URL(url, window.location.origin);
	Object.entries(query ?? {}).forEach(([key, value]) => target.searchParams.set(key, value));

	const isForm = body instanceof FormData;
	const response = await fetch(target, {
		method: isForm && method !== 'POST' ? 'POST' : method,
		headers: {
			Accept: 'application/json',
			'X-CSRF-TOKEN': csrfToken(),
			'X-Requested-With': 'XMLHttpRequest',
			...(body && !isForm ? { 'Content-Type': 'application/json' } : {}),
		},
		body: isForm ? body : (body ? JSON.stringify(body) : null),
		credentials: 'same-origin',
	});

	let payload = {};
	try {
		payload = await response.json();
	} catch {
		payload = {};
	}

	if (!response.ok) {
		const error = new Error(payload.message || firstError(payload) || 'No fue posible completar la acción.');
		error.status = response.status;
		error.payload = payload;
		throw error;
	}

	return payload;
}

function firstError(payload) {
	const errors = payload?.errors ? Object.values(payload.errors) : [];

	return errors.length ? errors[0][0] : null;
}

function toast(message, icon = 'success') {
	Swal.fire({ toast: true, position: 'top-end', icon, title: message, showConfirmButton: false, timer: 3200, timerProgressBar: true });
}

function alertError(error) {
	Swal.fire({ icon: 'error', title: 'No se pudo completar', text: firstError(error.payload) || error.message, confirmButtonColor: SWAL_COLOR });
}

const waitForGeoman = () => new Promise((resolve) => {
	let attempts = 0;
	const check = () => {
		if (window.L?.PM || attempts > 80) {
			resolve(Boolean(window.L?.PM));

			return;
		}
		attempts += 1;
		setTimeout(check, 100);
	};
	check();
});

/* ---------- Mapa ---------- */

export async function initializeSmartMap(root) {
	const L = window.L;
	if (!L) {
		return;
	}

	const config = JSON.parse(root.querySelector('[data-smart-map-config]').textContent);
	const isWide = () => window.innerWidth > 900;
	const framePadding = () => (isWide() ? { paddingTopLeft: [110, 90], paddingBottomRight: [400, 30] } : { paddingTopLeft: [70, 150], paddingBottomRight: [20, 150] });
	const popupOptions = (maxWidth = 280) => ({ className: 'sm-popup', maxWidth, autoPanPaddingTopLeft: isWide() ? [110, 90] : [60, 150], autoPanPaddingBottomRight: isWide() ? [400, 30] : [20, 150] });
	let data = JSON.parse(root.querySelector('[data-smart-map-data]').textContent);
	const hasGeoman = await waitForGeoman();

	const map = L.map(root.querySelector('[data-sm-canvas]'), {
		zoomControl: false,
		attributionControl: true,
		preferCanvas: false,
		maxZoom: 20,
	}).setView([data.farm.latitude ?? 4.6, data.farm.longitude ?? -74.1], data.farm.latitude ? 15 : 6);

	L.control.zoom({ position: 'bottomright' }).addTo(map);
	L.control.scale({ position: 'bottomleft', imperial: false }).addTo(map);
	if (hasGeoman) {
		map.pm.setLang('es');
		map.pm.setGlobalOptions({ snappable: true, snapDistance: 15, allowSelfIntersection: false });
	}

	/* Capas base */
	const baseLayers = Object.fromEntries(config.baseLayers.map((layer) => [layer.key, L.tileLayer(layer.url, {
		maxZoom: 20,
		maxNativeZoom: layer.max_native_zoom,
		attribution: layer.attribution,
		subdomains: 'abc',
		crossOrigin: true,
	})]));
	let activeBase = baseLayers[config.baseLayers[0].key].addTo(map);
	root.querySelectorAll('input[name="sm-base"]').forEach((input) => input.addEventListener('change', () => {
		map.removeLayer(activeBase);
		activeBase = baseLayers[input.value].addTo(map);
		activeBase.bringToBack();
	}));

	/* Grupos de información */
	const groups = {
		cadastre: L.featureGroup(),
		elevation: L.featureGroup(),
		slope: L.featureGroup(),
		water: L.featureGroup(),
		roads: L.featureGroup(),
		paddocks: L.featureGroup().addTo(map),
		boundary: L.featureGroup().addTo(map),
		landmarks: L.featureGroup().addTo(map),
		search: L.featureGroup().addTo(map),
		tools: L.featureGroup().addTo(map),
	};

	const ui = {
		hint: root.querySelector('[data-sm-hint]'),
		coordinates: root.querySelector('[data-sm-coordinates]'),
		summary: root.querySelector('[data-sm-summary]'),
		boundaryInfo: root.querySelector('[data-sm-boundary-info]'),
		vertices: root.querySelector('[data-sm-vertices]'),
		paddocks: root.querySelector('[data-sm-paddocks]'),
		landmarks: root.querySelector('[data-sm-landmarks]'),
		analysis: root.querySelector('[data-sm-analysis]'),
		profile: root.querySelector('[data-sm-profile]'),
		profileBody: root.querySelector('[data-sm-profile-body]'),
		editBar: root.querySelector('[data-sm-edit-bar]'),
		editLabel: root.querySelector('[data-sm-edit-label]'),
		legend: root.querySelector('[data-sm-legend]'),
		side: root.querySelector('[data-sm-side]'),
		layersPanel: root.querySelector('[data-sm-layers-panel]'),
		searchResults: root.querySelector('[data-sm-search-results]'),
	};

	let boundaryLayer = null;
	const paddockLayers = new Map();
	let editing = null;
	let clickMode = null;
	let reliefCache = null;
	let osmCache = null;

	const showHint = (text) => {
		ui.hint.innerHTML = text ? `${text} <button type="button" data-sm-cancel-hint>Cancelar</button>` : '';
		ui.hint.hidden = !text;
	};

	const cancelInteraction = () => {
		clickMode = null;
		if (hasGeoman) {
			map.pm.disableDraw();
		}
		map.getContainer().classList.remove('is-picking');
		root.querySelectorAll('.sm-tool.is-active').forEach((button) => button.classList.remove('is-active'));
		showHint('');
	};

	ui.hint.addEventListener('click', (event) => {
		if (event.target.closest('[data-sm-cancel-hint]')) {
			cancelInteraction();
			groups.tools.clearLayers();
		}
	});

	document.addEventListener('keydown', (event) => {
		if (event.key === 'Escape') {
			cancelInteraction();
		}
	});

	/* ---------- Dibujo de datos de la finca ---------- */

	function renderBoundary() {
		groups.boundary.clearLayers();
		boundaryLayer = null;

		if (!data.boundary) {
			return;
		}

		boundaryLayer = L.geoJSON(data.boundary.geometry, {
			style: {
				color: data.boundary.is_official_reference ? '#f2b178' : '#ffffff',
				weight: 3,
				dashArray: data.boundary.is_official_reference ? null : '8 6',
				fillColor: '#f2b178',
				fillOpacity: 0.06,
			},
			pmIgnore: false,
		}).addTo(groups.boundary);
		boundaryLayer.bindTooltip(`Lindero · ${escapeHtml(data.boundary.source_label)}`, { sticky: true });
	}

	function renderPaddocks() {
		groups.paddocks.clearLayers();
		paddockLayers.clear();

		data.paddocks.forEach((paddock) => {
			if (!paddock.geometry) {
				if (paddock.latitude !== null && paddock.longitude !== null) {
					L.circleMarker([paddock.latitude, paddock.longitude], { radius: 7, color: '#fff', weight: 2, fillColor: paddock.color, fillOpacity: 1 })
						.bindTooltip(`${escapeHtml(paddock.name)} · sin polígono`)
						.addTo(groups.paddocks);
				}

				return;
			}

			const layer = L.geoJSON(paddock.geometry, {
				style: {
					color: paddock.color,
					weight: 2,
					fillColor: paddock.color,
					fillOpacity: paddock.occupancy_status === 'occupied' ? 0.38 : 0.18,
					dashArray: paddock.outside_farm ? '4 4' : null,
				},
			}).addTo(groups.paddocks);

			layer.bindTooltip(`<strong>${escapeHtml(paddock.name)}</strong><br>${paddock.animals_count} animales`, { sticky: true, className: 'sm-tooltip' });
			layer.bindPopup(() => paddockPopup(paddock), popupOptions(300));
			paddockLayers.set(paddock.id, layer);
		});
	}

	function paddockPopup(paddock) {
		const load = paddock.load_percent !== null ? `<div class="sm-meter"><span style="width:${Math.min(100, paddock.load_percent)}%"></span></div><small>${paddock.load_percent}% de la capacidad (${paddock.capacity})</small>` : '<small>Sin capacidad registrada</small>';
		const days = paddock.occupied_days !== null
			? `Ocupado hace ${paddock.occupied_days} días (desde ${paddock.last_entry})`
			: (paddock.rest_days !== null ? `En descanso hace ${paddock.rest_days} días (salida ${paddock.last_exit})` : 'Sin movimientos registrados');

		return `<div class="sm-popup-body">
			<span class="sm-popup-kicker" style="--chip:${escapeHtml(paddock.color)}">${escapeHtml(paddock.code)} · ${OCCUPANCY_LABELS[paddock.occupancy_status] ?? ''}</span>
			<h4>${escapeHtml(paddock.name)}</h4>
			<p><strong>${paddock.animals_count}</strong> animales · ${paddock.area_m2 ? formatArea(paddock.area_m2) : 'sin área'}</p>
			${load}
			<p class="sm-muted">${escapeHtml(days)}</p>
			${paddock.outside_farm ? '<p class="sm-warning">Parte del potrero queda fuera del lindero (autorizado).</p>' : ''}
			<a class="sm-link" href="${escapeHtml(paddock.url)}">Abrir potrero →</a>
		</div>`;
	}

	function landmarkLayer(landmark) {
		const icon = LANDMARK_ICONS[landmark.type] ?? '📍';
		const color = LANDMARK_COLORS[landmark.type] ?? '#183d32';

		if (landmark.geometry.type === 'Point') {
			return L.marker([landmark.geometry.coordinates[1], landmark.geometry.coordinates[0]], {
				icon: L.divIcon({ className: 'sm-marker', html: `<span>${icon}</span>`, iconSize: [34, 34], iconAnchor: [17, 17], popupAnchor: [0, -16] }),
				title: landmark.name,
			});
		}

		return L.geoJSON(landmark.geometry, {
			style: {
				color,
				weight: landmark.type === 'electric_fence' ? 3 : 4,
				dashArray: landmark.type === 'electric_fence' ? '2 6' : (landmark.type === 'road' ? '10 6' : null),
				fillColor: color,
				fillOpacity: 0.25,
			},
		});
	}

	function landmarkPopup(landmark) {
		const photos = landmark.photos.length
			? `<div class="sm-photos">${landmark.photos.map((photo) => `<a href="${escapeHtml(photo.url)}" target="_blank" rel="noopener"><img src="${escapeHtml(photo.thumb)}" alt="Foto de ${escapeHtml(landmark.name)}" loading="lazy"></a>`).join('')}</div>`
			: '';
		const measure = landmark.length_m ? `<p>Longitud: ${formatLength(landmark.length_m)}</p>` : (landmark.area_m2 ? `<p>Área: ${formatArea(landmark.area_m2)}</p>` : '');

		return `<div class="sm-popup-body">
			<span class="sm-popup-kicker">${LANDMARK_ICONS[landmark.type] ?? ''} ${escapeHtml(landmark.type_label)}${landmark.paddock ? ` · ${escapeHtml(landmark.paddock)}` : ''}</span>
			<h4>${escapeHtml(landmark.name)}</h4>
			${measure}
			${landmark.notes ? `<p>${escapeHtml(landmark.notes)}</p>` : ''}
			${photos}
			<p class="sm-muted">${numberFormat(landmark.latitude, 6)}, ${numberFormat(landmark.longitude, 6)}</p>
			${config.canManage ? `<div class="sm-popup-actions"><button type="button" class="button button-secondary button-small" data-sm-edit-landmark="${landmark.id}">Editar</button><button type="button" class="button button-danger button-small" data-sm-delete-landmark="${landmark.id}">Eliminar</button></div>` : ''}
		</div>`;
	}

	function renderLandmarks() {
		groups.landmarks.clearLayers();
		data.landmarks.forEach((landmark) => {
			const layer = landmarkLayer(landmark);
			layer.bindPopup(() => landmarkPopup(landmark), popupOptions(300));
			layer.addTo(groups.landmarks);
		});
	}

	/* ---------- Paneles ---------- */

	function renderSummary() {
		const stats = data.stats;
		const occupancy = data.paddocks.length
			? data.paddocks.map((paddock) => {
				const width = paddock.load_percent !== null ? Math.min(100, paddock.load_percent) : (paddock.animals_count > 0 ? 100 : 0);

				return `<div class="sm-bar-row"><span>${escapeHtml(paddock.name)}</span><div class="sm-bar"><span style="width:${width}%;background:${escapeHtml(paddock.color)}"></span></div><strong>${paddock.animals_count}</strong></div>`;
			}).join('')
			: '<p class="sm-empty">Aún no hay potreros en esta finca.</p>';
		const typeCounts = Object.entries(stats.landmarks_by_type);

		ui.summary.innerHTML = `
			<div class="sm-stat-grid">
				<div class="sm-stat"><span>Área del lindero</span><strong>${stats.boundary_area_hectares !== null ? `${numberFormat(stats.boundary_area_hectares, 2)} ha` : '—'}</strong></div>
				<div class="sm-stat"><span>Perímetro</span><strong>${stats.perimeter_m !== null ? formatLength(stats.perimeter_m) : '—'}</strong></div>
				<div class="sm-stat"><span>Potreros mapeados</span><strong>${stats.mapped_paddocks}/${stats.paddocks}</strong></div>
				<div class="sm-stat"><span>Animales en potreros</span><strong>${numberFormat(stats.animals_in_paddocks)}</strong></div>
			</div>
			${stats.mapped_share_percent !== null ? `<div class="sm-donut-row"><div class="sm-donut" style="--value:${stats.mapped_share_percent}"><span>${numberFormat(stats.mapped_share_percent, 0)}%</span></div><p>del área de la finca está dividida en potreros (${numberFormat(stats.mapped_paddock_hectares, 2)} ha).</p></div>` : ''}
			<p class="sm-section-label">Ocupación por potrero</p>
			<div class="sm-bars">${occupancy}</div>
			<div class="sm-pill-row"><span class="sm-pill sm-pill-occupied">${stats.occupied_paddocks} ocupados</span><span class="sm-pill sm-pill-resting">${stats.resting_paddocks} en descanso</span></div>
			<p class="sm-section-label">Infraestructura (${stats.landmarks})</p>
			<div class="sm-pill-row">${typeCounts.length ? typeCounts.map(([type, count]) => `<span class="sm-pill">${LANDMARK_ICONS[type] ?? ''} ${count} ${escapeHtml(data.landmark_types.find((item) => item.key === type)?.label ?? type)}</span>`).join('') : '<span class="sm-empty">Sin elementos registrados.</span>'}</div>
			<p class="sm-section-label">Catastro</p>
			<dl class="sm-dl">
				<div><dt>Número predial</dt><dd>${escapeHtml(data.farm.cadastral_code ?? 'No vinculado')}</dd></div>
				${data.farm.cadastral_previous_code ? `<div><dt>Número anterior</dt><dd>${escapeHtml(data.farm.cadastral_previous_code)}</dd></div>` : ''}
				<div><dt>Matrícula</dt><dd>${escapeHtml(data.farm.property_registration_number ?? 'No registrada')}</dd></div>
				<div><dt>Área registrada</dt><dd>${data.farm.registered_area_hectares !== null ? `${numberFormat(data.farm.registered_area_hectares, 2)} ha` : '—'}</dd></div>
			</dl>`;
	}

	function renderBoundaryPanel() {
		if (!data.boundary) {
			ui.boundaryInfo.innerHTML = '<p class="sm-empty">La finca aún no tiene lindero. Búscala por número predial, dibújala o importa un GeoJSON.</p>';
			ui.vertices.innerHTML = '';

			return;
		}

		const measures = data.boundary.measurements;
		ui.boundaryInfo.innerHTML = `
			<div class="sm-source-badge ${data.boundary.is_official_reference ? 'is-official' : 'is-approximate'}">
				${data.boundary.is_official_reference ? 'Referencia catastral IGAC' : 'Delimitación aproximada'} · ${escapeHtml(data.boundary.source_label)}
			</div>
			<div class="sm-stat-grid">
				<div class="sm-stat"><span>Área</span><strong>${formatArea(measures.area_m2)}</strong></div>
				<div class="sm-stat"><span>Perímetro</span><strong>${formatLength(measures.perimeter_m)}</strong></div>
				<div class="sm-stat"><span>Vértices</span><strong>${measures.vertices.length}</strong></div>
				<div class="sm-stat"><span>Actualizado</span><strong>${escapeHtml(data.boundary.updated_at ?? '—')}</strong></div>
			</div>
			${data.farm.cadastral_area_m2 && data.boundary.is_official_reference ? `<p class="sm-muted">Área calculada sobre el polígono catastral (geodésica). Verifica el área oficial en el certificado catastral.</p>` : ''}`;
		ui.vertices.innerHTML = `
			<p class="sm-section-label">Vértices y lados</p>
			<div class="sm-table-wrap"><table class="sm-table"><thead><tr><th>#</th><th>Latitud</th><th>Longitud</th><th>Lado</th></tr></thead><tbody>
				${measures.vertices.map((vertex) => `<tr><td>${measures.vertices.some((item) => item.polygon > 1) ? `${vertex.polygon}.` : ''}${vertex.number}</td><td>${vertex.latitude.toFixed(6)}</td><td>${vertex.longitude.toFixed(6)}</td><td>${formatLength(vertex.side_length_m)}</td></tr>`).join('')}
			</tbody></table></div>`;
	}

	function renderPaddockPanel() {
		ui.paddocks.innerHTML = data.paddocks.length ? data.paddocks.map((paddock) => `
			<article class="sm-card" data-sm-paddock="${paddock.id}">
				<span class="sm-card-color" style="background:${escapeHtml(paddock.color)}"></span>
				<div class="sm-card-body">
					<strong>${escapeHtml(paddock.name)} <small>${escapeHtml(paddock.code)}</small></strong>
					<span>${paddock.animals_count} animales${paddock.capacity ? ` / ${paddock.capacity}` : ''} · ${paddock.area_m2 ? `${numberFormat(paddock.area_m2 / 10000, 2)} ha` : 'sin polígono'}</span>
					<span class="sm-status sm-status-${paddock.occupancy_status}">${OCCUPANCY_LABELS[paddock.occupancy_status]}${paddock.occupied_days !== null ? ` · ${paddock.occupied_days} d` : ''}${paddock.rest_days !== null ? ` · ${paddock.rest_days} d` : ''}</span>
				</div>
				<div class="sm-card-actions">
					${paddock.geometry ? `<button type="button" class="sm-icon-button" data-sm-focus-paddock="${paddock.id}" title="Ver en el mapa">◎</button>` : ''}
					${config.canManage ? `
						<input type="color" value="${escapeHtml(paddock.color)}" data-sm-paddock-color="${paddock.id}" title="Color del potrero" ${paddock.geometry ? '' : 'disabled'}>
						<button type="button" class="sm-icon-button" data-sm-draw-paddock="${paddock.id}" title="${paddock.geometry ? 'Editar polígono' : 'Dibujar polígono'}">✏️</button>
						${paddock.geometry ? `<button type="button" class="sm-icon-button" data-sm-clear-paddock="${paddock.id}" title="Quitar polígono">🗑️</button>` : ''}
					` : ''}
				</div>
			</article>`).join('') : '<p class="sm-empty">No hay potreros registrados. Crea el primero dibujándolo en el mapa.</p>';
	}

	function renderLandmarkPanel() {
		ui.landmarks.innerHTML = data.landmarks.length ? data.landmarks.map((landmark) => `
			<article class="sm-card" data-sm-landmark="${landmark.id}">
				<span class="sm-card-icon">${LANDMARK_ICONS[landmark.type] ?? '📍'}</span>
				<div class="sm-card-body">
					<strong>${escapeHtml(landmark.name)}</strong>
					<span>${escapeHtml(landmark.type_label)}${landmark.paddock ? ` · ${escapeHtml(landmark.paddock)}` : ''}${landmark.length_m ? ` · ${formatLength(landmark.length_m)}` : ''}${landmark.area_m2 ? ` · ${numberFormat(landmark.area_m2)} m²` : ''}</span>
					${landmark.photos.length ? `<span class="sm-muted">📷 ${landmark.photos.length} foto(s)</span>` : ''}
				</div>
				<div class="sm-card-actions">
					<button type="button" class="sm-icon-button" data-sm-focus-landmark="${landmark.id}" title="Ver en el mapa">◎</button>
				</div>
			</article>`).join('') : '<p class="sm-empty">Registra bebederos, corrales, cercas, quebradas y demás infraestructura.</p>';
	}

	function renderAll({ fit = false } = {}) {
		renderBoundary();
		renderPaddocks();
		renderLandmarks();
		renderSummary();
		renderBoundaryPanel();
		renderPaddockPanel();
		renderLandmarkPanel();
		renderLegend();
		if (fit) {
			fitFarm();
		}
	}

	function applyMap(payload, message) {
		if (payload?.map) {
			data = payload.map;
			reliefCache = null;
			renderAll();
		}
		if (message ?? payload?.message) {
			toast(message ?? payload.message);
		}
	}

	function fitFarm() {
		const bounds = L.latLngBounds([]);
		[groups.boundary, groups.paddocks, groups.landmarks].forEach((group) => {
			const groupBounds = group.getBounds?.();
			if (groupBounds?.isValid()) {
				bounds.extend(groupBounds);
			}
		});

		if (bounds.isValid()) {
			map.fitBounds(bounds, { ...framePadding(), maxZoom: 17 });
		} else if (data.farm.latitude !== null) {
			map.setView([data.farm.latitude, data.farm.longitude], 15);
		}
	}

	/* ---------- Leyenda ---------- */

	function renderLegend() {
		const items = [];
		const active = (key) => root.querySelector(`[data-sm-overlay="${key}"]`)?.checked;

		if (active('paddocks') && data.paddocks.length) {
			items.push(`<div class="sm-legend-block"><strong>Potreros</strong>${data.paddocks.filter((paddock) => paddock.geometry).map((paddock) => `<span><i style="background:${escapeHtml(paddock.color)}"></i>${escapeHtml(paddock.name)}</span>`).join('')}<span><i class="is-dashed"></i>Lindero aproximado</span><span><i class="is-official"></i>Lindero catastral</span></div>`);
		}
		if (active('elevation') && reliefCache) {
			items.push(`<div class="sm-legend-block"><strong>Elevación (m s. n. m.)</strong><div class="sm-gradient"></div><div class="sm-gradient-labels"><span>${numberFormat(reliefCache.min_m)}</span><span>${numberFormat(reliefCache.max_m)}</span></div><small>${escapeHtml(reliefCache.model)} · celdas de ~${numberFormat(reliefCache.cell_size_m)} m</small></div>`);
		}
		if (active('slope')) {
			items.push(`<div class="sm-legend-block"><strong>Pendiente</strong>${[['#4d9a4f', '0–7 % plano a suave'], ['#b5c637', '7–12 % ondulado'], ['#f0b429', '12–25 % inclinado'], ['#e0752d', '25–50 % fuerte'], ['#b42318', '> 50 % muy fuerte']].map(([color, label]) => `<span><i style="background:${color}"></i>${label}</span>`).join('')}</div>`);
		}
		if (active('water') || active('roads')) {
			items.push('<div class="sm-legend-block"><strong>OpenStreetMap</strong><span><i class="is-line" style="background:#2f7fb5"></i>Ríos y quebradas</span><span><i class="is-line" style="background:#c47f2c"></i>Vías y caminos</span></div>');
		}
		if (active('cadastre')) {
			items.push('<div class="sm-legend-block"><strong>Catastro IGAC</strong><span><i class="is-outline"></i>Predios rurales (clic para ver)</span></div>');
		}

		ui.legend.innerHTML = items.length ? `<p class="sm-section-label">Leyenda</p>${items.join('')}` : '';
	}

	/* ---------- Capas de referencia ---------- */

	let cadastreTimer = null;
	async function loadCadastreInView() {
		if (!map.hasLayer(groups.cadastre)) {
			return;
		}
		if (map.getZoom() < 15) {
			groups.cadastre.clearLayers();
			showHint('Acerca el mapa (zoom 15 o más) para ver los predios del catastro.');
			setTimeout(() => ui.hint.textContent.startsWith('Acerca') && showHint(''), 3500);

			return;
		}

		const bounds = map.getBounds();
		try {
			const collection = await request(config.urls.cadastreBounds, { query: { west: bounds.getWest(), south: bounds.getSouth(), east: bounds.getEast(), north: bounds.getNorth() } });
			groups.cadastre.clearLayers();
			L.geoJSON(collection, {
				style: { color: '#ffd166', weight: 1.5, fillOpacity: 0.04, fillColor: '#ffd166' },
				onEachFeature: (feature, layer) => layer.bindPopup(() => parcelCard(feature.properties, feature.geometry), popupOptions(320)),
			}).addTo(groups.cadastre);
		} catch (error) {
			toast(error.message, 'warning');
		}
	}

	map.on('moveend', () => {
		clearTimeout(cadastreTimer);
		cadastreTimer = setTimeout(loadCadastreInView, 450);
	});

	async function loadRelief() {
		if (reliefCache) {
			return reliefCache;
		}
		reliefCache = await request(config.urls.grid);

		return reliefCache;
	}

	function elevationColor(value, min, max) {
		if (value === null) {
			return '#9ca3af';
		}
		const ratio = max > min ? (value - min) / (max - min) : 0.5;
		const stops = [[0, [26, 152, 80]], [0.35, [166, 217, 106]], [0.6, [254, 224, 139]], [0.85, [215, 140, 70]], [1, [140, 81, 42]]];
		const upper = stops.findIndex(([stop]) => stop >= ratio);
		const [stopB, colorB] = stops[Math.max(1, upper)];
		const [stopA, colorA] = stops[Math.max(0, upper - 1)];
		const local = stopB > stopA ? (ratio - stopA) / (stopB - stopA) : 0;

		return `rgb(${colorA.map((channel, index) => Math.round(channel + (colorB[index] - channel) * local)).join(',')})`;
	}

	async function showRelief(kind) {
		try {
			const grid = await loadRelief();
			const group = groups[kind];
			group.clearLayers();
			grid.cells.forEach((cell) => {
				const color = kind === 'elevation' ? elevationColor(cell.elevation_m, grid.min_m, grid.max_m) : cell.slope_class.color;
				L.rectangle([[cell.south, cell.west], [cell.north, cell.east]], { stroke: false, fillColor: color, fillOpacity: 0.55, interactive: true })
					.bindTooltip(`${cell.elevation_m !== null ? `${numberFormat(cell.elevation_m)} m s. n. m.` : 'Sin dato'}<br>Pendiente: ${cell.slope_percent !== null ? `${numberFormat(cell.slope_percent, 1)} % (${numberFormat(cell.slope_degrees, 1)}°)` : '—'}`, { sticky: true })
					.addTo(group);
			});
			renderLegend();
			renderReliefSummary(grid);
		} catch (error) {
			root.querySelector(`[data-sm-overlay="${kind}"]`).checked = false;
			map.removeLayer(groups[kind]);
			alertError(error);
		}
	}

	function renderReliefSummary(grid) {
		const classes = {};
		grid.cells.forEach((cell) => {
			classes[cell.slope_class.label] = classes[cell.slope_class.label] ?? { count: 0, color: cell.slope_class.color };
			classes[cell.slope_class.label].count += 1;
		});
		const total = grid.cells.length;

		ui.analysis.innerHTML = `
			<div class="sm-result">
				<h4>🗻 Relieve de la finca</h4>
				<div class="sm-stat-grid">
					<div class="sm-stat"><span>Elevación mínima</span><strong>${numberFormat(grid.min_m)} m</strong></div>
					<div class="sm-stat"><span>Elevación máxima</span><strong>${numberFormat(grid.max_m)} m</strong></div>
					<div class="sm-stat"><span>Desnivel</span><strong>${numberFormat((grid.max_m ?? 0) - (grid.min_m ?? 0))} m</strong></div>
					<div class="sm-stat"><span>Celda</span><strong>~${numberFormat(grid.cell_size_m)} m</strong></div>
				</div>
				<p class="sm-section-label">Distribución de pendientes</p>
				${Object.entries(classes).map(([label, item]) => `<div class="sm-bar-row"><span>${escapeHtml(label)}</span><div class="sm-bar"><span style="width:${item.count / total * 100}%;background:${item.color}"></span></div><strong>${Math.round(item.count / total * 100)}%</strong></div>`).join('')}
				<p class="sm-muted">Modelo: ${escapeHtml(grid.model)}. Resolución del modelo ~${grid.resolution_m} m: muestra la tendencia del terreno, no reemplaza un levantamiento topográfico.</p>
			</div>`;
	}

	async function showOsm(kind) {
		try {
			osmCache = osmCache ?? await request(config.urls.hydrography);
			const group = groups[kind];
			group.clearLayers();
			L.geoJSON({ type: 'FeatureCollection', features: osmCache.features.filter((feature) => feature.properties.kind === kind.replace('roads', 'road')) }, {
				style: (feature) => kind === 'water'
					? { color: '#2f7fb5', weight: feature.properties.category === 'river' ? 4 : 2.5, fillColor: '#5aa9e6', fillOpacity: 0.45 }
					: { color: '#c47f2c', weight: ['primary', 'secondary'].includes(feature.properties.category) ? 4 : 2.5, dashArray: ['track', 'path'].includes(feature.properties.category) ? '6 5' : null },
				onEachFeature: (feature, layer) => layer.bindTooltip(`${escapeHtml(feature.properties.label)}${feature.properties.name ? `: ${escapeHtml(feature.properties.name)}` : ''}`, { sticky: true }),
			}).addTo(group);
			if (!osmCache.features.some((feature) => feature.properties.kind === kind.replace('roads', 'road'))) {
				toast(kind === 'water' ? 'OpenStreetMap no tiene ríos o quebradas cartografiados cerca de la finca.' : 'OpenStreetMap no tiene vías cartografiadas cerca de la finca.', 'info');
			}
			renderLegend();
		} catch (error) {
			root.querySelector(`[data-sm-overlay="${kind}"]`).checked = false;
			map.removeLayer(groups[kind]);
			alertError(error);
		}
	}

	root.querySelectorAll('[data-sm-overlay]').forEach((input) => input.addEventListener('change', () => {
		const key = input.dataset.smOverlay;
		const group = groups[key];

		if (!input.checked) {
			map.removeLayer(group);
			renderLegend();

			return;
		}

		group.addTo(map);
		if (key === 'cadastre') {
			loadCadastreInView();
		} else if (key === 'elevation' || key === 'slope') {
			showRelief(key);
		} else if (key === 'water' || key === 'roads') {
			showOsm(key);
		}
		groups.boundary.bringToFront();
		renderLegend();
	}));

	/* ---------- Búsqueda: número predial, dirección o coordenadas ---------- */

	const searchForm = root.querySelector('[data-sm-search]');
	const searchMode = root.querySelector('[data-sm-search-mode]');
	const searchInput = root.querySelector('[data-sm-search-input]');
	const placeholders = {
		code: '30 dígitos (nacional) o 20 (anterior)',
		address: 'Ej.: Vereda El Carmen, Puerto López, Meta',
		coordinates: 'Ej.: 4.0912, -72.9551',
	};
	searchMode.addEventListener('change', () => {
		searchInput.placeholder = placeholders[searchMode.value];
		ui.searchResults.hidden = true;
	});

	function parcelCard(parcel, geometry) {
		return `<div class="sm-popup-body sm-parcel">
			<span class="sm-popup-kicker">Predio ${escapeHtml(parcel.zone)} · ${escapeHtml(parcel.source)}</span>
			<h4>${formatArea(parcel.area_m2)}</h4>
			<dl class="sm-dl">
				<div><dt>Número predial nacional</dt><dd>${escapeHtml(parcel.code)}</dd></div>
				${parcel.previous_code ? `<div><dt>Número anterior</dt><dd>${escapeHtml(parcel.previous_code)}</dd></div>` : ''}
				<div><dt>Municipio (DANE)</dt><dd>${escapeHtml(parcel.municipality_code)}</dd></div>
				${parcel.vereda_code ? `<div><dt>Vereda</dt><dd>${escapeHtml(parcel.vereda_code)}</dd></div>` : ''}
				<div><dt>Perímetro</dt><dd>${formatLength(parcel.perimeter_m)}</dd></div>
			</dl>
			<p class="sm-muted">Información catastral de referencia. No reemplaza el certificado catastral ni define linderos jurídicos.</p>
			${config.canManage ? `<button type="button" class="button button-small" data-sm-use-parcel='${escapeHtml(JSON.stringify({ ...parcel, geometry }))}'>Usar como lindero de la finca</button>` : ''}
		</div>`;
	}

	function showParcels(parcels) {
		groups.search.clearLayers();
		parcels.forEach((parcel) => {
			const layer = L.geoJSON(parcel.geometry, { style: { color: '#ffd166', weight: 3, fillColor: '#ffd166', fillOpacity: 0.18 } })
				.bindPopup(() => parcelCard(parcel, parcel.geometry), popupOptions(320))
				.addTo(groups.search);
			if (parcels.length === 1) {
				layer.openPopup();
			}
		});
		const bounds = groups.search.getBounds();
		if (bounds.isValid()) {
			map.fitBounds(bounds, { ...framePadding(), maxZoom: 17 });
			groups.search.getLayers()[0]?.openPopup?.();
		}
	}

	async function searchParcels(query) {
		ui.searchResults.hidden = false;
		ui.searchResults.innerHTML = '<p class="sm-loading">Consultando el catastro del IGAC…</p>';
		try {
			const result = await request(config.urls.cadastre, { query });
			if (!result.parcels.length) {
				ui.searchResults.innerHTML = `<p class="sm-empty">${escapeHtml(result.message)}</p>`;

				return;
			}
			ui.searchResults.hidden = true;
			showParcels(result.parcels);
		} catch (error) {
			ui.searchResults.innerHTML = `<p class="sm-error">${escapeHtml(firstError(error.payload) || error.message)}</p>`;
		}
	}

	function parseCoordinates(text) {
		const numbers = text.replace(/[°NSEWO]/gi, ' ').split(/[\s,;]+/).filter(Boolean).map(Number);
		if (numbers.length !== 2 || numbers.some(Number.isNaN)) {
			return null;
		}
		const [latitude, longitude] = numbers;

		return Math.abs(latitude) <= 90 && Math.abs(longitude) <= 180 ? { latitude, longitude } : null;
	}

	searchForm.addEventListener('submit', async (event) => {
		event.preventDefault();
		const text = searchInput.value.trim();
		if (!text) {
			return;
		}

		if (searchMode.value === 'code') {
			searchParcels({ code: text });

			return;
		}

		if (searchMode.value === 'coordinates') {
			const point = parseCoordinates(text);
			if (!point) {
				toast('Escribe latitud y longitud en grados decimales, separadas por coma.', 'warning');

				return;
			}
			groups.search.clearLayers();
			L.marker([point.latitude, point.longitude], { icon: L.divIcon({ className: 'sm-marker sm-marker-search', html: '<span>📍</span>', iconSize: [34, 34], iconAnchor: [17, 17] }) })
				.bindPopup(`<div class="sm-popup-body"><h4>${point.latitude.toFixed(6)}, ${point.longitude.toFixed(6)}</h4><button type="button" class="button button-small" data-sm-parcel-here="${point.latitude},${point.longitude}">Buscar predio en este punto</button></div>`, popupOptions())
				.addTo(groups.search)
				.openPopup();
			map.setView([point.latitude, point.longitude], 16);

			return;
		}

		ui.searchResults.hidden = false;
		ui.searchResults.innerHTML = '<p class="sm-loading">Buscando la dirección…</p>';
		try {
			const result = await request(config.urls.geocoding, { query: { q: text } });
			ui.searchResults.innerHTML = result.results.length
				? result.results.map((place) => `<button type="button" class="sm-result-item" data-sm-go="${place.latitude},${place.longitude}">${escapeHtml(place.label)}</button>`).join('')
				: '<p class="sm-empty">No encontramos esa dirección. Prueba con vereda, municipio y departamento.</p>';
		} catch (error) {
			ui.searchResults.innerHTML = `<p class="sm-error">${escapeHtml(error.message)}</p>`;
		}
	});

	ui.searchResults.addEventListener('click', (event) => {
		const target = event.target.closest('[data-sm-go]');
		if (!target) {
			return;
		}
		const [latitude, longitude] = target.dataset.smGo.split(',').map(Number);
		ui.searchResults.hidden = true;
		map.setView([latitude, longitude], 15);
		toast('Usa la herramienta «Predio» y haz clic sobre la finca para consultar el catastro.', 'info');
	});

	/* ---------- Clics en el mapa según la herramienta activa ---------- */

	function startPicking(mode, hint, button) {
		cancelInteraction();
		clickMode = mode;
		map.getContainer().classList.add('is-picking');
		button?.classList.add('is-active');
		showHint(hint);
	}

	map.on('click', (event) => {
		const { lat, lng } = event.latlng;
		if (clickMode === 'pick-parcel') {
			cancelInteraction();
			searchParcels({ latitude: lat.toFixed(6), longitude: lng.toFixed(6) });
		} else if (clickMode === 'soil') {
			cancelInteraction();
			analyzeSoil(lat, lng);
		}
	});

	map.on('mousemove', (event) => {
		ui.coordinates.textContent = `${event.latlng.lat.toFixed(6)}, ${event.latlng.lng.toFixed(6)}`;
	});

	/* ---------- Suelos ---------- */

	async function analyzeSoil(latitude, longitude) {
		openTab('analysis');
		groups.tools.clearLayers();
		L.circleMarker([latitude, longitude], { radius: 8, color: '#fff', weight: 2, fillColor: '#8b5a2b', fillOpacity: 1 }).addTo(groups.tools);
		ui.analysis.innerHTML = '<p class="sm-loading">Consultando SoilGrids…</p>';

		try {
			const soil = await request(config.urls.soil, { query: { latitude: latitude.toFixed(5), longitude: longitude.toFixed(5) } });
			if (!soil.has_data) {
				ui.analysis.innerHTML = `<div class="sm-result"><h4>🧪 Suelo</h4><p class="sm-empty">${escapeHtml(soil.notes[0])}</p></div>`;

				return;
			}
			const top = soil.topsoil;
			const texture = [['Arena', top.sand, '#e9c46a'], ['Limo', top.silt, '#a68a64'], ['Arcilla', top.clay, '#9c6644']];
			const rows = Object.entries(soil.labels).map(([key, label]) => `<tr><td>${escapeHtml(label.label)}</td>${Object.keys(soil.depths).map((depth) => `<td>${soil.depths[depth][key] !== null ? numberFormat(soil.depths[depth][key], key === 'phh2o' || key === 'bdod' ? 2 : 1) : '—'}</td>`).join('')}<td>${escapeHtml(label.unit)}</td></tr>`).join('');

			ui.analysis.innerHTML = `
				<div class="sm-result">
					<h4>🧪 Suelo estimado en ${soil.latitude}, ${soil.longitude}</h4>
					<div class="sm-stat-grid">
						<div class="sm-stat"><span>Textura (0–30 cm)</span><strong>${escapeHtml(soil.texture ?? '—')}</strong></div>
						<div class="sm-stat"><span>pH</span><strong>${top.phh2o !== null ? numberFormat(top.phh2o, 1) : '—'}</strong><small>${escapeHtml(soil.ph_class ?? '')}</small></div>
						<div class="sm-stat"><span>Carbono orgánico</span><strong>${top.soc !== null ? `${numberFormat(top.soc, 1)} g/kg` : '—'}</strong><small>${escapeHtml(soil.organic_matter_class ?? '')}</small></div>
						<div class="sm-stat"><span>CIC</span><strong>${top.cec !== null ? numberFormat(top.cec, 1) : '—'}</strong><small>cmol(c)/kg</small></div>
					</div>
					<div class="sm-texture-bar">${texture.map(([label, value, color]) => `<span style="flex:${value ?? 0};background:${color}" title="${label}">${label} ${value !== null ? numberFormat(value, 0) : '—'}%</span>`).join('')}</div>
					${soil.notes.length ? `<ul class="sm-notes">${soil.notes.map((note) => `<li>${escapeHtml(note)}</li>`).join('')}</ul>` : ''}
					<div class="sm-table-wrap"><table class="sm-table"><thead><tr><th>Propiedad</th>${Object.keys(soil.depths).map((depth) => `<th>${escapeHtml(depth)}</th>`).join('')}<th></th></tr></thead><tbody>${rows}</tbody></table></div>
					<p class="sm-notice">${escapeHtml(soil.disclaimer)} Fuente: ${escapeHtml(soil.source)}, resolución ~${soil.resolution_m} m.</p>
				</div>`;
		} catch (error) {
			ui.analysis.innerHTML = `<p class="sm-error">${escapeHtml(error.message)}</p>`;
		}
	}

	/* ---------- Perfil de elevación ---------- */

	async function renderProfile(line) {
		ui.profile.hidden = false;
		ui.profileBody.innerHTML = '<p class="sm-loading">Calculando el perfil con el modelo de elevación…</p>';
		try {
			const profile = await request(config.urls.profile, { method: 'POST', body: { line } });
			const points = profile.points.filter((point) => point.elevation_m !== null);
			const width = 640;
			const height = 170;
			const padding = { left: 44, right: 12, top: 12, bottom: 24 };
			const min = profile.min_m ?? 0;
			const max = Math.max(profile.max_m ?? 1, min + 1);
			const x = (distance) => padding.left + (distance / Math.max(profile.length_m, 1)) * (width - padding.left - padding.right);
			const y = (elevation) => height - padding.bottom - ((elevation - min) / (max - min)) * (height - padding.top - padding.bottom);
			const path = points.map((point, index) => `${index ? 'L' : 'M'}${x(point.distance_m).toFixed(1)},${y(point.elevation_m).toFixed(1)}`).join(' ');
			const area = `${path} L${x(points.at(-1)?.distance_m ?? 0).toFixed(1)},${height - padding.bottom} L${padding.left},${height - padding.bottom} Z`;

			ui.profileBody.innerHTML = `
				<div class="sm-profile-stats">
					<span>Longitud <strong>${formatLength(profile.length_m)}</strong></span>
					<span>Mín. <strong>${numberFormat(profile.min_m)} m</strong></span>
					<span>Máx. <strong>${numberFormat(profile.max_m)} m</strong></span>
					<span>Ascenso <strong>${numberFormat(profile.ascent_m)} m</strong></span>
					<span>Descenso <strong>${numberFormat(profile.descent_m)} m</strong></span>
					<span>Pendiente máx. <strong>${profile.max_slope_percent !== null ? `${numberFormat(profile.max_slope_percent, 1)} %` : '—'}</strong></span>
				</div>
				<svg class="sm-profile-chart" viewBox="0 0 ${width} ${height}" preserveAspectRatio="none" role="img" aria-label="Perfil de elevación">
					<defs><linearGradient id="sm-profile-fill" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#4d9a4f" stop-opacity=".55"/><stop offset="1" stop-color="#4d9a4f" stop-opacity=".05"/></linearGradient></defs>
					<line x1="${padding.left}" x2="${width - padding.right}" y1="${height - padding.bottom}" y2="${height - padding.bottom}" class="sm-axis"/>
					<text x="${padding.left - 6}" y="${y(max) + 4}" class="sm-axis-label" text-anchor="end">${numberFormat(max)}</text>
					<text x="${padding.left - 6}" y="${y(min)}" class="sm-axis-label" text-anchor="end">${numberFormat(min)}</text>
					<text x="${width - padding.right}" y="${height - 6}" class="sm-axis-label" text-anchor="end">${formatLength(profile.length_m)}</text>
					<path d="${area}" fill="url(#sm-profile-fill)"/>
					<path d="${path}" class="sm-profile-line"/>
				</svg>
				<p class="sm-muted">${escapeHtml(profile.model)} · resolución ~${profile.resolution_m} m. Úsalo como referencia del terreno.</p>`;
		} catch (error) {
			ui.profileBody.innerHTML = `<p class="sm-error">${escapeHtml(error.message)}</p>`;
		}
	}

	/* ---------- Dibujo con Geoman ---------- */

	let pendingDraw = null;

	function startDraw(shape, hint, onCreate, pathOptions = {}) {
		if (!hasGeoman) {
			Swal.fire({ icon: 'warning', title: 'Herramientas de dibujo no disponibles', text: 'No se pudo cargar el editor de mapas. Revisa tu conexión y recarga la página.', confirmButtonColor: SWAL_COLOR });

			return;
		}
		cancelInteraction();
		pendingDraw = onCreate;
		showHint(hint);
		map.pm.enableDraw(shape, { pathOptions: { color: '#f2b178', weight: 3, fillOpacity: 0.15, ...pathOptions }, templineStyle: { color: '#f2b178' }, hintlineStyle: { color: '#f2b178', dashArray: '5 5' }, finishOn: shape === 'Line' ? 'dblclick' : null, continueDrawing: false });
	}

	map.on('pm:create', (event) => {
		showHint('');
		root.querySelectorAll('.sm-tool.is-active').forEach((button) => button.classList.remove('is-active'));
		const callback = pendingDraw;
		pendingDraw = null;
		if (callback) {
			callback(event.layer);
		} else {
			map.removeLayer(event.layer);
		}
	});

	function measureLayer(layer) {
		const geometry = layerGeometry(layer);
		const text = geometry.type === 'LineString'
			? `Distancia: <strong>${formatLength(lineLength(geometry.coordinates))}</strong>`
			: `Área: <strong>${formatArea(geometryArea(geometry))}</strong><br>Perímetro: <strong>${formatLength(geometryPerimeter(geometry))}</strong>`;
		layer.bindTooltip(text, { permanent: true, direction: 'center', className: 'sm-measure-tooltip' }).openTooltip();
	}

	/* Edición de vértices de un polígono existente */
	function startEditing(layer, label, onSave) {
		if (!hasGeoman) {
			return;
		}
		cancelInteraction();
		stopEditing();
		editing = { layer, onSave };
		layer.pm.enable({ allowSelfIntersection: false, snappable: true, draggable: true });
		ui.editLabel.textContent = label;
		ui.editBar.hidden = false;
		openTab(label.includes('potrero') ? 'paddocks' : 'boundary');
		if (label.includes('potrero')) {
			// La barra de edición vive en la pestaña de lindero; en potreros se muestra con un aviso flotante.
			showHint(`${escapeHtml(label)} <button type="button" data-sm-save-floating>Guardar</button>`);
		}
	}

	function stopEditing() {
		if (editing) {
			editing.layer.pm.disable();
			editing = null;
		}
		ui.editBar.hidden = true;
	}

	async function saveEditing() {
		if (!editing) {
			return;
		}
		const { layer, onSave } = editing;
		const geometry = layerGeometry(layer.getLayers ? layer.getLayers()[0] : layer);
		try {
			await onSave(geometry);
			stopEditing();
			showHint('');
		} catch (error) {
			alertError(error);
		}
	}

	ui.hint.addEventListener('click', (event) => {
		if (event.target.closest('[data-sm-save-floating]')) {
			saveEditing();
		}
	});

	/* ---------- Lindero ---------- */

	async function saveBoundary(geometry, source, extra = {}) {
		const registration = root.querySelector('[data-sm-registration]')?.value.trim();
		const payload = await request(config.urls.boundary, {
			method: 'PUT',
			body: { geometry, source, property_registration_number: registration || null, ...extra },
		});
		applyMap(payload);
		fitFarm();
	}

	async function confirmAreaUpdate(areaSquareMeters) {
		if (data.farm.registered_area_hectares !== null && Math.abs(data.farm.registered_area_hectares - areaSquareMeters / 10000) < 0.01) {
			return false;
		}
		const answer = await Swal.fire({
			icon: 'question',
			title: '¿Actualizar la extensión de la finca?',
			html: `El lindero mide <strong>${numberFormat(areaSquareMeters / 10000, 2)} ha</strong>. La ficha de la finca registra ${data.farm.registered_area_hectares !== null ? `${numberFormat(data.farm.registered_area_hectares, 2)} ha` : 'sin extensión'}.`,
			showCancelButton: true,
			confirmButtonText: 'Sí, actualizar',
			cancelButtonText: 'No, dejarla igual',
			confirmButtonColor: SWAL_COLOR,
		});

		return answer.isConfirmed;
	}

	root.addEventListener('click', async (event) => {
		const usage = event.target.closest('[data-sm-use-parcel]');
		if (usage) {
			const parcel = JSON.parse(usage.dataset.smUseParcel);
			const answer = await Swal.fire({
				icon: 'info',
				title: 'Usar el predio catastral como lindero',
				html: `Se guardará como <strong>referencia catastral</strong> del IGAC (${formatArea(parcel.area_m2)}).<br><small>No es un lindero jurídico certificado.</small>`,
				showCancelButton: true,
				confirmButtonText: 'Guardar lindero',
				cancelButtonText: 'Cancelar',
				confirmButtonColor: SWAL_COLOR,
			});
			if (!answer.isConfirmed) {
				return;
			}
			try {
				const updateArea = await confirmAreaUpdate(parcel.area_m2);
				await saveBoundary(parcel.geometry, 'cadastral', {
					cadastral_code: parcel.code,
					cadastral_previous_code: parcel.previous_code,
					cadastral_area_m2: parcel.area_m2,
					update_area: updateArea,
				});
				groups.search.clearLayers();
				map.closePopup();
				openTab('boundary');
			} catch (error) {
				alertError(error);
			}

			return;
		}

		const parcelHere = event.target.closest('[data-sm-parcel-here]');
		if (parcelHere) {
			const [latitude, longitude] = parcelHere.dataset.smParcelHere.split(',');
			searchParcels({ latitude, longitude });

			return;
		}

		const action = event.target.closest('[data-sm-action]')?.dataset.smAction;
		const tool = event.target.closest('[data-sm-tool]');

		if (tool) {
			handleTool(tool.dataset.smTool, tool);

			return;
		}

		switch (action) {
			case 'draw-boundary':
				if (data.boundary && !(await Swal.fire({ icon: 'warning', title: 'Reemplazar el lindero', text: 'La finca ya tiene un lindero. El nuevo dibujo lo reemplazará.', showCancelButton: true, confirmButtonText: 'Dibujar nuevo', cancelButtonText: 'Cancelar', confirmButtonColor: SWAL_COLOR })).isConfirmed) {
					return;
				}
				startDraw('Polygon', 'Haz clic en cada vértice del lindero y termina sobre el primer punto.', async (layer) => {
					const geometry = layerGeometry(layer);
					map.removeLayer(layer);
					try {
						await saveBoundary(geometry, 'drawn', { update_area: await confirmAreaUpdate(geometryArea(geometry)) });
					} catch (error) {
						alertError(error);
					}
				});
				break;
			case 'edit-boundary':
				if (!boundaryLayer) {
					toast('Primero dibuja, importa o selecciona un lindero.', 'info');

					return;
				}
				startEditing(boundaryLayer, 'Arrastra los vértices del lindero; clic derecho sobre un vértice para borrarlo.', (geometry) => saveBoundary(geometry, data.boundary.source === 'cadastral' ? 'drawn' : data.boundary.source));
				break;
			case 'save-edit':
				saveEditing();
				break;
			case 'cancel-edit':
				stopEditing();
				showHint('');
				renderAll();
				break;
			case 'delete-boundary':
				if (!data.boundary) {
					return;
				}
				if ((await Swal.fire({ icon: 'warning', title: '¿Eliminar el lindero?', text: 'Los potreros y la infraestructura se conservan.', showCancelButton: true, confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar', confirmButtonColor: '#b42318' })).isConfirmed) {
					try {
						applyMap(await request(config.urls.boundary, { method: 'DELETE' }));
					} catch (error) {
						alertError(error);
					}
				}
				break;
			case 'new-paddock':
				startDraw('Polygon', 'Dibuja el potrero: clic en cada esquina y termina sobre el primer punto.', (layer) => createPaddock(layer), { color: '#4d9a4f' });
				break;
			case 'new-landmark':
				newLandmark();
				break;
			case 'relief':
				root.querySelector('[data-sm-overlay="slope"]').checked = true;
				groups.slope.addTo(map);
				showRelief('slope');
				break;
			case 'close-profile':
				ui.profile.hidden = true;
				groups.tools.clearLayers();
				break;
			default:
				break;
		}
	});

	root.querySelector('[data-sm-import]')?.addEventListener('change', async (event) => {
		const file = event.target.files[0];
		event.target.value = '';
		if (!file) {
			return;
		}
		if (file.size > 3 * 1024 * 1024) {
			alertError(new Error('El archivo supera 3 MB. Simplifica el polígono antes de importarlo.'));

			return;
		}
		try {
			const geojson = JSON.parse(await file.text());
			const preview = L.geoJSON(geojson, { style: { color: '#ffd166', weight: 3, fillOpacity: 0.15 } }).addTo(groups.tools);
			if (!preview.getBounds().isValid()) {
				throw new Error('El archivo no contiene geometrías.');
			}
			map.fitBounds(preview.getBounds(), framePadding());
			const answer = await Swal.fire({ icon: 'question', title: 'Importar lindero', text: `¿Guardar el polígono de «${file.name}» como lindero de la finca?`, showCancelButton: true, confirmButtonText: 'Importar', cancelButtonText: 'Cancelar', confirmButtonColor: SWAL_COLOR });
			groups.tools.clearLayers();
			if (answer.isConfirmed) {
				await saveBoundary(geojson, 'imported');
			}
		} catch (error) {
			groups.tools.clearLayers();
			alertError(error instanceof SyntaxError ? new Error('El archivo no es un GeoJSON válido.') : error);
		}
	});

	/* ---------- Potreros ---------- */

	async function savePaddock(url, method, body) {
		try {
			return await request(url, { method, body });
		} catch (error) {
			if (error.status === 422 && error.payload?.requires_confirmation) {
				const answer = await Swal.fire({
					icon: 'warning',
					title: 'El potrero se sale del lindero',
					text: `${firstError(error.payload)} ¿Guardar de todas formas?`,
					showCancelButton: true,
					confirmButtonText: 'Sí, autorizo guardarlo así',
					cancelButtonText: 'Corregir el dibujo',
					confirmButtonColor: '#b54708',
				});
				if (answer.isConfirmed) {
					return request(url, { method, body: { ...body, allow_outside: true } });
				}

				return null;
			}
			throw error;
		}
	}

	async function createPaddock(layer) {
		const geometry = layerGeometry(layer);
		const nextColor = data.paddock_colors[data.paddocks.length % data.paddock_colors.length];
		const suggestedCode = `P${String(data.paddocks.length + 1).padStart(2, '0')}`;
		const form = await Swal.fire({
			title: 'Nuevo potrero',
			html: `<p class="sm-swal-note">Área dibujada: ${formatArea(geometryArea(geometry))}</p>
				<label class="sm-swal-field">Nombre<input id="sm-paddock-name" class="swal2-input" maxlength="120" placeholder="Ej.: La Ceiba"></label>
				<label class="sm-swal-field">Código<input id="sm-paddock-code" class="swal2-input" maxlength="40" value="${suggestedCode}"></label>
				<label class="sm-swal-field">Capacidad (animales)<input id="sm-paddock-capacity" class="swal2-input" type="number" min="1" placeholder="Opcional"></label>
				<label class="sm-swal-field">Color<input id="sm-paddock-color" type="color" value="${nextColor}"></label>`,
			showCancelButton: true,
			confirmButtonText: 'Crear potrero',
			cancelButtonText: 'Cancelar',
			confirmButtonColor: SWAL_COLOR,
			focusConfirm: false,
			preConfirm: () => {
				const name = document.getElementById('sm-paddock-name').value.trim();
				const code = document.getElementById('sm-paddock-code').value.trim();
				if (!name || !code) {
					Swal.showValidationMessage('Escribe el nombre y el código del potrero.');

					return false;
				}

				return { name, code, capacity: document.getElementById('sm-paddock-capacity').value || null, color: document.getElementById('sm-paddock-color').value };
			},
		});
		map.removeLayer(layer);
		if (!form.isConfirmed) {
			return;
		}
		try {
			const payload = await savePaddock(config.urls.paddocks, 'POST', { geometry, ...form.value });
			if (payload) {
				applyMap(payload);
				openTab('paddocks');
			}
		} catch (error) {
			alertError(error);
		}
	}

	ui.paddocks.addEventListener('click', (event) => {
		const focus = event.target.closest('[data-sm-focus-paddock]');
		const draw = event.target.closest('[data-sm-draw-paddock]');
		const clear = event.target.closest('[data-sm-clear-paddock]');

		if (focus) {
			const layer = paddockLayers.get(Number(focus.dataset.smFocusPaddock));
			map.fitBounds(layer.getBounds(), { ...framePadding(), maxZoom: 18 });
			layer.openPopup(layer.getBounds().getCenter());
			collapseSheet();
		}

		if (draw) {
			const id = Number(draw.dataset.smDrawPaddock);
			const paddock = data.paddocks.find((item) => item.id === id);
			const url = config.urls.paddockUpdate.replace('__ID__', id);
			if (paddock.geometry) {
				const layer = paddockLayers.get(id);
				map.fitBounds(layer.getBounds(), { ...framePadding(), maxZoom: 18 });
				startEditing(layer, `Editando el potrero ${paddock.name}: arrastra los vértices.`, async (geometry) => {
					const payload = await savePaddock(url, 'PUT', { geometry });
					if (payload) {
						applyMap(payload);
					}
				});
				collapseSheet();
			} else {
				startDraw('Polygon', `Dibuja el polígono de «${escapeHtml(paddock.name)}».`, async (layer) => {
					const geometry = layerGeometry(layer);
					map.removeLayer(layer);
					try {
						const payload = await savePaddock(url, 'PUT', { geometry, color: paddock.color });
						if (payload) {
							applyMap(payload);
						}
					} catch (error) {
						alertError(error);
					}
				}, { color: paddock.color });
				collapseSheet();
			}
		}

		if (clear) {
			const id = Number(clear.dataset.smClearPaddock);
			Swal.fire({ icon: 'warning', title: '¿Quitar el polígono?', text: 'El potrero, sus animales y su historial se conservan.', showCancelButton: true, confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar', confirmButtonColor: '#b42318' }).then(async (answer) => {
				if (answer.isConfirmed) {
					try {
						applyMap(await request(config.urls.paddockBoundary.replace('__ID__', id), { method: 'DELETE' }));
					} catch (error) {
						alertError(error);
					}
				}
			});
		}
	});

	ui.paddocks.addEventListener('change', async (event) => {
		const input = event.target.closest('[data-sm-paddock-color]');
		if (!input) {
			return;
		}
		const id = Number(input.dataset.smPaddockColor);
		const paddock = data.paddocks.find((item) => item.id === id);
		try {
			const payload = await savePaddock(config.urls.paddockUpdate.replace('__ID__', id), 'PUT', { geometry: paddock.geometry, color: input.value, allow_outside: paddock.outside_farm });
			if (payload) {
				applyMap(payload, 'Color actualizado.');
			}
		} catch (error) {
			alertError(error);
		}
	});

	/* ---------- Infraestructura ---------- */

	function newLandmark() {
		const select = root.querySelector('[data-sm-landmark-type]');
		const type = select.value;
		const geometryKind = select.selectedOptions[0].dataset.geometry;
		const label = select.selectedOptions[0].textContent.split('·')[0].trim();
		const shape = { point: 'Marker', line: 'Line', polygon: 'Polygon' }[geometryKind];
		const hints = {
			point: `Haz clic donde está el ${label.toLowerCase()}.`,
			line: `Traza ${label.toLowerCase()}: clic en cada punto y doble clic para terminar.`,
			polygon: `Dibuja el área de ${label.toLowerCase()} y termina sobre el primer punto.`,
		};
		collapseSheet();
		startDraw(shape, hints[geometryKind], (layer) => {
			const geometry = layerGeometry(layer);
			map.removeLayer(layer);
			landmarkForm({ type, geometry });
		}, { color: LANDMARK_COLORS[type] ?? '#f2b178' });
	}

	async function landmarkForm(landmark) {
		const isNew = !landmark.id;
		const paddockOptions = ['<option value="">Sin potrero</option>', ...data.paddocks.map((paddock) => `<option value="${paddock.id}" ${landmark.paddock_id === paddock.id ? 'selected' : ''}>${escapeHtml(paddock.name)}</option>`)].join('');
		const typeLabel = data.landmark_types.find((item) => item.key === landmark.type)?.label ?? landmark.type;
		const existingPhotos = (landmark.photos ?? []).map((photo) => `<label class="sm-swal-photo"><img src="${escapeHtml(photo.thumb)}" alt=""><input type="checkbox" value="${photo.id}" data-remove-photo> Quitar</label>`).join('');

		const form = await Swal.fire({
			title: `${LANDMARK_ICONS[landmark.type] ?? ''} ${isNew ? 'Nuevo' : 'Editar'}: ${escapeHtml(typeLabel)}`,
			html: `<label class="sm-swal-field">Nombre<input id="sm-landmark-name" class="swal2-input" maxlength="120" value="${escapeHtml(landmark.name ?? '')}" placeholder="Ej.: ${escapeHtml(typeLabel)} principal"></label>
				<label class="sm-swal-field">Potrero<select id="sm-landmark-paddock" class="swal2-select">${paddockOptions}</select></label>
				<label class="sm-swal-field">Descripción y notas<textarea id="sm-landmark-notes" class="swal2-textarea" maxlength="1000" placeholder="Estado, capacidad, materiales, mantenimiento…">${escapeHtml(landmark.notes ?? '')}</textarea></label>
				${existingPhotos ? `<div class="sm-swal-photos">${existingPhotos}</div>` : ''}
				<label class="sm-swal-field">Fotos (máx. 6, 5 MB c/u)<input id="sm-landmark-photos" type="file" accept="image/jpeg,image/png,image/webp" multiple></label>`,
			showCancelButton: true,
			confirmButtonText: isNew ? 'Guardar elemento' : 'Guardar cambios',
			cancelButtonText: 'Cancelar',
			confirmButtonColor: SWAL_COLOR,
			focusConfirm: false,
			preConfirm: () => {
				const name = document.getElementById('sm-landmark-name').value.trim();
				if (!name) {
					Swal.showValidationMessage('Ponle un nombre al elemento.');

					return false;
				}
				const body = new FormData();
				body.append('type', landmark.type);
				body.append('name', name);
				body.append('paddock_id', document.getElementById('sm-landmark-paddock').value);
				body.append('notes', document.getElementById('sm-landmark-notes').value);
				body.append('geometry', JSON.stringify(landmark.geometry));
				[...document.getElementById('sm-landmark-photos').files].forEach((file) => body.append('photos[]', file));
				document.querySelectorAll('[data-remove-photo]:checked').forEach((input) => body.append('remove_photos[]', input.value));
				if (!isNew) {
					body.append('_method', 'PUT');
				}

				return body;
			},
		});

		if (!form.isConfirmed) {
			return;
		}
		try {
			applyMap(await request(isNew ? config.urls.landmarks : landmark.update_url, { method: 'POST', body: form.value }));
			openTab('landmarks');
		} catch (error) {
			alertError(error);
		}
	}

	map.on('popupopen', (event) => {
		const container = event.popup.getElement();
		container?.querySelector('[data-sm-edit-landmark]')?.addEventListener('click', (click) => {
			const landmark = data.landmarks.find((item) => item.id === Number(click.currentTarget.dataset.smEditLandmark));
			map.closePopup();
			landmarkForm(landmark);
		});
		container?.querySelector('[data-sm-delete-landmark]')?.addEventListener('click', async (click) => {
			const landmark = data.landmarks.find((item) => item.id === Number(click.currentTarget.dataset.smDeleteLandmark));
			const answer = await Swal.fire({ icon: 'warning', title: `¿Eliminar «${escapeHtml(landmark.name)}»?`, text: 'También se borrarán sus fotos.', showCancelButton: true, confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar', confirmButtonColor: '#b42318' });
			if (answer.isConfirmed) {
				try {
					map.closePopup();
					applyMap(await request(landmark.destroy_url, { method: 'DELETE' }));
				} catch (error) {
					alertError(error);
				}
			}
		});
	});

	ui.landmarks.addEventListener('click', (event) => {
		const focus = event.target.closest('[data-sm-focus-landmark]');
		if (!focus) {
			return;
		}
		const id = Number(focus.dataset.smFocusLandmark);
		const index = data.landmarks.findIndex((item) => item.id === id);
		const layer = groups.landmarks.getLayers()[index];
		if (layer.getLatLng) {
			map.setView(layer.getLatLng(), 18);
		} else {
			map.fitBounds(layer.getBounds(), { ...framePadding(), maxZoom: 18 });
		}
		layer.openPopup();
		collapseSheet();
	});

	/* ---------- Herramientas ---------- */

	function handleTool(toolName, button) {
		switch (toolName) {
			case 'locate':
				if (!navigator.geolocation) {
					toast('Este dispositivo no permite obtener la ubicación.', 'warning');

					return;
				}
				navigator.geolocation.getCurrentPosition((position) => {
					const { latitude, longitude, accuracy } = position.coords;
					groups.tools.clearLayers();
					L.circle([latitude, longitude], { radius: accuracy, color: '#2f7fb5', weight: 1, fillOpacity: 0.12 }).addTo(groups.tools);
					L.circleMarker([latitude, longitude], { radius: 7, color: '#fff', weight: 3, fillColor: '#2f7fb5', fillOpacity: 1 })
						.bindPopup(`<div class="sm-popup-body"><h4>Tu ubicación</h4><p>${latitude.toFixed(6)}, ${longitude.toFixed(6)} (±${Math.round(accuracy)} m)</p><button type="button" class="button button-small" data-sm-parcel-here="${latitude},${longitude}">Buscar predio aquí</button></div>`, popupOptions())
						.addTo(groups.tools)
						.openPopup();
					map.setView([latitude, longitude], 17);
				}, () => toast('No se pudo obtener tu ubicación. Revisa los permisos del navegador.', 'warning'), { enableHighAccuracy: true, timeout: 12000 });
				break;
			case 'fit':
				fitFarm();
				break;
			case 'measure-line':
			case 'measure-area':
				button?.classList.add('is-active');
				startDraw(toolName === 'measure-line' ? 'Line' : 'Polygon', toolName === 'measure-line' ? 'Clic en cada punto; doble clic para terminar la medición.' : 'Clic en cada vértice; termina sobre el primer punto.', (layer) => {
					groups.tools.clearLayers();
					layer.addTo(groups.tools);
					measureLayer(layer);
				}, { color: '#ffffff', dashArray: '6 6' });
				button?.classList.add('is-active');
				break;
			case 'profile':
				startDraw('Line', 'Traza la línea del perfil; doble clic para terminar.', (layer) => {
					groups.tools.clearLayers();
					layer.setStyle({ color: '#f2b178', weight: 4 });
					layer.addTo(groups.tools);
					renderProfile(layerGeometry(layer));
				});
				button?.classList.add('is-active');
				break;
			case 'soil':
				startPicking('soil', 'Haz clic en el punto donde quieres estimar el suelo.', button);
				collapseSheet();
				break;
			case 'pick-parcel':
				startPicking('pick-parcel', 'Haz clic sobre el predio para consultar el catastro del IGAC.', button);
				break;
			default:
				break;
		}
	}

	root.querySelectorAll('[data-sm-toggle="layers"]').forEach((button) => button.addEventListener('click', () => {
		ui.layersPanel.classList.toggle('is-open');
	}));

	/* ---------- Pestañas y hoja inferior en móvil ---------- */

	function openTab(name) {
		root.querySelectorAll('[data-sm-tab]').forEach((tab) => tab.classList.toggle('is-active', tab.dataset.smTab === name));
		root.querySelectorAll('[data-sm-panel]').forEach((panel) => panel.classList.toggle('is-active', panel.dataset.smPanel === name));
	}

	function collapseSheet() {
		ui.side.classList.remove('is-expanded');
	}

	root.querySelectorAll('[data-sm-tab]').forEach((tab) => tab.addEventListener('click', () => {
		openTab(tab.dataset.smTab);
		ui.side.classList.add('is-expanded');
	}));
	root.querySelector('[data-sm-sheet-handle]').addEventListener('click', () => ui.side.classList.toggle('is-expanded'));

	root.querySelector('[data-sm-farm-switch]')?.addEventListener('change', (event) => {
		window.location.href = event.target.value;
	});

	renderAll({ fit: true });
	setTimeout(() => map.invalidateSize(), 250);
}

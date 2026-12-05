import Swal from 'sweetalert2';
import { activeFarmId, downloadFarm, prepareFarmForOffline, queueOperation, serializeFields, setActiveFarm, state as syncState } from '../offline-sync';
import { TEMP_PREFIX, db, isTempId, uuid } from './db';

/**
 * Modo campo: consulta y registro de la finca descargada, con o sin internet.
 *
 * Todo se lee de IndexedDB (no del servidor), así la pantalla abre igual en un potrero sin señal.
 * Cada registro se guarda en la cola de sincronización y se refleja de inmediato en la copia local
 * marcado como «pendiente», hasta que el servidor lo confirma en la siguiente descarga.
 */

const SEX = { female: 'Hembra', male: 'Macho', unknown: 'Sin definir' };
const PURPOSES = { dairy: 'Leche', meat: 'Carne', breeding: 'Cría', dual: 'Doble propósito', work: 'Trabajo', other: 'Otro' };
const HEALTH_TYPES = { vaccination: 'Vacunación', deworming: 'Desparasitación', treatment: 'Tratamiento', health_check: 'Revisión sanitaria', other: 'Observación' };
const REPRO_STATUS = { open: 'Vacía', served: 'Servida', pregnant: 'Preñada', lactating: 'Lactando', dry: 'Seca', not_applicable: 'No aplica' };
const EDITABLE_FIELDS = ['ear_tag', 'name', 'species', 'breed_id', 'sex', 'identification_method', 'microchip', 'registration_number', 'birth_date', 'birth_weight_kg', 'color', 'markings', 'purpose', 'status', 'reproductive_status', 'location', 'paddock_id', 'farm_id', 'dam_id', 'sire_id', 'acquisition_type', 'acquisition_date', 'acquisition_cost', 'supplier_name', 'current_weight_kg', 'last_weighed_at', 'health_notes', 'notes'];

const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
const today = () => new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
const number = (value, decimals = 0) => Number(value ?? 0).toLocaleString('es-CO', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
const dateLabel = (value) => (value ? new Date(`${String(value).slice(0, 10)}T12:00:00`).toLocaleDateString('es-CO', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
const options = (map, selected, empty = null) => `${empty !== null ? `<option value="">${escapeHtml(empty)}</option>` : ''}${Object.entries(map).map(([value, label]) => `<option value="${escapeHtml(value)}" ${String(selected ?? '') === String(value) ? 'selected' : ''}>${escapeHtml(label)}</option>`).join('')}`;

const ageLabel = (birthDate) => {
	if (!birthDate) return '';
	const days = Math.floor((Date.now() - new Date(`${birthDate}T12:00:00`).getTime()) / 86400000);
	if (days < 0) return '';
	if (days < 60) return `${days} día${days === 1 ? '' : 's'}`;
	const months = Math.floor(days / 30.44);

	return months < 24 ? `${months} meses` : `${Math.floor(months / 12)} años y ${months % 12} meses`;
};

const animalName = (animal) => [animal?.ear_tag, animal?.name].filter(Boolean).join(' · ');

let root;
let farm = null;

const toast = (icon, title) => Swal.fire({ toast: true, position: 'top-end', icon, title, showConfirmButton: false, timer: 3500 });
const can = (permission) => (farm?.permissions || []).includes(permission);

/* ------------------------------------------------------------- Datos */

const loadFarm = async () => {
	const farms = await db.farms.where('user_id').equals(Number(document.querySelector('meta[name="offline-user-id"]')?.content)).toArray();
	const id = activeFarmId();
	farm = farms.find((candidate) => candidate.id === id) || farms[0] || null;

	return farms;
};

const farmAnimals = () => (farm ? db.animals.where('farm_id').equals(farm.id).toArray() : []);
const paddocks = async () => (farm ? (await db.paddocks.where('farm_id').equals(farm.id).toArray()).sort((a, b) => String(a.name).localeCompare(String(b.name))) : []);

/** Operaciones en cola de un animal, para mostrarlas como «pendientes» en su ficha. */
const pendingFor = (animalId) => syncState.operations.filter((operation) => operation.url.includes(`/animals/${animalId}`)
	|| operation.depends_on === animalId
	|| operation.creates === animalId
	|| (operation.fields || []).some(([key, value]) => key === 'animal_id' && String(value) === String(animalId)));

const save = async ({ url, method = 'POST', fields, label, summary, creates = null, original = null, animalId = null }) => {
	try {
		await queueOperation({
			url,
			method,
			fields,
			farmId: farm.id,
			label,
			summary,
			creates,
			original,
			dependsOn: animalId && isTempId(animalId) ? animalId : null,
		});
	} catch {
		await Swal.fire({ icon: 'error', title: 'No se pudo guardar', text: 'Revisa el espacio del navegador e inténtalo de nuevo.', confirmButtonColor: '#183d32' });

		return false;
	}

	toast('success', syncState.connection === 'online' ? 'Guardado. Sincronizando…' : 'Guardado en este dispositivo.');
	if (syncState.connection === 'online') import('../offline-sync').then(({ syncNow }) => syncNow({ silent: true }));

	return true;
};

const fieldsOf = (form) => serializeFields([...new FormData(form)]);

const addLocalEvent = (animalId, event) => db.events.put({ id: `local-${uuid()}`, animal_id: animalId, farm_id: farm.id, _pending: true, ...event });

/* ------------------------------------------------------------- Vistas */

const ICONS = {
	cow: '<path d="M7 8 4 5 2 7l2 5v4a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3v-4l2-5-2-2-3 3z"/><path d="M9 12h.01M15 12h.01M9 16h6"/>',
	plus: '<path d="M12 5v14M5 12h14"/>',
	map: '<path d="m3 6 6-3 6 3 6-3v15l-6 3-6-3-6 3z"/><path d="M9 3v15M15 6v15"/>',
	money: '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/>',
	milk: '<path d="M8 2h8M9 2v3l-3 4v11a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2V9l-3-4V2"/><path d="M6 13h12"/>',
	scale: '<path d="M12 3v18M5 21h14M6 7l-3 7a3 3 0 0 0 6 0zM18 7l-3 7a3 3 0 0 0 6 0zM6 7h12"/>',
	syringe: '<path d="m18 2 4 4M17 7l3-3M19 9 8.7 19.3a1 1 0 0 1-1.4 0l-2.6-2.6a1 1 0 0 1 0-1.4L15 5M9 11l4 4M5 19l-3 3"/>',
	move: '<path d="M16 3h5v5M21 3l-7 7M8 21H3v-5M3 21l7-7"/>',
	heart: '<path d="M19 14c1.5-1.5 3-3.2 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.8 0-3 .5-4.5 2-1.5-1.5-2.7-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4 3 5.5l7 7z"/>',
	camera: '<path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3z"/><circle cx="12" cy="13" r="3"/>',
	edit: '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
	refresh: '<path d="M21 12a9 9 0 0 1-15 6.7L3 16M3 12a9 9 0 0 1 15-6.7L21 8"/><path d="M21 3v5h-5M3 21v-5h5"/>',
	alert: '<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/>',
	calendar: '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
	search: '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
	back: '<path d="m15 18-6-6 6-6"/>',
};
const icon = (name, className = 'fm-icon') => `<svg class="${className}" viewBox="0 0 24 24" aria-hidden="true" focusable="false">${ICONS[name] || ''}</svg>`;

const SEX_ICONS = {
	female: '<circle cx="12" cy="9" r="5.2" fill="none" stroke="currentColor" stroke-width="2.4"/><path d="M12 14.2V22M8.3 18.4h7.4" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/>',
	male: '<circle cx="10" cy="14" r="5.2" fill="none" stroke="currentColor" stroke-width="2.4"/><path d="M13.8 10.2 20 4M14.6 4H20v5.4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>',
	unknown: '<path d="M9.2 9a2.9 2.9 0 1 1 4.1 2.6c-.8.4-1.3 1.1-1.3 2V15M12 18.5h.01" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/>',
};
const sexIcon = (sex) => `<svg class="sex-icon" viewBox="0 0 24 24" aria-hidden="true">${SEX_ICONS[sex] || SEX_ICONS.unknown}</svg>`;
const STATUS_LABELS = { active: 'En la finca', sold: 'Vendido', dead: 'Muerto' };
const EVENT_TONES = { weighing: 'blue', vaccination: 'green', deworming: 'amber', treatment: 'red', health_check: 'teal' };

const daysSince = (date) => (date ? Math.floor((Date.now() - new Date(`${String(date).slice(0, 10)}T12:00:00`).getTime()) / 86400000) : null);
const arrobas = (kg) => number(Number(kg) / 12.5, 1);

const shell = (title, body, back = '#/', eyebrow = 'Modo campo') => `
	<header class="fm-head">
		${back ? `<a class="fm-back" href="${back}" aria-label="Volver">${icon('back')}</a>` : ''}
		<div><span class="fm-eyebrow">${escapeHtml(eyebrow)}</span><h2>${escapeHtml(title)}</h2></div>
	</header>
	${body}`;

const connectionChip = () => {
	const offline = syncState.connection === 'offline';

	return `<span class="fm-chip ${offline ? 'is-offline' : 'is-online'}"><i></i>${offline ? 'Sin conexión · guardando en el teléfono' : 'En línea · sincronizado'}</span>`;
};

const actionTile = (href, iconName, title, detail, tone) => `
	<a class="fm-action tone-${tone}" href="${href}">
		<span class="fm-action-icon">${icon(iconName)}</span>
		<span class="fm-action-text"><strong>${title}</strong><small>${detail}</small></span>
		<span class="fm-action-arrow" aria-hidden="true">→</span>
	</a>`;

const viewHome = async () => {
	const farms = await loadFarm();

	if (!farm) {
		return `
			<section class="fm-hero is-empty">
				<span class="fm-hero-badge">${icon('map')}</span>
				<h2>Lleva tu finca al potrero</h2>
				<p>Descarga una finca con internet y luego consulta animales, registra pesajes, vacunas, movimientos y fotos, y usa el mapa con GPS aunque no haya señal.</p>
				<div class="fm-hero-buttons">
					${syncState.farms.map((candidate) => `<button type="button" class="button" data-download-farm="${candidate.id}">Descargar ${escapeHtml(candidate.name)}</button>`).join('') || '<p>Conéctate a internet para ver tus fincas.</p>'}
				</div>
			</section>`;
	}

	const animals = await farmAnimals();
	const active = animals.filter((animal) => animal.status === 'active');
	const paddockList = await paddocks();
	const pending = syncState.operations.filter((operation) => operation.farm_id === farm.id).length;
	const liveWeight = active.reduce((total, animal) => total + Number(animal.current_weight_kg || 0), 0);
	const females = active.filter((animal) => animal.sex === 'female').length;
	const pregnant = active.filter((animal) => animal.reproductive_status === 'pregnant');
	const unweighed = active.filter((animal) => daysSince(animal.last_weighed_at) === null || daysSince(animal.last_weighed_at) > 90);
	const calvings = pregnant
		.filter((animal) => animal.expected_calving_date && -daysSince(animal.expected_calving_date) <= 30)
		.sort((a, b) => String(a.expected_calving_date).localeCompare(String(b.expected_calving_date)));
	const occupancy = paddockList.map((paddock) => ({ paddock, count: active.filter((animal) => animal.paddock_id === paddock.id).length }));
	const maxCount = Math.max(1, ...occupancy.map((item) => item.count));

	return `
		<section class="fm-hero">
			<div class="fm-hero-main">
				${connectionChip()}
				<h2>${escapeHtml(farm.name)}</h2>
				<p>${escapeHtml([farm.municipality, farm.province].filter(Boolean).join(', ') || 'Finca descargada')} · datos del ${escapeHtml(new Date(farm.server_time).toLocaleString('es-CO', { dateStyle: 'medium', timeStyle: 'short' }))}</p>
				${farms.length > 1 ? `<select class="fm-farm-select" data-farm-select data-no-select2 aria-label="Cambiar de finca">${farms.map((candidate) => `<option value="${candidate.id}" ${candidate.id === farm.id ? 'selected' : ''}>${escapeHtml(candidate.name)}</option>`).join('')}</select>` : ''}
			</div>
			<dl class="fm-hero-figures">
				<div><dt>Animales</dt><dd>${number(active.length)}</dd></div>
				<div><dt>Peso en pie</dt><dd>${number(liveWeight)} <small>kg</small></dd><span>${arrobas(liveWeight)} @</span></div>
				<div class="${pending ? 'is-pending' : ''}"><dt>Por sincronizar</dt><dd>${pending}</dd></div>
			</dl>
			${syncState.connection === 'online' ? `<button type="button" class="fm-hero-refresh" data-refresh-farm>${icon('refresh')} Actualizar datos</button>` : ''}
		</section>

		<section class="stats-grid fm-stats" aria-label="Resumen del hato">
			<div class="stat" data-icon="🐮"><span class="stat-label">Hembras</span><strong class="stat-value">${number(females)}</strong></div>
			<div class="stat" data-icon="🐂"><span class="stat-label">Machos</span><strong class="stat-value">${number(active.length - females)}</strong></div>
			<div class="stat" data-icon="🤰"><span class="stat-label">Preñadas</span><strong class="stat-value">${number(pregnant.length)}</strong></div>
			<div class="stat" data-icon="🌿"><span class="stat-label">Potreros</span><strong class="stat-value">${number(paddockList.length)}</strong></div>
		</section>

		<h3 class="fm-section-title">Registrar en campo</h3>
		<nav class="fm-actions">
			${actionTile('#/animals', 'cow', 'Animales', 'Consultar fichas, pesar y vacunar', 'green')}
			${can('animals.create') ? actionTile('#/animal/new', 'plus', 'Registrar animal', 'Nacimiento o ingreso con foto', 'teal') : ''}
			${actionTile('#/map', 'map', 'Mapa y GPS', 'Ubicarte, medir y marcar puntos', 'blue')}
			${can('milk-production.create') ? actionTile('/milk-production/create', 'milk', 'Producción de leche', 'Ordeño de la mañana y la tarde', 'sky') : ''}
			${can('finance.transactions.create') ? actionTile('/finance/transactions/create', 'money', 'Gasto o ingreso', 'Compras de insumos, ventas', 'amber') : ''}
		</nav>

		<div class="fm-columns">
			<section class="fm-panel">
				<h3>${icon('alert')} Atención</h3>
				<ul class="fm-alerts">
					<li><a href="#/animals?filter=unweighed"><b class="tone-amber">${unweighed.length}</b><span>animal${unweighed.length === 1 ? '' : 'es'} sin pesar hace más de 90 días</span></a></li>
					<li><a href="#/animals?filter=pregnant"><b class="tone-teal">${pregnant.length}</b><span>vaca${pregnant.length === 1 ? '' : 's'} preñada${pregnant.length === 1 ? '' : 's'}</span></a></li>
					${calvings.slice(0, 4).map((animal) => `<li><a href="#/animal/${animal.id}"><b class="tone-red">${icon('calendar')}</b><span><strong>${escapeHtml(animalName(animal))}</strong> · parto ${escapeHtml(dateLabel(animal.expected_calving_date))}</span></a></li>`).join('')}
					${pending ? `<li><span class="fm-alert-static"><b class="tone-blue">${pending}</b><span>registro${pending === 1 ? '' : 's'} esperando conexión</span></span></li>` : ''}
				</ul>
			</section>
			<section class="fm-panel">
				<h3>${icon('map')} Ocupación de potreros</h3>
				${occupancy.length ? `<ul class="fm-bars">${occupancy.map(({ paddock, count }) => `<li><span>${escapeHtml(paddock.name)}</span><i style="--fill:${Math.round(count / maxCount * 100)}%;--tone:${escapeHtml(paddock.color || '#4d9a4f')}"></i><b>${count}</b></li>`).join('')}</ul>` : '<p class="fm-muted">La finca no tiene potreros registrados.</p>'}
			</section>
		</div>`;
};

const FILTERS = {
	active: ['En la finca', (animal) => animal.status === 'active'],
	female: ['Hembras', (animal) => animal.status === 'active' && animal.sex === 'female'],
	male: ['Machos', (animal) => animal.status === 'active' && animal.sex === 'male'],
	pregnant: ['Preñadas', (animal) => animal.status === 'active' && animal.reproductive_status === 'pregnant'],
	unweighed: ['Sin pesar +90 días', (animal) => animal.status === 'active' && (daysSince(animal.last_weighed_at) === null || daysSince(animal.last_weighed_at) > 90)],
	all: ['Todos', () => true],
};

const animalCard = (animal, paddockNames, index) => `
	<a class="animal-card" href="#/animal/${encodeURIComponent(animal.id)}" style="--card-index: ${Math.min(index, 12)}">
		<div class="animal-card-media">
			${animal.photo_url
		? `<img class="animal-card-photo-backdrop" src="${escapeHtml(animal.photo_url)}" alt="" aria-hidden="true" loading="lazy"><img class="animal-card-photo" src="${escapeHtml(animal.photo_url)}" alt="Foto de ${escapeHtml(animal.ear_tag)}" loading="lazy" decoding="async">`
		: `<span class="animal-card-placeholder" aria-hidden="true"><svg viewBox="0 0 24 24">${ICONS.cow}</svg><small>Sin foto</small></span>`}
			<span class="tag animal-card-status ${animal.status === 'active' ? 'tag-active' : 'tag-muted'}">${escapeHtml(animal._pending ? 'Pendiente' : (STATUS_LABELS[animal.status] || animal.status))}</span>
			<span class="animal-card-sex animal-card-sex-${escapeHtml(animal.sex)}" title="${escapeHtml(SEX[animal.sex] || '')}">${sexIcon(animal.sex)}</span>
			<div class="animal-card-identity"><strong>${escapeHtml(animal.ear_tag)}</strong><span>${escapeHtml(animal.name || 'Sin nombre')}</span></div>
		</div>
		<dl class="animal-card-specs">
			<div><dt>Raza</dt><dd>${escapeHtml(animal.breed_name || 'Sin especificar')}<small>${escapeHtml(PURPOSES[animal.purpose] || 'Propósito sin definir')}</small></dd></div>
			<div><dt>Potrero</dt><dd>${escapeHtml(paddockNames.get(animal.paddock_id) || animal.location || 'Sin potrero')}<small>${animal.reproductive_status && animal.sex === 'female' ? escapeHtml(REPRO_STATUS[animal.reproductive_status] || '') : '&nbsp;'}</small></dd></div>
			<div><dt>Edad</dt><dd>${escapeHtml(ageLabel(animal.birth_date) || '—')}<small>${animal.birth_date ? `Nació el ${escapeHtml(dateLabel(animal.birth_date))}` : 'Sin fecha'}</small></dd></div>
			<div><dt>Peso actual</dt><dd class="animal-card-weight">${animal.current_weight_kg ? `${number(animal.current_weight_kg, 1)} <small>kg · ${arrobas(animal.current_weight_kg)} @</small>` : '—'}</dd></div>
		</dl>
		<span class="animal-card-cta">Ver ficha <span aria-hidden="true">→</span></span>
	</a>`;

const viewAnimals = async (query) => {
	const term = (query.get('q') || '').toLowerCase();
	const filter = FILTERS[query.get('filter')] ? query.get('filter') : 'active';
	const all = await farmAnimals();
	const paddockNames = new Map((await paddocks()).map((paddock) => [paddock.id, paddock.name]));
	const animals = all
		.filter((animal) => FILTERS[filter][1](animal) && (!term || animalName(animal).toLowerCase().includes(term)))
		.sort((a, b) => String(a.ear_tag).localeCompare(String(b.ear_tag), 'es', { numeric: true }));

	return shell('Animales', `
		<div class="fm-toolbar">
			<form class="fm-search" data-search>
				${icon('search')}
				<input type="search" name="q" value="${escapeHtml(term)}" placeholder="Buscar por chapeta o nombre" autocomplete="off" aria-label="Buscar animal">
				<input type="hidden" name="filter" value="${filter}">
			</form>
			<nav class="fm-filters" aria-label="Filtrar animales">
				${Object.entries(FILTERS).map(([key, [label, test]]) => `<a class="fm-filter ${key === filter ? 'is-active' : ''}" href="#/animals?filter=${key}${term ? `&q=${encodeURIComponent(term)}` : ''}">${label}<b>${all.filter(test).length}</b></a>`).join('')}
			</nav>
		</div>
		<p class="fm-muted">${animals.length} animal${animals.length === 1 ? '' : 'es'}${term ? ` para «${escapeHtml(term)}»` : ''}</p>
		${animals.length
		? `<div class="animal-grid fm-animal-grid">${animals.slice(0, 200).map((animal, index) => animalCard(animal, paddockNames, index)).join('')}</div>`
		: `<div class="fm-panel fm-empty">${icon('cow')}<p>No hay animales con ese filtro.</p></div>`}`, '#/', farm?.name || 'Modo campo');
};

const dailyGain = (weights) => {
	if (weights.length < 2) return null;
	const [last, previous] = weights;
	const days = (new Date(last.event_date) - new Date(previous.event_date)) / 86400000;

	return days > 0 ? (Number(last.weight_kg) - Number(previous.weight_kg)) / days : null;
};

/** Curva de peso de los últimos pesajes (SVG liviano, sin librerías). */
const weightChart = (weights) => {
	const points = weights.slice(0, 10).reverse();
	if (points.length < 2) return '';

	const values = points.map((point) => Number(point.weight_kg));
	const min = Math.min(...values);
	const max = Math.max(...values);
	const span = Math.max(1, max - min);
	const coordinates = values.map((value, index) => [8 + index * (304 / (values.length - 1)), 92 - ((value - min) / span) * 76]);
	const line = coordinates.map(([x, y]) => `${x.toFixed(1)},${y.toFixed(1)}`).join(' ');

	return `<svg class="fm-chart" viewBox="0 0 320 110" role="img" aria-label="Evolución del peso">
		<defs><linearGradient id="fm-chart-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#3f9b5c" stop-opacity=".28"/><stop offset="1" stop-color="#3f9b5c" stop-opacity="0"/></linearGradient></defs>
		<polygon points="8,100 ${line} 312,100" fill="url(#fm-chart-fill)"/>
		<polyline points="${line}" fill="none" stroke="#2f8a50" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>
		${coordinates.map(([x, y], index) => `<circle cx="${x.toFixed(1)}" cy="${y.toFixed(1)}" r="3.5" fill="#fff" stroke="#2f8a50" stroke-width="2"><title>${dateLabel(points[index].event_date)}: ${number(values[index], 1)} kg</title></circle>`).join('')}
		<text x="8" y="10" class="fm-chart-label">${number(max, 0)} kg</text><text x="8" y="108" class="fm-chart-label">${number(min, 0)} kg</text>
	</svg>`;
};

const timeline = (items, empty) => (items.length
	? `<ol class="fm-timeline">${items.map((item) => `<li class="tone-${item.tone || 'gray'}"><time>${dateLabel(item.date)}</time><div><strong>${escapeHtml(item.title)}</strong>${item.detail ? `<small>${escapeHtml(item.detail)}</small>` : ''}</div>${item.pending ? '<b class="field-badge">Pendiente</b>' : ''}</li>`).join('')}</ol>`
	: `<p class="fm-muted">${empty}</p>`);

const viewAnimal = async (id) => {
	const animal = await db.animals.get(isTempId(id) ? id : Number(id));
	if (!animal) return shell('Animal no encontrado', '<div class="fm-panel fm-empty"><p>No está en la copia de esta finca. Actualiza los datos con internet.</p></div>', '#/animals');

	const events = (await db.events.where('animal_id').equals(animal.id).toArray()).sort((a, b) => String(b.event_date).localeCompare(String(a.event_date)));
	const weights = events.filter((event) => event.weight_kg);
	const reproductive = (await db.reproductive.where('animal_id').equals(animal.id).toArray()).sort((a, b) => String(b.event_date).localeCompare(String(a.event_date)));
	const movements = (await db.movements.where('animal_id').equals(animal.id).toArray()).sort((a, b) => String(b.movement_date).localeCompare(String(a.movement_date)));
	const paddock = animal.paddock_id ? await db.paddocks.get(animal.paddock_id) : null;
	const gain = dailyGain(weights);
	const pending = pendingFor(animal.id);
	const isActive = animal.status === 'active';
	const female = animal.sex === 'female' && animal.species === 'bovine';
	const base = `#/animal/${encodeURIComponent(animal.id)}`;
	const actions = isActive ? [
		can('weights.create') && ['weight', 'scale', 'Pesaje', 'blue'],
		can('animals.update') && ['health', 'syringe', 'Sanidad', 'green'],
		can('animal-movements.create') && !isTempId(animal.id) && ['move', 'move', 'Cambiar potrero', 'amber'],
		female && can('reproduction.create') && ['repro', 'heart', 'Reproducción', 'pink'],
		can('animals.update') && !isTempId(animal.id) && ['photo', 'camera', 'Foto', 'teal'],
		can('animals.update') && !isTempId(animal.id) && ['edit', 'edit', 'Editar ficha', 'gray'],
	].filter(Boolean) : [];

	return shell(animal.ear_tag, `
		<section class="fm-animal-hero">
			${animal.photo_url ? `<img class="fm-animal-backdrop" src="${escapeHtml(animal.photo_url)}" alt="" aria-hidden="true">` : ''}
			<div class="fm-animal-photo">${animal.photo_url ? `<img src="${escapeHtml(animal.photo_url)}" alt="Foto de ${escapeHtml(animal.ear_tag)}">` : `<svg viewBox="0 0 24 24" aria-hidden="true">${ICONS.cow}</svg>`}</div>
			<div class="fm-animal-identity">
				<h3>${escapeHtml(animal.name || 'Sin nombre')}</h3>
				<p>${escapeHtml(animal.ear_tag)} · ${escapeHtml(animal.breed_name || 'Raza sin especificar')}</p>
				<div class="fm-tags">
					<span class="tag ${isActive ? 'tag-active' : 'tag-muted'}">${escapeHtml(STATUS_LABELS[animal.status] || animal.status)}</span>
					<span class="tag">${sexIcon(animal.sex)} ${escapeHtml(SEX[animal.sex] || '')}</span>
					${female && animal.reproductive_status ? `<span class="tag">${escapeHtml(REPRO_STATUS[animal.reproductive_status] || '')}</span>` : ''}
					${animal._pending || pending.length ? `<span class="tag fm-tag-pending">${pending.length || 1} por sincronizar</span>` : ''}
				</div>
			</div>
		</section>

		<dl class="fm-kpis">
			<div class="tone-blue"><dt>Peso actual</dt><dd>${animal.current_weight_kg ? `${number(animal.current_weight_kg, 1)} <small>kg</small>` : '—'}</dd><span>${animal.current_weight_kg ? `${arrobas(animal.current_weight_kg)} @ · ${escapeHtml(animal.last_weighed_at ? `pesado ${dateLabel(animal.last_weighed_at)}` : '')}` : 'Sin pesajes'}</span></div>
			<div class="tone-${gain === null ? 'gray' : (gain >= 0 ? 'green' : 'red')}"><dt>Ganancia diaria</dt><dd>${gain === null ? '—' : `${gain >= 0 ? '+' : ''}${number(gain * 1000)} <small>g/día</small>`}</dd><span>entre los dos últimos pesajes</span></div>
			<div class="tone-amber"><dt>Edad</dt><dd>${escapeHtml(ageLabel(animal.birth_date) || '—')}</dd><span>${animal.birth_date ? `nació ${dateLabel(animal.birth_date)}` : 'sin fecha de nacimiento'}</span></div>
			<div class="tone-teal"><dt>Potrero</dt><dd>${escapeHtml(paddock?.name || animal.location || '—')}</dd><span>${escapeHtml(PURPOSES[animal.purpose] || 'propósito sin definir')}</span></div>
		</dl>

		${actions.length ? `<nav class="fm-quick">${actions.map(([path, iconName, label, tone]) => `<a class="fm-quick-action tone-${tone}" href="${base}/${path}"><span>${icon(iconName)}</span>${label}</a>`).join('')}</nav>` : ''}

		${animal.health_notes ? `<div class="fm-note">${icon('syringe')}<p><strong>Notas de salud:</strong> ${escapeHtml(animal.health_notes)}</p></div>` : ''}

		<div class="fm-columns">
			<section class="fm-panel">
				<h3>${icon('scale')} Pesajes</h3>
				${weightChart(weights)}
				${timeline(weights.slice(0, 6).map((event) => ({ date: event.event_date, title: `${number(event.weight_kg, 1)} kg`, detail: `${arrobas(event.weight_kg)} @`, tone: 'blue', pending: event._pending })), 'Sin pesajes registrados.')}
			</section>
			<section class="fm-panel">
				<h3>${icon('syringe')} Bitácora</h3>
				${timeline(events.filter((event) => event.event_type !== 'weighing').slice(0, 10).map((event) => ({ date: event.event_date, title: event.title, detail: farm.catalogs?.event_types?.[event.event_type], tone: EVENT_TONES[event.event_type], pending: event._pending })), 'Sin eventos en la bitácora.')}
			</section>
			${reproductive.length ? `<section class="fm-panel"><h3>${icon('heart')} Reproducción</h3>${timeline(reproductive.slice(0, 8).map((event) => ({ date: event.event_date, title: farm.catalogs?.reproductive_types?.[event.event_type] || event.event_type, detail: event.sire_name || event.notes, tone: 'pink', pending: event._pending })), '')}</section>` : ''}
			${movements.length ? `<section class="fm-panel"><h3>${icon('move')} Movimientos</h3>${timeline(movements.slice(0, 8).map((movement) => ({ date: movement.movement_date, title: [movement.from_location, movement.to_location].filter(Boolean).join(' → ') || 'Traslado', tone: 'amber', pending: movement._pending })), '')}</section>` : ''}
		</div>`, '#/animals', animal.name ? `${animal.name}` : 'Ficha del animal');
};

const FORM_META = {
	weight: ['scale', 'blue', 'Registrar pesaje'],
	health: ['syringe', 'green', 'Vacuna, tratamiento o desparasitación'],
	move: ['move', 'amber', 'Cambiar de potrero'],
	repro: ['heart', 'pink', 'Evento reproductivo'],
	photo: ['camera', 'teal', 'Foto de desarrollo'],
	edit: ['edit', 'gray', 'Editar ficha'],
	create: ['plus', 'teal', 'Registrar animal'],
};

const formView = (title, back, body, submit = 'Guardar') => {
	const action = (window.location.hash.match(/\/(weight|health|move|repro|photo|edit)$/) || [])[1] || (window.location.hash.endsWith('/new') ? 'create' : 'edit');
	const [iconName, tone, heading] = FORM_META[action];

	return shell(heading, `
		<form class="field-form fm-form" data-field-form novalidate>
			<div class="fm-form-head tone-${tone}"><span>${icon(iconName)}</span><div><strong>${escapeHtml(title)}</strong><small>${syncState.connection === 'offline' ? 'Se guarda en el teléfono y se envía al volver la señal.' : 'Se guarda y se sincroniza de inmediato.'}</small></div></div>
			<div class="fm-form-grid">${body}</div>
			<button class="button button-primary fm-submit" type="submit">${submit}</button>
		</form>`, back);
};

const input = (name, label, attributes = '', value = '') => `<label>${label}<input class="control" name="${name}" value="${escapeHtml(value ?? '')}" ${attributes}></label>`;

const viewWeight = async (animal) => formView(`Pesaje · ${animal.ear_tag}`, `#/animal/${animal.id}`, `
	${input('weight_kg', 'Peso (kg)', 'type="number" step="0.1" min="1" max="99999" required inputmode="decimal"')}
	${input('event_date', 'Fecha', `type="date" required max="${today()}"`, today())}
	<label>Observación<textarea class="control" name="description" rows="2"></textarea></label>`);

const viewHealth = async (animal) => formView(`Sanidad · ${animal.ear_tag}`, `#/animal/${animal.id}`, `
	<label>Tipo<select class="control" name="event_type" required data-no-select2>${options(HEALTH_TYPES, 'vaccination')}</select></label>
	${input('title', 'Producto o detalle', 'required maxlength="150" placeholder="Ej. Aftosa, Ivermectina 1 %"')}
	${input('event_date', 'Fecha', `type="date" required max="${today()}"`, today())}
	${input('due_date', 'Próxima dosis (opcional)', 'type="date"')}
	${input('cost', 'Costo (opcional)', 'type="number" min="0" step="1" inputmode="numeric"')}
	<label>Observación<textarea class="control" name="description" rows="2"></textarea></label>`);

const viewMove = async (animal) => {
	const list = (await paddocks()).filter((paddock) => paddock.status === 'active' && paddock.id !== animal.paddock_id);

	return formView(`Cambiar potrero · ${animal.ear_tag}`, `#/animal/${animal.id}`, `
		<label>Potrero de destino<select class="control" name="to_paddock_id" required data-no-select2><option value="">Selecciona</option>${list.map((paddock) => `<option value="${paddock.id}">${escapeHtml(paddock.name)}</option>`).join('')}</select></label>
		${input('movement_date', 'Fecha', `type="date" required max="${today()}"`, today())}
		<label>Observación<textarea class="control" name="notes" rows="2"></textarea></label>`);
};

const viewRepro = async (animal) => formView(`Reproducción · ${animal.ear_tag}`, `#/animal/${animal.id}`, `
	<label>Evento<select class="control" name="event_type" required data-no-select2>${options(Object.fromEntries(Object.entries(farm.catalogs?.reproductive_types || {}).filter(([key]) => key !== 'calving')), 'heat')}</select></label>
	${input('event_date', 'Fecha', `type="date" required max="${today()}"`, today())}
	${input('sire_name', 'Toro o pajilla (opcional)', 'maxlength="100"')}
	<label>Observación<textarea class="control" name="notes" rows="2"></textarea></label>
	<p class="field-muted">Los partos se registran con internet desde Reproducción, porque crean las crías.</p>`);

const viewPhoto = async (animal) => formView(`Foto · ${animal.ear_tag}`, `#/animal/${animal.id}`, `
	<label>Foto de desarrollo<input class="control" type="file" name="gallery_photos[]" accept="image/*" capture="environment" required></label>
	${input('gallery_taken_on', 'Fecha de la foto', `type="date" max="${today()}"`, today())}
	<p class="field-muted">La foto se comprime y queda en el teléfono hasta que el servidor confirme que la recibió.</p>`, 'Guardar foto');

const animalFormFields = async (animal = {}) => {
	const breeds = (farm.catalogs?.breeds || []).filter((breed) => breed.species === (animal.species || 'bovine'));

	return `
		${input('ear_tag', 'Chapeta / identificación', 'required maxlength="40"', animal.ear_tag)}
		${input('name', 'Nombre', 'maxlength="100"', animal.name)}
		<label>Sexo<select class="control" name="sex" required data-no-select2>${options(SEX, animal.sex || 'female')}</select></label>
		<label>Raza<select class="control" name="breed_id" data-no-select2><option value="">Sin raza</option>${breeds.map((breed) => `<option value="${breed.id}" ${String(animal.breed_id) === String(breed.id) ? 'selected' : ''}>${escapeHtml(breed.name)}</option>`).join('')}</select></label>
		${input('birth_date', 'Fecha de nacimiento', `type="date" max="${today()}"`, animal.birth_date)}
		${input('color', 'Color', 'maxlength="80"', animal.color)}
		<label>Propósito<select class="control" name="purpose" data-no-select2>${options(PURPOSES, animal.purpose, 'Sin definir')}</select></label>
		${animal.id ? '' : `<label>Potrero<select class="control" name="paddock_id" data-no-select2><option value="">Sin potrero</option>${(await paddocks()).map((paddock) => `<option value="${paddock.id}">${escapeHtml(paddock.name)}</option>`).join('')}</select></label>`}
		${animal.sex === 'female' ? `<label>Estado reproductivo<select class="control" name="reproductive_status" data-no-select2>${options(REPRO_STATUS, animal.reproductive_status, 'Sin definir')}</select></label>` : ''}
		<label>Señas particulares<textarea class="control" name="markings" rows="2">${escapeHtml(animal.markings || '')}</textarea></label>
		<label>Notas de salud<textarea class="control" name="health_notes" rows="2">${escapeHtml(animal.health_notes || '')}</textarea></label>
		<label>Notas<textarea class="control" name="notes" rows="2">${escapeHtml(animal.notes || '')}</textarea></label>`;
};

const viewNewAnimal = async () => formView('Registrar animal', '#/', `
	${await animalFormFields()}
	<label>Origen<select class="control" name="acquisition_type" data-no-select2>${options({ born: 'Nacido en la finca', purchased: 'Comprado', donated: 'Donado', transferred: 'Trasladado', unknown: 'Desconocido' }, 'born')}</select></label>
	<label>Foto (opcional)<input class="control" type="file" name="photo" accept="image/*" capture="environment"></label>`);

const viewEdit = async (animal) => formView(`Editar · ${animal.ear_tag}`, `#/animal/${animal.id}`, await animalFormFields(animal));

/* ------------------------------------------------------------ Guardar */

const plainValues = (fields) => Object.fromEntries(fields.filter(([, value]) => typeof value === 'string'));

/** Campos completos del animal según la copia local, para que el servidor valide la edición. */
const fullAnimalFields = (animal) => EDITABLE_FIELDS.map((field) => [field, animal[field] === null || animal[field] === undefined ? '' : String(animal[field])]);

const submitHandlers = {
	weight: async (animal, fields) => {
		const values = plainValues(fields);
		if (!(Number(values.weight_kg) > 0)) return 'Escribe un peso mayor que cero.';
		if (!await save({ url: '/weights', fields: [['animal_id', String(animal.id)], ...fields], label: 'Pesaje', summary: `${animal.ear_tag} · ${values.weight_kg} kg · ${values.event_date}`, animalId: animal.id })) return null;
		await addLocalEvent(animal.id, { event_type: 'weighing', event_date: values.event_date, title: 'Pesaje registrado', weight_kg: values.weight_kg });
		await db.animals.update(animal.id, { current_weight_kg: values.weight_kg, last_weighed_at: values.event_date });

		return true;
	},
	health: async (animal, fields) => {
		const values = plainValues(fields);
		if (!values.title) return 'Escribe el producto o el detalle.';
		if (!await save({ url: `/animals/${animal.id}/events`, fields, label: 'Evento de bitácora', summary: `${animal.ear_tag} · ${values.title}`, animalId: animal.id })) return null;
		await addLocalEvent(animal.id, { event_type: values.event_type, event_date: values.event_date, title: values.title, description: values.description });

		return true;
	},
	move: async (animal, fields) => {
		const values = plainValues(fields);
		if (!values.to_paddock_id) return 'Selecciona el potrero de destino.';
		const paddock = await db.paddocks.get(Number(values.to_paddock_id));
		if (!await save({ url: '/animal-movements', fields: [['movement_type', 'paddock_transfer'], ['animal_id', String(animal.id)], ...fields], label: 'Movimiento de animal', summary: `${animal.ear_tag} → ${paddock?.name}`, animalId: animal.id })) return null;
		await db.movements.put({ id: `local-${uuid()}`, animal_id: animal.id, farm_id: farm.id, movement_type: 'paddock_transfer', movement_date: values.movement_date, to_location: paddock?.name, _pending: true });
		await db.animals.update(animal.id, { paddock_id: paddock?.id ?? null });

		return true;
	},
	repro: async (animal, fields) => {
		const values = plainValues(fields);
		if (!await save({ url: '/reproduction', fields: [['animal_id', String(animal.id)], ...fields], label: 'Evento reproductivo', summary: `${animal.ear_tag} · ${farm.catalogs?.reproductive_types?.[values.event_type] || values.event_type}`, animalId: animal.id })) return null;
		await db.reproductive.put({ id: `local-${uuid()}`, animal_id: animal.id, farm_id: farm.id, event_type: values.event_type, event_date: values.event_date, notes: values.notes, _pending: true });

		return true;
	},
	photo: async (animal, fields) => {
		if (!fields.some(([, value]) => value?.blob)) return 'Toma o elige una foto.';

		return save({ url: `/animals/${animal.id}`, fields: [['_method', 'PUT'], ...fullAnimalFields(animal), ...fields], label: 'Foto del animal', summary: `${animal.ear_tag} · foto de desarrollo`, original: { __none: '' }, animalId: animal.id });
	},
	edit: async (animal, fields) => {
		const values = plainValues(fields);
		if (!values.ear_tag) return 'La identificación es obligatoria.';
		const original = Object.fromEntries(Object.entries(values)
			.filter(([key, value]) => String(animal[key] ?? '') !== value)
			.map(([key]) => [key, animal[key] === null || animal[key] === undefined ? '' : String(animal[key])]));
		if (!Object.keys(original).length) return 'No cambiaste ningún dato.';
		const merged = { ...Object.fromEntries(fullAnimalFields(animal)), ...values };
		if (!await save({ url: `/animals/${animal.id}`, fields: [['_method', 'PUT'], ...Object.entries(merged)], label: 'Edición de animal', summary: `${animal.ear_tag} · ${Object.keys(original).length} campo(s)`, original, animalId: animal.id })) return null;
		await db.animals.update(animal.id, { ...values, _pending: true });

		return true;
	},
	create: async (_animal, fields) => {
		const values = plainValues(fields);
		if (!values.ear_tag) return 'La identificación es obligatoria.';
		const local = await db.animals.where('ear_tag').equalsIgnoreCase(values.ear_tag).first();
		if (local) return 'Ya existe un animal con esa identificación en este dispositivo.';
		const tempId = `${TEMP_PREFIX}${uuid()}`;
		const base = [['species', 'bovine'], ['identification_method', 'visual'], ['status', 'active'], ['farm_id', String(farm.id)]];
		if (!await save({ url: '/animals', fields: [...base, ...fields], label: 'Registro de animal', summary: `${values.ear_tag}${values.name ? ` · ${values.name}` : ''}`, creates: tempId })) return null;
		await db.animals.put({ ...values, id: tempId, farm_id: farm.id, species: 'bovine', status: 'active', paddock_id: Number(values.paddock_id) || null, _pending: true });
		window.location.hash = `#/animal/${tempId}`;

		return 'redirected';
	},
};

/* ------------------------------------------------------------ Ruteo */

const routes = [
	[/^#?\/?$/, () => viewHome()],
	[/^#\/animals$/, (match, query) => viewAnimals(query)],
	[/^#\/animal\/new$/, () => viewNewAnimal()],
	[/^#\/map$/, () => '<div class="field-map-host" data-field-map></div>'],
	[/^#\/animal\/([^/]+)$/, (match) => viewAnimal(decodeURIComponent(match[1]))],
	[/^#\/animal\/([^/]+)\/(weight|health|move|repro|photo|edit)$/, async (match) => {
		const id = decodeURIComponent(match[1]);
		const animal = await db.animals.get(isTempId(id) ? id : Number(id));
		if (!animal) return viewAnimal(id);

		return { weight: viewWeight, health: viewHealth, move: viewMove, repro: viewRepro, photo: viewPhoto, edit: viewEdit }[match[2]](animal);
	}],
];

const render = async () => {
	const [path, search = ''] = window.location.hash.split('?');
	const query = new URLSearchParams(search);
	await loadFarm();

	for (const [pattern, handler] of routes) {
		const match = (path || '#/').match(pattern);
		if (!match) continue;
		root.innerHTML = await handler(match, query);
		root.querySelector('[data-field-map]') && import('./field-map').then(({ mountFieldMap }) => mountFieldMap(root.querySelector('[data-field-map]'), farm, { save, can }));
		window.scrollTo(0, 0);

		return;
	}

	window.location.hash = '#/';
};

const currentAction = () => {
	const match = window.location.hash.match(/^#\/animal\/([^/]+)\/(\w+)$/);
	if (window.location.hash === '#/animal/new') return [null, 'create'];

	return match ? [decodeURIComponent(match[1]), match[2]] : [null, null];
};

const onSubmit = async (event) => {
	const form = event.target;

	if (form.matches('[data-search]')) {
		event.preventDefault();
		const query = new URLSearchParams(new FormData(form));
		window.location.hash = `#/animals?${query}`;

		return;
	}

	if (!form.matches('[data-field-form]')) return;
	event.preventDefault();

	if (!form.reportValidity()) return;

	const [id, action] = currentAction();
	const animal = id ? await db.animals.get(isTempId(id) ? id : Number(id)) : null;
	const button = form.querySelector('button[type="submit"]');
	button.disabled = true;

	try {
		const result = await submitHandlers[action](animal, await fieldsOf(form));

		if (typeof result === 'string' && result !== 'redirected') {
			Swal.fire({ icon: 'warning', title: 'Revisa el formulario', text: result, confirmButtonColor: '#183d32' });
		} else if (result === true) {
			window.location.hash = `#/animal/${encodeURIComponent(animal.id)}`;
		}
	} finally {
		button.disabled = false;
	}
};

export const initializeFieldApp = (element) => {
	root = element;

	root.addEventListener('submit', onSubmit);
	root.addEventListener('change', (event) => {
		if (event.target.matches('[data-farm-select]')) {
			setActiveFarm(event.target.value);
			render();
		} else if (event.target.closest('[data-search]')) {
			event.target.form.requestSubmit();
		}
	});
	root.addEventListener('click', async (event) => {
		const download = event.target.closest('[data-download-farm]');
		if (download) {
			download.disabled = true;
			await prepareFarmForOffline(Number(download.dataset.downloadFarm));
			render();
		}

		if (event.target.closest('[data-refresh-farm]') && farm) {
			event.target.disabled = true;
			await downloadFarm(farm.id).catch(() => toast('error', 'No se pudo actualizar.'));
			render();
		}
	});

	window.addEventListener('hashchange', render);
	let pendingRender = null;
	window.addEventListener('rg-offline-change', () => {
		if (root.querySelector('form, [data-field-map]')) return;
		window.clearTimeout(pendingRender);
		pendingRender = window.setTimeout(render, 400);
	});

	render();
};

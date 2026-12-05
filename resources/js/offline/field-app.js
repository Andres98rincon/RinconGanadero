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

const shell = (title, body, back = '#/') => `
	<div class="field-head">
		${back ? `<a class="field-back" href="${back}" aria-label="Volver">←</a>` : ''}
		<h2>${escapeHtml(title)}</h2>
	</div>
	${body}`;

const viewHome = async () => {
	const farms = await loadFarm();

	if (!farm) {
		return shell('Modo campo', `
			<div class="field-empty">
				<p><strong>Aún no hay fincas en este dispositivo.</strong></p>
				<p>Con internet, descarga la finca para consultar animales, registrar pesajes, vacunas, movimientos y fotos, y ver el mapa sin señal.</p>
				${syncState.farms.map((candidate) => `<button type="button" class="button" data-download-farm="${candidate.id}">Descargar ${escapeHtml(candidate.name)}</button>`).join(' ') || '<p class="field-muted">Conéctate a internet para ver tus fincas.</p>'}
			</div>`, null);
	}

	const animals = await farmAnimals();
	const active = animals.filter((animal) => animal.status === 'active');
	const pending = syncState.operations.filter((operation) => operation.farm_id === farm.id).length;

	return shell(farm.name, `
		${farms.length > 1 ? `<label class="field-farm-select">Finca <select class="control" data-farm-select data-no-select2>${farms.map((candidate) => `<option value="${candidate.id}" ${candidate.id === farm.id ? 'selected' : ''}>${escapeHtml(candidate.name)}</option>`).join('')}</select></label>` : ''}
		<p class="field-muted">Datos del ${escapeHtml(new Date(farm.server_time).toLocaleString('es-CO'))}${pending ? ` · ${pending} registro${pending === 1 ? '' : 's'} por sincronizar` : ''}</p>
		<div class="field-stats">
			<div><strong>${active.length}</strong><span>animales en la finca</span></div>
			<div><strong>${(await paddocks()).length}</strong><span>potreros</span></div>
			<div><strong>${number(active.reduce((total, animal) => total + Number(animal.current_weight_kg || 0), 0))}</strong><span>kg en pie</span></div>
		</div>
		<nav class="field-actions">
			<a class="field-action" href="#/animals"><span>🐄</span>Animales</a>
			${can('animals.create') ? '<a class="field-action" href="#/animal/new"><span>➕</span>Registrar animal</a>' : ''}
			<a class="field-action" href="#/map"><span>🗺️</span>Mapa y GPS</a>
			${can('finance.transactions.create') ? '<a class="field-action" href="/finance/transactions/create"><span>💵</span>Gasto o ingreso</a>' : ''}
			${can('milk-production.create') ? '<a class="field-action" href="/milk-production/create"><span>🥛</span>Producción de leche</a>' : ''}
		</nav>
		${syncState.connection === 'online' ? `<button type="button" class="button button-secondary" data-refresh-farm>Actualizar datos de la finca</button>` : ''}`, null);
};

const viewAnimals = async (query) => {
	const term = (query.get('q') || '').toLowerCase();
	const status = query.get('status') || 'active';
	const animals = (await farmAnimals())
		.filter((animal) => (status === 'all' || animal.status === status) && (!term || animalName(animal).toLowerCase().includes(term)))
		.sort((a, b) => String(a.ear_tag).localeCompare(String(b.ear_tag), 'es', { numeric: true }));

	return shell('Animales', `
		<form class="field-search" data-search>
			<input class="control" type="search" name="q" value="${escapeHtml(term)}" placeholder="Buscar por chapeta o nombre" autocomplete="off">
			<select class="control" name="status" data-no-select2>${options({ active: 'En la finca', all: 'Todos', sold: 'Vendidos', dead: 'Muertos' }, status)}</select>
		</form>
		<p class="field-muted">${animals.length} animal${animals.length === 1 ? '' : 'es'}</p>
		<ul class="field-list">
			${animals.slice(0, 300).map((animal) => `<li><a href="#/animal/${encodeURIComponent(animal.id)}">
				${animal.photo_url ? `<img src="${escapeHtml(animal.photo_url)}" alt="" loading="lazy">` : '<span class="field-avatar">🐄</span>'}
				<span><strong>${escapeHtml(animalName(animal))}</strong><small>${escapeHtml([SEX[animal.sex], animal.breed_name, ageLabel(animal.birth_date)].filter(Boolean).join(' · '))}</small></span>
				${animal.current_weight_kg ? `<em>${number(animal.current_weight_kg, 1)} kg</em>` : ''}
				${animal._pending ? '<b class="field-badge">Pendiente</b>' : ''}
			</a></li>`).join('') || '<li class="field-muted">No hay animales con ese filtro.</li>'}
		</ul>`);
};

const dailyGain = (weights) => {
	if (weights.length < 2) return null;
	const [last, previous] = weights;
	const days = (new Date(last.event_date) - new Date(previous.event_date)) / 86400000;

	return days > 0 ? (Number(last.weight_kg) - Number(previous.weight_kg)) / days : null;
};

const viewAnimal = async (id) => {
	const animal = await db.animals.get(isTempId(id) ? id : Number(id));
	if (!animal) return shell('Animal no encontrado', '<p class="field-muted">No está en la copia de esta finca. Actualiza los datos con internet.</p>', '#/animals');

	const events = (await db.events.where('animal_id').equals(animal.id).toArray()).sort((a, b) => String(b.event_date).localeCompare(String(a.event_date)));
	const weights = events.filter((event) => event.weight_kg);
	const reproductive = (await db.reproductive.where('animal_id').equals(animal.id).toArray()).sort((a, b) => String(b.event_date).localeCompare(String(a.event_date)));
	const movements = (await db.movements.where('animal_id').equals(animal.id).toArray()).sort((a, b) => String(b.movement_date).localeCompare(String(a.movement_date)));
	const paddock = animal.paddock_id ? await db.paddocks.get(animal.paddock_id) : null;
	const gain = dailyGain(weights);
	const pending = pendingFor(animal.id);
	const isActive = animal.status === 'active';
	const female = animal.sex === 'female' && animal.species === 'bovine';

	return shell(animalName(animal), `
		<div class="field-card field-animal">
			${animal.photo_url ? `<img src="${escapeHtml(animal.photo_url)}" alt="Foto de ${escapeHtml(animal.ear_tag)}">` : ''}
			<dl>
				<div><dt>Sexo</dt><dd>${escapeHtml(SEX[animal.sex] || '—')}</dd></div>
				<div><dt>Raza</dt><dd>${escapeHtml(animal.breed_name || '—')}</dd></div>
				<div><dt>Edad</dt><dd>${escapeHtml(ageLabel(animal.birth_date) || '—')}</dd></div>
				<div><dt>Peso</dt><dd>${animal.current_weight_kg ? `${number(animal.current_weight_kg, 1)} kg · ${number(animal.current_weight_kg / 12.5, 1)} @` : '—'}</dd></div>
				<div><dt>Ganancia diaria</dt><dd>${gain === null ? '—' : `${number(gain * 1000)} g/día`}</dd></div>
				<div><dt>Potrero</dt><dd>${escapeHtml(paddock?.name || animal.location || '—')}</dd></div>
				${female ? `<div><dt>Estado reproductivo</dt><dd>${escapeHtml(REPRO_STATUS[animal.reproductive_status] || '—')}</dd></div>` : ''}
				<div><dt>Propósito</dt><dd>${escapeHtml(PURPOSES[animal.purpose] || '—')}</dd></div>
			</dl>
			${animal.health_notes ? `<p><strong>Salud:</strong> ${escapeHtml(animal.health_notes)}</p>` : ''}
		</div>
		${pending.length ? `<p class="field-pending">${pending.length} registro${pending.length === 1 ? '' : 's'} de este animal esperando sincronización.</p>` : ''}
		${isActive ? `<nav class="field-actions is-compact">
			${can('weights.create') ? `<a class="field-action" href="#/animal/${animal.id}/weight"><span>⚖️</span>Pesaje</a>` : ''}
			${can('animals.update') ? `<a class="field-action" href="#/animal/${animal.id}/health"><span>💉</span>Vacuna o tratamiento</a>` : ''}
			${can('animal-movements.create') && !isTempId(animal.id) ? `<a class="field-action" href="#/animal/${animal.id}/move"><span>🔀</span>Cambiar potrero</a>` : ''}
			${female && can('reproduction.create') ? `<a class="field-action" href="#/animal/${animal.id}/repro"><span>🧬</span>Reproducción</a>` : ''}
			${can('animals.update') && !isTempId(animal.id) ? `<a class="field-action" href="#/animal/${animal.id}/photo"><span>📷</span>Foto</a><a class="field-action" href="#/animal/${animal.id}/edit"><span>✏️</span>Editar</a>` : ''}
		</nav>` : ''}
		<section class="field-card"><h3>Pesajes</h3>${weights.length ? `<ul class="field-timeline">${weights.slice(0, 8).map((event) => `<li><span>${dateLabel(event.event_date)}</span><strong>${number(event.weight_kg, 1)} kg</strong>${event._pending ? '<b class="field-badge">Pendiente</b>' : ''}</li>`).join('')}</ul>` : '<p class="field-muted">Sin pesajes registrados.</p>'}</section>
		<section class="field-card"><h3>Bitácora</h3>${events.length ? `<ul class="field-timeline">${events.filter((event) => !event.weight_kg || event.event_type !== 'weighing').slice(0, 12).map((event) => `<li><span>${dateLabel(event.event_date)}</span><strong>${escapeHtml(event.title)}</strong>${event._pending ? '<b class="field-badge">Pendiente</b>' : ''}</li>`).join('')}</ul>` : '<p class="field-muted">Sin eventos.</p>'}</section>
		${reproductive.length ? `<section class="field-card"><h3>Reproducción</h3><ul class="field-timeline">${reproductive.slice(0, 8).map((event) => `<li><span>${dateLabel(event.event_date)}</span><strong>${escapeHtml(farm.catalogs?.reproductive_types?.[event.event_type] || event.event_type)}</strong>${event._pending ? '<b class="field-badge">Pendiente</b>' : ''}</li>`).join('')}</ul></section>` : ''}
		${movements.length ? `<section class="field-card"><h3>Movimientos</h3><ul class="field-timeline">${movements.slice(0, 8).map((movement) => `<li><span>${dateLabel(movement.movement_date)}</span><strong>${escapeHtml([movement.from_location, movement.to_location].filter(Boolean).join(' → ') || movement.movement_type)}</strong></li>`).join('')}</ul></section>` : ''}`, '#/animals');
};

const formView = (title, back, body, submit = 'Guardar') => shell(title, `<form class="field-form" data-field-form novalidate>${body}<button class="button" type="submit">${submit}</button></form>`, back);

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

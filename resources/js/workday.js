// Modo jornada: marcar animal por animal (cámara, chapeta escrita o toque) y guardar todo al final.
// El avance vive en este dispositivo (localStorage), así que sobrevive a un corte de señal o a recargar.
// La lectura de chapetas se hace en el propio celular con Tesseract: la foto nunca sale del equipo.

import { submittedValue } from './input-masks';

const app = document.querySelector('[data-workday-app]');

if (app && app.querySelector('[data-workday-setup]')) {
	const animals = JSON.parse(app.querySelector('[data-workday-animals]').textContent);
	const tasks = JSON.parse(app.querySelector('[data-workday-tasks]').textContent);
	const storageKey = `workday:${app.dataset.user}`;
	const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
	const setupForm = app.querySelector('[data-workday-setup]');
	const work = app.querySelector('[data-workday-work]');
	const list = app.querySelector('[data-animal-list]');
	const feedback = app.querySelector('[data-feedback]');
	const manualForm = app.querySelector('[data-manual-form]');
	const manualInput = app.querySelector('[data-manual-input]');
	const searchInput = app.querySelector('[data-list-search]');
	const saveButton = app.querySelector('[data-save]');
	const saveError = app.querySelector('[data-save-error]');
	const byId = new Map(animals.map((animal) => [animal.id, animal]));

	let state = JSON.parse(localStorage.getItem(storageKey) || 'null');
	let filter = 'pending';

	const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[character]));
	const persist = () => localStorage.setItem(storageKey, JSON.stringify(state));
	const label = (animal) => [animal.tag, animal.name].filter(Boolean).join(' · ');
	const tagKey = (value) => String(value ?? '').toUpperCase().replace(/[^A-Z0-9]/g, '');
	const digitsKey = (value) => String(value ?? '').replace(/\D/g, '').replace(/^0+/, '');
	const plainText = (value) => String(value ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
	const formatKg = (value) => String(value).replace('.', ',');
	const isWeighing = () => state?.setup.event_type === 'weighing';
	const uuid = () => (crypto.randomUUID ? crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (character) => {
		const random = (Math.random() * 16) | 0;
		return (character === 'x' ? random : (random & 0x3) | 0x8).toString(16);
	}));
	const notify = (message, tone = '') => {
		feedback.textContent = message;
		feedback.dataset.tone = tone;
	};
	const buzz = (pattern = 60) => navigator.vibrate?.(pattern);

	// ---------- Preparar ----------
	const syncSetupFields = () => {
		const type = setupForm.elements.event_type.value;
		setupForm.querySelectorAll('[data-hide-for]').forEach((field) => {
			field.hidden = field.dataset.hideFor.split(' ').includes(type);
		});
		const farm = setupForm.elements.farm.value;
		Array.from(setupForm.elements.paddock.options).forEach((option) => {
			option.hidden = Boolean(option.dataset.farm) && Boolean(farm) && option.dataset.farm !== farm;
		});
		if (setupForm.elements.paddock.selectedOptions[0]?.hidden) setupForm.elements.paddock.value = '';
		const placeholders = { vaccination: 'Ej.: Vacuna contra aftosa', deworming: 'Ej.: Ivermectina 1 %', treatment: 'Ej.: Oxitetraciclina', health_check: 'Ej.: Revisión de cascos' };
		setupForm.elements.title.placeholder = placeholders[type] ?? '';
		setupForm.querySelector('[data-setup-count]').textContent = `${groupAnimals(readSetup()).length} animales en el grupo`;
	};

	const readSetup = () => ({
		event_type: setupForm.elements.event_type.value,
		title: setupForm.elements.title.value.trim(),
		event_date: setupForm.elements.event_date.value,
		cost: submittedValue(setupForm.elements.cost),
		due_date: setupForm.elements.due_date.value,
		farm: setupForm.elements.farm.value,
		paddock: setupForm.elements.paddock.value,
		description: setupForm.elements.description.value.trim(),
	});

	const groupAnimals = (setup) => animals.filter((animal) => (!setup.farm || String(animal.farm) === setup.farm)
		&& (!setup.paddock || String(animal.paddock) === setup.paddock));

	const setupErrors = (setup) => {
		const errors = {};
		if (setup.event_type !== 'weighing' && !setup.title) errors.title = 'Escribe el producto o lo que se hizo.';
		if (!setup.event_date) errors.event_date = 'Elige la fecha.';
		else if (setup.event_date > app.dataset.today) errors.event_date = 'La fecha no puede ser futura.';
		if (setup.due_date && setup.due_date < setup.event_date) errors.due_date = 'La próxima dosis no puede ser antes de la jornada.';
		if (setup.cost !== '' && Number(setup.cost) < 0) errors.cost = 'El costo no puede ser negativo.';
		return errors;
	};

	setupForm.addEventListener('change', syncSetupFields);
	setupForm.addEventListener('submit', (event) => {
		event.preventDefault();
		const setup = readSetup();
		const errors = setupErrors(setup);
		setupForm.querySelectorAll('[data-error-for]').forEach((slot) => { slot.textContent = errors[slot.dataset.errorFor] ?? ''; });
		if (Object.keys(errors).length) return;

		const previous = state;
		state = {
			id: previous?.id ?? uuid(),
			setup,
			group: groupAnimals(setup).map((animal) => animal.id),
			extra: previous?.extra ?? [],
			done: previous?.done ?? {},
		};
		if (previous && previous.setup.event_type !== setup.event_type) state.done = {};
		persist();
		openWork();
	});

	// ---------- Trabajar ----------
	const memberIds = () => [...new Set([...state.group, ...state.extra])].filter((id) => byId.has(id));

	const openWork = () => {
		setupForm.hidden = true;
		work.hidden = false;
		const task = tasks[state.setup.event_type];
		app.querySelector('[data-work-icon]').textContent = task.icon;
		app.querySelector('[data-work-title]').textContent = state.setup.title || task.label;
		const paddock = setupForm.elements.paddock.selectedOptions[0];
		app.querySelector('[data-work-meta]').textContent = [
			task.label,
			state.setup.paddock && paddock ? paddock.textContent.trim() : 'Todos los animales',
			new Date(`${state.setup.event_date}T12:00:00`).toLocaleDateString('es-CO', { day: 'numeric', month: 'long' }),
		].join(' · ');
		render();
		window.scrollTo({ top: 0, behavior: 'smooth' });
	};

	const render = () => {
		const members = memberIds().map((id) => byId.get(id));
		const done = members.filter((animal) => state.done[animal.id]);
		const pending = members.filter((animal) => !state.done[animal.id]);
		const query = plainText(searchInput.value);
		const shown = (filter === 'done' ? done : pending)
			.filter((animal) => !query || plainText(label(animal)).includes(query))
			.sort((first, second) => (filter === 'done'
				? (state.done[second.id].at - state.done[first.id].at)
				: first.tag.localeCompare(second.tag, 'es', { numeric: true })));

		app.querySelector('[data-count-pending]').textContent = pending.length;
		app.querySelector('[data-count-done]').textContent = done.length;
		const percent = members.length ? Math.round((done.length / members.length) * 100) : 0;
		const bar = app.querySelector('[data-progress]');
		bar.setAttribute('aria-valuemax', members.length);
		bar.setAttribute('aria-valuenow', done.length);
		app.querySelector('[data-progress-fill]').style.width = `${percent}%`;
		app.querySelector('[data-progress-text]').textContent = members.length
			? `${done.length} de ${members.length} animales (${percent} %)${pending.length === 0 ? ' · ¡Lote completo!' : ''}`
			: 'Este grupo no tiene animales activos. Cambia el lote o marca animales por chapeta.';
		saveButton.textContent = done.length ? `Guardar jornada (${done.length})` : 'Guardar jornada';
		saveButton.disabled = done.length === 0;

		list.innerHTML = shown.length ? shown.map((animal) => {
			const entry = state.done[animal.id];
			const lastWeight = animal.weight ? `<small>Último peso: ${formatKg(animal.weight)} kg</small>` : '';
			const weightInput = isWeighing()
				? `<span class="vc-input-suffix wd-weight"><input class="control" type="number" inputmode="decimal" min="0.01" max="99999.99" step="0.01" value="${entry?.weight ?? ''}" data-weight="${animal.id}" aria-label="Peso de ${escapeHtml(label(animal))}"><b>kg</b></span>`
				: '';
			const action = entry
				? `<button type="button" class="wd-undo" data-undo="${animal.id}">Quitar</button>`
				: (isWeighing() ? '' : `<button type="button" class="wd-check" data-mark="${animal.id}" aria-label="Marcar ${escapeHtml(label(animal))}">✓</button>`);
			return `<li class="${entry ? 'is-done' : ''}" data-row="${animal.id}">
				<span class="wd-animal"><strong>${escapeHtml(label(animal))}</strong>${lastWeight}${state.extra.includes(animal.id) ? '<small class="wd-extra">Agregado fuera del lote</small>' : ''}</span>
				${weightInput}${action}
				<span class="field-error wd-row-error" data-row-error="${animal.id}"></span>
			</li>`;
		}).join('') : `<li class="wd-empty">${filter === 'done' ? 'Todavía no has marcado ningún animal.' : (query ? 'Nada coincide con la búsqueda.' : '¡Listo! No faltan animales.')}</li>`;
	};

	const mark = (animalId, weight = null) => {
		const animal = byId.get(animalId);
		if (!animal) return;
		if (isWeighing() && !(weight > 0)) {
			// Para pesar, el animal queda señalado y se enfoca su casilla de peso.
			if (filter !== 'pending' || state.done[animalId]) { filter = state.done[animalId] ? 'done' : 'pending'; syncTabs(); }
			searchInput.value = '';
			render();
			const input = list.querySelector(`[data-weight="${animalId}"]`);
			input?.closest('li').classList.add('is-flash');
			input?.focus();
			input?.scrollIntoView({ behavior: 'smooth', block: 'center' });
			notify(`${label(animal)}: escribe su peso.`, 'ok');
			return;
		}
		if (!memberIds().includes(animalId)) state.extra.push(animalId);
		const already = Boolean(state.done[animalId]) && !isWeighing();
		state.done[animalId] = { at: Date.now(), weight: isWeighing() ? Number(weight) : null };
		persist();
		render();
		buzz();
		notify(already ? `${label(animal)} ya estaba marcado.` : `✓ ${label(animal)}${isWeighing() ? ` · ${formatKg(weight)} kg` : ''}`, already ? 'warning' : 'ok');
		if (isWeighing() && animal.weight && Math.abs(weight - animal.weight) > animal.weight * 0.3) {
			notify(`✓ ${label(animal)} · ${formatKg(weight)} kg. Revisa: su último peso fue ${formatKg(animal.weight)} kg.`, 'warning');
		}
	};

	const unmark = (animalId) => {
		delete state.done[animalId];
		state.extra = state.extra.filter((id) => id !== animalId || state.group.includes(id));
		persist();
		render();
	};

	/** Busca animales por chapeta o nombre: primero dentro del grupo, después en todas las fincas. */
	const findAnimals = (text) => {
		const key = tagKey(text);
		const digits = digitsKey(text);
		const name = plainText(text);
		if (!key && !name) return [];
		const tests = [
			(animal) => tagKey(animal.tag) === key,
			(animal) => digits.length >= 2 && digitsKey(animal.tag) === digits,
			(animal) => name.length >= 3 && plainText(animal.name) === name,
		];
		const members = memberIds().map((id) => byId.get(id));
		for (const pool of [members, animals]) {
			for (const test of tests) {
				const matches = pool.filter(test);
				if (matches.length) return matches;
			}
		}
		return [];
	};

	const offerChoices = (matches, target = feedback) => {
		target.innerHTML = `Encontramos varios: ${matches.slice(0, 6).map((animal) => `<button type="button" class="vc-chip" data-pick="${animal.id}">${escapeHtml(label(animal))}</button>`).join(' ')}`;
	};

	const handleFound = (matches, spoken) => {
		if (matches.length === 0) {
			notify(`No encontramos «${spoken}» entre tus animales activos.`, 'warning');
			buzz([40, 60, 40]);
			return false;
		}
		if (matches.length > 1) {
			offerChoices(matches);
			return false;
		}
		const animal = matches[0];
		if (!memberIds().includes(animal.id)) {
			feedback.dataset.tone = 'warning';
			feedback.innerHTML = `${escapeHtml(label(animal))} no está en este lote. <button type="button" class="vc-chip" data-pick="${animal.id}">Agregarlo a la jornada</button>`;
			return false;
		}
		mark(animal.id);
		return true;
	};

	manualForm.addEventListener('submit', (event) => {
		event.preventDefault();
		const text = manualInput.value.trim();
		if (!text) return;
		if (handleFound(findAnimals(text), text)) manualInput.value = '';
	});

	app.addEventListener('click', (event) => {
		const pick = event.target.closest('[data-pick]');
		const markButton = event.target.closest('[data-mark]');
		const undo = event.target.closest('[data-undo]');
		const tab = event.target.closest('[data-filter]');
		if (pick) {
			const id = Number(pick.dataset.pick);
			if (!memberIds().includes(id)) { state.extra.push(id); persist(); }
			mark(id);
			manualInput.value = '';
			cameraCandidates.innerHTML = '';
		}
		if (markButton) mark(Number(markButton.dataset.mark));
		if (undo) unmark(Number(undo.dataset.undo));
		if (tab) { filter = tab.dataset.filter; syncTabs(); render(); }
	});

	list.addEventListener('keydown', (event) => {
		if (event.key === 'Enter' && event.target.matches('[data-weight]')) {
			event.preventDefault();
			event.target.blur();
		}
	});
	list.addEventListener('change', (event) => {
		const input = event.target.closest('[data-weight]');
		if (!input) return;
		const id = Number(input.dataset.weight);
		const weight = Number(input.value);
		if (!input.value) { unmark(id); return; }
		if (!(weight > 0) || weight > 99999.99) {
			list.querySelector(`[data-row-error="${id}"]`).textContent = 'Escribe un peso válido en kilos.';
			return;
		}
		mark(id, weight);
		const next = list.querySelector('[data-weight]:not([value]), [data-weight][value=""]');
		next?.focus();
	});

	const syncTabs = () => app.querySelectorAll('[data-filter]').forEach((tab) => {
		tab.classList.toggle('is-active', tab.dataset.filter === filter);
		tab.setAttribute('aria-selected', tab.dataset.filter === filter);
	});
	searchInput.addEventListener('input', render);

	app.querySelector('[data-edit-setup]').addEventListener('click', () => {
		work.hidden = true;
		setupForm.hidden = false;
		syncSetupFields();
	});

	// ---------- Guardar ----------
	saveButton.addEventListener('click', async () => {
		saveError.hidden = true;
		const rows = Object.entries(state.done).map(([id, entry]) => ({ animal_id: Number(id), ...(isWeighing() ? { weight_kg: entry.weight } : {}) }));
		if (!rows.length) return;
		if (navigator.onLine === false) {
			saveError.textContent = 'Sin señal: la jornada queda guardada en este celular. Toca «Guardar jornada» cuando tengas internet.';
			saveError.hidden = false;
			return;
		}

		saveButton.disabled = true;
		saveButton.textContent = 'Guardando…';
		const { setup } = state;
		try {
			const response = await fetch(app.dataset.storeUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
				body: JSON.stringify({
					workday_id: state.id,
					event_type: setup.event_type,
					event_date: setup.event_date,
					title: setup.title || null,
					description: setup.description || null,
					cost: setup.event_type === 'weighing' || setup.cost === '' ? null : setup.cost,
					due_date: setup.due_date || null,
					rows,
				}),
			});
			const data = await response.json().catch(() => ({}));

			if (!response.ok) {
				const messages = [];
				Object.entries(data.errors ?? {}).forEach(([key, value]) => {
					const match = key.match(/^rows\.(\d+)\./);
					const slot = match && list.querySelector(`[data-row-error="${rows[Number(match[1])].animal_id}"]`);
					if (slot) slot.textContent = value[0];
					messages.push(value[0]);
				});
				saveError.innerHTML = [...new Set(messages.length ? messages : [data.message || 'No se pudo guardar la jornada.'])].map(escapeHtml).join('<br>');
				saveError.hidden = false;
				render();
				return;
			}

			localStorage.removeItem(storageKey);
			state = null;
			work.innerHTML = `<div class="wd-card vc-success"><span class="vc-check" aria-hidden="true">✓</span><div><strong>${escapeHtml(data.message)}</strong><p>Ya quedó en la ficha de cada animal${setup.due_date ? ' y la próxima dosis aparecerá en el calendario' : ''}.</p><a href="${escapeHtml(data.url)}">Ver registros →</a> · <a href="${escapeHtml(window.location.pathname)}">Empezar otra jornada</a></div></div>`;
			buzz([80, 60, 80]);
		} catch {
			saveError.textContent = 'No se pudo conectar. La jornada sigue guardada en este celular; inténtalo de nuevo.';
			saveError.hidden = false;
		} finally {
			if (state) render();
		}
	});

	// ---------- Cámara + lectura de chapeta ----------
	const camera = app.querySelector('[data-camera]');
	const video = app.querySelector('[data-camera-video]');
	const canvas = app.querySelector('[data-camera-canvas]');
	const cameraStatus = app.querySelector('[data-camera-status]');
	const cameraCandidates = app.querySelector('[data-camera-candidates]');
	const readButton = app.querySelector('[data-camera-read]');
	let stream = null;
	let workerPromise = null;

	const getWorker = () => {
		workerPromise ??= import('tesseract.js').then(async ({ createWorker }) => {
			const worker = await createWorker('eng');
			await worker.setParameters({ tessedit_char_whitelist: 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789-', tessedit_pageseg_mode: '6' });
			return worker;
		});
		return workerPromise;
	};

	const closeCamera = () => {
		stream?.getTracks().forEach((track) => track.stop());
		stream = null;
		if (camera.open) camera.close();
	};

	app.querySelector('[data-scan-open]').addEventListener('click', async () => {
		cameraCandidates.innerHTML = '';
		if (!navigator.mediaDevices?.getUserMedia) {
			notify('Este navegador no permite usar la cámara. Escribe la chapeta.', 'warning');
			return;
		}
		camera.showModal();
		cameraStatus.textContent = 'Abriendo la cámara…';
		try {
			stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } }, audio: false });
			video.srcObject = stream;
			await video.play();
			cameraStatus.textContent = 'Centra el número de la chapeta dentro del recuadro y toca «Leer».';
			getWorker().catch(() => {});
		} catch (error) {
			cameraStatus.textContent = error?.name === 'NotAllowedError'
				? 'Debes permitir la cámara para leer chapetas. Puedes escribirla en su lugar.'
				: 'No pudimos abrir la cámara.';
		}
	});
	app.querySelector('[data-camera-close]').addEventListener('click', closeCamera);
	camera.addEventListener('close', closeCamera);

	/** Recorta el recuadro guía y lo pasa a blanco y negro de alto contraste (mejor para el OCR). */
	const captureGuide = (invert) => {
		const width = video.videoWidth;
		const height = video.videoHeight;
		const cropWidth = Math.round(width * 0.7);
		const cropHeight = Math.round(height * 0.32);
		canvas.width = cropWidth;
		canvas.height = cropHeight;
		const context = canvas.getContext('2d', { willReadFrequently: true });
		context.drawImage(video, (width - cropWidth) / 2, (height - cropHeight) / 2, cropWidth, cropHeight, 0, 0, cropWidth, cropHeight);
		const image = context.getImageData(0, 0, cropWidth, cropHeight);
		const pixels = image.data;
		let sum = 0;
		for (let index = 0; index < pixels.length; index += 4) {
			const gray = 0.299 * pixels[index] + 0.587 * pixels[index + 1] + 0.114 * pixels[index + 2];
			pixels[index] = gray;
			sum += gray;
		}
		const threshold = sum / (pixels.length / 4);
		for (let index = 0; index < pixels.length; index += 4) {
			let value = pixels[index] > threshold ? 255 : 0;
			if (invert) value = 255 - value;
			pixels[index] = pixels[index + 1] = pixels[index + 2] = value;
		}
		context.putImageData(image, 0, 0);
		return canvas;
	};

	const levenshtein = (first, second) => {
		const row = Array.from({ length: second.length + 1 }, (_, index) => index);
		for (let i = 1; i <= first.length; i++) {
			let previous = row[0];
			row[0] = i;
			for (let j = 1; j <= second.length; j++) {
				const current = row[j];
				row[j] = Math.min(row[j] + 1, row[j - 1] + 1, previous + (first[i - 1] === second[j - 1] ? 0 : 1));
				previous = current;
			}
		}
		return row[second.length];
	};

	/** Compara lo leído con las chapetas: exacto, por número final o con un carácter mal leído. */
	const matchOcr = (text) => {
		const tokens = text.toUpperCase().split(/\s+/).map(tagKey).filter((token) => token.length >= 2);
		tokens.push(tagKey(text));
		const members = memberIds().map((id) => byId.get(id));
		const scored = new Map();
		for (const pool of [members, animals]) {
			pool.forEach((animal) => {
				const tag = tagKey(animal.tag);
				const digits = digitsKey(animal.tag);
				tokens.forEach((token) => {
					const tokenDigits = digitsKey(token);
					let score = null;
					if (token === tag) score = 0;
					else if (digits.length >= 2 && tokenDigits === digits) score = 1;
					else if (token.length >= 3 && levenshtein(token, tag) <= 1) score = 2;
					else if (tokenDigits.length >= 3 && digits.length >= 3 && levenshtein(tokenDigits, digits) <= 1) score = 3;
					if (score !== null && (!scored.has(animal.id) || scored.get(animal.id) > score)) scored.set(animal.id, score + (pool === animals && !members.includes(animal) ? 10 : 0));
				});
			});
			if (scored.size) break;
		}
		return [...scored.entries()].sort((first, second) => first[1] - second[1]).map(([id, score]) => ({ animal: byId.get(id), score }));
	};

	readButton.addEventListener('click', async () => {
		if (!stream || !video.videoWidth) return;
		readButton.disabled = true;
		cameraCandidates.innerHTML = '';
		cameraStatus.textContent = workerPromise ? 'Leyendo…' : 'Preparando el lector (solo la primera vez)…';
		try {
			const worker = await getWorker();
			cameraStatus.textContent = 'Leyendo…';
			let text = (await worker.recognize(captureGuide(false))).data.text;
			let matches = matchOcr(text);
			if (!matches.length) {
				text = (await worker.recognize(captureGuide(true))).data.text;
				matches = matchOcr(text);
			}
			const read = text.replace(/\s+/g, ' ').trim();

			if (matches.length === 1 && matches[0].score <= 1) {
				const { animal } = matches[0];
				cameraStatus.textContent = `Leímos «${read}».`;
				if (handleFound([animal], read)) {
					cameraStatus.textContent = `✓ ${label(animal)}${isWeighing() ? ': cierra la cámara y escribe su peso.' : '. Apunta a la siguiente chapeta.'}`;
					if (isWeighing()) closeCamera();
				}
			} else if (matches.length) {
				cameraStatus.textContent = read ? `Leímos «${read}». ¿Cuál es?` : '¿Cuál es?';
				cameraCandidates.innerHTML = matches.slice(0, 5).map(({ animal }) => `<button type="button" class="vc-chip" data-pick="${animal.id}">${escapeHtml(label(animal))}</button>`).join('');
			} else {
				cameraStatus.textContent = read
					? `Leímos «${read}», pero no coincide con ninguna chapeta. Acerca más el celular o escríbela.`
					: 'No logramos leer el número. Acércate, evita reflejos y vuelve a intentar.';
				buzz([40, 60, 40]);
			}
		} catch {
			cameraStatus.textContent = navigator.onLine === false && !workerPromise
				? 'El lector se descarga la primera vez con internet. Escribe la chapeta mientras tanto.'
				: 'No se pudo leer la imagen. Inténtalo de nuevo.';
			workerPromise = null;
		} finally {
			readButton.disabled = false;
		}
	});

	camera.addEventListener('click', (event) => {
		if (event.target.closest('[data-pick]')) {
			if (!isWeighing()) cameraStatus.textContent = 'Marcado. Apunta a la siguiente chapeta.';
			else closeCamera();
		}
	});

	// ---------- Inicio ----------
	if (state) {
		Object.entries(state.setup).forEach(([name, value]) => {
			const field = setupForm.elements[name];
			if (field && !(field instanceof RadioNodeList)) field.value = value;
		});
		const radio = setupForm.querySelector(`[name="event_type"][value="${CSS.escape(state.setup.event_type)}"]`);
		if (radio) radio.checked = true;
		if (tasks[state.setup.event_type]) {
			openWork();
			if (Object.keys(state.done).length) notify(`Retomamos tu jornada: llevas ${Object.keys(state.done).length} animales marcados.`, 'ok');
		}
	}
	syncSetupFields();
}

// Registro por voz: dicta, revisa la tarjeta con lo que se entendió y confirma.
// Nada se guarda sin confirmar: la tarjeta se envía al formulario normal de la aplicación
// (con sus validaciones) y los errores se muestran junto a cada campo.
import $ from 'jquery';

const app = document.querySelector('[data-voice-app]');

if (app) {
	const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
	const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
	const urls = {
		interpret: app.dataset.interpretUrl,
		lotAnimals: app.dataset.lotAnimalsUrl,
		lotEntry: app.dataset.lotEntryUrl,
	};
	const micButton = app.querySelector('[data-voice-mic]');
	const status = app.querySelector('[data-voice-status]');
	const transcriptBox = app.querySelector('[data-voice-transcript]');
	const textForm = app.querySelector('[data-voice-text-form]');
	const textInput = textForm.querySelector('input');
	const result = app.querySelector('[data-voice-result]');
	const history = app.querySelector('[data-voice-history]');
	const historyList = history.querySelector('ol');
	const today = app.dataset.today;
	let recognition = null;
	let listening = false;
	let lotRecognition = null;

	const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[character]));
	const setStatus = (message, tone = '') => {
		status.textContent = message;
		status.dataset.tone = tone;
	};
	const postJson = async (url, body) => {
		const response = await fetch(url, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
			body: JSON.stringify(body),
		});
		const data = await response.json().catch(() => ({}));
		return { response, data };
	};
	const speak = (message) => {
		if (!('speechSynthesis' in window) || app.dataset.speak !== 'true') return;
		const utterance = new SpeechSynthesisUtterance(message);
		utterance.lang = 'es-CO';
		window.speechSynthesis.cancel();
		window.speechSynthesis.speak(utterance);
	};

	// ---------- Micrófono ----------
	if (!SpeechRecognition) {
		micButton.disabled = true;
		app.classList.add('is-unsupported');
		setStatus('Este navegador no permite dictar. Escribe la frase abajo: funciona igual.', 'warning');
	}

	const startListening = () => {
		if (!SpeechRecognition) return;
		if (navigator.onLine === false) {
			setStatus('Sin internet el dictado no funciona en la mayoría de celulares. Escribe la frase o intenta cuando tengas señal.', 'warning');
			return;
		}

		recognition = new SpeechRecognition();
		recognition.lang = 'es-CO';
		recognition.interimResults = true;
		recognition.continuous = false;
		recognition.maxAlternatives = 1;
		let finalText = '';

		recognition.onstart = () => {
			listening = true;
			app.classList.add('is-listening');
			micButton.setAttribute('aria-label', 'Detener');
			setStatus('Te escucho… di por ejemplo «Lucera parió una hembra hoy».');
			transcriptBox.textContent = '';
		};
		recognition.onresult = (event) => {
			finalText = Array.from(event.results).map((item) => item[0]?.transcript ?? '').join(' ').trim();
			transcriptBox.textContent = finalText;
		};
		recognition.onerror = (event) => {
			const messages = {
				'not-allowed': 'Debes permitir el micrófono para dictar. También puedes escribir la frase.',
				'no-speech': 'No escuchamos nada. Toca el micrófono y habla cerca del celular.',
				network: 'El dictado necesita internet. Escribe la frase abajo.',
				'audio-capture': 'No encontramos un micrófono en este equipo.',
			};
			setStatus(messages[event.error] ?? 'No pudimos entender el audio. Inténtalo de nuevo.', 'warning');
		};
		recognition.onend = () => {
			listening = false;
			app.classList.remove('is-listening');
			micButton.setAttribute('aria-label', 'Hablar');
			if (finalText) {
				textInput.value = finalText;
				interpret(finalText);
			}
		};
		recognition.start();
	};

	micButton.addEventListener('click', () => (listening ? recognition?.stop() : startListening()));
	textForm.addEventListener('submit', (event) => {
		event.preventDefault();
		if (textInput.value.trim()) interpret(textInput.value.trim());
	});
	app.querySelectorAll('[data-voice-example]').forEach((chip) => chip.addEventListener('click', () => {
		textInput.value = chip.textContent.trim();
		transcriptBox.textContent = textInput.value;
		interpret(textInput.value);
	}));

	// ---------- Interpretar ----------
	const interpret = async (text) => {
		setStatus('Entendiendo…');
		result.innerHTML = '<div class="vc-card vc-loading"><span class="vc-spinner"></span> Entendiendo lo que dijiste…</div>';
		result.hidden = false;

		try {
			const { response, data } = await postJson(urls.interpret, { text });
			if (!response.ok) throw new Error(data.message || 'No pudimos interpretar la frase.');
			render(data);
		} catch (error) {
			result.innerHTML = `<div class="vc-card vc-error">${escapeHtml(navigator.onLine === false || error instanceof TypeError ? 'Sin conexión: para interpretar la frase necesitas señal. Intenta de nuevo cuando tengas internet.' : error.message)}</div>`;
			setStatus('');
		}
	};

	const render = (proposal) => {
		if (proposal.status === 'unknown') {
			setStatus('');
			result.innerHTML = `
				<div class="vc-card vc-unknown">
					<strong>🤔 ${escapeHtml(proposal.message)}</strong>
					<p>Escuchamos: «${escapeHtml(proposal.heard)}». Prueba con frases como:</p>
					<div class="vc-chips">${proposal.examples.map((example) => `<button type="button" class="vc-chip" data-try>${escapeHtml(example)}</button>`).join('')}</div>
				</div>`;
			result.querySelectorAll('[data-try]').forEach((chip) => chip.addEventListener('click', () => { textInput.value = chip.textContent; interpret(chip.textContent); }));
			return;
		}

		if (proposal.status === 'locked' || proposal.status === 'forbidden') {
			setStatus('');
			result.innerHTML = `
				<div class="vc-card vc-error">
					<strong>${escapeHtml(proposal.icon)} ${escapeHtml(proposal.title)}</strong>
					<p>${escapeHtml(proposal.message)}</p>
					${proposal.upgrade_url ? `<a class="button button-primary" href="${escapeHtml(proposal.upgrade_url)}">Ver planes</a>` : ''}
				</div>`;
			return;
		}

		if (proposal.intent === 'lot_weighing') {
			renderLot(proposal);
			return;
		}

		renderForm(proposal);
	};

	// ---------- Tarjeta de confirmación ----------
	const fieldHtml = (field, proposal, index) => {
		const id = `vc-field-${index}`;
		const value = field.value ?? '';
		const required = field.required ? 'required' : '';
		const showIf = field.show_if ? `data-show-if='${escapeHtml(JSON.stringify(field.show_if))}'` : '';
		const hint = field.hint ? `<small class="field-hint">${escapeHtml(field.hint)}</small>` : '';
		const error = `<span class="field-error" data-error-for="${escapeHtml(field.name)}"></span>`;

		if (field.type === 'hidden') {
			return `<input type="hidden" name="${escapeHtml(field.name)}" value="${escapeHtml(value)}">`;
		}

		let control;
		if (field.type === 'animal') {
			const candidates = (field.candidates ?? []).map(String);
			const optionHtml = (option) => `<option value="${option.value}" ${String(option.value) === String(value) ? 'selected' : ''}>${escapeHtml(option.label)}</option>`;
			const options = candidates.length
				? `<optgroup label="Coinciden con lo que dijiste">${proposal.animal_options.filter((option) => candidates.includes(String(option.value))).map(optionHtml).join('')}</optgroup>
					<optgroup label="Todos">${proposal.animal_options.filter((option) => !candidates.includes(String(option.value))).map(optionHtml).join('')}</optgroup>`
				: proposal.animal_options.map(optionHtml).join('');
			control = `<select class="control" id="${id}" name="animal_id" data-animal-select ${required}><option value="">Elige el animal…</option>${options}</select>`;
		} else if (field.type === 'select') {
			control = `<select class="control" id="${id}" name="${escapeHtml(field.name)}" data-no-select2 ${required}>
				${value === null || value === '' ? '<option value="" selected disabled>Elige…</option>' : ''}
				${field.options.map((option) => `<option value="${escapeHtml(option.value)}" ${String(option.value) === String(value) ? 'selected' : ''}>${escapeHtml(option.label)}</option>`).join('')}
			</select>`;
		} else if (field.type === 'textarea') {
			control = `<textarea class="control" id="${id}" name="${escapeHtml(field.name)}" rows="2" maxlength="5000">${escapeHtml(value)}</textarea>`;
		} else if (field.type === 'number') {
			control = `<span class="vc-input-suffix"><input class="control" id="${id}" type="number" inputmode="decimal" name="${escapeHtml(field.name)}" value="${escapeHtml(value)}" step="${field.step ?? 'any'}" ${field.min !== undefined ? `min="${field.min}"` : ''} ${field.max !== undefined ? `max="${field.max}"` : ''} ${required}><b>${escapeHtml(field.suffix ?? '')}</b></span>`;
		} else if (field.type === 'date') {
			control = `<input class="control" id="${id}" type="date" name="${escapeHtml(field.name)}" value="${escapeHtml(value)}" ${field.max ? `max="${field.max}"` : ''} ${required}>`;
		} else {
			control = `<input class="control" id="${id}" type="text" name="${escapeHtml(field.name)}" value="${escapeHtml(value)}" maxlength="150" ${required}>`;
		}

		const wide = ['textarea'].includes(field.type) || field.type === 'animal' ? 'vc-field-wide' : '';
		return `<div class="field ${wide}" ${showIf}><label for="${id}">${escapeHtml(field.label)}${field.required ? ' *' : ''}</label>${control}${hint}${error}</div>`;
	};

	const renderForm = (proposal) => {
		const needsAnimal = proposal.status === 'needs_animal';
		setStatus(needsAnimal ? proposal.message : 'Revisa y confirma. Puedes corregir cualquier dato.', needsAnimal ? 'warning' : 'ok');
		speak(proposal.summary);

		result.innerHTML = `
			<form class="vc-card vc-proposal" data-voice-form novalidate data-no-loader action="${escapeHtml(proposal.action)}" ${proposal.action_template ? `data-action-template="${escapeHtml(proposal.action_template)}"` : ''}>
				<header class="vc-proposal-head">
					<span class="vc-intent-icon" aria-hidden="true">${escapeHtml(proposal.icon)}</span>
					<div>
						<span class="vc-intent">${escapeHtml(proposal.title)}</span>
						<strong class="vc-summary">${escapeHtml(proposal.summary)}</strong>
						<small class="vc-heard">Escuchamos: «${escapeHtml(proposal.heard)}»</small>
					</div>
				</header>
				${needsAnimal ? `<div class="vc-alert is-warning">${escapeHtml(proposal.message)}</div>` : ''}
				${(proposal.warnings ?? []).map((warning) => `<div class="vc-alert">${escapeHtml(warning)}</div>`).join('')}
				<div class="vc-general-error" data-general-error hidden></div>
				<div class="vc-fields">${proposal.fields.map((field, index) => fieldHtml(field, proposal, index)).join('')}</div>
				<footer class="vc-actions">
					<button type="button" class="button button-secondary" data-cancel>Cancelar</button>
					<button type="submit" class="button button-primary">✓ Confirmar y guardar</button>
				</footer>
			</form>`;

		const form = result.querySelector('[data-voice-form]');
		const animalSelect = form.querySelector('[data-animal-select]');

		if (animalSelect && $.fn.select2) {
			$(animalSelect).select2({ width: '100%', placeholder: 'Elige el animal…', dropdownParent: $(form) });
			if (needsAnimal) window.setTimeout(() => $(animalSelect).select2('open'), 150);
		}

		const syncConditional = () => form.querySelectorAll('[data-show-if]').forEach((field) => {
			const rule = JSON.parse(field.dataset.showIf);
			const visible = Object.entries(rule).every(([name, expected]) => form.elements[name]?.value === expected);
			field.hidden = !visible;
			field.querySelectorAll('input, select, textarea').forEach((input) => { input.disabled = !visible; });
		});
		form.addEventListener('change', syncConditional);
		syncConditional();
		window.RinconGanaderoVoice?.initialize(form);
		form.querySelector('[data-cancel]').addEventListener('click', () => { result.hidden = true; result.innerHTML = ''; setStatus(''); });
		form.addEventListener('submit', (event) => {
			event.preventDefault();
			save(form, proposal);
		});
	};

	const clearErrors = (form) => {
		form.querySelectorAll('[data-error-for]').forEach((slot) => { slot.textContent = ''; });
		form.querySelectorAll('.is-invalid').forEach((input) => input.classList.remove('is-invalid'));
		const general = form.querySelector('[data-general-error]');
		general.hidden = true;
		general.textContent = '';
	};

	const toFieldName = (key) => key.split('.').map((part, index) => (index === 0 ? part : `[${part}]`)).join('');

	const showErrors = (form, errors, fallbackMessage) => {
		const general = [];
		Object.entries(errors ?? {}).forEach(([key, messages]) => {
			const name = toFieldName(key);
			const slot = form.querySelector(`[data-error-for="${CSS.escape(name)}"]`)
				?? form.querySelector(`[data-error-for="${CSS.escape(key)}"]`);
			const input = form.elements[name];

			if (slot && !slot.closest('[hidden]')) {
				slot.textContent = messages[0];
				(input?.classList ? input : input?.[0])?.classList.add('is-invalid');
			} else {
				general.push(messages[0]);
			}
		});

		if (general.length || fallbackMessage) {
			const box = form.querySelector('[data-general-error]');
			box.innerHTML = [...new Set(general.length ? general : [fallbackMessage])].map(escapeHtml).join('<br>');
			box.hidden = false;
		}

		form.querySelector('.is-invalid, [data-general-error]:not([hidden])')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
	};

	const localCheck = (form) => {
		const missing = Array.from(form.querySelectorAll('[required]')).filter((input) => !input.disabled && !input.closest('[hidden]') && !String(input.value).trim());
		if (missing.length === 0) return true;

		const errors = {};
		missing.forEach((input) => { errors[input.name] = ['Este dato es obligatorio.']; });
		showErrors(form, errors);
		return false;
	};

	const save = async (form, proposal) => {
		clearErrors(form);
		if (!localCheck(form)) return;

		let action = form.getAttribute('action');
		if (form.dataset.actionTemplate) {
			action = form.dataset.actionTemplate.replace('__ANIMAL__', encodeURIComponent(form.elements.animal_id.value));
		}

		const submit = form.querySelector('[type="submit"]');
		submit.disabled = true;
		submit.textContent = 'Guardando…';

		try {
			const formData = new FormData(form);
			const response = await fetch(action, {
				method: 'POST',
				headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
				body: formData,
			});

			if (response.status === 422) {
				const data = await response.json();
				showErrors(form, data.errors, data.message);
				setStatus('Hay datos por corregir.', 'warning');
				return;
			}

			if (!response.ok) {
				const data = await response.json().catch(() => ({}));
				showErrors(form, {}, data.message || (response.status === 419 ? 'La sesión venció. Recarga la página.' : 'No se pudo guardar. Inténtalo de nuevo.'));
				return;
			}

			const animalLabel = form.elements.animal_id?.selectedOptions?.[0]?.textContent ?? '';
			addHistory(proposal, response.url, animalLabel);
			result.innerHTML = `
				<div class="vc-card vc-success">
					<span class="vc-check" aria-hidden="true">✓</span>
					<div>
						<strong>Guardamos ${escapeHtml(proposal.record_noun)}.</strong>
						<p>${escapeHtml(proposal.summary)}</p>
						<a href="${escapeHtml(response.url)}">Ver cómo quedó registrado →</a>
					</div>
				</div>`;
			setStatus('¡Listo! Puedes dictar el siguiente.', 'ok');
			speak('Listo, guardado.');
			textInput.value = '';
		} catch (error) {
			showErrors(form, {}, navigator.onLine === false ? 'Sin conexión: no se guardó. Inténtalo cuando tengas señal.' : 'No se pudo guardar. Inténtalo de nuevo.');
		} finally {
			submit.disabled = false;
			submit.textContent = '✓ Confirmar y guardar';
		}
	};

	const addHistory = (proposal, url, label) => {
		history.hidden = false;
		const item = document.createElement('li');
		item.innerHTML = `<span aria-hidden="true">${escapeHtml(proposal.icon)}</span><span><strong>${escapeHtml(proposal.title)}</strong> · ${escapeHtml(label || proposal.summary)}</span><a href="${escapeHtml(url)}">Ver</a>`;
		historyList.prepend(item);
	};

	// ---------- Pesaje de un lote ----------
	const renderLot = (proposal) => {
		setStatus(proposal.paddock ? 'Dicta el peso de cada animal o escríbelo.' : proposal.message, proposal.paddock ? 'ok' : 'warning');
		result.innerHTML = `
			<form class="vc-card vc-proposal vc-lot" data-lot-form novalidate data-no-loader>
				<header class="vc-proposal-head">
					<span class="vc-intent-icon" aria-hidden="true">⚖️</span>
					<div>
						<span class="vc-intent">Pesaje de un lote</span>
						<strong class="vc-summary" data-lot-summary>${escapeHtml(proposal.summary)}</strong>
						<small class="vc-heard">Escuchamos: «${escapeHtml(proposal.heard)}»</small>
					</div>
				</header>
				${(proposal.warnings ?? []).map((warning) => `<div class="vc-alert">${escapeHtml(warning)}</div>`).join('')}
				<div class="vc-general-error" data-general-error hidden></div>
				<div class="vc-fields">
					<div class="field">
						<label for="vc-lot-paddock">Potrero / lote *</label>
						<select class="control" id="vc-lot-paddock" data-no-select2 data-lot-paddock>
							<option value="">Elige el potrero…</option>
							${proposal.paddock_options.map((option) => `<option value="${option.value}" ${proposal.paddock?.id === option.value ? 'selected' : ''}>${escapeHtml(option.label)}</option>`).join('')}
						</select>
					</div>
					<div class="field">
						<label for="vc-lot-date">Fecha del pesaje *</label>
						<input class="control" id="vc-lot-date" type="date" name="event_date" value="${escapeHtml(proposal.date)}" max="${escapeHtml(today)}" required>
						<span class="field-error" data-error-for="event_date"></span>
					</div>
				</div>
				<div class="vc-lot-tools">
					<button type="button" class="button button-secondary" data-lot-dictate ${SpeechRecognition ? '' : 'hidden'}>🎙 Dictar pesos seguidos</button>
					${proposal.average ? `<button type="button" class="button button-secondary" data-lot-average="${proposal.average}">Usar ${String(proposal.average).replace('.', ',')} kg para todos</button>` : ''}
					<span class="vc-lot-progress" data-lot-progress></span>
				</div>
				<p class="vc-lot-help">Di el número del animal y su peso: «214, cuatrocientos doce». Si solo dices el peso, va al siguiente animal vacío.</p>
				<div class="vc-lot-table" data-lot-rows></div>
				<footer class="vc-actions">
					<button type="button" class="button button-secondary" data-cancel>Cancelar</button>
					<button type="submit" class="button button-primary">✓ Guardar pesajes</button>
				</footer>
			</form>`;

		const form = result.querySelector('[data-lot-form]');
		const rows = form.querySelector('[data-lot-rows]');
		const progress = form.querySelector('[data-lot-progress]');
		let animals = proposal.animals ?? [];

		const drawRows = () => {
			rows.innerHTML = animals.length
				? animals.map((animal, index) => `
					<div class="vc-lot-row" data-lot-row="${animal.id}">
						<span class="vc-lot-animal"><strong>${escapeHtml(animal.label)}</strong><small>${animal.last_weight ? `Último: ${String(animal.last_weight).replace('.', ',')} kg` : 'Sin pesajes previos'}</small></span>
						<span class="vc-input-suffix"><input class="control" type="number" inputmode="decimal" min="0.01" max="99999.99" step="0.01" data-lot-weight="${animal.id}" aria-label="Peso de ${escapeHtml(animal.label)}"><b>kg</b></span>
						<span class="field-error" data-error-for="weighings.${index}.weight_kg"></span>
					</div>`).join('')
				: '<p class="vc-empty">Elige un potrero con animales para empezar.</p>';
			updateProgress();
		};
		const updateProgress = () => {
			const filled = Array.from(rows.querySelectorAll('[data-lot-weight]')).filter((input) => input.value).length;
			progress.textContent = animals.length ? `${filled} de ${animals.length} pesados` : '';
		};
		const fillRow = (animalId, weight) => {
			const input = animalId
				? rows.querySelector(`[data-lot-weight="${animalId}"]`)
				: Array.from(rows.querySelectorAll('[data-lot-weight]')).find((candidate) => !candidate.value);
			if (!input || !weight) return false;
			input.value = weight;
			const row = input.closest('[data-lot-row]');
			row.classList.remove('is-flash');
			void row.offsetWidth;
			row.classList.add('is-flash', 'is-done');
			row.scrollIntoView({ behavior: 'smooth', block: 'center' });
			updateProgress();
			const previous = animals.find((animal) => String(animal.id) === String(input.dataset.lotWeight))?.last_weight;
			if (previous && Math.abs(weight - previous) > previous * 0.3) {
				row.querySelector('.field-error').textContent = `Revisa: el último peso fue ${String(previous).replace('.', ',')} kg.`;
			} else {
				row.querySelector('.field-error').textContent = '';
			}
			return true;
		};

		rows.addEventListener('input', updateProgress);
		drawRows();

		form.querySelector('[data-lot-paddock]').addEventListener('change', async (event) => {
			if (!event.target.value) return;
			const response = await fetch(`${urls.lotAnimals}?paddock_id=${encodeURIComponent(event.target.value)}`, { headers: { Accept: 'application/json' } });
			animals = (await response.json()).animals ?? [];
			form.querySelector('[data-lot-summary]').textContent = `Pesaje del lote ${event.target.selectedOptions[0].textContent} (${animals.length} animales).`;
			drawRows();
		});
		form.querySelector('[data-lot-average]')?.addEventListener('click', (event) => {
			rows.querySelectorAll('[data-lot-weight]').forEach((input) => { if (!input.value) input.value = event.currentTarget.dataset.lotAverage; });
			updateProgress();
		});

		const dictateButton = form.querySelector('[data-lot-dictate]');
		dictateButton?.addEventListener('click', () => {
			if (lotRecognition) {
				lotRecognition.stop();
				return;
			}
			lotRecognition = new SpeechRecognition();
			lotRecognition.lang = 'es-CO';
			lotRecognition.continuous = true;
			lotRecognition.interimResults = false;
			lotRecognition.onstart = () => { dictateButton.textContent = '⏹ Detener dictado'; dictateButton.classList.add('is-listening'); setStatus('Dicta: número del animal y peso…', 'ok'); };
			lotRecognition.onend = () => { dictateButton.textContent = '🎙 Dictar pesos seguidos'; dictateButton.classList.remove('is-listening'); lotRecognition = null; };
			lotRecognition.onresult = async (event) => {
				const line = event.results[event.results.length - 1][0].transcript;
				transcriptBox.textContent = line;
				const { data } = await postJson(urls.lotEntry, { text: line, animal_ids: animals.map((animal) => animal.id) });
				if (!fillRow(data.animal_id, data.weight)) setStatus(`No entendimos «${line}». Repite el número del animal y el peso.`, 'warning');
			};
			lotRecognition.start();
		});

		form.querySelector('[data-cancel]').addEventListener('click', () => { lotRecognition?.stop(); result.hidden = true; result.innerHTML = ''; setStatus(''); });
		form.addEventListener('submit', async (event) => {
			event.preventDefault();
			clearErrors(form);
			const weighings = Array.from(rows.querySelectorAll('[data-lot-weight]'))
				.filter((input) => input.value)
				.map((input) => ({ animal_id: Number(input.dataset.lotWeight), weight_kg: Number(input.value) }));

			if (weighings.length === 0) {
				showErrors(form, {}, 'Dicta o escribe al menos un peso antes de guardar.');
				return;
			}

			const submit = form.querySelector('[type="submit"]');
			submit.disabled = true;
			const { response, data } = await postJson(proposal.action, { event_type: 'weighing', event_date: form.elements.event_date.value, title: 'Pesaje de lote', rows: weighings });
			submit.disabled = false;

			if (!response.ok) {
				// Los errores llegan por fila guardada; se traducen a la fila visible de ese animal.
				const errors = {};
				Object.entries(data.errors ?? {}).forEach(([key, messages]) => {
					const match = key.match(/^rows\.(\d+)\./);
					if (!match) { errors[key] = messages; return; }
					const animalId = weighings[Number(match[1])].animal_id;
					const rowIndex = animals.findIndex((animal) => animal.id === animalId);
					errors[`weighings.${rowIndex}.weight_kg`] = messages;
				});
				showErrors(form, errors, data.message);
				return;
			}

			lotRecognition?.stop();
			addHistory({ icon: '⚖️', title: 'Pesaje de lote', summary: data.message }, data.url, data.message);
			result.innerHTML = `<div class="vc-card vc-success"><span class="vc-check" aria-hidden="true">✓</span><div><strong>${escapeHtml(data.message)}</strong><p>Los pesos ya cuentan para la ganancia diaria y las alertas del lote.</p><a href="${escapeHtml(data.url)}">Ver los pesajes →</a></div></div>`;
			setStatus('¡Listo!', 'ok');
			speak(data.message);
		});
	};
}

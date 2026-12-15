import $ from 'jquery';

/**
 * Botones de guardar bloqueados hasta llenar los campos obligatorios, en todos los formularios.
 *
 * Se usa `aria-disabled` y no `disabled`: así el botón sigue recibiendo el clic y puede señalar qué falta,
 * y no choca con los scripts que ya usan `disabled` (envío de voz, jornada, bloqueo del inicio de sesión).
 */

const requiredFields = (form) => Array.from(form.elements).filter((field) => {
	if (!field.required || field.disabled) return false;
	const hiddenSection = field.closest('[hidden]');

	return !hiddenSection || hiddenSection === form || !form.contains(hiddenSection);
});

/** Chrome no entrega el valor autocompletado hasta que la persona toca la página, pero sí marca el campo. */
const isAutofilled = (field) => {
	try {
		return field.matches(':autofill');
	} catch {
		return false;
	}
};

const isMissing = (field) => {
	if (isAutofilled(field)) return false;

	return field.validity.valueMissing || (!['checkbox', 'radio'].includes(field.type) && field.value.trim() === '' && !field.validity.badInput);
};

const submitButtons = (form) => Array.from(form.elements).filter((element) => element.type === 'submit' && !element.formNoValidate);

const labelOf = (field) => (field.labels?.[0]?.firstChild?.textContent.trim() || field.labels?.[0]?.textContent || field.name)
	.replace('*', '')
	.trim();

const lock = (button, missing, total) => {
	if (!button.classList.contains('is-locked')) {
		button.dataset.unlockedTitle = button.title;
		button.classList.remove('is-just-unlocked');
		button.classList.add('is-locked');
		button.setAttribute('aria-disabled', 'true');
	}

	const title = `Falta llenar: ${missing.map(labelOf).join(', ')}`;
	if (button.title !== title) button.title = title;
	button.style.setProperty('--lock-progress', `${Math.round(((total - missing.length) / total) * 100)}%`);
};

const unlock = (button) => {
	if (!button.classList.contains('is-locked')) return;

	button.classList.remove('is-locked', 'is-refused');
	button.removeAttribute('aria-disabled');
	button.style.removeProperty('--lock-progress');
	button.title = button.dataset.unlockedTitle;
	if (!button.title) button.removeAttribute('title');
	button.classList.add('is-just-unlocked');
	window.setTimeout(() => button.classList.remove('is-just-unlocked'), 800);
};

/** @returns {HTMLElement[]} Los campos obligatorios que faltan. */
const refresh = (form) => {
	const fields = requiredFields(form);
	const missing = fields.filter(isMissing);

	fields.filter((field) => !missing.includes(field)).forEach((field) => field.classList.remove('is-required-missing'));
	submitButtons(form).forEach((button) => (missing.length ? lock(button, missing, fields.length) : unlock(button)));

	return missing;
};

const refreshAll = () => Array.from(document.forms).forEach(refresh);

// jQuery recibe los eventos nativos y también los que dispara select2, que no son nativos.
$(document).on('input change', (event) => {
	const form = event.target.form;
	if (form) refresh(form);
});

document.addEventListener('reset', (event) => window.setTimeout(() => refresh(event.target), 0));

// Con el botón bloqueado no se envía (tampoco con Enter): se sacude y lleva al primer campo que falta.
document.addEventListener('click', (event) => {
	const button = event.target.closest?.('.is-locked');
	if (!button?.form) return;

	const missing = refresh(button.form);
	if (missing.length === 0) return;

	event.preventDefault();
	event.stopImmediatePropagation();

	button.classList.remove('is-refused');
	void button.offsetWidth;
	button.classList.add('is-refused');
	missing.forEach((field) => field.classList.add('is-required-missing'));

	const [first] = missing;
	const isSelect2 = first.classList.contains('select2-hidden-accessible');
	(isSelect2 ? first.nextElementSibling : first).scrollIntoView({ block: 'center', behavior: 'smooth' });
	if (isSelect2) $(first).select2('open');
	else first.focus({ preventScroll: true });
}, true);

// Cubre lo que no avisa con eventos: autocompletado, valores puestos por GPS o voz y formularios creados después.
refreshAll();
window.setInterval(() => {
	if (!document.hidden) refreshAll();
}, 500);

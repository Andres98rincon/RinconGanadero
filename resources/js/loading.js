/**
 * Pantalla de carga compartida: la usan los formularios normales, los de modo sin conexión y el cierre de sesión.
 * Muestra un mensaje según la acción (registrar, guardar cambios, eliminar…) y un spinner en el botón pulsado.
 */

const MESSAGES = {
	DELETE: ['Eliminando…', 'Eliminando el registro, no cierres la página.'],
	PUT: ['Guardando cambios…', 'Actualizando la información.'],
	POST: ['Registrando…', 'Guardando tu registro.'],
	GET: ['Cargando…', 'Un momento, por favor…'],
};

let showTimer = null;
let safetyTimer = null;

const overlay = () => document.querySelector('[data-app-loading]');

/**
 * Mensaje y detalle según el formulario: `data-loading-message` en el botón o el formulario manda;
 * si no, se deduce del método (DELETE, PUT/PATCH, POST o GET).
 *
 * @returns {[string, string]}
 */
export const loadingMessageFor = (form, submitter = null) => {
	const custom = submitter?.dataset?.loadingMessage || form.dataset.loadingMessage;
	if (custom) return [custom, 'Un momento, por favor…'];
	if (form.matches('[data-logout-form]')) return ['Cerrando sesión…', 'Hasta pronto.'];

	const method = (submitter?.getAttribute('formmethod')
		|| form.querySelector('input[name="_method"]')?.value
		|| form.getAttribute('method')
		|| 'GET').toUpperCase();

	if (method === 'POST' && /import/i.test(form.getAttribute('action') || '')) return ['Importando…', 'Procesando el archivo, puede tardar un poco.'];

	return MESSAGES[method === 'PATCH' ? 'PUT' : method] || MESSAGES.POST;
};

export const hideLoading = () => {
	window.clearTimeout(showTimer);
	window.clearTimeout(safetyTimer);
	overlay()?.classList.add('is-ready');
};

/** Muestra la pantalla de carga tras `delay` ms (así las respuestas rápidas no parpadean). Nunca dura más de 20 s. */
export const showLoading = (title = 'Cargando…', detail = 'Un momento, por favor…', delay = 150) => {
	const element = overlay();
	if (!element) return;

	window.clearTimeout(showTimer);
	window.clearTimeout(safetyTimer);
	showTimer = window.setTimeout(() => {
		const titleElement = element.querySelector('[data-app-loading-title]');
		const textElement = element.querySelector('[data-app-loading-text]');
		if (titleElement) titleElement.textContent = title;
		if (textElement) textElement.textContent = detail;
		element.classList.add('is-navigating');
		element.classList.remove('is-ready');
		safetyTimer = window.setTimeout(hideLoading, 20000);
	}, delay);
};

/** Marca el formulario como enviándose: spinner en el botón y bloqueo de doble envío. */
export const markSubmitting = (form, submitter = null) => {
	form.dataset.submitting = 'true';
	form.setAttribute('aria-busy', 'true');
	const button = submitter instanceof HTMLElement ? submitter : form.querySelector('[type="submit"]');
	button?.classList.add('is-loading');
};

export const resetSubmitting = (form) => {
	delete form.dataset.submitting;
	form.removeAttribute('aria-busy');
	form.querySelectorAll('.is-loading').forEach((button) => button.classList.remove('is-loading'));
};

/** Atajo para un envío: marca el formulario y muestra el mensaje que le corresponde. */
export const startSubmitLoading = (form, submitter = null) => {
	markSubmitting(form, submitter);
	showLoading(...loadingMessageFor(form, submitter));
};

/** Al volver con el botón atrás (bfcache) nada debe quedar bloqueado. */
window.addEventListener('pageshow', () => {
	hideLoading();
	document.querySelectorAll('form[data-submitting]').forEach(resetSubmitting);
});

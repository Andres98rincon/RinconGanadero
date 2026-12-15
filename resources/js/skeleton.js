/**
 * Pantallas de carga tipo esqueleto: al cambiar de módulo se dibuja la silueta de la pantalla
 * que viene (tarjetas, tabla, formulario, ficha…) mientras el menú y la barra superior siguen a la vista.
 */

const SAFETY_TIMEOUT = 20000;

/** La primera regla que coincide con la ruta decide la silueta. */
const LAYOUTS = [
	[/^\/dashboard\/?$/, 'dashboard'],
	[/\/(create|edit|nueva|nuevo)\/?$|^\/(profile|medications\/dose|weights\/estimate|jornada|plataforma\/configuracion|plataforma\/avisos)\/?$/, 'form'],
	[/^\/calendar\/?$/, 'calendar'],
	[/^\/farms\/\d+\/map\/?$|^\/farm-maps\/?$/, 'map'],
	[/^\/(animals|farms|paddocks|animals\/catalog|weights|admin\/species|cattle-prices|mi-plan)\/?$/, 'cards'],
	[/^\/(animals|farms|paddocks|reproduction)\/\d+\/?$/, 'detail'],
	[/^\/(alertas|notifications|resumen-semanal|soporte|offline)\/?$/, 'feed'],
];

const layoutFor = (pathname) => LAYOUTS.find(([pattern]) => pattern.test(pathname))?.[1] || 'table';

const bone = (className = '') => `<span class="sk-bone ${className}"></span>`;
const repeat = (count, html) => html.repeat(count);

const COW = '<svg class="sk-cow" viewBox="0 0 64 64" focusable="false"><path d="M17 20C9 20 4 16 3 10c6-1 11 1 14 5 4-3 9-4 15-4s11 1 15 4c3-4 8-6 14-5-1 6-6 10-14 10 1 4 1 8 0 12l-3 15c-1 6-6 9-12 9s-11-3-12-9l-3-15c-1-4-1-8 0-12Z"/></svg>';

const head = `<div class="sk-head">${bone('sk-chip')}${bone('sk-title')}${bone('sk-text')}</div>`;
const stats = `<div class="sk-stats">${repeat(4, `<div class="sk-box sk-stat">${bone('sk-icon')}<div>${bone('sk-number')}${bone('sk-label')}</div></div>`)}</div>`;
const filters = `<div class="sk-box sk-filters">${repeat(4, bone('sk-input'))}</div>`;
const card = `<div class="sk-box sk-card"><div class="sk-photo sk-bone">${COW}</div><div class="sk-card-body">${bone('sk-line w-60')}${bone('sk-line w-40')}${bone('sk-line w-80')}</div></div>`;
const table = `<div class="sk-box sk-table">${bone('sk-line w-40')}${repeat(7, `<div class="sk-row">${bone('sk-avatar')}${repeat(4, bone('sk-line'))}</div>`)}</div>`;
const fields = (count) => `<div class="sk-fields">${repeat(count, `<div>${bone('sk-label')}${bone('sk-input')}</div>`)}</div>`;
const list = (count) => repeat(count, `<div class="sk-box sk-item">${bone('sk-icon')}<div>${bone('sk-line w-60')}${bone('sk-line w-80')}</div></div>`);

const TEMPLATES = {
	dashboard: () => `<div class="sk-head sk-hero"><div>${bone('sk-chip')}${bone('sk-title')}${bone('sk-text')}</div><div class="sk-photo sk-bone">${COW}</div></div>${stats}<div class="sk-columns">${table}<div class="sk-stack">${list(4)}</div></div>`,
	cards: () => `${head}${stats}${filters}<div class="sk-cards">${repeat(6, card)}</div>`,
	table: () => `${head}${stats}${filters}${table}`,
	form: () => `${head}<div class="sk-columns"><div class="sk-box sk-form">${bone('sk-line w-40')}${fields(8)}${bone('sk-button')}</div><div class="sk-box sk-side">${COW}${repeat(4, bone('sk-line w-80'))}</div></div>`,
	detail: () => `${head}<div class="sk-columns"><div class="sk-box sk-form">${bone('sk-line w-40')}${fields(10)}</div><div class="sk-stack">${card}${list(2)}</div></div>`,
	calendar: () => `${head}<div class="sk-columns"><div class="sk-box sk-calendar">${repeat(35, bone('sk-day'))}</div><div class="sk-box sk-form">${fields(5)}</div></div>`,
	feed: () => `${head}${stats}<div class="sk-stack">${list(5)}</div>`,
	map: () => `<div class="sk-map sk-bone">${COW}</div>`,
};

let showTimer = null;
let safetyTimer = null;

export const hideSkeleton = () => {
	window.clearTimeout(showTimer);
	window.clearTimeout(safetyTimer);
	document.querySelector('[data-skeleton]')?.remove();
	document.documentElement.classList.remove('has-skeleton');
};

/**
 * Dibuja la silueta de `url` tras `delay` ms, para que las respuestas rápidas no parpadeen.
 *
 * @returns {boolean} `false` si la página no tiene contenido principal donde dibujarla.
 */
export const showSkeleton = (url, delay = 120) => {
	const main = document.querySelector('.main-content');
	if (!main) return false;

	hideSkeleton();
	showTimer = window.setTimeout(() => {
		const layout = layoutFor(new URL(url, window.location.href).pathname);
		const screen = document.createElement('div');
		screen.className = `skeleton-screen skeleton-${layout}`;
		screen.dataset.skeleton = layout;
		screen.setAttribute('role', 'status');
		screen.innerHTML = `<span class="visually-hidden">Cargando…</span><div class="sk-content" aria-hidden="true">${TEMPLATES[layout]()}</div>`;
		main.after(screen);
		document.documentElement.classList.add('has-skeleton');
		window.scrollTo(0, 0);
		safetyTimer = window.setTimeout(hideSkeleton, SAFETY_TIMEOUT);
	}, delay);

	return true;
};

/** Las fotos que aún no llegan muestran el brillo del esqueleto en su lugar. */
export const watchLoadingImages = (root = document) => {
	root.querySelectorAll('.main-content img:not([data-no-skeleton])').forEach((image) => {
		if (image.complete) return;
		const finish = () => image.classList.remove('is-image-loading');
		image.classList.add('is-image-loading');
		image.addEventListener('load', finish, { once: true });
		image.addEventListener('error', finish, { once: true });
	});
};

window.addEventListener('pageshow', hideSkeleton);

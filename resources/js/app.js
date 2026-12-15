import $ from 'jquery';
import select2 from 'select2';
import Swal from 'sweetalert2';
import './offline-sync';
import './demo-player';
import './voice';
import './workday';
import './photo-weight';
import './input-masks';
import './required-lock';
import './dashboard-banners';
import { markSubmitting, startSubmitLoading } from './loading';
import { showSkeleton, watchLoadingImages } from './skeleton';

select2(window, $);

const appLoading = document.querySelector('[data-app-loading]');
const hideAppLoading = () => {
	if (!appLoading) return;
	appLoading.classList.add('is-ready');
};

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', hideAppLoading, { once: true });
} else {
	hideAppLoading();
}
window.addEventListener('load', hideAppLoading, { once: true });
watchLoadingImages();

/**
 * Carga al cambiar de pantalla: los enlaces internos y los filtros muestran el esqueleto de la
 * pantalla que viene; los formularios que guardan, la pantalla de carga con su mensaje.
 * Nunca se queda pegada: se oculta al volver con el botón atrás y como máximo a los 20 s.
 */
(() => {
	if (!appLoading) return;

	document.addEventListener('click', (event) => {
		const link = event.target.closest?.('a[href]');

		if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
		if (link.target && link.target !== '_self') return;
		if (link.hasAttribute('download') || link.hasAttribute('data-export') || link.hasAttribute('data-lightbox') || link.hasAttribute('data-no-loader')) return;

		const url = new URL(link.href, window.location.href);

		if (url.origin !== window.location.origin || !/^https?:$/.test(url.protocol)) return;
		if (url.pathname === window.location.pathname && url.search === window.location.search && url.hash) return;
		if (/\.(svg|png|jpe?g|webp|pdf|csv|xlsx|zip|json|geojson)$/i.test(url.pathname)) return;

		window.setTimeout(() => {
			if (!event.defaultPrevented) showSkeleton(url);
		}, 0);
	});

	const skipsLoader = (form) => form.target === '_blank'
		|| form.hasAttribute('data-no-loader')
		|| /\/export/i.test(form.getAttribute('action') || '');

	// Un segundo clic mientras el formulario ya se está enviando no lo reenvía.
	document.addEventListener('submit', (event) => {
		if (event.target instanceof HTMLFormElement && event.target.dataset.submitting === 'true') {
			event.preventDefault();
			event.stopImmediatePropagation();
		}
	}, true);

	document.addEventListener('submit', (event) => {
		const form = event.target;

		if (!(form instanceof HTMLFormElement) || skipsLoader(form)) return;

		window.setTimeout(() => {
			if (event.defaultPrevented || navigator.onLine === false) return;
			if (form.method === 'get') {
				markSubmitting(form, event.submitter);
				showSkeleton(form.action);
				return;
			}
			startSubmitLoading(form, event.submitter);
		}, 0);
	});
})();

const mobileMenuToggle = document.querySelector('[data-mobile-menu-toggle]');
const mobileMenuBackdrop = document.querySelector('.mobile-menu-backdrop');
const setMobileMenu = (isOpen) => {
	document.body.classList.toggle('mobile-menu-open', isOpen);
	mobileMenuToggle?.setAttribute('aria-expanded', String(isOpen));
	if (mobileMenuBackdrop) mobileMenuBackdrop.hidden = !isOpen;
	if (isOpen) document.querySelector('#app-sidebar .nav-link')?.focus({ preventScroll: true });
};
mobileMenuToggle?.addEventListener('click', () => setMobileMenu(!document.body.classList.contains('mobile-menu-open')));
document.querySelectorAll('[data-mobile-menu-close]').forEach((element) => element.addEventListener('click', () => setMobileMenu(false)));
document.querySelectorAll('#app-sidebar a.nav-link').forEach((link) => link.addEventListener('click', () => setMobileMenu(false)));
document.addEventListener('keydown', (event) => {
	if (event.key === 'Escape' && document.body.classList.contains('mobile-menu-open')) setMobileMenu(false);
});
window.matchMedia('(min-width: 761px)').addEventListener('change', (event) => {
	if (event.matches) setMobileMenu(false);
});

// Botón "volver" de la barra superior: regresa a la pantalla anterior de la app, o al inicio si se entró directo.
document.querySelector('[data-topbar-back]')?.addEventListener('click', (event) => {
	const cameFromApp = document.referrer && new URL(document.referrer).origin === window.location.origin && document.referrer !== window.location.href;
	if (cameFromApp && window.history.length > 1) {
		event.preventDefault();
		window.history.back();
	}
});

// En la lista «Plus», que tiene su propio desplazamiento, deja a la vista el módulo abierto.
const plusList = document.querySelector('[data-nav-plus-list]');
const openPlusLink = plusList?.querySelector('[aria-current]');
if (openPlusLink) plusList.scrollTop = openPlusLink.offsetTop;

// Buscador del menú: filtra los módulos por nombre, sin importar tildes ni mayúsculas.
const navSearch = document.querySelector('[data-nav-search]');
if (navSearch) {
	const normalize = (text) => text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
	const navGroups = [...document.querySelectorAll('#app-sidebar .nav-group')];
	const emptyMessage = document.querySelector('[data-nav-search-empty]');
	navSearch.addEventListener('input', () => {
		const query = normalize(navSearch.value);
		let visibleLinks = 0;
		navGroups.forEach((group) => {
			let visibleInGroup = 0;
			group.querySelectorAll('.nav-link').forEach((link) => {
				const matches = query === '' || normalize(link.textContent).includes(query);
				link.hidden = !matches;
				if (matches) visibleInGroup += 1;
			});
			group.hidden = visibleInGroup === 0;
			visibleLinks += visibleInGroup;
		});
		document.body.classList.toggle('nav-is-searching', query !== '');
		if (emptyMessage) emptyMessage.hidden = visibleLinks > 0;
	});
	navSearch.addEventListener('keydown', (event) => {
		if (event.key !== 'Enter') return;
		event.preventDefault();
		document.querySelector('#app-sidebar .nav-link:not([hidden])')?.click();
	});
}

// En el celular el menú "Más" es una hoja que sube desde abajo: se cierra arrastrándola hacia abajo.
const sheet = document.querySelector('#app-sidebar');
const sheetHandleArea = sheet?.querySelector('[data-sheet-handle]');
if (sheet && sheetHandleArea) {
	let startY = null;
	let dragDistance = 0;
	const dragZone = (event) => event.target.closest('[data-sheet-handle], .brand, .sidebar-close') || sheet.scrollTop <= 0;
	sheet.addEventListener('touchstart', (event) => {
		if (!document.body.classList.contains('mobile-menu-open') || !dragZone(event)) return;
		startY = event.touches[0].clientY;
		dragDistance = 0;
	}, { passive: true });
	sheet.addEventListener('touchmove', (event) => {
		if (startY === null) return;
		dragDistance = Math.max(0, event.touches[0].clientY - startY);
		if (dragDistance > 0 && sheet.scrollTop <= 0) {
			sheet.style.transition = 'none';
			sheet.style.transform = `translateY(${dragDistance}px)`;
		}
	}, { passive: true });
	sheet.addEventListener('touchend', () => {
		if (startY === null) return;
		sheet.style.transition = '';
		sheet.style.transform = '';
		if (dragDistance > 90) setMobileMenu(false);
		startY = null;
	});
}

let deferredInstallPrompt = null;
const installButtons = document.querySelectorAll('[data-pwa-install]');
const isIos = /iphone|ipad|ipod/i.test(navigator.userAgent)
	|| (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
const isStandalone = window.matchMedia('(display-mode: standalone)').matches
	|| navigator.standalone === true;

if (isStandalone) {
	installButtons.forEach((button) => button.hidden = true);
}

const themePreference = document.querySelector('[data-theme-preference]');
const themeChoices = document.querySelectorAll('[data-theme-choice]');
const systemTheme = window.matchMedia('(prefers-color-scheme: dark)');
const applyTheme = (preference) => {
	const isDark = preference === 'dark' || (preference === 'system' && systemTheme.matches);
	document.documentElement.dataset.theme = isDark ? 'dark' : 'light';
	document.body?.setAttribute('data-theme', isDark ? 'dark' : 'light');
	document.documentElement.dataset.themePreference = preference;
	if (themePreference) themePreference.value = preference;
	themeChoices.forEach((choice) => choice.classList.toggle('is-selected', choice.dataset.themeChoice === preference));
	const themeColor = document.querySelector('meta[name="theme-color"]');
	if (themeColor) themeColor.content = isDark ? '#000000' : '#183d32';
};

const storedTheme = localStorage.getItem('rincon-ganadero-theme');
applyTheme(['light', 'dark', 'system'].includes(storedTheme) ? storedTheme : 'light');
themePreference?.addEventListener('change', () => {
	const preference = themePreference.value;
	localStorage.setItem('rincon-ganadero-theme', preference);
	applyTheme(preference);
});
themeChoices.forEach((choice) => choice.addEventListener('click', () => {
		const preference = choice.dataset.themeChoice === 'dark' ? 'dark' : 'light';
		localStorage.setItem('rincon-ganadero-theme', preference);
		applyTheme(preference);
}));
systemTheme.addEventListener?.('change', () => {
	if ((localStorage.getItem('rincon-ganadero-theme') || 'system') === 'system') applyTheme('system');
});

const MAP_PIN_ICONS = { farm: '🏠', paddock: '🌱', water_point: '💧', corral: '🐄', salt_lick: '🧂', gate: '🚪', other: '📍', new: '➕' };

const createMapPin = (type) => window.L.divIcon({
	className: `map-pin map-pin-${type}`,
	html: `<span aria-hidden="true">${MAP_PIN_ICONS[type] || MAP_PIN_ICONS.other}</span>`,
	iconSize: [36, 36],
	iconAnchor: [18, 34],
	popupAnchor: [0, -30],
});

const mapPopup = (title, detail) => {
	const popup = document.createElement('div');
	const name = document.createElement('strong');
	name.textContent = title || 'Punto';
	popup.append(name);
	if (detail) popup.append(document.createElement('br'), document.createTextNode(detail));
	return popup;
};

const parseMapFeatures = (element) => {
	try {
		const features = JSON.parse(element.dataset.mapFeatures || '[]');
		return Array.isArray(features) ? features.filter((feature) => Number.isFinite(Number(feature.lat)) && Number.isFinite(Number(feature.lng))) : [];
	} catch {
		return [];
	}
};

const initializeFarmMaps = () => {
	if (!window.L) return;
	document.querySelectorAll('[data-farm-map]').forEach((element) => {
		if (element.dataset.mapReady === 'true') return;
		element.dataset.mapReady = 'true';
		const picker = element.dataset.mapMode === 'picker';
		const latitudeInput = document.querySelector(element.dataset.latInput || (picker ? '[data-farm-latitude]' : '[data-map-none]'));
		const longitudeInput = document.querySelector(element.dataset.lngInput || (picker ? '[data-farm-longitude]' : '[data-map-none]'));
		const canPick = Boolean(latitudeInput && longitudeInput);
		const features = parseMapFeatures(element);
		const startLatitude = Number(picker && latitudeInput?.value ? latitudeInput.value : element.dataset.lat) || Number(element.dataset.defaultLat) || 4.5709;
		const startLongitude = Number(picker && longitudeInput?.value ? longitudeInput.value : element.dataset.lng) || Number(element.dataset.defaultLng) || -74.2973;
		const hasStart = Boolean((picker && latitudeInput?.value) || element.dataset.lat);
		const map = window.L.map(element, { scrollWheelZoom: false }).setView([startLatitude, startLongitude], hasStart ? Number(element.dataset.zoom || 14) : 5);
		const streets = window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '&copy; colaboradores de OpenStreetMap', maxZoom: 19 });
		const terrain = window.L.tileLayer('https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png', { attribution: 'Mapa: &copy; OpenTopoMap (CC-BY-SA) · Datos: &copy; OpenStreetMap', maxZoom: 17 });
		streets.addTo(map);
		window.L.control.layers({ Mapa: streets, Relieve: terrain }, {}, { position: 'topright' }).addTo(map);
		map.on('focus', () => map.scrollWheelZoom.enable());
		map.on('blur', () => map.scrollWheelZoom.disable());

		const bounds = [];
		features.forEach((feature) => {
			const point = [Number(feature.lat), Number(feature.lng)];
			bounds.push(point);
			window.L.marker(point, { icon: createMapPin(feature.type), title: feature.name || '' })
				.addTo(map)
				.bindPopup(mapPopup(feature.name, feature.detail));
		});

		let marker = null;
		const setLocation = (lat, lng, { pan = false } = {}) => {
			if (!marker) {
				marker = window.L.marker([lat, lng], { icon: createMapPin(picker ? element.dataset.pinType || 'farm' : 'new'), draggable: canPick }).addTo(map);
				marker.on('dragend', () => {
					const position = marker.getLatLng();
					setLocation(position.lat, position.lng);
				});
			}
			marker.setLatLng([lat, lng]);
			if (pan) map.setView([lat, lng], Math.max(map.getZoom(), 14));
			if (!canPick) return;
			latitudeInput.value = lat.toFixed(7);
			longitudeInput.value = lng.toFixed(7);
			[latitudeInput, longitudeInput].forEach((input) => input.dispatchEvent(new Event('input', { bubbles: true })));
		};

		if (picker && latitudeInput?.value && longitudeInput?.value) setLocation(startLatitude, startLongitude);
		if (!picker && !features.length && element.dataset.lat) {
			window.L.marker([startLatitude, startLongitude], { icon: createMapPin('farm') }).addTo(map)
				.bindPopup(mapPopup(element.dataset.farmName || 'Finca', element.dataset.farmCode || '')).openPopup();
		}
		if (features.length > 1 && !(picker && latitudeInput?.value)) map.fitBounds(bounds, { padding: [36, 36], maxZoom: 16 });

		if (canPick) {
			map.on('click', (event) => setLocation(event.latlng.lat, event.latlng.lng));
			[latitudeInput, longitudeInput].forEach((input) => input.addEventListener('change', () => {
				const lat = Number(latitudeInput.value);
				const lng = Number(longitudeInput.value);
				if (latitudeInput.value !== '' && longitudeInput.value !== '' && Number.isFinite(lat) && Number.isFinite(lng)) setLocation(lat, lng, { pan: true });
			}));
			element.addEventListener('map:locate', (event) => setLocation(event.detail.lat, event.detail.lng, { pan: true }));
		}
		setTimeout(() => map.invalidateSize(), 100);
	});
};

initializeFarmMaps();

const smartMapRoot = document.querySelector('[data-smart-map]');
if (smartMapRoot) {
	import('./farm-map').then(({ initializeSmartMap }) => initializeSmartMap(smartMapRoot));
}

const fieldAppRoot = document.querySelector('[data-field-app]');

if (fieldAppRoot) {
	import('./offline/field-app').then(({ initializeFieldApp }) => initializeFieldApp(fieldAppRoot));
}

document.querySelectorAll('[data-geo-search]').forEach((container) => {
	const input = container.querySelector('[data-geo-query]');
	const button = container.querySelector('[data-geo-submit]');
	const results = container.querySelector('[data-geo-results]');
	const status = container.querySelector('[data-geo-status]');
	const map = document.querySelector(container.dataset.geoMap || '[data-farm-map]');
	if (!input || !button || !results) return;

	const composedAddress = () => ['#address', '#municipality', '#province']
		.map((selector) => document.querySelector(selector)?.value?.trim())
		.filter(Boolean)
		.concat('Colombia')
		.join(', ');

	const showStatus = (message) => {
		if (status) status.textContent = message;
	};

	const search = async () => {
		const query = input.value.trim() || composedAddress();
		if (query.replace(/,?\s*Colombia$/, '').length < 3) {
			showStatus('Escribe una dirección, vereda o municipio para buscar.');
			input.focus();
			return;
		}
		button.disabled = true;
		showStatus('Buscando…');
		results.replaceChildren();
		results.hidden = true;
		try {
			const response = await fetch(`${container.dataset.geoUrl}?${new URLSearchParams({ q: query })}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
			const payload = await response.json().catch(() => ({}));
			if (!response.ok) throw new Error(payload.message || 'No fue posible buscar la dirección.');
			const places = payload.results || [];
			if (!places.length) {
				showStatus('No encontramos ese lugar. Prueba con el municipio y el departamento, o marca el punto en el mapa.');
				return;
			}
			showStatus(`${places.length} ${places.length === 1 ? 'resultado' : 'resultados'}: elige el correcto.`);
			places.forEach((place) => {
				const item = document.createElement('li');
				const option = document.createElement('button');
				option.type = 'button';
				option.className = 'geo-search-result';
				option.textContent = place.label;
				option.addEventListener('click', () => {
					map?.dispatchEvent(new CustomEvent('map:locate', { detail: { lat: Number(place.latitude), lng: Number(place.longitude) } }));
					results.hidden = true;
					showStatus('Ubicación aplicada. Ajusta el marcador en el mapa si hace falta.');
				});
				item.append(option);
				results.append(item);
			});
			results.hidden = false;
		} catch (error) {
			showStatus(error instanceof TypeError ? 'No hay conexión con el servidor. Revisa tu internet e inténtalo de nuevo.' : (error.message || 'No fue posible buscar la dirección.'));
		} finally {
			button.disabled = false;
		}
	};

	button.addEventListener('click', search);
	input.addEventListener('keydown', (event) => {
		if (event.key !== 'Enter') return;
		event.preventDefault();
		search();
	});
});

window.addEventListener('beforeinstallprompt', (event) => {
	event.preventDefault();
	deferredInstallPrompt = event;
});

window.addEventListener('appinstalled', () => {
	deferredInstallPrompt = null;
	installButtons.forEach((button) => button.hidden = true);
});

installButtons.forEach((button) => {
	button.addEventListener('click', async () => {
		if (deferredInstallPrompt) {
			deferredInstallPrompt.prompt();
			await deferredInstallPrompt.userChoice;
			deferredInstallPrompt = null;
			return;
		}

		const guideUrl = document.querySelector('meta[name="install-guide-url"]')?.content;
		if (guideUrl) {
			const guide = document.querySelector('[data-install-guide]');
			if (guide) {
				guide.scrollIntoView({ behavior: 'smooth', block: 'start' });
			} else {
				window.location.href = guideUrl;
			}
			return;
		}

		const instructions = isIos
			? 'En Safari, toca Compartir y luego “Añadir a pantalla de inicio”.'
			: /android/i.test(navigator.userAgent)
				? 'Abre el menú de Chrome y selecciona “Instalar aplicación” o “Añadir a pantalla de inicio”.'
				: 'Abre el menú de instalación de tu navegador y selecciona “Instalar aplicación” o “Añadir a pantalla de inicio”.';

		Swal.fire({
			icon: 'info',
			title: 'Instala Rincón Ganadero',
			text: instructions,
			confirmButtonColor: '#183d32',
		});
	});
});

if ('serviceWorker' in navigator && window.isSecureContext) {
	window.addEventListener('load', () => {
		const manifestLink = document.querySelector('link[rel="manifest"]');
		const serviceWorkerUrl = manifestLink
			? new URL('service-worker.js', manifestLink.href)
			: null;

		if (!serviceWorkerUrl) {
			return;
		}

		navigator.serviceWorker.register(serviceWorkerUrl).catch((error) => {
			console.error('No fue posible registrar el service worker de Rincón Ganadero.', error);
		});
	});
}

const initializeSearchSelects = (root = document) => {
	root.querySelectorAll('select').forEach((select) => {
		if (select.matches('[data-no-select2]') || $(select).hasClass('select2-hidden-accessible')) {
			return;
		}

		const firstOption = select.options[0];
		const placeholder = select.dataset.placeholder || (
			firstOption?.value === '' ? firstOption.textContent.trim() : ''
		);

		// One faulty select must never stop the rest of app.js (scanner, menus, offline mode…).
		try {
			$(select).select2({
				width: '100%',
				placeholder,
				allowClear: select.dataset.allowClear === 'true' || firstOption?.value === '',
				minimumResultsForSearch: 0,
				dropdownAutoWidth: true,
			});
		} catch (error) {
			console.error('No se pudo mejorar el selector.', select, error);
		}
	});
};

initializeSearchSelects();

// Pesar con cinta: el script de la página usa eventos nativos y select2 solo avisa con jQuery.
$('[data-tape-animal]').on('select2:select select2:clear', (event) => event.target.dispatchEvent(new CustomEvent('animal-picked')));
$('[data-tape-animal]').on('open-animal-picker', (event) => $(event.target).select2('open'));

// Voice dictation for long text fields. The textarea remains fully editable so
// browsers without SpeechRecognition still have the manual input fallback.
const speechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
const initializeVoiceInputs = (root = document) => {
	root.querySelectorAll('textarea').forEach((textarea) => {
		if (textarea.dataset.voiceReady === 'true') return;
		textarea.dataset.voiceReady = 'true';

		const wrapper = document.createElement('div');
		wrapper.className = 'voice-input-wrapper';
		textarea.parentNode.insertBefore(wrapper, textarea);
		wrapper.appendChild(textarea);

		const button = document.createElement('button');
		button.type = 'button';
		button.className = 'voice-input-button';
		button.dataset.voiceDictation = 'true';
		button.setAttribute('aria-label', 'Dictar texto');
		button.innerHTML = '<span aria-hidden="true">🎙</span>';

		const status = document.createElement('span');
		status.className = 'voice-input-status';
		status.dataset.voiceStatus = 'true';
		status.setAttribute('role', 'status');
		status.setAttribute('aria-live', 'polite');
		wrapper.append(button, status);

		if (!speechRecognition) {
			button.hidden = true;
			status.textContent = 'Dictado no disponible en este navegador; escribe manualmente.';
			return;
		}

		let recognition = null;
		let listening = false;
		let baseValue = '';
		button.addEventListener('click', () => {
			if (listening) {
				recognition?.stop();
				return;
			}

			recognition = new speechRecognition();
			recognition.lang = document.documentElement.lang || 'es-CO';
			recognition.continuous = false;
			recognition.interimResults = true;
			baseValue = textarea.value.trim();
			recognition.onstart = () => {
				listening = true;
				button.classList.add('is-listening');
				button.setAttribute('aria-label', 'Detener dictado');
				status.textContent = 'Escuchando…';
			};
			recognition.onresult = (event) => {
				const transcript = Array.from(event.results)
					.map((result) => result[0]?.transcript || '')
					.join(' ').trim();
				textarea.value = [baseValue, transcript].filter(Boolean).join(baseValue && transcript ? ' ' : '');
				textarea.dispatchEvent(new Event('input', { bubbles: true }));
			};
			recognition.onerror = (event) => {
				status.textContent = event.error === 'not-allowed'
					? 'Permiso de micrófono denegado; puedes escribir manualmente.'
					: 'No fue posible reconocer la voz; inténtalo de nuevo o escribe manualmente.';
			};
			recognition.onend = () => {
				listening = false;
				button.classList.remove('is-listening');
				button.setAttribute('aria-label', 'Dictar texto');
				if (!status.textContent || status.textContent === 'Escuchando…') status.textContent = 'Dictado listo.';
			};
			recognition.start();
		});
	});
};

initializeVoiceInputs();
window.RinconGanaderoVoice = { initialize: initializeVoiceInputs, supported: Boolean(speechRecognition) };


const pushToggle = document.querySelector('[data-push-toggle]');
const pushStatus = document.querySelector('[data-push-status]');
const pushLabel = document.querySelector('[data-push-label]');
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
const urlBase64ToUint8Array = (value) => {
	const base64 = (value + '='.repeat((4 - (value.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');

	return Uint8Array.from(atob(base64), (char) => char.charCodeAt(0));
};

const setPushState = (state, message) => {
	if (!pushToggle) return;
	const isOn = state === 'on';
	pushToggle.setAttribute('aria-checked', isOn ? 'true' : 'false');
	pushToggle.classList.toggle('is-on', isOn);
	pushToggle.classList.toggle('is-busy', state === 'busy');
	pushToggle.disabled = state === 'busy' || state === 'unsupported';
	if (pushLabel) pushLabel.textContent = isOn ? 'Avisos activos en este dispositivo' : 'Activar avisos en este dispositivo';
	if (pushStatus && message) pushStatus.textContent = message;
};

const sendPushSubscription = async (method, body) => {
	const response = await fetch('/notifications/push-subscriptions', {
		method,
		headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, Accept: 'application/json' },
		body: JSON.stringify(body),
	});
	if (!response.ok) throw new Error('server');
};

if (pushToggle) {
	const pushSupported = 'Notification' in window && 'serviceWorker' in navigator && 'PushManager' in window;

	if (!pushSupported) {
		setPushState('unsupported', 'Este navegador no admite avisos. En iPhone, primero instala la app en la pantalla de inicio.');
	} else if (Notification.permission === 'denied') {
		setPushState('off', 'Bloqueaste los avisos para este sitio. Actívalos desde el candado de la barra de direcciones.');
	} else {
		navigator.serviceWorker.ready
			.then((registration) => registration.pushManager.getSubscription())
			.then((subscription) => {
				if (subscription && Notification.permission === 'granted') {
					setPushState('on', 'Este dispositivo recibirá los recordatorios programados.');
				}
			})
			.catch(() => {});
	}

	pushToggle.addEventListener('click', async () => {
		const wasOn = pushToggle.getAttribute('aria-checked') === 'true';
		setPushState('busy');

		try {
			const registration = await navigator.serviceWorker.ready;

			if (wasOn) {
				const subscription = await registration.pushManager.getSubscription();
				if (subscription) {
					await sendPushSubscription('DELETE', { endpoint: subscription.endpoint }).catch(() => {});
					await subscription.unsubscribe();
				}
				setPushState('off', 'Ya no recibirás avisos en este dispositivo. Los seguirás viendo en esta página.');
				return;
			}

			if (Notification.permission !== 'granted') {
				const permission = await Notification.requestPermission();
				if (permission !== 'granted') throw new Error('permission-denied');
			}

			const publicKey = pushToggle.dataset.pushPublicKey;
			if (!publicKey) {
				setPushState('off', 'Permiso concedido, pero falta configurar las llaves VAPID en el servidor.');
				return;
			}

			const subscription = await registration.pushManager.getSubscription()
				|| await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlBase64ToUint8Array(publicKey) });
			const payload = subscription.toJSON();
			await sendPushSubscription('POST', { endpoint: payload.endpoint, keys: payload.keys, contentEncoding: 'aes128gcm' });
			setPushState('on', '¡Listo! Este dispositivo recibirá los recordatorios programados.');
		} catch (error) {
			const message = error.message === 'permission-denied'
				? 'Permiso denegado. Puedes activarlo desde la configuración del navegador.'
				: 'No fue posible registrar este dispositivo. Intenta de nuevo.';
			setPushState(wasOn ? 'on' : 'off', message);
		}
	});
}

const notificationFilterButtons = document.querySelectorAll('[data-nt-filter]');
notificationFilterButtons.forEach((button) => {
	button.addEventListener('click', () => {
		const onlyNew = button.dataset.ntFilter === 'new';
		notificationFilterButtons.forEach((item) => item.classList.toggle('is-active', item === button));
		document.querySelectorAll('[data-nt-item]').forEach((item) => {
			item.hidden = onlyNew && item.dataset.ntNew !== '1';
		});
		document.querySelectorAll('[data-nt-group]').forEach((group) => {
			group.hidden = !group.querySelector('[data-nt-item]:not([hidden])');
		});
		const emptyMessage = document.querySelector('[data-nt-filter-empty]');
		if (emptyMessage) emptyMessage.hidden = Boolean(document.querySelector('[data-nt-item]:not([hidden])'));
	});
});

const notificationPreferences = document.querySelector('[data-nt-preferences]');
if (notificationPreferences) {
	const master = notificationPreferences.querySelector('[data-nt-master]');
	const dependent = notificationPreferences.querySelector('[data-nt-dependent]');
	const categoryInputs = notificationPreferences.querySelectorAll('[data-nt-category]');
	const noneHint = notificationPreferences.querySelector('[data-nt-none-hint]');
	const syncPreferences = () => {
		dependent?.classList.toggle('is-disabled', !master?.checked);
		if (noneHint) noneHint.hidden = [...categoryInputs].some((input) => input.checked);
	};

	notificationPreferences.querySelectorAll('[data-nt-select]').forEach((button) => {
		button.addEventListener('click', () => {
			categoryInputs.forEach((input) => { input.checked = button.dataset.ntSelect === 'all'; });
			syncPreferences();
		});
	});
	master?.addEventListener('change', syncPreferences);
	categoryInputs.forEach((input) => input.addEventListener('change', syncPreferences));
	syncPreferences();
}

const scanQrButton = document.querySelector('[data-qr-scan-open]');
const scanQrPhotoInput = document.querySelector('[data-qr-photo-input]');
const scanQrPhotoButton = document.querySelector('[data-qr-photo-open]');
const scannerPanel = document.querySelector('[data-qr-scanner]');
const scannerVideo = document.querySelector('[data-qr-video]');
const scannerStatus = document.querySelector('[data-qr-scanner-status]');
const qrLookupForm = document.querySelector('.animal-lookup-form');
let qrScannerControls = null;
let qrScannerActive = false;
let qrReaderPromise = null;

const loadQrReader = () => {
	qrReaderPromise ??= import('@zxing/browser').then(({ BrowserQRCodeReader }) => new BrowserQRCodeReader(undefined, { delayBetweenScanAttempts: 150 }));

	return qrReaderPromise;
};

/**
 * Accepts the URL printed on the animal QR (any host or base path, e.g. /HatoSoft/public/animals/qr/CODE)
 * or the bare 16 character code, and returns the normalized code.
 */
const extractAnimalQrCode = (text) => {
	const value = String(text || '').trim();
	const fromUrl = value.match(/\/animals\/qr\/([A-Za-z0-9]{16})(?:[/?#]|$)/);

	if (fromUrl) return fromUrl[1].toUpperCase();
	if (/^[A-Za-z0-9]{16}$/.test(value)) return value.toUpperCase();

	return null;
};

const setScannerStatus = (message, tone = 'info') => {
	if (!scannerStatus) return;
	scannerStatus.textContent = message;
	scannerStatus.dataset.tone = tone;
};

const openAnimalFromQr = (text) => {
	const code = extractAnimalQrCode(text);

	if (!code) {
		setScannerStatus('Este código QR no corresponde a un animal de Rincón Ganadero.', 'error');

		return false;
	}

	setScannerStatus('Código leído. Buscando el animal…', 'success');
	navigator.vibrate?.(80);
	const lookupUrl = new URL(qrLookupForm?.action || 'animals/lookup', window.location.href);
	lookupUrl.searchParams.set('code', code);
	window.location.assign(lookupUrl.href);

	return true;
};

const stopQrScanner = () => {
	qrScannerActive = false;
	qrScannerControls?.stop();
	qrScannerControls = null;
	if (scannerVideo) {
		scannerVideo.srcObject?.getTracks?.().forEach((track) => track.stop());
		scannerVideo.srcObject = null;
	}
	if (scanQrButton) scanQrButton.disabled = false;
};

const cameraErrorMessage = (error) => {
	if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) return 'Este navegador no permite la cámara en vivo en esta conexión. Toma una foto del código QR y se buscará el animal automáticamente.';

	switch (error?.name) {
		case 'NotAllowedError':
		case 'SecurityError':
			return 'Permiso de cámara denegado. Actívalo en la configuración del navegador (ícono del candado) o toma una foto del código.';
		case 'NotFoundError':
		case 'OverconstrainedError':
			return 'No se encontró una cámara en este dispositivo. Escribe el código o toma una foto del QR.';
		case 'NotReadableError':
		case 'AbortError':
			return 'La cámara está siendo usada por otra aplicación. Ciérrala e inténtalo de nuevo.';
		default:
			return 'No se pudo abrir la cámara en vivo. Toma una foto del código QR o escribe el código.';
	}
};

document.querySelector('[data-qr-scan-close]')?.addEventListener('click', () => {
	stopQrScanner();
	if (scannerPanel) scannerPanel.hidden = true;
});

scanQrButton?.addEventListener('click', async () => {
	if (!scannerPanel || !scannerVideo || !scannerStatus) return;
	scannerPanel.hidden = false;
	scannerVideo.hidden = false;
	if (scanQrPhotoButton) scanQrPhotoButton.hidden = true;

	// Without live camera (e.g. http on the local network) open the phone camera directly to take a photo.
	if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
		scannerVideo.hidden = true;
		setScannerStatus('Toma una foto del código QR; el animal se buscará automáticamente.');
		if (scanQrPhotoButton) scanQrPhotoButton.hidden = false;
		scanQrPhotoInput?.click();

		return;
	}

	scanQrButton.disabled = true;

	qrScannerActive = true;
	setScannerStatus('Solicitando acceso a la cámara…');

	try {
		const reader = await loadQrReader();
		if (!qrScannerActive) return;

		const onDecode = (result) => {
			if (!qrScannerActive || !result) return;
			if (openAnimalFromQr(result.getText())) stopQrScanner();
		};

		try {
			qrScannerControls = await reader.decodeFromConstraints({ audio: false, video: { facingMode: { ideal: 'environment' } } }, scannerVideo, onDecode);
		} catch (error) {
			if (error?.name !== 'OverconstrainedError') throw error;
			qrScannerControls = await reader.decodeFromConstraints({ audio: false, video: true }, scannerVideo, onDecode);
		}

		if (!qrScannerActive) {
			stopQrScanner();

			return;
		}

		setScannerStatus('Apunta la cámara al código QR del animal.');
		scannerPanel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
	} catch (error) {
		console.error('No fue posible iniciar el escáner QR.', error);
		stopQrScanner();
		scannerVideo.hidden = true;
		setScannerStatus(cameraErrorMessage(error), 'error');
		if (scanQrPhotoButton && error?.name !== 'NotFoundError') scanQrPhotoButton.hidden = false;
	}
});

scanQrPhotoButton?.addEventListener('click', () => scanQrPhotoInput?.click());

scanQrPhotoInput?.addEventListener('change', async () => {
	const file = scanQrPhotoInput.files?.[0];
	if (!file) return;

	stopQrScanner();
	if (scannerPanel) scannerPanel.hidden = false;
	if (scannerVideo) scannerVideo.hidden = true;
	setScannerStatus('Leyendo el código de la foto…');
	const imageUrl = URL.createObjectURL(file);

	try {
		const reader = await loadQrReader();
		const result = await reader.decodeFromImageUrl(imageUrl);
		if (!openAnimalFromQr(result.getText()) && scanQrPhotoButton) scanQrPhotoButton.hidden = false;
	} catch {
		setScannerStatus('No se encontró un código QR en la foto. Tómala más cerca, con buena luz y el código completo.', 'error');
		if (scanQrPhotoButton) scanQrPhotoButton.hidden = false;
	} finally {
		URL.revokeObjectURL(imageUrl);
		scanQrPhotoInput.value = '';
	}
});

qrLookupForm?.addEventListener('submit', (event) => {
	const input = qrLookupForm.querySelector('[name="code"]');
	const code = extractAnimalQrCode(input?.value);

	if (input && code) input.value = code;
	if (!code && input?.value) {
		event.preventDefault();
		Swal.fire({ icon: 'warning', title: 'Código no válido', text: 'Escribe los 16 caracteres del código o pega la dirección del QR.', confirmButtonColor: '#183d32' });
	}
}, true);

window.addEventListener('pagehide', stopQrScanner);

const importFile = document.querySelector('#animal-import-file');

importFile?.addEventListener('change', () => {
	const fileName = document.querySelector('[data-import-file-name]');

	if (fileName) {
		fileName.textContent = importFile.files?.[0]?.name || 'Sin archivo seleccionado';
	}
});

const authMethodSelect = document.querySelector('[data-auth-method-select]');
const passwordField = document.querySelector('#password');

const syncInvitationFields = () => {
	const isInvitation = authMethodSelect?.value === 'invitation';
	document.querySelectorAll('[data-hide-on-invitation]').forEach((field) => { field.hidden = isInvitation; });
	document.querySelectorAll('[data-show-on-invitation]').forEach((field) => { field.hidden = ! isInvitation; });
};
syncInvitationFields();
$(authMethodSelect).on('change', syncInvitationFields);

authMethodSelect?.addEventListener('change', () => {
	const userForm = authMethodSelect.closest('form');
	const accountStatusSelect = userForm?.querySelector('[data-account-status-select]');

	if (passwordField && userForm) {
		passwordField.required = authMethodSelect.value === 'password'
			&& (userForm.matches('[data-user-creation]') || userForm.dataset.passwordSet === 'false');
	}

	if (
		accountStatusSelect
		&& (userForm?.matches('[data-user-creation]') || userForm?.dataset.googleLinked === 'false')
	) {
		accountStatusSelect.value = authMethodSelect.value === 'google' ? 'pending' : 'active';
		$(accountStatusSelect).trigger('change.select2');
	}
});

document.querySelectorAll('[data-export]').forEach((link) => {
	link.addEventListener('click', () => {
		Swal.fire({
			toast: true,
			position: 'top-end',
			icon: 'info',
			title: 'Preparando la descarga.',
			showConfirmButton: false,
			timer: 3000,
			timerProgressBar: true,
		});
	});
});

/**
 * Selects dependientes (especie → raza, departamento → municipio).
 * El hijo usa data-depends-on="#padre" y cada opción data-parent con el valor del padre.
 * Queda vacío y deshabilitado hasta elegir el padre; si el padre cambia, se limpia.
 */
const initializeDependentSelects = (root = document) => {
	root.querySelectorAll('select[data-depends-on]').forEach((child) => {
		const parent = document.querySelector(child.dataset.dependsOn);
		if (!parent || child.dataset.dependentReady === 'true') return;
		child.dataset.dependentReady = 'true';

		const allOptions = Array.from(child.options, (option) => option.cloneNode(true));
		const placeholder = allOptions.find((option) => option.value === '') || new Option('', '');
		const placeholderText = placeholder.textContent;
		const searchPlaceholder = child.dataset.placeholder || placeholderText;
		const emptyText = child.dataset.emptyText || placeholderText;

		const render = (keepValue) => {
			const parentValue = parent.value;
			const currentValue = keepValue ? child.value : '';
			const options = parentValue
				? allOptions.filter((option) => option.value !== '' && option.dataset.parent === parentValue)
				: [];
			const first = placeholder.cloneNode(true);
			first.textContent = parentValue ? placeholderText : emptyText;

			child.replaceChildren(first, ...options.map((option) => option.cloneNode(true)));
			child.value = options.some((option) => option.value === currentValue) ? currentValue : '';
			child.disabled = !parentValue;

			if ($(child).hasClass('select2-hidden-accessible')) {
				child.dataset.placeholder = parentValue ? searchPlaceholder : emptyText;
				$(child).select2('destroy');
				initializeSearchSelects(child.parentElement);
			}

			$(child).trigger('change');
		};

		// jQuery recibe tanto el change nativo como el que dispara select2.
		$(parent).on('change', () => render(false));
		render(true);
	});
};

initializeDependentSelects();

// Madre y padre: solo animales de la especie elegida (opciones sin especie siempre visibles).
const speciesSelect = document.querySelector('[data-species-select]');

if (speciesSelect) {
	const relatedSelects = document.querySelectorAll('[data-species-options]');
	const originalOptions = new Map(Array.from(relatedSelects, (select) => [
		select,
		Array.from(select.options, (option) => option.cloneNode(true)),
	]));

	const filterOptions = () => {
		relatedSelects.forEach((select) => {
			const selectedValue = select.value;
			const options = originalOptions.get(select).filter((option) => (
				!option.dataset.species || option.dataset.species === speciesSelect.value
			));
			const selectedOption = options.find((option) => option.value === selectedValue);

			select.replaceChildren(...options.map((option) => option.cloneNode(true)));
			select.value = selectedOption ? selectedValue : '';

			$(select).trigger('change');
		});
	};

	$(speciesSelect).on('change', filterOptions);
	filterOptions();
}

document.querySelectorAll('form').forEach((form) => {
	// getAttribute: un campo llamado "method" (p. ej. medio de pago) taparía la propiedad form.method.
	if ((form.getAttribute('method') ?? 'get').toLowerCase() === 'get') {
		return;
	}

	form.noValidate = true;
	form.addEventListener('submit', (event) => {
		const invalidFields = Array.from(form.querySelectorAll(':invalid'))
			.filter((field) => !field.disabled && !field.closest('[hidden]'));

		if (invalidFields.length === 0) {
			return;
		}

		event.preventDefault();
		const messages = invalidFields.map((field) => {
			const label = (field.id && document.querySelector(`label[for="${CSS.escape(field.id)}"]`))
				?.textContent.trim()
				|| field.name.replaceAll('_', ' ');

			return field.validity.valueMissing
				? `Completa el campo obligatorio: ${label}`
				: `Revisa el formato o valor del campo: ${label}`;
		});

		Swal.fire({
			icon: 'warning',
			title: 'Revisa el formulario',
			text: messages.join('\n'),
			confirmButtonColor: '#183d32',
		}).then(() => {
			const invalidField = invalidFields[0];
			invalidField.focus();

			if ($(invalidField).hasClass('select2-hidden-accessible')) {
				$(invalidField).select2('open');
			}
		});
	});

	if (!form.matches('[data-confirm]')) {
		return;
	}

	form.addEventListener('submit', (event) => {
		if (event.defaultPrevented) {
			return;
		}

		if (form.dataset.confirmed === 'true') {
			return;
		}

		event.preventDefault();

		Swal.fire({
			icon: 'warning',
			text: form.dataset.confirm,
			showCancelButton: true,
			confirmButtonText: 'Sí, continuar',
			cancelButtonText: 'Cancelar',
			confirmButtonColor: '#183d32',
		}).then((result) => {
			if (result.isConfirmed) {
				form.dataset.confirmed = 'true';
				form.requestSubmit(event.submitter || undefined);
			}
		});
	});

	form.addEventListener('submit', () => {
		if (form.dataset.confirmed === 'true') {
			form.dataset.confirmed = 'submitted';
		}
	});
});

document.querySelectorAll('[data-swal-toast]').forEach((element) => {
	Swal.fire({
		toast: true,
		position: 'top-end',
		icon: 'success',
		title: element.dataset.swalToast,
		showConfirmButton: false,
		timer: 3500,
		timerProgressBar: true,
	});
});

const validationErrors = Array.from(document.querySelectorAll('[data-validation-error]'))
	.map((element) => element.textContent.trim())
	.filter(Boolean);
const operationError = document.querySelector('[data-swal-error]')?.dataset.swalError;

if (operationError || validationErrors.length > 0) {
	Swal.fire({
		icon: 'error',
		title: operationError ? 'No se pudo completar' : 'Revisa el formulario',
		text: [operationError, ...validationErrors].filter(Boolean).join('\n'),
		confirmButtonColor: '#183d32',
	});
}

/**
 * Reduce fotos grandes en el navegador antes de subirlas (máx. 2400 px, JPEG 0,86)
 * para que la carga sea rápida sin perder nitidez. Si algo falla se usa el original.
 */
const compressImageFile = async (file, maxDimension = 2400, quality = 0.86) => {
	if (!file.type.startsWith('image/') || file.size < 600 * 1024 || typeof createImageBitmap !== 'function') {
		return file;
	}

	try {
		const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
		const scale = Math.min(1, maxDimension / Math.max(bitmap.width, bitmap.height));
		const canvas = document.createElement('canvas');
		canvas.width = Math.round(bitmap.width * scale);
		canvas.height = Math.round(bitmap.height * scale);
		const context = canvas.getContext('2d');
		context.imageSmoothingQuality = 'high';
		context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
		bitmap.close?.();

		const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));

		if (!blob || blob.size >= file.size) {
			return file;
		}

		return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
	} catch {
		return file;
	}
};

const replaceInputFiles = (input, files) => {
	if (typeof DataTransfer !== 'function') {
		return;
	}

	const transfer = new DataTransfer();
	files.forEach((file) => transfer.items.add(file));
	input.files = transfer.files;
};

const isAllowedImage = (file) => {
	const extension = file.name.split('.').pop()?.toLowerCase();

	return ['jpg', 'jpeg', 'png', 'webp'].includes(extension)
		&& (file.type === '' || ['image/jpeg', 'image/png', 'image/webp'].includes(file.type));
};

document.querySelectorAll('[data-image-input]').forEach((input) => {
	const upload = input.closest('[data-image-upload]');
	const preview = upload?.querySelector('[data-image-preview]');
	const placeholder = upload?.querySelector('[data-image-placeholder]');
	const clearButton = upload?.querySelector('[data-clear-image]');
	const progress = upload?.querySelector('[data-upload-progress]');
	let previewUrl = null;

	const clearSelection = () => {
		input.value = '';

		if (previewUrl) {
			URL.revokeObjectURL(previewUrl);
			previewUrl = null;
		}

		preview.src = preview.dataset.existingSrc || '';
		preview.hidden = !preview.dataset.existingSrc;
		placeholder.hidden = Boolean(preview.dataset.existingSrc);
		clearButton.hidden = true;
		progress.hidden = true;
		progress.classList.remove('is-loading');
	};

	preview.addEventListener('load', () => {
		if (!previewUrl || preview.currentSrc !== previewUrl) {
			return;
		}

		Swal.fire({
			toast: true,
			position: 'top-end',
			icon: 'success',
			title: 'Vista previa lista',
			text: 'Guarda el formulario para aplicar la imagen.',
			showConfirmButton: false,
			timer: 3000,
		});
	});

	preview.addEventListener('error', () => {
		if (!previewUrl || preview.currentSrc !== previewUrl) {
			return;
		}

		clearSelection();
		Swal.fire({
			icon: 'error',
			title: 'No se pudo leer la imagen',
			text: 'El archivo seleccionado no contiene una imagen compatible.',
			confirmButtonColor: '#183d32',
		});
	});

	input.addEventListener('change', async () => {
		let file = input.files?.[0];

		if (!file) {
			return;
		}

		const maxSize = Number(input.dataset.maxSize || 20480) * 1024;
		const invalidType = !isAllowedImage(file);

		if (invalidType || file.size > maxSize) {
			clearSelection();
			Swal.fire({
				icon: 'error',
				title: 'No se pudo cargar la imagen',
				text: file.size > maxSize
					? `La imagen supera el límite de ${Math.round(maxSize / 1048576)} MB.`
					: 'Usa una imagen JPG, PNG o WEBP.',
				confirmButtonColor: '#183d32',
			});
			return;
		}

		progress.hidden = false;
		progress.textContent = 'Optimizando imagen…';
		const compressed = await compressImageFile(file);

		if (compressed !== file) {
			replaceInputFiles(input, [compressed]);
			file = compressed;
		}

		if (previewUrl) {
			URL.revokeObjectURL(previewUrl);
		}

		previewUrl = URL.createObjectURL(file);
		preview.src = previewUrl;
		preview.hidden = false;
		placeholder.hidden = true;
		clearButton.hidden = false;
		progress.hidden = false;
		progress.classList.remove('is-loading');
		progress.textContent = 'Imagen lista para guardar.';
	});

	clearButton?.addEventListener('click', clearSelection);

	input.form?.addEventListener('submit', (event) => {
		if (event.defaultPrevented || !input.files?.length) {
			return;
		}

		progress.hidden = false;
		progress.classList.add('is-loading');
		progress.textContent = 'Guardando imagen…';
	});

	window.addEventListener('beforeunload', () => {
		if (previewUrl) {
			URL.revokeObjectURL(previewUrl);
		}
	});
});

document.querySelectorAll('[data-gallery-input]').forEach((input) => {
	const container = input.closest('[data-gallery-upload]');
	const previews = container?.querySelector('[data-gallery-previews]');
	const status = container?.querySelector('[data-gallery-status]');
	const available = () => {
		const kept = container.querySelectorAll('[data-gallery-existing]:not(.is-removed)').length;

		return Math.max(0, Number(container.dataset.max || 4) - kept);
	};

	const renderPreviews = (files) => {
		previews.querySelectorAll('img').forEach((image) => URL.revokeObjectURL(image.src));
		previews.replaceChildren(...files.map((file) => {
			const image = document.createElement('img');
			image.src = URL.createObjectURL(file);
			image.alt = 'Foto nueva para la galería';
			return image;
		}));
	};

	container?.querySelectorAll('[data-gallery-remove]').forEach((checkbox) => {
		checkbox.addEventListener('change', () => {
			checkbox.closest('[data-gallery-existing]')?.classList.toggle('is-removed', checkbox.checked);
		});
	});

	input.addEventListener('change', async () => {
		let files = Array.from(input.files || []).filter(isAllowedImage);
		const limit = available();

		if (files.length > limit) {
			Swal.fire({
				icon: 'warning',
				title: 'Galería llena',
				text: limit === 0
					? 'Ya hay 4 fotos de desarrollo. Marca alguna para eliminar antes de subir otra.'
					: `Solo puedes agregar ${limit} ${limit === 1 ? 'foto' : 'fotos'} más. Se tomarán las primeras.`,
				confirmButtonColor: '#183d32',
			});
			files = files.slice(0, limit);
		}

		status.hidden = false;
		status.textContent = 'Optimizando fotos…';
		files = await Promise.all(files.map((file) => compressImageFile(file)));
		replaceInputFiles(input, files);
		renderPreviews(files);
		status.textContent = files.length
			? `${files.length} ${files.length === 1 ? 'foto lista' : 'fotos listas'} para guardar.`
			: 'Sin fotos nuevas seleccionadas.';
	});
});

document.querySelectorAll('[data-dismiss]').forEach((button) => {
	button.addEventListener('click', () => button.closest('[data-flash]')?.remove());
});

document.querySelector('[data-print]')?.addEventListener('click', () => window.print());

const reproductiveType = document.querySelector('[data-reproductive-type]');

if (reproductiveType) {
	const updateReproductiveSections = () => {
		document.querySelectorAll('[data-reproductive-for]').forEach((section) => {
			const allowedTypes = section.dataset.reproductiveFor.split(' ');
			section.hidden = !allowedTypes.includes(reproductiveType.value);
		});
	};

	reproductiveType.addEventListener('change', updateReproductiveSections);
	updateReproductiveSections();
}

const movementType = document.querySelector('[data-movement-type]');

if (movementType) {
	const updateMovementSections = () => {
		document.querySelectorAll('[data-movement-for]').forEach((section) => {
			const allowedTypes = section.dataset.movementFor.split(' ');
			const isVisible = allowedTypes.includes(movementType.value);

			section.hidden = !isVisible;
			const fields = [
				...(section.matches('input, select, textarea') ? [section] : []),
				...section.querySelectorAll('input, select, textarea'),
			];
			fields.forEach((field) => {
				field.disabled = !isVisible;

				if (field.dataset.required) {
					field.required = isVisible;
				}

				if (field.dataset.requiredFor) {
					field.required = isVisible && field.dataset.requiredFor.split(' ').includes(movementType.value);
				}
			});
		});
	};

	movementType.addEventListener('change', updateMovementSections);
	updateMovementSections();

	const destinationFarm = document.querySelector('[data-paddock-farm]');
	const movementAnimal = document.querySelector('[data-movement-animal]');
	const destinationPaddock = document.querySelector('[data-destination-paddock]');
	const paddockError = document.querySelector('[data-paddock-error]');
	const paddockOptionsTemplate = document.querySelector('[data-paddock-options-template]')?.dataset.paddockOptionsTemplate;

	if (destinationPaddock && paddockOptionsTemplate) {
		const loadPaddocks = async (farmId) => {
			const selectedPaddockId = destinationPaddock.value;
			destinationPaddock.replaceChildren(new Option('Sin potrero asignado', ''));

			if (!farmId) {
				$(destinationPaddock).trigger('change');
				return;
			}

			try {
				const response = await fetch(paddockOptionsTemplate.replace('FARM_ID', encodeURIComponent(farmId)), {
					headers: { Accept: 'application/json' },
				});

				if (!response.ok) {
					throw new Error('No fue posible cargar los potreros de la finca.');
				}

				const paddocks = await response.json();
				paddocks.forEach((paddock) => {
					const option = new Option(`${paddock.code} · ${paddock.name}`, paddock.id);
					option.selected = String(paddock.id) === selectedPaddockId;
					destinationPaddock.add(option);
				});
				$(destinationPaddock).trigger('change');
				paddockError.textContent = '';
			} catch (error) {
				paddockError.textContent = error instanceof Error && !(error instanceof TypeError) ? error.message : 'No fue posible cargar los potreros. Revisa tu conexión e inténtalo de nuevo.';
				Swal.fire({
					icon: 'error',
					title: 'No se pudieron cargar los potreros',
					text: paddockError.textContent,
					confirmButtonColor: '#183d32',
				});
			}
		};

		const selectedFarmId = () => movementType.value === 'paddock_transfer'
			? movementAnimal?.selectedOptions[0]?.dataset.farmId
			: destinationFarm?.value;

		destinationFarm?.addEventListener('change', () => loadPaddocks(selectedFarmId()));
		movementAnimal?.addEventListener('change', () => loadPaddocks(selectedFarmId()));
		movementType.addEventListener('change', () => loadPaddocks(selectedFarmId()));
		loadPaddocks(selectedFarmId());
	}
}

const calfList = document.querySelector('[data-calf-list]');
const calfTemplate = document.querySelector('[data-calf-template]');

if (calfList && calfTemplate) {
	document.querySelector('[data-add-calf]')?.addEventListener('click', () => {
		const index = calfList.querySelectorAll('[data-calf-row]').length;
		const row = document.createElement('div');
		row.innerHTML = calfTemplate.innerHTML.replaceAll('__INDEX__', String(index));
		calfList.append(row.firstElementChild);
		initializeSearchSelects(calfList.lastElementChild);
	});

	calfList.addEventListener('click', (event) => {
		if (!event.target.closest('[data-remove-calf]') || calfList.querySelectorAll('[data-calf-row]').length < 2) {
			return;
		}

		event.target.closest('[data-calf-row]').remove();
	});
}


/* ------------------------------------------------------------------------
 * Experiencia de app: progreso de navegación, aparición de tarjetas
 * y tablas legibles en celular.
 * ---------------------------------------------------------------------- */
const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const navProgress = document.createElement('div');
navProgress.className = 'nav-progress';
navProgress.setAttribute('aria-hidden', 'true');
document.body.append(navProgress);

const startNavProgress = () => {
	navProgress.classList.remove('is-active');
	void navProgress.offsetWidth;
	navProgress.classList.add('is-active');
};
window.addEventListener('pageshow', () => navProgress.classList.remove('is-active'));

document.addEventListener('click', (event) => {
	const link = event.target.closest?.('a[href]');
	if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
	if (link.target && link.target !== '_self') return;
	if (link.hasAttribute('download') || link.getAttribute('href').startsWith('#')) return;
	const url = new URL(link.href, window.location.href);
	if (url.origin !== window.location.origin || /\.(svg|pdf|csv|xlsx|zip)$/i.test(url.pathname) || url.pathname.includes('/export')) return;
	if (url.pathname === window.location.pathname && url.search === window.location.search && url.hash) return;
	startNavProgress();
});

document.addEventListener('submit', (event) => {
	window.setTimeout(() => {
		const form = event.target;
		if (!event.defaultPrevented && form instanceof HTMLFormElement && !form.matches('[data-offline-form]')) startNavProgress();
	}, 0);
});

if (!prefersReducedMotion && 'IntersectionObserver' in window) {
	const revealObserver = new IntersectionObserver((entries) => {
		entries.forEach((entry) => {
			if (!entry.isIntersecting) return;
			entry.target.classList.add('is-visible');
			revealObserver.unobserve(entry.target);
		});
	}, { rootMargin: '0px 0px -40px 0px', threshold: 0.05 });

	document.querySelectorAll('.main-content :is(.stat, .dashboard-kpi, .form-panel, .detail-panel, .history-panel, .side-panel, .table-wrap, .filter-bar, .dashboard-panel, .empty-state, .db-card, .db-action)').forEach((element, index) => {
		element.classList.add('ui-reveal');
		element.style.setProperty('--reveal-delay', `${Math.min(index % 6, 5) * 60}ms`);
		revealObserver.observe(element);
	});
}

document.querySelectorAll('.data-table').forEach((table) => {
	const headers = [...table.querySelectorAll('thead th')].map((header) => header.textContent.trim());
	if (!headers.length) return;
	table.querySelectorAll('tbody tr').forEach((row) => {
		[...row.children].forEach((cell, index) => {
			if (!cell.hasAttribute('data-label')) cell.setAttribute('data-label', headers[index] ?? '');
		});
	});
	table.classList.add('is-stackable');
});

/* Cifras del panel que cuentan desde cero al cargar. Al final se restaura el texto del
 * servidor, para que el formato sea siempre el mismo que en el resto de la aplicación. */
if (!prefersReducedMotion) {
	document.querySelectorAll('[data-count]').forEach((element) => {
		const target = Number(element.dataset.count);
		if (!Number.isFinite(target) || target === 0) return;
		const finalText = element.textContent;
		const decimals = Number(element.dataset.decimals ?? 0);
		const formatter = new Intl.NumberFormat('es-CO', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
		const duration = 950;
		const start = performance.now();
		const step = (now) => {
			const progress = Math.min(1, (now - start) / duration);
			element.textContent = progress < 1 ? formatter.format(target * (1 - (1 - progress) ** 3)) : finalText;
			if (progress < 1) window.requestAnimationFrame(step);
		};
		window.requestAnimationFrame(step);
	});
}

/* Área de potreros: los m² y las hectáreas se mantienen sincronizados (1 ha = 10.000 m²).
 * Solo se envía el campo de hectáreas, que es el que guarda el sistema. */
document.querySelectorAll('[data-area-square-meters]').forEach((squareMetersInput) => {
	const hectaresInput = squareMetersInput.closest('form')?.querySelector('[data-area-hectares]');
	if (!hectaresInput) return;
	squareMetersInput.addEventListener('input', () => {
		const squareMeters = Number(squareMetersInput.value);
		hectaresInput.value = squareMetersInput.value === '' || !Number.isFinite(squareMeters) ? '' : (squareMeters / 10000).toFixed(2);
	});
	hectaresInput.addEventListener('input', () => {
		const hectares = Number(hectaresInput.value);
		squareMetersInput.value = hectaresInput.value === '' || !Number.isFinite(hectares) ? '' : String(Math.round(hectares * 10000));
	});
});

/**
 * Visor de fotos: enlaces con data-lightbox="grupo" se abren a pantalla completa,
 * con navegación por flechas, teclado y gesto de deslizar.
 */
(() => {
	const links = Array.from(document.querySelectorAll('a[data-lightbox]'));

	if (!links.length) {
		return;
	}

	const overlay = document.createElement('div');
	overlay.className = 'hx-lightbox';
	overlay.hidden = true;
	overlay.setAttribute('role', 'dialog');
	overlay.setAttribute('aria-modal', 'true');
	overlay.setAttribute('aria-label', 'Visor de fotos');
	overlay.innerHTML = `
		<div class="hx-lightbox-stage"><img alt=""></div>
		<p class="hx-lightbox-caption"></p>
		<button type="button" class="hx-lightbox-button hx-lightbox-close" aria-label="Cerrar visor">✕</button>
		<button type="button" class="hx-lightbox-button hx-lightbox-prev" aria-label="Foto anterior">‹</button>
		<button type="button" class="hx-lightbox-button hx-lightbox-next" aria-label="Foto siguiente">›</button>`;
	document.body.append(overlay);

	const image = overlay.querySelector('img');
	const caption = overlay.querySelector('.hx-lightbox-caption');
	const previous = overlay.querySelector('.hx-lightbox-prev');
	const next = overlay.querySelector('.hx-lightbox-next');
	let group = [];
	let index = 0;
	let lastFocus = null;

	const show = (position) => {
		index = (position + group.length) % group.length;
		const link = group[index];
		image.src = link.href;
		image.alt = link.querySelector('img:not([aria-hidden])')?.alt || '';
		caption.textContent = link.dataset.caption || '';
		previous.hidden = next.hidden = group.length < 2;
	};

	const close = () => {
		overlay.hidden = true;
		document.body.style.overflow = '';
		image.removeAttribute('src');
		lastFocus?.focus();
	};

	links.forEach((link) => {
		link.addEventListener('click', (event) => {
			event.preventDefault();
			group = links.filter((candidate) => candidate.dataset.lightbox === link.dataset.lightbox);
			lastFocus = link;
			overlay.hidden = false;
			document.body.style.overflow = 'hidden';
			show(group.indexOf(link));
			overlay.querySelector('.hx-lightbox-close').focus();
		});
	});

	overlay.querySelector('.hx-lightbox-close').addEventListener('click', close);
	previous.addEventListener('click', () => show(index - 1));
	next.addEventListener('click', () => show(index + 1));
	overlay.addEventListener('click', (event) => {
		if (event.target === overlay || event.target.classList.contains('hx-lightbox-stage')) {
			close();
		}
	});
	document.addEventListener('keydown', (event) => {
		if (overlay.hidden) return;
		if (event.key === 'Escape') close();
		if (event.key === 'ArrowLeft' && group.length > 1) show(index - 1);
		if (event.key === 'ArrowRight' && group.length > 1) show(index + 1);
	});

	let touchStartX = null;
	overlay.addEventListener('touchstart', (event) => { touchStartX = event.touches[0].clientX; }, { passive: true });
	overlay.addEventListener('touchend', (event) => {
		if (touchStartX === null || group.length < 2) return;
		const distance = event.changedTouches[0].clientX - touchStartX;
		if (Math.abs(distance) > 50) show(index + (distance < 0 ? 1 : -1));
		touchStartX = null;
	});
})();

/** Muestra en vivo la equivalencia en hectáreas del área capturada en m². */
document.querySelectorAll('[data-area-converter]').forEach((field) => {
	const input = field.querySelector('[data-area-input]');
	const output = field.querySelector('[data-area-output]');
	const hectareFormat = new Intl.NumberFormat('es-CO', { maximumFractionDigits: 4 });
	const meterFormat = new Intl.NumberFormat('es-CO', { maximumFractionDigits: 2 });

	const render = () => {
		const squareMeters = Number(String(input.value).replace(',', '.'));

		output.textContent = input.value === '' || !Number.isFinite(squareMeters)
			? 'Equivale a — ha'
			: `${meterFormat.format(squareMeters)} m² equivalen a ${hectareFormat.format(squareMeters / 10000)} ha`;
	};

	input.addEventListener('input', render);
	render();
});

/** Catálogo tipo revista: paso de páginas con botones, teclado y contador. */
document.querySelectorAll('[data-magazine]').forEach((magazine) => {
	const track = magazine.querySelector('[data-magazine-track]');
	const pages = Array.from(track.children);
	const previous = magazine.querySelector('[data-magazine-prev]');
	const next = magazine.querySelector('[data-magazine-next]');
	const counter = magazine.querySelector('[data-magazine-counter]');
	const currentIndex = () => Math.round(track.scrollLeft / Math.max(1, track.clientWidth));

	const update = () => {
		const index = currentIndex();
		counter.textContent = index === 0 ? `Portada · ${pages.length - 1} páginas` : `Página ${index} de ${pages.length - 1}`;
		previous.disabled = index === 0;
		next.disabled = index >= pages.length - 1;
	};

	const goTo = (index) => {
		const target = Math.max(0, Math.min(pages.length - 1, index));
		track.scrollTo({ left: target * track.clientWidth, behavior: 'smooth' });
	};

	previous.addEventListener('click', () => goTo(currentIndex() - 1));
	next.addEventListener('click', () => goTo(currentIndex() + 1));
	track.addEventListener('scroll', () => window.requestAnimationFrame(update), { passive: true });
	track.addEventListener('keydown', (event) => {
		if (event.key === 'ArrowRight') { event.preventDefault(); goTo(currentIndex() + 1); }
		if (event.key === 'ArrowLeft') { event.preventDefault(); goTo(currentIndex() - 1); }
	});
	update();
});

/**
 * Calculadora de dosis: al elegir un animal se copia su último peso y se muestra la equivalencia en arrobas.
 */
(() => {
	const weightInput = document.querySelector('[data-arroba-source]');
	const animalSelect = document.querySelector('[data-dose-animal]');
	const arrobaHint = document.querySelector('[data-arroba-hint]');

	if (!weightInput) {
		return;
	}

	const formatArrobas = (kilograms) => (kilograms / 12.5).toLocaleString('es-CO', { maximumFractionDigits: 1 });
	const updateHint = () => {
		const kilograms = Number.parseFloat(weightInput.value);

		if (arrobaHint) {
			arrobaHint.textContent = kilograms > 0 ? `Equivale a ${formatArrobas(kilograms)} @ (1 @ = 12,5 kg)` : '1 arroba = 12,5 kg';
		}
	};

	weightInput.addEventListener('input', updateHint);

	if (animalSelect) {
		$(animalSelect).on('change', () => {
			const weight = animalSelect.selectedOptions[0]?.dataset.weight;

			if (weight) {
				weightInput.value = weight;
				updateHint();
			}
		});
	}
})();

/**
 * Precios del ganado: valor estimado de un animal = peso en pie × precio por kilo de su categoría.
 */
(() => {
	const calculator = document.querySelector('[data-price-calculator]');

	if (!calculator) {
		return;
	}

	const categorySelect = calculator.querySelector('[data-price-category]');
	const weightInput = calculator.querySelector('[data-price-weight]');
	const result = calculator.querySelector('[data-price-result]');
	const money = new Intl.NumberFormat('es-CO', { style: 'currency', currency: 'COP', maximumFractionDigits: 0 });

	const update = () => {
		const weight = Number.parseFloat(weightInput.value);
		const price = Number.parseFloat(categorySelect.selectedOptions[0]?.dataset.price ?? '');

		result.textContent = weight > 0 && price > 0
			? `≈ ${money.format(weight * price)} · ${(weight / 12.5).toLocaleString('es-CO', { maximumFractionDigits: 1 })} @`
			: 'Escriba el peso para estimar el valor.';
	};

	categorySelect.addEventListener('change', update);
	weightInput.addEventListener('input', update);
})();

// El árbol genealógico (OrgChart) solo se descarga en las fichas que lo muestran.
if (document.querySelector('[data-genealogy-chart]')) {
	import('./genealogy');
}

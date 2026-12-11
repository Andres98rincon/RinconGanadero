// Formato de los campos mientras se escriben: dinero con signo de pesos y puntos de miles ($ 1.250.000),
// unidades visibles junto al número (kg, L, cm, ha…) y teléfonos agrupados (300 123 4567).
// Se aplica solo según el nombre del campo, así que los formularios no necesitan cambios. Un campo se puede
// forzar con data-mask="money|phone|none" y data-unit="texto".
// El servidor siempre recibe el número limpio (1250000.5): el evento formdata cambia el valor al enviarlo,
// tanto en los envíos normales como en los que arman un FormData desde JavaScript (sin conexión, voz, jornada).

import IMask from 'imask';

const MONEY_NAME = /(?:^|[_[])(amount|cost|price(?:_[a-z]+)*)\]?$/;
const PHONE_NAME = /(?:^|_)phone\]?$/;
const UNITS = [
	[/weight_kg\]?$/, 'kg'],
	[/liters\]?$/, 'L'],
	[/_cm\]?$/, 'cm'],
	[/area_hectares$/, 'ha'],
	[/area_m2$/, 'm²'],
	[/temperature_c$/, '°C'],
	[/relative_humidity$/, '%'],
	[/precipitation_mm$/, 'mm'],
	[/dose_mg_kg$/, 'mg/kg'],
	[/concentration_mg_ml$/, 'mg/ml'],
	[/gestation_weeks$/, 'semanas'],
	[/(?:^|_)days$/, 'días'],
];

const masks = new WeakMap();

/** Valor numérico de un campo, tenga o no máscara de dinero. */
export const numericValue = (input) => {
	const mask = input && masks.get(input);
	if (mask) syncMask(input, mask);
	if (mask) return mask.unmaskedValue === '' ? Number.NaN : Number(mask.unmaskedValue);

	return input ? Number(String(input.value).replace(',', '.')) : Number.NaN;
};

/** Valor que se envía al servidor: número limpio para dinero, teléfono tal como se ve. */
export const submittedValue = (input) => {
	const mask = masks.get(input);
	if (mask) syncMask(input, mask);

	return mask && input.dataset.maskKind === 'money' ? mask.unmaskedValue : input.value;
};

const toLocalDecimal = (value) => (/^-?\d+\.\d+$/.test(String(value).trim()) ? String(value).trim().replace('.', ',') : value);

const syncMask = (input, mask) => {
	if (input.value !== mask.value) {
		input.value = toLocalDecimal(input.value);
		mask.updateValue();
	}
};

const decimalsFor = (input) => {
	const step = input.getAttribute('step');
	if (!step || step === 'any') return step === 'any' ? 2 : 0;

	return step.includes('.') ? step.split('.')[1].length : 0;
};

const addAffix = (input, text, position) => {
	if (input.closest('.input-affix') || input.closest('.vc-input-suffix')) return;
	const neighbor = position === 'prefix' ? input.previousElementSibling : input.nextElementSibling;
	if (neighbor && /^(SPAN|B|SMALL)$/.test(neighbor.tagName) && neighbor.textContent.trim().length <= 8) return;
	const wrapper = document.createElement('span');
	wrapper.className = `input-affix has-${position}`;
	const affix = document.createElement('span');
	affix.className = 'input-affix-text';
	affix.setAttribute('aria-hidden', 'true');
	affix.textContent = text;
	input.replaceWith(wrapper);
	wrapper.append(...(position === 'prefix' ? [affix, input] : [input, affix]));
};

const applyMoney = (input) => {
	// El servidor manda 1250000.50; el punto es decimal solo en ese valor inicial. Al escribir, los puntos de miles se
	// ponen solos y la coma es el decimal, como se escribe en Colombia.
	const scale = decimalsFor(input);
	const min = input.min !== '' ? Math.min(Number(input.min), 0) : 0;
	const max = input.max !== '' ? Number(input.max) : undefined;
	input.type = 'text';
	input.value = toLocalDecimal(input.value);
	input.inputMode = scale > 0 ? 'decimal' : 'numeric';
	input.autocomplete = 'off';
	input.removeAttribute('step');
	input.dataset.maskKind = 'money';
	masks.set(input, IMask(input, {
		mask: Number,
		scale,
		thousandsSeparator: '.',
		radix: ',',
		mapToRadix: [','],
		normalizeZeros: true,
		padFractionalZeros: false,
		min,
		max,
	}));
	addAffix(input, '$', 'prefix');
};

const applyPhone = (input) => {
	input.dataset.maskKind = 'phone';
	input.inputMode = 'tel';
	masks.set(input, IMask(input, {
		mask: [
			{ mask: '000 000 0000' },
			{ mask: '+00 000 000 0000' },
		],
	}));
};

const unitFor = (input) => input.dataset.unit || UNITS.find(([pattern]) => pattern.test(input.name))?.[1];

export const applyInputMasks = (root = document) => {
	root.querySelectorAll('input[name]:not([data-mask-ready])').forEach((input) => {
		if (input.dataset.mask === 'none' || input.closest('[data-mask="none"]')) return;
		if (input.type === 'hidden') return;
		input.dataset.maskReady = '1';
		const kind = input.dataset.mask
			|| (input.type === 'number' && MONEY_NAME.test(input.name) ? 'money' : null)
			|| (input.type === 'tel' || (input.type === 'text' && PHONE_NAME.test(input.name)) ? 'phone' : null);

		if (kind === 'money') {
			applyMoney(input);

			return;
		}
		if (kind === 'phone') {
			applyPhone(input);

			return;
		}
		if (input.type === 'number') {
			const unit = unitFor(input);
			if (unit) addAffix(input, unit, 'suffix');
		}
	});
};

/* El número limpio llega al servidor aunque el campo muestre "$ 1.250.000". */
document.addEventListener('formdata', (event) => {
	event.target.querySelectorAll('[data-mask-kind="money"]').forEach((input) => {
		if (input.name && !input.disabled) event.formData.set(input.name, submittedValue(input));
	});
}, true);

/* Si el código cambia el valor de un campo con máscara (por ejemplo al usar un peso estimado), se vuelve a formatear. */
document.addEventListener('change', (event) => {
	const mask = masks.get(event.target);
	if (mask) syncMask(event.target, mask);
}, true);

applyInputMasks();

/* Filas que se agregan después (crías de un parto, líneas de un lote). */
new MutationObserver((mutations) => {
	if (mutations.some((mutation) => [...mutation.addedNodes].some((node) => node.nodeType === 1 && (node.matches?.('input[name]') || node.querySelector?.('input[name]:not([data-mask-ready])'))))) {
		applyInputMasks();
	}
}).observe(document.body, { childList: true, subtree: true });

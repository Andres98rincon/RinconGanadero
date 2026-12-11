// Peso estimado con una foto de perfil. Todo ocurre en el navegador: la foto no se sube.
// Con una referencia de medida conocida se pasa de píxeles a centímetros; el largo corporal se mide
// directo y el perímetro torácico se estima desde la profundidad del pecho (sección casi elíptica).
// El peso usa la misma fórmula de la cinta: perímetro² × largo ÷ divisor.

import Swal from 'sweetalert2';

const root = document.querySelector('[data-photo-estimator]');

if (root) {
	const divisor = Number(root.dataset.divisor) || 10840;
	const inputs = root.querySelectorAll('[data-photo-input]');
	const dropZone = root.querySelector('[data-photo-drop]');
	const body = root.querySelector('[data-photo-body]');
	const stage = root.querySelector('[data-photo-stage]');
	const image = root.querySelector('[data-photo-image]');
	const overlay = root.querySelector('[data-photo-overlay]');
	const referenceInput = root.querySelector('[data-photo-ref]');
	const conditionSelect = root.querySelector('[data-photo-condition]');
	const warning = root.querySelector('[data-photo-warning]');
	const useButton = root.querySelector('[data-photo-use]');
	const output = {
		length: root.querySelector('[data-photo-length]'),
		depth: root.querySelector('[data-photo-depth]'),
		girth: root.querySelector('[data-photo-girth]'),
		weight: root.querySelector('[data-photo-weight]'),
		range: root.querySelector('[data-photo-range]'),
	};
	const steps = [
		{ key: 'ref', color: '#f4c460', labels: ['Ref. 1', 'Ref. 2'] },
		{ key: 'length', color: '#4fb7e8', labels: ['Hombro', 'Isquion'] },
		{ key: 'depth', color: '#e8735a', labels: ['Lomo', 'Pecho'] },
	];
	let points = [];
	let objectUrl = null;
	let dragging = null;
	let lastResult = null;

	const formatNumber = (value, decimals = 0) => Number(value).toLocaleString('es-CO', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
	const distance = (first, second) => Math.hypot(first.x - second.x, first.y - second.y);
	const pair = (index) => (points[index * 2 + 1] ? [points[index * 2], points[index * 2 + 1]] : null);

	const showError = (message) => {
		Swal.fire({ icon: 'warning', title: 'No pudimos usar esa foto', text: message, confirmButtonText: 'Entendido' });
	};

	const loadPhoto = (file) => {
		if (!file) return;
		const isImage = file.type.startsWith('image/') || /\.(heic|heif)$/i.test(file.name);
		if (!isImage) {
			showError('El archivo no es una imagen. Elige una foto JPG, PNG, WEBP o HEIC.');
			return;
		}
		if (objectUrl) URL.revokeObjectURL(objectUrl);
		objectUrl = URL.createObjectURL(file);
		image.onerror = () => showError('Este navegador no puede abrir ese formato. Prueba con una foto JPG o PNG.');
		image.onload = () => {
			overlay.setAttribute('viewBox', `0 0 ${image.naturalWidth} ${image.naturalHeight}`);
			points = [];
			body.hidden = false;
			dropZone?.classList.add('has-photo');
			draw();
			stage.scrollIntoView({ behavior: 'smooth', block: 'start' });
		};
		image.src = objectUrl;
	};

	inputs.forEach((input) => input.addEventListener('change', () => {
		loadPhoto(input.files?.[0]);
		input.value = '';
	}));

	if (dropZone) {
		['dragenter', 'dragover'].forEach((type) => root.addEventListener(type, (event) => {
			if (![...(event.dataTransfer?.types || [])].includes('Files')) return;
			event.preventDefault();
			dropZone.classList.add('is-dragging');
		}));
		['dragleave', 'drop'].forEach((type) => root.addEventListener(type, (event) => {
			if (type === 'dragleave' && root.contains(event.relatedTarget)) return;
			dropZone.classList.remove('is-dragging');
		}));
		root.addEventListener('drop', (event) => {
			if (!event.dataTransfer?.files?.length) return;
			event.preventDefault();
			loadPhoto(event.dataTransfer.files[0]);
		});
		dropZone.addEventListener('click', () => inputs[inputs.length - 1]?.click());
	}

	const toImagePoint = (event) => {
		const rect = image.getBoundingClientRect();
		return {
			x: Math.min(Math.max((event.clientX - rect.left) * (image.naturalWidth / rect.width), 0), image.naturalWidth),
			y: Math.min(Math.max((event.clientY - rect.top) * (image.naturalHeight / rect.height), 0), image.naturalHeight),
		};
	};

	overlay.addEventListener('pointerdown', (event) => {
		const handle = event.target.closest('[data-point]');
		if (handle) {
			dragging = Number(handle.dataset.point);
			overlay.setPointerCapture(event.pointerId);
			event.preventDefault();
			return;
		}
		if (points.length >= 6) return;
		points.push(toImagePoint(event));
		draw();
	});
	overlay.addEventListener('pointermove', (event) => {
		if (dragging === null) return;
		points[dragging] = toImagePoint(event);
		draw();
	});
	overlay.addEventListener('pointerup', () => { dragging = null; });
	overlay.addEventListener('pointercancel', () => { dragging = null; });

	root.querySelector('[data-photo-undo]').addEventListener('click', () => { points.pop(); draw(); });
	root.querySelector('[data-photo-reset]').addEventListener('click', () => { points = []; draw(); });
	referenceInput.addEventListener('input', calculate);
	conditionSelect.addEventListener('change', calculate);

	function draw() {
		const scale = Math.max(image.naturalWidth, image.naturalHeight) / 600;
		const radius = 9 * scale;
		const stroke = 3 * scale;
		const font = 15 * scale;
		let svg = '';

		steps.forEach((step, stepIndex) => {
			const [first, second] = [points[stepIndex * 2], points[stepIndex * 2 + 1]];
			if (first && second) {
				svg += `<line x1="${first.x}" y1="${first.y}" x2="${second.x}" y2="${second.y}" stroke="${step.color}" stroke-width="${stroke}" stroke-dasharray="${stroke * 3} ${stroke * 2}"/>`;
			}
			[first, second].forEach((point, pointIndex) => {
				if (!point) return;
				const index = stepIndex * 2 + pointIndex;
				svg += `<g data-point="${index}" class="pw-handle">
					<circle cx="${point.x}" cy="${point.y}" r="${radius * 2.4}" fill="transparent"/>
					<circle cx="${point.x}" cy="${point.y}" r="${radius}" fill="${step.color}" stroke="#fff" stroke-width="${stroke}"/>
					<text x="${point.x + radius * 1.6}" y="${point.y - radius * 1.2}" font-size="${font}" fill="#fff" stroke="#000" stroke-width="${stroke * 0.9}" paint-order="stroke" font-weight="700">${step.labels[pointIndex]}</text>
				</g>`;
			});
		});
		overlay.innerHTML = svg;

		const current = Math.min(Math.floor(points.length / 2), 2);
		root.querySelectorAll('[data-step]').forEach((item, index) => {
			item.classList.toggle('is-current', points.length < 6 && index === current);
			item.classList.toggle('is-done', points.length >= (index + 1) * 2);
		});
		calculate();
	}

	function calculate() {
		const reference = pair(0);
		const length = pair(1);
		const depth = pair(2);
		const referenceCm = Number(referenceInput.value);
		const factor = Number(conditionSelect.value) || 2.7;
		const problems = [];
		lastResult = null;

		if (!(referenceCm >= 20 && referenceCm <= 500)) problems.push('La medida de la referencia debe estar entre 20 y 500 cm.');

		const pixelsPerCm = reference && referenceCm > 0 ? distance(...reference) / referenceCm : null;
		const lengthCm = pixelsPerCm && length ? distance(...length) / pixelsPerCm : null;
		// La profundidad se toma en vertical: si el usuario inclina un poco la línea, cuenta solo la altura.
		const depthCm = pixelsPerCm && depth ? Math.abs(depth[0].y - depth[1].y) / pixelsPerCm : null;
		const girthCm = depthCm ? depthCm * factor : null;

		output.length.textContent = lengthCm ? `${formatNumber(lengthCm, 1)} cm` : '—';
		output.depth.textContent = depthCm ? `${formatNumber(depthCm, 1)} cm` : '—';
		output.girth.textContent = girthCm ? `≈ ${formatNumber(girthCm, 1)} cm` : '—';

		if (reference && distance(...reference) < 40) problems.push('Los puntos de la referencia están muy juntos: acércate o usa un objeto más largo.');
		if (lengthCm && (lengthCm < 50 || lengthCm > 350)) problems.push(`Un largo corporal de ${formatNumber(lengthCm)} cm no es normal. Revisa la referencia y los puntos del hombro y el isquion.`);
		if (girthCm && (girthCm < 50 || girthCm > 350)) problems.push(`Un perímetro de ${formatNumber(girthCm)} cm no es normal. Revisa los puntos del lomo y del pecho.`);
		if (lengthCm && depthCm && (depthCm / lengthCm < 0.3 || depthCm / lengthCm > 0.75)) problems.push('La proporción entre el pecho y el largo es rara: ¿la foto está bien de perfil?');

		if (lengthCm && girthCm && !problems.some((problem) => !problem.startsWith('La proporción'))) {
			const weight = Math.round((girthCm ** 2 * lengthCm) / divisor);
			output.weight.textContent = `${formatNumber(weight)} kg`;
			output.range.textContent = `entre ${formatNumber(weight * 0.85)} y ${formatNumber(weight * 1.15)} kg`;
			lastResult = { length: Math.round(lengthCm * 10) / 10, girth: Math.round(girthCm * 10) / 10 };
		} else {
			output.weight.textContent = '—';
			output.range.textContent = points.length < 6 ? `Faltan ${6 - points.length} puntos` : '';
		}

		warning.hidden = problems.length === 0;
		warning.textContent = problems.join(' ');
		useButton.disabled = lastResult === null;
	}

	useButton.addEventListener('click', () => {
		if (!lastResult) return;
		const fields = { heart_girth_cm: lastResult.girth, body_length_cm: lastResult.length };
		Object.entries(fields).forEach(([name, value]) => {
			const field = document.getElementById(name);
			if (!field) return;
			field.value = value;
			field.dispatchEvent(new Event('input', { bubbles: true }));
		});
		document.getElementById('heart_girth_cm')?.closest('form')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
	});
}

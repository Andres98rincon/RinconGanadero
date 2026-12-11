/**
 * Reproductor de demostraciones animadas: guía de instalación y demos de los módulos de pago.
 *
 * Cada reproductor ([data-ig-player]) tiene capas ([data-on="1,2"]) que se muestran en los pasos indicados,
 * un puntero (.ig-finger) que va al elemento .ig-target[data-target="n"] de cada paso y una lista de pasos
 * ([data-ig-goto]) que hace de subtítulos y de barra de avance. Los que tienen data-autoplay arrancan solos
 * cuando se ven en pantalla.
 */
const STEP_MS = 3400;
const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const createPlayer = (player) => {
	const total = Number(player.dataset.steps);
	const finger = player.querySelector('.ig-finger');
	const screen = player.querySelector('.ig-screen');
	const toggle = player.querySelector('[data-ig-toggle]');
	let step = 1;
	let timer = null;
	let fingerTimer = null;
	let playing = !reduceMotion;
	let running = false;

	player.style.setProperty('--ig-step-ms', `${STEP_MS}ms`);

	const render = () => {
		player.dataset.step = step;
		player.querySelectorAll('[data-on]').forEach((layer) => {
			layer.classList.toggle('is-on', layer.dataset.on.split(',').includes(String(step)));
		});
		player.querySelectorAll('[data-ig-goto]').forEach((button) => {
			const n = Number(button.dataset.igGoto);
			button.classList.toggle('is-active', n === step);
			button.classList.toggle('is-done', n < step);
		});

		clearTimeout(fingerTimer);
		finger?.classList.remove('is-tapping');
		const target = player.querySelector(`.ig-target[data-target="${step}"]`);

		if (!finger || !target) {
			finger?.classList.remove('is-visible');
			return;
		}

		// Espera a que la capa termine de entrar para apuntar al lugar donde queda el botón.
		fingerTimer = setTimeout(() => {
			const box = screen.getBoundingClientRect();
			const spot = target.getBoundingClientRect();
			finger.style.left = `${((spot.left + spot.width / 2 - box.left) / box.width) * 100}%`;
			finger.style.top = `${((spot.top + spot.height / 2 - box.top) / box.height) * 100}%`;
			finger.classList.add('is-visible');
			fingerTimer = setTimeout(() => {
				finger.classList.add('is-tapping');
				target.classList.add('is-pressed');
				setTimeout(() => target.classList.remove('is-pressed'), 350);
			}, 1100);
		}, 550);
	};

	const schedule = () => {
		clearTimeout(timer);
		player.classList.toggle('is-paused', !playing);
		if (toggle) {
			toggle.textContent = playing ? '❚❚ Pausar' : '▶︎ Reproducir';
			toggle.setAttribute('aria-label', playing ? 'Pausar' : 'Reproducir');
		}
		if (!playing || !running) return;
		timer = setTimeout(() => {
			step = step >= total ? 1 : step + 1;
			render();
			schedule();
		}, step === total ? STEP_MS + 1400 : STEP_MS);
	};

	const go = (n) => {
		step = n;
		running = true;
		render();
		schedule();
	};

	player.querySelectorAll('[data-ig-goto]').forEach((button) => button.addEventListener('click', () => go(Number(button.dataset.igGoto))));
	toggle?.addEventListener('click', () => {
		playing = !playing;
		running = true;
		schedule();
	});
	player.querySelector('[data-ig-restart]')?.addEventListener('click', () => {
		playing = true;
		go(1);
	});

	return {
		start: () => go(1),
		stop: () => {
			running = false;
			clearTimeout(timer);
		},
	};
};

document.querySelectorAll('[data-ig-player]').forEach((player) => {
	player.igPlayer = createPlayer(player);

	if (!('autoplay' in player.dataset)) return;

	if (!('IntersectionObserver' in window)) {
		player.igPlayer.start();
		return;
	}

	let started = false;
	new IntersectionObserver(([entry]) => {
		if (entry.isIntersecting && !started) {
			started = true;
			player.igPlayer.start();
		}
	}, { threshold: 0.3 }).observe(player);
});

document.dispatchEvent(new CustomEvent('demo-players:ready'));

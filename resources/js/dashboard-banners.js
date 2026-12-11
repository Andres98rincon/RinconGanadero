// Banners del inicio: se deslizan con el dedo (scroll-snap) y avanzan solos cada pocos segundos.
// Se detienen mientras la persona los toca o pasa el mouse, y no se mueven solos si pidió reducir animaciones.

const AUTOPLAY_MS = 5500;

document.querySelectorAll('[data-banner-carousel]').forEach((carousel) => {
	const track = carousel.querySelector('[data-banner-track]');
	const slides = [...carousel.querySelectorAll('[data-banner-slide]')];
	const dots = [...carousel.querySelectorAll('[data-banner-dot]')];
	if (!track || slides.length < 2) return;

	let current = 0;
	let timer = null;
	const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	const goTo = (index) => {
		current = (index + slides.length) % slides.length;
		track.scrollTo({ left: slides[current].offsetLeft - track.offsetLeft, behavior: reduceMotion ? 'auto' : 'smooth' });
	};

	const markActive = () => {
		const center = track.scrollLeft + track.clientWidth / 2;
		let nearest = 0;
		slides.forEach((slide, index) => {
			const slideCenter = slide.offsetLeft - track.offsetLeft + slide.clientWidth / 2;
			if (Math.abs(slideCenter - center) < Math.abs(slides[nearest].offsetLeft - track.offsetLeft + slides[nearest].clientWidth / 2 - center)) nearest = index;
		});
		current = nearest;
		dots.forEach((dot, index) => {
			dot.classList.toggle('is-active', index === nearest);
			dot.setAttribute('aria-selected', index === nearest ? 'true' : 'false');
		});
	};

	const stop = () => { window.clearInterval(timer); timer = null; };
	const start = () => {
		if (reduceMotion || timer) return;
		timer = window.setInterval(() => {
			const atEnd = track.scrollLeft + track.clientWidth >= track.scrollWidth - 4;
			goTo(atEnd ? 0 : current + 1);
		}, AUTOPLAY_MS);
	};

	let scrollFrame = null;
	track.addEventListener('scroll', () => {
		window.cancelAnimationFrame(scrollFrame);
		scrollFrame = window.requestAnimationFrame(markActive);
	}, { passive: true });

	dots.forEach((dot) => dot.addEventListener('click', () => { stop(); goTo(Number(dot.dataset.bannerDot)); start(); }));
	['pointerdown', 'mouseenter', 'focusin'].forEach((type) => carousel.addEventListener(type, stop));
	['mouseleave', 'focusout'].forEach((type) => carousel.addEventListener(type, start));
	carousel.addEventListener('touchend', () => window.setTimeout(start, AUTOPLAY_MS), { passive: true });
	document.addEventListener('visibilitychange', () => (document.hidden ? stop() : start()));

	markActive();
	start();
});

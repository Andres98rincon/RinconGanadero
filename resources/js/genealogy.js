// Árbol genealógico con OrgChart: el animal abajo y sus antepasados hacia arriba (dirección b2t).
import OrgChart from 'orgchart';
import 'orgchart/dist/css/orgchart.min.css';

const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);

const cowIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 8 4 5 2 7l2 5v4a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3v-4l2-5-2-2-3 3z"/><path d="M9 12h.01M15 12h.01M9 16h6"/></svg>';

const sexMark = { male: '<span class="gn-sex is-male" title="Macho">♂</span>', female: '<span class="gn-sex is-female" title="Hembra">♀</span>' };

// Tarjeta de perfil: foto arriba con el rol y el sexo, nombre grande, arete como placa y raza/edad debajo.
const nodeTemplate = (data) => {
	const photo = data.photo
		? `<img src="${escapeHtml(data.photo)}" alt="" loading="lazy">`
		: `<span class="gn-photo-empty">${cowIcon}</span>`;
	const body = `
		<span class="gn-photo">${photo}<span class="gn-role">${escapeHtml(data.role)}</span>${sexMark[data.sex] ?? ''}</span>
		<span class="gn-body">
			<strong class="gn-name">${escapeHtml(data.title || data.name)}</strong>
			${data.title ? `<span class="gn-tag">${escapeHtml(data.name)}</span>` : ''}
			${data.details ? `<small class="gn-details">${escapeHtml(data.details)}</small>` : ''}
		</span>`;

	return data.url
		? `<a class="gn-card" href="${escapeHtml(data.url)}" aria-label="${escapeHtml(`${data.role}: ${data.title || data.name}`)}">${body}</a>`
		: `<span class="gn-card">${body}</span>`;
};

document.querySelectorAll('[data-genealogy-chart]').forEach((container) => {
	let data;
	try {
		data = JSON.parse(container.dataset.genealogy);
	} catch {
		return;
	}

	// Al girar el árbol 180° también se invierten izquierda y derecha: se invierte el orden para que el padre quede a la izquierda.
	const mirror = (node) => (node.children ? { ...node, children: [...node.children].reverse().map(mirror) } : node);
	data = mirror(data);

	container.innerHTML = '';
	new OrgChart({
		chartContainer: container,
		data,
		direction: 'b2t',
		nodeTemplate,
		pan: false,
		zoom: false,
		toggleSiblingsResp: false,
		chartClass: 'gn-chart',
	});

	// Centrar el árbol en el animal cuando no cabe en la pantalla.
	requestAnimationFrame(() => {
		container.scrollLeft = (container.scrollWidth - container.clientWidth) / 2;
	});
});

/**
 * Geometría geodésica en el navegador (misma fórmula que el servidor), compartida por el mapa
 * de fincas y el mapa sin conexión. Coordenadas GeoJSON [lng, lat].
 */

const EARTH_RADIUS = 6378137;

export const toRadians = (degrees) => degrees * Math.PI / 180;

export function haversine([lng1, lat1], [lng2, lat2]) {
	const dLat = toRadians(lat2 - lat1);
	const dLng = toRadians(lng2 - lng1);
	const a = Math.sin(dLat / 2) ** 2 + Math.cos(toRadians(lat1)) * Math.cos(toRadians(lat2)) * Math.sin(dLng / 2) ** 2;

	return 2 * EARTH_RADIUS * Math.asin(Math.min(1, Math.sqrt(a)));
}

export function ringArea(ring) {
	let area = 0;
	for (let index = 0; index < ring.length - 1; index += 1) {
		area += toRadians(ring[index + 1][0] - ring[index][0]) * (2 + Math.sin(toRadians(ring[index][1])) + Math.sin(toRadians(ring[index + 1][1])));
	}

	return Math.abs(area * EARTH_RADIUS * EARTH_RADIUS / 2);
}

export const polygonsOf = (geometry) => geometry?.type === 'Polygon' ? [geometry.coordinates] : (geometry?.type === 'MultiPolygon' ? geometry.coordinates : []);

export const lineLength = (positions) => positions.slice(1).reduce((total, position, index) => total + haversine(positions[index], position), 0);

export function geometryArea(geometry) {
	return polygonsOf(geometry).reduce((total, polygon) => total + polygon.reduce((sum, ring, index) => sum + (index === 0 ? ringArea(ring) : -ringArea(ring)), 0), 0);
}

export const geometryPerimeter = (geometry) => polygonsOf(geometry).reduce((total, polygon) => total + lineLength(polygon[0]), 0);

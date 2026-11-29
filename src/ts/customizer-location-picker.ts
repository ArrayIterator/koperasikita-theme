/**
 * Koperasi Kita - Customizer Default Location picker.
 *
 * Map picker for the weather Default Location setting (the same
 * Leaflet + OpenStreetMap stack as the agenda location picker:
 * OSM tiles, attribution kept, Leaflet prefix dropped). Search a
 * place or click the map; the pin follows and the picked place is
 * written as JSON {name, latitude, longitude} into the hidden,
 * setting-linked input, so the Customizer picks it up as one
 * setting value. The name field stays editable: a hand-placed pin
 * can still carry a proper name, and a reverse lookup never
 * overwrites a name the user has since typed.
 *
 * The map builds when the control is actually shown: the Customizer
 * renders controls inside a collapsed section, and Leaflet needs a
 * laid-out box, so the build waits for the containing section to
 * expand (the wp.customize expanded state, plus the section's open
 * class as a load-order-proof fallback) and re-measures the map on
 * every later expand. An IntersectionObserver on a display: none
 * element can never fire, so it is not the trigger here.
 * Runs only in the Customizer controls pane, never on the frontend.
 */

import * as L from 'leaflet';
import { searchPlaces, reverseGeocode } from './geocode';

/* The Customizer API this picker needs: the containing section's
 * expanded state. Declared locally (customizer-controls.ts has its
 * own narrower declaration); the section id is read from the DOM,
 * so this stays valid if the section is ever renamed. */
declare const wp:
	| {
			customize?: {
				section?: (id: string) => { expanded?: { bind?: (fn: (expanded: boolean) => void) => void } } | undefined;
			};
	  }
	| undefined;

const TILE_URL = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
const TILE_ATTRIBUTION = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';
const DEFAULT_ZOOM = 12;
const SEARCH_DEBOUNCE_MS = 300;
const MIN_QUERY = 2;

interface PickedPlace {
	name: string;
	latitude: number;
	longitude: number;
}

function escapeHtml(text: string): string {
	return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

/** A coordinate from a string, or null when it is empty or out of range. */
function parseCoord(value: string, min: number, max: number): number | null {
	if (value.trim() === '') {
		return null;
	}
	const n = Number(value);
	if (!Number.isFinite(n) || n < min || n > max) {
		return null;
	}
	return n;
}

/** The KK-green map pin: the same CSS teardrop as the agenda
 * picker (see customizer-controls.css) - the tip, not the box,
 * marks the place, so the anchor is [14, 34]. */
function makePin(): L.DivIcon {
	return L.divIcon({
		className: 'kk-agenda-pin-icon',
		html: '<span class="kk-agenda-pin"></span>',
		iconSize: [28, 28],
		iconAnchor: [14, 34],
	});
}

function addTileLayer(map: L.Map): void {
	L.tileLayer(TILE_URL, { attribution: TILE_ATTRIBUTION, maxZoom: 19 }).addTo(map);
	map.attributionControl.setPrefix(false);
}

/** The stored value decoded, or null when the setting is empty or unusable. */
function readStored(hidden: HTMLInputElement): PickedPlace | null {
	if (hidden.value.trim() === '') {
		return null;
	}
	try {
		const parsed: unknown = JSON.parse(hidden.value);
		if (typeof parsed !== 'object' || parsed === null) {
			return null;
		}
		const candidate = parsed as Partial<PickedPlace>;
		if (
			typeof candidate.name !== 'string' ||
			candidate.name.trim() === '' ||
			typeof candidate.latitude !== 'number' ||
			typeof candidate.longitude !== 'number' ||
			!Number.isFinite(candidate.latitude) ||
			!Number.isFinite(candidate.longitude) ||
			candidate.latitude < -90 ||
			candidate.latitude > 90 ||
			candidate.longitude < -180 ||
			candidate.longitude > 180
		) {
			return null;
		}
		return { name: candidate.name.trim(), latitude: candidate.latitude, longitude: candidate.longitude };
	} catch {
		return null;
	}
}

export function initWeatherDefaultLocation(container: HTMLElement): void {
	const hidden = container.querySelector<HTMLInputElement>('input[type="hidden"]');
	const search = container.querySelector<HTMLInputElement>('[data-kk-weather-search]');
	const results = container.querySelector<HTMLElement>('[data-kk-weather-results]');
	const mapEl = container.querySelector<HTMLElement>('[data-kk-weather-map]');
	const nameInput = container.querySelector<HTMLInputElement>('[data-kk-weather-name]');
	const coordsEl = container.querySelector<HTMLElement>('[data-kk-weather-coords]');
	const resetButton = container.querySelector<HTMLButtonElement>('[data-kk-weather-reset]');

	if (!hidden || !search || !results || !mapEl || !nameInput || !coordsEl || !resetButton) {
		return;
	}

	const fallback: PickedPlace = {
		name: container.dataset.fallbackName ?? 'Padang',
		latitude: parseCoord(container.dataset.fallbackLat ?? '', -90, 90) ?? -0.9471,
		longitude: parseCoord(container.dataset.fallbackLng ?? '', -180, 180) ?? 100.4172,
	};
	const searchingText = container.dataset.searching ?? 'Searching...';
	const noResultsText = container.dataset.noResults ?? 'No places found';
	const unavailableText = container.dataset.unavailable ?? 'Search is unavailable right now.';

	let current: PickedPlace = readStored(hidden) ?? fallback;
	let map: L.Map | null = null;
	let marker: L.Marker | null = null;
	let searchTimer: number | null = null;
	let searchController: AbortController | null = null;
	let highlighted: HTMLElement | null = null;

	const formatCoords = (place: PickedPlace): string =>
		`${place.latitude.toFixed(4)}, ${place.longitude.toFixed(4)}`;

	/** Write the place into the hidden input (the Customizer
	 * setting). Only touches the input when the value changed. */
	const writeHidden = (place: PickedPlace | null): void => {
		const next = place === null ? '' : JSON.stringify(place);
		if (hidden.value !== next) {
			hidden.value = next;
			hidden.dispatchEvent(new Event('change', { bubbles: true }));
		}
	};

	const showPlace = (place: PickedPlace): void => {
		if (document.activeElement !== nameInput) {
			nameInput.value = place.name;
		}
		coordsEl.textContent = formatCoords(place);
	};

	const sync = (place: PickedPlace): void => {
		writeHidden(place);
		showPlace(place);
	};

	const movePin = (place: PickedPlace): void => {
		if (map === null) {
			return;
		}
		if (marker === null) {
			marker = L.marker([place.latitude, place.longitude], { icon: makePin(), draggable: true }).addTo(map);
			marker.on('dragend', () => {
				const pos = marker?.getLatLng();
				if (pos) {
					placeAt(pos.lat, pos.lng);
				}
			});
		} else {
			marker.setLatLng([place.latitude, place.longitude]);
		}
		map.setView([place.latitude, place.longitude], map.getZoom());
	};

	/** Place the pin at coordinates. The name comes from the
	 * reverse lookup unless the user has typed a different name
	 * since the click - a slow lookup must never clobber it. */
	const placeAt = (latitude: number, longitude: number): void => {
		const lat = parseCoord(String(latitude), -90, 90);
		const lng = parseCoord(String(longitude), -180, 180);
		if (lat === null || lng === null) {
			return;
		}
		const nameBefore = nameInput.value;
		current = { name: current.name, latitude: lat, longitude: lng };
		movePin(current);
		sync(current);
		void reverseGeocode(lat, lng).then((details) => {
			if (details === null || nameInput.value !== nameBefore) {
				return;
			}
			current = { name: details.name, latitude: lat, longitude: lng };
			movePin(current);
			sync(current);
		});
	};

	const pickPlace = (place: PickedPlace): void => {
		current = place;
		movePin(current);
		sync(current);
		closeResults();
		search.value = '';
	};

	const closeResults = (): void => {
		results.hidden = true;
		results.innerHTML = '';
		highlighted = null;
		search.setAttribute('aria-expanded', 'false');
	};

	const showStatus = (text: string): void => {
		results.innerHTML = `<li class="kk-weather-default-location-status" role="option" aria-disabled="true">${escapeHtml(text)}</li>`;
		results.hidden = false;
		search.setAttribute('aria-expanded', 'true');
	};

	const showResults = (places: { name: string; latitude: number; longitude: number; country: string }[]): void => {
		if (places.length === 0) {
			showStatus(noResultsText);
			return;
		}
		results.innerHTML = places
			.map(
				(place, index) =>
					`<li class="kk-weather-default-location-option" role="option" data-index="${index}" data-name="${escapeHtml(place.name)}" data-lat="${place.latitude}" data-lng="${place.longitude}"><span class="kk-weather-default-location-option-name">${escapeHtml(place.name)}</span><span class="kk-weather-default-location-option-country">${escapeHtml(place.country)}</span></li>`,
			)
			.join('');
		results.hidden = false;
		search.setAttribute('aria-expanded', 'true');
		highlighted = null;
	};

	const runSearch = async (query: string): Promise<void> => {
		searchController?.abort();
		const controller = new AbortController();
		searchController = controller;
		showStatus(searchingText);
		let places: { name: string; latitude: number; longitude: number; country: string }[];
		try {
			places = await searchPlaces(query);
		} catch {
			if (!controller.signal.aborted) {
				showStatus(unavailableText);
			}
			return;
		}
		if (controller.signal.aborted) {
			return;
		}
		showResults(places);
	};

	search.addEventListener('input', () => {
		if (searchTimer !== null) {
			window.clearTimeout(searchTimer);
		}
		const query = search.value.trim();
		if (query.length < MIN_QUERY) {
			closeResults();
			return;
		}
		searchTimer = window.setTimeout(() => {
			void runSearch(query);
		}, SEARCH_DEBOUNCE_MS);
	});

	results.addEventListener('click', (event) => {
		const option = (event.target as HTMLElement).closest<HTMLElement>('.kk-weather-default-location-option');
		if (!option) {
			return;
		}
		const lat = parseCoord(option.dataset.lat ?? '', -90, 90);
		const lng = parseCoord(option.dataset.lng ?? '', -180, 180);
		const name = (option.dataset.name ?? '').trim();
		if (lat === null || lng === null || name === '') {
			return;
		}
		pickPlace({ name, latitude: lat, longitude: lng });
	});

	search.addEventListener('keydown', (event) => {
		const options = Array.from(
			results.querySelectorAll<HTMLElement>('.kk-weather-default-location-option'),
		);
		if (event.key === 'Escape') {
			closeResults();
			return;
		}
		if (options.length === 0) {
			return;
		}
		if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
			event.preventDefault();
			const index = highlighted === null ? -1 : options.indexOf(highlighted);
			const next =
				event.key === 'ArrowDown'
					? options[(index + 1) % options.length]
					: options[(index - 1 + options.length) % options.length];
			if (next === undefined) {
				return;
			}
			highlighted = next;
			options.forEach((option) => option.classList.toggle('is-highlighted', option === next));
			return;
		}
		if (event.key === 'Enter' && highlighted !== null) {
			event.preventDefault();
			highlighted.click();
		}
	});

	document.addEventListener('click', (event) => {
		if (!container.contains(event.target as Node)) {
			closeResults();
		}
	});

	/* The name field is the place name: typing it renames the
	 * picked place in place, coordinates untouched. */
	nameInput.addEventListener('input', () => {
		const name = nameInput.value.trim();
		if (name === '') {
			return;
		}
		current = { name, latitude: current.latitude, longitude: current.longitude };
		sync(current);
	});

	resetButton.addEventListener('click', () => {
		current = fallback;
		movePin(current);
		// Clearing the stored value means "not set": the site
		// falls back to Padang, which is what the map now shows.
		writeHidden(null);
		showPlace(fallback);
	});

	/* The map builds once the container is actually laid out: the
	 * Customizer renders controls inside a collapsed section, and
	 * Leaflet measures a hidden box as 0x0. The trigger below calls
	 * this on every section expand, so re-opening the section
	 * re-measures the map. */
	const buildMap = (): void => {
		if (map !== null) {
			map.invalidateSize();
			return;
		}
		// The container is display: none until it carries .is-ready,
		// so it has to gain the class before it can be measured - the
		// size check below would otherwise read 0x0 forever.
		mapEl.classList.add('is-ready');
		if (mapEl.offsetWidth === 0 || mapEl.offsetHeight === 0) {
			mapEl.classList.remove('is-ready');
			return;
		}
		map = L.map(mapEl, { scrollWheelZoom: false }).setView(
			[current.latitude, current.longitude],
			DEFAULT_ZOOM,
		);
		addTileLayer(map);
		movePin(current);
		requestAnimationFrame(() => map?.invalidateSize());
		map.on('click', (event: L.LeafletMouseEvent) => {
			placeAt(event.latlng.lat, event.latlng.lng);
		});
	};

	/* Try at once (the section may already be open), then build on
	 * every expand of the containing section. The section id comes
	 * from the control's DOM ancestor, so no id is hardcoded. The
	 * wp.customize expanded state is the official trigger; the
	 * section's open class is watched too, so a section that was
	 * not registered yet when this ran still triggers the build on
	 * expand. Without a section (outside the controls pane) the
	 * IntersectionObserver is the fallback - it only fires once the
	 * container is visible, so it cannot deadlock here. */
	buildMap();
	const sectionEl = container.closest<HTMLElement>('li.control-section');
	const sectionId = sectionEl?.id.replace(/^accordion-section-/, '') ?? '';
	const section =
		sectionId !== '' && typeof wp !== 'undefined' ? wp.customize?.section?.(sectionId) : undefined;
	if (section?.expanded?.bind) {
		section.expanded.bind((expanded) => {
			if (expanded) {
				buildMap();
			}
		});
	}
	if (sectionEl !== null && typeof MutationObserver !== 'undefined') {
		const sectionObserver = new MutationObserver(() => {
			if (sectionEl.classList.contains('open')) {
				buildMap();
			}
		});
		sectionObserver.observe(sectionEl, { attributes: true, attributeFilter: ['class'] });
	} else if (typeof IntersectionObserver !== 'undefined') {
		const observer = new IntersectionObserver((entries) => {
			for (const entry of entries) {
				if (entry.isIntersecting) {
					buildMap();
				}
			}
		});
		observer.observe(mapEl);
	}

	/* Show the stored place (or the Padang fallback) without
	 * touching the hidden input: opening the Customizer must not
	 * mark the setting changed when the user picked nothing. */
	showPlace(current);
}

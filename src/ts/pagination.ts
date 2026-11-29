/**
 * Koperasi Kita - archive pagination loader (load-more).
 *
 * Fetches the next archive page itself (the loader link's href)
 * and pulls the post cards out of the parsed page, appending them
 * to the same grid page one used. The page comes from the page
 * cache (Cloudflare / full-page cache), not from an API endpoint,
 * so a Load More click costs a cache hit instead of a fresh
 * server-side query. A failed fetch leaves the link enabled so the
 * reader can retry.
 *
 * The link always loads by AJAX while there is a next page: it
 * never navigates away while visible. The cap counts Load More
 * requests, not pages: each click loads one more page, from
 * wherever the reader is, so the cap is reached after that many
 * loads even when the reader started on a later page. Once the cap
 * is reached the button hides instead of navigating away. Once
 * the last page is loaded the button hides instead of navigating
 * to a page that does not exist, and a request that answers 404
 * hides it too.
 */

export {};

function initPagination(): void {
	const loader = document.querySelector<HTMLElement>('[data-kk-pagination]');
	if (!loader) {
		return;
	}
	const mode = loader.getAttribute('data-mode') ?? 'load-more';
	// The grid the loader appends to: the archive card grid, or the
	// homepage latest-news items (the homepage loader lives inside
	// .kk-home-primary and appends to .kk-latest-items).
	const grid = loader
		.closest('.kk-content-area')
		?.querySelector<HTMLElement>('.kk-card-grid')
		?? loader
			.closest('.kk-home-primary')
			?.querySelector<HTMLElement>('.kk-latest-items');
	if (!grid) {
		return;
	}

	let maxPages = Math.max(1, Number(loader.getAttribute('data-max-pages') ?? '1') || 1);
	const loadMoreMaxRequests = Math.max(0, Number(loader.getAttribute('data-load-more-max') ?? '0') || 0);
	const loadingStyle = loader.getAttribute('data-loading-style') ?? 'icon-text';
	const loadingLabel = loader.getAttribute('data-loading-label') ?? 'Loading...';
	let page = Math.max(1, Number(loader.getAttribute('data-page') ?? '1') || 1);
	let requests = 0;
	let loading = false;

	const status = loader.querySelector<HTMLElement>('[data-kk-pagination-status]');
	const end = loader.querySelector<HTMLElement>('[data-kk-pagination-end]');
	const button = loader.querySelector<HTMLAnchorElement>('[data-kk-load-more]');
	const icon = button?.querySelector<HTMLElement>('.kk-load-more-icon') ?? null;
	const label = button?.querySelector<HTMLElement>('.kk-load-more-label') ?? null;
	const idleLabel = label?.textContent ?? '';

	/* Point the link at a page number, keeping the permalink style
	 * the server rendered: /page/N/ for pretty permalinks, ?paged=N
	 * for plain ones. */
	const nextPageUrl = (href: string, pageNum: number): string => {
		if (/\/page\/\d+\/?/.test(href)) {
			return href.replace(/\/page\/\d+\/?/, `/page/${pageNum}/`);
		}
		try {
			const url = new URL(href, window.location.origin);
			url.searchParams.set('paged', String(pageNum));
			return url.toString();
		} catch {
			return href;
		}
	};

	/* The grid inside a fetched page, found the same way as the
	 * live grid: the archive card grid, or the homepage
	 * latest-news items. The loader is the anchor when the page
	 * has one; the direct selectors cover a page that rendered
	 * without a loader (the last page). */
	const parsedGrid = (parsedLoader: HTMLElement | null, doc: Document): HTMLElement | null => {
		return parsedLoader
			?.closest('.kk-content-area')
			?.querySelector<HTMLElement>('.kk-card-grid')
			?? parsedLoader
				?.closest('.kk-home-primary')
				?.querySelector<HTMLElement>('.kk-latest-items')
			?? doc.querySelector<HTMLElement>('.kk-content-area .kk-card-grid')
			?? doc.querySelector<HTMLElement>('.kk-home-primary .kk-latest-items');
	};

	/* While loading the link shows the spinner icon and/or the
	 * "Loading..." text, per the Customizer loading style. Restored
	 * to the idle label (the custom link text) when done. */
	const setLoading = (active: boolean): void => {
		if (!button || !label) {
			return;
		}
		if (!active) {
			if (icon) {
				icon.hidden = true;
			}
			label.textContent = idleLabel;
			button.removeAttribute('aria-disabled');
			return;
		}
		/* An anchor has no disabled state: aria-disabled marks it
		 * busy for assistive tech, and the loading flag below
		 * ignores further clicks until the fetch settles. */
		button.setAttribute('aria-disabled', 'true');
		if (loadingStyle === 'icon') {
			if (icon) {
				icon.hidden = false;
			}
			label.textContent = '';
		} else if (loadingStyle === 'text') {
			if (icon) {
				icon.hidden = true;
			}
			label.textContent = loadingLabel;
		} else {
			if (icon) {
				icon.hidden = false;
			}
			label.textContent = loadingLabel;
		}
	};

	const setStatus = (text: string): void => {
		if (status) {
			status.textContent = text;
		}
	};

	const finish = (): void => {
		if (button) {
			button.hidden = true;
		}
		if (end) {
			end.hidden = false;
		}
	};

	const loadNext = async (): Promise<void> => {
		if (loading || page >= maxPages) {
			return;
		}
		/* The cap counts Load More requests, not pages: each click
		 * loads one more page, from wherever the reader is, so the
		 * cap is reached after that many loads even when the reader
		 * started on a later page. */
		if (loadMoreMaxRequests > 0 && requests >= loadMoreMaxRequests) {
			return;
		}
		if (!button) {
			return;
		}
		loading = true;
		setLoading(true);
		setStatus('');
		try {
			/* A plain GET of the next page, with the browser's
			 * default cache behaviour and no cache-busting
			 * parameter: the page cache answers it. */
			const response = await fetch(button.href);
			/* A 404 means the requested page does not exist: nothing
			 * more to load, so hide the button instead of showing
			 * an error. */
			if (response.status === 404) {
				finish();
				return;
			}
			if (!response.ok) {
				throw new Error(`Request failed (${response.status}).`);
			}
			const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
			const parsedLoader = doc.querySelector<HTMLElement>('[data-kk-pagination]');
			/* Only the post cards come over: the homepage grid also
			 * carries hidden newsletter elements that must not be
			 * duplicated. */
			const cards = parsedGrid(parsedLoader, doc)?.querySelectorAll('.kk-card') ?? [];
			if (cards.length === 0) {
				throw new Error('No posts found on the next page.');
			}
			for (const card of Array.from(cards)) {
				grid.appendChild(card);
			}
			requests += 1;
			/* The fetched page says which page it is and how many
			 * there are: trust it over the values page one
			 * rendered. */
			const parsedPage = Number(parsedLoader?.getAttribute('data-page') ?? '');
			page = parsedPage > 0 ? parsedPage : page + 1;
			const parsedMax = Number(parsedLoader?.getAttribute('data-max-pages') ?? '');
			if (parsedMax > 0) {
				maxPages = Math.max(1, parsedMax);
			}
			/* Keep the link pointing at the page after the one just
			 * loaded, so a later click lands on the right page. The
			 * fetched page's own link is the source of truth; the
			 * nextPageUrl fallback covers a page that rendered
			 * without a loader. With JavaScript off the link itself
			 * is the fallback to the next page. */
			const parsedButton = parsedLoader?.querySelector<HTMLAnchorElement>('[data-kk-load-more]');
			if (parsedButton && parsedButton.href !== '') {
				button.href = parsedButton.href;
			} else {
				button.href = nextPageUrl(button.href, page + 1);
			}
			setStatus('');
			/* No next page, no parsed button, or the cap just ran
			 * out: hide the button instead of leaving a click that
			 * loads nothing. */
			if (!parsedButton || page >= maxPages || (loadMoreMaxRequests > 0 && requests >= loadMoreMaxRequests)) {
				finish();
			}
		} catch {
			setStatus('Could not load more posts. Please try again.');
		} finally {
			loading = false;
			setLoading(false);
		}
	};

	if (mode === 'load-more') {
		button?.addEventListener('click', (event) => {
			/* No more pages: hide the button instead of navigating
			 * to a page that does not exist. */
			if (page >= maxPages) {
				event.preventDefault();
				finish();
				return;
			}
			/* Cap reached: hide the button instead of navigating
			 * away. The click is always intercepted while the
			 * button is visible. */
			if (loadMoreMaxRequests > 0 && requests >= loadMoreMaxRequests) {
				event.preventDefault();
				finish();
				return;
			}
			event.preventDefault();
			void loadNext();
		});
	}
}

const ready = (fn: () => unknown): void => {
	if (document.readyState === 'interactive' || document.readyState === 'complete') {
		queueMicrotask(fn);
		return;
	}
	document.addEventListener('DOMContentLoaded', () => fn(), { once: true });
};

ready(initPagination);

/**
 * Koperasi Kita - admin script.
 *
 * Wires the Google Fonts management control rendered by
 * FontsManagementControl in the Typography section of the Customizer
 * (#kk-fonts-status). The download and clear buttons call the matching
 * AJAX actions and update the per-font status rows in place; the page
 * is never reloaded. On any other admin screen the container does not
 * exist and this file does nothing.
 *
 * Also wires the manual gold sync on Settings -> Gold Prices
 * ([data-kk-gold-sync]): one AJAX call per source, in order, with a
 * progress line per step inside a popup that stays open with the
 * full result until closed; closing the popup reloads the page so
 * the status, history list and chart refresh.
 *
 * The control renders one status row per selected Google font, in the
 * same order as the space-separated ids in the download button's
 * data-kk-fonts attribute, so rows are matched to fonts by position.
 *
 * The list also follows font changes: when the body or headings font
 * setting changes in the Customizer, the list is re-fetched from the
 * server (kk_fonts_status) and swapped in with the new selection -
 * no Customizer reload needed. The server renders the list, so it is
 * the source of truth; the same re-fetch runs after a download or a
 * clear, so a row the preview frame downloaded meanwhile shows up
 * as Ready too. Status strings come from the kkAdminData localize,
 * so they are translated in the admin language.
 */

import { postAjax } from './api';
import { initSelect2PlainPickers, initSelect2TermPickers } from './select2-terms';
import '../css/admin.css';

interface AdminStrings {
	ready: string;
	failed: string;
	notDownloaded: string;
	downloadFailed: string;
	adminDataMissing: string;
	syncingSource: string;
	syncStepDone: string;
	syncStepLatest: string;
	syncDone: string;
	loadingPreview: string;
	loadingChart: string;
	editKickerHint: string;
	editTitleHint: string;
	previewFailed: string;
	savingTemplate: string;
	saving: string;
	editDateLineHint: string;
	editStatHint: string;
	editHeaderHint: string;
	insertResolvesTo: string;
	insertInto: string;
	insertTargetDateLine: string;
	insertTargetTitle: string;
	insertTargetSellNote: string;
	insertTargetBuybackNote: string;
	insertTargetPerformanceNote: string;
	insertNoTableTarget: string;
	insertConfirm: string;
	menuCut: string;
	menuCopy: string;
	menuSelectAll: string;
	close: string;
	searching: string;
	noResults: string;
	showingOf: string;
	fastSearchStarting: string;
	fastSearchBuilding: string;
	fastSearchProgress: string;
	fastSearchDone: string;
	fastSearchDoneErrors: string;
	fastSearchRunning: string;
	fastSearchError: string;
	fastSearchInstalled: string;
	fastSearchFailed: string;
	syncingMarket: string;
	syncMarketDone: string;
	syncMarketSkipped: string;
	marketSyncDone: string;
	syncingMailPoet: string;
	importingMailPoet: string;
	installing: string;
	install: string;
	installFailed: string;
	seoSatisfied: string;
	avatarUploading: string;
	avatarSaved: string;
	avatarRemoved: string;
	avatarUploadFailed: string;
	avatarCropFailed: string;
	avatarNoFile: string;
	avatarNoUser: string;
}

interface AdminData {
	ajaxUrl: string;
	nonce: string;
	strings?: Partial<AdminStrings>;
	menuIcons?: MenuIconData;
}

interface MenuIconData {
	builtIn: Record<string, string>;
	noIcon: string;
	defaultColor: string;
}

/* One step of the manual gold sync (kk_logam_mulia_sync): the source
 * just synced, rows inserted vs updated vs skipped, its latest date,
 * an error (null on success), the next source to sync (null when
 * done), and the step position (step of total) for the progress
 * bar. */
interface GoldSyncStep {
	source: string;
	inserted: number;
	updated: number;
	skipped: number;
	latest_date: string | null;
	error: string | null;
	next: string | null;
	total?: number;
	step?: number;
}

interface MarketSyncStep {
	market: string;
	label: string;
	ok: boolean;
	updated: number | null;
	symbols: number;
	error: string | null;
	skipped: boolean;
	next: string | null;
	total?: number;
	step?: number;
}

interface CustomizeValue {
	bind: (handler: (next: string) => void) => void;
	get: () => string;
}

interface CustomizeApi {
	(setting: string, callback: (value: CustomizeValue) => void): void;
	(setting: string): CustomizeValue;
}

declare const wp: {
	customize: CustomizeApi;
};

declare const kkAdminData: AdminData | undefined;

/* English fallback when the localize carries no strings (old cache). */
const FALLBACK_STRINGS: AdminStrings = {
	ready: 'Ready',
	failed: 'Failed: %s',
	notDownloaded: 'Not downloaded yet',
	downloadFailed: 'Download failed.',
	adminDataMissing: 'Admin data is not available.',
	syncingSource: 'Scraping %s...',
	syncStepDone: '%s: inserted %s, updated %s, skipped %s',
	syncStepLatest: ' (latest %s)',
	syncDone: 'Done - inserted %s, updated %s, skipped %s (already in database).',
	loadingPreview: 'Loading preview...',
	loadingChart: 'Loading chart...',
	editKickerHint: 'Click to edit the kicker.',
	editTitleHint: 'Click to edit the title.',
	previewFailed: 'Could not load the preview.',
	savingTemplate: 'Saving...',
	saving: 'Saving...',
	editDateLineHint: 'Click to edit the date line in a popup.',
	editStatHint: 'Click to edit this stat in a popup.',
	editHeaderHint: 'Click to edit this header.',
	insertResolvesTo: 'Resolves to',
	insertInto: 'Insert into',
	insertTargetDateLine: 'Date line',
	insertTargetTitle: 'Title',
	insertTargetSellNote: 'Sell note',
	insertTargetBuybackNote: 'Buyback note',
	insertTargetPerformanceNote: 'Performance note',
	insertNoTableTarget: 'This placeholder does not resolve in a table template.',
	insertConfirm: 'Insert',
	menuCut: 'Cut',
	menuCopy: 'Copy',
	menuSelectAll: 'Select all',
	close: 'Close',
	searching: 'Searching...',
	noResults: 'No results.',
	showingOf: 'Showing %s of %s - type to search.',
	fastSearchStarting: 'Starting index build...',
	fastSearchBuilding: 'Building search indexes...',
	fastSearchProgress: 'Building search indexes... %s of %s done.',
	fastSearchDone: 'All search indexes are installed.',
	fastSearchDoneErrors: 'Index build finished with errors. See the index status below.',
	fastSearchRunning: 'An index build is already running.',
	fastSearchError: 'The index build could not run. Please try again.',
	fastSearchInstalled: 'Installed',
	fastSearchFailed: 'Failed',
	syncingMarket: 'Syncing %s…',
	syncMarketDone: 'Synced %s (%s symbols)',
	syncMarketSkipped: 'Skipped %s — manual snapshots are not synced.',
	marketSyncDone: 'Sync complete.',
	syncingMailPoet: 'Syncing with MailPoet…',
	importingMailPoet: 'Importing from MailPoet…',
	installing: 'Installing…',
	install: 'Install',
	installFailed: 'Installation failed. Please try again.',
	seoSatisfied: 'An SEO plugin is already active, so installing another one is not needed.',
	avatarUploading: 'Uploading...',
	avatarSaved: 'Avatar saved.',
	avatarRemoved: 'Avatar removed.',
	avatarUploadFailed: 'The avatar could not be uploaded. Please try again.',
	avatarCropFailed: 'The image could not be processed. Please try another image.',
	avatarNoFile: 'Choose an image first.',
	avatarNoUser: 'Choose a user first.',
};

function adminData(): AdminData | null {
	if (typeof kkAdminData === 'undefined' || !kkAdminData) {
		return null;
	}
	if (!kkAdminData.ajaxUrl || !kkAdminData.nonce) {
		return null;
	}
	return kkAdminData;
}

function adminStrings(): AdminStrings {
	const strings = adminData()?.strings;
	return {
		ready: strings?.ready ?? FALLBACK_STRINGS.ready,
		failed: strings?.failed ?? FALLBACK_STRINGS.failed,
		notDownloaded: strings?.notDownloaded ?? FALLBACK_STRINGS.notDownloaded,
		downloadFailed: strings?.downloadFailed ?? FALLBACK_STRINGS.downloadFailed,
		adminDataMissing: strings?.adminDataMissing ?? FALLBACK_STRINGS.adminDataMissing,
		syncingSource: strings?.syncingSource ?? FALLBACK_STRINGS.syncingSource,
		syncStepDone: strings?.syncStepDone ?? FALLBACK_STRINGS.syncStepDone,
		syncStepLatest: strings?.syncStepLatest ?? FALLBACK_STRINGS.syncStepLatest,
		syncDone: strings?.syncDone ?? FALLBACK_STRINGS.syncDone,
		loadingPreview: strings?.loadingPreview ?? FALLBACK_STRINGS.loadingPreview,
		loadingChart: strings?.loadingChart ?? FALLBACK_STRINGS.loadingChart,
		editKickerHint: strings?.editKickerHint ?? FALLBACK_STRINGS.editKickerHint,
		editTitleHint: strings?.editTitleHint ?? FALLBACK_STRINGS.editTitleHint,
		previewFailed: strings?.previewFailed ?? FALLBACK_STRINGS.previewFailed,
		savingTemplate: strings?.savingTemplate ?? FALLBACK_STRINGS.savingTemplate,
		saving: strings?.saving ?? FALLBACK_STRINGS.saving,
		close: strings?.close ?? FALLBACK_STRINGS.close,
		editDateLineHint: strings?.editDateLineHint ?? FALLBACK_STRINGS.editDateLineHint,
		editStatHint: strings?.editStatHint ?? FALLBACK_STRINGS.editStatHint,
		editHeaderHint: strings?.editHeaderHint ?? FALLBACK_STRINGS.editHeaderHint,
		insertResolvesTo: strings?.insertResolvesTo ?? FALLBACK_STRINGS.insertResolvesTo,
		insertInto: strings?.insertInto ?? FALLBACK_STRINGS.insertInto,
		insertTargetDateLine: strings?.insertTargetDateLine ?? FALLBACK_STRINGS.insertTargetDateLine,
		insertTargetTitle: strings?.insertTargetTitle ?? FALLBACK_STRINGS.insertTargetTitle,
		insertTargetSellNote: strings?.insertTargetSellNote ?? FALLBACK_STRINGS.insertTargetSellNote,
		insertTargetBuybackNote: strings?.insertTargetBuybackNote ?? FALLBACK_STRINGS.insertTargetBuybackNote,
		insertTargetPerformanceNote: strings?.insertTargetPerformanceNote ?? FALLBACK_STRINGS.insertTargetPerformanceNote,
		insertNoTableTarget: strings?.insertNoTableTarget ?? FALLBACK_STRINGS.insertNoTableTarget,
		insertConfirm: strings?.insertConfirm ?? FALLBACK_STRINGS.insertConfirm,
		menuCut: strings?.menuCut ?? FALLBACK_STRINGS.menuCut,
		menuCopy: strings?.menuCopy ?? FALLBACK_STRINGS.menuCopy,
		menuSelectAll: strings?.menuSelectAll ?? FALLBACK_STRINGS.menuSelectAll,
		searching: strings?.searching ?? FALLBACK_STRINGS.searching,
		noResults: strings?.noResults ?? FALLBACK_STRINGS.noResults,
		showingOf: strings?.showingOf ?? FALLBACK_STRINGS.showingOf,
		fastSearchStarting: strings?.fastSearchStarting ?? FALLBACK_STRINGS.fastSearchStarting,
		fastSearchBuilding: strings?.fastSearchBuilding ?? FALLBACK_STRINGS.fastSearchBuilding,
		fastSearchProgress: strings?.fastSearchProgress ?? FALLBACK_STRINGS.fastSearchProgress,
		fastSearchDone: strings?.fastSearchDone ?? FALLBACK_STRINGS.fastSearchDone,
		fastSearchDoneErrors: strings?.fastSearchDoneErrors ?? FALLBACK_STRINGS.fastSearchDoneErrors,
		fastSearchRunning: strings?.fastSearchRunning ?? FALLBACK_STRINGS.fastSearchRunning,
		fastSearchError: strings?.fastSearchError ?? FALLBACK_STRINGS.fastSearchError,
		fastSearchInstalled: strings?.fastSearchInstalled ?? FALLBACK_STRINGS.fastSearchInstalled,
		fastSearchFailed: strings?.fastSearchFailed ?? FALLBACK_STRINGS.fastSearchFailed,
		syncingMarket: strings?.syncingMarket ?? FALLBACK_STRINGS.syncingMarket,
		syncMarketDone: strings?.syncMarketDone ?? FALLBACK_STRINGS.syncMarketDone,
		syncMarketSkipped: strings?.syncMarketSkipped ?? FALLBACK_STRINGS.syncMarketSkipped,
		marketSyncDone: strings?.marketSyncDone ?? FALLBACK_STRINGS.marketSyncDone,
		syncingMailPoet: strings?.syncingMailPoet ?? FALLBACK_STRINGS.syncingMailPoet,
		importingMailPoet: strings?.importingMailPoet ?? FALLBACK_STRINGS.importingMailPoet,
		installing: strings?.installing ?? FALLBACK_STRINGS.installing,
		install: strings?.install ?? FALLBACK_STRINGS.install,
		installFailed: strings?.installFailed ?? FALLBACK_STRINGS.installFailed,
		seoSatisfied: strings?.seoSatisfied ?? FALLBACK_STRINGS.seoSatisfied,
		avatarUploading: strings?.avatarUploading ?? FALLBACK_STRINGS.avatarUploading,
		avatarSaved: strings?.avatarSaved ?? FALLBACK_STRINGS.avatarSaved,
		avatarRemoved: strings?.avatarRemoved ?? FALLBACK_STRINGS.avatarRemoved,
		avatarUploadFailed: strings?.avatarUploadFailed ?? FALLBACK_STRINGS.avatarUploadFailed,
		avatarCropFailed: strings?.avatarCropFailed ?? FALLBACK_STRINGS.avatarCropFailed,
		avatarNoFile: strings?.avatarNoFile ?? FALLBACK_STRINGS.avatarNoFile,
		avatarNoUser: strings?.avatarNoUser ?? FALLBACK_STRINGS.avatarNoUser,
	};
}

/* Fill %s placeholders in order (one replacement per argument). */
function formatTemplate(template: string, ...args: Array<string | number>): string {
	let out = template;
	for (const arg of args) {
		out = out.replace('%s', String(arg));
	}
	return out;
}

function errorMessage(error: unknown): string {
	return error instanceof Error && error.message !== '' ? error.message : adminStrings().downloadFailed;
}

function formatFailed(message: string): string {
	return adminStrings().failed.replace('%s', message);
}

/*
 * Replace the status text of one row, keeping its <strong> label.
 * Rows render as "<strong>Label</strong>: Status", so rebuilding the
 * text node after the label is enough.
 */
function setRowStatus(row: HTMLLIElement, status: string): void {
	const label = row.querySelector('strong');
	row.textContent = '';
	if (label) {
		row.appendChild(label);
	}
	row.appendChild(document.createTextNode(`: ${status}`));
}

function setButtonsDisabled(downloadButton: HTMLButtonElement, clearButton: HTMLButtonElement, disabled: boolean): void {
	downloadButton.disabled = disabled;
	clearButton.disabled = disabled;
}

/*
 * The font ids the Customizer currently holds for the two font
 * settings - including unsaved changes, which the server cannot see
 * yet. Null outside the Customizer (widgets screen), where
 * wp.customize does not exist.
 */
function currentFontIds(): { body: string; headings: string } | null {
	if (typeof wp === 'undefined' || !wp.customize) {
		return null;
	}
	const body = wp.customize('kk_font_body');
	const headings = wp.customize('kk_font_headings');
	if (!body || !headings) {
		return null;
	}
	const bodyId = body.get();
	const headingsId = headings.get();
	if (typeof bodyId !== 'string' || typeof headingsId !== 'string') {
		return null;
	}
	return { body: bodyId, headings: headingsId };
}

/*
 * Monotonic token so overlapping refreshes cannot resolve out of
 * order: only the newest refresh may swap the list in.
 */
let refreshToken = 0;

/*
 * Re-fetch the status list from the server and swap it in, then
 * re-wire the buttons - the server renders the list, so the markup
 * (rows, button data, translated strings) is always current.
 */
async function refreshStatus(container: HTMLElement): Promise<void> {
	const config = adminData();
	if (!config) {
		return;
	}
	const token = ++refreshToken;
	const fonts = currentFontIds();
	const params: Record<string, string> = fonts ? { body: fonts.body, headings: fonts.headings } : {};
	try {
		const data = await postAjax<{ html: string }>(config, 'kk_fonts_status', params);
		if (token !== refreshToken) {
			return;
		}
		if (typeof data.html !== 'string') {
			return;
		}
		container.innerHTML = data.html;
		bindFontsControls(container);
	} catch (error) {
		console.warn('Could not refresh the font status list.', error);
	}
}

async function downloadFonts(
	container: HTMLElement,
	downloadButton: HTMLButtonElement,
	clearButton: HTMLButtonElement,
	ids: string[],
	rows: HTMLLIElement[],
): Promise<void> {
	setButtonsDisabled(downloadButton, clearButton, true);
	try {
		const config = adminData();
		if (!config) {
			throw new Error(adminStrings().adminDataMissing);
		}
		const strings = adminStrings();
		for (let i = 0; i < ids.length; i += 1) {
			const id = ids[i] as string;
			const row = rows[i];
			try {
				await postAjax(config, 'kk_download_font', { font: id });
				if (row) {
					setRowStatus(row, strings.ready);
				}
			} catch (error) {
				if (row) {
					setRowStatus(row, formatFailed(errorMessage(error)));
				}
			}
		}
		/* Server state is the truth - re-fetch so the list matches it. */
		await refreshStatus(container);
	} finally {
		setButtonsDisabled(downloadButton, clearButton, false);
	}
}

async function clearFonts(
	container: HTMLElement,
	downloadButton: HTMLButtonElement,
	clearButton: HTMLButtonElement,
	rows: HTMLLIElement[],
): Promise<void> {
	setButtonsDisabled(downloadButton, clearButton, true);
	try {
		const config = adminData();
		if (!config) {
			throw new Error(adminStrings().adminDataMissing);
		}
		await postAjax(config, 'kk_clear_fonts');
		rows.forEach((row) => setRowStatus(row, adminStrings().notDownloaded));
		/* Server state is the truth - re-fetch so the list matches it. */
		await refreshStatus(container);
	} catch (error) {
		console.warn('Could not clear the downloaded fonts.', error);
	} finally {
		setButtonsDisabled(downloadButton, clearButton, false);
	}
}

function bindFontsControls(container: HTMLElement): void {
	const downloadButton = container.querySelector<HTMLButtonElement>('[data-kk-font-action="download"]');
	const clearButton = container.querySelector<HTMLButtonElement>('[data-kk-font-action="clear"]');
	if (!downloadButton || !clearButton) {
		return;
	}

	const ids = (downloadButton.dataset.kkFonts ?? '').split(/\s+/).filter((id) => id !== '');
	const rows = Array.from(container.querySelectorAll('li'));

	/* Nothing to download when no Google font is selected. */
	downloadButton.disabled = ids.length === 0;

	downloadButton.addEventListener('click', () => {
		void downloadFonts(container, downloadButton, clearButton, ids, rows);
	});
	clearButton.addEventListener('click', () => {
		void clearFonts(container, downloadButton, clearButton, rows);
	});
}

/*
 * When either font setting changes in the Customizer, re-fetch the
 * list with the new selection. Outside the Customizer wp.customize
 * does not exist and there is nothing to watch.
 */
function watchFontSettings(container: HTMLElement): void {
	if (typeof wp === 'undefined' || !wp.customize) {
		return;
	}
	for (const setting of ['kk_font_body', 'kk_font_headings']) {
		wp.customize(setting, (value) => {
			value.bind(() => {
				void refreshStatus(container);
			});
		});
	}
}

/* The server's answer to an AJAX install: the row's new state, so
 * the page updates in place without a reload. */
interface RecPluginsInstallData {
	slug: string;
	status: string;
	pillText: string;
	pillClass: string;
	formHtml: string;
	category: string;
	categorySatisfied: boolean;
	categoryNote: string;
}

function clearRecPluginError(row: HTMLElement): void {
	row.querySelector('.kk-rec-error')?.remove();
}

function showRecPluginError(row: HTMLElement, message: string): void {
	clearRecPluginError(row);
	const error = document.createElement('p');
	error.className = 'kk-rec-error';
	error.setAttribute('role', 'alert');
	error.textContent = message;
	row.appendChild(error);
}

/*
 * The SEO section's satisfied note: installing never activates, so
 * an install leaves it as it is - but the server is the source of
 * truth, so the note follows whatever it reports.
 */
function updateRecPluginCategoryNote(row: HTMLElement, data: RecPluginsInstallData): void {
	if (data.category !== 'seo' || data.categoryNote === '') {
		return;
	}
	const section = row.closest('section');
	if (!section) {
		return;
	}
	const existing = section.querySelector('.kk-rec-seo-note');
	if (data.categorySatisfied) {
		if (!existing) {
			const note = document.createElement('p');
			note.className = 'kk-setup-stack-status kk-rec-seo-note';
			note.textContent = data.categoryNote;
			const list = section.querySelector('.kk-rec-list');
			if (list) {
				list.before(note);
			} else {
				section.appendChild(note);
			}
		}
	} else if (existing) {
		existing.remove();
	}
}

async function installRecPlugin(config: AdminData, form: HTMLFormElement): Promise<void> {
	const row = form.closest<HTMLElement>('li.kk-rec-plugin');
	const button = form.querySelector<HTMLButtonElement>('button[type="submit"]');
	const slugInput = form.querySelector<HTMLInputElement>('input[name="slug"]');
	if (!row || !button || !slugInput || slugInput.value === '') {
		return;
	}
	const strings = adminStrings();
	const originalLabel = button.textContent ?? strings.install;
	const slug = slugInput.value;
	button.disabled = true;
	button.textContent = strings.installing;
	const spinner = document.createElement('span');
	spinner.className = 'spinner is-active kk-rec-spinner';
	form.appendChild(spinner);
	clearRecPluginError(row);
	try {
		const data = await postAjax<RecPluginsInstallData>(config, 'kk_rec_plugins_install_ajax', { slug });
		const pill = row.querySelector('.kk-setup-pill');
		if (pill) {
			pill.textContent = data.pillText;
			pill.className = `kk-setup-pill ${data.pillClass}`;
		}
		/* The server renders the Activate form, so the markup -
		 * including its fresh nonce - never drifts from the page's
		 * own render. The form needs no JS of its own: activation
		 * stays the plain admin-post form. */
		if (data.formHtml !== '') {
			form.outerHTML = data.formHtml;
		} else {
			form.remove();
		}
		updateRecPluginCategoryNote(row, data);
	} catch (error) {
		showRecPluginError(row, error instanceof Error && error.message !== '' ? error.message : strings.installFailed);
		button.disabled = false;
		button.textContent = originalLabel;
	} finally {
		spinner.remove();
	}
}

/*
 * Install forms on the Recommended Plugins page post through AJAX
 * and update the row in place; the Activate forms are left alone -
 * activation stays the plain admin-post form. Without JS the
 * install forms submit normally to admin-post.
 */
function initRecommendedPlugins(): void {
	const config = adminData();
	if (!config) {
		return;
	}
	const forms = Array.from(
		document.querySelectorAll<HTMLFormElement>('form.kk-rec-form input[name="action"][value="kk_rec_plugins_install"]'),
	)
		.map((input) => input.closest('form'))
		.filter((form): form is HTMLFormElement => form !== null);
	for (const form of forms) {
		form.addEventListener('submit', (event) => {
			event.preventDefault();
			void installRecPlugin(config, form);
		});
	}
}

function initAdmin(): void {
	/* One broken widget must never kill the rest: the gold sync
	 * button once sat dead with no error at all because an
	 * earlier init threw before initGoldSync ran. Each init is
	 * independent, so a failure is logged and the rest still run. */
	const inits = [
		initTermPickers,
		initSelect2TermFields,
		initProviderPickers,
		initMenuIconPickers,
		initAgendaWidgetFields,
		initGoldSync,
		initMarketSync,
		initMailPoetSync,
		initGoldSummaryChart,
		initFastSearchBuild,
		initDataDeskPreview,
		initDataDeskAjaxSave,
		initDataDeskWidgetPreview,
		initDataDeskPopupPreview,
		initSidebarSettingsPopup,
		initSetupFileUpload,
		initCustomAvatars,
		initCustomAvatarRolesToggle,
		initSelect2PlainPickers,
		initRecommendedPlugins,
	];

	for (const init of inits) {
		try {
			init();
		} catch (error) {
			console.error(error);
		}
	}

	if (!adminData()) {
		return;
	}

	const container = document.getElementById('kk-fonts-status');
	if (!container) {
		return;
	}

	bindFontsControls(container);
	watchFontSettings(container);
}

/* The site colour scheme for the Data Desk 'auto' palette, resolved
 * the same way as the frontend (main.ts): the stored preference
 * (localStorage 'kk-color-scheme') wins, otherwise the OS scheme.
 * The frontend sets html[data-color-scheme]; the admin does not, so
 * the preview containers carry the attribute instead. */
function resolveAdminScheme(): 'light' | 'dark' {
	const stored = window.localStorage.getItem('kk-color-scheme');
	if (stored === 'light' || stored === 'dark') {
		return stored;
	}
	return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
}

/**
 * Live Data Desk preview on the Data Desk Templates form.
 *
 * The form is a top bar (name, kind, symbol/days or brands,
 * palette, Save) over the live preview - and the preview IS the
 * editor: the kicker and title are edited inline there. The preview
 * shows the real panel / table markup with sample data (the server
 * renders the first one). Every field change - kind, symbol, days,
 * brands, palette, title, kicker, stat texts, hidden blocks -
 * re-renders it through kk_data_desk_preview, debounced so typing
 * does not fire a request per keystroke. The brands picker is a chip
 * UI over the hidden select and never fires `change` on it, so clicks
 * in its wrapper refresh too. The palette is a segmented control of
 * radios synced into the hidden #kk-template-palette input. A failed
 * refresh keeps the last good preview and reports the error under
 * the box.
 *
 * The preview kicker, title and date line are edited inline:
 * none has a visible form row (all are hidden inputs) - the
 * preview IS the editor. Clicking any of the three texts edits it
 * in place; Enter or blur commits into the hidden field and
 * refreshes the preview, Escape cancels and restores the text.
 * The three stat blocks work the same way (their label and note
 * write into hidden stat_* fields), and each carries an eye
 * toggle that hides the block (dimmed in the editor, gone on the
 * frontend) or shows it again. A table template's three column
 * headers work the same way again (they write into hidden
 * header_* fields); clearing a header means empty (the default
 * label). The container carries
 * data-color-scheme so the 'auto' palette follows the site scheme
 * in the admin preview too.
 */
function initDataDeskPreview(): void {
	const config = adminData();
	if (!config) {
		return;
	}
	const container = document.querySelector<HTMLElement>('[data-kk-data-desk-preview]');
	if (!container) {
		return;
	}
	const kind = document.getElementById('kk-template-kind') as HTMLSelectElement | null;
	const symbol = document.getElementById('kk-template-symbol') as HTMLSelectElement | null;
	const days = document.getElementById('kk-template-days') as HTMLInputElement | null;
	const brands = document.getElementById('kk-template-brands') as HTMLSelectElement | null;
	const palette = document.getElementById('kk-template-palette') as HTMLInputElement | null;
	const title = document.getElementById('kk-template-title') as HTMLInputElement | null;
	const kicker = document.getElementById('kk-template-kicker') as HTMLInputElement | null;
	const dateLine = document.getElementById('kk-template-date-line') as HTMLInputElement | null;
	const hiddenBlocks = document.getElementById('kk-template-hidden-blocks') as HTMLInputElement | null;
	const placeholderDateFormat = document.getElementById('kk-template-placeholder-date-format') as HTMLInputElement | null;
	const placeholderPercent = document.getElementById('kk-template-placeholder-percent') as HTMLInputElement | null;
	const placeholderZoneColor = document.getElementById('kk-template-placeholder-zone-color') as HTMLInputElement | null;
	const tableStyle = document.getElementById('kk-template-table-style') as HTMLSelectElement | null;
	const titleDisplay = document.getElementById('kk-template-title-display') as HTMLSelectElement | null;
	const fontSize = document.getElementById('kk-template-font-size') as HTMLInputElement | null;
	const cellPadding = document.getElementById('kk-template-cell-padding') as HTMLInputElement | null;
	const chartAnimate = document.getElementById('kk-template-chart-animate') as HTMLInputElement | null;
	const headerBg = document.getElementById('kk-template-header-bg') as HTMLInputElement | null;
	const headerText = document.getElementById('kk-template-header-text') as HTMLInputElement | null;
	const chartColorInputs = Array.from(document.querySelectorAll<HTMLInputElement>('input[data-kk-chart-color]'));
	if (!kind || !symbol || !days || !brands || !palette || !title || !kicker || !dateLine || !hiddenBlocks || !placeholderDateFormat || !placeholderPercent || !placeholderZoneColor || !tableStyle || !titleDisplay || !fontSize || !cellPadding || !chartAnimate || !headerBg || !headerText) {
		return;
	}
	/* Per-block stat texts, one hidden input per label + sub-line.
	 * The keys match the data-kk-stat-field attributes the panel
	 * template renders (sell-label, sell-sub, ...). */
	const statBlocks = ['sell', 'buyback', 'performance'];
	const statInputs: Record<string, HTMLInputElement> = {};
	for (const block of statBlocks) {
		for (const field of ['label', 'sub']) {
			const input = document.getElementById(`kk-template-stat-${block}-${field}`) as HTMLInputElement | null;
			if (!input) {
				return;
			}
			statInputs[`${block}-${field}`] = input;
		}
	}
	/* Per-header table texts, one hidden input per column. The
	 * keys match the data-kk-header-field attributes the table
	 * template renders (brand, price, updated). */
	const headerFields = ['brand', 'price', 'updated'];
	const headerInputs: Record<string, HTMLInputElement> = {};
	for (const field of headerFields) {
		const input = document.getElementById(`kk-template-header-${field}`) as HTMLInputElement | null;
		if (!input) {
			return;
		}
		headerInputs[field] = input;
	}

	const status = document.createElement('p');
	status.className = 'description';
	container.after(status);

	let timer: number | null = null;
	let lastGood = container.innerHTML;

	/* The 'auto' palette reads this attribute (see the --auto rules
	 * in gold-markets.css); the refresh replaces the inner HTML, not
	 * the container, so it survives re-renders. */
	container.setAttribute('data-color-scheme', resolveAdminScheme());

	/* The discoverability hint for the inline editing (a title
	 * tooltip on each editable text). Re-applied after every
	 * refresh, which replaces the preview DOM. */
	const markEditable = (): void => {
		const kickerEl = container.querySelector('.kk-data-desk-kicker');
		if (kickerEl) {
			kickerEl.setAttribute('title', adminStrings().editKickerHint);
		}
		const titleEl = container.querySelector('.kk-data-desk-title');
		if (titleEl) {
			titleEl.setAttribute('title', adminStrings().editTitleHint);
		}
		const dateLineEl = container.querySelector('.kk-data-desk-subtitle[data-kk-date-line]');
		if (dateLineEl) {
			dateLineEl.setAttribute('title', adminStrings().editDateLineHint);
		}
		container.querySelectorAll('[data-kk-stat-field]').forEach((el) => {
			el.setAttribute('title', adminStrings().editStatHint);
		});
		container.querySelectorAll('[data-kk-header-field]').forEach((el) => {
			el.setAttribute('title', adminStrings().editHeaderHint);
		});
	};

	/* An explicit save (the field popup's Save) refreshes
	 * immediately; the 300ms debounce is only for focusout and
	 * typing, where a request per keystroke would spam the
	 * server. A debounced save left the preview showing the old
	 * text while the user was already looking at it. A quiet
	 * refresh skips the slow-loading dim and status line: the
	 * caller already patched the preview in place, so there is
	 * nothing to wait on visibly. */
	const refresh = (immediate = false, quiet = false): void => {
		if (timer !== null) {
			window.clearTimeout(timer);
			timer = null;
		}
		const send = (): void => {
			const params: Record<string, string> = {
				kind: kind.value,
				symbol: symbol.value,
				days: days.value,
				palette: palette.value,
				title: title.value,
				kicker: kicker.value,
				date_line: dateLine.value,
				brands: Array.from(brands.selectedOptions)
					.map((option) => option.value)
					.join(','),
				hidden_blocks: hiddenBlocks.value,
				placeholder_date_format: placeholderDateFormat.value,
				placeholder_percent: placeholderPercent.value,
				placeholder_zone_color: placeholderZoneColor.value,
				table_style: tableStyle.value,
				title_display: titleDisplay.value,
				font_size: fontSize.value,
				cell_padding: cellPadding.value,
				chart_animate: chartAnimate.checked ? '1' : '0',
				header_bg: headerBg.value,
				header_text: headerText.value,
			};
			for (const input of chartColorInputs) {
				const slug = input.getAttribute('data-kk-chart-color');
				if (slug) {
					params[`chart_color_${slug}`] = input.value;
				}
			}
			for (const [key, input] of Object.entries(statInputs)) {
				params[`stat_${key.replace('-', '_')}`] = input.value;
			}
			for (const [key, input] of Object.entries(headerInputs)) {
				params[`header_${key}`] = input.value;
			}
			/* Quiet refresh: the loading dim + status line only
			 * appear when the request actually takes a while, so
			 * a fast focusout refresh never flashes the preview
			 * or shifts the page below it. A quiet refresh (the
			 * popup Save, whose in-place patch already shows
			 * the new text) never shows them at all. */
			let slowTimer: number | null = null;
			if (!quiet) {
				slowTimer = window.setTimeout(() => {
					container.classList.add('is-loading');
					status.textContent = adminStrings().loadingPreview;
				}, 500);
			}
			void postAjax<{ html: string }>(config, 'kk_data_desk_preview', params)
				.then((data) => {
					container.innerHTML = data.html;
					lastGood = data.html;
					status.textContent = '';
					markEditable();
				})
				.catch((error: unknown) => {
					container.innerHTML = lastGood;
					markEditable();
					status.textContent = errorMessage(error);
				})
				.finally(() => {
					if (slowTimer !== null) {
						window.clearTimeout(slowTimer);
						slowTimer = null;
					}
					container.classList.remove('is-loading');
				});
		};
		if (immediate) {
			send();
			return;
		}
		timer = window.setTimeout(send, 300);
	};

	/* Inline editing of the preview kicker + title + table
	 * headers, delegated on the container because every refresh
	 * replaces the preview DOM. Click to edit (text selected),
	 * Enter or blur commits the text into the hidden field and
	 * refreshes the preview, Escape cancels and restores the
	 * previous text. The edit starts from the RAW stored value
	 * (the hidden field), not the resolved text the preview
	 * shows, so placeholders survive the round-trip; an empty
	 * stored value edits the resolved text the preview shows
	 * instead, so the title never vanishes on click. Clearing
	 * the title means empty
	 * (automatic title); clearing the kicker means empty
	 * (default 'Data Desk'); clearing a header means empty
	 * (the default label). The date line and the stat blocks
	 * edit through the popup below instead. */
	let editing: HTMLElement | null = null;
	let editingOriginal = '';
	/* The stat block (or 'date-line') the field popup is open
	 * on, if any - the popup fields map to its hidden inputs. */
	let fieldPopupBlock: string | null = null;

	/* Which hidden input an edited element writes into: kicker /
	 * title / date line by class, a stat label or note by its
	 * data-kk-stat-field attribute, a table header by its
	 * data-kk-header-field attribute, a field-popup field by the
	 * block the popup is open on. */
	const fieldForEdit = (el: HTMLElement): HTMLInputElement | null => {
		if (el.classList.contains('kk-data-desk-kicker')) {
			return kicker;
		}
		if (el.classList.contains('kk-data-desk-title')) {
			return title;
		}
		if (el.classList.contains('kk-data-desk-subtitle')) {
			return dateLine;
		}
		const statField = el.getAttribute('data-kk-stat-field');
		if (statField) {
			return statInputs[statField] ?? null;
		}
		const headerField = el.getAttribute('data-kk-header-field');
		if (headerField) {
			return headerInputs[headerField] ?? null;
		}
		if (el.hasAttribute('data-kk-field-popup-date-line')) {
			return dateLine;
		}
		if (fieldPopupBlock !== null) {
			if (el.hasAttribute('data-kk-field-popup-label')) {
				return statInputs[`${fieldPopupBlock}-label`] ?? null;
			}
			if (el.hasAttribute('data-kk-field-popup-sub')) {
				return statInputs[`${fieldPopupBlock}-sub`] ?? null;
			}
		}
		return null;
	};

	const finishEdit = (commit: boolean): void => {
		if (!editing) {
			return;
		}
		closePlaceholderMenu();
		closePlaceholderSuggest();
		const el = editing;
		editing = null;
		const field = fieldForEdit(el);
		if (commit && field) {
			field.value = el.textContent?.trim() ?? '';
		} else {
			el.textContent = editingOriginal;
		}
		el.removeAttribute('contenteditable');
		el.classList.remove('is-editing');
		el.removeAttribute('data-kk-placeholder');
		el.blur();
		if (commit && field) {
			refresh();
		}
	};

	container.addEventListener('click', (event) => {
		const target = (event.target as HTMLElement | null)?.closest?.(
			'.kk-data-desk-kicker, .kk-data-desk-title, th[data-kk-header-field]',
		) as HTMLElement | null;
		if (target) {
			if (editing === target) {
				return;
			}
			beginInlineEdit(target, { x: event.clientX, y: event.clientY });
			return;
		}
		/* The date line and the stat blocks open the field popup
		 * instead of an inline edit; the eye toggle is inside a
		 * stat block but belongs to its own handler below. */
		if ((event.target as HTMLElement | null)?.closest?.('[data-kk-stat-toggle]')) {
			return;
		}
		const popupTarget = (event.target as HTMLElement | null)?.closest?.(
			'.kk-data-desk-subtitle[data-kk-date-line], [data-kk-stat-block]',
		) as HTMLElement | null;
		if (!popupTarget) {
			return;
		}
		openFieldPopup(popupTarget, event.target as HTMLElement | null);
	});

	container.addEventListener('keydown', (event) => {
		if (!editing) {
			return;
		}
		if (event.key === 'Enter') {
			event.preventDefault();
			finishEdit(true);
		} else if (event.key === 'Escape') {
			event.preventDefault();
			finishEdit(false);
		}
	});

	/* Blur commits: a click on the other editable text blurs first
	 * (committing it) and the click handler then starts the new
	 * edit, so the two paths never double-commit. Only an edit
	 * inside this container commits here - the field popup's
	 * fields live outside it and commit through its own Save. */
	container.addEventListener('focusout', () => {
		if (editing && container.contains(editing)) {
			finishEdit(true);
		}
	});

	/* Eye toggle on each stat block: hides the block on the
	 * frontend, dims it in the editor so it can be un-hidden.
	 * The hidden list lives in #kk-template-hidden-blocks; the
	 * block dims immediately and the debounced refresh re-renders
	 * the preview (which swaps the eye icon) from the server. */
	container.addEventListener('click', (event) => {
		const button = (event.target as HTMLElement | null)?.closest?.(
			'[data-kk-stat-toggle]',
		) as HTMLButtonElement | null;
		if (!button) {
			return;
		}
		/* A pending refresh would replace the node mid-toggle. */
		if (timer !== null) {
			window.clearTimeout(timer);
			timer = null;
		}
		const key = button.getAttribute('data-kk-stat-toggle') ?? '';
		if (!statBlocks.includes(key)) {
			return;
		}
		const hidden = hiddenBlocks.value
			.split(',')
			.map((part) => part.trim())
			.filter((part) => part !== '');
		const at = hidden.indexOf(key);
		if (at >= 0) {
			hidden.splice(at, 1);
		} else {
			hidden.push(key);
		}
		hiddenBlocks.value = hidden.join(',');
		container
			.querySelector(`[data-kk-stat-block="${key}"]`)
			?.classList.toggle('kk-data-desk-stat--hidden', at < 0);
		refresh();
	});

	[kind, symbol, days, palette].forEach((el) => {
		el.addEventListener('change', () => {
			refresh();
		});
	});
	/* The palette is a segmented control in the top bar (radios),
	 * synced into the hidden #kk-template-palette input the
	 * refresh reads. A segment click updates the hidden value and
	 * fires its change listener, so the preview refreshes. The
	 * labels are WP buttons; the checked one also carries
	 * .button-primary, synced here and once at init. */
	const paletteRadios = document.querySelectorAll<HTMLInputElement>('input[name="kk_template_palette_ui"]');
	const syncPaletteButtons = (): void => {
		paletteRadios.forEach((radio) => {
			radio.nextElementSibling?.classList.toggle('button-primary', radio.checked);
		});
	};
	paletteRadios.forEach((radio) => {
		radio.addEventListener('change', () => {
			palette.value = radio.value;
			palette.dispatchEvent(new Event('change'));
			syncPaletteButtons();
		});
	});
	syncPaletteButtons();
	/* Placeholders: the settings popup holds the three choices
	 * (date format, percent type, zone colour); its Configure
	 * button lives in the Help tab and is bound document-wide.
	 * A choice writes into its hidden field and refreshes the
	 * preview at once. */
	const placeholderPopup = document.getElementById('kk-data-desk-placeholders-popup');
	if (placeholderPopup) {
		const closeButton = placeholderPopup.querySelector<HTMLButtonElement>(
			'[data-kk-placeholder-popup-close]',
		);
		let placeholderOpener: HTMLElement | null = null;
		const closePlaceholderPopup = (): void => {
			placeholderPopup.hidden = true;
			placeholderOpener?.focus();
			placeholderOpener = null;
		};
		document.addEventListener('click', (event) => {
			const button = (event.target as HTMLElement | null)?.closest?.('[data-kk-placeholder-configure]') as HTMLElement | null;
			if (!button) {
				return;
			}
			placeholderOpener = button;
			placeholderPopup.hidden = false;
			closeButton?.focus();
		});
		placeholderPopup.querySelectorAll('[data-kk-placeholder-popup-close]').forEach((el) => {
			el.addEventListener('click', closePlaceholderPopup);
		});
		document.addEventListener('keydown', (event) => {
			if (event.key === 'Escape' && !placeholderPopup.hidden) {
				closePlaceholderPopup();
			}
		});
		const placeholderChoice = (name: string, input: HTMLInputElement): void => {
			document.querySelectorAll<HTMLInputElement>(`input[name="${name}"]`).forEach((radio) => {
				radio.addEventListener('change', () => {
					input.value = radio.value;
					refresh();
				});
			});
		};
		placeholderChoice('kk_placeholder_date_format_ui', placeholderDateFormat);
		placeholderChoice('kk_placeholder_percent_ui', placeholderPercent);
		/* Zone colour: the keyword radios write their value; the
		 * Custom radio reveals a colour input whose hex is the
		 * value, and picking a colour checks Custom. */
		const zoneColorCustom = document.getElementById('kk-placeholder-zone-color-custom') as HTMLInputElement | null;
		const syncZoneColorCustom = (): void => {
			const custom = document.querySelector<HTMLInputElement>('input[name="kk_placeholder_zone_color_ui"][value="custom"]');
			if (zoneColorCustom) {
				zoneColorCustom.hidden = !(custom?.checked ?? false);
			}
		};
		document.querySelectorAll<HTMLInputElement>('input[name="kk_placeholder_zone_color_ui"]').forEach((radio) => {
			radio.addEventListener('change', () => {
				if (radio.value === 'custom' && zoneColorCustom) {
					placeholderZoneColor.value = zoneColorCustom.value;
				} else {
					placeholderZoneColor.value = radio.value;
				}
				syncZoneColorCustom();
				refresh();
			});
		});
		if (zoneColorCustom) {
			zoneColorCustom.addEventListener('input', () => {
				const custom = document.querySelector<HTMLInputElement>('input[name="kk_placeholder_zone_color_ui"][value="custom"]');
				if (custom) {
					custom.checked = true;
				}
				placeholderZoneColor.value = zoneColorCustom.value;
				syncZoneColorCustom();
				refresh();
			});
		}
		syncZoneColorCustom();
	}
	/* Placeholder menu + autocomplete on the capable fields only:
	 * the title ({label} and {day}), the date line (date
	 * tokens) and the stat notes (all tokens), in the preview
	 * and in the field popup. The kicker, stat labels and table
	 * headers resolve no tokens, so no menu or list ever opens
	 * on them. The token list comes from the JSON blob in the
	 * edit form (token + resolved sample per row), so there is
	 * no second list to drift; {day} is not in that blob, its
	 * sample is the days field. */
	interface PlaceholderToken {
		token: string;
		sample: string;
	}
	type TokenKind = 'title' | 'date' | 'stat';
	type PlaceholderMenuTarget = { kind: 'editable'; el: HTMLElement; tokenKind: TokenKind };
	type PlaceholderSuggestTarget = { kind: 'editable'; el: HTMLElement };
	const placeholderMenu = document.createElement('div');
	placeholderMenu.className = 'kk-data-desk-placeholder-menu';
	placeholderMenu.setAttribute('role', 'menu');
	placeholderMenu.hidden = true;
	placeholderMenu.addEventListener('contextmenu', (event) => {
		event.preventDefault();
	});
	document.body.append(placeholderMenu);
	const placeholderSuggest = document.createElement('div');
	placeholderSuggest.className = 'kk-data-desk-placeholder-suggest';
	placeholderSuggest.setAttribute('role', 'listbox');
	placeholderSuggest.hidden = true;
	placeholderSuggest.addEventListener('contextmenu', (event) => {
		event.preventDefault();
	});
	document.body.append(placeholderSuggest);
	let menuTarget: PlaceholderMenuTarget | null = null;
	let suggestTarget: PlaceholderSuggestTarget | null = null;
	let suggestItems: PlaceholderToken[] = [];
	let suggestActive = 0;
	let longPressTimer: number | null = null;
	let longPressPoint: { x: number; y: number } | null = null;
	const readPlaceholderTokens = (): PlaceholderToken[] => {
		const blob = document.getElementById('kk-data-desk-placeholder-tokens');
		if (!blob || !blob.textContent) {
			return [];
		}
		try {
			const parsed: unknown = JSON.parse(blob.textContent);
			if (!Array.isArray(parsed)) {
				return [];
			}
			return parsed
				.filter((entry): entry is PlaceholderToken => typeof entry === 'object' && entry !== null && typeof (entry as PlaceholderToken).token === 'string' && typeof (entry as PlaceholderToken).sample === 'string')
				.map((entry) => ({ token: entry.token, sample: entry.sample }));
		} catch {
			return [];
		}
	};
	/* The tokens a field takes: the title takes {label} and
	 * {day} only, the date line the date tokens, a stat note
	 * all of them. {day} is not in the blob, so it is appended
	 * with the days field as its sample. */
	const dateTokens = ['{start}', '{end}', '{date}', '{days}', '{year}'];
	const tokensForField = (kind: TokenKind): PlaceholderToken[] => {
		const all = readPlaceholderTokens();
		if (kind === 'stat') {
			return all;
		}
		if (kind === 'date') {
			const tokens = all.filter((entry) => dateTokens.includes(entry.token));
			tokens.push({ token: '{day}', sample: days.value });
			return tokens;
		}
		const tokens: PlaceholderToken[] = [];
		const label = all.find((entry) => entry.token === '{label}');
		if (label) {
			tokens.push(label);
		}
		tokens.push({ token: '{day}', sample: days.value });
		return tokens;
	};
	const filterTokens = (tokens: PlaceholderToken[], prefix: string): PlaceholderToken[] => {
		const needle = prefix.toLowerCase();
		return tokens.filter((entry) => entry.token.slice(1, -1).toLowerCase().startsWith(needle));
	};
	const capableInlineTarget = (el: HTMLElement | null): { el: HTMLElement; tokenKind: TokenKind } | null => {
		if (!el) {
			return null;
		}
		if (el.classList.contains('kk-data-desk-title')) {
			return { el, tokenKind: 'title' };
		}
		if (el.classList.contains('kk-data-desk-subtitle') && el.hasAttribute('data-kk-date-line')) {
			return { el, tokenKind: 'date' };
		}
		const statField = el.getAttribute('data-kk-stat-field');
		if (el.classList.contains('kk-data-desk-stat-note') && statField && statField.endsWith('-sub')) {
			return { el, tokenKind: 'stat' };
		}
		/* The field popup's own fields: its sub and date-line
		 * divs take tokens like their preview counterparts; its
		 * label div resolves none, so no menu opens on it. */
		if (el.hasAttribute('data-kk-field-popup-sub')) {
			return { el, tokenKind: 'stat' };
		}
		if (el.hasAttribute('data-kk-field-popup-date-line')) {
			return { el, tokenKind: 'date' };
		}
		return null;
	};
	const placeCaretAtPoint = (target: HTMLElement, x: number, y: number): void => {
		const selection = window.getSelection();
		if (!selection) {
			return;
		}
		let range = document.caretRangeFromPoint(x, y);
		if (!range) {
			const position = document.caretPositionFromPoint(x, y);
			if (position) {
				range = document.createRange();
				range.setStart(position.offsetNode, position.offset);
				range.collapse(true);
			}
		}
		if (range && target.contains(range.startContainer)) {
			/* A right-click inside the current selection keeps
			 * it, so Cut / Copy act on what the user selected
			 * instead of on a caret the click just placed. */
			if (!selection.isCollapsed && selection.rangeCount > 0) {
				const selected = selection.getRangeAt(0);
				if (selected.isPointInRange(range.startContainer, range.startOffset)) {
					return;
				}
			}
			range.collapse(true);
			selection.removeAllRanges();
			selection.addRange(range);
			return;
		}
		const end = document.createRange();
		end.selectNodeContents(target);
		end.collapse(false);
		selection.removeAllRanges();
		selection.addRange(end);
	};
	const beginInlineEdit = (target: HTMLElement, atPoint: { x: number; y: number } | null): void => {
		/* A pending refresh would replace the node mid-edit. */
		if (timer !== null) {
			window.clearTimeout(timer);
			timer = null;
		}
		if (editing) {
			finishEdit(true);
		}
		editing = target;
		/* The edit starts from the RAW stored value, not the
		 * resolved text the preview shows, so a placeholder
		 * survives the round-trip; the resolved text stays as
		 * the placeholder for an empty field and as the
		 * Escape-restore text. An empty stored value would
		 * wipe the resolved text the user sees, so the edit
		 * starts from the displayed text instead. */
		editingOriginal = target.textContent ?? '';
		const field = fieldForEdit(target);
		if (field) {
			if (field.value.trim() !== '') {
				target.textContent = field.value;
			}
			target.setAttribute('data-kk-placeholder', editingOriginal);
		}
		target.setAttribute('contenteditable', 'true');
		target.classList.add('is-editing');
		target.focus();
		if (atPoint) {
			placeCaretAtPoint(target, atPoint.x, atPoint.y);
		} else {
			window.getSelection()?.selectAllChildren(target);
		}
	};
	const prefixRangeInEditable = (el: HTMLElement): { range: Range; prefix: string } | null => {
		const selection = window.getSelection();
		if (!selection || selection.rangeCount === 0) {
			return null;
		}
		const caret = selection.getRangeAt(0);
		if (!caret.collapsed || !el.contains(caret.startContainer)) {
			return null;
		}
		const before = document.createRange();
		before.selectNodeContents(el);
		before.setEnd(caret.startContainer, caret.startOffset);
		const textBefore = before.toString();
		const match = /\{([A-Za-z0-9_]*)$/.exec(textBefore);
		if (!match) {
			return null;
		}
		const tokenStart = textBefore.length - match[0].length;
		const walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
		let seen = 0;
		let current = walker.nextNode() as Text | null;
		while (current) {
			if (seen + current.length >= tokenStart) {
				const range = document.createRange();
				range.setStart(current, tokenStart - seen);
				range.setEnd(caret.startContainer, caret.startOffset);
				return { range, prefix: match[1] };
			}
			seen += current.length;
			current = walker.nextNode() as Text | null;
		}
		return null;
	};
	/* A pick replaces a half-typed "{prefix" at the caret instead
	 * of leaving it in front of the token; with no prefix it
	 * replaces the selection, like the Insert buttons. */
	const insertTokenAtCaret = (token: string): void => {
		if (!editing) {
			return;
		}
		const selection = window.getSelection();
		const prefixed = prefixRangeInEditable(editing);
		if (prefixed && selection) {
			prefixed.range.deleteContents();
			prefixed.range.insertNode(document.createTextNode(token));
			prefixed.range.collapse(false);
			selection.removeAllRanges();
			selection.addRange(prefixed.range);
			return;
		}
		if (selection && selection.rangeCount > 0) {
			const range = selection.getRangeAt(0);
			if (editing.contains(range.commonAncestorContainer)) {
				range.deleteContents();
				range.insertNode(document.createTextNode(token));
				range.collapse(false);
				selection.removeAllRanges();
				selection.addRange(range);
				return;
			}
		}
		editing.append(document.createTextNode(token));
	};
	const closePlaceholderMenu = (): void => {
		if (placeholderMenu.hidden) {
			return;
		}
		placeholderMenu.hidden = true;
		menuTarget = null;
	};
	const closePlaceholderSuggest = (): void => {
		if (placeholderSuggest.hidden) {
			return;
		}
		placeholderSuggest.hidden = true;
		suggestTarget = null;
		suggestItems = [];
	};
	const showPopoverAt = (el: HTMLElement, x: number, y: number): void => {
		el.style.left = `${x}px`;
		el.style.top = `${y}px`;
		el.hidden = false;
		const rect = el.getBoundingClientRect();
		el.style.left = `${Math.max(8, Math.min(x, window.innerWidth - rect.width - 8))}px`;
		el.style.top = `${Math.max(8, Math.min(y, window.innerHeight - rect.height - 8))}px`;
	};
	const placeholderItemButton = (
		entry: PlaceholderToken,
		itemClass: string,
		sampleClass: string,
		role: string,
		onPick: (token: string) => void,
	): HTMLButtonElement => {
		const item = document.createElement('button');
		item.type = 'button';
		item.className = itemClass;
		item.setAttribute('role', role);
		const code = document.createElement('code');
		code.textContent = entry.token;
		const sample = document.createElement('span');
		sample.className = sampleClass;
		sample.textContent = entry.sample;
		item.append(code, sample);
		item.addEventListener('mousedown', (event) => {
			/* Keep the focus (and selection) in the field: a plain
			 * click would blur it first and the edit would commit
			 * before the token lands. */
			event.preventDefault();
			event.stopPropagation();
			onPick(entry.token);
		});
		return item;
	};
	const copyText = (text: string): void => {
		if (text === '') {
			return;
		}
		/* The async clipboard API is the current way to write; the
		 * old execCommand path covers browsers that refuse it. */
		if (navigator.clipboard?.writeText) {
			navigator.clipboard.writeText(text).catch(() => {
				document.execCommand('copy');
			});
			return;
		}
		document.execCommand('copy');
	};
	const menuHasSelection = (target: PlaceholderMenuTarget): boolean => {
		const selection = window.getSelection();
		if (!selection || selection.rangeCount === 0 || selection.isCollapsed) {
			return false;
		}
		return target.el.contains(selection.getRangeAt(0).commonAncestorContainer);
	};
	const menuActionButton = (label: string, action: 'cut' | 'copy' | 'select-all', disabled: boolean): HTMLButtonElement => {
		const item = document.createElement('button');
		item.type = 'button';
		item.className = 'kk-data-desk-placeholder-menu-item';
		item.setAttribute('role', 'menuitem');
		item.textContent = label;
		item.disabled = disabled;
		item.addEventListener('mousedown', (event) => {
			event.preventDefault();
			event.stopPropagation();
			runMenuAction(action);
		});
		return item;
	};
	const runMenuAction = (action: 'cut' | 'copy' | 'select-all'): void => {
		const target = menuTarget;
		closePlaceholderMenu();
		if (!target) {
			return;
		}
		const el = target.el;
		if (action === 'select-all') {
			window.getSelection()?.selectAllChildren(el);
			el.focus();
			return;
		}
		const selection = window.getSelection();
		if (!selection || selection.rangeCount === 0 || selection.isCollapsed) {
			return;
		}
		const range = selection.getRangeAt(0);
		if (!el.contains(range.commonAncestorContainer)) {
			return;
		}
		copyText(selection.toString());
		if (action === 'cut') {
			range.deleteContents();
			range.collapse(true);
		}
		el.focus();
	};
	const pickMenuToken = (token: string): void => {
		const target = menuTarget;
		closePlaceholderMenu();
		if (!target) {
			return;
		}
		if (editing === target.el) {
			insertTokenAtCaret(token);
			target.el.focus();
			return;
		}
		/* The edit ended while the menu was open (the node was
		 * replaced by a refresh): the token still lands, appended
		 * to the stored text, and the preview re-renders. */
		const field = fieldForEdit(target.el);
		if (field) {
			field.value = field.value === '' ? token : `${field.value} ${token}`;
			refresh();
		}
	};
	const pickSuggestToken = (token: string): void => {
		const target = suggestTarget;
		closePlaceholderSuggest();
		if (!target) {
			return;
		}
		if (editing === target.el) {
			insertTokenAtCaret(token);
			target.el.focus();
		}
	};
	const openPlaceholderMenu = (target: PlaceholderMenuTarget, x: number, y: number): void => {
		const tokens = tokensForField(target.tokenKind);
		if (tokens.length === 0) {
			return;
		}
		closePlaceholderSuggest();
		menuTarget = target;
		placeholderMenu.replaceChildren();
		/* The native menu is suppressed on these fields, so the
		 * standard edit actions come first here: Cut and Copy
		 * act on the selection (disabled with none), Select All
		 * on the whole field. Paste is left out on purpose: the
		 * async clipboard read needs a permission the browser
		 * may prompt for or refuse, and a menu item that
		 * silently fails is worse than none - Ctrl+V still works. */
		const hasSelection = menuHasSelection(target);
		placeholderMenu.append(
			menuActionButton(adminStrings().menuCut, 'cut', !hasSelection),
			menuActionButton(adminStrings().menuCopy, 'copy', !hasSelection),
			menuActionButton(adminStrings().menuSelectAll, 'select-all', false),
		);
		const separator = document.createElement('div');
		separator.className = 'kk-data-desk-placeholder-menu-separator';
		separator.setAttribute('role', 'separator');
		placeholderMenu.append(separator);
		tokens.forEach((entry) => {
			placeholderMenu.append(
				placeholderItemButton(entry, 'kk-data-desk-placeholder-menu-item', 'kk-data-desk-placeholder-menu-sample', 'menuitem', pickMenuToken),
			);
		});
		showPopoverAt(placeholderMenu, x, y);
	};
	const markSuggestActive = (): void => {
		Array.from(placeholderSuggest.children).forEach((child, index) => {
			child.classList.toggle('is-active', index === suggestActive);
			child.setAttribute('aria-selected', index === suggestActive ? 'true' : 'false');
		});
	};
	const showSuggest = (items: PlaceholderToken[], anchor: DOMRect): void => {
		closePlaceholderMenu();
		suggestItems = items;
		suggestActive = 0;
		placeholderSuggest.replaceChildren();
		items.forEach((entry, index) => {
			const item = placeholderItemButton(entry, 'kk-data-desk-placeholder-suggest-item', 'kk-data-desk-placeholder-suggest-sample', 'option', pickSuggestToken);
			item.addEventListener('mouseenter', () => {
				suggestActive = index;
				markSuggestActive();
			});
			placeholderSuggest.append(item);
		});
		placeholderSuggest.style.left = `${anchor.left}px`;
		placeholderSuggest.style.top = `${anchor.bottom + 4}px`;
		placeholderSuggest.hidden = false;
		const rect = placeholderSuggest.getBoundingClientRect();
		let top = anchor.bottom + 4;
		if (top + rect.height > window.innerHeight - 8) {
			const above = anchor.top - rect.height - 4;
			top = above >= 8 ? above : Math.max(8, window.innerHeight - rect.height - 8);
		}
		placeholderSuggest.style.left = `${Math.max(8, Math.min(anchor.left, window.innerWidth - rect.width - 8))}px`;
		placeholderSuggest.style.top = `${top}px`;
		markSuggestActive();
	};
	const caretRect = (): DOMRect | null => {
		const selection = window.getSelection();
		if (!selection || selection.rangeCount === 0) {
			return null;
		}
		const range = selection.getRangeAt(0).cloneRange();
		range.collapse(false);
		const rect = range.getBoundingClientRect();
		return rect.height === 0 ? null : rect;
	};
	const refreshSuggestFromEditable = (): void => {
		if (!editing) {
			closePlaceholderSuggest();
			return;
		}
		const capable = capableInlineTarget(editing);
		if (!capable) {
			closePlaceholderSuggest();
			return;
		}
		const found = prefixRangeInEditable(editing);
		if (!found) {
			closePlaceholderSuggest();
			return;
		}
		const items = filterTokens(tokensForField(capable.tokenKind), found.prefix);
		if (items.length === 0) {
			closePlaceholderSuggest();
			return;
		}
		suggestTarget = { kind: 'editable', el: editing };
		showSuggest(items, caretRect() ?? editing.getBoundingClientRect());
	};
	document.addEventListener('mousedown', (event) => {
		if (placeholderMenu.hidden) {
			return;
		}
		const target = event.target as Node | null;
		if (target && placeholderMenu.contains(target)) {
			return;
		}
		closePlaceholderMenu();
	});
	/* Capture phase, so Enter / Tab / Escape reach here before
	 * the container keydown handler that commits the inline edit
	 * on Enter and cancels it on Escape: while the list is open,
	 * Enter picks instead of committing. */
	document.addEventListener('keydown', (event) => {
		if (!placeholderSuggest.hidden) {
			if (event.key === 'Enter' || event.key === 'Tab') {
				event.preventDefault();
				event.stopPropagation();
				const entry = suggestItems[suggestActive];
				if (entry) {
					pickSuggestToken(entry.token);
				}
			} else if (event.key === 'Escape') {
				event.preventDefault();
				event.stopPropagation();
				closePlaceholderSuggest();
			} else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
				event.preventDefault();
				event.stopPropagation();
				const step = event.key === 'ArrowDown' ? 1 : -1;
				suggestActive = (suggestActive + step + suggestItems.length) % suggestItems.length;
				markSuggestActive();
			}
			return;
		}
		if (!placeholderMenu.hidden && event.key === 'Escape') {
			event.preventDefault();
			event.stopPropagation();
			closePlaceholderMenu();
		}
	}, true);
	container.addEventListener('contextmenu', (event) => {
		const target = (event.target as HTMLElement | null)?.closest?.(
			'.kk-data-desk-title',
		) as HTMLElement | null;
		const capable = capableInlineTarget(target);
		if (capable) {
			event.preventDefault();
			if (editing !== capable.el) {
				beginInlineEdit(capable.el, { x: event.clientX, y: event.clientY });
			} else {
				placeCaretAtPoint(capable.el, event.clientX, event.clientY);
			}
			openPlaceholderMenu({ kind: 'editable', el: capable.el, tokenKind: capable.tokenKind }, event.clientX, event.clientY);
			return;
		}
		/* A right-click on the date line or a stat block opens
		 * the field popup instead; the token menu lives inside
		 * the popup's fields. */
		if ((event.target as HTMLElement | null)?.closest?.('[data-kk-stat-toggle]')) {
			return;
		}
		const popupTarget = (event.target as HTMLElement | null)?.closest?.(
			'.kk-data-desk-subtitle[data-kk-date-line], [data-kk-stat-block]',
		) as HTMLElement | null;
		if (!popupTarget) {
			return;
		}
		event.preventDefault();
		openFieldPopup(popupTarget, event.target as HTMLElement | null);
	});
	container.addEventListener('input', () => {
		if (editing) {
			refreshSuggestFromEditable();
		}
	});
	/* Long-press opens the same menu as a right-click on the
	 * title, and the field popup on the date line / a stat
	 * block: a hold with no movement, short enough that a
	 * normal tap (which ends before the timer) still starts
	 * the inline edit or the popup. */
	const clearLongPress = (): void => {
		if (longPressTimer !== null) {
			window.clearTimeout(longPressTimer);
			longPressTimer = null;
		}
		longPressPoint = null;
	};
	const cancelLongPressOnMove = (event: TouchEvent): void => {
		if (longPressTimer === null || !longPressPoint || event.touches.length === 0) {
			return;
		}
		const touch = event.touches[0];
		if (Math.abs(touch.clientX - longPressPoint.x) > 10 || Math.abs(touch.clientY - longPressPoint.y) > 10) {
			clearLongPress();
		}
	};
	container.addEventListener('touchstart', (event) => {
		if (event.touches.length !== 1) {
			return;
		}
		const touch = event.touches[0];
		const target = (event.target as HTMLElement | null)?.closest?.(
			'.kk-data-desk-title',
		) as HTMLElement | null;
		const capable = capableInlineTarget(target);
		const popupTarget = !capable && !(event.target as HTMLElement | null)?.closest?.('[data-kk-stat-toggle]')
			? (event.target as HTMLElement | null)?.closest?.(
				'.kk-data-desk-subtitle[data-kk-date-line], [data-kk-stat-block]',
			) as HTMLElement | null
			: null;
		if (!capable && !popupTarget) {
			return;
		}
		longPressPoint = { x: touch.clientX, y: touch.clientY };
		longPressTimer = window.setTimeout(() => {
			longPressTimer = null;
			if (capable) {
				if (editing !== capable.el) {
					beginInlineEdit(capable.el, { x: touch.clientX, y: touch.clientY });
				} else {
					placeCaretAtPoint(capable.el, touch.clientX, touch.clientY);
				}
				openPlaceholderMenu({ kind: 'editable', el: capable.el, tokenKind: capable.tokenKind }, touch.clientX, touch.clientY);
			} else if (popupTarget) {
				openFieldPopup(popupTarget, event.target as HTMLElement | null);
			}
		}, 500);
	}, { passive: true });
	container.addEventListener('touchmove', cancelLongPressOnMove, { passive: true });
	container.addEventListener('touchend', clearLongPress);
	container.addEventListener('touchcancel', clearLongPress);
	/* Stat / date-line field popup: clicking a stat block or
	 * the date line in the preview opens this instead of an
	 * inline edit. The fields are contenteditable divs filled
	 * with the RAW stored values, so the token tooling works
	 * in them exactly as in the title; an empty stored value
	 * shows the resolved text as its placeholder. Save writes
	 * the fields into the hidden inputs and refreshes the
	 * preview; Cancel discards everything. The percent and
	 * zone selects edit the template's placeholder settings,
	 * the same ones the settings popup edits. */
	const fieldPopup = document.getElementById('kk-data-desk-field-popup');
	const fieldPopupTitle = fieldPopup?.querySelector<HTMLElement>('#kk-data-desk-field-popup-title');
	const fieldPopupStat = fieldPopup?.querySelector<HTMLElement>('[data-kk-field-popup-stat]');
	const fieldPopupDate = fieldPopup?.querySelector<HTMLElement>('[data-kk-field-popup-date]');
	const fieldPopupLabel = fieldPopup?.querySelector<HTMLElement>('[data-kk-field-popup-label]');
	const fieldPopupSub = fieldPopup?.querySelector<HTMLElement>('[data-kk-field-popup-sub]');
	const fieldPopupPercent = fieldPopup?.querySelector<HTMLSelectElement>('[data-kk-field-popup-percent]');
	const fieldPopupZone = fieldPopup?.querySelector<HTMLSelectElement>('[data-kk-field-popup-zone]');
	const fieldPopupZoneCustom = fieldPopup?.querySelector<HTMLInputElement>('[data-kk-field-popup-zone-custom]');
	const fieldPopupDateLine = fieldPopup?.querySelector<HTMLElement>('[data-kk-field-popup-date-line]');
	/* The zone colour the popup holds: the custom hex when the
	 * select is on Custom, the select's keyword otherwise. */
	const fieldPopupZoneValue = (): string => {
		if (fieldPopupZone?.value === 'custom') {
			return fieldPopupZoneCustom?.value ?? fieldPopupZone.value;
		}
		return fieldPopupZone?.value ?? '';
	};
	/* Show the custom colour input only while the zone select
	 * is on Custom. */
	const syncFieldPopupZoneCustom = (): void => {
		if (fieldPopupZoneCustom) {
			fieldPopupZoneCustom.hidden = fieldPopupZone?.value !== 'custom';
		}
	};
	let fieldPopupOpener: HTMLElement | null = null;
	/* Resolve a raw token format against the token blob's
	 * samples: the blob carries each token's resolved value
	 * for the current template and sample data, so this returns
	 * what the server renders for the same input - unless the
	 * percent or zone setting changed with it, which the
	 * samples predate. Unknown tokens stay literal. */
	const resolveWithSamples = (raw: string): string => {
		const samples = new Map<string, string>();
		for (const entry of readPlaceholderTokens()) {
			samples.set(entry.token, entry.sample);
		}
		samples.set('{day}', days.value);
		return raw.replace(/\{[A-Za-z0-9_]+\}/g, (token) => samples.get(token) ?? token);
	};
	/* The Save's visible half: write the saved values into the
	 * preview DOM at once, resolved against the token samples,
	 * so the user sees the new text immediately instead of
	 * waiting on the server round-trip. The confirm refresh
	 * still runs and replaces the preview with the server's
	 * render; this patch only bridges the gap. A field the
	 * client cannot resolve is left alone for the refresh: an
	 * emptied sub or label falls back to its computed text,
	 * {zone} renders as a coloured span the plain samples
	 * cannot reproduce, and a percent/zone change predates
	 * the {delta} / {delta_pct} samples. */
	const patchPreviewFromPopup = (block: string | null): void => {
		if (block === null || !fieldPopupPercent || !fieldPopupZone) {
			return;
		}
		const staleSamples =
			placeholderPercent.value !== fieldPopupPercent.value ||
			placeholderZoneColor.value !== fieldPopupZoneValue();
		if (block === 'date-line') {
			const raw = dateLine.value;
			const line = container.querySelector('.kk-data-desk-subtitle[data-kk-date-line]');
			if (raw !== '' && line) {
				line.textContent = resolveWithSamples(raw);
			}
			return;
		}
		const blockEl = container.querySelector(`[data-kk-stat-block="${block}"]`);
		if (!blockEl) {
			return;
		}
		const labelInput = statInputs[`${block}-label`];
		const subInput = statInputs[`${block}-sub`];
		const labelEl = blockEl.querySelector('.kk-data-desk-stat-label');
		if (labelInput && labelEl && labelInput.value !== '') {
			labelEl.textContent = labelInput.value;
		}
		const subEl = blockEl.querySelector('.kk-data-desk-stat-note');
		if (!subInput || !subEl || subInput.value === '') {
			return;
		}
		const raw = subInput.value;
		if (raw.includes('{zone}')) {
			return;
		}
		if (staleSamples && (raw.includes('{delta}') || raw.includes('{delta_pct}'))) {
			return;
		}
		subEl.textContent = resolveWithSamples(raw);
	};
	const closeFieldPopup = (save: boolean): void => {
		if (!fieldPopup || !fieldPopupLabel || !fieldPopupSub || !fieldPopupPercent || !fieldPopupZone || !fieldPopupDateLine) {
			return;
		}
		/* The patch below runs after the popup closes, when the
		 * block is already cleared - keep it to pass in. */
		const savedBlock = fieldPopupBlock;
		if (save && fieldPopupBlock !== null) {
			if (fieldPopupBlock === 'date-line') {
				dateLine.value = fieldPopupDateLine.textContent?.trim() ?? '';
			} else {
				const labelInput = statInputs[`${fieldPopupBlock}-label`];
				const subInput = statInputs[`${fieldPopupBlock}-sub`];
				if (labelInput) {
					labelInput.value = fieldPopupLabel.textContent?.trim() ?? '';
				}
				if (subInput) {
					subInput.value = fieldPopupSub.textContent?.trim() ?? '';
				}
				placeholderPercent.value = fieldPopupPercent.value;
				placeholderZoneColor.value = fieldPopupZoneValue();
			}
		}
		[fieldPopupLabel, fieldPopupSub, fieldPopupDateLine].forEach((field) => {
			field.removeAttribute('contenteditable');
			field.classList.remove('is-editing');
			field.removeAttribute('data-kk-placeholder');
		});
		closePlaceholderMenu();
		closePlaceholderSuggest();
		editing = null;
		fieldPopup.hidden = true;
		fieldPopupBlock = null;
		fieldPopupOpener?.focus();
		fieldPopupOpener = null;
		if (save) {
			/* The preview shows the saved text at once (see
			 * patchPreviewFromPopup); the refresh only confirms
			 * it from the server, quietly, and a failed confirm
			 * keeps the patched preview instead of reverting
			 * it to the old text. */
			patchPreviewFromPopup(savedBlock);
			lastGood = container.innerHTML;
			refresh(true, true);
		}
	};
	const openFieldPopup = (target: HTMLElement, clicked: HTMLElement | null): void => {
		if (!fieldPopup || !fieldPopupTitle || !fieldPopupStat || !fieldPopupDate || !fieldPopupLabel || !fieldPopupSub || !fieldPopupPercent || !fieldPopupZone || !fieldPopupDateLine) {
			return;
		}
		/* A pending refresh would replace the node mid-edit. */
		if (timer !== null) {
			window.clearTimeout(timer);
			timer = null;
		}
		if (editing) {
			finishEdit(true);
		}
		closePlaceholderMenu();
		closePlaceholderSuggest();
		const isDate = target.classList.contains('kk-data-desk-subtitle');
		const block = isDate ? null : target.getAttribute('data-kk-stat-block');
		if (!isDate && !block) {
			return;
		}
		fieldPopupBlock = isDate ? 'date-line' : block;
		fieldPopupOpener = target;
		let focusField: HTMLElement;
		if (isDate) {
			fieldPopupStat.hidden = true;
			fieldPopupDate.hidden = false;
			fieldPopupTitle.textContent = adminStrings().insertTargetDateLine;
			fieldPopupDateLine.textContent = dateLine.value;
			fieldPopupDateLine.setAttribute('data-kk-placeholder', target.textContent ?? '');
			focusField = fieldPopupDateLine;
		} else {
			const labelText = target.querySelector('.kk-data-desk-stat-label')?.textContent ?? '';
			const noteText = target.querySelector('.kk-data-desk-stat-note')?.textContent ?? '';
			fieldPopupStat.hidden = false;
			fieldPopupDate.hidden = true;
			fieldPopupTitle.textContent = labelText;
			fieldPopupLabel.textContent = statInputs[`${block}-label`]?.value ?? '';
			fieldPopupLabel.setAttribute('data-kk-placeholder', labelText);
			fieldPopupSub.textContent = statInputs[`${block}-sub`]?.value ?? '';
			fieldPopupSub.setAttribute('data-kk-placeholder', noteText);
			fieldPopupPercent.value = placeholderPercent.value;
			/* A stored custom colour is a hex, not a select
			 * option: show Custom and put the hex in the
			 * colour input. */
			const storedZone = placeholderZoneColor.value;
			if (/^#[0-9a-f]{6}$/.test(storedZone)) {
				fieldPopupZone.value = 'custom';
				if (fieldPopupZoneCustom) {
					fieldPopupZoneCustom.value = storedZone;
				}
			} else {
				fieldPopupZone.value = storedZone;
			}
			syncFieldPopupZoneCustom();
			/* Focus the field the user clicked: the note when
			 * they clicked the note, the label otherwise. */
			focusField = clicked?.closest?.('[data-kk-stat-field="sell-sub"], [data-kk-stat-field="buyback-sub"], [data-kk-stat-field="performance-sub"]')
				? fieldPopupSub
				: fieldPopupLabel;
		}
		[fieldPopupLabel, fieldPopupSub, fieldPopupDateLine].forEach((field) => {
			field.setAttribute('contenteditable', 'true');
			field.classList.add('is-editing');
		});
		fieldPopup.hidden = false;
		editing = focusField;
		focusField.focus();
	};
	/* The popup field the Insert popup's target maps to, when
	 * the popup is open on that very field - the token lands
	 * at the caret there, not in the hidden field behind it. */
	const fieldPopupFieldForTarget = (target: InsertTarget): HTMLElement | null => {
		if (!fieldPopup || fieldPopup.hidden || !fieldPopupSub || !fieldPopupDateLine) {
			return null;
		}
		if (target === 'date-line') {
			return fieldPopupBlock === 'date-line' ? fieldPopupDateLine : null;
		}
		return fieldPopupBlock === target.replace('-sub', '') ? fieldPopupSub : null;
	};
	if (fieldPopup && fieldPopupLabel && fieldPopupSub && fieldPopupPercent && fieldPopupZone && fieldPopupDateLine) {
		fieldPopup.querySelectorAll('[data-kk-field-popup-close]').forEach((el) => {
			el.addEventListener('click', () => {
				closeFieldPopup(false);
			});
		});
		fieldPopup.querySelector('[data-kk-field-popup-save]')?.addEventListener('click', () => {
			closeFieldPopup(true);
		});
		/* The zone select drives the custom colour input: it
		 * appears only while Custom is chosen. */
		fieldPopupZone?.addEventListener('change', syncFieldPopupZoneCustom);
		/* Single-line fields: Enter never inserts a newline,
		 * Escape cancels the popup. */
		fieldPopup.addEventListener('keydown', (event) => {
			if (event.key === 'Enter') {
				event.preventDefault();
			} else if (event.key === 'Escape') {
				event.preventDefault();
				closeFieldPopup(false);
			}
		});
		/* The focused popup field is the token tooling's
		 * target, so the { autocomplete and the right-click
		 * menu work in it exactly as in the preview. */
		fieldPopup.addEventListener('focusin', (event) => {
			const field = (event.target as HTMLElement | null)?.closest?.('[data-kk-field-popup-label], [data-kk-field-popup-sub], [data-kk-field-popup-date-line]') as HTMLElement | null;
			if (field) {
				editing = field;
			}
		});
		fieldPopup.addEventListener('input', () => {
			if (editing) {
				refreshSuggestFromEditable();
			}
		});
		fieldPopup.addEventListener('contextmenu', (event) => {
			const target = (event.target as HTMLElement | null)?.closest?.('[data-kk-field-popup-sub], [data-kk-field-popup-date-line]') as HTMLElement | null;
			const capable = capableInlineTarget(target);
			if (!capable) {
				return;
			}
			event.preventDefault();
			editing = capable.el;
			placeCaretAtPoint(capable.el, event.clientX, event.clientY);
			openPlaceholderMenu({ kind: 'editable', el: capable.el, tokenKind: capable.tokenKind }, event.clientX, event.clientY);
		});
	}
	/* Insert popup: an Insert button in the Help tab opens this
	 * instead of inserting blindly. It shows the token, what it
	 * resolves to right now, and the fields the token resolves
	 * in, so the user picks a field that really renders the
	 * value. Confirm is the only path that inserts; Escape, the
	 * backdrop and Close all close without inserting and return
	 * focus to the Insert button. */
	type InsertTarget = 'title' | 'date-line' | 'sell-sub' | 'buyback-sub' | 'performance-sub';
	interface InsertTargetOption {
		value: InsertTarget;
		label: string;
	}
	const insertPopup = document.getElementById('kk-data-desk-placeholders-insert-popup');
	const insertPopupBody = insertPopup?.querySelector('[data-kk-placeholder-insert-popup-body]');
	if (insertPopup && insertPopupBody) {
		const closeButton = insertPopup.querySelector<HTMLButtonElement>(
			'.kk-data-desk-popup-actions [data-kk-placeholder-insert-popup-close]',
		);
		let insertOpener: HTMLButtonElement | null = null;
		let insertToken: string | null = null;
		const closePlaceholderInsertPopup = (): void => {
			insertPopup.hidden = true;
			insertOpener?.focus();
			insertOpener = null;
			insertToken = null;
		};
		/* Only fields where the token resolves, for the current
		 * kind. A table has no date line or stat notes, and its
		 * title is printed literally (the widget header never
		 * resolves tokens), so no token has a target there and
		 * the popup says so instead of offering a dead field. */
		const insertTargetsFor = (token: string): InsertTargetOption[] => {
			if (kind.value !== 'panel') {
				return [];
			}
			const targets: InsertTargetOption[] = [
				{ value: 'date-line', label: adminStrings().insertTargetDateLine },
			];
			if (token === '{label}' || token === '{day}') {
				targets.push({ value: 'title', label: adminStrings().insertTargetTitle });
			}
			targets.push(
				{ value: 'sell-sub', label: adminStrings().insertTargetSellNote },
				{ value: 'buyback-sub', label: adminStrings().insertTargetBuybackNote },
				{ value: 'performance-sub', label: adminStrings().insertTargetPerformanceNote },
			);
			return targets;
		};
		const insertTokenIntoTarget = (target: InsertTarget, token: string): void => {
			if (target === 'title') {
				const titleEl = container.querySelector('.kk-data-desk-title');
				if (titleEl instanceof HTMLElement && editing === titleEl) {
					insertTokenAtCaret(token);
					finishEdit(true);
					return;
				}
				title.value = title.value === '' ? token : `${title.value} ${token}`;
				title.setSelectionRange(title.value.length, title.value.length);
				title.dispatchEvent(new Event('input', { bubbles: true }));
				return;
			}
			/* A stat/date popup open on this very field takes
			 * the token at the caret, not into the hidden field
			 * behind it. */
			const popupField = fieldPopupFieldForTarget(target);
			if (popupField) {
				if (editing !== popupField) {
					editing = popupField;
				}
				popupField.focus();
				insertTokenAtCaret(token);
				popupField.focus();
				return;
			}
			const field = target === 'date-line' ? dateLine : statInputs[target];
			const selector = target === 'date-line'
				? '.kk-data-desk-subtitle[data-kk-date-line]'
				: `[data-kk-stat-field="${target}"]`;
			const el = container.querySelector(selector);
			if (el instanceof HTMLElement && editing === el) {
				insertTokenAtCaret(token);
				finishEdit(true);
				return;
			}
			if (field) {
				field.value = field.value === '' ? token : `${field.value} ${token}`;
				refresh();
			}
		};
		const confirmPlaceholderInsert = (): void => {
			if (!insertToken) {
				return;
			}
			const token = insertToken;
			const chosen = insertPopupBody.querySelector<HTMLInputElement>(
				'input[name="kk_placeholder_insert_target"]:checked',
			);
			const value = chosen?.value ?? '';
			if (!insertTargetsFor(token).some((target) => target.value === value)) {
				return;
			}
			closePlaceholderInsertPopup();
			insertTokenIntoTarget(value as InsertTarget, token);
		};
		const openPlaceholderInsertPopup = (button: HTMLButtonElement): void => {
			const token = button.getAttribute('data-kk-placeholder-insert') ?? '';
			if (token === '') {
				return;
			}
			const entry = readPlaceholderTokens().find((row) => row.token === token);
			insertToken = token;
			insertOpener = button;
			insertPopupBody.replaceChildren();
			const tokenLine = document.createElement('p');
			const tokenCode = document.createElement('code');
			tokenCode.textContent = token;
			tokenLine.append(tokenCode);
			const sampleLine = document.createElement('p');
			const sampleLabel = document.createElement('span');
			sampleLabel.textContent = `${adminStrings().insertResolvesTo}: `;
			const sampleValue = document.createElement('strong');
			sampleValue.textContent = entry ? entry.sample : '';
			sampleLine.append(sampleLabel, sampleValue);
			insertPopupBody.append(tokenLine, sampleLine);
			const targets = insertTargetsFor(token);
			if (targets.length === 0) {
				const note = document.createElement('p');
				note.textContent = adminStrings().insertNoTableTarget;
				insertPopupBody.append(note);
			} else {
				const group = document.createElement('fieldset');
				group.className = 'kk-data-desk-placeholder-group';
				const legend = document.createElement('legend');
				legend.textContent = adminStrings().insertInto;
				group.append(legend);
				targets.forEach((target, index) => {
					const label = document.createElement('label');
					label.className = 'kk-data-desk-placeholder-option';
					const radio = document.createElement('input');
					radio.type = 'radio';
					radio.name = 'kk_placeholder_insert_target';
					radio.value = target.value;
					if (index === 0) {
						radio.checked = true;
					}
					label.append(radio, document.createTextNode(` ${target.label}`));
					group.append(label);
				});
				const confirmLine = document.createElement('p');
				const confirm = document.createElement('button');
				confirm.type = 'button';
				confirm.className = 'button button-primary';
				confirm.textContent = adminStrings().insertConfirm;
				confirm.addEventListener('click', confirmPlaceholderInsert);
				confirmLine.append(confirm);
				insertPopupBody.append(group, confirmLine);
			}
			insertPopup.hidden = false;
			closeButton?.focus();
		};
		/* The Insert buttons live in the Help tab, outside this
		 * form, so they are bound document-wide. */
		document.addEventListener('click', (event) => {
			const button = (event.target as HTMLElement | null)?.closest?.('[data-kk-placeholder-insert]') as HTMLButtonElement | null;
			if (!button) {
				return;
			}
			openPlaceholderInsertPopup(button);
		});
		insertPopup.querySelectorAll('[data-kk-placeholder-insert-popup-close]').forEach((el) => {
			el.addEventListener('click', closePlaceholderInsertPopup);
		});
		document.addEventListener('keydown', (event) => {
			if (event.key === 'Escape' && !insertPopup.hidden) {
				closePlaceholderInsertPopup();
			}
		});
	}
	[days, title, kicker, fontSize, cellPadding, headerBg, headerText].forEach((el) => {
		el.addEventListener('input', () => {
			refresh();
		});
	});
	[tableStyle, titleDisplay, chartAnimate, ...chartColorInputs].forEach((el) => {
		el.addEventListener('change', () => {
			refresh();
		});
	});
	/* Reset the chart line colours to the palette defaults, then
	 * refresh the preview so the lines repaint at once. */
	document.querySelector('[data-kk-chart-colors-reset]')?.addEventListener('click', () => {
		for (const input of chartColorInputs) {
			const fallback = input.getAttribute('data-kk-chart-color-default');
			if (fallback) {
				input.value = fallback;
			}
		}
		refresh();
	});
	brands.addEventListener('change', () => {
		refresh();
	});
	brands.parentElement?.querySelector('.kk-term-picker')?.addEventListener('click', () => {
		refresh();
	});
	markEditable();
}

/**
 * A floating toast notice (top-right, below the WP admin bar):
 * success is KK green, errors are red. Auto-dismisses after a few
 * seconds; the close button dismisses it at once. One toast at a
 * time - a new one replaces the old.
 */
function showToast(message: string, kind: 'success' | 'error'): void {
	document.querySelector('.kk-toast')?.remove();
	const toast = document.createElement('div');
	toast.className = `kk-toast kk-toast--${kind}`;
	toast.setAttribute('role', 'status');
	const text = document.createElement('span');
	text.className = 'kk-toast-message';
	text.textContent = message;
	const close = document.createElement('button');
	close.type = 'button';
	close.className = 'kk-toast-close';
	close.setAttribute('aria-label', adminStrings().close);
	close.textContent = 'x';
	close.addEventListener('click', () => {
		toast.remove();
	});
	toast.append(text, close);
	document.body.appendChild(toast);
	window.setTimeout(() => {
		toast.remove();
	}, 4000);
}

/**
 * AJAX save for the Data Desk template form.
 *
 * The top-bar Save button submits the form through
 * kk_data_desk_save_template instead of a native POST, so the page
 * never reloads or redirects (the native redirect used to blank
 * the page - see DataDeskTemplatesPage::handleActionsOnLoad). While
 * saving the button is disabled with a "Saving..." label; on success
 * a floating toast confirms and the hidden template id + the URL
 * are updated to the saved id, so a second save updates the same
 * template (matters for new templates, which get their id from
 * the server). On failure the toast shows the server's message.
 */
function initDataDeskAjaxSave(): void {
	const config = adminData();
	if (!config) {
		return;
	}
	const form = document.getElementById('kk-data-desk-template-form') as HTMLFormElement | null;
	if (!form) {
		return;
	}
	const submit = form.querySelector<HTMLInputElement>('input[type="submit"]');
	const idInput = form.querySelector<HTMLInputElement>('input[name="kk_template_id"]');
	if (!submit || !idInput) {
		return;
	}
	const originalValue = submit.value;
	form.addEventListener('submit', (event) => {
		event.preventDefault();
		if (submit.disabled) {
			return;
		}
		submit.disabled = true;
		submit.value = adminStrings().savingTemplate;
		const formData = new FormData(form);
		/* Every field in the form, not a fixed list: the stat
		 * labels + sub-lines, the table headers, the date line
		 * and the hidden-blocks list are hidden inputs the save
		 * must carry, and a fixed list silently dropped them
		 * (the save reported success while the overrides
		 * reverted on reload). Brands stay a comma list: the
		 * shared reader accepts an array or a comma list. */
		const params: Record<string, string> = {};
		formData.forEach((value, key) => {
			if (key === 'kk_template_brands[]' || typeof value !== 'string') {
				return;
			}
			params[key] = value;
		});
		params.kk_template_brands = formData.getAll('kk_template_brands[]').map(String).join(',');
		void postAjax<{ id: string; message: string }>(config, 'kk_data_desk_save_template', params)
			.then((data) => {
				idInput.value = data.id;
				const url = new URL(window.location.href);
				url.searchParams.set('action', 'edit');
				url.searchParams.set('id', data.id);
				url.searchParams.delete('saved');
				window.history.replaceState(null, '', url.toString());
				showToast(data.message, 'success');
			})
			.catch((error: unknown) => {
				showToast(errorMessage(error), 'error');
			})
			.finally(() => {
				submit.disabled = false;
				submit.value = originalValue;
			});
	});
}

/**
 * Layout preview in the classic Data Desk widget form (widgets.php,
 * Customizer). Each form renders its preview server-side; changing the template select or any widget override
 * (symbol, days, show/hide a stat) re-renders it through
 * kk_data_desk_preview by template id plus the overrides. Widget forms re-render after
 * a save, so new boxes are picked up by a MutationObserver, the
 * same pattern initTermPickers uses. A failed refresh keeps the last
 * good preview and reports the error under the box.
 */
function initDataDeskWidgetPreview(): void {
	const config = adminData();
	if (!config) {
		return;
	}

	const bindOne = (box: HTMLElement): void => {
		if (box.dataset.kkPreviewInit === '1') {
			return;
		}
		box.dataset.kkPreviewInit = '1';

		const body = box.querySelector<HTMLElement>('[data-kk-data-desk-widget-preview-body]');
		const form = box.closest('form');
		const select = form?.querySelector<HTMLSelectElement>('[data-kk-data-desk-template-select]');
		if (!body || !select) {
			return;
		}
		const symbolOverride = form?.querySelector<HTMLSelectElement>('[data-kk-data-desk-symbol-override]');
		const daysOverride = form?.querySelector<HTMLInputElement>('[data-kk-data-desk-days-override]');
		/* The widget title overrides the template title in the
		 * preview, the same rule the widget itself applies. */
		const titleInput = form?.querySelector<HTMLInputElement>('[data-kk-data-desk-title]');
		const showInputs: Record<string, HTMLInputElement | null> = {
			sell: form?.querySelector<HTMLInputElement>('[data-kk-data-desk-show-sell]') ?? null,
			buyback: form?.querySelector<HTMLInputElement>('[data-kk-data-desk-show-buyback]') ?? null,
			performance: form?.querySelector<HTMLInputElement>('[data-kk-data-desk-show-performance]') ?? null,
		};

		/* Same 'auto' palette support as the templates preview: the
		 * box carries the resolved scheme (see resolveAdminScheme). */
		box.setAttribute('data-color-scheme', resolveAdminScheme());

		const status = document.createElement('p');
		status.className = 'description';
		box.after(status);

		let lastGood = body.innerHTML;

		const refreshPreview = (): void => {
			box.classList.add('is-loading');
			status.textContent = adminStrings().loadingPreview;
			const params: Record<string, string> = { template: select.value };
			if (titleInput && titleInput.value.trim() !== '') {
				params.title = titleInput.value;
			}
			if (symbolOverride && symbolOverride.value !== '') {
				params.symbol_override = symbolOverride.value;
			}
			if (daysOverride && daysOverride.value !== '') {
				params.days_override = daysOverride.value;
			}
			for (const [block, input] of Object.entries(showInputs)) {
				if (input && !input.checked) {
					params[`hide_${block}`] = '1';
				}
			}
			void postAjax<{ html: string }>(config, 'kk_data_desk_preview', params)
				.then((data) => {
					body.innerHTML = data.html;
					lastGood = data.html;
					status.textContent = '';
				})
				.catch((error: unknown) => {
					body.innerHTML = lastGood;
					status.textContent = errorMessage(error);
				})
				.finally(() => {
					box.classList.remove('is-loading');
				});
		};

		select.addEventListener('change', refreshPreview);
		titleInput?.addEventListener('change', refreshPreview);
		symbolOverride?.addEventListener('change', refreshPreview);
		daysOverride?.addEventListener('change', refreshPreview);
		for (const input of Object.values(showInputs)) {
			input?.addEventListener('change', refreshPreview);
		}
	};

	const scan = (root: ParentNode): void => {
		root.querySelectorAll<HTMLElement>('[data-kk-data-desk-widget-preview]').forEach(bindOne);
	};

	scan(document);

	const observer = new MutationObserver((mutations) => {
		for (const mutation of Array.from(mutations)) {
			for (const node of Array.from(mutation.addedNodes)) {
				if (node instanceof HTMLElement) {
					scan(node);
				}
			}
		}
	});
	observer.observe(document.body, { childList: true, subtree: true });
}

/**
 * Template preview popup on the Data Desk Templates list.
 *
 * The list shows no inline preview - each row's Preview link opens
 * one shared centered popup (blurred backdrop, same pattern as the
 * menu icon picker) and fetches the real panel / table markup with
 * sample data through kk_data_desk_preview by template id. Close on
 * Close, backdrop click, or Escape; focus returns to the link that
 * opened it. A failed fetch shows an honest error line; a template
 * deleted since the list loaded answers "Template not found." from
 * the server. A second open while a fetch is in flight wins - a
 * stale response never overwrites the newer popup.
 */
function initDataDeskPopupPreview(): void {
	const config = adminData();
	if (!config) {
		return;
	}
	const popup = document.getElementById('kk-data-desk-popup');
	if (!popup) {
		return;
	}
	const body = popup.querySelector<HTMLElement>('[data-kk-data-desk-popup-body]');
	const title = popup.querySelector<HTMLElement>('#kk-data-desk-popup-title');
	const closeButton = popup.querySelector<HTMLButtonElement>('button[data-kk-data-desk-popup-close]');
	if (!body || !title || !closeButton) {
		return;
	}

	let opener: HTMLAnchorElement | null = null;
	let request = 0;

	const close = (): void => {
		popup.hidden = true;
		if (opener) {
			opener.focus();
			opener = null;
		}
	};

	const open = (link: HTMLAnchorElement): void => {
		const id = link.dataset.kkTemplateId ?? '';
		if (id === '') {
			return;
		}
		opener = link;
		title.textContent = link.dataset.kkTemplateName ?? '';
		body.classList.add('is-loading');
		body.innerHTML = '';
		const loading = document.createElement('p');
		loading.className = 'description';
		loading.textContent = adminStrings().loadingPreview;
		body.append(loading);
		popup.hidden = false;
		closeButton.focus();

		const mine = ++request;
		void postAjax<{ html: string }>(config, 'kk_data_desk_preview', { template: id })
			.then((data) => {
				if (mine !== request) {
					return;
				}
				body.innerHTML = data.html;
			})
			.catch((error: unknown) => {
				if (mine !== request) {
					return;
				}
				const detail = error instanceof Error && error.message !== '' ? error.message : '';
				const failed = document.createElement('p');
				failed.textContent =
					detail === ''
						? adminStrings().previewFailed
						: `${adminStrings().previewFailed} ${detail}`;
				body.innerHTML = '';
				body.append(failed);
			})
			.finally(() => {
				if (mine === request) {
					body.classList.remove('is-loading');
				}
			});
	};

	/* Delegated from the document: the templates table can gain
	 * rows without a reload, and a load-time binding would miss
	 * them. */
	document.addEventListener('click', (event) => {
		const link = (event.target as HTMLElement).closest(
			'[data-kk-data-desk-preview-link]',
		) as HTMLAnchorElement | null;
		if (!link) {
			return;
		}
		event.preventDefault();
		open(link);
	});

	popup.querySelectorAll('[data-kk-data-desk-popup-close]').forEach((el) => {
		el.addEventListener('click', close);
	});

	document.addEventListener('keydown', (event) => {
		if (event.key === 'Escape' && !popup.hidden) {
			close();
		}
	});
}

/* The release-zip picker hides the native file input behind its
 * label, so the picked filename has to be mirrored into the span
 * beside it - otherwise choosing a file gives no feedback at all.
 * The label still opens the picker with no JS; only the filename
 * display needs this. */
function initSetupFileUpload(): void {
	const input = document.getElementById('kk-stack-zip');
	const name = document.getElementById('kk-stack-zip-name');

	if (!(input instanceof HTMLInputElement) || !name) {
		return;
	}

	const emptyText = name.textContent ?? '';

	input.addEventListener('change', () => {
		const file = input.files?.[0];
		name.textContent = file ? file.name : emptyText;
	});
}

/**
 * Custom avatars on the user's own profile page.
 *
 * The user chooses an image, and the browser crops it to a 256x256
 * square and encodes it as WebP (PNG when the browser cannot
 * encode WebP) before it is uploaded, so the stored file is small.
 * The cropped file goes to kk_save_custom_avatar; removing clears
 * the user's custom avatar and the WordPress built-in avatar
 * returns. The current user id rides on the root. When the page has
 * no avatar manager there is nothing to bind, so this returns.
 */
function initCustomAvatars(): void {
	const root = document.querySelector<HTMLElement>('[data-kk-custom-avatar]');

	if (!root) {
		return;
	}

	const data = adminData();

	if (!data) {
		return;
	}

	const strings = adminStrings();
	const fixedUserId = root.dataset.kkAvatarUserId ?? '';
	const preview = root.querySelector<HTMLImageElement>('[data-kk-avatar-preview]');
	const none = root.querySelector<HTMLElement>('[data-kk-avatar-none]');
	const fileInput = root.querySelector<HTMLInputElement>('input[data-kk-avatar-file]');
	const uploadBtn = root.querySelector<HTMLButtonElement>('[data-kk-avatar-upload]');
	const removeBtn = root.querySelector<HTMLButtonElement>('[data-kk-avatar-remove]');
	const status = root.querySelector<HTMLElement>('[data-kk-avatar-status]');

	if (!preview || !none || !fileInput || !uploadBtn || !removeBtn || !status) {
		return;
	}

	/* The current user id rides on the root. */
	const currentUserId = (): string => fixedUserId;

	const showPreview = (url: string): void => {
		if (url === '') {
			preview.hidden = true;
			preview.removeAttribute('src');
			none.hidden = false;
			return;
		}

		preview.src = url;
		preview.hidden = false;
		none.hidden = true;
	};

	/* Center-crop the image to a square, resize to 256x256, and
	 * encode as WebP. Browsers that cannot encode WebP answer the
	 * toBlob call with null, so those fall back to PNG. */
	const cropToAvatar = (file: File, userId: string): Promise<File> => {
		return new Promise((resolve, reject) => {
			const url = URL.createObjectURL(file);
			const img = new Image();

			img.onload = () => {
				URL.revokeObjectURL(url);

				const side = Math.min(img.naturalWidth, img.naturalHeight);
				const canvas = document.createElement('canvas');
				canvas.width = 256;
				canvas.height = 256;

				const ctx = canvas.getContext('2d');

				if (!ctx) {
					reject(new Error(strings.avatarCropFailed));
					return;
				}

				ctx.drawImage(img, (img.naturalWidth - side) / 2, (img.naturalHeight - side) / 2, side, side, 0, 0, 256, 256);

				canvas.toBlob((blob) => {
					if (blob) {
						resolve(new File([blob], `avatar-${userId}.webp`, { type: 'image/webp' }));
						return;
					}

					canvas.toBlob((png) => {
						if (!png) {
							reject(new Error(strings.avatarCropFailed));
							return;
						}

						resolve(new File([png], `avatar-${userId}.png`, { type: 'image/png' }));
					}, 'image/png');
				}, 'image/webp', 0.85);
			};

			img.onerror = () => {
				URL.revokeObjectURL(url);
				reject(new Error(strings.avatarCropFailed));
			};

			img.src = url;
		});
	};

	const postForm = async (form: FormData): Promise<Record<string, unknown>> => {
		const response = await fetch(data.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: form,
		});
		const json = (await response.json().catch(() => null)) as {
			success?: boolean;
			data?: Record<string, unknown>;
			error?: { message?: string };
		} | null;

		if (!response.ok || !json?.success || !json.data) {
			throw new Error(json?.error?.message ?? strings.avatarUploadFailed);
		}

		return json.data;
	};

	uploadBtn.addEventListener('click', () => {
		void (async () => {
			const file = fileInput.files?.[0];

			if (!file) {
				status.textContent = strings.avatarNoFile;
				return;
			}

			const userId = currentUserId();

			if (userId === '') {
				status.textContent = strings.avatarNoUser;
				return;
			}

			status.textContent = strings.avatarUploading;
			uploadBtn.disabled = true;

			try {
				const cropped = await cropToAvatar(file, userId);
				const form = new FormData();
				form.append('action', 'kk_save_custom_avatar');
				form.append('nonce', data.nonce);
				form.append('user_id', userId);
				form.append('kk_avatar', cropped);

				const result = await postForm(form);
				const avatarUrl = typeof result.avatarUrl === 'string' ? result.avatarUrl : '';

				if (avatarUrl === '') {
					throw new Error(strings.avatarUploadFailed);
				}

				showPreview(avatarUrl);
				status.textContent = strings.avatarSaved;
				fileInput.value = '';
			} catch (error) {
				status.textContent = error instanceof Error ? error.message : strings.avatarUploadFailed;
			} finally {
				uploadBtn.disabled = false;
			}
		})();
	});

	removeBtn.addEventListener('click', () => {
		void (async () => {
			const userId = currentUserId();

			if (userId === '') {
				status.textContent = strings.avatarNoUser;
				return;
			}

			status.textContent = strings.avatarUploading;
			removeBtn.disabled = true;

			try {
				const form = new FormData();
				form.append('action', 'kk_remove_custom_avatar');
				form.append('nonce', data.nonce);
				form.append('user_id', userId);

				await postForm(form);

				showPreview('');
				status.textContent = strings.avatarRemoved;
			} catch (error) {
				status.textContent = error instanceof Error ? error.message : strings.avatarUploadFailed;
			} finally {
				removeBtn.disabled = false;
			}
		})();
	});
}

/* The Custom Avatars card shows the roles picker only while
 * custom avatars are on: the enable checkbox reveals it at once,
 * without waiting for a Save. The picker is a Select2, which
 * measures a zero width while hidden, so it is only initialized
 * once its container is visible. */
function initCustomAvatarRolesToggle(): void {
	const card = document.querySelector<HTMLElement>('#kk-custom-avatars');

	if (!card) {
		return;
	}

	const checkbox = card.querySelector<HTMLInputElement>('input[name="kk_custom_avatar_enabled"]');
	const roles = card.querySelector<HTMLElement>('[data-kk-avatar-roles]');

	if (!checkbox || !roles) {
		return;
	}

	const sync = (): void => {
		roles.hidden = !checkbox.checked;

		if (!roles.hidden) {
			initSelect2PlainPickers();
		}
	};

	checkbox.addEventListener('change', sync);
	sync();
}

/**
 * Sidebar Settings popup on the Setup page.
 *
 * The "Sidebar Settings" link in the Quick start card opens this
 * popup instead of navigating to the full settings page (the link
 * keeps its href as the no-JS fallback). The form posts the checked
 * sticky sidebars through kk_sidebar_settings_save, so the page
 * never reloads: on success a floating toast confirms and the
 * popup closes, on failure the toast shows the server's message
 * and the popup stays open. While saving the button is disabled
 * with a "Saving..." label. Escape, the backdrop and the Close
 * button all close the popup, and focus returns to the link.
 */
function initSidebarSettingsPopup(): void {
	const config = adminData();
	if (!config) {
		return;
	}
	const popup = document.getElementById('kk-sidebar-popup');
	if (!popup) {
		return;
	}
	const form = popup.querySelector<HTMLFormElement>('#kk-sidebar-popup-form');
	const closeButton = popup.querySelector<HTMLButtonElement>('button[data-kk-sidebar-popup-close]');
	const submit = form?.querySelector<HTMLButtonElement>('button[type="submit"]') ?? null;
	if (!form || !closeButton || !submit) {
		return;
	}

	let opener: HTMLAnchorElement | null = null;

	const close = (): void => {
		popup.hidden = true;
		if (opener) {
			opener.focus();
			opener = null;
		}
	};

	const open = (link: HTMLAnchorElement): void => {
		opener = link;
		popup.hidden = false;
		closeButton.focus();
	};

	/* Delegated from the document: the sidebar list can gain
	 * entries without a reload, and a load-time binding would
	 * miss them. */
	document.addEventListener('click', (event) => {
		const link = (event.target as HTMLElement).closest(
			'[data-kk-sidebar-settings-popup]',
		) as HTMLAnchorElement | null;
		if (!link) {
			return;
		}
		event.preventDefault();
		open(link);
	});

	popup.querySelectorAll('[data-kk-sidebar-popup-close]').forEach((el) => {
		el.addEventListener('click', close);
	});

	document.addEventListener('keydown', (event) => {
		if (event.key === 'Escape' && !popup.hidden) {
			close();
		}
	});

	const originalLabel = submit.textContent;
	form.addEventListener('submit', (event) => {
		event.preventDefault();
		if (submit.disabled) {
			return;
		}
		const checked = Array.from(form.querySelectorAll<HTMLInputElement>('input[type="checkbox"][data-kk-sidebar-id]'))
			.filter((box) => box.checked)
			.map((box) => box.dataset.kkSidebarId ?? '')
			.filter((id) => id !== '');
		submit.disabled = true;
		submit.textContent = adminStrings().saving;
		void postAjax<{ message: string }>(config, 'kk_sidebar_settings_save', { sticky: checked.join(',') })
			.then((data) => {
				showToast(data.message, 'success');
				close();
			})
			.catch((error: unknown) => {
				showToast(errorMessage(error), 'error');
			})
			.finally(() => {
				submit.disabled = false;
				submit.textContent = originalLabel;
			});
	});
}

/**
 * Manual gold sync on Settings -> Gold Prices, inside a popup.
 *
 * One AJAX call per enabled source, in run order (the default
 * source first, then the rest - see
 * LogamMuliaApiProvider::enabledSyncSources()): the first call
 * carries no source, each step returns `next` (the following
 * source, or null when done) plus `step`/`total` for the progress
 * bar. Clicking Sync now opens the popup (same centered +
 * blurred-backdrop pattern as the Data Desk preview popup) and
 * runs the sync inside it: while a sync runs the Sync now button
 * is disabled (aria-busy), the progress bar + status pre show
 * which source is scraping ("Scraping galeri24... 1/3"), each
 * finished source gets its own line in the pre, and the run
 * summary shows once in a success notice below the pre. The
 * automatic-sync form is disabled with a note saying it is paused.
 * A per-source failure is reported as its own line and does not
 * stop the remaining sources. The popup stays open with the full
 * result until the user closes it (Close, backdrop, Escape); the
 * close reloads the page, so the status, history list and chart
 * show the new rows. Without the button (any other admin screen)
 * this does nothing. With no source enabled the button is disabled
 * server-side, and a step that reports no source shows the
 * server's error instead of finishing as if a sync had run.
 */

function initGoldSync(): void {
	const button = document.querySelector<HTMLButtonElement>('[data-kk-gold-sync]');
	const popup = document.getElementById('kk-gold-sync-popup');
	if (!button || !popup) {
		return;
	}
	const bar = popup.querySelector<HTMLProgressElement>('[data-kk-gold-sync-bar]');
	const statusEl = popup.querySelector<HTMLElement>('[data-kk-gold-sync-status]');
	const resultEl = popup.querySelector<HTMLElement>('[data-kk-gold-sync-result]');
	const closeButton = popup.querySelector<HTMLButtonElement>('[data-kk-gold-sync-popup-close]');
	if (!bar || !statusEl || !resultEl || !closeButton) {
		return;
	}
	const settingsForm = document.querySelector<HTMLFormElement>('[data-kk-gold-sync-settings]');
	const runningNote = document.querySelector<HTMLElement>('[data-kk-gold-sync-running]');

	let running = false;

	/* Every close path reloads: the numbers behind the popup are
	 * stale once a scrape has run, and the popup itself says so. */
	const close = (): void => {
		popup.hidden = true;
		button.focus();
		window.location.reload();
	};

	popup.querySelectorAll('[data-kk-gold-sync-popup-close]').forEach((el) => {
		el.addEventListener('click', close);
	});

	document.addEventListener('keydown', (event) => {
		if (event.key === 'Escape' && !popup.hidden) {
			close();
		}
	});

	const setRunning = (isRunning: boolean): void => {
		running = isRunning;
		button.disabled = isRunning;
		if (isRunning) {
			button.setAttribute('aria-busy', 'true');
		} else {
			button.removeAttribute('aria-busy');
		}
		if (runningNote) {
			runningNote.hidden = !isRunning;
		}
		if (settingsForm) {
			settingsForm.querySelectorAll<HTMLInputElement | HTMLSelectElement | HTMLButtonElement>('input, select, button').forEach((el) => {
				el.disabled = isRunning;
			});
		}
	};

	/* Localize data missing (stale page, cached markup, blocked
	 * script): never leave a dead button - a click opens the popup
	 * and says so honestly instead of doing nothing. */
	const config = adminData();
	if (!config) {
		button.addEventListener('click', () => {
			statusEl.textContent = adminStrings().adminDataMissing;
			popup.hidden = false;
			closeButton.focus();
		});
		return;
	}

	button.addEventListener('click', async () => {
		if (running) {
			return;
		}
		const strings = adminStrings();
		setRunning(true);
		/* The per-source status lives in one pre, set from these
		 * lines: one line per finished source, the in-progress
		 * line while a call runs. A source that somehow finishes
		 * twice rewrites its own line instead of adding a second
		 * one. The run summary shows once, in the success notice
		 * below the pre, not as another pre line. */
		const lines: string[] = [];
		const lineBySource = new Map<string, number>();
		let current = '';
		let total = 0;
		const renderStatus = (): void => {
			statusEl.textContent = [...lines, current].filter((line) => line !== '').join('\n');
		};
		const setSourceLine = (source: string, text: string): void => {
			const at = lineBySource.get(source);
			if (at !== undefined) {
				lines[at] = text;
			} else {
				lineBySource.set(source, lines.length);
				lines.push(text);
			}
		};
		renderStatus();
		resultEl.textContent = '';
		resultEl.hidden = true;
		bar.max = 100;
		bar.value = 0;
		popup.hidden = false;
		closeButton.focus();

		/* Totals count each source once, like its line: a source the
		 * server chains back to rewrites its line, and its numbers
		 * with it, so the summary always adds up to the lines. */
		const sourceTotals = new Map<string, { inserted: number; updated: number; skipped: number }>();
		/* null = first call, no source (starts from the first one). */
		let source: string | null = null;

		try {
			/* At most one call per source; the cap is a guard against
			 * a server that ever returns a cycle in `next`. */
			for (let step = 0; step < 10; step += 1) {
				const params: Record<string, string> = source === null ? {} : { source };
				const currentSource = source ?? '';
				/* The in-progress line shows first as "Scraping
				 * <source>..." and is replaced by its result when
				 * the call returns, so the pre always shows live
				 * progress. */
				current = formatTemplate(strings.syncingSource, currentSource)
					+ (total > 0 ? ` (${lines.length}/${total})` : '');
				renderStatus();

				const data: GoldSyncStep = await postAjax<GoldSyncStep>(config, 'kk_logam_mulia_sync', params);

				/* No source in the step: either nothing is enabled
				 * at all (total 0 - show the server's honest error
				 * and stop, never finishing as if a sync had run),
				 * or the remaining sources were disabled mid-run
				 * (total > 0 - finish with what already synced). */
				if (!data.source) {
					current = '';
					if (data.total === 0) {
						if (data.error) {
							setSourceLine('', formatTemplate(strings.failed, data.error));
							renderStatus();
						}
						setRunning(false);
						return;
					}
					break;
				}

				sourceTotals.set(data.source, { inserted: data.inserted, updated: data.updated, skipped: data.skipped });

				total = typeof data.total === 'number' && data.total > 0 ? data.total : 3;
				const done = typeof data.step === 'number' && data.step > 0 ? data.step : step + 1;
				bar.max = total;
				bar.value = done;
				current = '';

				setSourceLine(data.source, data.error
					? formatTemplate(strings.failed, `${data.source}: ${data.error}`)
					: formatTemplate(strings.syncStepDone, data.source, data.inserted, data.updated, data.skipped)
						+ (data.latest_date ? formatTemplate(strings.syncStepLatest, data.latest_date) : ''));
				renderStatus();

				if (data.next === null) {
					break;
				}
				source = data.next;
			}

			bar.value = bar.max;
			current = '';
			let totalInserted = 0;
			let totalUpdated = 0;
			let totalSkipped = 0;
			for (const totals of sourceTotals.values()) {
				totalInserted += totals.inserted;
				totalUpdated += totals.updated;
				totalSkipped += totals.skipped;
			}
			resultEl.textContent = formatTemplate(strings.syncDone, totalInserted, totalUpdated, totalSkipped);
			resultEl.hidden = false;
			renderStatus();
			setRunning(false);
		} catch (error) {
			current = '';
			lines.push(errorMessage(error));
			renderStatus();
			setRunning(false);
		}
	});
}

/* Manual market sync (Market Index page): the Sync now button
 * syncs the saved market selection, one market per AJAX call
 * (kk_market_sync), in order, with the status in one pre inside
 * a popup - the same shape as the gold sync (initGoldSync).
 * A per-market failure is reported as its own line and does not
 * stop the remaining markets. The settings form is disabled with
 * a note saying it is paused. The popup stays open with the full
 * result until the user closes it (Close, backdrop, Escape); the
 * close reloads the page, so the last sync and status show the
 * new data. Without the button (any other admin screen) this
 * does nothing. With no market selected the button is disabled
 * server-side, and a call that reports no market shows the
 * server's error instead of finishing as if a sync had run.
 */
function initMarketSync(): void {
	const button = document.querySelector<HTMLButtonElement>('[data-kk-market-sync]');
	const popup = document.getElementById('kk-market-sync-popup');
	if (!button || !popup) {
		return;
	}
	const bar = popup.querySelector<HTMLProgressElement>('[data-kk-market-sync-bar]');
	const statusEl = popup.querySelector<HTMLElement>('[data-kk-market-sync-status]');
	const closeButton = popup.querySelector<HTMLButtonElement>('[data-kk-market-sync-popup-close]');
	if (!bar || !statusEl || !closeButton) {
		return;
	}
	const settingsForm = document.querySelector<HTMLFormElement>('[data-kk-market-sync-settings]');
	const runningNote = document.querySelector<HTMLElement>('[data-kk-market-sync-running]');

	let running = false;

	/* Every close path reloads: the numbers behind the popup are
	 * stale once a sync has run, and the popup itself says so. */
	const close = (): void => {
		popup.hidden = true;
		button.focus();
		window.location.reload();
	};

	popup.querySelectorAll('[data-kk-market-sync-popup-close]').forEach((el) => {
		el.addEventListener('click', close);
	});

	document.addEventListener('keydown', (event) => {
		if (event.key === 'Escape' && !popup.hidden) {
			close();
		}
	});

	const setRunning = (isRunning: boolean): void => {
		running = isRunning;
		button.disabled = isRunning;
		if (isRunning) {
			button.setAttribute('aria-busy', 'true');
		} else {
			button.removeAttribute('aria-busy');
		}
		if (runningNote) {
			runningNote.hidden = !isRunning;
		}
		if (settingsForm) {
			settingsForm.querySelectorAll<HTMLInputElement | HTMLSelectElement | HTMLButtonElement>('input, select, button').forEach((el) => {
				el.disabled = isRunning;
			});
		}
	};

	/* Localize data missing (stale page, cached markup, blocked
	 * script): never leave a dead button - a click opens the popup
	 * and says so honestly instead of doing nothing. */
	const config = adminData();
	if (!config) {
		button.addEventListener('click', () => {
			statusEl.textContent = adminStrings().adminDataMissing;
			popup.hidden = false;
			closeButton.focus();
		});
		return;
	}

	button.addEventListener('click', async () => {
		if (running) {
			return;
		}
		const strings = adminStrings();
		setRunning(true);
		/* The whole status lives in one pre, set from these lines:
		 * one line per finished market, the in-progress line while
		 * a call runs, the summary once at the end. A market the
		 * server chains back to rewrites its own line instead of
		 * adding a second one. */
		const lines: string[] = [];
		const lineBySource = new Map<string, number>();
		let current = '';
		let total = 0;
		const renderStatus = (): void => {
			statusEl.textContent = [...lines, current].filter((line) => line !== '').join('\n');
		};
		const setSourceLine = (source: string, text: string): void => {
			const at = lineBySource.get(source);
			if (at !== undefined) {
				lines[at] = text;
			} else {
				lineBySource.set(source, lines.length);
				lines.push(text);
			}
		};
		renderStatus();
		bar.max = 100;
		bar.value = 0;
		popup.hidden = false;
		closeButton.focus();

		/* null = first call, no market (starts from the first one). */
		let market: string | null = null;

		try {
			/* At most one call per selected market; the cap is a
			 * guard against a server that ever returns a cycle
			 * in `next`. */
			for (let step = 0; step < 10; step += 1) {
				const params: Record<string, string> = market === null ? {} : { market };
				const currentMarket = market ?? '';
				/* The in-progress line shows first as "Syncing
				 * <market>..." and is replaced by its result when
				 * the call returns, so the pre always shows live
				 * progress. */
				current = formatTemplate(strings.syncingMarket, currentMarket)
					+ (total > 0 ? ` (${lines.length}/${total})` : '');
				renderStatus();

				const data: MarketSyncStep = await postAjax<MarketSyncStep>(config, 'kk_market_sync', params);

				/* No market in the step: either nothing is selected
				 * at all (total 0 - show the server's honest error
				 * and stop, never finishing as if a sync had run),
				 * or the remaining markets were unselected mid-run
				 * (total > 0 - finish with what already synced). */
				if (!data.market) {
					current = '';
					if (data.total === 0) {
						if (data.error) {
							setSourceLine('', formatTemplate(strings.failed, data.error));
							renderStatus();
						}
						setRunning(false);
						return;
					}
					break;
				}

				total = typeof data.total === 'number' && data.total > 0 ? data.total : 3;
				const done = typeof data.step === 'number' && data.step > 0 ? data.step : step + 1;
				bar.max = total;
				bar.value = done;
				current = '';

				setSourceLine(data.market, !data.ok
					? formatTemplate(strings.failed, `${data.label}: ${data.error ?? ''}`)
					: data.skipped
						? formatTemplate(strings.syncMarketSkipped, data.label)
						: formatTemplate(strings.syncMarketDone, data.label, data.symbols));
				renderStatus();

				if (data.next === null) {
					break;
				}
				market = data.next;
			}

			bar.value = bar.max;
			current = '';
			/* The summary goes first, never after the lines: the
			 * bottom copy was the duplicate. */
			lines.unshift(strings.marketSyncDone);
			renderStatus();
			setRunning(false);
		} catch (error) {
			current = '';
			lines.push(errorMessage(error));
			renderStatus();
			setRunning(false);
		}
	});
}

interface MailPoetSyncResult {
	lines: string[];
	summary: string;
	pushed: number;
	pulled: number;
	already: number;
	failed: number;
	ignored: number;
	remaining: number;
}

/*
 * MailPoet sync (Subscribers page): the Sync With MailPoet
 * button opens a popup and runs the sync in one AJAX call
 * (kk_mailpoet_sync) - local subscribers into MailPoet, then
 * MailPoet subscribers not stored here yet into the local table.
 * One pre holds the per-address lines, the run summary shows once
 * in a success notice below it - the same shape as the gold sync
 * popup (initGoldSync). The settings form is disabled while the
 * sync runs. The popup stays open with the full result until the
 * user closes it (Close, backdrop, Escape); the close reloads
 * the page, so the pending count and the list show the synced
 * rows. Without the button (any other admin screen) this does
 * nothing. Without MailPoet the button is not rendered at all,
 * and a call that reports it missing shows the server's error
 * instead of finishing as if a sync had run.
 *
 * The toggle gates the push direction, not the button: on, the
 * click syncs both ways; off, it only imports from MailPoet,
 * and the button says "Import from MailPoet". Flipping the
 * toggle swaps the button label at once, and the popup title
 * follows the button when it opens, so the mode is visible
 * before the click and during the run.
 */
function initMailPoetSync(): void {
	const button = document.querySelector<HTMLButtonElement>('[data-kk-mailpoet-sync]');
	const popup = document.getElementById('kk-mailpoet-sync-popup');
	if (!button || !popup) {
		return;
	}
	const bar = popup.querySelector<HTMLProgressElement>('[data-kk-mailpoet-sync-bar]');
	const statusEl = popup.querySelector<HTMLElement>('[data-kk-mailpoet-sync-status]');
	const resultEl = popup.querySelector<HTMLElement>('[data-kk-mailpoet-sync-result]');
	const closeButton = popup.querySelector<HTMLButtonElement>('[data-kk-mailpoet-sync-popup-close]');
	if (!bar || !statusEl || !resultEl || !closeButton) {
		return;
	}
	const titleEl = popup.querySelector<HTMLElement>('#kk-mailpoet-sync-popup-title');
	const settingsForm = document.querySelector<HTMLFormElement>('[data-kk-mailpoet-settings]');

	/* The toggle swaps the button label at once: the two labels
	 * ride on the button itself, so no save or reload is needed
	 * to see which direction the next click runs. */
	const toggle = settingsForm?.querySelector<HTMLInputElement>('input[name="kk_mailpoet_sync"]') ?? null;
	const syncLabel = button.getAttribute('data-kk-mailpoet-label-sync') ?? '';
	const importLabel = button.getAttribute('data-kk-mailpoet-label-import') ?? '';
	if (toggle && syncLabel !== '' && importLabel !== '') {
		toggle.addEventListener('change', () => {
			button.textContent = toggle.checked ? syncLabel : importLabel;
		});
	}

	let running = false;

	/* Every close path reloads: the numbers behind the popup are
	 * stale once a sync has run, and the popup itself says so. */
	const close = (): void => {
		popup.hidden = true;
		button.focus();
		window.location.reload();
	};

	popup.querySelectorAll('[data-kk-mailpoet-sync-popup-close]').forEach((el) => {
		el.addEventListener('click', close);
	});

	document.addEventListener('keydown', (event) => {
		if (event.key === 'Escape' && !popup.hidden) {
			close();
		}
	});

	const setRunning = (isRunning: boolean): void => {
		running = isRunning;
		button.disabled = isRunning;
		if (isRunning) {
			button.setAttribute('aria-busy', 'true');
		} else {
			button.removeAttribute('aria-busy');
		}
		if (settingsForm) {
			settingsForm.querySelectorAll<HTMLInputElement | HTMLSelectElement | HTMLButtonElement>('input, select, button').forEach((el) => {
				el.disabled = isRunning;
			});
		}
	};

	/* Localize data missing (stale page, cached markup, blocked
	 * script): never leave a dead button - a click opens the popup
	 * and says so honestly instead of doing nothing. */
	const config = adminData();
	if (!config) {
		button.addEventListener('click', () => {
			statusEl.textContent = adminStrings().adminDataMissing;
			popup.hidden = false;
			closeButton.focus();
		});
		return;
	}

	button.addEventListener('click', async () => {
		if (running) {
			return;
		}
		const strings = adminStrings();
		setRunning(true);
		/* The popup title follows the button that opened it, so a
		 * toggle flip without a save still shows the right mode;
		 * the progress line says which direction is running. */
		const label = button.textContent?.trim() ?? '';
		if (titleEl && label !== '') {
			titleEl.textContent = label;
		}
		const pullOnly = toggle ? !toggle.checked : false;
		/* The whole status lives in one pre, set from the lines the
		 * server returns: one line per address, pushed / pulled /
		 * already synced / failed with its reason. The summary is
		 * never a pre line - it shows once in the notice below. */
		statusEl.textContent = pullOnly ? strings.importingMailPoet : strings.syncingMailPoet;
		resultEl.textContent = '';
		resultEl.hidden = true;
		bar.max = 100;
		bar.value = 0;
		popup.hidden = false;
		closeButton.focus();

		try {
			/* The toggle as the user sees it rides along: a
			 * flip without a save still runs the mode the
			 * button advertises, instead of the saved setting
			 * behind it. Without a toggle (a stale page) the
			 * request carries no flag and the server falls back
			 * to the saved setting. */
			const params: Record<string, string> = {};
			if (toggle) {
				params.push = toggle.checked ? '1' : '0';
			}
			const data = await postAjax<MailPoetSyncResult>(config, 'kk_mailpoet_sync', params);
			statusEl.textContent = data.lines.join('\n');
			resultEl.textContent = data.summary;
			resultEl.hidden = false;
			bar.value = bar.max;
			setRunning(false);
		} catch (error) {
			statusEl.textContent = formatTemplate(strings.failed, errorMessage(error));
			setRunning(false);
		}
	});
}

interface FastSearchProgressStep {
	key: string;
	name: string;
	installed: boolean;
	message: string;
}

interface FastSearchProgress {
	running: boolean;
	done: boolean;
	total: number;
	completed: number;
	failed: number;
	results: FastSearchProgressStep[];
	message?: string;
}

interface FastSearchStart {
	already_installed: boolean;
	job_token?: string;
	total?: number;
	message: string;
}

interface FastSearchStatus {
	running: boolean;
	progress?: FastSearchProgress;
	ready: boolean;
}

/*
 * Fast Search index build (Setup page): the Build indexes button
 * opens a popup and runs the build inside it, one index per AJAX
 * call (kk_fast_search_start, then kk_fast_search_chunk until
 * done), with a progress bar and one line per finished index.
 * The popup is the same centered + blurred-backdrop pattern as
 * the gold sync popup; closing it reloads the page so the index
 * status table behind it shows the new state.
 */
function initFastSearchBuild(): void {
	const button = document.querySelector<HTMLButtonElement>('[data-kk-fast-search-build]');
	const popup = document.getElementById('kk-fast-search-popup');
	if (!button || !popup) {
		return;
	}
	const bar = popup.querySelector<HTMLProgressElement>('[data-kk-fast-search-bar]');
	const statusEl = popup.querySelector<HTMLElement>('[data-kk-fast-search-status]');
	const stepsEl = popup.querySelector<HTMLElement>('[data-kk-fast-search-steps]');
	const result = popup.querySelector<HTMLElement>('[data-kk-fast-search-result]');
	const closeButton = popup.querySelector<HTMLButtonElement>('[data-kk-fast-search-popup-close]');
	if (!bar || !statusEl || !stepsEl || !result || !closeButton) {
		return;
	}
	const settingsForm = document.querySelector<HTMLFormElement>('[data-kk-fast-search-settings]');

	let running = false;

	/* Every close path reloads: the index status behind the popup
	 * is stale once a build has run, and the popup itself says so. */
	const close = (): void => {
		popup.hidden = true;
		button.focus();
		window.location.reload();
	};

	popup.querySelectorAll('[data-kk-fast-search-popup-close]').forEach((el) => {
		el.addEventListener('click', close);
	});

	document.addEventListener('keydown', (event) => {
		if (event.key === 'Escape' && !popup.hidden) {
			close();
		}
	});

	const setRunning = (isRunning: boolean): void => {
		running = isRunning;
		button.disabled = isRunning;
		if (isRunning) {
			button.setAttribute('aria-busy', 'true');
		} else {
			button.removeAttribute('aria-busy');
		}
		if (settingsForm) {
			settingsForm.querySelectorAll<HTMLInputElement | HTMLSelectElement | HTMLButtonElement>('input, select, button').forEach((el) => {
				el.disabled = isRunning;
			});
		}
	};

	const renderProgress = (progress: FastSearchProgress): void => {
		const strings = adminStrings();
		bar.max = progress.total;
		bar.value = progress.completed;
		statusEl.textContent = formatTemplate(strings.fastSearchProgress, progress.completed, progress.total);
		stepsEl.replaceChildren();
		progress.results.forEach((step) => {
			const line = document.createElement('li');
			line.textContent = step.installed
				? `${step.name}: ${strings.fastSearchInstalled}`
				: `${step.name}: ${strings.fastSearchFailed}${step.message ? ` - ${step.message}` : ''}`;
			stepsEl.appendChild(line);
		});
	};

	/* Localize data missing (stale page, cached markup, blocked
	 * script): never leave a dead button - a click opens the popup
	 * and says so honestly instead of doing nothing. */
	const config = adminData();
	if (!config) {
		button.addEventListener('click', () => {
			statusEl.textContent = '';
			stepsEl.replaceChildren();
			result.textContent = adminStrings().adminDataMissing;
			popup.hidden = false;
			closeButton.focus();
		});
		return;
	}

	button.addEventListener('click', async () => {
		if (running) {
			return;
		}
		const strings = adminStrings();
		setRunning(true);
		result.textContent = '';
		stepsEl.replaceChildren();
		bar.max = 100;
		bar.value = 0;
		statusEl.textContent = strings.fastSearchStarting;
		popup.hidden = false;
		closeButton.focus();

		try {
			const started = await postAjax<FastSearchStart>(config, 'kk_fast_search_start', {});
			if (started.already_installed) {
				bar.value = bar.max;
				statusEl.textContent = started.message;
				setRunning(false);
				return;
			}
			const token = started.job_token ?? '';
			if (token === '') {
				throw new Error(strings.fastSearchError);
			}
			statusEl.textContent = strings.fastSearchBuilding;
			/* One chunk call per index; the cap is a guard against
			 * a server that ever returns done: false forever. */
			const maxSteps = (started.total ?? 0) + 2;
			for (let step = 0; step < maxSteps; step += 1) {
				const progress = await postAjax<FastSearchProgress>(config, 'kk_fast_search_chunk', { job_token: token });
				renderProgress(progress);
				if (progress.done) {
					bar.value = bar.max;
					statusEl.textContent = progress.failed > 0 ? strings.fastSearchDoneErrors : strings.fastSearchDone;
					if (progress.message) {
						result.textContent = progress.message;
					}
					setRunning(false);
					return;
				}
			}
			throw new Error(strings.fastSearchError);
		} catch (error) {
			/* A build started in another tab between page load and
			 * click answers 409: show its progress instead of a
			 * dead end. Any other failure shows the error. */
			try {
				const state = await postAjax<FastSearchStatus>(config, 'kk_fast_search_status', {});
				if (state.running && state.progress) {
					renderProgress(state.progress);
					statusEl.textContent = strings.fastSearchRunning;
				} else {
					const line = document.createElement('div');
					line.textContent = errorMessage(error);
					result.appendChild(line);
				}
			} catch {
				const line = document.createElement('div');
				line.textContent = errorMessage(error);
				result.appendChild(line);
			}
			setRunning(false);
		}
	});
}

/*
 * Summary tab chart (Gold Prices page): the brand picker + days
 * selector re-render the chart through kk_gold_chart without a
 * page reload. Mirrors the Data Desk preview refresh: debounced,
 * loading state, last-good kept on failure. No box checked means
 * the enabled brands (the server falls back the same way), so
 * the chart never goes empty from unchecking alone.
 */
function initGoldSummaryChart(): void {
	const container = document.querySelector<HTMLElement>('[data-kk-gold-summary-chart]');
	const days = document.querySelector<HTMLSelectElement>('[data-kk-gold-summary-days]');
	const status = document.querySelector<HTMLElement>('[data-kk-gold-summary-status]');
	if (!container || !days) {
		return;
	}

	const config = adminData();
	const boxes = Array.from(document.querySelectorAll<HTMLInputElement>('[data-kk-gold-summary-brand]'));

	let timer: number | null = null;
	let lastGood = container.innerHTML;
	const refresh = (): void => {
		if (timer !== null) {
			window.clearTimeout(timer);
			timer = null;
		}
		timer = window.setTimeout(() => {
			if (!config) {
				if (status) {
					status.textContent = adminStrings().adminDataMissing;
				}
				return;
			}
			const params: Record<string, string> = {
				days: days.value,
				brands: boxes.filter((box) => box.checked).map((box) => box.value).join(','),
			};
			container.classList.add('is-loading');
			if (status) {
				status.textContent = adminStrings().loadingChart;
			}
			void postAjax<{ html: string }>(config, 'kk_gold_chart', params)
				.then((data) => {
					container.innerHTML = data.html;
					lastGood = data.html;
					if (status) {
						status.textContent = '';
					}
				})
				.catch((error: unknown) => {
					container.innerHTML = lastGood;
					if (status) {
						status.textContent = errorMessage(error);
					}
				})
				.finally(() => {
					container.classList.remove('is-loading');
				});
		}, 300);
	};

	days.addEventListener('change', refresh);
	for (const box of boxes) {
		box.addEventListener('change', refresh);
	}
}

/**
 * Provider picker popups on the Settings -> Markets screen.
 *
 * Each market has a provider dropdown and a "Choose what to show"
 * button. The button opens a centered popup (blurred backdrop) that
 * lists exactly what the selected provider can supply, as checkboxes.
 * Only the selected provider's group is visible and enabled, so only
 * its choices are submitted; switching the provider swaps the group
 * and refreshes the "Showing: ..." summary under the dropdown.
 * The summary also updates live as checkboxes are ticked. Close on
 * Done, backdrop click, or Escape. Without JS the popup stays hidden
 * and the market shows every symbol the provider supplies.
 */
function initProviderPickers(): void {
	const pickers = document.querySelectorAll<HTMLElement>('[data-kk-provider-picker]');

	pickers.forEach((picker) => {
		const market = picker.dataset.kkProviderPicker;
		if (!market) {
			return;
		}

		const select = document.querySelector<HTMLSelectElement>(
			`[data-kk-market-provider="${market}"]`,
		);
		const openButton = document.querySelector<HTMLButtonElement>(
			`[data-kk-provider-picker-open="${market}"]`,
		);
		const summary = document.querySelector<HTMLElement>(
			`[data-kk-provider-picker-summary="${market}"]`,
		);

		if (!select || !openButton) {
			return;
		}

		const groups = Array.from(
			picker.querySelectorAll<HTMLElement>('[data-kk-provider-picker-group]'),
		);

		const showGroup = (providerId: string): void => {
			groups.forEach((group) => {
				const active = group.dataset.kkProviderPickerGroup === providerId;
				group.hidden = !active;
				group.querySelectorAll<HTMLInputElement>('input[type="checkbox"]').forEach((box) => {
					box.disabled = !active;
				});
			});
		};

		const refreshSummary = (): void => {
			if (!summary) {
				return;
			}

			const active = groups.find((group) => !group.hidden);
			if (!active) {
				return;
			}

			const labels = Array.from(
				active.querySelectorAll<HTMLInputElement>('input[type="checkbox"]:checked'),
			).map((box) => {
				const label = box.closest('label');
				return label ? (label.textContent ?? '').trim() : '';
			}).filter((text) => text !== '');

			// The server renders "Showing: ..." with the list; keep
			// the same shape and only swap the list itself.
			const prefix = summary.textContent?.split(':')[0] ?? 'Showing';
			summary.textContent = `${prefix}: ${labels.join(', ')}`;
		};

		const open = (): void => {
			showGroup(select.value);
			picker.hidden = false;
			const done = picker.querySelector<HTMLButtonElement>('[data-kk-provider-picker-close]');
			done?.focus();
		};

		const close = (): void => {
			picker.hidden = true;
			refreshSummary();
			openButton.focus();
		};

		select.addEventListener('change', () => {
			showGroup(select.value);
			refreshSummary();
		});

		openButton.addEventListener('click', open);

		picker.querySelectorAll('[data-kk-provider-picker-close]').forEach((el) => {
			el.addEventListener('click', close);
		});

		picker.addEventListener('change', (event) => {
			if ((event.target as HTMLElement).matches('input[type="checkbox"]')) {
				refreshSummary();
			}
		});

		document.addEventListener('keydown', (event) => {
			if (event.key === 'Escape' && !picker.hidden) {
				close();
			}
		});
	});
}

/**
 * Menu item icon picker on Appearance -> Menus.
 *
 * Each menu item has a "Choose icon" button, a preview row (icon
 * square + colour picker, same size) and the icon name under it. The
 * button opens one shared centered popup (blurred backdrop) with a
 * search box and a grid of the theme's Feather icons (290). Picking
 * an icon writes it to the item's hidden input and refreshes the
 * preview and the name; "Remove icon" clears it. The colour picker
 * writes to the item's hidden colour input, colours the preview live
 * and appends the hex to the name; the x clears back to the inherited
 * link colour. Close on Close, backdrop click, or Escape. The grid is
 * built lazily on first open. Without JS the button does nothing and
 * the saved icon (if any) stays.
 */
function initMenuIconPickers(): void {
	const popup = document.getElementById('kk-menu-icon-popup');
	if (!popup) {
		return;
	}
	const data =
		typeof kkAdminData !== 'undefined' ? kkAdminData.menuIcons : undefined;
	if (!data) {
		return;
	}
	const grid = popup.querySelector<HTMLElement>('[data-kk-menu-icon-grid]');
	const search =
		popup.querySelector<HTMLInputElement>('#kk-menu-icon-search');
	const empty = popup.querySelector<HTMLElement>('[data-kk-menu-icon-empty]');
	if (!grid || !search || !empty) {
		return;
	}

	let currentItemId: string | null = null;
	let opener: HTMLButtonElement | null = null;
	let gridBuilt = false;

	const iconSvg = (name: string): string => data.builtIn[name] ?? '';

	const buildGrid = (): void => {
		if (gridBuilt) {
			return;
		}
		gridBuilt = true;
		const fragment = document.createDocumentFragment();
		const addButton = (name: string): void => {
			const button = document.createElement('button');
			button.type = 'button';
			button.className = 'kk-menu-icon-grid-item';
			button.dataset.kkMenuIconName = name;
			button.title = name;
			button.setAttribute('aria-label', name);
			button.innerHTML = iconSvg(name);
			fragment.appendChild(button);
		};
		Object.keys(data.builtIn)
			.sort()
			.forEach(addButton);
		grid.appendChild(fragment);
	};

	const markSelected = (name: string): void => {
		grid
			.querySelectorAll('.kk-menu-icon-grid-item.is-selected')
			.forEach((el) => el.classList.remove('is-selected'));
		if (name === '') {
			return;
		}
		grid
			.querySelector(`[data-kk-menu-icon-name="${CSS.escape(name)}"]`)
			?.classList.add('is-selected');
	};

	const filterGrid = (): void => {
		const query = search.value.trim().toLowerCase();
		let visible = 0;
		grid
			.querySelectorAll<HTMLElement>('.kk-menu-icon-grid-item')
			.forEach((button) => {
				const name = button.dataset.kkMenuIconName ?? '';
				const match = query === '' || name.toLowerCase().includes(query);
				button.hidden = !match;
				if (match) {
					visible += 1;
				}
			});
		empty.hidden = visible > 0;
	};

	const colorInputFor = (itemId: string): HTMLInputElement | null =>
		document.querySelector<HTMLInputElement>(
			`[data-kk-menu-icon-color-input="${CSS.escape(itemId)}"]`,
		);

	const setName = (itemId: string, name: string): void => {
		const nameEl = document.querySelector<HTMLElement>(
			`[data-kk-menu-icon-name="${CSS.escape(itemId)}"]`,
		);
		if (!nameEl) {
			return;
		}
		if (name === '') {
			nameEl.textContent = data.noIcon;
			return;
		}
		const color = colorInputFor(itemId)?.value ?? '';
		nameEl.textContent = color === '' ? name : `${name} - ${color}`;
	};

	const applyColor = (itemId: string, color: string): void => {
		const hidden = colorInputFor(itemId);
		if (hidden) {
			hidden.value = color;
		}
		const preview = document.querySelector<HTMLElement>(
			`[data-kk-menu-icon-preview="${CSS.escape(itemId)}"]`,
		);
		if (preview) {
			if (color === '') {
				preview.style.removeProperty('color');
			} else {
				preview.style.color = color;
			}
		}
		const clear = document.querySelector<HTMLElement>(
			`[data-kk-menu-icon-color-clear="${CSS.escape(itemId)}"]`,
		);
		if (clear) {
			clear.hidden = color === '';
		}
		// The swatch shows the transparency checkerboard while no colour
		// is saved; the native input keeps the default green as the
		// dialog's starting value (it is never the saved state).
		const wrap = document.querySelector<HTMLElement>(
			`[data-kk-menu-icon-color-wrap="${CSS.escape(itemId)}"]`,
		);
		if (wrap) {
			wrap.classList.toggle('is-empty', color === '');
		}
		const input = document.querySelector<HTMLInputElement>(
			`[data-kk-menu-icon-input="${CSS.escape(itemId)}"]`,
		);
		setName(itemId, input?.value ?? '');
	};

	const setPreview = (itemId: string, name: string): void => {
		const input = document.querySelector<HTMLInputElement>(
			`[data-kk-menu-icon-input="${CSS.escape(itemId)}"]`,
		);
		if (input && input.value !== name) {
			input.value = name;
			/* Linked inputs (Customizer settings) pick the value up on
			 * change, the same sync TermSelectControl uses; menu item
			 * and widget inputs have no change listener, so this is a
			 * no-op for them. */
			input.dispatchEvent(new Event('change', { bubbles: true }));
		}
		const preview = document.querySelector<HTMLElement>(
			`[data-kk-menu-icon-preview="${CSS.escape(itemId)}"]`,
		);
		if (!preview) {
			return;
		}
		preview.textContent = '';
		preview.classList.toggle('is-empty', name === '');
		if (name !== '') {
			const iconHolder = document.createElement('span');
			iconHolder.innerHTML = iconSvg(name);
			preview.append(iconHolder);
		}
		setName(itemId, name);
	};

	const close = (): void => {
		popup.hidden = true;
		currentItemId = null;
		if (opener) {
			opener.focus();
			opener = null;
		}
	};

	const open = (button: HTMLButtonElement): void => {
		/* Menu buttons carry the item id; widget buttons carry the
		 * widget field id - both are the key the shared setPreview /
		 * setName below look the hidden input up by. */
		currentItemId =
			button.dataset.kkMenuIconPick ??
			button.dataset.kkWidgetIconPick ??
			null;
		if (!currentItemId) {
			return;
		}
		opener = button;
		buildGrid();
		const input = document.querySelector<HTMLInputElement>(
			`[data-kk-menu-icon-input="${CSS.escape(currentItemId)}"]`,
		);
		markSelected(input?.value ?? '');
		search.value = '';
		filterGrid();
		popup.hidden = false;
		search.focus();
	};

	/* Menu items are added dynamically (Appearance -> Menus adds a
	 * new item without a reload) and widget icon buttons are
	 * re-rendered by the Customizer, so load-time binding would
	 * miss both: the open buttons are wired by document
	 * delegation instead, into the same open() below. */
	document.addEventListener('click', (event) => {
		const button = (event.target as HTMLElement).closest(
			'[data-kk-menu-icon-pick], [data-kk-widget-icon-pick]',
		) as HTMLButtonElement | null;
		if (!button) {
			return;
		}
		open(button);
	});

	/* The colour picker and its clear button live on the same
	 * dynamically added menu items, so they are delegated too. */
	document.addEventListener('input', (event) => {
		const picker = (event.target as HTMLElement).closest(
			'[data-kk-menu-icon-color]',
		) as HTMLInputElement | null;
		if (!picker) {
			return;
		}
		const itemId = picker.dataset.kkMenuIconColor ?? '';
		if (itemId !== '') {
			applyColor(itemId, picker.value);
		}
	});

	document.addEventListener('click', (event) => {
		const button = (event.target as HTMLElement).closest(
			'[data-kk-menu-icon-color-clear]',
		) as HTMLButtonElement | null;
		if (!button) {
			return;
		}
		const itemId = button.dataset.kkMenuIconColorClear ?? '';
		if (itemId === '') {
			return;
		}
		const picker = document.querySelector<HTMLInputElement>(
			`[data-kk-menu-icon-color="${CSS.escape(itemId)}"]`,
		);
		if (picker) {
			picker.value = data.defaultColor;
		}
		applyColor(itemId, '');
	});

	grid.addEventListener('click', (event) => {
		const button = (event.target as HTMLElement).closest(
			'.kk-menu-icon-grid-item',
		) as HTMLButtonElement | null;
		if (!button || !currentItemId) {
			return;
		}
		const name = button.dataset.kkMenuIconName ?? '';
		setPreview(currentItemId, name);
		markSelected(name);
		close();
	});

	search.addEventListener('input', filterGrid);

	popup
		.querySelector('[data-kk-menu-icon-remove]')
		?.addEventListener('click', () => {
			if (currentItemId) {
				/* Fields with a declared default (the Customizer menu
				 * icon) reset to it; menu items and widgets clear. */
				const input = document.querySelector<HTMLInputElement>(
					`[data-kk-menu-icon-input="${CSS.escape(currentItemId)}"]`,
				);
				setPreview(
					currentItemId,
					input?.dataset.kkMenuIconDefault ?? '',
				);
			}
			close();
		});

	popup.querySelectorAll('[data-kk-menu-icon-close]').forEach((el) => {
		el.addEventListener('click', close);
	});

	document.addEventListener('keydown', (event) => {
		if (event.key === 'Escape' && !popup.hidden) {
			close();
		}
	});
}

interface AgendaLinkResult {
	id: number;
	title: string;
	type: string;
	url: string;
}

/**
 * Agenda widget form extras (widgets.php + Customizer).
 *
 * - "Show icon" toggles the icon picker row in the same form.
 * - "Link to" searches published posts and pages by title through
 *   kk_agenda_link_search; picking a result stores its id and shows
 *   the chosen title, "Remove link" clears it again. The search box
 *   is progressive enhancement: without JS the saved link (if any)
 *   stays exactly as the server rendered it.
 *
 * Widget forms are re-rendered by the Customizer, so everything here
 * is delegated from the document - no load-time binding.
 */
function initAgendaWidgetFields(): void {
	const config = adminData();
	if (!config) {
		return;
	}

	/* "Card style" shows / hides the Choose Own colour rows in the
	 * same form. */
	document.addEventListener('change', (event) => {
		const select = (event.target as HTMLElement).closest(
			'[data-kk-agenda-style-select]',
		) as HTMLSelectElement | null;
		if (!select) {
			return;
		}
		const field = scopeFor(select)?.querySelector<HTMLElement>(
			'[data-kk-agenda-custom-colors]',
		);
		if (field) {
			field.hidden = select.value !== 'custom';
		}
	});

	/* "Show icon" shows / hides the icon picker in the same form. */
	document.addEventListener('change', (event) => {
		const toggle = (event.target as HTMLElement).closest(
			'[data-kk-agenda-icon-toggle]',
		) as HTMLInputElement | null;
		if (!toggle) {
			return;
		}
		const field = scopeFor(toggle)?.querySelector<HTMLElement>(
			'[data-kk-agenda-icon-field]',
		);
		if (field) {
			field.hidden = !toggle.checked;
		}
	});

	/* A Choose Own colour row: the visible swatch is only the picker -
	 * the hidden input holds the real value (empty = fall back to the
	 * theme colour), and the x button clears it back to empty. */
	const syncColorRow = (scope: HTMLElement | null, key: string): void => {
		const input = scope?.querySelector<HTMLInputElement>(
			`[data-kk-agenda-color-input="${key}"]`,
		);
		const hex = scope?.querySelector<HTMLElement>(
			`[data-kk-agenda-color-hex="${key}"]`,
		);
		const wrap = scope?.querySelector<HTMLElement>(
			`[data-kk-agenda-color-wrap="${key}"]`,
		);
		const clear = scope?.querySelector<HTMLElement>(
			`[data-kk-agenda-color-clear="${key}"]`,
		);
		if (hex && input) {
			hex.textContent = input.value;
		}
		if (wrap) {
			wrap.classList.toggle('is-empty', !input || input.value === '');
		}
		if (clear) {
			clear.hidden = !input || input.value === '';
		}
	};

	document.addEventListener('input', (event) => {
		const picker = (event.target as HTMLElement).closest(
			'[data-kk-agenda-color]',
		) as HTMLInputElement | null;
		if (!picker) {
			return;
		}
		const key = picker.dataset.kkAgendaColor ?? '';
		const scope = scopeFor(picker);
		const input = scope?.querySelector<HTMLInputElement>(
			`[data-kk-agenda-color-input="${key}"]`,
		);
		if (input) {
			input.value = picker.value;
		}
		syncColorRow(scope, key);
	});

	document.addEventListener('click', (event) => {
		const clear = (event.target as HTMLElement).closest(
			'[data-kk-agenda-color-clear]',
		) as HTMLElement | null;
		if (!clear) {
			return;
		}
		const key = clear.dataset.kkAgendaColorClear ?? '';
		const scope = scopeFor(clear);
		const input = scope?.querySelector<HTMLInputElement>(
			`[data-kk-agenda-color-input="${key}"]`,
		);
		if (input) {
			input.value = '';
		}
		syncColorRow(scope, key);
	});

	/* Quote widget colour rows: the same shape as the agenda rows -
	 * the visible swatch is only the picker, the hidden input holds
	 * the real value (empty = fall back to the theme colour), and
	 * the x button clears it back to empty. No hex readout. */
	const syncQuoteColorRow = (scope: HTMLElement | null, key: string): void => {
		const input = scope?.querySelector<HTMLInputElement>(
			`[data-kk-quote-color-input="${key}"]`,
		);
		const wrap = scope?.querySelector<HTMLElement>(
			`[data-kk-quote-color-wrap="${key}"]`,
		);
		const clear = scope?.querySelector<HTMLElement>(
			`[data-kk-quote-color-clear="${key}"]`,
		);
		if (wrap) {
			wrap.classList.toggle('is-empty', !input || input.value === '');
		}
		if (clear) {
			clear.hidden = !input || input.value === '';
		}
	};

	document.addEventListener('input', (event) => {
		const picker = (event.target as HTMLElement).closest(
			'[data-kk-quote-color]',
		) as HTMLInputElement | null;
		if (!picker) {
			return;
		}
		const key = picker.dataset.kkQuoteColor ?? '';
		const scope = scopeFor(picker);
		const input = scope?.querySelector<HTMLInputElement>(
			`[data-kk-quote-color-input="${key}"]`,
		);
		if (input) {
			input.value = picker.value;
		}
		syncQuoteColorRow(scope, key);
	});

	document.addEventListener('click', (event) => {
		const clear = (event.target as HTMLElement).closest(
			'[data-kk-quote-color-clear]',
		) as HTMLElement | null;
		if (!clear) {
			return;
		}
		const key = clear.dataset.kkQuoteColorClear ?? '';
		const scope = scopeFor(clear);
		const input = scope?.querySelector<HTMLInputElement>(
			`[data-kk-quote-color-input="${key}"]`,
		);
		if (input) {
			input.value = '';
		}
		syncQuoteColorRow(scope, key);
	});

	/* Reset clears every Quote colour back to empty in one go -
	 * empty is the theme default for each slot, same as the x
	 * button does for one row. */
	document.addEventListener('click', (event) => {
		const reset = (event.target as HTMLElement).closest(
			'[data-kk-quote-color-reset]',
		) as HTMLElement | null;
		if (!reset) {
			return;
		}
		const scope = scopeFor(reset);
		['bg_color', 'text_color', 'role_color', 'link_color'].forEach((resetKey) => {
			const input = scope?.querySelector<HTMLInputElement>(
				`[data-kk-quote-color-input="${resetKey}"]`,
			);
			if (input) {
				input.value = '';
			}
			syncQuoteColorRow(scope, resetKey);
		});
	});

	const scopeFor = (el: HTMLElement): HTMLElement | null =>
		el.closest('form') ??
		el.closest('.widget-content') ??
		el.parentElement;

	const resultsFor = (input: HTMLInputElement): HTMLElement | null =>
		scopeFor(input)?.querySelector<HTMLElement>(
			'[data-kk-agenda-link-results]',
		) ?? null;

	const setMessage = (results: HTMLElement, message: string): void => {
		results.replaceChildren();
		const line = document.createElement('p');
		line.className = 'description';
		line.textContent = message;
		results.append(line);
		results.hidden = false;
	};

	const renderResults = (
		results: HTMLElement,
		items: AgendaLinkResult[],
	): void => {
		results.replaceChildren();
		if (items.length === 0) {
			setMessage(results, adminStrings().noResults);
			return;
		}
		const fragment = document.createDocumentFragment();
		for (const item of items) {
			const button = document.createElement('button');
			button.type = 'button';
			button.className = 'kk-term-picker-option';
			button.dataset.kkAgendaLinkPick = String(item.id);
			button.dataset.kkAgendaLinkTitle = item.title;
			button.dataset.kkAgendaLinkType = item.type;
			button.textContent = `${item.title} - ${item.type}`;
			fragment.appendChild(button);
		}
		results.append(fragment);
		results.hidden = false;
	};

	/* One debounced request per input; a newer keystroke aborts the
	 * previous one, so a slow reply can never overwrite fresher
	 * results. */
	const timers = new WeakMap<HTMLElement, number>();
	const controllers = new WeakMap<HTMLElement, AbortController>();

	const runSearch = async (
		input: HTMLInputElement,
		query: string,
	): Promise<void> => {
		const results = resultsFor(input);
		if (!results) {
			return;
		}
		const controller = new AbortController();
		controllers.set(input, controller);
		try {
			const data = await postAjax<{ results: AgendaLinkResult[] }>(
				config,
				'kk_agenda_link_search',
				{ query },
				controller.signal,
			);
			/* Typed on meanwhile: a newer search owns the list. */
			if (input.value.trim() !== query) {
				return;
			}
			renderResults(results, data.results);
		} catch (error) {
			if (error instanceof DOMException && error.name === 'AbortError') {
				return;
			}
			if (input.value.trim() !== query) {
				return;
			}
			setMessage(results, errorMessage(error));
		}
	};

	document.addEventListener('input', (event) => {
		const input = (event.target as HTMLElement).closest(
			'[data-kk-agenda-link-search]',
		) as HTMLInputElement | null;
		if (!input) {
			return;
		}
		const query = input.value.trim();
		const results = resultsFor(input);
		if (!results) {
			return;
		}
		const prev = timers.get(input);
		if (prev !== undefined) {
			window.clearTimeout(prev);
		}
		controllers.get(input)?.abort();
		if (query.length < 2) {
			results.replaceChildren();
			results.hidden = true;
			return;
		}
		setMessage(results, adminStrings().searching);
		timers.set(
			input,
			window.setTimeout(() => {
				void runSearch(input, query);
			}, 250),
		);
	});

	/* Pick a result: store its id, show the chosen title + type. */
	document.addEventListener('click', (event) => {
		const button = (event.target as HTMLElement).closest(
			'[data-kk-agenda-link-pick]',
		) as HTMLButtonElement | null;
		if (!button) {
			return;
		}
		const scope = scopeFor(button);
		if (!scope) {
			return;
		}
		const input = scope.querySelector<HTMLInputElement>(
			'[data-kk-agenda-link-input]',
		);
		const search = scope.querySelector<HTMLInputElement>(
			'[data-kk-agenda-link-search]',
		);
		const chosen = scope.querySelector<HTMLElement>(
			'[data-kk-agenda-link-chosen]',
		);
		const titleEl = scope.querySelector<HTMLElement>(
			'[data-kk-agenda-link-chosen-title]',
		);
		const typeEl = scope.querySelector<HTMLElement>(
			'[data-kk-agenda-link-chosen-type]',
		);
		const results = scope.querySelector<HTMLElement>(
			'[data-kk-agenda-link-results]',
		);
		if (input) {
			input.value = button.dataset.kkAgendaLinkPick ?? '0';
		}
		if (titleEl) {
			titleEl.textContent = button.dataset.kkAgendaLinkTitle ?? '';
		}
		if (typeEl) {
			typeEl.textContent = button.dataset.kkAgendaLinkType ?? '';
		}
		if (chosen) {
			chosen.hidden = false;
		}
		if (results) {
			results.replaceChildren();
			results.hidden = true;
		}
		if (search) {
			search.value = '';
		}
		scope
			.querySelector<HTMLButtonElement>('[data-kk-agenda-link-clear]')
			?.focus();
	});

	/* "Remove link": clear the stored id and the chosen row. */
	document.addEventListener('click', (event) => {
		const button = (event.target as HTMLElement).closest(
			'[data-kk-agenda-link-clear]',
		) as HTMLButtonElement | null;
		if (!button) {
			return;
		}
		const scope = scopeFor(button);
		if (!scope) {
			return;
		}
		const input = scope.querySelector<HTMLInputElement>(
			'[data-kk-agenda-link-input]',
		);
		const search = scope.querySelector<HTMLInputElement>(
			'[data-kk-agenda-link-search]',
		);
		const chosen = scope.querySelector<HTMLElement>(
			'[data-kk-agenda-link-chosen]',
		);
		const results = scope.querySelector<HTMLElement>(
			'[data-kk-agenda-link-results]',
		);
		if (input) {
			input.value = '0';
		}
		if (chosen) {
			chosen.hidden = true;
		}
		if (results) {
			results.replaceChildren();
			results.hidden = true;
		}
		if (search) {
			search.value = '';
			search.focus();
		}
	});

	/* Enter picks the first result instead of submitting the form. */
	document.addEventListener('keydown', (event) => {
		if (event.key !== 'Enter') {
			return;
		}
		const input = (event.target as HTMLElement).closest(
			'[data-kk-agenda-link-search]',
		) as HTMLInputElement | null;
		if (!input) {
			return;
		}
		event.preventDefault();
		scopeFor(input)
			?.querySelector<HTMLButtonElement>('[data-kk-agenda-link-pick]')
			?.click();
	});
}

/**
 * Searchable pickers for fixed option lists in widget forms.
 *
 * A `<select data-kk-term-picker>` (rendered by the form with
 * every option in the markup - gold brands, market items, Data
 * Desk brands) becomes a searchable picker: a search box filters
 * the option list, picked terms show as removable chips, and the
 * underlying select stays in sync so the widget form submits the
 * picked term IDs. Taxonomy term fields do not use this picker
 * anymore - they use real Select2 (see select2-terms.ts).
 * A multiple select picks many; a single select picks one (its
 * empty option is the "none" state). The select keeps working
 * without JS (a plain multi-select), so the picker is progressive
 * enhancement, not a requirement.
 *
 * Widget forms are added dynamically (Customizer, Legacy Widget
 * block), so a MutationObserver picks up selects that appear
 * after the first pass.
 */
function initTermPickers(): void {
	/* Same browse cap as the block editor's TermSearchField. */
	const BROWSE_FULL_MAX = 50;
	const BROWSE_LIMIT = 10;

	const initOne = (select: HTMLSelectElement): void => {
		if (select.dataset.kkPickerInit === '1') {
			return;
		}
		select.dataset.kkPickerInit = '1';

		const single = !select.multiple;
		const emptyValue =
			Array.from(select.options).find((option) => option.value === '' || option.value === '0')?.value ?? '';

		const wrapper = document.createElement('div');
		wrapper.className = 'kk-term-picker';
		select.after(wrapper);
		// Hide the native select but keep it in the form so its
		// selected options submit with the widget.
		select.style.display = 'none';

		const chips = document.createElement('div');
		chips.className = 'kk-term-picker-chips';
		const search = document.createElement('input');
		search.type = 'search';
		search.className = 'kk-term-picker-search widefat';
		search.placeholder = 'Search...';
		search.setAttribute('aria-label', 'Search terms');
		const list = document.createElement('div');
		list.className = 'kk-term-picker-list';
		wrapper.append(chips, search, list);

		/* The option list is a dropdown, not a permanently open
		 * list: collapsed until the search is used, so a picker in
		 * a crowded form (the Data Desk top bar) stays compact.
		 * Focus or click on the search opens it; Escape closes it;
		 * a click outside closes it. Focus moving inside the
		 * wrapper (chips, options) keeps it open, so picking with
		 * the mouse or keyboard never collapses the list
		 * mid-pick - a null relatedTarget (e.g. a Safari click)
		 * leaves it alone and the outside-click handler decides. */
		const setOpen = (open: boolean): void => {
			wrapper.classList.toggle('is-open', open);
		};
		search.addEventListener('focus', () => {
			setOpen(true);
		});
		search.addEventListener('click', () => {
			setOpen(true);
		});
		search.addEventListener('keydown', (event) => {
			if (event.key === 'Escape') {
				setOpen(false);
				search.blur();
			}
		});
		wrapper.addEventListener('focusout', (event) => {
			const next = event.relatedTarget as Node | null;
			if (next && !wrapper.contains(next)) {
				setOpen(false);
			}
		});
		document.addEventListener('pointerdown', (event) => {
			if (!wrapper.contains(event.target as Node)) {
				setOpen(false);
			}
		});

		/* Read once, reused for every render. */
		const options = Array.from(select.options)
			.filter((option) => option.value !== '' && option.value !== '0')
			.map((option) => ({
				value: option.value,
				label: option.text,
			}));

		const render = (): void => {
			const query = search.value.trim().toLowerCase();
			const selected = new Set(
				Array.from(select.selectedOptions).map((o) => o.value),
			);
			chips.innerHTML = '';
			for (const option of options) {
				if (!selected.has(option.value)) {
					continue;
				}
				const chip = document.createElement('button');
				chip.type = 'button';
				chip.className = 'kk-term-picker-chip';
				chip.textContent = option.label + ' x';
				chip.addEventListener('click', () => {
					setSelected(option.value, false);
				});
				chips.append(chip);
			}
			const matching = options.filter(
				(option) =>
					!selected.has(option.value) &&
					(query === '' || option.label.toLowerCase().includes(query)),
			);
			const capped = query === '' && options.length >= BROWSE_FULL_MAX;
			const shown = capped ? matching.slice(0, BROWSE_LIMIT) : matching;
			list.innerHTML = '';
			for (const option of shown) {
				const row = document.createElement('button');
				row.type = 'button';
				row.className = 'kk-term-picker-option';
				row.textContent = option.label;
				row.addEventListener('click', () => {
					setSelected(option.value, true);
					search.value = '';
					if (!single) {
						search.focus();
					}
					render();
				});
				list.append(row);
			}
			if (capped && shown.length > 0) {
				const count = document.createElement('p');
				count.className = 'description kk-term-picker-count';
				count.textContent = formatTemplate(
					adminStrings().showingOf,
					shown.length,
					options.length,
				);
				list.append(count);
			}
			if (list.childElementCount === 0) {
				const empty = document.createElement('p');
				empty.className = 'description';
				empty.textContent = query === '' ? 'No terms.' : 'No matching terms.';
				list.append(empty);
			}
		};

		const setSelected = (value: string, next: boolean): void => {
			if (single) {
				select.value = next ? value : emptyValue;
			} else {
				for (const option of Array.from(select.options)) {
					if (option.value === value) {
						option.selected = next;
					}
				}
			}
			/* The choice is made; nothing left to pick. */
			if (single && next) {
				setOpen(false);
			}
			render();
		};

		search.addEventListener('input', render);
		render();
	};

	const scan = (root: ParentNode): void => {
		root
			.querySelectorAll<HTMLSelectElement>('select[data-kk-term-picker]')
			.forEach(initOne);
	};
	scan(document);

	const observer = new MutationObserver((mutations) => {
		for (const mutation of Array.from(mutations)) {
			for (const node of Array.from(mutation.addedNodes)) {
				if (node instanceof HTMLElement) {
					scan(node);
				}
			}
		}
	});
	observer.observe(document.body, { childList: true, subtree: true });
}

/* Real Select2 term pickers for classic widget forms (see
 * select2-terms.ts): the taxonomy term selects (categories,
 * tags, one term) become Select2 with AJAX search. */
function initSelect2TermFields(): void {
	const data = adminData();
	if (!data) {
		return;
	}
	initSelect2TermPickers({ ajaxUrl: data.ajaxUrl, nonce: data.nonce });
}

const ready = (fn: () => unknown): void => {
	if (document.readyState === 'interactive' || document.readyState === 'complete') {
		queueMicrotask(fn);
		return;
	}
	document.addEventListener('DOMContentLoaded', () => fn(), { once: true });
};

ready(initAdmin);

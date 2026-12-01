/**
 * Koperasi Kita - Summary sidebar panel.
 *
 * Puts the per-post Summary (Ringkasan/Opini) in the Post settings
 * sidebar, next to Excerpt, so authors write it where they already
 * look - no popup, no separate meta box below the editor. The value
 * is the kk_summary post meta, saved through the editor's data
 * store (REST); the classic meta box is gone.
 */

interface WpSummary {
	plugins: {
		registerPlugin: (name: string, settings: { render: () => unknown }) => void;
	};
	editPost: {
		PluginDocumentSettingPanel: unknown;
	};
	components: {
		TextareaControl: unknown;
	};
	coreData: {
		useEntityProp: <T>(kind: string, name: string, prop: string) => [T | undefined, (next: T) => void, T | undefined];
	};
	element: {
		createElement: (type: unknown, props: Record<string, unknown> | null, ...children: unknown[]) => unknown;
	};
	i18n: {
		__(text: string, domain?: string): string;
		sprintf(format: string, ...args: Array<string | number>): string;
	};
}

declare const wp: WpSummary | undefined;

declare const kkSummarySidebar: { maxLength?: number | string } | undefined;

const FALLBACK_MAX_LENGTH = 200;

const wpGlobal: WpSummary | null = typeof wp !== 'undefined' ? wp : null;

if (wpGlobal !== null) {
	const wpApi: WpSummary = wpGlobal;

	function SummaryPanel(): unknown {
		// The meta lives under the 'meta' property as one object -
		// 'kk_summary' is a key inside it, not a top-level entity
		// property.
		const [meta, setMeta] = wpApi.coreData.useEntityProp<Record<string, unknown>>('postType', 'post', 'meta');
		const value =
			typeof meta === 'object' && meta !== null && typeof meta.kk_summary === 'string'
				? meta.kk_summary
				: '';
		const onChange = (next: string) => {
			setMeta({ ...(typeof meta === 'object' && meta !== null ? meta : {}), kk_summary: next });
		};
		// wp_localize_script hands values over as strings, so the
		// option arrives as "200", not 200 - coerce it.
		const rawMax = typeof kkSummarySidebar !== 'undefined' ? Number(kkSummarySidebar.maxLength) : NaN;
		const maxLength = Number.isFinite(rawMax) && rawMax > 0 ? Math.floor(rawMax) : FALLBACK_MAX_LENGTH;
		return wpApi.element.createElement(
			wpApi.editPost.PluginDocumentSettingPanel,
			{
				name: 'kk-summary',
				title: wpApi.i18n.__('Author Summary', 'koperasikita'),
				className: 'kk-summary-panel',
			},
			wpApi.element.createElement(wpApi.components.TextareaControl, {
				label: wpApi.i18n.__('Write a summary (optional)', 'koperasikita'),
				value,
				onChange,
				maxLength,
				rows: 3,
				help: wpApi.i18n.__('Overrides the excerpt below the title. If empty, the excerpt is shown when one exists; otherwise nothing is shown.', 'koperasikita'),
			}),
			wpApi.element.createElement(
				'p',
				{ className: 'kk-summary-count', style: { color: '#757575', fontSize: '12px', margin: '4px 0 0' } },
				wpApi.i18n.sprintf(wpApi.i18n.__('%1$d / %2$d characters', 'koperasikita'), value.length, maxLength),
			),
		);
	}

	wpApi.plugins.registerPlugin('kk-summary-sidebar', { render: SummaryPanel });
}

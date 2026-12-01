<?php

declare(strict_types=1);

namespace KoperasiKita\Assets;

use KoperasiKita\Admin\AdminMenu;
use KoperasiKita\Api\Ajax;
use KoperasiKita\Features\Features;
use KoperasiKita\Features\Fonts;
use KoperasiKita\Features\Pwa;
use KoperasiKita\Features\Subscribe;
use KoperasiKita\Features\Summary;
use KoperasiKita\Features\Weather;
use KoperasiKita\Setup\Setup;

final class Enqueue
{
    public static function register(): void
    {
        if (self::isCombinedCss()) {
            self::enqueueCombinedStyles();
        } else {
            self::enqueueSplitStyles();
        }

        Fonts::enqueue();

        $js = ViteLoader::js('src/ts/main.ts');

        if ($js !== '') {
            wp_enqueue_script('kk-main', $js, [], KK_VERSION, true);
        }

        /* Feature styles live in the split/combined chain now (see
         * splitStyleEntries): they are concatenated into the combined
         * file in combined mode and enqueued in order in split mode.
         * Only the scripts still enqueue separately here. */
        if (Features::isEnabled('markets')) {
            $goldJs = ViteLoader::js('src/ts/gold-markets.ts');

            if ($goldJs !== '') {
                wp_enqueue_script('kk-gold-markets', $goldJs, [], KK_VERSION, true);
            }
        }

        if (Features::isEnabled('weather')) {
            $weatherJs = ViteLoader::js('src/ts/weather.ts');

            if ($weatherJs !== '') {
                wp_enqueue_script('kk-weather', $weatherJs, [], KK_VERSION, true);
            }
        }

        if (Features::isEnabled('agenda') && self::needsAgendaAssets()) {
            $agendaJs = ViteLoader::js('src/ts/agenda.ts');

            if ($agendaJs !== '') {
                wp_enqueue_script('kk-agenda', $agendaJs, [], KK_VERSION, true);
            }
        }

        // The text-size control is injected by the `the_content` filter
        // only on singular post/page/agenda views, so its script loads
        // only there - nowhere else on the site.
        if (is_singular(['post', 'page', 'agenda'])) {
            $fontSizeJs = ViteLoader::js('src/ts/article-font-size.ts');

            if ($fontSizeJs !== '') {
                wp_enqueue_script('kk-article-font-size', $fontSizeJs, [], KK_VERSION, true);
            }
        }

        // The pagination loader only runs where an archive loop can
        // render it (archive / blog / search, and the static front
        // page's latest news) and only when the mode is load-more -
        // page numbers and next/prev need no script. is_home() is
        // false on a static front page, so is_front_page() is
        // listed separately: without it the front-page loader
        // renders but its script never loads, and the link just
        // navigates instead of loading more.
        if ('load-more' === \KoperasiKita\Features\Pagination::mode() && (is_archive() || is_home() || is_search() || is_front_page())) {
            $paginationJs = ViteLoader::js('src/ts/pagination.ts');

            if ($paginationJs !== '') {
                wp_enqueue_script('kk-pagination', $paginationJs, [], KK_VERSION, true);
            }
        }

        wp_localize_script('kk-main', 'kkData', [
            'ajaxUrl' => Ajax::endpointUrl(),
            'nonce' => wp_create_nonce('koperasikita_nonce'),
            'isBookmarksEnabled' => Features::isEnabled('bookmarks'),
            'isMarketsEnabled' => Features::isEnabled('markets'),
            'isWeatherEnabled' => Features::isEnabled('weather'),
            'weatherCacheLifetimeMin' => (int) \KK\ThemeMod::get('kk_weather_cache_lifetime', 15),
            'weatherUnit' => (string) \KK\ThemeMod::get('kk_weather_unit', 'celsius'),
            // The default location the top bar and the weather widget
            // start on (Customizer: Default Location). Localised so
            // the frontend default follows the setting instead of a
            // hardcoded city - and so the Customizer preview shows
            // the picked place before it is published.
            'weatherDefaultLocation' => Weather::defaultLocation(),
            // Whether this page is the Customizer preview: the
            // weather module starts from the server default there
            // instead of the visitor's stored location, so the
            // Default Location setting being edited is what the
            // preview shows.
            'isCustomizerPreview' => is_customize_preview(),
            // The front-end weather picker's user-facing strings, keyed
            // by the English source text so weather.ts can show them in
            // the site language instead of hardcoded English.
            'weatherStrings' => [
                'Weather is unavailable right now.' => __('Weather is unavailable right now.', 'koperasikita'),
                'Current location: %s' => __('Current location: %s', 'koperasikita'),
                'Location set to %s.' => __('Location set to %s.', 'koperasikita'),
                '%s is already in your quick picks.' => __('%s is already in your quick picks.', 'koperasikita'),
                'Quick picks is full. Remove one first.' => __('Quick picks is full. Remove one first.', 'koperasikita'),
                '%s added to quick picks.' => __('%s added to quick picks.', 'koperasikita'),
                'Remove %s from quick picks' => __('Remove %s from quick picks', 'koperasikita'),
                'Searching...' => __('Searching...', 'koperasikita'),
                'No places found. Try another name.' => __('No places found. Try another name.', 'koperasikita'),
                'Search is unavailable right now. Try coordinates instead.' => __('Search is unavailable right now. Try coordinates instead.', 'koperasikita'),
                'Moved the map to %s. Press "Update" to apply it.' => __('Moved the map to %s. Press "Update" to apply it.', 'koperasikita'),
                'Show map' => __('Show map', 'koperasikita'),
                'Hide map' => __('Hide map', 'koperasikita'),
                'Update' => __('Update', 'koperasikita'),
                'Enter a latitude between -90 and 90 and a longitude between -180 and 180.' => __('Enter a latitude between -90 and 90 and a longitude between -180 and 180.', 'koperasikita'),
                'Geolocation is not supported by this browser. Search for a city or enter coordinates.' => __('Geolocation is not supported by this browser. Search for a city or enter coordinates.', 'koperasikita'),
                'Asking for your location...' => __('Asking for your location...', 'koperasikita'),
                "You're near %s - showing its weather." => __("You're near %s - showing its weather.", 'koperasikita'),
                'Location permission was denied. You can still search for a city or enter coordinates.' => __('Location permission was denied. You can still search for a city or enter coordinates.', 'koperasikita'),
                'Finding your location timed out. Try again, or search for a city.' => __('Finding your location timed out. Try again, or search for a city.', 'koperasikita'),
                'Your location could not be determined. Search for a city or enter coordinates.' => __('Your location could not be determined. Search for a city or enter coordinates.', 'koperasikita'),
                'Location reset to %s.' => __('Location reset to %s.', 'koperasikita'),
                'My location' => __('My location', 'koperasikita'),
                'Custom location' => __('Custom location', 'koperasikita'),
                // The widget detail rows the client renders after a
                // refresh: same source strings as the server-side
                // render in Weather.php, so the labels follow the
                // site language instead of staying English.
                'Feels like' => __('Feels like', 'koperasikita'),
                'High / Low' => __('High / Low', 'koperasikita'),
                'Humidity' => __('Humidity', 'koperasikita'),
                'Wind' => __('Wind', 'koperasikita'),
            ],
            'isPwaEnabled' => Features::isEnabled('pwa'),
            'pwaPromptDelayMs' => Pwa::promptDelayMs(),
            'themeUrl' => KK_URI,
        ]);

        self::addModuleScriptFilter();

        Fonts::outputFontVariables();
    }

    /**
     * Registers the script-tag filter that loads every Vite JS entry as an
     * ES module, at most once per request. The Customizer preview fires
     * both wp_enqueue_scripts and customize_preview_init, so register()
     * and registerCustomizerPreview() both call this.
     *
     * Two reasons, both fatal when an entry loads as a plain <script>:
     * (1) Vite's default 'es' output splits any module shared by two
     * entries (src/ts/api.ts is imported by weather, admin and
     * customizer-preview) into a separate chunk, and the entries then
     * start with a top-level `import` - a SyntaxError as a plain
     * <script>. (2) Even entries without imports leak their top-level
     * names into the one shared global scope, and Vite's minifier
     * reuses single-letter names across bundles: gold-markets'
     * `function I` vs main's `const I` threw "Identifier 'I' has
     * already been declared" and killed main.js - ticker, clock,
     * dark-mode toggle, search overlay, mobile nav, bookmarks, share
     * copy - on every page. Module scope gives each entry its own
     * scope, so no entry can ever collide with another. Never enqueue
     * a JS entry as a classic script (see vite.config.ts).
     */
    private static bool $moduleScriptFilterAdded = false;

    private static function addModuleScriptFilter(): void
    {
        if (self::$moduleScriptFilterAdded) {
            return;
        }

        self::$moduleScriptFilterAdded = true;

        add_filter('script_loader_tag', static function (string $tag, string $handle): string {
            if (in_array($handle, ['kk-main', 'kk-gold-markets', 'kk-weather', 'kk-agenda', 'kk-article-font-size', 'kk-pagination', 'kk-pwa', 'kk-admin', 'kk-customizer-preview', 'kk-customizer-controls', 'kk-widget-blocks', 'kk-editor-summary'], true) && !str_contains($tag, 'type="module"')) {
                // Load these entries as modules. Vite's default 'es'
                // output splits any module shared by two entries
                // (src/ts/api.ts is imported by weather, admin and
                // customizer-preview) into a separate chunk, and the
                // entries then start with a top-level `import` - a
                // SyntaxError as a plain <script>, which killed the
                // whole file: weather.js lost the picker, the top-bar
                // slot and the widget refresh; admin.js lost the Fonts
                // management controls; customizer-preview.js lost every
                // live-preview binding. And even import-free entries
                // collide in the shared global scope (gold-markets'
                // `function I` vs main's `const I` killed main.js on
                // every page). Module scripts are deferred by default,
                // so the DOMContentLoaded boots still run (admin.ts
                // guards on document.readyState, and the preview only
                // binds wp.customize, which its 'customize-preview'
                // dependency loads first).
                return str_replace(' src=', ' type="module" src=', $tag);
            }

            if ($handle !== 'kk-main' || str_contains($tag, ' defer')) {
                return $tag;
            }

            return str_replace(' src=', ' defer src=', $tag);
        }, 10, 2);
    }

    /**
     * The split stylesheets, in the exact order of the sections in the
     * old app.css monolith - the cascade depends on it. The shell
     * (reset, tokens, base, header, cards, footer, overlays, variants,
     * responsive) loads on every page. Home-only and content styles
     * load only where their templates can appear.
     */
    /**
     * Whether the "Serve Combined CSS" toggle (Advanced Performance &
     * Cleanup) is on. When it is, the split chain is replaced by one
     * combined stylesheet (handle kk-app).
     */
    public static function isCombinedCss(): bool
    {
        return (bool) \KK\ThemeMod::get('kk_combine_css', true);
    }

    /**
     * Whether the "Use Inline CSS" toggle (Advanced Performance &
     * Cleanup) is on. Only applies when combined CSS is on: the
     * combined stylesheet is printed inside the page instead of
     * loaded as a file.
     */
    public static function isInlineCss(): bool
    {
        return (bool) \KK\ThemeMod::get('kk_inline_css', false);
    }

    /**
     * The split stylesheets in cascade order for the current page,
     * as [handle => entry] pairs. The same list drives both modes:
     * split mode enqueues each file, combined mode concatenates them
     * in this order into one file. The conditionals (front page,
     * content styles) are identical in both modes, so the combined
     * file has exactly the rules the split chain would have served.
     *
     * @return array<string, string>
     */
    private static function splitStyleEntries(): array
    {
        return self::splitStyleEntriesFor(is_front_page(), self::needsContentStyles(), self::needsAgendaAssets());
    }

    /**
     * The split stylesheets for a given page shape. The site-wide
     * toggles (markets, weather, agenda, pwa, MailPoet) are read
     * live; only the page-dependent flags are parameters, so the
     * combined-CSS cleanup can enumerate every stylesheet set the
     * current code can still produce.
     *
     * @return array<string, string>
     */
    private static function splitStyleEntriesFor(bool $front, bool $content, bool $agendaAssets): array
    {
        $entries = [
            'kk-app' => 'src/css/app.css',
            'kk-tokens' => 'src/css/tokens.css',
            'kk-base' => 'src/css/base.css',
            'kk-header' => 'src/css/header.css',
        ];

        if ($front) {
            $entries['kk-home'] = 'src/css/home.css';
        }

        $entries['kk-cards'] = 'src/css/cards.css';

        if ($front) {
            $entries['kk-home-sections'] = 'src/css/home-sections.css';
        }

        if ($content) {
            $entries['kk-content'] = 'src/css/content.css';
            $entries['kk-widgets'] = 'src/css/widgets.css';
        }

        $entries['kk-footer'] = 'src/css/footer.css';
        $entries['kk-overlays'] = 'src/css/overlays.css';
        $entries['kk-variants'] = 'src/css/variants.css';
        $entries['kk-responsive'] = 'src/css/responsive.css';

        if ($front) {
            $entries['kk-newsletter'] = 'src/css/newsletter.css';
        }

        /* Feature styles, last in the cascade - exactly where they
         * used to load as separate files depending on kk-app (combined
         * mode) or kk-responsive (split mode). They are part of the
         * combined file too now: "combined" means every stylesheet
         * the page serves, not just the core chain. Each one loads
         * only under the same condition its feature used before. */
        if (Features::isEnabled('markets')) {
            $entries['kk-gold-markets'] = 'src/css/gold-markets.css';
        }

        if (Features::isEnabled('weather')) {
            $entries['kk-weather'] = 'src/css/weather.css';
        }

        if (Features::isEnabled('agenda') && $agendaAssets) {
            $entries['kk-agenda'] = 'src/css/agenda.css';
        }

        if (Features::isEnabled('pwa')) {
            $entries['kk-pwa'] = 'src/css/pwa.css';
        }

        if (Subscribe::mailPoetActive()) {
            $entries['kk-mailpoet'] = 'src/css/mailpoet.css';
        }

        return $entries;
    }

    /**
     * Build (once per theme build) and enqueue the single combined
     * stylesheet: every split file for this page, concatenated in
     * cascade order, cached under uploads/koperasikita/ with a hash
     * of the source files' paths + mtimes + theme version, so a new
     * build automatically produces a new file. The handle is kk-app,
     * so the Customizer palette/font inline styles (attached to
     * kk-app) print right after the combined file, exactly where
     * they belong - no moveAppInlineStyles needed in combined mode.
     * With inline CSS on, kk-app carries the combined CSS as an
     * inline style instead (no <link>), and the palette/font styles
     * still follow it in the same style tag. Returns false (and the
     * caller falls back to split mode) when the file cannot be
     * built.
     */
    private static function enqueueCombinedStyles(): void
    {
        if (self::isInlineCss()) {
            $combined = self::combinedCssContent();

            if ($combined === '') {
                self::enqueueSplitStyles();

                return;
            }

            wp_register_style('kk-app', false, [], KK_VERSION);
            wp_enqueue_style('kk-app');
            wp_add_inline_style('kk-app', $combined);

            return;
        }

        $url = self::combinedCssUrl();

        if ($url === '') {
            self::enqueueSplitStyles();

            return;
        }

        wp_enqueue_style('kk-app', $url, [], KK_VERSION);
    }

    /**
     * The built CSS files for this page, in cascade order, as
     * absolute filesystem paths. Empty when any source file is
     * missing (dist not built or entry removed) - the caller falls
     * back to split mode.
     *
     * @return list<string>
     */
    private static function combinedCssPaths(): array
    {
        $paths = [];

        foreach (self::splitStyleEntries() as $entry) {
            $path = ViteLoader::cssPath($entry);

            if ($path === '') {
                return [];
            }

            $paths[] = $path;
        }

        return $paths;
    }

    /**
     * The concatenated combined CSS for this page (same cascade
     * order and file markers as the cached combined file). It
     * starts with @charset so the browser reads the file as
     * UTF-8: the minifier leaves literal non-ASCII characters in
     * the built files (the curly quote in the quote widget), and
     * without a charset the browser falls back to Windows-1252.
     * Empty when a source file is missing - the caller falls back
     * to split mode.
     */
    private static function combinedCssContent(): string
    {
        $paths = self::combinedCssPaths();

        if ($paths === []) {
            return '';
        }

        $combined = "@charset \"UTF-8\";\n";

        foreach ($paths as $path) {
            $combined .= '/* ' . basename($path) . " */\n" . (string) file_get_contents($path) . "\n";
        }

        return $combined;
    }

    /**
     * Directory holding the cached combined stylesheets, or an
     * empty string when the uploads directory is not usable.
     */
    public static function combinedCssDir(): string
    {
        $upload = wp_get_upload_dir();

        if (!empty($upload['error']) || empty($upload['basedir'])) {
            return '';
        }

        return trailingslashit((string) $upload['basedir']) . 'koperasikita';
    }

    /**
     * URL of the cached combined stylesheet for this page, building
     * it when the sources changed. Empty string when it cannot be
     * built (missing dist files or an unwritable uploads dir).
     */
    public static function combinedCssUrl(): string
    {
        $paths = self::combinedCssPaths();

        if ($paths === []) {
            return '';
        }

        $hash = self::combinedCssHash($paths);
        $dir = self::combinedCssDir();

        if ($dir === '') {
            return '';
        }

        $upload = wp_get_upload_dir();
        $filename = 'combined-' . $hash . '.css';
        $file = $dir . '/' . $filename;

        if (!is_readable($file)) {
            if (!wp_mkdir_p($dir)) {
                return '';
            }

            if (file_put_contents($file, self::combinedCssContent()) === false) {
                return '';
            }
        }

        return trailingslashit((string) $upload['baseurl']) . 'koperasikita/' . $filename;
    }

    /**
     * The hash combinedCssUrl() names a combined file with, for a
     * given list of built CSS paths in cascade order.
     *
     * @param list<string> $paths
     */
    private static function combinedCssHash(array $paths): string
    {
        return md5(implode('|', $paths) . '|' . implode('|', array_map('filemtime', $paths)) . '|' . KK_VERSION);
    }

    /**
     * Hashes of the combined stylesheets the current code can still
     * produce. The hash depends on the page shape (front page adds
     * home.css, content pages add content.css, agenda pages add
     * agenda.css), so "current" is a set, not one file. A front
     * page is always a content page, so only six of the eight
     * combinations are reachable.
     *
     * @return list<string>
     */
    private static function validCombinedCssHashes(): array
    {
        $hashes = [];

        foreach ([[false, false, false], [false, false, true], [false, true, false], [false, true, true], [true, true, false], [true, true, true]] as [$front, $content, $agendaAssets]) {
            $paths = [];

            foreach (self::splitStyleEntriesFor($front, $content, $agendaAssets) as $entry) {
                $path = ViteLoader::cssPath($entry);

                if ($path === '') {
                    $paths = [];
                    break;
                }

                $paths[] = $path;
            }

            if ($paths === []) {
                continue;
            }

            $hashes[] = self::combinedCssHash($paths);
        }

        return array_values(array_unique($hashes));
    }

    /**
     * The cached combined stylesheets on disk, strictly files named
     * combined-{32 lowercase hex}.css in the combined CSS directory.
     * Anything else in that directory is left alone.
     *
     * @return list<array{file: string, name: string, size: int}>
     */
    public static function combinedCssFiles(): array
    {
        $dir = self::combinedCssDir();

        if ($dir === '' || !is_dir($dir)) {
            return [];
        }

        $found = glob($dir . '/combined-*.css');

        if (!is_array($found)) {
            return [];
        }

        $files = [];

        foreach ($found as $file) {
            $name = basename((string) $file);

            if (!preg_match('/^combined-[0-9a-f]{32}\.css$/', $name)) {
                continue;
            }

            $size = filesize((string) $file);

            if ($size === false) {
                continue;
            }

            $files[] = ['file' => (string) $file, 'name' => $name, 'size' => $size];
        }

        usort($files, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $files;
    }

    /**
     * Cached combined stylesheets no current page shape can still
     * produce: every rebuild leaves the previous files behind, and
     * nothing ever deleted them. A missing file is rebuilt on demand
     * by combinedCssUrl(), so deleting a stale one is safe.
     *
     * @return list<array{file: string, name: string, size: int}>
     */
    public static function orphanedCombinedCssFiles(): array
    {
        $valid = self::validCombinedCssHashes();

        return array_values(array_filter(
            self::combinedCssFiles(),
            static fn (array $file): bool => !in_array(substr($file['name'], 9, 32), $valid, true)
        ));
    }

    /**
     * Delete the orphaned combined stylesheets. Only files listed by
     * orphanedCombinedCssFiles() are touched, and each one is
     * re-checked before unlinking: its real path must still sit
     * inside the combined CSS directory. Returns how many files were
     * actually deleted.
     */
    public static function deleteOrphanedCombinedCssFiles(): int
    {
        $dir = self::combinedCssDir();

        if ($dir === '' || !is_dir($dir)) {
            return 0;
        }

        $realDir = realpath($dir);

        if ($realDir === false) {
            return 0;
        }

        $deleted = 0;

        foreach (self::orphanedCombinedCssFiles() as $orphan) {
            $real = realpath($orphan['file']);

            if ($real === false || !str_starts_with($real, $realDir . DIRECTORY_SEPARATOR)) {
                continue;
            }

            if (!preg_match('/^combined-[0-9a-f]{32}\.css$/', basename($real))) {
                continue;
            }

            // A concurrent request may have rebuilt or removed the
            // file already; a warning here would break the redirect,
            // so the failure is reported by the return count instead.
            if (@unlink($real)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    private static function enqueueSplitStyles(): void
    {
        $deps = [];
        foreach (self::splitStyleEntries() as $handle => $entry) {
            self::enqueueStyle($handle, $entry, $deps);
            $deps = [$handle];
        }

        // Inline styles attached to kk-app (Customizer palette overrides,
        // font variables) must print after the split files, as they did
        // when app.css was one file - otherwise the :root defaults in
        // tokens.css would win over the user's font choice. The palette
        // overrides are added at priority 20, so move them late.
        add_action('wp_enqueue_scripts', [self::class, 'moveAppInlineStyles'], 30);
    }

    private static function enqueueStyle(string $handle, string $entry, array $deps): void
    {
        $css = ViteLoader::css($entry);

        if ($css !== '') {
            wp_enqueue_style($handle, $css, $deps, KK_VERSION);
        }
    }

    /**
     * Content styles cover archive / search / page layouts, the sidebar
     * and widget shells, single articles, breadcrumbs, comments,
     * pagination, the search form, 404 and bookmarks. Every frontend
     * template uses at least one of those - the front page renders the
     * news sidebar, index/archive/search/single render cards plus the
     * sidebar, pages render breadcrumbs, and the bookmarks/404 pages
     * are singular templates - so this is every frontend render.
     */
    private static function needsContentStyles(): bool
    {
        return is_front_page() || is_home() || is_archive() || is_search() || is_singular() || is_404();
    }

    /**
     * Re-attach any inline styles added to kk-app to the last split
     * stylesheet, so they keep winning over the :root defaults in
     * tokens.css exactly as they did when app.css was a single file.
     */
    public static function moveAppInlineStyles(): void
    {
        global $wp_styles;

        if (! isset($wp_styles->registered['kk-app'], $wp_styles->registered['kk-responsive'])) {
            return;
        }

        $app = $wp_styles->registered['kk-app'];
        $last = $wp_styles->registered['kk-responsive'];

        $after = $app->extra['after'] ?? [];

        if ($after === []) {
            return;
        }

        $app->extra['after'] = [];
        $last->extra['after'] = array_merge($last->extra['after'] ?? [], (array) $after);
    }

    /**
     * Agenda assets are only needed on the agenda archive, on a single
     * agenda item, or on a page that embeds the [kk_agenda_submit]
     * shortcode. Everywhere else the feature loads nothing, even when
     * it is enabled.
     */
    private static function needsAgendaAssets(): bool
    {
        if (is_post_type_archive(\KoperasiKita\Features\Agenda::POST_TYPE)) {
            return true;
        }

        if (is_singular(\KoperasiKita\Features\Agenda::POST_TYPE)) {
            return true;
        }

        if (is_singular()) {
            $post = get_queried_object();

            if ($post instanceof \WP_Post && has_shortcode($post->post_content, \KoperasiKita\Features\Agenda::SHORTCODE)) {
                return true;
            }
        }

        return false;
    }

    public static function registerAdmin(string $hookSuffix): void
    {
        // The admin entry starts with a top-level `import` (see
        // addModuleScriptFilter): without this the kk-admin tag is a
        // classic script and admin.js never runs. The frontend
        // register() never fires on admin pages, so the filter has to
        // be registered here too.
        self::addModuleScriptFilter();

        /* The Koperasi Kita menu icon (KK K mark, src/css/admin-menu.css)
         * shows on EVERY admin page, so its stylesheet loads
         * unconditionally here, ahead of the per-page branches below
         * (which return early for most screens). */
        $menuCss = ViteLoader::css('src/css/admin-menu.css');

        if ($menuCss !== '') {
            wp_enqueue_style('kk-admin-menu', $menuCss, [], KK_VERSION);
        }

        $isWidgets = str_contains($hookSuffix, 'widgets');
        $isCustomizer = str_contains($hookSuffix, 'customize');
        $isSetup = $hookSuffix === 'toplevel_page_' . Setup::PAGE_SLUG;

        if ($isSetup) {
            $setupCss = ViteLoader::css('src/css/setup.css');

            if ($setupCss !== '') {
                wp_enqueue_style('kk-setup', $setupCss, [], KK_VERSION);
            }

            /* The Sidebar Settings popup on this page (admin.ts
             * initSidebarSettingsPopup) needs the admin script +
             * stylesheet (popup + toast) and the shared nonce. */
            $adminCss = ViteLoader::css('src/ts/admin.ts');

            if ($adminCss !== '') {
                wp_enqueue_style('kk-admin', $adminCss, [], KK_VERSION);
            }

            $adminJs = ViteLoader::js('src/ts/admin.ts');

            if ($adminJs !== '') {
                wp_enqueue_script('kk-admin', $adminJs, [], KK_VERSION, true);

                wp_localize_script('kk-admin', 'kkAdminData', [
                    'ajaxUrl' => Ajax::endpointUrl(),
                    'nonce' => wp_create_nonce('koperasikita_nonce'),
                    'strings' => [
                        'saving' => __('Saving…', 'koperasikita'),
                        'close' => __('Close', 'koperasikita'),
                        'showingOf' => __('Showing %s of %s — type to search.', 'koperasikita'),
                        'fastSearchStarting' => __('Starting index build...', 'koperasikita'),
                        'fastSearchBuilding' => __('Building search indexes...', 'koperasikita'),
                        'fastSearchProgress' => __('Building search indexes... %s of %s done.', 'koperasikita'),
                        'fastSearchDone' => __('All search indexes are installed.', 'koperasikita'),
                        'fastSearchDoneErrors' => __('Index build finished with errors. See the index status below.', 'koperasikita'),
                        'fastSearchRunning' => __('An index build is already running.', 'koperasikita'),
                        'fastSearchError' => __('The index build could not run. Please try again.', 'koperasikita'),
                        'fastSearchInstalled' => __('Installed', 'koperasikita'),
                        'fastSearchFailed' => __('Failed', 'koperasikita'),
                        'avatarUploading' => __('Uploading...', 'koperasikita'),
                        'avatarSaved' => __('Avatar saved.', 'koperasikita'),
                        'avatarRemoved' => __('Avatar removed.', 'koperasikita'),
                        'avatarUploadFailed' => __('The avatar could not be uploaded. Please try again.', 'koperasikita'),
                        'avatarCropFailed' => __('The image could not be processed. Please try another image.', 'koperasikita'),
                        'avatarNoFile' => __('Choose an image first.', 'koperasikita'),
                        'avatarNoUser' => __('Choose a user first.', 'koperasikita'),
                    ],
                ]);
            }
        }

        /* The user's own profile page: the avatar manager there
         * (CustomAvatar::renderProfileAvatar) needs the admin
         * script and the shared nonce. */
        if ($hookSuffix === 'profile.php') {
            $adminCss = ViteLoader::css('src/ts/admin.ts');

            if ($adminCss !== '') {
                wp_enqueue_style('kk-admin', $adminCss, [], KK_VERSION);
            }

            $adminJs = ViteLoader::js('src/ts/admin.ts');

            if ($adminJs !== '') {
                wp_enqueue_script('kk-admin', $adminJs, [], KK_VERSION, true);

                wp_localize_script('kk-admin', 'kkAdminData', [
                    'ajaxUrl' => Ajax::endpointUrl(),
                    'nonce' => wp_create_nonce('koperasikita_nonce'),
                    'strings' => [
                        'avatarUploading' => __('Uploading...', 'koperasikita'),
                        'avatarSaved' => __('Avatar saved.', 'koperasikita'),
                        'avatarRemoved' => __('Avatar removed.', 'koperasikita'),
                        'avatarUploadFailed' => __('The avatar could not be uploaded. Please try again.', 'koperasikita'),
                        'avatarCropFailed' => __('The image could not be processed. Please try another image.', 'koperasikita'),
                        'avatarNoFile' => __('Choose an image first.', 'koperasikita'),
                        'avatarNoUser' => __('Choose a user first.', 'koperasikita'),
                    ],
                ]);
            }
        }

        /* Recommended Plugins page: same card chrome as Setup, so it
         * needs setup.css, plus the admin script: the install form
         * posts through AJAX (admin.ts initRecommendedPlugins) and
         * updates the row in place, while the form itself stays as
         * the no-JS fallback. */
        if ($hookSuffix === AdminMenu::submenuHookSuffix(\KoperasiKita\Admin\RecommendedPlugins::PAGE_SLUG)) {
            $setupCss = ViteLoader::css('src/css/setup.css');

            if ($setupCss !== '') {
                wp_enqueue_style('kk-setup', $setupCss, [], KK_VERSION);
            }

            $adminCss = ViteLoader::css('src/ts/admin.ts');

            if ($adminCss !== '') {
                wp_enqueue_style('kk-admin', $adminCss, [], KK_VERSION);
            }

            $adminJs = ViteLoader::js('src/ts/admin.ts');

            if ($adminJs !== '') {
                wp_enqueue_script('kk-admin', $adminJs, [], KK_VERSION, true);

                wp_localize_script('kk-admin', 'kkAdminData', [
                    'ajaxUrl' => Ajax::endpointUrl(),
                    'nonce' => wp_create_nonce('koperasikita_nonce'),
                    'strings' => [
                        'installing' => __('Installing…', 'koperasikita'),
                        'install' => __('Install', 'koperasikita'),
                        'installFailed' => __('Installation failed. Please try again.', 'koperasikita'),
                        'seoSatisfied' => __('An SEO plugin is already active, so installing another one is not needed.', 'koperasikita'),
                    ],
                ]);
            }
        }

        /* Menus page: the menu item icon picker (MenuIcons) needs both
         * the admin stylesheet (field + popup) and the admin script
         * (popup, search, grid), plus the icon lists for the grid. */
        if ($hookSuffix === 'nav-menus.php') {
            $css = ViteLoader::css('src/ts/admin.ts');

            if ($css !== '') {
                wp_enqueue_style('kk-admin', $css, [], KK_VERSION);
            }

            $js = ViteLoader::js('src/ts/admin.ts');

            if ($js !== '') {
                wp_enqueue_script('kk-admin', $js, [], KK_VERSION, true);

                wp_localize_script('kk-admin', 'kkAdminData', [
                    'ajaxUrl' => Ajax::endpointUrl(),
                    'nonce' => wp_create_nonce('koperasikita_nonce'),
                    'menuIcons' => [
                        'builtIn' => \KoperasiKita\Icons\Icon::builtInSvgs(20),
                        'noIcon' => __('No icon', 'koperasikita'),
                        'defaultColor' => \KoperasiKita\Setup\MenuIcons::DEFAULT_COLOR,
                    ],
                ]);
            }

            return;
        }

        /* Gold Prices page (Settings -> Gold Prices) and Data Desk
         * Templates page: the manual sync button (admin.ts
         * initGoldSync) and the brands multi-select picker
         * (initTermPickers) need the admin script + ajaxUrl/nonce.
         * Runs before the widgets/customizer early return below,
         * which would drop it. */
        $isGoldPrices = $hookSuffix === AdminMenu::submenuHookSuffix(\KoperasiKita\Admin\GoldPricesPage::PAGE_SLUG);
        $isDataDeskTemplates = $hookSuffix === AdminMenu::submenuHookSuffix(\KoperasiKita\Admin\DataDeskTemplatesPage::PAGE_SLUG);

        if ($isGoldPrices || $isDataDeskTemplates) {
            $css = ViteLoader::css('src/ts/admin.ts');

            if ($css !== '') {
                wp_enqueue_style('kk-admin', $css, [], KK_VERSION);
            }

            // The Data Desk Templates page renders live template
            // previews (the real panel / table markup), so it needs
            // the outer preview bundle - the same widget styles the
            // editor canvas uses, with the base rules scoped to the
            // preview containers instead of bare on the page. The
            // Gold Prices page has no preview markup, and the bundle
            // imports gold-markets.css whose .kk-gold-card flex rule
            // collides with this page's admin card of the same name,
            // squeezing the History tab into narrow columns - so it
            // loads on the Templates page only, never on Gold.
            if ($isDataDeskTemplates) {
                self::enqueueEditorStyles();
            }

            $js = ViteLoader::js('src/ts/admin.ts');

            if ($js !== '') {
                wp_enqueue_script('kk-admin', $js, [], KK_VERSION, true);

                // The manual gold sync progress strings (admin.ts
                // initGoldSync) and the shared admin strings, so the
                // progress lines are translated in the admin language.
                wp_localize_script('kk-admin', 'kkAdminData', [
                    'ajaxUrl' => Ajax::endpointUrl(),
                    'nonce' => wp_create_nonce('koperasikita_nonce'),
                    'strings' => [
                        'ready' => __('Ready', 'koperasikita'),
                        'failed' => __('Failed: %s', 'koperasikita'),
                        'notDownloaded' => __('Not downloaded yet', 'koperasikita'),
                        'downloadFailed' => __('Download failed.', 'koperasikita'),
                        'adminDataMissing' => __('Admin data is not available.', 'koperasikita'),
                        'syncingSource' => __('Scraping %s...', 'koperasikita'),
                        'syncStepDone' => __('%s: inserted %s, updated %s, skipped %s', 'koperasikita'),
                        'syncStepLatest' => __(' (latest %s)', 'koperasikita'),
                        'syncDone' => __('Done - inserted %s, updated %s, skipped %s (already in database).', 'koperasikita'),
                        'loadingPreview' => __('Loading preview…', 'koperasikita'),
                        'loadingChart' => __('Loading chart…', 'koperasikita'),
                        'editKickerHint' => __('Click to edit the kicker.', 'koperasikita'),
                        'editTitleHint' => __('Click to edit the title.', 'koperasikita'),
                        'previewFailed' => __('Could not load the preview.', 'koperasikita'),
                        'savingTemplate' => __('Saving…', 'koperasikita'),
                        'editDateLineHint' => __('Click to edit the date line in a popup.', 'koperasikita'),
                        'editStatHint' => __('Click to edit this stat in a popup.', 'koperasikita'),
                        'editHeaderHint' => __('Click to edit this header.', 'koperasikita'),
                        'insertResolvesTo' => __('Resolves to', 'koperasikita'),
                        'insertInto' => __('Insert into', 'koperasikita'),
                        'insertTargetDateLine' => __('Date line', 'koperasikita'),
                        'insertTargetTitle' => __('Title', 'koperasikita'),
                        'insertTargetSellNote' => __('Sell note', 'koperasikita'),
                        'insertTargetBuybackNote' => __('Buyback note', 'koperasikita'),
                        'insertTargetPerformanceNote' => __('Performance note', 'koperasikita'),
                        'insertNoTableTarget' => __('This placeholder does not resolve in a table template.', 'koperasikita'),
                        'insertConfirm' => __('Insert', 'koperasikita'),
                        'menuCut' => __('Cut', 'koperasikita'),
                        'menuCopy' => __('Copy', 'koperasikita'),
                        'menuSelectAll' => __('Select all', 'koperasikita'),
                        'close' => __('Close', 'koperasikita'),
                        'showingOf' => __('Showing %s of %s — type to search.', 'koperasikita'),
                    ],
                ]);
            }

            return;
        }

        /* Agenda editor: the Pick Location popup (agenda.ts +
         * agenda.css). The Locations page loads the same bundle for
         * its inline map picker and location search, not the popup.
         * The branch runs before the widgets/customizer early return
         * below, which would drop it. */
        if (Features::isEnabled('agenda')) {
            $screen = function_exists('get_current_screen') ? get_current_screen() : null;
            $isAgendaEditor = $screen instanceof \WP_Screen
                && $screen->post_type === \KoperasiKita\Features\Agenda::POST_TYPE
                && in_array($screen->base, ['post', 'post-new'], true);
            $isAgendaLocations = $hookSuffix === AdminMenu::submenuHookSuffix(\KoperasiKita\Features\Agenda::LOCATIONS_PAGE_SLUG);

            if ($isAgendaEditor || $isAgendaLocations) {
                $agendaCss = ViteLoader::css('src/css/agenda.css');

                if ($agendaCss !== '') {
                    wp_enqueue_style('kk-agenda', $agendaCss, [], KK_VERSION);
                }

                /* The Locations page chrome (card, title, buttons,
                 * table) lives in admin.css; the agenda bundle only
                 * carries the map and picker styles. */
                $adminCss = ViteLoader::css('src/ts/admin.ts');

                if ($adminCss !== '') {
                    wp_enqueue_style('kk-admin', $adminCss, [], KK_VERSION);
                }

                $agendaJs = ViteLoader::js('src/ts/agenda.ts');

                if ($agendaJs !== '') {
                    /* The Event Details date pickers are WordPress
                     * core's jQuery UI Datepicker: core localises it
                     * (Indonesian month/day names, the site's date
                     * format, first day of week) through
                     * wp_localize_jquery_ui_datepicker, so the
                     * calendar needs no locale data of its own. Its
                     * theme CSS is not in core - the agenda bundle
                     * carries the WP-admin-styled calendar rules. */
                    wp_enqueue_script('jquery-ui-datepicker');

                    wp_enqueue_script('kk-agenda', $agendaJs, [], KK_VERSION, true);

                    // The inline location search (Event Details box,
                    // Locations form) posts to kk_agenda_place_search
                    // through the shared AJAX envelope, which needs the
                    // shared nonce and the AJAX endpoint URL.
                    wp_localize_script('kk-agenda', 'kkAgendaData', [
                        'ajaxUrl' => Ajax::endpointUrl(),
                        'nonce' => \KoperasiKita\Api\Ajax::nonce(),
                    ]);
                }

                return;
            }
        }

        /* Subscribers + Market Index pages: server-rendered, and
         * their card, title, button and table chrome lives in
         * admin.css. Both pages also need the admin script: the
         * Market Index Sync now button syncs one market per AJAX
         * call, with a progress popup (admin.ts initMarketSync),
         * and the Subscribers Sync With MailPoet button runs the
         * two-way sync in a popup the same way (admin.ts
         * initMailPoetSync). */
        $isSubscribers = $hookSuffix === AdminMenu::submenuHookSuffix(\KoperasiKita\Admin\SubscribersPage::PAGE_SLUG);
        $isMarketHeader = $hookSuffix === AdminMenu::submenuHookSuffix(\KoperasiKita\Admin\MarketHeaderPage::PAGE_SLUG);

        if ($isSubscribers || $isMarketHeader) {
            $css = ViteLoader::css('src/ts/admin.ts');

            if ($css !== '') {
                wp_enqueue_style('kk-admin', $css, [], KK_VERSION);
            }

            $adminJs = ViteLoader::js('src/ts/admin.ts');

            if ($adminJs !== '') {
                wp_enqueue_script('kk-admin', $adminJs, [], KK_VERSION, true);

                // The shared admin strings, plus the progress
                // strings of whichever sync popup this page has,
                // so the progress lines are translated in the
                // admin language.
                $strings = [
                    'adminDataMissing' => __('Admin data is not available.', 'koperasikita'),
                    'failed' => __('Failed: %s', 'koperasikita'),
                ];

                if ($isMarketHeader) {
                    $strings['syncingMarket'] = __('Syncing %s…', 'koperasikita');
                    $strings['syncMarketDone'] = __('Synced %s (%s symbols)', 'koperasikita');
                    $strings['syncMarketSkipped'] = __('Skipped %s — manual snapshots are not synced.', 'koperasikita');
                    $strings['marketSyncDone'] = __('Sync complete.', 'koperasikita');
                }

                if ($isSubscribers) {
                    $strings['syncingMailPoet'] = __('Syncing with MailPoet…', 'koperasikita');
                    $strings['importingMailPoet'] = __('Importing from MailPoet…', 'koperasikita');
                }

                wp_localize_script('kk-admin', 'kkAdminData', [
                    'ajaxUrl' => Ajax::endpointUrl(),
                    'nonce' => wp_create_nonce('koperasikita_nonce'),
                    'strings' => $strings,
                ]);
            }

            return;
        }

        if (!$isWidgets && !$isCustomizer) {
            return;
        }

        $css = ViteLoader::css('src/ts/admin.ts');

        if ($css !== '') {
            wp_enqueue_style('kk-admin', $css, [], KK_VERSION);
        }

        // Classic widget forms on widgets.php / the Customizer show
        // a live Data Desk preview under the template select; the
        // preview markup needs the outer preview bundle's styles
        // here too (the form itself lives in the outer page, not
        // the canvas).
        self::enqueueEditorStyles();

        $js = ViteLoader::js('src/ts/admin.ts');

        if ($js !== '') {
            wp_enqueue_script('kk-admin', $js, [], KK_VERSION, true);

            wp_localize_script('kk-admin', 'kkAdminData', [
                'ajaxUrl' => Ajax::endpointUrl(),
                'nonce' => wp_create_nonce('koperasikita_nonce'),
                // The menu icon picker data: the Agenda widget's header
                // icon reuses the same popup, so widgets.php and the
                // Customizer need the icon list too (not just nav-menus).
                'menuIcons' => [
                    'builtIn' => \KoperasiKita\Icons\Icon::builtInSvgs(20),
                    'noIcon' => __('No icon', 'koperasikita'),
                    'defaultColor' => \KoperasiKita\Setup\MenuIcons::DEFAULT_COLOR,
                ],
                'strings' => [
                    'ready' => __('Ready', 'koperasikita'),
                    'failed' => __('Failed: %s', 'koperasikita'),
                    'notDownloaded' => __('Not downloaded yet', 'koperasikita'),
                    'downloadFailed' => __('Download failed.', 'koperasikita'),
                    'adminDataMissing' => __('Admin data is not available.', 'koperasikita'),
                    'loadingPreview' => __('Loading preview…', 'koperasikita'),
                    'searching' => __('Searching…', 'koperasikita'),
                    'noResults' => __('No results.', 'koperasikita'),
                    'showingOf' => __('Showing %s of %s — type to search.', 'koperasikita'),
                ],
            ]);
        }
    }

    public static function registerCustomizerPreview(): void
    {
        // Same module trap as the admin entry: the preview entry
        // starts with a top-level `import`, and the frontend filter
        // is not registered in the preview frame on its own.
        self::addModuleScriptFilter();

        $js = ViteLoader::js('src/ts/customizer-preview.ts');

        if ($js !== '') {
            wp_enqueue_script('kk-customizer-preview', $js, ['customize-preview'], KK_VERSION, true);

            wp_localize_script('kk-customizer-preview', 'kkFontsPreview', [
                'ajaxUrl' => Ajax::endpointUrl(),
                'nonce' => wp_create_nonce('koperasikita_nonce'),
                'fonts' => Fonts::previewFonts(),
            ]);
        }
    }

    /**
     * Block editor (widgets.php, Customizer widget panel, post
     * editor): the widget blocks render via ServerSideRender, so
     * the preview HTML is the real frontend markup - but the
     * frontend styles are never loaded in the editor canvas, so
     * the widget title (top border, :after rule) renders plain.
     * Load just the tokens (CSS variables, e.g. --kk-ink) and the
     * widget stylesheet so the preview shows the same title
     * styles as the live site. Scoped selectors
     * (.kk-widget-title--*, .kk-widget) only match the preview
     * markup, not the editor chrome.
     *
     * The canvas is an iframe, and `enqueue_block_editor_assets`
     * never enters it. The canvas gets its styles from the blocks'
     * `editor_style` instead: see Blocks::registerAssets(), which
     * registers the editor bundle (src/css/editor.css - tokens,
     * base, content, widgets, gold-markets, weather, variants,
     * plus the canvas shell/title rules) for every Koperasi Kita
     * block. The outer page gets the outer bundle
     * (src/css/editor-outer.css) instead: the same widget styles,
     * but the base rules scoped to the preview containers. Loading
     * the canvas bundle here would restyle the WordPress frame
     * itself - its bare `body` / `h1-h3` rules are correct inside
     * the iframe document and a leak on the outer page.
     */
    /**
     * Enqueue the outer preview bundle (src/css/editor-outer.css)
     * on an admin screen that renders widget / Data Desk preview
     * markup outside the editor canvas - the Data Desk Templates
     * page and the classic widget forms. The handle is distinct
     * from `kk-editor` on purpose: that handle is registered by
     * Blocks::registerAssets() for the canvas bundle, and
     * re-registering it here would swap the canvas stylesheet too.
     */
    private static function enqueueEditorStyles(): void
    {
        $editor = ViteLoader::css('src/css/editor-outer.css');

        if ($editor !== '') {
            wp_enqueue_style('kk-editor-outer', $editor, [], KK_VERSION);
        }
    }

    public static function registerBlockEditor(): void
    {
        $tokens = ViteLoader::css('src/css/tokens.css');

        if ($tokens !== '') {
            wp_enqueue_style('kk-tokens-editor', $tokens, [], KK_VERSION);
        }

        $widgets = ViteLoader::css('src/css/widgets.css');

        if ($widgets !== '') {
            wp_enqueue_style('kk-widgets-editor', $widgets, ['kk-tokens-editor'], KK_VERSION);
        }

        // Outer page only: the outer preview bundle, never the
        // canvas bundle - see enqueueEditorStyles().
        $editor = ViteLoader::css('src/css/editor-outer.css');

        if ($editor !== '') {
            wp_enqueue_style('kk-editor-outer', $editor, ['kk-widgets-editor'], KK_VERSION);
        }

        // The Summary sidebar panel (editor-summary.ts): the
        // per-post Summary in the Post settings sidebar, next to
        // Excerpt. Post editor only, master toggle on.
        if (Summary::isEnabled()) {
            $screen = function_exists('get_current_screen') ? get_current_screen() : null;
            $isPostEditor = $screen instanceof \WP_Screen
                && $screen->post_type === 'post'
                && in_array($screen->base, ['post', 'post-new'], true);

            if ($isPostEditor) {
                $summaryJs = ViteLoader::js('src/ts/editor-summary.ts');

                if ($summaryJs !== '') {
                    wp_enqueue_script(
                        'kk-editor-summary',
                        $summaryJs,
                        ['wp-plugins', 'wp-edit-post', 'wp-components', 'wp-element', 'wp-core-data', 'wp-i18n'],
                        KK_VERSION,
                        true
                    );
                    wp_localize_script('kk-editor-summary', 'kkSummarySidebar', [
                        'maxLength' => Summary::maxLength(),
                    ]);
                    wp_set_script_translations('kk-editor-summary', 'koperasikita', get_template_directory() . '/languages');
                }
            }
        }
    }

    /**
     * Strip the canvas bundle from the OUTER admin document.
     *
     * WordPress core enqueues every block's `editor_style` handles in
     * the outer document too: `wp_enqueue_registered_block_scripts_and_styles`
     * (on `enqueue_block_editor_assets`) calls wp_enqueue_style() on
     * them whenever is_admin() and
     * wp_should_load_block_editor_scripts_and_styles() - and the
     * Customizer fires that hook on every load
     * (WP_Customize_Widgets::enqueue_scripts) with the filter returning
     * true while the widgets block editor is enabled. So the blocks'
     * `kk-editor` handle (src/css/editor.css, which @imports base.css
     * with bare `body` / `h1-h3` rules) lands in the outer document
     * and restyles the WordPress frame itself in the theme's 16px sans
     * with Georgia headings - the Customizer font leak. That is why
     * the earlier split (outer bundle in registerBlockEditor) did not
     * hold: it only changed what the theme enqueues directly, while
     * the editor_style path bypasses it.
     *
     * Dequeueing here is safe for the canvas: the iframe collects its
     * styles from a fresh WP_Styles instance seeded with the
     * REGISTERED handles (_wp_get_iframed_editor_assets), so removing
     * the handle from the outer queue leaves the iframe copy intact.
     * Never deregister it - that would take the canvas styles with it.
     * The other editor_style handle, `kk-widget-blocks-editor`
     * (widget-blocks.css), stays: it is scoped to .kk-* classes, has
     * no bare rules and no font leak.
     *
     * Priority 20 on the same hook: core's enqueue runs at the
     * default priority 10, so this always runs after it, whatever
     * order the priority-10 callbacks were registered in.
     */
    public static function dequeueCanvasBundleFromOuterPage(): void
    {
        wp_dequeue_style('kk-editor');
    }

    /**
     * Editor canvas: the article body in the canvas reads
     * --article-font-size, but the canvas has no <article> element
     * for the server to set it on (ArticleFontSize sets it on the
     * frontend article from the kk_single_font_size Customizer
     * setting). Without this, a site whose admin picked a different
     * article size would see the editor disagree with the frontend
     * - the CSS fallback is only the 16px default. The block editor
     * loads `styles` from these settings into the iframe, so the
     * live default travels with it.
     *
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function editorCanvasSettings(array $settings): array
    {
        $size = \KoperasiKita\Features\ArticleFontSize::defaultSize();
        $settings['styles'][] = [
            'css' => sprintf('.editor-styles-wrapper{--article-font-size:%dpx}', $size),
        ];

        return $settings;
    }
}

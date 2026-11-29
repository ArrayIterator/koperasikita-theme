<?php

declare(strict_types=1);

namespace KoperasiKita\Admin;

use KoperasiKita\Api\Ajax;
use KoperasiKita\Api\ApiException;
use KoperasiKita\Api\Response;
use KoperasiKita\Setup\SetupUpgraderSkin;

/**
 * Recommended Plugins admin page (Koperasi Kita -> Recommended Plugins).
 *
 * One page per plugin category the site is expected to need: analytics,
 * SEO and caching. Each plugin shows its real state (not installed,
 * installed but inactive, active) and installs or activates in one
 * click from wordpress.org. The cache recommendation follows the
 * server: on LiteSpeed (or OpenLiteSpeed) LiteSpeed Cache is the
 * first choice; anywhere else the generic cache plugins lead.
 *
 * Installs reuse the Setup page's discipline: nonce, capability
 * checks, a lock transient against double installs. The install
 * form posts through AJAX and updates the row in place; the
 * admin-post handler stays as the no-JS fallback and redirects
 * back with a status plus an error transient on failure.
 * Activation is the plain admin-post form, unchanged.
 */
final class RecommendedPlugins
{
    public const PAGE_SLUG = 'kk-recommended-plugins';

    public const LOCK_TRANSIENT = 'kk_rec_plugins_lock';

    public const ERROR_TRANSIENT = 'kk_rec_plugins_last_error';

    public const LOCK_TTL = 300;

    public const AJAX_INSTALL = 'kk_rec_plugins_install_ajax';

    public static function register(): void
    {
        Ajax::add(self::AJAX_INSTALL, [self::class, 'ajaxInstall'], false, 'install_plugins');
    }

    /** @var array<int, string> */
    private const STATUS_KEYS = [
        'installed',
        'activated',
        'already_active',
        'locked',
        'invalid_slug',
        'no_direct_fs',
        'api_failed',
        'no_download',
        'install_failed',
        'activate_failed',
    ];

    /**
     * @var array<string, array{file: string, name: string, description: string, category: string}>
     */
    private const PLUGINS = [
        'google-site-kit' => [
            'file' => 'google-site-kit/google-site-kit.php',
            'name' => 'Google Site Kit',
            'description' => 'Google Analytics, Search Console, AdSense and PageSpeed data inside the WordPress dashboard.',
            'category' => 'analytics',
        ],
        'seo-by-rank-math' => [
            'file' => 'seo-by-rank-math/rank-math.php',
            'name' => 'Rank Math SEO',
            'description' => 'SEO titles, meta descriptions, sitemaps and schema.',
            'category' => 'seo',
        ],
        'wordpress-seo' => [
            'file' => 'wordpress-seo/wp-seo.php',
            'name' => 'Yoast SEO',
            'description' => 'SEO titles, meta descriptions, sitemaps and readability checks.',
            'category' => 'seo',
        ],
        'all-in-one-seo-pack' => [
            'file' => 'all-in-one-seo-pack/all_in_one_seo_pack.php',
            'name' => 'All in One SEO',
            'description' => 'SEO titles, meta descriptions, sitemaps and social previews.',
            'category' => 'seo',
        ],
        'wp-seopress' => [
            'file' => 'wp-seopress/seopress.php',
            'name' => 'SEOPress',
            'description' => 'SEO titles, meta descriptions, sitemaps and content analysis.',
            'category' => 'seo',
        ],
        'litespeed-cache' => [
            'file' => 'litespeed-cache/litespeed-cache.php',
            'name' => 'LiteSpeed Cache',
            'description' => 'Page cache, object cache and image optimisation for LiteSpeed servers.',
            'category' => 'cache',
        ],
        'w3-total-cache' => [
            'file' => 'w3-total-cache/w3-total-cache.php',
            'name' => 'W3 Total Cache',
            'description' => 'Page cache, minify and CDN integration.',
            'category' => 'cache',
        ],
        'wp-super-cache' => [
            'file' => 'wp-super-cache/wp-cache.php',
            'name' => 'WP Super Cache',
            'description' => 'Static page cache from the WordPress team.',
            'category' => 'cache',
        ],
    ];

    public static function pageUrl(): string
    {
        return admin_url('admin.php?page=' . self::PAGE_SLUG);
    }

    public static function render(): void
    {
        if (!current_user_can('install_plugins')) {
            wp_die(esc_html__('Sorry, you are not allowed to access this page.', 'koperasikita'));
        }

        $status = isset($_GET['kk_rec_status']) ? sanitize_key((string) wp_unslash($_GET['kk_rec_status'])) : '';
        $status = in_array($status, self::STATUS_KEYS, true) ? $status : '';
        $slug = isset($_GET['kk_rec_plugin']) ? sanitize_key((string) wp_unslash($_GET['kk_rec_plugin'])) : '';
        $pluginName = self::pluginBySlug($slug)['name'] ?? '';
        $detail = get_transient(self::ERROR_TRANSIENT);

        if ($detail !== false) {
            delete_transient(self::ERROR_TRANSIENT);
        }

        $isLiteSpeed = self::isLiteSpeedServer();
        $seoSatisfied = self::isCategorySatisfied('seo');

        echo '<div class="wrap kk-setup">';
        echo '<header class="kk-setup-header">';
        echo '<img class="kk-setup-logo" src="' . esc_url(KK_URI . '/assets/img/kk-v1.0.0.svg') . '" alt="' . esc_attr((string) get_bloginfo('name')) . '" width="64" height="64">';
        echo '<div><h1 class="kk-setup-title">' . esc_html__('Recommended Plugins', 'koperasikita') . '</h1>';
        echo '<p class="kk-setup-subtitle">' . esc_html__('Analytics, SEO and caching plugins, installed in one click.', 'koperasikita') . '</p></div>';
        echo '</header>';

        if ($status !== '') {
            [$kind, $message] = self::statusMessage($status, $pluginName);
            echo '<div class="kk-setup-notice kk-setup-notice--' . esc_attr($kind) . '"><p>'
                . esc_html($message)
                . ($detail !== false && $detail !== '' ? ' ' . esc_html((string) $detail) : '')
                . '</p></div>';
        }

        foreach (self::categories() as $category => $meta) {
            echo '<section class="kk-setup-card">';
            echo '<h2 class="kk-setup-card-title">' . esc_html($meta['title']) . '</h2>';
            echo '<div class="kk-setup-card-body">';
            echo '<p class="kk-setup-stack-desc">' . esc_html($meta['description']) . '</p>';

            if ($category === 'seo' && $seoSatisfied) {
                echo '<p class="kk-setup-stack-status kk-rec-seo-note">' . esc_html__(
                    'An SEO plugin is already active, so installing another one is not needed.',
                    'koperasikita'
                ) . '</p>';
            }

            if ($category === 'cache') {
                echo '<p class="kk-setup-stack-status">' . esc_html(
                    $isLiteSpeed
                        ? __('This server runs LiteSpeed, so LiteSpeed Cache is the recommended cache plugin.', 'koperasikita')
                        : __('This server does not run LiteSpeed, so LiteSpeed Cache is listed for completeness but is not the first choice here.', 'koperasikita')
                ) . '</p>';
            }

            echo '<ul class="kk-rec-list">';

            foreach (self::orderedSlugs($category, $isLiteSpeed) as $pluginSlug) {
                $plugin = self::PLUGINS[$pluginSlug];
                $pluginStatus = self::statusFor($plugin['file']);
                $recommended = self::recommendedSlug($category, $isLiteSpeed) === $pluginSlug
                    && !($category === 'seo' && $seoSatisfied);

                echo '<li class="kk-rec-plugin">';
                echo '<div class="kk-rec-plugin-info">';
                echo '<span class="kk-rec-plugin-name">' . esc_html($plugin['name']);

                if ($recommended) {
                    echo '<span class="kk-rec-badge">' . esc_html(
                        $category === 'cache' && $isLiteSpeed
                            ? __('Recommended for this server', 'koperasikita')
                            : __('Recommended', 'koperasikita')
                    ) . '</span>';
                }

                echo '</span>';
                echo '<span class="kk-rec-plugin-desc">' . esc_html__($plugin['description'], 'koperasikita') . '</span>';
                echo '</div>';

                echo '<span class="kk-setup-pill kk-setup-pill--' . esc_attr(
                    $pluginStatus === 'active' ? 'pass' : ($pluginStatus === 'installed' ? 'warn' : 'fail')
                ) . '">' . esc_html(
                    $pluginStatus === 'active'
                        ? __('Active', 'koperasikita')
                        : ($pluginStatus === 'installed' ? __('Installed', 'koperasikita') : __('Not installed', 'koperasikita'))
                ) . '</span>';

                if ($pluginStatus === 'missing') {
                    echo self::actionForm($pluginSlug, 'install', $recommended);
                } elseif ($pluginStatus === 'installed') {
                    echo self::actionForm($pluginSlug, 'activate', $recommended);
                }

                echo '</li>';
            }

            echo '</ul></div></section>';
        }

        echo '<p class="kk-setup-footnote">' . esc_html__('Koperasi Kita theme', 'koperasikita')
            . ' ' . esc_html(KK_VERSION) . '</p>';

        echo '</div>';
    }

    public static function handleInstall(): void
    {
        check_admin_referer('kk_rec_plugins_install');

        if (!current_user_can('install_plugins')) {
            wp_die(esc_html__('Sorry, you are not allowed to install plugins.', 'koperasikita'));
        }

        $slug = isset($_POST['slug']) ? sanitize_key((string) wp_unslash($_POST['slug'])) : '';
        $plugin = self::pluginBySlug($slug);

        if ($plugin === null) {
            self::redirectWithStatus('invalid_slug');
        }

        if (self::statusFor($plugin['file']) === 'active') {
            self::redirectWithStatus('already_active', $slug);
        }

        if (get_transient(self::LOCK_TRANSIENT) !== false) {
            self::redirectWithStatus('locked', $slug);
        }

        set_transient(self::LOCK_TRANSIENT, 1, self::LOCK_TTL);

        try {
            $result = self::installPlugin($slug, $plugin);
        } finally {
            delete_transient(self::LOCK_TRANSIENT);
        }

        if ($result['detail'] !== '') {
            self::rememberError($result['detail']);
        }

        self::redirectWithStatus($result['status'], $slug);
    }

    /**
     * Install one plugin over AJAX and answer with the row's new
     * state, so the page updates in place without a reload. The
     * shared nonce and the install_plugins capability are checked
     * by the Ajax dispatcher before this runs.
     *
     * @return array<string, mixed>
     */
    public static function ajaxInstall(): array
    {
        $slug = isset($_POST['slug']) ? sanitize_key((string) wp_unslash($_POST['slug'])) : '';
        $plugin = self::pluginBySlug($slug);

        if ($plugin === null) {
            throw new ApiException(
                Response::ERR_INVALID_REQUEST,
                __('That plugin is not on the recommended list.', 'koperasikita'),
                400
            );
        }

        if (self::statusFor($plugin['file']) === 'active') {
            return self::installResponse($slug, $plugin, 'already_active');
        }

        if (get_transient(self::LOCK_TRANSIENT) !== false) {
            throw new ApiException(
                'kk_rec_plugins_locked',
                __('Another plugin installation is already running. Please wait a moment and try again.', 'koperasikita'),
                409
            );
        }

        set_transient(self::LOCK_TRANSIENT, 1, self::LOCK_TTL);

        /* Any output the install produces would land in front of
         * the JSON answer and corrupt it, so it is swallowed here
         * instead of reaching the response. */
        $level = ob_get_level();
        ob_start();

        try {
            $result = self::installPlugin($slug, $plugin);
        } finally {
            delete_transient(self::LOCK_TRANSIENT);

            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }

        if ($result['status'] !== 'installed') {
            $message = match ($result['status']) {
                'api_failed' => __('Could not reach WordPress.org. Check the connection and try again.', 'koperasikita'),
                'no_download' => __('WordPress.org did not return a download for this plugin.', 'koperasikita'),
                default => __('Installation failed.', 'koperasikita')
                    . ($result['detail'] !== '' ? ' ' . wp_strip_all_tags($result['detail']) : ''),
            };

            throw new ApiException(
                $result['status'],
                $message,
                $result['status'] === 'install_failed' ? 500 : 502
            );
        }

        return self::installResponse($slug, $plugin, 'installed');
    }

    /**
     * The row's new state after an install: the pill, the form that
     * replaces the Install form (the Activate form, or nothing when
     * the plugin is already active), and whether the plugin's
     * category is now satisfied, so the client can patch the row
     * without asking the server to re-render the page.
     *
     * @param array{file: string, name: string, description: string, category: string} $plugin
     * @return array<string, mixed>
     */
    private static function installResponse(string $slug, array $plugin, string $status): array
    {
        $active = $status === 'already_active';
        $recommended = self::recommendedSlug($plugin['category'], self::isLiteSpeedServer()) === $slug
            && !($plugin['category'] === 'seo' && self::isCategorySatisfied('seo'));

        return [
            'slug' => $slug,
            'status' => $status,
            'pillText' => $active ? __('Active', 'koperasikita') : __('Installed', 'koperasikita'),
            'pillClass' => $active ? 'kk-setup-pill--pass' : 'kk-setup-pill--warn',
            'formHtml' => $active ? '' : self::actionForm($slug, 'activate', $recommended),
            'category' => $plugin['category'],
            'categorySatisfied' => self::isCategorySatisfied($plugin['category']),
            'categoryNote' => $plugin['category'] === 'seo'
                ? __('An SEO plugin is already active, so installing another one is not needed.', 'koperasikita')
                : '',
        ];
    }

    /**
     * The one action form per row, install or activate. The AJAX
     * install answers with the activate form, so the markup comes
     * from this one place and never drifts from the server render.
     */
    private static function actionForm(string $slug, string $kind, bool $recommended): string
    {
        $action = $kind === 'activate' ? 'kk_rec_plugins_activate' : 'kk_rec_plugins_install';
        $label = $kind === 'activate' ? __('Activate', 'koperasikita') : __('Install', 'koperasikita');

        return '<form class="kk-rec-form" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
            . '<input type="hidden" name="action" value="' . esc_attr($action) . '">'
            . '<input type="hidden" name="slug" value="' . esc_attr($slug) . '">'
            . wp_nonce_field($action, '_wpnonce', true, false)
            . '<button class="button' . ($recommended ? ' button-primary' : '') . '" type="submit">'
            . esc_html($label)
            . '</button></form>';
    }

    /**
     * The install itself, shared by the admin-post handler and the
     * AJAX handler: resolve the wordpress.org download, then
     * install it. The status is one of the STATUS_KEYS the page
     * already reports; the detail is the raw error for the error
     * transient (admin-post) or the AJAX message (AJAX).
     *
     * @param array{file: string, name: string, description: string, category: string} $plugin
     * @return array{status: string, detail: string}
     */
    private static function installPlugin(string $slug, array $plugin): array
    {
        $url = self::downloadUrlFor($slug);

        if (is_wp_error($url)) {
            /** @var \WP_Error $url */
            $code = $url->get_error_code();

            return [
                'status' => in_array($code, ['api_failed', 'no_download'], true) ? $code : 'api_failed',
                'detail' => $url->get_error_message(),
            ];
        }

        /** @var string $url */
        $error = self::installFromUrl($url, $plugin['file']);

        if ($error !== null) {
            return ['status' => 'install_failed', 'detail' => $error];
        }

        return ['status' => 'installed', 'detail' => ''];
    }

    public static function handleActivate(): void
    {
        check_admin_referer('kk_rec_plugins_activate');

        if (!current_user_can('activate_plugins')) {
            wp_die(esc_html__('Sorry, you are not allowed to activate plugins.', 'koperasikita'));
        }

        $slug = isset($_POST['slug']) ? sanitize_key((string) wp_unslash($_POST['slug'])) : '';
        $plugin = self::pluginBySlug($slug);

        if ($plugin === null) {
            self::redirectWithStatus('invalid_slug');
        }

        require_once ABSPATH . 'wp-admin/includes/plugin.php';

        if (is_plugin_active($plugin['file'])) {
            self::redirectWithStatus('already_active', $slug);
        }

        $valid = validate_plugin($plugin['file']);

        if (is_wp_error($valid)) {
            self::rememberError($valid->get_error_message());
            self::redirectWithStatus('activate_failed', $slug);
        }

        $result = activate_plugin($plugin['file']);

        if (is_wp_error($result)) {
            self::rememberError($result->get_error_message());
            self::redirectWithStatus('activate_failed', $slug);
        }

        self::redirectWithStatus('activated', $slug);
    }

    /**
     * The LiteSpeed branch is public so the probe can call it
     * directly: the cache order follows whatever the web server
     * reports, and the probe proves both branches against it.
     */
    public static function isLiteSpeedServer(): bool
    {
        return stripos((string) ($_SERVER['SERVER_SOFTWARE'] ?? ''), 'litespeed') !== false;
    }

    /**
     * @return array<string, array{title: string, description: string}>
     */
    private static function categories(): array
    {
        return [
            'analytics' => [
                'title' => __('Analytics', 'koperasikita'),
                'description' => __('See how readers find and use the site.', 'koperasikita'),
            ],
            'seo' => [
                'title' => __('SEO', 'koperasikita'),
                'description' => __('Help search engines understand the articles on this site.', 'koperasikita'),
            ],
            'cache' => [
                'title' => __('Cache', 'koperasikita'),
                'description' => __('Serve pages faster by caching them.', 'koperasikita'),
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    private static function orderedSlugs(string $category, bool $isLiteSpeed): array
    {
        return match ($category) {
            'analytics' => ['google-site-kit'],
            'seo' => ['seo-by-rank-math', 'wordpress-seo', 'all-in-one-seo-pack', 'wp-seopress'],
            'cache' => $isLiteSpeed
                ? ['litespeed-cache', 'w3-total-cache', 'wp-super-cache']
                : ['w3-total-cache', 'wp-super-cache', 'litespeed-cache'],
            default => [],
        };
    }

    private static function recommendedSlug(string $category, bool $isLiteSpeed): string
    {
        return match ($category) {
            'analytics' => 'google-site-kit',
            'seo' => 'seo-by-rank-math',
            'cache' => $isLiteSpeed ? 'litespeed-cache' : 'w3-total-cache',
            default => '',
        };
    }

    private static function isCategorySatisfied(string $category): bool
    {
        foreach (self::PLUGINS as $plugin) {
            if ($plugin['category'] !== $category) {
                continue;
            }

            if (self::statusFor($plugin['file']) === 'active') {
                return true;
            }
        }

        return false;
    }

    /**
     * @return 'active'|'installed'|'missing'
     */
    private static function statusFor(string $file): string
    {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';

        if (is_plugin_active($file)) {
            return 'active';
        }

        if (file_exists(WP_PLUGIN_DIR . '/' . $file)) {
            return 'installed';
        }

        return 'missing';
    }

    /**
     * @return array{file: string, name: string, description: string, category: string}|null
     */
    private static function pluginBySlug(string $slug): ?array
    {
        return self::PLUGINS[$slug] ?? null;
    }

    /**
     * @return string|\WP_Error
     */
    private static function downloadUrlFor(string $slug)
    {
        require_once ABSPATH . 'wp-admin/includes/plugin-install.php';

        $info = plugins_api('plugin_information', [
            'slug' => $slug,
            'fields' => ['download_link' => true],
        ]);

        if (is_wp_error($info)) {
            return new \WP_Error('api_failed', $info->get_error_message());
        }

        $url = (string) ($info->download_link ?? '');

        if ($url === '') {
            return new \WP_Error('no_download', __('WordPress.org did not return a download for this plugin.', 'koperasikita'));
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if ($host !== 'downloads.wordpress.org') {
            return new \WP_Error('no_download', __('WordPress.org did not return a download for this plugin.', 'koperasikita'));
        }

        return $url;
    }

    /**
     * @return string|null Error message, or null on success.
     */
    private static function installFromUrl(string $url, string $file): ?string
    {
        $fsError = self::requireDirectFilesystem();

        if ($fsError !== null) {
            return $fsError;
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';

        $tmp = download_url($url, 300);

        if (is_wp_error($tmp)) {
            return $tmp->get_error_message();
        }

        try {
            return self::installFromZip((string) $tmp, $file);
        } finally {
            if (file_exists((string) $tmp)) {
                unlink((string) $tmp);
            }
        }
    }

    /**
     * @return string|null Error message, or null on success.
     */
    private static function installFromZip(string $zipPath, string $file): ?string
    {
        $fsError = self::requireDirectFilesystem();

        if ($fsError !== null) {
            return $fsError;
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader-skin.php';
        require_once ABSPATH . 'wp-admin/includes/plugin.php';

        WP_Filesystem();

        $skin = new SetupUpgraderSkin();
        $upgrader = new \Plugin_Upgrader($skin);

        /* The async translation update (Language_Pack_Upgrader::
         * async_upgrade, hooked to upgrader_process_complete) runs
         * its own upgrader with a skin that prints progress. After
         * a wordpress.org install it would print straight into this
         * request: on the AJAX path that output corrupts the JSON
         * answer, on the admin-post path it breaks the redirect
         * back. A plugin from wordpress.org always has a
         * translation pack to offer, unlike the Setup installer's
         * GitHub packages - which is why the Stack install never
         * showed this. Suppressed for this install only; the
         * translation is picked up on the next Dashboard ->
         * Updates check. */
        remove_action('upgrader_process_complete', ['Language_Pack_Upgrader', 'async_upgrade'], 20);

        try {
            $result = $upgrader->install($zipPath);
        } finally {
            add_action('upgrader_process_complete', ['Language_Pack_Upgrader', 'async_upgrade'], 20);
        }

        if (is_wp_error($result)) {
            return $result->get_error_message();
        }

        if ($result === false) {
            $errors = $skin->getErrors();

            return $errors !== [] ? implode(' ', $errors) : __('The plugin could not be installed.', 'koperasikita');
        }

        $valid = validate_plugin($file);

        if (is_wp_error($valid)) {
            return $valid->get_error_message();
        }

        return null;
    }

    /**
     * The installer only works with direct filesystem access. Anything
     * else would ask for FTP credentials mid-flow, which this page
     * deliberately does not do.
     */
    private static function requireDirectFilesystem(): ?string
    {
        require_once ABSPATH . 'wp-admin/includes/file.php';

        if (get_filesystem_method([], WP_PLUGIN_DIR) !== 'direct') {
            return __('Direct filesystem access is not available. Upload the plugin from the Plugins screen instead.', 'koperasikita');
        }

        return null;
    }

    private static function rememberError(string $message): void
    {
        if ($message === '') {
            return;
        }

        set_transient(self::ERROR_TRANSIENT, wp_strip_all_tags($message), 60);
    }

    /**
     * @return array{0: string, 1: string} [kind, message]
     */
    private static function statusMessage(string $status, string $pluginName): array
    {
        return match ($status) {
            'installed' => ['success', $pluginName !== ''
                ? sprintf(__('%s installed. Activate it below to enable it.', 'koperasikita'), $pluginName)
                : __('Plugin installed. Activate it below to enable it.', 'koperasikita')],
            'activated' => ['success', $pluginName !== ''
                ? sprintf(__('%s is now active.', 'koperasikita'), $pluginName)
                : __('Plugin is now active.', 'koperasikita')],
            'already_active' => ['success', $pluginName !== ''
                ? sprintf(__('%s is already active.', 'koperasikita'), $pluginName)
                : __('Plugin is already active.', 'koperasikita')],
            'locked' => ['error', __('Another plugin installation is already running. Please wait a moment and try again.', 'koperasikita')],
            'invalid_slug' => ['error', __('That plugin is not on the recommended list.', 'koperasikita')],
            'no_direct_fs' => ['error', __('Direct filesystem access is not available. Upload the plugin from the Plugins screen instead.', 'koperasikita')],
            'api_failed' => ['error', __('Could not reach WordPress.org. Check the connection and try again.', 'koperasikita')],
            'no_download' => ['error', __('WordPress.org did not return a download for this plugin.', 'koperasikita')],
            'install_failed' => ['error', __('Installation failed.', 'koperasikita')],
            'activate_failed' => ['error', __('Activation failed.', 'koperasikita')],
            default => ['error', __('Installation failed.', 'koperasikita')],
        };
    }

    private static function redirectWithStatus(string $status, string $slug = ''): void
    {
        $args = ['kk_rec_status' => $status];

        if ($slug !== '') {
            $args['kk_rec_plugin'] = $slug;
        }

        wp_safe_redirect(add_query_arg($args, self::pageUrl()));
        exit;
    }
}

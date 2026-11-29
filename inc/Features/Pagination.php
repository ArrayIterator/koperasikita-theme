<?php

declare(strict_types=1);

namespace KoperasiKita\Features;

/**
 * Archive listings: the card layout, the pagination mode, and the
 * data the load-more loader needs.
 *
 * The loader fetches the next archive page itself and pulls the
 * post cards out of the parsed page, so the response comes from
 * the page cache instead of a fresh server-side query. The
 * template renders the current page and the page count as data
 * attributes; the loader script reads them and keeps the link
 * pointing at the page after the one just loaded.
 */
final class Pagination
{
    /**
     * @return array<string>
     */
    public static function modes(): array
    {
        return ['pagination', 'load-more', 'next-prev'];
    }

    public static function mode(): string
    {
        $mode = (string) get_theme_mod('kk_pagination_mode', 'pagination');

        return in_array($mode, self::modes(), true) ? $mode : 'pagination';
    }

    /**
     * How the Previous / Next links render: 'text' (words) or
     * 'icons' (double chevrons << >>).
     */
    public static function navStyle(): string
    {
        $style = (string) get_theme_mod('kk_pagination_nav_style', 'text');

        return in_array($style, ['text', 'icons'], true) ? $style : 'text';
    }

    /**
     * Previous-link label for paginate_links / the_posts_pagination.
     * Icons mode returns the chosen icon SVG (aria-hidden) plus a
     * screen-reader word, so the link stays understandable without
     * visible text.
     */
    public static function prevText(): string
    {
        if (self::navStyle() === 'icons') {
            return '<span aria-hidden="true">' . \KoperasiKita\Icons\Icon::svg(self::prevIcon(), 18) . '</span><span class="screen-reader-text">' . __('Newer', 'koperasikita') . '</span>';
        }

        return __('&larr; Newer', 'koperasikita');
    }

    public static function nextText(): string
    {
        if (self::navStyle() === 'icons') {
            return '<span aria-hidden="true">' . \KoperasiKita\Icons\Icon::svg(self::nextIcon(), 18) . '</span><span class="screen-reader-text">' . __('Older', 'koperasikita') . '</span>';
        }

        return __('Older &rarr;', 'koperasikita');
    }

    /** Icon name for the Prev link (Customizer pick, default <<). */
    public static function prevIcon(): string
    {
        $icon = (string) get_theme_mod('kk_pagination_prev_icon', 'chevrons-left');

        return \KoperasiKita\Icons\Icon::exists($icon) ? $icon : 'chevrons-left';
    }

    /** Icon name for the Next link (Customizer pick, default >>). */
    public static function nextIcon(): string
    {
        $icon = (string) get_theme_mod('kk_pagination_next_icon', 'chevrons-right');

        return \KoperasiKita\Icons\Icon::exists($icon) ? $icon : 'chevrons-right';
    }

    /** Load More link text (Customizer, default "Load more"). */
    public static function loadMoreText(): string
    {
        $text = (string) get_theme_mod('kk_load_more_text', __('Load more', 'koperasikita'));

        return $text !== '' ? $text : __('Load more', 'koperasikita');
    }

    /** What the Load More link shows while loading. */
    public static function loadingStyle(): string
    {
        $style = (string) get_theme_mod('kk_load_more_loading_style', 'icon-text');

        return in_array($style, ['icon-text', 'icon', 'text'], true) ? $style : 'icon-text';
    }

    /**
     * How many times Load More may load before the normal numbered
     * navigation takes over. Each load fetches one more page, from
     * wherever the reader is - the number counts requests, not
     * pages. 0 means unlimited.
     */
    public static function loadMoreMaxPages(): int
    {
        return max(0, min(10, (int) get_theme_mod('kk_load_more_max_pages', 3)));
    }

    public static function archiveLayout(): string
    {
        $layout = (string) get_theme_mod('kk_archive_layout', 'grid');

        if (!in_array($layout, ['grid', 'list'], true)) {
            $layout = 'grid';
        }

        /* The visitor's saved layout wins over the Customizer default:
         * the switcher stores the choice in a `kk_archive_layout`
         * cookie (and in localStorage), and the server reads the cookie
         * so the archive renders in the right layout on first paint -
         * no flash, no JS dependency. In the Customizer preview the
         * setting wins instead: the cookie is the visitor's stored
         * choice from an earlier toggle click, and letting it win
         * would hide the setting the editor just picked. */
        if (!is_customize_preview() && isset($_COOKIE['kk_archive_layout'])) {
            $saved = sanitize_key(wp_unslash($_COOKIE['kk_archive_layout']));
            if (in_array($saved, ['grid', 'list'], true)) {
                $layout = $saved;
            }
        }

        return $layout;
    }

    public static function maxPages(?\WP_Query $query = null): int
    {
        $query = $query ?? $GLOBALS['wp_query'] ?? null;

        if (!$query instanceof \WP_Query) {
            return 1;
        }

        return max(1, (int) $query->max_num_pages);
    }

    /**
     * The page size the archive renders per page. It must equal the
     * size page one rendered, or the fetched page duplicates and
     * skips posts - so this bound, and the loader script's, both
     * use 100, the same bound WP core's REST API uses.
     */
    public static function perPage(?\WP_Query $query = null): int
    {
        $query = $query ?? $GLOBALS['wp_query'] ?? null;

        if ($query instanceof \WP_Query) {
            $per_page = (int) $query->get('posts_per_page');

            if ($per_page > 0) {
                return min(100, $per_page);
            }
        }

        return (int) get_option('posts_per_page', 10);
    }

    /**
     * The load-more link plus the status region. The loader script
     * reads everything from these data attributes; there is no inline
     * script. Pass a query to load more of that query (the homepage
     * latest news); omit it to load more of the main query.
     *
     * The control is a real link to the next page, not a button: the
     * script intercepts the click and loads the next page by AJAX
     * while the request cap allows it, and once the cap is reached
     * the click is left alone so it navigates to that page instead
     * of showing a numbered pagination.
     */
    public static function renderLoader(?\WP_Query $query = null): void
    {
        $mode = self::mode();

        if ($mode === 'pagination') {
            return;
        }

        $max_pages = self::maxPages($query);

        if ($max_pages < 2) {
            return;
        }

        $load_more_max = self::loadMoreMaxPages();
        $paged = $query !== null ? (int) $query->get('paged') : (int) get_query_var('paged');
        $paged = max(1, $paged);

        // No next page: nothing to load, so no button at all. The
        // script's finish() only hides a rendered button after a
        // click; the last page never shows one in the first place.
        if ($paged >= $max_pages) {
            return;
        }
        ?>
        <div
            class="kk-pagination kk-pagination-loader"
            data-kk-pagination
            data-mode="<?php echo esc_attr($mode); ?>"
            data-page="<?php echo esc_attr((string) $paged); ?>"
            data-max-pages="<?php echo esc_attr((string) $max_pages); ?>"
            data-load-more-max="<?php echo esc_attr((string) $load_more_max); ?>"
            data-loading-style="<?php echo esc_attr(self::loadingStyle()); ?>"
            data-loading-label="<?php esc_attr_e('Loading...', 'koperasikita'); ?>"
            data-per-page="<?php echo esc_attr((string) self::perPage($query)); ?>"
        >
            <a class="kk-load-more" data-kk-load-more href="<?php echo esc_url(get_pagenum_link($paged + 1)); ?>">
                <span class="kk-load-more-icon" aria-hidden="true" hidden><?php echo \KoperasiKita\Icons\Icon::svg('loader', 18); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                <span class="kk-load-more-label"><?php echo esc_html(self::loadMoreText()); ?></span>
            </a>
            <p class="kk-pagination-status" data-kk-pagination-status aria-live="polite"></p>
            <p class="kk-pagination-end" data-kk-pagination-end hidden><?php esc_html_e('No more posts.', 'koperasikita'); ?></p>
        </div>
        <?php
    }
}

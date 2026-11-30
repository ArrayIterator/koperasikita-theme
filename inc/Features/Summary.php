<?php

declare(strict_types=1);

namespace KoperasiKita\Features;

use KoperasiKita\Setup\Setup;

/**
 * The per-post Summary (Ringkasan): a short plain-text standfirst
 * the author writes in the editor, shown on single posts, Tempo
 * opinion style. Plain text only, like the excerpt - no HTML, no
 * formatting. When the post has no custom summary, the excerpt
 * stands in, so older posts show one without being edited.
 *
 * The master toggle ("Enable Post User Summary / Opini") and the
 * max length live in the Advanced settings, under Post Setting on
 * the User Settings tab - not in the Customizer. The position
 * (where the standfirst sits) is a Customizer setting, shown only
 * while the master toggle is on.
 */
final class Summary
{
    public const META_KEY = 'kk_summary';

    public const OPTION_ENABLED = 'kk_post_summary_enabled';

    public const OPTION_MAX_LENGTH = 'kk_summary_max_length';

    /** @var array<int, string> */
    public const POSITIONS = ['above-title', 'below-title', 'below-title-after-bio', 'above-feature-image', 'after-article'];

    public const DEFAULT_MAX_LENGTH = 200;

    public const MIN_MAX_LENGTH = 50;

    public const MAX_MAX_LENGTH = 1000;

    public static function register(): void
    {
        register_post_meta(
            'post',
            self::META_KEY,
            [
                'type' => 'string',
                'single' => true,
                'show_in_rest' => true,
                'sanitize_callback' => [self::class, 'sanitizeSummary'],
                'auth_callback' => static fn(): bool => current_user_can('edit_posts'),
            ]
        );

        add_action('add_meta_boxes_post', [self::class, 'registerMetaBox']);
        add_action('save_post_post', [self::class, 'saveMetaBox'], 10, 2);
        add_action('admin_post_kk_post_settings_save', [self::class, 'savePostSettings']);
    }

    /** Master toggle (Advanced settings, Post Setting). */
    public static function isEnabled(): bool
    {
        return (bool) get_option(self::OPTION_ENABLED, true);
    }

    /** The character limit for the summary, clamped to its range. */
    public static function maxLength(): int
    {
        return min(self::MAX_MAX_LENGTH, max(self::MIN_MAX_LENGTH, (int) get_option(self::OPTION_MAX_LENGTH, self::DEFAULT_MAX_LENGTH)));
    }

    /** Where the standfirst sits; anything else falls back to below-title. */
    public static function position(): string
    {
        $position = (string) \KK\ThemeMod::get('kk_summary_position', 'below-title');

        return in_array($position, self::POSITIONS, true) ? $position : 'below-title';
    }

    /**
     * Plain text only, capped at the max length. The excerpt is a
     * standfirst too, so the same cap applies to the fallback.
     */
    public static function sanitizeSummary(mixed $value): string
    {
        $text = sanitize_text_field((string) $value);

        return mb_substr($text, 0, self::maxLength());
    }

    /**
     * The summary for a post: the custom field first, the excerpt
     * when it is empty, nothing when both are empty. Plain text
     * either way, capped at the max length, without a trailing
     * space when the cap lands mid-word.
     */
    public static function text(int $postId): string
    {
        $custom = (string) get_post_meta($postId, self::META_KEY, true);

        if ($custom !== '') {
            return trim(mb_substr($custom, 0, self::maxLength()));
        }

        $excerpt = wp_strip_all_tags((string) get_the_excerpt($postId));

        return trim(mb_substr($excerpt, 0, self::maxLength()));
    }

    /**
     * Render the standfirst when it belongs at this position: the
     * master toggle on, this position selected, and text to show.
     * Otherwise render nothing.
     */
    public static function renderFor(string $position): void
    {
        if (!self::isEnabled() || self::position() !== $position) {
            return;
        }

        $summary = self::text(get_the_ID());

        if ($summary === '') {
            return;
        }

        echo '<p class="kk-article-summary">' . esc_html($summary) . '</p>';
    }

    public static function registerMetaBox(): void
    {
        add_meta_box(
            'kk-summary',
            __('Summary', 'koperasikita'),
            [self::class, 'renderMetaBox'],
            'post',
            'normal',
            'default'
        );
    }

    public static function renderMetaBox(\WP_Post $post): void
    {
        wp_nonce_field('kk_summary_meta_box', 'kk_summary_meta_nonce');

        $value = (string) get_post_meta($post->ID, self::META_KEY, true);
        $maxLength = self::maxLength();
        ?>
        <p>
            <label for="kk-summary-field"><?php esc_html_e('A short plain-text summary shown on the article. Leave it empty to use the excerpt instead.', 'koperasikita'); ?></label>
        </p>
        <textarea id="kk-summary-field" name="kk_summary" rows="3" maxlength="<?php echo esc_attr((string) $maxLength); ?>" style="width: 100%;"><?php echo esc_textarea($value); ?></textarea>
        <?php
    }

    public static function saveMetaBox(int $postId, \WP_Post $post): void
    {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (!isset($_POST['kk_summary_meta_nonce']) || !wp_verify_nonce(sanitize_key((string) wp_unslash($_POST['kk_summary_meta_nonce'])), 'kk_summary_meta_box')) {
            return;
        }

        if (!current_user_can('edit_post', $postId)) {
            return;
        }

        // Only overwrite the stored summary when the editor actually
        // sent the box: a quick edit or a revision save must not
        // wipe it.
        if (!isset($_POST['kk_summary'])) {
            return;
        }

        $summary = self::sanitizeSummary(wp_unslash((string) $_POST['kk_summary']));

        if ($summary === '') {
            delete_post_meta($postId, self::META_KEY);

            return;
        }

        update_post_meta($postId, self::META_KEY, $summary);
    }

    /**
     * The Post Setting section in the Advanced settings: the master
     * toggle and the max length for the summary.
     */
    public static function renderPostSettingsCard(): void
    {
        $enabled = self::isEnabled();
        $maxLength = self::maxLength();

        echo '<section class="kk-setup-card" id="kk-post-settings">';
        echo '<h2 class="kk-setup-card-title">' . esc_html__('Post Setting', 'koperasikita') . '</h2>';
        echo '<div class="kk-setup-card-body">';
        echo '<p>' . esc_html__('The summary shown on single posts.', 'koperasikita') . '</p>';
        echo '<form class="kk-setup-form" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="kk_post_settings_save">';
        wp_nonce_field('kk_post_settings_save');
        echo '<p><label><input type="checkbox" name="kk_post_summary_enabled" value="1"' . checked($enabled, true, false) . '> ' . esc_html__('Enable Post User Summary / Opini', 'koperasikita') . '</label></p>';
        echo '<p><label for="kk-summary-max-length">' . esc_html__('Summary max length', 'koperasikita') . '</label><br>';
        echo '<input type="number" id="kk-summary-max-length" name="kk_summary_max_length" value="' . esc_attr((string) $maxLength) . '" min="' . self::MIN_MAX_LENGTH . '" max="' . self::MAX_MAX_LENGTH . '"> ';
        echo '<span class="description">' . esc_html__('characters', 'koperasikita') . '</span></p>';
        echo '<p><button class="button button-primary" type="submit">' . esc_html__('Save', 'koperasikita') . '</button></p>';
        echo '</form>';
        echo '</div></section>';
    }

    /** Save the Post Setting section (master toggle + max length). */
    public static function savePostSettings(): void
    {
        if (!current_user_can('install_plugins')) {
            wp_die(esc_html__('Sorry, you are not allowed to access this page.', 'koperasikita'));
        }

        check_admin_referer('kk_post_settings_save');

        $enabled = isset($_POST['kk_post_summary_enabled']) && $_POST['kk_post_summary_enabled'] === '1';
        update_option(self::OPTION_ENABLED, $enabled);

        $maxLength = isset($_POST['kk_summary_max_length']) ? (int) $_POST['kk_summary_max_length'] : self::DEFAULT_MAX_LENGTH;
        $maxLength = min(self::MAX_MAX_LENGTH, max(self::MIN_MAX_LENGTH, $maxLength));
        update_option(self::OPTION_MAX_LENGTH, $maxLength);

        wp_safe_redirect(add_query_arg([
            'tab' => 'user-settings',
            'kk_setup_status' => 'post_settings_saved',
        ], Setup::pageUrl()));
        exit;
    }
}

<?php

declare(strict_types=1);

namespace KoperasiKita\Features;

/**
 * The author box: a centered card - avatar on top, then the name,
 * profession (jabatan) and, when enabled, the bio, with a "More
 * from X" button below. One shared render helper serves all four
 * positions: below the title, below the meta, below the feature
 * image, or below the article (the historic spot). The box itself
 * is the same markup either way; only its placement changes. The
 * box shows on single posts by default; pages and agenda items
 * opt in through their own toggles.
 *
 * The display settings live in the User Settings tab of the Koperasi
 * Kita Setup page and mirror the Customizer toggles for the same
 * theme mods, so both UIs stay in sync: Show bio is
 * kk_single_author_box, the position is
 * kk_single_author_box_position, Show profesi is
 * kk_single_show_job_title, and Show Biography is
 * kk_single_show_bio. The above-when-summary toggle is
 * kk_single_author_box_above_when_summary.
 */
final class AuthorBox
{
    public const META_JOB_TITLE = 'kk_job_title';

    public static function register(): void
    {
        add_action('show_user_profile', [self::class, 'renderJobTitleField']);
        add_action('edit_user_profile', [self::class, 'renderJobTitleField']);
        add_action('personal_options_update', [self::class, 'saveJobTitleField']);
        add_action('edit_user_profile_update', [self::class, 'saveJobTitleField']);
        add_action('admin_post_kk_user_settings_save', [self::class, 'saveUserSettings']);
    }

    /** Master toggle: the author box shows at all. */
    public static function isEnabled(): bool
    {
        return (bool) \KK\ThemeMod::get('kk_single_author_box', true);
    }

    /**
     * Where the box sits: below-title (after the h1), below-meta
     * (after the meta, and after the summary when one shows),
     * below-feature-image (after the image block, even when the post
     * has no featured image - the slot is a code location, not an
     * image), or below-article (after the article, the historic
     * spot). Anything else falls back to below-article.
     */
    public static function position(): string
    {
        $position = (string) \KK\ThemeMod::get('kk_single_author_box_position', 'below-article');

        return in_array($position, ['below-title', 'below-meta', 'below-feature-image', 'below-article'], true)
            ? $position
            : 'below-article';
    }

    /** Whether the box moves to the top when the post has a summary. */
    public static function isAboveWhenSummary(): bool
    {
        return (bool) \KK\ThemeMod::get('kk_single_author_box_above_when_summary', false);
    }

    /**
     * How the box looks: box (the bordered card) or no-box (a bare
     * byline on the page background, no card chrome). Anything else
     * falls back to no-box.
     */
    public static function style(): string
    {
        $style = (string) \KK\ThemeMod::get('kk_single_author_box_style', 'no-box');

        return in_array($style, ['box', 'no-box'], true) ? $style : 'no-box';
    }

    /**
     * Where the box actually sits for this post: when the
     * above-when-summary toggle is on, a single post with a
     * Summary or a manual excerpt puts the box below the title,
     * and one without either keeps it below the article - the
     * configured position is overridden. Pages and agenda items
     * always use the configured position.
     */
    public static function effectivePosition(int $postId, string $context = 'post'): string
    {
        if ($context === 'post' && self::isAboveWhenSummary()) {
            return Summary::text($postId) !== '' ? 'below-title' : 'below-article';
        }

        return self::position();
    }

    /** Whether the profession (jabatan) line shows under the name. */
    public static function showJobTitle(): bool
    {
        return (bool) \KK\ThemeMod::get('kk_single_show_job_title', true);
    }

    /**
     * Whether the biography line shows under the profession. An
     * explicit toggle value wins; when the toggle was never set,
     * the bio shows on pages and agenda items, and on posts only
     * when the box sits below the article - at the top of the
     * article the name and profession alone are enough. The
     * position used is the effective one for the post when a post
     * ID is given, so the bio follows the box when the
     * above-when-summary toggle moves it.
     */
    public static function showBio(string $context = 'post', ?int $postId = null): bool
    {
        $value = \KK\ThemeMod::get('kk_single_show_bio', null);

        if ($value !== null) {
            return (bool) $value;
        }

        if ($context === 'page' || $context === 'agenda') {
            return true;
        }

        $position = $postId !== null ? self::effectivePosition($postId, $context) : self::position();

        return $position === 'below-article';
    }

    /** Whether the box shows on pages. */
    public static function showOnPages(): bool
    {
        return (bool) \KK\ThemeMod::get('kk_single_author_box_pages', false);
    }

    /** Whether the box shows on agenda items. */
    public static function showOnAgenda(): bool
    {
        return (bool) \KK\ThemeMod::get('kk_single_author_box_agenda', false);
    }

    /**
     * Whether the box shows at all for this kind of content: the
     * master toggle plus the per-type opt-in for pages and agenda
     * items. Posts need no opt-in.
     */
    public static function isEnabledFor(string $context): bool
    {
        if (!self::isEnabled()) {
            return false;
        }

        return match ($context) {
            'page' => self::showOnPages(),
            'agenda' => self::showOnAgenda(),
            default => true,
        };
    }

    /**
     * The author's profession (jabatan), from their profile. Empty
     * when never set - the box hides the line instead of showing a
     * blank one.
     */
    public static function jobTitle(int $authorId): string
    {
        if ($authorId <= 0) {
            return '';
        }

        return (string) get_user_meta($authorId, self::META_JOB_TITLE, true);
    }

    /**
     * The historic visibility rule, kept: the box only renders when
     * the author has a bio or published posts.
     */
    public static function shouldShow(int $authorId): bool
    {
        if ($authorId <= 0) {
            return false;
        }

        $bio = (string) get_the_author_meta('description', $authorId);

        return $bio !== '' || count_user_posts($authorId, 'post') > 0;
    }

    /**
     * Render the box when it belongs at this position: the master
     * toggle on, this kind of content opted in, this position
     * selected, and the author has something to show. The position
     * compared is the effective one, so the above-when-summary
     * toggle moves the box without a second copy rendering.
     * Otherwise render nothing.
     */
    public static function renderFor(int $authorId, string $position, string $context = 'post'): void
    {
        if (!self::isEnabledFor($context) || !self::shouldShow($authorId)) {
            return;
        }

        $postId = (int) get_the_ID();

        if (self::effectivePosition($postId, $context) !== $position) {
            return;
        }

        self::render($authorId, $context, $postId, $position);
    }

    public static function render(int $authorId, string $context = 'post', ?int $postId = null, string $position = 'below-article'): void
    {
        $bio = self::showBio($context, $postId) ? (string) get_the_author_meta('description', $authorId) : '';
        $jobTitle = self::showJobTitle() ? self::jobTitle($authorId) : '';
        // The header byline (below the title or the meta) is a
        // compact byline, so it gets the smaller avatar; the bottom
        // card keeps the full size.
        $head = in_array($position, ['below-title', 'below-meta'], true);
        $noBox = self::style() === 'no-box';
        ?>
        <aside class="kk-author-box<?php echo $head ? ' kk-author-box--head' : ''; ?><?php echo $noBox ? ' kk-author-box--no-box' : ''; ?>" aria-label="<?php esc_attr_e('About the author', 'koperasikita'); ?>">
            <div class="kk-author-head">
                <div class="kk-author-avatar"><?php echo get_avatar($authorId, 80); ?></div>
                <p class="kk-author-id">
                    <span class="kk-author-name"><?php echo esc_html(get_the_author_meta('display_name', $authorId)); ?></span>
                    <?php if ($jobTitle !== '') : ?>
                        <span class="kk-author-job-title"><?php echo esc_html($jobTitle); ?></span>
                    <?php endif; ?>
                </p>
            </div>
            <?php if ($bio !== '') : ?>
                <p class="kk-author-bio"><?php echo esc_html($bio); ?></p>
            <?php endif; ?>
        </aside>
        <?php
    }

    /**
     * The profession (jabatan) field on the user profile screen:
     * one line under the name in the author box, e.g. the author's
     * job title or organisation role.
     */
    public static function renderJobTitleField(\WP_User $user): void
    {
        $value = (string) get_user_meta($user->ID, self::META_JOB_TITLE, true);
        ?>
        <h2><?php esc_html_e('Koperasi Kita', 'koperasikita'); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th><label for="kk-job-title"><?php esc_html_e('Profession', 'koperasikita'); ?></label></th>
                <td>
                    <input type="text" name="kk_job_title" id="kk-job-title" value="<?php echo esc_attr($value); ?>" class="regular-text" />
                    <p class="description"><?php esc_html_e('Shown under your name in the author box, e.g. your job title or organisation role.', 'koperasikita'); ?></p>
                </td>
            </tr>
        </table>
        <?php
    }

    public static function saveJobTitleField(int $userId): void
    {
        if (!current_user_can('edit_user', $userId)) {
            return;
        }

        if (!isset($_POST['kk_job_title'])) {
            return;
        }

        $value = sanitize_text_field(wp_unslash((string) $_POST['kk_job_title']));

        if ($value === '') {
            delete_user_meta($userId, self::META_JOB_TITLE);

            return;
        }

        update_user_meta($userId, self::META_JOB_TITLE, $value);
    }

    /**
     * The User Settings card on the User Settings tab: the author
     * display choices. These write the same theme mods the
     * Customizer manages, so both UIs stay in sync - the Customizer
     * toggle for Show bio and this one are the same setting.
     */
    public static function renderUserSettingsCard(): void
    {
        $showBio = self::isEnabled();
        $position = self::position();
        $showJobTitle = self::showJobTitle();
        $showBiography = self::showBio();
        $aboveWhenSummary = self::isAboveWhenSummary();

        echo '<section class="kk-setup-card" id="kk-user-settings">';
        echo '<h2 class="kk-setup-card-title">' . esc_html__('User Settings', 'koperasikita') . '</h2>';
        echo '<div class="kk-setup-card-body">';
        echo '<p>' . esc_html__('How the author shows on single posts.', 'koperasikita') . '</p>';
        echo '<form class="kk-setup-form" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="kk_user_settings_save">';
        wp_nonce_field('kk_user_settings_save');
        echo '<p><label><input type="checkbox" name="kk_single_author_box" value="1"' . checked($showBio, true, false) . '> ' . esc_html__('Show bio', 'koperasikita') . '</label></p>';
        echo '<p><label for="kk-author-box-position">' . esc_html__('Bio position', 'koperasikita') . '</label><br>';
        echo '<select id="kk-author-box-position" name="kk_single_author_box_position">';
        echo '<option value="below-title"' . selected($position, 'below-title', false) . '>' . esc_html__('Below title', 'koperasikita') . '</option>';
        echo '<option value="below-meta"' . selected($position, 'below-meta', false) . '>' . esc_html__('Below meta', 'koperasikita') . '</option>';
        echo '<option value="below-feature-image"' . selected($position, 'below-feature-image', false) . '>' . esc_html__('Below feature image', 'koperasikita') . '</option>';
        echo '<option value="below-article"' . selected($position, 'below-article', false) . '>' . esc_html__('Below article', 'koperasikita') . '</option>';
        echo '</select></p>';
        echo '<p><label><input type="checkbox" name="kk_single_author_box_above_when_summary" value="1"' . checked($aboveWhenSummary, true, false) . '> ' . esc_html__('Show Author Above When Have Summary & Bottom When Not', 'koperasikita') . '</label><br><span class="description">' . esc_html__('When on, the author box moves below the title when the post has a Summary or an excerpt, and stays below the article when it has neither.', 'koperasikita') . '</span></p>';
        echo '<p><label><input type="checkbox" name="kk_single_show_job_title" value="1"' . checked($showJobTitle, true, false) . '> ' . esc_html__('Show profesi', 'koperasikita') . '</label></p>';
        echo '<p><label><input type="checkbox" name="kk_single_show_bio" value="1"' . checked($showBiography, true, false) . '> ' . esc_html__('Show Biography', 'koperasikita') . '</label></p>';
        echo '<p><button class="button button-primary" type="submit">' . esc_html__('Save', 'koperasikita') . '</button></p>';
        echo '</form>';
        echo '</div></section>';
    }

    /** Save the User Settings card (same theme mods as Customizer). */
    public static function saveUserSettings(): void
    {
        if (!current_user_can('install_plugins')) {
            wp_die(esc_html__('Sorry, you are not allowed to access this page.', 'koperasikita'));
        }

        check_admin_referer('kk_user_settings_save');

        $showBio = isset($_POST['kk_single_author_box']) && $_POST['kk_single_author_box'] === '1';
        \KK\ThemeMod::set('kk_single_author_box', $showBio);

        $position = isset($_POST['kk_single_author_box_position']) ? sanitize_key((string) wp_unslash($_POST['kk_single_author_box_position'])) : 'below-article';
        $position = in_array($position, ['below-title', 'below-meta', 'below-feature-image', 'below-article'], true) ? $position : 'below-article';
        \KK\ThemeMod::set('kk_single_author_box_position', $position);

        $aboveWhenSummary = isset($_POST['kk_single_author_box_above_when_summary']) && $_POST['kk_single_author_box_above_when_summary'] === '1';
        \KK\ThemeMod::set('kk_single_author_box_above_when_summary', $aboveWhenSummary);

        $showJobTitle = isset($_POST['kk_single_show_job_title']) && $_POST['kk_single_show_job_title'] === '1';
        \KK\ThemeMod::set('kk_single_show_job_title', $showJobTitle);

        $showBiography = isset($_POST['kk_single_show_bio']) && $_POST['kk_single_show_bio'] === '1';
        \KK\ThemeMod::set('kk_single_show_bio', $showBiography);

        wp_safe_redirect(add_query_arg([
            'tab' => 'user-settings',
            'kk_setup_status' => 'user_settings_saved',
        ], \KoperasiKita\Setup\Setup::pageUrl()));
        exit;
    }
}

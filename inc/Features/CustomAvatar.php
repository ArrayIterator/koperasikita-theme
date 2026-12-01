<?php

declare(strict_types=1);

namespace KoperasiKita\Features;

use KoperasiKita\Api\Ajax;
use KoperasiKita\Api\ApiException;
use KoperasiKita\Api\Response;
use KoperasiKita\Setup\Setup;

/**
 * Custom author avatars.
 *
 * An admin picks a user (only users whose role is in the allowlist)
 * and uploads an image on the Setup page, and every allowed user
 * can upload their own avatar from their profile page; the browser
 * crops it to a 256x256 square and saves it as WebP before it ever
 * reaches the server, so the stored file stays small. The avatar is
 * stored per user (user meta holding the attachment ID) and served
 * through the pre_get_avatar filter, so every get_avatar() call for
 * that user returns it.
 *
 * When a user has no custom avatar - or custom avatars are off, or
 * the user's role is not allowed - the filter returns nothing and
 * WordPress serves its built-in avatar exactly as before (Gravatar
 * when the user has one, else the site's default avatar). A custom
 * avatar never replaces that fallback; it only overrides it when
 * one is actually set.
 *
 * The img carries a srcset so the 80px display stays sharp on
 * retina screens: besides the stored 256px file and the default
 * thumbnail, each avatar attachment also gets its own 80px and
 * 160px crops (see generateAvatarSizes()), so the browser can
 * pick the exact display size or its 2x pair.
 *
 * The role allowlist lives in the Advanced Settings section of the
 * Setup page: administrator, author, editor and contributor may use
 * custom avatars by default; subscriber may not.
 */
final class CustomAvatar
{
    public const OPTION_ENABLED = 'kk_custom_avatar_enabled';

    public const OPTION_ROLES = 'kk_custom_avatar_roles';

    public const META_AVATAR = 'kk_custom_avatar';

    /** The cropped avatar is always this square, in pixels. */
    public const SIZE = 256;

    /**
     * Avatar-only sizes, in pixels: the 80px display and its 2x
     * retina pair. These are generated only for avatar attachments
     * (see generateAvatarSizes()), never registered globally, so
     * a regular media upload never gets them.
     */
    public const AVATAR_SIZES = [80, 160];

    /** @var array<int, string> */
    public const DEFAULT_ROLES = ['administrator', 'author', 'editor', 'contributor'];

    public static function register(): void
    {
        add_filter('pre_get_avatar', [self::class, 'filterAvatar'], 10, 3);
        add_action('show_user_profile', [self::class, 'renderProfileAvatar']);
        // No capability here: the endpoints authorize inside the
        // handler, because an allowed user may change their own
        // avatar while only an admin may change another user's
        // (see authorizeAvatarChange).
        Ajax::add('kk_save_custom_avatar', [self::class, 'ajaxSave'], false, null);
        Ajax::add('kk_remove_custom_avatar', [self::class, 'ajaxRemove'], false, null);
        add_action('admin_post_kk_custom_avatar_settings', [self::class, 'saveSettings']);
        add_action('admin_post_kk_custom_avatar_roles', [self::class, 'saveRoles']);
    }

    public static function isEnabled(): bool
    {
        return (bool) get_option(self::OPTION_ENABLED, false);
    }

    /** @return array<int, string> */
    public static function allowedRoles(): array
    {
        $stored = get_option(self::OPTION_ROLES, false);

        if ($stored === false) {
            return self::DEFAULT_ROLES;
        }

        if (!is_array($stored)) {
            return self::DEFAULT_ROLES;
        }

        return array_values(array_filter(array_map('sanitize_key', $stored)));
    }

    /** Whether this user may have a custom avatar at all. */
    public static function userAllowed(int $userId): bool
    {
        $user = get_userdata($userId);

        if (!$user) {
            return false;
        }

        $allowed = self::allowedRoles();

        foreach ((array) $user->roles as $role) {
            if (in_array($role, $allowed, true)) {
                return true;
            }
        }

        return false;
    }

    /** The custom avatar URL for a user, or '' when none is set. */
    public static function avatarUrl(int $userId): string
    {
        $attachmentId = (int) get_user_meta($userId, self::META_AVATAR, true);

        if ($attachmentId <= 0) {
            return '';
        }

        $url = wp_get_attachment_image_url($attachmentId, 'full');

        return is_string($url) ? $url : '';
    }

    /** @return array<int, \WP_User> Users whose role may use a custom avatar. */
    public static function allowedUsers(): array
    {
        $roles = self::allowedRoles();

        if ($roles === []) {
            return [];
        }

        $query = new \WP_User_Query([
            'role__in' => $roles,
            'orderby' => 'display_name',
            'order' => 'ASC',
            'number' => 200,
        ]);

        return $query->get_results();
    }

    /**
     * Serve the custom avatar for a user, or return the filter's
     * input untouched so WordPress falls back to its built-in
     * avatar (Gravatar, else the site default). The override only
     * applies when custom avatars are on, the user may use one,
     * and one is actually set. The img carries a srcset so the
     * 80px display stays sharp on retina screens: the stored
     * file is 256px, and the attachment also carries the avatar
     * sizes (80px and 160px) plus the default thumbnail, so the
     * browser can pick the exact display size or its 2x pair
     * instead of upscaling the 80px one.
     *
     * @param string|null $avatar The incoming avatar HTML (null here).
     * @param mixed $idOrEmail User id, object, or email.
     * @param array<string, mixed> $args Avatar arguments.
     */
    public static function filterAvatar($avatar, $idOrEmail, array $args)
    {
        if (!self::isEnabled()) {
            return $avatar;
        }

        $userId = self::resolveUserId($idOrEmail);

        if ($userId <= 0 || !self::userAllowed($userId)) {
            return $avatar;
        }

        $attachmentId = (int) get_user_meta($userId, self::META_AVATAR, true);

        if ($attachmentId <= 0) {
            return $avatar;
        }

        $url = wp_get_attachment_image_url($attachmentId, 'full');

        if (!is_string($url) || $url === '') {
            return $avatar;
        }

        $size = isset($args['size']) ? max(1, (int) $args['size']) : 96;
        $size = min($size, self::SIZE);

        $srcset = wp_get_attachment_image_srcset($attachmentId, [$size, $size]);

        if (!is_string($srcset) || $srcset === '') {
            return sprintf(
                '<img alt="" src="%s" class="avatar avatar-%d photo" height="%d" width="%d" />',
                esc_url($url),
                $size,
                $size,
                $size
            );
        }

        $sizes = wp_get_attachment_image_sizes($attachmentId, [$size, $size]);

        return sprintf(
            '<img alt="" src="%s" srcset="%s" sizes="%s" class="avatar avatar-%d photo" height="%d" width="%d" />',
            esc_url($url),
            esc_attr($srcset),
            esc_attr(is_string($sizes) && $sizes !== '' ? $sizes : $size . 'px'),
            $size,
            $size,
            $size
        );
    }

    /**
     * Resolve a user id from whatever get_avatar() was handed: an
     * id, a user object, an email address, a comment, or a post.
     */
    private static function resolveUserId(mixed $idOrEmail): int
    {
        if (is_int($idOrEmail)) {
            return $idOrEmail;
        }

        if ($idOrEmail instanceof \WP_User) {
            return (int) $idOrEmail->ID;
        }

        if ($idOrEmail instanceof \WP_Comment) {
            return (int) $idOrEmail->user_id;
        }

        if ($idOrEmail instanceof \WP_Post) {
            return (int) $idOrEmail->post_author;
        }

        if (is_string($idOrEmail) && $idOrEmail !== '') {
            $user = get_user_by('email', $idOrEmail);

            return $user ? (int) $user->ID : 0;
        }

        return 0;
    }

    /**
     * Generate the avatar-only sizes for an attachment: an 80px
     * square and its 160px retina pair, hard-cropped from the
     * stored file, and record them in the attachment metadata so
     * wp_get_attachment_image_srcset() picks them up.
     *
     * These sizes are deliberately not registered with
     * add_image_size(): that would generate them for every new
     * media upload on the site. They exist only here, in the
     * avatar upload flow, so a regular image never gets them.
     * Safe to call again for an attachment that already has
     * them (the crops are regenerated in place).
     */
    public static function generateAvatarSizes(int $attachmentId): void
    {
        $file = get_attached_file($attachmentId);

        if (!is_string($file) || $file === '' || !file_exists($file)) {
            return;
        }

        require_once ABSPATH . 'wp-admin/includes/image.php';

        $metadata = wp_get_attachment_metadata($attachmentId);

        if (!is_array($metadata)) {
            $metadata = [];
        }

        if (!isset($metadata['sizes']) || !is_array($metadata['sizes'])) {
            $metadata['sizes'] = [];
        }

        foreach (self::AVATAR_SIZES as $size) {
            $resized = image_make_intermediate_size($file, $size, $size, true);

            if (is_array($resized)) {
                $metadata['sizes']['kk-avatar-' . $size] = $resized;
            }
        }

        wp_update_attachment_metadata($attachmentId, $metadata);
    }

    /**
     * Authorize an avatar save or remove for $userId: custom avatars
     * must be on, the target user must be allowed one, and the caller
     * must be an admin or the target user themselves. A non-admin
     * asking for another user is refused, never re-targeted.
     */
    private static function authorizeAvatarChange(int $userId): \WP_User
    {
        if (!self::isEnabled()) {
            throw new ApiException(Response::ERR_FORBIDDEN, __('Custom avatars are disabled.', 'koperasikita'), 403);
        }

        $user = get_userdata($userId);

        if (!$user) {
            throw new ApiException(Response::ERR_INVALID_REQUEST, __('Unknown user.', 'koperasikita'), 400);
        }

        if (!self::userAllowed($userId)) {
            throw new ApiException(Response::ERR_FORBIDDEN, __('This user cannot use a custom avatar.', 'koperasikita'), 403);
        }

        if (get_current_user_id() !== $userId && !current_user_can('install_plugins')) {
            throw new ApiException(Response::ERR_FORBIDDEN, __('You do not have permission to do that.', 'koperasikita'), 403);
        }

        return $user;
    }

    /**
     * Save the cropped avatar upload: the JS already cropped the
     * image to a 256x256 square and encoded it as WebP (PNG when
     * the browser cannot encode WebP), so this only validates,
     * stores the file as an attachment, and links it to the user.
     *
     * @return array<string, mixed>
     */
    public static function ajaxSave(): array
    {
        $userId = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;
        $user = self::authorizeAvatarChange($userId);

        if (!isset($_FILES['kk_avatar']) || !is_array($_FILES['kk_avatar']) || (int) $_FILES['kk_avatar']['error'] !== UPLOAD_ERR_OK) {
            throw new ApiException(Response::ERR_INVALID_REQUEST, __('No image was uploaded.', 'koperasikita'), 400);
        }

        // wp_handle_upload lives in wp-admin/includes/file.php,
        // which the AJAX endpoint does not load by itself.
        require_once ABSPATH . 'wp-admin/includes/file.php';

        // The crop already produced a small square image; only image
        // files are accepted, and the form field is not checked
        // because the upload comes from the AJAX endpoint, not a
        // posted form.
        $moved = \wp_handle_upload($_FILES['kk_avatar'], [
            'test_form' => false,
            'mimes' => [
                'webp' => 'image/webp',
                'png' => 'image/png',
                'jpg|jpeg' => 'image/jpeg',
                'gif' => 'image/gif',
            ],
        ]);

        if (isset($moved['error'])) {
            throw new ApiException(Response::ERR_INVALID_REQUEST, (string) $moved['error'], 400);
        }

        $attachmentId = wp_insert_attachment([
            'post_mime_type' => (string) $moved['type'],
            'post_title' => sprintf(
                /* translators: %s: User display name. */
                __('Custom avatar for %s', 'koperasikita'),
                $user->display_name
            ),
            'post_content' => '',
            'post_status' => 'inherit',
            'post_author' => get_current_user_id(),
        ], (string) $moved['file']);

        if (is_wp_error($attachmentId) || $attachmentId <= 0) {
            throw new ApiException(Response::ERR_INTERNAL, __('The avatar could not be saved.', 'koperasikita'), 500);
        }

        require_once ABSPATH . 'wp-admin/includes/image.php';

        $metadata = wp_generate_attachment_metadata((int) $attachmentId, (string) $moved['file']);
        wp_update_attachment_metadata((int) $attachmentId, $metadata);

        self::generateAvatarSizes((int) $attachmentId);

        update_user_meta($userId, self::META_AVATAR, (int) $attachmentId);

        return [
            'avatarUrl' => self::avatarUrl($userId),
            'attachmentId' => (int) $attachmentId,
        ];
    }

    /** Remove a user's custom avatar (the attachment itself stays). */
    public static function ajaxRemove(): array
    {
        $userId = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;
        self::authorizeAvatarChange($userId);

        delete_user_meta($userId, self::META_AVATAR);

        return ['removed' => true];
    }

    /** Save the "Enable custom avatars" toggle from the Setup page. */
    public static function saveSettings(): void
    {
        if (!current_user_can('install_plugins')) {
            wp_die(esc_html__('Sorry, you are not allowed to access this page.', 'koperasikita'));
        }

        check_admin_referer('kk_custom_avatar_settings');

        $enabled = isset($_POST['kk_custom_avatar_enabled']) && $_POST['kk_custom_avatar_enabled'] === '1';
        update_option(self::OPTION_ENABLED, $enabled);

        wp_safe_redirect(add_query_arg([
            'tab' => 'user-settings',
            'kk_setup_status' => 'avatar_settings_saved',
        ], Setup::pageUrl()));
        exit;
    }

    /** Save the role allowlist from the Advanced Settings section. */
    public static function saveRoles(): void
    {
        if (!current_user_can('install_plugins')) {
            wp_die(esc_html__('Sorry, you are not allowed to access this page.', 'koperasikita'));
        }

        check_admin_referer('kk_custom_avatar_roles');

        $roles = isset($_POST['kk_custom_avatar_roles']) && is_array($_POST['kk_custom_avatar_roles'])
            ? array_values(array_filter(array_map('sanitize_key', wp_unslash($_POST['kk_custom_avatar_roles']))))
            : [];

        // Only roles that exist on this site can be allowed.
        $roles = array_values(array_intersect($roles, array_keys(get_editable_roles())));
        update_option(self::OPTION_ROLES, $roles);

        wp_safe_redirect(add_query_arg([
            'tab' => 'user-settings',
            'kk_setup_status' => 'avatar_roles_saved',
        ], Setup::pageUrl()));
        exit;
    }

    /**
     * The Custom Avatars card on the User Settings tab: the enable
     * toggle, then (when enabled) the per-user avatar manager -
     * pick a user, upload a cropped image, or remove the current
     * one. The crop itself runs in the browser (admin.ts).
     */
    public static function renderSetupCard(): void
    {
        $enabled = self::isEnabled();

        echo '<section class="kk-setup-card" id="kk-custom-avatars">';
        echo '<h2 class="kk-setup-card-title">' . esc_html__('Custom Avatars', 'koperasikita') . '</h2>';
        echo '<div class="kk-setup-card-body">';
        echo '<p>' . esc_html__('Upload a custom avatar for an author. The image is cropped to a 256x256 square and saved as WebP in the browser before upload, so the stored file stays small.', 'koperasikita') . '</p>';

        echo '<form class="kk-setup-form" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="kk_custom_avatar_settings">';
        wp_nonce_field('kk_custom_avatar_settings');
        echo '<label><input type="checkbox" name="kk_custom_avatar_enabled" value="1"' . checked($enabled, true, false) . '> ' . esc_html__('Enable custom avatars', 'koperasikita') . '</label>';
        echo '<p><button class="button button-primary" type="submit">' . esc_html__('Save', 'koperasikita') . '</button></p>';
        echo '</form>';

        if ($enabled) {
            self::renderAvatarManager();
        }

        echo '</div></section>';
    }

    private static function renderAvatarManager(): void
    {
        $users = self::allowedUsers();
        $map = [];

        foreach ($users as $user) {
            $map[(string) $user->ID] = self::avatarUrl((int) $user->ID);
        }

        $firstUrl = $users !== [] ? self::avatarUrl((int) $users[0]->ID) : '';

        echo '<div data-kk-custom-avatar data-kk-avatars="' . esc_attr((string) wp_json_encode($map)) . '">';
        echo '<p><label for="kk-avatar-user">' . esc_html__('User', 'koperasikita') . '</label><br>';
        echo '<select id="kk-avatar-user" data-kk-avatar-user>';

        foreach ($users as $user) {
            $roles = array_map(static fn(string $role): string => translate_user_role($role), (array) $user->roles);
            echo '<option value="' . esc_attr((string) $user->ID) . '">' . esc_html($user->display_name . ' (' . implode(', ', $roles) . ')') . '</option>';
        }

        echo '</select></p>';
        self::renderAvatarManagerBody($firstUrl);
        echo '</div>';
    }

    /**
     * The preview, file picker and buttons shared by the Setup card
     * manager and the profile-page manager: the only difference is
     * how the user is picked (a select on the Setup card, the
     * current user id on the root for the profile page).
     */
    private static function renderAvatarManagerBody(string $avatarUrl): void
    {
        echo '<p class="kk-avatar-preview-wrap">';
        echo '<img data-kk-avatar-preview src="' . esc_url($avatarUrl) . '" alt="" width="128" height="128"' . ($avatarUrl === '' ? ' hidden' : '') . '>';
        echo '<span data-kk-avatar-none' . ($avatarUrl !== '' ? ' hidden' : '') . '>' . esc_html__('No custom avatar yet. Without one, WordPress shows its built-in avatar.', 'koperasikita') . '</span>';
        echo '</p>';
        echo '<p>';
        echo '<input class="kk-setup-file" type="file" data-kk-avatar-file accept="image/*">';
        echo '<button type="button" class="button button-primary" data-kk-avatar-upload>' . esc_html__('Upload avatar', 'koperasikita') . '</button> ';
        echo '<button type="button" class="button" data-kk-avatar-remove>' . esc_html__('Remove avatar', 'koperasikita') . '</button>';
        echo '</p>';
        echo '<p class="description">' . esc_html__('The image is cropped to a square and resized to 256x256 before upload.', 'koperasikita') . '</p>';
        echo '<p data-kk-avatar-status aria-live="polite"></p>';
    }

    /**
     * The avatar manager on the user's own profile page: the same
     * crop-and-upload flow as the Setup card, scoped to the current
     * user - no user picker, the id rides on the root. Only when
     * custom avatars are on and this user's role may use one.
     */
    public static function renderProfileAvatar(\WP_User $user): void
    {
        if (!self::isEnabled() || !self::userAllowed((int) $user->ID)) {
            return;
        }

        $url = self::avatarUrl((int) $user->ID);

        echo '<h2>' . esc_html__('Custom Avatar', 'koperasikita') . '</h2>';
        echo '<table class="form-table" role="presentation"><tr><th scope="row">' . esc_html__('Avatar', 'koperasikita') . '</th><td>';
        echo '<div data-kk-custom-avatar data-kk-avatar-user-id="' . esc_attr((string) $user->ID) . '">';
        self::renderAvatarManagerBody($url);
        echo '</div></td></tr></table>';
    }

    /**
     * The Advanced Settings section on the User Settings tab: which
     * roles may use a custom avatar. Defaults to administrator,
     * author, editor and contributor; subscriber is off by default.
     */
    public static function renderAdvancedRolesCard(): void
    {
        $allowed = self::allowedRoles();
        $roles = get_editable_roles();

        echo '<section class="kk-setup-card" id="kk-advanced-settings">';
        echo '<h2 class="kk-setup-card-title">' . esc_html__('Advanced Settings', 'koperasikita') . '</h2>';
        echo '<div class="kk-setup-card-body">';
        echo '<p>' . esc_html__('Choose which roles may use a custom avatar. Users with other roles keep the WordPress built-in avatar.', 'koperasikita') . '</p>';
        echo '<form class="kk-setup-form" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="kk_custom_avatar_roles">';
        wp_nonce_field('kk_custom_avatar_roles');

        echo '<p><label for="kk-custom-avatar-roles">' . esc_html__('Roles that may use a custom avatar', 'koperasikita') . '</label><br>';
        echo '<select id="kk-custom-avatar-roles" name="kk_custom_avatar_roles[]" multiple size="' . esc_attr((string) min(8, count($roles))) . '">';

        foreach ($roles as $slug => $role) {
            echo '<option value="' . esc_attr($slug) . '"' . selected(in_array($slug, $allowed, true), true, false) . '>' . esc_html(translate_user_role($role['name'])) . '</option>';
        }

        echo '</select></p>';
        echo '<p class="description">' . esc_html__('Hold Ctrl (Cmd on a Mac) to select more than one role.', 'koperasikita') . '</p>';

        echo '<p><button class="button button-primary" type="submit">' . esc_html__('Save', 'koperasikita') . '</button></p>';
        echo '</form>';
        echo '</div></section>';
    }
}

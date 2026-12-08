<?php
/**
 * ManscaleAI Avatar — local profile image per user (media library attachment).
 */

if (! defined('ABSPATH')) {
    exit;
}

class ManscaleAI_Avatar
{
    public const META_ATTACHMENT_ID = 'manscaleai_avatar_attachment_id';

    public static function init(): void
    {
        add_filter('get_avatar_url', array(__CLASS__, 'filter_avatar_url'), 10, 3);
        add_filter('pre_get_avatar_data', array(__CLASS__, 'filter_avatar_data'), 10, 2);

        add_action('show_user_profile', array(__CLASS__, 'render_profile_field'));
        add_action('edit_user_profile', array(__CLASS__, 'render_profile_field'));

        add_action('personal_options_update', array(__CLASS__, 'save_profile_field'));
        add_action('edit_user_profile_update', array(__CLASS__, 'save_profile_field'));

        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_media'));
    }

    /**
     * @param  string  $hook_suffix
     */
    public static function enqueue_media($hook_suffix): void
    {
        if (! in_array($hook_suffix, array('profile.php', 'user-edit.php'), true)) {
            return;
        }

        wp_enqueue_media();

        wp_enqueue_script(
            'manscaleai-avatar',
            MANSCALEAI_PLUGIN_URL . 'admin/js/avatar.js',
            array('jquery'),
            MANSCALEAI_VERSION,
            true
        );

        wp_localize_script('manscaleai-avatar', 'manscaleaiAvatarL10n', array(
            'title' => __('Choose profile photo', 'manscaleai-integration'),
            'button' => __('Use this image', 'manscaleai-integration'),
        ));
    }

    /**
     * @param  string  $url
     * @param  mixed  $id_or_email
     * @param  array<string, mixed>  $args
     */
    public static function filter_avatar_url($url, $id_or_email, $args): string
    {
        $custom = self::get_custom_avatar_url($id_or_email, $args);

        return $custom !== '' ? $custom : $url;
    }

    /**
     * @param  array<string, mixed>  $args
     * @param  mixed  $id_or_email
     * @return array<string, mixed>
     */
    public static function filter_avatar_data($args, $id_or_email): array
    {
        $custom = self::get_custom_avatar_url($id_or_email, $args);
        if ($custom !== '') {
            $args['url'] = $custom;
        }

        return $args;
    }

    /**
     * @param  mixed  $id_or_email
     * @param  array<string, mixed>  $args
     */
    private static function get_custom_avatar_url($id_or_email, array $args): string
    {
        $user_id = self::resolve_user_id($id_or_email);
        if ($user_id <= 0) {
            return '';
        }

        $attachment_id = (int) get_user_meta($user_id, self::META_ATTACHMENT_ID, true);
        if ($attachment_id <= 0) {
            return '';
        }

        if (get_post_type($attachment_id) !== 'attachment') {
            return '';
        }

        $mime = get_post_mime_type($attachment_id);
        if ($mime && strpos((string) $mime, 'image/') !== 0) {
            return '';
        }

        $size = isset($args['size']) ? (int) $args['size'] : 96;
        if ($size < 1) {
            $size = 96;
        }

        $src = wp_get_attachment_image_src($attachment_id, array($size, $size));

        return is_array($src) && ! empty($src[0]) ? (string) $src[0] : '';
    }

    /**
     * @param  mixed  $id_or_email
     */
    private static function resolve_user_id($id_or_email): int
    {
        if (is_numeric($id_or_email)) {
            return (int) $id_or_email;
        }

        if ($id_or_email instanceof WP_User) {
            return (int) $id_or_email->ID;
        }

        if (is_object($id_or_email) && isset($id_or_email->user_id)) {
            return (int) $id_or_email->user_id;
        }

        if (is_string($id_or_email) && is_email($id_or_email)) {
            $user = get_user_by('email', $id_or_email);

            return $user ? (int) $user->ID : 0;
        }

        return 0;
    }

    /**
     * @param  WP_User  $user
     */
    public static function render_profile_field($user): void
    {
        if (! $user instanceof WP_User) {
            return;
        }

        if (! current_user_can('edit_user', $user->ID)) {
            return;
        }

        $attachment_id = (int) get_user_meta($user->ID, self::META_ATTACHMENT_ID, true);
        $preview_url = '';
        if ($attachment_id > 0) {
            $src = wp_get_attachment_image_src($attachment_id, 'thumbnail');
            $preview_url = is_array($src) && ! empty($src[0]) ? (string) $src[0] : '';
        }

        wp_nonce_field('manscaleai_avatar_save', 'manscaleai_avatar_nonce');
        ?>
        <h2><?php esc_html_e('ManscaleAI profile photo', 'manscaleai-integration'); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row">
                    <label for="manscaleai_avatar_attachment_id"><?php esc_html_e('Local avatar', 'manscaleai-integration'); ?></label>
                </th>
                <td>
                    <input type="hidden" name="manscaleai_avatar_attachment_id" id="manscaleai_avatar_attachment_id" value="<?php echo esc_attr((string) $attachment_id); ?>" />
                    <div id="manscaleai-avatar-preview-wrap" style="margin-bottom:10px;">
                        <?php if ($preview_url !== '') : ?>
                            <img id="manscaleai-avatar-preview" src="<?php echo esc_url($preview_url); ?>" alt="" style="max-width:96px;height:auto;border-radius:4px;border:1px solid #c3c4c7;" />
                        <?php else : ?>
                            <img id="manscaleai-avatar-preview" src="" alt="" style="display:none;max-width:96px;height:auto;border-radius:4px;border:1px solid #c3c4c7;" />
                        <?php endif; ?>
                    </div>
                    <p>
                        <button type="button" class="button" id="manscaleai-avatar-select"><?php esc_html_e('Select image', 'manscaleai-integration'); ?></button>
                        <button type="button" class="button" id="manscaleai-avatar-remove" <?php echo $attachment_id > 0 ? '' : ' style="display:none;"'; ?>><?php esc_html_e('Remove', 'manscaleai-integration'); ?></button>
                    </p>
                    <p class="description"><?php esc_html_e('Shown instead of Gravatar on the site when a theme uses WordPress avatars.', 'manscaleai-integration'); ?></p>
                </td>
            </tr>
        </table>
        <?php
    }

    /**
     * @param  int  $user_id
     */
    public static function save_profile_field($user_id): void
    {
        $user_id = (int) $user_id;
        if ($user_id <= 0) {
            return;
        }

        if (! current_user_can('edit_user', $user_id)) {
            return;
        }

        if (! isset($_POST['manscaleai_avatar_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['manscaleai_avatar_nonce'])), 'manscaleai_avatar_save')) {
            return;
        }

        $raw = isset($_POST['manscaleai_avatar_attachment_id']) ? sanitize_text_field(wp_unslash($_POST['manscaleai_avatar_attachment_id'])) : '0';
        $attachment_id = (int) $raw;

        if ($attachment_id <= 0) {
            delete_user_meta($user_id, self::META_ATTACHMENT_ID);

            return;
        }

        if (get_post_type($attachment_id) !== 'attachment') {
            return;
        }

        $mime = get_post_mime_type($attachment_id);
        if ($mime && strpos((string) $mime, 'image/') !== 0) {
            return;
        }

        update_user_meta($user_id, self::META_ATTACHMENT_ID, $attachment_id);
    }
}

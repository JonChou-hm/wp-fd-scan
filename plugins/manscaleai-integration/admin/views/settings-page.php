<?php
/**
 * ManscaleAI Settings Page Template
 */

if (!defined('ABSPATH')) {
    exit;
}

$manscaleai_api_keys = ManscaleAI_Auth::get_api_keys();
$manscaleai_current_key = ! empty($manscaleai_api_keys) ? array_key_first($manscaleai_api_keys) : null;

$manscaleai_newly_generated_key = null;
if (isset($_GET['generated']) && isset($_GET['key']) && isset($_GET['_wpnonce'])) {
    if (wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'manscaleai_key_generated')) {
        $manscaleai_newly_generated_key = sanitize_text_field(wp_unslash($_GET['key']));
    }
}

$manscaleai_author_pool = get_option(ManscaleAI_Authors::OPTION_POOL, array());
if (! is_array($manscaleai_author_pool)) {
    $manscaleai_author_pool = array();
}
$manscaleai_author_pool = array_map('intval', $manscaleai_author_pool);

$manscaleai_publish_users = get_users(array(
    'orderby' => 'display_name',
    'order' => 'ASC',
    'number' => 500,
));
$manscaleai_publish_users = array_values(array_filter(
    is_array($manscaleai_publish_users) ? $manscaleai_publish_users : array(),
    static function ($manscaleai_user) {
        return $manscaleai_user instanceof WP_User && user_can($manscaleai_user, 'publish_posts');
    }
));
?>

<div class="wrap">
    <h1><?php echo esc_html(get_admin_page_title()); ?></h1>

    <?php if (isset($_GET['authors_saved']) && $_GET['authors_saved'] === '1') : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
        <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Article authors saved.', 'manscaleai-integration'); ?></p></div>
    <?php endif; ?>

    <div class="manscaleai-card">
        <h2 style="margin-top: 0;"><?php esc_html_e('Connect to ManscaleAI', 'manscaleai-integration'); ?></h2>
        <p style="color: #666; margin-bottom: 20px;"><?php esc_html_e('Generate an API key to connect your WordPress site with ManscaleAI.', 'manscaleai-integration'); ?></p>

        <?php if ($manscaleai_newly_generated_key || $manscaleai_current_key): ?>
            <?php
            $manscaleai_display_key = $manscaleai_newly_generated_key ?: $manscaleai_current_key;
            $manscaleai_masked_key = substr($manscaleai_display_key, 0, 10) . str_repeat('*', 20) . substr($manscaleai_display_key, -10);
            ?>

            <div style="margin-bottom: 20px;">
                <label style="display: block; font-weight: 600; margin-bottom: 5px; font-size: 13px;"><?php esc_html_e('Website URL', 'manscaleai-integration'); ?></label>
                <div class="manscaleai-api-key-box" style="position: relative; background: #f9f9f9; padding-right: 80px;">
                    <code id="manscaleai-site-url" style="user-select: all; font-size: 13px;"><?php echo esc_html(get_site_url()); ?></code>
                    <div style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%);">
                        <button
                            type="button"
                            class="button button-small"
                            onclick="copyToClipboard('<?php echo esc_js(get_site_url()); ?>')"
                            style="line-height: 1; padding: 4px 8px; height: auto;"
                        >
                            <span class="dashicons dashicons-clipboard" style="vertical-align: middle; line-height: 1; font-size: 16px;"></span>
                            <span style="vertical-align: middle; font-size: 12px;"><?php esc_html_e('Copy', 'manscaleai-integration'); ?></span>
                        </button>
                    </div>
                </div>
                <p style="margin: 5px 0 0 0; font-size: 12px; color: #666;">
                    <?php esc_html_e('Use this URL when connecting to ManscaleAI', 'manscaleai-integration'); ?>
                </p>
            </div>

            <label style="display: block; font-weight: 600; margin-bottom: 5px; font-size: 13px;"><?php esc_html_e('API Key', 'manscaleai-integration'); ?></label>
            <div class="manscaleai-api-key-box" style="position: relative; background: #f9f9f9; padding-right: 140px;">
                <code id="manscaleai-key" style="user-select: all; font-size: 13px;" data-full="<?php echo esc_attr($manscaleai_display_key); ?>" data-masked="<?php echo esc_attr($manscaleai_masked_key); ?>"><?php echo esc_html($manscaleai_masked_key); ?></code>
                <div style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); display: flex; gap: 5px; align-items: center;">
                    <button
                        type="button"
                        class="button button-small"
                        onclick="toggleKeyVisibility()"
                        id="toggle-key-btn"
                        style="line-height: 1; padding: 4px 8px; height: auto;"
                    >
                        <span class="dashicons dashicons-visibility" style="vertical-align: middle; line-height: 1; font-size: 16px;"></span>
                        <span style="vertical-align: middle; font-size: 12px;"><?php esc_html_e('Show', 'manscaleai-integration'); ?></span>
                    </button>
                    <button
                        type="button"
                        class="button button-small"
                        onclick="copyToClipboard('<?php echo esc_js($manscaleai_display_key); ?>')"
                        style="line-height: 1; padding: 4px 8px; height: auto;"
                    >
                        <span class="dashicons dashicons-clipboard" style="vertical-align: middle; line-height: 1; font-size: 16px;"></span>
                        <span style="vertical-align: middle; font-size: 12px;"><?php esc_html_e('Copy', 'manscaleai-integration'); ?></span>
                    </button>
                </div>
            </div>

            <p style="margin: 5px 0 20px 0; font-size: 12px; color: #666;">
                <?php
                printf(
                    /* translators: %s: URL to ManscaleAI settings */
                    esc_html__('Paste this key in %s', 'manscaleai-integration'),
                    '<a href="https://manscale.ai/settings/integrations/wordpress" target="_blank" style="color: #2271b1;">' . esc_html__('ManscaleAI Settings', 'manscaleai-integration') . '</a>'
                );
                ?>
            </p>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('manscaleai_generate_key'); ?>
                <input type="hidden" name="action" value="manscaleai_generate_key">
                <?php submit_button(esc_html__('Regenerate Key', 'manscaleai-integration'), 'secondary', 'submit', false, ['onclick' => "return confirm('" . esc_js(__('Generate a new key? This will revoke the current one.', 'manscaleai-integration')) . "');"]); ?>
            </form>

        <?php else: ?>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('manscaleai_generate_key'); ?>
                <input type="hidden" name="action" value="manscaleai_generate_key">
                <?php submit_button(esc_html__('Generate API Key', 'manscaleai-integration'), 'primary', 'submit', false); ?>
            </form>
        <?php endif; ?>
    </div>

    <div class="manscaleai-card">
        <h2 style="margin-top: 0;"><?php esc_html_e('Article authors (ManscaleAI)', 'manscaleai-integration'); ?></h2>
        <p style="color: #666; margin-bottom: 16px;">
            <?php esc_html_e('Tick the WordPress users who may be randomly assigned as the post author when ManscaleAI publishes a new article.', 'manscaleai-integration'); ?>
        </p>
        <p style="color: #666; margin-bottom: 16px; font-size: 12px;">
            <?php esc_html_e('If none are selected, the first administrator account will be used. Updating an existing post from ManscaleAI does not change the author.', 'manscaleai-integration'); ?>
        </p>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php wp_nonce_field('manscaleai_author_pool'); ?>
            <input type="hidden" name="action" value="manscaleai_save_author_pool">

            <?php if (! empty($manscaleai_publish_users)) : ?>
                <p style="font-weight: 600; margin: 0 0 10px; font-size: 13px;">
                    <?php esc_html_e('Author pool', 'manscaleai-integration'); ?>
                </p>
                <fieldset style="border: 1px solid #c3c4c7; border-radius: 4px; padding: 12px 16px; margin: 0; max-width: 520px; max-height: 320px; overflow-y: auto; background: #fcfcfc;">
                    <legend class="screen-reader-text"><?php esc_html_e('Author pool', 'manscaleai-integration'); ?></legend>
                    <ul style="margin: 0; padding: 0; list-style: none;">
                        <?php foreach ($manscaleai_publish_users as $manscaleai_user) : ?>
                            <?php
                            if (! ($manscaleai_user instanceof WP_User)) {
                                continue;
                            }
                            $manscaleai_user_id = (int) $manscaleai_user->ID;
                            $manscaleai_cb_id = 'manscaleai-author-' . $manscaleai_user_id;
                            ?>
                            <li style="margin: 0 0 10px;">
                                <label for="<?php echo esc_attr($manscaleai_cb_id); ?>" style="display: flex; align-items: flex-start; gap: 8px; cursor: pointer;">
                                    <input
                                        type="checkbox"
                                        name="manscaleai_author_pool[]"
                                        id="<?php echo esc_attr($manscaleai_cb_id); ?>"
                                        value="<?php echo esc_attr((string) $manscaleai_user_id); ?>"
                                        <?php checked(in_array($manscaleai_user_id, $manscaleai_author_pool, true)); ?>
                                    />
                                    <span><?php echo esc_html($manscaleai_user->display_name . ' (' . $manscaleai_user->user_login . ')'); ?></span>
                                </label>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </fieldset>
            <?php endif; ?>

            <?php if (empty($manscaleai_publish_users)) : ?>
                <p style="color: #b32d2e; margin-top: 12px;"><?php esc_html_e('No users with publishing capability were found.', 'manscaleai-integration'); ?></p>
            <?php endif; ?>

            <p style="margin-top: 16px;">
                <?php submit_button(esc_html__('Save author pool', 'manscaleai-integration'), 'primary', 'submit', false); ?>
            </p>
        </form>
    </div>
</div>

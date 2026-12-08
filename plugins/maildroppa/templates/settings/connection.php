<?php
/** @var \Maildroppa\Plugin\Settings $settings */
if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included admin-template variables are scoped to the render method.

?>
<div class="maildroppa-narrow" data-maildroppa-page="profile">
    <?php settings_errors(); ?>

    <div class="maildroppa-box maildroppa-connection">
        <div class="maildroppa-box__header">
            <h2 class="maildroppa-box__title"><?php echo esc_html__('Maildroppa account', 'maildroppa'); ?></h2>
            <span class="maildroppa-connection__status">
                <span class="maildroppa-status-dot is-success" aria-hidden="true"></span>
                <?php echo esc_html__('Connected', 'maildroppa'); ?>
            </span>
        </div>

        <div class="maildroppa-box__body" data-account-profile aria-live="polite"></div>
        <?php $connection = get_option('maildroppa_connected_account', []); ?>
        <?php if (($connection['identity'] ?? '') === $settings->account_identity() && ! empty($connection['connectedAt'])) : ?>
            <p class="maildroppa-box__body"><?php echo esc_html__('Connected since', 'maildroppa'); ?>: <?php echo esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), strtotime($connection['connectedAt']))); ?></p>
        <?php endif; ?>
        <dl class="maildroppa-box__body maildroppa-connection__rows">
            <dt><?php echo esc_html__('API key', 'maildroppa'); ?></dt>
            <dd>
                <div class="maildroppa-connection__key">
                    <code class="maildroppa-connection__masked-key"><?php echo esc_html(str_replace('*', '•', $settings->masked_api_key())); ?></code>
                    <button type="button" class="button" id="maildroppa-replace-api-key"><?php echo esc_html__('Replace key', 'maildroppa'); ?></button>
                </div>

                <form method="post" action="options.php" class="maildroppa-profile-form" hidden>
                    <?php settings_fields('maildroppa_settings_group'); ?>
                    <input
                        type="hidden"
                        id="maildroppa_api_key_touched"
                        name="<?php echo esc_attr(\Maildroppa\Plugin\Settings::OPTION_KEY); ?>[api_key_touched]"
                        value="0"
                    />
                    <label class="screen-reader-text" for="maildroppa_api_key"><?php echo esc_html__('New API key', 'maildroppa'); ?></label>
                    <div class="maildroppa-key-entry">
                        <?php
                        $apiKeyPlaceholder = __('Paste your new API key', 'maildroppa');
                        include MAILDROPPA_PLUGIN_DIR . 'templates/partials/api-key-input.php';
                        ?>
                        <button type="submit" class="button button-primary"><?php echo esc_html__('Save key', 'maildroppa'); ?></button>
                        <button type="button" class="button-link" id="maildroppa-replace-api-key-cancel"><?php echo esc_html__('Cancel', 'maildroppa'); ?></button>
                    </div>
                    <p class="description"><?php echo esc_html__('The new key is checked with Maildroppa before it replaces the current one.', 'maildroppa'); ?></p>
                    <div id="maildroppa-profile-api-key-result" class="maildroppa-result" aria-live="polite"></div>
                </form>
            </dd>

            <dt><?php echo esc_html__('Connection', 'maildroppa'); ?></dt>
            <dd>
                <button type="button" class="button" id="maildroppa-connection-test-btn"><?php echo esc_html__('Test connection', 'maildroppa'); ?></button>
                <div id="maildroppa-connection-test-result" class="maildroppa-result" aria-live="polite"></div>
            </dd>
        </dl>

        <div class="maildroppa-box__footer maildroppa-box__footer--split">
            <span class="maildroppa-connection__note"><?php echo esc_html__('Your key is stored securely and never shown on your website.', 'maildroppa'); ?></span>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="maildroppa_disconnect" />
                <?php wp_nonce_field('maildroppa_reset_api_key', 'maildroppa_disconnect_nonce'); ?>
                <button type="submit" class="button-link maildroppa-danger-link" id="maildroppa_reset_api_key"><?php echo esc_html__('Disconnect', 'maildroppa'); ?></button>
            </form>
        </div>
    </div>
    <div id="maildroppa-disconnect-result" class="maildroppa-result" aria-live="polite"></div>
</div>

<?php
/** @var \Maildroppa\Plugin\Settings $settings */
if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included admin-template variables are scoped to the render method.

$encryptionKeyIsValid = \Maildroppa\Plugin\Settings::encryption_key_is_valid();
$appUrl = $settings->get_app_base_url();
?>
<div class="wrap maildroppa-admin-wrap maildroppa-setup" data-maildroppa-page="profile">
    <hr class="wp-header-end" />
    <?php settings_errors(); ?>
    <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only success flag after a verified redirect. ?>
    <?php if (isset($_GET['maildroppa_api_key_reset']) && is_string($_GET['maildroppa_api_key_reset']) && sanitize_text_field(wp_unslash((string) $_GET['maildroppa_api_key_reset'])) === '1') : ?>
        <div class="notice notice-info is-dismissible">
            <p><?php echo esc_html__('Maildroppa is disconnected. Paste an API key to connect again.', 'maildroppa'); ?></p>
        </div>
    <?php endif; ?>

    <div class="maildroppa-box maildroppa-setup__box">
        <h1 class="maildroppa-setup__title"><?php echo esc_html__('Connect your Maildroppa account', 'maildroppa'); ?></h1>
        <p class="maildroppa-setup__intro"><?php echo esc_html__('Paste your API key to link this website with Maildroppa. You only need to do this once.', 'maildroppa'); ?></p>

        <?php if (! $encryptionKeyIsValid) : ?>
            <div class="maildroppa-callout is-error maildroppa-setup__recovery">
                <div>
                    <h2 class="maildroppa-setup__recovery-title"><?php echo esc_html__('Restore the Maildroppa connection', 'maildroppa'); ?></h2>
                    <p><?php echo esc_html__('The local encryption key is missing or damaged. Your forms, queued events and encrypted credentials have been preserved. Restore the original key from a backup to recover existing credentials.', 'maildroppa'); ?></p>
                    <p><?php echo esc_html__('If no account webhooks depend on the key, you can explicitly reset it and then enter your Maildroppa API key again. Existing account ownership remains unchanged.', 'maildroppa'); ?></p>
                    <p><label><input type="checkbox" id="maildroppa-encryption-reset-confirmed" /> <?php echo esc_html__('I understand that resetting encryption removes the stored API key from this WordPress site.', 'maildroppa'); ?></label></p>
                    <p><button type="button" class="button" id="maildroppa-encryption-reset"><?php echo esc_html__('Reset damaged encryption', 'maildroppa'); ?></button></p>
                    <div id="maildroppa-encryption-reset-result" role="status" aria-live="polite"></div>
                </div>
            </div>
        <?php elseif ($settings->masked_api_key() !== '') : ?>
            <div class="maildroppa-callout is-warning maildroppa-setup__notice">
                <p><?php echo esc_html__('The stored API key has not been validated for the current Maildroppa API environment. Paste the key again to unlock the plugin.', 'maildroppa'); ?></p>
            </div>
        <?php endif; ?>

        <form method="post" action="options.php" class="maildroppa-profile-form">
            <?php settings_fields('maildroppa_settings_group'); ?>
            <input
                type="hidden"
                id="maildroppa_api_key_touched"
                name="<?php echo esc_attr(\Maildroppa\Plugin\Settings::OPTION_KEY); ?>[api_key_touched]"
                value="0"
            />
            <label class="maildroppa-setup__label" for="maildroppa_api_key"><?php echo esc_html__('API key', 'maildroppa'); ?></label>
            <div class="maildroppa-key-entry">
                <?php
                $apiKeyPlaceholder = __('Paste your API key', 'maildroppa');
                include MAILDROPPA_PLUGIN_DIR . 'templates/partials/api-key-input.php';
                ?>
                <button type="submit" class="button button-primary"><?php echo esc_html__('Connect', 'maildroppa'); ?></button>
            </div>
            <div id="maildroppa-profile-api-key-result" class="maildroppa-result" aria-live="polite"></div>
        </form>

        <div class="maildroppa-setup__hint">
            <strong><?php echo esc_html__('Where do I find my API key?', 'maildroppa'); ?></strong>
            <?php echo esc_html__('In Maildroppa, open Settings › Developers › API key and copy your key.', 'maildroppa'); ?>
            <a class="maildroppa-external-link" href="<?php echo esc_url($appUrl . '/settings/developers/api-key'); ?>" target="_blank" rel="noopener noreferrer">
                <?php echo esc_html__('Open Maildroppa', 'maildroppa'); ?>
                <span class="screen-reader-text"><?php echo esc_html__('(opens in a new tab)', 'maildroppa'); ?></span>
            </a>
        </div>

        <p class="maildroppa-setup__footer">
            <?php echo esc_html__('No account yet?', 'maildroppa'); ?>
            <a href="<?php echo esc_url($appUrl . '/sign-up'); ?>" target="_blank" rel="noopener noreferrer">
                <?php echo esc_html__('Create a free account', 'maildroppa'); ?>
                <span class="screen-reader-text"><?php echo esc_html__('(opens in a new tab)', 'maildroppa'); ?></span>
            </a>
        </p>
    </div>

    <?php if ($settings->has_account_data()) : ?>
        <details class="maildroppa-box maildroppa-setup__previous-account">
            <summary class="maildroppa-box__header">
                <h2 class="maildroppa-box__title"><?php echo esc_html__('Data of the previous Maildroppa account', 'maildroppa'); ?></h2>
            </summary>
            <div class="maildroppa-box__body">
                <p><?php echo esc_html__('This site still has theme-styled forms, global form placements, queued WordPress events or webhook settings of the previously connected Maildroppa account, so a different account cannot be connected yet. Reconnect the previous account to clean up properly. If you no longer have access to it, you can remove this data locally.', 'maildroppa'); ?></p>
                <p class="description"><?php echo esc_html__('Webhook subscriptions are only removed from this site, not revoked in Maildroppa. Delete them in the Maildroppa app to stop delivery attempts.', 'maildroppa'); ?></p>
                <?php $localDataCounts = $settings->local_account_data_counts(); ?>
                <dl class="maildroppa-local-data-counts">
                    <dt><?php echo esc_html__('Theme-styled forms', 'maildroppa'); ?></dt><dd><?php echo esc_html(number_format_i18n($localDataCounts['nativeForms'])); ?></dd>
                    <dt><?php echo esc_html__('Maildroppa forms', 'maildroppa'); ?></dt><dd><?php echo esc_html(number_format_i18n($localDataCounts['globalForms'])); ?></dd>
                    <dt><?php echo esc_html__('Display rules', 'maildroppa'); ?></dt><dd><?php echo esc_html(number_format_i18n($localDataCounts['displayRules'])); ?></dd>
                    <dt>Contact Form 7 / WPForms</dt><dd><?php echo esc_html(number_format_i18n($localDataCounts['contactForms'])); ?></dd>
                    <dt><?php echo esc_html__('Maildroppa WordPress event deliveries', 'maildroppa'); ?></dt><dd><?php echo esc_html(number_format_i18n($localDataCounts['deliveries'])); ?></dd>
                    <dt><?php echo esc_html__('Maildroppa events', 'maildroppa'); ?></dt><dd><?php echo esc_html(number_format_i18n($localDataCounts['webhooks'])); ?></dd>
                </dl>
                <p><label><input type="checkbox" id="maildroppa-local-data-reset-confirmed" /> <?php echo esc_html__('I understand that queued events, theme-styled forms, global placements, display rules, Contact Form 7 and WPForms signup settings and webhook settings are permanently removed from this site.', 'maildroppa'); ?></label></p>
                <button type="button" class="button" id="maildroppa-local-data-reset"><?php echo esc_html__('Remove previous account data', 'maildroppa'); ?></button>
                <div id="maildroppa-local-data-reset-result" role="status" aria-live="polite"></div>
            </div>
        </details>
    <?php endif; ?>
</div>

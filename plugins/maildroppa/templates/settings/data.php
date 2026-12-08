<?php
/**
 * @var \Maildroppa\Plugin\Settings $settings
 * @var \Maildroppa\Plugin\Account_Webhook_Subscriptions $accountWebhookSubscriptions
 * @var int $accountWebhookReconciliationCount
 */
if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included admin-template variables are scoped to the render method.

$removeDataOnUninstall = $settings->remove_data_on_uninstall();
$webhooksBlockCleanup = $accountWebhookSubscriptions->enabled_events() !== [] || $accountWebhookReconciliationCount > 0;
?>
<div class="maildroppa-narrow" data-maildroppa-page="settings-data">
    <?php settings_errors(); ?>

    <form method="post" action="options.php" class="maildroppa-box maildroppa-uninstall-form">
        <?php settings_fields('maildroppa_uninstall_group'); ?>
        <div class="maildroppa-box__header">
            <div class="maildroppa-settings-heading">
                <h2 class="maildroppa-box__title"><?php echo esc_html__('When you delete the plugin', 'maildroppa'); ?></h2>
                <p class="maildroppa-box__intro"><?php echo esc_html__('Deactivating never deletes anything. This only applies when you delete Maildroppa from the Plugins page.', 'maildroppa'); ?></p>
            </div>
        </div>

        <div class="maildroppa-box__body">
            <fieldset class="maildroppa-choice-cards">
                <legend class="screen-reader-text"><?php echo esc_html__('Plugin data on uninstall', 'maildroppa'); ?></legend>
                <label class="maildroppa-choice-card">
                    <input
                        type="radio"
                        name="<?php echo esc_attr(\Maildroppa\Plugin\Settings::UNINSTALL_CLEANUP_OPTION); ?>"
                        value="0"
                        <?php checked(! $removeDataOnUninstall); ?>
                    />
                    <span>
                        <span class="maildroppa-choice-card__title"><?php echo esc_html__('Keep my settings', 'maildroppa'); ?></span>
                        <span class="maildroppa-choice-card__text"><?php echo esc_html__('Recommended. If you reinstall Maildroppa, everything is still set up.', 'maildroppa'); ?></span>
                    </span>
                </label>
                <label class="maildroppa-choice-card">
                    <input
                        type="radio"
                        name="<?php echo esc_attr(\Maildroppa\Plugin\Settings::UNINSTALL_CLEANUP_OPTION); ?>"
                        value="1"
                        <?php checked($removeDataOnUninstall); ?>
                    />
                    <span>
                        <span class="maildroppa-choice-card__title"><?php echo esc_html__('Delete everything', 'maildroppa'); ?></span>
                        <span class="maildroppa-choice-card__text"><?php echo esc_html__('Removes all Maildroppa settings, queued events, webhook history, caches and database tables from WordPress when you delete the plugin. Your Maildroppa account is not affected.', 'maildroppa'); ?></span>
                    </span>
                </label>
            </fieldset>

            <?php if ($webhooksBlockCleanup) : ?>
                <div class="maildroppa-callout is-warning maildroppa-uninstall-form__notice">
                    <p>
                        <?php echo esc_html__('To delete everything, first turn off all events under Developers and finish any pending webhook repair, so Maildroppa stops sending events to this site.', 'maildroppa'); ?>
                        <a href="<?php echo esc_url(\Maildroppa\Plugin\Admin::settings_tab_url('developers')); ?>"><?php echo esc_html__('Go to Developers', 'maildroppa'); ?></a>
                    </p>
                </div>
            <?php endif; ?>
        </div>

        <div class="maildroppa-box__footer">
            <?php submit_button(__('Save changes', 'maildroppa'), 'primary', 'submit', false); ?>
        </div>
    </form>
</div>

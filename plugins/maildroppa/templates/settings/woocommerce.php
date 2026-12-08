<?php

if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included admin-template variables are scoped to the render method.
$shopConnection = new \Maildroppa\Plugin\WooCommerce_Connection($settings);
$shopStatus = $shopConnection->status();
$signupConfiguration = get_option(\Maildroppa\Plugin\WooCommerce_Signups::OPTION_KEY, []);
$shopMessages = [
    'WOOCOMMERCE_INACTIVE' => __('Activate WooCommerce and connect Maildroppa before pairing the shop.', 'maildroppa'),
    'NOT_CONNECTED' => __('Connect your shop in the Maildroppa app, then paste its pairing code here.', 'maildroppa'),
    'PAIRING_PENDING' => __('A one-time pairing is open. The plugin is not connected until a signed status is received.', 'maildroppa'),
    'CONNECTED' => __('The plugin is connected and has reported a successful status.', 'maildroppa'),
    'UNREACHABLE' => __('The plugin\'s latest concrete status is unreachable. The connection was not removed automatically.', 'maildroppa'),
    'UPDATE_REQUIRED' => __('Plugin-dependent functions are blocked until the approved update is installed. Native order imports keep working.', 'maildroppa'),
    'PLUGIN_SITE_CHANGED' => __('The shop address or environment has changed. Confirm the move by disconnecting the plugin and pairing it again; leave clones deactivated.', 'maildroppa'),
    'DISCONNECTING' => __('Checkout signup is disabled. Confirmation of the shop revocation is still pending.', 'maildroppa'),
];
$noticeKey = 'maildroppa_woocommerce_notice_' . get_current_user_id();
$notice = get_transient($noticeKey);
delete_transient($noticeKey);
$topicsResult = $settings->has_valid_api_key() && \Maildroppa\Plugin\WooCommerce_Connection::available()
    ? (new \Maildroppa\Plugin\Api_Client($settings))->get_topics() : ['ok' => false, 'data' => null];
?>
<div class="maildroppa-settings-section" id="maildroppa-woocommerce">
    <h2><?php echo esc_html__('WooCommerce', 'maildroppa'); ?></h2>
    <?php if (is_string($notice) && $notice !== '') : ?>
        <div class="notice notice-error"><p><?php echo esc_html($notice); ?></p></div>
    <?php endif; ?>
    <p data-shop-status><?php echo esc_html($shopMessages[$shopStatus['state']]); ?></p>
    <?php if ($shopStatus['lastAcceptedAtUtc'] !== '') : ?>
        <p><?php echo esc_html__('Last successful status', 'maildroppa'); ?> <time><?php echo esc_html($shopStatus['lastAcceptedAtUtc']); ?></time></p>
    <?php endif; ?>
    <?php if (\Maildroppa\Plugin\WooCommerce_Connection::available() && $settings->has_valid_api_key()) : ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="maildroppa_woocommerce">
            <input type="hidden" name="operation" value="pair">
            <?php wp_nonce_field('maildroppa_woocommerce'); ?>
            <p><label for="maildroppa-pairing-code"><?php echo esc_html__('Pairing code from Maildroppa', 'maildroppa'); ?></label></p>
            <p><input id="maildroppa-pairing-code" name="pairing_code" type="password" autocomplete="off" required class="regular-text">
            <button class="button button-primary"><?php echo esc_html__('Pair plugin', 'maildroppa'); ?></button></p>
        </form>
        <?php if ($shopStatus['state'] !== 'NOT_CONNECTED') : ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="maildroppa_woocommerce">
                <?php wp_nonce_field('maildroppa_woocommerce'); ?>
                <button class="button" name="operation" value="refresh"><?php echo esc_html__('Refresh status', 'maildroppa'); ?></button>
                <button class="button" name="operation" value="disconnect"><?php echo esc_html__('Disconnect plugin', 'maildroppa'); ?></button>
            </form>
        <?php endif; ?>
        <hr>
        <?php $checkoutDelivery = (new \Maildroppa\Plugin\WooCommerce_Checkouts($shopConnection))->delivery_status(); ?>
        <div data-checkout-delivery>
            <h3><?php echo esc_html__('Checkout updates', 'maildroppa'); ?></h3>
            <p><?php
                /* translators: %d: Number of checkout updates not yet accepted by Maildroppa. */
                echo esc_html(sprintf(__('Pending checkout updates: %d', 'maildroppa'), $checkoutDelivery['pendingCount']));
            ?></p>
            <p><?php
                /* translators: %d: Number of pending checkout updates with no scheduled WordPress job. */
                echo esc_html(sprintf(__('Without a scheduled job: %d', 'maildroppa'), $checkoutDelivery['unscheduledCount']));
            ?></p>
            <?php if ($checkoutDelivery['nextRunAt'] > 0) : ?>
                <p <?php if ($checkoutDelivery['nextRunAt'] <= time()) { echo 'data-checkout-job-due'; } ?>><?php
                    /* translators: %s: Scheduled checkout job time in UTC. */
                    echo esc_html(sprintf(__('Scheduled checkout job: %s', 'maildroppa'), gmdate('c', $checkoutDelivery['nextRunAt'])));
                ?></p>
            <?php endif; ?>
            <?php if ($checkoutDelivery['lastDeliveryAt'] > 0) : ?>
                <p data-checkout-last-delivery><?php
                    /* translators: %s: Last accepted checkout transfer time in UTC. */
                    echo esc_html(sprintf(__('Last successful checkout transfer: %s', 'maildroppa'), gmdate('c', $checkoutDelivery['lastDeliveryAt'])));
                ?></p>
            <?php endif; ?>
            <?php if ($checkoutDelivery['pendingCount'] > 0) : ?>
                <p><?php
                    /* translators: %s: WordPress cron task name to give to the hosting provider. */
                    echo esc_html(sprintf(__('Ask your hosting provider to run WordPress cron regularly and check the %s task and your shop connection. Then refresh this page to verify progress.', 'maildroppa'), \Maildroppa\Plugin\WooCommerce_Checkouts::CRON_HOOK));
                ?></p>
            <?php endif; ?>
        </div>
        <hr>
        <h3><?php echo esc_html__('Newsletter signup', 'maildroppa'); ?></h3>
        <p><?php echo esc_html__('Customers can choose an optional, initially unchecked newsletter checkbox. Maildroppa processes the signup through its central double opt-in flow after the checkout is submitted. Purchasing alone never enrolls a customer.', 'maildroppa'); ?></p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="maildroppa_woocommerce">
            <input type="hidden" name="operation" value="signup">
            <?php wp_nonce_field('maildroppa_woocommerce'); ?>
            <p><label><input type="checkbox" name="newsletter_enabled" value="1" <?php checked($signupConfiguration !== []); ?> <?php disabled(! $shopConnection->ready() && $signupConfiguration === []); ?>> <?php echo esc_html__('Enable newsletter signup', 'maildroppa'); ?></label></p>
            <p><label for="maildroppa-checkout-consent"><?php echo esc_html__('Consent text', 'maildroppa'); ?></label></p>
            <textarea id="maildroppa-checkout-consent" name="consent" rows="3" class="large-text"><?php echo esc_textarea($signupConfiguration['consent'] ?? ''); ?></textarea>
            <fieldset><legend><?php echo esc_html__('Subscription topics', 'maildroppa'); ?></legend>
                <?php foreach ($topicsResult['data']['topics'] ?? [] as $topic) : ?>
                    <?php if ($topic['status'] !== 'ACTIVE') { continue; } ?>
                    <p><label><input type="checkbox" name="topics[]" value="<?php echo esc_attr($topic['id']); ?>" <?php checked(in_array($topic['id'], array_column($signupConfiguration['topics'] ?? [], 'id'), true)); ?>> <?php echo esc_html($topic['label']); ?></label></p>
                <?php endforeach; ?>
                <?php if (! $topicsResult['ok']) : ?>
                    <p><?php echo esc_html__('Choose active subscription topics.', 'maildroppa'); ?></p>
                <?php endif; ?>
            </fieldset>
            <p><button class="button button-primary"><?php echo esc_html__('Save', 'maildroppa'); ?></button></p>
        </form>
        <p><?php echo esc_html__('Queued signups need a working WordPress cron.', 'maildroppa'); ?> <a href="<?php echo esc_url(\Maildroppa\Plugin\Admin::settings_tab_url('wordpress-users')); ?>"><?php echo esc_html__('Delivery status and technical details', 'maildroppa'); ?></a></p>
    <?php endif; ?>
</div>

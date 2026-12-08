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

$enabledWebhookEvents = $accountWebhookSubscriptions->enabled_events();
$outdatedWebhookEvents = $accountWebhookSubscriptions->outdated_events();
$receiverUrl = rest_url('maildroppa/v1/webhooks/account');
$receiverHost = strtolower(rtrim((string) wp_parse_url($receiverUrl, PHP_URL_HOST), '.'));
$receiverIp = trim($receiverHost, '[]');
$receiverIsLocal = $receiverHost === 'localhost'
    || str_ends_with($receiverHost, '.localhost')
    || str_ends_with($receiverHost, '.local')
    || (filter_var($receiverIp, FILTER_VALIDATE_IP) !== false
        && filter_var($receiverIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false);
$receiverWarning = '';
if ($receiverIsLocal) {
    $receiverWarning = __('Maildroppa cannot reach this local address. For local testing, use a publicly accessible HTTPS address.', 'maildroppa');
} elseif (strtolower((string) wp_parse_url($receiverUrl, PHP_URL_SCHEME)) !== 'https') {
    $receiverWarning = __('Receiving Maildroppa events requires HTTPS. Enable HTTPS for this WordPress website, then check the receiver URL shown here.', 'maildroppa');
}
$activationBlocked = $receiverWarning !== '';
?>
<div class="maildroppa-narrow" data-maildroppa-page="integrations">
    <div class="maildroppa-box maildroppa-webhooks">
        <div class="maildroppa-box__header">
            <div class="maildroppa-settings-heading">
                <h2 class="maildroppa-box__title"><?php echo esc_html__('Run your own code when something happens in Maildroppa', 'maildroppa'); ?></h2>
                <p class="maildroppa-box__intro"><?php echo esc_html__('For developers. Each event triggers a WordPress action you can hook into. Leave these off if you don’t use custom code. Changes are saved right away.', 'maildroppa'); ?></p>
            </div>
        </div>

        <div class="maildroppa-box__body maildroppa-webhooks__setup">
            <h3><?php echo esc_html__('How to set it up', 'maildroppa'); ?></h3>
            <ol>
                <li><?php echo esc_html__('Add your own PHP code to handle one of the WordPress actions listed below.', 'maildroppa'); ?></li>
                <li><?php echo esc_html__('Enable the corresponding event here. Changes are saved right away.', 'maildroppa'); ?></li>
                <li><?php echo esc_html__('The plugin automatically registers the webhook with Maildroppa. When the event occurs, the plugin receives it and runs your code.', 'maildroppa'); ?></li>
            </ol>
            <p><?php echo esc_html__('No Maildroppa automation is required. Without your own code, receiving an event does not perform any additional action in WordPress.', 'maildroppa'); ?></p>
        </div>

        <div class="maildroppa-webhooks__receiver">
            <span class="maildroppa-webhooks__receiver-label"><?php echo esc_html__('Receiver URL', 'maildroppa'); ?></span>
            <code class="maildroppa-webhooks__receiver-url"><?php echo esc_html($receiverUrl); ?></code>
            <button type="button" class="button" data-maildroppa-copy="<?php echo esc_attr($receiverUrl); ?>"><?php echo esc_html__('Copy', 'maildroppa'); ?></button>
        </div>

        <?php if ($outdatedWebhookEvents !== []) : ?>
            <p class="notice notice-warning"><?php echo esc_html__('The receiver URL has changed. Disable the affected events and enable them again to register this address.', 'maildroppa'); ?></p>
        <?php endif; ?>
        <?php if ($activationBlocked) : ?>
            <div class="maildroppa-webhooks__notice">
                <div class="maildroppa-callout is-warning" id="maildroppa-webhook-receiver-warning">
                    <div>
                        <p><?php echo esc_html($receiverWarning); ?></p>
                        <p><?php echo esc_html__('New events cannot be enabled with this receiver URL. You can still disable events that are already enabled.', 'maildroppa'); ?></p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($accountWebhookReconciliationCount > 0) : ?>
            <div class="maildroppa-webhooks__notice" id="maildroppa-account-webhook-reconciliation">
                <div class="maildroppa-callout is-warning">
                    <div>
                        <p>
                            <?php
                            echo esc_html(strtr(
                                __('Webhook changes waiting for reconciliation: {count}. WordPress and Maildroppa may differ until they are repaired.', 'maildroppa'),
                                ['{count}' => (string) $accountWebhookReconciliationCount]
                            ));
                            ?>
                        </p>
                        <p>
                            <button type="button" class="button" id="maildroppa-reconcile-account-webhooks">
                                <?php echo esc_html__('Repair webhook state', 'maildroppa'); ?>
                            </button>
                        </p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <fieldset class="maildroppa-webhooks__events">
            <legend class="screen-reader-text"><?php echo esc_html__('Maildroppa events', 'maildroppa'); ?></legend>
            <?php foreach (array_keys($accountWebhookSubscriptions->event_options()) as $eventKey) : ?>
                <?php
                $eventEnabled = in_array($eventKey, $enabledWebhookEvents, true);
                $translatedEventLabel = match ($eventKey) {
                    'subscriber.created' => __('A subscriber is added', 'maildroppa'),
                    'subscriber.updated' => __('A subscriber’s details change', 'maildroppa'),
                    'subscriber.deleted' => __('A subscriber is deleted', 'maildroppa'),
                    'subscriber.unsubscribed' => __('A subscriber unsubscribes', 'maildroppa'),
                    'subscriber.confirmed' => __('A subscriber confirms their email', 'maildroppa'),
                    'subscriber.tag_added' => __('A tag is added to a subscriber', 'maildroppa'),
                    'subscriber.tag_removed' => __('A tag is removed from a subscriber', 'maildroppa'),
                    default => throw new \UnexpectedValueException('Unsupported Maildroppa account webhook event label.'),
                };
                ?>
                <label class="maildroppa-webhooks__event">
                    <input
                        type="checkbox"
                        data-maildroppa-webhook-event="<?php echo esc_attr($eventKey); ?>"
                        data-maildroppa-webhook-activation-blocked="<?php echo $activationBlocked ? '1' : '0'; ?>"
                        <?php checked($eventEnabled); ?>
                        <?php disabled($activationBlocked && ! $eventEnabled); ?>
        <?php if ($activationBlocked) : ?>
                            aria-describedby="maildroppa-webhook-receiver-warning"
                        <?php endif; ?>
                    />
                    <span><?php echo esc_html($translatedEventLabel); ?><?php if (in_array($eventKey, $outdatedWebhookEvents, true)) : ?> — <?php echo esc_html__('Receiver URL changed', 'maildroppa'); ?><?php endif; ?></span>
                    <code><?php echo esc_html($accountWebhookSubscriptions->action_for_event($eventKey)); ?></code>
                </label>
            <?php endforeach; ?>
        </fieldset>

        <div id="maildroppa-account-webhook-result" class="maildroppa-result" data-role="result" aria-live="polite"></div>

        <p class="maildroppa-webhooks__footnote">
            <?php echo esc_html__('Every request is signed and verified before your code runs. Signing secrets are stored encrypted and never shown in the browser. Delivery logs, tests, replays and endpoint rotation are in Maildroppa.', 'maildroppa'); ?>
            <a class="maildroppa-external-link" href="<?php echo esc_url($settings->get_app_base_url() . '/settings/developers/webhooks'); ?>" target="_blank" rel="noopener noreferrer">
                <?php echo esc_html__('Open webhooks in Maildroppa', 'maildroppa'); ?>
                <span class="screen-reader-text"><?php echo esc_html__('(opens in a new tab)', 'maildroppa'); ?></span>
            </a>
        </p>
    </div>
</div>

<?php
/**
 * @var \Maildroppa\Plugin\Settings $settings
 * @var \Maildroppa\Plugin\WordPress_User_Event_Settings $wordpressUserEventSettings
 * @var array{pending:int,failed:int} $wordpressEventDeliveryCounts
 * @var array<string,mixed>|null $undeliveredWordPressUserEvent
 */
if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included admin-template variables are scoped to the render method.

$wordpressEventOptions = $wordpressUserEventSettings->all();
$failedDeliveryCount = $wordpressEventDeliveryCounts['failed'];
?>
<div class="maildroppa-narrow" data-maildroppa-page="integrations">
    <?php settings_errors(); ?>
    <div class="maildroppa-box maildroppa-box__body">
        <h2>Contact Form 7</h2>
        <p><?php echo esc_html__('Configure optional newsletter signup in the Maildroppa tab of each contact form. Delivery status is shown below. Failed signups require new consent and cannot be restarted here.', 'maildroppa'); ?></p>
        <a class="button" href="<?php echo esc_url(admin_url(class_exists('WPCF7_ContactForm') ? 'admin.php?page=wpcf7' : 'plugin-install.php?s=contact-form-7&tab=search&type=term')); ?>">Contact Form 7</a>
    </div>


    <div class="maildroppa-box maildroppa-box__body">
        <h2>WPForms</h2>
        <p><?php echo esc_html__('Configure optional newsletter signup in the Maildroppa tab of each contact form. Delivery status is shown below. Failed signups require new consent and cannot be restarted here.', 'maildroppa'); ?></p>
        <a class="button" href="<?php echo esc_url(admin_url(function_exists('wpforms') ? 'admin.php?page=wpforms-overview' : 'plugin-install.php?s=wpforms-lite&tab=search&type=term')); ?>">WPForms</a>
    </div>

    <div class="maildroppa-box maildroppa-user-events">
        <div class="maildroppa-box__header">
            <div class="maildroppa-settings-heading">
                <h2 class="maildroppa-box__title"><?php echo esc_html__('Send WordPress events to Maildroppa', 'maildroppa'); ?></h2>
                <p class="maildroppa-box__intro"><?php echo esc_html__('Send registration and profile update events to Maildroppa to start automations you have configured.', 'maildroppa'); ?></p>
            </div>
        </div>

        <form method="post" action="options.php" id="maildroppa-user-events-form" class="maildroppa-box__body">
            <?php settings_fields('maildroppa_wordpress_user_events_group'); ?>

            <div class="maildroppa-user-events__setup">
                <h3><?php echo esc_html__('How to set it up', 'maildroppa'); ?></h3>
                <ol>
                    <li><?php echo esc_html__('Create an automation in Maildroppa with the “Custom Event” trigger.', 'maildroppa'); ?></li>
                    <li><?php echo esc_html__('Enter the event name shown below, configure the steps, and activate the automation.', 'maildroppa'); ?></li>
                    <li><?php echo esc_html__('Then enable the corresponding event here and save your changes.', 'maildroppa'); ?></li>
                </ol>
                <a class="maildroppa-external-link" href="<?php echo esc_url($settings->get_app_base_url() . '/automation'); ?>" target="_blank" rel="noopener noreferrer">
                    <?php echo esc_html__('Open automations in Maildroppa', 'maildroppa'); ?>
                    <span class="screen-reader-text"><?php echo esc_html__('(opens in a new tab)', 'maildroppa'); ?></span>
                </a>
            </div>

            <fieldset class="maildroppa-user-events__toggles">
                <legend class="screen-reader-text"><?php echo esc_html__('Events', 'maildroppa'); ?></legend>
                <?php foreach (array_keys($wordpressUserEventSettings->event_options()) as $eventKey) : ?>
                    <?php
                    $translatedEventLabel = match ($eventKey) {
                        \Maildroppa\Plugin\WordPress_User_Event_Settings::EVENT_USER_REGISTERED => __('Someone registers on this site', 'maildroppa'),
                        \Maildroppa\Plugin\WordPress_User_Event_Settings::EVENT_USER_PROFILE_UPDATED => __('Someone updates their profile', 'maildroppa'),
                        default => throw new \UnexpectedValueException('Unsupported WordPress user event label.'),
                    };
                    ?>
                    <div class="maildroppa-user-events__event">
                        <label class="maildroppa-toggle">
                            <input
                                type="checkbox"
                                role="switch"
                                name="<?php echo esc_attr(\Maildroppa\Plugin\WordPress_User_Event_Settings::OPTION_KEY); ?>[events][]"
                                value="<?php echo esc_attr($eventKey); ?>"
                                <?php checked(in_array($eventKey, $wordpressEventOptions['events'], true)); ?>
                            />
                            <span class="maildroppa-toggle__track"></span>
                            <?php echo esc_html($translatedEventLabel); ?>
                        </label>
                        <div class="maildroppa-user-events__event-name">
                            <span><?php echo esc_html__('Event name:', 'maildroppa'); ?></span>
                            <code><?php echo esc_html($eventKey); ?></code>
                            <button type="button" class="button" data-maildroppa-copy="<?php echo esc_attr($eventKey); ?>" aria-label="<?php echo esc_attr(strtr(__('Copy event name: {event}', 'maildroppa'), ['{event}' => $eventKey])); ?>"><?php echo esc_html__('Copy', 'maildroppa'); ?></button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </fieldset>

            <div class="maildroppa-callout">
                <p><?php echo esc_html__('The person must already be a subscriber in the connected Maildroppa account with the same email address. Registering in WordPress does not create a newsletter subscriber or provide newsletter consent.', 'maildroppa'); ?></p>
            </div>

            <fieldset class="maildroppa-user-events__properties">
                <legend><?php echo esc_html__('Also share with Maildroppa', 'maildroppa'); ?></legend>
                <div class="maildroppa-user-events__property-list">
                    <?php foreach (array_keys($wordpressUserEventSettings->property_options()) as $propertyKey) : ?>
                        <?php
                        $translatedPropertyLabel = match ($propertyKey) {
                            'first_name' => __('First name', 'maildroppa'),
                            'last_name' => __('Last name', 'maildroppa'),
                            'display_name' => __('Display name', 'maildroppa'),
                            'roles' => __('WordPress roles', 'maildroppa'),
                            default => throw new \UnexpectedValueException('Unsupported WordPress user property label.'),
                        };
                        ?>
                        <label>
                            <input
                                type="checkbox"
                                name="<?php echo esc_attr(\Maildroppa\Plugin\WordPress_User_Event_Settings::OPTION_KEY); ?>[properties][]"
                                value="<?php echo esc_attr($propertyKey); ?>"
                                <?php checked(in_array($propertyKey, $wordpressEventOptions['properties'], true)); ?>
                            />
                            <?php echo esc_html($translatedPropertyLabel); ?>
                        </label>
                    <?php endforeach; ?>
                </div>
                <p class="description"><?php echo esc_html__('The email address is always included. Selected details are sent as event data and do not automatically update the saved subscriber fields.', 'maildroppa'); ?></p>
            </fieldset>
        </form>

        <div class="maildroppa-box__body maildroppa-user-events__delivery">
            <div class="maildroppa-callout is-error" id="maildroppa-failed-deliveries-callout"<?php echo $failedDeliveryCount > 0 ? '' : ' hidden'; ?>>
                <p>
                    <span id="maildroppa-failed-deliveries-summary">
                        <?php echo esc_html(strtr(__('Events that couldn’t be delivered to Maildroppa: {count}', 'maildroppa'), ['{count}' => (string) $failedDeliveryCount])); ?>
                    </span>
                    <button type="button" class="button-link" id="maildroppa-show-delivery-details"><?php echo esc_html__('Show details', 'maildroppa'); ?></button>
                </p>
            </div>

            <details class="maildroppa-disclosure" id="maildroppa-delivery-details"<?php echo $undeliveredWordPressUserEvent !== null ? ' open' : ''; ?>>
                <summary><?php echo esc_html__('Delivery status and technical details', 'maildroppa'); ?></summary>

                <div class="maildroppa-disclosure__content">
                    <?php if ($undeliveredWordPressUserEvent !== null) : ?>
                        <?php
                        $undeliveredEventKey = sanitize_text_field((string) ($undeliveredWordPressUserEvent['eventKey'] ?? ''));
                        $undeliveredEventLabel = match ($undeliveredEventKey) {
                            \Maildroppa\Plugin\WordPress_User_Event_Settings::EVENT_USER_REGISTERED => __('WordPress user registered', 'maildroppa'),
                            \Maildroppa\Plugin\WordPress_User_Event_Settings::EVENT_USER_PROFILE_UPDATED => __('WordPress user profile updated', 'maildroppa'),
                            default => __('WordPress user event', 'maildroppa'),
                        };
                        $undeliveredCount = max(1, (int) ($undeliveredWordPressUserEvent['count'] ?? 1));
                        $undeliveredUserId = absint($undeliveredWordPressUserEvent['userId'] ?? 0);
                        $undeliveredFailedAtUtc = sanitize_text_field((string) ($undeliveredWordPressUserEvent['failedAtUtc'] ?? ''));
                        $undeliveredMessage = sanitize_text_field((string) ($undeliveredWordPressUserEvent['message'] ?? ''));
                        ?>
                        <div class="maildroppa-callout is-error" id="maildroppa-undelivered-user-event-notice">
                            <div>
                                <p>
                                    <strong><?php echo esc_html__('A WordPress user event could not be queued.', 'maildroppa'); ?></strong>
                                    <?php
                                    echo esc_html(strtr(
                                        __('Most recent event: {event}; WordPress user ID: {userId}; failures recorded: {count}; UTC time: {time}. The event was not sent to Maildroppa.', 'maildroppa'),
                                        [
                                            '{event}'  => $undeliveredEventLabel,
                                            '{userId}' => (string) $undeliveredUserId,
                                            '{count}'  => (string) $undeliveredCount,
                                            '{time}'   => $undeliveredFailedAtUtc,
                                        ]
                                    ));
                                    ?>
                                </p>
                                <?php if ($undeliveredMessage !== '') : ?>
                                    <p><code><?php echo esc_html($undeliveredMessage); ?></code></p>
                                <?php endif; ?>
                                <p><button type="button" class="button" id="maildroppa-dismiss-undelivered-user-event"><?php echo esc_html__('Dismiss', 'maildroppa'); ?></button></p>
                            </div>
                        </div>
                    <?php endif; ?>

                    <p id="maildroppa-wordpress-event-delivery-counts">
                        <?php echo esc_html__('Pending deliveries:', 'maildroppa'); ?>
                        <strong id="maildroppa-pending-event-delivery-count"><?php echo esc_html((string) $wordpressEventDeliveryCounts['pending']); ?></strong>.
                        <?php echo esc_html__('Permanently failed deliveries:', 'maildroppa'); ?>
                        <strong id="maildroppa-failed-event-delivery-count"><?php echo esc_html((string) $failedDeliveryCount); ?></strong>.
                    </p>
                    <p>
                        <?php echo esc_html__('Events are stored in WordPress first and then delivered with up to six attempts. Event names:', 'maildroppa'); ?>
                        <?php foreach (array_keys($wordpressUserEventSettings->event_options()) as $eventKey) : ?>
                            <code class="maildroppa-code"><?php echo esc_html($eventKey); ?></code>
                        <?php endforeach; ?>
                    </p>

                    <h3 class="maildroppa-user-events__failed-title"><?php echo esc_html__('Permanently failed deliveries', 'maildroppa'); ?></h3>
                    <p class="description">
                        <?php
                        echo esc_html(strtr(
                            __('Failed delivery records contain the affected email address and become eligible for deletion {days} days after failure. Daily cleanup requires WP-Cron; missed runs delay deletion. Events older than 30 days cannot be retried. You can delete records immediately.', 'maildroppa'),
                            ['{days}' => (string) \Maildroppa\Plugin\WordPress_Event_Deliveries::FAILED_RETENTION_DAYS]
                        ));
                        ?>
                    </p>
                    <div id="maildroppa-wordpress-event-deliveries-result" class="maildroppa-result" aria-live="polite"></div>
                    <div class="maildroppa-table-scroll">
                        <table class="widefat striped maildroppa-failed-deliveries">
                            <thead>
                                <tr>
                                    <th scope="col"><?php echo esc_html__('Event', 'maildroppa'); ?></th>
                                    <th scope="col"><?php echo esc_html__('Email', 'maildroppa'); ?></th>
                                    <th scope="col"><?php echo esc_html__('Attempts', 'maildroppa'); ?></th>
                                    <th scope="col"><?php echo esc_html__('Last error', 'maildroppa'); ?></th>
                                    <th scope="col"><?php echo esc_html__('Last updated', 'maildroppa'); ?></th>
                                    <th scope="col"><span class="screen-reader-text"><?php echo esc_html__('Actions', 'maildroppa'); ?></span></th>
                                </tr>
                            </thead>
                            <tbody id="maildroppa-wordpress-event-deliveries-body">
                                <tr><td colspan="6"><?php echo esc_html__('Loading...', 'maildroppa'); ?></td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="maildroppa-user-events__failed-actions">
                        <button type="button" class="button-link button-link-delete" id="maildroppa-delete-all-failed-events">
                            <?php echo esc_html__('Delete all failed deliveries', 'maildroppa'); ?>
                        </button>
                        <nav
                            class="maildroppa-pagination"
                            id="maildroppa-wordpress-event-deliveries-pagination"
                            aria-label="<?php echo esc_attr__('Failed delivery pages', 'maildroppa'); ?>"
                        ></nav>
                    </div>
                </div>
            </details>
        </div>

        <div class="maildroppa-box__footer">
            <?php submit_button(__('Save changes', 'maildroppa'), 'primary', 'submit', false, ['form' => 'maildroppa-user-events-form']); ?>
        </div>
    </div>
</div>

<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Admin;

use Buckmerce\NelloPay\Background\ReconciliationService;
use Buckmerce\NelloPay\Background\Scheduler;
use Buckmerce\NelloPay\Gateway\GatewayAvailability;
use Buckmerce\NelloPay\NelloPay\Exception\WebhookRejectedException;
use Buckmerce\NelloPay\Payment\PaymentAttemptService;
use Buckmerce\NelloPay\Persistence\Installer;
use Buckmerce\NelloPay\Persistence\PaymentLockStore;
use Buckmerce\NelloPay\Persistence\WebhookEventStore;
use Buckmerce\NelloPay\REST\RestRoutes;
use Buckmerce\NelloPay\REST\WebhookController;
use Buckmerce\NelloPay\Settings\Settings;

/**
 * One merchant-facing verdict about the configuration and the background processing:
 * Ready, Disabled, Incomplete or Attention required, plus a checklist. Local checks only —
 * nothing here calls Nello Pay, so it can render on every admin page view.
 */
final class ConfigurationStatus
{
    public const READY = 'ready';
    public const DISABLED = 'disabled';
    public const INCOMPLETE = 'incomplete';
    public const ATTENTION = 'attention';

    public const PASS = 'pass';
    public const FAIL = 'fail';
    public const WARN = 'warn';
    public const INFO = 'info';

    /** Nello Pay background actions this long past due mean background processing is not running. */
    public const STALLED_AFTER_SECONDS = 1800;
    /** A webhook request with a wrong key this recently is shown as a problem. */
    public const RECENT_REJECTION_SECONDS = DAY_IN_SECONDS;

    /** @return array{level:string, label:string, checks:list<array{id:string, result:string, label:string, help:string}>} */
    public static function evaluate(Settings $settings): array
    {
        $checks = array();
        $add = static function (string $id, string $result, string $label, string $help = '') use (&$checks): void {
            $checks[] = array('id' => $id, 'result' => $result, 'label' => $label, 'help' => $help);
        };
        $production = $settings->is_production();

        $add('api_key', $settings->has_api_key() ? self::PASS : self::FAIL, __('Nello Pay API key', 'buckmerce-nellopay'), $settings->has_api_key() ? '' : __('Enter the API key of the selected environment.', 'buckmerce-nellopay'));
        $add('environment', $settings->environment_is_valid() ? self::PASS : self::FAIL, $production ? __('Environment: Production (real money)', 'buckmerce-nellopay') : __('Environment: Sandbox (test mode)', 'buckmerce-nellopay'));
        $add('webhook_key', $settings->has_webhook_key() ? self::PASS : self::FAIL, __('Webhook key', 'buckmerce-nellopay'), $settings->has_webhook_key() ? '' : __('Set a webhook key and enter the same value in the Nello Pay Merchant Portal. Without it no payment can be confirmed.', 'buckmerce-nellopay'));
        $market = $settings->market();
        $add('market', null !== $market ? self::PASS : self::FAIL, null !== $market ? sprintf(/* translators: %s: two-letter country code */ __('Market: %s', 'buckmerce-nellopay'), $market->country) : __('Market', 'buckmerce-nellopay'), null !== $market ? '' : __('Select the country whose banks Nello Pay offers.', 'buckmerce-nellopay'));
        $currency = function_exists('get_woocommerce_currency') ? (string) get_woocommerce_currency() : '';
        if (null !== $market) {
            // The row names the currency the store really uses: a merchant must see what to change.
            $accepted = $market->accepts_currency($currency);
            $add(
                'currency',
                $accepted ? self::PASS : self::FAIL,
                $accepted
                    ? sprintf(/* translators: %s: three-letter currency code */ __('Store currency: %s', 'buckmerce-nellopay'), $market->currency)
                    : sprintf(/* translators: 1: three-letter code of the store currency, 2: three-letter code of the currency the selected market needs */ __('Store currency: %1$s (%2$s required)', 'buckmerce-nellopay'), '' !== $currency ? $currency : '?', $market->currency),
                $accepted ? '' : __('Nello Pay accepts only the local currency of the selected market, so Pay by Bank is hidden at checkout for orders in another currency. Change the store currency under WooCommerce → Settings → General, or select the market whose currency your store uses.', 'buckmerce-nellopay')
            );
        }
        $https = GatewayAvailability::site_uses_https();
        $add('https', $https ? self::PASS : ($production ? self::FAIL : self::WARN), __('HTTPS', 'buckmerce-nellopay'), $https ? '' : ($production ? __('This site is not served over HTTPS. Production requires HTTPS.', 'buckmerce-nellopay') : __('This site is not served over HTTPS. Nello Pay delivers webhooks to public HTTPS addresses only, so test payments made here are never confirmed.', 'buckmerce-nellopay')));
        $schema = Installer::schema_is_valid();
        $add('schema', $schema ? self::PASS : self::FAIL, __('Database tables', 'buckmerce-nellopay'), $schema ? '' : __('Deactivate and reactivate the plugin to recreate its tables.', 'buckmerce-nellopay'));
        $rest = function_exists('rest_get_server') && isset(rest_get_server()->get_routes()['/' . RestRoutes::NAMESPACE . '/webhook']);
        $add('rest', $rest ? self::PASS : self::FAIL, __('Webhook REST route', 'buckmerce-nellopay'));

        $connection = get_option(ConnectionTester::LAST_RESULT_OPTION, array());
        if (is_array($connection) && isset($connection['status'])) {
            $add('connection', ConnectionTester::CONNECTED === $connection['status'] ? self::PASS : self::FAIL, __('Last Nello Pay connection test', 'buckmerce-nellopay'), ConnectionTester::message($connection));
        } else {
            $add('connection', self::WARN, __('Last Nello Pay connection test', 'buckmerce-nellopay'), __('Not run yet: use “Test connection”.', 'buckmerce-nellopay'));
        }

        $checkout_error = get_option(PaymentAttemptService::LAST_CHECKOUT_ERROR_OPTION, array());
        if (is_array($checkout_error) && isset($checkout_error['at'])) {
            $reason = trim((string) ($checkout_error['message'] ?? ''));
            $add(
                'checkout_error',
                self::FAIL,
                __('Nello Pay rejected the last checkout request', 'buckmerce-nellopay'),
                ('' === $reason ? '' : $reason . ' ') . __('Check the market, the receiving account and the product settings of your account in the Nello Pay Merchant Portal.', 'buckmerce-nellopay')
            );
        }

        foreach (self::webhook_checks($schema) as $check) {
            $checks[] = $check;
        }
        foreach (self::background_checks($settings) as $check) {
            $checks[] = $check;
        }
        // "Offered" is what a customer sees, not the position of the switch: an enabled method
        // stays hidden while a required setting is missing or the store currency does not fit.
        if (! $settings->enabled()) {
            $add('enabled', self::INFO, __('Pay by Bank offered at checkout', 'buckmerce-nellopay'), __('Disabled: customers cannot choose Pay by Bank. Payments that already started are still processed.', 'buckmerce-nellopay'));
        } elseif (array() === GatewayAvailability::problems($settings, $currency, $https)) {
            $add('enabled', self::PASS, __('Pay by Bank offered at checkout', 'buckmerce-nellopay'));
        } else {
            $add('enabled', self::FAIL, __('Pay by Bank is hidden at checkout', 'buckmerce-nellopay'), __('It is enabled, but customers cannot choose it until the failed checks above are fixed.', 'buckmerce-nellopay'));
        }

        $results = array_column($checks, 'result', 'id');
        $mandatory_failed = array() !== array_filter(
            array('api_key', 'environment', 'webhook_key', 'market', 'currency', 'https', 'schema', 'rest'),
            static fn (string $id): bool => self::FAIL === ($results[$id] ?? self::PASS)
        );
        $attention = in_array(self::FAIL, $results, true) || in_array(self::WARN, array_intersect_key($results, array_flip(array('connection', 'https', 'webhook_delivery', 'webhook_rejected', 'scheduler', 'stalled', 'event_backlog', 'action_scheduler', 'reconciliation'))), true);
        if ($mandatory_failed) {
            $level = self::INCOMPLETE;
        } elseif ($attention) {
            $level = self::ATTENTION;
        } elseif (! $settings->enabled()) {
            $level = self::DISABLED;
        } else {
            $level = self::READY;
        }
        return array('level' => $level, 'label' => self::level_label($level), 'checks' => $checks);
    }

    /**
     * Evidence that Nello Pay can reach the webhook with the right key. Only Nello Pay can call
     * it, so the checks report what has been observed.
     *
     * @return list<array{id:string, result:string, label:string, help:string}>
     */
    public static function webhook_checks(bool $schema_valid): array
    {
        $checks = array();
        $last = get_option(WebhookController::LAST_WEBHOOK_OPTION, array());
        $received = is_array($last) && isset($last['at']);
        $open = $schema_valid ? ( new PaymentLockStore() )->open_payments()['count'] : 0;
        if ($received) {
            $checks[] = array('id' => 'webhook_delivery', 'result' => self::PASS, 'label' => __('Webhook updates received from Nello Pay', 'buckmerce-nellopay'), 'help' => '');
        } elseif ($open > 0) {
            $checks[] = array('id' => 'webhook_delivery', 'result' => self::WARN, 'label' => __('No webhook update received yet', 'buckmerce-nellopay'), 'help' => __('Bank payments were started, but Nello Pay has not called the webhook. Check the webhook URL and key in the Merchant Portal and that this site is reachable over HTTPS.', 'buckmerce-nellopay'));
        } else {
            $checks[] = array('id' => 'webhook_delivery', 'result' => self::INFO, 'label' => __('No webhook update received yet', 'buckmerce-nellopay'), 'help' => __('The first test payment shows whether the webhook is set up correctly.', 'buckmerce-nellopay'));
        }
        $rejection = get_option(WebhookController::LAST_REJECTION_OPTION, array());
        $rejected_at = is_array($rejection) ? strtotime((string) ($rejection['at'] ?? '')) : false;
        $last_at = $received ? strtotime((string) $last['at']) : false;
        if (
            false !== $rejected_at
            && $rejected_at > time() - self::RECENT_REJECTION_SECONDS
            && (false === $last_at || $rejected_at > $last_at)
            && in_array((string) ($rejection['reason'] ?? ''), array(WebhookRejectedException::INVALID_KEY, WebhookRejectedException::MISSING_KEY), true)
        ) {
            $checks[] = array('id' => 'webhook_rejected', 'result' => self::WARN, 'label' => __('A webhook request with a wrong key was refused', 'buckmerce-nellopay'), 'help' => __('If you started a test payment, the webhook key in the Merchant Portal differs from the key stored here. Enter the same value in both places.', 'buckmerce-nellopay'));
        }
        return $checks;
    }

    /** @return list<array{id:string, result:string, label:string, help:string}> */
    public static function background_checks(Settings $settings): array
    {
        $checks = array();
        $has_scheduler = function_exists('as_has_scheduled_action') && function_exists('as_get_scheduled_actions');
        $checks[] = array('id' => 'action_scheduler', 'result' => $has_scheduler ? self::PASS : self::FAIL, 'label' => __('Action Scheduler available', 'buckmerce-nellopay'), 'help' => $has_scheduler ? '' : __('Interrupted payment updates cannot be finished without WooCommerce Action Scheduler.', 'buckmerce-nellopay'));
        $active = Scheduler::maintenance_active($settings);
        if ($has_scheduler && $active) {
            $scheduled = as_has_scheduled_action(Scheduler::RECONCILE_HOOK, array(), Scheduler::GROUP);
            $checks[] = array('id' => 'scheduler', 'result' => $scheduled ? self::PASS : self::WARN, 'label' => __('Reconciliation scheduled', 'buckmerce-nellopay'), 'help' => $scheduled ? '' : __('It is scheduled automatically on the next admin or cron request.', 'buckmerce-nellopay'));
            $stalled = self::stalled_actions();
            $cron_disabled = defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;
            $checks[] = array(
                'id' => 'stalled',
                'result' => $stalled > 0 ? self::WARN : self::PASS,
                'label' => __('Background jobs running on time', 'buckmerce-nellopay'),
                'help' => $stalled > 0
                    ? ($cron_disabled
                        ? __('Nello Pay background jobs are overdue and WP-Cron is disabled (DISABLE_WP_CRON). Configure a server cron job that runs wp-cron.php or `wp action-scheduler run` every minute.', 'buckmerce-nellopay')
                        : __('Nello Pay background jobs are overdue. WP-Cron runs only when the site gets visits; configure a server cron job for reliable payment updates.', 'buckmerce-nellopay'))
                    : ($cron_disabled ? __('WP-Cron is disabled; a server cron job must run the scheduled actions.', 'buckmerce-nellopay') : ''),
            );
        }
        if (Installer::schema_is_valid()) {
            $abandoned = ( new WebhookEventStore() )->counts()[WebhookEventStore::ABANDONED] ?? 0;
            if ($abandoned > 0) {
                /* translators: %d: number of webhook updates */
                $checks[] = array('id' => 'event_backlog', 'result' => self::WARN, 'label' => sprintf(__('%d webhook update(s) could not be applied', 'buckmerce-nellopay'), $abandoned), 'help' => __('They were given up after repeated errors. See the Nello Pay logs and check the affected orders in the Nello Pay Merchant Portal.', 'buckmerce-nellopay'));
            }
        }
        $error = get_option(ReconciliationService::LAST_ERROR_OPTION, array());
        if (is_array($error) && isset($error['at'])) {
            $checks[] = array('id' => 'reconciliation', 'result' => self::WARN, 'label' => __('Last reconciliation failed', 'buckmerce-nellopay'), 'help' => __('It is retried automatically; see the Nello Pay logs if it keeps failing.', 'buckmerce-nellopay'));
        }
        return $checks;
    }

    /** Nello Pay background actions pending longer than STALLED_AFTER_SECONDS past their scheduled time. */
    public static function stalled_actions(): int
    {
        if (! function_exists('as_get_scheduled_actions') || ! class_exists('ActionScheduler_Store')) {
            return 0;
        }
        $ids = as_get_scheduled_actions(array(
            'group' => Scheduler::GROUP,
            'status' => \ActionScheduler_Store::STATUS_PENDING,
            'date' => gmdate('Y-m-d H:i:s', time() - self::STALLED_AFTER_SECONDS),
            'date_compare' => '<=',
            'per_page' => 50,
        ), 'ids');
        return is_array($ids) ? count($ids) : 0;
    }

    /** Failed Nello Pay background actions in the last 7 days. */
    public static function failed_actions(): int
    {
        if (! function_exists('as_get_scheduled_actions') || ! class_exists('ActionScheduler_Store')) {
            return 0;
        }
        $ids = as_get_scheduled_actions(array(
            'group' => Scheduler::GROUP,
            'status' => \ActionScheduler_Store::STATUS_FAILED,
            'date' => gmdate('Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS),
            'date_compare' => '>=',
            'per_page' => 100,
        ), 'ids');
        return is_array($ids) ? count($ids) : 0;
    }

    public static function level_label(string $level): string
    {
        return match ($level) {
            self::READY => __('Ready', 'buckmerce-nellopay'),
            self::DISABLED => __('Disabled', 'buckmerce-nellopay'),
            self::INCOMPLETE => __('Incomplete', 'buckmerce-nellopay'),
            default => __('Attention required', 'buckmerce-nellopay'),
        };
    }

    public static function result_label(string $result): string
    {
        return match ($result) {
            self::PASS => __('PASS', 'buckmerce-nellopay'),
            self::FAIL => __('FAIL', 'buckmerce-nellopay'),
            self::WARN => __('WARN', 'buckmerce-nellopay'),
            default => __('INFO', 'buckmerce-nellopay'),
        };
    }
}

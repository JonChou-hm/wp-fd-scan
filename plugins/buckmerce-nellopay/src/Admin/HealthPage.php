<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Admin;

use Automattic\WooCommerce\Utilities\OrderUtil;
use Buckmerce\NelloPay\Background\ReconciliationService;
use Buckmerce\NelloPay\Background\Scheduler;
use Buckmerce\NelloPay\Gateway\NelloPayGateway;
use Buckmerce\NelloPay\Gateway\GatewayAvailability;
use Buckmerce\NelloPay\Payment\PaymentAttemptService;
use Buckmerce\NelloPay\Payment\PaymentState;
use Buckmerce\NelloPay\Persistence\Installer;
use Buckmerce\NelloPay\Persistence\PaymentLockStatus;
use Buckmerce\NelloPay\Persistence\PaymentLockStore;
use Buckmerce\NelloPay\Persistence\WebhookEventStore;
use Buckmerce\NelloPay\REST\RestRoutes;
use Buckmerce\NelloPay\REST\WebhookController;
use Buckmerce\NelloPay\Settings\Settings;

/**
 * WooCommerce → Nello Pay Health. Configuration booleans, health timestamps and
 * operational counts from the plugin's indexed tables — never secrets, never customer data,
 * never a Nello Pay call on page view.
 */
final class HealthPage
{
    public const PAGE_SLUG = 'buckmerce-nellopay-health';

    public static function url(): string
    {
        return admin_url('admin.php?page=' . self::PAGE_SLUG);
    }

    public function register(): void
    {
        add_action('admin_menu', array($this, 'menu'));
    }

    public function menu(): void
    {
        add_submenu_page('woocommerce', __('Nello Pay Health', 'buckmerce-nellopay'), __('Nello Pay Health', 'buckmerce-nellopay'), 'manage_woocommerce', self::PAGE_SLUG, array($this, 'render'));
    }

    /** @return array<string, string> */
    public static function report(): array
    {
        $settings = Settings::load();
        $yes = __('Yes', 'buckmerce-nellopay');
        $no = __('No', 'buckmerce-nellopay');
        $never = __('Never', 'buckmerce-nellopay');
        $connection = get_option(ConnectionTester::LAST_RESULT_OPTION, array());
        $reconcile_error = get_option(ReconciliationService::LAST_ERROR_OPTION, array());
        $schema_ok = Installer::schema_is_valid();
        $checkout_error = get_option(PaymentAttemptService::LAST_CHECKOUT_ERROR_OPTION, array());
        $webhook = get_option(WebhookController::LAST_WEBHOOK_OPTION, array());
        $rejection = get_option(WebhookController::LAST_REJECTION_OPTION, array());
        $status = ConfigurationStatus::evaluate($settings);
        $market = $settings->market();
        $report = array(
            __('Status', 'buckmerce-nellopay') => $status['label'],
            __('Plugin version', 'buckmerce-nellopay') => BUCKMERCE_NELLOPAY_VERSION,
            __('PHP', 'buckmerce-nellopay') => PHP_VERSION,
            __('WordPress', 'buckmerce-nellopay') => (string) get_bloginfo('version'),
            __('WooCommerce', 'buckmerce-nellopay') => defined('WC_VERSION') ? (string) WC_VERSION : __('Not active', 'buckmerce-nellopay'),
            __('Database server', 'buckmerce-nellopay') => self::database_version(),
            __('HPOS (custom order tables)', 'buckmerce-nellopay') => class_exists(OrderUtil::class) && OrderUtil::custom_orders_table_usage_is_enabled() ? $yes : $no,
            __('Checkout Blocks available', 'buckmerce-nellopay') => class_exists('Automattic\\WooCommerce\\Blocks\\Payments\\Integrations\\AbstractPaymentMethodType') ? $yes : $no,
            __('HTTPS', 'buckmerce-nellopay') => GatewayAvailability::site_uses_https() ? $yes : $no,
            __('REST API route registered', 'buckmerce-nellopay') => isset(rest_get_server()->get_routes()['/' . RestRoutes::NAMESPACE . '/webhook']) ? $yes : $no,
            __('Action Scheduler', 'buckmerce-nellopay') => function_exists('as_schedule_single_action') ? $yes : $no,
            __('WP-Cron disabled (DISABLE_WP_CRON)', 'buckmerce-nellopay') => defined('DISABLE_WP_CRON') && DISABLE_WP_CRON ? $yes : $no,
            __('Background maintenance active', 'buckmerce-nellopay') => Scheduler::maintenance_active($settings) ? $yes : $no,
            __('Reconciliation scheduled', 'buckmerce-nellopay') => function_exists('as_has_scheduled_action') && as_has_scheduled_action(Scheduler::RECONCILE_HOOK, array(), Scheduler::GROUP) ? $yes : $no,
            __('Overdue Nello Pay background jobs (>30 min)', 'buckmerce-nellopay') => (string) ConfigurationStatus::stalled_actions(),
            __('Failed Nello Pay background jobs (7 days)', 'buckmerce-nellopay') => (string) ConfigurationStatus::failed_actions(),
            __('Database schema', 'buckmerce-nellopay') => $schema_ok ? sprintf(/* translators: %s: schema version */ __('Valid (version %s)', 'buckmerce-nellopay'), (string) get_option(Installer::OPTION, '')) : __('INVALID', 'buckmerce-nellopay'),
            __('Gateway enabled (new payments)', 'buckmerce-nellopay') => $settings->enabled() ? $yes : $no,
            __('Nello Pay environment', 'buckmerce-nellopay') => $settings->environment_name(),
            __('API key configured', 'buckmerce-nellopay') => $settings->has_api_key() ? $yes : $no,
            __('Nello Pay account fingerprint', 'buckmerce-nellopay') => '' === $settings->account_fingerprint() ? '-' : $settings->account_fingerprint(),
            __('Webhook key configured', 'buckmerce-nellopay') => $settings->has_webhook_key() ? $yes : $no,
            __('Market', 'buckmerce-nellopay') => null === $market ? '-' : $market->country . ' / ' . $market->currency,
            __('Store currency', 'buckmerce-nellopay') => function_exists('get_woocommerce_currency') ? (string) get_woocommerce_currency() : '-',
            __('Payment message template', 'buckmerce-nellopay') => $settings->remittance_template(),
            __('Nello Pay connectivity (last test)', 'buckmerce-nellopay') => is_array($connection) && array() !== $connection ? ConnectionTester::message($connection) . ' ' . (string) ($connection['at'] ?? '') : __('Not tested', 'buckmerce-nellopay'),
            __('Last rejected checkout request', 'buckmerce-nellopay') => is_array($checkout_error) && isset($checkout_error['at']) ? sprintf('%s %s %s', (string) $checkout_error['at'], (string) ($checkout_error['code'] ?? ''), (string) ($checkout_error['message'] ?? '')) : $never,
            __('Webhook URL', 'buckmerce-nellopay') => NelloPayGateway::webhook_address(),
            __('Last authenticated webhook', 'buckmerce-nellopay') => is_array($webhook) && isset($webhook['at']) ? sprintf('%s %s (%s)', (string) $webhook['at'], (string) ($webhook['status'] ?? ''), (string) ($webhook['outcome'] ?? '')) : $never,
            __('Last rejected webhook', 'buckmerce-nellopay') => is_array($rejection) && isset($rejection['at']) ? sprintf('%s %s (HTTP %d)', (string) $rejection['at'], (string) ($rejection['reason'] ?? ''), (int) ($rejection['status'] ?? 0)) : $never,
            __('Last reconciliation', 'buckmerce-nellopay') => (string) get_option(ReconciliationService::LAST_RUN_OPTION, $never),
            __('Last reconciliation error', 'buckmerce-nellopay') => is_array($reconcile_error) && isset($reconcile_error['at']) ? sprintf('%s (%s)', (string) $reconcile_error['at'], (string) ($reconcile_error['code'] ?? '')) : $never,
        );
        if (! $schema_ok) {
            return $report;
        }
        $locks = new PaymentLockStore();
        $event_counts = ( new WebhookEventStore() )->counts();
        $states = $locks->count_by_state();
        $open = $locks->open_payments();
        $sum = static fn (array $counts, array $keys): int => array_sum(array_intersect_key($counts, array_flip($keys)));
        return $report + array(
            __('Open bank payments', 'buckmerce-nellopay') => (string) $open['count'],
            __('Oldest open payment (attempt created)', 'buckmerce-nellopay') => '' === $open['oldest'] ? '-' : $open['oldest'] . ' UTC',
            __('Payments waiting for the customer', 'buckmerce-nellopay') => (string) $sum($states, PaymentState::AWAITING_CUSTOMER),
            __('Payments approved, funds not confirmed', 'buckmerce-nellopay') => (string) ($states[PaymentState::PAYMENT_INITIATED] ?? 0),
            __('Payments the bank stopped reporting on', 'buckmerce-nellopay') => (string) ($states[PaymentState::NONTRACKABLE] ?? 0),
            __('Payments in manual review', 'buckmerce-nellopay') => (string) ($states[PaymentState::MANUAL_REVIEW] ?? 0),
            __('Checkout requests with unknown outcome', 'buckmerce-nellopay') => (string) $locks->count_by_lock_status(PaymentLockStatus::UNCERTAIN),
            __('Local checks scheduled', 'buckmerce-nellopay') => (string) $locks->pending_checks(),
            __('Webhook updates waiting to be applied', 'buckmerce-nellopay') => (string) $sum($event_counts, array(WebhookEventStore::RECEIVED, WebhookEventStore::RETRY, WebhookEventStore::PROCESSING)),
            __('Webhook updates applied', 'buckmerce-nellopay') => (string) ($event_counts[WebhookEventStore::PROCESSED] ?? 0),
            __('Webhook updates ignored (unknown checkout or status)', 'buckmerce-nellopay') => (string) ($event_counts[WebhookEventStore::IGNORED] ?? 0),
            __('Webhook updates abandoned after retries', 'buckmerce-nellopay') => (string) ($event_counts[WebhookEventStore::ABANDONED] ?? 0),
        );
    }

    private static function database_version(): string
    {
        global $wpdb;
        $version = is_object($wpdb) && method_exists($wpdb, 'db_server_info') ? (string) $wpdb->db_server_info() : '';
        return '' === $version ? '-' : substr(preg_replace('/[^A-Za-z0-9 .\-_]/', '', $version) ?? '', 0, 60);
    }

    public function render(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            return;
        }
        $settings = Settings::load();
        $status = ConfigurationStatus::evaluate($settings);
        $report = self::report();
        $test_url = wp_nonce_url(admin_url('admin-post.php?action=' . ConnectionTester::ACTION), ConnectionTester::ACTION);
        $result = get_transient(ConnectionTester::TRANSIENT_PREFIX . get_current_user_id());
        echo '<div class="wrap"><h1>' . esc_html__('Nello Pay Health', 'buckmerce-nellopay') . ' <span class="bmnp-badge bmnp-badge--' . esc_attr($settings->is_production() ? 'production' : 'sandbox') . '">' . esc_html($settings->is_production() ? __('Production', 'buckmerce-nellopay') : __('Sandbox', 'buckmerce-nellopay')) . '</span></h1>';
        if (is_array($result)) {
            echo '<div class="notice ' . esc_attr('connected' === ($result['status'] ?? '') ? 'notice-success' : 'notice-error') . '"><p>' . esc_html(ConnectionTester::message($result)) . '</p></div>';
        }
        echo '<h2>' . esc_html(sprintf(/* translators: %s: status label */ __('Status: %s', 'buckmerce-nellopay'), $status['label'])) . '</h2><ul class="bmnp-checklist">';
        foreach ($status['checks'] as $check) {
            echo '<li class="bmnp-check bmnp-check--' . esc_attr($check['result']) . '"><strong>' . esc_html(ConfigurationStatus::result_label($check['result'])) . '</strong> ' . esc_html($check['label']) . ('' !== $check['help'] ? ' — ' . esc_html($check['help']) : '') . '</li>';
        }
        echo '</ul><table class="widefat striped"><tbody>';
        foreach ($report as $label => $value) {
            echo '<tr><th scope="row">' . esc_html($label) . '</th><td>' . esc_html($value) . '</td></tr>';
        }
        echo '</tbody></table>';
        echo '<p><a class="button button-primary" href="' . esc_url($test_url) . '">' . esc_html__('Test Nello Pay connection', 'buckmerce-nellopay') . '</a></p>';
        echo '<h2>' . esc_html__('Support report', 'buckmerce-nellopay') . '</h2><p id="bmnp-support-help">' . esc_html__('Safe to share: contains no credentials or customer data.', 'buckmerce-nellopay') . '</p>';
        $lines = array();
        foreach ($report as $label => $value) {
            $lines[] = $label . ': ' . $value;
        }
        echo '<label class="screen-reader-text" for="bmnp-support-report">' . esc_html__('Support report', 'buckmerce-nellopay') . '</label><textarea id="bmnp-support-report" aria-describedby="bmnp-support-help" readonly class="large-text code" rows="16">' . esc_textarea(implode("\n", $lines)) . '</textarea></div>';
    }
}

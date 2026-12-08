<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay;

use Buckmerce\NelloPay\Admin\AdminNotices;
use Buckmerce\NelloPay\Admin\ConnectionTester;
use Buckmerce\NelloPay\Admin\HealthPage;
use Buckmerce\NelloPay\Admin\OrderListColumn;
use Buckmerce\NelloPay\Admin\OrderMetaBox;
use Buckmerce\NelloPay\Admin\SiteHealth;
use Buckmerce\NelloPay\Background\Scheduler;
use Buckmerce\NelloPay\Checkout\NelloPayPaymentMethod;
use Buckmerce\NelloPay\Checkout\PaymentStatusView;
use Buckmerce\NelloPay\Checkout\ReturnHandler;
use Buckmerce\NelloPay\Exception\DatabaseLocksUnsupportedException;
use Buckmerce\NelloPay\Gateway\NelloPayGateway;
use Buckmerce\NelloPay\Persistence\Installer;
use Buckmerce\NelloPay\REST\RestRoutes;
use Buckmerce\NelloPay\Settings\RestSecretsGuard;
use Buckmerce\NelloPay\Settings\WebhookKeyGuard;
use Buckmerce\NelloPay\Support\NoticeScope;

final class Plugin
{
    public function register(): void
    {
        if (! Installer::schema_is_current() && ! $this->install_schema()) {
            return;
        }

        add_filter('woocommerce_payment_gateways', static function (array $gateways): array {
            $gateways[] = NelloPayGateway::class;
            return $gateways;
        });
        add_action('woocommerce_blocks_payment_method_type_registration', array($this, 'register_blocks'));
        add_filter('plugin_action_links_' . plugin_basename(BUCKMERCE_NELLOPAY_FILE), array($this, 'action_links'));
        add_action('admin_enqueue_scripts', array(NelloPayGateway::class, 'enqueue_admin_assets'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_order_styles'));
        add_action('admin_init', array($this, 'privacy_policy'));

        ( new RestRoutes() )->register();
        ( new ReturnHandler() )->register();
        ( new PaymentStatusView() )->register();
        ( new Scheduler(new Container()) )->register();
        ( new ConnectionTester() )->register();
        ( new OrderMetaBox() )->register();
        ( new HealthPage() )->register();
        ( new SiteHealth() )->register();
        ( new AdminNotices() )->register();
        ( new OrderListColumn() )->register();
        ( new WebhookKeyGuard() )->register();
        ( new RestSecretsGuard() )->register();
        if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
            \WP_CLI::add_command('buckmerce-nellopay', CLI\Command::class);
        }
    }

    /**
     * Fail closed: without verified idempotency tables, and without the database lock they were
     * installed under, no payment may start, so nothing of the plugin is wired for this request.
     * A problem the merchant has to solve is explained where plugins and payments are managed.
     *
     * @return bool Whether the schema is installed and the plugin may be wired.
     */
    private function install_schema(): bool
    {
        try {
            // False: another request is installing the schema right now; the next one finds it.
            return Installer::install();
        } catch (\Throwable $exception) {
            $locks_unsupported = $exception instanceof DatabaseLocksUnsupportedException;
        }
        add_action('admin_notices', static function () use ($locks_unsupported): void {
            if (! current_user_can('manage_woocommerce') || ! NoticeScope::applies()) {
                return;
            }
            $message = $locks_unsupported
                ? __('Nello Pay is not running: the database of this site does not provide the named locks (GET_LOCK) that keep an order from being paid twice. Pay by Bank stays disabled until the site uses a MySQL or MariaDB database.', 'buckmerce-nellopay')
                : __('The Nello Pay plugin could not create or verify its database tables. Pay by Bank stays disabled until this is fixed; try deactivating and reactivating the plugin.', 'buckmerce-nellopay');
            echo '<div class="notice notice-error"><p>' . esc_html($message) . '</p></div>';
        });
        return false;
    }

    /** Badge and panel styles on the WooCommerce order list and order edit screens (HPOS and legacy). */
    public function enqueue_order_styles(string $hook_suffix): void
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        $screen_id = null === $screen ? '' : (string) $screen->id;
        if (! in_array($hook_suffix, array('woocommerce_page_wc-orders', 'woocommerce_page_' . HealthPage::PAGE_SLUG), true) && ! in_array($screen_id, array('edit-shop_order', 'shop_order', 'woocommerce_page_wc-orders'), true)) {
            return;
        }
        wp_enqueue_style('buckmerce-nellopay-admin', BUCKMERCE_NELLOPAY_URL . 'assets/admin-settings.css', array(), BUCKMERCE_NELLOPAY_VERSION);
    }

    /** @param object $registry Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry */
    public function register_blocks($registry): void
    {
        if (class_exists('Automattic\\WooCommerce\\Blocks\\Payments\\Integrations\\AbstractPaymentMethodType') && method_exists($registry, 'register')) {
            $registry->register(new NelloPayPaymentMethod());
        }
    }

    /**
     * @param array<string, string> $links
     * @return array<string, string>
     */
    public function action_links(array $links): array
    {
        if (current_user_can('manage_woocommerce')) {
            $links['bmnp_settings'] = '<a href="' . esc_url(NelloPayGateway::settings_url()) . '">' . esc_html__('Settings', 'buckmerce-nellopay') . '</a>';
            $links['bmnp_health'] = '<a href="' . esc_url(HealthPage::url()) . '">' . esc_html__('Health', 'buckmerce-nellopay') . '</a>';
        }
        return $links;
    }

    public function privacy_policy(): void
    {
        if (! function_exists('wp_add_privacy_policy_content')) {
            return;
        }
        wp_add_privacy_policy_content(
            __('Nello Pay', 'buckmerce-nellopay'),
            '<p>' . esc_html__('When a customer chooses Pay by Bank, this store sends the order amount and currency, a payment message with the order number, the store name and internal order references to Nello Pay, a payment service of Neonomics AS, to create the payment. The store does not send the customer’s name, email address or postal address. The customer then chooses their bank and approves the payment inside Nello Pay and their bank; bank login credentials are never shared with this store. Neonomics processes this data under its own terms and privacy policy (https://www.neonomics.io/). The store keeps Nello Pay payment identifiers and statuses on the order for accounting and dispute handling.', 'buckmerce-nellopay') . '</p>'
        );
    }
}

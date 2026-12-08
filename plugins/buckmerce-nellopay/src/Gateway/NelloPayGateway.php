<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Gateway;

use Buckmerce\NelloPay\Admin\ConfigurationStatus;
use Buckmerce\NelloPay\Admin\ConnectionTester;
use Buckmerce\NelloPay\Admin\HealthPage;
use Buckmerce\NelloPay\Container;
use Buckmerce\NelloPay\Exception\PluginException;
use Buckmerce\NelloPay\Exception\CheckoutStillOpenException;
use Buckmerce\NelloPay\Exception\ConfigurationException;
use Buckmerce\NelloPay\Exception\PaymentAttemptBusyException;
use Buckmerce\NelloPay\Logging\Logger;
use Buckmerce\NelloPay\NelloPay\Checkout\CheckoutRequest;
use Buckmerce\NelloPay\NelloPay\Market;
use Buckmerce\NelloPay\NelloPay\Webhook\WebhookAuthenticator;
use Buckmerce\NelloPay\Payment\StartResult;
use Buckmerce\NelloPay\REST\RestRoutes;
use Buckmerce\NelloPay\Settings\Settings;

/**
 * WooCommerce adapter: settings, availability and process_payment() coordination.
 * It contains no Nello Pay wire-format code.
 *
 * Nello Pay has no refund API, so the gateway does not declare refund support: a refund is
 * sent by bank transfer and recorded in WooCommerce as a manual refund (ADR-0010).
 */
final class NelloPayGateway extends \WC_Payment_Gateway
{
    private const RESET_SECRET_PREFIX = 'bmnp_reset_';

    public function __construct()
    {
        $this->id = Settings::GATEWAY_ID;
        $this->method_title = __('Nello Pay', 'buckmerce-nellopay');
        $this->method_description = __('Pay by Bank through Nello Pay. Customers choose their bank and approve the payment in the Nello Pay checkout; orders are updated from Nello Pay\'s authenticated payment status webhook.', 'buckmerce-nellopay');
        $this->has_fields = false;
        $this->supports = array('products');
        $this->icon = BUCKMERCE_NELLOPAY_URL . 'assets/pay-by-bank.svg';
        $this->init_form_fields();
        $this->init_settings();
        $this->title = $this->get_option('title', __('Pay by Bank', 'buckmerce-nellopay'));
        $this->description = $this->get_option('description', __('Securely pay directly from your bank account.', 'buckmerce-nellopay'));
        add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
    }

    public function init_form_fields(): void
    {
        $this->form_fields = array(
            'general' => array('title' => __('General', 'buckmerce-nellopay'), 'type' => 'title', 'description' => __('Disabling Pay by Bank only hides it at checkout. Bank payments that already started keep being processed.', 'buckmerce-nellopay')),
            'enabled' => array('title' => __('Enable/Disable', 'buckmerce-nellopay'), 'type' => 'checkbox', 'label' => __('Offer Pay by Bank at checkout', 'buckmerce-nellopay'), 'default' => 'no'),
            'title' => array('title' => __('Title', 'buckmerce-nellopay'), 'type' => 'text', 'default' => __('Pay by Bank', 'buckmerce-nellopay'), 'desc_tip' => true, 'description' => __('Payment method name shown at checkout.', 'buckmerce-nellopay')),
            'description' => array('title' => __('Description', 'buckmerce-nellopay'), 'type' => 'textarea', 'default' => __('Securely pay directly from your bank account.', 'buckmerce-nellopay'), 'desc_tip' => true, 'description' => __('Shown below the payment method at checkout.', 'buckmerce-nellopay')),
            'nellopay' => array('title' => __('Nello Pay connection', 'buckmerce-nellopay'), 'type' => 'title', 'description' => __('The API key is in the Nello Pay Merchant Portal under Company settings → Integration. Sandbox and Production have separate keys.', 'buckmerce-nellopay')),
            'environment' => array('title' => __('Environment', 'buckmerce-nellopay'), 'type' => 'select', 'default' => 'sandbox', 'options' => array('sandbox' => __('Sandbox (test, no real money)', 'buckmerce-nellopay'), 'production' => __('Production (real money)', 'buckmerce-nellopay')), 'description' => __('Production moves real money and requires HTTPS.', 'buckmerce-nellopay')),
            'api_key' => array('title' => __('API key', 'buckmerce-nellopay'), 'type' => 'bmnp_secret', 'default' => '', 'description' => __('Use the API key of the selected environment. Leave blank when saving to keep the stored key.', 'buckmerce-nellopay')),
            'country' => array('title' => __('Market', 'buckmerce-nellopay'), 'type' => 'select', 'default' => self::default_country(), 'options' => array('' => __('Select a market…', 'buckmerce-nellopay')) + Market::labels(), 'description' => __('The country whose banks Nello Pay offers to your customers. Pay by Bank is available for orders in the currency of this market only.', 'buckmerce-nellopay')),
            'webhook' => array('title' => __('Webhook', 'buckmerce-nellopay'), 'type' => 'title', 'description' => __('Nello Pay confirms every payment through the webhook; without it no order is ever marked paid. In the Merchant Portal open Company settings → Webhook and enter the webhook URL shown above together with the key you set here.', 'buckmerce-nellopay')),
            'webhook_key' => array('title' => __('Webhook key', 'buckmerce-nellopay'), 'type' => 'bmnp_secret', 'default' => '', 'generate' => true, 'description' => __('A secret of 16 to 128 characters without spaces that you choose. Enter exactly the same value as the API key of the webhook in the Merchant Portal. Leave blank when saving to keep the stored key.', 'buckmerce-nellopay')),
            'checkout' => array('title' => __('Nello Pay checkout', 'buckmerce-nellopay'), 'type' => 'title'),
            'client_name' => array('title' => __('Store name in Nello Pay', 'buckmerce-nellopay'), 'type' => 'text', 'default' => '', 'placeholder' => wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES), 'custom_attributes' => array('maxlength' => (string) CheckoutRequest::CLIENT_NAME_MAX), 'description' => __('The name your customers see while they pay. Leave empty to use the site title.', 'buckmerce-nellopay')),
            'remittance_template' => array('title' => __('Payment message', 'buckmerce-nellopay'), 'type' => 'text', 'default' => CheckoutRequest::DEFAULT_REMITTANCE_TEMPLATE, 'custom_attributes' => array('maxlength' => '140'), 'description' => __('The message attached to the bank payment. {order_number} is replaced by the order number. Banks limit its length (10 characters in Sweden, 20 in Denmark, 140 elsewhere); when your text does not fit, the order number alone is sent. Never put personal data here.', 'buckmerce-nellopay')),
            'background' => array('title' => __('Background processing', 'buckmerce-nellopay'), 'type' => 'title', 'description' => __('Every webhook update is stored before Nello Pay is answered and is applied right away; anything left is finished by a background job every 15 minutes (WooCommerce Action Scheduler). This cannot be turned off while payments are open.', 'buckmerce-nellopay')),
            'advanced' => array('title' => __('Advanced and logging', 'buckmerce-nellopay'), 'type' => 'title'),
            'debug' => array('title' => __('Debug logging', 'buckmerce-nellopay'), 'type' => 'checkbox', 'label' => __('Write redacted debug logs (WooCommerce → Status → Logs)', 'buckmerce-nellopay'), 'default' => 'no'),
            'delete_data_on_uninstall' => array('title' => __('Uninstall cleanup', 'buckmerce-nellopay'), 'type' => 'checkbox', 'label' => __('Delete the Nello Pay settings, webhook history and tables when the plugin is deleted', 'buckmerce-nellopay'), 'default' => 'no', 'description' => __('Order payment records stay on the orders for auditing. Leave this off while payments are still open.', 'buckmerce-nellopay')),
        );
    }

    /** The store's base country when Nello Pay has a market for it. */
    private static function default_country(): string
    {
        $base = function_exists('wc_get_base_location') ? wc_get_base_location() : array();
        $country = is_array($base) ? strtoupper((string) ($base['country'] ?? '')) : '';
        return Market::is_valid($country) ? $country : '';
    }

    public static function settings_url(): string
    {
        return add_query_arg(array('page' => 'wc-settings', 'tab' => 'checkout', 'section' => Settings::GATEWAY_ID), admin_url('admin.php'));
    }

    /** What the merchant enters in the Merchant Portal: the webhook address without "https://". */
    public static function webhook_address(): string
    {
        return (string) preg_replace('#^https?://#i', '', rest_url(RestRoutes::NAMESPACE . '/webhook'));
    }

    public static function enqueue_admin_assets(string $hook_suffix): void
    {
        if ('woocommerce_page_wc-settings' !== $hook_suffix) {
            return;
        }
        $section = isset($_GET['section']) && is_string($_GET['section']) ? sanitize_key(wp_unslash($_GET['section'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection.
        if (Settings::GATEWAY_ID !== $section) {
            return;
        }
        wp_enqueue_style('buckmerce-nellopay-admin', BUCKMERCE_NELLOPAY_URL . 'assets/admin-settings.css', array(), BUCKMERCE_NELLOPAY_VERSION);
        wp_enqueue_script('buckmerce-nellopay-admin', BUCKMERCE_NELLOPAY_URL . 'assets/admin-settings.js', array(), BUCKMERCE_NELLOPAY_VERSION, true);
        wp_add_inline_script('buckmerce-nellopay-admin', 'window.buckmerceNelloPayAdmin = ' . wp_json_encode(array(
            'copied' => __('Copied.', 'buckmerce-nellopay'),
            'copyFailed' => __('Select the text and copy it manually.', 'buckmerce-nellopay'),
            'generated' => __('A new key was generated. Copy it into the Merchant Portal, then save these settings.', 'buckmerce-nellopay'),
        )) . ';', 'before');
    }

    public function process_admin_options(): bool
    {
        $saved = parent::process_admin_options();
        delete_transient(ConnectionTester::TRANSIENT_PREFIX . get_current_user_id());
        return $saved;
    }

    /**
     * Secrets are write-only: a blank field keeps the stored value, the explicit button of the
     * field clears it, and a new value replaces it. The stored value is never rendered.
     *
     * @param mixed $value
     */
    public function validate_bmnp_secret_field(string $key, $value): string
    {
        $stored = (string) $this->get_option($key, '');
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the settings nonce before calling the field validators.
        $action = isset($_POST['save']) && is_string($_POST['save']) ? sanitize_text_field(wp_unslash($_POST['save'])) : '';
        if (self::RESET_SECRET_PREFIX . $key === $action) {
            return '';
        }
        $value = is_string($value) ? trim(wp_unslash($value)) : '';
        if ('' === $value) {
            return $stored;
        }
        if ('webhook_key' === $key) {
            if (! WebhookAuthenticator::is_acceptable_key($value)) {
                \WC_Admin_Settings::add_error(__('The webhook key was not saved: it must be 16 to 128 characters without spaces. The previous key is kept.', 'buckmerce-nellopay'));
                return $stored;
            }
            return $value;
        }
        if (! Settings::is_acceptable_api_key($value)) {
            \WC_Admin_Settings::add_error(__('The API key was not saved: it contains spaces or unsupported characters. The previous key is kept.', 'buckmerce-nellopay'));
            return $stored;
        }
        return $value;
    }

    /** @param mixed $value */
    public function validate_country_field(string $key, $value): string
    {
        $value = is_string($value) ? strtoupper(sanitize_text_field(wp_unslash($value))) : '';
        return Market::is_valid($value) ? $value : '';
    }

    /** @param mixed $value */
    public function validate_client_name_field(string $key, $value): string
    {
        return CheckoutRequest::client_name(is_string($value) ? sanitize_text_field(wp_unslash($value)) : '');
    }

    /** @param mixed $value */
    public function validate_remittance_template_field(string $key, $value): string
    {
        $value = is_string($value) ? trim(substr(sanitize_text_field(wp_unslash($value)), 0, 140)) : '';
        return '' === $value ? CheckoutRequest::DEFAULT_REMITTANCE_TEMPLATE : $value;
    }

    /**
     * Never renders the stored secret; shows only whether one is configured.
     *
     * @param array<string, mixed> $data
     */
    public function generate_bmnp_secret_html(string $key, array $data): string
    {
        $field_key = $this->get_field_key($key);
        $configured = '' !== (string) $this->get_option($key, '');
        ob_start();
        ?>
        <tr valign="top">
            <th scope="row" class="titledesc"><label for="<?php echo esc_attr($field_key); ?>"><?php echo esc_html((string) ($data['title'] ?? '')); ?></label></th>
            <td class="forminp">
                <input type="password" autocomplete="new-password" spellcheck="false" class="input-text regular-input" name="<?php echo esc_attr($field_key); ?>" id="<?php echo esc_attr($field_key); ?>" value="" placeholder="<?php echo esc_attr($configured ? '••••••••••••' : ''); ?>" aria-describedby="<?php echo esc_attr($field_key); ?>-description" />
                <?php if (true === ($data['generate'] ?? false)) : ?>
                    <button type="button" class="button button-secondary" data-bmnp-generate="<?php echo esc_attr($field_key); ?>"><?php esc_html_e('Generate a key', 'buckmerce-nellopay'); ?></button>
                    <button type="button" class="button button-secondary" data-bmnp-copy="<?php echo esc_attr($field_key); ?>" hidden><?php esc_html_e('Copy', 'buckmerce-nellopay'); ?></button>
                <?php endif; ?>
                <p class="description" id="<?php echo esc_attr($field_key); ?>-description"><?php echo esc_html((string) ($data['description'] ?? '')); ?></p>
                <?php if ($configured) : ?>
                    <p class="description bmnp-secret-status">
                        <span><?php esc_html_e('A key is stored.', 'buckmerce-nellopay'); ?></span>
                        <button type="submit" class="button button-secondary" name="save" value="<?php echo esc_attr(self::RESET_SECRET_PREFIX . $key); ?>"><?php esc_html_e('Remove stored key', 'buckmerce-nellopay'); ?></button>
                    </p>
                <?php endif; ?>
            </td>
        </tr>
        <?php
        return (string) ob_get_clean();
    }

    /** @param array<string, mixed> $form_fields */
    public function generate_settings_html($form_fields = array(), $echo = true): string
    {
        $html = $this->integration_html() . (string) parent::generate_settings_html($form_fields, false);
        if ($echo) {
            echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every dynamic value is escaped by the renderers.
        }
        return $html;
    }

    private function integration_html(): string
    {
        $settings = Settings::load();
        $status = ConfigurationStatus::evaluate($settings);
        $test_url = wp_nonce_url(admin_url('admin-post.php?action=' . ConnectionTester::ACTION), ConnectionTester::ACTION);
        $result = get_transient(ConnectionTester::TRANSIENT_PREFIX . get_current_user_id());
        ob_start();
        ?>
        <tr valign="top" class="bmnp-integration"><td colspan="2" class="forminp">
        <div class="bmnp-status-panel bmnp-status-panel--<?php echo esc_attr($status['level']); ?>" role="region" aria-labelledby="bmnp-status-heading">
            <h3 id="bmnp-status-heading">
                <?php esc_html_e('Status', 'buckmerce-nellopay'); ?>:
                <span class="bmnp-badge bmnp-badge--<?php echo esc_attr($status['level']); ?>"><?php echo esc_html($status['label']); ?></span>
                <span class="bmnp-badge bmnp-badge--<?php echo esc_attr($settings->is_production() ? 'production' : 'sandbox'); ?>"><?php echo esc_html($settings->is_production() ? __('Production', 'buckmerce-nellopay') : __('Sandbox', 'buckmerce-nellopay')); ?></span>
            </h3>
            <ul class="bmnp-checklist">
                <?php foreach ($status['checks'] as $check) : ?>
                    <li class="bmnp-check bmnp-check--<?php echo esc_attr($check['result']); ?>">
                        <span class="bmnp-check__result"><?php echo esc_html(ConfigurationStatus::result_label($check['result'])); ?></span>
                        <span class="bmnp-check__label"><?php echo esc_html($check['label']); ?></span>
                        <?php if ('' !== $check['help']) : ?>
                            <span class="bmnp-check__help"><?php echo esc_html($check['help']); ?></span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p>
                <a class="button button-secondary" href="<?php echo esc_url($test_url); ?>"><?php esc_html_e('Test connection', 'buckmerce-nellopay'); ?></a>
                <a class="button button-link" href="<?php echo esc_url(HealthPage::url()); ?>"><?php esc_html_e('Open Nello Pay Health', 'buckmerce-nellopay'); ?></a>
            </p>
            <?php if (is_array($result)) : ?>
                <p class="bmnp-status <?php echo 'connected' === ($result['status'] ?? '') ? 'bmnp-status--ok' : 'bmnp-status--warning'; ?>" role="status"><?php echo esc_html(ConnectionTester::message($result)); ?></p>
            <?php endif; ?>
            <div class="bmnp-copy-field">
                <label for="bmnp-webhook-url"><strong><?php esc_html_e('Webhook URL', 'buckmerce-nellopay'); ?></strong></label>
                <input type="text" readonly class="large-text code" id="bmnp-webhook-url" value="<?php echo esc_attr(self::webhook_address()); ?>" aria-describedby="bmnp-webhook-help" />
                <button type="button" class="button button-secondary" data-bmnp-copy="bmnp-webhook-url"><?php esc_html_e('Copy', 'buckmerce-nellopay'); ?></button>
            </div>
            <p class="description" id="bmnp-webhook-help"><?php esc_html_e('In the Nello Pay Merchant Portal open Company settings → Webhook, paste this URL (the portal adds https:// itself) and enter your webhook key as its API key. Sandbox and Production are configured separately in the portal. Nello Pay can only reach a site that is publicly available over HTTPS.', 'buckmerce-nellopay'); ?></p>
            <p class="screen-reader-text" data-bmnp-copy-status aria-live="polite"></p>
        </div>
        </td></tr>
        <?php
        return (string) ob_get_clean();
    }

    /** WooCommerce opens the settings instead of enabling the gateway while it cannot work. */
    public function needs_setup(): bool
    {
        return array() !== GatewayAvailability::setup_problems(Settings::load());
    }

    public function is_available(): bool
    {
        if (! parent::is_available()) {
            return false;
        }
        $order = $this->order_being_paid();
        return array() === GatewayAvailability::problems(Settings::load(), null === $order ? get_woocommerce_currency() : (string) $order->get_currency(), GatewayAvailability::site_uses_https());
    }

    /** @return array{result:string, redirect?:string} */
    public function process_payment($order_id): array
    {
        $order = wc_get_order($order_id);
        if (! $order instanceof \WC_Order) {
            wc_add_notice(__('We could not find this order.', 'buckmerce-nellopay'), 'error');
            return array('result' => 'failure');
        }
        try {
            $start = ( new Container() )->attempts()->start($order);
            // A customer who already approved a bank payment sees the order instead of paying twice.
            $redirect = StartResult::AUTHORIZED === $start->outcome ? $order->get_checkout_order_received_url() : $start->redirect_url;
            return array('result' => 'success', 'redirect' => $redirect);
        } catch (CheckoutStillOpenException $exception) {
            wc_add_notice(sprintf(
                /* translators: %d: number of minutes */
                __('A bank payment for this order is waiting for your approval at your bank. Approve it there, or try again in about %d min.', 'buckmerce-nellopay'),
                max(1, (int) ceil($exception->retry_after_seconds / 60))
            ), 'error');
        } catch (PaymentAttemptBusyException $exception) {
            wc_add_notice(__('Your bank payment is already being prepared. Please wait a few seconds and try again.', 'buckmerce-nellopay'), 'error');
        } catch (ConfigurationException $exception) {
            ( new Logger() )->log('error', 'gateway_misconfigured', array('order_id' => $order->get_id(), 'error_code' => Logger::fingerprint($exception->getMessage())));
            wc_add_notice(__('Pay by Bank is temporarily unavailable. Please choose another payment method.', 'buckmerce-nellopay'), 'error');
        } catch (PluginException $exception) {
            ( new Logger() )->log('warning', 'payment_start_failed', array('order_id' => $order->get_id(), 'error_code' => Logger::fingerprint($exception->getMessage())));
            wc_add_notice(__('We could not start the bank payment. Please try again or choose another payment method.', 'buckmerce-nellopay'), 'error');
        }
        return array('result' => 'failure');
    }

    /** The order of the WooCommerce order-pay screen, when availability is evaluated there. */
    private function order_being_paid(): ?\WC_Order
    {
        $order_id = absint(get_query_var('order-pay'));
        if ($order_id < 1) {
            return null;
        }
        $order = wc_get_order($order_id);
        return $order instanceof \WC_Order ? $order : null;
    }
}

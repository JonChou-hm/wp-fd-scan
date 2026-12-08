<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exceptions are displayed only by the escaped administrator notice.

/** Both checkout presentations use the existing Maildroppa double-opt-in delivery. */
final class WooCommerce_Signups
{
    public const OPTION_KEY = 'maildroppa_woocommerce_signup';
    public const EVENT_KEY = 'wordpress.woocommerce_signup';
    private const ORDER_REQUEST_META = '_maildroppa_newsletter_request';
    private const BLOCK_FIELD_PREFIX = 'maildroppa/newsletter-';

    private WooCommerce_Connection $connection;
    private WordPress_Event_Deliveries $deliveries;
    private Api_Client $apiClient;
    private Settings $settings;

    public function __construct(WooCommerce_Connection $connection, WordPress_Event_Deliveries $deliveries, Api_Client $apiClient, Settings $settings)
    {
        $this->connection = $connection;
        $this->deliveries = $deliveries;
        $this->apiClient = $apiClient;
        $this->settings = $settings;
    }

    public function register(): void
    {
        add_action('woocommerce_after_order_notes', [$this, 'render_classic']);
        add_action('woocommerce_checkout_order_processed', [$this, 'classic_submitted'], 10, 3);
        add_action('woocommerce_init', [$this, 'register_block_field']);
        add_action('woocommerce_store_api_checkout_order_processed', [$this, 'block_submitted']);
        add_action('admin_post_maildroppa_woocommerce', [$this, 'save_admin']);
        add_action('before_woocommerce_init', static function (): void {
            if (class_exists('Automattic\\WooCommerce\\Utilities\\FeaturesUtil')) {
                \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', MAILDROPPA_PLUGIN_FILE, true);
                \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', MAILDROPPA_PLUGIN_FILE, true);
            }
        });
    }

    public function configuration(): array
    {
        $configuration = get_option(self::OPTION_KEY, []);
        return is_array($configuration) ? $configuration : [];
    }

    public static function clear(): void
    {
        delete_option(self::OPTION_KEY);
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Explicit shop revocation removes only this shop's newsletter queue, including pending payloads.
        $removed = $wpdb->delete($wpdb->prefix . 'maildroppa_event_deliveries', ['event_key' => self::EVENT_KEY], ['%s']);
        if ($removed === false) {
            throw new \RuntimeException('PLUGIN_SIGNUP_STORAGE_UNAVAILABLE');
        }
    }

    public static function still_enabled(array $payload, Settings $settings): bool
    {
        $configuration = get_option(self::OPTION_KEY, []);
        return is_array($configuration) && $configuration !== []
            && (new WooCommerce_Connection($settings))->newsletter_delivery_allowed()
            && hash_equals(self::context($configuration), $payload['context']);
    }

    private static function context(array $configuration): string
    {
        return hash('sha256', wp_json_encode($configuration));
    }

    private function active(array $configuration): bool
    {
        return $configuration !== [] && $this->connection->ready()
            && $configuration['accountIdentity'] === $this->settings->account_identity()
            && $configuration['siteUrl'] === WooCommerce_Connection::site_url()
            && $configuration['apiOrigin'] === $this->settings->get_api_base_url();
    }

    public function render_classic(): void
    {
        $configuration = $this->configuration();
        if (! $this->active($configuration)) {
            return;
        }
        woocommerce_form_field('maildroppa_newsletter', [
            'type' => 'checkbox', 'label' => $this->consent($configuration), 'required' => false,
        ], false);
        echo '<input type="hidden" name="maildroppa_newsletter_context" value="' . esc_attr(self::context($configuration)) . '">';
    }

    public function register_block_field(): void
    {
        $configuration = $this->configuration();
        if (! $this->active($configuration) || ! function_exists('woocommerce_register_additional_checkout_field')) {
            return;
        }
        woocommerce_register_additional_checkout_field([
            'id' => $this->block_field_id($configuration), 'label' => $this->consent($configuration),
            'location' => 'order', 'type' => 'checkbox', 'required' => false,
        ]);
    }

    public function classic_submitted(int $orderId, array $postedData, $order): void
    {
        unset($orderId, $postedData);
        $configuration = $this->configuration();
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verifies its checkout nonce and validates the order before this success hook.
        $context = isset($_POST['maildroppa_newsletter_context']) && is_string($_POST['maildroppa_newsletter_context']) ? sanitize_text_field(wp_unslash($_POST['maildroppa_newsletter_context'])) : '';
        $consent = isset($_POST['maildroppa_newsletter']) && is_string($_POST['maildroppa_newsletter']) && sanitize_text_field(wp_unslash($_POST['maildroppa_newsletter'])) === '1';
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        if ($consent && $this->active($configuration) && hash_equals(self::context($configuration), $context)) {
            $this->queue($order, $configuration);
        }
    }

    public function block_submitted($order): void
    {
        $configuration = $this->configuration();
        if (! $this->active($configuration)) {
            return;
        }
        // Order-scoped metadata avoids inheriting a newsletter opt-in from the customer's profile.
        if ($order->get_meta('_wc_other/' . $this->block_field_id($configuration), true) === '1') {
            $this->queue($order, $configuration);
        }
    }

    private function block_field_id(array $configuration): string
    {
        // A changed consent or topic configuration cannot authorize an older checkout presentation.
        return self::BLOCK_FIELD_PREFIX . substr(self::context($configuration), 0, 24);
    }

    private function consent(array $configuration): string
    {
        return $configuration['consent'] . ' (' . implode(', ', array_column($configuration['topics'], 'label')) . ')';
    }

    private function queue($order, array $configuration): void
    {
        if ($order->get_meta(self::ORDER_REQUEST_META, true) !== '') {
            return;
        }
        $email = $order->get_billing_email();
        if (! is_email($email)) {
            return;
        }
        // One stable signup per accepted order, including concurrent Store API/payment retries.
        $identity = hash('sha256', self::context($configuration) . '\n' . (string) $order->get_id());
        $requestId = substr($identity, 0, 8) . '-' . substr($identity, 8, 4) . '-4' . substr($identity, 13, 3)
            . '-8' . substr($identity, 17, 3) . '-' . substr($identity, 20, 12);
        try {
            $this->deliveries->queue_woocommerce_signup($requestId, self::context($configuration), $configuration['credentialId'], [
                'email' => $email, 'firstName' => $order->get_billing_first_name(), 'fields' => [],
                'topicIds' => array_column($configuration['topics'], 'id'), 'gdprAgreement' => $this->consent($configuration),
                'consentSource' => 'WooCommerce checkout: ' . WooCommerce_Connection::site_url(),
            ]);
            $order->update_meta_data(self::ORDER_REQUEST_META, $requestId);
            $order->save_meta_data();
        } catch (\RuntimeException $exception) {
            // Newsletter delivery must not reject an otherwise valid purchase.
            $order->add_order_note(__('Newsletter signup could not be saved.', 'maildroppa'));
        }
    }

    public function save_admin(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission for this action.', 'maildroppa'), '', ['response' => 403]);
        }
        check_admin_referer('maildroppa_woocommerce');
        $operation = isset($_POST['operation']) && is_string($_POST['operation']) ? sanitize_key(wp_unslash($_POST['operation'])) : '';
        try {
            switch ($operation) {
                case 'pair':
                    $this->connection->pair(isset($_POST['pairing_code']) && is_string($_POST['pairing_code']) ? sanitize_text_field(wp_unslash($_POST['pairing_code'])) : '');
                    break;
                case 'refresh':
                    $this->connection->check();
                    break;
                case 'disconnect':
                    $this->connection->disconnect();
                    break;
                case 'signup':
                    $this->save_configuration();
                    break;
                default:
                    throw new \UnexpectedValueException(__('Invalid request.', 'maildroppa'));
            }
        } catch (\RuntimeException $exception) {
            set_transient('maildroppa_woocommerce_notice_' . get_current_user_id(), $exception->getMessage(), MINUTE_IN_SECONDS);
        }
        wp_safe_redirect(Admin::settings_tab_url('woocommerce'));
        exit;
    }

    private function save_configuration(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- The only caller verifies the Maildroppa admin nonce and capability.
        if (empty($_POST['newsletter_enabled'])) {
            self::clear();
            return;
        }
        if (! $this->connection->ready() || ! $this->apiClient->wordpress_signup_available()) {
            throw new \UnexpectedValueException(__('The Maildroppa server needs the WordPress signup API before this integration can be enabled.', 'maildroppa'));
        }
        $consent = isset($_POST['consent']) && is_string($_POST['consent']) ? sanitize_textarea_field(wp_unslash($_POST['consent'])) : '';
        $topicIds = isset($_POST['topics']) && is_array($_POST['topics']) ? array_values(array_unique(array_map('sanitize_text_field', wp_unslash($_POST['topics'])))) : [];
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        $result = $this->apiClient->get_topics();
        $topics = [];
        foreach ($result['data']['topics'] ?? [] as $topic) {
            if ($topic['status'] === 'ACTIVE' && in_array($topic['id'], $topicIds, true)) {
                $topics[] = ['id' => $topic['id'], 'label' => $topic['label']];
            }
        }
        if ($consent === '') {
            throw new \UnexpectedValueException(__('Enter the newsletter consent text.', 'maildroppa'));
        }
        if (! $result['ok'] || $topics === [] || count($topics) !== count($topicIds)) {
            throw new \UnexpectedValueException(__('Choose active subscription topics.', 'maildroppa'));
        }
        $configuration = [
            'consent' => $consent, 'topics' => $topics, 'accountIdentity' => $this->settings->account_identity(),
            'apiOrigin' => $this->settings->get_api_base_url(), 'siteUrl' => WooCommerce_Connection::site_url(),
            'credentialId' => $this->connection->credential_id(),
        ];
        // Consent changes end queued work instead of authorizing it with a different agreement.
        if ($configuration !== $this->configuration()) {
            self::clear();
            update_option(self::OPTION_KEY, $configuration, false);
        }
    }
}

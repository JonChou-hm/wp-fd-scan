<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

/** Product alerts use the existing Maildroppa confirmation purpose, separate from newsletter signup. */
final class WooCommerce_Stock_Notices
{
    private WooCommerce_Connection $connection;
    private string $message = '';
    private bool $accepted = false;

    public function __construct(WooCommerce_Connection $connection)
    {
        $this->connection = $connection;
    }

    public function register(): void
    {
        add_action('woocommerce_single_product_summary', [$this, 'render'], 31);
        add_action('template_redirect', [$this, 'submit']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue']);
    }

    public function enqueue(): void
    {
        if (WooCommerce_Connection::available() && is_product() && $this->connection->newsletter_delivery_allowed()) {
            wp_enqueue_script('maildroppa-stock-notices', MAILDROPPA_PLUGIN_URL . 'assets/js/woocommerce-stock-notices.js',
                ['jquery', 'wc-add-to-cart-variation'], MAILDROPPA_VERSION, true);
        }
    }

    private function language(string $fallback = 'en'): string
    {
        $locale = strtolower(determine_locale());
        if (str_starts_with($locale, 'de')) {
            return 'de';
        }
        return str_starts_with($locale, 'en') ? 'en' : $fallback;
    }

    private function configuration(): ?array
    {
        if (! $this->connection->newsletter_delivery_allowed()) {
            return null;
        }
        $cacheKey = 'maildroppa_stock_form_' . hash('sha256', $this->connection->credential_id());
        $cached = get_transient($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }
        try {
            $response = $this->connection->stock_notice($this->language());
        } catch (\RuntimeException $exception) {
            return null;
        }
        $data = $response['data'];
        if ($response['status'] !== 200 || ! is_array($data) || ! is_bool($data['formEnabled'] ?? null)
            || ! in_array($data['defaultLanguage'] ?? '', ['de', 'en'], true) || ! array_key_exists('issue', $data)) {
            return null;
        }
        set_transient($cacheKey, $data, MINUTE_IN_SECONDS);
        return $data;
    }

    public function render(): void
    {
        global $product;
        if (! $product || ! $product->is_type(['simple', 'variable'])) {
            return;
        }
        if ($this->message !== '') {
            echo '<p role="status" class="maildroppa-stock-notice-result">' . esc_html($this->message) . '</p>';
        }
        if ($this->accepted || ($product->is_type('simple') && $product->is_in_stock())) {
            return;
        }
        $configuration = $this->configuration();
        if ($configuration === null || ! $configuration['formEnabled']) {
            return;
        }
        $productId = $product->get_id();
        $variantId = $product->is_type('simple') ? $productId : 0;
        echo '<form method="post" class="maildroppa-stock-notice" id="maildroppa-stock-notice" action="' . esc_url(get_permalink($productId) . '#maildroppa-stock-notice') . '"' . ($variantId === 0 ? ' hidden' : '') . '>';
        echo '<h3>' . esc_html__('Notify me when available', 'maildroppa') . '</h3><p>' . esc_html__('Confirm your request by email to receive an availability alert for this product.', 'maildroppa') . '</p>';
        echo '<input type="hidden" name="maildroppa_stock_request" value="1"><input type="hidden" name="product_id" value="' . esc_attr((string) $productId) . '"><input type="hidden" name="variant_id" value="' . esc_attr((string) $variantId) . '">';
        wp_nonce_field('maildroppa_stock_notice_' . $productId);
        echo '<p><label for="maildroppa-stock-email">' . esc_html__('Email address', 'maildroppa') . '</label><input type="email" id="maildroppa-stock-email" name="email" autocomplete="email" required></p><button type="submit">' . esc_html__('Request availability alert', 'maildroppa') . '</button></form>';
    }

    public function submit(): void
    {
        if (! WooCommerce_Connection::available() || ! is_product()) {
            return;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Presence checks precede the product-bound nonce check below.
        if (! isset($_POST['maildroppa_stock_request'])) {
            return;
        }
        $productId = isset($_POST['product_id']) && is_string($_POST['product_id']) ? absint(wp_unslash($_POST['product_id'])) : 0;
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        check_admin_referer('maildroppa_stock_notice_' . $productId);
        nocache_headers();
        $email = isset($_POST['email']) && is_string($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $variantId = isset($_POST['variant_id']) && is_string($_POST['variant_id']) ? absint(wp_unslash($_POST['variant_id'])) : 0;
        if (! is_email($email)) {
            $this->message = __('Enter a valid email address.', 'maildroppa');
            return;
        }
        $product = wc_get_product($productId);
        $variant = wc_get_product($variantId);
        if ($productId !== get_queried_object_id() || ! $product || ! $variant || $product->get_status() !== 'publish'
            || (! $product->is_type('simple') && (! $product->is_type('variable') || $variant->get_parent_id() !== $productId))
            || ($product->is_type('simple') && $productId !== $variantId)) {
            $this->message = __('Choose an unavailable product option.', 'maildroppa');
            return;
        }
        if ($variant->is_in_stock()) {
            $this->accepted = true;
            $this->message = __('This product option is currently available. You can add it to your cart.', 'maildroppa');
            return;
        }
        $configuration = $this->configuration();
        if ($configuration === null || ! $configuration['formEnabled']) {
            $this->message = __('Availability alerts are unavailable. Contact the shop for product availability.', 'maildroppa');
            return;
        }
        $visitorIp = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        if ($visitorIp === '') {
            $this->message = __('Availability alerts are unavailable. Contact the shop for product availability.', 'maildroppa');
            return;
        }
        try {
            $response = $this->connection->stock_notice($this->language($configuration['defaultLanguage']), [
                'productId' => (string) $productId, 'variantId' => (string) $variantId,
                'email' => $email, 'visitorIp' => $visitorIp,
            ]);
        } catch (\RuntimeException $exception) {
            $this->message = __('Availability alerts are unavailable. Contact the shop for product availability.', 'maildroppa');
            return;
        }
        $data = $response['data'];
        if ($response['status'] === 202 && is_array($data) && ($data['result'] ?? '') === 'CONFIRMATION_REQUESTED') {
            $this->accepted = true;
            $this->message = __('Your request is awaiting email confirmation.', 'maildroppa');
        } elseif ($response['status'] === 200 && is_array($data) && ($data['result'] ?? '') === 'AVAILABLE') {
            $this->accepted = true;
            $this->message = __('This product option is currently available. You can add it to your cart.', 'maildroppa');
        } elseif ($response['status'] === 429) {
            $this->message = sprintf(
                /* translators: %d: seconds until the service permits another request. */
                __('Please wait %d seconds before requesting another availability alert.', 'maildroppa'),
                $response['retryAfterSeconds']
            );
        } else {
            $this->message = __('Availability alerts are unavailable. Contact the shop for product availability.', 'maildroppa');
        }
    }
}

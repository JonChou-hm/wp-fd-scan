<?php

defined('ABSPATH') || exit;

use OneGoghPay\Core\ApiClient;
use OneGoghPay\Core\ApiException;
use OneGoghPay\Core\InvoiceOutcome;
use OneGoghPay\Core\OrderDecision;
use OneGoghPay\Core\RateTable;
use OneGoghPay\Core\WebhookEvent;
use OneGoghPay\Core\WebhookVerifier;

/**
 * Pay with crypto through 1GOGH: the order total is converted to USD by the merchant's rate,
 * a USD invoice is created and the buyer is sent to the 1GOGH payment page to pick the coin.
 */
class OneGogh_Gateway extends WC_Payment_Gateway
{
    const ID = 'onegogh_crypto';
    const LOG_SOURCE = 'onegogh-crypto';

    // Every invoice ever issued for the order: a buyer may pay an older one after retrying.
    const META_INVOICE_IDS = '_onegogh_invoice_ids';
    const META_INVOICE_ID = '_onegogh_invoice_id';
    const META_CHECKOUT_URL = '_onegogh_checkout_url';
    const META_AMOUNT_USD = '_onegogh_amount_usd';
    const META_ATTEMPT = '_onegogh_attempt';

    const HEADER_SIGNATURE = 'HTTP_X_WEBHOOK_SIGNATURE';
    const HEADER_TIMESTAMP = 'HTTP_X_WEBHOOK_TIMESTAMP';

    /** @var string[] order statuses a webhook may still move */
    const OPEN_ORDER_STATUSES = ['pending', 'on-hold', 'failed'];

    /**
     * @return void
     */
    public function __construct()
    {
        $this->id = self::ID;
        $this->has_fields = false;
        $this->method_title = __('1GOGH Crypto', '1gogh-crypto-payments');
        $this->method_description = __('Accept crypto through 1GOGH. The order total is converted to USD by your rates; the buyer chooses the coin on the 1GOGH payment page.', '1gogh-crypto-payments');
        $this->supports = ['products'];

        $this->init_form_fields();
        $this->init_settings();
        $this->title = $this->get_option('title');
        $this->description = $this->get_option('description');

        add_action('woocommerce_update_options_payment_gateways_' . $this->id, [$this, 'process_admin_options']);
        add_action('woocommerce_api_' . self::ID, [$this, 'handle_webhook']);
        add_action('woocommerce_thankyou_' . self::ID, [$this, 'sync_on_return']);
    }

    /**
     * @return void
     */
    public function init_form_fields()
    {
        $this->form_fields = [
            'enabled' => [
                'title' => __('Enable', '1gogh-crypto-payments'),
                'type' => 'checkbox',
                'label' => __('Enable crypto payments through 1GOGH', '1gogh-crypto-payments'),
                'default' => 'no',
            ],
            'title' => [
                'title' => __('Title', '1gogh-crypto-payments'),
                'type' => 'text',
                'default' => __('Pay with crypto', '1gogh-crypto-payments'),
                'desc_tip' => true,
                'description' => __('Shown to the buyer at checkout.', '1gogh-crypto-payments'),
            ],
            'description' => [
                'title' => __('Description', '1gogh-crypto-payments'),
                'type' => 'textarea',
                'default' => __('USDT, BTC, ETH and other coins. You will choose the coin on the next page.', '1gogh-crypto-payments'),
            ],
            'api_key' => [
                'title' => __('API Key', '1gogh-crypto-payments'),
                'type' => 'text',
                'description' => __('From your 1GOGH Business cabinet → API keys.', '1gogh-crypto-payments'),
            ],
            'api_secret' => [
                'title' => __('API Secret', '1gogh-crypto-payments'),
                'type' => 'password',
            ],
            'webhook_secret' => [
                'title' => __('Webhook Secret', '1gogh-crypto-payments'),
                'type' => 'password',
                'description' => sprintf(
                    /* translators: %s: webhook URL */
                    __('Optional but recommended. Notifications arrive at %s — set automatically on every invoice.', '1gogh-crypto-payments'),
                    '<code>' . esc_html(WC()->api_request_url(self::ID)) . '</code>'
                ),
            ],
            'rates' => [
                'title' => __('Exchange rates', '1gogh-crypto-payments'),
                'type' => 'textarea',
                'css' => 'min-height:110px;font-family:monospace',
                'placeholder' => "UAH=46\nEUR=0.92",
                'description' => sprintf(
                    /* translators: %s: store currency code */
                    __('How many units of a currency make 1 USD, one per line: <code>UAH=46</code>. USD needs no line. A currency without a rate hides this payment method. Store currency: %s.', '1gogh-crypto-payments'),
                    '<code>' . esc_html(get_woocommerce_currency()) . '</code>'
                ),
            ],
            'api_base_url' => [
                'title' => __('API URL', '1gogh-crypto-payments'),
                'type' => 'text',
                'default' => ApiClient::DEFAULT_BASE_URL,
                'desc_tip' => true,
                'description' => __('Leave as is unless 1GOGH support tells you otherwise.', '1gogh-crypto-payments'),
            ],
            'debug' => [
                'title' => __('Debug log', '1gogh-crypto-payments'),
                'type' => 'checkbox',
                'label' => sprintf(
                    /* translators: %s: log source name */
                    __('Log every API call and webhook (WooCommerce → Status → Logs, source "%s")', '1gogh-crypto-payments'),
                    self::LOG_SOURCE
                ),
                'default' => 'no',
            ],
        ];
    }

    /**
     * Keep the rates as typed, but say which lines will be ignored.
     *
     * @param string $key
     * @param string|null $value
     * @return string
     */
    public function validate_rates_field($key, $value)
    {
        $value = $this->validate_textarea_field($key, $value);
        $invalid = (new RateTable((string) $value))->invalidLines();
        if ($invalid) {
            WC_Admin_Settings::add_error(sprintf(
                /* translators: %s: list of rate lines */
                __('These rate lines are not understood and are ignored: %s. Use the form UAH=46.', '1gogh-crypto-payments'),
                implode(', ', $invalid)
            ));
        }

        return $value;
    }

    /**
     * The API URL must be an https URL; anything else falls back to the default.
     *
     * @param string $key
     * @param string|null $value
     * @return string
     */
    public function validate_api_base_url_field($key, $value)
    {
        $url = esc_url_raw(trim((string) $value), ['https']);
        if ($url === '' || !wp_parse_url($url, PHP_URL_HOST)) {
            if (trim((string) $value) !== '') {
                WC_Admin_Settings::add_error(__('The API URL must start with https://. The default URL is used instead.', '1gogh-crypto-payments'));
            }

            return ApiClient::DEFAULT_BASE_URL;
        }

        return untrailingslashit($url);
    }

    /**
     * Hidden while unconfigured or when the store currency has no rate.
     *
     * @return bool
     */
    public function is_available()
    {
        if (!parent::is_available() || !$this->get_option('api_key') || !$this->get_option('api_secret')) {
            return false;
        }

        return $this->rates()->supports($this->checkout_currency());
    }

    /**
     * @param int $order_id
     * @return array{result: string, redirect?: string}
     */
    public function process_payment($order_id)
    {
        $order = wc_get_order($order_id);
        $amountUsd = $this->rates()->toUsd($order->get_total(), $order->get_currency());
        if ($amountUsd === null) {
            wc_add_notice(__('Crypto payment is not available for this currency.', '1gogh-crypto-payments'), 'error');

            return ['result' => 'failure'];
        }

        try {
            $reusable = $this->reusable_checkout_url($order, $amountUsd);
            if ($reusable) {
                return ['result' => 'success', 'redirect' => $reusable];
            }

            $created = $this->create_invoice($order, $amountUsd);
        } catch (ApiException $e) {
            $this->log('error', 'Invoice creation failed for order ' . $order->get_id() . ': ' . $e->getMessage(), ['code' => $e->getErrorCode(), 'http' => $e->getHttpStatus()]);
            wc_add_notice(sprintf(
                /* translators: %s: error from the payment service */
                __('Crypto payment could not be started: %s', '1gogh-crypto-payments'),
                $e->getMessage()
            ), 'error');

            return ['result' => 'failure'];
        }

        return ['result' => 'success', 'redirect' => $created];
    }

    /**
     * Webhook endpoint (`?wc-api=onegogh_crypto`). The body only says WHICH invoice changed; the
     * status is re-read from the API, so a forged call cannot mark anything paid.
     *
     * @return void
     */
    public function handle_webhook()
    {
        // The raw body is kept byte-for-byte: the HMAC signature is computed over it. Nothing from it
        // is used until WebhookEvent::parse() has validated the identifiers it carries.
        list($status, $message) = $this->process_webhook(
            (string) file_get_contents('php://input'),
            isset($_SERVER[self::HEADER_SIGNATURE]) ? sanitize_text_field(wp_unslash($_SERVER[self::HEADER_SIGNATURE])) : '',
            isset($_SERVER[self::HEADER_TIMESTAMP]) ? sanitize_text_field(wp_unslash($_SERVER[self::HEADER_TIMESTAMP])) : ''
        );

        status_header($status);
        nocache_headers();
        header('Content-Type: text/plain; charset=utf-8');
        echo esc_html($message);
        exit;
    }

    /**
     * @param string $rawBody
     * @param string $signature
     * @param string $timestamp
     * @return array{0: int, 1: string} HTTP status and body to answer with
     */
    public function process_webhook(string $rawBody, string $signature, string $timestamp): array
    {
        $secret = (string) $this->get_option('webhook_secret');
        if ($secret && !WebhookVerifier::isValid($rawBody, $signature, $timestamp, $secret)) {
            $this->log('warning', 'Webhook rejected: bad signature');

            return [401, 'Invalid signature'];
        }

        // parse() accepts only well-formed tokens for the invoice id and external id; the order id
        // must also be a positive integer.
        $event = WebhookEvent::parse($rawBody);
        $orderId = $event && ctype_digit($event->externalId) ? absint($event->externalId) : 0;
        $order = $orderId ? wc_get_order($orderId) : null;
        if (!$event || !$order || !$this->owns_invoice($order, $event->invoiceId)) {
            // Not ours (a payout event, another integration's invoice): acknowledge so it is not retried.
            $this->log('info', 'Webhook ignored', ['invoice' => $event ? $event->invoiceId : null]);

            return [200, 'Ignored'];
        }

        try {
            $this->apply_invoice($order, $this->client()->getInvoice($event->invoiceId));
        } catch (ApiException $e) {
            $this->log('error', 'Webhook: invoice ' . $event->invoiceId . ' could not be read: ' . $e->getMessage());

            // 5xx makes 1GOGH retry the delivery.
            return [503, 'Retry later'];
        }

        return [200, 'OK'];
    }

    /**
     * The buyer is back on the thank-you page: re-read the invoice so a delayed webhook does not
     * leave the order looking unpaid.
     *
     * @param int $order_id
     * @return void
     */
    public function sync_on_return($order_id)
    {
        $order = wc_get_order($order_id);
        $invoiceId = $order ? (string) $order->get_meta(self::META_INVOICE_ID) : '';
        if (!$invoiceId || !$order->has_status(self::OPEN_ORDER_STATUSES)) {
            return;
        }

        try {
            $this->apply_invoice($order, $this->client()->getInvoice($invoiceId));
        } catch (ApiException $e) {
            $this->log('warning', 'Return sync failed for order ' . $order->get_id() . ': ' . $e->getMessage());
        }
    }

    /**
     * Move the order according to the invoice's authoritative status (OrderDecision is the rule).
     *
     * @param WC_Order $order
     * @param array<string, mixed> $invoice
     * @return void
     */
    protected function apply_invoice(WC_Order $order, array $invoice)
    {
        // Values from the API end up in order notes: keep them plain text.
        $invoiceId = sanitize_text_field((string) ($invoice['id'] ?? ''));
        $status = sanitize_text_field((string) ($invoice['status'] ?? ''));
        $expectedUsd = (string) $order->get_meta(self::META_AMOUNT_USD);
        $isLatest = (string) $order->get_meta(self::META_INVOICE_ID) === $invoiceId;

        switch (OrderDecision::decide($invoice, $expectedUsd, $isLatest, $this->order_state($order))) {
            case OrderDecision::COMPLETE:
                $order->payment_complete($invoiceId);
                $order->add_order_note(sprintf(
                    /* translators: 1: invoice id, 2: invoice status, 3: crypto amount and coin */
                    __('1GOGH invoice %1$s is %2$s. Received: %3$s.', '1gogh-crypto-payments'),
                    $invoiceId,
                    $status,
                    $this->received_label($invoice)
                ));
                break;

            case OrderDecision::HOLD_AMOUNT_MISMATCH:
                $order->update_status('on-hold', sprintf(
                    /* translators: 1: invoice id, 2: invoice USD amount, 3: expected USD amount */
                    __('1GOGH invoice %1$s is paid for $%2$s, but the order expects $%3$s. Check it before shipping.', '1gogh-crypto-payments'),
                    $invoiceId,
                    sanitize_text_field((string) ($invoice['amount_usd'] ?? '?')),
                    $expectedUsd
                ));
                break;

            case OrderDecision::HOLD:
                $order->update_status('on-hold', sprintf(
                    /* translators: 1: invoice id, 2: invoice status */
                    __('1GOGH invoice %1$s is %2$s — decide on it in your 1GOGH Business cabinet.', '1gogh-crypto-payments'),
                    $invoiceId,
                    $status
                ));
                break;

            case OrderDecision::FAIL:
                $order->update_status('failed', sprintf(
                    /* translators: 1: invoice id, 2: invoice status */
                    __('1GOGH invoice %1$s is %2$s.', '1gogh-crypto-payments'),
                    $invoiceId,
                    $status
                ));
                break;

            case OrderDecision::REFUND:
                $order->update_status('refunded', sprintf(
                    /* translators: %s: invoice id */
                    __('1GOGH invoice %s was refunded to the buyer.', '1gogh-crypto-payments'),
                    $invoiceId
                ));
                break;
        }
    }

    /**
     * @param WC_Order $order
     * @return string one of OrderDecision::ORDER_*
     */
    protected function order_state(WC_Order $order): string
    {
        if ($order->is_paid()) {
            return OrderDecision::ORDER_PAID;
        }

        $states = [
            'pending' => OrderDecision::ORDER_PENDING,
            'failed' => OrderDecision::ORDER_FAILED,
            'on-hold' => OrderDecision::ORDER_ON_HOLD,
            'refunded' => OrderDecision::ORDER_REFUNDED,
        ];

        return $states[$order->get_status()] ?? OrderDecision::ORDER_OTHER;
    }

    /**
     * The buyer clicked "Place order" again: send them back to the invoice still open for the
     * same amount instead of issuing a second one.
     *
     * @param WC_Order $order
     * @param string $amountUsd
     * @return string|null
     *
     * @throws ApiException
     */
    protected function reusable_checkout_url(WC_Order $order, string $amountUsd)
    {
        $invoiceId = (string) $order->get_meta(self::META_INVOICE_ID);
        if (!$invoiceId || $order->get_meta(self::META_AMOUNT_USD) !== $amountUsd) {
            return null;
        }

        $invoice = $this->client()->getInvoice($invoiceId);
        if (InvoiceOutcome::forStatus((string) ($invoice['status'] ?? '')) === InvoiceOutcome::PENDING) {
            return (string) $order->get_meta(self::META_CHECKOUT_URL);
        }

        if (InvoiceOutcome::forStatus((string) $invoice['status']) === InvoiceOutcome::PAID) {
            $this->apply_invoice($order, $invoice);

            return $this->get_return_url($order);
        }

        return null;
    }

    /**
     * @param WC_Order $order
     * @param string $amountUsd
     * @return string checkout URL
     *
     * @throws ApiException
     */
    protected function create_invoice(WC_Order $order, string $amountUsd): string
    {
        $currency = $order->get_currency();
        $rate = (string) $this->rates()->rateFor($currency);
        $attempt = (int) $order->get_meta(self::META_ATTEMPT) + 1;

        $result = $this->client()->createInvoice([
            'amount' => $amountUsd,
            'external_id' => (string) $order->get_id(),
            'description' => sprintf(
                /* translators: 1: order number, 2: site name */
                __('Order #%1$s — %2$s', '1gogh-crypto-payments'),
                $order->get_order_number(),
                wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES)
            ),
            'customer_email' => $order->get_billing_email() ?: null,
            'customer_name' => trim($order->get_formatted_billing_full_name()) ?: null,
            'redirect_url' => $this->get_return_url($order),
            'cancel_url' => $order->get_cancel_order_url_raw(),
            'webhook_url' => WC()->api_request_url(self::ID),
            'metadata' => [
                'platform' => 'woocommerce',
                'order_number' => (string) $order->get_order_number(),
                'store_amount' => (string) $order->get_total(),
                'store_currency' => $currency,
                'store_rate' => $rate,
            ],
        ], 'wc-' . $order->get_order_key() . '-' . $attempt);

        // The buyer is redirected to this URL: accept only an https URL and a plain invoice id.
        $invoiceId = sanitize_text_field((string) ($result['invoice']['id'] ?? ''));
        $checkoutUrl = esc_url_raw((string) ($result['checkout_url'] ?? ''), ['https']);
        if ($invoiceId === '' || $checkoutUrl === '') {
            throw new ApiException(esc_html__('The payment service returned an unexpected answer.', '1gogh-crypto-payments'), 0, 'BAD_RESPONSE');
        }

        $ids = (array) $order->get_meta(self::META_INVOICE_IDS);
        $ids[] = $invoiceId;

        $order->update_meta_data(self::META_INVOICE_IDS, array_values(array_unique(array_filter($ids))));
        $order->update_meta_data(self::META_INVOICE_ID, $invoiceId);
        $order->update_meta_data(self::META_CHECKOUT_URL, $checkoutUrl);
        $order->update_meta_data(self::META_AMOUNT_USD, $amountUsd);
        $order->update_meta_data(self::META_ATTEMPT, $attempt);
        $order->add_order_note(sprintf(
            /* translators: 1: invoice id, 2: store amount, 3: store currency, 4: USD amount, 5: rate */
            __('1GOGH invoice %1$s created: %2$s %3$s → $%4$s (1 USD = %5$s %3$s).', '1gogh-crypto-payments'),
            $invoiceId,
            $order->get_total(),
            $currency,
            $amountUsd,
            $rate
        ));
        $order->save();

        $this->log('info', 'Invoice ' . $invoiceId . ' created for order ' . $order->get_id(), ['usd' => $amountUsd]);

        return $checkoutUrl;
    }

    /**
     * @param WC_Order $order
     * @param string $invoiceId
     * @return bool
     */
    protected function owns_invoice(WC_Order $order, string $invoiceId): bool
    {
        return $order->get_payment_method() === self::ID
            && in_array($invoiceId, (array) $order->get_meta(self::META_INVOICE_IDS), true);
    }

    /**
     * @param array<string, mixed> $invoice
     * @return string "10.000000 USDT" or "$10.00" when the coin is unknown
     */
    protected function received_label(array $invoice): string
    {
        if (!empty($invoice['amount_received_crypto']) && !empty($invoice['currency']['code'])) {
            return sanitize_text_field($invoice['amount_received_crypto'] . ' ' . $invoice['currency']['code']);
        }

        return '$' . sanitize_text_field((string) ($invoice['amount_received_usd'] ?? $invoice['amount_usd'] ?? '?'));
    }

    /**
     * On the order-pay page the order's own currency decides, elsewhere the active store currency
     * (a currency-switcher plugin filters it).
     *
     * @return string
     */
    protected function checkout_currency(): string
    {
        $orderId = absint(get_query_var('order-pay'));
        $order = $orderId ? wc_get_order($orderId) : null;

        return $order ? $order->get_currency() : get_woocommerce_currency();
    }

    /**
     * @return RateTable
     */
    protected function rates(): RateTable
    {
        return new RateTable((string) $this->get_option('rates'));
    }

    /**
     * @return ApiClient
     */
    protected function client(): ApiClient
    {
        return new ApiClient(
            (string) $this->get_option('api_base_url'),
            (string) $this->get_option('api_key'),
            (string) $this->get_option('api_secret'),
            new OneGogh_WP_Transport()
        );
    }

    /**
     * Errors and warnings are always logged; info only with the debug option on.
     *
     * @param string $level
     * @param string $message
     * @param array<string, mixed> $context
     * @return void
     */
    protected function log(string $level, string $message, array $context = [])
    {
        if ($level === 'info' && $this->get_option('debug') !== 'yes') {
            return;
        }

        wc_get_logger()->log($level, $message, $context + ['source' => self::LOG_SOURCE]);
    }
}

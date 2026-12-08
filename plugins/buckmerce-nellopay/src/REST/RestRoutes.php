<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\REST;

use Buckmerce\NelloPay\Checkout\PaymentAccess;
use Buckmerce\NelloPay\Payment\CustomerStatus;

/**
 * REST routes. The customer route requires the order key, the order's owner (for orders of
 * registered customers) and a payment nonce; the webhook route authenticates Nello Pay's
 * shared key in its permission callback.
 */
final class RestRoutes
{
    public const NAMESPACE = 'buckmerce-nellopay/v1';
    /** The order page asks at most 30 times; this leaves room for reloads. */
    private const STATUS_CHECKS_PER_WINDOW = 90;
    private const RATE_WINDOW_SECONDS = 600;

    public function __construct(private readonly PaymentAccess $access = new PaymentAccess())
    {
    }

    public function register(): void
    {
        add_action('rest_api_init', array($this, 'routes'));
        add_filter('rest_request_before_callbacks', array($this, 'let_webhook_judge_its_body'), 10, 3);
    }

    /**
     * WordPress answers 400 to a JSON request whose body cannot be parsed before any callback
     * of the route runs. The webhook controller reads the raw body itself and has to be
     * reached anyway: the key is checked first (401 without it, whatever the body is), and an
     * authenticated request that cannot be read is recorded and acknowledged instead of being
     * redelivered by Nello Pay for a week.
     */
    public function let_webhook_judge_its_body(mixed $response, mixed $handler, mixed $request): mixed
    {
        if (
            is_wp_error($response)
            && 'rest_invalid_json' === $response->get_error_code()
            && $request instanceof \WP_REST_Request
            && '/' . self::NAMESPACE . '/webhook' === $request->get_route()
        ) {
            return null;
        }
        return $response;
    }

    public function routes(): void
    {
        register_rest_route(self::NAMESPACE, '/payment-status', array(
            'methods' => \WP_REST_Server::CREATABLE,
            'callback' => array($this, 'payment_status'),
            'permission_callback' => array($this, 'authorize_payer'),
            'args' => array(
                'order_id' => array('type' => 'integer', 'required' => true, 'minimum' => 1),
                'order_key' => array('type' => 'string', 'required' => true, 'pattern' => '^wc_order_[A-Za-z0-9]{1,40}$'),
                'payment_nonce' => array('type' => 'string', 'required' => true, 'pattern' => '^[a-f0-9]{10}$'),
            ),
        ));
        $webhook = new WebhookController();
        register_rest_route(self::NAMESPACE, '/webhook', array(
            'methods' => \WP_REST_Server::CREATABLE,
            'callback' => array($webhook, 'handle'),
            'permission_callback' => array($webhook, 'authorize'),
            'args' => array(),
        ));
    }

    public function authorize_payer(\WP_REST_Request $request): bool|\WP_Error
    {
        // Deliberately indistinguishable: no order existence or ownership oracle.
        $forbidden = new \WP_Error('buckmerce_forbidden', __('This payment session is not valid.', 'buckmerce-nellopay'), array('status' => 403));
        // WordPress calls a permission callback again for the "Allow" header of every answer,
        // also when the arguments failed validation: nothing here may rely on the schema.
        $order_id = $request->get_param('order_id');
        $order_key = $request->get_param('order_key');
        $nonce = $request->get_param('payment_nonce');
        if (! is_scalar($order_id) || ! is_string($order_key) || ! is_string($nonce)) {
            return $forbidden;
        }
        $order = wc_get_order((int) $order_id);
        if (
            ! $order instanceof \WC_Order
            || ! $this->access->can_access($order, $order_key)
            || false === wp_verify_nonce($nonce, PaymentAccess::nonce_action($order->get_id()))
        ) {
            return $forbidden;
        }
        return true;
    }

    /**
     * What the server knows about the order's bank payment. Reads local state only: the
     * browser can ask as often as it likes without ever influencing the payment.
     */
    public function payment_status(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $order = wc_get_order((int) $request->get_param('order_id'));
        if (! $order instanceof \WC_Order) {
            return new \WP_Error('buckmerce_forbidden', __('This payment session is not valid.', 'buckmerce-nellopay'), array('status' => 403));
        }
        if (! $this->consume_rate_limit('status', $order->get_id(), self::STATUS_CHECKS_PER_WINDOW)) {
            return new \WP_Error('buckmerce_rate_limited', __('Too many attempts. Please wait a few minutes and try again.', 'buckmerce-nellopay'), array('status' => 429));
        }
        $status = CustomerStatus::for_order($order);
        $response = new \WP_REST_Response(array(
            'status' => $status,
            'final' => CustomerStatus::is_final($status),
            'message' => CustomerStatus::message($status),
        ), 200);
        $response->header('Cache-Control', 'no-store');
        return $response;
    }

    private function consume_rate_limit(string $bucket, int $order_id, int $limit): bool
    {
        $key = 'bmnp_rl_' . $bucket . '_' . $order_id;
        $count = get_transient($key);
        // Read back from the options table a transient is text; only an object cache keeps the integer.
        $count = is_numeric($count) ? (int) $count : 0;
        if ($count >= $limit) {
            return false;
        }
        set_transient($key, $count + 1, self::RATE_WINDOW_SECONDS);
        return true;
    }
}

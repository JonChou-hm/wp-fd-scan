<?php
namespace Zadex\Payments;

defined('ABSPATH') || exit;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use Zadex\Documents\Document;
use Zadex\Plugin;

/**
 * Payment buttons (T193): PayPal Standard (no server part) and Stripe (Payment Links, or Checkout Sessions created
 * here). Wired in Plugin.php.
 *
 *  POST zadex/v1/payments/stripe/checkout  {postId, elementId}  -> {url}
 *
 * Public route (visitors pay), rate limited per IP. The product is read from the saved document of a published
 * builder post, so a visitor can never change the price. Filter `zadex/payments/find_element` (?array $element,
 * int $post_id, string $element_id) lets other document types resolve the element.
 */
final class Payments
{
    public const NS = 'zadex/v1';
    public const ROUTE = '/payments/stripe/checkout';
    public const RATE_LIMIT = 10;
    public const RATE_WINDOW = 60;

    public function register(): void
    {
        add_action('rest_api_init', [$this, 'routes']);
        add_filter('zadex/editor/config', [$this, 'editor_config']);
    }

    public function routes(): void
    {
        register_rest_route(self::NS, self::ROUTE, [
            'methods'             => 'POST',
            'callback'            => [$this, 'stripe_checkout'],
            // Public on purpose: visitors click the Stripe button. The button is looked up in the saved document of
            // a published, non-password-protected page (find_element()), and the price, currency and product come
            // from its saved settings only (never from the request); requests are rate limited per IP.
            'permission_callback' => '__return_true',
        ]);
    }

    /** The editor only learns whether a key is saved (to show a hint), never the key. */
    public function editor_config($config)
    {
        if (is_array($config)) {
            $config['payments'] = ['stripe' => StripeCheckout::configured()];
        }
        return $config;
    }

    /** @return WP_REST_Response|WP_Error */
    public function stripe_checkout($request)
    {
        $body = $request instanceof WP_REST_Request || method_exists($request, 'get_json_params') ? $request->get_json_params() : [];
        if (!is_array($body)) {
            $body = [];
        }
        $ip = $this->client_ip();
        if ($this->rate_limited($ip)) {
            return new WP_Error('zadex_rate_limited', __('Too many attempts. Please try again in a minute.', 'zadex'), ['status' => 429]);
        }
        $secret = StripeCheckout::secret();
        if ($secret === '') {
            return new WP_Error('zadex_stripe_unconfigured', __('Payments are not available right now.', 'zadex'), ['status' => 503]);
        }
        $post_id = isset($body['postId']) && is_numeric($body['postId']) ? (int) $body['postId'] : 0;
        $element_id = isset($body['elementId']) && is_string($body['elementId']) ? $body['elementId'] : '';
        $element = $this->find_element($post_id, $element_id);
        if ($element === null) {
            return new WP_Error('zadex_stripe_not_found', __('This payment button is not available.', 'zadex'), ['status' => 404]);
        }
        $settings = $this->settings($element);
        if (($settings['mode'] ?? 'link') !== 'checkout') {
            return new WP_Error('zadex_stripe_not_found', __('This payment button is not available.', 'zadex'), ['status' => 404]);
        }
        $this->bump($ip);
        $page = function_exists('get_permalink') ? (string) get_permalink($post_id) : '';
        $session = StripeCheckout::session_body($settings, $page);
        if ($session instanceof WP_Error) {
            return $session;
        }
        $url = StripeCheckout::create_session($session, $secret);
        if ($url instanceof WP_Error) {
            do_action('zadex/payments/stripe_error', $url, $post_id, $element_id);
            return new WP_Error($url->get_error_code(), $url->get_error_message(), ['status' => 502]);
        }
        return new WP_REST_Response(['url' => $url]);
    }

    /** The stripe-button element in the saved document of a published builder post. */
    public function find_element(int $post_id, string $element_id): ?array
    {
        if ($post_id <= 0 || !preg_match('/^[a-z][a-z0-9]{2,15}$/', $element_id) || !Document::is_builder($post_id)) {
            return apply_filters('zadex/payments/find_element', null, $post_id, $element_id);
        }
        $post = get_post($post_id);
        if (!$post || (string) ($post->post_status ?? '') !== 'publish' || (string) ($post->post_password ?? '') !== '') {
            return null;
        }
        $data = Document::get_data($post_id);
        $found = self::find($data['elements'] ?? [], $element_id);
        return apply_filters('zadex/payments/find_element', $found, $post_id, $element_id);
    }

    /** @param array<int, mixed> $elements */
    public static function find(array $elements, string $id, int $depth = 0): ?array
    {
        if ($depth > 60) {
            return null;
        }
        foreach ($elements as $element) {
            if (!is_array($element) || !empty($element['hidden'])) {
                continue;
            }
            if (($element['id'] ?? '') === $id) {
                return ($element['type'] ?? '') === 'stripe-button' ? $element : null;
            }
            if (!empty($element['children']) && is_array($element['children'])) {
                $found = self::find($element['children'], $id, $depth + 1);
                if ($found !== null) {
                    return $found;
                }
            }
        }
        return null;
    }

    /** Saved settings merged with the manifest defaults. */
    private function settings(array $element): array
    {
        $settings = is_array($element['settings'] ?? null) ? $element['settings'] : [];
        $defaults = [];
        if (class_exists(Plugin::class)) {
            try {
                $defaults = Plugin::instance()->widgets->defaults('stripe-button');
            } catch (\Throwable $e) {
                $defaults = [];
            }
        }
        return array_merge($defaults, $settings);
    }

    private function client_ip(): string
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        return preg_match('/^[0-9a-fA-F:.]{3,45}$/', $ip) ? $ip : 'unknown';
    }

    private function rate_limited(string $ip): bool
    {
        return (int) get_transient('zadex_pay_rl_' . md5($ip)) >= self::RATE_LIMIT;
    }

    private function bump(string $ip): void
    {
        $key = 'zadex_pay_rl_' . md5($ip);
        set_transient($key, (int) get_transient($key) + 1, self::RATE_WINDOW);
    }
}

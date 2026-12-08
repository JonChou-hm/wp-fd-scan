<?php

namespace SrwVendor\Core\Integration;

use WC_Order;
use SrwVendor\Core\FormRenderer\FieldRenderer;
use SrwVendor\Core\Helpers\OrderAccessToken;
use SrwVendor\Core\Helpers\RefundRequestAvailability;
use SrwVendor\PluginBuilder\Plugin\Hookable;
/**
 * Guest-facing refund flow attached to the WooCommerce order-tracking result.
 *
 * Guest refund flow:
 *  1. After a successful order-tracking lookup (the viewer has already proven the
 *     billing email to WooCommerce) we show a "Request a refund" button under the
 *     order details.
 *  2. The button links to a signed token URL (?srw_refund=<id>&srw_token=<hash>).
 *     There the refund form / request status is rendered and submitted.
 *  3. The token is an unforgeable hash of the order id + billing email, so the
 *     email never appears in the URL or page source. Submit and cancel are both
 *     authorized by the token.
 */
class PublicRefundTracking implements Hookable
{
    const SUBMIT_KEY = 'wpsp_srw_request';
    const ORDER_QUERY_KEY = 'wpsp_srw_order';
    const TOKEN_QUERY_KEY = 'wpsp_srw_token';
    const SENT_QUERY_KEY = 'wpsp_srw_sent';
    const CANCEL_KEY = 'delete_refund_request';
    const CANCEL_NONCE_ACTION = 'cancel_refund';
    const SHORTCODE = 'smart_refund_form';
    /**
     * @var MyAccount
     */
    private $my_account;
    /**
     * @var RefundRequestAvailability
     */
    private $availability;
    /**
     * True while we render the public refund form, so the after-request-form hook
     * knows to inject the order/token/nonce fields.
     *
     * @var bool
     */
    private $rendering_public = \false;
    public function __construct(MyAccount $my_account, RefundRequestAvailability $availability)
    {
        $this->my_account = $my_account;
        $this->availability = $availability;
    }
    public function hooks(): void
    {
        add_action('wp', [$this, 'maybe_process_submit'], 998);
        add_action('wp', [$this, 'maybe_process_cancel'], 998);
        add_shortcode(self::SHORTCODE, [$this, 'render_refund_shortcode']);
        add_filter('the_content', [$this, 'maybe_render_refund_view'], 20);
        add_action('wpsp_srw/code/user-account/after-request-form', [$this, 'inject_public_fields'], 10, 1);
    }
    /**
     * [smart_refund_form] shortcode. Renders the refund form / status for the
     * order in the signed token URL. Put this on a dedicated page and point the
     * "Refund form page" setting to it for a clean, standalone refund page.
     *
     * @param mixed $atts
     *
     * @return string
     */
    public function render_refund_shortcode($atts): string
    {
        $html = $this->render_token_view();
        if ('' !== $html) {
            return $html;
        }
        return '<p class="srw-public-refund-empty">' . esc_html__('This refund link is invalid or has expired.', 'smart-refunds-returns-for-woocommerce') . '</p>';
    }
    /**
     * On the signed token URL, replace the page content with the clean refund
     * view - this hides the order-tracking lookup form / captcha so only the
     * refund form is shown. Skipped when the page already renders it via the
     * [smart_refund_form] shortcode, and left untouched when there is no valid
     * token in the request.
     *
     * @param string $content
     *
     * @return string
     */
    public function maybe_render_refund_view($content)
    {
        if (!is_main_query() || !in_the_loop()) {
            return $content;
        }
        $post = get_post();
        if ($post instanceof \WP_Post && has_shortcode((string) $post->post_content, self::SHORTCODE)) {
            return $content;
        }
        $view = $this->render_token_view();
        return '' === $view ? $content : $view;
    }
    /**
     * Build the refund form / status HTML for the order in the token URL.
     * Returns '' when there is no valid token in the request.
     */
    private function render_token_view(): string
    {
        $order = $this->order_from_token();
        if (!$order instanceof WC_Order) {
            return '';
        }
        $notice = '';
        //phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (isset($_GET[self::SENT_QUERY_KEY])) {
            $notice = '<div class="woocommerce-message" role="alert">' . esc_html__('Your return declaration has been received.', 'smart-refunds-returns-for-woocommerce') . '</div>';
        }
        $this->rendering_public = \true;
        $form = $this->my_account->refund_public_request($order->get_id());
        $this->rendering_public = \false;
        return '<section class="srw-public-refund">' . $notice . (string) $form . '</section>';
    }
    /**
     * Inject the hidden order/token/nonce fields inside the refund request form.
     *
     * @param WC_Order|int $order
     */
    public function inject_public_fields($order): void
    {
        if (!$this->rendering_public) {
            return;
        }
        if (!$order instanceof WC_Order) {
            $order = wc_get_order($order);
        }
        if (!$order instanceof WC_Order) {
            return;
        }
        printf('<input type="hidden" name="%1$s[order_id]" value="%2$d" />', esc_attr(self::SUBMIT_KEY), (int) $order->get_id());
        printf('<input type="hidden" name="%1$s[token]" value="%2$s" />', esc_attr(self::SUBMIT_KEY), esc_attr(OrderAccessToken::create($order)));
        wp_nonce_field(self::SUBMIT_KEY, self::SUBMIT_KEY . '_nonce');
    }
    public function maybe_process_submit(): void
    {
        //phpcs:disable WordPress.Security.NonceVerification.Missing
        if (empty($_POST[self::SUBMIT_KEY]) || !is_array($_POST[self::SUBMIT_KEY])) {
            return;
        }
        $data = wp_unslash($_POST[self::SUBMIT_KEY]);
        $submit_nonce = isset($_POST[self::SUBMIT_KEY . '_nonce']) ? sanitize_text_field(wp_unslash($_POST[self::SUBMIT_KEY . '_nonce'])) : '';
        $form = isset($_POST[FieldRenderer::FIELD_PREFIX]) ? wp_unslash($_POST[FieldRenderer::FIELD_PREFIX]) : [];
        //phpcs:enable
        if (!wp_verify_nonce($submit_nonce, self::SUBMIT_KEY)) {
            return;
        }
        $order = $this->authorized_order($data['order_id'] ?? 0, $data['token'] ?? '');
        if (!$order instanceof WC_Order) {
            return;
        }
        if (!$this->availability->can_initiate_refund_request($order)) {
            return;
        }
        $form_nonce = is_array($form) ? $form['wpsp_srw_request'] ?? '' : '';
        if (!wp_verify_nonce($form_nonce, 'wpsp_srw_request_send')) {
            return;
        }
        if (empty($form['items']) || !is_array($form['items'])) {
            return;
        }
        unset($form['request_refund'], $form['wpsp_srw_request']);
        $total_items = 0;
        foreach ($form['items'] as $item) {
            $total_items += (int) ($item['qty'] ?? 0);
        }
        if ($total_items <= 0) {
            return;
        }
        $this->my_account->persist_refund_request($order, $form);
        $redirect = add_query_arg([self::ORDER_QUERY_KEY => $order->get_id(), self::TOKEN_QUERY_KEY => OrderAccessToken::create($order), self::SENT_QUERY_KEY => 1], remove_query_arg([self::SUBMIT_KEY]));
        wp_safe_redirect($redirect, 302);
        exit;
    }
    public function maybe_process_cancel(): void
    {
        //phpcs:disable WordPress.Security.NonceVerification.Recommended
        $order_id = isset($_REQUEST[self::CANCEL_KEY]) ? absint($_REQUEST[self::CANCEL_KEY]) : 0;
        $token = isset($_REQUEST[self::TOKEN_QUERY_KEY]) ? sanitize_text_field(wp_unslash($_REQUEST[self::TOKEN_QUERY_KEY])) : '';
        $nonce = isset($_REQUEST['_wpnonce']) ? sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'])) : '';
        //phpcs:enable
        // No token means this is a logged-in cancel, handled by
        // MyAccount::cancel_refund_request_by_user().
        if (!$order_id || '' === $token) {
            return;
        }
        if (!wp_verify_nonce($nonce, self::CANCEL_NONCE_ACTION)) {
            return;
        }
        $order = $this->authorized_order($order_id, $token);
        if (!$order instanceof WC_Order) {
            return;
        }
        if (!$this->my_account->clear_refund_request($order)) {
            // Same as the My Account flow: the cancel link is in an e-mail and
            // stays clickable after the declaration has moved on.
            wc_add_notice(esc_html__('This declaration can no longer be cancelled. Please contact us if you need to change it.', 'smart-refunds-returns-for-woocommerce'), 'error');
        }
        wp_safe_redirect(remove_query_arg([self::CANCEL_KEY, '_wpnonce', self::SENT_QUERY_KEY]), 302);
        exit;
    }
    /**
     * Resolve an order only if the token is valid for it.
     *
     * @param mixed $order_id
     * @param mixed $token
     */
    private function authorized_order($order_id, $token): ?WC_Order
    {
        $order_id = absint($order_id);
        $token = is_string($token) ? $token : '';
        if (!$order_id || '' === $token) {
            return null;
        }
        $order = wc_get_order($order_id);
        if (!$order instanceof WC_Order || !OrderAccessToken::is_valid($order, $token)) {
            return null;
        }
        return $order;
    }
    private function order_from_token(): ?WC_Order
    {
        //phpcs:disable WordPress.Security.NonceVerification.Recommended
        $order_id = isset($_GET[self::ORDER_QUERY_KEY]) ? absint($_GET[self::ORDER_QUERY_KEY]) : 0;
        $token = isset($_GET[self::TOKEN_QUERY_KEY]) ? sanitize_text_field(wp_unslash($_GET[self::TOKEN_QUERY_KEY])) : '';
        //phpcs:enable
        return $this->authorized_order($order_id, $token);
    }
}

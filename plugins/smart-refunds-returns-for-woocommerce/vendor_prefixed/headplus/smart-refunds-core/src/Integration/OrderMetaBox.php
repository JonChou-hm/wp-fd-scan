<?php

namespace SrwVendor\Core\Integration;

use SrwVendor\Persistence\PersistentContainer;
use SrwVendor\PluginBuilder\Plugin\Hookable;
use SrwVendor\View\Renderer\Renderer;
use WC_Order;
use WP_Post;
class OrderMetaBox implements Hookable
{
    /**
     * @var Renderer
     */
    private $renderer;
    /**
     * @var PersistentContainer
     */
    private $settings;
    public function __construct(Renderer $renderer, PersistentContainer $settings)
    {
        $this->renderer = $renderer;
        $this->settings = $settings;
    }
    public function hooks()
    {
        add_action('add_meta_boxes', [$this, 'add_meta_boxes'], 11, 2);
    }
    public function add_meta_boxes($post_type, $post)
    {
        $post_id = \method_exists($post, 'get_id') ? $post->get_id() : $post->ID;
        if ($post_id) {
            $order = wc_get_order($post_id);
            if ($order instanceof WC_Order) {
                // Show the panel when the customer submitted a request, and also
                // when the order was moved to the refund-request status by hand -
                // that is how staff record a request that arrived by phone or
                // e-mail. The quantity fields are editable either way, so the
                // admin can fill the table in themselves.
                $has_request = !empty($order->get_meta('wpsp_srw_request_data'));
                $awaiting_refund = 'wc-' . $order->get_status() === RegisterOrderStatus::REQUEST_REFUND_STATUS;
                if ($has_request || $awaiting_refund) {
                    add_meta_box('shop_order_srw_meta_box', __('Return declaration', 'smart-refunds-returns-for-woocommerce'), [$this, 'render_meta_box_content'], $this->get_meta_box_screens(), 'normal', 'high', ['order' => $order]);
                }
            }
        }
    }
    /**
     * Screens the meta box is registered on.
     *
     * wc_get_page_screen_id() already returns the right id for both storage
     * modes ('woocommerce_page_wc-orders' under HPOS, 'shop_order' on the legacy
     * post table), so no container lookup is needed. Both ids are kept in the
     * list anyway so the box still appears if the store switches modes.
     */
    private function get_meta_box_screens(): array
    {
        $screens = ['shop_order', 'shop_subscription', 'woocommerce_page_wc-orders'];
        if (function_exists('wc_get_page_screen_id')) {
            $screens[] = wc_get_page_screen_id('shop-order');
        }
        return array_values(array_unique(array_filter($screens)));
    }
    /**
     * @param WP_Post|WC_Order $post_or_order_object
     * @param array            $data
     *
     * @return void
     */
    public function render_meta_box_content($post_or_order_object, array $data)
    {
        $order = $data['args']['order'];
        $this->renderer->output_render('order/refund-meta-box', ['order' => $order, 'settings' => $this->settings]);
    }
}

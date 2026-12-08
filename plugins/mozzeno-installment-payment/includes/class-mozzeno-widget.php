<?php
/**
 * Mozzeno Widget Class
 * Handles widget rendering for product pages, cart, and checkout
 *
 * @package Mozzeno_WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

class Mozzeno_Widget {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action('woocommerce_single_product_summary', array($this, 'display_product_widget'), 35);
        add_action('woocommerce_cart_totals_after_order_total', array($this, 'display_cart_widget'));
    }
    
    /**
     * Display product widget
     */
    public function display_product_widget() {
        if (!get_option('mozzeno_product_widget_enabled', '1')) {
            return;
        }
        
        if (!Mozzeno_Helper::is_enabled()) {
            return;
        }
        
        global $product;
        
        if (!$product) {
            return;
        }
        
        $price = $product->get_price();
        
        if (!Mozzeno_Helper::is_amount_eligible($price) || $price <= 0) {
            return;
        }
        
        // Check if product is in excluded category
        if (!Mozzeno_Helper::is_product_eligible($product)) {
            return;
        }
        
        // Widget markup is generated internally and contains required inline script tags.
        echo $this->render_product_button_widget($price); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
    
    /**
     * Display cart widget
     */
    public function display_cart_widget() {
        if (!get_option('mozzeno_basket_widget_enabled', '1')) {
            return;
        }
        
        if (!Mozzeno_Helper::is_enabled()) {
            return;
        }
        
        if (!WC()->cart) {
            return;
        }
        
        $total = (float) WC()->cart->get_total('edit');
        
        if ($total <= 0) {
            return;
        }
        
        if (!Mozzeno_Helper::is_amount_eligible($total)) {
            return;
        }
        
        // Widget markup is generated internally and contains required inline script tags.
        echo $this->render_pay_button_widget($total); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
    
    /**
     * Render product button widget
     *
     * @param float $amount
     * @return string
     */
    private function render_product_button_widget($amount) {
        $widget_id = 'mozzeno-product-widget';
        $script_id = 'lw-js-product-widget';
        $branch_id = Mozzeno_Helper::get_branch_id();
        $test_mode = Mozzeno_Helper::is_test_mode() ? 1 : 0;
        $amount_euros = Mozzeno_Helper::format_amount($amount);
        $language = Mozzeno_Helper::get_language();
        
        $params = wp_json_encode(array(
            'test'       => $test_mode,
            'branchId'   => $branch_id,
            'widgetMode' => 1,
            'amount'     => $amount_euros,
            'language'   => $language,
        ));

        ob_start();
        ?>
        <div class="mozzeno-product-widget"
             id="<?php echo esc_attr($widget_id); ?>"
             data-mozzeno-params="<?php echo esc_attr($params); ?>"
             data-mozzeno-script-id="<?php echo esc_attr($script_id); ?>">
            <div class="lw-modal"></div>
            <div class="lw-wrapper" data-id="<?php echo esc_attr($script_id); ?>"></div>
        </div>
        <?php
        return ob_get_clean();
    }
    
    /**
     * Render pay button widget
     *
     * @param float $amount
     * @return string
     */
    private function render_pay_button_widget($amount) {
        $widget_id = 'mozzeno-pay-widget';
        $script_id = 'lw-js-cart-widget';
        $branch_id = Mozzeno_Helper::get_branch_id();
        $test_mode = Mozzeno_Helper::is_test_mode() ? 1 : 0;
        $amount_euros = Mozzeno_Helper::format_amount($amount);
        $language = Mozzeno_Helper::get_language();
        
        $params = wp_json_encode(array(
            'test'       => $test_mode,
            'branchId'   => $branch_id,
            'widgetMode' => 1,
            'amount'     => $amount_euros,
            'language'   => $language,
        ));

        ob_start();
        ?>
        <div class="mozzeno-pay-widget"
             id="<?php echo esc_attr($widget_id); ?>"
             data-mozzeno-amount="<?php echo esc_attr($amount_euros); ?>"
             data-mozzeno-params="<?php echo esc_attr($params); ?>"
             data-mozzeno-script-id="<?php echo esc_attr($script_id); ?>">
            <div class="lw-modal"></div>
            <div class="lw-wrapper" data-id="<?php echo esc_attr($script_id); ?>"></div>
        </div>
        <?php
        return ob_get_clean();
    }
    
}

// Initialize widget
new Mozzeno_Widget();

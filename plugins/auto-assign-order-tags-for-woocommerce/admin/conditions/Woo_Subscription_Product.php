<?php
namespace PISOL\AAOT\ADMIN\conditions;

/**
 * Subscription Product Condition
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Class for checking subscription products in order
 */
class Woo_Subscription_Product extends Base_Condition {

    /**
     * Constructor
     */
    public function __construct() {
        parent::__construct();
    }

    /**
     * Get condition ID
     *
     * @return string
     */
    public function get_id() {
        return 'woo_subscription_product';
    }

    /**
     * Get condition name
     *
     * @return string
     */
    public function get_name() {
        return __('Subscription product', 'auto-assign-order-tags-pro-for-woocommerce');
    }

    /**
     * Get group for this condition
     *
     * @return string
     */
    public function get_group() {
        return 'WooCommerce Subscriptions';
    }

    /**
     * Get available operators
     *
     * @return array
     */
    public function get_operators() {
        return array(
            'has_subs' => __('Has Subscription product', 'auto-assign-order-tags-pro-for-woocommerce'),
            'only_subs' => __('Only has Subscription product', 'auto-assign-order-tags-pro-for-woocommerce'),
            'only_non_subs' => __('Only has Non - Subscription product', 'auto-assign-order-tags-pro-for-woocommerce'),
            'both_present' => __('Both Subs and Non subs product present', 'auto-assign-order-tags-pro-for-woocommerce'),
        );
    }

    /**
     * Get HTML for value field
     *
     * @param string $html Current HTML.
     * @param string $condition_id Condition ID.
     * @param string $unused_param Unused parameter.
     * @param mixed $current_value Current value.
     * @return string
     */
    public function get_value_field($html, $condition_id, $unused_param, $current_value) {
        ob_start();
        ?>
        <input type="hidden" name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value]" value="1">
        <p class="description">
            <?php esc_html_e('This condition checks for the presence of subscription products in the order based on the selected operator.', 'auto-assign-order-tags-pro-for-woocommerce'); ?>
        </p>
        <?php
        return ob_get_clean();
    }

    /**
     * Check if condition is met
     *
     * @param mixed $return Return value.
     * @param mixed $order WC_Order object.
     * @param string $operator Operator.
     * @param mixed $value Value to compare against.
     * @return bool
     */
    public function is_match($return, $order, $operator, $value) {
        if (!$order || !is_a($order, 'WC_Order')) {
            return false;
        }

        $product_types = $this->get_product_types($order);

        switch ($operator) {
            case 'has_subs':
                return in_array('subscription', $product_types) || in_array('subscription_variation', $product_types);
            
            case 'only_subs':
                return $this->only_subscription_product_present($product_types);

            case 'only_non_subs':
                return $this->only_non_subscription_product_present($product_types);

            case 'both_present':
                return $this->both_type_product_present($product_types);
        }
        return false;
    }

    /**
     * Get product types from order
     * 
     * @param WC_Order $order
     * @return array
     */
    private function get_product_types($order){
        $product_types = array();
        
        foreach($order->get_items() as $item){
            $product = $item->get_product();
            if($product){
                $product_types[] = $product->get_type();
            }
        }
        return array_unique($product_types);
    }

    /**
     * Check if only subscription products are present
     * 
     * @param array $product_types
     * @return bool
     */
    private function only_subscription_product_present($product_types){
        if(empty($product_types)) return false;
        
        foreach($product_types as $product_type){
            if($product_type != 'subscription' && $product_type != 'subscription_variation'){
                return false;
            }
        }
        return true;
    }

    /**
     * Check if only non-subscription products are present
     * 
     * @param array $product_types
     * @return bool
     */
    private function only_non_subscription_product_present($product_types){
        if(empty($product_types)) return false;

        foreach($product_types as $product_type){
            if($product_type == 'subscription' || $product_type == 'subscription_variation'){
                return false;
            }
        }
        return true;
    }

    /**
     * Check if both subscription and non-subscription products are present
     * 
     * @param array $product_types
     * @return bool
     */
    private function both_type_product_present($product_types){
        $subscription_product_present = false;
        $non_subscription_product_present = false;
        
        foreach($product_types as $product_type){
            if($product_type == 'subscription' || $product_type == 'subscription_variation'){
                $subscription_product_present = true;
            }else{
                $non_subscription_product_present = true;
            }
        }

        if($subscription_product_present && $non_subscription_product_present){
            return true;
        }
        return false;
    }
}

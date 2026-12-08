<?php
namespace PISOL\AAOT\ADMIN\conditions;

/**
 * Product Attribute Condition
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Class for checking product attributes
 */
class Product_Attribute extends Base_Condition {
    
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
        return 'product_attribute';
    }
    
    /**
     * Get condition name
     *
     * @return string
     */
    public function get_name() {
        return __('Product Attribute', 'auto-assign-order-tags-pro-for-woocommerce');
    }
    
    /**
     * Get group for this condition
     *
     * @return string
     */
    public function get_group() {
        return 'Product';
    }
    
    /**
     * Get available operators
     *
     * @return array
     */
    public function get_operators() {
        return array(
            'has_attr' => __('Order has product with attribute', 'auto-assign-order-tags-pro-for-woocommerce'),
            'not_has_attr' => __('Order does not have product with attribute', 'auto-assign-order-tags-pro-for-woocommerce'),
        );
    }
    
    /**
     * Get HTML for value field
     *
     * @param string $html Current HTML.
     * @param string $condition_id Condition ID.
     * @param string $operator Operator.
     * @param mixed $current_value Current value.
     * @return string
     */
    public function get_value_field($html, $condition_id, $operator, $current_value) {
        $attribute_taxonomies = wc_get_attribute_taxonomies();
        
        $selected_global = isset($current_value['global_attr']) ? $current_value['global_attr'] : '';
        $custom_name = isset($current_value['custom_attr']) ? $current_value['custom_attr'] : '';
        $attr_value = isset($current_value['attr_value']) ? $current_value['attr_value'] : '';
        
        ob_start();
        ?>
        <div class="pisol-aaot-attribute-wrapper">
            <div style="margin-bottom: 10px;">
                <label style="display:block; font-weight:600; margin-bottom:5px;"><?php esc_html_e('Global Attribute:', 'auto-assign-order-tags-pro-for-woocommerce'); ?></label>
                <select name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value][global_attr]" style="width: 100%;">
                    <option value=""><?php esc_html_e('Select Global Attribute...', 'auto-assign-order-tags-pro-for-woocommerce'); ?></option>
                    <?php foreach ($attribute_taxonomies as $tax) : ?>
                        <option value="<?php echo esc_attr('pa_' . $tax->attribute_name); ?>" <?php selected($selected_global, 'pa_' . $tax->attribute_name); ?>>
                            <?php echo esc_html($tax->attribute_label); ?> (<?php echo esc_html('pa_' . $tax->attribute_name); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div style="margin-bottom: 10px;">
                <label style="display:block; font-weight:600; margin-bottom:5px;"><?php esc_html_e('OR Custom Attribute Name:', 'auto-assign-order-tags-pro-for-woocommerce'); ?></label>
                <input 
                    type="text" 
                    name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value][custom_attr]"
                    value="<?php echo esc_attr($custom_name); ?>"
                    placeholder="<?php esc_attr_e('e.g. Color', 'auto-assign-order-tags-pro-for-woocommerce'); ?>"
                    style="width: 100%;"
                />
                <p class="description"><?php esc_html_e('Leave empty if you selected a Global Attribute above.', 'auto-assign-order-tags-pro-for-woocommerce'); ?></p>
            </div>
            
            <div>
                <label style="display:block; font-weight:600; margin-bottom:5px;"><?php esc_html_e('Attribute Value (Optional):', 'auto-assign-order-tags-pro-for-woocommerce'); ?></label>
                <input 
                    type="text" 
                    name="pisol_aaot_conditions[<?php echo esc_attr($condition_id); ?>][value][attr_value]"
                    value="<?php echo esc_attr($attr_value); ?>"
                    placeholder="<?php esc_attr_e('e.g. Red', 'auto-assign-order-tags-pro-for-woocommerce'); ?>"
                    style="width: 100%;"
                />
                <p class="description"><?php esc_html_e('Leave empty to check for presence only. Case-insensitive partial match.', 'auto-assign-order-tags-pro-for-woocommerce'); ?></p>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
    
    /**
     * Check if condition is met
     *
     * @param mixed $return Return value.
     * @param mixed $order WC_Order object.
     * @param string $operator Operator.
     * @param mixed $value Value to check.
     * @return bool
     */
    public function is_match($return, $order, $operator, $value) {
        if (!$order || !is_a($order, 'WC_Order')) {
            return false;
        }
        
        $target_attr = !empty($value['custom_attr']) ? trim($value['custom_attr']) : (isset($value['global_attr']) ? $value['global_attr'] : '');
        $target_val = isset($value['attr_value']) ? strtolower(trim($value['attr_value'])) : '';
        
        if (empty($target_attr)) {
            return false;
        }
        
        $found = false;
        
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            if (!$product) {
                continue;
            }

            if ($product->is_type('variation')) {
                // Variation attributes are flat: [ 'pa_color' => 'blue', 'size' => 'Large' ]
                $variation_attrs = $product->get_attributes(); // strings, not objects
                $parent_product  = wc_get_product($product->get_parent_id());

                foreach ($variation_attrs as $attr_key => $attr_val) {
                    // attr_key is like 'pa_color' (taxonomy) or 'size' (custom)
                    $attr_name = str_replace('attribute_', '', $attr_key); // usually not prefixed here, but normalize just in case

                    if (strtolower($attr_name) !== strtolower($target_attr)) {
                        continue;
                    }

                    if (empty($target_val)) {
                        $found = true;
                        break 2;
                    }

                    $val_to_check = $attr_val;

                    // For taxonomy attributes, the stored value is a term SLUG, not the name
                    if (taxonomy_exists($attr_key)) {
                        $term = get_term_by('slug', $attr_val, $attr_key);
                        if ($term) {
                            $val_to_check = $term->name . ' ' . $term->slug;
                        }
                    }

                    if (strpos(strtolower($val_to_check), $target_val) !== false) {
                        $found = true;
                        break 2;
                    }
                }

                continue; // done with this item, skip the object-based logic below
            }
            
            $attributes = $product->get_attributes();
            
            foreach ($attributes as $attr) {
                // Check if attribute name matches
                // For global attributes, get_name() returns 'pa_color'
                // For custom attributes, get_name() returns 'Color'
                if (strtolower($attr->get_name()) === strtolower($target_attr)) {
                    
                    // If no value specified, we just need the attribute to exist
                    if (empty($target_val)) {
                        $found = true;
                        break 2;
                    }
                    
                    // Check value
                    $options = $attr->get_options();
                    
                    if ($attr->is_taxonomy()) {
                        foreach ($options as $term_id) {
                            $term = get_term($term_id);
                            if ($term && !is_wp_error($term)) {
                                if (strpos(strtolower($term->name), $target_val) !== false || strpos(strtolower($term->slug), $target_val) !== false) {
                                    $found = true;
                                    break 3;
                                }
                            }
                        }
                    } else {
                        foreach ($options as $opt) {
                            if (strpos(strtolower($opt), $target_val) !== false) {
                                $found = true;
                                break 3;
                            }
                        }
                    }
                }
            }
        }
        
        if ($operator === 'has_attr') {
            return $found;
        } elseif ($operator === 'not_has_attr') {
            return !$found;
        }
        
        return false;
    }
}

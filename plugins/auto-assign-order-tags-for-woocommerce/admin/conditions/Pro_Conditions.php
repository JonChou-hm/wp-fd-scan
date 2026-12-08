<?php
namespace PISOL\AAOT\ADMIN\conditions;

/**
 * PRO Conditions (locked in free version)
 *
 * Adds PRO-only entries to the condition dropdown via filter.
 * Options stay disabled (lock in name) until the PRO plugin unlocks them.
 * No operators, value fields or matching logic here - PRO provides those.
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 */

defined('ABSPATH') || exit;

/**
 * Registers all PRO-only condition stubs
 */
class Pro_Conditions {

    /**
     * Constructor - hook into condition lists
     */
    public function __construct() {
        add_filter('pisol_aaot_condition_objects', array($this, 'add_pro_conditions'));
        add_filter('pisol_aaot_condition_types', array($this, 'add_pro_condition_types'));
    }

    /**
     * Get PRO-only condition definitions
     *
     * @return array List of [id, name, group].
     */
    private function get_pro_definitions() {
        return array(
            array(
                'id'    => 'total_spend',
                'name'  => __('Customer Total Spend (PRO) &#128274;', 'auto-assign-order-tags-for-woocommerce'),
                'group' => 'Customer',
            ),
            array(
                'id'    => 'new_user',
                'name'  => __('New / Returning Customer (PRO) &#128274;', 'auto-assign-order-tags-for-woocommerce'),
                'group' => 'Customer',
            ),
            array(
                'id'    => 'order_note',
                'name'  => __('Order Notes (PRO) &#128274;', 'auto-assign-order-tags-for-woocommerce'),
                'group' => 'Order',
            ),
            array(
                'id'    => 'virtual_product_quantity',
                'name'  => __('Virtual / Non-Virtual Product Quantity (PRO) &#128274;', 'auto-assign-order-tags-for-woocommerce'),
                'group' => 'Product',
            ),
        );
    }

    /**
     * Inject PRO stubs into the grouped condition objects
     *
     * @param array $objects Existing condition objects.
     * @return array
     */
    public function add_pro_conditions($objects) {
        foreach ($this->get_pro_definitions() as $def) {
            $objects[] = new class($def['id'], $def['name'], $def['group']) {
                private $id;
                private $name;
                private $group;

                public function __construct($id, $name, $group) {
                    $this->id    = $id;
                    $this->name  = $name;
                    $this->group = $group;
                }

                public function get_id() {
                    return $this->id;
                }

                public function get_name() {
                    return $this->name;
                }

                public function get_group() {
                    return $this->group;
                }
            };
        }

        return $objects;
    }

    /**
     * Inject PRO entries into the flat condition types (fallback path)
     *
     * @param array $condition_types Existing condition types.
     * @return array
     */
    public function add_pro_condition_types($condition_types) {
        foreach ($this->get_pro_definitions() as $def) {
            if (!isset($condition_types[$def['id']])) {
                $condition_types[$def['id']] = $def['name'];
            }
        }

        return $condition_types;
    }
}

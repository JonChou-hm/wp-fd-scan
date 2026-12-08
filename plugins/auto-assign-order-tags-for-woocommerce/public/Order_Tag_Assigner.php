<?php
namespace PISOL\AAOT\FRONT;

defined('ABSPATH') || exit;

/**
 * Class for assigning tags to orders based on defined conditions
 */
class Order_Tag_Assigner {
    
    /**
     * The single instance of this class
     *
     * @var Order_Tag_Assigner
     */
    private static $instance = null;

    /**
     * Main instance
     * 
     * Ensures only one instance is loaded or can be loaded.
     *
     * @return Order_Tag_Assigner
     */
    public static function get_instance() {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    public function __construct() {
        // Hook into order creation
        add_action('woocommerce_checkout_order_created', array($this, 'assign_tags_to_order'), 10, 1);

        add_action('woocommerce_store_api_checkout_order_processed', array($this, 'assign_tags_to_order'), 10, 1);
                
        // Hook into order status changes
        add_action('woocommerce_order_status_changed', array($this, 'handle_order_status_change'), 10, 3);

        add_action('pisol_aaot_tag_applied_async', array($this, 'send_notifications_async'), 10, 4);

    }

    /**
     * Assign tags to order when it's placed
     *
     * @param int $order_id Order ID
     */
    public function assign_tags_to_order($order) {

        /**
         * we need to get the fresh order copy so it has the latest meta data
         * otherwise the order meta data will be empty and we will not be able to assign tags
         */
        if(empty($order)) return;
        
        $order_id = is_numeric($order) ? $order : $order->get_id();
        
        $order = wc_get_order($order_id);
        
        $tags_processed = $this->process_order_tags($order);
    }    
    
    /**
     * Handle order status change and reassign tags
     *
     * @param int $order_id Order ID
     * @param string $status_from Old status
     * @param string $status_to New status
     */
    public function handle_order_status_change($order_id, $status_from, $status_to) {
        
        // Get the order object
        $order = wc_get_order($order_id);
        
        if (!$order) {
            return;
        }
        
        // Process the order tags
        $tags_processed = $this->process_order_tags($order);
    }

    /**
     * Process order and assign matching tags
     *
     * @param int $order_id Order ID
     */
    private function process_order_tags($order) {

        if (!$order) return;

        // Clear existing tags first
        //$order->update_meta_data('_aaot_order_tags', array());
        
        // Get all tags with their conditions
        $all_tags = $this->get_all_tags();
        if (empty($all_tags)) {
            $order->save_meta_data(); // Save the empty tags if no tags exist
            return;
        }
        
        $assigned_tags = array();
        
        // Check each tag's conditions against the order
        foreach ($all_tags as $tag) {

            if ($this->check_tag_conditions($tag, $order)) {
                $this->assign_tag_to_order($tag, $order);
                $assigned_tags[] = $tag->name;
            }

        }
        
        // Even if no tags were assigned, we need to save to ensure old tags are removed
        $order->save_meta_data();
    }

    /**
     * Get all configured tags with their conditions
     *
     * @return array Array of tag objects with conditions
     */
    private function get_all_tags() {
        $tags = array();
        
        // Get all published tags from the custom post type
        $tag_posts = get_posts(array(
            'post_type' => 'pisol_aaot_tags',
            'post_status' => 'publish',
            'numberposts' => -1,
        ));
        
        if (empty($tag_posts)) return array();
        
        foreach ($tag_posts as $post) {
            $tag = new \stdClass();
            $tag->id = $post->ID;
            $tag->name = $post->post_title;
            $tag->conditions = get_post_meta($post->ID, '_pisol_aaot_conditions', true);
            $tags[] = $tag;
        }
        
        return $tags;
    }

    /**
     * Check if tag conditions match the order
     *
     * @param object $tag Tag object with conditions
     * @param \WC_Order $order Order object
     * @return bool Whether conditions match
     */
    private function check_tag_conditions($tag, $order) {
        if (empty($tag->conditions)) return false;
        
        $groups = $tag->conditions;
        if (empty($groups) || !is_array($groups)) return false;
        
        // If there are no condition groups, return false
        if (count($groups) === 0) return false;
        
        $group_results = array();
        $group_index = 0;
        
        // Loop through each condition group and evaluate it
        foreach ($groups as $group_id => $group) {
            $result = $this->check_condition_group($group, $order);
            if ($result !== null) {
                $group_results[$group_id] = $result;
                $groups[$group_id]['result'] = $result; // Store the result in the group for debugging
                $group_index++;
            }
        }
        
        // If no valid groups were processed, return false
        if (empty($group_results)) {
            return false;
        }
        
        // Evaluate multiple groups with their logic operators
        return $this->evaluate_group_relationships($groups);
    }

    /**
     * Check if a single condition group matches
     *
     * @param array $group Group to check
     * @param \WC_Order $order Order object
     * @return bool|null Whether group matches, or null if group is invalid
     */
    private function check_condition_group($group, $order) {
        // Skip if not a valid group
        if (!isset($group['conditions']) || !is_array($group['conditions']) || empty($group['conditions'])) {
            return null;
        }
        
        // Get the match type (all or any)
        $match_type = isset($group['match_type']) ? $group['match_type'] : 'all';
        
        // Track results for conditions in this group
        $condition_results = array();
        
        // Process each condition in this group
        foreach ($group['conditions'] as $condition) {
            // Skip invalid conditions
            if (!isset($condition['type']) || empty($condition['type'])) {
                continue;
            }
            
            // Evaluate the condition
            $eval_result = $this->evaluate_condition($condition, $order);

            if($eval_result === null) {
                continue; // Skip if evaluation failed
            }

            /**
             * this improves the performance as we dont have to check other conditions
             */
            if($match_type === 'all' && $eval_result === false) {
                return false; // If match_type is 'all' and any condition fails, return false
            }

            $condition_results[] = $eval_result;
        }
        
        // If no valid conditions in this group, return null
        if (empty($condition_results)) {
            return null;
        }
        
        // Determine if this group matches based on its match_type
        if ($match_type === 'all') {
            // All conditions must match
            return !in_array(false, $condition_results, true);
        } else {
            // Any condition can match
            return in_array(true, $condition_results, true);
        }
    }

    function evaluate_group_relationships($groups_results) {
        // Get indexed array version
        $items = array_values($groups_results);
    
        // Step 1: resolve all ANDs
        for ($i = 0; $i < count($items) - 1; $i++) {
            if (isset($items[$i + 1]['logic']) && strtoupper($items[$i + 1]['logic']) === 'AND') {
                $items[$i + 1]['result'] = $items[$i]['result'] && $items[$i + 1]['result'];
                $items[$i]['result'] = null; // mark as merged
            }
        }
    
        // Step 2: resolve all ORs
        $result = false;
        foreach ($items as $item) {
            if ($item['result'] !== null) {
                $result = $result || $item['result'];
            }
        }
    
        return $result;
    }
    
    /**
     * Evaluate a single condition rule using filters
     *
     * @param array $rule Condition rule
     * @param \WC_Order $order Order object
     * @return bool Whether the condition is met
     */
    private function evaluate_condition($rule, $order) {
        $type = sanitize_text_field($rule['type'] ?? '');
        $operator = sanitize_text_field($rule['operator'] ?? '');
        $value = $rule['value'] ?? '';
        
        // Default result is false
        $result = false;
        
        /**
         * Filter to evaluate a condition
         * 
         * @param bool $result Default result (false)
         * @param \WC_Order $order The order object
         * @param string $operator The comparison operator
         * @param mixed $value The value to compare against
         * @return bool Whether the condition is met
         */
        return apply_filters(
            "pisol_aaot_{$type}_is_match",
            $result,
            $order,
            $operator,
            $value
        );
    }

    /**
     * Assign tag to the order
     *
     * @param object $tag Tag to assign
     * @param \WC_Order $order Order object
     */
    private function assign_tag_to_order($tag, $order) {
        // Get existing order tags
        $order_tags = $order->get_meta('_aaot_order_tags', true);
        if (!is_array($order_tags)) {
            $order_tags = array();
        }
        
        // Add tag if not already assigned
        if (!in_array($tag->id, $order_tags)) {
            $order_tags[] = $tag->id;
            $order->update_meta_data('_aaot_order_tags', $order_tags);
            $order->add_order_note(
                sprintf(
                    /* translators: %s: tag assigned */
                    __('Auto-assigned tag: %s', 'auto-assign-order-tags-for-woocommerce'),
                    $tag->name
                )
            );
            $order->save_meta_data();
            
            /**
             * Action fired when a tag is applied to an order
             *
             * @param int $tag_id Tag ID that was applied
             * @param int $order_id Order ID the tag was applied to
             * @param string $source Source of the tag application
             * @param bool $force Whether to force the execution
             */
            if (function_exists('as_enqueue_async_action')) {
                as_enqueue_async_action(
                    'pisol_aaot_tag_applied_async',
                    array(
                        'tag_id'   => $tag->id,
                        'order_id' => $order->get_id(),
                        'source'   => 'auto-assigning',
                        'force'    => false,
                    ),
                    'pisol_aaot'
                );
            } else {
                // Fallback if Action Scheduler isn't available for some reason
                do_action('pisol_aaot_tag_applied', $tag->id, $order->get_id(), 'auto-assigning', false);
            }
        }
    }

    public function send_notifications_async($tag_id, $order_id, $source, $force = false) {
        do_action('pisol_aaot_tag_applied', $tag_id, $order_id, $source, $force);
    }
}

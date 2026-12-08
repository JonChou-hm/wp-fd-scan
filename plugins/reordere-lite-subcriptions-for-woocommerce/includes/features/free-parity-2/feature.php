<?php
/**
 * Free-plan parity, part 2: Stripe SEPA Direct Debit, iDEAL and Bancontact renewals (stripe-apm.php),
 * linked plan templates (plan-templates.php, ReordeRe > Plan templates) and a "Subscription" marker on
 * subscription products in Products > All Products.
 *
 * Loaded by one require line in the main plugin file, after the free-parity feature whose functions it uses.
 *
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/stripe-apm.php';
require_once __DIR__ . '/plan-templates.php';

// Products list: mark subscription products next to their name (shown with the other post states).
add_filter('display_post_states', function ($states, $post) {
    if ($post instanceof WP_Post && 'product' === $post->post_type && 'yes' === get_post_meta($post->ID, '_enable_subscription', true)) {
        $states['rorder_lite_subscription'] = '<span class="dashicons dashicons-update" style="font-size:16px;width:16px;height:16px;vertical-align:text-bottom" aria-hidden="true"></span> ' . esc_html__('Subscription', 'reordere-lite-subcriptions-for-woocommerce');
    }
    return $states;
}, 10, 2);

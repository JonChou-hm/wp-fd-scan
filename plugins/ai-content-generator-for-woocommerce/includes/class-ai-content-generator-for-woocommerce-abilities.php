<?php
/**
 * Plugin Abilities (WP Abilities API — WP 6.9+)
 *
 * This class is the public integration point registered with the WP Abilities API.
 * All method implementations live in trait files under includes/abilities/.
 *
 * Trait layout:
 *  trait-abilities-register-content.php  — category + content generation ability registrations
 *  trait-abilities-register-product.php  — product CRUD + order + coupon ability registrations
 *  trait-abilities-register-bogo.php     — BOGO ability registrations (conditional on Smart Coupon)
 *  trait-abilities-execute.php           — execute callbacks: content, product, order, permission
 *  trait-abilities-execute-bogo.php      — execute callbacks: BOGO coupon operations
 *
 * @package AI_Content_Generator_For_WooCommerce
 * @since 1.0.6
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/abilities/trait-abilities-register-content.php';
require_once __DIR__ . '/abilities/trait-abilities-register-product.php';
require_once __DIR__ . '/abilities/trait-abilities-register-bogo.php';
require_once __DIR__ . '/abilities/trait-abilities-execute.php';
require_once __DIR__ . '/abilities/trait-abilities-execute-bogo.php';

class AI_Content_Generator_For_WooCommerce_Abilities {
    use AI_Content_Generator_Abilities_Register_Content;
    use AI_Content_Generator_Abilities_Register_Product;
    use AI_Content_Generator_Abilities_Register_Bogo;
    use AI_Content_Generator_Abilities_Execute;
    use AI_Content_Generator_Abilities_Execute_Bogo;

    /**
     * Registers the plugin category.
     * Hooked to wp_abilities_api_categories_init.
     *
     * @return void
     */
    public function register_category_hook() {
        $this->register_category();
    }

    /**
     * Registers all plugin abilities.
     * Hooked to wp_abilities_api_init.
     *
     * @return void
     */
    public function register_abilities_hook() {
        $this->register_generate_description();
        $this->register_generate_short_description();
        $this->register_generate_image();
        $this->register_generate_brands();
        $this->register_generate_tags();
        $this->register_mark_ai_generated();
        $this->register_create_product_draft();
        $this->register_create_product_published();
        $this->register_publish_product_draft();
        $this->register_create_shop_coupon();
        $this->register_search_product_id();
        $this->register_update_product();
        $this->register_delete_product();
        $this->register_update_order_status();

        if ( class_exists( 'Wt_Smart_Coupon' ) ) {
            $this->register_create_bogo();
            $this->register_trash_bogo();
            $this->register_list_bogos();
            $this->register_toggle_bogo_status();
            $this->register_restore_bogo();
            $this->register_delete_bogo_permanently();
            $this->register_duplicate_bogo();
        }
    }
}
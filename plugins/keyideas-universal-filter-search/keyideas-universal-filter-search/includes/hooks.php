<?php
/**
 * Central plugin hook registration.
 *
 * @package KeyideasUniversalFilterSearch
 */

defined( 'ABSPATH' ) || exit;

register_activation_hook( KUFS_PLUGIN_FILE, 'kufs_activate' );
register_deactivation_hook( KUFS_PLUGIN_FILE, 'kufs_deactivate' );

add_action( 'plugins_loaded', 'kufs_maybe_upgrade_database', 5 );
if ( is_admin() ) {
	add_action( 'admin_menu', 'kufs_admin_add_menu_page' );
add_action( 'admin_init', 'kufs_maybe_redirect_to_setup_wizard' );
add_action( 'admin_enqueue_scripts', 'kufs_admin_enqueue_assets' );
	add_action( 'admin_post_kufs_save_setup_wizard', 'kufs_handle_setup_wizard_submission' );
add_action( 'admin_post_kufs_save_filter_set', 'kufs_handle_filter_set_submission' );
	add_action( 'wp_ajax_kufs_setup_wizard_preview', 'kufs_handle_ajax_setup_wizard_preview' );
add_action( 'wp_ajax_kufs_ajax_save_filter_set', 'kufs_handle_ajax_filter_set_submission' );
	add_action( 'wp_ajax_kufs_toggle_filter_set_status', 'kufs_handle_ajax_filter_set_status_toggle' );
	add_action( 'wp_ajax_kufs_toggle_smart_search', 'kufs_handle_ajax_smart_search_toggle' );
	add_action( 'wp_ajax_kufs_toggle_search_form_status', 'kufs_handle_ajax_search_form_status' );
	add_action( 'admin_post_kufs_search_form_action', 'kufs_handle_search_form_action' );
	add_action( 'wp_ajax_kufs_search_form_action', 'kufs_handle_ajax_search_form_action' );
	add_action( 'admin_post_kufs_save_search_form', 'kufs_handle_save_search_form' );
	add_action( 'wp_ajax_kufs_save_search_form', 'kufs_handle_ajax_save_search_form' );
	add_action( 'wp_ajax_kufs_smart_search_view', 'kufs_handle_ajax_smart_search_view' );
	add_action( 'admin_post_kufs_save_smart_search_settings', 'kufs_handle_save_smart_search_settings' );
	add_action( 'wp_ajax_kufs_save_smart_search_settings', 'kufs_handle_ajax_save_smart_search_settings' );
	add_action( 'wp_ajax_kufs_live_search', 'kufs_handle_ajax_live_search' );
	// Filter set AJAX refreshes on a results page need the same results-page hooks.
	if ( wp_doing_ajax() ) {
		add_action( 'init', 'kufs_frontend_register_search_results' );
	}
	add_action( 'wp_ajax_nopriv_kufs_live_search', 'kufs_handle_ajax_live_search' );


	add_action( 'wp_ajax_kufs_frontend_apply_filters', 'kufs_frontend_handle_ajax_apply_filters' );
	add_action( 'wp_ajax_nopriv_kufs_frontend_apply_filters', 'kufs_frontend_handle_ajax_apply_filters' );
	
add_action( 'admin_post_kufs_run_data_scan', 'kufs_handle_run_data_scan' );
	add_action( 'admin_post_kufs_create_missing_data', 'kufs_handle_create_missing_data' );
} else {
	add_action( 'wp_enqueue_scripts', 'kufs_frontend_enqueue_assets' );
	add_action( 'wp', 'kufs_frontend_prepare_archive_toolbar' );
	add_action( 'woocommerce_before_shop_loop', 'kufs_frontend_render_archive_filters', 20 );
	add_action( 'woocommerce_before_shop_loop', 'kufs_frontend_render_product_target_open', 999 );
	add_action( 'woocommerce_after_shop_loop', 'kufs_frontend_render_product_target_close', 0 );
	add_action( 'woocommerce_after_shop_loop', 'kufs_frontend_render_plugin_pagination', 10 );
	// WooCommerce skips woocommerce_before_shop_loop when there are no results; keep the filters visible.
	add_action( 'woocommerce_no_products_found', 'kufs_frontend_render_archive_filters', 5 );
	add_action( 'woocommerce_no_products_found', 'kufs_frontend_render_product_target_open', 6 );
	add_action( 'woocommerce_no_products_found', 'kufs_frontend_render_product_target_close', 999 );
	add_filter( 'render_block', 'kufs_frontend_filter_pagination_blocks', 10, 2 );
	add_action( 'pre_get_posts', 'kufs_frontend_apply_archive_filters' );
	add_action( 'pre_get_posts', 'kufs_frontend_reapply_archive_overrides', 15 );
	add_shortcode( 'kufs_filter_set', 'kufs_frontend_render_shortcode' );
	add_action( 'wp_enqueue_scripts', 'kufs_frontend_enqueue_live_search_assets' );
	add_shortcode( 'kufs_live_search', 'kufs_frontend_render_live_search' );
	add_action( 'init', 'kufs_frontend_register_search_results' );
}

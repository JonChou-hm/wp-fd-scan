<?php
namespace B2BKit\Sales;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Purchase_Lists {

	public function init() {
		add_action( 'init', array( $this, 'register_post_type' ) );
		
		// Add endpoint to My Account
		add_action( 'init', array( $this, 'add_endpoints' ) );
		add_filter( 'query_vars', array( $this, 'add_query_vars' ), 0 );
		add_filter( 'woocommerce_account_menu_items', array( $this, 'add_menu_items' ) );
		add_action( 'woocommerce_account_b2bkit-purchase-lists_endpoint', array( $this, 'render_endpoint' ) );
	}

	public function register_post_type() {
		register_post_type( 'b2bkit_purchase_list', array(
			'public'             => false,
			'show_ui'            => current_user_can( 'manage_options' ),
			'show_in_menu'       => false, // Added manually in Settings.php to control order
			'labels'             => array(
				'name'          => __( 'Purchase Lists', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
				'singular_name' => __( 'Purchase List', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			),
			'supports'           => array( 'title' ),
		) );
	}

	public function add_endpoints() {
		add_rewrite_endpoint( 'b2bkit-purchase-lists', EP_ROOT | EP_PAGES );
	}

	public function add_query_vars( $vars ) {
		$vars[] = 'b2bkit-purchase-lists';
		return $vars;
	}

	public function add_menu_items( $items ) {
		// Insert after orders
		$new_items = array();
		foreach ( $items as $key => $item ) {
			$new_items[ $key ] = $item;
			if ( 'orders' === $key ) {
				$new_items['b2bkit-purchase-lists'] = __( 'Purchase Lists', 'b2bkit-advanced-wholesale-suite-by-dominopress' );
			}
		}
		return $new_items;
	}

	public function render_endpoint() {
		echo '<h2>' . esc_html__( 'My Purchase Lists', 'b2bkit-advanced-wholesale-suite-by-dominopress' ) . '</h2>';
		echo '<p>' . esc_html__( 'Save your frequently ordered items here for rapid reordering. (Frontend UI Placeholder)', 'b2bkit-advanced-wholesale-suite-by-dominopress' ) . '</p>';
		
		// Fetch lists for current user
		$args = array(
			'post_type'   => 'b2bkit_purchase_list',
			'author'      => get_current_user_id(),
			'post_status' => 'publish',
		);
		$lists = get_posts( $args );

		if ( empty( $lists ) ) {
			echo '<p>' . esc_html__( 'You have no saved purchase lists.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ) . '</p>';
		} else {
			echo '<ul>';
			foreach ( $lists as $list ) {
				echo '<li>' . esc_html( $list->post_title ) . ' - <button class="button">' . esc_html__( 'Load into Cart', 'b2bkit-advanced-wholesale-suite-by-dominopress' ) . '</button></li>';
			}
			echo '</ul>';
		}
	}
}

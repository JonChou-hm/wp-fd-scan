<?php 
	// if direct access
    if( !defined( 'ABSPATH' ) ){
        exit;
    }

	/**
	 * Register the custom post type for Smart Product Showcase.
	 */
	function pic_smartwoo_mainpost_register() {
		$labels = array(
			'name'                  => _x( 'Smart Product', 'Post Type General Name', 'smart-product-showcase' ),
			'singular_name'         => _x( 'Smart Product', 'Post Type Singular Name', 'smart-product-showcase' ),
			'menu_name'             => __( 'Smart Product', 'smart-product-showcase' ),
			'name_admin_bar'        => __( 'Smart Product', 'smart-product-showcase' ),
			'archives'              => __( 'Smart Product Archives', 'smart-product-showcase' ),
			'attributes'            => __( 'Smart Product Attributes', 'smart-product-showcase' ),
			'parent_item_colon'     => __( 'Parent Shortcode:', 'smart-product-showcase' ),
			'all_items'             => __( 'All Shortcode', 'smart-product-showcase' ),
			'add_new_item'          => __( 'Add New Shortcode', 'smart-product-showcase' ),
			'add_new'               => __( 'Add New Shortcode', 'smart-product-showcase' ),
			'new_item'              => __( 'New Shortcode', 'smart-product-showcase' ),
			'edit_item'             => __( 'Edit Shortcode', 'smart-product-showcase' ),
			'update_item'           => __( 'Update Shortcode', 'smart-product-showcase' ),
			'view_item'             => __( 'View Shortcode', 'smart-product-showcase' ),
			'view_items'            => __( 'View Shortcode', 'smart-product-showcase' ),
			'search_items'          => __( 'Search Shortcode', 'smart-product-showcase' ),
			'not_found'             => __( 'Shortcode Not found', 'smart-product-showcase' ),
			'not_found_in_trash'    => __( 'Shortcode Not found in Trash', 'smart-product-showcase' ),
			'featured_image'        => __( 'Shortcode Featured Image', 'smart-product-showcase' ),
			'set_featured_image'    => __( 'Set Smart Product featured image', 'smart-product-showcase' ),
			'remove_featured_image' => __( 'Remove Smart Product featured image', 'smart-product-showcase' ),
			'use_featured_image'    => __( 'Use as Smart Product featured image', 'smart-product-showcase' ),
			'insert_into_item'      => __( 'Insert into Shortcode', 'smart-product-showcase' ),
			'uploaded_to_this_item' => __( 'Uploaded to this item', 'smart-product-showcase' ),
			'items_list'            => __( 'Shortcode list', 'smart-product-showcase' ),
			'items_list_navigation' => __( 'Shortcode list navigation', 'smart-product-showcase' ),
			'filter_items_list'     => __( 'Filter Shortcode list', 'smart-product-showcase' ),
		);
		$args = array(
			'label'                 => __( 'Smart Product', 'smart-product-showcase' ),
			'description'           => __( 'Smart Product Post Description.', 'smart-product-showcase' ),
			'labels'                => $labels,
			'supports'              => array( 'title'),
			'hierarchical'          => false,
			'public'                => true,
			'show_ui'               => true,
			'show_in_admin_bar'     => false,
			'show_in_nav_menus'     => false,
			'can_export'            => true,
			'has_archive'           => true,
			'exclude_from_search'   => true,
			'publicly_queryable'    => true,
			'capability_type'       => 'page',
		);
		register_post_type( 'smartproductshowcase', $args );
	}
	add_action('init', 'pic_smartwoo_mainpost_register');

	/**
	 * Adds a custom column for displaying the shortcode.
	 *
	 * @param array $columns Existing columns.
	 * @return array Updated columns.
	 */
	function pic_smartwoo_pro_add_shortcode_column( $columns ) {
		$order='asc';
		if($_GET['order']=='asc') {
			$order='desc';
		}
		$columns = array(
			"cb"        => "<input type=\"checkbox\" />",
			"title"     => __('Shortcode Name', 'smart-product-showcase'),
			"shortcode" => __('Shortcode', 'smart-product-showcase'),
			"date"      => __('Date', 'smart-product-showcase'),
		);
		return $columns;
	}
	add_filter( 'manage_smartproductshowcase_posts_columns', 'pic_smartwoo_pro_add_shortcode_column' );

	/**
	 * Displays the shortcode in the custom column.
	 *
	 * @param string $column Column name.
	 * @param int $post_id Post ID.
	 */
	function pic_smartwoo_pro_add_posts_shortcode_display( $column, $post_id ) {
		if ( 'shortcode' === $column ) {
			printf(
				'<input style="background:#ddd" type="text" onClick="this.select();" readonly value="[picsmartwoo id=&quot;%s&quot;]" />',
				esc_attr( $post_id )
			);
		}
	}
	add_action( 'manage_smartproductshowcase_posts_custom_column', 'pic_smartwoo_pro_add_posts_shortcode_display', 10, 2 );
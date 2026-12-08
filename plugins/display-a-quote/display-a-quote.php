<?php
/*
 * Plugin Name: Display a Quote
 * Description: With this lightweight plugin you can display a random quote at your website.
 * Version: 2.4
 * Author: Guido
 * Author URI: https://www.guido.site
 * License: GPLv3
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Requires PHP: 7.4
 * Requires at least: 6.0
 * Text Domain: display-a-quote
 */

// disable direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// enqueue scripts
function daquote_enqueue_scripts() {
	wp_enqueue_style( 'daquote-styles', plugins_url( '/css/display-a-quote-style.min.css',__FILE__ ), array(), false );
}
add_action( 'wp_enqueue_scripts', 'daquote_enqueue_scripts' );

// register widget
function daquote_register_widget() {
	register_widget( 'daquote_widget' );
}
add_action( 'widgets_init', 'daquote_register_widget' );

// create quote post type
function daquote_custom_post_type() {
	$custom_post_type_args = array(
		'labels' => array(
			'name' => __( 'Quotes', 'display-a-quote' ),
			'singular_name' => __( 'Quote', 'display-a-quote' ),
			'all_items' => __( 'All quotes', 'display-a-quote' ),
			'add_new_item' => __( 'Add new quote', 'display-a-quote' ),
			'add_new' => __( 'New quote', 'display-a-quote' ),
			'new_item' => __( 'New quote', 'display-a-quote' ),
			'edit_item' => __( 'Edit quote', 'display-a-quote' ),
			'view_item' => __( 'View quote', 'display-a-quote' ),
			'search_items' => __( 'Search quotes', 'display-a-quote' ),
			'not_found' => __( 'No quotes found', 'display-a-quote' ),
			'not_found_in_trash' => __( 'No quotes found in trash', 'display-a-quote' ),
		),
		'menu_icon' => 'dashicons-format-quote',
		'public' => false,
		'can_export' => true,
		'show_ui' => true,
		'show_in_rest' => true,
		'capability_type' => 'post',
		'taxonomies' => array( 'daquote_cat' ),
		'supports' => array( 'title', 'editor' ),
	);
	register_post_type( 'daquote_quote', $custom_post_type_args );
}
add_action( 'init', 'daquote_custom_post_type' );

// create quote categories
function daquote_custom_taxonomy() {
	$disable_cats_column = get_option( 'daquote-setting-2' );
	if ( $disable_cats_column == 'yes' ) {
		$cats_column = false;
	} else {
		$cats_column = true;
	}
	$custom_taxonomy_args = array(
		'label' => __( 'Quote categories', 'display-a-quote' ),
		'public' => true,
		'hierarchical' => true,
		'show_in_nav_menus' => false,
		'show_admin_column' => $cats_column,
		'show_in_rest' => true,
	);
	register_taxonomy( 'daquote_cat', 'daquote_quote', $custom_taxonomy_args );
}
add_action( 'init', 'daquote_custom_taxonomy' );

// create metabox
function daquote_metabox() {
	add_meta_box(
		'daquote-metabox',
		__( 'Display a Quote', 'display-a-quote' ),
		'daquote_metabox_callback',
		'daquote_quote',
		'side',
		'default'
	);
}
add_action( 'add_meta_boxes', 'daquote_metabox' );

function daquote_metabox_callback( $post ) {
	// generate a nonce field
	wp_nonce_field( 'daquote_nonce_action', 'daquote_nonce' );

	// get previously saved meta values (if any)
	$hide_author = get_post_meta( $post->ID, 'daquote-hide-author', true );

	// metabox fields
	?>
	<p><?php esc_html_e( 'Use title field for the quote author and content field for the quote itself.', 'display-a-quote' ); ?></p>
	<p><input type="checkbox" id="daquote-hide-author" name="daquote-hide-author" value="yes" <?php checked( esc_attr( $hide_author ), 'yes' ); ?> />
	<label for="daquote-hide-author"><?php esc_html_e( 'Hide quote author in frontend.', 'display-a-quote' ); ?></label></p>
	<p><?php esc_html_e( 'Hide quote author for all quotes via the settings page. Or per block, shortcode or widget with an attribute.', 'display-a-quote' ); ?></p>
	<?php
}

// save quote
function daquote_save_quote_info( $post_id ) {
	// check if nonce is set
	if ( ! isset( $_POST['daquote_nonce'] ) ) {
		return;
	}
	// verify that nonce is valid
	if ( ! wp_verify_nonce( sanitize_key( $_POST['daquote_nonce'] ), 'daquote_nonce_action' ) ) {
		return;
	}
	// if this is an autosave, our form has not been submitted, so do nothing
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	// check user permission
	if ( ( get_post_type() != 'daquote_quote' ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	// checking values and save fields
	if ( isset( $_POST['daquote-hide-author'] ) ) {
		update_post_meta( $post_id, 'daquote-hide-author', 'yes' );
	} else {
		update_post_meta( $post_id, 'daquote-hide-author', 'no' );
	}
}
add_action( 'save_post', 'daquote_save_quote_info' );

// dashboard columns
function daquote_custom_columns( $columns ) {
	$disable_cats_column = get_option( 'daquote-setting-2' );
	if ( $disable_cats_column == 'yes' ) {
		$cats_column = '';
	} else {
		$cats_column = 'taxonomy-daquote_cat';
	}
	$disable_date_column = get_option( 'daquote-setting-3' );
	if ( $disable_date_column == 'yes' ) {
		$date_column = '';
	} else {
		$date_column = 'date';
	}
	$columns['quote'] = __( 'Quote', 'display-a-quote' );
	$admin_columns = array( 'cb', 'title', 'quote', $cats_column, $date_column );
	foreach ( $admin_columns as $admin_column ) {
		$new[$admin_column] = $columns[$admin_column];
	}
	return $new;
}
add_filter( 'manage_daquote_quote_posts_columns', 'daquote_custom_columns', 10 );

function daquote_custom_columns_content( $column_name ) {
	if ( 'quote' == $column_name ) {
		$quote = get_the_content();
		echo esc_html( wp_strip_all_tags( $quote ) );
	}
}
add_action( 'manage_daquote_quote_posts_custom_column', 'daquote_custom_columns_content', 10 );

// allowed blocks for quote
if ( ! function_exists( 'classicpress_version' ) && function_exists( 'register_block_type' ) && ( get_bloginfo( 'version' ) >= '6.3' ) ) {
	function daquote_allowed_block_types( $allowed_blocks, $editor_context ) {
		if( 'daquote_quote' === $editor_context->post->post_type ) {
			$allowed_blocks = array(
				'core/paragraph',
				'core/media-text',
				'core/image',
			);
			return $allowed_blocks;
		} else {
			return;
		}
	}
	add_filter( 'allowed_block_types_all', 'daquote_allowed_block_types', 11, 2 );
}

// add settings link
function daquote_action_links( $links ) {
	$settingslink = array( '<a href="'. admin_url( 'options-general.php?page=daquote' ) .'">'. __( 'Settings', 'display-a-quote' ) .'</a>' );
	return array_merge( $links, $settingslink );
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'daquote_action_links' );

// include files
include 'display-a-quote-options.php';
if ( ! function_exists( 'classicpress_version' ) && ( get_bloginfo( 'version' ) >= '6.3' ) ) {
	include 'block/display-a-quote-block.php';
}
include 'display-a-quote-widget.php';
include 'display-a-quote-shortcode.php';

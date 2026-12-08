<?php
/**
 * Admin columns customization class.
 *
 * Handles custom columns in the agent post type list table.
 *
 * @package    Magexchat_Multi_Agent_Chat
 * @subpackage Includes/Post_Type
 * @since      1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin columns customization class.
 *
 * Manages custom columns and sorting for the agent list table.
 *
 * @since 1.0.0
 */
class Magexchat_Admin_Columns {

	/**
	 * Initialize the class and set up hooks.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_filter( 'manage_magex-wa-account_posts_columns', array( $this, 'magexchat_add_custom_columns' ) );
		add_action( 'manage_magex-wa-account_posts_custom_column', array( $this, 'magexchat_render_custom_column' ), 10, 2 );
		add_filter( 'manage_edit-magex-wa-account_sortable_columns', array( $this, 'magexchat_sortable_columns' ) );
		add_action( 'pre_get_posts', array( $this, 'magexchat_custom_column_query' ) );
	}

	/**
	 * Add custom columns to the agent list table.
	 *
	 * Adds a WhatsApp Number column to the post list table.
	 *
	 * @since 1.0.0
	 * @param array $columns Existing columns.
	 * @return array Modified columns array.
	 */
	public function magexchat_add_custom_columns( $columns ) {
		unset( $columns['date'] );
		$columns['magexchat_whatsapp_number'] = esc_html__( 'WhatsApp Number', 'magexchat-multi-agent-chat' );
		$columns['magexchat_shortcode']       = esc_html__( 'Shortcode', 'magexchat-multi-agent-chat' );
		$columns['date']                = esc_html__( 'Date', 'magexchat-multi-agent-chat' );
		return $columns;
	}

	/**
	 * Render content for custom columns.
	 *
	 * Outputs the WhatsApp number for the custom column.
	 *
	 * @since 1.0.0
	 * @param string $column  The column name.
	 * @param int    $post_id The post ID.
	 */
	public function magexchat_render_custom_column( $column, $post_id ) {
		if ( 'magexchat_whatsapp_number' === $column ) {
			$number = get_post_meta( $post_id, 'magexchat_number', true );
			echo esc_html( $number ? $number : '—' );
		}
		if ( 'magexchat_shortcode' === $column ) {
			$shortcode_html = '<div class="magexchat-shortcode-wrap"><div class="magexchat-shortcode-preview">[magexchat_button id="' . $post_id . '"]</div></div>';
			echo wp_kses_post( $shortcode_html );
		}
	}

	/**
	 * Make custom columns sortable.
	 *
	 * Enables sorting by WhatsApp number in the list table.
	 *
	 * @since 1.0.0
	 * @param array $columns Existing sortable columns.
	 * @return array Modified sortable columns array.
	 */
	public function magexchat_sortable_columns( $columns ) {
		$columns['magexchat_whatsapp_number'] = 'magexchat_number';
		return $columns;
	}

	/**
	 * Handle query modification for custom column sorting.
	 *
	 * Modifies the query to enable sorting by meta value
	 * when sorting by WhatsApp number.
	 *
	 * @since 1.0.0
	 * @param WP_Query $query The WordPress query object.
	 */
	public function magexchat_custom_column_query( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( $query->get( 'orderby' ) === 'magexchat_number' ) {
			$query->set( 'meta_key', 'magexchat_number' );
			$query->set( 'orderby', 'meta_value' );
		}
	}
}

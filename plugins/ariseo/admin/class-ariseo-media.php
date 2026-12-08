<?php
/**
 * Media Library: an alt text column and a "Missing alt text" filter (list view).
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Media Library helpers.
 */
class AriSEO_Media {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_filter( 'manage_media_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_media_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'filter_control' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_query' ) );
	}

	/**
	 * Add the column.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		$columns['ariseo_alt'] = __( 'Alt text', 'ariseo' );
		return $columns;
	}

	/**
	 * Print the column.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Attachment ID.
	 */
	public static function column( $column, $post_id ) {
		if ( 'ariseo_alt' !== $column || ! wp_attachment_is_image( $post_id ) ) {
			return;
		}
		$alt = trim( (string) get_post_meta( $post_id, '_wp_attachment_image_alt', true ) );
		if ( '' === $alt ) {
			echo '<em>' . esc_html__( 'Missing', 'ariseo' ) . '</em> ';
			if ( current_user_can( 'edit_post', $post_id ) ) {
				echo '<a href="' . esc_url( get_edit_post_link( $post_id ) ) . '">' . esc_html__( 'Add', 'ariseo' ) . '<span class="screen-reader-text"> ' . esc_html( get_the_title( $post_id ) ) . '</span></a>';
			}
			return;
		}
		echo esc_html( $alt );
	}

	/**
	 * Whether the "Missing alt text" filter is on.
	 *
	 * @return bool
	 */
	private static function filtering() {
		return isset( $_GET['ariseo_alt'] ) && 'missing' === sanitize_key( wp_unslash( $_GET['ariseo_alt'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- list filter only.
	}

	/**
	 * Filter dropdown above the Media list.
	 *
	 * @param string $post_type Post type of the list.
	 */
	public static function filter_control( $post_type ) {
		if ( 'attachment' !== $post_type ) {
			return;
		}
		echo '<label class="screen-reader-text" for="ariseo-alt-filter">' . esc_html__( 'Filter by alt text', 'ariseo' ) . '</label>';
		echo '<select name="ariseo_alt" id="ariseo-alt-filter"><option value="">' . esc_html__( 'Any alt text', 'ariseo' ) . '</option>';
		echo '<option value="missing"' . selected( self::filtering(), true, false ) . '>' . esc_html__( 'Missing alt text', 'ariseo' ) . '</option></select>';
	}

	/**
	 * Limit the Media list to images without alt text.
	 *
	 * @param WP_Query $query Query.
	 */
	public static function filter_query( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || ! self::filtering() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'upload' !== $screen->id ) {
			return;
		}
		$query->set( 'post_mime_type', 'image' );
		$query->set(
			'meta_query',
			array(
				'relation' => 'OR',
				array(
					'key'     => '_wp_attachment_image_alt',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'   => '_wp_attachment_image_alt',
					'value' => '',
				),
			)
		);
	}
}

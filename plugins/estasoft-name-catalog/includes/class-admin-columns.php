<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds a sortable "Meaning" column to the Names admin list table.
 * Gender and Origin columns already appear automatically because their
 * taxonomies are registered with 'show_admin_column' => true.
 */
class WPNED_Admin_Columns {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'manage_wpned_name_posts_columns', array( $this, 'add_columns' ) );
		add_action( 'manage_wpned_name_posts_custom_column', array( $this, 'render_column' ), 10, 2 );
		add_filter( 'manage_edit-wpned_name_sortable_columns', array( $this, 'sortable_columns' ) );
		add_action( 'pre_get_posts', array( $this, 'handle_sorting' ) );
	}

	/**
	 * Places our "Meaning" column right before the Date column (i.e.
	 * after Gender/Origin, which WordPress core already inserted into
	 * the array by this point). Previously this inserted Meaning
	 * immediately after Title instead, which pushed it in front of
	 * Gender/Origin - on a narrower admin window, that meant the two
	 * columns most useful for a quick scan (Gender, Origin) were the
	 * ones most likely to get cut off, not the free-text Meaning field.
	 *
	 * @param array $columns
	 * @return array
	 */
	public function add_columns( $columns ) {
		$new_columns  = array();
		$insert_key   = 'wpned_meaning';
		$insert_label = __( 'Meaning', 'estasoft-name-catalog' );
		$inserted     = false;

		foreach ( $columns as $key => $label ) {
			if ( ! $inserted && in_array( $key, array( 'date', 'comments' ), true ) ) {
				$new_columns[ $insert_key ] = $insert_label;
				$inserted                   = true;
			}
			$new_columns[ $key ] = $label;
		}

		// Fallback: if neither a "date" nor "comments" column exists
		// (an unusual admin configuration), just append at the end
		// rather than silently dropping the column.
		if ( ! $inserted ) {
			$new_columns[ $insert_key ] = $insert_label;
		}

		return $new_columns;
	}

	public function render_column( $column, $post_id ) {
		if ( 'wpned_meaning' === $column ) {
			$meaning = get_post_meta( $post_id, '_wpned_meaning', true );
			echo $meaning ? esc_html( $meaning ) : '&#8212;';
		}
	}

	public function sortable_columns( $columns ) {
		$columns['wpned_meaning'] = 'wpned_meaning';
		return $columns;
	}

	/**
	 * Sort by the meaning meta value when requested, restricted strictly
	 * to the admin list screen for our own post type (never touches
	 * front-end queries).
	 *
	 * @param WP_Query $query
	 */
	public function handle_sorting( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( 'wpned_name' !== $query->get( 'post_type' ) ) {
			return;
		}

		if ( 'wpned_meaning' === $query->get( 'orderby' ) ) {
			$query->set( 'meta_key', '_wpned_meaning' );
			$query->set( 'orderby', 'meta_value' );
		}
	}
}

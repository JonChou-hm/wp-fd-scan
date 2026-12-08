<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress's built-in "Bulk Edit" already lets you check/set Gender
 * and Origin terms for multiple selected names at once (both
 * taxonomies are hierarchical with an admin UI, so WordPress adds
 * that checkbox panel automatically - no code needed for that part).
 *
 * What's missing is a *quicker* path for the single most common bulk
 * edit: setting Gender, which only ever has a handful of terms. This
 * adds one bulk action per Gender term ("Set Gender: Boy", "Set
 * Gender: Girl", etc.) directly in the "Bulk actions" dropdown, so it
 * takes one click instead of opening the Bulk Edit panel. Origin
 * isn't given the same treatment since a large directory can have far
 * too many origin terms to list sensibly in a dropdown - the native
 * Bulk Edit panel's searchable term box already handles that case well.
 */
class WPNED_Bulk_Edit {

	private static $instance = null;

	const ACTION_PREFIX = 'wpned_set_gender_';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'bulk_actions-edit-wpned_name', array( $this, 'add_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-wpned_name', array( $this, 'handle_bulk_action' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'show_result_notice' ) );
	}

	/**
	 * @param array $actions
	 * @return array
	 */
	public function add_bulk_actions( $actions ) {
		$terms = get_terms(
			array(
				'taxonomy'   => 'wpned_gender',
				'hide_empty' => false,
			)
		);

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return $actions;
		}

		foreach ( $terms as $term ) {
			/* translators: %s: gender term name, e.g. "Boy" */
			$actions[ self::ACTION_PREFIX . $term->term_id ] = sprintf( __( 'Set Gender: %s', 'estasoft-name-catalog' ), $term->name );
		}

		return $actions;
	}

	/**
	 * @param string $redirect_to
	 * @param string $action
	 * @param array  $post_ids
	 * @return string
	 */
	public function handle_bulk_action( $redirect_to, $action, $post_ids ) {
		if ( 0 !== strpos( $action, self::ACTION_PREFIX ) ) {
			return $redirect_to;
		}

		$term_id = absint( substr( $action, strlen( self::ACTION_PREFIX ) ) );
		if ( ! $term_id || ! current_user_can( 'edit_posts' ) ) {
			return $redirect_to;
		}

		$term = get_term( $term_id, 'wpned_gender' );
		if ( ! $term || is_wp_error( $term ) ) {
			return $redirect_to;
		}

		$updated = 0;
		foreach ( (array) $post_ids as $post_id ) {
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				continue;
			}
			$result = wp_set_object_terms( $post_id, array( $term_id ), 'wpned_gender' );
			if ( ! is_wp_error( $result ) ) {
				$updated++;
			}
		}

		return add_query_arg(
			array(
				'wpned_gender_bulk_updated' => $updated,
				'wpned_gender_bulk_term'    => rawurlencode( $term->name ),
			),
			$redirect_to
		);
	}

	public function show_result_notice() {
		if ( empty( $_GET['wpned_gender_bulk_updated'] ) ) {
			return;
		}

		$count = absint( $_GET['wpned_gender_bulk_updated'] );
		$term_name = isset( $_GET['wpned_gender_bulk_term'] ) ? sanitize_text_field( wp_unslash( $_GET['wpned_gender_bulk_term'] ) ) : '';

		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: 1: number of names updated, 2: gender term name */
					_n( 'Updated %1$d name to Gender: %2$s.', 'Updated %1$d names to Gender: %2$s.', $count, 'estasoft-name-catalog' ),
					$count,
					$term_name
				)
			)
		);
	}
}

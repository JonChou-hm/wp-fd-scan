<?php
/**
 * AJAX endpoints: one assign or undo batch per request, and the instant settings save.
 *
 * @package BPFIR
 */

defined( 'ABSPATH' ) || exit;

class BPFIR_Ajax {

	/**
	 * @var BPFIR_Assigner[] Keyed by content type.
	 */
	private $assigners;

	/**
	 * @param BPFIR_Assigner[] $assigners Assigners keyed by content type.
	 */
	public function __construct( array $assigners ) {
		$this->assigners = $assigners;
	}

	public function register() {
		add_action( 'wp_ajax_bpfir_assign_batch', array( $this, 'handle_assign' ) );
		add_action( 'wp_ajax_bpfir_unassign_batch', array( $this, 'handle_unassign' ) );
		add_action( 'wp_ajax_bpfir_save_settings', array( $this, 'handle_save' ) );
	}

	public function handle_assign() {
		check_ajax_referer( 'bpfir_batch', 'nonce' );
		self::require_capability();
		$assigner = $this->assigner_for( isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '' );
		if ( $assigner->pool()->is_empty() ) {
			wp_send_json_error( array( 'message' => __( 'Add at least one image to the pool first.', 'thumbfill' ) ) );
		}
		$ids = self::parse_ids( isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_map( 'absint', wp_unslash( $_POST['ids'] ) ) : null );
		if ( array() === $ids ) {
			wp_send_json_error( array( 'message' => __( 'Select at least one item.', 'thumbfill' ) ) );
		}
		wp_send_json_success( $this->with_counts( $assigner, $this->with_items( $assigner, $assigner->assign_batch( BPFIR_BATCH_SIZE, $ids ) ) ) );
	}

	/**
	 * @param mixed $raw The ids field of the request.
	 * @return int[] Positive IDs, without duplicates, in request order; empty when the field is not an array.
	 */
	public static function parse_ids( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		return array_values( array_unique( array_filter( array_map( 'absint', $raw ) ) ) );
	}

	public function handle_unassign() {
		check_ajax_referer( 'bpfir_batch', 'nonce' );
		self::require_capability();
		$assigner = $this->assigner_for( isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '' );
		wp_send_json_success( $this->with_counts( $assigner, $this->with_items( $assigner, $assigner->unassign_batch( BPFIR_BATCH_SIZE ) ) ) );
	}

	/**
	 * Adds the rows the Assign list should show after a batch, so the screen can match it.
	 *
	 * @param BPFIR_Assigner $assigner Assigner that ran the batch.
	 * @param array          $result   Batch result.
	 * @return array Result plus items (the newest BPFIR_ITEMS_LIMIT rows) and items_more_text.
	 */
	private function with_items( BPFIR_Assigner $assigner, array $result ) {
		$items = $assigner->needing_image_items( null, BPFIR_ITEMS_LIMIT );
		return $result + array(
			'items'           => $items,
			'items_more_text' => BPFIR_Admin_Page::items_more_text( count( $items ), $assigner->count_needing_image() ),
		);
	}

	/**
	 * Saves the pool, the auto-assign setting, or both. A field left out of the request is left as it is.
	 */
	public function handle_save() {
		check_ajax_referer( 'bpfir_batch', 'nonce' );
		self::require_capability();
		$assigner = $this->assigner_for( isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '' );
		$raw_pool = isset( $_POST['pool'] ) ? sanitize_text_field( wp_unslash( $_POST['pool'] ) ) : null;
		$auto     = isset( $_POST['auto'] ) ? sanitize_text_field( wp_unslash( $_POST['auto'] ) ) : null;
		$pool     = BPFIR_Admin_Page::save_settings( $assigner, $raw_pool, $auto );
		wp_send_json_success(
			$this->with_counts(
				$assigner,
				array(
					'pool' => $pool,
					'auto' => get_option( bpfir_option( BPFIR_OPT_AUTO, $assigner->type() ), '0' ),
				)
			)
		);
	}

	/**
	 * Adds the counts and dashboard text so the screen can refresh every card after a change.
	 *
	 * @param BPFIR_Assigner $assigner Assigner that ran the batch.
	 * @param array          $result   Batch result.
	 * @return array Result plus needing, assigned, pool_count, the Assign card state and their text.
	 */
	private function with_counts( BPFIR_Assigner $assigner, array $result ) {
		$type       = $assigner->type();
		$needing    = $assigner->count_needing_image();
		$assigned   = $assigner->count_assigned();
		$pool_count = count( $assigner->pool()->get() );
		return $result + array(
			'needing'            => $needing,
			'assigned'           => $assigned,
			'needing_text'       => BPFIR_Admin_Page::needing_text( $needing, $type ),
			'assigned_text'      => BPFIR_Admin_Page::assigned_text( $assigned, $type ),
			'pool_count'         => $pool_count,
			'pool_count_text'    => BPFIR_Admin_Page::pool_count_text( $pool_count ),
			'assign_state'       => BPFIR_Admin_Page::assign_state( $pool_count, $needing ),
			'assign_button_text' => BPFIR_Admin_Page::assign_button_text( $needing, $type ),
			'all_done_text'      => BPFIR_Admin_Page::all_done_text( $type ),
		);
	}

	/**
	 * Ends the request with a 400 unless the type is a supported content type.
	 *
	 * @param string $type Content type from the request.
	 * @return BPFIR_Assigner Assigner for the type.
	 */
	private function assigner_for( $type ) {
		if ( ! isset( $this->assigners[ $type ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown content type.', 'thumbfill' ) ), 400 );
		}
		return $this->assigners[ $type ];
	}

	/**
	 * Ends the request with a 403 unless the user can manage options. Each handler checks the nonce first.
	 */
	private static function require_capability() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( -1, 403 );
		}
	}
}

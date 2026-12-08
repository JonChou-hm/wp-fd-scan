<?php
/**
 * Optional review (Reports › Settings › Review): a report is a draft, then submitted, then approved.
 *
 * While review is on, the PDF of a report that isn't approved carries a watermark, and an approved report can only be
 * changed by an approver (who can also reopen it). With review off, every report is final and nothing is locked.
 *
 * @package RecapKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Review.
 */
final class RecapKit_Review {

	const META = '_recapkit_review';
	const LOG  = '_recapkit_review_log';

	/** Hooks. */
	public static function init() {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'recapkit_report_box', array( __CLASS__, 'box' ) );
		add_action( 'save_post_' . RecapKit_Post_Types::REPORT, array( __CLASS__, 'save' ), 20 );
		add_filter( 'recapkit_report_columns', array( __CLASS__, 'column_head' ) );
		add_action( 'recapkit_report_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'redirect_post_location', array( __CLASS__, 'redirect' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'keep_locked_title' ), 20, 2 );
	}

	/** An approved report keeps its title when someone who can't approve saves it. */
	public static function keep_locked_title( $data, $postarr ) {
		$id = (int) ( $postarr['ID'] ?? 0 );
		if ( $id && RecapKit_Post_Types::REPORT === $data['post_type'] && ! self::can_edit( $id ) ) {
			$data['post_title'] = wp_slash( get_post_field( 'post_title', $id, 'raw' ) );
		}
		return $data;
	}

	/** Is review switched on? */
	public static function enabled() {
		return (bool) RecapKit_Settings::get( 'review' );
	}

	/** A report's review status: draft, submitted or approved. */
	public static function status( $post_id ) {
		$status = (string) get_post_meta( $post_id, self::META, true );
		return in_array( $status, array( 'submitted', 'approved' ), true ) ? $status : 'draft';
	}

	/** Statuses: key => label. */
	public static function labels() {
		return array(
			'draft'     => __( 'Draft', 'recapkit' ),
			'submitted' => __( 'Waiting for approval', 'recapkit' ),
			'approved'  => __( 'Approved', 'recapkit' ),
		);
	}

	/** Should the report print the watermark? */
	public static function is_draft( $post_id ) {
		return self::enabled() && 'approved' !== self::status( $post_id );
	}

	/** Can this user approve reports? */
	public static function can_approve( $user_id = 0 ) {
		$user_id   = $user_id ? (int) $user_id : get_current_user_id();
		$approvers = (array) RecapKit_Settings::get( 'approvers' );
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}
		return $approvers ? in_array( $user_id, array_map( 'intval', $approvers ), true ) : user_can( $user_id, 'edit_others_posts' );
	}

	/** Can the current user change the report's content? (edit_post is checked separately.) */
	public static function can_edit( $post_id ) {
		return ! self::enabled() || 'approved' !== self::status( $post_id ) || self::can_approve();
	}

	/** The status and the review buttons, in the report's side box. */
	public static function box( $post ) {
		if ( ! self::enabled() ) {
			return;
		}
		$status  = self::status( $post->ID );
		$labels  = self::labels();
		$approve = self::can_approve();
		echo '<p class="recapkit-review-status"><span class="recapkit-status recapkit-status-' . esc_attr( $status ) . '">' . esc_html( $labels[ $status ] ) . '</span></p>';

		$log  = (array) get_post_meta( $post->ID, self::LOG, true );
		$last = $log ? end( $log ) : null;
		if ( $last && ! empty( $last['note'] ) && 'draft' === $status ) {
			echo '<div class="recapkit-review-note"><strong>' . esc_html__( 'Changes requested:', 'recapkit' ) . '</strong> ' . esc_html( $last['note'] ) . '</div>';
		}

		$buttons = array();
		if ( 'draft' === $status ) {
			$buttons['submit'] = __( 'Save and submit for approval', 'recapkit' );
		}
		if ( $approve && 'approved' !== $status ) {
			$buttons['approve'] = __( 'Save and approve', 'recapkit' );
		}
		if ( $approve && 'submitted' === $status ) {
			$buttons['changes'] = __( 'Request changes', 'recapkit' );
		}
		if ( $approve && 'approved' === $status ) {
			$buttons['reopen'] = __( 'Reopen for changes', 'recapkit' );
		}
		if ( ! $approve && 'approved' === $status ) {
			echo '<p class="description">' . esc_html__( 'Approved: only an approver can change it now.', 'recapkit' ) . '</p>';
		}
		if ( isset( $buttons['changes'] ) ) {
			echo '<p><label for="recapkit-review-note">' . esc_html__( 'What needs changing', 'recapkit' ) . '</label><textarea id="recapkit-review-note" class="widefat" name="recapkit_review_note" rows="3" maxlength="1000"></textarea></p>';
		}
		foreach ( $buttons as $action => $label ) {
			echo '<p><button type="submit" class="button widefat recapkit-review-' . esc_attr( $action ) . '" name="recapkit_review" value="' . esc_attr( $action ) . '">' . esc_html( $label ) . '</button></p>';
		}
	}

	/** Applies a review button after the report is saved. */
	public static function save( $post_id ) {
		if ( ! self::enabled() || ! isset( $_POST['recapkit_nonce'], $_POST['recapkit_review'] ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['recapkit_nonce'] ) ), 'recapkit_save_' . $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$action  = sanitize_key( wp_unslash( $_POST['recapkit_review'] ) );
		$status  = self::status( $post_id );
		$approve = self::can_approve();
		$next    = null;
		if ( 'submit' === $action && 'draft' === $status ) {
			$next = 'submitted';
		} elseif ( 'approve' === $action && $approve && 'approved' !== $status ) {
			$next = 'approved';
		} elseif ( 'changes' === $action && $approve && 'submitted' === $status ) {
			$next = 'draft';
		} elseif ( 'reopen' === $action && $approve && 'approved' === $status ) {
			$next = 'draft';
		}
		if ( null === $next ) {
			return;
		}
		update_post_meta( $post_id, self::META, $next );
		$log   = (array) get_post_meta( $post_id, self::LOG, true );
		$log[] = array(
			'action' => $action,
			'user'   => get_current_user_id(),
			'time'   => time(),
			'note'   => 'changes' === $action ? RecapKit_Blocks::para( wp_unslash( $_POST['recapkit_review_note'] ?? '' ), 1000 ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by RecapKit_Blocks::para()
		);
		update_post_meta( $post_id, self::LOG, wp_slash( array_slice( $log, -50 ) ) );
		$GLOBALS['recapkit_review_done'] = $action; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- read by redirect() in this request
	}

	/** Carries the review action to the next screen for the notice. */
	public static function redirect( $location, $post_id ) {
		if ( ! empty( $GLOBALS['recapkit_review_done'] ) && RecapKit_Post_Types::REPORT === get_post_type( $post_id ) ) {
			$location = add_query_arg( 'recapkit_review', sanitize_key( $GLOBALS['recapkit_review_done'] ), $location );
		}
		return $location;
	}

	/** "Submitted for approval." and friends. */
	public static function notice() {
		$done = sanitize_key( wp_unslash( $_GET['recapkit_review'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
		$text = array(
			'submit'  => __( 'Report submitted for approval.', 'recapkit' ),
			'approve' => __( 'Report approved. Its PDF is final.', 'recapkit' ),
			'changes' => __( 'Changes requested. The report is back with its author.', 'recapkit' ),
			'reopen'  => __( 'Report reopened for changes.', 'recapkit' ),
		);
		if ( isset( $text[ $done ] ) && RecapKit_Plugin::is_screen() ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $text[ $done ] ) . '</p></div>';
		}
	}

	/** A Status column while review is on. */
	public static function column_head( $columns ) {
		if ( self::enabled() ) {
			$columns['recapkit_status'] = __( 'Status', 'recapkit' );
		}
		return $columns;
	}

	/** The Status cell. */
	public static function column( $column, $post_id ) {
		if ( 'recapkit_status' === $column ) {
			$status = self::status( $post_id );
			echo '<span class="recapkit-status recapkit-status-' . esc_attr( $status ) . '">' . esc_html( self::labels()[ $status ] ) . '</span>';
		}
	}
}

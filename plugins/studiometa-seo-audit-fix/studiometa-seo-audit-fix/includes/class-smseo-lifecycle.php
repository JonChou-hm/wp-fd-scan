<?php
/**
 * Tell the service when a page stops being public.
 *
 * Without this, a page trashed in WordPress stayed in the audit table, in the
 * Fixes inbox and in the dashboard counts until the next audit noticed.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_Lifecycle {

	/** Cron hook that carries the list to the service. */
	const HOOK = 'smseo_pages_removed';

	/** @var int[] */
	private static $pending = array();

	public static function init() {
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition' ), 10, 3 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete' ), 10, 1 );
		add_action( 'shutdown', array( __CLASS__, 'flush' ) );
		add_action( self::HOOK, array( __CLASS__, 'send' ) );
		add_action( 'post_updated', array( __CLASS__, 'on_address_change' ), 10, 3 );
	}

	/**
	 * A published page got a new address: our llms.txt lists pages by address
	 * and was refreshed only once a day, so it kept the old one (seen when
	 * rds-persian.ca's About page moved to /about/). The next hourly run
	 * rebuilds it.
	 */
	public static function on_address_change( $post_id, $after, $before ) {
		if ( 'publish' === $after->post_status && $after->post_name !== $before->post_name ) {
			update_option( 'smseo_llms_txt_updated', 0, false );
		}
	}

	/** A published post that is no longer published (trashed, drafted, scheduled, private). */
	public static function on_transition( $new_status, $old_status, $post ) {
		if ( 'publish' === $old_status && 'publish' !== $new_status ) {
			self::note( $post );
		}
	}

	public static function on_delete( $post_id ) {
		$post = get_post( $post_id );
		if ( $post && 'publish' === $post->post_status ) {
			self::note( $post );
		}
	}

	private static function note( $post ) {
		if ( ! $post || wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) ) {
			return;
		}
		if ( ! in_array( $post->post_type, SMSEO_Content_Source::auditable_post_types(), true ) ) {
			return;
		}
		self::$pending[ (int) $post->ID ] = (int) $post->ID;
	}

	/**
	 * One message for however many pages changed, sent after this request:
	 * trashing a page must not wait for the service to answer.
	 */
	public static function flush() {
		if ( ! self::$pending || ! SMSEO_License::is_connected() ) {
			return;
		}
		$ids           = array_values( self::$pending );
		self::$pending = array();
		wp_schedule_single_event( time(), self::HOOK, array( $ids ) );
	}

	public static function send( $ids ) {
		SMSEO_Plugin::get_instance()->api->post( '/plugin/audit/pages-removed', array( 'wp_post_ids' => array_map( 'intval', (array) $ids ) ) );
	}
}

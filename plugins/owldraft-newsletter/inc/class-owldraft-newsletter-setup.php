<?php
/**
 * The list's shape in Resend: one segment.
 *
 *   Segment = who the site owner says a reader is. There is one, "General",
 *             and every subscriber is in it. Every post goes to all of it.
 *
 * Setup adopts a segment by its name, and the sync takes a segment contact
 * WordPress does not know out of the segment. So two sites on one Resend
 * account must never share a name: on a network (where the sites usually
 * share one account) every name carries the site's name, see scope().
 *
 * Only the links (which Resend id belongs to what) are stored; whether they
 * still hold is read live.
 *
 * Setup also makes the webhook that brings bounces, complaints and
 * unsubscribes back (Owldraft_Newsletter_Webhook), and the owldraft_newsletter_key contact
 * property that carries each reader's unsubscribe key into the footer link
 * (Owldraft_Newsletter_Subscribers::key()).
 *
 * @package Owldraft_Newsletter
 */

defined( 'ABSPATH' ) || exit;

final class Owldraft_Newsletter_Setup {

	/** {segment: id, key: bool}. */
	const OPTION = 'owldraft_newsletter_links';

	const SEGMENT_NAME = 'General';

	/** The contact property holding each reader's unsubscribe key. */
	const KEY_PROPERTY = 'owldraft_newsletter_key';

	/* ---------------------------------------------------------------------
	 * Names.
	 * ------------------------------------------------------------------ */

	/**
	 * What sets this site's names apart in a Resend account it shares: the
	 * site's name on a network, '' (the plain names) on a single site. A
	 * single site that shares its account with another site sets one with
	 * the owldraft_newsletter_resend_scope filter. Only setup reads names (to adopt);
	 * after that the links are ids, so renaming the site loses nothing.
	 *
	 * @return string
	 */
	public static function scope() {
		$scope = is_multisite() ? wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) : '';

		return trim( (string) apply_filters( 'owldraft_newsletter_resend_scope', $scope ) );
	}

	/** @return string The segment's name: "General", or "General · Site". */
	public static function segment_name() {
		$scope = self::scope();

		return '' === $scope ? self::SEGMENT_NAME : mb_substr( self::SEGMENT_NAME . ' · ' . $scope, 0, 50 );
	}

	/* ---------------------------------------------------------------------
	 * Links.
	 * ------------------------------------------------------------------ */

	/** @return array{segment:string,key:bool} */
	public static function links() {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		return array(
			'segment' => isset( $stored['segment'] ) ? (string) $stored['segment'] : '',
			'key'     => ! empty( $stored['key'] ),
		);
	}

	private static function save_links( array $links ) {
		update_option( self::OPTION, $links, true );
	}

	/** Called on disconnect: the links point into the old account. */
	public static function clear() {
		delete_option( self::OPTION );
		Owldraft_Newsletter_Webhook::clear();
	}

	/** @return bool Setup has run at least once on this account. */
	public static function is_done() {
		return '' !== self::links()['segment'];
	}

	/**
	 * @return bool The owldraft_newsletter_key property exists at Resend, so contacts can
	 *              carry it: Resend refuses a contact with an unknown property.
	 */
	public static function has_key_property() {
		return self::links()['key'];
	}

	/** @return string The segment every Broadcast goes to. */
	public static function segment_id() {
		return self::links()['segment'];
	}

	/* ---------------------------------------------------------------------
	 * Status: what Resend has against what it should have. Three API calls.
	 * ------------------------------------------------------------------ */

	/**
	 * @return array|WP_Error {
	 *     segment: array|null  the linked segment, as Resend has it.
	 *     account: the account page's id, 0 when there is none yet.
	 *     webhook: Owldraft_Newsletter_Webhook::status().
	 *     key:     the owldraft_newsletter_key contact property exists at Resend.
	 * }
	 */
	public static function status() {
		$segments = Owldraft_Newsletter_Resend::segments();
		$props    = is_wp_error( $segments ) ? $segments : Owldraft_Newsletter_Resend::contact_properties();
		$webhook  = is_wp_error( $props ) ? $props : Owldraft_Newsletter_Webhook::status();

		if ( is_wp_error( $webhook ) ) {
			return $webhook;
		}

		$links    = self::links();
		$segments = array_column( $segments, null, 'id' );

		return array(
			'segment' => '' !== $links['segment'] && isset( $segments[ $links['segment'] ] ) ? $segments[ $links['segment'] ] : null,
			'account' => Owldraft_Newsletter_Login::account_page_id(),
			'webhook' => $webhook,
			'key'     => in_array( self::KEY_PROPERTY, array_column( $props, 'key' ), true ),
		);
	}

	/** @return bool Nothing left for run() to do. */
	public static function is_complete( array $status ) {
		return $status['segment'] && $status['key'] && 'ready' === $status['webhook']['state'];
	}

	/* ---------------------------------------------------------------------
	 * Run: make Resend match. Safe to run again: anything already right is
	 * left alone, and a segment with the expected name is adopted
	 * rather than duplicated (say, after disconnecting and reconnecting).
	 * ------------------------------------------------------------------ */

	/** @return array{created:int,updated:int,deleted:int}|WP_Error */
	public static function run() {
		// The account page first: it is WordPress's own, and needs no Resend.
		$page = Owldraft_Newsletter_Login::ensure_account_page();

		$segments = Owldraft_Newsletter_Resend::segments();

		if ( is_wp_error( $segments ) ) {
			return $segments;
		}

		$links = self::links();
		$done  = array(
			'created' => $page ? 1 : 0,
			'updated' => 0,
			'deleted' => 0,
		);

		// The segment.
		if ( '' === $links['segment'] || ! in_array( $links['segment'], array_column( $segments, 'id' ), true ) ) {
			$found = array_column( $segments, 'id', 'name' );

			if ( isset( $found[ self::segment_name() ] ) ) {
				$links['segment'] = $found[ self::segment_name() ];
			} else {
				$made = Owldraft_Newsletter_Resend::create_segment( self::segment_name() );
				if ( is_wp_error( $made ) ) {
					return $made;
				}
				$links['segment'] = (string) $made['id'];
				++$done['created'];
			}

			self::save_links( $links );
		}

		// The unsubscribe key's property, adopted when it is there already.
		$props = Owldraft_Newsletter_Resend::contact_properties();
		if ( is_wp_error( $props ) ) {
			return $props;
		}
		if ( ! in_array( self::KEY_PROPERTY, array_column( $props, 'key' ), true ) ) {
			$made = Owldraft_Newsletter_Resend::create_contact_property(
				array(
					'key'            => self::KEY_PROPERTY,
					'type'           => 'string',
					'fallback_value' => '',
				)
			);
			if ( is_wp_error( $made ) ) {
				return $made;
			}
			++$done['created'];
		}
		if ( ! $links['key'] ) {
			$links['key'] = true;
			self::save_links( $links );
		}

		// The way back: bounces, complaints, unsubscribes.
		$hook = Owldraft_Newsletter_Webhook::ensure();
		if ( is_wp_error( $hook ) ) {
			return $hook;
		}
		if ( '' !== $hook ) {
			++$done[ $hook ];
		}

		return $done;
	}
}

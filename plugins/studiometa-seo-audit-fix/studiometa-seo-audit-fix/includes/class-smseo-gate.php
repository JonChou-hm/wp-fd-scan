<?php
/**
 * Pre-publish gate.
 *
 * The editor sidebar is where retention lives. A dashboard is visited when
 * something is wrong; the editor is seen every time anyone writes anything.
 * Yoast owns that real estate today and owns the habit with it.
 *
 * Two constraints follow from where this runs:
 *
 *  1. It is called while someone types, so a cache keyed on a content hash
 *     sits in front of it. An unchanged draft never reaches the network, which
 *     is the difference between a feature that pays for itself and one that
 *     burns the customer's whole rewrite quota on a single article.
 *
 *  2. The editor's JavaScript must never hold the site credential. Any
 *     contributor-level user can read editor JS. So PHP exchanges the
 *     credential for a short-lived gate token bound to one WordPress user, and
 *     that is what the browser gets.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_Gate {


	/** @var SMSEO_Api_Client */
	private $api;

	public function __construct( SMSEO_Api_Client $api ) {
		$this->api = $api;
	}

	public static function is_enabled() {
		return (bool) get_option( 'smseo_gate_enabled', 1 ) && SMSEO_License::is_connected();
	}

	/**
	 * Score a draft.
	 *
	 * Called from the plugin's own REST route, which the editor sidebar hits.
	 * The editor could call the backend directly with its gate token, but
	 * routing through WordPress means the cache is shared between the sidebar
	 * and the publish check, and one origin means no CORS preflight on every
	 * keystroke.
	 */
	public function score( $post_id, $title, $meta, $content, $locale = null, $ai = false ) {
		// The AI review costs money, so it runs when the author presses for it, or
		// when the site's owner turned on the publish check that depends on it.
		$ai   = $ai || (bool) get_option( 'smseo_gate_block_publish', 0 );
		$hash = SMSEO_Content_Source::content_hash( $title, $meta, $content );

		$cached = SMSEO_DB::get_gate_cache( $post_id, $hash );
		if ( $cached && ( ! $ai || ! empty( $cached['scored_by_model'] ) ) ) {
			$cached['cached'] = true;
			return $cached;
		}

		$result = $this->api->post(
			'/plugin/gate/score',
			array(
				'title'            => $title,
				'meta_description' => $meta,
				'content'          => $content,
				'locale'           => $locale ? $locale : SMSEO_I18n::locale_for_post( $post_id ),
				'ai'               => $ai,
			),
			array( 'timeout' => 25 )
		);

		if ( ! $result['ok'] ) {
			/*
			 * Degrade quietly.
			 *
			 * A sidebar that shows an error banner every few seconds while
			 * someone is trying to write is worse than one that shows nothing.
			 * The response says unavailable and the UI hides itself.
			 */
			return array(
				'available' => false,
				'code'      => $result['code'],
				'message'   => $result['message'],
			);
		}

		$payload              = $result['data'];
		$payload['available'] = true;
		$payload['cached']    = false;

		SMSEO_DB::set_gate_cache( $post_id, $hash, $payload );
		return $payload;
	}

	/**
	 * Optionally block publishing.
	 *
	 * Off by default, and deliberately so. A tool that refuses to let someone
	 * publish is a tool that gets deactivated the first time it is wrong. It
	 * exists for editorial teams who asked for it, it only ever triggers on a
	 * `block` verdict, and it never applies to someone who can manage options.
	 */
	public static function register_publish_guard() {
		if ( ! get_option( 'smseo_gate_block_publish', 0 ) ) {
			return;
		}
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'maybe_block_publish' ), 10, 2 );
	}

	public static function maybe_block_publish( $data, $postarr ) {
		if ( 'publish' !== $data['post_status'] ) {
			return $data;
		}
		if ( current_user_can( 'manage_options' ) ) {
			return $data;
		}
		if ( empty( $postarr['ID'] ) ) {
			return $data;
		}

		$cached = SMSEO_DB::get_gate_cache( (int) $postarr['ID'], '' );
		// No cached verdict means the gate never ran for this draft. Blocking
		// on an absent score would stop publishing for reasons nobody can see.
		if ( ! $cached || empty( $cached['verdict'] ) ) {
			return $data;
		}

		if ( 'block' === $cached['verdict'] ) {
			$data['post_status'] = 'draft';
			set_transient(
				'smseo_blocked_' . get_current_user_id(),
				__( 'This post was kept as a draft because SEO Audit & Fix found a critical problem. Open the SEO Audit & Fix panel to see it.', 'studiometa-seo-audit-fix' ),
				60
			);
		}

		return $data;
	}
}

<?php
/**
 * Admin notices.
 *
 * Deliberately few. A plugin that nags on every screen gets its notices
 * dismissed reflexively, and then the one notice that matters is dismissed
 * too. Only four conditions qualify: the license was moved to another site,
 * the license or subscription lapsed, quota is nearly exhausted, and a publish
 * was blocked by the gate.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_Notices {

	public static function register() {
		add_action( 'admin_notices', array( __CLASS__, 'render' ) );
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		self::blocked_publish_notice();

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		self::site_replaced_notice();
		self::lapsed_notice();
		self::quota_notice();
	}

	/**
	 * The license expired or the subscription lapsed. (The Free plan has no
	 * end date and never comes here.)
	 *
	 * Without this every tab just failed with "License has expired." and
	 * nothing said what to do about it. Read from the cache only.
	 */
	private static function lapsed_notice() {
		$cached = get_transient( SMSEO_License::cache_key() );
		$error  = is_array( $cached ) ? ( $cached['error'] ?? '' ) : '';
		if ( ! in_array( $error, array( 'expired', 'license_inactive' ), true ) ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s" class="button button-small">%s</a></p></div>',
			esc_html(
				'expired' === $error
					? __( 'Your SEO Audit & Fix license has expired, so audits and suggestions are paused. Your data is kept.', 'studiometa-seo-audit-fix' )
					: __( 'Your SEO Audit & Fix subscription is not active, so audits and suggestions are paused. Your data is kept.', 'studiometa-seo-audit-fix' )
			),
			esc_url( SMSEO_Admin::upgrade_url() ),
			esc_html__( 'Choose a plan', 'studiometa-seo-audit-fix' )
		);
	}

	/**
	 * The license is now active on another site.
	 *
	 * Actionable rather than informational: the customer almost always wants
	 * to move it back, and the button does that in one click.
	 */
	private static function site_replaced_notice() {
		if ( ! get_option( 'smseo_site_replaced', 0 ) ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s" class="button button-small">%s</a></p></div>',
			esc_html__( 'Your SEO Audit & Fix license is now active on a different site, so auditing is paused here.', 'studiometa-seo-audit-fix' ),
			esc_url( admin_url( 'admin.php?page=smseo&tab=license' ) ),
			esc_html__( 'Reactivate on this site', 'studiometa-seo-audit-fix' )
		);
	}

	/**
	 * Quota warning.
	 *
	 * Only at 90%, and only from the cache — never a network call during a
	 * page render. At 80% the customer can still do a week of work; a warning
	 * then is noise.
	 */
	private static function quota_notice() {
		$cached = get_transient( SMSEO_License::cache_key() );
		if ( ! is_array( $cached ) || empty( $cached['usage']['pages'] ) ) {
			return;
		}

		$pages = $cached['usage']['pages'];
		$limit = (int) $pages['limit'];
		$used  = (int) $pages['used'];
		if ( $limit <= 0 || $used / $limit < 0.9 ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			esc_html(
				sprintf(
					/* translators: 1: pages used, 2: page limit */
					__( 'SEO Audit & Fix has audited %1$d of %2$d pages this period.', 'studiometa-seo-audit-fix' ),
					$used,
					$limit
				)
			),
			esc_url( SMSEO_Admin::upgrade_url() ),
			esc_html__( 'See plans', 'studiometa-seo-audit-fix' )
		);
	}

	/** Shown once to the author whose publish was held back. */
	private static function blocked_publish_notice() {
		$key     = 'smseo_blocked_' . get_current_user_id();
		$message = get_transient( $key );
		if ( ! $message ) {
			return;
		}
		delete_transient( $key );
		printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $message ) );
	}
}

<?php
/**
 * R2 (F2.5): the admin_notices banner for ABDS_SEO_Noindex_Activation —
 * warns the site owner, on every admin screen, that migrated
 * noindex/nofollow data is about to (or already did) start taking real
 * effect on the live frontend, with a link to review exactly which posts
 * and a way to acknowledge and dismiss it. Not a JS-dismissible notice
 * (dismiss is a real, persisted admin-post save — see
 * ABDS_SEO_Noindex_Activation::acknowledge() — not a client-side
 * per-browser hide) since this is a one-time, meaningful decision, not
 * a "don't clutter my screen" preference.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders and handles dismissal of the noindex-activation notice.
 */
class ABDS_SEO_Noindex_Activation_Notice {

	/**
	 * Registers this class's hooks with the plugin's hook loader.
	 *
	 * @param ABDS_SEO_Loader $loader Hook loader.
	 */
	public function register_hooks( ABDS_SEO_Loader $loader ): void {
		$loader->add_action( 'admin_notices', $this, 'render' );
		$loader->add_action( 'admin_post_abds_seo_acknowledge_noindex_activation', $this, 'handle_acknowledge' );
	}

	/**
	 * Renders the notice when there's real pending activation to warn
	 * about, gated on the plugin's general management capability (same
	 * gate ABDS_SEO_License_Notices uses). Skipped on the Dashboard screen
	 * itself: the third design pass embeds this same warning as a native
	 * bento card in the dashboard's own composition (dashboard-page.php) —
	 * showing both would be a duplicate, foreign-looking strip stacked
	 * above a design that already carries the message.
	 */
	public function render(): void {
		if ( ! current_user_can( ABDS_SEO_Activator::CAPABILITY ) ) {
			return;
		}

		if ( ! ABDS_SEO_Noindex_Activation::is_pending() ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'toplevel_page_' . ABDS_SEO_Admin::MENU_SLUG === $screen->id ) {
			return;
		}

		$count = ABDS_SEO_Noindex_Activation::pending_count();

		printf(
			'<div class="notice notice-warning"><p>%s</p><p>%s %s</p></div>',
			esc_html(
				sprintf(
					/* translators: %d: number of affected posts. */
					_n(
						'%d page has long-stored noindex/nofollow settings from a previous SEO plugin migration that now start taking real effect on your live site with this update.',
						'%d pages have long-stored noindex/nofollow settings from a previous SEO plugin migration that now start taking real effect on your live site with this update.',
						$count,
						'abds-seo'
					),
					$count
				)
			),
			sprintf(
				'<a href="%s" class="button">%s</a>',
				esc_url( admin_url( 'admin.php?page=abds-seo-noindex-activation-review' ) ),
				esc_html__( 'Review affected pages', 'abds-seo' )
			),
			sprintf(
				'<form method="post" action="%1$s" style="display:inline-block;margin-left:8px;">%2$s<input type="hidden" name="action" value="abds_seo_acknowledge_noindex_activation" /><button type="submit" class="button">%3$s</button></form>',
				esc_url( admin_url( 'admin-post.php' ) ),
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_nonce_field() with $echo=false already returns safe, self-generated HTML (a hidden input), the standard way to inline it into a larger printf-built string.
				wp_nonce_field( 'abds_seo_acknowledge_noindex_activation', '_wpnonce', true, false ),
				esc_html__( 'Got it, dismiss', 'abds-seo' )
			)
		);
	}

	/**
	 * Handles the "Got it, dismiss" submit: marks the current
	 * ACTIVATION_VERSION acknowledged and redirects back.
	 */
	public function handle_acknowledge(): void {
		if ( ! current_user_can( ABDS_SEO_Activator::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'abds-seo' ) );
		}

		check_admin_referer( 'abds_seo_acknowledge_noindex_activation' );

		ABDS_SEO_Noindex_Activation::acknowledge();

		$referer = wp_get_referer();
		wp_safe_redirect( $referer ? $referer : admin_url( 'admin.php?page=abds-seo' ) );
		exit;
	}
}

<?php
/**
 * Admin footer, WordPress version, and admin bar behavior.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\AdminCustomization;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings → Admin: the admin footer text, hiding the WordPress version,
 * and turning the toolbar off for chosen roles.
 */
final class Feature {

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public function register(): void {

		add_filter( 'admin_footer_text', array( $this, 'footer_text' ), 20 );

		if ( aiou_get_setting( 'admin', 'wp_version', 'hide_wp_version', 0 ) ) {
			add_filter( 'update_footer', array( $this, 'footer_version' ), 20 );
			add_filter( 'update_right_now_text', array( $this, 'at_a_glance_text' ) );
			remove_action( 'wp_head', 'wp_generator' );
			add_filter( 'the_generator', '__return_empty_string' );
			add_filter( 'style_loader_src', array( $this, 'mask_asset_version' ), 20 );
			add_filter( 'script_loader_src', array( $this, 'mask_asset_version' ), 20 );
		}

		add_filter( 'show_admin_bar', array( $this, 'maybe_hide_admin_bar' ), 20 );
	}

	/**
	 * Replace the "Thank you for creating with WordPress." footer text.
	 *
	 * @param string $text Footer HTML.
	 * @return string
	 */
	public function footer_text( $text ) {

		if ( ! aiou_get_setting( 'admin', 'admin_footer', 'custom_footer', 0 ) ) {
			return $text;
		}

		$custom = (string) aiou_get_setting( 'admin', 'admin_footer', 'footer_text', '' );

		$custom = str_replace(
			array( '{site_name}', '{site_url}', '{year}' ),
			array( esc_html( get_bloginfo( 'name', 'display' ) ), esc_url( home_url( '/' ) ), gmdate( 'Y' ) ),
			$custom
		);

		return '' !== trim( $custom ) ? '<span id="footer-thankyou">' . wp_kses_post( $custom ) . '</span>' : '';
	}

	/**
	 * Hide "Version x.y" in the footer from users who can't update
	 * WordPress (those who can still see it, and any update notice).
	 *
	 * @param string $content Footer HTML.
	 * @return string
	 */
	public function footer_version( $content ) {
		return current_user_can( 'update_core' ) ? $content : '';
	}

	/**
	 * "WordPress 7.1 running Twenty Twenty-Five theme." → "Running the
	 * Twenty Twenty-Five theme." in At a Glance, for users who can't
	 * update WordPress.
	 *
	 * @param string $content Format string (1: version, 2: theme).
	 * @return string
	 */
	public function at_a_glance_text( $content ) {
		/* translators: 2: Theme name. (1, the WordPress version, is deliberately not shown.) */
		return current_user_can( 'update_core' ) ? $content : __( 'Running the %2$s theme.', 'all-in-one-utilities' );
	}

	/**
	 * Core scripts and styles carry the WordPress version as `?ver=`.
	 * Swap it for a short hash of the version: browsers still fetch fresh
	 * files after an update, but the version itself isn't exposed.
	 *
	 * @param string $src Asset URL.
	 * @return string
	 */
	public function mask_asset_version( $src ) {

		$version = (string) get_bloginfo( 'version' );

		if ( ! is_string( $src ) || '' === $version || ! str_contains( $src, 'ver=' . $version ) ) {
			return $src;
		}

		return (string) preg_replace( '/([?&]ver=)' . preg_quote( $version, '/' ) . '(?=&|$)/', '${1}' . substr( wp_hash( $version ), 0, 8 ), $src );
	}

	/**
	 * Turn the toolbar off on the site for users in a chosen role. (In
	 * wp-admin itself WordPress always shows it.)
	 *
	 * @param bool $show Whether to show it.
	 * @return bool
	 */
	public function maybe_hide_admin_bar( $show ) {

		if ( ! $show || ! is_user_logged_in() ) {
			return $show;
		}

		$roles = (array) aiou_get_setting( 'admin', 'admin_bar', 'hide_for_roles', array() );

		return array_intersect( $roles, (array) wp_get_current_user()->roles ) ? false : $show;
	}
}

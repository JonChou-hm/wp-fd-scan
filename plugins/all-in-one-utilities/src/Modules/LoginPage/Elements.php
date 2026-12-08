<?php
/**
 * Login page elements and behavior.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\LoginPage;

use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings → Login Page → Elements & Behavior: the page title, a message
 * above the login form, which links are shown, "Remember Me" ticked by
 * default, and where users land after logging in or out. Every change goes
 * through core's own wp-login.php filters.
 */
final class Elements {

	private const SECTION = 'login_elements';

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'login_title', array( $this, 'page_title' ) );
		add_filter( 'login_message', array( $this, 'login_message' ) );
		add_filter( 'login_site_html_link', array( $this, 'maybe_hide_back_to_site' ) );
		add_action( 'login_enqueue_scripts', array( $this, 'maybe_hide_back_to_site_wrapper' ) );
		add_filter( 'login_display_language_dropdown', array( $this, 'maybe_hide_language_switcher' ) );
		add_filter( 'the_privacy_policy_link', array( $this, 'maybe_hide_privacy_link' ) );
		add_filter( 'lost_password_html_link', array( $this, 'maybe_hide_lost_password_link' ) );
		add_filter( 'register', array( $this, 'maybe_hide_register_link' ) );
		add_action( 'login_footer', array( $this, 'maybe_tick_remember_me' ) );
		add_filter( 'login_redirect', array( $this, 'login_redirect' ), 10, 3 );
		add_filter( 'logout_redirect', array( $this, 'logout_redirect' ), 10, 2 );
	}

	/**
	 * Read one of this section's settings.
	 *
	 * @param string $field    Field id.
	 * @param mixed  $fallback Default.
	 * @return mixed
	 */
	private static function get( string $field, $fallback ) {
		return aiou_get_setting( 'login', self::SECTION, $field, $fallback );
	}

	/**
	 * Custom browser tab title.
	 *
	 * @param string $login_title Full title.
	 * @return string
	 */
	public function page_title( $login_title ) {
		$custom = trim( (string) self::get( 'page_title', '' ) );
		return '' !== $custom ? str_replace( '{site_name}', get_bloginfo( 'name', 'display' ), esc_html( $custom ) ) : $login_title;
	}

	/**
	 * A message above the login form (login screen only).
	 *
	 * @param string $message Existing message HTML.
	 * @return string
	 */
	public function login_message( $message ) {

		$custom = trim( (string) self::get( 'login_message', '' ) );

		if ( '' === $custom || 'login' !== Texts::current_screen() || '' !== trim( (string) $message ) ) {
			return $message;
		}

		return '<p class="message aiou-login-message">' . nl2br( esc_html( $custom ) ) . '</p>';
	}

	/**
	 * Hide "← Go to site".
	 *
	 * @param string $link Link HTML.
	 * @return string
	 */
	public function maybe_hide_back_to_site( $link ) {
		return self::get( 'hide_back_to_site', 0 ) ? '' : $link;
	}

	/**
	 * Core prints the link's `<p id="backtoblog">` wrapper regardless; hide
	 * it too so no empty gap is left.
	 *
	 * @return void
	 */
	public function maybe_hide_back_to_site_wrapper(): void {
		if ( self::get( 'hide_back_to_site', 0 ) ) {
			wp_add_inline_style( 'login', '#backtoblog{display:none;}' );
		}
	}

	/**
	 * Hide the language switcher.
	 *
	 * @param bool $display Whether to show it.
	 * @return bool
	 */
	public function maybe_hide_language_switcher( $display ) {
		return self::get( 'hide_language_switcher', 0 ) ? false : $display;
	}

	/**
	 * Hide the privacy policy link -- on wp-login.php only.
	 *
	 * @param string $link Link HTML.
	 * @return string
	 */
	public function maybe_hide_privacy_link( $link ) {
		return self::get( 'hide_privacy_link', 0 ) && did_action( 'login_init' ) ? '' : $link;
	}

	/**
	 * Hide "Lost your password?".
	 *
	 * @param string $link Link HTML.
	 * @return string
	 */
	public function maybe_hide_lost_password_link( $link ) {
		return self::get( 'hide_lost_password_link', 0 ) ? '' : $link;
	}

	/**
	 * Hide the "Register" link (registration itself stays open if
	 * Settings → General → Membership allows it).
	 *
	 * @param string $link Link HTML.
	 * @return string
	 */
	public function maybe_hide_register_link( $link ) {
		return self::get( 'hide_register_link', 0 ) && did_action( 'login_init' ) ? '' : $link;
	}

	/**
	 * Tick "Remember Me" by default.
	 *
	 * @return void
	 */
	public function maybe_tick_remember_me(): void {

		if ( ! self::get( 'remember_me_checked', 0 ) || 'login' !== Texts::current_screen() ) {
			return;
		}

		wp_print_inline_script_tag( 'document.addEventListener("DOMContentLoaded",function(){var r=document.getElementById("rememberme");if(r){r.checked=true;}});' );
	}

	/**
	 * Send users to a chosen page after logging in -- unless the login link
	 * itself asked for a specific page (e.g. a protected page they tried
	 * to open).
	 *
	 * @param string            $redirect_to Destination so far.
	 * @param string            $requested   The `redirect_to` the login form carried.
	 * @param WP_User|\WP_Error $user       The user (or an error).
	 * @return string
	 */
	public function login_redirect( $redirect_to, $requested, $user ) {

		$custom = trim( (string) self::get( 'login_redirect', '' ) );

		if ( '' === $custom || ! $user instanceof WP_User ) {
			return $redirect_to;
		}

		if ( '' !== (string) $requested && admin_url() !== (string) $requested && admin_url( '/' ) !== (string) $requested ) {
			return $redirect_to;
		}

		return wp_validate_redirect( $custom, $redirect_to );
	}

	/**
	 * Send users to a chosen page after logging out, unless the logout
	 * link asked for one.
	 *
	 * @param string $redirect_to Destination so far.
	 * @param string $requested   The requested destination.
	 * @return string
	 */
	public function logout_redirect( $redirect_to, $requested ) {

		$custom = trim( (string) self::get( 'logout_redirect', '' ) );

		if ( '' === $custom || '' !== (string) $requested ) {
			return $redirect_to;
		}

		return wp_validate_redirect( $custom, $redirect_to );
	}
}

<?php
/**
 * Custom login and registration pages: [fillnova_login] and [fillnova_register].
 *
 * @package Fillnova
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fillnova_Login
 */
class Fillnova_Login {

	/**
	 * Messages for this request.
	 *
	 * @var array
	 */
	protected static $errors = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( 'fillnova_login', array( __CLASS__, 'login_form' ) );
		add_shortcode( 'fillnova_register', array( __CLASS__, 'register_form' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle' ) );
		add_filter( 'login_url', array( __CLASS__, 'login_url' ), 20, 3 );
		add_filter( 'register_url', array( __CLASS__, 'register_url' ), 20 );
	}

	/**
	 * Assigned page URL.
	 *
	 * @param string $which login|register.
	 * @return string
	 */
	public static function page_url( $which ) {
		if ( ! fillnova_get_setting( $which . '_enabled' ) ) {
			return '';
		}
		$id = absint( fillnova_get_setting( $which . '_page' ) );
		return $id && 'publish' === get_post_status( $id ) ? get_permalink( $id ) : '';
	}

	/**
	 * Point WordPress login links to the custom page (wp-login.php keeps working).
	 *
	 * @param string $url      URL.
	 * @param string $redirect Redirect.
	 * @param bool   $reauth   Reauth.
	 * @return string
	 */
	public static function login_url( $url, $redirect = '', $reauth = false ) {
		$page = self::page_url( 'login' );
		if ( ! $page || $reauth || is_admin() ) {
			return $url;
		}
		return $redirect ? add_query_arg( 'redirect_to', rawurlencode( $redirect ), $page ) : $page;
	}

	/**
	 * Registration link.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function register_url( $url ) {
		$page = self::page_url( 'register' );
		return $page ? $page : $url;
	}

	/**
	 * Safe redirect target.
	 *
	 * @param string $setting Setting key.
	 * @return string
	 */
	protected static function target( $setting ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- Only used as a redirect hint, validated below.
		$req  = isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ) : '';
		$conf = (string) fillnova_get_setting( $setting );
		$url  = $req ? $req : ( $conf ? $conf : home_url( '/' ) );
		return wp_validate_redirect( $url, home_url( '/' ) );
	}

	/**
	 * Too many attempts from this IP?
	 *
	 * @param string $kind Kind.
	 * @return bool
	 */
	protected static function throttled( $kind ) {
		$key = 'fillnova_' . $kind . '_' . md5( fillnova_client_ip() );
		$n   = (int) get_transient( $key );
		set_transient( $key, $n + 1, 15 * MINUTE_IN_SECONDS );
		return $n >= ( 'login' === $kind ? 10 : 5 );
	}

	/**
	 * Handle POSTs.
	 */
	public static function handle() {
		if ( empty( $_POST['fillnova_auth'] ) ) {
			return;
		}
		$kind = sanitize_key( wp_unslash( $_POST['fillnova_auth'] ) );
		if ( ! in_array( $kind, array( 'login', 'register' ), true ) ) {
			return;
		}
		if ( ! isset( $_POST['_fnauth'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_fnauth'] ) ), 'fillnova_' . $kind ) ) {
			self::$errors[ $kind ] = __( 'Your session expired. Please try again.', 'fillnova' );
			return;
		}
		if ( ! empty( $_POST['fillnova_hp'] ) ) {
			return; // Bot.
		}
		if ( self::throttled( $kind ) ) {
			self::$errors[ $kind ] = __( 'Too many attempts. Please wait 15 minutes and try again.', 'fillnova' );
			return;
		}

		if ( 'login' === $kind ) {
			$user = wp_signon(
				array(
					'user_login'    => isset( $_POST['log'] ) ? sanitize_user( wp_unslash( $_POST['log'] ) ) : '',
					'user_password' => isset( $_POST['pwd'] ) ? (string) wp_unslash( $_POST['pwd'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Passwords must not be altered.
					'remember'      => ! empty( $_POST['rememberme'] ),
				),
				is_ssl()
			);
			if ( is_wp_error( $user ) ) {
				self::$errors['login'] = __( 'Wrong username/email or password.', 'fillnova' );
				return;
			}
			wp_safe_redirect( self::target( 'login_redirect' ) );
			exit;
		}

		if ( ! get_option( 'users_can_register' ) ) {
			self::$errors['register'] = __( 'Registration is closed on this site.', 'fillnova' );
			return;
		}
		$login = isset( $_POST['user_login'] ) ? sanitize_user( wp_unslash( $_POST['user_login'] ), true ) : '';
		$email = isset( $_POST['user_email'] ) ? sanitize_email( wp_unslash( $_POST['user_email'] ) ) : '';
		$pass  = isset( $_POST['user_pass'] ) ? (string) wp_unslash( $_POST['user_pass'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Passwords must not be altered.
		$name  = isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '';
		if ( '' === $login || ! validate_username( $login ) ) {
			self::$errors['register'] = __( 'Please choose a valid username (letters, numbers, - and _).', 'fillnova' );
		} elseif ( username_exists( $login ) ) {
			self::$errors['register'] = __( 'This username is taken. Please choose another one.', 'fillnova' );
		} elseif ( ! is_email( $email ) ) {
			self::$errors['register'] = fillnova_message( 'email' );
		} elseif ( email_exists( $email ) ) {
			self::$errors['register'] = __( 'An account with this email already exists. Try logging in.', 'fillnova' );
		} elseif ( strlen( $pass ) < 8 ) {
			self::$errors['register'] = __( 'Please use a password with at least 8 characters.', 'fillnova' );
		}
		if ( ! empty( self::$errors['register'] ) ) {
			return;
		}
		$id = wp_insert_user(
			array(
				'user_login' => $login,
				'user_email' => $email,
				'user_pass'  => $pass,
				'first_name' => $name,
				'role'       => get_option( 'default_role', 'subscriber' ),
			)
		);
		if ( is_wp_error( $id ) ) {
			self::$errors['register'] = $id->get_error_message();
			return;
		}
		wp_new_user_notification( $id, null, 'admin' );
		wp_set_current_user( $id );
		wp_set_auth_cookie( $id, false, is_ssl() );
		wp_safe_redirect( self::target( 'register_redirect' ) );
		exit;
	}

	/**
	 * Shared wrapper.
	 *
	 * @param string $inner Inner HTML.
	 * @param string $kind  Kind.
	 * @return string
	 */
	protected static function wrap( $inner, $kind ) {
		if ( 'no' !== fillnova_get_setting( 'load_css', 'yes' ) ) {
			wp_enqueue_style( 'fillnova', FILLNOVA_URL . 'assets/css/fillnova.css', array(), fillnova_asset_ver( 'assets/css/fillnova.css' ) );
		}
		$err = isset( self::$errors[ $kind ] ) ? '<div class="fillnova-alert fillnova-alert-error" role="alert">' . esc_html( self::$errors[ $kind ] ) . '</div>' : '';
		$style = '--fy-primary:' . esc_attr( apply_filters( 'fillnova_auth_color', '#087A68' ) ) . ';--fy-radius:10px;';
		return '<div class="fillnova fillnova-theme-modern fillnova-bg-white fillnova-auth fillnova-btnw-full" style="' . $style . '">' . $err . $inner . '</div>';
	}

	/**
	 * Input row.
	 *
	 * @param string $name  Name.
	 * @param string $label Label.
	 * @param string $type  Type.
	 * @param string $auto  Autocomplete.
	 * @param string $value Value.
	 * @return string
	 */
	protected static function row( $name, $label, $type, $auto, $value = '' ) {
		$id = 'fn-auth-' . $name;
		return '<div class="fillnova-field"><label class="fillnova-label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" autocomplete="' . esc_attr( $auto ) . '" value="' . esc_attr( $value ) . '" required /></div>';
	}

	/**
	 * [fillnova_login].
	 *
	 * @return string
	 */
	public static function login_form() {
		if ( is_user_logged_in() ) {
			$u = wp_get_current_user();
			/* translators: %s: display name */
			return self::wrap( '<p>' . esc_html( sprintf( __( 'You are logged in as %s.', 'fillnova' ), $u->display_name ) ) . ' <a href="' . esc_url( wp_logout_url( get_permalink() ) ) . '">' . esc_html__( 'Log out', 'fillnova' ) . '</a></p>', 'login' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Refill after a failed attempt.
		$log  = isset( $_POST['log'] ) ? sanitize_user( wp_unslash( $_POST['log'] ) ) : '';
		$html = '<h2 class="fillnova-title">' . esc_html__( 'Log in', 'fillnova' ) . '</h2>';
		$html .= '<form method="post" class="fillnova-form" novalidate>';
		$html .= wp_nonce_field( 'fillnova_login', '_fnauth', true, false );
		$html .= '<input type="hidden" name="fillnova_auth" value="login" />';
		$html .= '<div class="fillnova-hp" aria-hidden="true"><label>Leave empty<input type="text" name="fillnova_hp" tabindex="-1" autocomplete="off" /></label></div>';
		$html .= '<div class="fillnova-row">' . self::row( 'log', __( 'Username or email', 'fillnova' ), 'text', 'username', $log ) . self::row( 'pwd', __( 'Password', 'fillnova' ), 'password', 'current-password' ) . '</div>';
		$html .= '<div class="fillnova-auth-line"><label class="fillnova-choice fillnova-consent"><input type="checkbox" name="rememberme" value="1" /><span class="fillnova-choice-ui"></span><span class="fillnova-choice-label">' . esc_html__( 'Remember me', 'fillnova' ) . '</span></label><a href="' . esc_url( wp_lostpassword_url( get_permalink() ) ) . '">' . esc_html__( 'Forgot password?', 'fillnova' ) . '</a></div>';
		$html .= '<div class="fillnova-nav"><button type="submit" class="fillnova-btn fillnova-submit">' . esc_html__( 'Log in', 'fillnova' ) . '</button></div>';
		if ( get_option( 'users_can_register' ) ) {
			$html .= '<p class="fillnova-auth-switch">' . esc_html__( 'No account yet?', 'fillnova' ) . ' <a href="' . esc_url( wp_registration_url() ) . '">' . esc_html__( 'Sign up', 'fillnova' ) . '</a></p>';
		}
		$html .= '</form>';
		return self::wrap( $html, 'login' );
	}

	/**
	 * [fillnova_register].
	 *
	 * @return string
	 */
	public static function register_form() {
		if ( is_user_logged_in() ) {
			return self::login_form();
		}
		if ( ! get_option( 'users_can_register' ) ) {
			$msg = current_user_can( 'manage_options' ) ? __( 'Registration is closed. Turn on “Anyone can register” in Settings → General.', 'fillnova' ) : __( 'Registration is closed on this site.', 'fillnova' );
			return self::wrap( '<p>' . esc_html( $msg ) . '</p>', 'register' );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Refill after a failed attempt.
		$login = isset( $_POST['user_login'] ) ? sanitize_user( wp_unslash( $_POST['user_login'] ) ) : '';
		$email = isset( $_POST['user_email'] ) ? sanitize_email( wp_unslash( $_POST['user_email'] ) ) : '';
		$name  = isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '';
		// phpcs:enable
		$html  = '<h2 class="fillnova-title">' . esc_html__( 'Create your account', 'fillnova' ) . '</h2>';
		$html .= '<form method="post" class="fillnova-form" novalidate>';
		$html .= wp_nonce_field( 'fillnova_register', '_fnauth', true, false );
		$html .= '<input type="hidden" name="fillnova_auth" value="register" />';
		$html .= '<div class="fillnova-hp" aria-hidden="true"><label>Leave empty<input type="text" name="fillnova_hp" tabindex="-1" autocomplete="off" /></label></div>';
		$html .= '<div class="fillnova-row">';
		$html .= str_replace( ' required />', ' />', self::row( 'first_name', __( 'First name', 'fillnova' ), 'text', 'given-name', $name ) );
		$html .= self::row( 'user_login', __( 'Username', 'fillnova' ), 'text', 'username', $login );
		$html .= self::row( 'user_email', __( 'Email', 'fillnova' ), 'email', 'email', $email );
		$html .= self::row( 'user_pass', __( 'Password (at least 8 characters)', 'fillnova' ), 'password', 'new-password' );
		$html .= '</div>';
		$html .= '<div class="fillnova-nav"><button type="submit" class="fillnova-btn fillnova-submit">' . esc_html__( 'Sign up', 'fillnova' ) . '</button></div>';
		$html .= '<p class="fillnova-auth-switch">' . esc_html__( 'Already have an account?', 'fillnova' ) . ' <a href="' . esc_url( wp_login_url() ) . '">' . esc_html__( 'Log in', 'fillnova' ) . '</a></p>';
		$html .= '</form>';
		return self::wrap( $html, 'register' );
	}
}

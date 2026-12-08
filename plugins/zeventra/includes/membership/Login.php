<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Zeventra\Helper;

/**
 * Whether WordPress allows public user registration.
 *
 * Uses the core option from Settings → General → Membership.
 *
 * @return bool
 */
function zozo_is_user_registration_enabled() {
	return (bool) get_option( 'users_can_register', 0 );
}

/**
 * Render a password input with an accessible show/hide toggle.
 *
 * @param array $args {
 *     @type string $name         Input name attribute.
 *     @type string $id           Optional input id.
 *     @type string $autocomplete Optional autocomplete attribute.
 *     @type bool   $required     Whether the field is required.
 * }
 * @return string
 */
function zozo_is_get_password_field_html( $args = array() ) {

	$args = wp_parse_args(
		$args,
		array(
			'name'         => '',
			'id'           => '',
			'autocomplete' => 'current-password',
			'required'     => true,
		)
	);

	if ( '' === $args['name'] ) {
		return '';
	}

	$id           = $args['id'] ? (string) $args['id'] : '';
	$autocomplete = $args['autocomplete'] ? (string) $args['autocomplete'] : '';
	$required     = ! empty( $args['required'] );

	$eye_open = '<i class="fa-regular fa-eye"></i>';
	$eye_off = '<i class="fa-regular fa-eye-slash"></i>';

	ob_start();
	?>
	<span class="zozo-password-field">
		<input
			type="password"
			name="<?php echo esc_attr( $args['name'] ); ?>"
			<?php echo $id ? 'id="' . esc_attr( $id ) . '"' : ''; ?>
			<?php echo $autocomplete ? 'autocomplete="' . esc_attr( $autocomplete ) . '"' : ''; ?>
			<?php echo $required ? 'required' : ''; ?>
		>
		<button
			type="button"
			class="zozo-password-toggle"
			aria-label="<?php echo esc_attr__( 'Show password', 'zeventra' ); ?>"
			aria-pressed="false"
			data-label-show="<?php echo esc_attr__( 'Show password', 'zeventra' ); ?>"
			data-label-hide="<?php echo esc_attr__( 'Hide password', 'zeventra' ); ?>"
		>
			<span class="zozo-password-toggle__icon zozo-password-toggle__icon--show"><?php echo wp_kses( $eye_open, Helper::get_allowed_tags() ); ?></span>
			<span class="zozo-password-toggle__icon zozo-password-toggle__icon--hide" hidden><?php echo wp_kses( $eye_off, Helper::get_allowed_tags() ); ?></span>
		</button>
	</span>
	<?php
	return (string) ob_get_clean();
}

/**
 * Flush cached login/register page IDs when a page changes.
 *
 * @param int $post_id Post ID.
 * @return void
 */
function zozo_flush_auth_page_cache( $post_id = 0 ) {
	if ( $post_id && wp_is_post_revision( $post_id ) ) {
		return;
	}

	if ( $post_id && 'page' !== get_post_type( $post_id ) ) {
		return;
	}

	delete_option( 'zozo_eb_shortcode_page_ids' );
}

/**
 * Resolve a page ID to the current language (WPML / Polylang).
 *
 * @param int $page_id Page ID.
 * @return int
 */
function zozo_localize_page_id( $page_id ) {

	$page_id = absint( $page_id );

	if ( ! $page_id ) {
		return 0;
	}

	$translated = apply_filters( 'wpml_object_id', $page_id, 'page', true );

	if ( $translated ) {
		$page_id = absint( $translated );
	}

	if ( function_exists( 'pll_get_post' ) ) {
		$pll = pll_get_post( $page_id );
		if ( $pll ) {
			$page_id = absint( $pll );
		}
	}

	return $page_id;
}

/**
 * Whether a page contains a shortcode (classic content or Elementor data).
 *
 * @param WP_Post $page      Page object.
 * @param string  $shortcode Shortcode tag.
 * @return bool
 */
function zozo_page_contains_shortcode( $page, $shortcode ) {

	if ( ! $page || empty( $shortcode ) ) {
		return false;
	}

	if ( ! $page instanceof WP_Post ) {
		$page = get_post( $page );
		if ( ! $page instanceof WP_Post ) {
			return false;
		}
	}

	$shortcode = sanitize_key( (string) $shortcode );
	if ( '' === $shortcode ) {
		return false;
	}

	if ( has_shortcode( $page->post_content, $shortcode ) ) {
		return true;
	}

	$elementor = get_post_meta( $page->ID, '_elementor_data', true );

	if ( is_array( $elementor ) ) {
		$elementor = wp_json_encode( $elementor );
	}

	return is_string( $elementor ) && '' !== $elementor && false !== strpos( $elementor, $shortcode );
}

/**
 * Find a published page that contains a shortcode. Result is option-cached.
 *
 * @param string $shortcode Shortcode tag.
 * @return int Page ID or 0.
 */
function zozo_get_shortcode_page_id( $shortcode ) {

	static $runtime = array();

	$shortcode = sanitize_key( (string) $shortcode );

	if ( '' === $shortcode ) {
		return 0;
	}

	if ( isset( $runtime[ $shortcode ] ) ) {
		return (int) $runtime[ $shortcode ];
	}

	$cache = get_option( 'zozo_eb_shortcode_page_ids', array() );
	if ( ! is_array( $cache ) ) {
		$cache = array();
	}

	$page_id = isset( $cache[ $shortcode ] ) ? absint( $cache[ $shortcode ] ) : 0;

	if ( $page_id ) {
		$page = get_post( $page_id );
		if (
			$page &&
			'page' === $page->post_type &&
			'publish' === $page->post_status &&
			zozo_page_contains_shortcode( $page, $shortcode )
		) {
			$page_id               = zozo_localize_page_id( $page_id );
			$runtime[ $shortcode ] = $page_id;
			return $page_id;
		}
	}

	$pages = get_posts(
		array(
			'post_type'              => 'page',
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => false,
		)
	);

	$found = 0;

	foreach ( $pages as $page ) {
		if ( zozo_page_contains_shortcode( $page, $shortcode ) ) {
			$found = (int) $page->ID;
			break;
		}
	}

	$cache[ $shortcode ] = $found;
	update_option( 'zozo_eb_shortcode_page_ids', $cache );

	$found                 = $found ? zozo_localize_page_id( $found ) : 0;
	$runtime[ $shortcode ] = $found;

	return $found;
}

/**
 * Login page URL (page with [zozo_login_form], else wp_login_url()).
 *
 * @param array $args Optional query args to append.
 * @return string
 */
function zozo_get_login_page_url( $args = array() ) {

	$page_id = 0;
	if ( class_exists( 'Zeventra_EB_Booking_Pages' ) ) {
		$page_id = (int) Zeventra_EB_Booking_Pages::get_page_id( Zeventra_EB_Booking_Pages::SHORTCODE_LOGIN );
	}
	if ( ! $page_id ) {
		$page_id = zozo_get_shortcode_page_id( 'zozo_login_form' );
	}
	$url = $page_id ? (string) get_permalink( $page_id ) : '';

	if ( '' === $url ) {
		$url = wp_login_url();
	}

	if ( ! empty( $args ) && is_array( $args ) ) {
		// Sign status query args so the login page can verify them.
		if ( isset( $args['zozo_eb_registration'] ) || isset( $args['zozo_eb_login_error'] ) ) {
			$args['zozo_eb_msg_nonce'] = wp_create_nonce( 'zozo_eb_login_message' );
		}
		$url = add_query_arg( $args, $url );
	}

	return $url;
}

/**
 * Register page URL (page with [zozo_register_form], else wp_registration_url()).
 *
 * @param array $args Optional query args to append.
 * @return string
 */
function zozo_eb_get_register_page_url( $args = array() ) {

	$page_id = 0;
	if ( class_exists( 'Zeventra_EB_Booking_Pages' ) ) {
		$page_id = (int) Zeventra_EB_Booking_Pages::get_page_id( Zeventra_EB_Booking_Pages::SHORTCODE_REGISTER );
	}
	if ( ! $page_id ) {
		$page_id = zozo_get_shortcode_page_id( 'zozo_register_form' );
	}
	$url = $page_id ? (string) get_permalink( $page_id ) : '';

	if ( '' === $url ) {
		$url = function_exists( 'wp_registration_url' ) ? wp_registration_url() : wp_login_url();
	}

	if ( ! empty( $args ) && is_array( $args ) ) {
		$url = add_query_arg( $args, $url );
	}

	return $url;
}

if ( ! class_exists( 'Zeventra_Login' ) ) {

	class Zeventra_Login {

		/**
		 * Get a login message from the current URL.
		 *
		 * @return string
		 */
		private function get_login_message_from_request() {
		
			$message = '';

			$msg_nonce = isset( $_GET['zozo_eb_msg_nonce'] )
				? sanitize_text_field( wp_unslash( $_GET['zozo_eb_msg_nonce'] ) )
				: '';

			if ( ! $msg_nonce || ! wp_verify_nonce( $msg_nonce, 'zozo_eb_login_message' ) ) {
				return $message;
			}
		
			if ( isset( $_GET['zozo_eb_registration'] ) ) {
		
				$status = sanitize_key(
					wp_unslash( $_GET['zozo_eb_registration'] )
				);
		
				if ( 'success' === $status || 'pending' === $status ) {
					// Legacy `pending` query arg treated as success after organizer-application removal.
					$message = '<span style="color:green;">' . esc_html__( 'Registration successful. You may now log in.', 'zeventra' ) . '</span>';
				}
			}
		
			if ( isset( $_GET['zozo_eb_login_error'] ) ) {
		
				$error_code = sanitize_key(
					wp_unslash( $_GET['zozo_eb_login_error'] )
				);
		
				$error_messages = array(
					'empty_credentials'  => __( 'Both fields are required.', 'zeventra' ),
					'invalid_username'   => __( 'Invalid username or email.', 'zeventra' ),
					'incorrect_password' => __( 'Invalid username or password.', 'zeventra' ),
				);
		
				if ( isset( $error_messages[ $error_code ] ) ) {
					$message = '<span style="color:red;">' . esc_html( $error_messages[ $error_code ] ) . '</span>';
				}
			}
		
			return $message;
		}

		public function __construct() {
			add_shortcode( 'zozo_login_form', array( $this, 'zozo_eb_login_form_shortcode' ) );
			add_action( 'init', array( $this, 'zozo_eb_process_form_submission' ) );
			add_shortcode( 'zozo_user_button', array( $this, 'zozo_user_button_shortcode' ) );
			add_action( 'wp_ajax_nopriv_zozo_calendar_frontend_login', array( $this, 'zozo_calendar_ajax_login' ) );
			add_action( 'wp_ajax_zozo_calendar_frontend_login', array( $this, 'zozo_calendar_ajax_login' ) );
			add_action( 'wp_footer', array( $this, 'zozo_user_popup_markup' ) );
			add_action( 'save_post_page', 'zozo_flush_auth_page_cache' );
			add_action( 'deleted_post', 'zozo_flush_auth_page_cache' );
			add_action( 'trashed_post', 'zozo_flush_auth_page_cache' );
			add_action( 'untrashed_post', 'zozo_flush_auth_page_cache' );
		}

		/**
		 * Handle WordPress login form submission.
		 */
		public function zozo_eb_process_form_submission() {
			if ( ! isset( $_POST['zozo_login_submit'] ) ) {
				return;
			}

			if (
				! isset( $_POST['zozo_login_nonce'] ) ||
				! wp_verify_nonce(
					sanitize_text_field( wp_unslash( $_POST['zozo_login_nonce'] ) ),
					'zozo_login_action'
				)
			) {
				return;
			}

			$this->handle_login();
		}

		/**
		 * Login form shortcode.
		 *
		 * @return string
		 */
		public function zozo_eb_login_form_shortcode() {
			ob_start();

			$is_logged_in = is_user_logged_in();
			$login_message = $this->get_login_message_from_request();

			if ( $is_logged_in ) {
				?>
				<div class="zozo-login-form-wrap">
					<div class="zozo-login-form">
						<?php if ( '' !== $login_message ) : ?>
							<p style="text-align:center;"><?php echo wp_kses_post( $login_message ); ?></p>
						<?php endif; ?>
						<p><?php
						echo wp_kses(
							sprintf(
								/* translators: %s: username */
								__( 'You are logged in as <strong>%s</strong>.', 'zeventra' ),
								esc_html( wp_get_current_user()->user_login )
							),
							array( 'strong' => array() )
						);
						?></p>
					</div>
				</div>
				<?php
				return ob_get_clean();
			}
			?>
			<div class="zozo-login-form-wrap">
				<form method="post" class="zozo-login-form" id="zozo-login-form">
					<?php wp_nonce_field( 'zozo_login_action', 'zozo_login_nonce' ); ?>
					<?php if ( '' !== $login_message ) : ?>
						<p style="text-align:center;"><?php echo wp_kses_post( $login_message ); ?></p>
					<?php endif; ?>
					<div class="zozo-login-form-header">
						<h3><?php esc_html_e( 'Login', 'zeventra' ); ?></h3>
						<p><?php esc_html_e( 'Please Sign In to your account.', 'zeventra' ); ?></p>
					</div>
					<div class="zozo-login-input-wrap">
						<label><?php esc_html_e( 'Username or Email', 'zeventra' ); ?></label>
						<input type="text" name="zozo_login_user" id="zozo_login_user" required>
					</div>
					<div class="zozo-login-input-wrap">
						<div class="zozo-login-password-label">
							<label for="zozo_login_pass"><?php esc_html_e( 'Password', 'zeventra' ); ?></label>
							<a href="<?php echo esc_url( wp_lostpassword_url() ); ?>" class="zozo-login-password-forgot"><?php esc_html_e( 'Forgot your password?', 'zeventra' ); ?></a>
						</div>
						<?php
						echo wp_kses( zozo_is_get_password_field_html(
							array(
								'name'         => 'zozo_login_pass',
								'id'           => 'zozo_login_pass',
								'autocomplete' => 'current-password',
								'required'     => true,
							)
						), Helper::get_allowed_tags() );
						?>
					</div>

					<div class="zozo-login-submit-wrap">
						<button type="submit" name="zozo_login_submit" id="zozo_login_submit"><?php esc_html_e( 'Login', 'zeventra' ); ?></button>
					</div>

					<?php if ( zozo_is_user_registration_enabled() ) : ?>
					    <div class="zozo-login-register-wrap">
							<?php esc_html_e( 'Don\'t have an account?', 'zeventra' ); ?>
							<a href="<?php echo esc_url( zozo_eb_get_register_page_url() ); ?>"><?php esc_html_e( 'Register New Account', 'zeventra' ); ?></a>
						</div>
					<?php endif; ?>
				</form>
			</div>
			<?php

			return ob_get_clean();
		}

		/**
		 * Resolve a safe redirect URL for the login form (errors return here).
		 *
		 * @return string
		 */
		private function get_login_form_redirect_url() {
			$referer = wp_get_referer();

			if ( $referer ) {
				return wp_validate_redirect( $referer, home_url( '/' ) );
			}

			$request_uri = isset( $_SERVER['REQUEST_URI'] )
				? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) )
				: '/';

			return wp_validate_redirect( home_url( $request_uri ), home_url( '/' ) );
		}

		/**
		 * Resolve post-login redirect based on user capabilities.
		 *
		 * @param WP_User $user     Authenticated user.
		 * @param string  $fallback Frontend fallback when admin is not appropriate.
		 * @return string
		 */
		private function get_post_login_redirect_url( $user, $fallback = '' ) {
			$fallback = $fallback ? wp_validate_redirect( $fallback, home_url( '/' ) ) : home_url( '/' );

			if ( user_can( $user, 'manage_options' ) || user_can( $user, 'edit_events' ) || user_can( $user, 'edit_posts' ) ) {
				$redirect_url = admin_url();
			} else {
				$redirect_url = $fallback;
			}

			$redirect_url = apply_filters( 'zozo_eb_login_redirect_url', $redirect_url, $user, $fallback );
			$redirect_url = wp_validate_redirect( esc_url_raw( (string) $redirect_url ), $fallback );

			return $redirect_url ? $redirect_url : $fallback;
		}

		/**
		 * Authenticate credentials with WordPress and establish the login session.
		 *
		 * @param string $username Login or email.
		 * @param string $password Raw password.
		 * @return WP_User|WP_Error
		 */

		private function authenticate_user( $username, $password ) {

			$username = trim( (string) $username );
			$password = (string) $password;

			if ( '' === $username || '' === $password ) {
				return new WP_Error(
					'empty_credentials',
					__( 'Both fields are required.', 'zeventra' )
				);
			}

			// Allow both username and email login.
			$user = get_user_by( 'login', $username );

			if ( ! $user ) {
				$user = get_user_by( 'email', $username );
			}

			if ( ! $user ) {
				return new WP_Error(
					'invalid_username',
					__( 'Invalid username or email.', 'zeventra' )
				);
			}

			/*
			* Authenticate using the actual WordPress username.
			* This is important when the user entered an email address.
			*/
			$user_signon = wp_signon(
				array(
					'user_login'    => $user->user_login,
					'user_password' => $password,
					'remember'      => true,
				),
				is_ssl()
			);

			if ( is_wp_error( $user_signon ) ) {
				return new WP_Error(
					'incorrect_password',
					__( 'Invalid username or password.', 'zeventra' )
				);
			}

			/*
			* wp_signon() authenticates the user and sets the
			* WordPress authentication cookie.
			*/
			wp_set_current_user( $user_signon->ID );

			return $user_signon;
		}

		/**
		 * Read the posted password without altering valid characters.
		 *
		 * Passwords must not pass through sanitize_text_field(); that can change
		 * special characters and cause authentication to fail.
		 *
		 * @return string
		 */
		private function get_posted_password() {
			if (
				! isset( $_POST['zozo_login_nonce'] ) ||
				! wp_verify_nonce(
					sanitize_text_field( wp_unslash( $_POST['zozo_login_nonce'] ) ),
					'zozo_login_action'
				)
			) {
				return '';
			}

			if ( ! isset( $_POST['zozo_login_pass'] ) ) {
				return '';
			}

			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Authentication secret; wp_unslash only.
			return (string) wp_unslash( $_POST['zozo_login_pass'] );
		}

		/**
		 * Process WordPress user login.
		 */
		private function handle_login() {
			if (
				! isset( $_POST['zozo_login_nonce'] ) ||
				! wp_verify_nonce(
					sanitize_text_field( wp_unslash( $_POST['zozo_login_nonce'] ) ),
					'zozo_login_action'
				)
			) {
				return;
			}

			$username = isset( $_POST['zozo_login_user'] )
				? sanitize_text_field( wp_unslash( $_POST['zozo_login_user'] ) )
				: '';
			$password = $this->get_posted_password();

			$redirect = $this->get_login_form_redirect_url();

			$result = $this->authenticate_user( $username, $password );

			if ( is_wp_error( $result ) ) {

				$error_code = $result->get_error_code();

				/*
				* Do not pass the raw error message through the URL.
				* Only pass a known error code and translate it on the login page.
				*/
				$allowed_error_codes = array(
					'empty_credentials',
					'invalid_username',
					'incorrect_password',
				);

				if ( ! in_array( $error_code, $allowed_error_codes, true ) ) {
					$error_code = 'incorrect_password';
				}

				$error_redirect = add_query_arg(
					array(
						'zozo_eb_login_error' => $error_code,
						'zozo_eb_msg_nonce'   => wp_create_nonce( 'zozo_eb_login_message' ),
					),
					$redirect
				);

				wp_safe_redirect( $error_redirect );
				exit;
			}

			wp_safe_redirect( $this->get_post_login_redirect_url( $result, $redirect ) );
			exit;
		}

		/**
		 * User button shortcode.
		 *
		 * @param array $atts Shortcode attributes.
		 * @return string
		 */
		public function zozo_user_button_shortcode( $atts ) {

			$atts = shortcode_atts(
				array(
					'url' => '',
				),
				$atts,
				'zozo_user_button'
			);

			$login_url = '' === trim( (string) $atts['url'] )
				? zozo_get_login_page_url()
				: $atts['url'];

			ob_start();

			if ( is_user_logged_in() ) {

				$user = wp_get_current_user();
				?>

				<div class="zozo-user-wrap">

					<button type="button" class="zozo-user-btn" id="zozoUserBtn">
						<i class="fa-solid fa-user"></i>
						<?php echo esc_html( $user->display_name ); ?>
					</button>

				</div>

				<?php

			} else {
				?>

				<a class="zozo-login-btn" href="<?php echo esc_url( $login_url ); ?>">
					<?php esc_html_e( 'Sign In', 'zeventra' ); ?>
				</a>

				<?php
			}

			return ob_get_clean();
		}

		/**
		 * Logged-in account popup markup.
		 */
		public function zozo_user_popup_markup() {
			if ( ! is_user_logged_in() ) {
				return;
			}
			$user      = wp_get_current_user();
			$login_url = zozo_get_login_page_url();
			?>
				<div class="zozo-user-popup" id="zozoUserPopup">
					<div class="zozo-user-card">
						<div class="zozo-user-header">
							<h3><?php esc_html_e( 'Account Details', 'zeventra' ); ?></h3>
							<span class="zozo-close" id="zozoClose">
								<i class="fa-solid fa-xmark"></i>
							</span>
						</div>
						<div class="zozo-user-body">
							<table class="zozo-user-details-table">
								<tr>
									<td>
										<?php esc_html_e( 'Name :', 'zeventra' ); ?>
									</td>
									<td>
										<?php echo esc_html( $user->display_name ); ?>
									</td>
								</tr>
								<tr>
									<td>
										<?php esc_html_e( 'Username :', 'zeventra' ); ?>
									</td>
									<td>
										<?php echo esc_html( $user->user_login ); ?>
									</td>
								</tr>
								<tr>
									<td>
										<?php esc_html_e( 'Email :', 'zeventra' ); ?>
									</td>
									<td>
										<?php echo esc_html( $user->user_email ); ?>
									</td>
								</tr>
								<tr>
									<td>
										<?php esc_html_e( 'Role :', 'zeventra' ); ?>
									</td>
									<td>
										<?php echo esc_html( implode( ', ', $user->roles ) ); ?>
									</td>
								</tr>
							</table>
						</div>
						<div class="zozo-user-footer">
							<a href="<?php echo esc_url( wp_logout_url( $login_url ) ); ?>" class="button">
								<i class="fa-solid fa-right-from-bracket"></i>
								<?php esc_html_e( 'Logout', 'zeventra' ); ?>
							</a>
						</div>
					</div>
				</div>
			<?php
		}

		/**
		 * AJAX WordPress login for logged-out visitors (calendar event save + booking flows).
		 * Does not redirect; returns JSON so the caller can continue in-context.
		 */
		public function zozo_calendar_ajax_login() {

			if (
				empty( $_POST['zozo_login_nonce'] ) ||
				! wp_verify_nonce(
					sanitize_text_field( wp_unslash( $_POST['zozo_login_nonce'] ) ),
					'zozo_login_action'
				)
			) {
				wp_send_json_error( __( 'Security check failed.', 'zeventra' ) );
			}

			$username = isset( $_POST['zozo_login_user'] )
				? sanitize_text_field( wp_unslash( $_POST['zozo_login_user'] ) )
				: '';
			$password = $this->get_posted_password();

			$result = $this->authenticate_user( $username, $password );

			if ( is_wp_error( $result ) ) {
				wp_send_json_error( $result->get_error_message() );
			}

			wp_send_json_success(
				array(
					'can_create_event'  => function_exists( 'zozo_eb_current_user_can_create_events' )
						? zozo_eb_current_user_can_create_events()
						: current_user_can( 'edit_events' ),
					'message'           => __( 'Login successful.', 'zeventra' ),
					'permission_denied' => __( 'You do not have permission to submit events.', 'zeventra' ),
				)
			);
		}
	}

	new Zeventra_Login();
}

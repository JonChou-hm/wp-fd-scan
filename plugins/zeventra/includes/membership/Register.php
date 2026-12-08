<?php

namespace Zeventra\Membership;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Zeventra\Helper;

/**
 * Frontend user registration.
 *
 * Public registration always creates a Subscriber. Event and Organizer
 * administration remains administrator-managed; organizers are taxonomy terms,
 * not a registration path.
 */
class Register {

	/**
	 * Registration message for the current request.
	 *
	 * @var string
	 */
	private $register_message = '';

	/**
	 * Previously submitted safe registration values.
	 *
	 * @var array<string, string>
	 */
	private $register_old = array(
		'zozo_user_login' => '',
		'zozo_user_email' => '',
	);

	/**
	 * Fallback WordPress role when a submitted role is missing or invalid.
	 *
	 * @var string
	 */
	const DEFAULT_ROLE = 'subscriber';

	/**
	 * Explicit roles that may appear on the frontend registration form.
	 *
	 * Public registration strictly assigns Subscriber.
	 *
	 * @var string[]
	 */
	const SAFE_ROLES = array( 'subscriber' );

	/**
	 * Roles that may never be assigned from the frontend registration form.
	 *
	 * @var string[]
	 */
	const DENIED_ROLES = array( 'administrator', 'editor', 'author', 'contributor' );

	public function __construct() {
		add_shortcode( 'zozo_register_form', array( $this, 'register_form_shortcode' ) );
		add_action( 'init', array( $this, 'process_form_submission' ) );
	}

	/**
	 * Handle form submit.
	 *
	 * @return void
	 */
	public function process_form_submission() {

		if ( empty( $_POST['zozo_register_submit'] ) || empty( $_POST['zozo_register_nonce'] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['zozo_register_nonce'] ) );

		if ( ! wp_verify_nonce( $nonce, 'zozo_register_action' ) ) {
			return;
		}

		if ( ! zozo_is_user_registration_enabled() ) {
			$this->set_register_error( __( 'User registration is currently not allowed.', 'zeventra' ) );
			return;
		}

		$data = array_map( 'wp_unslash', $_POST );

		$username_raw     = isset( $data['zozo_user_login'] ) ? sanitize_text_field( trim( (string) $data['zozo_user_login'] ) ) : '';
		$email_raw        = isset( $data['zozo_user_email'] ) ? trim( (string) $data['zozo_user_email'] ) : '';
		$password         = isset( $data['zozo_user_pass'] ) ? (string) $data['zozo_user_pass'] : '';
		$confirm_password = isset( $data['zozo_user_pass_confirm'] ) ? (string) $data['zozo_user_pass_confirm'] : '';

		$this->handle_registration( $username_raw, $email_raw, $password, $confirm_password );
	}

	/**
	 * Roles allowed on the registration form.
	 *
	 * Public registration is limited to the default spectator role.
	 *
	 * @return array<string, string> Role slug => label.
	 */
	public function get_allowed_registration_roles() {

		$allowed = array(
			self::DEFAULT_ROLE => __( 'User (Spectator)', 'zeventra' ),
		);

		$opt = get_option( 'zozo_eventcalendar', array() );
		if ( ! is_array( $opt ) ) {
			$opt = array();
		}

		$allowed = apply_filters( 'zozo_eb_registration_roles', $allowed, $opt );

		return $this->sanitize_registration_roles( is_array( $allowed ) ? $allowed : array() );
	}

	/**
	 * Drop unsafe or non-existent roles from the registration allowlist.
	 *
	 * @param array<string, string> $roles Role slug => label.
	 * @return array<string, string>
	 */
	private function sanitize_registration_roles( $roles ) {
		$safe = array();

		foreach ( $roles as $slug => $label ) {
			$slug = sanitize_key( (string) $slug );

			if (
				'' === $slug ||
				! in_array( $slug, self::SAFE_ROLES, true ) ||
				in_array( $slug, self::DENIED_ROLES, true )
			) {
				continue;
			}

			if ( ! get_role( $slug ) ) {
				continue;
			}

			$role_obj = get_role( $slug );
			if ( $role_obj && ( $role_obj->has_cap( 'manage_options' ) || $role_obj->has_cap( 'promote_users' ) || $role_obj->has_cap( 'edit_posts' ) ) ) {
				continue;
			}

			$safe[ $slug ] = sanitize_text_field( (string) $label );
		}

		if ( empty( $safe ) && get_role( self::DEFAULT_ROLE ) ) {
			$safe[ self::DEFAULT_ROLE ] = __( 'User (Spectator)', 'zeventra' );
		}

		return $safe;
	}

	/**
	 * Store a registration validation error and optionally repopulate safe fields.
	 *
	 * No PHP session is used. The values are only needed during the current
	 * registration request because the form is rendered in the same request.
	 *
	 * @param string               $message    Error message.
	 * @param array<string,string> $repopulate Username/email values to restore in the form.
	 * @return void
	 */
	private function set_register_error( $message, $repopulate = array() ) {

		$this->register_message = '<span style="color:red;">' . esc_html( $message ) . '</span>';

		if ( ! empty( $repopulate ) ) {
			$this->register_old = array(
				'zozo_user_login' => isset( $repopulate['username'] )
					? sanitize_text_field( $repopulate['username'] )
					: '',
				'zozo_user_email' => isset( $repopulate['email'] )
					? sanitize_email( $repopulate['email'] )
					: '',
			);
		}
	}

	/**
	 * Repopulated field values after a failed registration attempt.
	 *
	 * @return array<string, mixed>
	 */
	private function get_register_old_input() {
		return array(
			'zozo_user_login' => isset( $this->register_old['zozo_user_login'] )
				? (string) $this->register_old['zozo_user_login']
				: '',
			'zozo_user_email' => isset( $this->register_old['zozo_user_email'] )
				? (string) $this->register_old['zozo_user_email']
				: '',
		);
	}

	/**
	 * Shortcode output.
	 *
	 * @return string
	 */
	public function register_form_shortcode() {

		ob_start();

		$register_message = $this->register_message;

		if ( is_user_logged_in() ) {
			$user = wp_get_current_user();
			?>
			<div class="zozo-register-form-wrap">
				<div class="zozo-register-form">
					<?php if ( '' !== $register_message ) : ?>
						<p style="text-align:center;"><?php echo wp_kses_post( $register_message ); ?></p>
					<?php endif; ?>
					<p><?php
					echo wp_kses(
						sprintf(
							/* translators: %s: username */
							__( 'You are already logged in as <strong>%s</strong>.', 'zeventra' ),
							esc_html( $user->user_login )
						),
						array( 'strong' => array() )
					);
					?></p>
				</div>
			</div>
			<?php
			return ob_get_clean();
		}

		if ( ! zozo_is_user_registration_enabled() ) {
			?>
			<div class="zozo-register-form-wrap">
				<div class="zozo-register-form">
					<p><?php esc_html_e( 'User registration is currently not allowed.', 'zeventra' ); ?></p>
					<p><a href="<?php echo esc_url( zozo_get_login_page_url() ); ?>"><?php esc_html_e( 'Already have an account? Login', 'zeventra' ); ?></a></p>
				</div>
			</div>
			<?php
			return ob_get_clean();
		}

		$old_input = $this->get_register_old_input();
		?>
		<div class="zozo-register-form-wrap">
			<form method="post" class="zozo-register-form">

				<?php wp_nonce_field( 'zozo_register_action', 'zozo_register_nonce' ); ?>

				<?php if ( '' !== $register_message ) : ?>
					<p style="text-align:center;"><?php echo wp_kses_post( $register_message ); ?></p>
				<?php endif; ?>

				<div class="zozo-register-form-header">
					<h3><?php esc_html_e( 'Register', 'zeventra' ); ?></h3>
					<p><?php esc_html_e( 'Create your account to get started.', 'zeventra' ); ?></p>
				</div>

				<div class="zozo-register-input-wrap">
					<label for="zozo_user_login"><?php esc_html_e( 'Username', 'zeventra' ); ?></label>
					<input type="text" name="zozo_user_login" id="zozo_user_login" required autocomplete="username" value="<?php echo esc_attr( $old_input['zozo_user_login'] ); ?>">
				</div>

				<div class="zozo-register-input-wrap">
					<label for="zozo_user_email"><?php esc_html_e( 'Email', 'zeventra' ); ?></label>
					<input type="email" name="zozo_user_email" id="zozo_user_email" required autocomplete="email" value="<?php echo esc_attr( $old_input['zozo_user_email'] ); ?>">
				</div>

				<div class="zozo-register-input-wrap">
					<label for="zozo_user_pass"><?php esc_html_e( 'Password', 'zeventra' ); ?></label>
					<?php
					echo wp_kses( zozo_is_get_password_field_html(
						array(
							'name'         => 'zozo_user_pass',
							'id'           => 'zozo_user_pass',
							'autocomplete' => 'new-password',
							'required'     => true,
						)
					), Helper::get_allowed_tags() );
					?>
				</div>

				<div class="zozo-register-input-wrap">
					<label for="zozo_user_pass_confirm"><?php esc_html_e( 'Confirm Password', 'zeventra' ); ?></label>
					<?php
					echo wp_kses( zozo_is_get_password_field_html(
						array(
							'name'         => 'zozo_user_pass_confirm',
							'id'           => 'zozo_user_pass_confirm',
							'autocomplete' => 'new-password',
							'required'     => true,
						)
					), Helper::get_allowed_tags() );
					?>
					<span class="zozo-password-match-error" hidden role="alert">
						<?php esc_html_e( 'Passwords do not match.', 'zeventra' ); ?>
					</span>
				</div>

				<div class="zozo-register-submit-wrap">
					<input type="submit" name="zozo_register_submit" value="<?php echo esc_attr__( 'Register', 'zeventra' ); ?>">
				</div>

				<div class="zozo-register-login-wrap">
					<?php esc_html_e( 'Already have an account?', 'zeventra' ); ?>
					<a href="<?php echo esc_url( zozo_get_login_page_url() ); ?>">
						<?php esc_html_e( 'Login', 'zeventra' ); ?>
					</a>
				</div>

			</form>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Handle registration logic.
	 *
	 * Every public registration strictly creates a Subscriber user.
	 *
	 * @param string $username_raw     Username.
	 * @param string $email_raw        Email (raw submitted value).
	 * @param string $password         Password.
	 * @param string $confirm_password Confirm password (never stored).
	 * @return void
	 */
	private function handle_registration( $username_raw, $email_raw, $password, $confirm_password ) {

		$repopulate = array(
			'username' => $username_raw,
			'email'    => $email_raw,
		);

		if ( '' === $username_raw ) {
			$this->set_register_error( __( 'Username is required.', 'zeventra' ), $repopulate );
			return;
		}

		if ( '' === $email_raw ) {
			$this->set_register_error( __( 'Email is required.', 'zeventra' ), $repopulate );
			return;
		}

		if ( '' === $password ) {
			$this->set_register_error( __( 'Password is required.', 'zeventra' ), $repopulate );
			return;
		}

		if ( '' === $confirm_password ) {
			$this->set_register_error( __( 'Confirm password is required.', 'zeventra' ), $repopulate );
			return;
		}

		if ( ! is_email( $email_raw ) ) {
			$this->set_register_error( __( 'Please enter a valid email address.', 'zeventra' ), $repopulate );
			return;
		}

		$email = sanitize_email( $email_raw );

		if ( '' === $email || ! is_email( $email ) ) {
			$this->set_register_error( __( 'Please enter a valid email address.', 'zeventra' ), $repopulate );
			return;
		}

		if ( ! validate_username( $username_raw ) ) {
			$this->set_register_error( __( 'Please enter a valid username.', 'zeventra' ), $repopulate );
			return;
		}

		$username = sanitize_user( $username_raw, true );

		if ( '' === $username ) {
			$this->set_register_error( __( 'Please enter a valid username.', 'zeventra' ), $repopulate );
			return;
		}

		if ( ! hash_equals( $password, $confirm_password ) ) {
			$this->set_register_error( __( 'Passwords do not match.', 'zeventra' ), $repopulate );
			return;
		}

		if ( username_exists( $username ) ) {
			$this->set_register_error(
				__( 'Sorry, that username already exists!', 'zeventra' ),
				$repopulate
			);
			return;
		}

		if ( email_exists( $email ) ) {
			$this->set_register_error(
				__( 'Sorry, that email address is already used!', 'zeventra' ),
				$repopulate
			);
			return;
		}

		// Fire standard WordPress registration hooks for anti-bot, captcha, and security plugins.
		$reg_errors = new \WP_Error();
		do_action( 'register_post', $username, $email, $reg_errors );

		$reg_errors = apply_filters( 'registration_errors', $reg_errors, $username, $email );

		if ( is_wp_error( $reg_errors ) && $reg_errors->has_errors() ) {
			$this->set_register_error( $reg_errors->get_error_message(), $repopulate );
			return;
		}

		$user_id = wp_create_user( $username, $password, $email );

		if ( is_wp_error( $user_id ) ) {
			$this->set_register_error( $user_id->get_error_message(), $repopulate );
			return;
		}

		// Every public registration strictly creates a Subscriber. Never allow Editor/Author/Contributor on public registration.
		$user = new \WP_User( (int) $user_id );
		$user->set_role( self::DEFAULT_ROLE );

		// Fire standard WordPress post-registration action hook.
		do_action( 'register_new_user', (int) $user_id );

		$login_url = zozo_get_login_page_url(
			array(
				'zozo_eb_registration' => 'success',
			)
		);

		wp_safe_redirect( $login_url );
		exit;
	}
}

// Initialize class.
new Register();

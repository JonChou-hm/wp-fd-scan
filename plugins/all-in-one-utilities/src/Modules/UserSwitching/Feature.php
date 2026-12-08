<?php
/**
 * User Switching behavior.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\UserSwitching;

use WordTenance\AllInOneUtilities\Admin\ProfileSection;

use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Switching to a user replaces the administrator's auth cookie with the
 * user's. The way back is a random secret: its HMAC is stored in the
 * administrator's own user meta, and the secret itself in an httpOnly
 * cookie. Switching back only works while that cookie matches the stored
 * HMAC, the stored target is the currently logged-in user, and it hasn't
 * expired -- so the cookie alone is useless to anyone else, and it dies
 * with logout.
 *
 * Switching runs on `init` from a nonce-protected link rather than via
 * admin-post.php, because WooCommerce keeps customers out of wp-admin and
 * the "switch back" link must work for them too.
 */
final class Feature {

	private const META_KEY = 'aiou_switch_back';
	private const ARG      = 'aiou_switch';
	private const LIFETIME = 2 * DAY_IN_SECONDS;

	/**
	 * The administrator the current user was switched from, once checked.
	 *
	 * @var WP_User|false|null
	 */
	private static $original = null;

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public function register(): void {

		add_action( 'init', array( $this, 'handle_request' ), 1 );
		add_action( 'wp_logout', array( $this, 'end_on_logout' ), 1 );

		add_filter( 'user_row_actions', array( $this, 'row_action' ), 10, 2 );
		// First of the plugin's blocks on Edit User, above Roles.
		ProfileSection::add( 'edit_user_profile', array( $this, 'profile_button' ), 'free', 5 );

		add_action( 'admin_bar_menu', array( $this, 'admin_bar_node' ), 5 );
		add_action( 'wp_footer', array( $this, 'render_bar' ) );
		add_action( 'admin_footer', array( $this, 'render_bar' ) );
		add_action( 'admin_notices', array( $this, 'switched_back_notice' ) );
	}

	/**
	 * Cookie name, unique per site like WordPress's own auth cookies.
	 *
	 * @return string
	 */
	private static function cookie_name(): string {
		return 'aiou_switch_back_' . COOKIEHASH;
	}

	/**
	 * Whether the current user may switch to the given user.
	 *
	 * @param WP_User $target User to switch to.
	 * @return bool
	 */
	public static function can_switch_to( WP_User $target ): bool {
		return get_current_user_id() !== $target->ID
			&& current_user_can( 'manage_options' )
			&& current_user_can( 'edit_user', $target->ID )
			&& ! self::original_user();
	}

	/**
	 * The "Switch to" link for a user.
	 *
	 * @param WP_User $target User to switch to.
	 * @return string
	 */
	public static function switch_url( WP_User $target ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					self::ARG => 'to',
					'user_id' => $target->ID,
				),
				home_url( '/' )
			),
			'aiou_switch_to_' . $target->ID
		);
	}

	/**
	 * The "Switch back" link, returning to the given page afterwards.
	 *
	 * @param string $return_to Page to return to.
	 * @return string
	 */
	private static function switch_back_url( string $return_to = '' ): string {

		$args = array( self::ARG => 'back' );

		if ( '' !== $return_to ) {
			$args['redirect_to'] = rawurlencode( $return_to );
		}

		return wp_nonce_url( add_query_arg( $args, home_url( '/' ) ), 'aiou_switch_back' );
	}

	/**
	 * The administrator the current user was switched from, or null when
	 * not switched (or the way back is no longer valid).
	 *
	 * @return WP_User|null
	 */
	public static function original_user(): ?WP_User {

		if ( null !== self::$original ) {
			return self::$original ? self::$original : null;
		}

		self::$original = false;

		$data = self::read_cookie();

		if ( ! $data || ! is_user_logged_in() ) {
			return null;
		}

		list( $original_id, $secret ) = $data;

		$stored = get_user_meta( $original_id, self::META_KEY, true );

		if (
			! is_array( $stored )
			|| empty( $stored['hash'] )
			|| (int) ( $stored['target'] ?? 0 ) !== get_current_user_id()
			|| (int) ( $stored['expires'] ?? 0 ) < time()
			|| ! hash_equals( (string) $stored['hash'], self::hmac( $secret ) )
		) {
			return null;
		}

		$user = get_userdata( $original_id );

		if ( $user ) {
			self::$original = $user;
		}

		return $user ? $user : null;
	}

	/**
	 * The switch-back cookie's original user id and secret, if present.
	 *
	 * @return array{0: int, 1: string}|null
	 */
	private static function read_cookie(): ?array {

		$name = self::cookie_name();

		if ( empty( $_COOKIE[ $name ] ) ) {
			return null;
		}

		$value = sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) );

		if ( ! preg_match( '/^(\d+)\|([A-Za-z0-9]{32})$/', $value, $m ) ) {
			return null;
		}

		return array( (int) $m[1], $m[2] );
	}

	/**
	 * HMAC of a switch-back secret, keyed with the site's auth salt.
	 *
	 * @param string $secret Secret.
	 * @return string
	 */
	private static function hmac( string $secret ): string {
		return hash_hmac( 'sha256', $secret, wp_salt( 'auth' ) );
	}

	/**
	 * Set or expire the switch-back cookie.
	 *
	 * @param string $value   Cookie value ('' to expire it).
	 * @param int    $expires Expiry timestamp.
	 * @return void
	 */
	private static function set_cookie( string $value, int $expires ): void {

		if ( headers_sent() ) {
			return;
		}

		$paths = array_unique( array( COOKIEPATH, SITECOOKIEPATH ) );

		foreach ( $paths as $path ) {
			setcookie( self::cookie_name(), $value, $expires, $path, COOKIE_DOMAIN, is_ssl(), true );
		}

		if ( '' === $value ) {
			unset( $_COOKIE[ self::cookie_name() ] );
		}
	}

	/**
	 * Replace the current login with another user's.
	 *
	 * @param int $user_id User to log in as.
	 * @return void
	 */
	private static function log_in_as( int $user_id ): void {
		wp_destroy_current_session();
		wp_clear_auth_cookie();
		wp_set_current_user( $user_id );
		wp_set_auth_cookie( $user_id, false, is_ssl() );
	}

	/**
	 * Handle "Switch to" and "Switch back" links.
	 *
	 * @return void
	 */
	public function handle_request(): void {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only; each branch verifies its own nonce.
		$action = isset( $_GET[ self::ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::ARG ] ) ) : '';

		if ( 'to' === $action ) {
			$this->switch_to();
		} elseif ( 'back' === $action ) {
			$this->switch_back();
		}
	}

	/**
	 * Stop with a message (and a way back to the Users screen).
	 *
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @return never
	 */
	private function fail( string $message, int $status = 403 ) {
		wp_die(
			esc_html( $message ),
			esc_html__( 'User switching', 'all-in-one-utilities' ),
			array(
				'response'  => (int) $status,
				'back_link' => true,
			)
		);
	}

	/**
	 * Switch from the current administrator to the requested user.
	 *
	 * @return never
	 */
	private function switch_to() {

		$user_id = isset( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0;
		$nonce   = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		if ( ! is_user_logged_in() || ! wp_verify_nonce( $nonce, 'aiou_switch_to_' . $user_id ) ) {
			$this->fail( __( 'This switch link has expired. Go back and try again.', 'all-in-one-utilities' ) );
		}

		$target = get_userdata( $user_id );

		if ( ! $target ) {
			$this->fail( __( 'That user no longer exists.', 'all-in-one-utilities' ), 404 );
		}

		if ( self::original_user() ) {
			$this->fail( __( 'You are already viewing the site as another user. Switch back first.', 'all-in-one-utilities' ) );
		}

		if ( ! self::can_switch_to( $target ) ) {
			$this->fail( __( 'You are not allowed to switch to this user.', 'all-in-one-utilities' ) );
		}

		$original = wp_get_current_user();
		$secret   = wp_generate_password( 32, false );
		$expires  = time() + self::LIFETIME;

		update_user_meta(
			$original->ID,
			self::META_KEY,
			array(
				'hash'    => self::hmac( $secret ),
				'target'  => $target->ID,
				'expires' => $expires,
			)
		);

		self::set_cookie( $original->ID . '|' . $secret, $expires );
		self::log_in_as( $target->ID );

		/**
		 * Fires after an administrator switches to another user.
		 *
		 * @since 2.0.0
		 *
		 * @param int $target_id   The user switched to.
		 * @param int $original_id The administrator who switched.
		 */
		do_action( 'aiou_switched_to_user', $target->ID, $original->ID );

		$where = 'admin' === aiou_get_setting( 'users', 'user_switching', 'redirect', 'home' ) ? admin_url() : home_url( '/' );

		wp_safe_redirect( $where );
		exit;
	}

	/**
	 * Return to the administrator's own account.
	 *
	 * @return never
	 */
	private function switch_back() {

		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, 'aiou_switch_back' ) ) {
			$this->fail( __( 'This switch-back link has expired. Reload the page and try again.', 'all-in-one-utilities' ) );
		}

		$original = self::original_user();

		if ( ! $original ) {
			$this->fail( __( 'There is no account to switch back to. Log out and log in again with your own account.', 'all-in-one-utilities' ) );
		}

		$target_id = get_current_user_id();

		delete_user_meta( $original->ID, self::META_KEY );
		self::set_cookie( '', time() - YEAR_IN_SECONDS );
		self::log_in_as( $original->ID );
		self::$original = null;

		/**
		 * Fires after an administrator switches back to their own account.
		 *
		 * @since 2.0.0
		 *
		 * @param int $original_id The administrator.
		 * @param int $target_id   The user they had switched to.
		 */
		do_action( 'aiou_switched_back_user', $original->ID, $target_id );

		$fallback = add_query_arg(
			array(
				'aiou_switched_back' => $target_id,
			),
			admin_url( 'users.php' )
		);

		$return = isset( $_GET['redirect_to'] ) ? esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ) : '';
		$return = $return ? wp_validate_redirect( $return, '' ) : '';

		// Back in wp-admin, the Users screen is the natural place to land;
		// on the front end, stay on the same page to compare the two views.
		if ( '' === $return || 0 === strpos( $return, admin_url() ) ) {
			$return = $fallback;
		}

		wp_safe_redirect( $return );
		exit;
	}

	/**
	 * Logging out while switched ends the switch too, so the way back
	 * can't outlive the session it belongs to.
	 *
	 * @return void
	 */
	public function end_on_logout(): void {

		$data = self::read_cookie();

		if ( ! $data ) {
			return;
		}

		$stored = get_user_meta( $data[0], self::META_KEY, true );

		if ( is_array( $stored ) && ! empty( $stored['hash'] ) && hash_equals( (string) $stored['hash'], self::hmac( $data[1] ) ) ) {
			delete_user_meta( $data[0], self::META_KEY );
		}

		self::set_cookie( '', time() - YEAR_IN_SECONDS );
	}

	/**
	 * "Switch to" in Users → All Users.
	 *
	 * @param array<string,string> $actions Row actions.
	 * @param WP_User              $user    Row user.
	 * @return array<string,string>
	 */
	public function row_action( array $actions, WP_User $user ): array {

		if ( self::can_switch_to( $user ) ) {
			$actions['aiou_switch_to'] = sprintf(
				'<a href="%1$s" aria-label="%2$s">%3$s</a>',
				esc_url( self::switch_url( $user ) ),
				/* translators: %s: user display name */
				esc_attr( sprintf( __( 'Switch to %s', 'all-in-one-utilities' ), $user->display_name ) ),
				esc_html__( 'Switch to', 'all-in-one-utilities' )
			);
		}

		return $actions;
	}

	/**
	 * "Switch to this user" on another user's profile screen.
	 *
	 * @param WP_User $user Profile being edited.
	 * @return void
	 */
	public function profile_button( WP_User $user ): void {

		if ( ! self::can_switch_to( $user ) ) {
			return;
		}

		?>
		<h3><?php esc_html_e( 'Switch to User', 'all-in-one-utilities' ); ?></h3>
		<?php ProfileSection::source_note( __( 'Switch to User', 'all-in-one-utilities' ), 'users', 'user_switching' ); ?>
		<table class="form-table aiou-switch-user" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Log in as this user', 'all-in-one-utilities' ); ?></th>
				<td>
					<a class="button button-primary" href="<?php echo esc_url( self::switch_url( $user ) ); ?>"><?php esc_html_e( 'Switch to this user', 'all-in-one-utilities' ); ?></a>
					<p class="description"><?php esc_html_e( 'See the site exactly as they do. A bar at the bottom of every page lets you switch back.', 'all-in-one-utilities' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Current page URL, for returning to it after switching back.
	 *
	 * @return string
	 */
	private static function current_url(): string {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$home = wp_parse_url( home_url() );
		$port = isset( $home['port'] ) ? ':' . $home['port'] : '';

		// Built from the site's own host, never the request's Host header.
		return ( is_ssl() ? 'https://' : 'http://' ) . ( $home['host'] ?? '' ) . $port . $uri;
	}

	/**
	 * "Switch back to …" in the toolbar.
	 *
	 * @param \WP_Admin_Bar $bar Toolbar.
	 * @return void
	 */
	public function admin_bar_node( \WP_Admin_Bar $bar ): void {

		$original = self::original_user();

		if ( ! $original ) {
			return;
		}

		$bar->add_node(
			array(
				'id'     => 'aiou-switch-back',
				'parent' => 'top-secondary',
				/* translators: %s: administrator's display name */
				'title'  => esc_html( sprintf( __( 'Switch back to %s', 'all-in-one-utilities' ), $original->display_name ) ),
				'href'   => self::switch_back_url( is_admin() ? '' : self::current_url() ),
			)
		);
	}

	/**
	 * The "Viewing as …" bar at the bottom of every page while switched.
	 *
	 * @return void
	 */
	public function render_bar(): void {

		$original = self::original_user();

		if ( ! $original ) {
			return;
		}

		$user  = wp_get_current_user();
		$roles = array_map(
			static function ( string $role ): string {
				$names = wp_roles()->get_names();
				return isset( $names[ $role ] ) ? translate_user_role( $names[ $role ] ) : $role;
			},
			$user->roles
		);

		?>
		<div id="aiou-switch-bar" role="region" aria-label="<?php esc_attr_e( 'User switching', 'all-in-one-utilities' ); ?>">
			<?php echo get_avatar( $user->ID, 28 ); ?>
			<span class="aiou-switch-bar__text">
				<?php
				printf(
					/* translators: 1: user display name, 2: role names */
					esc_html__( 'Viewing as %1$s %2$s', 'all-in-one-utilities' ),
					'<strong>' . esc_html( $user->display_name ) . '</strong>',
					$roles ? '<span class="aiou-switch-bar__role">' . esc_html( implode( ', ', $roles ) ) . '</span>' : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal wrapper around esc_html()'d text.
				);
				?>
			</span>
			<a class="aiou-switch-bar__back" href="<?php echo esc_url( self::switch_back_url( is_admin() ? '' : self::current_url() ) ); ?>">
				<?php
				/* translators: %s: administrator's display name */
				echo esc_html( sprintf( __( 'Switch back to %s', 'all-in-one-utilities' ), $original->display_name ) );
				?>
			</a>
			<button type="button" class="aiou-switch-bar__hide" aria-label="<?php esc_attr_e( 'Hide this bar until the next page', 'all-in-one-utilities' ); ?>" onclick="this.parentNode.style.display='none'">&times;</button>
		</div>
		<style>
			#aiou-switch-bar{align-items:center;background:#111;border-radius:999px;bottom:20px;box-shadow:0 8px 30px rgba(0,0,0,.3);box-sizing:border-box;color:#fff;display:flex;font:14px/1.4 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;gap:12px;left:50%;max-width:calc(100% - 32px);padding:8px 8px 8px 10px;position:fixed;transform:translateX(-50%);z-index:999999}
			#aiou-switch-bar img{border-radius:50%;flex-shrink:0;height:28px;width:28px}
			#aiou-switch-bar .aiou-switch-bar__text{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
			#aiou-switch-bar strong{color:#fff;font-weight:600}
			#aiou-switch-bar .aiou-switch-bar__role{color:rgba(255,255,255,.65);font-size:12px;margin-left:4px}
			#aiou-switch-bar .aiou-switch-bar__back{background:#fff;border-radius:999px;color:#111;flex-shrink:0;font-weight:600;padding:6px 14px;text-decoration:none;white-space:nowrap}
			#aiou-switch-bar .aiou-switch-bar__back:hover,#aiou-switch-bar .aiou-switch-bar__back:focus{background:#e3e3e5;color:#111}
			#aiou-switch-bar .aiou-switch-bar__hide{background:none;border:0;color:rgba(255,255,255,.7);cursor:pointer;font-size:20px;line-height:1;padding:0 6px}
			#aiou-switch-bar a:focus-visible,#aiou-switch-bar button:focus-visible{outline:2px solid #fff;outline-offset:2px}
			@media (max-width:600px){#aiou-switch-bar .aiou-switch-bar__role{display:none}}
		</style>
		<?php
	}

	/**
	 * "Switched back" confirmation on the Users screen.
	 *
	 * @return void
	 */
	public function switched_back_notice(): void {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$from = isset( $_GET['aiou_switched_back'] ) ? absint( $_GET['aiou_switched_back'] ) : 0;
		$user = $from ? get_userdata( $from ) : null;

		if ( ! $user ) {
			return;
		}

		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			/* translators: %s: display name of the user switched away from */
			esc_html( sprintf( __( 'Switched back from %s to your own account.', 'all-in-one-utilities' ), $user->display_name ) )
		);
	}
}

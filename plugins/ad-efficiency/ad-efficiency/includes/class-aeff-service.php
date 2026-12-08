<?php
/**
 * The restricted user the site key runs as.
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

/**
 * Requests that carry the site key (AEFF_Connection) run as this user, never
 * as the administrator who approved the connection:
 *
 * - Its role (ROLE) holds no capability at all. The capabilities the
 *   plugin's routes need (read the leads, edit product content, edit,
 *   publish and trash pages) are granted only while one of those routes
 *   answers a request carrying the key (grant()). Outside them the user can
 *   do nothing, whatever logs it in.
 * - Even inside them it has nothing administrative: it cannot manage
 *   plugins, themes, users or options, edit files or post unfiltered HTML.
 * - Nobody logs in as it: the login form and XML-RPC refuse it, application
 *   passwords and password reset are off, it has no email address, and any
 *   other way of logging it in (a cookie, a single sign-on plugin) is turned
 *   back to nobody (no_session()).
 * - If anyone gives it another role, a capability, or adds capabilities to
 *   its role, keyed requests are refused until it is set back.
 * - It is made when an administrator approves the connection. A site
 *   connected before 1.4.1 gets it in a background task (cron) or on an
 *   administrator's next visit to wp-admin, under a lock, and is told so.
 * - Deactivating the plugin removes the role; uninstalling deletes the user
 *   and gives what it wrote to an administrator.
 */
class AEFF_Service {

	/**
	 * Role of the service user. It has no capability of its own.
	 */
	const ROLE = 'aeff_service';

	/**
	 * Version of this setup; a new one redoes it.
	 */
	const VERSION = 2;

	/**
	 * Option (per site, autoloaded): VERSION once this site is set up,
	 * -VERSION while it is not connected (nothing to set up, no role).
	 */
	const STATE_OPTION = 'aeff_service_state';

	/**
	 * Option (per site): the service user's id.
	 */
	const OPTION = 'aeff_service_user';

	/**
	 * Option (per site): the administrator who approved, kept when the key
	 * is deleted, so uninstall gives the service user's pages back to them.
	 */
	const OWNER_OPTION = 'aeff_service_owner';

	/**
	 * Option (per site): show the one-time notice about the new user.
	 */
	const NOTICE_OPTION = 'aeff_service_notice';

	/**
	 * Lock row while the user is being made.
	 */
	const LOCK_OPTION = 'aeff_service_lock';

	/**
	 * Transient after a failed attempt (no retry on every load).
	 */
	const FAILED = 'aeff_service_failed';

	/**
	 * Cron event that sets up a site connected before 1.4.1.
	 */
	const CRON = 'aeff_service_setup';

	/**
	 * User meta marking the service user.
	 */
	const META = '_aeff_service';

	/**
	 * Login of the service user (a suffix is added if a person already has it).
	 */
	const LOGIN = 'ad-efficiency';

	/**
	 * The lock token of this request, if it holds the lock.
	 *
	 * @var string
	 */
	private static $lock = '';

	/**
	 * The capabilities granted during keyed requests. Nothing administrative.
	 *
	 * @return string[]
	 */
	public static function caps() {
		return array(
			AEFF_Leads::CAPABILITY,
			// Product content (WooCommerce's product capabilities).
			'edit_products',
			'edit_others_products',
			'edit_published_products',
			'edit_private_products',
			// Pages Ad-Efficiency makes and changes (only those: AEFF_Pages).
			'edit_pages',
			'edit_others_pages',
			'edit_published_pages',
			'edit_private_pages',
			'publish_pages',
			'delete_pages',
			'delete_others_pages',
		);
	}

	/**
	 * Hook in.
	 */
	public static function hook() {
		add_filter( 'user_has_cap', array( __CLASS__, 'grant' ), PHP_INT_MAX, 4 );
		add_filter( 'authenticate', array( __CLASS__, 'no_login' ), PHP_INT_MAX, 1 );
		add_filter( 'determine_current_user', array( __CLASS__, 'no_session' ), PHP_INT_MAX, 1 );
		add_filter( 'wp_is_application_passwords_available_for_user', array( __CLASS__, 'no_app_passwords' ), PHP_INT_MAX, 2 );
		add_filter( 'allow_password_reset', array( __CLASS__, 'no_reset' ), PHP_INT_MAX, 2 );
		add_action( self::CRON, array( __CLASS__, 'run_setup' ) );
		add_action( 'admin_init', array( __CLASS__, 'admin_setup' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	/**
	 * Whether a user is a service user (on any site).
	 *
	 * @param mixed $user User or id.
	 * @return bool
	 */
	public static function is_service( $user ) {
		$id = $user instanceof WP_User ? (int) $user->ID : absint( $user );
		return $id > 0 && '1' === (string) get_user_meta( $id, self::META, true );
	}

	/**
	 * The service user's capabilities: only during a keyed request, and only
	 * for the service user that request runs as. At any other time it has
	 * none (its role has none).
	 *
	 * @param mixed $allcaps Capabilities the user has.
	 * @param mixed $caps    Capabilities asked for.
	 * @param mixed $args    Arguments.
	 * @param mixed $user    User.
	 * @return mixed
	 */
	public static function grant( $allcaps, $caps = array(), $args = array(), $user = null ) {
		unset( $caps, $args );
		if ( ! $user instanceof WP_User || ! is_array( $allcaps ) || ! self::is_service( $user ) ) {
			return $allcaps;
		}
		$out = array();
		if ( AEFF_Connection::keyed_request() && get_current_user_id() === (int) $user->ID ) {
			$out = array_fill_keys( self::caps(), true );
		}
		// Whatever else was given to the user or its role counts for nothing.
		return $out;
	}

	/**
	 * Nobody logs in as the service user, whatever the password.
	 *
	 * @param mixed $user Result so far.
	 * @return mixed
	 */
	public static function no_login( $user ) {
		if ( $user instanceof WP_User && self::is_service( $user ) ) {
			return new WP_Error( 'aeff_service', __( 'This account is used only by the Ad-Efficiency plugin and cannot log in.', 'ad-efficiency' ) );
		}
		return $user;
	}

	/**
	 * No session as the service user, however it was made (a cookie, another
	 * plugin). The site key sets its user directly (wp_set_current_user),
	 * which does not pass here.
	 *
	 * @param mixed $user_id User id so far.
	 * @return mixed
	 */
	public static function no_session( $user_id ) {
		return is_numeric( $user_id ) && self::is_service( (int) $user_id ) ? 0 : $user_id;
	}

	/**
	 * No application passwords for the service user.
	 *
	 * @param mixed $available Whether they are available.
	 * @param mixed $user      User.
	 * @return mixed
	 */
	public static function no_app_passwords( $available, $user = null ) {
		return self::is_service( $user ) ? false : $available;
	}

	/**
	 * No password reset for the service user.
	 *
	 * @param mixed $allow   Whether it is allowed.
	 * @param mixed $user_id User id.
	 * @return mixed
	 */
	public static function no_reset( $allow, $user_id = 0 ) {
		return self::is_service( $user_id ) ? false : $allow;
	}

	/**
	 * Make sure the role exists on this site, with no capability.
	 */
	public static function ensure_role() {
		$role = get_role( self::ROLE );
		if ( $role && array() === array_filter( (array) $role->capabilities ) ) {
			return;
		}
		remove_role( self::ROLE );
		add_role( self::ROLE, 'Ad-Efficiency (service)', array() );
	}

	/**
	 * Deactivation: remove the role on this site, and the state, so the
	 * setup is checked again on the next activation.
	 */
	public static function remove_role() {
		remove_role( self::ROLE );
		delete_option( self::STATE_OPTION );
		wp_clear_scheduled_hook( self::CRON );
	}

	/**
	 * The service user of this site, if it exists and is still exactly what
	 * the plugin made: a member of this site with only ROLE, no capability
	 * given directly, its role still empty, not a super admin. Null otherwise.
	 *
	 * @return WP_User|null
	 */
	public static function user() {
		$id   = (int) get_option( self::OPTION );
		$user = $id > 0 ? get_userdata( $id ) : false;
		if ( ! $user instanceof WP_User || ! self::is_service( $user ) ) {
			return null;
		}
		if ( is_multisite() && ( ! is_user_member_of_blog( $user->ID ) || is_super_admin( $user->ID ) ) ) {
			return null;
		}
		return self::intact( $user ) ? $user : null;
	}

	/**
	 * Whether this site's setup is done (the current VERSION, the role there).
	 *
	 * @return bool
	 */
	public static function ready() {
		return self::VERSION === (int) get_option( self::STATE_OPTION ) && (bool) get_role( self::ROLE );
	}

	/**
	 * The user a valid key runs as. A site still on its 1.4.0 setup is set up
	 * right here, in the request the key already authenticated (Ad-Efficiency's
	 * own, never an anonymous visitor's), so the key keeps working without
	 * waiting for cron. Null when it cannot be (the caller answers 503 while
	 * setup is not done, 401 when the user was changed).
	 *
	 * @param int $owner The administrator who approved (recorded).
	 * @return WP_User|null
	 */
	public static function for_key( $owner = 0 ) {
		$user = self::user();
		if ( $user || self::ready() ) {
			return $user;
		}
		return self::ensure_user( (int) get_option( self::OWNER_OPTION ) > 0 ? 0 : (int) $owner );
	}

	/**
	 * Whether the user has only the empty service role and nothing else.
	 *
	 * @param WP_User $user User.
	 * @return bool
	 */
	private static function intact( WP_User $user ) {
		$role = get_role( self::ROLE );
		if ( ! $role || array() !== array_filter( (array) $role->capabilities ) ) {
			return false;
		}
		if ( array( self::ROLE ) !== array_values( (array) $user->roles ) ) {
			return false;
		}
		foreach ( (array) $user->caps as $cap => $granted ) {
			if ( self::ROLE !== $cap && $granted ) {
				return false;   // A capability given to the user directly.
			}
		}
		return true;
	}

	/**
	 * Take the lock for making the user, atomically (one row in the options
	 * table; a lock older than a minute is taken over).
	 *
	 * @return bool
	 */
	private static function lock() {
		global $wpdb;
		$token = time() . ':' . wp_generate_password( 20, false );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One atomic lock row.
		$taken = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::LOCK_OPTION, $token ) );
		if ( 1 !== $taken ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
			$old   = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION ) );
			$since = (int) strtok( $old, ':' );
			if ( '' === $old || ( $since && time() - $since <= 60 ) ) {
				return false;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
			$taken = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $token, self::LOCK_OPTION, $old ) );
			if ( 1 !== $taken ) {
				return false;
			}
		}
		self::$lock = $token;
		return true;
	}

	/**
	 * Release the lock, if it is still this request's.
	 */
	private static function unlock() {
		global $wpdb;
		if ( '' === self::$lock ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As in lock().
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK_OPTION, self::$lock ) );
		self::$lock = '';
	}

	/**
	 * The service user of this site, made or repaired as needed, under the
	 * lock. Null if it cannot be made now.
	 *
	 * @param int $owner The administrator approving (0: keep the one recorded).
	 * @return WP_User|null
	 */
	public static function ensure_user( $owner = 0 ) {
		if ( (int) $owner > 0 ) {
			update_option( self::OWNER_OPTION, (int) $owner, false );
		}
		if ( ! self::lock() ) {
			return null;
		}
		try {
			return self::make_user();
		} finally {
			self::unlock();
		}
	}

	/**
	 * Make or repair the user (the lock is held).
	 *
	 * @return WP_User|null
	 */
	private static function make_user() {
		self::ensure_role();
		$id = (int) get_option( self::OPTION );
		if ( $id <= 0 || ! self::is_service( $id ) ) {
			// The option was lost: this site's service user again, never a second one.
			$found = self::all_ids();
			$id    = $found ? (int) $found[0] : 0;
		}
		$user = $id > 0 ? get_userdata( $id ) : false;
		if ( $user instanceof WP_User ) {
			if ( is_multisite() && ! is_user_member_of_blog( $user->ID ) ) {
				add_user_to_blog( get_current_blog_id(), $user->ID, self::ROLE );
			}
			// Back to exactly the empty service role, nothing given directly.
			$user = new WP_User( $user->ID );
			$user->remove_all_caps();
			$user->set_role( self::ROLE );
		} else {
			$login = self::LOGIN;
			if ( username_exists( $login ) ) {
				$login = self::LOGIN . '-' . strtolower( wp_generate_password( 6, false, false ) );
			}
			$new = wp_insert_user(
				array(
					'user_login'   => $login,
					'user_pass'    => wp_generate_password( 64, true, true ),
					'user_email'   => '',
					'display_name' => 'Ad-Efficiency',
					'nickname'     => 'Ad-Efficiency',
					'description'  => 'Used only by the Ad-Efficiency plugin for the changes approved in Ad-Efficiency. It cannot log in and has no capability outside the plugin\'s own routes.',
					'role'         => self::ROLE,
				)
			);
			if ( is_wp_error( $new ) || ! $new ) {
				set_transient( self::FAILED, 1, HOUR_IN_SECONDS );
				return null;
			}
			update_user_meta( (int) $new, self::META, '1' );
			update_option( self::NOTICE_OPTION, 1, false );
			$id = (int) $new;
		}
		update_option( self::OPTION, $id, false );
		delete_transient( self::FAILED );
		$user = new WP_User( $id );
		if ( ! self::intact( $user ) ) {
			// Something else changed the user as it was set up: no retry on every load.
			set_transient( self::FAILED, 1, HOUR_IN_SECONDS );
			return null;
		}
		update_option( self::STATE_OPTION, self::VERSION, true );
		return $user;
	}

	/**
	 * Ids of this site's service users (normally one).
	 *
	 * @return int[]
	 */
	public static function all_ids() {
		return array_map(
			'intval',
			get_users(
				array(
					'meta_key'   => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Rare: setup and uninstall only.
					'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
					'fields'     => 'ID',
					'orderby'    => 'ID',
					'number'     => 20,
				)
			)
		);
	}

	/**
	 * On every load (one autoloaded option): a site connected before 1.4.1
	 * gets its service user in a background task, never in a visitor's
	 * request. A site not connected needs nothing.
	 */
	public static function maybe_upgrade() {
		if ( self::ready() || -self::VERSION === (int) get_option( self::STATE_OPTION ) ) {
			return;   // Set up, or not connected (approving sets it up).
		}
		if ( null === AEFF_Connection::get() ) {
			update_option( self::STATE_OPTION, -self::VERSION, true );
			return;
		}
		if ( ! get_transient( self::FAILED ) && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time(), self::CRON );
		}
	}

	/**
	 * The background task: set up a connected site.
	 */
	public static function run_setup() {
		$c = AEFF_Connection::get();
		if ( null !== $c && ! self::ready() ) {
			self::ensure_user( (int) get_option( self::OWNER_OPTION ) > 0 ? 0 : (int) $c['user_id'] );
		}
	}

	/**
	 * An administrator in wp-admin: the same, if the task has not run yet.
	 */
	public static function admin_setup() {
		if ( self::ready() || get_transient( self::FAILED ) || ! current_user_can( AEFF_Leads::capability() ) ) {
			return;
		}
		self::run_setup();
	}

	/**
	 * One notice after the user is made, and one while it cannot be made.
	 */
	public static function notice() {
		if ( ! current_user_can( AEFF_Leads::capability() ) ) {
			return;
		}
		if ( get_transient( self::FAILED ) && null !== AEFF_Connection::get() ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Ad-Efficiency could not add its restricted user to this site, so Ad-Efficiency cannot reach the site. Connect the site again from Ad-Efficiency, or check whether a security plugin blocks new users.', 'ad-efficiency' ) . '</p></div>';
			return;
		}
		if ( get_option( self::NOTICE_OPTION ) ) {
			delete_option( self::NOTICE_OPTION );
			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html__( 'Ad-Efficiency now reaches this site as a restricted user named Ad-Efficiency (in Users), never as an administrator. It cannot log in and can only do what you approve in Ad-Efficiency: read the plugin\'s leads and, if you turned them on, change product content and its own pages.', 'ad-efficiency' ) . '</p></div>';
		}
	}
}

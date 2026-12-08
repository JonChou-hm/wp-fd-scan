<?php
/**
 * The WordPress user that a connection's WooCommerce key acts as.
 *
 * @package Solution25\AiConnector
 */

namespace Solution25\AiConnector;

defined( 'ABSPATH' ) || exit;

/**
 * One user and one role per connection.
 *
 * WooCommerce checks the capabilities of the key's user on every REST
 * request. The role stays empty in the database: the capabilities of what
 * was granted (Permissions::key_capabilities()) are added on each check by
 * grant_capabilities(), so they exist only while this plugin runs. However
 * the plugin stops (deactivated, its folder removed, paused after an error),
 * the key user has no capabilities and the key can do nothing.
 *
 * The user cannot sign in: its password is random and never shown, it has no
 * e-mail address, and sign-in, password reset and application passwords are
 * refused for it.
 */
final class Key_User {

	/**
	 * User meta that marks a key user; its value is the user's role.
	 */
	public const META = 's25_aic_key_user';

	/**
	 * User meta with the permission keys the connection was granted.
	 */
	private const GRANT_META = 's25_aic_key_grant';

	/**
	 * User meta set by revoke(). It is never cleared: a revoked key user gets
	 * no capabilities and no new grant, whatever runs at the same time.
	 */
	public const REVOKED_META = 's25_aic_key_revoked';

	/**
	 * Start of the user meta that records the key_id of every key created for
	 * a key user, followed by the site id, because each site has its own key
	 * table. Api_Keys::create() writes it in the key's own transaction.
	 */
	private const KEYS_META_PREFIX = 's25_aic_key_ids_';

	/**
	 * How often revoke() tries to lock a user's row after a lock wait timed out.
	 */
	private const LOCK_ATTEMPTS = 3;

	private const ROLE_PREFIX = 's25_aic_key_';

	private const LOGIN_PREFIX = 's25-ai-connector-';

	private const SUFFIX_BYTES = 6;

	private const PASSWORD_LENGTH = 64;

	/**
	 * Gives key users the capabilities of their grant, and refuses every way
	 * of signing in as one.
	 */
	public static function register(): void {
		add_filter( 'user_has_cap', array( self::class, 'grant_capabilities' ), 100, 4 );
		add_filter( 'wp_authenticate_user', array( self::class, 'refuse_sign_in' ), 100 );
		add_filter( 'allow_password_reset', array( self::class, 'refuse_password_reset' ), 100, 2 );
		add_filter( 'wp_is_application_passwords_available_for_user', array( self::class, 'refuse_application_passwords' ), 100, 2 );
	}

	/**
	 * Creates the user, its empty role and its grant.
	 *
	 * @param string       $client_name Name of the AI assistant.
	 * @param list<string> $permissions Granted keys.
	 * @return int|null User id, or null when WordPress refused.
	 */
	public static function create( string $client_name, array $permissions ): ?int {
		$suffix = bin2hex( random_bytes( self::SUFFIX_BYTES ) );
		$role   = self::ROLE_PREFIX . $suffix;
		$name   = sprintf(
			/* translators: %s: name of the AI assistant, such as Claude */
			__( '%s (solution25 AI Connector)', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
			$client_name
		);

		if ( null === add_role( $role, $name, array() ) ) {
			return null;
		}

		$user_id = wp_insert_user(
			array(
				'user_login'           => self::LOGIN_PREFIX . $suffix,
				'user_pass'            => wp_generate_password( self::PASSWORD_LENGTH, true, true ),
				'user_email'           => '',
				'display_name'         => $name,
				'nickname'             => $name,
				'role'                 => $role,
				'show_admin_bar_front' => 'false',
				'meta_input'           => array(
					self::META       => $role,
					self::GRANT_META => $permissions,
				),
			)
		);
		if ( is_wp_error( $user_id ) ) {
			remove_role( $role );
			return null;
		}

		// Without its marker the user is no key user, and without its grant
		// it may do nothing: either way, the connection could not work.
		if ( self::role_of( $user_id ) !== $role || self::granted( $user_id ) !== $permissions ) {
			if ( is_multisite() ) {
				if ( ! function_exists( 'wpmu_delete_user' ) ) {
					require_once ABSPATH . 'wp-admin/includes/ms.php';
				}
				wpmu_delete_user( $user_id );
			} else {
				if ( ! function_exists( 'wp_delete_user' ) ) {
					require_once ABSPATH . 'wp-admin/includes/user.php';
				}
				wp_delete_user( $user_id );
			}
			remove_role( $role );
			return null;
		}

		return (int) $user_id;
	}

	/**
	 * Sets what the key user may do: the capabilities of the granted keys.
	 * Also empties a role that still holds capabilities in the database.
	 *
	 * @param int          $user_id     Key user.
	 * @param list<string> $permissions Granted keys.
	 */
	public static function grant( int $user_id, array $permissions ): bool {
		$role = self::role_of( $user_id );
		if ( '' === $role || self::is_revoked( $user_id ) ) {
			return false;
		}

		$object = get_role( $role );
		if ( null === $object ) {
			if ( null === add_role( $role, $role, array() ) ) {
				return false;
			}
			( new \WP_User( $user_id ) )->set_role( $role );
		} else {
			foreach ( array_keys( $object->capabilities ) as $capability ) {
				$object->remove_cap( $capability );
			}
		}

		update_user_meta( $user_id, self::GRANT_META, $permissions );

		return self::granted( $user_id ) === $permissions;
	}

	/**
	 * The capabilities of a key user: exactly those of its grant, whatever
	 * its role or anything else gave it, and none on another site of a
	 * Multisite network. Other users are left alone.
	 *
	 * @param array<string, bool>|mixed $allcaps Capabilities the user has.
	 * @param array<mixed>              $caps    Capabilities being checked.
	 * @param array<mixed>              $args    Arguments of the check.
	 * @param \WP_User|mixed            $user    User being checked.
	 * @return array<string, bool>|mixed
	 */
	public static function grant_capabilities( $allcaps, $caps, $args, $user ) {
		if ( ! $user instanceof \WP_User || ! self::is_key_user( $user->ID ) ) {
			return $allcaps;
		}

		if ( ! self::may_act_here( $user ) ) {
			return array();
		}

		return self::capability_map( self::granted( $user->ID ) );
	}

	/**
	 * Whether a key user's grant applies on the current site. User meta is
	 * shared by a Multisite network, but the grant is for the one site whose
	 * key role the user holds: what roles a user holds is stored per site.
	 *
	 * @param \WP_User $user Key user, as loaded for the current site.
	 */
	private static function may_act_here( \WP_User $user ): bool {
		return ! self::is_revoked( $user->ID )
			&& ( ! is_multisite() || is_user_member_of_blog( $user->ID ) )
			&& ! empty( $user->caps[ self::role_of( $user->ID ) ] );
	}

	/**
	 * Deletes a key user and its role, on Multisite from the whole network.
	 * Anything the user created, such as uploaded product images, goes to
	 * $reassign_to.
	 *
	 * Does nothing for a user that is not a key user.
	 *
	 * @param int $user_id     Key user.
	 * @param int $reassign_to User who gets the key user's content.
	 */
	public static function delete( int $user_id, int $reassign_to ): void {
		$role = self::role_of( $user_id );
		if ( '' === $role ) {
			return;
		}

		// Without anyone to take its content, WordPress would delete it, such as
		// the product images the assistant uploaded. The user then stays, without
		// a grant, so it can do nothing.
		$heir = self::heir( $reassign_to, $user_id );
		if ( null === $heir ) {
			self::revoke( $user_id );
			return;
		}

		if ( ! function_exists( 'wp_delete_user' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}
		wp_delete_user( $user_id, $heir );
		remove_role( $role );

		// On Multisite, wp_delete_user() only removes the user from this site.
		if ( is_multisite() && array() === get_blogs_of_user( $user_id, true ) ) {
			if ( ! function_exists( 'wpmu_delete_user' ) ) {
				require_once ABSPATH . 'wp-admin/includes/ms.php';
			}
			wpmu_delete_user( $user_id );
		}
	}

	/**
	 * Takes a key user's grant away for good but keeps the user, for a key
	 * that could not be deleted: the key keeps pointing at an existing user
	 * that can do nothing, until a later Disconnect deletes both. A grant
	 * written at the same time, or later, gives it nothing.
	 *
	 * @param int $user_id Key user.
	 * @return bool Whether the user is now revoked or without a grant.
	 */
	public static function revoke( int $user_id ): bool {
		global $wpdb;

		if ( ! self::is_key_user( $user_id ) ) {
			return true;
		}

		// Holds the user's row like Api_Keys::create(): a key created at the
		// same time is either recorded before this revoke or refused after it.
		$suppressed = $wpdb->suppress_errors( true );
		self::lock_row( $user_id );
		update_user_meta( $user_id, self::REVOKED_META, 1 );
		delete_user_meta( $user_id, self::GRANT_META );
		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A row lock, not data.
		$wpdb->suppress_errors( $suppressed );
		wp_cache_delete( $user_id, 'user_meta' );

		return self::is_revoked( $user_id ) || array() === self::granted( $user_id );
	}

	/**
	 * Starts a transaction holding a user's row. A lock wait that times out is
	 * tried again; after the last try, or on a database without row locks, the
	 * transaction goes on without the lock, because revoking must not wait.
	 *
	 * @param int $user_id User.
	 */
	private static function lock_row( int $user_id ): void {
		global $wpdb;

		for ( $attempt = 1; $attempt <= self::LOCK_ATTEMPTS; $attempt++ ) {
			$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A row lock, not data.
			$locked = $wpdb->get_var( $wpdb->prepare( 'SELECT ID FROM %i WHERE ID = %d FOR UPDATE', $wpdb->users, $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A row lock, not data.
			$waited = str_contains( $wpdb->last_error, 'Lock wait timeout' ) || str_contains( $wpdb->last_error, 'Deadlock' );
			if ( null !== $locked || ! $waited || self::LOCK_ATTEMPTS === $attempt ) {
				return;
			}
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A row lock, not data.
		}
	}

	/**
	 * Records a key's key_id on its key user for the current site, inside the
	 * transaction of Api_Keys::create(). A plain insert, so no other code runs
	 * while that transaction is open.
	 *
	 * @param int $user_id Key user.
	 * @param int $key_id  Key.
	 */
	public static function record_key( int $user_id, int $key_id ): bool {
		global $wpdb;

		return 1 === $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Inside the key's transaction; the cache is cleared after it.
			$wpdb->usermeta,
			array(
				'user_id'    => $user_id,
				'meta_key'   => self::keys_meta(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- A write, not a query.
				'meta_value' => (string) $key_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- A write, not a query.
			),
			array( '%d', '%s', '%s' )
		);
	}

	/**
	 * The user meta that records a key user's keys on the current site.
	 */
	public static function keys_meta(): string {
		return self::KEYS_META_PREFIX . get_current_blog_id();
	}

	/**
	 * Deletes, by key_id, every key recorded for a key user on the current
	 * site. The user is revoked first, so no key can be added meanwhile.
	 *
	 * @param int $user_id Key user.
	 * @return bool Whether every recorded key is gone; if not, the user must stay.
	 */
	private static function delete_recorded_keys( int $user_id ): bool {
		$gone = self::revoke( $user_id );
		foreach ( (array) get_user_meta( $user_id, self::keys_meta(), false ) as $key_id ) {
			$gone = Api_Keys::delete( (int) $key_id ) && $gone;
		}

		return $gone;
	}

	/**
	 * Whether revoke() ran for a key user.
	 *
	 * @param int $user_id Key user.
	 */
	private static function is_revoked( int $user_id ): bool {
		return '' !== (string) get_user_meta( $user_id, self::REVOKED_META, true );
	}

	/**
	 * Deletes every key user and key role, also ones left by a failed step,
	 * except the users in $keep and their roles.
	 *
	 * @param int       $reassign_to User who gets the key users' content.
	 * @param list<int> $keep        Key users whose key could not be deleted.
	 */
	public static function delete_all( int $reassign_to, array $keep = array() ): void {
		$users = get_users(
			array(
				'meta_key' => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Runs only on uninstall.
				'fields'   => 'ID',
			)
		);

		foreach ( $users as $user_id ) {
			if ( in_array( (int) $user_id, $keep, true ) ) {
				continue;
			}
			// A user whose key could not be deleted stays, revoked, like $keep.
			if ( self::delete_recorded_keys( (int) $user_id ) ) {
				self::delete( (int) $user_id, $reassign_to );
			} else {
				$keep[] = (int) $user_id;
			}
		}

		$kept_roles = array_map( array( self::class, 'role_of' ), $keep );

		foreach ( array_keys( wp_roles()->roles ) as $role ) {
			if ( str_starts_with( (string) $role, self::ROLE_PREFIX ) && ! in_array( $role, $kept_roles, true ) ) {
				remove_role( $role );
			}
		}
	}

	/**
	 * Deletes the key users of a Multisite network that belong to no site,
	 * such as one removed from its site by hand, which delete_all() cannot
	 * see. Runs once, after every site's delete_all().
	 *
	 * @param list<int> $keep Key users kept on any site.
	 */
	public static function delete_unattached( array $keep ): void {
		if ( ! is_multisite() ) {
			return;
		}

		$users = get_users(
			array(
				'blog_id'  => 0,
				'meta_key' => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Runs only on uninstall.
				'fields'   => 'ID',
			)
		);
		foreach ( $users as $user_id ) {
			if ( ! in_array( (int) $user_id, $keep, true ) && array() === get_blogs_of_user( (int) $user_id, true ) ) {
				$gone = true;
				foreach ( array_keys( (array) get_user_meta( (int) $user_id ) ) as $meta_key ) {
					if ( str_starts_with( (string) $meta_key, self::KEYS_META_PREFIX ) ) {
						switch_to_blog( (int) substr( (string) $meta_key, strlen( self::KEYS_META_PREFIX ) ) );
						$gone = self::delete_recorded_keys( (int) $user_id ) && $gone;
						restore_current_blog();
					}
				}
				if ( ! $gone ) {
					continue;
				}
				if ( ! function_exists( 'wpmu_delete_user' ) ) {
					require_once ABSPATH . 'wp-admin/includes/ms.php';
				}
				wpmu_delete_user( (int) $user_id );
			}
		}
	}

	/**
	 * Whether a key user was granted a permission key, such as review.editor.
	 *
	 * @param int    $user_id    Key user.
	 * @param string $permission Permission key.
	 */
	public static function has_grant( int $user_id, string $permission ): bool {
		$user = get_userdata( $user_id );

		return $user instanceof \WP_User && self::is_key_user( $user_id ) && self::may_act_here( $user ) && in_array( $permission, self::granted( $user_id ), true );
	}

	/**
	 * Whether a user is the user of a connection's key.
	 *
	 * @param int $user_id User.
	 */
	public static function is_key_user( int $user_id ): bool {
		return '' !== self::role_of( $user_id );
	}

	/**
	 * Refuses sign-in with a key user's name and password.
	 *
	 * @param \WP_User|\WP_Error $user User found for the name and password.
	 * @return \WP_User|\WP_Error
	 */
	public static function refuse_sign_in( $user ) {
		if ( $user instanceof \WP_User && self::is_key_user( $user->ID ) ) {
			return new \WP_Error( 's25_aic_key_user', __( 'This user belongs to an AI connection and cannot sign in.', 'solution25-mcp-connector-for-claude-and-woocommerce' ) );
		}

		return $user;
	}

	/**
	 * Refuses password reset for key users.
	 *
	 * @param bool|\WP_Error $allow   Whether a reset is allowed.
	 * @param int            $user_id User.
	 * @return bool|\WP_Error
	 */
	public static function refuse_password_reset( $allow, $user_id ) {
		return self::is_key_user( (int) $user_id ) ? false : $allow;
	}

	/**
	 * Refuses application passwords for key users.
	 *
	 * @param bool           $available Whether they are available.
	 * @param \WP_User|mixed $user      User.
	 */
	public static function refuse_application_passwords( $available, $user ): bool {
		return $user instanceof \WP_User && self::is_key_user( $user->ID ) ? false : (bool) $available;
	}

	/**
	 * The role of a key user, or an empty string for any other user.
	 *
	 * @param int $user_id User.
	 */
	private static function role_of( int $user_id ): string {
		if ( $user_id <= 0 ) {
			return '';
		}

		$role = (string) get_user_meta( $user_id, self::META, true );

		return str_starts_with( $role, self::ROLE_PREFIX ) ? $role : '';
	}

	/**
	 * The permission keys a key user was granted.
	 *
	 * @param int $user_id Key user.
	 * @return list<string>
	 */
	private static function granted( int $user_id ): array {
		$granted = get_user_meta( $user_id, self::GRANT_META, true );

		return is_array( $granted ) ? array_values( array_filter( $granted, 'is_string' ) ) : array();
	}

	/**
	 * Capabilities as WordPress lists them for a user.
	 *
	 * @param list<string> $permissions Granted keys.
	 * @return array<string, bool>
	 */
	private static function capability_map( array $permissions ): array {
		return array_fill_keys( Permissions::key_capabilities( $permissions ), true );
	}

	/**
	 * Who gets a deleted key user's content: the given user if it is an
	 * administrator, or else the first administrator, or on Multisite the
	 * first network administrator.
	 *
	 * @param int $reassign_to Preferred user.
	 * @param int $user_id     Key user being deleted.
	 */
	private static function heir( int $reassign_to, int $user_id ): ?int {
		$preferred = $reassign_to > 0 && $reassign_to !== $user_id ? get_userdata( $reassign_to ) : false;
		if ( false !== $preferred && ! self::is_key_user( $reassign_to ) && ( in_array( 'administrator', (array) $preferred->roles, true ) || ( is_multisite() && is_super_admin( $reassign_to ) ) ) ) {
			return $reassign_to;
		}

		$admins = get_users(
			array(
				'role'    => 'administrator',
				'number'  => 1,
				'orderby' => 'ID',
				'fields'  => 'ID',
			)
		);

		if ( array() !== $admins ) {
			return (int) $admins[0];
		}

		foreach ( is_multisite() ? get_super_admins() : array() as $login ) {
			$super_admin = get_user_by( 'login', $login );
			if ( false !== $super_admin ) {
				return $super_admin->ID;
			}
		}

		return null;
	}
}

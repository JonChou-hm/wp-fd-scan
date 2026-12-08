<?php
/**
 * The AI assistants connected to this shop.
 *
 * @package Solution25\AiConnector
 */

namespace Solution25\AiConnector;

defined( 'ABSPATH' ) || exit;

/**
 * Stored in one option that is not autoloaded.
 *
 * Each connection holds the gateway's connection id, its secret (encrypted
 * with Secret_Box), the id of the WooCommerce key and of the key user it acts
 * as, and what was granted. user_id is the person who approved or last
 * changed it. disconnecting is set when Disconnect could not delete the key;
 * such a connection only waits for Disconnect again. The WooCommerce consumer
 * key and secret are not stored here.
 *
 * @phpstan-type Connection array{
 *   connection_id: string,
 *   secret: string,
 *   key_id: int,
 *   client_name: string,
 *   verified_client: string,
 *   permissions: list<string>,
 *   access_level: string,
 *   user_id: int,
 *   key_user_id: int,
 *   connected_at: int,
 *   disconnecting: bool
 * }
 */
final class Connections {

	public const OPTION = 's25_aic_connections';

	/**
	 * Option that uninstall sets on a site before it waits for the lock. While
	 * it exists, no key is created there (Api_Keys::create()) and an approval
	 * still running undoes itself. It outlives uninstall on purpose, because a
	 * request started before the plugin was deleted can still be running;
	 * activating the plugin again removes it (clear_uninstalled()).
	 */
	public const UNINSTALLED_OPTION = 's25_aic_uninstalled';

	/**
	 * How often mark_uninstalled() tries to write the mark.
	 */
	private const MARK_ATTEMPTS = 3;

	/**
	 * Connection ids as the gateway issues them.
	 */
	public const ID_PATTERN = '/^[A-Za-z0-9-]{1,64}$/';

	/**
	 * How many locked() calls of this request are running.
	 *
	 * @var int
	 */
	private static $depth = 0;

	/**
	 * Whether the outermost locked() call holds a MySQL lock to release.
	 *
	 * @var bool
	 */
	private static $holds_lock = false;

	/**
	 * Whether still_locked() found the lock gone with a lost database session.
	 *
	 * @var bool
	 */
	private static $lost_lock = false;

	/**
	 * Whether the last lock attempt found a database without named locks.
	 *
	 * @var bool
	 */
	private static $no_named_locks = false;

	/**
	 * Purpose for locked(): a change that can grant access needs the lock.
	 */
	public const GRANTING = 'granting';

	/**
	 * A change that only takes access away (Disconnect) also runs on a
	 * database without named locks; revoke and the disconnecting mark are
	 * sticky, so no interleaving can undo it.
	 */
	public const REMOVING = 'removing';

	/**
	 * Uninstall only takes access away and must finish: it also runs after
	 * its wait, when another request still holds the lock.
	 */
	public const UNINSTALLING = 'uninstalling';

	/**
	 * Runs $work under the one lock that every change to the connector's
	 * state takes: this option, key users with their grants and roles, and
	 * the keys. There is one lock per site, so no two requests interleave such
	 * changes. save() and remove() rely on their caller holding it.
	 *
	 * - It is a MySQL named lock (GET_LOCK), released when the outermost call
	 *   ends. Nested calls in one request just run.
	 * - After the lock is taken, this option and the roles are read fresh, not
	 *   from what this request loaded before.
	 * - Granting access never runs without the lock. On a database without
	 *   named locks (GET_LOCK answers NULL, as on SQLite), only changes that
	 *   take access away run; has_named_locks() then says why the others were
	 *   refused. Lock queries never print database errors.
	 * - A MySQL lock lives with its database session. With persistent
	 *   connections, a request that dies holding it keeps it until that
	 *   session closes. Until then, changes are refused, never let through.
	 *
	 * @template T
	 * @param int          $wait_seconds How long to wait for another request's lock.
	 * @param callable():T $work         The change.
	 * @param string       $purpose      GRANTING, REMOVING or UNINSTALLING.
	 * @return T|null Null when $work did not run.
	 */
	public static function locked( int $wait_seconds, callable $work, string $purpose = self::GRANTING ) {
		if ( 0 === self::$depth ) {
			self::$lost_lock      = false;
			$state                = self::acquire( $wait_seconds );
			self::$no_named_locks = 'none' === $state;
			$runs                 = 'taken' === $state
				|| ( 'none' === $state && self::GRANTING !== $purpose )
				|| self::UNINSTALLING === $purpose;
			if ( ! $runs ) {
				return null;
			}

			self::refresh();
		}

		++self::$depth;
		try {
			return $work();
		} finally {
			--self::$depth;
			if ( 0 === self::$depth && self::$holds_lock ) {
				self::release();
			}
		}
	}

	/**
	 * All connections, newest first.
	 *
	 * @return array<string, Connection>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			return array();
		}

		$connections = array();
		foreach ( $stored as $id => $connection ) {
			if ( is_string( $id ) && is_array( $connection ) && 1 === preg_match( self::ID_PATTERN, $id ) ) {
				$connections[ $id ] = self::normalize( $id, $connection );
			}
		}
		uasort( $connections, static fn ( array $a, array $b ): int => $b['connected_at'] <=> $a['connected_at'] );

		return $connections;
	}

	/**
	 * One connection.
	 *
	 * @param string $connection_id Gateway connection id.
	 * @return Connection|null
	 */
	public static function find( string $connection_id ): ?array {
		return self::all()[ $connection_id ] ?? null;
	}

	/**
	 * Adds or replaces a connection. The caller holds locked(), so the read
	 * and the write cannot interleave with another request's.
	 *
	 * @param Connection $connection Connection.
	 * @return bool Whether the connection is stored as given.
	 */
	public static function save( array $connection ): bool {
		self::forget_cached();
		$connections = self::all();
		$id          = $connection['connection_id'];

		// A disconnecting mark is never taken back, not even by a stale copy.
		if ( isset( $connections[ $id ] ) && $connections[ $id ]['disconnecting'] ) {
			$connection['disconnecting'] = true;
		}

		$connections[ $id ] = $connection;
		if ( update_option( self::OPTION, $connections, false ) ) {
			return true;
		}

		// update_option() also returns false when nothing changed: read back.
		self::forget_cached();

		return get_option( self::OPTION ) === $connections;
	}

	/**
	 * Forgets a connection. The caller holds locked().
	 *
	 * @param string $connection_id Gateway connection id.
	 */
	public static function remove( string $connection_id ): void {
		self::forget_cached();
		$connections = self::all();
		unset( $connections[ $connection_id ] );

		if ( array() === $connections ) {
			delete_option( self::OPTION );
			return;
		}

		update_option( self::OPTION, $connections, false );
	}

	/**
	 * Whether the database offered named locks the last time locked() asked.
	 */
	public static function has_named_locks(): bool {
		return ! self::$no_named_locks;
	}

	/**
	 * Takes the MySQL lock, waiting up to $wait_seconds.
	 *
	 * @param int $wait_seconds How long to wait for another request's lock.
	 * @return string taken; busy when another request kept it that long; none
	 *                when the database has no named locks.
	 */
	private static function acquire( int $wait_seconds ): string {
		global $wpdb;

		$suppressed = $wpdb->suppress_errors( true );
		$taken      = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::lock_name(), $wait_seconds ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock, not data.
		$wpdb->suppress_errors( $suppressed );

		self::$holds_lock = '1' === (string) $taken;
		if ( null === $taken ) {
			return 'none';
		}

		return self::$holds_lock ? 'taken' : 'busy';
	}

	/**
	 * Releases the MySQL lock acquire() took.
	 */
	private static function release(): void {
		global $wpdb;

		$suppressed = $wpdb->suppress_errors( true );
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock, not data.
		$wpdb->suppress_errors( $suppressed );
		self::$holds_lock = false;
	}

	/**
	 * Whether this request still holds the lock. When the database connection
	 * dropped, MySQL released the lock with it and WordPress reconnected, so
	 * another request may have changed the connections meanwhile: what this
	 * request read is then forgotten, and it must not grant anything.
	 */
	public static function still_locked(): bool {
		global $wpdb;

		if ( self::$holds_lock ) {
			$suppressed       = $wpdb->suppress_errors( true );
			$same             = $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK(%s) = CONNECTION_ID()', self::lock_name() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock, not data.
			self::$holds_lock = '1' === (string) $same;
			$wpdb->suppress_errors( $suppressed );
			if ( ! self::$holds_lock ) {
				self::$lost_lock = true;
				self::refresh();
			}
		}

		return self::$holds_lock;
	}

	/**
	 * Marks the current site as being uninstalled.
	 */
	public static function mark_uninstalled(): void {
		// Writing the mark waits for any key being created; try again if it timed out.
		for ( $attempt = 1; $attempt <= self::MARK_ATTEMPTS; $attempt++ ) {
			if ( self::uninstalled() ) {
				return;
			}
			update_option( self::UNINSTALLED_OPTION, time(), false );
		}
	}

	/**
	 * Whether uninstall has started on the current site, read fresh.
	 *
	 * @phpstan-impure
	 */
	public static function uninstalled(): bool {
		wp_cache_delete( self::UNINSTALLED_OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		return false !== get_option( self::UNINSTALLED_OPTION );
	}

	/**
	 * Removes the uninstall mark when the plugin is activated, on every site
	 * when it is activated for the whole network.
	 *
	 * @param bool|mixed $network_wide Whether the plugin is activated network-wide.
	 */
	public static function clear_uninstalled( $network_wide = false ): void {
		if ( ! is_multisite() || true !== $network_wide ) {
			delete_option( self::UNINSTALLED_OPTION );
			return;
		}

		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $site_id ) {
			switch_to_blog( (int) $site_id );
			delete_option( self::UNINSTALLED_OPTION );
			restore_current_blog();
		}
	}

	/**
	 * Takes the lock again when still_locked() found it lost, so a change
	 * that only takes access away can finish without racing another request.
	 * What this request read is read again.
	 *
	 * @param int $wait_seconds How long to wait for another request's lock.
	 * @return bool False only when the lock was lost and could not be taken again.
	 */
	public static function retake_lost_lock( int $wait_seconds ): bool {
		if ( self::still_locked() || ! self::$lost_lock ) {
			return true;
		}

		if ( 'taken' !== self::acquire( $wait_seconds ) ) {
			return false;
		}

		self::$lost_lock = false;
		self::refresh();

		return true;
	}

	/**
	 * Forgets what this request read of this option and the roles, so the
	 * next read comes from the database.
	 */
	private static function refresh(): void {
		self::forget_cached();
		wp_cache_delete( 'alloptions', 'options' );
		wp_roles()->for_site();
	}

	/**
	 * Forgets what this request read of this option, so save() and remove()
	 * always start from what is stored now.
	 */
	private static function forget_cached(): void {
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	/**
	 * Name of the lock: per database and table prefix, so per site, and
	 * within MySQL's 64 characters.
	 */
	private static function lock_name(): string {
		global $wpdb;

		return 's25_aic_' . md5( $wpdb->dbname . $wpdb->prefix . self::OPTION );
	}

	/**
	 * Gives a stored connection every field with the right type.
	 *
	 * @param string       $id         Gateway connection id.
	 * @param array<mixed> $connection Stored values.
	 * @return Connection
	 */
	private static function normalize( string $id, array $connection ): array {
		return array(
			'connection_id'   => $id,
			'secret'          => (string) ( $connection['secret'] ?? '' ),
			'key_id'          => (int) ( $connection['key_id'] ?? 0 ),
			'client_name'     => (string) ( $connection['client_name'] ?? '' ),
			'verified_client' => (string) ( $connection['verified_client'] ?? '' ),
			'permissions'     => Permissions::only_known( (array) ( $connection['permissions'] ?? array() ) ),
			'access_level'    => (string) ( $connection['access_level'] ?? Permissions::ACCESS_READ ),
			'user_id'         => (int) ( $connection['user_id'] ?? 0 ),
			'key_user_id'     => (int) ( $connection['key_user_id'] ?? 0 ),
			'connected_at'    => (int) ( $connection['connected_at'] ?? 0 ),
			'disconnecting'   => true === ( $connection['disconnecting'] ?? false ),
		);
	}
}

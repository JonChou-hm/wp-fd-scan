<?php
/**
 * The WooCommerce REST API keys the connector creates.
 *
 * @package Solution25\AiConnector
 */

namespace Solution25\AiConnector;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce keeps REST API keys in its own table and has no function to create them; WC_Auth::create_keys() writes them the same way.

/**
 * One key per connection, visible under WooCommerce → Settings → Advanced → REST API.
 *
 * WooCommerce stores the consumer key only as a hash, so the plain key leaves
 * this class once, in the answer of create(), and is sent to the gateway.
 */
final class Api_Keys {

	private const RANDOM_BYTES = 20;

	private const DESCRIPTION_LENGTH = 190;

	private const TRUNCATED_LENGTH = 7;

	/**
	 * Whether this site's tables support transactions, per key table.
	 *
	 * @var array<string, bool>
	 */
	private static $transactional = array();

	/**
	 * Creates a key that acts as the connection's key user.
	 *
	 * @param string $client_name  Name of the AI assistant, for the description.
	 * @param string $access_level read or read_write.
	 * @param int    $user_id      Key user the key acts as.
	 * @return array{key_id: int, consumer_key: string, consumer_secret: string}|null
	 */
	public static function create( string $client_name, string $access_level, int $user_id ): ?array {
		global $wpdb;

		if ( ! self::supports_transactions() ) {
			return null;
		}

		$consumer_key    = 'ck_' . bin2hex( random_bytes( self::RANDOM_BYTES ) );
		$consumer_secret = 'cs_' . bin2hex( random_bytes( self::RANDOM_BYTES ) );
		$description     = sprintf(
			/* translators: %s: name of the AI assistant, such as Claude */
			__( 'solution25 AI Connector - %s', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
			$client_name
		);

		// One transaction holding the key user's row, which Key_User::revoke()
		// locks too: the key is stored only for a key user that exists, is not
		// revoked, on a site that is not being uninstalled, and only together
		// with its key_id recorded on that user, so uninstall finds it.
		$suppressed = $wpdb->suppress_errors( true );
		$wpdb->query( 'START TRANSACTION' );
		$locked   = $wpdb->get_var( $wpdb->prepare( 'SELECT ID FROM %i WHERE ID = %d FOR UPDATE', $wpdb->users, $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Locks the key user's row, as Key_User::revoke() does.
		$inserted = null === $locked ? 0 : $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (user_id, description, permissions, consumer_key, consumer_secret, truncated_key)'
				. ' SELECT ID, %s, %s, %s, %s, %s FROM %i WHERE ID = %d'
				. ' AND EXISTS ( SELECT 1 FROM %i WHERE user_id = %d AND meta_key = %s )'
				. ' AND NOT EXISTS ( SELECT 1 FROM %i WHERE user_id = %d AND meta_key = %s )'
				. ' AND NOT EXISTS ( SELECT 1 FROM %i WHERE option_name = %s )',
				self::table(),
				wc_trim_string( $description, self::DESCRIPTION_LENGTH ),
				$access_level,
				wc_api_hash( $consumer_key ),
				$consumer_secret,
				substr( $consumer_key, -self::TRUNCATED_LENGTH ),
				$wpdb->users,
				$user_id,
				$wpdb->usermeta,
				$user_id,
				Key_User::META,
				$wpdb->usermeta,
				$user_id,
				Key_User::REVOKED_META,
				$wpdb->options,
				Connections::UNINSTALLED_OPTION
			)
		);
		$key_id   = 1 === $inserted ? (int) $wpdb->insert_id : 0;
		$recorded = $key_id > 0 && Key_User::record_key( $user_id, $key_id );
		if ( $recorded ) {
			$wpdb->query( 'COMMIT' );
		} else {
			$wpdb->query( 'ROLLBACK' );
		}
		$wpdb->suppress_errors( $suppressed );
		wp_cache_delete( $user_id, 'user_meta' );

		if ( ! $recorded ) {
			// A table without transactions keeps the row despite the rollback.
			if ( $key_id > 0 ) {
				self::delete( $key_id );
			}

			return null;
		}

		return array(
			'key_id'          => $key_id,
			'consumer_key'    => $consumer_key,
			'consumer_secret' => $consumer_secret,
		);
	}

	/**
	 * The level and owner of a key, or null when it was deleted.
	 *
	 * @param int $key_id Key.
	 * @return array{user_id: int, permissions: string}|null
	 */
	public static function find( int $key_id ): ?array {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT user_id, permissions FROM %i WHERE key_id = %d', self::table(), $key_id ),
			ARRAY_A
		);

		return is_array( $row ) ? array(
			'user_id'     => (int) $row['user_id'],
			'permissions' => (string) $row['permissions'],
		) : null;
	}

	/**
	 * Changes the level of a key and the user it acts as.
	 *
	 * @param int    $key_id       Key.
	 * @param string $access_level read or read_write.
	 * @param int    $user_id      User the key acts as.
	 */
	public static function update( int $key_id, string $access_level, int $user_id ): bool {
		global $wpdb;

		return false !== $wpdb->update(
			self::table(),
			array(
				'permissions' => $access_level,
				'user_id'     => $user_id,
			),
			array( 'key_id' => $key_id ),
			array( '%s', '%d' ),
			array( '%d' )
		);
	}

	/**
	 * Whether the key table, the users table and the user meta table all
	 * support transactions (InnoDB). create() needs them to store a key only
	 * together with its record, so without them no key is created.
	 */
	public static function supports_transactions(): bool {
		global $wpdb;

		$table = self::table();
		if ( ! isset( self::$transactional[ $table ] ) ) {
			$suppressed = $wpdb->suppress_errors( true );
			$innodb     = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = %s AND TABLE_NAME IN (%s, %s, %s)',
					'InnoDB',
					$table,
					$wpdb->users,
					$wpdb->usermeta
				)
			);
			$wpdb->suppress_errors( $suppressed );

			self::$transactional[ $table ] = 3 === (int) $innodb;
		}

		return self::$transactional[ $table ];
	}

	/**
	 * Deletes a key; the gateway can no longer reach the shop with it.
	 *
	 * @param int $key_id Key.
	 * @return bool False when the database delete failed; a key that was already gone counts as deleted.
	 */
	public static function delete( int $key_id ): bool {
		global $wpdb;

		return false !== $wpdb->delete( self::table(), array( 'key_id' => $key_id ), array( '%d' ) );
	}

	/**
	 * WooCommerce's key table.
	 */
	private static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'woocommerce_api_keys';
	}
}

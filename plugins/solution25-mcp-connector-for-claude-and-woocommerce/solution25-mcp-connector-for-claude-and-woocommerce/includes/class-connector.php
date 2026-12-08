<?php
/**
 * Connecting, changing and disconnecting AI assistants.
 *
 * @package Solution25\AiConnector
 */

namespace Solution25\AiConnector;

defined( 'ABSPATH' ) || exit;

/**
 * The steps behind the admin page's buttons.
 *
 * Every method returns a notice for the admin page:
 * array{type: string, message: string}, with type success, info, warning or error.
 *
 * @phpstan-import-type Connection from Connections
 * @phpstan-type Pending array{
 *   code: string,
 *   client_name: string,
 *   permissions: list<string>,
 *   unknown_permissions: int,
 *   started_at: int,
 *   verified_client: string,
 *   return_host: string
 * }
 * @phpstan-type Notice array{type: string, message: string}
 */
final class Connector {

	public const PLATFORM = 'woocommerce';

	private const PENDING_PREFIX = 's25_aic_pending_';

	private const PENDING_LIFETIME = 15 * MINUTE_IN_SECONDS;

	private const MAX_CLIENT_NAME_LENGTH = 100;

	private const HOST_PATTERN = '/^[A-Za-z0-9.-]{1,253}$/';

	private const PERMISSION_PATTERN = '/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/';

	private const MIN_SECRET_LENGTH = 16;

	private const MAX_SECRET_LENGTH = 512;

	/**
	 * How long approve, change and disconnect wait for another change to
	 * finish: longer than the two gateway calls (15 seconds each) that one
	 * failed permission change makes at most.
	 */
	private const LOCK_WAIT_SECONDS = 35;

	/**
	 * How long uninstall waits for a change still running on a site: longer
	 * than the longest change holds the lock.
	 */
	private const UNINSTALL_LOCK_WAIT_SECONDS = 40;

	private const HTTP_NOT_FOUND = 404;

	/**
	 * Key users whose key uninstall could not delete, on any site.
	 *
	 * @var list<int>
	 */
	private static $kept_on_uninstall = array();

	/**
	 * Why this shop cannot be connected yet, or an empty string.
	 */
	public static function shop_problem(): string {
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return __( 'The WooCommerce REST API needs pretty permalinks. In Settings → Permalinks, choose any setting except Plain, then save.', 'solution25-mcp-connector-for-claude-and-woocommerce' );
		}

		if ( 'https' !== wp_parse_url( home_url(), PHP_URL_SCHEME ) ) {
			return __( 'The shop address must start with https://, so the shop\'s key never travels unencrypted. Change it in Settings → General once the site has an SSL certificate.', 'solution25-mcp-connector-for-claude-and-woocommerce' );
		}

		return '';
	}

	/**
	 * Asks the gateway about a code and keeps the answer for the review screen.
	 *
	 * @param string $code Normalised connection code.
	 * @return Notice|null Null when the review screen can be shown.
	 */
	public static function look_up( string $code ): ?array {
		$problem = self::shop_problem();
		if ( '' !== $problem ) {
			return self::notice( 'error', $problem );
		}

		$answer = Gateway::request_pairing( $code );
		if ( is_wp_error( $answer ) || ! $answer->ok() ) {
			return self::notice( 'error', self::gateway_problem( $answer ) );
		}

		$stated_platform = $answer->body['platform'] ?? null;
		if ( null !== $stated_platform && self::PLATFORM !== $stated_platform ) {
			return self::notice( 'error', self::other_platform() );
		}

		$requested = array_values( array_filter( (array) ( $answer->body['permissions'] ?? array() ), array( self::class, 'is_permission_key' ) ) );
		$known     = Permissions::only_known( $requested );
		$started   = is_string( $answer->body['startedAt'] ?? null ) ? strtotime( $answer->body['startedAt'] ) : false;

		set_transient(
			self::PENDING_PREFIX . get_current_user_id(),
			array(
				'code'                => $code,
				'client_name'         => self::client_name( $answer->body['clientName'] ?? '' ),
				'permissions'         => $known,
				'unknown_permissions' => count( array_diff( $requested, $known ) ),
				'started_at'          => false === $started ? 0 : $started,
				'verified_client'     => self::host( $answer->body['verifiedClient'] ?? '' ),
				'return_host'         => self::host( $answer->body['returnHost'] ?? '' ),
			),
			self::PENDING_LIFETIME
		);

		return null;
	}

	/**
	 * The request the current user is reviewing.
	 *
	 * @return Pending|null
	 */
	public static function pending(): ?array {
		$pending = get_transient( self::PENDING_PREFIX . get_current_user_id() );
		if ( ! is_array( $pending ) || ! is_string( $pending['code'] ?? null ) ) {
			return null;
		}

		return array(
			'code'                => $pending['code'],
			'client_name'         => (string) ( $pending['client_name'] ?? '' ),
			'permissions'         => Permissions::only_known( (array) ( $pending['permissions'] ?? array() ) ),
			'unknown_permissions' => (int) ( $pending['unknown_permissions'] ?? 0 ),
			'started_at'          => (int) ( $pending['started_at'] ?? 0 ),
			'verified_client'     => (string) ( $pending['verified_client'] ?? '' ),
			'return_host'         => (string) ( $pending['return_host'] ?? '' ),
		);
	}

	/**
	 * Identifies a pending request in the review form without putting its code there.
	 *
	 * Covers the assistant the review screen names as well as the code, so
	 * Approve applies only to the request the merchant saw.
	 *
	 * @param Pending $pending Request the review screen shows.
	 */
	public static function fingerprint( array $pending ): string {
		$reviewed = (string) wp_json_encode(
			array(
				$pending['code'],
				$pending['client_name'],
				$pending['verified_client'],
				$pending['return_host'],
			)
		);

		return hash_hmac( 'sha256', $reviewed, wp_salt( 'nonce' ) );
	}

	/**
	 * Drops the request the current user was reviewing.
	 */
	public static function forget_pending(): void {
		delete_transient( self::PENDING_PREFIX . get_current_user_id() );
	}

	/**
	 * Creates the key user and its key, connects the shop at the gateway and
	 * stores the connection.
	 *
	 * @param array<mixed> $selected Keys ticked on the review screen.
	 * @param string       $reviewed Fingerprint of the request the review screen showed.
	 * @return Notice
	 */
	public static function approve( array $selected, string $reviewed ): array {
		return Connections::locked( self::LOCK_WAIT_SECONDS, static fn (): array => self::approve_locked( $selected, $reviewed ) ) ?? self::notice( 'error', self::refused() );
	}

	/**
	 * Runs approve() while it holds Connections::locked().
	 *
	 * @param array<mixed> $selected Keys ticked on the review screen.
	 * @param string       $reviewed Fingerprint of the request the review screen showed.
	 * @return Notice
	 */
	private static function approve_locked( array $selected, string $reviewed ): array {
		$pending = self::pending();
		if ( null === $pending ) {
			return self::notice( 'error', __( 'This request has expired. Paste the code again.', 'solution25-mcp-connector-for-claude-and-woocommerce' ) );
		}

		if ( ! hash_equals( self::fingerprint( $pending ), $reviewed ) ) {
			return self::notice( 'error', __( 'The connection request changed after you opened this page, so nothing was connected. Review the request below before you approve it.', 'solution25-mcp-connector-for-claude-and-woocommerce' ) );
		}

		$problem = self::shop_problem();
		if ( '' !== $problem ) {
			return self::notice( 'error', $problem );
		}

		if ( Connections::uninstalled() ) {
			return self::notice( 'error', self::uninstalled_problem() );
		}

		if ( ! Api_Keys::supports_transactions() ) {
			return self::notice( 'error', __( 'This site\'s database tables for WooCommerce\'s REST API keys and for users do not support transactions (InnoDB), which the AI Connector needs to create a key safely, so nothing was connected. Ask your host to convert them to InnoDB.', 'solution25-mcp-connector-for-claude-and-woocommerce' ) );
		}

		$granted      = Permissions::grantable( array_intersect( $pending['permissions'], $selected ) );
		$access_level = Permissions::access_level( $granted );
		$key_user     = Key_User::create( $pending['client_name'], $granted );
		if ( null === $key_user ) {
			return self::notice( 'error', __( 'WordPress could not create the user for this connection. Please try again.', 'solution25-mcp-connector-for-claude-and-woocommerce' ) );
		}

		$key = Api_Keys::create( $pending['client_name'], $access_level, $key_user );
		if ( null === $key ) {
			Key_User::delete( $key_user, get_current_user_id() );
			if ( Connections::uninstalled() ) {
				return self::notice( 'error', self::uninstalled_problem() );
			}

			return self::notice( 'error', __( 'WooCommerce could not create the REST API key. Please try again.', 'solution25-mcp-connector-for-claude-and-woocommerce' ) );
		}

		$answer = Gateway::complete_pairing(
			array(
				'code'        => $pending['code'],
				'shop'        => self::shop_details(),
				'credentials' => array(
					'consumerKey'    => $key['consumer_key'],
					'consumerSecret' => $key['consumer_secret'],
				),
				'accessLevel' => $access_level,
				'permissions' => $granted,
			)
		);
		unset( $key['consumer_key'], $key['consumer_secret'] );

		$issued_id     = is_wp_error( $answer ) ? null : ( $answer->body['connectionId'] ?? null );
		$issued_secret = is_wp_error( $answer ) ? null : ( $answer->body['connectionSecret'] ?? null );
		$connection_id = is_string( $issued_id ) ? $issued_id : '';
		$secret        = is_string( $issued_secret ) ? $issued_secret : '';
		if ( is_wp_error( $answer ) || ! $answer->ok() || ! self::is_issued( $connection_id, $secret ) ) {
			$deleted = Api_Keys::delete( $key['key_id'] );
			self::end_key_user( $key_user, get_current_user_id(), $deleted );
			if ( ! is_wp_error( $answer ) && in_array( $answer->reason(), array( 'unknown_or_expired', 'other_platform' ), true ) ) {
				self::forget_pending();
			}

			$problem = self::gateway_problem( $answer );
			if ( ! $deleted ) {
				$problem .= ' ' . sprintf(
					/* translators: %s: name of the AI assistant, such as Claude */
					__( 'The REST API key created for %s could not be deleted. Revoke it under WooCommerce → Settings → Advanced → REST API.', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
					$pending['client_name']
				);
			}

			return self::notice( 'error', $problem );
		}

		$saved = Connections::still_locked() && Connections::save(
			array(
				'connection_id'   => $connection_id,
				'secret'          => Secret_Box::seal( $secret ),
				'key_id'          => $key['key_id'],
				'client_name'     => $pending['client_name'],
				'verified_client' => $pending['verified_client'],
				'permissions'     => $granted,
				'access_level'    => $access_level,
				'user_id'         => get_current_user_id(),
				'key_user_id'     => $key_user,
				'connected_at'    => time(),
				'disconnecting'   => false,
			)
		);
		self::forget_pending();

		// Checked after saving, so an uninstall that started at any point before
		// has either set its mark by now or will still find this connection.
		if ( $saved && Connections::uninstalled() ) {
			Connections::remove( $connection_id );
			$saved = false;
		}

		// Without a stored connection, nobody could manage or end it: undo it.
		if ( ! $saved ) {
			$deleted = Api_Keys::delete( $key['key_id'] );
			self::end_key_user( $key_user, get_current_user_id(), $deleted );
			$told    = Gateway::disconnect( $connection_id, $secret );
			$problem = __( 'WordPress could not store the connection, so it was undone. Start the connection again in Claude.', 'solution25-mcp-connector-for-claude-and-woocommerce' );
			if ( ! $told instanceof Gateway_Answer || ! ( $told->ok() || self::HTTP_NOT_FOUND === $told->status ) ) {
				$problem .= ' ' . __( 'The gateway could not be told, so do not click Continue on the sign-in page; close it instead.', 'solution25-mcp-connector-for-claude-and-woocommerce' );
			}
			if ( ! $deleted ) {
				$problem .= ' ' . sprintf(
					/* translators: %s: name of the AI assistant, such as Claude */
					__( 'The REST API key created for %s could not be deleted. Revoke it under WooCommerce → Settings → Advanced → REST API.', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
					$pending['client_name']
				);
			}

			return self::notice( 'error', $problem );
		}

		return self::notice(
			'success',
			sprintf(
				/* translators: %s: name of the AI assistant, such as Claude */
				__( 'The shop is connected to %s. Go back to the sign-in page: it now shows this shop. Click Continue there to finish.', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
				$pending['client_name']
			)
		);
	}

	/**
	 * Changes what an assistant may do: first the shop's key, its user and the
	 * stored connection, then the gateway. When the gateway refuses, the shop
	 * goes back to what it allowed before; when its answer is lost or it
	 * reports an error, the shop keeps only what both the old and the new
	 * settings allow. The key keeps acting as the key user, whoever saves the
	 * change.
	 *
	 * @param string       $connection_id Gateway connection id.
	 * @param array<mixed> $selected      Keys ticked on the manage screen.
	 * @return Notice
	 */
	public static function change_permissions( string $connection_id, array $selected ): array {
		return Connections::locked( self::LOCK_WAIT_SECONDS, static fn (): array => self::change_permissions_locked( $connection_id, $selected ) ) ?? self::notice( 'error', self::refused() );
	}

	/**
	 * Runs change_permissions() while it holds Connections::locked(), so it
	 * never interleaves with any other change and starts from what the last
	 * one saved.
	 *
	 * @param string       $connection_id Gateway connection id.
	 * @param array<mixed> $selected      Keys ticked on the manage screen.
	 * @return Notice
	 */
	private static function change_permissions_locked( string $connection_id, array $selected ): array {
		$connection = Connections::find( $connection_id );
		if ( null === $connection ) {
			return self::notice( 'error', __( 'This connection no longer exists.', 'solution25-mcp-connector-for-claude-and-woocommerce' ) );
		}

		// Disconnect started but could not delete the key: never grant again.
		if ( $connection['disconnecting'] ) {
			return self::notice( 'error', self::pending_disconnect( $connection ) );
		}

		$secret   = Secret_Box::open( $connection['secret'] );
		$key      = Api_Keys::find( $connection['key_id'] );
		$key_user = $connection['key_user_id'];
		if ( null === $secret || null === $key ) {
			return self::notice( 'error', self::broken_connection( $connection, null === $key ) );
		}
		if ( ! Key_User::is_key_user( $key_user ) ) {
			return self::notice(
				'error',
				sprintf(
					/* translators: %s: name of the AI assistant, such as Claude */
					__( 'The WordPress user of %s is missing, so what it may do cannot be changed. Disconnect it here and connect again.', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
					$connection['client_name']
				)
			);
		}

		$granted      = Permissions::grantable( $selected );
		$access_level = Permissions::access_level( $granted );
		if ( ! Api_Keys::update( $connection['key_id'], $access_level, $key_user ) || ! Key_User::grant( $key_user, $granted ) ) {
			$problem = __( 'WooCommerce could not change the REST API key.', 'solution25-mcp-connector-for-claude-and-woocommerce' );
			if ( self::restore( $connection, $key['permissions'] ) ) {
				return self::notice( 'error', $problem . ' ' . __( 'Please try again.', 'solution25-mcp-connector-for-claude-and-woocommerce' ) );
			}

			return self::disconnect_unrestored( $connection_id, $problem );
		}

		$changed                 = $connection;
		$changed['permissions']  = $granted;
		$changed['access_level'] = $access_level;
		$changed['user_id']      = get_current_user_id();
		if ( ! Connections::save( $changed ) ) {
			$problem = __( 'WordPress could not store the change.', 'solution25-mcp-connector-for-claude-and-woocommerce' );
			if ( self::restore( $connection, $key['permissions'] ) ) {
				return self::notice( 'error', $problem . ' ' . __( 'Please try again.', 'solution25-mcp-connector-for-claude-and-woocommerce' ) );
			}

			return self::disconnect_unrestored( $connection_id, $problem );
		}

		$answer = Gateway::change_permissions( $connection_id, $secret, $access_level, $granted );

		// Setting the shop back would need the lock, which went with a lost
		// database connection: end the connection instead.
		if ( ( is_wp_error( $answer ) || ! $answer->ok() ) && ! Connections::still_locked() ) {
			return self::disconnect_unrestored( $connection_id, __( 'The gateway did not confirm the change.', 'solution25-mcp-connector-for-claude-and-woocommerce' ), __( 'The database connection was lost while waiting for the gateway, and without it the shop could not be set back safely', 'solution25-mcp-connector-for-claude-and-woocommerce' ) );
		}

		// Any answer below 500 that is not a success, including a redirect, which
		// is never followed, means the gateway kept what it allowed before: so
		// does the shop.
		if ( ! is_wp_error( $answer ) && ! $answer->ok() && $answer->status < 500 ) {
			$refused = __( 'The gateway refused the change.', 'solution25-mcp-connector-for-claude-and-woocommerce' );
			if ( ! self::restore( $connection, $key['permissions'] ) ) {
				return self::disconnect_unrestored( $connection_id, $refused );
			}
			if ( ! Connections::save( $connection ) ) {
				return self::disconnect_unrestored( $connection_id, $refused, __( 'WordPress could not store the connection as it was before', 'solution25-mcp-connector-for-claude-and-woocommerce' ) );
			}

			return self::notice(
				'error',
				sprintf(
					/* translators: %s: why the gateway refused */
					__( 'The gateway refused the change, so nothing was changed. %s', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
					self::gateway_problem( $answer )
				)
			);
		}

		// After a lost answer or a gateway error, the gateway may hold the old
		// list or the new one, so the shop keeps only what both allow: never
		// wider than the gateway, whichever it holds. A narrowing stays as saved.
		if ( is_wp_error( $answer ) || ! $answer->ok() ) {
			$why = is_wp_error( $answer )
				? sprintf(
					/* translators: %s: technical reason, such as a timeout */
					__( 'The gateway did not answer: %s', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
					rtrim( sanitize_text_field( $answer->get_error_message() ), '.' ) . '.'
				)
				: trim(
					sprintf(
						/* translators: 1: HTTP status, 2: the gateway's reason */
						__( 'The gateway reported an error (HTTP %1$d). %2$s', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
						$answer->status,
						$answer->message()
					)
				);

			$both = Permissions::only_known( array_intersect( $connection['permissions'], $granted ) );
			if ( $both !== $granted ) {
				$limited                 = $changed;
				$limited['permissions']  = $both;
				$limited['access_level'] = Permissions::access_level( $both );
				if ( ! Api_Keys::update( $connection['key_id'], $limited['access_level'], $key_user ) || ! Key_User::grant( $key_user, $both ) || ! Connections::save( $limited ) ) {
					return self::disconnect_unrestored( $connection_id, $why, __( 'It is not known whether the gateway applied the change, and the shop could not be limited to what both the old and the new settings allow', 'solution25-mcp-connector-for-claude-and-woocommerce' ) );
				}
			}

			// The form below now shows the limited set, so name what to tick again.
			if ( $both !== $granted ) {
				return self::notice(
					'warning',
					sprintf(
						/* translators: 1: what it may use for now, 2: what the merchant chose, 3: what went wrong with the gateway */
						__( 'It is not known whether the gateway applied the change, so for now Claude may use only what both the old and the new settings allow: %1$s. To finish the change, tick %2$s again and click Save permissions. %3$s', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
						Permissions::describe( $both ),
						Permissions::describe( $granted ),
						$why
					)
				);
			}

			return self::notice(
				'warning',
				sprintf(
					/* translators: 1: what it may now use, 2: what went wrong with the gateway */
					__( 'Saved in this shop, where Claude may now use: %1$s. It is not known whether the gateway applied the change, so click Save permissions again to make sure. %2$s', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
					Permissions::describe( $both ),
					$why
				)
			);
		}

		return self::notice(
			'success',
			sprintf(
				/* translators: 1: name of the AI assistant, 2: what it may do, such as "Products: View, Edit" */
				__( 'Saved. %1$s may now use: %2$s.', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
				$connection['client_name'],
				Permissions::describe( $granted )
			)
		);
	}

	/**
	 * Ends a connection: tells the gateway, then deletes the shop's key and
	 * its user and role.
	 *
	 * The key is deleted even when the gateway cannot be reached, so the
	 * assistant loses access to the shop either way. Runs under
	 * Connections::locked() like every other change, so a failed change can
	 * never give back a grant that Disconnect took away.
	 *
	 * @param string $connection_id Gateway connection id.
	 * @return Notice
	 */
	public static function disconnect( string $connection_id ): array {
		return Connections::locked( self::LOCK_WAIT_SECONDS, static fn (): array => self::disconnect_locked( $connection_id ), Connections::REMOVING ) ?? self::notice( 'error', self::refused() );
	}

	/**
	 * Runs disconnect() while it holds Connections::locked(); also called by a
	 * permission change that already holds it.
	 *
	 * @param string $connection_id Gateway connection id.
	 * @return Notice
	 */
	private static function disconnect_locked( string $connection_id ): array {
		$connection = Connections::find( $connection_id );
		if ( null === $connection ) {
			return self::notice( 'info', __( 'This connection was already removed.', 'solution25-mcp-connector-for-claude-and-woocommerce' ) );
		}

		$secret = Secret_Box::open( $connection['secret'] );
		$answer = null === $secret ? null : Gateway::disconnect( $connection_id, $secret );
		if ( ! Connections::retake_lost_lock( self::LOCK_WAIT_SECONDS ) ) {
			Key_User::revoke( $connection['key_user_id'] );

			return self::notice(
				'error',
				sprintf(
					/* translators: %s: name of the AI assistant, such as Claude */
					__( 'The database connection was lost while disconnecting %s, so its key was not deleted yet. Please click Disconnect again to finish.', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
					$connection['client_name']
				)
			);
		}

		$connection = Connections::find( $connection_id );
		if ( null === $connection ) {
			return self::notice( 'info', __( 'This connection was already removed.', 'solution25-mcp-connector-for-claude-and-woocommerce' ) );
		}

		$deleted   = Api_Keys::delete( $connection['key_id'] );
		$powerless = self::end_key_user( $connection['key_user_id'], get_current_user_id(), $deleted );
		if ( ! $deleted ) {
			$connection['disconnecting'] = true;
			Connections::save( $connection );

			if ( ! $powerless ) {
				return self::notice(
					'error',
					sprintf(
						/* translators: %s: name of the AI assistant, such as Claude */
						__( 'The REST API key of %s could not be deleted, and what it may do could not be taken away, so it may still work. Revoke it now under WooCommerce → Settings → Advanced → REST API, then try Disconnect again.', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
						$connection['client_name']
					)
				);
			}

			return self::notice(
				'error',
				sprintf(
					/* translators: %s: name of the AI assistant, such as Claude */
					__( 'The REST API key of %s could not be deleted, so the connection is still listed here. Please try Disconnect again, or revoke the key under WooCommerce → Settings → Advanced → REST API.', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
					$connection['client_name']
				)
			);
		}
		Connections::remove( $connection_id );

		$told_gateway = $answer instanceof Gateway_Answer && ( $answer->ok() || self::HTTP_NOT_FOUND === $answer->status );
		if ( $told_gateway ) {
			return self::notice(
				'success',
				sprintf(
					/* translators: %s: name of the AI assistant, such as Claude */
					__( '%s is disconnected. Its key was deleted and the gateway ended the connection.', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
					$connection['client_name']
				)
			);
		}

		return self::notice(
			'warning',
			sprintf(
				/* translators: 1: name of the AI assistant, 2: why the gateway was not told */
				__( '%1$s can no longer reach the shop, because its key was deleted. The gateway could not be told (%2$s), so it still lists the shop until Claude next tries to use it.', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
				$connection['client_name'],
				null === $answer ? __( 'the stored connection secret could not be read', 'solution25-mcp-connector-for-claude-and-woocommerce' ) : self::gateway_problem( $answer )
			)
		);
	}

	/**
	 * Ends every connection when the plugin is deleted, on every site of a Multisite network.
	 *
	 * WordPress runs uninstall.php once for the whole network, not per site.
	 * Every key is deleted before the gateway is told, so slow gateway calls
	 * cannot use up the request's time while keys are still live. Every key
	 * user and key role is removed too, also ones a failed step left behind.
	 */
	public static function disconnect_everywhere_for_uninstall(): void {
		$to_tell = array();
		if ( ! is_multisite() ) {
			$to_tell = self::delete_keys_for_uninstall();
		} else {
			$site_ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);
			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				$to_tell = array_merge( $to_tell, self::delete_keys_for_uninstall() );
				restore_current_blog();
			}
		}

		Key_User::delete_unattached( self::$kept_on_uninstall );

		foreach ( $to_tell as $connection ) {
			Gateway::disconnect( $connection['connection_id'], $connection['secret'], true );
		}
	}

	/**
	 * Deletes the keys of the current site's connections when the plugin is deleted.
	 *
	 * A connection whose key could not be deleted stays in the option, so the
	 * key is not forgotten while it still works.
	 *
	 * @return list<array{connection_id: string, secret: string}> Connections to end at the gateway.
	 */
	private static function delete_keys_for_uninstall(): array {
		Connections::mark_uninstalled();

		// Deleting is the safe direction, so uninstall goes on even without the lock.
		return Connections::locked( self::UNINSTALL_LOCK_WAIT_SECONDS, static fn (): array => self::delete_keys_for_uninstall_locked(), Connections::UNINSTALLING ) ?? array();
	}

	/**
	 * Runs delete_keys_for_uninstall() while it holds Connections::locked().
	 *
	 * @return list<array{connection_id: string, secret: string}> Connections to end at the gateway.
	 */
	private static function delete_keys_for_uninstall_locked(): array {
		$to_tell = array();
		$kept    = array();
		foreach ( Connections::all() as $connection_id => $connection ) {
			$secret = Secret_Box::open( $connection['secret'] );
			if ( null !== $secret ) {
				$to_tell[] = array(
					'connection_id' => (string) $connection_id,
					'secret'        => $secret,
				);
			}
			$deleted = Api_Keys::delete( $connection['key_id'] );
			self::end_key_user( $connection['key_user_id'], $connection['user_id'], $deleted );
			if ( $deleted ) {
				Connections::remove( (string) $connection_id );
			} else {
				$connection['disconnecting'] = true;
				Connections::save( $connection );
				$kept[] = $connection['key_user_id'];
			}
		}
		Key_User::delete_all( get_current_user_id(), $kept );
		self::$kept_on_uninstall = array_merge( self::$kept_on_uninstall, $kept );

		return $to_tell;
	}

	/**
	 * Deletes a key user once its key is gone. When the key could not be
	 * deleted, the user stays without a grant, so the key points at a user
	 * that can do nothing.
	 *
	 * @param int  $key_user    Key user.
	 * @param int  $reassign_to User who gets the key user's content.
	 * @param bool $key_deleted Whether the key was deleted.
	 * @return bool Whether the key can no longer do anything.
	 */
	private static function end_key_user( int $key_user, int $reassign_to, bool $key_deleted ): bool {
		if ( $key_deleted ) {
			Key_User::delete( $key_user, $reassign_to );

			return true;
		}

		return Key_User::revoke( $key_user );
	}

	/**
	 * Why nothing can be connected while the uninstall mark is set.
	 */
	private static function uninstalled_problem(): string {
		return __( 'The AI Connector is being deleted, so nothing was connected. If it was installed again, deactivate and activate it, then try again.', 'solution25-mcp-connector-for-claude-and-woocommerce' );
	}

	/**
	 * Why Connections::locked() did not run a change.
	 */
	private static function refused(): string {
		if ( ! Connections::has_named_locks() ) {
			return __( 'This site\'s database does not support the named locks (MySQL or MariaDB) that the AI Connector needs to connect Claude or change what it may do safely, so nothing was changed. Disconnecting still works.', 'solution25-mcp-connector-for-claude-and-woocommerce' );
		}

		return __( 'Another change to the AI connections is in progress. Please try again in a moment.', 'solution25-mcp-connector-for-claude-and-woocommerce' );
	}

	/**
	 * Sets a connection's key and key user back to what they allowed before a
	 * permission change.
	 *
	 * @param Connection $connection   Connection as stored before the change.
	 * @param string     $access_level The key's level before the change.
	 * @return bool Whether both were set back.
	 */
	private static function restore( array $connection, string $access_level ): bool {
		$restored = Api_Keys::update( $connection['key_id'], $access_level, $connection['key_user_id'] );

		return Key_User::grant( $connection['key_user_id'], $connection['permissions'] ) && $restored;
	}

	/**
	 * Disconnects an assistant whose key could not be set back after a failed
	 * permission change, so it cannot keep more than the gateway was told.
	 *
	 * @param string $connection_id Gateway connection id.
	 * @param string $problem       Why the change failed.
	 * @param string $unrestored    What could not be set back, as a sentence
	 *                              without its final period; by default the key.
	 * @return Notice
	 */
	private static function disconnect_unrestored( string $connection_id, string $problem, string $unrestored = '' ): array {
		if ( '' === $unrestored ) {
			$unrestored = __( 'The REST API key could not be set back to what it allowed before', 'solution25-mcp-connector-for-claude-and-woocommerce' );
		}

		$ended = self::disconnect_locked( $connection_id );
		if ( 'error' === $ended['type'] ) {
			/* translators: 1: why the change failed, 2: what could not be set back, 3: why disconnecting failed */
			$message = __( '%1$s %2$s, and disconnecting Claude failed too: %3$s', 'solution25-mcp-connector-for-claude-and-woocommerce' );
		} else {
			/* translators: 1: why the change failed, 2: what could not be set back, 3: the result of disconnecting */
			$message = __( '%1$s %2$s, so Claude was disconnected: %3$s', 'solution25-mcp-connector-for-claude-and-woocommerce' );
		}

		return self::notice( 'error', sprintf( $message, $problem, $unrestored, $ended['message'] ) );
	}

	/**
	 * Why a connection whose disconnect could not delete its key cannot be
	 * changed, and how to finish the disconnect.
	 *
	 * @param Connection $connection Connection.
	 */
	public static function pending_disconnect( array $connection ): string {
		if ( null === Api_Keys::find( $connection['key_id'] ) ) {
			return sprintf(
				/* translators: %s: name of the AI assistant, such as Claude */
				__( 'The REST API key of %s is gone. Click Disconnect to finish disconnecting it.', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
				$connection['client_name']
			);
		}

		return sprintf(
			/* translators: %s: name of the AI assistant, such as Claude */
			__( '%s is being disconnected, but its REST API key could not be deleted yet, so what it may do cannot be changed. Please try Disconnect again, or revoke the key under WooCommerce → Settings → Advanced → REST API.', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
			$connection['client_name']
		);
	}

	/**
	 * What is wrong with a connection that cannot be changed.
	 *
	 * @param Connection $connection  Connection.
	 * @param bool       $key_missing Whether its WooCommerce key was deleted.
	 */
	public static function broken_connection( array $connection, bool $key_missing ): string {
		if ( $key_missing ) {
			return sprintf(
				/* translators: %s: name of the AI assistant, such as Claude */
				__( 'The REST API key of %s was deleted in WooCommerce, so it can no longer reach the shop. Disconnect it here and connect again.', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
				$connection['client_name']
			);
		}

		return __( 'The stored connection secret can no longer be read, for example because the security keys in wp-config.php changed. Disconnect and connect again.', 'solution25-mcp-connector-for-claude-and-woocommerce' );
	}

	/**
	 * The shop as the gateway needs it.
	 *
	 * @return array<string, string>
	 */
	private static function shop_details(): array {
		$url  = home_url( '/' );
		$name = trim( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );

		return array(
			'platform'           => self::PLATFORM,
			'url'                => $url,
			'apiUrl'             => rest_url( 'wc/v3' ),
			'name'               => '' === $name ? (string) wp_parse_url( $url, PHP_URL_HOST ) : $name,
			'wordpressVersion'   => (string) get_bloginfo( 'version' ),
			'woocommerceVersion' => defined( 'WC_VERSION' ) ? (string) WC_VERSION : '',
			'pluginVersion'      => S25_AIC_VERSION,
		);
	}

	/**
	 * Explains a gateway refusal or an unreachable gateway.
	 *
	 * @param Gateway_Answer|\WP_Error $answer Answer.
	 */
	private static function gateway_problem( $answer ): string {
		if ( is_wp_error( $answer ) ) {
			return sprintf(
				/* translators: %s: technical reason, such as a timeout */
				__( 'The solution25 gateway could not be reached: %s Check that this server can make outgoing HTTPS requests, then try again.', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
				rtrim( sanitize_text_field( $answer->get_error_message() ), '.' ) . '.'
			);
		}

		switch ( $answer->reason() ) {
			case 'unknown_or_expired':
				return __( 'This code is unknown, already used or expired. Start the connection again in Claude to get a new code.', 'solution25-mcp-connector-for-claude-and-woocommerce' );
			case 'other_platform':
				return self::other_platform();
			case 'too_many_shops':
				return __( 'This Claude connection already has the most shops it can hold. Disconnect one of them in its shop before connecting this one.', 'solution25-mcp-connector-for-claude-and-woocommerce' );
			case 'too_many_attempts':
				return __( 'Too many attempts from this server. Wait ten minutes and try again.', 'solution25-mcp-connector-for-claude-and-woocommerce' );
			case 'invalid_shop_address':
				return sprintf(
					/* translators: %s: the gateway's reason */
					__( 'The gateway did not accept this shop\'s address: %s', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
					$answer->message()
				);
			case 'unknown_connection':
				return __( 'The gateway no longer knows this connection. Disconnect it here and connect again.', 'solution25-mcp-connector-for-claude-and-woocommerce' );
		}

		return sprintf(
			/* translators: 1: HTTP status, 2: the gateway's reason */
			__( 'The gateway refused the request (HTTP %1$d). %2$s', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
			$answer->status,
			$answer->message()
		);
	}

	/**
	 * Explains a code that the connector of another platform created.
	 */
	private static function other_platform(): string {
		return sprintf(
			/* translators: %s: address of the WooCommerce connector */
			__( 'This code was created for another platform, such as Shopware, Magento or TYPO3. In Claude, add the connector with the address %s and use the code it shows.', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
			Gateway::mcp_url()
		);
	}

	/**
	 * Whether the gateway issued a usable connection.
	 *
	 * @param string $connection_id Connection id.
	 * @param string $secret        Connection secret.
	 */
	private static function is_issued( string $connection_id, string $secret ): bool {
		$length = strlen( $secret );

		return 1 === preg_match( Connections::ID_PATTERN, $connection_id ) && $length >= self::MIN_SECRET_LENGTH && $length <= self::MAX_SECRET_LENGTH;
	}

	/**
	 * Whether a value looks like a permission key.
	 *
	 * @param mixed $value Value from the gateway.
	 */
	private static function is_permission_key( $value ): bool {
		return is_string( $value ) && 1 === preg_match( self::PERMISSION_PATTERN, $value );
	}

	/**
	 * The assistant's name as plain, short text.
	 *
	 * @param mixed $name Name from the gateway.
	 */
	private static function client_name( $name ): string {
		$clean = is_string( $name ) ? trim( sanitize_text_field( $name ) ) : '';

		return '' === $clean ? __( 'Claude', 'solution25-mcp-connector-for-claude-and-woocommerce' ) : mb_substr( $clean, 0, self::MAX_CLIENT_NAME_LENGTH );
	}

	/**
	 * A host name, or an empty string.
	 *
	 * @param mixed $host Host from the gateway.
	 */
	private static function host( $host ): string {
		return is_string( $host ) && 1 === preg_match( self::HOST_PATTERN, $host ) ? strtolower( $host ) : '';
	}

	/**
	 * Builds a notice.
	 *
	 * @param string $type    success, info, warning or error.
	 * @param string $message Message.
	 * @return Notice
	 */
	private static function notice( string $type, string $message ): array {
		return array(
			'type'    => $type,
			'message' => $message,
		);
	}
}

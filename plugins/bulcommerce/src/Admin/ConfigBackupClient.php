<?php
/**
 * HTTP client for the "Settings backup" server (wpsupporting.com/api/config-backup) — used by both
 * the free and the paid edition. Every call is fail-open: a network error or an unrecognised answer
 * never breaks the settings screen, it just reports the backup as unavailable.
 *
 * Two identities travel with every backup, so it is never just an anonymous file on the server:
 *  - a licensed Pro site sends its licence key (the same "network key" Guard uses — through
 *    bulcommerce_guard_network_key, so this free-core class never names a paid class);
 *  - otherwise (the free edition, or an unlicensed Pro site) the site's own admin e-mail is sent, so
 *    the backup is still tied to a real, findable owner rather than a made-up account.
 * A random per-site token (bin2hex of 24 random bytes), kept in `bulcommerce_backup_site_token`
 * (autoload=no), is sent alongside as the technical access key list/get/delete are looked up by —
 * unrelated to which of the identities above owns the backup. Treated as a secret — never logged,
 * never shown.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

use BulCommerce\Shipping\Transport\HttpTransport;
use BulCommerce\Shipping\Transport\WpHttpTransport;

final class ConfigBackupClient {

	private const BASE = 'https://wpsupporting.com/api/config-backup';

	private const TOKEN_OPTION = 'bulcommerce_backup_site_token';

	private const TIMEOUT = 10;

	private static ?HttpTransport $transport = null;

	/** Tests can swap the transport. */
	public static function use_transport( ?HttpTransport $transport ): void {
		self::$transport = $transport;
	}

	private static function transport(): HttpTransport {
		return self::$transport ?? new WpHttpTransport();
	}

	/** The site's own backup identifier — generated once, kept forever (a licence key would not do:
	 * the free edition has none). */
	private static function site_token(): string {
		$token = get_option( self::TOKEN_OPTION, '' );
		if ( is_string( $token ) && strlen( $token ) >= 20 ) {
			return $token;
		}
		$token = bin2hex( random_bytes( 24 ) );
		update_option( self::TOKEN_OPTION, $token, false );
		return $token;
	}

	private static function domain(): string {
		$host = (string) ( wp_parse_url( home_url(), PHP_URL_HOST ) ?: '' );
		return preg_replace( '/^www\./i', '', $host ) ?? $host;
	}

	private static function plugin_version(): string {
		return BULCOMMERCE_VERSION . ( \BulCommerce\Edition::is_pro() ? '-pro' : '-free' );
	}

	/** The network key backups are tied to: the Pro licence when there is one, otherwise the site's
	 * free BulCommerce account key. Empty only when the site has connected neither (the screen blocks
	 * that case before any call is made). */
	private static function license_key(): string {
		return \BulCommerce\Account\FreeLicense::network_key();
	}

	/** A friendly line for the settings screen: how this site's backups are identified — never the
	 * key itself (a secret). */
	public static function identity_label(): string {
		if ( \BulCommerce\Account\FreeLicense::active() ) {
			/* translators: %s: the last characters of the free licence key */
			return sprintf( __( 'Tied to your free BulCommerce account (%s).', 'bulcommerce' ), \BulCommerce\Account\FreeLicense::key_hint() );
		}
		$license = self::license_key();
		return '' !== $license
			/* translators: %s: the last 4 characters of the licence key */
			? sprintf( __( 'Tied to your BulCommerce Pro licence (····%s).', 'bulcommerce' ), substr( $license, -4 ) )
			: __( 'This site is not connected to a BulCommerce account yet.', 'bulcommerce' );
	}

	/**
	 * Send the current configuration. The server keeps at most 3 per site and drops the oldest itself.
	 *
	 * @return array{ok:bool,error:string}
	 */
	public static function upload( string $label = '' ): array {
		$payload = array(
			'domain'         => self::domain(),
			'site_token'     => self::site_token(),
			'settings'       => ImportExport::collect( true ),
			'plugin_version' => self::plugin_version(),
			// The account this backup belongs to: the network key (Pro licence or free account), and the
			// free account's e-mail when there is one, so the server can tell whose backup it is.
			'license_key'    => self::license_key(),
			'email'          => \BulCommerce\Account\FreeLicense::email(),
		);
		if ( '' !== $label ) {
			$payload['label'] = $label;
		}
		$response = self::transport()->post_json(
			self::BASE . '/upload',
			(string) wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- consistent with the plugin's other HTTP clients.
			array(),
			self::TIMEOUT
		);
		$result = self::decode( $response );
		return array( 'ok' => $result['ok'], 'error' => $result['error'] );
	}

	/**
	 * The backups kept for this site.
	 *
	 * @return array{ok:bool,error:string,backups:array<int,array{id:string,at:int,label:string,owner:string}>}
	 */
	public static function list_backups(): array {
		$url      = self::BASE . '/list?' . http_build_query( array( 'domain' => self::domain(), 'site_token' => self::site_token() ) );
		$response = self::transport()->get( $url, array(), self::TIMEOUT );
		$result   = self::decode( $response );
		if ( ! $result['ok'] ) {
			return array( 'ok' => false, 'error' => $result['error'], 'backups' => array() );
		}
		// The exact field names are the server's; a few common shapes are accepted defensively.
		$rows = $result['data']['backups'] ?? $result['data']['items'] ?? ( array_is_list( $result['data'] ) ? $result['data'] : array() );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['id'] ) ) {
				continue;
			}
			$out[] = array(
				'id'    => (string) $row['id'],
				'at'    => self::to_timestamp( $row['created_at'] ?? $row['at'] ?? $row['date'] ?? $row['timestamp'] ?? null ),
				'label' => (string) ( $row['label'] ?? '' ),
				// Not shown by every server version yet: falls back to empty, which the screen just omits.
				'owner' => (string) ( $row['email'] ?? $row['owner'] ?? '' ),
			);
		}
		usort( $out, static fn( $a, $b ) => $b['at'] <=> $a['at'] ); // newest first, whatever order the server gave them
		return array( 'ok' => true, 'error' => '', 'backups' => $out );
	}

	/**
	 * One backup's settings, ready to apply with ImportExport::apply_options()/apply_zones().
	 *
	 * @return array{ok:bool,error:string,settings:array<string,mixed>}
	 */
	public static function get_backup( string $id ): array {
		$url      = self::BASE . '/get?' . http_build_query( array( 'domain' => self::domain(), 'site_token' => self::site_token(), 'id' => $id ) );
		$response = self::transport()->get( $url, array(), self::TIMEOUT );
		$result   = self::decode( $response );
		if ( ! $result['ok'] ) {
			return array( 'ok' => false, 'error' => $result['error'], 'settings' => array() );
		}
		$settings = $result['data']['settings'] ?? null;
		return array( 'ok' => is_array( $settings ), 'error' => is_array( $settings ) ? '' : __( 'The backup server sent no settings to restore.', 'bulcommerce' ), 'settings' => is_array( $settings ) ? $settings : array() );
	}

	/** @return array{ok:bool,error:string} */
	public static function delete_backup( string $id ): array {
		$payload  = array( 'domain' => self::domain(), 'site_token' => self::site_token(), 'id' => $id );
		$response = self::transport()->post_json( self::BASE . '/delete', (string) wp_json_encode( $payload ), array(), self::TIMEOUT ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- consistent with the plugin's other HTTP clients.
		$result   = self::decode( $response );
		return array( 'ok' => $result['ok'], 'error' => $result['error'] );
	}

	/**
	 * @param array{status:int|null,body:string|null,error:string} $response
	 * @return array{ok:bool,data:array<string,mixed>,error:string}
	 */
	private static function decode( array $response ): array {
		$status = $response['status'] ?? null;
		if ( null === $status ) {
			return array( 'ok' => false, 'data' => array(), 'error' => __( 'Could not reach the backup server. Check the site\'s internet connection and try again.', 'bulcommerce' ) );
		}
		$data = is_string( $response['body'] ?? null ) ? json_decode( $response['body'], true ) : null;
		if ( (int) $status >= 200 && (int) $status < 300 ) {
			// A 2xx counts only with the JSON body the API promises: an HTML captive-portal/proxy answer must
			// not be read as a successful upload/list/delete (fail-closed).
			if ( ! is_array( $data ) ) {
				return array( 'ok' => false, 'data' => array(), 'error' => __( 'The backup server gave an unexpected answer. Try again in a moment.', 'bulcommerce' ) );
			}
			return array( 'ok' => true, 'data' => $data, 'error' => '' );
		}
		$message = match ( (int) $status ) {
			503     => __( 'The backup server is temporarily unavailable. Try again in a moment.', 'bulcommerce' ),
			413     => __( 'The settings are too large to back up right now.', 'bulcommerce' ),
			400     => __( 'The backup request was incomplete (no site address or identifier). Try again.', 'bulcommerce' ),
			404     => __( 'That backup no longer exists.', 'bulcommerce' ),
			default => sprintf( /* translators: %d: HTTP status code */ __( 'The backup server answered with an error (%d).', 'bulcommerce' ), (int) $status ),
		};
		return array( 'ok' => false, 'data' => array(), 'error' => $message );
	}

	/** A date the server sent, as a Unix timestamp — ISO 8601 or already numeric; 0 when it cannot be read. */
	private static function to_timestamp( mixed $value ): int {
		if ( is_int( $value ) || is_float( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) {
			return (int) $value;
		}
		if ( is_string( $value ) && '' !== $value ) {
			$time = strtotime( $value );
			return false !== $time ? $time : 0;
		}
		return 0;
	}
}

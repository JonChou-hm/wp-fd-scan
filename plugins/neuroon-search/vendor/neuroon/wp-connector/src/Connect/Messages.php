<?php

namespace Neuroon\Connector\Connect;

use Neuroon\Connector\Admin\Menu;

defined( 'ABSPATH' ) || exit;

final class Messages {
	public static function notice( string $type, string $message, array $link = array() ): array {
		$notice = array(
			'type'    => $type,
			'message' => $message,
		);
		if ( array() !== $link ) {
			$notice['link'] = $link;
		}
		return $notice;
	}

	public static function connected(): array {
		return self::notice( 'success', __( 'Connected to Neuroon.', 'neuroon-connector' ) );
	}

	public static function from_body( ?array $body ): array {
		return self::from_error(
			is_array( $body ) && isset( $body['error'] ) ? (string) $body['error'] : '',
			is_array( $body ) && isset( $body['neuroon_error'] ) ? (string) $body['neuroon_error'] : ''
		);
	}

	public static function from_error( string $error, string $neuroon_error ): array {
		return self::by_neuroon_error( $neuroon_error ) ?? self::by_error( $error ) ?? self::unavailable();
	}

	public static function expired(): array {
		return self::notice( 'error', __( 'The connection has expired. Press Connect again.', 'neuroon-connector' ) );
	}

	public static function already_used( bool $connected ): array {
		if ( $connected ) {
			return self::notice( 'success', __( 'This link was already used. The store is already connected to Neuroon.', 'neuroon-connector' ) );
		}
		return self::notice( 'error', __( 'This link was already used or has expired. Press Connect to start again.', 'neuroon-connector' ) );
	}

	public static function other_environment(): array {
		return self::notice( 'error', __( 'This connection came from another Neuroon environment.', 'neuroon-connector' ) );
	}

	public static function not_public(): array {
		return self::notice(
			'error',
			__( 'Is your site public? If it is local or behind a password, connect with your API key.', 'neuroon-connector' ),
			self::key_link( __( 'Connect with the API key', 'neuroon-connector' ) )
		);
	}

	public static function unavailable(): array {
		return self::notice(
			'error',
			__( 'Neuroon could not be reached. Connect with your API key instead.', 'neuroon-connector' ),
			self::key_link( __( 'Connect with the API key', 'neuroon-connector' ) )
		);
	}

	public static function unknown_return(): array {
		return self::notice( 'error', __( 'This return matches no connection in progress. Press Connect to start one.', 'neuroon-connector' ) );
	}

	public static function verification_failed(): array {
		return self::notice( 'error', __( 'Neuroon could not confirm the connection. Try again.', 'neuroon-connector' ) );
	}

	private static function by_neuroon_error( string $neuroon_error ): ?array {
		$messages = array(
			'site.unreachable'         => self::not_public(),
			'site.verification_failed' => self::not_public(),
			'request.expired'          => self::expired(),
			'shop.domain_taken'        => self::notice( 'error', __( 'This site is already connected to another Neuroon account. If it is yours, contact us.', 'neuroon-connector' ) ),
			'role.insufficient'        => self::notice( 'error', __( 'Only an owner or an administrator of the shop can connect it.', 'neuroon-connector' ) ),
		);
		return $messages[ $neuroon_error ] ?? null;
	}

	private static function by_error( string $error ): ?array {
		$messages = array(
			'access_denied' => self::notice( 'warning', __( 'Nothing was connected. You can do it whenever you like.', 'neuroon-connector' ) ),
			'invalid_grant' => self::expired(),
		);
		return $messages[ $error ] ?? null;
	}

	private static function key_link( string $text ): array {
		return array(
			'url'  => Menu::gem_url( Menu::PARENT ) . '#nrn-connector-key',
			'text' => $text,
		);
	}
}

<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Posts;

defined( 'ABSPATH' ) || exit;

/**
 * Which posts may be cleaned, and the smallest age allowed. No WordPress calls, so it is easy to test.
 *
 * Only auto-drafts and trashed posts are ever offered. Drafts, pending, private, scheduled and published posts
 * are not in this list, so no setting or argument can reach them.
 */
final class Rules {
	/** Kind => the status WordPress stores, the least days it must have waited, and the default. */
	public const KINDS = array(
		'draft' => array(
			'status' => 'auto-draft',
			'min'    => 7,
			'def'    => 7,
		),
		'trash' => array(
			'status' => 'trash',
			'min'    => 30,
			'def'    => 30,
		),
	);

	/** Post types that belong to WordPress, WooCommerce or a plugin's internals, or that own files. Never offered, whatever they report. */
	private const DENY_PREFIX = array( 'wp_', 'shop_', 'customize_', 'oembed_', 'nav_menu', 'revision', 'user_request' );

	public const MAX_DAYS  = 3650;
	public const PER_CLICK = 200;

	public static function confirmWord(): string {
		return 'DELETE';
	}

	/**
	 * Turns whatever was submitted or stored into safe ages.
	 *
	 * @param array<mixed> $in
	 * @return array{draft:int,trash:int}
	 */
	public static function normalize( array $in ): array {
		$out = array();
		foreach ( self::KINDS as $name => $k ) {
			$days         = isset( $in[ $name ] ) && is_numeric( $in[ $name ] ) ? (int) $in[ $name ] : $k['def'];
			$out[ $name ] = max( $k['min'], min( self::MAX_DAYS, $days ) );
		}
		return $out;
	}

	/** True only for the statuses we may clean. */
	public static function allowedStatus( string $status ): bool {
		return 'auto-draft' === $status || 'trash' === $status;
	}

	/** A type is offered only if it is public and has its own screen in the admin, and is not on the deny list. */
	public static function allowedType( string $type, bool $isPublic, bool $showUi ): bool {
		if ( '' === $type || ! $isPublic || ! $showUi || 'attachment' === $type ) {
			return false;
		}
		foreach ( self::DENY_PREFIX as $prefix ) {
			if ( str_starts_with( $type, $prefix ) ) {
				return false;
			}
		}
		return true;
	}
}

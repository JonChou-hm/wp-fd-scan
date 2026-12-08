<?php
/**
 * The filter of the Library view, normalised and validated.
 *
 * @package TagDuck
 */

namespace TagDuck\Library;

defined( 'ABSPATH' ) || exit;

/**
 * One value object for the list, the counts and "select all matching": the same array travels
 * from the browser, so what is counted is exactly what is described.
 */
final class Filter {

	public const ALT_MISSING = 'missing';
	public const ALT_HAS     = 'has';
	public const ALT_ALL     = 'all';

	public const STATUS_NONE     = 'none';
	public const STATUS_READY    = 'ready';
	public const STATUS_ACCEPTED = 'accepted';
	public const STATUS_ALL      = 'all';

	public const ATTACHED_ANY        = 'any';
	public const ATTACHED_PAGE       = 'page';
	public const ATTACHED_POST       = 'post';
	public const ATTACHED_PRODUCT    = 'product';
	public const ATTACHED_UNATTACHED = 'unattached';

	public const PER_PAGE    = array( 40, 80, 120 );
	public const MAX_EXCLUDE = 1000;
	public const MIN_SEARCH  = 2;
	public const MAX_SEARCH  = 100;
	public const BATCH       = 100;

	/**
	 * Defaults (what a fresh Library view shows).
	 *
	 * @return array{alt:string,status:string,month:string,attached:string,search:string}
	 */
	public static function defaults(): array {
		return array(
			'alt'      => self::ALT_MISSING,
			'status'   => self::STATUS_NONE,
			'month'    => '',
			'attached' => self::ATTACHED_ANY,
			'search'   => '',
		);
	}

	/**
	 * Validates a raw filter. Missing keys take the defaults; anything unknown is an error, never silently changed.
	 *
	 * @param mixed $raw   Raw filter (array from the request).
	 * @param bool  $woo   Whether the "product" attachment is available.
	 * @return array{filter:array{alt:string,status:string,month:string,attached:string,search:string},error:string} `error` is the name of the first invalid field ('' = fine).
	 */
	public static function normalize( $raw, bool $woo ): array {
		$filter = self::defaults();
		$raw    = is_array( $raw ) ? $raw : array();

		$choices = array(
			'alt'      => array( self::ALT_MISSING, self::ALT_HAS, self::ALT_ALL ),
			'status'   => array( self::STATUS_NONE, self::STATUS_READY, self::STATUS_ACCEPTED, self::STATUS_ALL ),
			'attached' => array( self::ATTACHED_ANY, self::ATTACHED_PAGE, self::ATTACHED_POST, self::ATTACHED_UNATTACHED ),
		);
		if ( $woo ) {
			$choices['attached'][] = self::ATTACHED_PRODUCT;
		}
		foreach ( $choices as $key => $allowed ) {
			if ( isset( $raw[ $key ] ) && '' !== $raw[ $key ] ) {
				if ( ! is_string( $raw[ $key ] ) || ! in_array( $raw[ $key ], $allowed, true ) ) {
					return array(
						'filter' => $filter,
						'error'  => $key,
					);
				}
				$filter[ $key ] = $raw[ $key ];
			}
		}

		if ( isset( $raw['month'] ) && '' !== $raw['month'] ) {
			$month = is_scalar( $raw['month'] ) ? (string) $raw['month'] : '';
			if ( 1 !== preg_match( '/^(\d{4})(0[1-9]|1[0-2])$/', $month ) ) {
				return array(
					'filter' => $filter,
					'error'  => 'month',
				);
			}
			$filter['month'] = $month;
		}

		if ( isset( $raw['search'] ) && '' !== $raw['search'] ) {
			if ( ! is_string( $raw['search'] ) ) {
				return array(
					'filter' => $filter,
					'error'  => 'search',
				);
			}
			$search = mb_substr( trim( sanitize_text_field( $raw['search'] ) ), 0, self::MAX_SEARCH );
			if ( mb_strlen( $search ) > 0 && mb_strlen( $search ) < self::MIN_SEARCH ) {
				return array(
					'filter' => $filter,
					'error'  => 'search',
				);
			}
			$filter['search'] = $search;
		}

		return array(
			'filter' => $filter,
			'error'  => '',
		);
	}
}

<?php
/**
 * Meta keys and registration for the restaurant post types (RS-3a, RS-3b, RS-3d).
 *
 * Every key is registered with `register_post_meta()` so it is typed, sanitised, exposed
 * to the REST API (the QR menu reads it) and picked up by the demo exporter as ordinary
 * post meta. Prices and deltas are integers in MINOR units (3400 = AED 34.00), the HTML
 * catalogue's own convention, so no float ever touches a price.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Restaurant;

/**
 * Meta registry.
 */
final class Meta {

	// Menu item.
	public const PRICE          = '_sweipe_price';
	public const CALORIES       = '_sweipe_calories';
	public const FEATURED       = '_sweipe_featured';
	public const SOLD_OUT       = '_sweipe_sold_out';
	public const LEAD_DAYS      = '_sweipe_lead_days';
	public const LOCATION_IDS   = '_sweipe_location_ids';
	public const WOO_PRODUCT_ID = '_sweipe_woo_product_id';
	public const SPECIAL_DAY    = '_sweipe_special_day';
	public const MODIFIER_IDS   = '_sweipe_modifier_group_ids';
	public const CATALOGUE_ID   = '_sweipe_catalogue_id';

	// Modifier group.
	public const MOD_TYPE      = '_sweipe_type';
	public const MOD_REQUIRED  = '_sweipe_required';
	public const MOD_MIN       = '_sweipe_min';
	public const MOD_MAX       = '_sweipe_max';
	public const MOD_OPTIONS   = '_sweipe_options';
	public const MOD_SCOPE     = '_sweipe_scope';
	public const MOD_SCOPE_IDS = '_sweipe_scope_ids';

	// Location.
	public const LOC_TAGLINE       = '_sweipe_tagline';
	public const LOC_ADDRESS       = '_sweipe_address';
	public const LOC_PHONE         = '_sweipe_phone';
	public const LOC_EMAIL         = '_sweipe_email';
	public const LOC_LAT           = '_sweipe_lat';
	public const LOC_LNG           = '_sweipe_lng';
	public const LOC_MAP_EMBED     = '_sweipe_map_embed';
	public const LOC_DIRECTIONS    = '_sweipe_directions_url';
	public const LOC_PARKING       = '_sweipe_parking';
	public const LOC_TRANSPORT     = '_sweipe_transport';
	public const LOC_SEATS         = '_sweipe_seats';
	public const LOC_HOURS         = '_sweipe_hours';
	public const LOC_HOURS_NOTE    = '_sweipe_hours_note';
	/** #372: named hour sets on one location — kitchen / bar / terrace — `[ { key, label, hours } ]`. */
	public const LOC_HOUR_SETS     = '_sweipe_hour_sets';
	public const LOC_SERVICES      = '_sweipe_services';
	public const LOC_IS_DEFAULT    = '_sweipe_is_default';
	public const LOC_TIMEZONE      = '_sweipe_timezone';
	public const LOC_SPECIAL_DATES = '_sweipe_special_dates';
	public const LOC_NOTIFY_EMAILS = '_sweipe_notify_emails';
	/**
	 * A short offer the kitchen is running ("2 for 1 paella"), shown as a ribbon on the
	 * vendor tile (#534). One line, no dates: an offer with an end date is a promotion and
	 * belongs to the shop, not to the kitchen's own card.
	 */
	public const LOC_OFFER         = '_sweipe_offer';

	// Event (3f).
	public const EVENT_DATE       = '_sweipe_event_date';
	public const EVENT_TIME       = '_sweipe_event_time';
	public const EVENT_DURATION   = '_sweipe_event_duration';
	public const EVENT_PRICE      = '_sweipe_event_price';
	public const EVENT_SEATS      = '_sweipe_event_seats';
	public const EVENT_SEATS_LEFT = '_sweipe_event_seats_left';
	public const EVENT_LINK       = '_sweipe_event_link';
	public const EVENT_LOCATION   = '_sweipe_location_id';

	/**
	 * The seven day keys, Monday first — the order every hours table renders in.
	 *
	 * @var array<int, string>
	 */
	public const DAYS = array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );

	/**
	 * Services a location can offer.
	 *
	 * @var array<int, string>
	 */
	public const SERVICES = array( 'delivery', 'pickup', 'dinein', 'reservations' );

	/**
	 * Keys that carry money, reach or recipients, by post type: what a dish costs and which
	 * shop product it writes to, what a modifier adds and which dishes it reaches, where a
	 * kitchen's notifications go and whether it is the site's default. Only staff
	 * (Reservations::can_manage()) write these — over REST and in the meta boxes — however
	 * the post type's own capabilities are mapped; the rest stay `edit_posts`.
	 *
	 * @var array<string, array<int, string>>
	 */
	public const STAFF_KEYS = array(
		'menu_item'      => array( self::PRICE, self::WOO_PRODUCT_ID ),
		'modifier_group' => array( self::MOD_OPTIONS, self::MOD_SCOPE, self::MOD_SCOPE_IDS ),
		'location'       => array( self::LOC_NOTIFY_EMAILS, self::LOC_IS_DEFAULT ),
	);

	/**
	 * Register every key. Runs on `init` after the post types exist.
	 *
	 * @return void
	 */
	public static function register(): void {
		$int  = array( 'type' => 'integer', 'single' => true, 'default' => 0 );
		$bool = array( 'type' => 'boolean', 'single' => true, 'default' => false );
		$str  = array( 'type' => 'string', 'single' => true, 'default' => '', 'sanitize_callback' => 'sanitize_text_field' );
		$text = array( 'type' => 'string', 'single' => true, 'default' => '', 'sanitize_callback' => 'sanitize_textarea_field' );
		$ints = array(
			'type'              => 'array',
			'single'            => true,
			'default'           => array(),
			'sanitize_callback' => array( self::class, 'sanitize_int_list' ),
			'show_in_rest'      => array( 'schema' => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ) ) ),
		);
		$strs = array(
			'type'              => 'array',
			'single'            => true,
			'default'           => array(),
			'sanitize_callback' => array( self::class, 'sanitize_string_list' ),
			'show_in_rest'      => array( 'schema' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ) ),
		);

		$menu = array(
			self::PRICE          => $int,
			self::CALORIES       => $int,
			self::FEATURED       => $bool,
			self::SOLD_OUT       => $bool,
			self::LEAD_DAYS      => $int,
			self::LOCATION_IDS   => $ints,
			self::WOO_PRODUCT_ID => $int,
			self::SPECIAL_DAY    => array_merge( $str, array( 'sanitize_callback' => array( self::class, 'sanitize_day' ) ) ),
			self::MODIFIER_IDS   => $ints,
			self::CATALOGUE_ID   => $str,
		);

		$modifier = array(
			self::MOD_TYPE      => array_merge( $str, array( 'default' => 'single', 'sanitize_callback' => array( self::class, 'sanitize_modifier_type' ) ) ),
			self::MOD_REQUIRED  => $bool,
			self::MOD_MIN       => $int,
			self::MOD_MAX       => $int,
			self::MOD_OPTIONS   => array(
				'type'              => 'array',
				'single'            => true,
				'default'           => array(),
				'sanitize_callback' => array( self::class, 'sanitize_options' ),
				'show_in_rest'      => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'id'         => array( 'type' => 'string' ),
								'label'      => array( 'type' => 'string' ),
								'delta'      => array( 'type' => 'integer' ),
								'price_type' => array( 'type' => 'string' ),
								'default'    => array( 'type' => 'boolean' ),
								'sold_out'   => array( 'type' => 'boolean' ),
								'kcal'       => array( 'type' => 'integer' ),
								'image'      => array( 'type' => 'integer' ),
							),
						),
					),
				),
			),
			self::MOD_SCOPE     => array_merge( $str, array( 'default' => 'item' ) ),
			self::MOD_SCOPE_IDS => $ints,
		);

		$location = array(
			self::LOC_TAGLINE       => $str,
			self::LOC_OFFER         => $str,
			self::LOC_ADDRESS       => $strs,
			self::LOC_PHONE         => $str,
			self::LOC_EMAIL         => array_merge( $str, array( 'sanitize_callback' => 'sanitize_email' ) ),
			self::LOC_LAT           => $str,
			self::LOC_LNG           => $str,
			self::LOC_MAP_EMBED     => array_merge( $str, array( 'sanitize_callback' => 'esc_url_raw' ) ),
			self::LOC_DIRECTIONS    => array_merge( $str, array( 'sanitize_callback' => 'esc_url_raw' ) ),
			self::LOC_PARKING       => $text,
			self::LOC_TRANSPORT     => $text,
			self::LOC_SEATS         => $text,
			self::LOC_HOURS         => array(
				'type'              => 'object',
				'single'            => true,
				'default'           => array(),
				'sanitize_callback' => array( self::class, 'sanitize_hours' ),
				'show_in_rest'      => array(
					'schema' => array(
						'type'                 => 'object',
						'additionalProperties' => array(
							'type'  => 'array',
							'items' => array(
								'type'  => 'array',
								'items' => array( 'type' => 'string' ),
							),
						),
					),
				),
			),
			self::LOC_HOURS_NOTE    => $str,
			self::LOC_HOUR_SETS     => array(
				'type'              => 'array',
				'single'            => true,
				'default'           => array(),
				'sanitize_callback' => array( self::class, 'sanitize_hour_sets' ),
				'show_in_rest'      => false,
			),
			self::LOC_SERVICES      => $strs,
			self::LOC_IS_DEFAULT    => $bool,
			self::LOC_TIMEZONE      => $str,
			self::LOC_SPECIAL_DATES => array(
				'type'              => 'array',
				'single'            => true,
				'default'           => array(),
				'sanitize_callback' => array( self::class, 'sanitize_special_dates' ),
				'show_in_rest'      => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'date'   => array( 'type' => 'string' ),
								'closed' => array( 'type' => 'boolean' ),
								'open'   => array( 'type' => 'string' ),
								'close'  => array( 'type' => 'string' ),
								'label'  => array( 'type' => 'string' ),
							),
						),
					),
				),
			),
			self::LOC_NOTIFY_EMAILS => $strs,
		);

		$event = array(
			self::EVENT_DATE       => array_merge( $str, array( 'sanitize_callback' => array( self::class, 'sanitize_date' ) ) ),
			self::EVENT_TIME       => array_merge( $str, array( 'sanitize_callback' => array( self::class, 'sanitize_time' ) ) ),
			self::EVENT_DURATION   => $str,
			self::EVENT_PRICE      => $int,
			self::EVENT_SEATS      => $int,
			self::EVENT_SEATS_LEFT => array_merge( $int, array( 'default' => -1 ) ),
			self::EVENT_LINK       => array_merge( $str, array( 'sanitize_callback' => 'esc_url_raw' ) ),
			self::EVENT_LOCATION   => $int,
		);

		foreach ( array(
			'menu_item'      => $menu,
			'modifier_group' => $modifier,
			'location'       => $location,
			'event'          => $event,
		) as $post_type => $keys ) {
			foreach ( $keys as $key => $args ) {
				$staff = in_array( $key, self::STAFF_KEYS[ $post_type ] ?? array(), true );

				register_post_meta(
					$post_type,
					$key,
					$args + array(
						'show_in_rest'  => true,
						'auth_callback' => static function () use ( $staff ) {
							// The free build ships this class without the reservations code the
							// staff check lives in, so ask before calling.
							return $staff && class_exists( Reservations::class ) ? Reservations::can_manage() : current_user_can( 'edit_posts' );
						},
					)
				);
			}
		}
	}


	/**
	 * A list of positive integers.
	 *
	 * @param mixed $value Raw.
	 * @return array<int, int>
	 */
	public static function sanitize_int_list( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		return array_values( array_filter( array_map( 'absint', $value ) ) );
	}

	/**
	 * A list of plain strings.
	 *
	 * @param mixed $value Raw.
	 * @return array<int, string>
	 */
	public static function sanitize_string_list( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		return array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'strval', $value ) ), 'strlen' ) );
	}

	/**
	 * A weekday key or empty.
	 *
	 * @param mixed $value Raw.
	 * @return string
	 */
	/**
	 * A calendar date, `Y-m-d` or empty.
	 *
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function sanitize_date( $value ): string {
		$value = trim( (string) $value );

		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) && false !== strtotime( $value ) ? $value : '';
	}

	public static function sanitize_day( $value ): string {
		$value = strtolower( substr( sanitize_key( (string) $value ), 0, 3 ) );

		return in_array( $value, self::DAYS, true ) ? $value : '';
	}

	/**
	 * A modifier group type.
	 *
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function sanitize_modifier_type( $value ): string {
		$value = sanitize_key( (string) $value );

		return in_array( $value, array( 'single', 'multi', 'select', 'stepper' ), true ) ? $value : 'single';
	}

	/**
	 * Modifier options: id, label, delta (minor units), price_type, default, sold_out.
	 *
	 * @param mixed $value Raw.
	 * @return array<int, array<string, mixed>>
	 */
	public static function sanitize_options( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$out = array();

		foreach ( $value as $option ) {
			if ( ! is_array( $option ) ) {
				continue;
			}

			$label = sanitize_text_field( (string) ( $option['label'] ?? '' ) );

			if ( '' === $label ) {
				continue;
			}

			$id         = sanitize_title( (string) ( $option['id'] ?? $label ) );
			$price_type = (string) ( $option['price_type'] ?? 'flat' );

			$out[] = array(
				'id'         => '' !== $id ? $id : sanitize_title( $label ),
				'label'      => $label,
				'delta'      => (int) ( $option['delta'] ?? 0 ),
				'price_type' => in_array( $price_type, array( 'flat', 'per-qty', 'percent' ), true ) ? $price_type : 'flat',
				'default'    => ! empty( $option['default'] ),
				'sold_out'   => ! empty( $option['sold_out'] ),
				// #370: what the option adds to the plate, and the photograph it swaps in.
				'kcal'       => (int) ( $option['kcal'] ?? 0 ),
				'image'      => max( 0, (int) ( $option['image'] ?? 0 ) ),
			);
		}

		return $out;
	}

	/**
	 * Opening hours: `{ mon: [[open, close], …], … }`, times as `HH:MM`.
	 *
	 * A day with no periods is closed. A close before its open runs past midnight.
	 *
	 * @param mixed $value Raw.
	 * @return array<string, array<int, array<int, string>>>
	 */
	/**
	 * Hour sets (#372): a list of `{ key, label, hours }`; a row without a key or a label is dropped.
	 *
	 * @param mixed $value Raw.
	 * @return array<int, array{key: string, label: string, hours: array}>
	 */
	public static function sanitize_hour_sets( $value ): array {
		$out = array();

		foreach ( (array) $value as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$key   = sanitize_key( (string) ( $row['key'] ?? '' ) );
			$label = sanitize_text_field( (string) ( $row['label'] ?? '' ) );

			if ( '' === $key || '' === $label ) {
				continue;
			}

			$out[] = array(
				'key'   => $key,
				'label' => $label,
				'hours' => self::sanitize_hours( $row['hours'] ?? array() ),
			);
		}

		return $out;
	}

	public static function sanitize_hours( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$out = array();

		foreach ( self::DAYS as $day ) {
			$periods = $value[ $day ] ?? array();
			$clean   = array();

			foreach ( is_array( $periods ) ? $periods : array() as $period ) {
				if ( ! is_array( $period ) || count( $period ) < 2 ) {
					continue;
				}

				$open  = self::sanitize_time( (string) $period[0] );
				$close = self::sanitize_time( (string) $period[1] );

				if ( '' !== $open && '' !== $close ) {
					$clean[] = array( $open, $close );
				}
			}

			if ( ! empty( $clean ) ) {
				$out[ $day ] = $clean;
			}
		}

		return $out;
	}

	/**
	 * Special dates: a closed day or a one-off period.
	 *
	 * @param mixed $value Raw.
	 * @return array<int, array<string, mixed>>
	 */
	public static function sanitize_special_dates( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$out = array();

		foreach ( $value as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$date = (string) ( $row['date'] ?? '' );

			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
				continue;
			}

			$out[] = array(
				'date'   => $date,
				'closed' => ! empty( $row['closed'] ),
				'open'   => self::sanitize_time( (string) ( $row['open'] ?? '' ) ),
				'close'  => self::sanitize_time( (string) ( $row['close'] ?? '' ) ),
				'label'  => sanitize_text_field( (string) ( $row['label'] ?? '' ) ),
			);
		}

		return $out;
	}

	/**
	 * `HH:MM` or empty.
	 *
	 * @param string $value Raw.
	 * @return string
	 */
	public static function sanitize_time( string $value ): string {
		$value = trim( $value );

		return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value ) ? $value : '';
	}
}

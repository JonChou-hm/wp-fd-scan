<?php
/**
 * Readers for "Move from another plugin": Classified Listing, WPAdverts and AWP
 * Classifieds ads, turned into the shared writer's data. The batching, counting and
 * screen are shared (class-ppclassifieds-switch.php); the other plugin's data is only
 * read, never changed.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

class PPClassifieds_Switch_Classifieds {

	/** Nothing to hook: the shared switch calls the readers listed in switch-data.php. */
	public function register(): void {
	}

	/** Classified Listing's ad types => ours ("buy" and "job" have no match and stay empty). */
	const RTCL_TYPES = array(
		'sell'     => 'sale',
		'exchange' => 'swap',
		'to_let'   => 'rent',
	);

	/** A meta value as plain text. */
	private static function m( int $sid, string $key ): string {
		$v = get_post_meta( $sid, $key, true );
		return is_scalar( $v ) ? trim( (string) $v ) : '';
	}

	/** The first figure in a price ("£1,250", "240.50"), or ''. */
	private static function money( string $raw ): string {
		return preg_match( '/\d[\d,]*(?:\.\d+)?/', $raw, $n ) ? str_replace( ',', '', $n[0] ) : '';
	}

	/**
	 * Photos attached to the source ad, in the order given first, then the rest.
	 *
	 * @param array<int, int> $first
	 * @return array<int, int>
	 */
	private static function photos( int $sid, array $first = array() ): array {
		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_parent'    => $sid,
				'post_mime_type' => 'image',
				'post_status'    => 'inherit',
				'posts_per_page' => 30,
				'orderby'        => 'menu_order ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
			)
		);
		$all = array_merge( array_map( 'intval', $first ), array( (int) get_post_thumbnail_id( $sid ) ), array_map( 'intval', $ids ) );
		return array_values( array_unique( array_filter( $all ) ) );
	}

	/** A date stored as text or a unix time => unix time (0 when there is none). */
	private static function when( string $raw ): int {
		if ( '' === $raw ) {
			return 0;
		}
		if ( ctype_digit( $raw ) ) {
			return (int) $raw;
		}
		$t = strtotime( get_gmt_from_date( $raw ) . ' UTC' );
		return $t ? (int) $t : 0;
	}

	/* ===== Classified Listing ===== */

	/**
	 * @param array<string, mixed> $d
	 * @return array<string, mixed>
	 */
	public static function rtcl( int $sid, WP_Post $post, array $d ): array {
		$d['categories'] = PPClassifieds_Switch::term_paths( $sid, 'rtcl_category' );
		$d['locations']  = PPClassifieds_Switch::term_paths( $sid, 'rtcl_location' );
		$d['tags']       = PPClassifieds_Switch::term_paths( $sid, 'rtcl_tag' );
		$type            = self::RTCL_TYPES[ self::m( $sid, 'ad_type' ) ] ?? '';
		$price           = self::money( self::m( $sid, 'price' ) );
		if ( 'sale' === $type && is_numeric( $price ) && 0.0 === (float) $price && 'on_call' !== self::m( $sid, 'price_type' ) ) {
			$type = 'free';
		}
		$meta = array(
			'ct_type'  => $type,
			'price'    => is_numeric( $price ) && (float) $price > 0 ? $price : '',
			'phone'    => self::m( $sid, 'phone' ),
			'email'    => self::m( $sid, 'email' ),
			'website'  => self::m( $sid, 'website' ),
			'address'  => self::m( $sid, 'address' ),
			'postcode' => self::m( $sid, 'zipcode' ),
		);
		$unit = self::m( $sid, '_rtcl_price_unit' );
		if ( 'rent' === $type && isset( PPClassifieds_Ads::period_labels()[ $unit ] ) ) {
			$meta[ PPClassifieds_Ads::PERIOD_META ] = $unit;
		}
		$d['meta'] = array_filter( $meta, 'strlen' );
		if ( is_numeric( self::m( $sid, 'latitude' ) ) && is_numeric( self::m( $sid, 'longitude' ) ) ) {
			$d['lat'] = self::m( $sid, 'latitude' );
			$d['lng'] = self::m( $sid, 'longitude' );
		}
		$d['featured'] = '1' === self::m( $sid, 'featured' );
		$d['expires']  = '1' === self::m( $sid, 'never_expires' ) ? 0 : self::when( self::m( $sid, 'expiry_date' ) );
		if ( 'rtcl-expired' === $post->post_status ) {
			$d['status']  = 'draft';
			$d['expired'] = true;
		}
		$order          = get_post_meta( $sid, '_rtcl_attachments_order', true );
		$d['image_ids'] = self::photos( $sid, is_array( $order ) ? $order : array() );
		$d['sold']      = '1' === self::m( $sid, '_rtcl_mark_as_sold' );
		return $d;
	}

	/* ===== WPAdverts ===== */

	/**
	 * @param array<string, mixed> $d
	 * @return array<string, mixed>
	 */
	public static function wpadverts( int $sid, WP_Post $post, array $d ): array {
		$d['categories'] = PPClassifieds_Switch::term_paths( $sid, 'advert_category' );
		$place           = self::m( $sid, 'adverts_location' );
		if ( '' !== $place ) {
			$d['locations'] = array( array( $place ) );
		}
		$price     = self::money( self::m( $sid, 'adverts_price' ) );
		$d['meta'] = array_filter(
			array(
				'ct_type' => 'sale',
				'price'   => is_numeric( $price ) && (float) $price > 0 ? $price : '',
				'phone'   => self::m( $sid, 'adverts_phone' ),
				'email'   => self::m( $sid, 'adverts_email' ),
				'city'    => $place,
			),
			'strlen'
		);
		$d['featured'] = '' !== self::m( $sid, 'is_featured' ) && '0' !== self::m( $sid, 'is_featured' );
		$d['expires']  = self::when( self::m( $sid, '_expiration_date' ) );
		if ( 'expired' === $post->post_status ) {
			$d['status']  = 'draft';
			$d['expired'] = true;
		}
		$d['image_ids'] = self::photos( $sid );
		return $d;
	}

	/* ===== AWP Classifieds ===== */

	/**
	 * @param array<string, mixed> $d
	 * @return array<string, mixed>
	 */
	public static function awpcp( int $sid, WP_Post $post, array $d ): array {
		global $wpdb;
		$d['categories'] = PPClassifieds_Switch::term_paths( $sid, 'awpcp_listing_category' );
		$region          = null;
		if ( PPClassifieds_Switch::table_exists( $wpdb->prefix . 'awpcp_ad_regions' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reads the other plugin's own regions table.
			$region = $wpdb->get_row( $wpdb->prepare( "SELECT country, state, city FROM {$wpdb->prefix}awpcp_ad_regions WHERE ad_id = %d LIMIT 1", $sid ) );
		}
		$path = $region ? array_values( array_filter( array( trim( (string) $region->state ), trim( (string) $region->city ) ), 'strlen' ) ) : array();
		if ( $path ) {
			$d['locations'] = array( $path );
		}
		// AWP Classifieds keeps prices in cents.
		$cents     = self::m( $sid, '_awpcp_price' );
		$d['meta'] = array_filter(
			array(
				'ct_type' => 'sale',
				'price'   => is_numeric( $cents ) && (float) $cents > 0 ? (string) ( (float) $cents / 100 ) : '',
				'phone'   => self::m( $sid, '_awpcp_contact_phone' ),
				'email'   => self::m( $sid, '_awpcp_contact_email' ),
				'website' => self::m( $sid, '_awpcp_website_url' ),
				'city'    => $region ? trim( (string) $region->city ) : '',
				'region'  => $region ? trim( (string) $region->state ) : '',
				'country' => $region ? trim( (string) $region->country ) : '',
			),
			'strlen'
		);
		$d['featured'] = '1' === self::m( $sid, '_awpcp_is_featured' );
		$d['expires']  = self::when( self::m( $sid, '_awpcp_end_date' ) );
		if ( '' !== self::m( $sid, '_awpcp_disabled_date' ) || '1' === self::m( $sid, '_awpcp_expired' ) ) {
			$d['status'] = 'draft';
		}
		$d['image_ids'] = self::photos( $sid );
		return $d;
	}

	/**
	 * After an ad is copied: keep it sold if it was sold there.
	 *
	 * @param array<string, mixed> $d
	 */
	public static function after( int $id, array $d ): void {
		if ( ! empty( $d['sold'] ) ) {
			PPClassifieds_Ads::set_sold( $id, true );
		}
	}
}

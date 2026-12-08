<?php
/**
 * Settings store, defaults and (strict) sanitisation.
 *
 * Every value a user can enter is validated to a known shape here. Users never
 * supply markup or scripts — only identifiers and configuration values — and
 * anything that does not match the expected format is discarded. The actual ad
 * markup is generated from fixed templates in TLAds_Networks.
 *
 * @package TruceLabelAds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TLAds_Settings {

	/**
	 * Runtime cache.
	 *
	 * @var array|null
	 */
	protected static $cache = null;

	/**
	 * Supported networks (keys used in storage and templates).
	 *
	 * @return array
	 */
	public static function networks() {
		return array( 'adsense', 'adsense_auto', 'gam', 'medianet', 'ezoic', 'direct', 'affiliate' );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'version' => TLADS_VERSION,
			'units'   => array(),
			'global'  => array(
				'insertion_enabled' => 1,
				'default_label'     => '',
			),
		);
	}

	/**
	 * A single default ad unit.
	 *
	 * @param int $id Unit id.
	 * @return array
	 */
	public static function default_unit( $id ) {
		return array(
			'id'             => (int) $id,
			'name'           => sprintf( 'Ad %d', (int) $id ),
			'enabled'        => 0,
			'network'        => 'adsense',

			// AdSense.
			'adsense_pub'    => '',
			'adsense_slot'   => '',
			'adsense_format' => 'auto',

			// Google Ad Manager (GPT).
			'gam_network'    => '',
			'gam_path'       => '',
			'gam_sizes'      => '300x250',

			// Media.net.
			'medianet_cid'   => '',
			'medianet_tag'   => '',
			'medianet_size'  => '300x250',

			// Ezoic.
			'ezoic_id'       => '',

			// Direct / affiliate banner.
			'banner_img'     => '',
			'banner_url'     => '',
			'banner_alt'     => '',
			'banner_w'       => 0,
			'banner_h'       => 0,
			'banner_rel'     => 'sponsored',

			// Placement.
			'placement'      => 'manual',
			'paragraph'      => 2,
			'post_types'     => array( 'post' ),

			// Display.
			'align'          => 'center',
			'label'          => '',
			'show_desktop'   => 1,
			'show_tablet'    => 1,
			'show_mobile'    => 1,
			'margin'         => 16,
		);
	}

	/**
	 * Read all settings.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$stored = get_option( TLADS_OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		self::$cache = wp_parse_args( $stored, self::defaults() );
		if ( ! isset( self::$cache['units'] ) || ! is_array( self::$cache['units'] ) ) {
			self::$cache['units'] = array();
		}
		if ( ! isset( self::$cache['global'] ) || ! is_array( self::$cache['global'] ) ) {
			self::$cache['global'] = self::defaults()['global'];
		}
		return self::$cache;
	}

	/**
	 * Global value.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function global_get( $key, $default = '' ) {
		$all = self::all();
		return isset( $all['global'][ $key ] ) ? $all['global'][ $key ] : $default;
	}

	/**
	 * All units.
	 *
	 * @return array
	 */
	public static function units() {
		$all = self::all();
		return $all['units'];
	}

	/**
	 * One unit by id.
	 *
	 * @param int $id Id.
	 * @return array|null
	 */
	public static function unit( $id ) {
		$units = self::units();
		return isset( $units[ (int) $id ] ) ? $units[ (int) $id ] : null;
	}

	/**
	 * Persist settings (expects already-sanitised data).
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	public static function save( array $settings ) {
		self::$cache = null;
		update_option( TLADS_OPTION, $settings );
	}

	/**
	 * Next free unit id.
	 *
	 * @return int
	 */
	public static function next_id() {
		$units = self::units();
		$max   = 0;
		foreach ( array_keys( $units ) as $id ) {
			$max = max( $max, (int) $id );
		}
		return $max + 1;
	}

	/* --------------------------------------------------------------------- */
	/* Sanitisation                                                           */
	/* --------------------------------------------------------------------- */

	/**
	 * Sanitise a full settings array.
	 *
	 * @param array $input Raw settings.
	 * @return array
	 */
	public static function sanitize( array $input ) {
		$clean              = self::defaults();
		$clean['version']   = TLADS_VERSION;

		$clean['global']['insertion_enabled'] = empty( $input['global']['insertion_enabled'] ) ? 0 : 1;
		$clean['global']['default_label']      = isset( $input['global']['default_label'] ) ? sanitize_text_field( $input['global']['default_label'] ) : '';

		$clean['units'] = array();
		if ( ! empty( $input['units'] ) && is_array( $input['units'] ) ) {
			foreach ( $input['units'] as $id => $unit ) {
				$id = (int) $id;
				if ( $id < 1 ) {
					continue;
				}
				$clean['units'][ $id ] = self::sanitize_unit( $id, (array) $unit );
			}
		}

		return $clean;
	}

	/**
	 * Sanitise one ad unit, validating each network's identifiers.
	 *
	 * @param int   $id Unit id.
	 * @param array $u  Raw unit.
	 * @return array
	 */
	public static function sanitize_unit( $id, array $u ) {
		$out = self::default_unit( $id );

		$out['name']    = isset( $u['name'] ) && '' !== trim( (string) $u['name'] ) ? sanitize_text_field( $u['name'] ) : $out['name'];
		$out['enabled'] = empty( $u['enabled'] ) ? 0 : 1;
		$out['network'] = self::enum( isset( $u['network'] ) ? $u['network'] : '', self::networks(), 'adsense' );

		// --- AdSense ---
		$out['adsense_pub']    = self::digits( isset( $u['adsense_pub'] ) ? $u['adsense_pub'] : '', 10, 20 );
		$out['adsense_slot']   = self::digits( isset( $u['adsense_slot'] ) ? $u['adsense_slot'] : '', 6, 20 );
		$out['adsense_format'] = self::enum( isset( $u['adsense_format'] ) ? $u['adsense_format'] : '', array( 'auto', 'rectangle', 'leaderboard', 'skyscraper', 'in_article' ), 'auto' );

		// --- Google Ad Manager ---
		$out['gam_network'] = self::digits( isset( $u['gam_network'] ) ? $u['gam_network'] : '', 4, 20 );
		$out['gam_path']    = self::gam_path( isset( $u['gam_path'] ) ? $u['gam_path'] : '' );
		$out['gam_sizes']   = self::sizes( isset( $u['gam_sizes'] ) ? $u['gam_sizes'] : '', '300x250' );

		// --- Media.net ---
		$out['medianet_cid']  = self::alnum( isset( $u['medianet_cid'] ) ? $u['medianet_cid'] : '', 6, 30 );
		$out['medianet_tag']  = self::digits( isset( $u['medianet_tag'] ) ? $u['medianet_tag'] : '', 6, 20 );
		$out['medianet_size'] = self::one_size( isset( $u['medianet_size'] ) ? $u['medianet_size'] : '', '300x250' );

		// --- Ezoic ---
		$out['ezoic_id'] = self::digits( isset( $u['ezoic_id'] ) ? $u['ezoic_id'] : '', 1, 10 );

		// --- Direct / affiliate banner ---
		$out['banner_img'] = self::url( isset( $u['banner_img'] ) ? $u['banner_img'] : '' );
		$out['banner_url'] = self::url( isset( $u['banner_url'] ) ? $u['banner_url'] : '' );
		$out['banner_alt'] = isset( $u['banner_alt'] ) ? sanitize_text_field( $u['banner_alt'] ) : '';
		$out['banner_w']   = self::int_range( isset( $u['banner_w'] ) ? $u['banner_w'] : 0, 0, 2000 );
		$out['banner_h']   = self::int_range( isset( $u['banner_h'] ) ? $u['banner_h'] : 0, 0, 2000 );
		$out['banner_rel'] = self::enum( isset( $u['banner_rel'] ) ? $u['banner_rel'] : '', array( 'sponsored', 'nofollow', 'none' ), 'sponsored' );

		// --- Placement ---
		$out['placement'] = self::enum( isset( $u['placement'] ) ? $u['placement'] : '', array( 'manual', 'before_content', 'after_content', 'both_content', 'after_paragraph', 'header', 'footer' ), 'manual' );
		$out['paragraph'] = self::int_range( isset( $u['paragraph'] ) ? $u['paragraph'] : 2, 1, 50 );

		$out['post_types'] = array();
		if ( ! empty( $u['post_types'] ) && is_array( $u['post_types'] ) ) {
			$valid = array_keys( get_post_types( array( 'public' => true ), 'names' ) );
			foreach ( $u['post_types'] as $pt ) {
				$pt = sanitize_key( $pt );
				if ( in_array( $pt, $valid, true ) ) {
					$out['post_types'][] = $pt;
				}
			}
		}
		if ( empty( $out['post_types'] ) ) {
			$out['post_types'] = array( 'post' );
		}

		// --- Display ---
		$out['align']        = self::enum( isset( $u['align'] ) ? $u['align'] : '', array( 'center', 'left', 'right', 'none' ), 'center' );
		$out['label']        = isset( $u['label'] ) ? sanitize_text_field( $u['label'] ) : '';
		$out['show_desktop'] = empty( $u['show_desktop'] ) ? 0 : 1;
		$out['show_tablet']  = empty( $u['show_tablet'] ) ? 0 : 1;
		$out['show_mobile']  = empty( $u['show_mobile'] ) ? 0 : 1;
		$out['margin']       = self::int_range( isset( $u['margin'] ) ? $u['margin'] : 16, 0, 200 );

		return $out;
	}

	/* --------------------------------------------------------------------- */
	/* Field validators                                                       */
	/* --------------------------------------------------------------------- */

	/**
	 * Keep only digits, enforce a length range, else return ''.
	 *
	 * @param string $value Raw.
	 * @param int    $min   Min length.
	 * @param int    $max   Max length.
	 * @return string
	 */
	public static function digits( $value, $min, $max ) {
		$digits = preg_replace( '/\D+/', '', (string) $value );
		$len    = strlen( $digits );
		if ( $len < $min || $len > $max ) {
			return '';
		}
		return $digits;
	}

	/**
	 * Alphanumeric token (Media.net customer id style), length-checked.
	 *
	 * @param string $value Raw.
	 * @param int    $min   Min length.
	 * @param int    $max   Max length.
	 * @return string
	 */
	public static function alnum( $value, $min, $max ) {
		$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) $value );
		$len   = strlen( $token );
		if ( $len < $min || $len > $max ) {
			return '';
		}
		return $token;
	}

	/**
	 * Validate a GAM ad unit path: /networkcode/Name/Sub allowed chars only.
	 *
	 * @param string $value Raw.
	 * @return string
	 */
	public static function gam_path( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( ! preg_match( '#^[A-Za-z0-9/_.\- ]{1,150}$#', $value ) ) {
			return '';
		}
		return $value;
	}

	/**
	 * Validate one size token "WxH".
	 *
	 * @param string $value   Raw.
	 * @param string $default Fallback.
	 * @return string
	 */
	public static function one_size( $value, $default ) {
		$value = strtolower( trim( (string) $value ) );
		if ( preg_match( '/^(\d{1,4})x(\d{1,4})$/', $value, $m ) ) {
			return ( (int) $m[1] ) . 'x' . ( (int) $m[2] );
		}
		return $default;
	}

	/**
	 * Validate a comma list of sizes "300x250,728x90".
	 *
	 * @param string $value   Raw.
	 * @param string $default Fallback.
	 * @return string
	 */
	public static function sizes( $value, $default ) {
		$parts = explode( ',', (string) $value );
		$out   = array();
		foreach ( $parts as $p ) {
			$one = self::one_size( $p, '' );
			if ( '' !== $one ) {
				$out[] = $one;
			}
		}
		return empty( $out ) ? $default : implode( ',', array_slice( $out, 0, 6 ) );
	}

	/**
	 * Validate a URL (http/https only), else ''.
	 *
	 * @param string $value Raw.
	 * @return string
	 */
	public static function url( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		$url = esc_url_raw( $value, array( 'http', 'https' ) );
		return $url ? $url : '';
	}

	/**
	 * Clamp an integer.
	 *
	 * @param mixed $value Raw.
	 * @param int   $min   Min.
	 * @param int   $max   Max.
	 * @return int
	 */
	public static function int_range( $value, $min, $max ) {
		$n = (int) $value;
		if ( $n < $min ) {
			$n = $min;
		}
		if ( $n > $max ) {
			$n = $max;
		}
		return $n;
	}

	/**
	 * Whitelist a value.
	 *
	 * @param string $value   Raw.
	 * @param array  $allowed Allowed values.
	 * @param string $default Fallback.
	 * @return string
	 */
	public static function enum( $value, array $allowed, $default ) {
		$value = is_string( $value ) ? $value : '';
		return in_array( $value, $allowed, true ) ? $value : $default;
	}
}

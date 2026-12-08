<?php
/**
 * Settings schema, defaults, sanitizing and migrations.
 *
 * Everything lives in one autoloaded option. Partial updates are deep-merged:
 * associative arrays merge key by key, lists are replaced as a whole.
 *
 * @package BrigadeThemes\SocialShare
 */

namespace BrigadeThemes\SocialShare;

defined( 'ABSPATH' ) || exit;

class Settings {

	const OPTION         = 'brigade_share_settings';
	const SCHEMA_VERSION = 1;

	/** @var array|null */
	private $cache = null;

	public static function defaults() {
		return array(
			'version'         => self::SCHEMA_VERSION,
			'networks'        => array(
				array( 'id' => 'facebook', 'label' => '', 'device' => 'all' ),
				array( 'id' => 'x', 'label' => '', 'device' => 'all' ),
				array( 'id' => 'linkedin', 'label' => '', 'device' => 'all' ),
				array( 'id' => 'whatsapp', 'label' => '', 'device' => 'all' ),
				array( 'id' => 'pinterest', 'label' => '', 'device' => 'all' ),
				array( 'id' => 'copy', 'label' => '', 'device' => 'all' ),
			),
			'visible_count'   => 5,
			'custom_networks' => array(),
			'placements'      => array(
				'inline'  => array(
					'enabled'    => true,
					'position'   => 'below',
					'title'         => __( 'Share this article', 'brigade-social-share' ),
					'post_types'    => array( 'post' ),
					'networks'      => 'inherit',
					'network_ids'   => array(),
					'design'        => 'inherit',
					'design_custom' => null,
				),
				'sidebar' => array(
					'enabled'    => false,
					'side'       => 'left',
					'offset'     => 200,
					'hide_below' => 1024,
					'show_total' => true,
					'no_overlap'    => true,
					'post_types'    => array( 'post' ),
					'networks'      => 'inherit',
					'network_ids'   => array(),
					'design'        => 'inherit',
					'design_custom' => null,
				),
			),
			'design'          => self::design_defaults(),
			'rules'           => array(
				'post_types'         => array( 'post' ),
				'exclude_categories' => array(),
				'exclude_tags'       => array(),
				'exclude_ids'        => array(),
				'hide_home'          => true,
				'hide_archives'      => true,
				'hide_search'        => true,
				'min_words'          => 0,
				'exclude_roles'      => array(),
			),
			'tools'           => array(
				'delete_on_uninstall' => false,
			),
		);
	}

	public static function design_defaults() {
		return array(
			'preset'       => 'classic',
			'shape'        => 'rounded',
			'size'         => 'm',
			'style'        => 'solid',
			'layout'       => 'auto',
			'color_mode'   => 'brand',
			'custom_color' => '#232439',
			'hover'        => 'lift',
			'animation'    => 'subtle',
			'labels'       => true,
			'show_count'   => true,
			'native_share' => true,
		);
	}

	/**
	 * Allowed values for enum-like keys. Shared with the admin app and tests.
	 */
	public static function enums() {
		return array(
			'shape'      => array( 'square', 'rounded', 'circle', 'pill' ),
			'size'       => array( 's', 'm', 'l' ),
			'style'      => array( 'solid', 'outline', 'minimal', 'tint', 'tiles' ),
			'layout'     => array( 'auto', 'fill' ),
			'color_mode' => array( 'brand', 'custom', 'mono' ),
			'hover'      => array( 'lift', 'darken', 'grow', 'shine', 'none' ),
			'animation'  => array( 'none', 'subtle', 'lively' ),
			'device'     => array( 'all', 'desktop', 'mobile' ),
			'position'   => array( 'above', 'below', 'both' ),
			'side'       => array( 'left', 'right' ),
			'inherit'    => array( 'inherit', 'custom' ),
			'opens'      => array( 'popup', 'tab', 'same' ),
		);
	}

	public function get() {
		if ( null === $this->cache ) {
			$stored      = get_option( self::OPTION, array() );
			$this->cache = $this->sanitize( is_array( $stored ) ? $stored : array() );
		}
		return $this->cache;
	}

	/**
	 * Read one value with a dotted path, e.g. 'placements.inline.enabled'.
	 */
	public function value( $path, $fallback = null ) {
		$node = $this->get();
		foreach ( explode( '.', $path ) as $key ) {
			if ( ! is_array( $node ) || ! array_key_exists( $key, $node ) ) {
				return $fallback;
			}
			$node = $node[ $key ];
		}
		return $node;
	}

	/**
	 * Merge a partial update into the stored settings and save.
	 *
	 * @param array $partial Changed keys only.
	 * @return array Sanitized full settings.
	 */
	public function update( array $partial ) {
		$merged = self::merge( $this->get(), $partial );
		return $this->replace( $merged );
	}

	public function replace( array $settings ) {
		$clean = $this->sanitize( $settings );
		update_option( self::OPTION, $clean, true );
		$this->cache = $clean;
		return $clean;
	}

	public function reset() {
		return $this->replace( self::defaults() );
	}

	public function maybe_migrate() {
		$stored = get_option( self::OPTION, false );
		if ( ! is_array( $stored ) ) {
			return;
		}
		$version = isset( $stored['version'] ) ? (int) $stored['version'] : 0;
		if ( $version >= self::SCHEMA_VERSION ) {
			return;
		}
		$this->replace( self::migrate( $stored, $version ) );
	}

	/**
	 * Step-by-step migrations. Add a case per schema bump.
	 */
	public static function migrate( array $settings, $from ) {
		// Version 0 → 1: first release, nothing to rename yet.
		$settings['version'] = self::SCHEMA_VERSION;
		return $settings;
	}

	/**
	 * Deep merge: assoc arrays merge, lists (and scalars) replace.
	 */
	public static function merge( array $base, array $partial ) {
		foreach ( $partial as $key => $value ) {
			if ( is_array( $value ) && isset( $base[ $key ] ) && is_array( $base[ $key ] ) && self::is_assoc( $value ) && self::is_assoc( $base[ $key ] ) ) {
				$base[ $key ] = self::merge( $base[ $key ], $value );
			} else {
				$base[ $key ] = $value;
			}
		}
		return $base;
	}

	private static function is_assoc( array $arr ) {
		return array() === $arr ? false : array_keys( $arr ) !== range( 0, count( $arr ) - 1 );
	}

	/**
	 * Sanitize a full settings array against the schema. Unknown keys are dropped.
	 */
	public function sanitize( array $input ) {
		$d   = self::defaults();
		$e   = self::enums();
		$out = array( 'version' => self::SCHEMA_VERSION );

		// Custom networks first so active network ids can reference them.
		$custom = array();
		if ( isset( $input['custom_networks'] ) && is_array( $input['custom_networks'] ) ) {
			foreach ( $input['custom_networks'] as $item ) {
				$clean = self::sanitize_custom_network( $item );
				if ( $clean ) {
					$custom[ $clean['id'] ] = $clean;
				}
			}
		}
		$custom                 = array_slice( array_values( $custom ), 0, self::custom_limit() );
		$out['custom_networks'] = $custom;

		$known = array_merge( array_keys( Networks::builtin() ), wp_list_pluck( $custom, 'id' ) );
		$list  = isset( $input['networks'] ) && is_array( $input['networks'] ) ? $input['networks'] : $d['networks'];
		$seen  = array();
		$nets  = array();
		foreach ( $list as $row ) {
			$id = is_array( $row ) && isset( $row['id'] ) ? sanitize_key( $row['id'] ) : sanitize_key( (string) $row );
			if ( ! in_array( $id, $known, true ) || isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$nets[]      = array(
				'id'     => $id,
				'label'  => is_array( $row ) && isset( $row['label'] ) ? mb_substr( sanitize_text_field( $row['label'] ), 0, 40 ) : '',
				'device' => is_array( $row ) ? self::enum( $row, 'device', $e['device'], 'all' ) : 'all',
			);
		}
		$out['networks'] = $nets;

		$out['visible_count'] = isset( $input['visible_count'] ) ? max( 0, min( 20, (int) $input['visible_count'] ) ) : $d['visible_count'];

		// Placements.
		$p_in              = isset( $input['placements'] ) && is_array( $input['placements'] ) ? $input['placements'] : array();
		$inline_in         = isset( $p_in['inline'] ) && is_array( $p_in['inline'] ) ? $p_in['inline'] : array();
		$side_in           = isset( $p_in['sidebar'] ) && is_array( $p_in['sidebar'] ) ? $p_in['sidebar'] : array();
		$di                = $d['placements']['inline'];
		$ds                = $d['placements']['sidebar'];
		$out['placements'] = array(
			'inline'  => array(
				'enabled'    => self::bool( $inline_in, 'enabled', $di['enabled'] ),
				'position'   => self::enum( $inline_in, 'position', $e['position'], $di['position'] ),
				'title'      => isset( $inline_in['title'] ) ? mb_substr( sanitize_text_field( $inline_in['title'] ), 0, 80 ) : $di['title'],
				'post_types' => self::post_types( $inline_in, $di['post_types'] ),
			) + self::placement_overrides( $inline_in, $known ),
			'sidebar' => array(
				'enabled'    => self::bool( $side_in, 'enabled', $ds['enabled'] ),
				'side'       => self::enum( $side_in, 'side', $e['side'], $ds['side'] ),
				'offset'     => isset( $side_in['offset'] ) ? max( 0, min( 5000, (int) $side_in['offset'] ) ) : $ds['offset'],
				'hide_below' => isset( $side_in['hide_below'] ) ? max( 0, min( 4000, (int) $side_in['hide_below'] ) ) : $ds['hide_below'],
				'show_total' => self::bool( $side_in, 'show_total', $ds['show_total'] ),
				'no_overlap' => self::bool( $side_in, 'no_overlap', $ds['no_overlap'] ),
				'post_types' => self::post_types( $side_in, $ds['post_types'] ),
			) + self::placement_overrides( $side_in, $known ),
		);

		$out['design'] = self::sanitize_design( isset( $input['design'] ) && is_array( $input['design'] ) ? $input['design'] : array() );

		$r_in         = isset( $input['rules'] ) && is_array( $input['rules'] ) ? $input['rules'] : array();
		$dr           = $d['rules'];
		$out['rules'] = array(
			'post_types'         => self::post_types( $r_in, $dr['post_types'] ),
			'exclude_categories' => self::int_list( $r_in, 'exclude_categories' ),
			'exclude_tags'       => self::int_list( $r_in, 'exclude_tags' ),
			'exclude_ids'        => self::int_list( $r_in, 'exclude_ids' ),
			'hide_home'          => self::bool( $r_in, 'hide_home', $dr['hide_home'] ),
			'hide_archives'      => self::bool( $r_in, 'hide_archives', $dr['hide_archives'] ),
			'hide_search'        => self::bool( $r_in, 'hide_search', $dr['hide_search'] ),
			'min_words'          => isset( $r_in['min_words'] ) ? max( 0, min( 100000, (int) $r_in['min_words'] ) ) : 0,
			'exclude_roles'      => isset( $r_in['exclude_roles'] ) && is_array( $r_in['exclude_roles'] ) ? array_values( array_unique( array_map( 'sanitize_key', $r_in['exclude_roles'] ) ) ) : array(),
		);

		$t_in         = isset( $input['tools'] ) && is_array( $input['tools'] ) ? $input['tools'] : array();
		$out['tools'] = array(
			'delete_on_uninstall' => self::bool( $t_in, 'delete_on_uninstall', false ),
		);

		/**
		 * Filter sanitized settings. Pro uses this to add its own keys.
		 *
		 * @param array $out   Sanitized settings.
		 * @param array $input Raw input.
		 */
		return apply_filters( 'brigade_share_sanitize_settings', $out, $input );
	}

	/**
	 * Per-placement networks and design ("inherit" uses the global ones).
	 */
	private static function placement_overrides( array $in, array $known ) {
		$e   = self::enums();
		$ids = isset( $in['network_ids'] ) && is_array( $in['network_ids'] ) ? array_map( 'sanitize_key', $in['network_ids'] ) : array();
		return array(
			'networks'      => self::enum( $in, 'networks', $e['inherit'], 'inherit' ),
			'network_ids'   => array_values( array_unique( array_intersect( $ids, $known ) ) ),
			'design'        => self::enum( $in, 'design', $e['inherit'], 'inherit' ),
			'design_custom' => isset( $in['design_custom'] ) && is_array( $in['design_custom'] ) ? self::sanitize_design( $in['design_custom'] ) : null,
		);
	}

	public static function sanitize_design( array $in ) {
		$d   = self::design_defaults();
		$e   = self::enums();
		$out = array(
			'preset'       => isset( $in['preset'] ) ? sanitize_key( $in['preset'] ) : $d['preset'],
			'shape'        => self::enum( $in, 'shape', $e['shape'], $d['shape'] ),
			'size'         => self::enum( $in, 'size', $e['size'], $d['size'] ),
			'style'        => self::enum( $in, 'style', $e['style'], $d['style'] ),
			'layout'       => self::enum( $in, 'layout', $e['layout'], $d['layout'] ),
			'color_mode'   => self::enum( $in, 'color_mode', $e['color_mode'], $d['color_mode'] ),
			'custom_color' => isset( $in['custom_color'] ) && sanitize_hex_color( $in['custom_color'] ) ? strtolower( sanitize_hex_color( $in['custom_color'] ) ) : $d['custom_color'],
			'hover'        => self::enum( $in, 'hover', $e['hover'], $d['hover'] ),
			'animation'    => self::enum( $in, 'animation', $e['animation'], $d['animation'] ),
			'labels'       => self::bool( $in, 'labels', $d['labels'] ),
			'show_count'   => self::bool( $in, 'show_count', $d['show_count'] ),
			'native_share' => self::bool( $in, 'native_share', $d['native_share'] ),
		);
		return $out;
	}

	/**
	 * Sanitize one custom network. Returns null when unusable.
	 */
	public static function sanitize_custom_network( $item ) {
		if ( ! is_array( $item ) ) {
			return null;
		}
		$name = isset( $item['name'] ) ? mb_substr( sanitize_text_field( $item['name'] ), 0, 40 ) : '';
		$url  = isset( $item['url'] ) ? self::sanitize_url_template( $item['url'] ) : '';
		if ( '' === $name || '' === $url ) {
			return null;
		}
		$id = isset( $item['id'] ) ? sanitize_key( $item['id'] ) : '';
		if ( 0 !== strpos( $id, 'custom-' ) ) {
			$id = 'custom-' . substr( md5( $name . $url ), 0, 8 );
		}
		$color = isset( $item['color'] ) ? sanitize_hex_color( $item['color'] ) : '';
		$e     = self::enums();

		$icon = array( 'type' => 'letters', 'letters' => '', 'viewBox' => '0 0 24 24', 'paths' => array() );
		if ( isset( $item['icon'] ) && is_array( $item['icon'] ) ) {
			$icon['type'] = ( isset( $item['icon']['type'] ) && 'svg' === $item['icon']['type'] ) ? 'svg' : 'letters';
			if ( isset( $item['icon']['letters'] ) ) {
				$icon['letters'] = mb_substr( sanitize_text_field( $item['icon']['letters'] ), 0, 3 );
			}
			if ( isset( $item['icon']['viewBox'] ) && preg_match( '/^[\d.\s-]+$/', $item['icon']['viewBox'] ) ) {
				$icon['viewBox'] = trim( $item['icon']['viewBox'] );
			}
			if ( isset( $item['icon']['paths'] ) && is_array( $item['icon']['paths'] ) ) {
				$icon['paths'] = array_values( array_filter( array_map( array( __CLASS__, 'sanitize_path_data' ), array_slice( $item['icon']['paths'], 0, 20 ) ) ) );
			}
		}
		if ( 'svg' === $icon['type'] && ! $icon['paths'] ) {
			$icon['type'] = 'letters';
		}
		if ( '' === $icon['letters'] ) {
			$icon['letters'] = mb_strtoupper( mb_substr( $name, 0, 2 ) );
		}

		return array(
			'id'            => $id,
			'name'          => $name,
			'label'         => isset( $item['label'] ) ? mb_substr( sanitize_text_field( $item['label'] ), 0, 40 ) : $name,
			'url'           => $url,
			'color'         => $color ? strtolower( $color ) : '#232439',
			'keep_original' => self::bool( $item, 'keep_original', false ),
			'opens'         => self::enum( $item, 'opens', $e['opens'], 'popup' ),
			'icon'          => $icon,
		);
	}

	/**
	 * Allow only http(s), mailto, sms and tel share templates. Placeholders stay literal.
	 */
	public static function sanitize_url_template( $url ) {
		$url = trim( wp_strip_all_tags( (string) $url ) );
		$url = preg_replace( '/[\s"\'<>`]/', '', $url );
		if ( '' === $url || strlen( $url ) > 1000 ) {
			return '';
		}
		if ( ! preg_match( '/^(https?:\/\/|mailto:|sms:|tel:)/i', $url ) ) {
			return '';
		}
		return $url;
	}

	/**
	 * SVG path data allowlist: commands, numbers, separators only.
	 */
	public static function sanitize_path_data( $d ) {
		$d = trim( (string) $d );
		if ( '' === $d || strlen( $d ) > 8000 || ! preg_match( '/^[MmLlHhVvCcSsQqTtAaZz0-9eE.,\s+-]+$/', $d ) ) {
			return '';
		}
		return $d;
	}

	public static function custom_limit() {
		/** Most custom buttons kept (a cap that keeps the settings option a sane size). */
		return max( 1, (int) apply_filters( 'brigade_share_custom_limit', 100 ) );
	}

	private static function bool( array $in, $key, $fallback ) {
		return isset( $in[ $key ] ) ? (bool) rest_sanitize_boolean( $in[ $key ] ) : (bool) $fallback;
	}

	private static function enum( array $in, $key, array $allowed, $fallback ) {
		return isset( $in[ $key ] ) && in_array( $in[ $key ], $allowed, true ) ? $in[ $key ] : $fallback;
	}

	private static function post_types( array $in, array $fallback ) {
		if ( ! isset( $in['post_types'] ) || ! is_array( $in['post_types'] ) ) {
			return $fallback;
		}
		return array_values( array_unique( array_filter( array_map( 'sanitize_key', $in['post_types'] ) ) ) );
	}

	private static function int_list( array $in, $key ) {
		if ( ! isset( $in[ $key ] ) ) {
			return array();
		}
		$raw = is_array( $in[ $key ] ) ? $in[ $key ] : explode( ',', (string) $in[ $key ] );
		return array_values( array_unique( array_filter( array_map( 'absint', $raw ) ) ) );
	}
}

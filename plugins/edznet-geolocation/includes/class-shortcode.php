<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EDZNET_Geo_Shortcode {

	private $api;

	private $assets_registered = false;

	public function __construct( $api ) {
		$this->api = $api;
		add_shortcode( 'edznet_geo', array( $this, 'render' ) );
		add_shortcode( 'edznet_geo_show', array( $this, 'render_show' ) );
		add_shortcode( 'edznet_geo_hide', array( $this, 'render_hide' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_route' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_everywhere' ), 20 );
		add_filter( 'body_class', array( $this, 'body_class' ) );
	}

	public function register_assets() {
		if ( $this->assets_registered ) {
			return;
		}
		$this->assets_registered = true;

		wp_register_style(
			'edznet-geo',
			EDZNET_GEO_URL . 'css/geo.css',
			array(),
			EDZNET_GEO_VERSION
		);
		wp_register_script(
			'edznet-geo',
			EDZNET_GEO_URL . 'js/geo.js',
			array(),
			EDZNET_GEO_VERSION,
			true
		);
		wp_localize_script( 'edznet-geo', 'edznetGeo', array( 'rest' => esc_url_raw( rest_url( 'edznet-geo/v1/lookup' ) ) ) );
	}

	/**
	 * Country classes ("edznet-geo-show-za") can be added to any element in any page builder,
	 * so the small front-end script and stylesheet load on every page. The script only contacts
	 * the site's lookup route when the page uses a country class, shortcode, block or widget.
	 * Return false from the edznet_geo_load_everywhere filter to load them only with a shortcode,
	 * block, widget or builder module.
	 */
	public function enqueue_everywhere() {
		if ( ! apply_filters( 'edznet_geo_load_everywhere', true ) ) {
			return;
		}
		$this->enqueue_assets();
	}

	/**
	 * Page builders show every element while editing.
	 *
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	public function body_class( $classes ) {
		if ( edznet_geo_builder_editing() ) {
			$classes[] = 'edznet-geo-editing';
		}
		return $classes;
	}

	public function enqueue_assets() {
		$this->register_assets();
		wp_enqueue_style( 'edznet-geo' );
		wp_enqueue_script( 'edznet-geo' );
	}

	public function register_rest_route() {
		register_rest_route( 'edznet-geo/v1', '/lookup', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'rest_lookup' ),
			'permission_callback' => '__return_true',
		) );
	}

	public function render( $atts ) {
		$atts = shortcode_atts(
			array(
				'fields' => 'flag,country,city,region,isp,timezone,currency',
				'class'  => '',
			),
			$atts,
			'edznet_geo'
		);

		$out = '<div class="edznet-geo-loading" data-edznet-geo-fields="' . esc_attr( $atts['fields'] ) . '" data-edznet-geo-class="' . esc_attr( $atts['class'] ) . '" data-edznet-geo-rest="' . esc_url( rest_url( 'edznet-geo/v1/lookup' ) ) . '"></div>';

		$this->enqueue_assets();

		return $out;
	}

	public function render_show( $atts, $content ) {
		$atts = shortcode_atts(
			array( 'country' => '' ),
			$atts,
			'edznet_geo_show'
		);

		if ( empty( $atts['country'] ) ) {
			return wp_kses_post( do_shortcode( $content ) );
		}

		$countries = array_map( 'trim', explode( ',', $atts['country'] ) );

		$out = '<div data-edznet-geo-show="' . esc_attr( implode( ',', $countries ) ) . '" data-edznet-geo-rest="' . esc_url( rest_url( 'edznet-geo/v1/lookup' ) ) . '" style="display:none">' . wp_kses_post( do_shortcode( $content ) ) . '</div>';

		$this->enqueue_assets();

		return $out;
	}

	public function render_hide( $atts, $content ) {
		$atts = shortcode_atts(
			array( 'country' => '' ),
			$atts,
			'edznet_geo_hide'
		);

		if ( empty( $atts['country'] ) ) {
			return wp_kses_post( do_shortcode( $content ) );
		}

		$countries = array_map( 'trim', explode( ',', $atts['country'] ) );

		$out = '<div data-edznet-geo-hide="' . esc_attr( implode( ',', $countries ) ) . '" data-edznet-geo-rest="' . esc_url( rest_url( 'edznet-geo/v1/lookup' ) ) . '">' . wp_kses_post( do_shortcode( $content ) ) . '</div>';

		$this->enqueue_assets();

		return $out;
	}

	public function rest_lookup( $request ) {
		EDZNET_Geo_Debug::log( 'rest_lookup() fired' );

		$rate = $this->check_rate_limit();
		if ( is_wp_error( $rate ) ) {
			EDZNET_Geo_Debug::log( 'rest_lookup aborted: rate limited' );
			return new WP_REST_Response( array(
				'html'         => '',
				'country_code' => '',
				'country_name' => '',
			), 429 );
		}

		if ( ! $this->api->has_key() ) {
			EDZNET_Geo_Debug::log( 'rest_lookup aborted: no API key configured' );
			return new WP_REST_Response( array(
				'html'         => '',
				'country_code' => '',
				'country_name' => '',
			), 200 );
		}

		$ip   = $this->get_visitor_ip();
		$data = $this->api->lookup( $ip );

		if ( is_wp_error( $data ) || ! is_array( $data ) ) {
			$reason = is_wp_error( $data ) ? $data->get_error_message() : 'invalid response';
			EDZNET_Geo_Debug::log( "rest_lookup aborted: API lookup failed for {$ip} - {$reason}" );
			return new WP_REST_Response( array(
				'html'         => '',
				'country_code' => '',
				'country_name' => '',
			), 200 );
		}

		$fields = $request->get_param( 'fields' );
		if ( empty( $fields ) ) {
			$fields = 'flag,country,city,region,isp,timezone,currency';
		}
		$class = $request->get_param( 'class' );
		if ( empty( $class ) ) {
			$class = '';
		}

		$html = $this->build_geo_html( $data, $fields, $class );

		return new WP_REST_Response( array(
			'html'           => $html,
			'country_code'   => $data['country_code'] ?? $data['country'] ?? '',
			'country_name'   => $data['country'] ?? $data['country_name'] ?? '',
			'continent'      => $data['continent'] ?? '',
			'continent_name' => $data['continent_name'] ?? '',
		), 200 );
	}

	private function check_rate_limit() {
		$global = get_transient( 'edznet_geo_rate_global' );
		if ( ! is_array( $global ) || empty( $global['start'] ) ) {
			$global = array( 'count' => 0, 'start' => time() );
		}
		if ( time() - (int) $global['start'] >= 60 ) {
			$global = array( 'count' => 0, 'start' => time() );
		}
		$global['count']++;
		if ( $global['count'] > EDZNET_GEO_RATE_GLOBAL_LIMIT ) {
			EDZNET_Geo_Debug::log( 'check_rate_limit() blocked site-wide: ' . $global['count'] . ' requests in window' );
			return new WP_Error( 'rate_limited', 'Too many requests' );
		}
		set_transient( 'edznet_geo_rate_global', $global, 60 );

		return true;
	}

	private function build_geo_html( $data, $fields_str, $class ) {
		$fields = array_map( 'trim', explode( ',', $fields_str ) );
		$parts  = array();

		foreach ( $fields as $field ) {
			switch ( $field ) {
				case 'flag':
					$flag = $data['flag'] ?? $data['flag_url'] ?? '';
					if ( $flag ) {
						$img = 0 === strpos( $flag, 'http' )
							? '<img src="' . esc_url( $flag ) . '" alt="" class="edznet-geo-flag" width="32" height="32" />'
							: '<span class="edznet-geo-flag">' . esc_html( $flag ) . '</span>';
						$parts[] = $img;
					}
					break;
				case 'country':
					$name = $data['country'] ?? $data['country_name'] ?? '';
					if ( $name ) {
						$parts[] = '<span class="edznet-geo-country">' . esc_html( $name ) . '</span>';
					}
					break;
				case 'city':
					$city = $data['city'] ?? '';
					if ( $city ) {
						$parts[] = '<span class="edznet-geo-city">' . esc_html( $city ) . '</span>';
					}
					break;
				case 'region':
					$region = $data['region'] ?? $data['state'] ?? '';
					if ( $region ) {
						$parts[] = '<span class="edznet-geo-region">' . esc_html( $region ) . '</span>';
					}
					break;
				case 'isp':
					$isp = $data['isp'] ?? $data['org'] ?? $data['asn_org'] ?? '';
					if ( $isp ) {
						$parts[] = '<span class="edznet-geo-isp">' . esc_html( $isp ) . '</span>';
					}
					break;
				case 'timezone':
					$tz = $data['timezone'] ?? $data['tz'] ?? '';
					if ( $tz ) {
						$parts[] = '<span class="edznet-geo-timezone">' . esc_html( $tz ) . '</span>';
					}
					break;
				case 'currency':
					$cur = $data['currency'] ?? $data['currency_code'] ?? '';
					if ( $cur ) {
						$parts[] = '<span class="edznet-geo-currency">' . esc_html( $cur ) . '</span>';
					}
					break;
				case 'continent':
					$cont = $data['continent_name'] ?? $data['continent'] ?? '';
					if ( $cont ) {
						$parts[] = '<span class="edznet-geo-continent">' . esc_html( $cont ) . '</span>';
					}
					break;
				case 'postal':
					$pc = $data['post_code'] ?? $data['postal'] ?? '';
					if ( $pc ) {
						$parts[] = '<span class="edznet-geo-postal">' . esc_html( $pc ) . '</span>';
					}
					break;
				case 'coordinates':
					$lat = $data['lat'] ?? $data['latitude'] ?? '';
					$lon = $data['lon'] ?? $data['longitude'] ?? '';
					if ( $lat && $lon ) {
						$val = number_format( (float) $lat, 4 ) . ', ' . number_format( (float) $lon, 4 );
						$parts[] = '<span class="edznet-geo-coordinates">' . esc_html( $val ) . '</span>';
					}
					break;
				case 'asn':
					$asn = $data['asn'] ?? '';
					if ( $asn ) {
						$parts[] = '<span class="edznet-geo-asn">AS' . esc_html( $asn ) . '</span>';
					}
					break;
				case 'connection':
					$ct = $data['connection_type'] ?? '';
					if ( $ct ) {
						$parts[] = '<span class="edznet-geo-connection">' . esc_html( $ct ) . '</span>';
					}
					break;
				case 'proxy':
					$is_p = ! empty( $data['is_proxy'] );
					if ( $is_p ) {
						$parts[] = '<span class="edznet-geo-proxy">Proxy/VPN</span>';
					}
					break;
				case 'currency_symbol':
					$sym = $data['currency_symbol'] ?? '';
					if ( $sym ) {
						$parts[] = '<span class="edznet-geo-currency-symbol">' . esc_html( $sym ) . '</span>';
					}
					break;
			}
		}

		if ( empty( $parts ) ) {
			return '';
		}

		$cls = 'edznet-geo' . ( $class ? ' ' . esc_attr( $class ) : '' );
		return '<div class="' . $cls . '">' . implode( ' ', $parts ) . '</div>';
	}

	private function get_visitor_ip() {
		// Forwarding headers are only trusted from Cloudflare, a local proxy or a listed trusted proxy.
		return edznet_geo_visitor_ip();
	}
}

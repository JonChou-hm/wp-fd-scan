<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Address_Picker {

	public static function init() {

		if ( ! hupiko_on( 'hupiko_address_picker_enabled' ) ) {
			return;
		}

		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'checkout_fields' ), 20 );

		add_filter( 'woocommerce_get_country_locale', array( __CLASS__, 'country_locale' ), 100 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'checkout_assets' ) );

		add_filter( 'woocommerce_checkout_posted_data', array( __CLASS__, 'enforce_posted_consistency' ), 15 );

		add_filter( 'woocommerce_checkout_posted_data', array( __CLASS__, 'strip_posted_neighborhood' ), 20 );

		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'inject_neighborhood' ), 5, 2 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_neighborhood' ), 20, 2 );

		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'relax_neighborhood' ), 20, 2 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );

		add_filter( 'woocommerce_billing_fields', array( __CLASS__, 'account_fields' ), 20, 2 );
		add_filter( 'woocommerce_shipping_fields', array( __CLASS__, 'account_fields' ), 20, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'account_assets' ) );

		add_filter( 'woocommerce_process_myaccount_field_billing_address_1', array( __CLASS__, 'strip_account_address' ), 10 );
		add_filter( 'woocommerce_process_myaccount_field_shipping_address_1', array( __CLASS__, 'strip_account_address' ), 10 );

		add_filter( 'woocommerce_process_myaccount_field_billing_neighborhood', array( __CLASS__, 'sanitize_account_neighborhood' ), 10 );
		add_filter( 'woocommerce_process_myaccount_field_shipping_neighborhood', array( __CLASS__, 'sanitize_account_neighborhood' ), 10 );

		add_action( 'woocommerce_checkout_update_customer', array( __CLASS__, 'sync_customer_neighborhood' ), 10, 2 );
	}

	public static function load_data() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$file  = HUPIKO_DIR . 'data/tr-address.json';
		$cache = array( 'iller' => array() );
		if ( is_readable( $file ) ) {
			$json = json_decode( file_get_contents( $file ), true );
			if ( is_array( $json ) && ! empty( $json['iller'] ) ) {
				$cache = $json;
			}
		}
		return $cache;
	}

	public static function normalize( $value ) {
		$value = mb_strtolower( (string) $value, 'UTF-8' );
		$map   = array( 'ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'i' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u', 'â' => 'a', 'î' => 'i', 'û' => 'u' );
		$value = strtr( $value, $map );
		return preg_replace( '/[^a-z0-9]+/', '', $value );
	}

	public static function resolve_province( $value ) {
		$data  = self::load_data();
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return null;
		}

		$plate = null;
		if ( preg_match( '/^TR(\d{1,2})$/i', $value, $m ) ) {
			$plate = str_pad( $m[1], 2, '0', STR_PAD_LEFT );
		} elseif ( preg_match( '/^\d{1,2}$/', $value ) ) {
			$plate = str_pad( $value, 2, '0', STR_PAD_LEFT );
		}

		$normalized = self::normalize( $value );
		foreach ( $data['iller'] as $province ) {
			if ( null !== $plate && isset( $province['plaka'] ) && $province['plaka'] === $plate ) {
				return $province;
			}
			if ( null === $plate && self::normalize( $province['il'] ) === $normalized ) {
				return $province;
			}
		}
		return null;
	}

	public static function check_neighborhood_consistency( $province, $district, $value ) {
		$value         = trim( (string) $value );
		$province_data = self::resolve_province( $province );
		if ( ! $province_data || '' === trim( (string) $district ) || '' === $value ) {
			return array( 'status' => 'free', 'value' => $value );
		}
		$district_normalized = self::normalize( $district );
		foreach ( $province_data['ilceler'] as $entry ) {
			if ( self::normalize( $entry['ilce'] ) !== $district_normalized ) {
				continue;
			}
			if ( empty( $entry['mahalleler'] ) ) {
				return array( 'status' => 'free', 'value' => $value );
			}
			$plain    = self::normalize( $value );
			$stripped = self::normalize( preg_replace( '/\s+(mah\.?|mh\.?|mahalle(?:si)?)\s*$/iu', '', $value ) );
			foreach ( $entry['mahalleler'] as $neighborhood ) {
				$candidate = self::normalize( $neighborhood );
				if ( $candidate === $plain || $candidate === $stripped ) {
					return array( 'status' => 'canonical', 'value' => $neighborhood );
				}
			}
			return array( 'status' => 'invalid', 'value' => '' );
		}
		return array( 'status' => 'free', 'value' => $value );
	}

	public static function district_has_neighborhoods( $province, $district ) {
		$province_data = self::resolve_province( $province );
		if ( ! $province_data || empty( $district ) ) {
			return false;
		}
		$normalized = self::normalize( $district );
		foreach ( $province_data['ilceler'] as $entry ) {
			if ( self::normalize( $entry['ilce'] ) === $normalized ) {
				return ! empty( $entry['mahalleler'] );
			}
		}
		return false;
	}

	public static function neighborhood_label( $name ) {
		$parts = preg_split( '/\s+/u', trim( $name ) );
		$last  = mb_strtolower( (string) end( $parts ), 'UTF-8' );
		$types = array(
			'mah', 'mah.', 'mahalle', 'mahallesi', 'mh', 'mh.', 'köy', 'köyü',
			'yaylası', 'mezrası', 'mücavir', 'osb', 'sanayi', 'sitesi', 'bağları', 'çiftliği', 'iskelesi',
		);
		return in_array( $last, $types, true ) ? $name : $name . ' Mah.';
	}

	public static function register_rest() {

		register_rest_route( 'hupiko/v1', '/address', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'address_endpoint' ),
			'permission_callback' => '__return_true',
			'args'                => array(
				'il'   => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
				'ilce' => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
			),
		) );
	}

	public static function address_endpoint( $request ) {
		$province = $request->get_param( 'il' );
		$district = $request->get_param( 'ilce' );

		$respond = function ( $payload ) {
			$response = new WP_REST_Response( $payload, 200 );
			$response->header( 'Cache-Control', 'public, max-age=86400' );
			return $response;
		};

		if ( empty( $province ) ) {
			return $respond( array( 'ilceler' => array(), 'mahalleler' => array() ) );
		}

		$province_data = self::resolve_province( $province );
		if ( ! $province_data ) {
			return $respond( array( 'ilceler' => array(), 'mahalleler' => array() ) );
		}

		if ( empty( $district ) ) {
			$districts = array();
			foreach ( $province_data['ilceler'] as $entry ) {
				$districts[] = $entry['ilce'];
			}
			return $respond( array( 'ilceler' => $districts ) );
		}

		$normalized = self::normalize( $district );
		foreach ( $province_data['ilceler'] as $entry ) {
			if ( self::normalize( $entry['ilce'] ) === $normalized ) {
				return $respond( array( 'mahalleler' => $entry['mahalleler'] ) );
			}
		}
		return $respond( array( 'mahalleler' => array() ) );
	}

	public static function country_locale( $locale ) {
		$locale['TR']['state']['class'] = array( 'form-row-first' );
		$locale['TR']['city']['class']  = array( 'form-row-last' );

		$locale['TR']['state']['label'] = __( 'Province', 'hupiko' );
		$locale['TR']['city']['label']  = __( 'District', 'hupiko' );
		return $locale;
	}

	public static function checkout_fields( $fields ) {
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			$fields[ $group ] = self::group_fields( $fields[ $group ], $group );
		}
		return $fields;
	}

	public static function group_fields( $group_fields, $group, $neighborhood_required = true ) {
		if ( isset( $group_fields[ $group . '_city' ] ) ) {
			$group_fields[ $group . '_city' ]['label']       = __( 'District', 'hupiko' );
			$group_fields[ $group . '_city' ]['input_class'] = array( 'hupiko-ilce' );
		}

		if ( ! isset( $group_fields[ $group . '_neighborhood' ] ) ) {
			$group_fields[ $group . '_neighborhood' ] = array(
				'type'        => 'text',
				'label'       => __( 'Neighborhood', 'hupiko' ),

				'required'    => $neighborhood_required,
				'placeholder' => __( 'Neighborhood', 'hupiko' ),
				'input_class' => array( 'hupiko-mahalle' ),

				'priority'    => max(
					isset( $group_fields[ $group . '_city' ]['priority'] ) ? (int) $group_fields[ $group . '_city' ]['priority'] : 70,
					isset( $group_fields[ $group . '_state' ]['priority'] ) ? (int) $group_fields[ $group . '_state' ]['priority'] : 80
				) + 1,
				'class'       => array( 'form-row-wide' ),
			);
		}
		return $group_fields;
	}

	public static function checkout_assets() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}

		if ( is_wc_endpoint_url() ) {
			return;
		}
		$checkout_page = wc_get_page_id( 'checkout' );
		if ( $checkout_page > 0 && has_block( 'woocommerce/checkout', $checkout_page ) ) {
			return;
		}

		self::enqueue_picker_script( array( 'jquery', 'selectWoo', 'wc-country-select', 'wc-address-i18n', 'wc-checkout' ) );
	}

	private static function enqueue_picker_script( $deps ) {

		$json_file = HUPIKO_DIR . 'data/tr-address.json';
		$mtime     = is_readable( $json_file ) ? (int) filemtime( $json_file ) : 0;
		$cached    = get_transient( 'hupiko_addr_provinces' );
		if ( is_array( $cached ) && $mtime === ( $cached['mtime'] ?? -1 ) && ! empty( $cached['iller'] ) ) {
			$provinces = $cached['iller'];
		} else {
			$data      = self::load_data();
			$provinces = array();

			foreach ( $data['iller'] as $province ) {
				$districts = array();
				foreach ( $province['ilceler'] as $entry ) {
					$districts[] = $entry['ilce'];
				}
				$provinces[] = array(
					'il'      => $province['il'],
					'plaka'   => isset( $province['plaka'] ) ? $province['plaka'] : '',
					'ilceler' => $districts,
				);
			}
			if ( $provinces ) {
				set_transient( 'hupiko_addr_provinces', array( 'mtime' => $mtime, 'iller' => $provinces ), WEEK_IN_SECONDS );
			}
		}

		$src  = HUPIKO_URL . 'assets/checkout-address.js';
		$file = HUPIKO_DIR . 'assets/checkout-address.js';

		$ver  = is_readable( $file ) ? (string) filemtime( $file ) : HUPIKO_VERSION;
		wp_enqueue_script( 'hupiko-checkout-address', $src, $deps, $ver, true );
		wp_localize_script( 'hupiko-checkout-address', 'HupikoAddr', array(
			'endpoint' => esc_url_raw( rest_url( 'hupiko/v1/address' ) ),
			'iller'    => $provinces,
			'i18n'     => array(
				'noResults'           => __( 'No results found', 'hupiko' ),
				'selectDistrict'      => __( 'Select district', 'hupiko' ),
				'selectProvinceFirst' => __( 'Select a province first', 'hupiko' ),
				'selectNeighborhood'  => __( 'Select neighborhood', 'hupiko' ),
				'selectDistrictFirst' => __( 'Select a district first', 'hupiko' ),
				'neighborhood'        => __( 'Neighborhood', 'hupiko' ),
			),
		) );

		wp_register_style( 'hupiko-address-picker', false, array(), HUPIKO_VERSION );
		wp_enqueue_style( 'hupiko-address-picker' );
		wp_add_inline_style( 'hupiko-address-picker',
			'.theme-storefront .form-row .select2-container--default .select2-selection--single{'
			. 'background-color:#f2f2f2;border:0 solid transparent;border-radius:0;height:auto;'
			. 'padding:.6180469716em;box-shadow:inset 0 1px 1px rgba(0,0,0,.125);}'
			. '.theme-storefront .form-row .select2-selection--single .select2-selection__rendered{'
			. 'line-height:1.618;padding:0 24px 0 0;color:#43454b;}'
			. '.theme-storefront .form-row .select2-selection--single .select2-selection__arrow{height:100%;right:1em;}'
		);
	}

	public static function strip_neighborhood_prefix( $address, $neighborhood = '' ) {
		$address = trim( (string) $address );
		$label   = '' !== trim( (string) $neighborhood ) ? self::neighborhood_label( trim( (string) $neighborhood ) ) : '';
		for ( $i = 0; $i < 5; $i++ ) {
			if ( '' !== $label && 0 === mb_stripos( $address . ' ', $label . ' ' ) ) {
				$address = trim( mb_substr( $address, mb_strlen( $label ) ) );
				continue;
			}
			$stripped = preg_replace(
				'/^(?:(?!(?:cad|cd|cadde|caddesi|sok|sk|sokak|sokağı|bulvar|bulvarı|blv|no|blok|apt|kat|daire)\b)[^\s.]+\s+){1,3}(?:mah\.?|mh\.?|mahallesi|mahalle)(?=\s)\s+/iu',
				'',
				$address,
				1
			);
			if ( is_string( $stripped ) && $stripped !== $address ) {
				$address = trim( $stripped );
				continue;
			}
			break;
		}
		return $address;
	}

	private static $cleared_neighborhoods = array();

	public static function enforce_posted_consistency( $data ) {
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			$value = isset( $data[ $group . '_neighborhood' ] ) ? trim( (string) $data[ $group . '_neighborhood' ] ) : '';
			if ( '' === $value ) {
				continue;
			}

			$country = isset( $data[ $group . '_country' ] ) ? (string) $data[ $group . '_country' ] : '';
			if ( '' !== $country && 'TR' !== $country ) {
				continue;
			}
			$result = self::check_neighborhood_consistency(
				isset( $data[ $group . '_state' ] ) ? $data[ $group . '_state' ] : '',
				isset( $data[ $group . '_city' ] ) ? $data[ $group . '_city' ] : '',
				$value
			);
			if ( 'canonical' === $result['status'] ) {
				$data[ $group . '_neighborhood' ] = $result['value'];
			} elseif ( 'invalid' === $result['status'] ) {
				$data[ $group . '_neighborhood' ]           = '';
				self::$cleared_neighborhoods[ $group ] = true;
			}
		}
		return $data;
	}

	public static function strip_posted_neighborhood( $data ) {
		$billing_neighborhood = isset( $data['billing_neighborhood'] ) ? trim( (string) $data['billing_neighborhood'] ) : '';
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			if ( empty( $data[ $group . '_address_1' ] ) ) {
				continue;
			}
			$neighborhood = isset( $data[ $group . '_neighborhood' ] ) ? trim( (string) $data[ $group . '_neighborhood' ] ) : '';
			if ( '' === $neighborhood && empty( $data['ship_to_different_address'] ) ) {
				$neighborhood = $billing_neighborhood;
			}

			if ( '' === $neighborhood ) {
				continue;
			}
			$data[ $group . '_address_1' ] = self::strip_neighborhood_prefix( $data[ $group . '_address_1' ], $neighborhood );
		}
		return $data;
	}

	public static function inject_neighborhood( $order, $data ) {
		$billing_neighborhood  = isset( $data['billing_neighborhood'] ) ? trim( (string) $data['billing_neighborhood'] ) : '';
		$shipping_neighborhood = isset( $data['shipping_neighborhood'] ) ? trim( (string) $data['shipping_neighborhood'] ) : '';

		if ( '' === $shipping_neighborhood && empty( $data['ship_to_different_address'] ) ) {
			$shipping_neighborhood = $billing_neighborhood;
		}
		foreach ( array( 'billing' => $billing_neighborhood, 'shipping' => $shipping_neighborhood ) as $group => $neighborhood ) {
			$getter  = "get_{$group}_address_1";
			$setter  = "set_{$group}_address_1";
			$address = trim( (string) $order->$getter() );
			if ( '' === $neighborhood || '' === $address ) {
				continue;
			}

			$address = self::strip_neighborhood_prefix( $address, $neighborhood );
			$order->$setter( trim( self::neighborhood_label( $neighborhood ) . ' ' . $address ) );
		}
	}

	public static function save_neighborhood( $order, $data ) {
		$billing  = isset( $data['billing_neighborhood'] ) ? sanitize_text_field( (string) $data['billing_neighborhood'] ) : '';
		$shipping = isset( $data['shipping_neighborhood'] ) ? sanitize_text_field( (string) $data['shipping_neighborhood'] ) : '';

		if ( '' === $shipping && '' !== $billing && empty( $data['ship_to_different_address'] ) ) {
			$shipping = $billing;
		}

		if ( '' !== $billing ) {
			$order->update_meta_data( '_billing_neighborhood', $billing );
		}
		if ( '' !== $shipping ) {
			$order->update_meta_data( '_shipping_neighborhood', $shipping );
		}
	}

	public static function relax_neighborhood( $data, $errors ) {
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			$neighborhood = isset( $data[ $group . '_neighborhood' ] ) ? trim( (string) $data[ $group . '_neighborhood' ] ) : '';
			if ( '' !== $neighborhood ) {
				continue;
			}
			$province = isset( $data[ $group . '_state' ] ) ? $data[ $group . '_state' ] : '';
			$district = isset( $data[ $group . '_city' ] ) ? $data[ $group . '_city' ] : '';
			if ( ! empty( self::$cleared_neighborhoods[ $group ] ) || ! self::district_has_neighborhoods( $province, $district ) ) {
				hupiko_remove_field_error( $errors, $group . '_neighborhood', __( 'Neighborhood', 'hupiko' ) );
			}
		}
	}

	public static function account_fields( $fields, $country = '' ) {
		if ( ! hupiko_is_account_address_context() ) {
			return $fields;
		}
		$group = 'woocommerce_shipping_fields' === current_filter() ? 'shipping' : 'billing';
		return self::group_fields( $fields, $group, self::account_neighborhood_required( $group, $country ) );
	}

	private static function account_neighborhood_required( $group, $country ) {
		if ( '' !== (string) $country && 'TR' !== $country ) {
			return false;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- yalnız zorunluluk gevşetme kararı; nonce'u WC_Form_Handler::save_address doğrular.
		if ( isset( $_POST['action'] ) && 'edit_address' === $_POST['action'] ) {
			$state = isset( $_POST[ $group . '_state' ] ) ? sanitize_text_field( wp_unslash( $_POST[ $group . '_state' ] ) ) : '';
			$city  = isset( $_POST[ $group . '_city' ] ) ? sanitize_text_field( wp_unslash( $_POST[ $group . '_city' ] ) ) : '';
			if ( ! self::district_has_neighborhoods( $state, $city ) ) {
				return false;
			}

			$posted = isset( $_POST[ $group . '_neighborhood' ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $group . '_neighborhood' ] ) ) ) : '';
			if ( '' !== $posted && '' === self::account_effective_neighborhood( $group ) ) {
				return false;
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		return true;
	}

	private static function account_effective_neighborhood( $group ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- save_address nonce'u doğrular; bu yalnız değer türetme.
		$value   = isset( $_POST[ $group . '_neighborhood' ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $group . '_neighborhood' ] ) ) ) : '';
		$country = isset( $_POST[ $group . '_country' ] ) ? sanitize_text_field( wp_unslash( $_POST[ $group . '_country' ] ) ) : '';
		$state   = isset( $_POST[ $group . '_state' ] ) ? sanitize_text_field( wp_unslash( $_POST[ $group . '_state' ] ) ) : '';
		$city    = isset( $_POST[ $group . '_city' ] ) ? sanitize_text_field( wp_unslash( $_POST[ $group . '_city' ] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		static $cache = array();
		$key = $group . '|' . $value . '|' . $country . '|' . $state . '|' . $city;
		if ( array_key_exists( $key, $cache ) ) {
			return $cache[ $key ];
		}
		if ( '' === $value ) {
			return $cache[ $key ] = '';
		}
		if ( '' !== $country && 'TR' !== $country ) {
			return $cache[ $key ] = $value;
		}
		$result = self::check_neighborhood_consistency( $state, $city, $value );
		return $cache[ $key ] = 'invalid' === $result['status'] ? '' : $result['value'];
	}

	public static function sanitize_account_neighborhood( $value ) {
		$group = false !== strpos( (string) current_filter(), '_shipping_' ) ? 'shipping' : 'billing';
		return self::account_effective_neighborhood( $group );
	}

	public static function account_assets() {
		if ( ! hupiko_is_account_address_context() ) {
			return;
		}
		self::enqueue_picker_script( array( 'jquery', 'selectWoo', 'wc-country-select', 'wc-address-i18n' ) );
	}

	public static function strip_account_address( $value ) {
		$group = false !== strpos( (string) current_filter(), '_shipping_' ) ? 'shipping' : 'billing';

		$neighborhood = self::account_effective_neighborhood( $group );
		if ( '' === $neighborhood || '' === trim( (string) $value ) ) {
			return $value;
		}
		return self::strip_neighborhood_prefix( $value, $neighborhood );
	}

	public static function sync_customer_neighborhood( $customer, $data ) {
		$billing  = isset( $data['billing_neighborhood'] ) ? sanitize_text_field( (string) $data['billing_neighborhood'] ) : '';
		$shipping = isset( $data['shipping_neighborhood'] ) ? sanitize_text_field( (string) $data['shipping_neighborhood'] ) : '';

		if ( '' === $shipping && '' !== $billing && empty( $data['ship_to_different_address'] ) ) {
			$shipping = $billing;
		}
		if ( '' !== $billing ) {
			$customer->update_meta_data( 'billing_neighborhood', $billing );
		}
		if ( '' !== $shipping ) {
			$customer->update_meta_data( 'shipping_neighborhood', $shipping );
		}
	}

	public static function settings_field() {
		return array(
			'title'    => __( 'Province / District / Neighborhood picker', 'hupiko' ),
			'desc'     => __( 'Enable', 'hupiko' ),
			'desc_tip' => __( 'On the checkout page, the district becomes a province-based list and a neighborhood picker is added.', 'hupiko' ),
			'hupiko_more' => __( 'On the checkout page the District field becomes a list dependent on the province and a Neighborhood selection is added, so a clean and complete address reaches your shipping labels. The same picker is applied to the My Account &gt; Addresses edit form. The data is bundled in the plugin (81 provinces, 973 districts, 55,556 neighborhoods), with no external service dependency. The selected neighborhood is prepended to the address line and also saved to the order in its own field.', 'hupiko' ),
			'id'       => 'hupiko_address_picker_enabled',
			'type'     => 'checkbox',
			'default'  => 'no',
		);
	}
}

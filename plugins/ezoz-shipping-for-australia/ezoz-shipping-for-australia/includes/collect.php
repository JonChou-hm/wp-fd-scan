<?php
/**
 * Collect from a Parcel Locker or Post Office (GitHub ezoz#74, 6 Dec 2026).
 *
 * With the option on (EZOZ → Parcel Lockers and Post Offices), an Australian checkout shows "Collect from a Parcel
 * Locker or Post Office": the customer enters a postcode, EZOZ answers Australia Post's points near it, and they choose
 * one and give the mobile Australia Post texts the collection code to. The order's shipping address becomes the point,
 * and the point is kept on the order (`_ezoz_collect_point`), which EZOZ reads so the label goes there.
 *
 * Works in both checkouts: the classic one (fields in the form, assets/collect.js) and the Checkout block
 * (assets/collect-blocks.js, the choice sent as Store API extension data). The points come through this site, never
 * straight from the browser, so the plugin's secret stays here.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EZOZ_SHIPPING_COLLECT_OPTION', 'ezoz_collect' );
define( 'EZOZ_SHIPPING_COLLECT_META', '_ezoz_collect_point' );

/** Whether the merchant offers collection at checkout. */
function ezoz_shipping_collect_on() {
	return 'yes' === get_option( EZOZ_SHIPPING_COLLECT_OPTION, 'no' );
}

/** A postcode as four digits, or an empty string. */
function ezoz_shipping_postcode( $value ) {
	$postcode = preg_replace( '/\D/', '', (string) $value );
	return 4 === strlen( $postcode ) ? $postcode : '';
}

/** An Australian mobile as Australia Post's ten digits ("0412345678"), or an empty string. */
function ezoz_shipping_mobile( $value ) {
	$digits = preg_replace( '/[^\d+]/', '', (string) $value );
	$digits = preg_replace( '/^\+?61(?=4\d{8}$)/', '0', $digits );
	return preg_match( '/^04\d{8}$/', $digits ) ? $digits : '';
}

/** The cart's weight in kilograms (lockers take up to 16 kg). */
function ezoz_shipping_cart_kg() {
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return 0;
	}
	return (float) wc_get_weight( (float) WC()->cart->get_cart_contents_weight(), 'kg' );
}

/**
 * Australia Post's points near a postcode, from EZOZ. An array of points (possibly empty), or null when EZOZ says
 * collection is off for this account or didn't answer. Kept 12 hours per postcode; a failure for a minute.
 */
function ezoz_shipping_points( $postcode, $kg ) {
	$postcode = ezoz_shipping_postcode( $postcode );
	if ( '' === $postcode ) {
		return array();
	}
	$heavy = $kg > 16 ? 'h' : 'l';
	$cache = 'ezoz_points_' . $postcode . '_' . $heavy;
	$kept  = get_transient( $cache );
	if ( false !== $kept ) {
		return 'off' === $kept ? null : $kept;
	}
	$body     = wp_json_encode(
		array(
			'postcode' => $postcode,
			'kg'       => (float) $kg,
		)
	);
	$response = wp_remote_post(
		EZOZ_SHIPPING_APP . '/channels/woo/rates',
		array(
			'timeout' => 8,
			'headers' => array(
				'Content-Type'     => 'application/json',
				'X-EZOZ-Site'      => ezoz_shipping_site_host(),
				'X-EZOZ-Ask'       => 'points',
				'X-EZOZ-Signature' => hash_hmac( 'sha256', $body, ezoz_shipping_secret() ),
			),
			'body'    => $body,
		)
	);
	$data     = is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $data ) || empty( $data['on'] ) || ! isset( $data['points'] ) || ! is_array( $data['points'] ) ) {
		set_transient( $cache, 'off', MINUTE_IN_SECONDS );
		return null;
	}
	$points = array();
	foreach ( $data['points'] as $point ) {
		$clean = ezoz_shipping_clean_point( $point );
		if ( $clean ) {
			$points[] = $clean;
		}
	}
	set_transient( $cache, $points, 12 * HOUR_IN_SECONDS );
	return $points;
}

/** One point from EZOZ, cleaned; null unless it has what a label needs. */
function ezoz_shipping_clean_point( $point ) {
	if ( ! is_array( $point ) ) {
		return null;
	}
	$text  = function ( $key ) use ( $point ) {
		return isset( $point[ $key ] ) ? sanitize_text_field( (string) $point[ $key ] ) : '';
	};
	$kind  = 'locker' === $text( 'kind' ) ? 'locker' : ( 'post_office' === $text( 'kind' ) ? 'post_office' : '' );
	$clean = array(
		'id'       => $text( 'id' ),
		'kind'     => $kind,
		'name'     => $text( 'name' ),
		'line'     => $text( 'line' ),
		'street'   => $text( 'street' ),
		'suburb'   => $text( 'suburb' ),
		'state'    => strtoupper( $text( 'state' ) ),
		'postcode' => ezoz_shipping_postcode( $text( 'postcode' ) ),
	);
	if ( '' === $clean['id'] || '' === $kind || '' === $clean['line'] || '' === $clean['suburb'] || '' === $clean['state'] || '' === $clean['postcode'] ) {
		return null;
	}
	return $clean;
}

/** The point with this id among the ones EZOZ answered for the postcode, or null. Never trusts the browser's copy. */
function ezoz_shipping_find_point( $postcode, $id ) {
	$points = ezoz_shipping_points( $postcode, ezoz_shipping_cart_kg() );
	foreach ( (array) $points as $point ) {
		if ( $point['id'] === $id ) {
			return $point;
		}
	}
	return null;
}

/** The points for the picker, for both checkouts: wc-ajax=ezoz_points&postcode=3121. */
function ezoz_shipping_points_ajax() {
	check_ajax_referer( 'ezoz-points', 'nonce' );
	if ( ! ezoz_shipping_collect_on() ) {
		wp_send_json( array( 'on' => false, 'points' => array() ) );
	}
	$postcode = isset( $_GET['postcode'] ) ? ezoz_shipping_postcode( sanitize_text_field( wp_unslash( $_GET['postcode'] ) ) ) : '';
	$points   = '' === $postcode ? array() : ezoz_shipping_points( $postcode, ezoz_shipping_cart_kg() );
	wp_send_json(
		array(
			'on'     => null !== $points,
			'points' => null === $points ? array() : $points,
		)
	);
}
add_action( 'wc_ajax_ezoz_points', 'ezoz_shipping_points_ajax' );

/**
 * What a checkout sent, checked: the point (from EZOZ's own answer) and the mobile, or a WP_Error saying what's missing.
 * Null when the customer didn't choose to collect.
 */
function ezoz_shipping_read_choice( $point_id, $postcode, $mobile ) {
	$point_id = sanitize_text_field( (string) $point_id );
	if ( '' === $point_id || ! ezoz_shipping_collect_on() ) {
		return null;
	}
	$point = ezoz_shipping_find_point( $postcode, $point_id );
	if ( ! $point ) {
		return new WP_Error( 'ezoz_collect_point', __( 'Choose a Parcel Locker or Post Office from the list again.', 'ezoz-shipping-for-australia' ) );
	}
	$mobile = ezoz_shipping_mobile( $mobile );
	if ( '' === $mobile ) {
		return new WP_Error( 'ezoz_collect_mobile', __( 'Enter an Australian mobile number. Australia Post texts your collection code to it.', 'ezoz-shipping-for-australia' ) );
	}
	$point['mobile'] = $mobile;
	return $point;
}

/** The order sent to the point: its shipping address, the mobile, and the point kept for EZOZ's label. */
function ezoz_shipping_apply_collect( $order, $point ) {
	$order->update_meta_data(
		'_ezoz_collect_original',
		wp_json_encode(
			array(
				'address_1' => $order->get_shipping_address_1(),
				'address_2' => $order->get_shipping_address_2(),
				'city'      => $order->get_shipping_city(),
				'state'     => $order->get_shipping_state(),
				'postcode'  => $order->get_shipping_postcode(),
			)
		)
	);
	if ( '' === (string) $order->get_shipping_first_name() && '' === (string) $order->get_shipping_last_name() ) {
		$order->set_shipping_first_name( $order->get_billing_first_name() );
		$order->set_shipping_last_name( $order->get_billing_last_name() );
	}
	$order->set_shipping_company( '' );
	$order->set_shipping_address_1( $point['line'] );
	$order->set_shipping_address_2( $point['street'] );
	$order->set_shipping_city( $point['suburb'] );
	$order->set_shipping_state( $point['state'] );
	$order->set_shipping_postcode( $point['postcode'] );
	$order->set_shipping_country( 'AU' );
	if ( is_callable( array( $order, 'set_shipping_phone' ) ) ) {
		$order->set_shipping_phone( $point['mobile'] );
	}
	$order->update_meta_data(
		EZOZ_SHIPPING_COLLECT_META,
		wp_json_encode(
			array(
				'pointId'  => $point['id'],
				'kind'     => $point['kind'],
				'name'     => $point['name'],
				'line'     => $point['line'],
				'street'   => $point['street'],
				'suburb'   => $point['suburb'],
				'state'    => $point['state'],
				'postcode' => $point['postcode'],
				'mobile'   => $point['mobile'],
			)
		)
	);
	/* translators: 1: the point's name, 2: its street address. */
	$order->add_order_note( sprintf( __( 'The customer chose to collect from %1$s (%2$s).', 'ezoz-shipping-for-australia' ), $point['name'], trim( $point['street'] . ', ' . $point['suburb'] . ' ' . $point['state'] . ' ' . $point['postcode'], ', ' ) ) );
}

// ---- The classic checkout ---------------------------------------------------------------------------------------

/** The picker's fields, after the order notes. assets/collect.js fills the list. */
function ezoz_shipping_collect_fields() {
	if ( ! ezoz_shipping_collect_on() ) {
		return;
	}
	?>
	<div id="ezoz-collect" class="ezoz-collect" hidden>
		<h3><?php esc_html_e( 'Collect from a Parcel Locker or Post Office', 'ezoz-shipping-for-australia' ); ?></h3>
		<p class="form-row form-row-wide">
			<label class="checkbox"><input type="checkbox" id="ezoz_collect_on" /> <?php esc_html_e( 'Send my order to a Parcel Locker or Post Office to collect', 'ezoz-shipping-for-australia' ); ?></label>
		</p>
		<div id="ezoz-collect-more" hidden>
			<p class="form-row form-row-first">
				<label for="ezoz_collect_postcode"><?php esc_html_e( 'Postcode to search near', 'ezoz-shipping-for-australia' ); ?></label>
				<input type="text" class="input-text" inputmode="numeric" maxlength="4" name="ezoz_collect_postcode" id="ezoz_collect_postcode" />
			</p>
			<p class="form-row form-row-last">
				<label for="ezoz_collect_mobile"><?php esc_html_e( 'Mobile for your collection code', 'ezoz-shipping-for-australia' ); ?></label>
				<input type="tel" class="input-text" name="ezoz_collect_mobile" id="ezoz_collect_mobile" autocomplete="tel" />
			</p>
			<p class="form-row form-row-wide">
				<label for="ezoz_collect_point"><?php esc_html_e( 'Where to collect', 'ezoz-shipping-for-australia' ); ?></label>
				<select name="ezoz_collect_point" id="ezoz_collect_point"><option value=""><?php esc_html_e( 'Enter a postcode first', 'ezoz-shipping-for-australia' ); ?></option></select>
				<span id="ezoz-collect-status" role="status"></span>
			</p>
		</div>
	</div>
	<?php
}
add_action( 'woocommerce_after_order_notes', 'ezoz_shipping_collect_fields' );

/** What the checkout's own nonce already covers: the three fields, as posted. */
function ezoz_shipping_posted_choice() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce has verified the checkout's nonce before these hooks run.
	$point    = isset( $_POST['ezoz_collect_point'] ) ? sanitize_text_field( wp_unslash( $_POST['ezoz_collect_point'] ) ) : '';
	$postcode = isset( $_POST['ezoz_collect_postcode'] ) ? sanitize_text_field( wp_unslash( $_POST['ezoz_collect_postcode'] ) ) : '';
	$mobile   = isset( $_POST['ezoz_collect_mobile'] ) ? sanitize_text_field( wp_unslash( $_POST['ezoz_collect_mobile'] ) ) : '';
	// phpcs:enable
	return ezoz_shipping_read_choice( $point, $postcode, $mobile );
}

add_action(
	'woocommerce_after_checkout_validation',
	function ( $data, $errors ) {
		$choice = ezoz_shipping_posted_choice();
		if ( is_wp_error( $choice ) ) {
			$errors->add( $choice->get_error_code(), $choice->get_error_message() );
		}
	},
	10,
	2
);

add_action(
	'woocommerce_checkout_create_order',
	function ( $order ) {
		$choice = ezoz_shipping_posted_choice();
		if ( is_array( $choice ) ) {
			ezoz_shipping_apply_collect( $order, $choice );
		}
	}
);

/** The picker's script and what it needs, on the checkout page (either checkout). */
function ezoz_shipping_collect_data() {
	return array(
		'url'   => add_query_arg( array( 'wc-ajax' => 'ezoz_points' ), home_url( '/' ) ),
		'nonce' => wp_create_nonce( 'ezoz-points' ),
		'text'  => array(
			'title'    => __( 'Collect from a Parcel Locker or Post Office', 'ezoz-shipping-for-australia' ),
			'tick'     => __( 'Send my order to a Parcel Locker or Post Office to collect', 'ezoz-shipping-for-australia' ),
			'postcode' => __( 'Postcode to search near', 'ezoz-shipping-for-australia' ),
			'mobile'   => __( 'Mobile for your collection code', 'ezoz-shipping-for-australia' ),
			'where'    => __( 'Where to collect', 'ezoz-shipping-for-australia' ),
			'first'    => __( 'Enter a postcode first', 'ezoz-shipping-for-australia' ),
			'looking'  => __( 'Looking…', 'ezoz-shipping-for-australia' ),
			'choose'   => __( 'Choose where to collect', 'ezoz-shipping-for-australia' ),
			'none'     => __( 'No Parcel Lockers or Post Offices near that postcode. Try the next suburb.', 'ezoz-shipping-for-australia' ),
			'failed'   => __( 'We couldn’t look that up. Try again, or leave the box unticked to have it delivered.', 'ezoz-shipping-for-australia' ),
			'locker'   => __( 'Parcel Locker', 'ezoz-shipping-for-australia' ),
			'office'   => __( 'Post Office', 'ezoz-shipping-for-australia' ),
		),
	);
}

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! ezoz_shipping_collect_on() || ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}
		wp_enqueue_script( 'ezoz-collect', plugins_url( 'assets/collect.js', EZOZ_SHIPPING_FILE ), array(), EZOZ_SHIPPING_VERSION, true );
		wp_add_inline_script( 'ezoz-collect', 'window.ezozCollect = ' . wp_json_encode( ezoz_shipping_collect_data() ) . ';', 'before' );
	}
);

// ---- The Checkout block -----------------------------------------------------------------------------------------

add_action(
	'woocommerce_blocks_enqueue_checkout_block_scripts_after',
	function () {
		if ( ! ezoz_shipping_collect_on() ) {
			return;
		}
		wp_enqueue_script( 'ezoz-collect-blocks', plugins_url( 'assets/collect-blocks.js', EZOZ_SHIPPING_FILE ), array( 'wc-blocks-checkout', 'wp-plugins', 'wp-element', 'wp-data' ), EZOZ_SHIPPING_VERSION, true );
		wp_add_inline_script( 'ezoz-collect-blocks', 'window.ezozCollect = ' . wp_json_encode( ezoz_shipping_collect_data() ) . ';', 'before' );
	}
);

/** The choice travels with the block checkout's order as extension data named "ezoz". */
add_action(
	'woocommerce_blocks_loaded',
	function () {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => 'checkout',
				'namespace'       => 'ezoz',
				'schema_callback' => function () {
					$field = function ( $description ) {
						return array(
							'description' => $description,
							'type'        => array( 'string', 'null' ),
							'context'     => array( 'view', 'edit' ),
							'optional'    => true,
						);
					};
					return array(
						'point'    => $field( 'The Parcel Locker or Post Office chosen.' ),
						'postcode' => $field( 'The postcode searched.' ),
						'mobile'   => $field( 'The mobile for the collection code.' ),
					);
				},
				'schema_type'     => ARRAY_A,
			)
		);
	}
);

add_action(
	'woocommerce_store_api_checkout_update_order_from_request',
	function ( $order, $request ) {
		$extensions = $request->get_param( 'extensions' );
		$sent       = is_array( $extensions ) && isset( $extensions['ezoz'] ) && is_array( $extensions['ezoz'] ) ? $extensions['ezoz'] : array();
		$choice     = ezoz_shipping_read_choice(
			isset( $sent['point'] ) ? $sent['point'] : '',
			isset( $sent['postcode'] ) ? $sent['postcode'] : '',
			isset( $sent['mobile'] ) ? $sent['mobile'] : ''
		);
		if ( is_wp_error( $choice ) ) {
			if ( class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
				throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( esc_html( $choice->get_error_code() ), esc_html( $choice->get_error_message() ), 400 );
			}
			return;
		}
		if ( is_array( $choice ) ) {
			ezoz_shipping_apply_collect( $order, $choice );
		}
	},
	10,
	2
);

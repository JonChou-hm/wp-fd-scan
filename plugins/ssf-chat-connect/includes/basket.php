<?php
/**
 * Single-contact enquiry basket. Public product lookup only; no enquiry storage.
 *
 * @package SSF_Chat_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalize one weekly interval per day (Sunday is zero).
 *
 * @param mixed $input Schedule.
 * @return array
 */
function ssfcc_basket_sanitize_hours( $input ) {
	$result = array();
	for ( $day = 0; $day < 7; $day++ ) {
		$row = is_array( $input ) && isset( $input[ $day ] ) && is_array( $input[ $day ] ) ? $input[ $day ] : array();
		$open = isset( $row['open'] ) && is_string( $row['open'] ) && preg_match( '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $row['open'] ) ? $row['open'] : '';
		$close = isset( $row['close'] ) && is_string( $row['close'] ) && preg_match( '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $row['close'] ) ? $row['close'] : '';
		$result[] = array( 'enabled' => ! empty( $row['enabled'] ) && '' !== $open && '' !== $close && $open !== $close, 'open' => $open ?: '09:00', 'close' => $close ?: '17:00' );
	}
	return $result;
}

/**
 * Evaluate the schedule in the WordPress timezone, including overnight shifts.
 *
 * @param array                  $settings Valid settings.
 * @param DateTimeImmutable|null $now Optional instant for deterministic tests.
 * @return array
 */
function ssfcc_basket_hours_status( $settings, $now = null ) {
	$now = ( $now instanceof DateTimeImmutable ? $now : current_datetime() )->setTimezone( wp_timezone() );
	$open = false;
	$day = (int) $now->format( 'w' );
	$time = $now->format( 'H:i' );
	$today = $settings['hours'][ $day ];
	$yesterday = $settings['hours'][ ( $day + 6 ) % 7 ];
	if ( $today['enabled'] ) {
		$open = $today['open'] < $today['close'] ? $time >= $today['open'] && $time < $today['close'] : $time >= $today['open'];
	}
	if ( $yesterday['enabled'] && $yesterday['open'] > $yesterday['close'] && $time < $yesterday['close'] ) {
		$open = true;
	}
	return array(
		'enabled' => $settings['hours_enabled'],
		'open' => $open,
		'timezone' => wp_timezone_string(),
		'message' => $settings['hours_enabled'] ? ( $open ? __( 'Within scheduled business hours. Replies depend on availability.', 'ssf-chat-connect' ) : $settings['away_message'] ) : '',
	);
}

/**
 * The public read-only endpoint is available only when the owner enables it.
 * No nonce is needed: it reveals public catalogue data and never changes data.
 *
 * @return bool
 */
function ssfcc_basket_permission() {
	$s = ssfcc_get_settings();
	return $s['enabled'] && $s['basket_enabled'] && '' !== $s['phone'] && (bool) apply_filters( 'ssfcc_use_free_widget', true );
}

/** Register bounded public catalogue review. */
function ssfcc_basket_register_route() {
	register_rest_route( 'ssf-chat-connect/v1', '/review', array(
		'methods' => 'POST',
		'callback' => 'ssfcc_basket_review',
		'permission_callback' => 'ssfcc_basket_permission',
	) );
}
add_action( 'rest_api_init', 'ssfcc_basket_register_route' );

/**
 * Validate an integer without coercing arrays, negatives or decimal strings.
 *
 * @param mixed $value Input.
 * @param int   $maximum Maximum.
 * @return bool
 */
function ssfcc_basket_integer( $value, $maximum ) {
	return ( is_int( $value ) || is_string( $value ) ) && preg_match( '/^[1-9][0-9]*$/D', (string) $value ) && (float) $value <= $maximum;
}

/**
 * Resolve a public item using server data. Never trust client titles or URLs.
 *
 * @param array $item Requested identifiers and quantity.
 * @return array|WP_Error
 */
function ssfcc_basket_item( $item ) {
	$bad = new WP_Error( 'ssfcc_item', __( 'An item is unavailable or its options are invalid. Remove it and select it again from the product page.', 'ssf-chat-connect' ), array( 'status' => 400 ) );
	if ( ! is_array( $item ) || ! ssfcc_basket_integer( $item['id'] ?? null, PHP_INT_MAX ) || ! ssfcc_basket_integer( $item['quantity'] ?? null, 9999 ) ) {
		return $bad;
	}
	$id = (int) $item['id'];
	$post = get_post( $id );
	if ( ! $post || 'publish' !== $post->post_status || '' !== (string) $post->post_password ) {
		return $bad;
	}
	$parent = $post;
	$sku = '';
	$details = array();
	$attributes = array();
	$parent_id = 0;
	if ( in_array( $post->post_type, array( 'product', 'product_variation' ), true ) ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return $bad;
		}
		$product = wc_get_product( $id );
		if ( ! $product || ! $product->is_type( array( 'simple', 'variation' ) ) ) {
			return $bad;
		}
		if ( $product->is_type( 'variation' ) ) {
			$parent_id = $product->get_parent_id();
			if ( ! ssfcc_basket_integer( $item['parent_id'] ?? null, PHP_INT_MAX ) || $parent_id !== (int) $item['parent_id'] ) {
				return $bad;
			}
			$parent = get_post( $parent_id );
			$parent_product = wc_get_product( $parent_id );
			if ( ! $parent || ! $parent_product || ! $parent_product->is_type( 'variable' ) || 'publish' !== $parent->post_status || '' !== (string) $parent->post_password || 'hidden' === $parent_product->get_catalog_visibility() ) {
				return $bad;
			}
			$selected = $item['attributes'] ?? array();
			if ( ! is_array( $selected ) || count( $selected ) > 20 ) {
				return $bad;
			}
			$fixed = $product->get_variation_attributes();
			foreach ( $parent_product->get_variation_attributes() as $name => $options ) {
				$key = 'attribute_' . sanitize_title( $name );
				$value = $selected[ $key ] ?? '';
				if ( ! is_string( $value ) || '' === $value || ! in_array( $value, $options, true ) || ( ! empty( $fixed[ $key ] ) && $fixed[ $key ] !== $value ) ) {
					return $bad;
				}
				$term = taxonomy_exists( $name ) ? get_term_by( 'slug', $value, $name ) : false;
				$details[] = sanitize_text_field( wc_attribute_label( $name, $parent_product ) . ': ' . ( $term ? $term->name : $value ) );
				$attributes[ $key ] = $value;
			}
		} elseif ( 'hidden' === $product->get_catalog_visibility() ) {
			return $bad;
		}
		$sku = sanitize_text_field( $product->get_sku() );
	} elseif ( ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
		return $bad;
	}
	if ( ! is_post_publicly_viewable( $parent ) ) {
		return $bad;
	}
	return array( 'id' => $id, 'parent_id' => $parent_id, 'quantity' => (int) $item['quantity'], 'attributes' => $attributes, 'title' => sanitize_text_field( html_entity_decode( get_the_title( $parent ), ENT_QUOTES, 'UTF-8' ) ), 'sku' => $sku, 'details' => $details, 'url' => ssfcc_public_canonical_url( $parent->ID ) );
}

/**
 * Review up to 20 lines. No personal messages, writes, mail or external calls.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function ssfcc_basket_review( $request ) {
	if ( strlen( $request->get_body() ) > 16384 ) {
		return new WP_Error( 'ssfcc_size', __( 'The basket request is too large.', 'ssf-chat-connect' ), array( 'status' => 413 ) );
	}
	$items = $request->get_param( 'items' );
	if ( ! is_array( $items ) || count( $items ) > 20 || array_values( $items ) !== $items ) {
		return new WP_Error( 'ssfcc_items', __( 'Use a list of up to 20 basket items per enquiry.', 'ssf-chat-connect' ), array( 'status' => 400 ) );
	}
	$resolved = array();
	foreach ( $items as $index => $item ) {
		$value = ssfcc_basket_item( $item );
		if ( is_wp_error( $value ) ) {
			$value->add_data( array( 'status' => 400, 'item_index' => $index ) );
			return $value;
		}
		$resolved[] = $value;
	}
	$s = ssfcc_get_settings();
	$response = new WP_REST_Response( array( 'items' => $resolved, 'phone' => $s['phone'], 'hours' => ssfcc_basket_hours_status( $s ) ) );
	$response->header( 'Cache-Control', 'no-store' );
	return $response;
}

/** Enqueue the optional local basket. */
function ssfcc_basket_assets() {
	if ( ! ssfcc_use_free_widget() || ! ssfcc_get_settings()['basket_enabled'] ) {
		return;
	}
	wp_enqueue_style( 'ssfcc-basket', plugins_url( 'assets/basket.css', SSFCC_PLUGIN_FILE ), array( 'ssf-chat-connect' ), SSFCC_VERSION );
	wp_enqueue_script( 'ssfcc-basket', plugins_url( 'assets/basket.js', SSFCC_PLUGIN_FILE ), array(), SSFCC_VERSION, true );
	wp_localize_script( 'ssfcc-basket', 'ssfccBasket', array(
		'endpoint' => esc_url_raw( rest_url( 'ssf-chat-connect/v1/review' ) ),
		'storageKey' => 'ssfcc-basket-v1-' . get_current_blog_id() . '-' . md5( home_url( '/' ) ),
		'intro' => ssfcc_expand_message( ssfcc_get_settings()['message'], ssfcc_context() ),
		'labels' => array(
			'empty' => __( 'Your basket is empty. Add products or write a general enquiry below.', 'ssf-chat-connect' ),
			'item' => __( 'Item', 'ssf-chat-connect' ),
			'quantity' => __( 'Quantity', 'ssf-chat-connect' ),
			'remove' => __( 'Remove', 'ssf-chat-connect' ),
			'choose' => __( 'Choose all product options before adding this item.', 'ssf-chat-connect' ),
			'limit' => __( 'Use up to 20 different items and whole quantities from 1 to 9999 per enquiry.', 'ssf-chat-connect' ),
			'review' => __( 'Review the message before opening WhatsApp.', 'ssf-chat-connect' ),
			'working' => __( 'Checking current product details…', 'ssf-chat-connect' ),
			'failed' => __( 'Could not check the basket. Try again. Your items have been kept.', 'ssf-chat-connect' ),
			'copied' => __( 'Enquiry copied. Nothing has been sent.', 'ssf-chat-connect' ),
			'copyFallback' => __( 'Copy is blocked. The text is selected: use Ctrl+C, Command+C or your device copy action.', 'ssf-chat-connect' ),
			'long' => __( 'This message is too long for the link. Shorten it or copy the full text into WhatsApp. Nothing was truncated.', 'ssf-chat-connect' ),
			'storage' => __( 'Browser storage is unavailable; this basket will last only until this page closes.', 'ssf-chat-connect' ),
			'sku' => __( 'SKU', 'ssf-chat-connect' ),
		),
	) );
}
add_action( 'wp_enqueue_scripts', 'ssfcc_basket_assets', 20 );

/**
 * Add an ordinary public page or a WooCommerce product to the basket.
 *
 * @param array $attributes Shortcode fields.
 * @return string
 */
function ssfcc_basket_product_shortcode( $attributes ) {
	if ( ! ssfcc_use_free_widget() || ! ssfcc_get_settings()['basket_enabled'] ) {
		return '';
	}
	$attributes = shortcode_atts( array( 'id' => get_the_ID() ), $attributes, 'ssf_chat_product' );
	$id = is_scalar( $attributes['id'] ) ? absint( $attributes['id'] ) : 0;
	$post = get_post( $id );
	if ( ! $post || ! is_post_publicly_viewable( $post ) || '' !== (string) $post->post_password ) {
		return '';
	}
	$variable = false;
	if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
		$product = wc_get_product( $id );
		if ( ! $product || ! $product->is_type( array( 'simple', 'variable' ) ) || 'hidden' === $product->get_catalog_visibility() ) {
			return '';
		}
		$variable = $product->is_type( 'variable' );
	} elseif ( ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
		return '';
	}
	if ( $variable && ( ! is_singular( 'product' ) || get_queried_object_id() !== $id ) ) {
		return '<a href="' . esc_url( ssfcc_public_canonical_url( $id ) ) . '">' . esc_html__( 'Choose options to enquire', 'ssf-chat-connect' ) . '</a>';
	}
	return '<button type="button" class="ssfcc-button ssfcc-inline ssfcc-device-' . esc_attr( ssfcc_get_settings()['devices'] ) . '" data-ssfcc-add="' . esc_attr( $id ) . '" data-ssfcc-variable="' . ( $variable ? '1' : '0' ) . '">' . esc_html__( 'Add to enquiry basket', 'ssf-chat-connect' ) . '</button>';
}
add_shortcode( 'ssf_chat_product', 'ssfcc_basket_product_shortcode' );

/** WooCommerce classic product templates; shortcode also supports block layouts. */
function ssfcc_basket_woo_button() {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the shortcode renderer.
	echo ssfcc_basket_product_shortcode( array() );
}
add_action( 'woocommerce_single_product_summary', 'ssfcc_basket_woo_button', 35 );

/** Render one native dialog with keyboard focus handled by the browser. */
function ssfcc_basket_dialog() {
	if ( ! ssfcc_use_free_widget() || ! ssfcc_get_settings()['basket_enabled'] ) {
		return;
	}
	?>
	<dialog id="ssfcc-basket" aria-labelledby="ssfcc-basket-title">
		<div class="ssfcc-basket-head"><h2 id="ssfcc-basket-title"><?php esc_html_e( 'Your enquiry basket', 'ssf-chat-connect' ); ?></h2><button type="button" data-ssfcc-close aria-label="<?php esc_attr_e( 'Close enquiry basket', 'ssf-chat-connect' ); ?>">×</button></div>
		<p><?php esc_html_e( 'Review products and quantities, then prepare your message. This is an enquiry, not an order or a confirmed price.', 'ssf-chat-connect' ); ?></p>
		<p data-ssfcc-storage></p><div data-ssfcc-items></div>
		<label for="ssfcc-note"><?php esc_html_e( 'Your question (optional)', 'ssf-chat-connect' ); ?></label><textarea id="ssfcc-note" rows="3" maxlength="2000"></textarea>
		<p class="ssfcc-basket-actions"><button type="button" data-ssfcc-review><?php esc_html_e( 'Review enquiry', 'ssf-chat-connect' ); ?></button><button type="button" data-ssfcc-clear><?php esc_html_e( 'Clear basket', 'ssf-chat-connect' ); ?></button></p>
		<p data-ssfcc-status role="status" aria-live="polite"></p>
		<section data-ssfcc-preview hidden>
			<p data-ssfcc-destination></p><p data-ssfcc-hours></p>
			<label for="ssfcc-message-review"><?php esc_html_e( 'Review and edit your message', 'ssf-chat-connect' ); ?></label><textarea id="ssfcc-message-review" rows="9"></textarea>
			<p data-ssfcc-length role="status"></p>
			<div class="ssfcc-basket-actions"><button type="button" data-ssfcc-copy><?php esc_html_e( 'Copy enquiry text', 'ssf-chat-connect' ); ?></button><a data-ssfcc-whatsapp target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open WhatsApp ↗', 'ssf-chat-connect' ); ?></a></div>
			<p><?php esc_html_e( 'Opening WhatsApp shares this text with WhatsApp/Meta. You must press Send there. A click does not confirm delivery.', 'ssf-chat-connect' ); ?></p>
		</section>
		<p class="ssfcc-privacy"><?php esc_html_e( 'Only item IDs, selected options and quantities are stored in this tab’s session storage and checked with this website. Your question and edited message stay in this page until you choose to share them. No SSF account required.', 'ssf-chat-connect' ); ?></p>
	</dialog>
	<?php
}
add_action( 'wp_footer', 'ssfcc_basket_dialog', 15 );

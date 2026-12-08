<?php
/**
 * Dynamic tag replacement (delegates to extensible registry).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deal dynamic tags (legacy class name kept for backward compatibility).
 */
class WPEXT_Dealpulse_Merge_Tags {

	/**
	 * Replace {{dynamic tags}} in display text.
	 *
	 * @param string               $text    Text with tags.
	 * @param array<string, mixed> $context Context data.
	 * @return string
	 */
	public static function replace( $text, $context = array() ) {
		if ( '' === $text || ! is_string( $text ) ) {
			return is_string( $text ) ? $text : '';
		}

		if ( ! class_exists( 'WPEXT_Dealpulse_Dynamic_Tag_Registry' ) ) {
			require_once WPEXT_DEALPULSE_PATH . 'includes/dynamic-tags/class-dynamic-tag-registry.php';
		}

		return WPEXT_Dealpulse_Dynamic_Tag_Registry::replace( $text, $context );
	}

	/**
	 * Replace tags in component display text, preserving layout placeholders.
	 *
	 * @param string               $text             Raw display text.
	 * @param array<string, mixed> $context          Runtime context.
	 * @param string               $layout_token     e.g. {{countdown_timer}} or {{counter_bar}}.
	 * @return array{mode:string,before?:string,after?:string,text?:string}
	 */
	public static function parse_display_text( $text, $context, $layout_token ) {
		$text = is_string( $text ) ? $text : '';

		if ( '' === $text ) {
			return array( 'mode' => 'empty' );
		}

		if ( false !== strpos( $text, $layout_token ) ) {
			$parts = explode( $layout_token, $text, 2 );

			return array(
				'mode'   => 'split',
				'before' => self::clean_display_fragment( self::replace( $parts[0], $context ) ),
				'after'  => isset( $parts[1] )
					? self::clean_display_fragment( self::replace( $parts[1], $context ) )
					: '',
			);
		}

		return array(
			'mode' => 'full',
			'text' => self::clean_display_fragment( self::replace( $text, $context ) ),
		);
	}

	/**
	 * Trim orphan commas and unresolved tag tokens from display fragments.
	 *
	 * @param string $text Parsed fragment.
	 * @return string
	 */
	public static function clean_display_fragment( $text ) {
		$text = is_string( $text ) ? $text : '';
		$text = preg_replace( '/\{\{[a-z0-9_]+\}\}/i', '', $text );
		$text = preg_replace( '/(?:,\s*){2,}/', ', ', $text );
		$text = preg_replace( '/^(?:\s*,\s*)+/', '', $text );
		$text = preg_replace( '/(?:\s*,\s*)+$/', '', $text );

		return WPEXT_Dealpulse_Security::sanitize_storefront_html( trim( $text ) );
	}

	/**
	 * Build runtime context for tag replacement.
	 *
	 * @param array<string, mixed> $deal   Deal row.
	 * @param array<string, mixed> $payload    Component payload.
	 * @param int                  $product_id Product id.
	 * @return array<string, mixed>
	 */
	public static function build_context( $deal, $payload, $product_id = 0 ) {
		$bar      = $payload['bar'] ?? array();
		$product  = $product_id && function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		$discount = $deal['settings']['discount'] ?? array();

		$context = array(
			'deal_id'        => (int) ( $deal['id'] ?? 0 ),
			'deal_title'     => (string) ( $deal['title'] ?? '' ),
			'start_at'           => $payload['start_at'] ?? ( $deal['start_at'] ?? '' ),
			'end_at'             => $payload['end_at'] ?? ( $deal['end_at'] ?? '' ),
			'remaining_units'    => $bar['remaining'] ?? 0,
			'sold_units'         => $bar['sold'] ?? 0,
			'total_units'        => $bar['goal'] ?? 0,
			'stock_percent'      => $bar['percent'] ?? 0,
			'product_id'         => $product_id,
			'product_name'       => $product ? $product->get_name() : '',
			'product_url'        => $product ? get_permalink( $product_id ) : '',
			'product_price'      => $product && function_exists( 'wc_price' )
				? wc_price( (float) $product->get_regular_price() )
				: '',
			'product_sale_price' => $product && $product->get_sale_price() !== '' && function_exists( 'wc_price' )
				? wc_price( (float) $product->get_sale_price() )
				: '',
			'discount_percent'   => isset( $discount['discount_amount'] ) && in_array( $discount['discount_type'] ?? '', array( 'percentage', 'percentage_sale' ), true )
				? (string) $discount['discount_amount']
				: '',
		);

		if ( function_exists( 'WC' ) && WC()->cart && function_exists( 'wc_price' ) ) {
			$context['cart_item_count'] = WC()->cart->get_cart_contents_count();
			$context['cart_total']      = wc_price( (float) WC()->cart->get_total( 'edit' ) );
			$context['cart_subtotal']   = wc_price( (float) WC()->cart->get_subtotal() );
		}

		/**
		 * Filter dynamic tag runtime context before replacement.
		 *
		 * @param array<string, mixed> $context    Context.
		 * @param array<string, mixed> $deal   Deal.
		 * @param array<string, mixed> $payload    Payload.
		 * @param int                  $product_id Product id.
		 */
		return apply_filters( 'wpext_dealpulse_dynamic_tag_context', $context, $deal, $payload, $product_id );
	}
}

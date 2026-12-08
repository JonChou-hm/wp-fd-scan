<?php
/**
 * Post-turn safety net for cart-related assistant text (false success claims, URL placeholders).
 *
 * Language-agnostic: uses tool_trace outcomes and structural URL/placeholder markers only.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Cart_Reply_Guard
 */
class Kinedio_Cart_Reply_Guard {

	/**
	 * Sanitize final assistant text against cart tool outcomes for this turn.
	 *
	 * @param string                         $text       Final reply text.
	 * @param array<int,array<string,mixed>> $tool_trace Agent loop tool trace.
	 * @return string
	 */
	public static function sanitize( $text, array $tool_trace ) {
		$text = (string) $text;
		if ( '' === trim( $text ) ) {
			return $text;
		}

		$cart_success     = self::trace_has_successful_add_to_cart( $tool_trace );
		$had_placeholders = self::text_has_url_placeholders( $text );
		$text             = self::sanitize_url_placeholders( $text, $cart_success );

		if ( $cart_success ) {
			return $text;
		}

		if ( $had_placeholders ) {
			return self::get_add_failed_message();
		}

		if ( self::trace_has_failed_add_to_cart( $tool_trace ) && self::text_references_storefront_cart_urls( $text ) ) {
			return self::get_add_failed_message();
		}

		return $text;
	}

	/**
	 * Whether the tool trace includes a successful add_to_cart step.
	 *
	 * @param array<int,array<string,mixed>> $tool_trace Agent loop tool trace.
	 * @return bool
	 */
	private static function trace_has_successful_add_to_cart( array $tool_trace ) {
		foreach ( $tool_trace as $step ) {
			if ( ! is_array( $step ) || 'add_to_cart' !== ( $step['tool'] ?? '' ) ) {
				continue;
			}
			$result = isset( $step['result'] ) && is_array( $step['result'] ) ? $step['result'] : array();
			if ( ! empty( $result['ok'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the tool trace includes a failed add_to_cart step.
	 *
	 * @param array<int,array<string,mixed>> $tool_trace Agent loop tool trace.
	 * @return bool
	 */
	private static function trace_has_failed_add_to_cart( array $tool_trace ) {
		foreach ( $tool_trace as $step ) {
			if ( ! is_array( $step ) || 'add_to_cart' !== ( $step['tool'] ?? '' ) ) {
				continue;
			}
			$result = isset( $step['result'] ) && is_array( $step['result'] ) ? $step['result'] : array();
			if ( empty( $result['ok'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the reply text contains cart or checkout URL placeholders.
	 *
	 * @param string $text Reply text.
	 * @return bool
	 */
	private static function text_has_url_placeholders( $text ) {
		return (bool) preg_match( '/\((cart_url|checkout_url)\)/i', (string) $text );
	}

	/**
	 * True when the reply embeds the store cart or checkout page URL.
	 *
	 * @param string $text Reply text.
	 * @return bool
	 */
	private static function text_references_storefront_cart_urls( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return false;
		}

		if ( function_exists( 'wc_get_cart_url' ) ) {
			$cart_url = (string) wc_get_cart_url();
			if ( '' !== $cart_url && false !== stripos( $text, $cart_url ) ) {
				return true;
			}
		}

		if ( function_exists( 'wc_get_checkout_url' ) ) {
			$checkout_url = (string) wc_get_checkout_url();
			if ( '' !== $checkout_url && false !== stripos( $text, $checkout_url ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Replace or strip cart/checkout URL placeholders.
	 *
	 * @param string $text         Reply text.
	 * @param bool   $cart_success Whether add_to_cart succeeded this turn.
	 * @return string
	 */
	private static function sanitize_url_placeholders( $text, $cart_success ) {
		if ( ! self::text_has_url_placeholders( $text ) ) {
			return $text;
		}

		if ( ! $cart_success || (bool) get_option( 'kinedio_catalog_only_mode', false ) ) {
			$text = preg_replace( '/\[[^\]]+\]\((cart_url|checkout_url)\)/iu', '', $text );
			$text = preg_replace( '/\((cart_url|checkout_url)\)/iu', '', $text );
			return trim( preg_replace( '/\n{3,}/u', "\n\n", $text ) );
		}

		$cart_url     = function_exists( 'wc_get_cart_url' ) ? (string) wc_get_cart_url() : '';
		$checkout_url = function_exists( 'wc_get_checkout_url' ) ? (string) wc_get_checkout_url() : '';

		if ( '' !== $cart_url ) {
			$text = str_ireplace( '(cart_url)', '(' . $cart_url . ')', $text );
		}
		if ( '' !== $checkout_url ) {
			$text = str_ireplace( '(checkout_url)', '(' . $checkout_url . ')', $text );
		}

		return $text;
	}

	/**
	 * User-facing message when add_to_cart fails.
	 *
	 * @return string
	 */
	private static function get_add_failed_message() {
		return __( 'I could not add the item to your cart. Please try again or use the Add to cart button on the product card.', 'kinedio-personal-shopper' );
	}
}

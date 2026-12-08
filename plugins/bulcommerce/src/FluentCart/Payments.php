<?php
/**
 * How a FluentCart order was paid for, in the terms the rest of the plugin uses.
 *
 * FluentCart calls paying on delivery "offline_payment", and it means exactly cash on delivery: its
 * own words for it are "Pay with cash upon delivery". Everything that has to tell cash from a card -
 * what the courier collects, the tax event date, whether a document carries the Н-18 requisites -
 * asks here, because guessing from the slug is how a buyer ends up paying twice.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart;

final class Payments {

	/** FluentCart's own slug for paying cash on delivery. */
	public const COD = 'offline_payment';

	/** Whether this is money the courier still has to collect. */
	public static function is_cod( string $method ): bool {
		return in_array( strtolower( trim( $method ) ), array( self::COD, 'cod' ), true );
	}

	/**
	 * The shop's own payment methods, by slug, for a screen that asks the merchant about each of them.
	 *
	 * A method that is switched off is left out, except that nothing is hidden from a merchant who has
	 * already answered about it: that is the caller's business, which keeps what it was told.
	 *
	 * @return array<string,string> slug => title
	 */
	public static function gateways(): array {
		if ( ! class_exists( '\FluentCart\App\Modules\PaymentMethods\Core\GatewayManager' ) ) {
			return array();
		}
		$out = array();
		foreach ( \FluentCart\App\Modules\PaymentMethods\Core\GatewayManager::getInstance()->all() as $slug => $gateway ) {
			if ( ! is_object( $gateway ) || ! method_exists( $gateway, 'getMeta' ) ) {
				continue;
			}
			$meta = (array) $gateway->getMeta();
			if ( empty( $meta['status'] ) ) {
				continue;
			}
			$slug         = (string) ( $meta['slug'] ?? $slug );
			$out[ $slug ] = trim( wp_strip_all_tags( (string) ( $meta['title'] ?? $slug ) ) ) ?: $slug;
		}
		return $out;
	}

	/**
	 * The nature of the payment, as the fiscal side of the plugin names it.
	 *
	 * @return string cash_on_delivery|card_or_online|none
	 */
	public static function kind( string $method ): string {
		$method = strtolower( trim( $method ) );
		if ( '' === $method ) {
			return 'none';
		}
		return self::is_cod( $method ) ? 'cash_on_delivery' : 'card_or_online';
	}
}

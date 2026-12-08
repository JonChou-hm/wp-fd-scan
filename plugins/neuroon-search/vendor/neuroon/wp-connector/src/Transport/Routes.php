<?php

namespace Neuroon\Connector\Transport;

defined( 'ABSPATH' ) || exit;

final class Routes {
	public static function capabilities(): Route {
		return new Route( 'GET', '/capabilities', 'plugin-capabilities.v1.json' );
	}

	public static function merchant_consent_put(): Route {
		return new Route( 'PUT', '/merchant-consent', 'merchant-consent.v1.json' );
	}

	public static function merchant_consent_delete(): Route {
		return new Route( 'DELETE', '/merchant-consent', 'merchant-consent.v1.json' );
	}

	public static function fact( string $type ): Route {
		switch ( $type ) {
			case 'order.placed':
				return new Route( 'POST', '/orders', 'plugin-order.v1.json' );
			case 'commerce.order.paid':
				return new Route( 'POST', '/orders/{ref}/paid', 'plugin-order-paid.v1.json' );
			case 'commerce.order.refunded':
				return new Route( 'POST', '/orders/{order}/refunds', 'plugin-order-refund.v1.json' );
			case 'commerce.shopper.identified':
				return new Route( 'POST', '/shopper-identifications', 'plugin-shopper-identification.v1.json' );
			case 'commerce.cart.updated':
				return new Route( 'POST', '/cart-events', 'plugin-cart.v1.json' );
			case 'capture.enrollment':
				return new Route( 'POST', '/enrollments', 'plugin-enrollment.v1.json' );
			default:
				throw new \InvalidArgumentException( 'no route for fact type ' . esc_html( $type ) );
		}
	}

	public static function reconciliation(): Route {
		return new Route( 'POST', '/orders/daily-reconciliation', 'plugin-daily-reconciliation.v1.json' );
	}

	public static function privacy_export(): Route {
		return new Route( 'POST', '/privacy/exports', 'plugin-privacy-request.v1.json' );
	}

	public static function privacy_erasure(): Route {
		return new Route( 'POST', '/privacy/erasures', 'plugin-privacy-request.v1.json' );
	}
}

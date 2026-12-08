<?php
/**
 * Viewer address and identifiers: the one place that knows what a DF Views product id looks like and which
 * viewer addresses are trusted.
 *
 * @package DFViewsWoo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Static helpers around the DF Views viewer service.
 */
final class Dfvi3dpr_Viewer {

	/** Viewer origins the plugin agrees to embed. Nothing else is ever written into a page. */
	const TRUSTED_ORIGINS = array(
		'https://view.dfviews.com',
		'https://staging-view.dfviews.com',
	);

	/**
	 * Public documentation and legal pages of the service (used in UI and readme).
	 * HELP_URL is the DF Views Help home while the WooCommerce article (/help/embed/woocommerce/) is not published yet;
	 * switch it to that article once it answers 200 (WOOCOMMERCE_PLUGIN.md §2.3в, row 0.6.1-9).
	 */
	const HELP_URL    = 'https://dfviews.com/help/';
	const TERMS_URL   = 'https://dfviews.com/legal/terms';
	const PRIVACY_URL = 'https://dfviews.com/legal/privacy';

	/**
	 * DF Views Studio: where the merchant creates and publishes products. Plain links only — no sign-in from WordPress.
	 * There is no supported Studio address that opens one product by its prd_ id (a Studio product link needs the model
	 * reference, which the plugin does not have), so the plugin offers the general entry, never "Edit in Studio".
	 */
	const STUDIO_URL = 'https://studio.dfviews.com/';
	const SIGNUP_URL = 'https://studio.dfviews.com/signup';

	/** Support contact shown to the merchant in the admin (never on the storefront). */
	const SUPPORT_EMAIL   = 'support@dfviews.com';
	const SUPPORT_SUBJECT = 'DF Views – 3D Product Viewer support';

	/**
	 * mailto: link to support. The body is a hint the merchant fills in and sends; callers pass only plugin facts
	 * (version, error code, step) — never shopper, order, token or log data.
	 *
	 * @param string $body Optional plain-text body.
	 * @return string
	 */
	public static function support_mailto( string $body = '' ): string {
		$url = 'mailto:' . self::SUPPORT_EMAIL . '?subject=' . rawurlencode( self::SUPPORT_SUBJECT );
		return '' === $body ? $url : $url . '&body=' . rawurlencode( $body );
	}

	/** Product ids are `prd_` followed by upper-case letters and digits, as issued by DF Views (same rule as the DF Views embed code). */
	const PRODUCT_ID_PATTERN = '/^prd_[0-9A-Z]{1,64}$/';

	/**
	 * The viewer origin this site uses, or an empty string when the configured value is not a trusted address.
	 *
	 * @return string
	 */
	public static function origin(): string {
		$configured = untrailingslashit( (string) DFVI3DPR_VIEWER_ORIGIN );
		return in_array( $configured, self::TRUSTED_ORIGINS, true ) ? $configured : '';
	}

	/**
	 * Whether the configured viewer address is one of the trusted ones.
	 *
	 * @return bool
	 */
	public static function origin_is_trusted(): bool {
		return '' !== self::origin();
	}

	/**
	 * Whether the site talks to the production viewer (false on the staging viewer).
	 *
	 * @return bool
	 */
	public static function is_production(): bool {
		return self::origin() === self::TRUSTED_ORIGINS[0];
	}

	/**
	 * Address of the `<df-view>` loader script on the configured viewer.
	 *
	 * @return string Empty when the origin is not trusted.
	 */
	public static function loader_url(): string {
		$origin = self::origin();
		return '' === $origin ? '' : $origin . '/embed/v1.js';
	}

	/**
	 * Direct link to the viewer page of a product (the "Open published 3D view" link in the product editor).
	 *
	 * @param string $product_id Checked product id.
	 * @return string
	 */
	public static function product_url( string $product_id ): string {
		$origin = self::origin();
		if ( '' === $origin || ! self::is_product_id( $product_id ) ) {
			return '';
		}
		return $origin . '/?product=' . rawurlencode( $product_id );
	}

	/**
	 * Is the string a DF Views product id?
	 *
	 * @param string $value Candidate.
	 * @return bool
	 */
	public static function is_product_id( string $value ): bool {
		return 1 === preg_match( self::PRODUCT_ID_PATTERN, $value );
	}

	/**
	 * Extract a product id from whatever the merchant pasted: a bare id, the viewer link, or the embed code.
	 *
	 * @param string $raw Pasted text.
	 * @return string The id, or an empty string when none was found.
	 */
	public static function extract_product_id( string $raw ): string {
		$raw = trim( wp_unslash( $raw ) );
		if ( '' === $raw ) {
			return '';
		}
		if ( self::is_product_id( $raw ) ) {
			return $raw;
		}
		// Embed code: product="prd_…"; viewer link: ?product=prd_…; anything else that carries an id.
		if ( preg_match( '/prd_[0-9A-Z]+/', $raw, $m ) && self::is_product_id( $m[0] ) ) {
			return $m[0];
		}
		return '';
	}

	/**
	 * Normalise an aspect-ratio pair such as `16/9,1/1` (desktop, narrow screens). Returns an empty string when invalid.
	 *
	 * @param string $raw Pasted value.
	 * @return string
	 */
	public static function sanitize_ratio( string $raw ): string {
		$raw   = preg_replace( '/\s+/', '', (string) $raw );
		$parts = explode( ',', $raw );
		if ( count( $parts ) > 2 ) {
			return '';
		}
		foreach ( $parts as $part ) {
			if ( ! preg_match( '/^\d+(\.\d+)?\/\d+(\.\d+)?$/', $part ) ) {
				return '';
			}
		}
		return implode( ',', $parts );
	}

	/**
	 * Split a ratio pair into CSS `aspect-ratio` values.
	 *
	 * @param string $ratio Sanitised pair.
	 * @return array{0:string,1:string} Desktop and narrow-screen values.
	 */
	public static function ratio_pair( string $ratio ): array {
		$parts  = explode( ',', $ratio );
		$wide   = str_replace( '/', ' / ', $parts[0] );
		$narrow = str_replace( '/', ' / ', $parts[1] ?? $parts[0] );
		return array( $wide, $narrow );
	}

	/**
	 * Validate a start configuration string `group:variant,…` (same syntax as the viewer's `config` attribute).
	 * Slugs follow the viewer protocol: letters, digits, `_` and `-`, up to 64 characters, up to 32 pairs.
	 *
	 * @param string $raw Pasted value.
	 * @return string Sanitised string or empty.
	 */
	public static function sanitize_config( string $raw ): string {
		$raw = preg_replace( '/\s+/', '', (string) $raw );
		if ( '' === $raw ) {
			return '';
		}
		$pairs = array();
		foreach ( explode( ',', $raw ) as $pair ) {
			if ( ! preg_match( '/^([A-Za-z0-9_-]{1,64}):([A-Za-z0-9_-]{1,64})$/', $pair ) ) {
				return '';
			}
			$pairs[] = $pair;
		}
		return count( $pairs ) > 32 ? '' : implode( ',', $pairs );
	}
}

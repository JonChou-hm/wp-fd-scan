<?php
/**
 * How a courier is shown on the checkout: the merchant's own logo image when
 * one is set in the courier settings, otherwise the courier's logo supplied by
 * the product owner in assets/logos/, otherwise the courier's name as a
 * coloured wordmark; plus the plugin's own line icons for the delivery types.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Checkout;

use BulCommerce\Shipping\CourierProfiles;

final class CourierBrand {

	/** Wordmark text and colour per courier. */
	private const WORDMARKS = array(
		'econt'       => array( 'ECONT', '#1b3f8f' ),
		'speedy'      => array( 'speedy', '#d7261e' ),
		'pigeon'      => array( 'Pigeon Express', '#e07b00' ),
		'boxnow'      => array( 'BOX NOW', '#1f9d55' ),
		'eushipments' => array( 'euShipments', '#1c6fb8' ),
	);

	/** The logo image bundled with the plugin for a courier (or "pickup"), if any. */
	public static function bundled_url( string $courier ): string {
		foreach ( array( 'svg', 'png' ) as $ext ) {
			if ( preg_match( '/^[a-z0-9]+$/', $courier ) && is_readable( BULCOMMERCE_DIR . 'assets/logos/' . $courier . '.' . $ext ) ) {
				return BULCOMMERCE_URL . 'assets/logos/' . $courier . '.' . $ext;
			}
		}
		return '';
	}

	/**
	 * @return array{url:string,text:string,color:string,custom:bool,default:string}
	 */
	public static function logo( string $courier ): array {
		$profile = CourierProfiles::all()[ $courier ] ?? null;
		$own     = $profile ? (string) $profile->get( 'logo_url' ) : '';
		$default = self::bundled_url( $courier );
		$url     = '' !== $own ? $own : $default;
		[ $text, $color ] = self::WORDMARKS[ $courier ] ?? array( $profile ? $profile->name() : $courier, '#1f2937' );

		/**
		 * The logo of a courier on the checkout.
		 *
		 * @param array{url:string,text:string,color:string} $logo    image URL (empty for the wordmark), wordmark text and colour
		 * @param string                                     $courier courier id
		 */
		$logo = apply_filters(
			'bulcommerce_courier_logo',
			array(
				'url'   => $url,
				'text'  => $text,
				'color' => $color,
			),
			$courier
		);
		return array(
			'url'     => esc_url_raw( (string) ( $logo['url'] ?? '' ) ),
			'text'    => (string) ( $logo['text'] ?? $text ),
			'color'   => sanitize_hex_color( (string) ( $logo['color'] ?? '' ) ) ?: '#1f2937',
			'custom'  => '' !== $own,
			'default' => $default,
		);
	}

	/** Logo of a pickup from the shop. */
	public static function pickup_logo(): ?array {
		$url = self::bundled_url( 'pickup' );
		return '' === $url ? null : array(
			'url'     => $url,
			'text'    => '',
			'color'   => '#1f2937',
			'custom'  => false,
			'default' => $url,
		);
	}

	/** Logo markup for the classic checkout. */
	public static function logo_html( string $courier, string $alt ): string {
		$logo = self::logo( $courier );
		if ( '' !== $logo['url'] ) {
			return '<img class="bulcom-logo bulcom-logo--image" src="' . esc_url( $logo['url'] ) . '" alt="' . esc_attr( $alt ) . '" loading="lazy">';
		}
		return '<span class="bulcom-logo bulcom-logo--text" style="color:' . esc_attr( $logo['color'] ) . '" aria-hidden="true">' . esc_html( $logo['text'] ) . '</span>';
	}

	/**
	 * Line icons (24×24, stroke in currentColor) for delivery types and the picker.
	 *
	 * @return array<string,string> inner SVG markup by name
	 */
	public static function icons(): array {
		return array(
			'office'  => '<path d="M4 21V8l8-5 8 5v13"/><path d="M9 21v-6h6v6"/><path d="M4 21h16"/>',
			'locker'  => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M12 3v18M4 9h8M4 15h8M12 12h8"/>',
			'address' => '<path d="M3 11l9-7 9 7"/><path d="M5 10v10h14V10"/><path d="M10 20v-5h4v5"/>',
			'pickup'  => '<path d="M4 7h16l-1 13H5z"/><path d="M9 7a3 3 0 0 1 6 0"/>',
			'truck'   => '<path d="M3 6h11v10H3z"/><path d="M14 10h4l3 3v3h-7"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
			'search'  => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>',
			'pin'     => '<path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>',
			'chevron' => '<path d="M6 9l6 6 6-6"/>',
		);
	}

	public static function icon_html( string $name, string $css_class = 'bulcom-icon' ): string {
		$paths = self::icons()[ $name ] ?? '';
		if ( '' === $paths ) {
			return '';
		}
		return '<svg class="' . esc_attr( $css_class ) . '" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths . '</svg>'; // Paths are constants of this class.
	}
}

<?php
/**
 * Which edition is running, and what the free edition locks.
 *
 * Smart Swatches and Smart Swatches Pro share every storage key, so a store can move between them
 * without losing anything. The free edition reads and renders the same data but:
 *
 * - never writes a Pro-only setting (the stored value is left untouched, so upgrading to Pro brings
 *   it straight back), and
 * - renders every Pro-only setting, option, attribute value and term value as its free fallback.
 *
 * The admin app shows each locked control with the Pro badge from the design and opens the
 * matching "Upgrade to Pro" dialog (resources/js/admin/pro).
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Edition gate.
 */
final class Edition {

	/**
	 * Upgrade page (the pricing section of the product page, as in 1.0.x).
	 */
	const UPGRADE_URL = 'https://shapedplugin.com/smart-swatches-for-woocommerce/?ref=1#pricing';

	/**
	 * Pro attribute types. Free renders them as the type in the value.
	 */
	const PRO_ATTRIBUTE_TYPES = array( 'img_with_label' => 'image' );

	/**
	 * Pro display styles of an attribute (product page and shop cards). Free renders them as Default.
	 */
	const PRO_PRODUCT_STYLES = array( 'wrap' );

	/**
	 * Pro tooltip types of an attribute, with their free fallback.
	 */
	const PRO_TOOLTIP_TYPES = array( 'text_image' => 'text' );

	/**
	 * Whether this is Smart Swatches Pro. Always false in the free plugin.
	 *
	 * @return bool
	 */
	public static function is_pro() {
		return false;
	}

	/**
	 * Whether a settings field is locked in this edition.
	 *
	 * @param array $field Schema field.
	 * @return bool
	 */
	public static function locks( array $field ) {
		return ! self::is_pro() && ! empty( $field['pro'] );
	}

	/**
	 * Whether a value of a field is a Pro-only option in this edition.
	 *
	 * @param array $field Schema field.
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function locks_option( array $field, $value ) {
		return ! self::is_pro() && ! empty( $field['pro_options'] ) && is_scalar( $value ) && in_array( (string) $value, $field['pro_options'], true );
	}

	/**
	 * The value the free edition uses for a field, given what the store resolved.
	 *
	 * Locked fields use `free` when the field defines one, keep the stored value when it is marked
	 * `free_keeps_stored` (settings the free plugin 1.0.x already offered, so upgraded stores keep what
	 * they chose), and otherwise use `$fallback` (the field's value with nothing saved by Pro).
	 * A Pro-only option of an open field falls back to the field's `free` value or default.
	 *
	 * @param array $field    Schema field.
	 * @param mixed $resolved Value resolved from storage.
	 * @param mixed $fallback Value with nothing saved.
	 * @return mixed
	 */
	public static function value( array $field, $resolved, $fallback ) {
		if ( self::is_pro() ) {
			return $resolved;
		}
		if ( ! empty( $field['pro'] ) ) {
			if ( array_key_exists( 'free', $field ) ) {
				return $field['free'];
			}
			if ( ! empty( $field['free_keeps_stored'] ) ) {
				// A free option, or what the store shows with nothing saved (upgraded stores: 1.x's
				// runtime default, e.g. tooltip effect `grow`, which 1.0.13 rendered too).
				if ( ! isset( $field['free_options'] ) || in_array( $resolved, $field['free_options'], true ) || $resolved === $fallback ) {
					return $resolved;
				}
				// A Pro-only option saved by Pro: the unsaved value when that is free, else the default.
				return in_array( $fallback, $field['free_options'], true ) ? $fallback : $field['default'];
			}
			return $fallback;
		}
		if ( self::locks_option( $field, $resolved ) ) {
			if ( array_key_exists( 'free', $field ) ) {
				return $field['free'];
			}
			return self::locks_option( $field, $fallback ) ? $field['default'] : $fallback;
		}
		return $resolved;
	}

	/**
	 * Free fallback of an attribute type.
	 *
	 * @param string $type Attribute type slug.
	 * @return string
	 */
	public static function attribute_type( $type ) {
		if ( self::is_pro() || ! isset( self::PRO_ATTRIBUTE_TYPES[ $type ] ) ) {
			return $type;
		}
		return self::PRO_ATTRIBUTE_TYPES[ $type ];
	}

	/**
	 * Free fallback of an attribute's display style.
	 *
	 * @param string $style Display style.
	 * @return string
	 */
	public static function product_style( $style ) {
		return ! self::is_pro() && in_array( $style, self::PRO_PRODUCT_STYLES, true ) ? 'default' : $style;
	}

	/**
	 * Free fallback of an attribute's tooltip type.
	 *
	 * @param string $type Tooltip type.
	 * @return string
	 */
	public static function tooltip_type( $type ) {
		if ( self::is_pro() || ! isset( self::PRO_TOOLTIP_TYPES[ $type ] ) ) {
			return $type;
		}
		return self::PRO_TOOLTIP_TYPES[ $type ];
	}

	/**
	 * What the admin apps need to draw the edition (Pro badges, the upgrade dialog, the Pro tab).
	 *
	 * @return array { isPro, upgradeUrl }
	 */
	public static function bootstrap() {
		return array(
			'isPro'      => self::is_pro(),
			'upgradeUrl' => esc_url_raw( self::upgrade_url() ),
		);
	}

	/**
	 * URL of the upgrade page.
	 *
	 * @param string $feature Feature key for analytics (the dialog that sent the shopper there).
	 * @return string
	 */
	public static function upgrade_url( $feature = '' ) {
		$url = self::UPGRADE_URL;
		/**
		 * Filter the "Upgrade to Pro" URL.
		 *
		 * @since 2.0.0
		 *
		 * @param string $url     URL.
		 * @param string $feature Feature key ('' for general links).
		 */
		return (string) apply_filters( 'smart_swatches_upgrade_url', $url, $feature );
	}
}

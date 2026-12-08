<?php
/**
 * Settings sanitizer.
 *
 * Every setting has a type, and a value is cleaned by it before it is saved.
 * A value that does not fit its type falls back to the setting's default,
 * never to blank, so a malformed request cannot wipe a site's configuration.
 * Settings without a type are dropped.
 *
 * Add-ons declare types for their own settings through the
 * ajaxpress_settings_schema filter.
 *
 * @package AjaxPress
 * @since 2.4.3
 */

namespace AjaxPress;

// Exit if access directly.
defined( 'ABSPATH' ) || die( 'Uhu, we don\'t do this here' );

if ( ! class_exists( __NAMESPACE__ . '\Settings_Sanitizer' ) ) {

	/**
	 * Settings sanitizer.
	 */
	class Settings_Sanitizer {

		/**
		 * Types of the free settings.
		 *
		 * Each rule is array( 'type' => …, …options ). Types: bool, int, float,
		 * enum, color, url, text, textarea, selectors, html_classes, html_id,
		 * css, css_length, duration, bar_weight, font_weight, id_list,
		 * ref_list, special_list.
		 *
		 * @return array
		 */
		public static function schema() {
			$schema = array(
				'enable_navigation'  => array( 'type' => 'bool' ),
				'disable_for_admins' => array( 'type' => 'bool' ),
				'bypass_auth_forms'  => array( 'type' => 'bool' ),
				'ignore_links'       => array( 'type' => 'textarea' ),
				'loader_type'        => array(
					'type'   => 'enum',
					'values' => array( 'progressbar', 'spinner', 'none' ),
				),
				'progressbar'        => array( 'type' => 'bool' ),
				'loader'             => array( 'type' => 'bool' ),
				'scroll_to_top'      => array( 'type' => 'bool' ),
				'custom_css'         => array( 'type' => 'css' ),
				'cf_exclude_urls'    => array( 'type' => 'textarea' ),
				'cf_exclude_posts'   => array( 'type' => 'id_list' ),
				'cf_exclude_terms'   => array( 'type' => 'ref_list' ),
				'cf_exclude_special' => array( 'type' => 'special_list' ),
			);

			/**
			 * Filters the setting types, so add-ons can declare their own.
			 *
			 * @param array $schema Rules keyed by setting name.
			 */
			return apply_filters( 'ajaxpress_settings_schema', $schema );
		}

		/**
		 * Clean a set of settings about to be saved.
		 *
		 * @param array $settings Settings to save.
		 * @param array $defaults Defaults, the fallback for invalid values.
		 * @return array Only settings with a type, each cleaned.
		 */
		public static function sanitize( $settings, $defaults ) {
			if ( ! is_array( $settings ) ) {
				return array();
			}

			$schema = self::schema();
			$clean  = array();

			foreach ( $settings as $key => $value ) {
				if ( ! isset( $schema[ $key ] ) ) {
					continue;
				}
				$default       = isset( $defaults[ $key ] ) ? $defaults[ $key ] : null;
				$clean[ $key ] = self::sanitize_value( $value, $schema[ $key ], $default );
			}

			return $clean;
		}

		/**
		 * Clean one value by its rule.
		 *
		 * @param mixed $value   Value.
		 * @param array $rule    Rule.
		 * @param mixed $fallback Value to use when it does not fit.
		 * @return mixed
		 */
		public static function sanitize_value( $value, $rule, $fallback ) {
			switch ( $rule['type'] ) {
				case 'bool':
					return (bool) wp_validate_boolean( $value );

				case 'int':
					if ( ! is_numeric( $value ) ) {
						return $fallback;
					}
					return self::clamp( (int) round( (float) $value ), $rule );

				case 'float':
					if ( ! is_numeric( $value ) ) {
						return $fallback;
					}
					return self::clamp( (float) $value, $rule );

				case 'enum':
					$value = is_scalar( $value ) ? (string) $value : '';
					return in_array( $value, $rule['values'], true ) ? $value : $fallback;

				case 'color':
					$value = is_string( $value ) ? trim( $value ) : '';
					return self::is_color( $value ) ? $value : $fallback;

				case 'url':
					return is_string( $value ) ? esc_url_raw( trim( $value ) ) : $fallback;

				case 'text':
					return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : $fallback;

				case 'textarea':
				case 'selectors':
					return is_scalar( $value ) ? sanitize_textarea_field( (string) $value ) : $fallback;

				case 'html_classes':
					if ( ! is_scalar( $value ) ) {
						return $fallback;
					}
					$classes = array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $value ) ) );
					return implode( ' ', $classes );

				case 'html_id':
					return is_scalar( $value ) ? sanitize_html_class( (string) $value ) : $fallback;

				case 'css':
					// CSS has no use for markup, and a tag is the only way out of
					// the <style> element it is printed into.
					return is_scalar( $value ) ? wp_strip_all_tags( (string) $value ) : $fallback;

				case 'css_length':
					$value = is_scalar( $value ) ? trim( (string) $value ) : '';
					return preg_match( '/^-?\d+(\.\d+)?(px|rem|em|%|vh|vw|vmin|vmax|ch|ex)$/i', $value ) ? $value : $fallback;

				case 'duration':
					if ( 'custom' === $value ) {
						return 'custom';
					}
					return is_numeric( $value ) && (float) $value >= 0 && (float) $value <= 10 ? (string) (float) $value : $fallback;

				case 'bar_weight':
					$value = is_scalar( $value ) ? (string) $value : '';
					if ( in_array( $value, array( 'thin', 'normal', 'large', 'custom' ), true ) ) {
						return $value;
					}
					// Pre-2.3 sites stored a number of pixels.
					return ctype_digit( $value ) && (int) $value <= 100 ? $value : $fallback;

				case 'font_weight':
					$value = is_scalar( $value ) ? (string) $value : '';
					if ( in_array( $value, array( 'normal', 'bold', 'light', 'medium', 'lighter', 'bolder' ), true ) ) {
						return $value;
					}
					return preg_match( '/^[1-9]00$/', $value ) ? $value : $fallback;

				case 'id_list':
					return self::list_of( $value, '/^\d+$/', 'absint' );

				case 'ref_list':
					// "taxonomy:term_id", and the "special:key" pages the Cache
					// screen's picker stores alongside them.
					return self::list_of( $value, '/^[a-z0-9_-]+:[a-z0-9_-]+$/i' );

				case 'special_list':
					return self::list_of( $value, '/^special:[a-z0-9_-]+$/i' );
			}

			return $fallback;
		}

		/**
		 * Keep a number inside the rule's range.
		 *
		 * @param int|float $number Number.
		 * @param array     $rule   Rule with optional min and max.
		 * @return int|float
		 */
		private static function clamp( $number, $rule ) {
			if ( isset( $rule['min'] ) && $number < $rule['min'] ) {
				return $rule['min'];
			}
			if ( isset( $rule['max'] ) && $number > $rule['max'] ) {
				return $rule['max'];
			}
			return $number;
		}

		/**
		 * Whether a string is a CSS colour: hex, rgb(a), hsl(a) or a keyword.
		 *
		 * @param string $value Value.
		 * @return bool
		 */
		private static function is_color( $value ) {
			return (bool) preg_match(
				'/^(#[0-9a-f]{3,4}|#[0-9a-f]{6}|#[0-9a-f]{8}|(rgb|rgba|hsl|hsla)\([0-9.,%\s\/-]+\)|[a-z]+)$/i',
				$value
			);
		}

		/**
		 * Keep the items of a list that match a pattern, unique, in order.
		 *
		 * @param mixed         $value   List.
		 * @param string        $pattern Pattern each item must match.
		 * @param callable|null $cast    Optional cast for each kept item.
		 * @return array
		 */
		private static function list_of( $value, $pattern, $cast = null ) {
			if ( ! is_array( $value ) ) {
				return array();
			}

			$out = array();
			foreach ( $value as $item ) {
				$item = is_scalar( $item ) ? sanitize_text_field( (string) $item ) : '';
				if ( '' === $item || ! preg_match( $pattern, $item ) ) {
					continue;
				}
				$out[] = $cast ? call_user_func( $cast, $item ) : $item;
			}

			return array_values( array_unique( $out ) );
		}
	}
}

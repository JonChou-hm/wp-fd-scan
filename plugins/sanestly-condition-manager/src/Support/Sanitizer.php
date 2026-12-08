<?php
/**
 * Settings and input sanitization.
 *
 * @package Sanestly\ConditionManager
 */

namespace Sanestly\ConditionManager\Support;

use Sanestly\ConditionManager\Condition\ConditionRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Allowlists settings and condition write values.
 */
final class Sanitizer {

	const OPTION_KEY = 'sncm_settings';

	const BULK_NO_CHANGE = '__sncm_no_change__';

	/** @var ConditionRegistry */
	private $registry;

	/**
	 * @param ConditionRegistry $registry Registry.
	 */
	public function __construct( ConditionRegistry $registry ) {
		$this->registry = $registry;
	}

	/**
	 * Default settings array.
	 *
	 * @return array<string, mixed>
	 */
	public function defaults() {
		return array(
			'global_default'           => 'none',
			'display_position'         => 'before_add_to_cart',
			'frontend_label'           => __( 'Condition:', 'sanestly-condition-manager' ),
			'delete_data_on_uninstall' => false,
			'show_product_list_column' => false,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get_settings() {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return $this->sanitize_settings( array_merge( $this->defaults(), $stored ) );
	}

	/**
	 * @param mixed $input Raw settings.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( $input ) {
		$defaults = $this->defaults();
		if ( ! is_array( $input ) ) {
			return $defaults;
		}
		$out = $defaults;

		$global                = isset( $input['global_default'] ) ? (string) $input['global_default'] : 'none';
		$out['global_default'] = $this->sanitize_global_default( $global );

		$position                = isset( $input['display_position'] ) ? (string) $input['display_position'] : 'before_add_to_cart';
		$allowed_positions       = array( 'near_price', 'before_add_to_cart', 'after_add_to_cart', 'product_meta' );
		$out['display_position'] = in_array( $position, $allowed_positions, true ) ? $position : 'before_add_to_cart';

		$label                 = isset( $input['frontend_label'] ) ? $input['frontend_label'] : $defaults['frontend_label'];
		$out['frontend_label'] = $this->sanitize_plain_label( $label );

		$out['delete_data_on_uninstall'] = ! empty( $input['delete_data_on_uninstall'] );
		$out['show_product_list_column'] = ! empty( $input['show_product_list_column'] );

		return $out;
	}

	/**
	 * @param string $value Candidate global default.
	 * @return string
	 */
	public function sanitize_global_default( $value ) {
		$value = (string) $value;
		if ( 'none' === $value ) {
			return 'none';
		}
		return $this->registry->has( $value ) ? $value : 'none';
	}

	/**
	 * Plain text label; strips tags.
	 *
	 * @param mixed $label Raw label.
	 * @return string
	 */
	public function sanitize_plain_label( $label ) {
		$label = wp_unslash( (string) $label );
		$label = wp_strip_all_tags( $label );
		return $label;
	}

	/**
	 * Sanitize parent product write value.
	 * Empty string / 'inherit' / 'default' → null (delete meta).
	 * 'none' → 'none'.
	 * Registered key → key.
	 * Unknown → null (do not write unknown from UI; preserve handled by caller).
	 *
	 * @param mixed $value Raw POST value.
	 * @return string|null Null means delete meta (inherit/default).
	 */
	public function sanitize_parent_write( $value ) {
		$value = is_string( $value ) || is_numeric( $value ) ? (string) wp_unslash( $value ) : '';
		$value = trim( $value );
		if ( '' === $value || 'inherit' === $value || 'default' === $value || 'use_store_default' === $value ) {
			return null;
		}
		if ( 'none' === $value ) {
			return 'none';
		}
		if ( $this->registry->has( $value ) ) {
			return $value;
		}
		return null;
	}

	/**
	 * Sanitize variation write value (inherit deletes meta).
	 *
	 * @param mixed $value Raw value.
	 * @return string|null
	 */
	public function sanitize_variation_write( $value ) {
		$value = is_string( $value ) || is_numeric( $value ) ? (string) wp_unslash( $value ) : '';
		$value = trim( $value );
		if ( '' === $value || 'inherit' === $value ) {
			return null;
		}
		if ( 'none' === $value ) {
			return 'none';
		}
		if ( $this->registry->has( $value ) ) {
			return $value;
		}
		return null;
	}

	/**
	 * Bulk edit: no-change sentinel returns special marker.
	 *
	 * @param mixed $value Raw.
	 * @return string|null|false false = no change; null = inherit; string = store.
	 */
	public function sanitize_bulk_write( $value ) {
		$value = is_string( $value ) || is_numeric( $value ) ? (string) wp_unslash( $value ) : '';
		$value = trim( $value );
		if ( self::BULK_NO_CHANGE === $value || '' === $value ) {
			return false;
		}
		return $this->sanitize_parent_write( $value );
	}
}

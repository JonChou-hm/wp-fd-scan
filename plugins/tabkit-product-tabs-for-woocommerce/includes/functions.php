<?php
/**
 * Shared helpers.
 *
 * @package TabKit
 */

defined( 'ABSPATH' ) || exit;

/** Product meta key holding the ordered list of TabKit tabs. */
const TABKIT_META_TABS = '_tabkit_tabs';

/** Product meta key holding default WooCommerce tab overrides. */
const TABKIT_META_DEFAULTS = '_tabkit_default_tabs';

/** Option key for plugin settings. */
const TABKIT_OPTION = 'tabkit_settings';

/**
 * Get plugin settings merged with defaults.
 *
 * @return array
 */
function tabkit_get_settings() {
	$defaults = array(
		'content_filter' => 'the_content',
		'show_heading'   => 1,
		'delete_data'    => 0,
	);
	$saved    = get_option( TABKIT_OPTION, array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
}

/**
 * The default WooCommerce tabs TabKit can manage.
 *
 * @return array key => label
 */
function tabkit_default_tab_labels() {
	return array(
		'description'            => __( 'Description', 'tabkit-product-tabs-for-woocommerce' ),
		'additional_information' => __( 'Additional information', 'tabkit-product-tabs-for-woocommerce' ),
		'reviews'                => __( 'Reviews', 'tabkit-product-tabs-for-woocommerce' ),
	);
}

/**
 * Get the stored tabs of a product, normalized.
 *
 * Each item: array( 'type' => 'custom'|'saved', 'key' => string, 'title' => string,
 * 'content' => string, 'saved_id' => int, 'source' => string ).
 *
 * @param int $product_id Product ID.
 * @return array
 */
function tabkit_get_product_tabs( $product_id ) {
	$tabs = get_post_meta( $product_id, TABKIT_META_TABS, true );
	if ( ! is_array( $tabs ) ) {
		return array();
	}
	$out = array();
	foreach ( $tabs as $tab ) {
		if ( ! is_array( $tab ) ) {
			continue;
		}
		$out[] = wp_parse_args(
			$tab,
			array(
				'type'     => 'custom',
				'key'      => '',
				'title'    => '',
				'content'  => '',
				'saved_id' => 0,
				'source'   => '',
			)
		);
	}
	return $out;
}

/**
 * Sanitize a tab array coming from storage or user input.
 *
 * @param array $tab Raw tab.
 * @return array|null Clean tab or null if invalid.
 */
function tabkit_sanitize_tab( $tab ) {
	$type = ( isset( $tab['type'] ) && 'saved' === $tab['type'] ) ? 'saved' : 'custom';
	$key  = isset( $tab['key'] ) ? sanitize_key( $tab['key'] ) : '';
	if ( '' === $key ) {
		$key = 'tk' . strtolower( wp_generate_password( 8, false ) );
	}
	$clean = array(
		'type'   => $type,
		'key'    => $key,
		'source' => isset( $tab['source'] ) ? sanitize_text_field( $tab['source'] ) : '',
	);
	if ( 'saved' === $type ) {
		$clean['saved_id'] = isset( $tab['saved_id'] ) ? absint( $tab['saved_id'] ) : 0;
		if ( ! $clean['saved_id'] ) {
			return null;
		}
	} else {
		$clean['title']   = isset( $tab['title'] ) ? sanitize_text_field( $tab['title'] ) : '';
		$clean['content'] = isset( $tab['content'] ) ? wp_kses_post( $tab['content'] ) : '';
		if ( '' === $clean['title'] && '' === trim( $clean['content'] ) ) {
			return null;
		}
	}
	return $clean;
}

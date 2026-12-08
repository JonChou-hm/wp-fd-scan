<?php
/**
 * Namespaced helper functions, autoloaded by Composer.
 *
 * @package Sptable
 */

namespace SimpleProductTable\Support;

/**
 * Whether Pro (premium) code is allowed to run on this site.
 *
 * Single gate for every future Pro-only feature. Always false in the free
 * build; the premium build overrides it once a licensing layer is in place.
 *
 * @return bool
 */
function is_premium() {
	return false;
}

/**
 * Recursively sanitize an array (or array of arrays) of submitted values.
 *
 * @param array $data Array (possibly nested) to sanitize.
 * @return array
 */
function sanitize_text_field_array_of_array( $data ) {
	$to_return = array();
	foreach ( $data as $key => $value ) {
		if ( is_array( $value ) ) {
			$to_return[ $key ] = sanitize_text_field_array_of_array( wp_unslash( $value ) );
		} else {
			$to_return[ $key ] = sanitize_text_field( wp_unslash( $value ) );
		}
	}
	return $to_return;
}

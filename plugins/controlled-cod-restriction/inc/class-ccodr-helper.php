<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
     *
     *
     * @param float $max_cod_total Maximum allowed COD order total.
     * @param float $cart_total Cart order total.
     * @return bool True if all items allowed, false if restricted.
     */
function ccodr_order_total_check( $max_cod_total, $cod_cart_total ) {

    if(!$max_cod_total || $max_cod_total == 0){
        return true;
    }

    if ($cod_cart_total > $max_cod_total){
        return false;
    }

    return true;

}

/**
 * 
 *
 * @param array $allowed_cats Array of allowed category slugs or IDs.
 * @param array $cart_cats Array of cart product category slugs or IDs.
 * @return bool True if all items allowed, false if restricted.
 */
function ccodr_category_check( $allowed_cats, $cart_cats ) {

     if ( empty( $allowed_cats ) ) {
        return true;
     }

    $expanded_allowed = [];

    if ( ! empty( $allowed_cats ) && is_array( $allowed_cats ) ) {
        foreach ( $allowed_cats as $slug ) {
            $term = get_term_by( 'slug', $slug, 'product_cat' );
            if ( $term && ! is_wp_error( $term ) ) {
                $expanded_allowed[] = $term->slug;

                $child_ids = get_term_children( $term->term_id, 'product_cat' );
                if ( ! empty( $child_ids ) && ! is_wp_error( $child_ids ) ) {
                    foreach ( $child_ids as $child_id ) {
                        $child_term = get_term( $child_id, 'product_cat' );
                        if ( $child_term && ! is_wp_error( $child_term ) ) {
                            $expanded_allowed[] = $child_term->slug;
                        }
                    }
                }
            }
        }

        $expanded_allowed = array_values( array_unique( $expanded_allowed, SORT_STRING ) );
    }

    if ( $cart_cats ) {
        foreach ( $cart_cats as $cat_slug ) {
            if ( ! in_array( $cat_slug, $expanded_allowed, true )) {
                return false;
                break;
            }
        }
    }

    return true;

}
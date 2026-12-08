<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
	
																	 Woocommerce Pagination
																			
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if (!function_exists('vb_woocommerce_pagination')) {
function vb_woocommerce_pagination() {
if ( function_exists ( "is_woocommerce" )) {
	
	if ( ! wc_get_loop_prop( 'is_paginated' ) || ! woocommerce_products_will_display() ) {
		return;
	}

	$args = array(
		'total'   => wc_get_loop_prop( 'total_pages' ),
		'current' => wc_get_loop_prop( 'current_page' ),
		'base'    => esc_url_raw( add_query_arg( 'product-page', '%#%', false ) ),
		'format'  => '?product-page=%#%',
	);

	if ( ! wc_get_loop_prop( 'is_shortcode' ) ) {
		$args['format'] = '';
		$args['base']   = esc_url_raw( str_replace( 999999999, '%#%', remove_query_arg( 'add-to-cart', get_pagenum_link( 999999999, false ) ) ) );
	}
	extract($args);
 
	$total   = isset( $total ) ? $total : wc_get_loop_prop( 'total_pages' );
	$current = isset( $current ) ? $current : wc_get_loop_prop( 'current_page' );
	$base    = isset( $base ) ? $base : esc_url_raw( str_replace( 999999999, '%#%', remove_query_arg( 'add-to-cart', get_pagenum_link( 999999999, false ) ) ) );
	$format  = isset( $format ) ? $format : '';
	
	if ( $total <= 1 ) {
		return;
	}
	?>
 
	<div class="vb-pagination"  >
    <div class="vb-pagenavi vb-pagination-ajax">
	<nav class="woocommerce-pagination vb-pagination-wrap"  >
    <?php 
 	$pagination_html = paginate_links(
		apply_filters(
			'woocommerce_pagination_args',
			array(
				'base'      => $base,
				'format'    => $format,
				'add_args'  => false,
				'current'   => max( 1, $current ),
				'total'     => $total,
				'prev_text' => is_rtl() ? '&rarr;' : '<',
				'next_text' => is_rtl() ? '&larr;' : '>',
				'type'      => '',
				'end_size'  => 3,
				'mid_size'  => 3,
			)
		)
	);

 	$class_names = array(
	'page'                => 'vb-btn-pagenavi page',
	'current'             => 'vb-btn-pagenavi current',
	'prev'                => 'vb-btn-pagenavi previouspostslink',
	'next'                => 'vb-btn-pagenavi nextpostslink',
	'dots'                => 'vb-btn-pagenavi extend',
	);

	$pagination_html = str_replace('page-numbers current', $class_names['current'], $pagination_html);
	$pagination_html = str_replace('page-numbers dots', $class_names['dots'], $pagination_html);
	$pagination_html = str_replace('page-numbers prev', $class_names['prev'], $pagination_html);
	$pagination_html = str_replace('page-numbers next', $class_names['next'], $pagination_html);
	$pagination_html = str_replace('page-numbers', $class_names['page'], $pagination_html);

	echo wp_kses(vb_number_replace($pagination_html),vb_kses());
	?>
    </div> 
    </nav> 
    </div> 

<?php 
}
}
}

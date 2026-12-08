<?php
// disable direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// create shortcode
function daquote_shortcode( $daquote_atts ) {
	// initialize output
	$output = '';
	// shortcode attributes
	$daquote_atts = shortcode_atts( array(
		'quote_cat' => '',
		'quote_author' => '',
		'no_quotes_text' => __( 'No quotes are found.', 'display-a-quote' ),
	), $daquote_atts );
	// quotes query
	$daquote_query_args = array(
		'post_type' => 'daquote_quote',
		'daquote_cat' => $daquote_atts['quote_cat'],
		'post_status' => 'publish',
		'orderby' => 'rand',
		'order' => 'DESC',
		'posts_per_page' => 1,
	);
	$daquote_query = new WP_Query( $daquote_query_args );
	if ( $daquote_query->have_posts() ) :
		while( $daquote_query->have_posts() ): $daquote_query->the_post();
			$output .= '<blockquote class="daquote">';
			$output .= '<div class="daquote-content">' . wp_kses_post( wpautop( get_the_content() ) ) . '</div>';
			if ( $daquote_atts['quote_author'] != 'false' ) {
				$hide_author_settings_page = get_option( 'daquote-setting-4' );
				if ( $hide_author_settings_page != 'yes' ) {
					$hide_author_single_quote = get_post_meta( get_the_ID(), 'daquote-hide-author', true );
					if ( $hide_author_single_quote != 'yes' ) {
						$output .= '<div class="daquote-author">' . '&mdash;&nbsp;' . esc_html( get_the_title() ) . '</div>';
					}
				}
			}
			$output .= '</blockquote>';
		endwhile;
	else:
		// if no quotes
		$output .= '<p class="daquote-no-quotes">';
		$output .= esc_html( $daquote_atts['no_quotes_text'] );
		$output .= '</p>';
	endif;
	// return output
	return $output;
}
add_shortcode( 'daquote', 'daquote_shortcode' );

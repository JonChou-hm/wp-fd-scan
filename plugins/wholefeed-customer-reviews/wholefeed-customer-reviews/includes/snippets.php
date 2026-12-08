<?php
/**
 * The smaller shortcodes: one featured review, and an inline rating badge.
 * Both are also available as blocks (see block.php).
 *
 * @package Wholefeed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * [wholefeed_review id="42"] : one review on its own as a highlighted quote.
 *
 * Respects the review's visibility: a review hidden for a moderation reason
 * renders nothing, so a featured review can never slip past the normal rules.
 *
 * @param array|string $atts Shortcode attributes.
 * @return string
 */
function wholefeed_single_shortcode( $atts = array() ) {

	$atts = shortcode_atts(
		array(
			'id'         => 0,
			'scheme'     => '',
			'card_style' => '',
			'density'    => '',
			'card_align' => '',
		),
		$atts,
		'wholefeed_review'
	);

	$id = absint( $atts['id'] );

	if ( ! $id ) {
		return '';
	}

	$post = get_post( $id );

	if ( ! $post || 'wholefeed_review' !== $post->post_type || 'publish' !== $post->post_status ) {
		return '';
	}

	$options = wholefeed_get_options();
	$review  = wholefeed_build_review( $id, $options );

	if ( ! $review['display'] ) {
		return '';
	}

	wholefeed_enqueue_assets();

	$classes = wholefeed_style_classes(
		$options,
		array(
			'color_scheme' => sanitize_key( $atts['scheme'] ),
			'card_style'   => sanitize_key( $atts['card_style'] ),
			'density'      => sanitize_key( $atts['density'] ),
			'card_align'   => sanitize_key( $atts['card_align'] ),
		)
	);

	ob_start();
	?>
	<div class="<?php echo esc_attr( implode( ' ', array_merge( array( 'if-reviews-wrap', 'if-featured' ), $classes ) ) ); ?>">
		<?php wholefeed_render_card( $review, $options, false, 'if-featured-card' ); ?>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'wholefeed_review', 'wholefeed_single_shortcode' );

/**
 * [wholefeed_rating] : "★★★★★ 4.8 from 120 reviews" as an inline badge.
 *
 * Attributes: source, category (same as [wholefeed_reviews]); stars="no" hides
 * the stars; count="no" hides the "from N reviews" text.
 *
 * @param array|string $atts Shortcode attributes.
 * @return string
 */
function wholefeed_rating_shortcode( $atts = array() ) {

	$atts = shortcode_atts(
		array(
			'source'   => '',
			'category' => '',
			'stars'    => 'yes',
			'count'    => 'yes',
		),
		$atts,
		'wholefeed_rating'
	);

	$stats = wholefeed_get_stats(
		wholefeed_parse_list( $atts['source'] ),
		wholefeed_parse_list( $atts['category'], 'sanitize_title' )
	);

	if ( empty( $stats['count'] ) ) {
		return '';
	}

	$show_stars = wholefeed_to_bool( $atts['stars'] );
	$show_count = wholefeed_to_bool( $atts['count'] );

	wholefeed_enqueue_assets();

	$value = '<span class="if-rating-value">' . esc_html( number_format_i18n( $stats['average'], 1 ) ) . '</span>';

	if ( $show_count ) {
		// One sentence, so translators can order the rating and count freely.
		$text = '<span class="if-rating-count">' . sprintf(
			/* translators: 1: average rating, e.g. 4.8; 2: number of reviews */
			esc_html( _n( '%1$s from %2$s review', '%1$s from %2$s reviews', $stats['count'], 'wholefeed-customer-reviews' ) ),
			$value,
			esc_html( number_format_i18n( $stats['count'] ) )
		) . '</span>';
	} else {
		$text = $value;
	}

	ob_start();
	?>
	<span class="<?php echo esc_attr( implode( ' ', array_merge( array( 'if-reviews-wrap', 'if-rating-badge' ), preg_grep( '/^if-text-/', wholefeed_style_classes( wholefeed_get_options() ) ) ) ) ); ?>"><?php
	if ( $show_stars ) {
		wholefeed_render_stars( $stats['average'], 'if-stars if-stars-small', 1 );
	}
	echo $text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
	?></span>
	<?php
	return trim( ob_get_clean() );
}
add_shortcode( 'wholefeed_rating', 'wholefeed_rating_shortcode' );

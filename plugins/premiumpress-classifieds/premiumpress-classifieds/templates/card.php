<?php
/**
 * One listing card in a grid.
 *
 * Override by copying to yourtheme/ppclassifieds/card.php.
 *
 * @package PremiumPress
 *
 * @var array{post_id:int, excerpt:bool, distance?:string} $args
 */

defined( 'ABSPATH' ) || exit;

$ppclassifieds_id    = (int) $args['post_id'];
$ppclassifieds_link  = get_permalink( $ppclassifieds_id );
$ppclassifieds_img   = PPClassifieds_Listing::primary_image_id( $ppclassifieds_id );
$ppclassifieds_cat   = PPClassifieds_Listing::category( $ppclassifieds_id );
$ppclassifieds_place = PPClassifieds_Listing::place( $ppclassifieds_id );
$ppclassifieds_open  = PPClassifieds_Profiles::has_section( 'hours' ) ? PPClassifieds_Listing::open_now( $ppclassifieds_id ) : null;

// Profile fields marked for cards, e.g. Price and Condition on a classifieds site.
$ppclassifieds_facts = array();
foreach ( PPClassifieds_Profiles::fields() as $ppclassifieds_key => $ppclassifieds_field ) {
	if ( ! empty( $ppclassifieds_field['card'] ) ) {
		$ppclassifieds_value = PPClassifieds_Profiles::display( (int) $ppclassifieds_id, $ppclassifieds_key, $ppclassifieds_field );
		if ( '' !== $ppclassifieds_value ) {
			$ppclassifieds_facts[] = $ppclassifieds_value;
		}
	}
}

// Built-in design: the PremiumPress Directory theme's card.
if ( PPClassifieds_Design::is_builtin() ) :
	$ppclassifieds_stats = PPClassifieds_Engage::stats( $ppclassifieds_id );
	?>
	<article class="ppd-card ppd-card--theme">
		<a class="ppd-card__media" href="<?php echo esc_url( (string) $ppclassifieds_link ); ?>" tabindex="-1" aria-hidden="true">
			<?php if ( $ppclassifieds_img ) : ?>
				<?php echo wp_get_attachment_image( $ppclassifieds_img, 'medium_large', false, array( 'loading' => 'lazy' ) ); ?>
			<?php else : ?>
				<span class="ppd-card__placeholder"><svg viewBox="0 0 24 24" width="40" height="40" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7Zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5Z"/></svg></span>
			<?php endif; ?>
			<?php if ( PPClassifieds_Lifecycle::is_featured( $ppclassifieds_id ) ) : ?>
				<span class="ppd-pill ppd-pill--featured"><?php esc_html_e( 'Featured', 'premiumpress-classifieds' ); ?></span>
			<?php elseif ( $ppclassifieds_cat ) : ?>
				<span class="ppd-pill"><?php echo esc_html( $ppclassifieds_cat->name ); ?></span>
			<?php endif; ?>
			<?php if ( null !== $ppclassifieds_open ) : ?>
				<span class="ppd-badge ppd-card__open <?php echo $ppclassifieds_open ? 'is-open' : 'is-closed'; ?>"><?php echo $ppclassifieds_open ? esc_html__( 'Open now', 'premiumpress-classifieds' ) : esc_html__( 'Closed', 'premiumpress-classifieds' ); ?></span>
			<?php endif; ?>
		</a>
		<?php echo PPClassifieds_Engage::fav_button( $ppclassifieds_id, 'ppd-fav-form--card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in fav_button(). ?>
		<div class="ppd-card__body">
			<div class="ppd-card__head">
				<h3 class="ppd-card__title"><a href="<?php echo esc_url( (string) $ppclassifieds_link ); ?>"><?php echo esc_html( get_the_title( $ppclassifieds_id ) ); ?></a></h3>
				<?php if ( $ppclassifieds_stats['count'] ) : ?>
					<?php /* translators: %s: average rating */ ?>
					<span class="ppd-card__rating" aria-label="<?php echo esc_attr( sprintf( __( 'Rated %s out of 5', 'premiumpress-classifieds' ), number_format_i18n( $ppclassifieds_stats['avg'], 1 ) ) ); ?>">&#9733; <?php echo esc_html( number_format_i18n( $ppclassifieds_stats['avg'], 1 ) ); ?></span>
				<?php endif; ?>
			</div>
			<?php if ( ! empty( $args['excerpt'] ) ) : ?>
				<p class="ppd-card__excerpt"><?php echo esc_html( wp_trim_words( has_excerpt( $ppclassifieds_id ) ? get_the_excerpt( $ppclassifieds_id ) : wp_strip_all_tags( (string) get_post_field( 'post_content', $ppclassifieds_id ) ), 16 ) ); ?></p>
			<?php endif; ?>
			<div class="ppd-card__foot">
				<?php if ( $ppclassifieds_facts ) : ?>
					<span class="ppd-card__price"><?php echo esc_html( implode( ' · ', $ppclassifieds_facts ) ); ?></span>
				<?php endif; ?>
				<?php if ( '' !== $ppclassifieds_place || ! empty( $args['distance'] ) ) : ?>
					<span class="ppd-card__place"><svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2" d="M12 21s-7-6.3-7-12a7 7 0 0 1 14 0c0 5.7-7 12-7 12Z"/><circle cx="12" cy="9" r="2.5" fill="none" stroke="currentColor" stroke-width="2"/></svg><?php echo esc_html( $ppclassifieds_place ); ?><?php echo ! empty( $args['distance'] ) ? ' &middot; ' . esc_html( (string) $args['distance'] ) : ''; ?></span>
				<?php endif; ?>
				<a class="ppd-card__more" href="<?php echo esc_url( (string) $ppclassifieds_link ); ?>"><?php esc_html_e( 'View details', 'premiumpress-classifieds' ); ?> &rarr;<span class="screen-reader-text"> <?php echo esc_html( get_the_title( $ppclassifieds_id ) ); ?></span></a>
			</div>
		</div>
	</article>
	<?php
	return;
endif;
?>
<article class="ppd-card">
	<a class="ppd-card__media" href="<?php echo esc_url( (string) $ppclassifieds_link ); ?>" tabindex="-1" aria-hidden="true">
		<?php if ( $ppclassifieds_img ) : ?>
			<?php echo wp_get_attachment_image( $ppclassifieds_img, 'medium_large', false, array( 'loading' => 'lazy' ) ); ?>
		<?php else : ?>
			<span class="ppd-card__placeholder">
				<svg viewBox="0 0 24 24" width="40" height="40" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7Zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5Z"/></svg>
			</span>
		<?php endif; ?>
		<?php
		$ppclassifieds_badge = (string) apply_filters( 'ppclassifieds_card_badge', '', $ppclassifieds_id );
		if ( '' !== $ppclassifieds_badge ) :
			?>
			<span class="ppd-badge ppd-badge--status"><?php echo esc_html( $ppclassifieds_badge ); ?></span>
		<?php elseif ( PPClassifieds_Lifecycle::is_featured( $ppclassifieds_id ) ) : ?>
			<span class="ppd-badge ppd-badge--featured"><?php esc_html_e( 'Featured', 'premiumpress-classifieds' ); ?></span>
		<?php elseif ( null !== $ppclassifieds_open ) : ?>
			<span class="ppd-badge <?php echo $ppclassifieds_open ? 'is-open' : 'is-closed'; ?>"><?php echo $ppclassifieds_open ? esc_html__( 'Open now', 'premiumpress-classifieds' ) : esc_html__( 'Closed', 'premiumpress-classifieds' ); ?></span>
		<?php endif; ?>
	</a>
	<?php echo PPClassifieds_Engage::fav_button( $ppclassifieds_id, 'ppd-fav-form--card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in fav_button(). ?>
	<div class="ppd-card__body">
		<?php if ( $ppclassifieds_cat ) : ?>
			<p class="ppd-card__cat"><?php echo esc_html( $ppclassifieds_cat->name ); ?></p>
		<?php endif; ?>
		<h3 class="ppd-card__title"><a href="<?php echo esc_url( (string) $ppclassifieds_link ); ?>"><?php echo esc_html( get_the_title( $ppclassifieds_id ) ); ?></a></h3>
		<?php if ( $ppclassifieds_facts ) : ?>
			<p class="ppd-card__facts"><?php echo esc_html( implode( ' · ', $ppclassifieds_facts ) ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $ppclassifieds_place || ! empty( $args['distance'] ) ) : ?>
			<p class="ppd-card__place">
				<?php echo esc_html( $ppclassifieds_place ); ?>
				<?php if ( ! empty( $args['distance'] ) ) : ?>
					<span class="ppd-card__distance"><?php echo esc_html( (string) $args['distance'] ); ?></span>
				<?php endif; ?>
			</p>
		<?php endif; ?>
		<?php if ( ! empty( $args['excerpt'] ) ) : ?>
			<p class="ppd-card__excerpt"><?php echo esc_html( wp_trim_words( has_excerpt( $ppclassifieds_id ) ? get_the_excerpt( $ppclassifieds_id ) : wp_strip_all_tags( (string) get_post_field( 'post_content', $ppclassifieds_id ) ), 18 ) ); ?></p>
		<?php endif; ?>
	</div>
</article>

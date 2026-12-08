<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
$academy_card_style = Academy\Helper::get_settings( 'course_card_style' );
$academy_wishlist_class = 'layout_two' === $academy_card_style || 'layout_four' === $academy_card_style ? 'academy-wishlist-dynamic' : '';
$academy_image_class = 'layout_two' === $academy_card_style || 'layout_four' === $academy_card_style ? 'academy-course-thumbnail-width' : '';
?>
<?php
	$academy_level = get_post_meta( get_the_ID(), 'academy_course_difficulty_level', true );
$academy_is_sticky = \Academy\Helper::is_course_sticky( get_the_ID() );
?>
<div class="academy-course__header">
	<?php
		do_action( 'academy/templates/before_course_loop_header_inner' );
	?>
	<?php if ( $academy_is_sticky ) : ?>
		<div class="academy-course__sticky-badge"><?php echo esc_html( apply_filters( 'academy/templates/loop/sticky_badge_label', __( 'Featured', 'academy' ), get_the_ID() ) ); ?></div>
	<?php endif; ?>
	<?php
	if ( $wishlists_status ) :
		?>
	<div class="academy-course-header-meta">
		<?php if ( $is_already_in_wishlist ) : ?>
			<a class="academy-course__wishlist academy-add-wishlist-btn <?php echo esc_html( $academy_wishlist_class ); ?>" data-course-id="<?php echo esc_attr( get_the_ID() ); ?>"><i class="academy-icon academy-icon--heart" aria-hidden="true"></i></a>
		<?php else : ?>
			<a class="academy-course__wishlist academy-add-wishlist-btn <?php echo esc_html( $academy_wishlist_class ); ?>" data-course-id="<?php echo esc_attr( get_the_ID() ); ?>"><i class="academy-icon academy-icon--heart-o" aria-hidden="true"></i></a>
		<?php endif; ?>
	</div>
		<?php
		endif;
	?>
	<div class="academy-course__thumbnail">
		<a href="<?php echo esc_url( get_the_permalink() ); ?>">
			<img class="academy-course__thumbnail-image <?php echo esc_attr( $academy_image_class ); ?>" src="<?php echo esc_url( Academy\Helper::get_the_course_thumbnail_url( 'academy_thumbnail' ) ); ?>" alt="<?php esc_attr_e( 'thumbnail', 'academy' ); ?>">
		</a>
	</div>
	<?php
		do_action( 'academy/templates/after_course_loop_header_inner' );
	?>
</div>

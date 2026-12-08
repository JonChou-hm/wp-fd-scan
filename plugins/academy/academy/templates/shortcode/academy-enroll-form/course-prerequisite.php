<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$academy_button_text = $is_free ? __( 'Enroll Now', 'academy' ) : __( 'Add to Cart', 'academy' );
?>
<div class="academy-enroll-form-shortcode__price">
	<?php echo wp_kses_post( ucwords( $course_type ) ); ?>
</div>

<div class="academy-enroll-form-shortcode__prerequisite" id="prerequisite-message">
	<div class="academy-shortcode-archive-prerequisite">	
		<p class="academy-shortcode-prerequisites-message"><?php esc_html_e( 'NOTE: Complete prerequisite courses to begin this.', 'academy' ); ?></p>
		<ul class="academy-shortcode-prerequisites-lists">
			<?php
			foreach ( $required_courses as $academy_course_id ) :
				?>
			<li><a href="<?php echo esc_url( get_permalink( $academy_course_id ) ); ?>"><?php echo esc_html( get_the_title( $academy_course_id ) ); ?></a></li>
				<?php
				endforeach;
			?>
		</ul>
	</div>
</div>
<!-- here is button text -->
<button 
	type="button" 
	class="academy-enroll-form-shortcode__prerequisite-button" 
	id="enroll-prerequisite-btn"
>
	<?php echo esc_html( $academy_button_text ); ?>
</button>

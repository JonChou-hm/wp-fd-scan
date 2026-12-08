<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
?>
<div class="academy-single-course__preview">
	<?php
	if ( $preview_video ) :
		// Preview video markup is built in Helper::get_course_preview_video()
		// from an admin-set URL already run through esc_url(). Allow only the
		// <video>/<iframe>/<source>/<div> primitives that helper can emit so a
		// stored-XSS attempt via the course meta cannot leak past this echo.
		$academy_preview_video_allowed_html = array(
			'video'  => array(
				'class'       => array(),
				'id'          => array(),
				'playsinline' => array(),
				'controls'    => array(),
				'data-poster' => array(),
			),
			'iframe' => array(
				'class'                 => array(),
				'src'                   => array(),
				'webkitallowfullscreen' => array(),
				'mozallowfullscreen'    => array(),
				'allowfullscreen'       => array(),
				'allow'                 => array(),
				'frameborder'           => array(),
				'loading'               => array(),
				'title'                 => array(),
				'referrerpolicy'        => array(),
			),
			'source' => array(
				'src'  => array(),
				'type' => array(),
			),
			'div'    => array(
				'class' => array(),
				'id'    => array(),
			),
		);
		echo wp_kses( $preview_video, $academy_preview_video_allowed_html );
	else :
		?>
		<?php
			// phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
			echo '<img class="academy-course__thumbnail-image" src="' . esc_url( Academy\Helper::get_the_course_thumbnail_url( 'academy_thumbnail' ) ) . '" alt="' . esc_attr__( 'thumbnail', 'academy' ) . '">'; ?>
		<?php
		endif;
	?>
</div>
<?php
	$academy_categories = \Academy\Helper::get_the_course_category( get_the_ID() );
if ( ! empty( $academy_categories ) ) {
	foreach ( $academy_categories as $academy_category ) {
		$academy_category_link = get_term_link( $academy_category );
		if ( is_wp_error( $academy_category_link ) ) {
			continue;
		}
		echo '<span class="academy-single-course__categroy academy-single-course__categroy--with-image"><a href="' . esc_url( $academy_category_link ) . '"><img class="academy-single-course__categroy-thumb" src="' . esc_url( \Academy\Helper::get_the_course_category_image_url( $academy_category->term_id ) ) . '" alt="" />' . esc_html( $academy_category->name ) . '</a></span>';
	}
}
?>
<h1 class="academy-single-course__title"><?php the_title(); ?></h1>

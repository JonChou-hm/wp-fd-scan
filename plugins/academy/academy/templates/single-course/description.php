<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- legacy hook names kept for backward compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
?>
<div class="academy-single-course__content-item academy-single-course__content-item--description">
	<h2 class="academy-single-course__content-item--description-title"><?php esc_html_e( 'Course Overview', 'academy' ); ?></h2>
	<?php
		// Course descriptions are written by instructors, so the rendered content
		// is escaped (no script/style) rather than printed raw.
		echo \Academy\Helper::kses_rendered( apply_filters( 'the_content', get_post_field( 'post_content', get_the_ID() ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- escaped with wp_kses() in kses_rendered(); the_content is a WordPress core hook.
	?>
</div>

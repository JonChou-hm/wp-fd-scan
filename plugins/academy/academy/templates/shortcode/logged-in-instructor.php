<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

$academy_user = get_userdata( get_current_user_id() );
$academy_is_instructor = in_array( 'academy_instructor', (array) $academy_user->roles, true );

?>
<div class="academy-reg-thankyou">
	<?php if ( $academy_is_instructor ) : ?>
	<h2 class="academy-reg-thankyou__heading"><?php esc_html_e( 'Congratulations! You are now registered as a instructor.', 'academy' ); ?></h2>
	<p class="academy-reg-thankyou__description"><?php esc_html_e( 'Start learning from today', 'academy' ); ?></p>
	<a class="academy-btn academy-btn--inline-block academy-btn--bg-purple" href="<?php echo esc_url( $dashboard_url ); ?>"><?php esc_html_e( 'Go to Dashboard', 'academy' ); ?></a>
	<?php else : ?>
		<h2 class="academy-reg-thankyou__heading"><?php esc_html_e( 'You are logged in.', 'academy' ); ?></h2>
		<a class="academy-btn academy-btn--inline-block academy-btn--bg-purple" href="<?php echo esc_url( $dashboard_url ); ?>"><?php esc_html_e( 'Go to Dashboard', 'academy' ); ?></a>
	<?php endif ?>
</div>

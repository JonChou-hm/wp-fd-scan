<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$academy_course_type      = \Academy\Helper::get_course_type( $course_id );
$academy_is_enabled_academy_login = \Academy\Helper::get_settings( 'is_enabled_academy_login' );
$academy_template_args    = [ 'course_id' => $course_id ];
$academy_required_levels  = \Academy\Helper::is_plugin_active( 'paid-memberships-pro/paid-memberships-pro.php' ) ? \AcademyProPaidMembershipsPro\Helper::has_course_access( $course_id ) : [];

if ( 'free' !== $academy_course_type || ! empty( $academy_required_levels ) || $is_surecart_integration ) :
	if ( $is_surecart_integration ) {
		\Academy\Helper::get_template( 'shortcode/academy-enroll-form/surecart.php', $academy_template_args );
	} elseif ( 'paid-memberships-pro' === $monetize_engine ) {
		\Academy\Helper::get_template(
			'shortcode/academy-enroll-form/paid-membership-pro.php',
			$academy_template_args
		);
	} elseif ( 'rcp_membership' === $academy_course_type ) {
		\Academy\Helper::get_template( 'shortcode/academy-enroll-form/restrict-content-pro.php', $academy_template_args );
	} elseif ( 'storeengine' === $monetize_engine ) {
		\Academy\Helper::get_template( 'shortcode/academy-enroll-form/storeengine.php', $academy_template_args );
	} elseif ( 'woocommerce' === $monetize_engine ) {
		\Academy\Helper::get_template( 'shortcode/academy-enroll-form/woocommerce.php', $academy_template_args );
	} elseif ( 'edd' === $monetize_engine ) {
		\Academy\Helper::get_template( 'shortcode/academy-enroll-form/easy-digital-downloads.php', $academy_template_args );
	}
	?>
<?php else : ?>
	<div class="academy-enroll-form-shortcode__price">
		<?php echo esc_html( ucwords( $academy_course_type ) ); ?>
	</div>
	
	<form id="academy_course_enroll_form" class="academy-course-enroll-form" method="post" action="#">
	<?php wp_nonce_field( 'academy_nonce' ); ?>
	<input type="hidden" name="course_id" value="<?php echo esc_attr( get_the_ID() ); ?>">
	<?php
	if ( $academy_is_enabled_academy_login && ! is_user_logged_in() ) :
		?>
		<button type="button" class="academy-btn academy-btn--bg-purple academy-btn-popup-login">
			<?php esc_html_e( 'Enroll Now', 'academy' ); ?>
		</button>
	<?php else :
		?>
		<button type="submit" class="academy-btn academy-btn--bg-purple">
				<?php esc_html_e( 'Enroll Now', 'academy' ); ?>
		</button>
		<?php
		endif;
	?>
</form>
<?php endif; ?>

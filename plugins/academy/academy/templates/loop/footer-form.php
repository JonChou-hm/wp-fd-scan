<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
global $authordata;
$academy_course_id                = get_the_ID();
$academy_user_id                  = get_current_user_id();
$academy_is_enabled_academy_login = \Academy\Helper::get_settings( 'is_enabled_academy_login', true );
$academy_force_login_before_enroll = $academy_is_enabled_academy_login && \Academy\Helper::get_settings( 'woo_force_login_before_enroll', true );
$academy_course_permalink         = get_permalink( $academy_course_id );
$academy_continue_learning        = apply_filters( 'academy/templates/start_course_url', \Academy\Helper::get_start_course_permalink( $academy_course_id ), $academy_course_id );
$academy_start_course_link_attributes = apply_filters(
	'academy/templates/start_course_link_attributes',
	array(
		'class' => 'academy-btn academy-btn--bg-purple',
		'href'  => $academy_continue_learning,
	),
	$academy_course_id
);
$academy_total_completed_lessons  = \Academy\Helper::get_total_number_of_completed_course_topics_by_course_and_student_id( $academy_course_id );
$academy_is_enrolled              = \Academy\Helper::is_enrolled( $academy_course_id, $academy_user_id );
$academy_product_id               = isset( $product_id ) ? $product_id : null;
$academy_is_paid                  = isset( $is_paid ) ? $is_paid : false;
$academy_card_style               = \Academy\Helper::get_settings( 'course_card_style' );
$academy_required_levels          = isset( $required_levels ) ? $required_levels : [];
$academy_course_type              = isset( $course_type ) ? $course_type : 'public';
$academy_prerequisite_courses     = apply_filters( 'academy/templates/single_course/prerequisite_courses', false, $academy_course_id );
$academy_prices                   = Academy\Helper::is_plugin_active( 'surecart/surecart.php' ) && Academy\Helper::get_addon_active_status( 'surecart' ) ? ( new AcademyProSurecart\Integration() )->check_integration_and_price( array(), $academy_course_id ) : '';
$academy_is_active_woo            = Academy\Helper::is_plugin_active( 'woocommerce/woocommerce.php' ) ? true : false;
?>

<?php if ( 'layout_two' === $academy_card_style ) :
	Academy\Helper::get_template(
		'loop/author.php'
	);
endif; ?>

<?php if ( 'coming-soon' === $academy_course_type ) : ?>
	<div class="academy-enroll-widget__coming-soon">
		<span class="academy-enroll-widget__coming-soon-status">
			<?php esc_html_e( 'Coming Soon', 'academy' ); ?>
		</span>
	</div>
<?php elseif ( 'public' === $academy_course_type && empty( $academy_required_levels ) ) : ?>
	<div class="academy-widget-enroll__continue">
		<a<?php foreach ( $academy_start_course_link_attributes as $academy_attribute_name => $academy_attribute_value ) :
			if ( '' === $academy_attribute_value || null === $academy_attribute_value || false === $academy_attribute_value ) {
				continue;
			}
			printf(
				' %1$s="%2$s"',
				esc_attr( $academy_attribute_name ),
				'href' === $academy_attribute_name ? esc_url( $academy_attribute_value ) : esc_attr( $academy_attribute_value )
			);
		endforeach; ?>>
			<?php echo esc_html__( 'Start Course', 'academy' ); ?>
		</a>
	</div>
<?php elseif ( $academy_prerequisite_courses ) : ?>
	<?php \AcademyPro\Helper::get_template(
		'course-prerequisites/form-prerequisite.php', [
			'required_courses' => $academy_prerequisite_courses,
			'is_free'  => 'free' === $academy_course_type ? true : false,
		]
	);
	?>
<?php elseif ( $academy_is_enrolled ) : ?>
	<div class="academy-widget-enroll__continue">
		<a<?php foreach ( $academy_start_course_link_attributes as $academy_attribute_name => $academy_attribute_value ) :
			if ( '' === $academy_attribute_value || null === $academy_attribute_value || false === $academy_attribute_value ) {
				continue;
			}
			printf(
				' %1$s="%2$s"',
				esc_attr( $academy_attribute_name ),
				'href' === $academy_attribute_name ? esc_url( $academy_attribute_value ) : esc_attr( $academy_attribute_value )
			);
		endforeach; ?>>
			<?php echo $academy_total_completed_lessons ? esc_html__( 'Continue learning', 'academy' ) : esc_html__( 'Start Course', 'academy' ); ?> 
		</a>
	</div>
<?php elseif ( isset( $is_storeengine_product ) && ! empty( $is_storeengine_product ) ) :
	\Academy\Helper::get_template('loop/storeengine.php', array(
		'is_enabled_academy_login' => $academy_is_enabled_academy_login,
		'integration' => $integration,
		'course_link' => esc_url( $academy_course_permalink ),
		'number_of_price' => $price_qtn,
		'card_style' => $academy_card_style,
	) ); ?>
<?php elseif ( $academy_prices ) :
	Academy\Helper::get_template(
		'loop/surecart-form.php',
		[
			'is_enabled_academy_login' => $academy_is_enabled_academy_login,
			'card_style'   => $academy_card_style,
			'prices'       => $academy_prices,
			'course_permalink' => $academy_course_permalink,
		]
	); ?>
<?php elseif ( $academy_required_levels ) :
	Academy\Helper::get_template(
		'loop/pmp-form.php',
		[
			'is_enabled_academy_login' => $academy_is_enabled_academy_login,
			'card_style'               => $academy_card_style,
			'required_levels'          => $academy_required_levels,
		]
	); ?>
<?php elseif ( $academy_is_paid && $academy_product_id && $academy_is_active_woo ) :
	Academy\Helper::get_template(
		'loop/woo-form.php',
		[
			'force_login_before_enroll' => $academy_force_login_before_enroll,
			'card_style'                => $academy_card_style,
			'product_id'               => $academy_product_id,
		]
	); ?>
<?php elseif ( $academy_is_paid && ! empty( $download_id ) ) :
	Academy\Helper::get_template(
		'loop/edd-form.php',
		[
			'is_enabled_academy_login' => $academy_is_enabled_academy_login,
			'card_style'               => $academy_card_style,
			'download_id'              => $download_id,
		]
	); ?>
<?php elseif ( 'mempr_membership' === $academy_course_type && class_exists( 'MeprProduct' ) && class_exists( '\AcademyProMemberPress\Helper' ) ) :
	\AcademyPro\Helper::get_template(
		'member-press/loop-form.php',
		[
			'membership_id'            => \AcademyProMemberPress\Helper::get_current_course_memberships( $academy_course_id ),
			'card_style'               => $academy_card_style,
			'is_enabled_academy_login' => $academy_is_enabled_academy_login,
		]
	); ?>
<?php elseif ( 'free' === $academy_course_type ) :
	Academy\Helper::get_template(
		'single-course/enroll/enroll-form.php',
		[
			'is_enabled_academy_login' => $academy_is_enabled_academy_login,
		]
	); ?>
<?php endif; ?>

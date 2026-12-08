<?php
/**
 * School Alert Banner.
 *
 * Lets staff publish a site-wide notice (closures, weather, emergencies)
 * from Appearance > Customize > School Alert, with an optional expiry.
 *
 * @package Academica_Companion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register Customizer controls.
 *
 * @param WP_Customize_Manager $wp_customize Customizer manager.
 */
function academica_companion_alert_customize_register( $wp_customize ) {
	$wp_customize->add_section(
		'academica_alert',
		array(
			'title'       => __( 'Alert Banner', 'academica-companion' ),
			'description' => __( 'Show an announcement at the top of every page, e.g. a closure, weather delay or emergency. It switches off automatically after the expiry date.', 'academica-companion' ),
			'priority'    => 25,
		)
	);

	$wp_customize->add_setting( 'academica_alert_enabled', array( 'default' => false, 'sanitize_callback' => 'wp_validate_boolean', 'transport' => 'refresh' ) );
	$wp_customize->add_control( 'academica_alert_enabled', array( 'label' => __( 'Show alert banner', 'academica-companion' ), 'section' => 'academica_alert', 'type' => 'checkbox' ) );

	$wp_customize->add_setting( 'academica_alert_level', array( 'default' => 'info', 'sanitize_callback' => 'academica_companion_alert_sanitize_level' ) );
	$wp_customize->add_control(
		'academica_alert_level',
		array(
			'label'   => __( 'Alert level', 'academica-companion' ),
			'section' => 'academica_alert',
			'type'    => 'radio',
			'choices' => array(
				'info'      => __( 'Information (blue)', 'academica-companion' ),
				'warning'   => __( 'Warning (amber)', 'academica-companion' ),
				'emergency' => __( 'Emergency (red, cannot be dismissed)', 'academica-companion' ),
			),
		)
	);

	$wp_customize->add_setting( 'academica_alert_message', array( 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ) );
	$wp_customize->add_control( 'academica_alert_message', array( 'label' => __( 'Message', 'academica-companion' ), 'section' => 'academica_alert', 'type' => 'textarea', 'input_attrs' => array( 'placeholder' => __( 'School is closed today due to snow.', 'academica-companion' ) ) ) );

	$wp_customize->add_setting( 'academica_alert_link_url', array( 'default' => '', 'sanitize_callback' => 'esc_url_raw' ) );
	$wp_customize->add_control( 'academica_alert_link_url', array( 'label' => __( 'Link (optional)', 'academica-companion' ), 'section' => 'academica_alert', 'type' => 'url' ) );

	$wp_customize->add_setting( 'academica_alert_link_text', array( 'default' => __( 'More details', 'academica-companion' ), 'sanitize_callback' => 'sanitize_text_field' ) );
	$wp_customize->add_control( 'academica_alert_link_text', array( 'label' => __( 'Link text', 'academica-companion' ), 'section' => 'academica_alert', 'type' => 'text' ) );

	$wp_customize->add_setting( 'academica_alert_expires', array( 'default' => '', 'sanitize_callback' => 'academica_companion_alert_sanitize_date' ) );
	$wp_customize->add_control( 'academica_alert_expires', array( 'label' => __( 'Hide automatically after (optional)', 'academica-companion' ), 'description' => __( 'The banner disappears at the end of this day, in your site time zone.', 'academica-companion' ), 'section' => 'academica_alert', 'type' => 'date' ) );
}
add_action( 'customize_register', 'academica_companion_alert_customize_register' );

function academica_companion_alert_sanitize_level( $value ) {
	return in_array( $value, array( 'info', 'warning', 'emergency' ), true ) ? $value : 'info';
}

function academica_companion_alert_sanitize_date( $value ) {
	return preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $value ) ? $value : '';
}

/**
 * Whether the alert should currently be shown.
 */
function academica_companion_alert_is_active() {
	if ( ! get_theme_mod( 'academica_alert_enabled', false ) || '' === trim( (string) get_theme_mod( 'academica_alert_message', '' ) ) ) {
		return false;
	}
	$expires = get_theme_mod( 'academica_alert_expires', '' );
	if ( $expires ) {
		$end = date_create_immutable( $expires . ' 23:59:59', wp_timezone() );
		if ( $end && time() > $end->getTimestamp() ) {
			return false;
		}
	}
	return true;
}

/**
 * Output the banner right after <body>.
 */
function academica_companion_alert_render() {
	if ( ! academica_companion_alert_is_active() ) {
		return;
	}
	$level     = academica_companion_alert_sanitize_level( get_theme_mod( 'academica_alert_level', 'info' ) );
	$message   = get_theme_mod( 'academica_alert_message', '' );
	$url       = get_theme_mod( 'academica_alert_link_url', '' );
	$link_text = get_theme_mod( 'academica_alert_link_text', __( 'More details', 'academica-companion' ) );
	$id        = substr( md5( $level . $message . $url ), 0, 10 );
	$dismiss   = 'emergency' !== $level;
	$role      = 'emergency' === $level ? 'alert' : 'status';
	?>
	<div id="academica-alert" class="academica-alert academica-alert--<?php echo esc_attr( $level ); ?>" role="<?php echo esc_attr( $role ); ?>" data-alert-id="<?php echo esc_attr( $id ); ?>">
		<div class="academica-alert__inner">
			<p class="academica-alert__message">
				<?php echo esc_html( $message ); ?>
				<?php if ( $url ) : ?>
					<a class="academica-alert__link" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $link_text ); ?></a>
				<?php endif; ?>
			</p>
			<?php if ( $dismiss ) : ?>
				<button type="button" class="academica-alert__close" aria-label="<?php esc_attr_e( 'Dismiss announcement', 'academica-companion' ); ?>">&times;</button>
			<?php endif; ?>
		</div>
	</div>
	<?php
}
add_action( 'wp_body_open', 'academica_companion_alert_render', 5 );

/**
 * Banner stylesheet and script (only loaded when a banner is active).
 */
function academica_companion_alert_assets() {
	if ( ! academica_companion_alert_is_active() ) {
		return;
	}
	wp_enqueue_style( 'academica-companion-alert', ACADEMICA_SCHOOL_KIT_URI . '/assets/alert-banner.css', array(), ACADEMICA_SCHOOL_KIT_VERSION );
	wp_enqueue_script( 'academica-companion-alert', ACADEMICA_SCHOOL_KIT_URI . '/assets/alert-banner.js', array(), ACADEMICA_SCHOOL_KIT_VERSION, array( 'in_footer' => true ) );
}
add_action( 'wp_enqueue_scripts', 'academica_companion_alert_assets', 20 );

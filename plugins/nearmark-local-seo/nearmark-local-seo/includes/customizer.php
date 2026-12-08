<?php
/**
 * Appearance → Customize → Nearmark SEO.
 *
 * @package NearmarkLocalSEO
 */

defined( 'ABSPATH' ) || exit;

add_action( 'customize_register', 'nearmark_customize_register' );

/**
 * Register the panel, sections, settings and controls.
 *
 * @param WP_Customize_Manager $wp_customize Customizer.
 */
function nearmark_customize_register( $wp_customize ) {
	require_once NEARMARK_DIR . 'includes/class-nearmark-health-control.php';

	$wp_customize->add_panel(
		'nearmark_panel',
		array(
			'title'       => __( 'Nearmark SEO', 'nearmark-local-seo' ),
			'description' => __( 'Help customers (and Google, Maps and AI assistants) find this business. Start with Business details, then work down the Health check.', 'nearmark-local-seo' ),
			'priority'    => 160,
		)
	);

	$wp_customize->add_section(
		'nearmark_health',
		array(
			'title'    => __( 'Health check', 'nearmark-local-seo' ),
			'panel'    => 'nearmark_panel',
			'priority' => 1,
		)
	);
	$wp_customize->add_control(
		new Nearmark_Health_Control(
			$wp_customize,
			'nearmark_health_list',
			array(
				'section'  => 'nearmark_health',
				'settings' => array(),
			)
		)
	);

	$p = 10;
	foreach ( nearmark_sections() as $id => $s ) {
		$p += 10;
		$wp_customize->add_section(
			'nearmark_' . $id,
			array(
				'title'       => $s[0],
				'description' => $s[1],
				'panel'       => 'nearmark_panel',
				'priority'    => $p,
			)
		);
	}

	$p = 0;
	foreach ( nearmark_fields() as $key => $f ) {
		list( $type, $default, $section, $label, $desc ) = $f;
		$p += 5;
		$wp_customize->add_setting(
			'nearmark_options[' . $key . ']',
			array(
				'type'              => 'option',
				'default'           => $default,
				'capability'        => 'manage_options',
				'transport'         => 'refresh',
				'sanitize_callback' => function ( $v ) use ( $key ) {
					return nearmark_sanitize_value( $key, $v );
				},
			)
		);
		$args = array(
			'label'       => $label,
			'description' => $desc,
			'section'     => 'nearmark_' . $section,
			'settings'    => 'nearmark_options[' . $key . ']',
			'priority'    => $p,
		);
		$id   = 'nearmark_' . $key;
		switch ( $type ) {
			case 'media':
				$args['mime_type'] = 'image';
				$wp_customize->add_control( new WP_Customize_Media_Control( $wp_customize, $id, $args ) );
				break;
			case 'page':
				$args['type']           = 'dropdown-pages';
				$args['allow_addition'] = true;
				$wp_customize->add_control( $id, $args );
				break;
			case 'select':
				$args['type']    = 'select';
				$args['choices'] = nearmark_select_choices( $key );
				$wp_customize->add_control( $id, $args );
				break;
			case 'textarea':
				$args['type']        = 'textarea';
				$args['input_attrs'] = array( 'rows' => in_array( $key, apply_filters( 'nearmark_tall_fields', array( 'faq' ) ), true ) ? 12 : 4 );
				if ( 'faq' === $key ) {
					$args['input_attrs']['placeholder'] = "How much does it cost?\nPrivate lessons are \$100 an hour.\n\nWhere are you located?\nWe are at …";
				}
				$wp_customize->add_control( $id, $args );
				break;
			default:
				$args['type'] = in_array( $type, array( 'email', 'url', 'tel', 'checkbox', 'number' ), true ) ? $type : 'text';
				if ( in_array( $key, array( 'home_title', 'home_desc' ), true ) ) {
					$args['input_attrs'] = array( 'data-nearmark-count' => 'home_title' === $key ? '60' : '160' );
				}
				$wp_customize->add_control( $id, $args );
		}
	}

	if ( nearmark_other_seo_plugin() ) {
		$c = $wp_customize->get_control( 'nearmark_meta_on' );
		if ( $c ) {
			/* translators: plugin name */
			$c->description = sprintf( __( '%s is active, so it writes titles, descriptions and social tags and this switch has no effect.', 'nearmark-local-seo' ), nearmark_other_seo_plugin() );
		}
	}

	/**
	 * Fires after the Nearmark panel is registered.
	 *
	 * @param WP_Customize_Manager $wp_customize Customizer.
	 */
	do_action( 'nearmark_customize_register', $wp_customize );
}

add_action( 'customize_controls_enqueue_scripts', 'nearmark_customizer_assets' );

/**
 * Customizer CSS/JS.
 */
function nearmark_customizer_assets() {
	wp_enqueue_style( 'nearmark-admin', NEARMARK_URL . 'assets/css/admin.css', array(), NEARMARK_VERSION );
	wp_enqueue_script( 'nearmark-customizer', NEARMARK_URL . 'assets/js/customizer.js', array( 'customize-controls', 'jquery' ), NEARMARK_VERSION, true );
}

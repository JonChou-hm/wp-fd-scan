<?php
/**
 * A few quiet mentions of Nearmark Local SEO Pro while it isn't installed: a link
 * on the Plugins screen, a section at the end of the Customizer panel and a card
 * on Tools → Nearmark SEO. No notices, nothing on other screens.
 *
 * @package NearmarkLocalSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Where Pro is sold.
 *
 * @return string
 */
function nearmark_pro_url() {
	return 'https://michaelferrari.net/plugins/product/nearmark-local-seo-pro/';
}

/**
 * What Pro adds, for the offer texts.
 *
 * @return string[]
 */
function nearmark_pro_features() {
	return array(
		__( 'SEO bulk editor: every page\'s Google title and description in one table', 'nearmark-local-seo' ),
		__( 'Multiple locations, each with its own address, hours and schema', 'nearmark-local-seo' ),
		__( 'Google review link, review button and a printable QR card', 'nearmark-local-seo' ),
		__( 'Monthly client report by email: scores, changes and what to fix next', 'nearmark-local-seo' ),
		__( 'Holiday & special hours that Google shows', 'nearmark-local-seo' ),
		__( 'Alt text studio, services & prices, key person, redirects, export/import', 'nearmark-local-seo' ),
	);
}

add_filter( 'plugin_row_meta', 'nearmark_pro_row_meta', 10, 2 );

/**
 * "Get Pro" link in the plugin's row on the Plugins screen.
 *
 * @param array  $meta Row links.
 * @param string $file Plugin file.
 * @return array
 */
function nearmark_pro_row_meta( $meta, $file ) {
	if ( plugin_basename( NEARMARK_FILE ) === $file && ! nearmark_has_pro() ) {
		$meta[] = '<a href="' . esc_url( nearmark_pro_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get Pro', 'nearmark-local-seo' ) . '</a>';
	}
	return $meta;
}

add_action( 'nearmark_customize_register', 'nearmark_pro_customizer_section' );

/**
 * A "Pro" section at the end of the Nearmark panel.
 *
 * @param WP_Customize_Manager $wp_customize Customizer.
 */
function nearmark_pro_customizer_section( $wp_customize ) {
	if ( nearmark_has_pro() ) {
		return;
	}
	$wp_customize->add_section(
		'nearmark_pro',
		array(
			'title'       => __( 'More with Nearmark Pro', 'nearmark-local-seo' ),
			'description' => __( 'Optional paid add-on. Everything above keeps working without it.', 'nearmark-local-seo' ),
			'panel'       => 'nearmark_panel',
			'priority'    => 999,
		)
	);
	require_once NEARMARK_DIR . 'includes/class-nearmark-pro-control.php';
	$wp_customize->add_control(
		new Nearmark_Pro_Control(
			$wp_customize,
			'nearmark_pro_info',
			array(
				'section'  => 'nearmark_pro',
				'settings' => array(),
			)
		)
	);
}

/**
 * The offer as a list plus a link.
 *
 * @param bool $customizer Open in the top window.
 */
function nearmark_print_pro_offer( $customizer = false ) {
	echo '<ul class="nearmark-pro-list">';
	foreach ( nearmark_pro_features() as $f ) {
		echo '<li>' . esc_html( $f ) . '</li>';
	}
	echo '</ul>';
	echo '<p><a class="button button-primary" href="' . esc_url( nearmark_pro_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'See Nearmark Pro', 'nearmark-local-seo' ) . '</a></p>';
}

add_action( 'nearmark_tools_cards', 'nearmark_pro_tools_card', 50 );

/**
 * Card on Tools → Nearmark SEO.
 */
function nearmark_pro_tools_card() {
	if ( nearmark_has_pro() ) {
		return;
	}
	echo '<div class="card nearmark-pro-card"><h2>' . esc_html__( 'Nearmark Pro', 'nearmark-local-seo' ) . '</h2>';
	nearmark_print_pro_offer();
	echo '</div>';
}

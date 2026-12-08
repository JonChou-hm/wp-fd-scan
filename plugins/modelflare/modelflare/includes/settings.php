<?php
/**
 * Base URL setting. The API key itself is managed on Settings → Connectors.
 *
 * @package Modelflare
 */

defined( 'ABSPATH' ) || exit;

const MODELFLARE_BASE_URLS = array(
	'global' => 'https://modelflare.dev/v1',
	'china'  => 'https://origin.modelflare.dev/v1',
);

/**
 * The `/v1` base URL every request path is appended to.
 */
function modelflare_base_url(): string {
	$region = get_option( 'modelflare_region', 'global' );
	if ( 'custom' === $region ) {
		$custom = untrailingslashit( (string) get_option( 'modelflare_custom_base_url', '' ) );
		if ( '' !== $custom && wp_http_validate_url( $custom ) ) {
			return $custom;
		}
	}
	return MODELFLARE_BASE_URLS[ $region ] ?? MODELFLARE_BASE_URLS['global'];
}

/**
 * Request header that lets Modelflare usage logs attribute calls to this plugin.
 *
 * @return array<string, string>
 */
function modelflare_attribution_headers(): array {
	return array( 'X-Modelflare-Skill' => 'modelflare-wordpress/' . MODELFLARE_VERSION );
}

function modelflare_register_settings(): void {
	register_setting(
		'modelflare',
		'modelflare_region',
		array(
			'type'              => 'string',
			'default'           => 'global',
			'sanitize_callback' => static fn ( $value ) => in_array( $value, array( 'global', 'china', 'custom' ), true ) ? $value : 'global',
		)
	);
	register_setting(
		'modelflare',
		'modelflare_custom_base_url',
		array(
			'type'              => 'string',
			'default'           => '',
			'sanitize_callback' => 'esc_url_raw',
		)
	);
	add_settings_section( 'modelflare_main', '', '__return_false', 'modelflare' );
	add_settings_field( 'modelflare_region', __( 'Base URL', 'modelflare' ), 'modelflare_render_region_field', 'modelflare', 'modelflare_main' );
	add_settings_field( 'modelflare_custom_base_url', __( 'Custom base URL', 'modelflare' ), 'modelflare_render_custom_field', 'modelflare', 'modelflare_main' );
}
add_action( 'admin_init', 'modelflare_register_settings' );

function modelflare_render_region_field(): void {
	$region  = get_option( 'modelflare_region', 'global' );
	$options = array(
		'global' => __( 'Global (https://modelflare.dev/v1)', 'modelflare' ),
		'china'  => __( 'China (https://origin.modelflare.dev/v1)', 'modelflare' ),
		'custom' => __( 'Custom', 'modelflare' ),
	);
	echo '<select name="modelflare_region">';
	foreach ( $options as $value => $label ) {
		printf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( $region, $value, false ), esc_html( $label ) );
	}
	echo '</select>';
}

function modelflare_render_custom_field(): void {
	printf(
		'<input type="url" class="regular-text" name="modelflare_custom_base_url" value="%s" placeholder="https://example.com/v1" />',
		esc_attr( (string) get_option( 'modelflare_custom_base_url', '' ) )
	);
}

function modelflare_add_settings_page(): void {
	add_options_page( 'Modelflare', 'Modelflare', 'manage_options', 'modelflare', 'modelflare_render_settings_page' );
}
add_action( 'admin_menu', 'modelflare_add_settings_page' );

function modelflare_render_settings_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$sign_up = 'https://modelflare.dev/sign-up?utm_source=wordpress&utm_medium=plugin&utm_campaign=integrations';
	echo '<div class="wrap"><h1>Modelflare</h1>';
	printf(
		'<p>%s <a href="%s" target="_blank" rel="noopener">%s</a></p>',
		esc_html__( 'Recommended: one Smart API Key calls every model available to your account, and new models work without editing the key. Add the key under Settings → Connectors.', 'modelflare' ),
		esc_url( $sign_up ),
		esc_html__( 'Get a Smart API Key', 'modelflare' )
	);
	echo '<form method="post" action="options.php">';
	settings_fields( 'modelflare' );
	do_settings_sections( 'modelflare' );
	submit_button();
	echo '</form></div>';
}

<?php

declare(strict_types=1);

namespace StarRestGate;

defined( 'ABSPATH' ) || exit;

function page_rest_endpoints_enqueue_scripts(): void
{
	wp_enqueue_style(
		'star-rest-gate-rest-endpoints',
		STAR_REST_GATE_URL . 'pages/rest-endpoints/index.css',
		[],
		STAR_REST_GATE_VER,
		false
	);

	wp_enqueue_script(
		'star-rest-gate-rest-endpoints',
		STAR_REST_GATE_URL . 'pages/rest-endpoints/index.js',
		[],
		STAR_REST_GATE_VER,
		array(
			'strategy' => 'defer'
		) 
	);
}

function page_rest_endpoints_render(): void
{
	$config = [
		'wpRestUrl'	  => esc_url( rtrim( get_rest_url(), '/' ) ),
		'wpRestNonce' => wp_create_nonce( 'wp_rest' )
	];
	$data_config = wp_json_encode( $config );
	$core_source = add_query_arg( 'v', STAR_REST_GATE_VER, STAR_REST_GATE_URL . 'pages/rest-endpoints/other/index.html' );

	// Passing config data across the iframe boundary since core.html page runs outside WordPress (see core.js)

?>
	<div class="wrap">
		<h1>REST Endpoints</h1>
		<p class="description">
			This page is based on an auto-generated <b>OAS definition</b> for all <b>REST Endpoints</b> exposed via the <i>discovery&nbsp;URL</i> (&thinsp;/wp-json&thinsp;).
			If a REST Endpoint does not appear in the list, it has been configured as inaccessible via the <i>discovery&nbsp;URL</i>.
		</p>
		<div id="star_rest_gate_host" data-config="<?php echo esc_attr($data_config); ?>">
			<iframe
				id="star_rest_gate_core"
				src="<?php echo esc_url($core_source); ?>"
				scrolling="no"
				allowfullscreen
			></iframe>
		</div>
	</div>
<?php
}

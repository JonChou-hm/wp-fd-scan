<?php

declare(strict_types=1);

namespace StarRestGate;

defined( 'ABSPATH' ) || exit;

function page_rest_scratchpad_enqueue_scripts(): void
{
	wp_enqueue_style(
		'star-rest-gate-rest-scratchpad',
		STAR_REST_GATE_URL . 'pages/rest-scratchpad/index.css',
		[],
		STAR_REST_GATE_VER,
		false
	);

	wp_enqueue_code_editor( array( 'type' => 'text/plain' ) );

	wp_enqueue_script_module(
		'star-rest-gate-rest-scratchpad_1',
		STAR_REST_GATE_URL . 'pages/rest-scratchpad/other/pad-engine.js',
		[],
		STAR_REST_GATE_VER
	);

	wp_enqueue_script_module(
		'star-rest-gate-rest-scratchpad_2',
		STAR_REST_GATE_URL . 'pages/rest-scratchpad/index.js',
		[],
		STAR_REST_GATE_VER
	);
}

function page_rest_scratchpad_render()
{
	$config = [
		'wpRestUrl'	  => esc_url( rtrim( get_rest_url(), '/' ) ),
		'wpRestNonce' => wp_create_nonce( 'wp_rest' )
	];
	$data_config = wp_json_encode( $config );
?>

	<div class="wrap">
		<h1>REST Scratchpad</h1>
		<p class="description">
			Enter paths relative to <code>/wp-json</code> (e.g., <code>/wp/v2/posts</code>). 
			Learn more about the .http format at <a href="https://http-files.org/" target="_blank" rel="noopener">http-files.org</a>.
		</p>
		<div id="star_rest_gate_host" data-config="<?php echo esc_attr($data_config); ?>">
			<div class="wprs-editor-box">
				<textarea id="wprs-textarea" name="scratchpad_content"></textarea>
				<p class="submit">
					<button type="button" id="wprs-download-btn" class="button">Save File (.http)</button>
					<button type="button" id="wprs-upload-btn" class="button">Load File (.http)</button>
					<input type="file" id="wprs-file-input" accept=".http" style="display: none;">
				</p>
			</div>
			<div class="wprs-response-box">
				<h3>Response</h3>
				<pre id="wprs-response-output">Send a request to see the response ...</pre>
			</div>
		</div>
	</div>

<?php
}

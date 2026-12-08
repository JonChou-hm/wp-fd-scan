<?php

namespace OCMPulse;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Gutenberg {

	public function init() {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue' ) );
	}

	public function enqueue() {
		if ( ! current_user_can( 'publish_posts' ) ) {
			return;
		}

		$asset_file = OCM_PULSE_PATH . 'build/index.asset.php';

		if ( ! file_exists( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;

		wp_enqueue_script(
			'ocm-pulse-sidebar',
			OCM_PULSE_URL . 'build/index.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		wp_set_script_translations(
			'ocm-pulse-sidebar',
			'ocm-pulse',
			OCM_PULSE_PATH . 'languages'
		);
	}
}

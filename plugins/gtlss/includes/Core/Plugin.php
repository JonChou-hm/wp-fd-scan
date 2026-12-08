<?php
/**
 * Main plugin bootstrap.
 *
 * @package GTLSS
 */

namespace GTLSS\Core;

use GTLSS\Content\Renderer;
use GTLSS\Content\Shortcode;
use GTLSS\Admin\Settings;
use GTLSS\Admin\Metabox;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {

	public function init(): void {
		add_action( 'init', [ $this, 'register_content_features' ] );

		if ( is_admin() ) {
			add_action( 'init', [ $this, 'register_admin_features' ] );
		}
	}

	public function register_content_features(): void {
		( new Renderer() )->init();
		( new Shortcode() )->init();
	}

	public function register_admin_features(): void {
		( new Settings() )->init();
		( new Metabox() )->init();
	}
}

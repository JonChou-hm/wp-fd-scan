<?php
/**
 * Main plugin bootstrap.
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	private static ?self $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_init', array( Audit_Store::class, 'maybe_refresh_stored_audit' ), 20 );
		add_filter( 'elementor/frontend/builder_content_data', array( Builder_Storage::class, 'filter_builder_content_data' ), 5, 2 );

		// Multi-run history, scheduled audits, and alerts live in Boorsuc SEO Pro.

		Privacy::boot();
		new Admin();
		new Frontend();
	}
}

<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/connector-connection-hooks.php';
require_once __DIR__ . '/connector-landing-card.php';

$neuroon_connector_autoload = NEUROON_PLUGIN_DIR . 'vendor/autoload_packages.php';

if ( is_readable( $neuroon_connector_autoload ) ) {
	require_once $neuroon_connector_autoload;

	$neuroon_connector_register = static function () {
		if ( ! class_exists( 'Neuroon\\Connector\\Connector' ) ) {
			return;
		}
		\Neuroon\Connector\Connector::register(
			array(
				'slug'       => 'neuroon-search',
				'file'       => NEUROON_PLUGIN_FILE,
				'version'    => NEUROON_VERSION,
				'requires'   => '^1.8',
				'capability' => 'SEARCH_ATTRIBUTION',
				'facts'      => array(),
			)
		);
	};

	if ( did_action( 'plugins_loaded' ) ) {
		$neuroon_connector_register();
	} else {
		add_action( 'plugins_loaded', $neuroon_connector_register, 1 );
	}

	add_action( 'neuroon_connector_connected', 'neuroon_on_connector_connected', 10, 2 );
	add_action( 'neuroon_connector_site_url_adopted', 'neuroon_on_connector_site_url_adopted' );
	unset( $neuroon_connector_register );
}

unset( $neuroon_connector_autoload );

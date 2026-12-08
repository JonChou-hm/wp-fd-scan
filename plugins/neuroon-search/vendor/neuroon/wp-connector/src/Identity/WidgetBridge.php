<?php

namespace Neuroon\Connector\Identity;

defined( 'ABSPATH' ) || exit;

final class WidgetBridge {
	private $identity;

	public function __construct( Identity $identity ) {
		$this->identity = $identity;
	}

	public function boot(): void {
		add_filter( 'neuroon_widget_js_config', array( $this, 'add_visitor' ), 10, 1 );
	}

	public function add_visitor( $config ) {
		if ( ! is_array( $config ) ) {
			return $config;
		}
		$config['visitor'] = $this->identity->widget_config();
		return $config;
	}
}

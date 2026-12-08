<?php

namespace Neuroon\Connector\Identity;

defined( 'ABSPATH' ) || exit;

final class CookieInfo {
	public function boot(): void {
		add_action( 'init', array( $this, 'declare' ), 10, 0 );
	}

	public function declare(): void {
		if ( ! function_exists( 'wp_add_cookie_info' ) ) {
			return;
		}
		$functions = array(
			Identity::COOKIE        => __( 'Anonymous visitor identifier that links the searches of one browser. It is set only after the store accepted to share its data with Neuroon.', 'neuroon-connector' ),
			Identity::ISSUED_COOKIE => __( 'Moment the visitor identifier was issued, to renew it before it expires.', 'neuroon-connector' ),
		);
		foreach ( $functions as $name => $function ) {
			wp_add_cookie_info( $name, 'Neuroon', 'statistics', __( '180 days', 'neuroon-connector' ), $function );
		}
	}
}

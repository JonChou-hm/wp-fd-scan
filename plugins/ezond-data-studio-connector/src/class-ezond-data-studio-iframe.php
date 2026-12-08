<?php

namespace EZond\DataStudio;

class IFrame {

	const NONCE_ACTION = 'ezond-ds-update-iframe-dashboard';

	const AJAX_METHOD = 'ezond-ds-update-after-submit';

	public static function output() {

		$options = get_option( Bootloader::OPTION_NAME, [] );
		$url     = isset( $options['url'] ) ? $options['url'] : null;
		$height  = isset( $options['height'] ) ? $options['height'] : null;
		$width   = isset( $options['width'] ) ? $options['width'] : null;

		$inside = '<div class="jumbotron jumbotron-fluid"><h2 class="display-4 text-center">Dashboard not configured</h2></div>';

		if ( false === in_array( null, [ $url, $height, $width ] ) ) {

			$inside = sprintf(
				'<iframe height="%s" width="%s" id="gds-embedded-iframe" src="%s" frameborder="0" allowfullscreen></iframe>',
				esc_attr( $height ),
				esc_attr( $width ),
				esc_url_raw( $url )
			);
		}

		$html = sprintf(
			'<div class="row" id="gds-dashboard-wrapper"><div class="col">%s</div></div>',
			$inside
		);

		return $html;
	}

	public function ajax_update() {

		$nonce = filter_input( INPUT_POST, 'nonce', FILTER_SANITIZE_STRING );

		if ( false === wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			echo '<div class="jumbotron jumbotron-fluid"><h2 class="display-4 text-center">Access restricted</h2></div>';
			die;
		}

		echo self::output();
		die;
	}
}
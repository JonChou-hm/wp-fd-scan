<?php
/** Front-end assets. @package Logo_Rescue */
defined( 'ABSPATH' ) || exit;

class Logo_Rescue_Assets {
	/** Enqueue only when compatibility output is rendered. @param bool $carousel Whether frontend enhancement is required. */
	public function enqueue( $carousel = true ) {
		wp_enqueue_style( 'logo-rescue', LOGO_RESCUE_URL . 'assets/css/logo-rescue.css', array(), LOGO_RESCUE_VERSION );
		if ( $carousel ) {
			wp_enqueue_script( 'logo-rescue-carousel', LOGO_RESCUE_URL . 'assets/js/logo-rescue-carousel.js', array(), LOGO_RESCUE_VERSION, true );
		}
	}
}

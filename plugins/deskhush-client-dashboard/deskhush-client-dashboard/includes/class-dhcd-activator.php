<?php
defined( 'ABSPATH' ) || exit;

class DHCD_Activator {

	public static function activate(): void {
		add_option( 'dhcd_experiences', [ DHCD_Experience::default_experience() ] );
	}
}

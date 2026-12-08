<?php
defined( 'ABSPATH' ) || exit;

class OF4301_Admin_Redirects {

	public static function render(): void {
		$redirects = OF4301_Redirects::get_all();
		include OF4301_PATH . 'admin/views/redirects.php';
	}
}

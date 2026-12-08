<?php
defined( 'ABSPATH' ) || exit;

class DHCD_Deactivator {

	public static function deactivate(): void {
		// Config is restored on uninstall; deactivation only stops hiding.
	}
}

<?php
defined( 'ABSPATH' ) || exit;

function dhcd_uninstall_cleanup(): void {

	delete_option( 'dhcd_experiences' );
	delete_option( 'dhcd_role_packs' );
}

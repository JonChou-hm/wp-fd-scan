<?php

defined( 'ABSPATH' ) || exit;

// Meow_MWAFF_Shops_EDD lives in classes/shops/edd.php, Meow_MWAFF_Core in classes/core.php.
spl_autoload_register( function ( $class ) {
	if ( 0 !== strpos( $class, 'Meow_MWAFF_' ) ) {
		return;
	}
	$name = strtolower( substr( $class, strlen( 'Meow_MWAFF_' ) ) );
	$file = 0 === strpos( $name, 'shops_' )
		? MWAFF_PATH . '/classes/shops/' . substr( $name, strlen( 'shops_' ) ) . '.php'
		: MWAFF_PATH . '/classes/' . $name . '.php';
	if ( file_exists( $file ) ) {
		require $file;
	}
} );

/**
 * The plugin, from anywhere.
 *
 * @return Meow_MWAFF_Core
 */
function mwaff() {
	static $core = null;
	if ( null === $core ) {
		$core = new Meow_MWAFF_Core();
	}
	return $core;
}

register_activation_hook( MWAFF_ENTRY, function () {
	mwaff()->db->install();
} );

add_action( 'plugins_loaded', function () {
	mwaff()->boot();
} );

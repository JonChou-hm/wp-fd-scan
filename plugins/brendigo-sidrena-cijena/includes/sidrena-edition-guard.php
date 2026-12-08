<?php
/**
 * Shared Sidrena edition-conflict guard.
 *
 * @package Sidrena
 * @author brendigo
 * @link https://brendigo.com/sidrene-cijene/
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! isset( $sidrena_entry_file ) || ! is_string( $sidrena_entry_file ) || '' === $sidrena_entry_file ) {
	return false;
}

if ( ! defined( 'SIDRENA_EDITION' ) && ! class_exists( 'Sidrena_Plugin', false ) && ! class_exists( 'Sidrena_Utils', false ) ) {
	return false;
}

$sidrena_conflicting_file = $sidrena_entry_file;

/*
 * Do not activate or deactivate other plugins here. WordPress.org requires
 * activation state changes to remain under the user's control. The activation
 * guard only prevents this edition from loading over an already-loaded SIDRENA
 * edition, which would otherwise cause duplicate class/function fatals.
 */
register_activation_hook(
	$sidrena_conflicting_file,
	static function () {
		wp_die(
			esc_html__( 'Drugo ili starije Sidrena izdanje je već aktivno. Deaktivirajte ga ručno prije aktivacije ovog plugina.', 'brendigo-sidrena-cijena' ),
			esc_html__( 'Sidrena - sukob izdanja', 'brendigo-sidrena-cijena' ),
			array( 'back_link' => true )
		);
	}
);

add_action(
	'admin_notices',
	static function () {
		if ( ! current_user_can( 'activate_plugins' ) || ! function_exists( 'get_current_screen' ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}

		echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Otkriveno je drugo SIDRENA izdanje. Radi izbjegavanja sukoba ovo izdanje nije učitalo svoje runtime komponente. Na ekranu Dodataka ručno deaktivirajte izdanje koje ne želite koristiti.', 'brendigo-sidrena-cijena' ) . '</p></div>';
	}
);

return true;

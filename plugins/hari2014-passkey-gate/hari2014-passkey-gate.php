<?php
/**
 * Plugin Name:       Hari2014 Passkey Gate
 * Description:       Passwordless login with passkeys (Face ID, Touch ID, Windows Hello, Android, security keys) for the WordPress login – also works with renamed login URLs.
 * Version:           1.2.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            hari2014
 * Author URI:        https://profiles.wordpress.org/hari2014/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       hari2014-passkey-gate
 *
 * @package PasskeyGate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'PASSKEY_GATE_VERSION' ) ) {
	return;
}

define( 'PASSKEY_GATE_VERSION', '1.2.0' );
define( 'PASSKEY_GATE_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-passkey-gate-cbor.php';
require_once __DIR__ . '/includes/class-passkey-gate-webauthn.php';
require_once __DIR__ . '/includes/class-passkey-gate-store.php';
require_once __DIR__ . '/includes/class-passkey-gate.php';
require_once __DIR__ . '/includes/class-passkey-gate-extended.php';

register_activation_hook(
	__FILE__,
	static function () {
		if ( ! extension_loaded( 'openssl' ) ) {
			deactivate_plugins( plugin_basename( PASSKEY_GATE_FILE ) );
			wp_die( 'Hari2014 Passkey Gate benötigt die PHP-Erweiterung OpenSSL. Bitte beim Hoster aktivieren lassen.' );
		}
		Passkey_Gate_Store::install();
		Passkey_Gate_Extended::activate();
	}
);
register_deactivation_hook(
	__FILE__,
	static function () {
		Passkey_Gate_Extended::deactivate();
	}
);

add_action( 'plugins_loaded', array( 'Passkey_Gate', 'init' ) );
add_action( 'plugins_loaded', array( 'Passkey_Gate_Extended', 'init' ), 11 );

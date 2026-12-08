<?php
/**
 * The options this plugin owns, under names nothing else knows.
 *
 * WHY THIS EXISTS
 * ---------------
 * This plugin inherited its option names from `inboxy-woocommerce-connector`,
 * which is exactly what makes the upgrade seamless: a store that had the old
 * connector is already connected the moment this one activates, with no
 * re-setup.
 *
 * The cost of that reuse only becomes visible later. The old connector ships
 * an `uninstall.php` that deletes `inboxy_wc_api_token_encrypted`,
 * `inboxy_wc_webhook_secret_encrypted`, `inboxy_wc_encryption_key`,
 * `inboxy_wc_connected`, `inboxy_wc_api_key_id` and `inboxy_wc_webhook_ids` —
 * every one of them ours by then. So a merchant who upgrades and then tidies
 * up by deleting the old plugin destroys THIS plugin's credentials, and the
 * only symptom is that their orders quietly stop reaching Inboxy. Found on a
 * live store, 2026-09-07.
 *
 * WordPress gives a plugin no way to stop another plugin's uninstall. What it
 * can do is stop sharing names with it. Every option below is stored under an
 * `inboxy2_` name that no released version of either old plugin has ever
 * heard of, and `Inboxy_Upgrade` copies the legacy values across once.
 *
 * WHAT THIS DOES NOT SAVE
 * -----------------------
 * The old uninstall also deletes the WooCommerce REST API key and the eight
 * webhooks it created — real objects in WooCommerce, not options. Nothing here
 * can protect those. Keeping the token is still what matters: with it the
 * plugin can rebuild both without the merchant finding a token again, which is
 * what `Inboxy_Admin`'s repair notice offers.
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the plugin's own options, migrating from the legacy names.
 */
class Inboxy_Options {

	/**
	 * Owned name => the legacy name it was read from before 2.0.1.
	 *
	 * The legacy names are the ones the old connector's `uninstall.php`
	 * deletes. Anything not in this map was never shared and needs no rename.
	 */
	const OWNED = array(
		'inboxy2_api_token_encrypted'      => 'inboxy_wc_api_token_encrypted',
		'inboxy2_webhook_secret_encrypted' => 'inboxy_wc_webhook_secret_encrypted',
		'inboxy2_encryption_key'           => 'inboxy_wc_encryption_key',
		'inboxy2_connected'                => 'inboxy_wc_connected',
		'inboxy2_connected_at'             => 'inboxy_wc_connected_at',
		'inboxy2_api_key_id'               => 'inboxy_wc_api_key_id',
		'inboxy2_webhook_ids'              => 'inboxy_wc_webhook_ids',
	);

	/**
	 * Read one owned option, falling back to its legacy name once.
	 *
	 * The fallback is what makes this safe to deploy to a store that has not
	 * run the migration yet — an update that replaces the plugin ZIP does not
	 * fire the activation hook, so the first request after an update reads the
	 * legacy value and the migration catches up on `init`.
	 *
	 * @param string $name          Owned option name, a key of self::OWNED.
	 * @param mixed  $default_value Returned when neither name is set.
	 * @return mixed The stored value, or $default_value.
	 */
	public static function get( $name, $default_value = false ) {
		$sentinel = '__inboxy_absent__';
		$value    = get_option( $name, $sentinel );

		if ( $sentinel !== $value ) {
			return $value;
		}

		$legacy = self::OWNED[ $name ] ?? null;
		if ( null === $legacy ) {
			return $default_value;
		}

		return get_option( $legacy, $default_value );
	}

	/**
	 * Write one owned option.
	 *
	 * Writes ONLY the owned name. The legacy name is deliberately left alone
	 * rather than kept in step: mirroring would hand the old uninstall a live
	 * copy to delete, which is the whole problem this class exists to remove.
	 *
	 * @param string $name     Owned option name.
	 * @param mixed  $value    Value to store.
	 * @param bool   $autoload Whether WordPress should autoload it.
	 * @return bool True on success.
	 */
	public static function set( $name, $value, $autoload = true ) {
		return update_option( $name, $value, $autoload );
	}

	/**
	 * Delete one owned option, and its legacy twin if it is still around.
	 *
	 * Both, because a disconnect must actually disconnect: leaving the legacy
	 * value behind would let the fallback in `get()` resurrect a credential
	 * the merchant just revoked.
	 *
	 * @param string $name Owned option name.
	 * @return void
	 */
	public static function delete( $name ) {
		delete_option( $name );

		$legacy = self::OWNED[ $name ] ?? null;
		if ( null !== $legacy ) {
			delete_option( $legacy );
		}
	}

	/**
	 * Copy every legacy value onto its owned name, once.
	 *
	 * Idempotent and non-destructive: an owned value that already exists is
	 * never overwritten, and the legacy value is left in place. Leaving it
	 * costs one stale row and means a merchant who rolls back to the old
	 * plugin still finds their connection.
	 *
	 * @return int How many values were carried across.
	 */
	public static function migrate_from_legacy() {
		$sentinel = '__inboxy_absent__';
		$moved    = 0;

		foreach ( self::OWNED as $owned => $legacy ) {
			if ( get_option( $owned, $sentinel ) !== $sentinel ) {
				continue;
			}

			$value = get_option( $legacy, $sentinel );
			if ( $sentinel === $value ) {
				continue;
			}

			update_option( $owned, $value );
			++$moved;
		}

		return $moved;
	}
}

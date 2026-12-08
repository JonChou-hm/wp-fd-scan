<?php
/**
 * One-time carry-over from the two plugins this one replaces.
 *
 * Until 2026-09 Inboxy shipped two plugins: inboxy-woocommerce-connector (store
 * sync) and inboxy-otp-login (phone login). Both asked for the same Inboxy API
 * token and stored it separately. This plugin is the merge of the two.
 *
 * The connector's options are reused verbatim, so a site upgrading from it
 * needs no migration at all — it is already connected. Only the OTP side has
 * anything to carry.
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Copies the standalone OTP plugin's saved settings into this plugin's
 * options, once, so a merchant who previously ran inboxy-otp-login does not
 * have to reconfigure the phone number and API token after upgrading.
 */
class Inboxy_Upgrade {

	const DONE_OPTION = 'inboxy_merge_carryover_done';

	const LEGACY_OTP_TOKEN   = 'inboxy_otp_api_token_encrypted';
	const LEGACY_OTP_SETTING = 'inboxy_otp_configured';

	/**
	 * Marks the STAB-WP-004 settings migration as done, separately from the
	 * plugin-merge carry-over above. They are different migrations that ran at
	 * different releases, and a site that did one has not necessarily done the
	 * other.
	 */
	const OTP_SETTINGS_DONE_OPTION = 'inboxy_otp_settings_migrated';

	/**
	 * Runs once. Safe to call on every request.
	 */
	public static function maybe_run() {
		// Runs on EVERY request, before the done-flag check, because it has to
		// catch a store that was updated rather than activated — replacing a
		// plugin ZIP never fires the activation hook, so there is no other
		// moment guaranteed to happen. It is a handful of `get_option` calls
		// against the object cache once the values have moved.
		Inboxy_Options::migrate_from_legacy();

		if ( get_option( self::DONE_OPTION ) ) {
			return;
		}

		self::carry_otp_token();

		update_option( self::DONE_OPTION, '1', false );
	}

	/**
	 * Fold the OTP module's four loose options into the one settings array.
	 *
	 * Runs independently of `maybe_run()` because it belongs to a later release
	 * (STAB-WP-004): a site that upgraded at the merge has already set
	 * `DONE_OPTION` and would otherwise never see this.
	 *
	 * The behaviour a live storefront had is preserved exactly. A store that
	 * was configured is `enabled` in `add_to_cart` mode — which is the only
	 * behaviour that existed — and a store that was not stays off. The one
	 * thing that changes is that `skippable` becomes true, because the old
	 * popup had no way out at all and shipping that as the migrated default
	 * would carry a bug forward as if it were a decision.
	 *
	 * @return void
	 */
	public static function maybe_migrate_otp_settings() {
		if ( get_option( self::OTP_SETTINGS_DONE_OPTION ) ) {
			return;
		}

		// Never overwrite settings the merchant has already saved.
		if ( ! empty( get_option( Inboxy_OTP_Settings::OPTION, array() ) ) ) {
			update_option( self::OTP_SETTINGS_DONE_OPTION, '1', false );
			return;
		}

		$legacy_language = get_option( 'inboxy_otp_language', '' );

		Inboxy_OTP_Settings::save(
			array(
				'enabled'   => (bool) get_option( self::LEGACY_OTP_SETTING, false ),
				'mode'      => Inboxy_OTP_Settings::MODE_ADD_TO_CART,
				'skippable' => true,
				// '' means the option was never written, which is not the same
				// as a merchant choosing English. Only a real stored value is
				// carried; otherwise the new 'auto' default applies.
				'language'  => in_array( $legacy_language, array( 'ar', 'en' ), true ) ? $legacy_language : 'auto',
			)
		);

		update_option( self::OTP_SETTINGS_DONE_OPTION, '1', false );
	}

	/**
	 * Carry the OTP plugin's stored token onto the shared option.
	 *
	 * The ciphertext is copied, not re-encrypted. Both plugins derived their
	 * key the same way — sha256 over AUTH_KEY . AUTH_SALT — so on any site with
	 * real WordPress salts the shared Inboxy_Security decrypts the copied blob
	 * without touching it.
	 *
	 * On a site with no usable salts each plugin used its own per-install
	 * random key, the copy cannot be decrypted, and Inboxy_Security returns
	 * null. Null means "not connected", so the merchant is asked to paste the
	 * token once. That is the intended failure: it degrades to one extra step,
	 * never to a wrong or half-working connection.
	 */
	private static function carry_otp_token() {
		// Never overwrite a token this plugin (or the connector) already holds.
		if ( ! empty( Inboxy_Options::get( Inboxy_Security::TOKEN_OPTION, '' ) ) ) {
			return;
		}

		$legacy = get_option( self::LEGACY_OTP_TOKEN, '' );
		if ( empty( $legacy ) ) {
			return;
		}

		Inboxy_Options::set( Inboxy_Security::TOKEN_OPTION, $legacy );

		// Prove it survived the copy before claiming the site is connected.
		$security = new Inboxy_Security();
		if ( null === $security->get_api_token() ) {
			Inboxy_Options::delete( Inboxy_Security::TOKEN_OPTION );
		}
	}
}

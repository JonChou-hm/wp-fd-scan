<?php
/**
 * Versioned, additive backfill of the abds_seo_settings option's shape —
 * the settings-array analogue of ABDS_SEO_Activator's
 * CAPS_VERSION_OPTION/CAPS_VERSION/maybe_upgrade_caps() pattern.
 *
 * WordPress's add_option() (used by ABDS_SEO_Activator::set_default_options()
 * on activation) is a no-op on a site that already has the option — so a new
 * top-level key introduced by a later release would simply never appear
 * for an existing install without an explicit, version-gated backfill like
 * this one. Runs on plugins_loaded, safe on every request (early-returns
 * once the stored version matches).
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Backfills new abds_seo_settings keys onto existing installs.
 */
class ABDS_SEO_Settings_Installer {

	/**
	 * Option name the applied settings-shape version is stored under.
	 */
	const SETTINGS_VERSION_OPTION = 'abds_seo_settings_version';

	/**
	 * Current settings-shape revision. '1' (implicit, never stored) is the
	 * shape ABDS_SEO_Activator::set_default_options() has always created:
	 * migration_completed, ai_provider, ai_api_key_encrypted,
	 * keep_data_on_uninstall. '2' is R2's addition of the five
	 * Search-Appearance-related top-level keys below. '3' is M7 free's
	 * addition of the 'indexnow' key.
	 */
	const SETTINGS_VERSION = '3';

	/**
	 * Re-runs the additive backfill once per SETTINGS_VERSION bump.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::SETTINGS_VERSION_OPTION ) === self::SETTINGS_VERSION ) {
			return;
		}

		self::backfill();

		update_option( self::SETTINGS_VERSION_OPTION, self::SETTINGS_VERSION );
	}

	/**
	 * Runs every merge_vN_defaults() in sequence, so a site jumping
	 * straight from '1' (or any earlier stored value) to the current
	 * SETTINGS_VERSION ends up with the FULL current shape, not just the
	 * latest increment -- each merge is additive/idempotent (only fills in
	 * a key that's still missing), so re-running an already-applied one
	 * costs nothing. Also flushes rewrite rules once: both F2.6's sitemap
	 * rule and M7's key-file rule only take effect after a flush, which
	 * new installs get for free from ABDS_SEO_Activator::activate() but an
	 * existing site upgrading in place never re-runs on its own.
	 */
	protected static function backfill(): void {
		$settings = get_option( 'abds_seo_settings', array() );
		$settings = self::merge_v2_defaults( $settings );
		$settings = self::merge_v3_defaults( $settings );

		update_option( 'abds_seo_settings', $settings );

		flush_rewrite_rules();
	}

	/**
	 * The pure half of backfill_v2(): given whatever's currently stored,
	 * returns it with the R2 top-level keys added wherever missing. No WP
	 * calls, unit-tested directly.
	 *
	 * @param array $settings Current abds_seo_settings value (may be missing
	 *                         any or all of the R2 keys, or be empty).
	 * @return array The settings array with every R2 default key present.
	 */
	public static function merge_v2_defaults( array $settings ): array {
		$defaults = array(
			'global'            => array(
				'title_separator'      => '-',
				'title_template'       => '{{title}} {{sep}} {{site_name}}',
				'description_template' => '',
				'default_robots'       => 'index,follow',
				'default_og_image'     => '',
				'schema_entity'        => 'organization',
				'org_name'             => '',
				'org_logo'             => 0,
				'org_profiles'         => array(),
			),
			'type_settings'     => array(),
			'taxonomy_settings' => array(),
			'archive_settings'  => array(
				'author_archive'      => array( 'index' => null ),
				'date_archive'        => array( 'index' => false ),
				'search'              => array( 'index' => false ),
				'attachment_redirect' => false,
			),
			'sitemap'           => array(
				'include_images' => false,
			),
		);

		foreach ( $defaults as $key => $value ) {
			if ( ! array_key_exists( $key, $settings ) ) {
				$settings[ $key ] = $value;
			}
		}

		return $settings;
	}

	/**
	 * Adds M7 free's 'indexnow' top-level key when it doesn't already
	 * exist -- same additive-only rule as merge_v2_defaults(). 'enabled'
	 * defaults to false (coordinator, 2026-09-23): unlike sitemap/robots.txt,
	 * a submission here tells a third party (indexnow.org) about every
	 * publish/update, so an already-live site upgrading in place must not
	 * start doing that on its own -- the same reasoning
	 * ABDS_SEO_Noindex_Activation already applies to noindex/nofollow. The
	 * key itself is generated immediately regardless: it's inert (never
	 * used for anything) until 'enabled' is turned on, and always having
	 * one avoids a separate "not generated yet" state anywhere else that
	 * reads it (the key-file route, the REST status endpoint).
	 *
	 * @param array $settings Current abds_seo_settings value.
	 * @return array The settings array with the indexnow key present.
	 */
	public static function merge_v3_defaults( array $settings ): array {
		if ( ! array_key_exists( 'indexnow', $settings ) ) {
			$settings['indexnow'] = array(
				'enabled' => false,
				'key'     => wp_generate_password( 32, false ),
			);
		}

		return $settings;
	}
}

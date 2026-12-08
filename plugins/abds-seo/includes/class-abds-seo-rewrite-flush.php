<?php
/**
 * Flushes rewrite rules once per plugin-version bump on sites that update
 * in place — a real, confirmed bug on neborak.com.ua: ABDS_SEO_Settings_Installer's
 * flush_rewrite_rules() call (backfill_v2()) only ever fires once, gated on
 * SETTINGS_VERSION reaching '2' (R2's settings-shape bump). Any site already
 * past that point when it updates to a later release with new/changed
 * rewrite rules — F2.6's /sitemap.xml being exactly this case — never gets
 * a flush again, so the rule silently never takes effect and the request
 * falls through to whatever WordPress core does instead (here, its own
 * /wp-sitemap.xml, which the plugin had already told core to disable —
 * leaving the site with no sitemap at all).
 *
 * Deliberately its own version track, not reused from CAPS_VERSION or
 * SETTINGS_VERSION: those two version a specific *shape* (capabilities,
 * the settings option) and bump only when that shape changes. Rewrite
 * rules can change independently of both — tying the flush to either
 * would silently stop protecting rewrite rules the next time neither of
 * those unrelated versions happens to move. Compares against
 * ABDS_SEO_VERSION directly (the plugin's own release version, already
 * bumped on every release) instead of inventing a third, easy-to-forget
 * constant to bump by hand.
 *
 * Runs on admin_init, not plugins_loaded: flush_rewrite_rules() is a real
 * (if infrequent) cost, and only an admin visiting wp-admin after an
 * update needs to trigger it — a public front-end pageview doesn't.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Version-gated rewrite-rules flush for in-place updates.
 */
class ABDS_SEO_Rewrite_Flush {

	/**
	 * Option storing the plugin version rewrite rules were last flushed
	 * for.
	 */
	const VERSION_OPTION = 'abds_seo_rewrite_flush_version';

	/**
	 * Flushes rewrite rules once per ABDS_SEO_VERSION bump.
	 */
	public static function maybe_flush(): void {
		if ( get_option( self::VERSION_OPTION ) === ABDS_SEO_VERSION ) {
			return;
		}

		flush_rewrite_rules();
		update_option( self::VERSION_OPTION, ABDS_SEO_VERSION );
	}
}

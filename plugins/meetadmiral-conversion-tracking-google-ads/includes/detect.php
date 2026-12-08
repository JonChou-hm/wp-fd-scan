<?php
/**
 * Is something else on this site already loading a Google Ads tag?
 *
 * Two tags for the same account count every conversion twice, which is worse
 * than never installing one — Google documents that harm, and Site Kit itself
 * fails to check for Tag-Manager-installed IDs, creating exactly the
 * duplication it warns about. This plugin does not repeat that.
 *
 * @package MeetAdmiralConversionTrackingForGoogleAds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Find another plugin's Google Ads tag, if there is one.
 *
 * Two checks, neither claimed to be complete:
 *
 *  1. Site Kit's own stored conversion ID — it is on 5,000,000+ sites and
 *     places the Google Ads tag, so it is worth naming specifically.
 *  2. Any other registered script loading gtag.js, which catches every
 *     plugin that enqueues properly and yields a handle we can read an ID
 *     from.
 *
 * A plugin that prints gtag straight into wp_head without enqueueing it is
 * invisible to both. The settings screen says so rather than pretending.
 *
 * @return array {
 *     @type string $source 'site_kit', 'other_plugin', or '' for nothing found.
 *     @type string $id     The Google Ads ID it is loading, or ''.
 *     @type string $handle The script handle, or ''.
 * }
 */
function admiral_ctga_other_tag() {
	$found = array(
		'source' => '',
		'id'     => '',
		'handle' => '',
	);

	$scripts = wp_scripts();
	if ( $scripts instanceof WP_Scripts ) {
		foreach ( $scripts->registered as $handle => $script ) {
			if ( 'admiral-ctga-gtag' === $handle || empty( $script->src ) ) {
				continue;
			}
			$src = (string) $script->src;
			$is_gtag = false !== strpos( $src, 'googletagmanager.com/gtag/js' );
			$is_gtm  = false !== strpos( $src, 'googletagmanager.com/gtm.js' );
			if ( ! $is_gtag && ! $is_gtm ) {
				continue;
			}
			if ( $is_gtm ) {
				// A Tag Manager container can carry a Google Ads tag that is
				// invisible from here. Treat it as "something else may already
				// be reporting" rather than assume it is not.
				$found['source'] = 'tag_manager';
				$found['handle'] = (string) $handle;
				break;
			}
			$found['source'] = 'other_plugin';
			$found['handle'] = (string) $handle;
			if ( preg_match( '/[?&]id=(AW-[0-9]+)/i', (string) $script->src, $matches ) ) {
				$found['id'] = strtoupper( $matches[1] );
			}
			break;
		}
	}

	$site_kit = get_option( 'googlesitekit_ads_settings' );
	if ( is_array( $site_kit ) && ! empty( $site_kit['conversionID'] ) ) {
		$found['source'] = 'site_kit';
		$found['id']     = strtoupper( (string) $site_kit['conversionID'] );
	}

	return $found;
}

/**
 * What to call the other plugin, in words a person can act on.
 *
 * @param array $other Result of admiral_ctga_other_tag().
 * @return string
 */
function admiral_ctga_other_tag_name( $other ) {
	if ( 'site_kit' === $other['source'] ) {
		return __( 'Site Kit by Google', 'meetadmiral-conversion-tracking-google-ads' );
	}
	if ( 'tag_manager' === $other['source'] ) {
		return __( 'Google Tag Manager', 'meetadmiral-conversion-tracking-google-ads' );
	}
	if ( 'other_plugin' === $other['source'] ) {
		return __( 'another plugin on this site', 'meetadmiral-conversion-tracking-google-ads' );
	}
	return '';
}

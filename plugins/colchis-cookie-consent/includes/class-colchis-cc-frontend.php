<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prints the Colchis banner script as the very first thing in <head>.
 *
 * The script only blocks trackers that load AFTER it, so it must come first and must
 * not be deferred, delayed, combined or moved by any optimization plugin.
 */
class Colchis_CC_Frontend {

	public function __construct() {
		// Priority 0 = before almost everything else in wp_head.
		add_action( 'wp_head', array( $this, 'print_script' ), 0 );
	}

	public static function should_output() {
		$s = Colchis_CC_Settings::get();
		if ( empty( $s['enabled'] ) ) {
			return false;
		}
		if ( is_admin() || is_feed() || is_embed() || is_customize_preview() || wp_doing_ajax() ) {
			return false;
		}
		if ( function_exists( 'wp_is_json_request' ) && wp_is_json_request() ) {
			return false;
		}
		// Page builders' visual editors / previews: the banner would only get in the way.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		foreach ( array( 'elementor-preview', 'et_fb', 'fl_builder', 'ct_builder', 'brizy-edit', 'vc_editable' ) as $param ) {
			if ( isset( $_GET[ $param ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return false;
			}
		}
		return (bool) apply_filters( 'colchis_cc_should_output', true );
	}

	/**
	 * If the address is a page of this site that has a translation in the language of the current
	 * visitor (Polylang or WPML), return the translated page's address; otherwise the address as it is.
	 */
	public static function translated_url( $url, &$trace = null ) {
		$trace = array( 'typed' => $url );
		if ( '' === $url || ! function_exists( 'url_to_postid' ) ) {
			return $url;
		}
		// Find the page of this site by its path straight in the database. url_to_postid() is not used first:
		// on a page in another language Polylang bends its query towards the visitor's language and can
		// return the wrong page.
		$id   = 0;
		$host = preg_replace( '/^www\./i', '', strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
		if ( $host === preg_replace( '/^www\./i', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) ) {
			$path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
			$path = preg_replace( '#^[a-z]{2}(?:[-_][a-z]{2})?/#i', '', $path, 1 ); // language folder, e.g. ka/
			$page = ( '' !== $path && function_exists( 'get_page_by_path' ) ) ? get_page_by_path( $path ) : null;
			$id   = $page ? (int) $page->ID : 0;
			$trace['via'] = $id ? 'path' : 'url_to_postid';
			if ( ! $id ) {
				$id = (int) url_to_postid( $url );
			}
		}
		$trace['page_id'] = $id;
		if ( ! $id ) {
			return $url;
		}
		$translated = 0;
		if ( function_exists( 'pll_get_post' ) ) {
			$lang = function_exists( 'pll_current_language' ) ? (string) pll_current_language() : '';
			$trace['lang'] = $lang;
			$translated = (int) ( '' !== $lang ? pll_get_post( $id, $lang ) : pll_get_post( $id ) );
		} elseif ( has_filter( 'wpml_object_id' ) ) {
			/**
			 * WPML's own public filter, documented by WPML. The name belongs to
			 * WPML, not to this plugin, so it cannot carry our prefix: prefixing
			 * it would simply stop WPML from answering.
			 *
			 * @see https://wpml.org/wpml-hook/wpml_object_id/
			 */
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			$translated = (int) apply_filters( 'wpml_object_id', $id, get_post_type( $id ), true );
		}
		$trace['translated_id'] = $translated;
		if ( $translated && $translated !== $id ) {
			$link = get_permalink( $translated );
			if ( $link ) {
				return $link;
			}
		}
		return $url;
	}

	public function print_script() {
		if ( ! self::should_output() ) {
			return;
		}
		$s = Colchis_CC_Settings::get();

		$attrs = array(
			'src'      => Colchis_CC_Assets::script_url(),
			// "off" = the banner works on its own and contacts no Colchis server (the default).
			'data-api' => Colchis_CC_Settings::is_connected() ? COLCHIS_CC_API_URL : 'off',
			'data-ui'  => Colchis_CC_Assets::ui_url(),
		);
		// Link to the privacy policy: the address typed in the plugin settings, otherwise the page chosen in
		// Settings > Privacy (a multilingual plugin gives the translated page). The filter lets a theme override it.
		$policy = ! empty( $s['policy_url'] ) ? $s['policy_url'] : ( function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '' );
		$trace  = array();
		$policy = self::translated_url( $policy, $trace );
		$policy = (string) apply_filters( 'colchis_cc_policy_url', $policy );
		if ( '' !== $policy ) {
			$attrs['data-policy-url'] = $policy;
		}
		// On its own the plugin pins the banner to one language. "auto" — a different
		// language per page — is what a multilingual site needs, and the service decides it.
		$lang = Colchis_CC_Settings::effective_language();
		if ( 'auto' !== $lang ) {
			$attrs['data-lang'] = $lang;
		} else {
			// Connected and set to "Automatic": the site's own language, for the service to use
			// on plans that show one language per site.
			$attrs['data-site-lang'] = Colchis_CC_Settings::site_language();
		}
		if ( ! empty( $s['block_gtm'] ) ) {
			$attrs['data-block-gtm'] = 'true';
		}
		if ( ! empty( $s['block_inline'] ) ) {
			$attrs['data-block-inline'] = 'true';
		}
		if ( ! empty( $s['debug'] ) ) {
			$attrs['data-debug'] = 'true';
		}
		// The owner's own wording, for any language — including one the banner does not carry.
		$texts = Colchis_CC_Settings::custom_texts();
		if ( ! empty( $texts ) ) {
			$attrs['data-texts'] = wp_json_encode( $texts );
		}
		// Hints for optimization plugins and Cloudflare: "leave this script exactly as it is".
		$attrs['data-cfasync']    = 'false'; // Cloudflare Rocket Loader
		$attrs['data-no-optimize'] = '1';     // LiteSpeed Cache, SiteGround Optimizer
		$attrs['data-noptimize']  = '1';     // Autoptimize
		$attrs['data-no-defer']   = '1';
		$attrs['data-no-minify']  = '1';
		$attrs['nowprocket']      = '';       // WP Rocket (delay JS)
		$attrs['data-pagespeed-no-defer'] = '';

		// Connected site: the owner's settings from the dashboard, written into the page right before the banner
		// script (see Colchis_CC_Config). Not connected: nothing, and the banner contacts nobody.
		$html = '';
		if ( Colchis_CC_Settings::is_connected() ) {
			Colchis_CC_Config::maybe_schedule();
			$html .= Colchis_CC_Config::inline_tag();
		}

		// The core itself: written into the page (no request the first paint has to wait for), or, when the file
		// cannot be read, loaded as a file. `data-colchis` marks the tag as the banner's own for the server-side
		// blocker and for the script's own lookup of its tag.
		$inline = Colchis_CC_Assets::inline_core() ? Colchis_CC_Assets::core_source() : '';
		if ( '' !== $inline ) {
			unset( $attrs['src'] );
			$attrs['data-colchis'] = 'core';
		}
		$html .= self::script_tag( $attrs, $inline );
		if ( ! empty( $s['debug'] ) && ! empty( $trace ) ) {
			// Debug setting only: shows how the privacy policy link was chosen.
			$html .= '<!-- Colchis policy link: ' . str_replace( '--', '- -', esc_html( wp_json_encode( $trace ) ) ) . " -->\n";
		}

		// Every part of $html is escaped above; the copy of the settings is JSON with <, >, & and quotes hex-escaped (Colchis_CC_Config);
		// the inline core is the plugin's own JavaScript file, checked not to contain a closing script tag (Colchis_CC_Assets::core_source).
		echo "<!-- Colchis Cookie Consent -->\n" . $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * The banner script's tag. Through WordPress's own tag functions where they exist (5.7+), so that a site's
	 * Content-Security-Policy plugin can add its nonce through the `wp_inline_script_attributes` /
	 * `wp_script_attributes` filters; a site with a strict CSP and no such plugin can set COLCHIS_CC_INLINE_CORE
	 * to false and allow the file's address instead. Addresses are escaped as addresses, everything else as text.
	 */
	public static function script_tag( array $attrs, $inline ) {
		foreach ( $attrs as $name => $value ) {
			if ( 'src' === $name || 'data-ui' === $name || ( 'data-api' === $name && 'off' !== $value ) ) {
				$attrs[ $name ] = esc_url( $value );
			} elseif ( '' === $value ) {
				$attrs[ $name ] = true; // a bare attribute
			}
		}
		if ( '' !== $inline && function_exists( 'wp_get_inline_script_tag' ) ) {
			return wp_get_inline_script_tag( $inline, $attrs );
		}
		if ( '' === $inline && function_exists( 'wp_get_script_tag' ) ) {
			return wp_get_script_tag( $attrs );
		}
		$html = '<script';
		foreach ( $attrs as $name => $value ) {
			if ( true === $value ) {
				$html .= ' ' . esc_attr( $name );
			} else {
				$html .= ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
			}
		}
		return $html . '>' . $inline . "</script>\n";
	}
}

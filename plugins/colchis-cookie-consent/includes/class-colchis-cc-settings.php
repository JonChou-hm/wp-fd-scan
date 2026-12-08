<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and sanitizes the plugin settings (one option row), and knows whether the site is connected.
 *
 * Whether the site is connected to the Colchis service is NOT one of the settings. It lives in its own option
 * (CONNECTION below), which is not registered with the Settings API, so no settings form can switch it on:
 * only the Connect button (class Colchis_CC_Connect) and the "Disconnect" button write it.
 */
class Colchis_CC_Settings {

	/**
	 * Option that says whether this site is connected to the Colchis service, and to which dashboard site.
	 * array( 'state' => 'connected', 'method' => 'auto'|'manual'|'legacy', 'domain' => ..., 'domain_id' => int, 'connected_at' => time )
	 * Absent = not connected: this plugin then never contacts a Colchis server.
	 */
	const CONNECTION = 'colchis_cc_connection';

	public static function defaults() {
		return array(
			'enabled'       => 1,
			'language'      => 'auto', // auto | ka | en | ru | de | fr | es | it | pl | nl
			'block_gtm'     => 0,
			'block_inline'  => 1, // inline tracking snippets (Meta Pixel, Hotjar, GTM...) are blocked too
			'debug'         => 0,
			'policy_url'    => '', // optional: link to the privacy policy; empty = the page chosen in Settings > Privacy
			'server_block'  => 1, // mark known trackers in the page HTML before it is sent
			'safari_cookie' => 1, // re-issue the consent cookie over HTTP so Safari keeps it
			// The site owner's own banner wording; empty keys keep the built-in text.
			'texts'         => array(),
		);
	}

	public static function get() {
		$saved = get_option( COLCHIS_CC_OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$language = isset( $input['language'] ) ? sanitize_key( $input['language'] ) : 'auto';
		if ( ! in_array( $language, array( 'auto', 'ka', 'en', 'ru', 'de', 'fr', 'es', 'it', 'pl', 'nl' ), true ) ) {
			$language = 'auto';
		}
		// "auto" is the multilingual mode and belongs to the service; a disabled option in the
		// dropdown is not a guard, so a site that is not connected is pinned to one language here too.
		// Nothing submitted can connect the site: the connection is read from its own option, never from $input.
		if ( 'auto' === $language && ! self::is_connected() ) {
			$language = self::site_language();
		}
		$policy = isset( $input['policy_url'] ) ? esc_url_raw( trim( (string) $input['policy_url'] ), array( 'http', 'https' ) ) : '';
		return array(
			'enabled'       => empty( $input['enabled'] ) ? 0 : 1,
			'language'      => $language,
			'block_gtm'     => empty( $input['block_gtm'] ) ? 0 : 1,
			'block_inline'  => empty( $input['block_inline'] ) ? 0 : 1,
			'debug'         => empty( $input['debug'] ) ? 0 : 1,
			'policy_url'    => $policy,
			'server_block'  => empty( $input['server_block'] ) ? 0 : 1,
			'safari_cookie' => empty( $input['safari_cookie'] ) ? 0 : 1,
			'texts'         => self::sanitize_texts( isset( $input['texts'] ) ? $input['texts'] : array() ),
		);
	}

	/** Plain text only, no markup, and only the keys the banner knows. */
	public static function sanitize_texts( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = array();
		foreach ( self::text_fields() as $key => $field ) {
			if ( ! isset( $input[ $key ] ) ) {
				continue;
			}
			$value = sanitize_textarea_field( (string) $input[ $key ] );
			$value = trim( $value );
			if ( '' !== $value ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	/** The stored connection (see CONNECTION), or an empty array when the site is not connected. */
	public static function connection() {
		$c = get_option( self::CONNECTION, array() );
		return ( is_array( $c ) && isset( $c['state'] ) && 'connected' === $c['state'] ) ? $c : array();
	}

	/**
	 * True only after the site owner has connected the site (Connect button, or "I already added this site in
	 * the dashboard"). Until then the plugin contacts no Colchis server and sends visitors' browsers to none.
	 */
	public static function is_connected() {
		return array() !== self::connection();
	}

	/** Saves a connection. Autoloaded: the front end asks about it on every page view. */
	public static function set_connection( $method, $domain, $domain_id = 0 ) {
		update_option(
			self::CONNECTION,
			array(
				'state'        => 'connected',
				'method'       => in_array( $method, array( 'auto', 'manual', 'legacy' ), true ) ? $method : 'manual',
				'domain'       => (string) $domain,
				'domain_id'    => max( 0, (int) $domain_id ),
				'connected_at' => time(),
				'version'      => COLCHIS_CC_VERSION,
			),
			true
		);
	}

	public static function clear_connection() {
		delete_option( self::CONNECTION );
	}

	/**
	 * Where the site is in the Colchis dashboard, or the dashboard's front page when that is not known
	 * (a site connected by hand, or by an older version). $tab is one of the dashboard's own tabs:
	 * install, settings, cookies, consents, stats, billing.
	 */
	public static function dashboard_url( $tab = '' ) {
		$base = trailingslashit( COLCHIS_CC_APP_URL );
		$c    = self::connection();
		if ( empty( $c['domain_id'] ) ) {
			return $base;
		}
		$tab = in_array( $tab, array( 'install', 'settings', 'cookies', 'consents', 'stats', 'billing' ), true ) ? '/' . $tab : '';
		return $base . '#/site/' . (int) $c['domain_id'] . $tab;
	}

	/**
	 * The banner texts a site owner can write themselves, with the built-in English
	 * wording as the hint. Leaving one empty keeps the built-in text of the banner's
	 * own language, so these are only for changing the wording — or for writing the
	 * banner in a language the plugin does not carry, such as Turkish or Swedish.
	 *
	 * The keys are the banner's own (I18N in cookie-banner-ui.js);
	 * backend/tests/test_text_keys_sync.js fails if the two lists drift apart.
	 */
	public static function text_fields() {
		return array(
			'title'             => array( __( 'Banner heading', 'colchis-cookie-consent' ), 'We value your privacy', false ),
			'description'       => array( __( 'Banner text', 'colchis-cookie-consent' ), 'We use cookies to keep this site working, to understand how it is used and for marketing. Necessary cookies are always on; everything else is enabled only with your consent. You can change your choice at any time.', true ),
			'acceptAll'         => array( __( 'Button: accept all', 'colchis-cookie-consent' ), 'Accept all', false ),
			'rejectAll'         => array( __( 'Button: reject all', 'colchis-cookie-consent' ), 'Reject all', false ),
			'customize'         => array( __( 'Button: customize', 'colchis-cookie-consent' ), 'Customize', false ),
			'save'              => array( __( 'Button: save choices', 'colchis-cookie-consent' ), 'Save choices', false ),
			'close'             => array( __( 'Button: close', 'colchis-cookie-consent' ), 'Close', false ),
			'prefsTitle'        => array( __( 'Settings window: heading', 'colchis-cookie-consent' ), 'Cookie settings', false ),
			'prefsDescription'  => array( __( 'Settings window: text', 'colchis-cookie-consent' ), 'Choose which categories of cookies you allow. You can change or withdraw your consent at any time.', true ),
			'policyLink'        => array( __( 'Link: privacy policy', 'colchis-cookie-consent' ), 'Privacy policy', false ),
			'alwaysOn'          => array( __( 'Label: always on', 'colchis-cookie-consent' ), 'Always on', false ),
			'necessaryName'     => array( __( 'Category: necessary', 'colchis-cookie-consent' ), 'Necessary', false ),
			'necessaryDesc'     => array( __( 'Category: necessary — description', 'colchis-cookie-consent' ), 'Required for core features such as security, login, the shopping cart and remembering your choice. They cannot be switched off.', true ),
			'preferencesName'   => array( __( 'Category: functional', 'colchis-cookie-consent' ), 'Functional', false ),
			'preferencesDesc'   => array( __( 'Category: functional — description', 'colchis-cookie-consent' ), 'Remember your settings (e.g. language) and enable extra features such as maps and embedded services.', true ),
			'analyticsName'     => array( __( 'Category: analytics', 'colchis-cookie-consent' ), 'Analytics', false ),
			'analyticsDesc'     => array( __( 'Category: analytics — description', 'colchis-cookie-consent' ), 'Help us understand how visitors use the site so we can improve it.', true ),
			'marketingName'     => array( __( 'Category: marketing', 'colchis-cookie-consent' ), 'Marketing', false ),
			'marketingDesc'     => array( __( 'Category: marketing — description', 'colchis-cookie-consent' ), 'Used to personalise ads and measure their effectiveness, including by third parties (Google, Meta, TikTok, YouTube).', true ),
			'placeholderText'   => array( __( 'Blocked content: text', 'colchis-cookie-consent' ), 'This content ({provider}) uses “{category}” cookies. Your consent is required to view it.', true ),
			'placeholderButton' => array( __( 'Blocked content: button', 'colchis-cookie-consent' ), 'Enable', false ),
			'floatingLabel'     => array( __( 'Cookie icon: label', 'colchis-cookie-consent' ), 'Cookie settings', false ),
			'gpcNotice'         => array( __( 'Notice: Global Privacy Control', 'colchis-cookie-consent' ), 'Your browser sends a Global Privacy Control signal, so marketing cookies are not enabled automatically.', true ),
		);
	}

	/** Only the texts the owner actually filled in. */
	public static function custom_texts() {
		$s   = self::get();
		$out = array();
		if ( empty( $s['texts'] ) || ! is_array( $s['texts'] ) ) {
			return $out;
		}
		foreach ( self::text_fields() as $key => $field ) {
			if ( isset( $s['texts'][ $key ] ) && '' !== trim( (string) $s['texts'][ $key ] ) ) {
				$out[ $key ] = (string) $s['texts'][ $key ];
			}
		}
		return $out;
	}

	/** The nine languages the banner carries. */
	public static function languages() {
		return array(
			'en' => 'English',
			'ka' => 'ქართული',
			'ru' => 'Русский',
			'de' => 'Deutsch',
			'fr' => 'Français',
			'es' => 'Español',
			'it' => 'Italiano',
			'pl' => 'Polski',
			'nl' => 'Nederlands',
		);
	}

	public static function language_label( $code ) {
		$langs = self::languages();
		return isset( $langs[ $code ] ) ? $langs[ $code ] : $code;
	}

	/**
	 * The site's own language, as one of the nine the banner carries.
	 * A German site gets a German banner without anyone choosing anything.
	 */
	public static function site_language() {
		$locale = function_exists( 'get_locale' ) ? (string) get_locale() : 'en_US';
		$code   = strtolower( substr( $locale, 0, 2 ) );
		return isset( self::languages()[ $code ] ) ? $code : 'en';
	}

	/**
	 * Which language the banner is actually shown in.
	 *
	 * "auto" means a different language per page, which is what a site in several
	 * languages needs — the service decides it there. On its own the plugin shows
	 * one language, so "auto" resolves to the site's own.
	 */
	public static function effective_language() {
		$s = self::get();
		if ( 'auto' !== $s['language'] ) {
			return $s['language'];
		}
		return self::is_connected() ? 'auto' : self::site_language();
	}

	/**
	 * The host name the platform knows this site by (no "www.").
	 */
	public static function site_host() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		$host = strtolower( (string) $host );
		return preg_replace( '/^www\./', '', $host );
	}
}

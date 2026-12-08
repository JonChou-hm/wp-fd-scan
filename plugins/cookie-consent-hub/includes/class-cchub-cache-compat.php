<?php
/**
 * Keeps blocking working under the common page-cache plugins.
 *
 * @package Cookie_Consent_Hub
 */

defined( 'ABSPATH' ) || exit;

/**
 * Page caches store the rewritten HTML, so blocking has to happen inside each
 * cache's own buffer rather than only in ours.
 */
class CCHub_Cache_Compat {

	/**
	 * The blocker whose buffer callback each cache plugin is handed.
	 *
	 * @var CCHub_Script_Blocker
	 */
	private $blocker;

	/**
	 * Construct the compatibility layer.
	 *
	 * @param CCHub_Script_Blocker $blocker Blocker to delegate rewriting to.
	 */
	public function __construct( CCHub_Script_Blocker $blocker ) {
		$this->blocker = $blocker;
	}

	/**
	 * Register with whichever supported cache plugins are active.
	 *
	 * @return void
	 */
	public function register() {
		$this->wp_rocket();
		$this->w3_total_cache();
		$this->litespeed_cache();
		$this->wp_super_cache();
	}

	/**
	 * Hook into WP Rocket, if it is active.
	 *
	 * @return void
	 */
	private function wp_rocket() {
		if ( ! defined( 'WP_ROCKET_VERSION' ) ) {
			return;
		}

		// Apply blocking inside WP Rocket's buffer (runs before page cache store).
		add_filter( 'rocket_buffer', array( $this->blocker, 'process_buffer' ), 20 );

		// Exclude CookieConsentHub CDN script from minification and combination.
		add_filter( 'rocket_exclude_js', array( $this, 'rocket_exclude_js' ) );
		add_filter( 'rocket_minify_excluded_external_js', array( $this, 'rocket_exclude_js' ) );

		// Don't defer or delay our script.
		add_filter( 'rocket_exclude_defer_js', array( $this, 'rocket_exclude_js' ) );
		add_filter( 'rocket_delay_js_exclusions', array( $this, 'rocket_delay_exclusions' ) );
	}

	/**
	 * Keep our script out of WP Rocket's JS optimisation passes.
	 *
	 * @param string[] $excluded Patterns WP Rocket already excludes.
	 * @return string[]
	 */
	public function rocket_exclude_js( $excluded ) {
		$excluded[] = 'cookie-consent-hub';
		$excluded[] = 'CookieConsentHub';

		$script_url = get_option( 'cchub_script_url', '' );
		if ( ! empty( $script_url ) ) {
			$excluded[] = $script_url;
		}
		return $excluded;
	}

	/**
	 * Keep our script out of WP Rocket's delayed-JS list.
	 *
	 * @param string[] $excluded Patterns WP Rocket already excludes.
	 * @return string[]
	 */
	public function rocket_delay_exclusions( $excluded ) {
		$excluded[] = 'cookie-consent-hub';
		$excluded[] = 'CookieConsentHub';
		return $excluded;
	}

	/**
	 * Hook into W3 Total Cache, if it is active.
	 *
	 * @return void
	 */
	private function w3_total_cache() {
		if ( ! defined( 'W3TC' ) ) {
			return;
		}

		add_filter( 'w3tc_process_content', array( $this->blocker, 'process_buffer' ), 20 );

		// Exclude our script from minification.
		add_filter( 'w3tc_minify_js_do_tag_minification', array( $this, 'w3tc_skip_our_script' ), 10, 3 );
	}

	/**
	 * Tell W3 Total Cache not to minify our tag.
	 *
	 * @param bool   $do_minify  Whether W3TC intends to minify.
	 * @param string $script_tag The full script tag.
	 * @param string $url        The script URL.
	 * @return bool
	 */
	public function w3tc_skip_our_script( $do_minify, $script_tag, $url ) {
		if ( false !== strpos( $url, 'cookie-consent-hub' ) || false !== strpos( $script_tag, 'CookieConsentHub' ) ) {
			return false;
		}
		return $do_minify;
	}

	/**
	 * Hook into LiteSpeed Cache, if it is active.
	 *
	 * @return void
	 */
	private function litespeed_cache() {
		if ( ! defined( 'LSCWP_V' ) ) {
			return;
		}

		add_action( 'litespeed_buffer_before', array( $this, 'litespeed_buffer' ) );

		// Exclude our script from optimization.
		add_filter( 'litespeed_optm_js_defer_exc', array( $this, 'litespeed_exclude_js' ) );
		add_filter( 'litespeed_optimize_js_excludes', array( $this, 'litespeed_exclude_js' ) );
	}

	/**
	 * Process the page buffer for LiteSpeed.
	 *
	 * @param string $html Page HTML captured by LiteSpeed.
	 * @return string
	 */
	public function litespeed_buffer( $html ) {
		return $this->blocker->process_buffer( $html );
	}

	/**
	 * Keep our script out of LiteSpeed's JS optimisation.
	 *
	 * @param string[] $excluded Patterns LiteSpeed already excludes.
	 * @return string[]
	 */
	public function litespeed_exclude_js( $excluded ) {
		$excluded[] = 'cookie-consent-hub';
		$excluded[] = 'CookieConsentHub';
		return $excluded;
	}

	/**
	 * Hook into WP Super Cache, if it is active.
	 *
	 * @return void
	 */
	private function wp_super_cache() {
		if ( ! defined( 'WPCACHEHOME' ) ) {
			return;
		}

		add_filter( 'wp_cache_ob_callback_filter', array( $this->blocker, 'process_buffer' ), 20 );
	}
}

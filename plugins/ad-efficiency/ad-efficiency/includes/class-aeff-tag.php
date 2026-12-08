<?php
/**
 * Google Tag Manager container output.
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

/**
 * Prints the head script (dataLayer, consent defaults, GTM snippet) and the
 * noscript iframe after the opening body tag.
 */
class AEFF_Tag {

	/**
	 * Base URL of Tag Manager's container script.
	 */
	const GTM_JS = 'https://www.googletagmanager.com/gtm.js';

	/**
	 * Base URL of Tag Manager's no-JavaScript iframe.
	 */
	const GTM_NS = 'https://www.googletagmanager.com/ns.html';

	/**
	 * The wp_head priority of the head script when the cookie banner sets
	 * the consent defaults (consent mode "Off"): after WordPress's own head
	 * scripts (9).
	 */
	const OFF_PRIORITY = 10;

	/**
	 * Attributes that tell page optimisers and consent tools to leave a
	 * script where it is, as it is: not combined, minified, deferred,
	 * delayed or held back until consent. The consent defaults must run
	 * before Tag Manager and before anything else touches consent, and the
	 * events must not stop when another script in a combined file fails;
	 * consent itself is applied by Tag Manager. Read by LiteSpeed Cache
	 * (data-no-optimize, data-no-defer), Autoptimize (data-noptimize,
	 * data-cfasync), Cloudflare Rocket Loader (data-cfasync) and Cookiebot's
	 * automatic blocking (data-cookieconsent). With consent defaults Off the
	 * head script carries only data-cookieconsent (see print_head()).
	 */
	const AS_IS = array(
		'data-cfasync'       => 'false',
		'data-no-optimize'   => '1',
		'data-no-defer'      => '1',
		'data-noptimize'     => '1',
		'data-cookieconsent' => 'ignore',
	);

	/**
	 * Whether the noscript iframe was printed on this request.
	 *
	 * @var bool
	 */
	private $noscript_done = false;

	/**
	 * The head script of this request, built in maybe_hook().
	 *
	 * @var string
	 */
	private $head = '';

	/**
	 * Hook in. Called on template_redirect, once the main query is known.
	 *
	 * The head script is built in full before anything is hooked, so an error
	 * while building it (in a callback on aeff_consent_regions, say) leaves
	 * the page without any part of the tag. The hooks run through AEFF_Guard.
	 */
	public function maybe_hook() {
		if ( ! AEFF_Context::should_output() ) {
			return;
		}
		$this->head = self::head_script( AEFF_Settings::all() );
		/**
		 * Filters the wp_head priority of the head script (dataLayer, consent
		 * defaults, Tag Manager snippet). The default 0 prints it before the
		 * title, styles and other scripts. With consent defaults "Off" the
		 * default is 10, after the scripts WordPress prints in the head (9), so
		 * a cookie banner's own consent defaults printed there (CookieYes, for
		 * example, uses priority 1) come before Tag Manager starts. Raise it
		 * above your banner's own priority if it prints later.
		 *
		 * @param int $priority wp_head priority.
		 */
		$default  = AEFF_Settings::CONSENT_OFF === AEFF_Settings::get( 'consent_mode' ) ? self::OFF_PRIORITY : 0;
		$priority = (int) apply_filters( 'aeff_head_priority', $default );
		add_action( 'wp_head', AEFF_Guard::wrap( array( $this, 'print_head' ), 'print_head' ), $priority );
		add_action( 'wp_body_open', AEFF_Guard::wrap( array( $this, 'print_noscript' ), 'print_noscript' ), 0 );
		// Themes without wp_body_open still get the iframe, at the end of the body.
		add_action( 'wp_footer', AEFF_Guard::wrap( array( $this, 'print_noscript' ), 'print_noscript' ), 1 );
	}

	/**
	 * Encode a value for a script, safe inside HTML.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function json( $value ) {
		return (string) wp_json_encode( $value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
	}

	/**
	 * The head script: create the dataLayer, define gtag, set the consent
	 * defaults, then load the container with Google's official snippet.
	 *
	 * @param array $settings Plugin settings.
	 * @return string JavaScript.
	 */
	public static function head_script( array $settings ) {
		$container = AEFF_Settings::container_id();
		$lines     = array(
			'window.dataLayer = window.dataLayer || [];',
			'window.gtag = window.gtag || function () { window.dataLayer.push( arguments ); };',
		);
		foreach ( AEFF_Consent::commands( $settings ) as $args ) {
			$lines[] = 'gtag(' . implode( ', ', array_map( array( __CLASS__, 'json' ), $args ) ) . ');';
		}
		// Google Tag Manager container snippet, word for word as Google publishes
		// it (audit tools look for it), with the container ID as a JSON string.
		$lines[] = "(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='" . self::GTM_JS . "?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer'," . self::json( $container ) . ');';

		return implode( "\n", $lines );
	}

	/**
	 * Print the head script built in maybe_hook().
	 */
	public function print_head() {
		if ( '' === $this->head || '' === AEFF_Settings::container_id() ) {
			return;
		}
		// With consent defaults Off the cookie banner sets them in its own
		// script, which an optimiser may combine with other scripts and move
		// or defer (Autoptimize's "Also aggregate inline JS"). Tag Manager
		// must then go with it and stay after it, so the snippet is left to
		// the optimiser like the banner's script. Only Cookiebot's attribute
		// stays, so its automatic blocking does not hold Tag Manager back.
		$as_is = AEFF_Settings::CONSENT_OFF === AEFF_Settings::get( 'consent_mode' ) ? array( 'data-cookieconsent' => self::AS_IS['data-cookieconsent'] ) : self::AS_IS;
		wp_print_inline_script_tag( $this->head, array( 'id' => 'aeff-gtm-js' ) + $as_is );
	}

	/**
	 * Print Tag Manager's noscript iframe once.
	 */
	public function print_noscript() {
		$container = AEFF_Settings::container_id();
		if ( $this->noscript_done || '' === $this->head || '' === $container ) {
			return;
		}
		$this->noscript_done = true;
		printf(
			'<noscript><iframe src="%s" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' . "\n",
			esc_url( add_query_arg( 'id', rawurlencode( $container ), self::GTM_NS ) )
		);
	}
}

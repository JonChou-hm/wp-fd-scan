<?php
/**
 * Critical CSS per template and optional non-blocking stylesheet loading.
 *
 * @package Seooptimierung\Toolkit
 */

declare(strict_types=1);

namespace Seooptimierung\Toolkit\Frontend;

use Seooptimierung\Toolkit\Support\CriticalCssStore;

/**
 * Inlines critical CSS in the <head> and can load every other stylesheet
 * without blocking the first paint.
 *
 * Critical CSS is taken from the entry generated for the template WordPress
 * loads for the current page (see Support\CriticalCssStore and the Critical
 * CSS admin screen, which renders the page in the administrator's own
 * browser to find the rules the first screen needs). Where a template has no
 * usable entry, the manually entered critical CSS from Settings > Performance
 * is used, if there is any.
 *
 * Stylesheets are only loaded non-blocking when the switch is on AND the
 * current page actually has critical CSS — deferring without it would show
 * the page unstyled until the files arrive.
 *
 * A logged-in administrator can request a page with the probe parameter: the
 * page is then delivered exactly as without this feature (no inlined CSS, no
 * deferring, no admin bar) and names its template key in a meta tag, so the
 * generator measures the real page.
 */
final class CriticalCss {

	/**
	 * Option key holding the plugin's settings array.
	 */
	private const OPTION_KEY = 'seo_wp_settings';

	/**
	 * Handle the critical CSS is registered and enqueued under — a
	 * source-less "carrier" style whose only purpose is to hold the
	 * inline CSS wp_add_inline_style() attaches to it.
	 */
	private const STYLE_HANDLE = 'seooptimierung-critical-css';

	/**
	 * Query parameter that switches a request into probe mode.
	 */
	public const PROBE_PARAM = 'seo_wp_critical_probe';

	/**
	 * Capability that may request a page in probe mode.
	 */
	private const CAPABILITY = 'seo_wp_manage_settings';

	/**
	 * Template key of the current request, set on template_include.
	 *
	 * @var string
	 */
	private static string $template_key = '';

	/**
	 * Critical CSS chosen for the current request ('' = none).
	 *
	 * @var string|null
	 */
	private ?string $css = null;

	/**
	 * Registers the template detection, the critical CSS output and the
	 * stylesheet-deferring filter.
	 */
	public function register(): void {
		add_filter( 'template_include', array( self::class, 'remember_template' ), PHP_INT_MAX );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_critical_css' ) );
		add_filter( 'style_loader_tag', array( $this, 'maybe_defer_stylesheet' ), 10, 4 );
		add_filter( 'show_admin_bar', array( $this, 'hide_admin_bar_in_probe' ), 1000 );
		add_action( 'wp_head', array( $this, 'print_probe_meta' ), 1 );
	}

	/**
	 * Remembers which template WordPress is about to load.
	 *
	 * @param mixed $template Path of the template file.
	 * @return mixed The path, unchanged.
	 */
	public static function remember_template( $template ) {
		global $_wp_current_template_id;

		self::$template_key = CriticalCssStore::template_key(
			is_string( $_wp_current_template_id ) && wp_is_block_theme() ? $_wp_current_template_id : '',
			is_string( $template ) ? $template : '',
			get_stylesheet_directory(),
			get_template_directory(),
			is_string( $template ) && '' !== $template ? plugin_basename( $template ) : ''
		);

		return $template;
	}

	/**
	 * Whether this request is the generator measuring the page.
	 */
	public static function is_probe(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only switch for a logged-in administrator; changes nothing but how this one response is built.
		return isset( $_GET[ self::PROBE_PARAM ] ) && is_user_logged_in() && current_user_can( self::CAPABILITY );
	}

	/**
	 * Hides the admin bar while the page is measured.
	 *
	 * @param bool $show Whether to show the admin bar.
	 */
	public function hide_admin_bar_in_probe( $show ) {
		return self::is_probe() ? false : $show;
	}

	/**
	 * Names the template key of the page while it is measured.
	 */
	public function print_probe_meta(): void {
		if ( ! self::is_probe() ) {
			return;
		}

		printf( '<meta name="seo-wp-template-key" content="%s" />' . "\n", esc_attr( self::$template_key ) );
	}

	/**
	 * Registers a source-less style handle and attaches the critical CSS to
	 * it as an inline style. Goes through WordPress core's own style queue
	 * (wp_add_inline_style()) rather than a raw echoed <style> tag, per the
	 * plugin directory's enqueue guidelines.
	 */
	public function maybe_enqueue_critical_css(): void {
		$css = $this->critical_css();
		if ( '' === $css ) {
			return;
		}

		// A literal "</style>" inside the stored CSS would otherwise close
		// the <style> tag WordPress core wraps this inline CSS in early —
		// core's own inline-style printing does no such escaping itself,
		// so this is still needed even via wp_add_inline_style(). Nothing
		// else needs escaping since raw CSS is the intended,
		// admin-capability-gated content here (the same trust model as
		// WordPress core's own Customizer "Additional CSS"). HTML end-tag
		// matching is case-insensitive, so this has to match
		// "</STYLE"/"</Style"/etc. too, not just the lowercase literal.
		$safe_css = (string) preg_replace( '#</style#i', '<\/style', $css );

		wp_register_style( self::STYLE_HANDLE, false, array(), \Seooptimierung\Toolkit\VERSION );
		wp_enqueue_style( self::STYLE_HANDLE );
		wp_add_inline_style( self::STYLE_HANDLE, $safe_css );
	}

	/**
	 * Rewrites an enqueued stylesheet's <link> tag to load non-blocking
	 * (media=print swapped to all on load), with a <noscript> fallback for
	 * when JavaScript is unavailable — only when the switch is on and the
	 * current page has critical CSS.
	 *
	 * @param string $html   The stylesheet's <link> tag as WordPress built it.
	 * @param string $handle Registered handle (unused).
	 * @param string $href   Stylesheet URL (unused).
	 * @param string $media  The media attribute WordPress set.
	 */
	public function maybe_defer_stylesheet( string $html, string $handle, string $href, string $media ): string {
		if ( is_admin() || ! $this->defer_enabled() || '' === $this->critical_css() ) {
			return $html;
		}

		$quoted   = preg_quote( $media, '/' );
		$deferred = preg_replace(
			'/media=([\'"])' . $quoted . '\1/',
			'media=$1print$1 onload="this.media=\'' . esc_attr( '' === $media ? 'all' : $media ) . '\'"',
			$html,
			1
		);

		// If the expected media attribute wasn't found (an unexpected tag
		// shape from some other plugin's filter), leave it untouched
		// rather than risk producing a broken tag.
		if ( ! is_string( $deferred ) || $deferred === $html ) {
			return $html;
		}

		return $deferred . "\n" . '<noscript>' . $html . '</noscript>';
	}

	/**
	 * The critical CSS for the current request: the generated entry for its
	 * template, otherwise the manually entered CSS, otherwise ''. Never on
	 * admin screens, in the Customizer preview or while the page is measured.
	 */
	private function critical_css(): string {
		if ( null !== $this->css ) {
			return $this->css;
		}

		if ( is_admin() || self::is_probe() || ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) ) {
			$this->css = '';
			return $this->css;
		}

		$stored = CriticalCssStore::all();
		$css    = array() === $stored['templates']
			? ''
			: CriticalCssStore::usable_css( $stored['templates'], self::$template_key, CriticalCssStore::theme_signature() );

		if ( '' === $css ) {
			$settings = get_option( self::OPTION_KEY, array() );
			$css      = is_array( $settings ) && isset( $settings['critical_css'] ) ? trim( (string) $settings['critical_css'] ) : '';
		}

		$this->css = $css;

		return $this->css;
	}

	/**
	 * Whether non-critical stylesheets should load non-blocking.
	 */
	private function defer_enabled(): bool {
		$settings = get_option( self::OPTION_KEY, array() );

		return is_array( $settings ) && ! empty( $settings['defer_noncritical_css'] );
	}
}

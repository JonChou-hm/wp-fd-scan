<?php
/**
 * DS Mobile Menu — Dynamic CSS Generator
 *
 * Translates stored colour/typography/spacing settings into a set of
 * CSS custom properties (variables) and writes them to a static file in
 * the plugin's generated/ directory. Serving a static CSS file avoids
 * regenerating styles on every page request.
 *
 * Falls back to an inline <style> block in wp_head when the directory
 * is not writable (e.g., hardened hosting environments).
 *
 * @package DSMobileMenu\Core
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Generates and writes dynamic CSS from user settings.
 *
 * @package DSMobileMenu\Core
 * @since   1.0.0
 */
class StyleGenerator {

	/**
	 * Absolute path to the generated CSS output file.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	private string $file_path;

	/**
	 * Public URL of the generated CSS file.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	private string $file_url;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		$upload_dir      = wp_upload_dir();
		$base_dir        = wp_normalize_path( $upload_dir['basedir'] . '/devstack-mobile-menu/' );
		$this->file_path = $base_dir . 'dsmm-dynamic.css';
		$this->file_url  = $upload_dir['baseurl'] . '/devstack-mobile-menu/dsmm-dynamic.css';
	}

	// ---------------------------------------------------------------------------
	// Public API
	// ---------------------------------------------------------------------------

	/**
	 * Generate the dynamic CSS and write it to disk.
	 *
	 * @since  1.0.0
	 *
	 * @param  array<string, mixed>|null $settings Style settings override.
	 *                                             If null, reads from the database.
	 * @return bool True on successful write; false on failure.
	 */
	public function generate( ?array $settings = null ): bool {
		if ( null === $settings ) {
			$settings = (array) get_option( 'dsmm_style_settings', array() );
		}

		$css = $this->build_css( $settings );

		/**
		 * Filter the generated dynamic CSS string before it is written to disk.
		 *
		 * @since 1.0.0
		 *
		 * @param string               $css      The generated CSS content.
		 * @param array<string, mixed> $settings The style settings used to generate it.
		 */
		$css = (string) apply_filters( 'dsmm_dynamic_css', $css, $settings );

		return $this->write_file( $css );
	}

	/**
	 * Get the public URL of the generated CSS file (if it exists).
	 *
	 * @since  1.0.0
	 * @return string|null URL on success; null if the file does not exist yet.
	 */
	public function get_generated_css_url(): ?string {
		return file_exists( $this->file_path ) ? $this->file_url : null;
	}

	/**
	 * Get a cache-busting version string for the generated CSS file.
	 *
	 * Uses the file's modification timestamp so browsers always pick up
	 * the latest styles after the user saves settings.
	 *
	 * @since  1.0.0
	 * @return string Timestamp-based version string, or plugin version as fallback.
	 */
	public function get_generated_css_version(): string {
		return file_exists( $this->file_path )
			? (string) filemtime( $this->file_path )
			: DSMM_VERSION;
	}

	/**
	 * Output an inline <style> block as a fallback when file writing fails.
	 *
	 * Hooked to wp_head (priority 5) by FrontEnd when the generated file
	 * does not exist and the directory is not writable.
	 *
	 * @since 1.0.0
	 */
	public function output_inline_fallback(): void {
		$settings = (array) get_option( 'dsmm_style_settings', array() );
		$css      = $this->build_css( $settings );

		printf( "<style id=\"dsmm-dynamic-inline\">\n%s\n</style>\n", $css ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSS is built entirely from sanitized internal values.
	}

	// ---------------------------------------------------------------------------
	// CSS building
	// ---------------------------------------------------------------------------

	/**
	 * Build the full CSS string from settings.
	 *
	 * @since  1.0.0
	 *
	 * @param  array<string, mixed> $settings Style settings.
	 * @return string
	 */
	private function build_css( array $settings ): string {
		$custom_props = $this->build_custom_properties( $settings );
		$breakpoints  = $this->build_breakpoint_rules();

		return sprintf(
			"/* DS Mobile Menu — Generated CSS. Do not edit directly. Last generated: %s */\n\n:root {\n%s\n}\n\n%s",
			gmdate( 'Y-m-d H:i:s' ),
			$custom_props,
			$breakpoints
		);
	}

	/**
	 * Build CSS custom property declarations from settings.
	 *
	 * Each setting is mapped to a named CSS variable so all layout stylesheets
	 * can reference a single source of truth. Values are strictly validated
	 * before being written — no raw user input enters the CSS file.
	 *
	 * @since  1.0.0
	 *
	 * @param  array<string, mixed> $settings Style settings.
	 * @return string CSS variable declarations (without the :root {} wrapper).
	 */
	private function build_custom_properties( array $settings ): string {
		$lines = array();

		// --- Colour values ---
		$color_map = array(
			'primary_color'    => '--dsmm-primary',
			'primary_hover'    => '--dsmm-primary-hover',
			'secondary_color'  => '--dsmm-secondary',
			'background_color' => '--dsmm-bg',
			'text_color'       => '--dsmm-text',
			'text_muted_color' => '--dsmm-text-muted',
			'active_color'     => '--dsmm-active',
			'inactive_color'   => '--dsmm-inactive',
			'border_color'     => '--dsmm-border',
			'badge_bg'         => '--dsmm-badge-bg',
			'badge_color'      => '--dsmm-badge-color',
			'dark_bg'          => '--dsmm-dark-bg',
			'dark_text'        => '--dsmm-dark-text',
			'dark_text_muted'  => '--dsmm-dark-text-muted',
			'dark_border'      => '--dsmm-dark-border',
			'dark_primary'     => '--dsmm-dark-primary',
			'dark_active'      => '--dsmm-dark-active',
		);

		foreach ( $color_map as $key => $prop ) {
			if ( ! empty( $settings[ $key ] ) ) {
				$value = $this->sanitize_color( (string) $settings[ $key ] );
				if ( $value ) {
					$lines[] = "  {$prop}: {$value};";
				}
			}
		}

		// --- Pixel values ---
		$px_map = array(
			'nav_height'    => '--dsmm-height',
			'icon_size'     => '--dsmm-icon-size',
			'font_size'     => '--dsmm-font-size',
			'padding_x'     => '--dsmm-padding-x',
			'padding_y'     => '--dsmm-padding-y',
			'border_radius' => '--dsmm-radius',
			'border_width'  => '--dsmm-border-width',
			'blur'          => '--dsmm-blur',
		);

		foreach ( $px_map as $key => $prop ) {
			if ( isset( $settings[ $key ] ) && is_numeric( $settings[ $key ] ) ) {
				$lines[] = sprintf( '  %s: %dpx;', $prop, absint( $settings[ $key ] ) );
			}
		}

		// Z-index (unitless).
		if ( isset( $settings['z_index'] ) && is_numeric( $settings['z_index'] ) ) {
			$z_index = absint( $settings['z_index'] );
			if ( 99 === $z_index ) {
				$z_index = 999999999;
			}
			$lines[] = sprintf( '  --dsmm-z-index: %d;', $z_index );
		}

		// --- Opacity ---
		if ( isset( $settings['background_opacity'] ) ) {
			$opacity = max( 0.0, min( 1.0, (float) $settings['background_opacity'] ) );
			$lines[] = sprintf( '  --dsmm-bg-opacity: %.2f;', $opacity );
		}

		// --- Font family ---
		if ( ! empty( $settings['font_family'] ) ) {
			$family  = sanitize_text_field( (string) $settings['font_family'] );
			$lines[] = "  --dsmm-font-family: {$family};";
		}

		// --- Font weight ---
		$allowed_weights = array( '100', '200', '300', '400', '500', '600', '700', '800', '900', 'bold', 'normal' );
		if ( ! empty( $settings['font_weight'] ) && in_array( (string) $settings['font_weight'], $allowed_weights, true ) ) {
			$lines[] = "  --dsmm-font-weight: {$settings['font_weight']};";
		}

		// --- Box shadow ---
		if ( ! empty( $settings['shadow'] ) ) {
			$shadow  = sanitize_text_field( (string) $settings['shadow'] );
			$lines[] = "  --dsmm-shadow: {$shadow};";
		}

		// --- Transition ---
		$allowed_easings = array( 'ease', 'ease-in', 'ease-out', 'ease-in-out', 'linear' );
		if ( ! empty( $settings['transition_easing'] ) && in_array( (string) $settings['transition_easing'], $allowed_easings, true ) ) {
			$duration = sanitize_text_field( (string) ( $settings['transition_duration'] ?? '0.2s' ) );
			$easing   = sanitize_text_field( (string) $settings['transition_easing'] );
			$lines[]  = "  --dsmm-transition: {$duration} {$easing};";
		}

		// --- Safe area ---
		if ( ! empty( $settings['safe_area_support'] ) ) {
			$lines[] = '  --dsmm-safe-area-bottom: env(safe-area-inset-bottom, 0px);';
		} else {
			$lines[] = '  --dsmm-safe-area-bottom: 0px;';
		}

		return implode( "\n", $lines );
	}

	/**
	 * Build CSS media query rules for device visibility and dark mode.
	 *
	 * Device hiding is done entirely via media queries — not user-agent sniffing.
	 *
	 * @since  1.0.0
	 * @return string
	 */
	private function build_breakpoint_rules(): string {
		$visibility  = (array) get_option( 'dsmm_visibility_rules', array() );
		$desktop_bp  = absint( $visibility['desktop_breakpoint'] ?? 1024 );
		$tablet_bp   = absint( $visibility['tablet_breakpoint']  ?? 768 );
		$hide_desktop = (bool) ( $visibility['hide_on_desktop'] ?? true );
		$hide_tablet  = (bool) ( $visibility['hide_on_tablet']  ?? false );

		$rules = '';

		if ( $hide_desktop ) {
			$rules .= "@media (min-width: {$desktop_bp}px) {\n";
			$rules .= "  #dsmm-nav, .dsmm-nav { display: none !important; }\n";
			$rules .= "  body.dsmm-active { padding-bottom: 0 !important; }\n";
			$rules .= "}\n\n";
		}

		if ( $hide_tablet ) {
			$max = $desktop_bp - 1;
			$rules .= "@media (min-width: {$tablet_bp}px) and (max-width: {$max}px) {\n";
			$rules .= "  #dsmm-nav, .dsmm-nav { display: none !important; }\n";
			$rules .= "  body.dsmm-active { padding-bottom: 0 !important; }\n";
			$rules .= "}\n\n";
		}

		// Dark mode — override light values with dark equivalents.
		$rules .= "@media (prefers-color-scheme: dark) {\n";
		$rules .= "  :root {\n";
		$rules .= "    --dsmm-bg:         var(--dsmm-dark-bg,         #1F2937);\n";
		$rules .= "    --dsmm-text:       var(--dsmm-dark-text,       #F9FAFB);\n";
		$rules .= "    --dsmm-text-muted: var(--dsmm-dark-text-muted, #6B7280);\n";
		$rules .= "    --dsmm-border:     var(--dsmm-dark-border,     #374151);\n";
		$rules .= "    --dsmm-primary:    var(--dsmm-dark-primary,    #6366F1);\n";
		$rules .= "    --dsmm-active:     var(--dsmm-dark-active,     #6366F1);\n";
		$rules .= "  }\n";
		$rules .= "}\n";

		return $rules;
	}

	// ---------------------------------------------------------------------------
	// File writing
	// ---------------------------------------------------------------------------

	/**
	 * Write CSS content to the generated file using the WP Filesystem API.
	 *
	 * @since  1.0.0
	 *
	 * @param  string $css CSS content to write.
	 * @return bool True on success; false on failure.
	 */
	private function write_file( string $css ): bool {
		$upload_dir = wp_upload_dir();
		$base_dir   = wp_normalize_path( $upload_dir['basedir'] . '/devstack-mobile-menu/' );

		if ( ! is_dir( $base_dir ) ) {
			wp_mkdir_p( $base_dir );
		}

		// Prevent PHP execution in the generated directory.
		$htaccess = $base_dir . '.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents(
				$htaccess,
				"# DS Mobile Menu — Prevent PHP execution.\n<Files *.php>\n  <IfModule mod_authz_core.c>\n    Require all denied\n  </IfModule>\n  <IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n  </IfModule>\n</Files>\n"
			);
		}

		// Prevent directory listing.
		$index = $base_dir . 'index.php';
		if ( ! file_exists( $index ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $index, "<?php\n// Silence is golden.\n" );
		}

		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( empty( $wp_filesystem ) ) {
			WP_Filesystem();
		}

		if ( $wp_filesystem instanceof \WP_Filesystem_Base ) {
			return $wp_filesystem->put_contents( $this->file_path, $css, FS_CHMOD_FILE );
		}

		// Fallback: direct write (phpcs suppressed — WP_Filesystem unavailable).
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		return false !== file_put_contents( $this->file_path, $css );
	}

	// ---------------------------------------------------------------------------
	// Colour sanitization
	// ---------------------------------------------------------------------------

	/**
	 * Sanitize a colour value to allow only hex or rgba() formats.
	 *
	 * Accepts: #rgb, #rrggbb, rgb(), rgba()
	 *
	 * @since  1.0.0
	 *
	 * @param  string $color Raw colour string.
	 * @return string|null Sanitized colour; null if the value is invalid.
	 */
	private function sanitize_color( string $color ): ?string {
		$color = trim( $color );

		// Hex.
		if ( preg_match( '/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/', $color ) ) {
			return $color;
		}

		// rgb() / rgba().
		if ( preg_match( '/^rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(?:,\s*(?:0|1|0?\.\d+))?\s*\)$/', $color ) ) {
			return $color;
		}

		// WP hex fallback.
		$sanitized = sanitize_hex_color( $color );

		return $sanitized ?: null;
	}
}

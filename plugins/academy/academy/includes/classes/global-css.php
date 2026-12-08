<?php
namespace Academy\Classes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Academy\Helper;

class GlobalCss {
	public static function init() {
		$self = new self();
		if ( is_admin() ) {
			// admin_print_styles runs on every admin screen (and the setup wizard
			// fires it itself); admin_head would print the same block twice.
			add_action( 'admin_print_styles', array( $self, 'get_global_css' ), 30 );
		} else {
			add_action( 'wp_head', array( $self, 'get_global_css' ) );
		}
	}
	/**
	 * Only Academy's own screens and block-editor screens (where Academy blocks
	 * preview) use these variables; every other admin screen is left alone.
	 *
	 * @return bool
	 */
	private function is_needed_in_admin() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen instanceof \WP_Screen ) {
			// Standalone Academy screens (the setup wizard) render before a screen exists.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page check.
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			return 0 === strpos( $page, 'academy' );
		}
		return Helper::is_academy_admin_page() || ( method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() );
	}

	public function get_global_css() {
		static $printed = false;
		if ( $printed || ( is_admin() && ! $this->is_needed_in_admin() ) ) {
			return;
		}
		$printed = true;
		// Validate every admin-set color to a hex literal before interpolating
		// into the <style> block — a saved value that is not a hex color (e.g.
		// `red; }` style injections) falls back to the hard-coded default so
		// the stylesheet can never carry arbitrary CSS or HTML.
		$hex = static function ( $key, $fallback ) {
			$raw = Helper::get_settings( $key, $fallback );
			$ok  = sanitize_hex_color( $raw );
			return $ok ? $ok : $fallback;
		};

		$primary_color   = $hex( 'primary_color', '#7b68ee' );
		$secondary_color = $hex( 'secondary_color', '#f2f0fd' );
		$text_color      = $hex( 'text_color', '#1d2939' );
		$border_color    = $hex( 'border_color', '#e4e7ec' );
		$gray_color      = $hex( 'gray_color', '#f2f4f7' );
		$surface_color   = $hex( 'surface_color', '#ffffff' );

		// Dark mode palette — only ever applied inside `.academy-lessons[data-academy-theme="dark"]`
		// (site default) or `.academy-lessons[data-academy-user-theme="dark"]` (learner override on
		// the Learn page). Scoping to that selector keeps these values from ever leaking into
		// wp-admin or any other frontend page. See openspec/changes/learn-page-dark-mode/design.md.
		$dark_primary_color   = $hex( 'dark_primary_color', '#7b68ee' );
		$dark_secondary_color = $hex( 'dark_secondary_color', '#252140' );
		$dark_text_color      = $hex( 'dark_text_color', '#e6e9ef' );
		$dark_border_color    = $hex( 'dark_border_color', '#333d4b' );
		$dark_gray_color      = $hex( 'dark_gray_color', '#1f2632' );
		$dark_surface_color   = $hex( 'dark_surface_color', '#161c26' );

		// Fixed (non-admin-configurable) dark counterparts for the auxiliary shell
		// tokens defined in assets/scss/common/_global.scss (--academy-text-color-black,
		// --academy-dark-gray-color, --academy-secondary-gray-color,
		// --academy-background-gray-color). These aren't Brand & Style fields — adding
		// six more color pickers for a "core surfaces only" pass was judged not worth
		// the settings-UI weight — but the shell (drawer headings, meta text, page
		// canvas) uses them, so they need *some* legible dark value.
		$dark_text_color_black = '#f5f7fa';
		$dark_secondary_gray_color = '#a9b0bc';
		$dark_gray_color_muted = '#7c8594';
		$dark_background_gray_color = '#0e131b';

		// Customize → Learn Page → Curriculum width, for the classic player's
		// curriculum drawer (the block learn page sets its own on the wrapper).
		$learn_sidebar_width = min( 520, max( 260, absint( Helper::get_settings( 'learn_page_sidebar_width', 340 ) ) ) );

		// Every interpolated value above is sanitize_hex_color()-validated with a
		// safe fallback; the rest is a static literal.
		academy_print_inline_style( 'academy-global-colors', "
                :root {
                    --academy-primary-color: $primary_color;
                    --academy-secondary-color: $secondary_color;
                    --academy-text-color: $text_color;
                    --academy-border-color: $border_color;
                    --academy-gray-color: $gray_color;
                    --academy-surface-color: $surface_color;
                    --academy-learn-sidebar-width: {$learn_sidebar_width}px;
                }
                .academy-lessons[data-academy-theme=\"dark\"]:not([data-academy-user-theme=\"light\"]),
                .academy-lessons[data-academy-user-theme=\"dark\"],
                .academy-course-curriculum-wrapper[data-academy-theme=\"dark\"]:not([data-academy-user-theme=\"light\"]),
                .academy-course-curriculum-wrapper[data-academy-user-theme=\"dark\"],
                body[data-academy-theme=\"dark\"]:not([data-academy-user-theme=\"light\"]),
                body[data-academy-user-theme=\"dark\"] {
                    --academy-primary-color: $dark_primary_color;
                    --academy-secondary-color: $dark_secondary_color;
                    --academy-text-color: $dark_text_color;
                    --academy-border-color: $dark_border_color;
                    --academy-gray-color: $dark_gray_color;
                    --academy-surface-color: $dark_surface_color;
                    --academy-text-color-black: $dark_text_color_black;
                    --academy-secondary-gray-color: $dark_secondary_gray_color;
                    --academy-dark-gray-color: $dark_gray_color_muted;
                    --academy-background-gray-color: $dark_background_gray_color;
                    /*
                     * The light-mode shadow color (near-black at low opacity)
                     * all but vanishes against an already near-black dark
                     * surface. Pure black at higher opacity keeps it visible —
                     * it still reads as a darkening vignette against the dark
                     * palette's surfaces, it just needs more
                     * contrast to do it than on a white background.
                     */
                    --academy-drawer-shadow-color: rgba(0, 0, 0, 0.55);
                    --academy-shadow-soft: none;
                    --academy-shadow-hard: none;
                    --academy-shadow-overlay: 0 8px 24px -8px rgba(0, 0, 0, 0.6);
                    --academy-success-color: #34d399;
                    --academy-danger-color: #f87171;
                    --academy-warning-color: #fbbf24;
                    --academy-heading-color: var(--academy-text-color-black);
                    --academy-description-color: var(--academy-secondary-gray-color);
                    --academy-icon-inactive-color: var(--academy-dark-gray-color);
                    --academy-accent-color: var(--academy-primary-color);
                    --academy-primary-light-color: var(--academy-secondary-color);
                    --academy-divider-color: var(--academy-border-color);
                    --academy-placeholder-background: var(--academy-gray-color);
                    --academy-body-background-color: var(--academy-background-gray-color);
                }
                /*
                 * <body> itself was never given a background (only the CSS
                 * variables above, which the wrap/content elements consume),
                 * so any part of the viewport taller than the wrap fell back
                 * to the theme's own (usually white) body background instead
                 * of Academy's page canvas color — a transparent <html> makes
                 * the UA paint the viewport canvas from <body>'s background
                 * per spec, so setting it here closes that gap. Reads the
                 * variable rather than a light/dark literal so it stays in
                 * sync with whichever palette is active (the dark override
                 * above already redefines it when dark mode is on) — one
                 * rule instead of duplicating the light/dark selector split.
                 * Scoped to the course-single body class (present on both the
                 * React and PHP curriculum render paths) so no other
                 * frontend page's background is touched.
                 */
                body.single-academy_courses {
                    background-color: var(--academy-background-gray-color);
                }
		" );

		if ( ! is_admin() ) {
			$this->print_theme_font_sizes();
		}

		// Backend (wp-admin) dark mode — gated to Academy's own admin screens only, so
		// the #wpcontent/#wpbody-content override below never bleeds into other
		// plugins' admin pages. Scoped to <html> (not <body> or #academywrap):
		// #academywrap is a DESCENDANT of #wpcontent/#wpbody-content, not an ancestor,
		// so a selector on #academywrap can't restyle its own parents — and <body>
		// doesn't exist yet when this runs (admin_head fires inside <head>), so the
		// bootstrap script below targets document.documentElement (<html>, available
		// immediately) to avoid a flash of light mode on every page load. See
		// openspec/changes/backend-dashboard-dark-mode/design.md decision 2.
		if ( is_admin() && Helper::is_academy_admin_page() ) {
			// All interpolations are sanitize_hex_color()-validated above.
			academy_print_inline_style( 'academy-admin-dark-mode', "
                    html[data-academy-theme=\"dark\"],
                    html[data-academy-user-theme=\"dark\"] {
                        --academy-primary-color: $dark_primary_color;
                        --academy-secondary-color: $dark_secondary_color;
                        --academy-text-color: $dark_text_color;
                        --academy-border-color: $dark_border_color;
                        --academy-gray-color: $dark_gray_color;
                        --academy-surface-color: $dark_surface_color;
                        --academy-text-color-black: $dark_text_color_black;
                        --academy-secondary-gray-color: $dark_secondary_gray_color;
                        --academy-dark-gray-color: $dark_gray_color_muted;
                        --academy-background-gray-color: $dark_background_gray_color;
                        --academy-shadow-soft: 0 1px 2px 0 rgba(0, 0, 0, 0.4);
                        --academy-shadow-hard: 0 4px 8px 0 rgba(0, 0, 0, 0.45);
                        --academy-success-color: #34d399;
                        --academy-danger-color: #f87171;
                        --academy-warning-color: #fbbf24;
                        --academy-heading-color: var(--academy-text-color-black);
                        --academy-description-color: var(--academy-secondary-gray-color);
                        --academy-icon-inactive-color: var(--academy-dark-gray-color);
                        --academy-accent-color: var(--academy-primary-color);
                        --academy-primary-light-color: var(--academy-secondary-color);
                        --academy-divider-color: var(--academy-border-color);
                        --academy-placeholder-background: var(--academy-gray-color);
                        --academy-body-background-color: var(--academy-background-gray-color);
                    }
                    html[data-academy-theme=\"dark\"] #academywrap input[type=\"checkbox\"],
                    html[data-academy-user-theme=\"dark\"] #academywrap input[type=\"checkbox\"],
                    html[data-academy-theme=\"dark\"] #academywrap input[type=\"radio\"],
                    html[data-academy-user-theme=\"dark\"] #academywrap input[type=\"radio\"] {
                        background-color: var(--academy-gray-color);
                        border-color: var(--academy-dark-gray-color);
                    }
                    html[data-academy-theme=\"dark\"] #wpcontent,
                    html[data-academy-user-theme=\"dark\"] #wpcontent,
                    html[data-academy-theme=\"dark\"] #wpbody-content,
                    html[data-academy-user-theme=\"dark\"] #wpbody-content {
                        background: var(--academy-background-gray-color);
                        color: var(--academy-text-color);
                    }
			" );
			$theme_script = "( function () {
				try {
					if ( 'dark' === window.localStorage.getItem( 'academy_backend_theme' ) ) {
						document.documentElement.setAttribute( 'data-academy-user-theme', 'dark' );
					}
				} catch ( e ) {}
			} )();";
			wp_print_inline_script_tag( $theme_script );
		}//end if
	}

	/**
	 * Map Academy's type scale (--academy-fs-*) onto the font-size presets a
	 * block theme -- or the site owner in Global Styles -- defines, so the
	 * theme controls Academy's text sizes. Only presets from the `theme` /
	 * `custom` origins count: WordPress core's own defaults are skipped, and
	 * any size the theme does not define keeps Academy's default from
	 * _global.scss.
	 *
	 * Block themes only: there the `medium` preset is the body text size.
	 * Classic themes that ship a theme.json (Astra copies core's 13/20/36/42px)
	 * mean their presets for editor content, not base text, so mapping them
	 * would blow Academy's text up to 20px. A classic theme sets the
	 * --academy-fs-* variables in its own CSS instead.
	 *
	 * @return void
	 */
	private function print_theme_font_sizes() {
		if ( ! function_exists( 'wp_get_global_settings' ) || ! Helper::is_fse_theme() ) {
			return;
		}

		$sizes = wp_get_global_settings( array( 'typography', 'fontSizes' ) );
		$slugs = array();
		foreach ( array( 'theme', 'custom' ) as $origin ) {
			if ( empty( $sizes[ $origin ] ) || ! is_array( $sizes[ $origin ] ) ) {
				continue;
			}
			foreach ( $sizes[ $origin ] as $size ) {
				if ( ! empty( $size['slug'] ) ) {
					$slugs[ $size['slug'] ] = true;
				}
			}
		}

		// Academy token => theme preset slugs, first match wins.
		$map = array(
			'xs'  => array( 'x-small', 'small' ),
			'sm'  => array( 'small' ),
			'md'  => array( 'medium' ),
			'lg'  => array( 'large' ),
			'xl'  => array( 'x-large' ),
			'2xl' => array( 'xx-large' ),
		);

		$declarations = '';
		foreach ( $map as $token => $candidates ) {
			foreach ( $candidates as $slug ) {
				if ( isset( $slugs[ $slug ] ) ) {
					$declarations .= sprintf( '--academy-fs-%s:var(--wp--preset--font-size--%s);', $token, $slug );
					break;
				}
			}
		}

		if ( '' !== $declarations ) {
			// Built only from the fixed token/slug map above.
			academy_print_inline_style( 'academy-theme-font-sizes', ':root{' . $declarations . '}' );
		}
	}
}

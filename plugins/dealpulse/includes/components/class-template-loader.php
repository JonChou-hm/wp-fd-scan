<?php
/**
 * Loads storefront component templates from DealPulse or add-on plugin folders.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Template loader for component partials.
 */
class WPEXT_Dealpulse_Template_Loader {

	/**
	 * Render a component template.
	 *
	 * @param string               $slug     Template slug (e.g. bar, timer).
	 * @param array<string, mixed> $args     Variables passed to the template.
	 * @param string               $variant  Template variant: lite, or an add-on variant.
	 * @return void
	 */
	public static function render( $slug, $args = array(), $variant = 'lite' ) {
		/**
		 * Filter template args before rendering.
		 *
		 * @param array<string, mixed> $args    Template vars.
		 * @param string               $slug    Template slug.
		 * @param string               $variant Template variant.
		 */
		$args = apply_filters( 'wpext_dealpulse_template_vars', $args, $slug, $variant );

		/**
		 * Filter template args for a specific template.
		 *
		 * @param array<string, mixed> $args    Template vars.
		 * @param string               $variant Template variant.
		 */
		$args = apply_filters( "wpext_dealpulse_template_vars_{$slug}", $args, $variant );

		/**
		 * Allow full template override before rendering.
		 * Return a non-empty string to skip the template file and output this instead.
		 *
		 * @param string               $override Override content (empty = use template).
		 * @param array<string, mixed> $args     Template vars.
		 * @param string               $variant  Template variant.
		 */
		$override = apply_filters( "wpext_dealpulse_before_template_{$slug}", '', $args, $variant );
		if ( '' !== $override ) {
			echo wp_kses( (string) $override, self::get_allowed_html( $slug ) );
			return;
		}

		$path = self::locate( $slug, $variant );
		if ( ! $path ) {
			return;
		}

		$output = self::include_template( $path, is_array( $args ) ? $args : array() );

		/**
		 * Filter the rendered template output.
		 *
		 * @param string               $output  Rendered HTML.
		 * @param array<string, mixed> $args    Template vars.
		 * @param string               $variant Template variant.
		 */
		$output = apply_filters( "wpext_dealpulse_after_template_{$slug}", $output, $args, $variant );

		echo wp_kses( (string) $output, self::get_allowed_html( $slug ) );
	}

	/**
	 * Allowed HTML for rendered component templates.
	 *
	 * Based on the core `post` context (which already permits `class`, `id`,
	 * `style`, `role`, `aria-*` and `data-*` on every tag) so component markup,
	 * countdown data attributes and inline CSS custom properties survive.
	 *
	 * @param string $slug Template slug.
	 * @return array<string, array<string, bool>>
	 */
	public static function get_allowed_html( $slug = '' ) {
		static $base = null;
		if ( null === $base ) {
			$base = wp_kses_allowed_html( 'post' );
		}

		/**
		 * Filter the HTML allowed in rendered component templates.
		 *
		 * @param array<string, array<string, bool>> $allowed Allowed tags and attributes.
		 * @param string                             $slug    Template slug.
		 */
		return (array) apply_filters( 'wpext_dealpulse_template_allowed_html', $base, $slug );
	}

	/**
	 * Include a template file in an isolated scope and return its output.
	 *
	 * Templates should read their data from `$args['key']`. For backward
	 * compatibility with templates (and theme or add-on overrides) written against
	 * older template versions, each arg whose key is a valid,
	 * non-reserved PHP variable name is also exposed as a local variable.
	 * Each variable is assigned explicitly after validation: keys
	 * that are not plain identifiers, or that would clobber the loader's own
	 * variables (`$args`, `$this`, template path), are skipped.
	 *
	 * @param string               $wpext_dealpulse_template_path Absolute template path.
	 * @param array<string, mixed> $args                          Template args.
	 * @return string
	 */
	private static function include_template( $wpext_dealpulse_template_path, $args ) {
		$wpext_dealpulse_reserved = array( 'this', 'args', 'GLOBALS', 'wpext_dealpulse_template_path', 'wpext_dealpulse_reserved', 'wpext_dealpulse_key', 'wpext_dealpulse_value' );

		foreach ( $args as $wpext_dealpulse_key => $wpext_dealpulse_value ) {
			if (
				! is_string( $wpext_dealpulse_key )
				|| ! preg_match( '/^[a-zA-Z_][a-zA-Z0-9_]*$/', $wpext_dealpulse_key )
				|| in_array( $wpext_dealpulse_key, $wpext_dealpulse_reserved, true )
				|| 0 === strpos( $wpext_dealpulse_key, '_' )
			) {
				continue;
			}
			${$wpext_dealpulse_key} = $wpext_dealpulse_value;
		}
		unset( $wpext_dealpulse_key, $wpext_dealpulse_value, $wpext_dealpulse_reserved );

		ob_start();
		include $wpext_dealpulse_template_path;

		return (string) ob_get_clean();
	}

	/**
	 * Get template HTML as string.
	 *
	 * @param string               $slug    Template slug.
	 * @param array<string, mixed> $args    Template args.
	 * @param string               $variant Template variant.
	 * @return string
	 */
	public static function get_html( $slug, $args = array(), $variant = 'lite' ) {
		ob_start();
		self::render( $slug, $args, $variant );
		return (string) ob_get_clean();
	}

	/**
	 * Locate template file.
	 *
	 * @param string $slug    Template slug.
	 * @param string $variant Template variant.
	 * @return string
	 */
	public static function locate( $slug, $variant = 'lite' ) {
		$slug = sanitize_key( $slug );

		/**
		 * Filter template path before default lookup.
		 *
		 * @param string $path    Empty or absolute path.
		 * @param string $slug    Template slug.
		 * @param string $variant Template variant.
		 */
		$filtered = apply_filters( 'wpext_dealpulse_locate_template', '', $slug, $variant );
		if ( $filtered && file_exists( $filtered ) ) {
			return $filtered;
		}

		/**
		 * Filter the plugin folder that holds templates for a variant.
		 *
		 * Add-ons return their own folder for their variant.
		 *
		 * @param string $base    Absolute plugin path with trailing slash.
		 * @param string $variant Template variant.
		 * @param string $slug    Template slug.
		 */
		$base = (string) apply_filters( 'wpext_dealpulse_template_base_path', WPEXT_DEALPULSE_PATH, $variant, $slug );

		$candidate = $base . 'templates/components/' . $slug . '.php';
		if ( file_exists( $candidate ) ) {
			return $candidate;
		}

		return '';
	}
}

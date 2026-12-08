<?php
/**
 * Storage for critical CSS generated per theme template.
 *
 * @package Seooptimierung\Toolkit
 */

declare(strict_types=1);

namespace Seooptimierung\Toolkit\Support;

/**
 * Critical CSS depends on the template WordPress loads for a page (a theme
 * file like single.php or page-templates/landing.php, or a block template),
 * not on the URL or the post type: two pages of the same type can use
 * different templates. So every entry is stored under a template key and
 * remembers the theme version it was generated for — after a theme update
 * the entry counts as outdated and is no longer used until it is generated
 * again.
 *
 * One option, not autoloaded (it is read once per front-end page view only
 * when the feature is in use):
 * array( 'templates' => array( key => entry ), 'force' => "selectors" ).
 */
final class CriticalCssStore {

	/**
	 * Option key.
	 */
	public const OPTION = 'seo_wp_critical_css';

	/**
	 * Largest critical CSS accepted per template, in bytes. Critical CSS is
	 * meant to be small; anything above this is a sign the extraction
	 * caught far more than the first screen.
	 */
	public const MAX_BYTES = 150000;

	/**
	 * Most entries kept.
	 */
	private const MAX_TEMPLATES = 60;

	/**
	 * The whole stored structure.
	 *
	 * @return array{templates:array<string,array<string,mixed>>,force:string}
	 */
	public static function all(): array {
		$data = get_option( self::OPTION, array() );
		$data = is_array( $data ) ? $data : array();

		return array(
			'templates' => isset( $data['templates'] ) && is_array( $data['templates'] ) ? $data['templates'] : array(),
			'force'     => isset( $data['force'] ) ? (string) $data['force'] : '',
		);
	}

	/**
	 * Writes the whole structure.
	 *
	 * @param array{templates:array<string,array<string,mixed>>,force:string} $data Structure to store.
	 */
	private static function write( array $data ): void {
		update_option( self::OPTION, $data, false );
	}

	/**
	 * Cleans a template key: letters, digits and _ . / : - only, at most
	 * 190 characters. Returns '' for anything that isn't a usable key.
	 *
	 * @param string $key Raw key.
	 */
	public static function clean_key( string $key ): string {
		$key = (string) preg_replace( '#[^A-Za-z0-9_./:\-]#', '', $key );
		$key = substr( $key, 0, 190 );

		return false !== strpos( $key, '..' ) ? '' : $key;
	}

	/**
	 * Cleans generated CSS for storage: no HTML end tag for style, no NUL
	 * bytes, trimmed. Returns '' when it is empty or larger than MAX_BYTES.
	 *
	 * @param string $css Raw CSS.
	 */
	public static function clean_css( string $css ): string {
		$css = str_replace( "\0", '', $css );
		$css = (string) preg_replace( '#</style#i', '<\/style', $css );
		$css = trim( $css );

		return strlen( $css ) > self::MAX_BYTES ? '' : $css;
	}

	/**
	 * Cleans the list of always-included selectors: one per line, without
	 * braces, semicolons or "<", at most 100 lines. The list is only ever
	 * used by the generator script to look elements up, never printed into
	 * a page.
	 *
	 * @param string $raw Raw textarea content.
	 */
	public static function clean_force( string $raw ): string {
		$lines = array();
		foreach ( preg_split( '/\R/', $raw ) as $line ) {
			$line = trim( (string) preg_replace( '/[{}<;]/', '', (string) $line ) );
			if ( '' !== $line ) {
				$lines[] = substr( $line, 0, 200 );
			}
		}

		return implode( "\n", array_slice( array_unique( $lines ), 0, 100 ) );
	}

	/**
	 * Stores the CSS generated for one template.
	 *
	 * @param string $key   Template key (already cleaned).
	 * @param string $css   CSS (already cleaned).
	 * @param string $url   The page it was generated from.
	 * @param string $theme Theme signature at generation time.
	 * @param int    $time  Unix time.
	 */
	public static function save( string $key, string $css, string $url, string $theme, int $time ): void {
		$data                      = self::all();
		$data['templates'][ $key ] = array(
			'css'     => $css,
			'url'     => $url,
			'theme'   => $theme,
			'time'    => $time,
			'enabled' => true,
		);

		if ( count( $data['templates'] ) > self::MAX_TEMPLATES ) {
			$data['templates'] = array_slice( $data['templates'], -self::MAX_TEMPLATES, null, true );
		}

		self::write( $data );
	}

	/**
	 * Removes one template's entry.
	 *
	 * @param string $key Template key.
	 */
	public static function delete( string $key ): void {
		$data = self::all();
		unset( $data['templates'][ $key ] );
		self::write( $data );
	}

	/**
	 * Switches one template's entry on or off without deleting it.
	 *
	 * @param string $key     Template key.
	 * @param bool   $enabled New state.
	 */
	public static function set_enabled( string $key, bool $enabled ): void {
		$data = self::all();
		if ( isset( $data['templates'][ $key ] ) ) {
			$data['templates'][ $key ]['enabled'] = $enabled;
			self::write( $data );
		}
	}

	/**
	 * Stores the list of always-included selectors.
	 *
	 * @param string $force Cleaned selector list.
	 */
	public static function save_force( string $force ): void {
		$data          = self::all();
		$data['force'] = $force;
		self::write( $data );
	}

	/**
	 * The CSS to use for a template right now: '' when there is none, it is
	 * switched off, or it was generated for another theme version.
	 *
	 * @param array<string,mixed> $templates Stored entries.
	 * @param string              $key       Template key of the current page.
	 * @param string              $theme     Current theme signature.
	 */
	public static function usable_css( array $templates, string $key, string $theme ): string {
		if ( '' === $key || ! isset( $templates[ $key ] ) || ! is_array( $templates[ $key ] ) ) {
			return '';
		}

		$entry = $templates[ $key ];
		if ( empty( $entry['enabled'] ) || ( $entry['theme'] ?? '' ) !== $theme ) {
			return '';
		}

		return isset( $entry['css'] ) ? (string) $entry['css'] : '';
	}

	/**
	 * The theme signature: active theme (and parent) with their versions.
	 * Changes whenever either theme is switched or updated.
	 */
	public static function theme_signature(): string {
		$theme     = wp_get_theme();
		$signature = $theme->get_stylesheet() . '@' . (string) $theme->get( 'Version' );

		$parent = $theme->parent();
		if ( $parent ) {
			$signature .= '|' . $parent->get_stylesheet() . '@' . (string) $parent->get( 'Version' );
		}

		return $signature;
	}

	/**
	 * Builds the template key for a resolved template.
	 *
	 * @param string $block_template_id Block template id ($_wp_current_template_id), '' for a classic theme.
	 * @param string $file              Absolute path of the template file.
	 * @param string $child_dir         Active (child) theme directory (get_stylesheet_directory()).
	 * @param string $parent_dir        Parent theme directory (get_template_directory()).
	 * @param string $plugin_relative   plugin_basename() of the file: its path relative to the plugins folder when it lies inside it.
	 */
	public static function template_key( string $block_template_id, string $file, string $child_dir, string $parent_dir, string $plugin_relative ): string {
		if ( '' !== $block_template_id ) {
			return self::clean_key( 'block:' . $block_template_id );
		}

		$file = str_replace( '\\', '/', $file );
		if ( '' === $file ) {
			return '';
		}

		foreach ( array(
			'theme'  => $child_dir,
			'parent' => $parent_dir,
		) as $prefix => $dir ) {
			$dir = rtrim( str_replace( '\\', '/', $dir ), '/' ) . '/';
			if ( '/' !== $dir && 0 === strpos( $file, $dir ) ) {
				return self::clean_key( $prefix . ':' . substr( $file, strlen( $dir ) ) );
			}
		}

		// plugin_basename() returns the full path (without its leading slash)
		// for a file outside the plugins folder.
		$plugin_relative = ltrim( str_replace( '\\', '/', $plugin_relative ), '/' );
		if ( '' !== $plugin_relative && ltrim( $file, '/' ) !== $plugin_relative ) {
			return self::clean_key( 'plugin:' . $plugin_relative );
		}

		return self::clean_key( 'other:' . basename( $file ) );
	}
}

<?php
/**
 * Lazybee Design System — PHP icon helper
 *
 * Plain PHP, no framework or WordPress dependency. Intended to be
 * vendored together with the src/icons/ directory (see the WordPress
 * adapter for the vendoring approach).
 *
 * Usage:
 *   echo lazybee_icon( 'close' );                                  // decorative
 *   echo lazybee_icon( 'placeholder:outline:star', [
 *       'size'  => 'lg',                // sm | md (default) | lg | xl
 *       'class' => 'my-extra-class',
 *       'label' => 'Favorite',          // informative icon (role="img")
 *   ] );
 *
 * Unknown references return an empty string and raise a notice — never fatal.
 *
 * Icons may live in several directories: lazybee_icons_add_path() registers
 * additional ones, searched in registration order. A product that vendors the
 * system once needs none of that and keeps working unchanged.
 */

/*
 * Being included is the only use of this file. Called as a script of its
 * own it does nothing: inside WordPress ABSPATH is defined by then, anywhere
 * else the file is never the script the request asked for.
 */
if ( ! defined( 'ABSPATH' ) ) {
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Compared with this file's own path, never output or stored.
	if ( isset( $_SERVER['SCRIPT_FILENAME'] ) && realpath( (string) $_SERVER['SCRIPT_FILENAME'] ) === __FILE__ ) {
		exit;
	}
}

if ( ! function_exists( 'lazybee_notice' ) ) {
	/**
	 * Raise a notice about a wrong call, without ever being fatal.
	 *
	 * Inside WordPress this goes through wp_trigger_error(), which escapes
	 * the message and stays silent unless WP_DEBUG is on. Elsewhere it is a
	 * plain E_USER_NOTICE with the message escaped here, because a host may
	 * print notices into a page.
	 *
	 * @param string $function Name of the helper that was called, without "()".
	 * @param string $message  What was wrong.
	 * @return void
	 */
	function lazybee_notice( $function, $message ) {

		if ( function_exists( 'wp_trigger_error' ) ) {
			wp_trigger_error( (string) $function, (string) $message );
			return;
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.PHP.DevelopmentFunctions.error_log_trigger_error -- Escaped with htmlspecialchars(); the helper runs without WordPress too.
		trigger_error( htmlspecialchars( $function . '(): ' . $message, ENT_QUOTES, 'UTF-8' ), E_USER_NOTICE );
	}
}

if ( ! defined( 'LAZYBEE_ICONS_DIR' ) ) {
	define( 'LAZYBEE_ICONS_DIR', dirname( __DIR__ ) . '/icons' );
}

if ( ! function_exists( 'lazybee_icons_add_path' ) ) {
	/**
	 * Register an additional icon directory.
	 *
	 * A product that vendors the system several times, such as a plugin
	 * family, loads this helper once, from the first copy. Each consumer
	 * registers its own directory here, so its icons are found and it needs to
	 * carry only the icons it references.
	 *
	 * Directories are searched in registration order, first match wins, so the
	 * primary consumer stays authoritative for any icon it also carries.
	 *
	 * @param string $dir Absolute path to a directory holding icons.json.
	 * @return void
	 */
	function lazybee_icons_add_path( $dir ) {

		$dir = rtrim( (string) $dir, '/\\' );

		if ( '' === $dir ) {
			return;
		}

		$paths =& lazybee_icons_paths_ref();

		if ( in_array( $dir, $paths, true ) ) {
			return;
		}

		$paths[] = $dir;

		// A path registered after the first icon was rendered still has to
		// count; the merged registry is rebuilt on next use.
		lazybee_icon_registry( true );
	}
}

if ( ! function_exists( 'lazybee_icons_paths_ref' ) ) {
	/**
	 * The registered directories, by reference so callers can append.
	 *
	 * LAZYBEE_ICONS_DIR remains the first entry, so a consumer that defines only
	 * the constant - every consumer written before this function - keeps
	 * behaving exactly as it did.
	 *
	 * @return array<int,string>
	 */
	function &lazybee_icons_paths_ref() {
		static $paths = null;

		if ( null === $paths ) {
			$paths = array( rtrim( LAZYBEE_ICONS_DIR, '/\\' ) );
		}

		return $paths;
	}
}

if ( ! function_exists( 'lazybee_icons_paths' ) ) {
	/**
	 * The registered icon directories, in search order.
	 *
	 * @return array<int,string>
	 */
	function lazybee_icons_paths() {
		$paths = lazybee_icons_paths_ref();
		return $paths;
	}
}

if ( ! function_exists( 'lazybee_icon_registry' ) ) {
	/**
	 * Load and cache the icon registry (icons.json).
	 *
	 * @return array{aliases: array<string,string>, byId: array<string,array>}|null
	 */
	function lazybee_icon_registry( $reset = false ) {
		static $registry = null;
		static $loaded   = false;

		if ( $reset ) {
			$registry = null;
			$loaded   = false;
			return null;
		}

		if ( $loaded ) {
			return $registry;
		}
		$loaded = true;

		$aliases = array();
		$by_id   = array();
		$read_count = 0;

		foreach ( lazybee_icons_paths() as $dir ) {

			$file = $dir . '/icons.json';

			if ( ! is_readable( $file ) ) {
				continue;
			}

			$data = json_decode( (string) file_get_contents( $file ), true );

			if ( ! is_array( $data ) || ! isset( $data['icons'], $data['aliases'] ) ) {
				lazybee_notice( 'lazybee_icon', 'registry is invalid: ' . $file );
				continue;
			}

			$read_count++;

			// First registration wins, so the primary consumer stays
			// authoritative for anything it also carries.
			$aliases += (array) $data['aliases'];

			foreach ( $data['icons'] as $icon ) {
				if ( isset( $by_id[ $icon['id'] ] ) ) {
					continue;
				}
				// Remember where this entry came from: with several directories
				// the relative `file` path alone no longer says which one.
				$icon['__dir']        = $dir;
				$by_id[ $icon['id'] ] = $icon;
			}
		}

		if ( 0 === $read_count ) {
			lazybee_notice( 'lazybee_icon', 'no readable registry in ' . implode( ', ', lazybee_icons_paths() ) );
			return null;
		}

		$registry = array(
			'aliases' => $aliases,
			'byId'    => $by_id,
		);
		return $registry;
	}
}

if ( ! function_exists( 'lazybee_icon' ) ) {
	/**
	 * Render a system icon as inline SVG markup.
	 *
	 * @param string $ref  System alias ("close") or full ID ("placeholder:outline:cross").
	 * @param array  $args { size?: 'sm'|'md'|'lg'|'xl', class?: string, label?: string,
	 *                       attrs?: array<string,string|bool> } - attrs land on the
	 *                       <svg> root; true renders the attribute bare (hidden).
	 * @return string SVG markup, or '' when the icon is unknown.
	 */
	function lazybee_icon( $ref, array $args = array() ) {
		static $file_cache = array();

		$registry = lazybee_icon_registry();
		if ( null === $registry ) {
			return '';
		}

		$id    = isset( $registry['aliases'][ $ref ] ) ? $registry['aliases'][ $ref ] : $ref;
		$entry = isset( $registry['byId'][ $id ] ) ? $registry['byId'][ $id ] : null;
		if ( null === $entry ) {
			lazybee_notice( 'lazybee_icon', 'unknown icon reference: ' . $ref );
			return '';
		}

		$dir      = isset( $entry['__dir'] ) ? $entry['__dir'] : rtrim( LAZYBEE_ICONS_DIR, '/\\' );
		$cache_key = $dir . '/' . $entry['file'];

		if ( ! isset( $file_cache[ $cache_key ] ) ) {
			if ( ! is_readable( $cache_key ) ) {
				lazybee_notice( 'lazybee_icon', 'file not readable: ' . $cache_key );
				return '';
			}
			$file_cache[ $cache_key ] = (string) file_get_contents( $cache_key );
		}
		$source = $file_cache[ $cache_key ];

		if ( ! preg_match( '/<svg\b([^>]*)>([\s\S]*)<\/svg>/', $source, $match ) ) {
			lazybee_notice( 'lazybee_icon', 'invalid SVG file for: ' . $id );
			return '';
		}
		$root_attrs = trim( preg_replace( '/\s+xmlns="[^"]*"/', '', $match[1] ) );
		$body       = trim( $match[2] );

		$class = 'lbee-icon';
		if ( isset( $args['size'] ) && in_array( $args['size'], array( 'sm', 'lg', 'xl' ), true ) ) {
			$class .= ' lbee-icon--' . $args['size'];
		}
		if ( ! empty( $args['class'] ) ) {
			$class .= ' ' . $args['class'];
		}

		$aria = empty( $args['label'] )
			? 'aria-hidden="true"'
			: 'role="img" aria-label="' . htmlspecialchars( (string) $args['label'], ENT_QUOTES ) . '"';

		/*
		 * Extra attributes on the <svg> root. Some components address their
		 * icons directly - the theme toggle swaps two of them by the value of
		 * data-lbee-theme-icon, one starting hidden - and without a passthrough
		 * the only way to render those was to hand-write the SVG, which drops
		 * the icon out of the registry: no alias resolution, no single source
		 * for the path, and nothing for the release-time icon prune to see.
		 *
		 * A boolean true renders the attribute bare (hidden), matching how
		 * HTML boolean attributes work.
		 *
		 * Two restrictions on the name, not one:
		 *
		 * 1. It must be a legal attribute name, so a caller cannot close the
		 *    tag and inject markup.
		 * 2. Event handlers (on*) and link targets (href, xlink:href) are
		 *    refused outright. Escaping the *value* stops markup injection but
		 *    not behaviour: onclick="…" renders a working handler, and
		 *    xlink:href="javascript:…" is a long-standing SVG vector - note
		 *    that the name pattern has to allow ":" for legitimate namespaced
		 *    attributes, so it cannot exclude that one on its own. Neither is
		 *    meaningful on an icon's root element, so refusing them costs
		 *    nothing and keeps a caller from turning an icon into script.
		 *
		 * Attributes the helper sets itself (class, role, aria-hidden,
		 * aria-label) cannot be overridden: $extra is appended after them and
		 * HTML takes the first occurrence of a duplicate attribute. Pass
		 * `class` or `label` instead.
		 */
		$extra = '';

		if ( ! empty( $args['attrs'] ) && is_array( $args['attrs'] ) ) {
			foreach ( $args['attrs'] as $name => $value ) {

				$name = (string) $name;

				if ( ! preg_match( '/^[a-zA-Z][a-zA-Z0-9:_.-]*$/', $name ) ) {
					continue;
				}

				$lower = strtolower( $name );

				if ( 0 === strpos( $lower, 'on' ) || 'href' === $lower || 'xlink:href' === $lower ) {
					lazybee_notice(
						'lazybee_icon',
						'refusing attribute "' . $name . '"'
					);
					continue;
				}

				if ( false === $value || null === $value ) {
					continue;
				}

				$extra .= true === $value
					? ' ' . $name
					: ' ' . $name . '="' . htmlspecialchars( (string) $value, ENT_QUOTES ) . '"';
			}
		}

		return '<svg class="' . htmlspecialchars( $class, ENT_QUOTES ) . '" '
			. $root_attrs . ' ' . $aria . $extra . '>' . $body . '</svg>';
	}
}

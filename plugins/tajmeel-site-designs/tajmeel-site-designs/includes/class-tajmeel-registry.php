<?php
/**
 * Design packs: reads and checks data-only design folders (design.json schema 1).
 *
 * A pack never runs code. Every file it names must stay inside its own folder, and every value
 * that reaches CSS is checked here, so the front end can print it safely.
 *
 * @package Tajmeel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registry of design packs.
 */
class Tajmeel_Registry {

	/** Highest pack engine this plugin understands (design.json "requires"). */
	const ENGINE = '1.1';

	/** Picture slots for a normal website (Taleb, 25 Nov 2026). Other slot names in a pack are ignored. */
	const SLOTS = array( 'hero', 'home', 'about', 'services', 'shop', 'blog', 'contact' );

	/** Style kit tokens a pack may set (each becomes --bt-s-<token>). Unknown tokens are dropped. */
	const STYLE_TOKENS = array(
		'card-bg',
		'card-border',
		'card-frame',
		'card-radius',
		'card-clip',
		'card-shadow',
		'card-pad',
		'card-head',
		'card-head-size',
		'btn-bg',
		'btn-color',
		'btn-border',
		'btn-frame',
		'btn-radius',
		'btn-clip',
		'btn-shadow',
		'btn-pad',
		'btn-font',
		'btn-case',
		'btn-track',
		'btn-weight',
		'btn-icon',
		'h-font',
		'h-case',
		'h-track',
		'h-weight',
		'h-color',
		'h-ornament',
		'h-align',
		'h-frame',
		'h-bg',
		'h-pad',
		'input-bg',
		'input-border',
		'input-radius',
		'input-shadow',
		'panel-bg',
		'panel-border',
		'panel-frame',
		'panel-radius',
		'panel-shadow',
		'img-radius',
		'img-clip',
		'img-border',
		'img-frame',
		'img-filter',
		'tab-radius',
		'tab-border',
		'chip-radius',
		'icon-size',
		'icon-filter',
		'link-decoration',
		'rule',
		'section-bg',
		'hero',
		'hero-frame',
		'hero-overlay',
		'hero-title-font',
		'hero-title-case',
		'hero-title-size',
	);

	/** File types allowed for art and pictures. */
	const IMAGE_TYPES = array( 'svg', 'webp', 'png', 'jpg', 'jpeg' );

	/** Largest design.json read (bytes). */
	const MAX_JSON = 262144;

	/** Largest design.css read (bytes). */
	const MAX_CSS = 524288;

	/**
	 * Loaded packs, by slug.
	 *
	 * @var array|null
	 */
	private static $packs = null;

	/**
	 * Folders handed in during this build.
	 *
	 * @var string[]
	 */
	private $dirs = array();

	/**
	 * Add a pack folder (called by this plugin and by add-ons on the tajmeel_register_design_packs action).
	 *
	 * @param string $dir Folder that holds design.json.
	 */
	public function add( $dir ) {
		$this->dirs[] = (string) $dir;
	}

	/**
	 * All usable packs, by slug.
	 *
	 * @return array
	 */
	public static function packs() {
		if ( null !== self::$packs ) {
			return self::$packs;
		}
		$registry = new self();
		foreach ( (array) glob( TAJMEEL_DIR . 'designs/*/design.json' ) as $file ) {
			$registry->add( dirname( $file ) );
		}
		/**
		 * Add-ons register their own pack folders here: $registry->add( __DIR__ . '/designs/<slug>' ).
		 * Folders must be inside the plugins or must-use plugins folder.
		 */
		do_action( 'tajmeel_register_design_packs', $registry );
		$packs = array();
		foreach ( $registry->dirs as $dir ) {
			$pack = self::load( $dir );
			if ( $pack && ! isset( $packs[ $pack['slug'] ] ) ) {
				$packs[ $pack['slug'] ] = $pack;
			}
		}
		self::$packs = $packs;
		return $packs;
	}

	/**
	 * One pack by slug.
	 *
	 * @param string $slug Slug.
	 * @return array|null
	 */
	public static function get( $slug ) {
		$all = self::packs();
		return isset( $all[ $slug ] ) ? $all[ $slug ] : null;
	}

	/** Forget the loaded packs (tests). */
	public static function flush() {
		self::$packs = null;
	}

	/**
	 * Whether a folder may hold packs: it must belong to a plugin.
	 *
	 * Uses plugin_basename(), which knows the plugins and must-use plugins folders
	 * and the real paths of symlinked plugins, so symlinked installs work too.
	 *
	 * @param string $dir Folder.
	 * @return bool
	 */
	private static function allowed_root( $dir ) {
		$file = wp_normalize_path( untrailingslashit( $dir ) . '/design.json' );
		$base = plugin_basename( $file );
		// Outside every plugin folder, plugin_basename() returns the full path unchanged.
		return '' !== $base && trim( $file, '/' ) !== trim( $base, '/' ) && false === strpos( $base, '..' ) && false !== strpos( $base, '/' );
	}

	/**
	 * Read and check one pack.
	 *
	 * @param string $dir Folder.
	 * @return array|null
	 */
	public static function load( $dir ) {
		$real = realpath( $dir );
		if ( ! $real || ! is_dir( $real ) || ( ! self::allowed_root( $dir ) && ! self::allowed_root( $real ) ) ) {
			return null;
		}
		$file = $real . DIRECTORY_SEPARATOR . 'design.json';
		if ( ! is_file( $file ) || filesize( $file ) > self::MAX_JSON ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file inside the pack folder.
		$j = json_decode( (string) file_get_contents( $file ), true );
		if ( ! is_array( $j ) || 1 !== ( isset( $j['schema'] ) ? (int) $j['schema'] : 0 ) ) {
			return null;
		}
		$slug = isset( $j['slug'] ) ? (string) $j['slug'] : '';
		if ( ! preg_match( '/^[a-z0-9-]{1,60}$/', $slug ) ) {
			return null;
		}
		$requires = isset( $j['requires'] ) ? (string) $j['requires'] : '1.0';
		if ( ! preg_match( '/^\d+(\.\d+)*$/', $requires ) || version_compare( $requires, self::ENGINE, '>' ) ) {
			return null;
		}
		$palette = array();
		foreach ( array( 'light', 'dark' ) as $tone ) {
			if ( isset( $j['palette'][ $tone ] ) && is_array( $j['palette'][ $tone ] ) ) {
				$p = self::palette( $j['palette'][ $tone ] );
				if ( isset( $p['surface'], $p['ink'], $p['accent'] ) ) {
					$palette[ $tone ] = $p;
				}
			}
		}
		if ( ! $palette ) {
			return null;
		}
		$tone = isset( $j['tone'] ) && 'dark' === $j['tone'] ? 'dark' : 'light';
		if ( ! isset( $palette[ $tone ] ) ) {
			$tone = isset( $palette['light'] ) ? 'light' : 'dark';
		}

		$art = array();
		if ( isset( $j['art'] ) && is_array( $j['art'] ) ) {
			foreach ( $j['art'] as $key => $files ) {
				if ( ! preg_match( '/^[a-z0-9-]{1,40}$/', (string) $key ) ) {
					continue;
				}
				$files = is_array( $files ) ? $files : array( 'light' => $files );
				$ok    = array();
				foreach ( array( 'light', 'dark' ) as $t ) {
					if ( isset( $files[ $t ] ) ) {
						$rel = self::safe_file( $real, $files[ $t ], self::IMAGE_TYPES );
						if ( '' !== $rel ) {
							$ok[ $t ] = $rel;
						}
					}
				}
				if ( $ok ) {
					$art[ $key ] = $ok;
				}
			}
		}

		$slots = array();
		if ( isset( $j['slots'] ) && is_array( $j['slots'] ) ) {
			foreach ( self::SLOTS as $slot ) {
				if ( isset( $j['slots'][ $slot ] ) ) {
					$rel = self::safe_file( $real, $j['slots'][ $slot ], array( 'webp', 'png', 'jpg', 'jpeg' ) );
					if ( '' !== $rel ) {
						$slots[ $slot ] = $rel;
					}
				}
			}
		}

		$style = array();
		if ( isset( $j['style'] ) && is_array( $j['style'] ) ) {
			foreach ( $j['style'] as $token => $value ) {
				if ( ! in_array( $token, self::STYLE_TOKENS, true ) || ! is_scalar( $value ) ) {
					continue;
				}
				$v = self::style_value( (string) $value, $art );
				if ( '' !== $v ) {
					$style[ $token ] = $v;
				}
			}
		}

		return array(
			'slug'        => $slug,
			'dir'         => $real,
			'version'     => isset( $j['version'] ) && preg_match( '/^[0-9A-Za-z.\-]{1,20}$/', (string) $j['version'] ) ? (string) $j['version'] : '0',
			'name'        => self::lang_map( isset( $j['name'] ) ? $j['name'] : $slug ),
			'description' => self::lang_map( isset( $j['description'] ) ? $j['description'] : '' ),
			'tagline'     => self::lang_map( isset( $j['tagline'] ) ? $j['tagline'] : '' ),
			'region'      => self::lang_map( isset( $j['region'] ) ? $j['region'] : '' ),
			'culture'     => self::lang_map( isset( $j['content']['culture'] ) ? $j['content']['culture'] : '' ),
			'tone'        => $tone,
			'palette'     => $palette,
			'fonts'       => self::fonts( $real, isset( $j['fonts'] ) && is_array( $j['fonts'] ) ? $j['fonts'] : array() ),
			'art'         => $art,
			'slots'       => $slots,
			'preview'     => isset( $j['preview'] ) ? self::safe_file( $real, $j['preview'], array( 'webp', 'png', 'jpg', 'jpeg' ) ) : '',
			'css'         => isset( $j['css'] ) ? self::safe_css( $real, self::safe_file( $real, $j['css'], array( 'css' ) ) ) : '',
			'style'       => $style,
		);
	}

	/**
	 * The pack's design.css, only when it loads nothing from outside the pack.
	 * Refused: @import, image-set(), outside or data addresses in url(), expression(), behavior:, javascript:, url() paths that leave the pack,
	 * and any backslash (CSS escapes could hide a url( or @import).
	 *
	 * @param string $real Pack folder (real path).
	 * @param string $rel  Relative css file name (already checked by safe_file), or ''.
	 * @return string The same name, or '' when the file is refused.
	 */
	public static function safe_css( $real, $rel ) {
		if ( '' === $rel ) {
			return '';
		}
		$file = $real . '/' . $rel;
		$size = filesize( $file );
		if ( false === $size || $size > self::MAX_CSS ) {
			return '';
		}
		$css = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local pack file inside the plugins folder.
		if ( false === $css || preg_match( '/@import|expression\s*\(|image-set\s*\(|behavior\s*:|javascript\s*:|-moz-binding|\\\\/i', $css ) ) {
			return '';
		}
		if ( preg_match_all( '/url\(\s*([\'"]?)(.*?)\1\s*\)/i', $css, $m ) ) {
			foreach ( $m[2] as $target ) {
				if ( ! preg_match( '#^[A-Za-z0-9_\-]+(/[A-Za-z0-9_\-]+)*\.(woff2|svg|webp|png|jpe?g)$#', $target ) ) {
					return '';
				}
			}
		}
		return $rel;
	}

	/**
	 * A relative file name that stays inside the pack folder, or ''.
	 *
	 * @param string $real  Pack folder (real path).
	 * @param mixed  $rel   Relative path from design.json.
	 * @param array  $types Allowed extensions.
	 * @return string
	 */
	public static function safe_file( $real, $rel, array $types ) {
		if ( ! is_string( $rel ) || '' === $rel || strlen( $rel ) > 200 ) {
			return '';
		}
		if ( ! preg_match( '#^[A-Za-z0-9_\-]+(/[A-Za-z0-9_\-]+)*\.[A-Za-z0-9]{2,5}$#', $rel ) ) {
			return ''; // No "..", no leading slash, no backslash, no spaces or odd characters.
		}
		$ext = strtolower( pathinfo( $rel, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, $types, true ) ) {
			return '';
		}
		$path = realpath( $real . DIRECTORY_SEPARATOR . $rel );
		if ( ! $path || ! is_file( $path ) || 0 !== strpos( $path, $real . DIRECTORY_SEPARATOR ) ) {
			return '';
		}
		return $rel;
	}

	/**
	 * Address of a file inside a pack.
	 *
	 * @param array  $pack Pack.
	 * @param string $rel  Checked relative path.
	 * @return string
	 */
	public static function url( array $pack, $rel ) {
		if ( '' === $rel ) {
			return '';
		}
		$url = plugins_url( $rel, $pack['dir'] . DIRECTORY_SEPARATOR . 'design.json' );
		return add_query_arg( 'ver', rawurlencode( $pack['version'] ), $url );
	}

	/**
	 * Palette: token => hex colour.
	 *
	 * @param array $in Raw.
	 * @return array
	 */
	private static function palette( array $in ) {
		$out = array();
		foreach ( $in as $k => $v ) {
			if ( preg_match( '/^[a-z0-9-]{1,30}$/', (string) $k ) && is_string( $v ) && preg_match( '/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $v ) ) {
				$out[ $k ] = strtoupper( $v );
			}
		}
		return $out;
	}

	/**
	 * Fonts: family names and bundled WOFF2 faces.
	 *
	 * @param string $real Pack folder.
	 * @param array  $in   Raw.
	 * @return array
	 */
	private static function fonts( $real, array $in ) {
		$name = function ( $v ) {
			return is_string( $v ) && preg_match( '/^[A-Za-z0-9 \-]{1,60}$/', $v ) ? $v : '';
		};
		$out  = array(
			'display'        => $name( isset( $in['display'] ) ? $in['display'] : '' ),
			'body'           => $name( isset( $in['body'] ) ? $in['body'] : '' ),
			'arabic-display' => $name( isset( $in['arabic-display'] ) ? $in['arabic-display'] : '' ),
			'arabic'         => $name( isset( $in['arabic'] ) ? $in['arabic'] : '' ),
			'faces'          => array(),
		);
		if ( isset( $in['faces'] ) && is_array( $in['faces'] ) ) {
			foreach ( $in['faces'] as $f ) {
				if ( ! is_array( $f ) ) {
					continue;
				}
				$family = $name( isset( $f['family'] ) ? $f['family'] : '' );
				$file   = isset( $f['file'] ) ? self::safe_file( $real, $f['file'], array( 'woff2' ) ) : '';
				$weight = isset( $f['weight'] ) ? (int) $f['weight'] : 400;
				if ( '' === $family || '' === $file || $weight < 100 || $weight > 900 ) {
					continue;
				}
				$subset         = isset( $f['subset'] ) && in_array( $f['subset'], array( 'latin', 'latin-ext', 'arabic' ), true ) ? $f['subset'] : '';
				$out['faces'][] = array(
					'family' => $family,
					'file'   => $file,
					'weight' => $weight,
					'style'  => isset( $f['style'] ) && 'italic' === $f['style'] ? 'italic' : 'normal',
					'subset' => $subset,
				);
			}
		}
		return $out;
	}

	/**
	 * A style kit value that is safe inside a CSS custom property, or ''.
	 * Plain CSS only: no ; { } < > \ @ quotes, no url(), no comments. art(key) becomes var(--bt-design-key).
	 *
	 * @param string $v   Raw value.
	 * @param array  $art The pack's checked art keys.
	 * @return string
	 */
	public static function style_value( $v, array $art ) {
		$v = trim( $v );
		if ( '' === $v || strlen( $v ) > 300 || preg_match( '/[;{}<>\\\\@"\'`]|url\s*\(|expression\s*\(|\/\*|\*\//i', $v ) ) {
			return '';
		}
		$v = preg_replace_callback(
			'/art\(\s*([a-z0-9-]{1,40})\s*\)/',
			function ( $m ) use ( $art ) {
				return isset( $art[ $m[1] ] ) ? 'var(--bt-design-' . $m[1] . ')' : 'none';
			},
			$v
		);
		if ( ! preg_match( '/^[A-Za-z0-9#%.,()\/ \-+*]+$/', $v ) ) {
			return '';
		}
		// Brackets must match and never close before they open (a broken calc() would spoil the colours after it).
		$depth = 0;
		foreach ( str_split( $v ) as $ch ) {
			$depth += ( '(' === $ch ) ? 1 : ( ( ')' === $ch ) ? -1 : 0 );
			if ( $depth < 0 ) {
				return '';
			}
		}
		return 0 === $depth ? $v : '';
	}

	/**
	 * Language map (en/fr/ar or any locale), cleaned.
	 *
	 * @param mixed $in Raw.
	 * @return array
	 */
	private static function lang_map( $in ) {
		if ( is_string( $in ) ) {
			return array( 'en' => sanitize_text_field( $in ) );
		}
		$out = array();
		if ( is_array( $in ) ) {
			foreach ( $in as $k => $v ) {
				if ( preg_match( '/^[a-z]{2}(_[A-Z]{2})?$/', (string) $k ) && is_string( $v ) ) {
					$out[ $k ] = sanitize_text_field( $v );
				}
			}
		}
		return $out;
	}

	/**
	 * Text in the admin's or visitor's language: full locale, then the 2-letter code, then English.
	 *
	 * @param array  $map    Language map.
	 * @param string $locale Locale (default: current).
	 * @return string
	 */
	public static function text( array $map, $locale = '' ) {
		$locale = $locale ? $locale : determine_locale();
		$short  = substr( $locale, 0, 2 );
		foreach ( array( $locale, $short, 'en' ) as $k ) {
			if ( isset( $map[ $k ] ) && '' !== $map[ $k ] ) {
				return $map[ $k ];
			}
		}
		return $map ? (string) reset( $map ) : '';
	}
}

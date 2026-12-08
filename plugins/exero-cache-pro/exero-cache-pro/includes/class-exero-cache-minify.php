<?php
/**
 * Minificado de CSS, JS y HTML.
 *
 * Criterio: "primero no romper". Cada archivo se minifica por separado
 * (nunca se combinan), no se cambia el orden ni la forma de carga de los
 * scripts, y el JS se trata de forma conservadora.
 *
 * @package ExeroCache
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Minificado.
 */
class Exero_Cache_Minify {

	/**
	 * Tamaño máximo de archivo a procesar.
	 */
	const MAX_SIZE = 1572864;

	/**
	 * Engancha los filtros (solo en el sitio público).
	 */
	public static function init() {
		if ( is_admin() ) {
			return;
		}
		add_filter( 'style_loader_src', array( __CLASS__, 'filter_css_src' ), 999, 2 );
		add_filter( 'script_loader_src', array( __CLASS__, 'filter_js_src' ), 999, 2 );
	}

	/**
	 * ¿Las optimizaciones están activas para este pedido?
	 * En "modo prueba" solo las ve el administrador.
	 *
	 * @return bool
	 */
	public static function active() {
		static $active = null;
		if ( null !== $active ) {
			return $active;
		}
		if ( ! did_action( 'init' ) ) {
			return false;
		}

		$mode = Exero_Cache_Settings::get( 'optimize_mode' );
		if ( 'on' === $mode ) {
			$active = true;
		} elseif ( 'test' === $mode ) {
			$active = current_user_can( 'manage_options' );
		} else {
			$active = false;
		}

		// Nunca dentro de editores visuales, personalizador ni login.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only check for page-builder preview parameters.
		$builders = array( 'elementor-preview', 'elementor_library', 'fl_builder', 'et_fb', 'ct_builder', 'vc_editable', 'vcv-editable', 'tve', 'bricks', 'brizy-edit-iframe', 'preview' );
		foreach ( $builders as $param ) {
			if ( isset( $_GET[ $param ] ) ) {
				$active = false;
			}
		}
		// phpcs:enable
		if ( $active && ( is_customize_preview() || ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ) ) ) {
			$active = false;
		}
		return $active;
	}

	/**
	 * ¿Se minifica el HTML en este pedido?
	 *
	 * @return bool
	 */
	public static function html_active() {
		return self::active() && Exero_Cache_Settings::get( 'minify_html' );
	}

	/**
	 * Filtro de hojas de estilo.
	 *
	 * @param string $src    URL.
	 * @param string $handle Identificador.
	 * @return string
	 */
	public static function filter_css_src( $src, $handle ) {
		return self::process( $src, $handle, 'css' );
	}

	/**
	 * Filtro de scripts.
	 *
	 * @param string $src    URL.
	 * @param string $handle Identificador.
	 * @return string
	 */
	public static function filter_js_src( $src, $handle ) {
		return self::process( $src, $handle, 'js' );
	}

	/**
	 * ¿Está excluido por el usuario?
	 *
	 * @param string $src    URL.
	 * @param string $handle Identificador.
	 * @return bool
	 */
	private static function is_excluded( $src, $handle ) {
		foreach ( Exero_Cache_Settings::lines( Exero_Cache_Settings::get( 'exclude_assets' ) ) as $pattern ) {
			if ( $pattern === $handle || false !== stripos( $src, $pattern ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Devuelve la URL del archivo minificado (lo crea si hace falta).
	 *
	 * @param string $src    URL original.
	 * @param string $handle Identificador.
	 * @param string $type   css o js.
	 * @return string
	 */
	private static function process( $src, $handle, $type ) {
		if ( ! is_string( $src ) || '' === $src || ! self::active() || ! Exero_Cache_Settings::get( 'minify_' . $type ) ) {
			return $src;
		}
		if ( self::is_excluded( $src, (string) $handle ) ) {
			return $src;
		}

		$file = self::local_path( $src );
		if ( ! $file || strtolower( (string) pathinfo( $file, PATHINFO_EXTENSION ) ) !== $type ) {
			return $src;
		}
		// Los archivos que ya vienen minificados se dejan como están.
		if ( preg_match( '/[.\-]min\.(css|js)$/i', $file ) ) {
			return $src;
		}
		$size = (int) filesize( $file );
		if ( $size < 1 || $size > self::MAX_SIZE ) {
			return $src;
		}

		$hash   = substr( md5( $file . '|' . filemtime( $file ) . '|' . $size . '|' . EXERO_CACHE_VERSION . '|' . content_url() ), 0, 12 );
		$slug   = preg_replace( '/[^a-z0-9\-]/', '', strtolower( pathinfo( $file, PATHINFO_FILENAME ) ) );
		$name   = substr( $slug, 0, 40 ) . '-' . $hash . '.' . $type;
		$target = exero_cache_base_dir() . '/min/' . $name;

		if ( ! file_exists( $target ) ) {
			// Ya se analizó antes y no convenía tocarlo: se usa el original.
			if ( file_exists( $target . '.skip' ) || ! self::build( $file, $src, $target, $type ) ) {
				return $src;
			}
		}

		return content_url( '/cache/exero-cache/min/' . $name );
	}

	/**
	 * Convierte la URL de un archivo propio del sitio en su ruta en disco.
	 *
	 * @param string $src URL.
	 * @return string|false
	 */
	private static function local_path( $src ) {
		$clean = preg_replace( '/[?#].*$/', '', $src );
		$clean = preg_replace( '#^(https?:)?//#i', '', $clean );

		$locations = self::locations();

		foreach ( $locations as $location ) {
			$url = trailingslashit( preg_replace( '#^(https?:)?//#i', '', $location[0] ) );
			if ( 0 === stripos( $clean, $url ) ) {
				$path = trailingslashit( $location[1] ) . rawurldecode( substr( $clean, strlen( $url ) ) );
				$real = realpath( $path );
				if ( ! $real || ! is_file( $real ) ) {
					return false;
				}
				// El archivo tiene que estar de verdad dentro de una de las carpetas del sitio.
				foreach ( $locations as $allowed ) {
					if ( 0 === strpos( $real, $allowed[2] ) ) {
						return $real;
					}
				}
				return false;
			}
		}
		return false;
	}

	/**
	 * Carpetas del sitio: cada dirección pública con su carpeta en disco y la
	 * ruta real de esa carpeta, de la más específica a la más general.
	 *
	 * Plugins, themes and uploads are resolved through WordPress (plugins_url(),
	 * get_theme_root(), wp_get_upload_dir()), so custom or relocated directories
	 * are found as well. WP_CONTENT_DIR and ABSPATH are only used here to turn
	 * content_url(), includes_url() and site_url() into paths.
	 *
	 * @return array[] Dirección, carpeta y ruta real (con separador final).
	 */
	private static function locations() {
		static $locations = null;
		if ( null !== $locations ) {
			return $locations;
		}
		$uploads = wp_get_upload_dir();
		$pairs   = array(
			array( plugins_url(), WP_PLUGIN_DIR ),
			array( get_theme_root_uri(), get_theme_root() ),
			array( $uploads['baseurl'], $uploads['basedir'] ),
			array( content_url(), WP_CONTENT_DIR ),
			array( includes_url(), ABSPATH . WPINC ),
			array( site_url( '/' ), ABSPATH ),
		);

		$locations = array();
		foreach ( $pairs as $pair ) {
			if ( ! is_string( $pair[0] ) || '' === $pair[0] || ! is_string( $pair[1] ) || '' === $pair[1] ) {
				continue;
			}
			$root = realpath( $pair[1] );
			if ( $root ) {
				$locations[] = array( $pair[0], $pair[1], rtrim( $root, '/\\' ) . DIRECTORY_SEPARATOR );
			}
		}
		return $locations;
	}

	/**
	 * Crea el archivo minificado.
	 *
	 * @param string $file   Ruta original.
	 * @param string $src    URL original.
	 * @param string $target Ruta destino.
	 * @param string $type   css o js.
	 * @return bool
	 */
	private static function build( $file, $src, $target, $type ) {
		$dir = dirname( $target );
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		Exero_Cache_Page::protect_dir( $dir );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file from this site.
		$code = file_get_contents( $file );
		if ( false === $code || '' === trim( $code ) ) {
			return self::skip( $target );
		}

		// El archivo minificado vive en otra carpeta. Si el original depende de
		// su propia ubicación, es más seguro dejarlo donde está.
		if ( 'js' === $type && false !== strpos( $code, 'currentScript' ) ) {
			return self::skip( $target ); // El script busca archivos a partir de su propia dirección.
		}
		if ( 'css' === $type && preg_match( '/image-set\(\s*[\'"]/i', $code ) ) {
			return self::skip( $target ); // Rutas relativas que no se pueden reescribir con seguridad.
		}

		if ( 'css' === $type ) {
			$base = preg_replace( '/[?#].*$/', '', $src );
			$base = substr( $base, 0, strrpos( $base, '/' ) + 1 );
			$base = preg_replace( '#^https?:#i', '', $base ); // Sirve igual por http y https.
			$min  = self::minify_css( self::rewrite_css_urls( $code, $base ) );
		} else {
			$min = self::minify_js( $code );
		}

		// Si no se gana al menos un 5 %, no vale la pena cambiar el archivo
		// (suele pasar con los que ya venían minificados).
		if ( '' === trim( $min ) || strlen( $min ) > strlen( $code ) * 0.95 ) {
			return self::skip( $target );
		}

		return Exero_Cache_Page::write_file( $target, $min );
	}

	/**
	 * Anota que un archivo no conviene minificarlo, para no analizarlo de
	 * nuevo en cada visita. Se borra junto con el resto al vaciar la caché.
	 *
	 * @param string $target Ruta destino.
	 * @return bool Siempre false.
	 */
	private static function skip( $target ) {
		Exero_Cache_Page::write_file( $target . '.skip', '' );
		return false;
	}

	/**
	 * El CSS minificado vive en otra carpeta: las rutas relativas (fuentes,
	 * imágenes, @import) se pasan a absolutas para que sigan funcionando.
	 *
	 * @param string $css  CSS.
	 * @param string $base URL de la carpeta original (con / final).
	 * @return string
	 */
	public static function rewrite_css_urls( $css, $base ) {
		$fix = function ( $url ) use ( $base ) {
			$url = trim( $url );
			if ( '' === $url || preg_match( '#^(data:|https?:|//|/|\#|about:|blob:|%23|var\()#i', $url ) ) {
				return $url;
			}
			return $base . $url;
		};

		$out = preg_replace_callback(
			'/url\(\s*([\'"]?)([^\'")]*)\1\s*\)/i',
			function ( $m ) use ( $fix ) {
				return 'url(' . $m[1] . $fix( $m[2] ) . $m[1] . ')';
			},
			$css
		);
		if ( null === $out ) {
			return $css;
		}

		$out2 = preg_replace_callback(
			'/@import\s+([\'"])([^\'"]+)\1/i',
			function ( $m ) use ( $fix ) {
				return '@import ' . $m[1] . $fix( $m[2] ) . $m[1];
			},
			$out
		);
		return null === $out2 ? $out : $out2;
	}

	/**
	 * Minificado de CSS con un lector carácter por carácter que respeta
	 * textos entre comillas y comentarios de licencia (/*! ... * /).
	 *
	 * @param string $css CSS.
	 * @return string
	 */
	public static function minify_css( $css ) {
		$out        = '';
		$len        = strlen( $css );
		$i          = 0;
		$pending    = false;
		$funcs      = array(); // Funciones abiertas, p. ej. var( o calc(.
		$decl_start = 0;       // Dónde empieza la declaración actual.
		$in_custom  = false;   // Dentro del valor de una variable CSS (--algo: ...).

		// Antes de estos caracteres (o después) el espacio sobra.
		$no_space_after  = '{};,>:(';
		$no_space_before = '{};,>)';

		while ( $i < $len ) {
			$c = $css[ $i ];

			// Comentarios: se quitan, salvo los de licencia (/*!) y los que están
			// dentro de variables CSS, que se dejan tal cual.
			if ( '/' === $c && $i + 1 < $len && '*' === $css[ $i + 1 ] ) {
				$end = strpos( $css, '*/', $i + 2 );
				$end = ( false === $end ) ? $len : $end + 2;
				if ( $in_custom ) {
					if ( $pending && ':' !== substr( $out, -1 ) ) {
						$out .= ' ';
					}
					$pending = false;
					$out    .= substr( $css, $i, $end - $i );
				} elseif ( self::keep_comment( substr( $css, $i, $end - $i ) ) ) {
					if ( $pending && '' !== $out ) {
						$out .= "\n";
					}
					$pending = false;
					$out    .= substr( $css, $i, $end - $i ) . "\n";
				}
				$i = $end;
				continue;
			}

			// Espacios: se acumulan y se decide al ver el próximo carácter.
			if ( ' ' === $c || "\t" === $c || "\n" === $c || "\r" === $c || "\f" === $c ) {
				$pending = true;
				++$i;
				continue;
			}

			if ( $pending ) {
				$prev = substr( $out, -1 );
				if ( $in_custom ) {
					// En variables CSS solo se juntan los espacios repetidos. Una
					// variable vacía ("--x: ;") conserva su espacio: hay navegadores
					// que sin él la descartan.
					$ends = ( ( ';' === $c || '}' === $c ) && ! $funcs );
					$add  = ( ':' === $prev ) ? $ends : ! $ends;
				} else {
					$keep_comma = ( ',' === $prev && $funcs && array_intersect( $funcs, array( 'var', 'attr', 'env' ) ) );
					$add        = $keep_comma || ( false === strpos( $no_space_after, $prev ) && false === strpos( $no_space_before, $c ) );
				}
				if ( '' !== $out && "\n" !== $prev && $add ) {
					$out .= ' ';
				}
				$pending = false;
			}

			// Textos entre comillas: se copian tal cual.
			if ( '"' === $c || "'" === $c ) {
				$j = $i + 1;
				while ( $j < $len ) {
					if ( '\\' === $css[ $j ] ) {
						$j += 2;
						continue;
					}
					if ( $css[ $j ] === $c ) {
						++$j;
						break;
					}
					if ( "\n" === $css[ $j ] || "\r" === $css[ $j ] ) {
						break;
					}
					++$j;
				}
				$j    = min( $j, $len );
				$out .= substr( $css, $i, $j - $i );
				$i    = $j;
				continue;
			}

			if ( '(' === $c ) {
				$funcs[] = preg_match( '/([A-Za-z0-9_\-]+)$/', substr( $out, -40 ), $fm ) ? strtolower( $fm[1] ) : '';
			} elseif ( ')' === $c && $funcs ) {
				array_pop( $funcs );
			} elseif ( ':' === $c && ! $in_custom && ! $funcs ) {
				if ( 0 === strpos( ltrim( substr( $out, $decl_start ) ), '--' ) ) {
					$in_custom = true;
				}
			} elseif ( ( ';' === $c || '}' === $c || '{' === $c ) && ( ! $in_custom || ! $funcs ) ) {
				$in_custom = false;
				$funcs     = array();
			}

			if ( '}' === $c && ';' === substr( $out, -1 ) && ': ;' !== substr( $out, -3 ) ) {
				$out = substr( $out, 0, -1 );
			}

			$out .= $c;
			++$i;

			if ( ';' === $c || '{' === $c || '}' === $c ) {
				$decl_start = strlen( $out );
			}
		}

		return trim( $out );
	}

	/**
	 * Minificado seguro de JS. Recorre el código entendiendo textos, plantillas
	 * `...`, expresiones regulares y comentarios, y solo quita comentarios,
	 * sangrías, espacios al final de línea y líneas vacías. Nunca junta líneas
	 * (así no cambia el significado del código) ni toca el interior de textos.
	 *
	 * @param string $js JS.
	 * @return string
	 */
	public static function minify_js( $js ) {
		$len        = strlen( $js );
		$out        = '';
		$i          = 0;
		$state      = 'code';
		$stack      = array(); // Profundidad de llaves dentro de ${ } en plantillas.
		$line_start = true;
		$in_class   = false;

		while ( $i < $len ) {
			$c = $js[ $i ];

			if ( 'code' === $state ) {
				if ( "\r" === $c ) {
					if ( $i + 1 < $len && "\n" === $js[ $i + 1 ] ) {
						++$i;
						continue;
					}
					$c = "\n";
				}
				if ( "\n" === $c ) {
					$out = rtrim( $out, " \t" );
					if ( '' !== $out && "\n" !== substr( $out, -1 ) ) {
						$out .= "\n";
					}
					$line_start = true;
					++$i;
					continue;
				}
				if ( $line_start && ( ' ' === $c || "\t" === $c ) ) {
					++$i;
					continue;
				}
				$line_start = false;
				$next       = ( $i + 1 < $len ) ? $js[ $i + 1 ] : '';

				// Comentario de línea: llega hasta el fin de línea (\n o \r, según
				// con qué sistema se haya guardado el archivo).
				if ( '/' === $c && '/' === $next ) {
					$i += strcspn( $js, "\r\n", $i );
					continue;
				}
				// Comentario de bloque (los de licencia /*! se conservan).
				if ( '/' === $c && '*' === $next ) {
					$end     = strpos( $js, '*/', $i + 2 );
					$end     = ( false === $end ) ? $len : $end + 2;
					$comment = substr( $js, $i, $end - $i );
					if ( self::keep_comment( $comment ) ) {
						$out .= $comment;
					} elseif ( false !== strpos( $comment, "\n" ) || false !== strpos( $comment, "\r" ) ) {
						// Un comentario con saltos de línea cuenta como salto de línea.
						$out = rtrim( $out, " \t" );
						if ( '' !== $out && "\n" !== substr( $out, -1 ) ) {
							$out .= "\n";
						}
						$line_start = true;
					} else {
						$out .= ' ';
					}
					$i = $end;
					continue;
				}
				if ( '/' === $c && self::regex_allowed( $out ) ) {
					$state    = 'regex';
					$in_class = false;
				} elseif ( "'" === $c || '"' === $c ) {
					$state = $c;
				} elseif ( '`' === $c ) {
					$state = 'tpl';
				} elseif ( $stack && '{' === $c ) {
					++$stack[ count( $stack ) - 1 ];
				} elseif ( $stack && '}' === $c ) {
					if ( 0 === end( $stack ) ) {
						array_pop( $stack );
						$state = 'tpl';
					} else {
						--$stack[ count( $stack ) - 1 ];
					}
				}
				$out .= $c;
				++$i;
				continue;
			}

			// Textos entre comillas: se copian tal cual.
			if ( "'" === $state || '"' === $state ) {
				$out .= $c;
				++$i;
				if ( '\\' === $c && $i < $len ) {
					$out .= $js[ $i ];
					++$i;
				} elseif ( $c === $state || "\n" === $c || "\r" === $c ) {
					$state = 'code';
				}
				continue;
			}

			// Plantillas `...`: se copian tal cual, salvo el código dentro de ${ }.
			if ( 'tpl' === $state ) {
				$out .= $c;
				++$i;
				if ( '\\' === $c && $i < $len ) {
					$out .= $js[ $i ];
					++$i;
				} elseif ( '`' === $c ) {
					$state = 'code';
				} elseif ( '$' === $c && $i < $len && '{' === $js[ $i ] ) {
					$out .= '{';
					++$i;
					$stack[] = 0;
					$state   = 'code';
				}
				continue;
			}

			// Expresiones regulares: se copian tal cual.
			if ( "\n" === $c || "\r" === $c ) {
				$state = 'code'; // No era una expresión regular.
				continue;
			}
			$out .= $c;
			++$i;
			if ( '\\' === $c && $i < $len ) {
				$out .= $js[ $i ];
				++$i;
			} elseif ( '[' === $c ) {
				$in_class = true;
			} elseif ( ']' === $c ) {
				$in_class = false;
			} elseif ( '/' === $c && ! $in_class ) {
				$state = 'code';
			}
		}

		return rtrim( $out ) . "\n";
	}

	/**
	 * Los comentarios de licencia se conservan: los que empiezan con /*! y los
	 * que llevan las marcas @license o @preserve.
	 *
	 * @param string $comment Comentario completo.
	 * @return bool
	 */
	private static function keep_comment( $comment ) {
		return 0 === strpos( $comment, '/*!' ) || (bool) preg_match( '/@(license|preserve)\b/i', $comment );
	}

	/**
	 * ¿Una barra en esta posición abre una expresión regular (y no es una división)?
	 *
	 * @param string $out Código ya procesado.
	 * @return bool
	 */
	private static function regex_allowed( $out ) {
		$tail = rtrim( substr( $out, -40 ) );
		if ( '' === $tail ) {
			return true;
		}
		$last = substr( $tail, -1 );
		if ( false !== strpos( '(,=:[!&|?{};+-*%<>~^}', $last ) ) {
			return true;
		}
		if ( preg_match( '/(?:^|[^\w$.])(return|typeof|instanceof|in|of|new|delete|void|throw|case|do|else|yield|await)$/', $tail ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Minificado prudente de HTML: quita comentarios y sangrías, sin tocar
	 * <pre>, <textarea>, <script> ni <style>.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function minify_html( $html ) {
		$original = $html;
		$blocks   = array();

		$html = preg_replace_callback(
			'#<(pre|textarea|script|style)\b[^>]*>.*?</\1\s*>#is',
			function ( $m ) use ( &$blocks ) {
				$key            = "\x1AEXERO" . count( $blocks ) . "\x1A";
				$blocks[ $key ] = $m[0];
				return $key;
			},
			$html
		);
		if ( null === $html ) {
			return $original;
		}

		// Comentarios HTML. Se conservan los que son instrucciones para otros
		// sistemas: condicionales de IE, inclusiones del servidor (SSI/ESI),
		// marcas de Cloudflare y de buscadores, y enlaces de Knockout.
		$html = preg_replace_callback(
			'/<!--(.*?)-->/s',
			function ( $m ) {
				$inner = $m[1];
				if ( '' === $inner ) {
					return '';
				}
				if ( '[' === $inner[0] || ']' === substr( $inner, -1 ) || '#' === $inner[0] ) {
					return $m[0];
				}
				if ( preg_match( '#^\s*/?(esi|sse|email_off|noindex|googleoff|googleon|ko)\b#i', $inner ) || false !== stripos( $inner, 'noindex' ) ) {
					return $m[0];
				}
				return '';
			},
			$html
		);
		if ( null === $html ) {
			return $original;
		}

		$tmp = preg_replace( array( '/\n[ \t\r\n]+/', '/[ \t]+\n/' ), array( "\n", "\n" ), $html );
		if ( null === $tmp ) {
			return $original;
		}

		return strtr( $tmp, $blocks );
	}
}

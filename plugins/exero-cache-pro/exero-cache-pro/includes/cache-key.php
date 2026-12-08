<?php
/**
 * Funciones compartidas entre advanced-cache.php y el plugin.
 *
 * Se ejecutan ANTES de que cargue WordPress (desde el drop-in), por eso
 * no usan ninguna función de WordPress: solo PHP puro y constantes básicas.
 * Por el mismo motivo, los datos del pedido ($_SERVER, $_COOKIE) no pueden
 * pasar por sanitize_text_field() ni wp_unslash(), que todavía no existen:
 * cada valor se valida acá con comparaciones estrictas o expresiones regulares
 * y nunca se imprime ni se guarda.
 *
 * @package ExeroCache
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'exero_cache_base_dir' ) ) {
	/**
	 * Carpeta base de la caché.
	 *
	 * This also runs from the advanced-cache.php drop-in, before WordPress
	 * functions such as wp_upload_dir() exist, so it relies on WP_CONTENT_DIR
	 * (the usual wp-content/cache folder). The plugin never writes to its
	 * own directory.
	 *
	 * @return string
	 */
	function exero_cache_base_dir() {
		return WP_CONTENT_DIR . '/cache/exero-cache';
	}
}

if ( ! function_exists( 'exero_cache_read_config' ) ) {
	/**
	 * Lee la configuración guardada en disco (config.php).
	 *
	 * @param bool $reload Forzar relectura.
	 * @return array
	 */
	function exero_cache_read_config( $reload = false ) {
		static $config = null;
		if ( null !== $config && ! $reload ) {
			return $config;
		}
		$config = array();
		$file   = exero_cache_base_dir() . '/config.php';
		if ( is_readable( $file ) ) {
			$data = include $file;
			if ( is_array( $data ) ) {
				$config = $data;
			}
		}
		return $config;
	}
}

if ( ! function_exists( 'exero_cache_is_https' ) ) {
	/**
	 * Detecta HTTPS, también detrás de proxies como Cloudflare.
	 *
	 * @return bool
	 */
	function exero_cache_is_https() {
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- Runs before WordPress loads; values are only compared.
		if ( ! empty( $_SERVER['HTTPS'] ) && 'off' !== strtolower( (string) $_SERVER['HTTPS'] ) ) {
			return true;
		}
		if ( isset( $_SERVER['SERVER_PORT'] ) && '443' === (string) $_SERVER['SERVER_PORT'] ) {
			return true;
		}
		if ( ! empty( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && false !== stripos( (string) $_SERVER['HTTP_X_FORWARDED_PROTO'], 'https' ) ) {
			return true;
		}
		if ( ! empty( $_SERVER['HTTP_CF_VISITOR'] ) && false !== strpos( (string) $_SERVER['HTTP_CF_VISITOR'], 'https' ) ) {
			return true;
		}
		// phpcs:enable
		return false;
	}
}

if ( ! function_exists( 'exero_cache_has_bypass_cookie' ) ) {
	/**
	 * Usuarios logueados, con carrito, con comentarios o páginas con clave: nunca caché.
	 *
	 * @return bool
	 */
	function exero_cache_has_bypass_cookie() {
		foreach ( array_keys( $_COOKIE ) as $name ) {
			if ( preg_match( '/^(wordpress_logged_in_|wp-postpass_|comment_author_|woocommerce_items_in_cart|woocommerce_cart_hash|wp_woocommerce_session_|woocommerce_recently_viewed|edd_items_in_cart|wordpress_no_cache|exero_nocache)/', (string) $name ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'exero_cache_request_allowed' ) ) {
	/**
	 * Condiciones básicas del pedido (método, tipo de pedido, cookies).
	 *
	 * @return bool
	 */
	function exero_cache_request_allowed() {
		if ( 'cli' === PHP_SAPI ) {
			return false;
		}
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
			return false;
		}
		if ( defined( 'DOING_AJAX' ) || defined( 'DOING_CRON' ) || defined( 'REST_REQUEST' ) || defined( 'XMLRPC_REQUEST' ) || defined( 'WP_CLI' ) ) {
			return false;
		}
		return ! exero_cache_has_bypass_cookie();
	}
}

if ( ! function_exists( 'exero_cache_is_ignored_param' ) ) {
	/**
	 * Parámetros de campañas (Google Ads, Facebook, etc.) que no cambian la página.
	 *
	 * @param string $key Nombre del parámetro.
	 * @return bool
	 */
	function exero_cache_is_ignored_param( $key ) {
		if ( 0 === strpos( $key, 'utm_' ) || 0 === strpos( $key, 'gad_' ) ) {
			return true;
		}
		return in_array(
			$key,
			array( 'gclid', 'gbraid', 'wbraid', 'fbclid', 'msclkid', 'dclid', '_ga', '_gl', 'mc_cid', 'mc_eid', 'srsltid', 'ttclid', 'twclid', 'li_fat_id', 'igshid', 'yclid' ),
			true
		);
	}
}

if ( ! function_exists( 'exero_cache_is_mobile' ) ) {
	/**
	 * Detección simple de celulares (solo si se activa la caché separada).
	 *
	 * @return bool
	 */
	function exero_cache_is_mobile() {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Runs before WordPress loads; only tested against a regular expression.
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
		return (bool) preg_match( '/Mobile|Android|iPhone|iPod|BlackBerry|Opera Mini|IEMobile|webOS|Silk/i', $ua );
	}
}

if ( ! function_exists( 'exero_cache_file_for_request' ) ) {
	/**
	 * Ruta del archivo de caché para el pedido actual, o false si no se cachea.
	 *
	 * @param array $config Configuración.
	 * @return string|false
	 */
	function exero_cache_file_for_request( $config ) {
		if ( empty( $_SERVER['HTTP_HOST'] ) || empty( $_SERVER['REQUEST_URI'] ) ) {
			return false;
		}

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- Runs before WordPress loads; validated below with regular expressions.
		$host  = strtolower( (string) $_SERVER['HTTP_HOST'] );
		$parts = explode( '?', (string) $_SERVER['REQUEST_URI'], 2 );
		// phpcs:enable
		if ( ! preg_match( '/^[a-z0-9.\-]+(:[0-9]+)?$/', $host ) ) {
			return false;
		}
		// Solo los dominios propios del sitio: un pedido con otro "Host" no llena
		// el disco. El puerto no se compara (puede agregarlo un proxy).
		if ( ! empty( $config['hosts'] ) && is_array( $config['hosts'] ) && ! in_array( preg_replace( '/:[0-9]+$/', '', $host ), $config['hosts'], true ) ) {
			return false;
		}
		$host = str_replace( ':', '_', $host );

		$path = $parts[0];

		// Con parámetros en la URL no se cachea, salvo los de campañas publicitarias.
		if ( isset( $parts[1] ) && '' !== $parts[1] ) {
			foreach ( explode( '&', $parts[1] ) as $pair ) {
				if ( '' === $pair ) {
					continue;
				}
				$pieces = explode( '=', $pair, 2 );
				$key    = strtolower( urldecode( $pieces[0] ) );
				if ( ! exero_cache_is_ignored_param( $key ) ) {
					return false;
				}
			}
		}

		if ( '' === $path || '/' !== $path[0] || false !== strpos( $path, '..' ) || preg_match( '#(^|/)\.#', $path ) ) {
			return false;
		}

		// Exclusiones fijas: administración, archivos y feeds.
		if ( preg_match( '#^/(wp-admin|wp-login\.php|wp-json|wp-content|wp-includes|wc-api)|\.(php|xml|xsl|txt|json|map)$|/feed/?$#i', $path ) ) {
			return false;
		}

		// Exclusiones del usuario.
		if ( ! empty( $config['no_cache'] ) && is_array( $config['no_cache'] ) ) {
			foreach ( $config['no_cache'] as $pattern ) {
				$pattern = trim( (string) $pattern );
				if ( '' !== $pattern && false !== stripos( rawurldecode( $path ), $pattern ) ) {
					return false;
				}
			}
		}

		$clean = preg_replace( '#/+#', '/', $path );
		if ( strlen( $clean ) > 250 || preg_match( '#[^A-Za-z0-9\-_./%~]#', $clean ) ) {
			$dir = '_h/' . md5( $clean );
		} else {
			$dir = trim( $clean, '/' );
		}

		$name = 'index';
		if ( exero_cache_is_https() ) {
			$name .= '-https';
		}
		if ( ! empty( $config['mobile'] ) && exero_cache_is_mobile() ) {
			$name .= '-mobile';
		}

		return exero_cache_base_dir() . '/pages/' . $host . ( '' !== $dir ? '/' . $dir : '' ) . '/' . $name . '.html';
	}
}

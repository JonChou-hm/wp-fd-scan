<?php
/**
 * Caché de páginas: guarda el HTML final y lo vacía cuando cambia el contenido.
 *
 * @package ExeroCache
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Caché de páginas.
 */
class Exero_Cache_Page {

	/**
	 * Vaciado pendiente para el final del pedido.
	 *
	 * @var bool
	 */
	private static $purge_scheduled = false;

	/**
	 * El plugin se está desactivando: no se vuelve a crear nada.
	 *
	 * @var bool
	 */
	public static $shutting_down = false;

	/**
	 * Engancha todo.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'register_output_hooks' ), -1000 );

		// Cambios que afectan a todo el sitio: se vacía la caché completa.
		$events = array(
			'switch_theme',
			'customize_save_after',
			'wp_update_nav_menu',
			'update_option_sidebars_widgets',
			'activated_plugin',
			'deactivated_plugin',
			'upgrader_process_complete',
			'edit_comment',
			'created_term',
			'edited_term',
			'delete_term',
			'woocommerce_product_set_stock',
			'woocommerce_variation_set_stock',
			'woocommerce_product_set_stock_status',
			'woocommerce_variation_set_stock_status',
			'elementor/core/files/clear_cache',
		);
		foreach ( $events as $event ) {
			add_action( $event, array( __CLASS__, 'schedule_purge' ) );
		}
		// Mandar a la papelera o restaurar pasa por acá (cambia el estado "publish").
		add_action( 'transition_post_status', array( __CLASS__, 'on_post_status' ), 10, 3 );
		add_action( 'deleted_post', array( __CLASS__, 'on_deleted_post' ), 10, 2 );
		add_action( 'comment_post', array( __CLASS__, 'on_comment_post' ), 10, 2 );
		add_action( 'transition_comment_status', array( __CLASS__, 'on_comment_status' ), 10, 2 );
		add_action( 'exero_cache_cleanup', array( __CLASS__, 'cleanup' ) );
	}

	/**
	 * Publicar, editar o despublicar contenido vacía la caché.
	 *
	 * @param string  $new_status Nuevo estado.
	 * @param string  $old_status Estado anterior.
	 * @param WP_Post $post       Entrada.
	 */
	public static function on_post_status( $new_status, $old_status, $post ) {
		if ( ! $post || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		// Contenidos internos que no cambian lo que ve el visitante (pedidos,
		// mensajes de formularios, tareas programadas...).
		$skip = array( 'revision', 'customize_changeset', 'oembed_cache', 'user_request', 'shop_order', 'shop_order_placehold', 'shop_order_refund', 'shop_coupon', 'scheduled-action', 'flamingo_inbound', 'flamingo_outbound', 'flamingo_contact', 'feedback' );
		/**
		 * Tipos de contenido cuyos cambios no vacían la caché.
		 *
		 * @param array $skip Tipos de contenido.
		 */
		$skip = (array) apply_filters( 'exero_cache_skip_post_types', $skip );
		if ( in_array( $post->post_type, $skip, true ) ) {
			return;
		}
		if ( 'publish' === $new_status || 'publish' === $old_status ) {
			self::schedule_purge();
		}
	}

	/**
	 * Borrar definitivamente algo que estaba publicado (sin pasar por la papelera).
	 * Borradores automáticos, revisiones y lo que ya estaba en la papelera no cuentan.
	 *
	 * @param int     $post_id ID.
	 * @param WP_Post $post    Entrada.
	 */
	public static function on_deleted_post( $post_id, $post = null ) {
		if ( $post instanceof WP_Post && 'publish' === $post->post_status ) {
			self::on_post_status( 'trash', 'publish', $post );
		}
	}

	/**
	 * Solo los comentarios aprobados cambian la página (el spam no).
	 *
	 * @param int        $comment_id ID.
	 * @param int|string $approved   Estado.
	 */
	public static function on_comment_post( $comment_id, $approved ) {
		if ( 1 === (int) $approved ) {
			self::schedule_purge();
		}
	}

	/**
	 * Aprobar o desaprobar un comentario.
	 *
	 * @param string $new_status Nuevo.
	 * @param string $old_status Anterior.
	 */
	public static function on_comment_status( $new_status, $old_status ) {
		if ( 'approved' === $new_status || 'approved' === $old_status ) {
			self::schedule_purge();
		}
	}

	/**
	 * Agrupa varios vaciados en uno solo al final del pedido.
	 */
	public static function schedule_purge() {
		if ( self::$purge_scheduled ) {
			return;
		}
		self::$purge_scheduled = true;
		add_action( 'shutdown', array( __CLASS__, 'purge_all' ), 1 );
	}

	/**
	 * ¿Hace falta capturar la salida de esta página?
	 *
	 * @return bool
	 */
	private static function buffer_needed() {
		if ( Exero_Cache_Minify::html_active() ) {
			return true;
		}
		return Exero_Cache_Settings::get( 'page_cache' ) && exero_cache_request_allowed();
	}

	/**
	 * Pide a WordPress el HTML final de la página.
	 *
	 * The plugin does not open an output buffer of its own. It relies on the
	 * template enhancement output buffer (WordPress 6.9+): core starts that
	 * buffer, and closes it, when one of these hooks has a callback.
	 */
	public static function register_output_hooks() {
		if ( ! self::buffer_needed() ) {
			return;
		}
		// That buffer is optional and some plugins switch it off for the whole
		// site. A page that has to be cached or minified needs it, so it is
		// requested here, for this request only.
		add_filter( 'wp_should_output_buffer_template_for_enhancement', '__return_true', PHP_INT_MAX );
		add_filter( 'wp_template_enhancement_output_buffer', array( __CLASS__, 'filter_output' ), 1000 );
		add_action( 'wp_finalized_template_enhancement_output_buffer', array( __CLASS__, 'store_output' ), 1000 );
	}

	/**
	 * ¿Es una página HTML completa?
	 *
	 * @param mixed $html HTML.
	 * @return bool
	 */
	private static function is_full_page( $html ) {
		if ( ! is_string( $html ) || strlen( $html ) < 255 ) {
			return false;
		}
		return false !== stripos( $html, '</html>' ) && self::is_html_response();
	}

	/**
	 * Recibe el HTML final y lo minifica (si corresponde).
	 * Acá no se imprime nada ni se abre ningún búfer.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function filter_output( $html ) {
		if ( self::is_full_page( $html ) && Exero_Cache_Minify::html_active() ) {
			$html = Exero_Cache_Minify::minify_html( $html );
		}
		return $html;
	}

	/**
	 * Guarda la página terminada, tal como la recibe el visitante.
	 *
	 * @param string $html HTML.
	 */
	public static function store_output( $html ) {
		if ( self::is_full_page( $html ) && self::should_save() ) {
			self::save( $html );
		}
	}

	/**
	 * ¿La respuesta es HTML?
	 *
	 * @return bool
	 */
	private static function is_html_response() {
		foreach ( headers_list() as $header ) {
			if ( 0 === stripos( $header, 'content-type:' ) && false === stripos( $header, 'text/html' ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Todas las condiciones para guardar la página.
	 *
	 * @return bool
	 */
	private static function should_save() {
		if ( ! Exero_Cache_Settings::get( 'page_cache' ) || ! exero_cache_request_allowed() ) {
			return false;
		}
		if ( 200 !== http_response_code() || is_user_logged_in() ) {
			return false;
		}
		if ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) {
			return false;
		}
		if ( is_admin() || is_feed() || is_search() || is_preview() || is_404() || is_trackback() || is_robots() || is_customize_preview() ) {
			return false;
		}
		if ( is_singular() && post_password_required() ) {
			return false;
		}
		if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) {
			return false;
		}
		foreach ( headers_list() as $header ) {
			// Una respuesta que entrega cookies es personal.
			if ( 0 === stripos( $header, 'set-cookie:' ) ) {
				return false;
			}
			// Otro plugin pidió expresamente que esta página no se guarde.
			if ( 0 === stripos( $header, 'cache-control:' ) && preg_match( '/no-store|no-cache|private/i', $header ) ) {
				return false;
			}
		}
		/**
		 * Última palabra sobre si la página actual se guarda en caché.
		 *
		 * @param bool $save Guardar o no.
		 */
		return (bool) apply_filters( 'exero_cache_should_save', true );
	}

	/**
	 * Guarda la página.
	 *
	 * @param string $html HTML.
	 */
	private static function save( $html ) {
		$file = exero_cache_file_for_request( exero_cache_read_config() );
		if ( ! $file ) {
			return;
		}
		if ( ! wp_mkdir_p( dirname( $file ) ) ) {
			return;
		}
		$stamp = "\n<!-- Exero Cache Pro: page cached on " . gmdate( 'Y-m-d H:i:s' ) . ' UTC -->';
		self::write_file( $file, $html . $stamp );
	}

	/**
	 * Escritura segura: primero a un temporal y después se renombra.
	 *
	 * @param string $file    Ruta.
	 * @param string $content Contenido.
	 * @return bool
	 */
	public static function write_file( $file, $content ) {
		$tmp = $file . '.' . uniqid( '', true ) . '.tmp';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Atomic write: temporary file, then rename.
		if ( false === file_put_contents( $tmp, $content, LOCK_EX ) ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic replace of a file the plugin just wrote.
		if ( ! rename( $tmp, $file ) ) {
			wp_delete_file( $tmp );
			return false;
		}
		// Los archivos PHP (configuración, advanced-cache.php) pueden quedar en la
		// memoria de OPcache: se avisa que cambiaron.
		if ( '.php' === substr( $file, -4 ) && function_exists( 'wp_opcache_invalidate' ) ) {
			wp_opcache_invalidate( $file, true );
		}
		return true;
	}

	/**
	 * Evita el listado de carpetas.
	 *
	 * @param string $dir Carpeta.
	 */
	public static function protect_dir( $dir ) {
		$index = trailingslashit( $dir ) . 'index.php';
		if ( ! file_exists( $index ) ) {
			self::write_file( $index, "<?php\n// Silence is golden.\n" );
		}
	}

	/**
	 * Vacía toda la caché (páginas y archivos minificados, siempre juntos).
	 */
	public static function purge_all() {
		if ( self::$shutting_down ) {
			return;
		}
		$base = exero_cache_base_dir();
		self::rrmdir( $base . '/pages' );
		self::rrmdir( $base . '/min' );
		foreach ( array( $base, $base . '/pages', $base . '/min' ) as $dir ) {
			if ( wp_mkdir_p( $dir ) ) {
				self::protect_dir( $dir );
			}
		}
		do_action( 'exero_cache_purged' );
	}

	/**
	 * Borra una carpeta, solo si está dentro de la carpeta de caché.
	 *
	 * @param string $dir Carpeta.
	 */
	public static function rrmdir( $dir ) {
		$base = realpath( exero_cache_base_dir() );
		$real = realpath( $dir );
		if ( ! $base || ! $real || ! is_dir( $real ) ) {
			return;
		}
		if ( $real !== $base && 0 !== strpos( $real, $base . DIRECTORY_SEPARATOR ) ) {
			return;
		}
		$items = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $real, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $items as $item ) {
			if ( $item->isDir() && ! $item->isLink() ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged -- If another request just wrote to the folder, it is left for the next cleanup.
				@rmdir( $item->getPathname() );
			} else {
				wp_delete_file( $item->getPathname() );
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged -- Same as above.
		@rmdir( $real );
	}

	/**
	 * Limpieza diaria: páginas vencidas y minificados viejos.
	 */
	public static function cleanup() {
		$base     = exero_cache_base_dir();
		$lifetime = (int) Exero_Cache_Settings::get( 'lifetime' ) * HOUR_IN_SECONDS;

		foreach ( self::files( $base . '/pages' ) as $file ) {
			$age = time() - (int) filemtime( $file );
			if ( '.html' === substr( $file, -5 ) && $age > $lifetime ) {
				wp_delete_file( $file );
			} elseif ( '.tmp' === substr( $file, -4 ) && $age > HOUR_IN_SECONDS ) {
				wp_delete_file( $file ); // Resto de una escritura interrumpida.
			}
		}

		// Si hay minificados de más de 30 días, se renueva todo junto para no
		// dejar páginas apuntando a archivos borrados.
		foreach ( self::files( $base . '/min' ) as $file ) {
			if ( 'index.php' !== basename( $file ) && ( time() - filemtime( $file ) ) > 30 * DAY_IN_SECONDS ) {
				self::purge_all();
				return;
			}
		}
	}

	/**
	 * Lista de archivos de una carpeta (con tope).
	 *
	 * @param string $dir   Carpeta.
	 * @param int    $limit Tope.
	 * @return array
	 */
	public static function files( $dir, $limit = 50000 ) {
		$out = array();
		if ( ! is_dir( $dir ) ) {
			return $out;
		}
		$items = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $items as $item ) {
			if ( $item->isFile() ) {
				$out[] = $item->getPathname();
				if ( count( $out ) >= $limit ) {
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Estadísticas para el panel.
	 *
	 * @return array
	 */
	public static function stats() {
		$base  = exero_cache_base_dir();
		$stats = array(
			'pages'      => 0,
			'pages_size' => 0,
			'min'        => 0,
			'min_size'   => 0,
		);
		foreach ( self::files( $base . '/pages' ) as $file ) {
			if ( '.html' === substr( $file, -5 ) ) {
				++$stats['pages'];
				$stats['pages_size'] += (int) filesize( $file );
			}
		}
		foreach ( self::files( $base . '/min' ) as $file ) {
			if ( preg_match( '/\.(css|js)$/', $file ) ) {
				++$stats['min'];
				$stats['min_size'] += (int) filesize( $file );
			}
		}
		return $stats;
	}
}

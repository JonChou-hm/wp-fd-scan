<?php
/**
 * Optimización de imágenes con las herramientas que ya trae WordPress
 * (GD o Imagick). Todo queda en el propio servidor: sin servicios externos.
 *
 * @package ExeroCache
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Imágenes.
 */
class Exero_Cache_Images {

	const META = '_exero_img';

	/**
	 * Estadísticas ya calculadas en este pedido.
	 *
	 * @var array|null
	 */
	private static $stats = null;

	/**
	 * Engancha los filtros.
	 */
	public static function init() {
		$s = Exero_Cache_Settings::all();

		if ( $s['img_compress'] ) {
			add_filter( 'wp_editor_set_quality', array( __CLASS__, 'quality' ), 20, 2 );
			add_filter( 'wp_handle_upload', array( __CLASS__, 'compress_upload' ), 20 );
		}

		add_filter( 'big_image_size_threshold', array( __CLASS__, 'threshold' ), 20 );

		if ( $s['img_webp'] ) {
			add_filter( 'image_editor_output_format', array( __CLASS__, 'webp_format' ) );
		}

		add_filter( 'wp_generate_attachment_metadata', array( __CLASS__, 'mark_new_upload' ), 20, 3 );
		add_action( 'wp_ajax_exero_cache_bulk_images', array( __CLASS__, 'ajax_bulk' ) );
	}

	/**
	 * Calidad de compresión para JPEG y WebP.
	 *
	 * @param int    $quality Calidad.
	 * @param string $mime    Tipo.
	 * @return int
	 */
	public static function quality( $quality, $mime = '' ) {
		if ( in_array( $mime, array( 'image/jpeg', 'image/webp' ), true ) ) {
			return (int) Exero_Cache_Settings::get( 'img_quality' );
		}
		return $quality;
	}

	/**
	 * Ancho máximo de las imágenes subidas (0 = sin límite).
	 *
	 * @param int|false $threshold Valor de WordPress.
	 * @return int|false
	 */
	public static function threshold( $threshold ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Filter signature; the value comes from the plugin setting.
		$width = (int) Exero_Cache_Settings::get( 'img_max_width' );
		return $width > 0 ? $width : false;
	}

	/**
	 * ¿El servidor puede generar WebP?
	 *
	 * @return bool
	 */
	public static function webp_supported() {
		static $ok = null;
		if ( null === $ok ) {
			$ok = wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
		}
		return $ok;
	}

	/**
	 * Los tamaños nuevos de JPEG y PNG se generan en WebP.
	 *
	 * @param array $formats Formatos.
	 * @return array
	 */
	public static function webp_format( $formats ) {
		if ( self::webp_supported() ) {
			$formats['image/jpeg'] = 'image/webp';
			$formats['image/png']  = 'image/webp';
		}
		return $formats;
	}

	/**
	 * Comprime la imagen original al subirla.
	 *
	 * @param array $upload Datos de la subida.
	 * @return array
	 */
	public static function compress_upload( $upload ) {
		if ( empty( $upload['file'] ) || empty( $upload['type'] ) || ! empty( $upload['error'] ) ) {
			return $upload;
		}
		if ( ! in_array( $upload['type'], array( 'image/jpeg', 'image/png' ), true ) ) {
			return $upload;
		}

		// Si supera el ancho máximo, WordPress ya genera una copia reducida y comprimida.
		$max  = (int) Exero_Cache_Settings::get( 'img_max_width' );
		$info = @getimagesize( $upload['file'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A corrupt upload must not print a warning; the result is checked below.
		if ( $max > 0 && $info && ( $info[0] > $max || $info[1] > $max ) ) {
			return $upload;
		}

		self::recompress_file( $upload['file'], $upload['type'] );
		return $upload;
	}

	/**
	 * Las imágenes subidas con el plugin activo ya quedan optimizadas.
	 *
	 * @param array  $metadata      Metadatos.
	 * @param int    $attachment_id ID.
	 * @param string $context       "create" al subir; "update" al regenerar miniaturas.
	 * @return array
	 */
	public static function mark_new_upload( $metadata, $attachment_id, $context = 'create' ) {
		if ( 'create' !== $context ) {
			return $metadata;
		}
		if ( Exero_Cache_Settings::get( 'img_compress' ) && wp_attachment_is_image( $attachment_id ) && ! get_post_meta( $attachment_id, self::META, true ) ) {
			update_post_meta( $attachment_id, self::META, 0 );
		}
		return $metadata;
	}

	/**
	 * Recomprime un archivo en su mismo formato. Solo lo reemplaza si el
	 * resultado pesa al menos un 5% menos.
	 *
	 * @param string $path Ruta.
	 * @param string $mime Tipo anotado (se verifica contra el archivo real).
	 * @return int Bytes ahorrados.
	 */
	public static function recompress_file( $path, $mime = '' ) {
		if ( ! is_file( $path ) || ! wp_is_writable( $path ) ) {
			return 0;
		}
		// Se mira el contenido real del archivo, no lo que diga la biblioteca:
		// con WebP activado puede haber un archivo .webp anotado como JPEG.
		$mime = wp_get_image_mime( $path );
		if ( ! in_array( $mime, array( 'image/jpeg', 'image/png' ), true ) ) {
			return 0;
		}
		$before = (int) filesize( $path );
		if ( $before < 20 * KB_IN_BYTES ) {
			return 0;
		}

		$editor = wp_get_image_editor( $path );
		if ( is_wp_error( $editor ) ) {
			return 0;
		}

		// Las fotos de celular traen la orientación en los datos EXIF: se aplica
		// antes de guardar para que no queden giradas.
		if ( method_exists( $editor, 'maybe_exif_rotate' ) ) {
			$editor->maybe_exif_rotate();
		}
		$editor->set_quality( (int) Exero_Cache_Settings::get( 'img_quality' ) );

		// Se guarda en el mismo formato (sin pasar a WebP).
		$had_webp = has_filter( 'image_editor_output_format', array( __CLASS__, 'webp_format' ) );
		if ( $had_webp ) {
			remove_filter( 'image_editor_output_format', array( __CLASS__, 'webp_format' ) );
		}
		$tmp   = trailingslashit( dirname( $path ) ) . 'exero-tmp-' . wp_generate_password( 6, false ) . '-' . basename( $path );
		$saved = $editor->save( $tmp, $mime );
		if ( $had_webp ) {
			add_filter( 'image_editor_output_format', array( __CLASS__, 'webp_format' ) );
		}

		if ( is_wp_error( $saved ) || empty( $saved['path'] ) || ! is_file( $saved['path'] ) ) {
			return 0;
		}

		clearstatcache( true, $saved['path'] );
		$after = (int) filesize( $saved['path'] );
		if ( $after > 0 && $after < $before * 0.95 ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic replace of a file the plugin just wrote.
			if ( rename( $saved['path'], $path ) ) {
				clearstatcache( true, $path );
				return $before - $after;
			}
		}
		wp_delete_file( $saved['path'] );
		return 0;
	}

	/**
	 * Optimiza una imagen ya subida (archivo principal + tamaños).
	 * Las URLs no cambian.
	 *
	 * @param int $id ID del adjunto.
	 * @return int Bytes ahorrados.
	 */
	public static function optimize_attachment( $id ) {
		self::$stats = null;

		// Se marca ANTES de procesar: si una imagen demasiado grande agota la
		// memoria del servidor, la optimización masiva la saltea y sigue con
		// la próxima en vez de trabarse siempre en la misma.
		update_post_meta( $id, self::META, 0 );

		$file = get_attached_file( $id );
		if ( ! $file || ! is_file( $file ) ) {
			return 0;
		}

		$meta  = wp_get_attachment_metadata( $id );
		$mime  = get_post_mime_type( $id );
		$dir   = trailingslashit( dirname( $file ) );
		$saved = 0;

		$bytes  = self::recompress_file( $file, $mime );
		$saved += $bytes;
		if ( $bytes && is_array( $meta ) && isset( $meta['filesize'] ) ) {
			$meta['filesize'] = (int) filesize( $file );
		}

		if ( is_array( $meta ) && ! empty( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $key => $size ) {
				if ( empty( $size['file'] ) ) {
					continue;
				}
				$size_mime = ! empty( $size['mime-type'] ) ? $size['mime-type'] : $mime;
				$path      = $dir . wp_basename( $size['file'] );
				$bytes     = self::recompress_file( $path, $size_mime );
				$saved    += $bytes;
				if ( $bytes && isset( $meta['sizes'][ $key ]['filesize'] ) ) {
					$meta['sizes'][ $key ]['filesize'] = (int) filesize( $path );
				}
			}
		}

		if ( $saved ) {
			if ( is_array( $meta ) ) {
				wp_update_attachment_metadata( $id, $meta );
			}
			update_post_meta( $id, self::META, $saved );
		}
		return $saved;
	}

	/**
	 * Consulta de imágenes pendientes.
	 *
	 * @param int $limit Cantidad.
	 * @return WP_Query
	 */
	private static function pending_query( $limit ) {
		return new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => array( 'image/jpeg', 'image/png' ),
				'posts_per_page' => $limit,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'DESC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only query that reads one row at a time.
				'meta_query'     => array(
					array(
						'key'     => self::META,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
	}

	/**
	 * Estadísticas para el panel.
	 *
	 * @return array
	 */
	public static function stats() {
		global $wpdb;
		if ( null !== self::$stats ) {
			return self::$stats;
		}
		$pending = self::pending_query( 1 )->found_posts;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Single prepared aggregate query; the result is kept for the rest of the request.
		$row         = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS total, SUM(CAST(meta_value AS UNSIGNED)) AS saved FROM {$wpdb->postmeta} WHERE meta_key = %s", self::META ) );
		self::$stats = array(
			'pending' => (int) $pending,
			'done'    => $row ? (int) $row->total : 0,
			'saved'   => $row ? (int) $row->saved : 0,
		);
		return self::$stats;
	}

	/**
	 * Optimización masiva: procesa de a una imagen por pedido para no
	 * sobrecargar el servidor.
	 */
	public static function ajax_bulk() {
		check_ajax_referer( 'exero_cache_bulk', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'exero-cache-pro' ) ), 403 );
		}
		$query = self::pending_query( 1 );
		$saved = 0;
		foreach ( $query->posts as $id ) {
			$saved += self::optimize_attachment( (int) $id );
		}

		wp_send_json_success(
			array(
				'done'      => count( $query->posts ),
				'saved'     => $saved,
				'remaining' => max( 0, (int) $query->found_posts - count( $query->posts ) ),
			)
		);
	}
}

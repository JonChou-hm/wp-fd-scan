<?php
/**
 * Registro de consentimientos: versiones de los textos legales, constancia de cada aceptación y
 * exportación a CSV.
 *
 * Cada aceptación se guarda en los metadatos del objeto al que pertenece —el comentario, el
 * cliente o el pedido— y apunta a una versión de los textos. Las versiones viven en la opción
 * apg_rgpd_versiones con una copia literal de todo lo que se mostró, de modo que cambiar los
 * textos en los ajustes no altera lo que dice un consentimiento antiguo.
 *
 * @package APG_GDPR_texts_for_forms
 */

// Igual no deberías poder abrirme.
defined( 'ABSPATH' ) || exit;

/*
 * Claves de los metadatos. La primera y la de la fecha son las que ya escribía la 1.0.0 en los
 * pedidos del bloque Finalizar compra, así que esos pedidos siguen apareciendo en la exportación,
 * sólo que sin versión: entonces no se guardaba.
 */
define( 'APG_RGPD_META_CONSENTIMIENTO', '_apg_rgpd_consentimiento' );
define( 'APG_RGPD_META_FECHA', '_apg_rgpd_consentimiento_fecha' );
define( 'APG_RGPD_META_FORMULARIO', '_apg_rgpd_consentimiento_formulario' );
define( 'APG_RGPD_META_VERSION', '_apg_rgpd_consentimiento_version' );
define( 'APG_RGPD_META_HUELLA', '_apg_rgpd_consentimiento_huella' );

/**
 * Formularios en los que el plugin pide y registra la aceptación.
 *
 * @return array Clave del formulario => array( 'nombre' => etiqueta, 'finalidad' => clave del texto de finalidades ).
 */
function apg_rgpd_formularios_consentimiento() {
	return array(
		'comments'                   => array(
			'nombre'    => __( 'Comments', 'apg-gdpr-texts-for-forms' ),
			'finalidad' => 'comentarios',
		),
		'woocommerce_registration'   => array(
			'nombre'    => __( 'WooCommerce registration', 'apg-gdpr-texts-for-forms' ),
			'finalidad' => 'woocommerce',
		),
		'woocommerce_checkout'       => array(
			'nombre'    => __( 'Checkout', 'apg-gdpr-texts-for-forms' ),
			'finalidad' => 'woocommerce',
		),
		'woocommerce_checkout_block' => array(
			'nombre'    => __( 'Checkout block', 'apg-gdpr-texts-for-forms' ),
			'finalidad' => 'woocommerce',
		),
	);
}

/**
 * Pasa un texto de apg_rgpd_dame_textos(), que llega con entidades, a texto plano.
 *
 * @param string $texto Texto con entidades HTML.
 * @return string
 */
function apg_rgpd_texto_plano( $texto ) {
	return trim( html_entity_decode( wp_strip_all_tags( (string) $texto ), ENT_QUOTES, 'UTF-8' ) );
}

/**
 * Copia literal de los textos que se muestran ahora mismo, en el idioma de la petición.
 *
 * El enlace a la política de privacidad se guarda con su dirección, porque también forma parte de
 * lo que se informó y puede cambiar. Se incluye si el bloque de información estaba visible: con él
 * apagado, el visitante sólo leyó la casilla.
 *
 * @return array
 */
function apg_rgpd_instantanea_textos() {
	global $apg_rgpd_settings;

	$textos = apg_rgpd_dame_textos();

	$enlace     = apg_rgpd_privacy_link();
	$privacidad = apg_rgpd_texto_plano( $enlace );
	if ( preg_match( '/href=["\']([^"\']+)["\']/i', $enlace, $direccion ) ) {
		$privacidad .= ' (' . html_entity_decode( $direccion[1], ENT_QUOTES, 'UTF-8' ) . ')';
	}

	$instantanea = array(
		'bloque' => ! isset( $apg_rgpd_settings['mostrar_textos'] ) || (bool) $apg_rgpd_settings['mostrar_textos'],
	);

	foreach ( array( 'titulo', 'conformidad', 'responsable', 'empresa', 'fines', 'comentarios', 'woocommerce', 'contacto', 'derechos', 'acceso', 'checkbox' ) as $clave ) {
		$instantanea[ $clave ] = apg_rgpd_texto_plano( $textos[ $clave ] );
	}

	$instantanea['acceso'] = trim( str_replace( '[privacy_policy]', $privacidad, $instantanea['acceso'] ) );

	return $instantanea;
}

/**
 * Devuelve la versión de los textos que se muestran ahora y la crea si es nueva.
 *
 * La versión se identifica por la huella de la copia literal, no por la fecha del último guardado
 * de los ajustes: así cuenta también lo que cambia sin pasar por ellos —la traducción de un texto
 * por defecto, la dirección de la página de privacidad— y, con WPML, cada idioma tiene su versión
 * en lugar de alternar entre dos números según quién comente. Se busca la huella entre todas las
 * versiones, de modo que volver a un texto anterior reutiliza su número.
 *
 * @return array array( 'version' => int, 'huella' => string ).
 */
function apg_rgpd_version_textos() {
	$instantanea = apg_rgpd_instantanea_textos();
	$huella      = hash( 'sha256', (string) wp_json_encode( $instantanea, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );

	$versiones = get_option( 'apg_rgpd_versiones', array() );
	if ( ! is_array( $versiones ) ) {
		$versiones = array();
	}

	foreach ( $versiones as $numero => $version ) {
		if ( isset( $version['huella'] ) && hash_equals( $version['huella'], $huella ) ) {
			return array(
				'version' => (int) $numero,
				'huella'  => $huella,
			);
		}
	}

	$numero               = $versiones ? max( array_map( 'intval', array_keys( $versiones ) ) ) + 1 : 1;
	$versiones[ $numero ] = array(
		'huella' => $huella,
		'fecha'  => gmdate( 'Y-m-d H:i:s' ),
		'textos' => $instantanea,
	);

	// Sin carga automática: sólo se lee al registrar un consentimiento y al exportar.
	if ( false === get_option( 'apg_rgpd_versiones', false ) ) {
		add_option( 'apg_rgpd_versiones', $versiones, '', false );
	} else {
		update_option( 'apg_rgpd_versiones', $versiones, false );
	}

	return array(
		'version' => $numero,
		'huella'  => $huella,
	);
}

/**
 * Compone el texto que vio el visitante tal y como se pinta: el bloque línea a línea y la casilla.
 *
 * @param array  $textos     Copia literal guardada en la versión.
 * @param string $formulario Clave del formulario.
 * @return string
 */
function apg_rgpd_texto_mostrado( $textos, $formulario ) {
	$formularios = apg_rgpd_formularios_consentimiento();
	$finalidad   = isset( $formularios[ $formulario ] ) ? $formularios[ $formulario ]['finalidad'] : 'contacto';
	$lineas      = array();

	if ( ! empty( $textos['bloque'] ) ) {
		$lineas[] = $textos['titulo'] . ': ' . $textos['conformidad'] . ':';
		$lineas[] = $textos['responsable'] . ': ' . $textos['empresa'] . '.';
		$lineas[] = $textos['fines'] . ': ' . $textos[ $finalidad ];
		$lineas[] = $textos['derechos'] . ': ' . $textos['acceso'];
	}

	$lineas[] = '[x] ' . $textos['checkbox'];

	return implode( "\n", $lineas );
}

/**
 * Datos del consentimiento que se acaba de dar, listos para guardar en metadatos.
 *
 * @param string $formulario Clave del formulario.
 * @return array Clave del metadato => valor.
 */
function apg_rgpd_datos_consentimiento( $formulario ) {
	$version = apg_rgpd_version_textos();

	return array(
		APG_RGPD_META_CONSENTIMIENTO => 'yes',
		APG_RGPD_META_FECHA          => gmdate( 'Y-m-d H:i:s' ),
		APG_RGPD_META_FORMULARIO     => $formulario,
		APG_RGPD_META_VERSION        => $version['version'],
		APG_RGPD_META_HUELLA         => $version['huella'],
	);
}

/**
 * Deja constancia de la aceptación en un comentario.
 *
 * @param int $comentario_id ID del comentario recién creado.
 * @return void
 */
function apg_rgpd_registra_consentimiento_comentario( $comentario_id ) {
	if ( ! apg_rgpd_gestiona_comentarios_nativos() ) {
		return;
	}

	/*
	 * comment_post también salta en las respuestas desde la administración, que no muestran la
	 * casilla: sólo se registra cuando llega marcada. Sin nonce por el mismo motivo que en
	 * apg_valida_comentario(): el núcleo no emite ninguno para los comentarios públicos.
	 */
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- comment_post sale de wp_handle_comment_submission(), sin nonce en el núcleo: wp-comments-post.php:25 -> wp-includes/comment.php:4262 -> wp_new_comment(), comment.php:2595 (WP 7.2).
	$privacidad = isset( $_POST['privacy'] ) ? sanitize_text_field( wp_unslash( $_POST['privacy'] ) ) : '';
	if ( 'privacy-key' !== $privacidad ) {
		return;
	}

	foreach ( apg_rgpd_datos_consentimiento( 'comments' ) as $clave => $valor ) {
		update_comment_meta( $comentario_id, $clave, $valor );
	}
}
add_action( 'comment_post', 'apg_rgpd_registra_consentimiento_comentario' );

/**
 * Exporta el registro de consentimientos a CSV.
 *
 * Se recorre por lotes cada origen —comentarios, clientes y pedidos— y se escribe sobre la marcha,
 * para que una tienda con muchos pedidos no agote la memoria.
 *
 * @return void
 */
function apg_rgpd_exporta_consentimientos() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to export the consent log.', 'apg-gdpr-texts-for-forms' ), '', array( 'response' => 403 ) );
	}

	check_admin_referer( 'apg_rgpd_exporta_consentimientos' );

	$versiones = get_option( 'apg_rgpd_versiones', array() );
	$versiones = is_array( $versiones ) ? $versiones : array();

	nocache_headers();
	header( 'Content-Type: text/csv; charset=UTF-8' );
	header( 'Content-Disposition: attachment; filename="gdpr-consents-' . gmdate( 'Y-m-d' ) . '.csv"' );

	$salida = fopen( 'php://output', 'w' );

	// BOM para que las hojas de cálculo abran el fichero como UTF-8.
	fwrite( $salida, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Flujo de salida de la descarga, no un fichero.

	apg_rgpd_fputcsv_seguro(
		$salida,
		array(
			__( 'Date (UTC)', 'apg-gdpr-texts-for-forms' ),
			__( 'Form', 'apg-gdpr-texts-for-forms' ),
			__( 'Reference', 'apg-gdpr-texts-for-forms' ),
			__( 'Email', 'apg-gdpr-texts-for-forms' ),
			__( 'Text version', 'apg-gdpr-texts-for-forms' ),
			__( 'Text shown', 'apg-gdpr-texts-for-forms' ),
			__( 'Text fingerprint (SHA-256)', 'apg-gdpr-texts-for-forms' ),
		)
	);

	$lote = 200;

	// Comentarios, incluidas las valoraciones de productos y los que están en spam o en la papelera:
	// el consentimiento se dio igual.
	$pagina = 0;
	do {
		$comentarios = get_comments(
			array(
				'meta_key'      => APG_RGPD_META_CONSENTIMIENTO, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Exportación lanzada a mano desde la administración.
				'status'        => 'any',
				/*
				 * Sin un argumento de tipo, ReviewsUtil::comments_clauses_without_product_reviews()
				 * de WooCommerce quita las valoraciones de producto de cualquier consulta hecha en la
				 * administración, y admin-post.php lo es. Con type__not_in deja la consulta como
				 * está; los tres tipos excluidos son internos de WooCommerce y nunca llevan casilla.
				 */
				'type__not_in'  => array( 'order_note', 'webhook_delivery', 'action_log' ),
				'orderby'       => 'comment_ID',
				'order'         => 'ASC',
				'number'        => $lote,
				'offset'        => $pagina * $lote,
				'no_found_rows' => true,
			)
		);

		foreach ( $comentarios as $comentario ) {
			apg_rgpd_fputcsv_seguro(
				$salida,
				apg_rgpd_fila_consentimiento(
					get_comment_meta( $comentario->comment_ID, '', true ),
					/* translators: %d: comment ID. */
					sprintf( __( 'Comment #%d', 'apg-gdpr-texts-for-forms' ), $comentario->comment_ID ),
					$comentario->comment_author_email,
					$versiones,
					'comments'
				)
			);
		}

		++$pagina;
		$quedan = count( $comentarios ) === $lote;
	} while ( $quedan );

	/*
	 * Clientes que aceptaron al registrarse. Sus datos van con el prefijo del sitio
	 * (update_user_option()), así que se buscan con ese mismo prefijo: en un multisitio, sólo los
	 * consentimientos dados en este sitio.
	 */
	global $wpdb;
	$prefijo = $wpdb->get_blog_prefix();
	$pagina  = 1;
	do {
		$usuarios = get_users(
			array(
				'meta_key' => $prefijo . APG_RGPD_META_CONSENTIMIENTO, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Exportación lanzada a mano desde la administración.
				'blog_id'  => 0,
				'orderby'  => 'ID',
				'order'    => 'ASC',
				'number'   => $lote,
				'paged'    => $pagina,
			)
		);

		foreach ( $usuarios as $usuario ) {
			$metadatos = array();
			foreach ( array( APG_RGPD_META_CONSENTIMIENTO, APG_RGPD_META_FECHA, APG_RGPD_META_FORMULARIO, APG_RGPD_META_VERSION, APG_RGPD_META_HUELLA ) as $clave ) {
				$metadatos[ $clave ] = array( get_user_option( $clave, $usuario->ID ) );
			}

			apg_rgpd_fputcsv_seguro(
				$salida,
				apg_rgpd_fila_consentimiento(
					$metadatos,
					/* translators: 1: user ID, 2: user login. */
					sprintf( __( 'User #%1$d (%2$s)', 'apg-gdpr-texts-for-forms' ), $usuario->ID, $usuario->user_login ),
					$usuario->user_email,
					$versiones,
					'woocommerce_registration'
				)
			);
		}

		++$pagina;
		$quedan = count( $usuarios ) === $lote;
	} while ( $quedan );

	if ( function_exists( 'wc_get_orders' ) ) {
		apg_rgpd_exporta_pedidos( $salida, $versiones, $lote );
	}

	fclose( $salida ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Flujo de salida de la descarga.
	exit;
}
add_action( 'admin_post_apg_rgpd_exporta_consentimientos', 'apg_rgpd_exporta_consentimientos' );

/**
 * Escribe en el CSV los pedidos con consentimiento.
 *
 * Con el almacén clásico de pedidos, wc_get_orders() no aplica meta_query y devuelve todos los
 * pedidos, así que ahí se buscan los ID con WP_Query sobre shop_order. Con HPOS sí la aplica. En
 * los dos casos se vuelve a comprobar el metadato antes de escribir la fila.
 *
 * @param resource $salida    Flujo del CSV.
 * @param array    $versiones Versiones de los textos.
 * @param int      $lote      Tamaño de cada lote.
 * @return void
 */
function apg_rgpd_exporta_pedidos( $salida, $versiones, $lote ) {
	$hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

	$pagina = 1;
	do {
		if ( $hpos ) {
			$ids = wc_get_orders(
				array(
					'type'       => 'shop_order',
					'status'     => 'any',
					'limit'      => $lote,
					'page'       => $pagina,
					'orderby'    => 'ID',
					'order'      => 'ASC',
					'return'     => 'ids',
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Exportación lanzada a mano desde la administración.
						array(
							'key'     => APG_RGPD_META_CONSENTIMIENTO,
							'compare' => 'EXISTS',
						),
					),
				)
			);
		} else {
			$ids = get_posts(
				array(
					'post_type'      => 'shop_order',
					'post_status'    => 'any',
					'posts_per_page' => $lote,
					'paged'          => $pagina,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'fields'         => 'ids',
					'meta_key'       => APG_RGPD_META_CONSENTIMIENTO, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Exportación lanzada a mano desde la administración.
				)
			);
		}

		foreach ( $ids as $id ) {
			$pedido = wc_get_order( $id );
			if ( ! $pedido || ! $pedido->get_meta( APG_RGPD_META_CONSENTIMIENTO ) ) {
				continue;
			}

			$metadatos = array();
			foreach ( array( APG_RGPD_META_CONSENTIMIENTO, APG_RGPD_META_FECHA, APG_RGPD_META_FORMULARIO, APG_RGPD_META_VERSION, APG_RGPD_META_HUELLA ) as $clave ) {
				$metadatos[ $clave ] = array( $pedido->get_meta( $clave ) );
			}

			apg_rgpd_fputcsv_seguro(
				$salida,
				apg_rgpd_fila_consentimiento(
					$metadatos,
					/* translators: %s: order number. */
					sprintf( __( 'Order #%s', 'apg-gdpr-texts-for-forms' ), $pedido->get_order_number() ),
					$pedido->get_billing_email(),
					$versiones,
					// Hasta la 1.3.0 sólo el bloque Finalizar compra guardaba el consentimiento.
					'woocommerce_checkout_block'
				)
			);
		}

		++$pagina;
		$quedan = count( $ids ) === $lote;
	} while ( $quedan );
}

/**
 * Compone una fila del CSV a partir de los metadatos de un objeto.
 *
 * El texto sólo se escribe si la huella guardada con el consentimiento coincide con la de la
 * versión: si la opción de versiones se hubiera perdido y vuelto a numerar, el número apuntaría a
 * otro texto, y es preferible decirlo a atribuir al visitante algo que no leyó.
 *
 * @param array  $metadatos  Metadatos en el formato de get_*_meta() sin clave: clave => array( valor ).
 * @param string $referencia Referencia legible del objeto.
 * @param string $correo     Correo de quien aceptó.
 * @param array  $versiones  Versiones de los textos.
 * @param string $defecto    Formulario que se supone si el consentimiento no lo guardó.
 * @return array
 */
function apg_rgpd_fila_consentimiento( $metadatos, $referencia, $correo, $versiones, $defecto ) {
	$valor = static function ( $clave ) use ( $metadatos ) {
		return isset( $metadatos[ $clave ][0] ) ? (string) $metadatos[ $clave ][0] : '';
	};

	$formulario  = $valor( APG_RGPD_META_FORMULARIO );
	$formulario  = '' !== $formulario ? $formulario : $defecto;
	$formularios = apg_rgpd_formularios_consentimiento();
	$version     = $valor( APG_RGPD_META_VERSION );
	$huella      = $valor( APG_RGPD_META_HUELLA );

	if ( '' === $version ) {
		$texto = __( 'Not recorded: consent given before version 1.3.0 of the plugin.', 'apg-gdpr-texts-for-forms' );
	} elseif ( isset( $versiones[ (int) $version ]['huella'], $versiones[ (int) $version ]['textos'] ) && hash_equals( $versiones[ (int) $version ]['huella'], $huella ) ) {
		$texto = apg_rgpd_texto_mostrado( $versiones[ (int) $version ]['textos'], $formulario );
	} else {
		$texto = __( 'Not available: the stored version does not match its fingerprint.', 'apg-gdpr-texts-for-forms' );
	}

	return array(
		$valor( APG_RGPD_META_FECHA ),
		isset( $formularios[ $formulario ] ) ? $formularios[ $formulario ]['nombre'] : $formulario,
		$referencia,
		$correo,
		$version,
		$texto,
		$huella,
	);
}

/**
 * Escribe una fila del CSV neutralizando las fórmulas de hoja de cálculo.
 *
 * Mismo enfoque que apg_withdrawal_fputcsv_safe() en APG Withdrawal for WooCommerce, siguiendo la
 * recomendación de OWASP: una celda que empieza por =, +, -, @, tabulador o retorno de carro se
 * evaluaría como fórmula en Excel, Numbers o LibreOffice, así que se le antepone un apóstrofo.
 * Aquí importa de verdad: el nombre y el correo de un comentario los escribe cualquiera.
 *
 * @param resource $salida Flujo abierto.
 * @param array    $campos Valores de la fila.
 * @return void
 */
function apg_rgpd_fputcsv_seguro( $salida, array $campos ) {
	$peligrosos = array( '=', '+', '-', '@', "\t", "\r" );

	$campos = array_map(
		static function ( $campo ) use ( $peligrosos ) {
			$campo = (string) $campo;

			return ( '' !== $campo && in_array( $campo[0], $peligrosos, true ) ) ? "'" . $campo : $campo;
		},
		$campos
	);

	fputcsv( $salida, $campos, ',', '"', '\\' );
}

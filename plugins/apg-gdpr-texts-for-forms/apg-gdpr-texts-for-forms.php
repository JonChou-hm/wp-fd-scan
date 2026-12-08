<?php
/*
Plugin Name: APG GDPR texts for forms
Version: 1.3.0
Plugin URI: https://artprojectgroup.es/plugins-para-wordpress/apg-textos-rgpd-para-formularios
Description: Add GDPR texts for WordPress and WooCommerce forms.
Author URI: https://artprojectgroup.es/
Author: Art Project Group
License: GNU General Public License v3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html
Requires at least: 5.0
Requires PHP: 7.4
WC requires at least: 5.6
WC tested up to: 11.2.1
Text Domain: apg-gdpr-texts-for-forms
Domain Path: /languages

@package APG_GDPR_texts_for_forms
@category Core
@author Art Project Group
*/

// Igual no deberías poder abrirme.
defined( 'ABSPATH' ) || exit;

// Definimos constantes.
define( 'DIRECCION_apg_rgpd', plugin_basename( __FILE__ ) );
define( 'VERSION_apg_rgpd', '1.3.0' );

// Funciones generales de APG.
require_once __DIR__ . '/includes/admin/funciones-apg.php';

// Versiones de los textos, registro de consentimientos y exportación.
require_once __DIR__ . '/includes/consentimientos.php';

/**
 * Carga el dominio de traducción del plugin desde la carpeta de idiomas propia.
 *
 * @return void
 */
function apg_rgpd_load_textdomain() {
	if ( ! function_exists( 'load_textdomain' ) ) {
		return;
	}

	$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
	$locale = apply_filters( 'plugin_locale', $locale, 'apg-gdpr-texts-for-forms' );

	$mofile = dirname( __FILE__ ) . '/languages/apg-gdpr-texts-for-forms-' . $locale . '.mo';
	if ( is_readable( $mofile ) ) {
		load_textdomain( 'apg-gdpr-texts-for-forms', $mofile );
	}
}
add_action( 'plugins_loaded', 'apg_rgpd_load_textdomain' );

/**
 * Registra la opción de ajustes del plugin en el grupo 'apg_rgpd_settings_group'.
 *
 * @return void
 */
function apg_rgpd_registra_opciones() {
	register_setting(
		'apg_rgpd_settings_group',
		'apg_rgpd',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'apg_rgpd_limpia_opciones',
		)
	);
}
add_action( 'admin_init', 'apg_rgpd_registra_opciones' );

/**
 * Sanitiza en profundidad los campos de opciones.
 *
 * @param mixed $campos Valores recibidos desde el formulario de ajustes.
 * @return array Valores saneados.
 */
function apg_rgpd_limpia_opciones( $campos ) {
	if ( ! is_array( $campos ) ) {
		return array();
	}

	$limpios = map_deep( $campos, 'sanitize_textarea_field' );

	if ( isset( $campos['privacy_page_id'] ) ) {
		$limpios['privacy_page_id'] = absint( $campos['privacy_page_id'] );
	}

	if ( isset( $campos['privacy_custom_url'] ) ) {
		$limpios['privacy_custom_url'] = esc_url_raw( $campos['privacy_custom_url'] );
	}

	/*
	 * Opciones de estilo. Se guardan como enteros y como un color validado, nunca como CSS
	 * escrito a mano: así apg_rgpd_dame_css() sólo puede componer reglas con valores que ya son
	 * seguros y no hay nada que pueda cerrar la etiqueta <style>.
	 */
	/*
	 * Las medidas se validan contra un patrón cerrado (número más unidad conocida) en lugar de
	 * recortarlas: lo que no encaje se guarda vacío, y apg_rgpd_dame_css() lo resuelve con el
	 * valor por defecto. Ver apg_rgpd_valida_medida().
	 */
	if ( isset( $campos['css_tamano_cabecera'] ) ) {
		// Un tamaño de 0 dejaría el texto invisible, así que se guarda vacío y vuelve al de siempre.
		$medida                         = apg_rgpd_valida_medida( $campos['css_tamano_cabecera'] );
		$limpios['css_tamano_cabecera'] = ( 0.0 === (float) $medida ) ? '' : $medida;
	}

	if ( isset( $campos['css_tamano_texto'] ) ) {
		$medida                      = apg_rgpd_valida_medida( $campos['css_tamano_texto'] );
		$limpios['css_tamano_texto'] = ( 0.0 === (float) $medida ) ? '' : $medida;
	}

	if ( isset( $campos['css_color'] ) ) {
		// sanitize_hex_color() devuelve null si no es un color válido; se guarda vacío.
		$color                = sanitize_hex_color( trim( (string) $campos['css_color'] ) );
		$limpios['css_color'] = $color ? $color : '';
	}

	if ( isset( $campos['css_separacion'] ) ) {
		// Sin unidad se asumen píxeles, que es lo que se escribe en el 99 % de los casos.
		$limpios['css_separacion'] = apg_rgpd_valida_medida( $campos['css_separacion'], 'px' );
	}

	/*
	 * El formulario oculta campos según el contexto (página de privacidad ya configurada,
	 * comentarios cerrados, WooCommerce ausente). Esos campos no viajan en el POST y options.php
	 * sustituye la opción completa, así que sin esta fusión se borraban en silencio al guardar.
	 * Lo enviado siempre gana, de modo que vaciar un campo visible sigue funcionando.
	 */
	$guardados = get_option( 'apg_rgpd', array() );
	if ( ! is_array( $guardados ) ) {
		$guardados = array();
	}
	$limpios = array_merge( $guardados, $limpios );

	// La casilla se renderiza siempre: su ausencia significa desactivada, no «sin cambios».
	$limpios['mostrar_textos'] = isset( $campos['mostrar_textos'] ) ? 1 : 0;

	return $limpios;
}

/**
 * Añade la página de ajustes del plugin al menú de Administración.
 *
 * @return void
 */
function apg_rgpd_menu_administrador() {
	$pantalla = add_options_page( esc_attr__( 'Adaptation to GDPR', 'apg-gdpr-texts-for-forms' ), esc_attr__( 'Adaptation to GDPR', 'apg-gdpr-texts-for-forms' ), 'manage_options', 'apg-gdpr-texts-for-forms', 'apg_rgpd_formulario' );

	// Una pantalla que el usuario no puede abrir no se registra, y entonces no hay hook al que
	// colgar la ayuda.
	if ( $pantalla ) {
		require_once __DIR__ . '/includes/clases/class-apg-rgpd-help.php';
		add_action( 'load-' . $pantalla, array( 'APG_RGPD_Help', 'add_tabs' ) );
	}
}
add_action( 'admin_menu', 'apg_rgpd_menu_administrador' );

/**
 * Carga la plantilla del formulario de ajustes del plugin.
 *
 * @return void
 */
function apg_rgpd_formulario() {
	require __DIR__ . '/includes/formulario.php';
}

/**
 * Genera el bloque HTML con textos RGPD para formularios.
 *
 * @param string $tipo     Tipo de formulario ('comments'|'woocommerce'|'contact').
 * @param bool   $checkout Si se muestra en contexto de Checkout.
 * @param string $clase    Clase CSS adicional para el contenedor.
 * @return string HTML del bloque RGPD.
 */
function apg_carga_texto_rgpd( $tipo = 'contact', $checkout = false, $clase = '' ) {
	global $apg_rgpd_settings;

	$mostrar_textos = ! isset( $apg_rgpd_settings['mostrar_textos'] ) || (bool) $apg_rgpd_settings['mostrar_textos'];
	if ( ! $mostrar_textos ) {
		return '';
	}

	// Variables.
	$textos = apg_rgpd_dame_textos();

	// Carga el CSS y JavaScript necesario.
	add_action( 'wp_enqueue_scripts', 'apg_rgpd_enqueue_assets' );

	/*
	 * Clases.
	 *
	 * $clase llega del atributo class del shortcode [apg_rgpd], así que lo controla cualquiera
	 * que pueda escribir contenido: basta un colaborador. Sin escapar, un valor como
	 * '"><img src=x onerror=...>' cerraba el atributo y el div e inyectaba HTML en la página, y
	 * kses no lo impedía porque al guardar la entrada el shortcode es sólo texto: el marcado no
	 * existe hasta que do_shortcode() lo expande al pintar.
	 */
	$checkout = $checkout ? ' checkout' : '';
	$clase    = $clase ? ' ' . $clase : '';

	// Texto común.
	$rgpd  = '<div class="' . esc_attr( 'RGPD' . $clase ) . '">';
	$rgpd .= '<p class="datos' . $checkout . '"><strong>' . esc_attr( $textos['titulo'] ) . ':</strong> ' . esc_attr( $textos['conformidad'] ) . ': <span>(+)</span></p>';
	$rgpd .= '<ul class="informacion' . $checkout . '"><li><strong>' . esc_attr( $textos['responsable'] ) . ': </strong>' . esc_attr( $textos['empresa'] ) . '.</li>';
	/*
	 * Cambia la línea según el tipo de formulario.
	 *
	 * El tipo también llega del shortcode, así que se resuelve contra la lista de valores
	 * conocidos en lugar de compararlo uno por uno: con un valor desconocido —una errata, o
	 * «contacto» en castellano— el bloque se pintaba sin la línea de finalidades, que es
	 * justamente su contenido principal. Ahora cae en el valor por omisión.
	 */
	$finalidades = array(
		'comments'    => 'comentarios',
		'woocommerce' => 'woocommerce',
		'contact'     => 'contacto',
	);
	$finalidad   = isset( $finalidades[ $tipo ] ) ? $finalidades[ $tipo ] : 'contacto';

	$rgpd .= '<li><strong>' . esc_attr( $textos['fines'] ) . ': </strong>' . esc_attr( $textos[ $finalidad ] ) . '</li>';
	// Texto común.
	$rgpd .= '<li><strong>' . esc_attr( $textos['derechos'] ) . ': </strong>' . apg_rgpd_reemplaza_enlace( esc_attr( $textos['acceso'] ) ) . '</li></ul>';
	$rgpd .= '</div>';

	return $rgpd;
}
add_action( 'after_setup_theme', 'apg_carga_texto_rgpd' );

/**
 * Devuelve el enlace HTML a la política de privacidad según la configuración.
 *
 * @return string Enlace HTML o cadena vacía si no hay URL disponible.
 */
function apg_rgpd_privacy_link() {
	global $apg_rgpd_settings;

	$default_link = get_the_privacy_policy_link();
	if ( ! empty( $default_link ) ) {
		return $default_link;
	}

	$custom_url = isset( $apg_rgpd_settings['privacy_custom_url'] ) ? esc_url( $apg_rgpd_settings['privacy_custom_url'] ) : '';
	$page_id    = isset( $apg_rgpd_settings['privacy_page_id'] ) ? absint( $apg_rgpd_settings['privacy_page_id'] ) : 0;

	if ( ! empty( $custom_url ) ) {
		return '<a href="' . $custom_url . '">' . esc_html__( 'Privacy Policy', 'apg-gdpr-texts-for-forms' ) . '</a>';
	}

	if ( $page_id ) {
		$page_url = get_permalink( $page_id );
		if ( $page_url ) {
			$label = get_the_title( $page_id );
			$label = $label ? $label : esc_html__( 'Privacy Policy', 'apg-gdpr-texts-for-forms' );

			return '<a href="' . esc_url( $page_url ) . '">' . esc_html( $label ) . '</a>';
		}
	}

	return '';
}

/**
 * Sustituye el placeholder [privacy_policy] por el enlace a la política de privacidad.
 *
 * @param string $texto Texto de entrada que puede contener el marcador.
 * @return string Texto con el enlace sustituido.
 */
function apg_rgpd_reemplaza_enlace( $texto ) {
	return str_replace( '[privacy_policy]', apg_rgpd_privacy_link(), $texto );
}

/**
 * Registra y encola assets (CSS/JS) y añade estilos/scripts en línea para los textos RGPD.
 *
 * @return void
 */
function apg_rgpd_enqueue_assets() {
	global $apg_rgpd_settings;

	// Variables.
	$textos   = apg_rgpd_dame_textos();
	$cabecera = '<strong>' . esc_attr( $textos['titulo'] ) . ':</strong> ' . esc_attr( $textos['conformidad'] ) . ':';

	// Registra el CSS.
	wp_register_style( 'apg-rgpd-style', false, array(), VERSION_apg_rgpd );

	// Registra el JavaScript.
	wp_register_script( 'apg-rgpd-script', false, array( 'jquery' ), VERSION_apg_rgpd, true );

	// Encola.
	wp_enqueue_style( 'apg-rgpd-style' );
	wp_enqueue_script( 'apg-rgpd-script' );

	// Añade el CSS en línea, generado a partir de las opciones de estilo.
	wp_add_inline_style( 'apg-rgpd-style', apg_rgpd_dame_css() );

	/*
	 * Añade el JavaScript en línea.
	 *
	 * La cabecera se inyecta como literal JSON en lugar de interpolarse dentro de la cadena JS:
	 * así el valor no depende de que esc_attr() haya codificado las comillas y los signos de
	 * menor/mayor para no poder cerrar el literal ni la etiqueta <script>.
	 */
	$cabecera_js = wp_json_encode( $cabecera, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES );

	/*
	 * El manejador va delegado en el documento, no enganchado a cada cabecera.
	 *
	 * Así sobrevive a los repintados por AJAX de Finalizar compra sin reenganchar nada, que es
	 * para lo que existía un segundo script sobre el mismo elemento: entre los dos el bloque se
	 * abría y se cerraba en el mismo clic, de modo que en Finalizar compra clásico el cliente no
	 * llegaba a ver nunca la información.
	 */
	$js = "
    // RGPD en los formularios.
    var apg_rgpd_cabecera = {$cabecera_js};
    jQuery(document).on('click', '.RGPD p.datos', function() {
        var \$titulo = jQuery(this);
        // El bloque es el hermano del título, salvo en los comentarios y en las valoraciones de
        // productos, donde el tema lo deja fuera del contenedor.
        var \$informacion = \$titulo.next('ul.informacion');

        if (!\$informacion.length) {
            \$informacion = \$titulo.parent().next('ul.informacion');
        }

        \$informacion.toggle();
        \$titulo.html(apg_rgpd_cabecera + (\$informacion.is(':visible') ? ' <span>(-)</span>' : ' <span>(+)</span>'));
    });
    ";
	wp_add_inline_script( 'apg-rgpd-script', $js );
}

/**
 * Guarda en un transitorio semanal el HTML del formulario de Jetpack para reutilizarlo.
 *
 * @param string $jetpack Marcup original de Jetpack.
 * @return void
 */
function apg_rgpd_sobrescribiendo_jetpack( $jetpack ) {
	// Genera un temporal semanal.
	if ( false === get_transient( 'apg_rgpd_jetpack' ) ) {
		set_transient( 'apg_rgpd_jetpack', $jetpack, WEEK_IN_SECONDS );
	}

	/*
	 * Devuelve cadena vacía a propósito: apg_rgpd_campos_comentarios() vuelve a imprimir este
	 * marcado junto al bloque RGPD, así que dejarlo también en su posición original lo duplicaría.
	 * Antes se devolvía null de forma implícita, con el mismo efecto pero sin que se viera la
	 * intención y con aspecto de callback de filtro olvidado.
	 */
	return '';
}
add_filter( 'jetpack_comment_subscription_form', 'apg_rgpd_sobrescribiendo_jetpack' );

/**
 * Indica si la integración de comentarios nativa debe desactivarse por wpDiscuz.
 *
 * @return bool True cuando se detecta wpDiscuz activo o en el contexto de envío.
 */
function apg_rgpd_usa_wpdiscuz() {
	// Detección por constantes/clases del plugin.
	if ( defined( 'WPDISCUZ_VERSION' ) || defined( 'WPDISCUZ_DIR_PATH' ) || class_exists( 'WpdiscuzCore' ) ) {
		return true;
	}

	/*
	 * Aquí había una detección por $_POST['action'] === 'wpdaddcomment'. Esa rama solo era
	 * alcanzable cuando wpDiscuz NO está instalado (si lo está, la comprobación de arriba ya ha
	 * devuelto true), de modo que cualquiera podía enviar action=wpdaddcomment junto a un
	 * comentario nativo para que esta función devolviese true y apg_valida_comentario() se
	 * saltase la validación de consentimiento. Una decisión de seguridad no puede depender de
	 * un dato que envía quien hace la petición.
	 */
	return false;
}

/**
 * Indica si APG debe gestionar los comentarios nativos de WordPress.
 *
 * @return bool
 */
function apg_rgpd_gestiona_comentarios_nativos() {
	$gestiona = ! apg_rgpd_usa_wpdiscuz();

	/**
	 * Permite forzar (o desactivar) la integración en comentarios nativos.
	 *
	 * @param bool $gestiona Estado calculado.
	 */
	return (bool) apply_filters( 'apg_rgpd_gestiona_comentarios_nativos', $gestiona );
}

/**
 * Inserta textos y checkbox de privacidad en el formulario de comentarios.
 *
 * @param string $boton HTML del botón de enviar del formulario.
 * @return string HTML de campos de privacidad seguido del botón original.
 */
function apg_rgpd_campos_comentarios( $boton ) {
	if ( ! apg_rgpd_gestiona_comentarios_nativos() ) {
		return $boton;
	}

	// Variables.
	$textos = apg_rgpd_dame_textos();

	$campos  = get_transient( 'apg_rgpd_jetpack' );
	$campos .= apg_carga_texto_rgpd( 'comments' );
	$campos .= '<p class="comment-form-privacy"><input type="checkbox" name="privacy" id="privacy" value="privacy-key" style="width: auto; -moz-appearance: checkbox; -webkit-appearance: checkbox;" class="privacyBox" aria-required="true" required="required" /> ';
	$campos .= '<label class="privacy-label" id="privacy-label" for="privacy">' . esc_attr( $textos['checkbox'] ) . ' <span class="required">*</span></label>';
	$campos .= '</p>';

	return $campos . $boton;
}
add_filter( 'comment_form_submit_field', 'apg_rgpd_campos_comentarios' );

/**
 * Valida que el usuario haya aceptado la política de privacidad en comentarios.
 *
 * @return void
 */
function apg_valida_comentario() {
	if ( ! apg_rgpd_gestiona_comentarios_nativos() ) {
		return;
	}

	// Variables.
	$textos = apg_rgpd_dame_textos();

	/*
	 * Los comentarios nativos son públicos y el núcleo no emite ningún nonce para ellos:
	 * wp-comments-post.php:25 llama a wp_handle_comment_submission( wp_unslash( $_POST ) ) y es
	 * esa función la que dispara pre_comment_on_post (wp-includes/comment.php:4189 en WordPress 7.2). No hay nonce
	 * que verificar, de modo que la supresión siguiente es inevitable, no una comodidad.
	 */
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- pre_comment_on_post no tiene nonce en el núcleo: wp-comments-post.php:25 -> wp_handle_comment_submission(), wp-includes/comment.php:4189 (WP 7.2).
	$privacidad = isset( $_POST['privacy'] ) ? sanitize_text_field( wp_unslash( $_POST['privacy'] ) ) : '';

	if ( 'privacy-key' !== $privacidad ) {
		wp_die(
			'<p><strong>Error</strong>: ' . esc_attr( $textos['validacion'] ) . '</p>',
			esc_attr__( 'Comment Submission Failure', 'apg-gdpr-texts-for-forms' ),
			array(
				'response'  => 'require_valid_privacy',
				'back_link' => true,
			)
		);
	}
}
add_action( 'pre_comment_on_post', 'apg_valida_comentario', 10 );

/*
WooCommerce
*/
// ¿Está activo WooCommerce?
if ( ! function_exists( 'is_plugin_active' ) ) {
	include_once ABSPATH . 'wp-admin/includes/plugin.php';
}
/*
 * Se elimina la segunda condición que había aquí: is_network_only_plugin() no dice si el plugin
 * está activado en red, sino si su cabecera declara «Network: true»
 * (wp-admin/includes/plugin.php:605-611). WooCommerce no la declara, así que siempre era false;
 * además, en un multisitio sin WooCommerce activo forzaba un get_plugin_data() —lectura de
 * disco— en cada petición. La activación en red ya la cubre is_plugin_active(), que llama
 * internamente a is_plugin_active_for_network().
 */
if ( is_plugin_active( 'woocommerce/woocommerce.php' ) ) {
    /**
     * Declara compatibilidad con HPOS y bloques de carrito/checkout.
     *
     * @return void
     */
	add_action(
		'before_woocommerce_init',
		function() {
			if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
			}
		}
	);

    /**
     * Añade el bloque de textos RGPD y checkbox en el registro de WooCommerce.
     *
     * @return void
     */
	function apg_rgpd_registro_woocommerce() {
		// Variables.
		$textos = apg_rgpd_dame_textos();

		echo wp_kses_post( apg_carga_texto_rgpd( 'woocommerce' ) ) .
		'<p class="form-row">
            <label class="woocommerce-form__label woocommerce-form__label-for-checkbox">
                <input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox" name="privacy" id="privacy" value="privacy-key"> <span>' . esc_attr( $textos['checkbox'] ) . '</span> <abbr class="required" title="' . esc_attr__( 'required', 'apg-gdpr-texts-for-forms' ). '" style="text-decoration: none;">*</abbr>
            </label>
        </p>';
	}
	add_action( 'woocommerce_register_form', 'apg_rgpd_registro_woocommerce', 30 );

    /**
     * Valida la aceptación de privacidad en el registro de WooCommerce.
     *
     * @param WP_Error|string $validation_errors Errores previos o cadena vacía.
     * @param string          $username          Nombre de usuario propuesto.
     * @param string          $email             Email del usuario.
     * @return WP_Error Errores de validación (puede estar vacío).
     */
	function apg_rgpd_valida_registro( $validation_errors, $username, $email ) {
		/*
		 * woocommerce_registration_errors nace en wc_create_new_customer()
		 * (woocommerce/includes/wc-user-functions.php:134), a la que se llama desde siete contextos
		 * distintos: formulario de Mi cuenta, alta durante Finalizar compra clásico, Store API,
		 * confirmación de pedido por bloques, avisos de stock y el data store de clientes. La casilla
		 * sólo se pinta en los dos primeros, así que sólo se exige en ellos.
		 *
		 * Antes se exigía en todos, y el bloque Finalizar compra con «Crear una cuenta» fallaba
		 * siempre: la Store API no envía $_POST['privacy'] —su aceptación viaja en las extensiones y
		 * la valida apg_rgpd_valida_checkout_bloques()—, de modo que el pedido se rechazaba aunque
		 * el cliente hubiera marcado la casilla. Saltarse la comprobación quitando el nonce no
		 * sirve: los dos formularios verifican el suyo antes de llegar a crear el cliente.
		 */
		$aceptacion = apg_rgpd_aceptacion_woocommerce();
		if ( '' === $aceptacion['formulario'] ) {
			return $validation_errors;
		}

		// Variables.
		$textos = apg_rgpd_dame_textos();

		if ( ! $aceptacion['acepta'] ) {
			// Se acumula el error en lugar de sustituir el WP_Error recibido: reemplazarlo descartaba
			// los errores propios de WooCommerce (email ya registrado, contraseña débil...).
			if ( ! is_wp_error( $validation_errors ) ) {
				$validation_errors = new WP_Error();
			}

			$validation_errors->add( 'failed_verification', esc_attr( $textos['validacion'] ) );
		}

		return $validation_errors;
	}
	add_filter( 'woocommerce_registration_errors', 'apg_rgpd_valida_registro', 10, 3 );

	/**
	 * Aceptación de la casilla en los formularios de WooCommerce donde la pinta el plugin: el
	 * registro de Mi cuenta y Finalizar compra clásico.
	 *
	 * El formulario se reconoce por su nonce, y la casilla sólo se lee después de haberlo
	 * verificado, en esta misma función. Se aceptan los mismos campos que acepta WooCommerce:
	 * woocommerce-register-nonce o _wpnonce en el registro (WC_Form_Handler::process_registration(),
	 * woocommerce/includes/class-wc-form-handler.php:1359-1360), y
	 * woocommerce-process-checkout-nonce o _wpnonce en Finalizar compra
	 * (WC_Checkout::process_checkout()). Sin un nonce válido de uno de los dos, la petición viene
	 * de otro sitio —la Store API, un alta desde la administración— y no hay casilla que mirar.
	 *
	 * @return array array( 'formulario' => 'registration'|'checkout'|'', 'acepta' => bool ).
	 */
	function apg_rgpd_aceptacion_woocommerce() {
		$resultado = array(
			'formulario' => '',
			'acepta'     => false,
		);

		$nonces = array(
			'registration' => array( 'woocommerce-register', 'woocommerce-register-nonce' ),
			'checkout'     => array( 'woocommerce-process_checkout', 'woocommerce-process-checkout-nonce' ),
		);

		$respaldo = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';

		foreach ( $nonces as $formulario => $nonce ) {
			$valor = isset( $_REQUEST[ $nonce[1] ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $nonce[1] ] ) ) : $respaldo;

			if ( '' !== $valor && wp_verify_nonce( $valor, $nonce[0] ) ) {
				$resultado['formulario'] = $formulario;
				break;
			}
		}

		if ( '' === $resultado['formulario'] ) {
			return $resultado;
		}

		$privacidad          = isset( $_POST['privacy'] ) ? sanitize_text_field( wp_unslash( $_POST['privacy'] ) ) : '';
		$resultado['acepta'] = 'privacy-key' === $privacidad;

		return $resultado;
	}

	/**
	 * Deja constancia de la aceptación en el cliente que se registra desde Mi cuenta.
	 *
	 * El alta durante Finalizar compra no se apunta aquí: esa aceptación queda en el pedido, y
	 * apuntarla también en el cliente daría dos filas para un mismo consentimiento.
	 *
	 * @param int $cliente_id ID del cliente recién creado.
	 * @return void
	 */
	function apg_rgpd_registra_consentimiento_cliente( $cliente_id ) {
		$aceptacion = apg_rgpd_aceptacion_woocommerce();
		if ( 'registration' !== $aceptacion['formulario'] || ! $aceptacion['acepta'] ) {
			return;
		}

		/*
		 * update_user_option() y no update_user_meta(): los usuarios son de toda la red, y en un
		 * multisitio el consentimiento se da en un sitio concreto. Con el prefijo de cada sitio, el
		 * administrador de un subsitio no ve en su exportación lo que se aceptó en otro.
		 */
		foreach ( apg_rgpd_datos_consentimiento( 'woocommerce_registration' ) as $clave => $valor ) {
			update_user_option( $cliente_id, $clave, $valor );
		}
	}
	add_action( 'woocommerce_created_customer', 'apg_rgpd_registra_consentimiento_cliente' );

    /**
     * Inserta textos y checkbox de privacidad en el checkout de WooCommerce (shortcode clásico).
     *
     * @return void
     */
	function apg_rgpd_checkout() {
		// Variables.
		$textos = apg_rgpd_dame_textos();

		echo wp_kses_post( apg_carga_texto_rgpd( 'woocommerce', true ) ) .
		'<div class="woocommerce-terms-and-conditions-wrapper">
            <p class="form-row validate-required">
                <label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">
                <input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" name="privacy" id="privacy" value="privacy-key">
                    <span class="woocommerce-terms-and-conditions-checkbox-text">' . esc_attr( $textos['checkbox'] ) . '</span> <abbr class="required" title="' . esc_attr__( 'required', 'apg-gdpr-texts-for-forms' ). '">*</abbr>
                </label>
            </p>
        </div>';
	}
	add_action( 'woocommerce_checkout_after_terms_and_conditions', 'apg_rgpd_checkout' );

    /**
     * Valida la aceptación de privacidad en el checkout clásico de WooCommerce.
     *
     * @return void
     */
	function apg_rgpd_valida_checkout() {
		/*
		 * woocommerce_checkout_process sólo se dispara en WC_Checkout::process_checkout()
		 * (woocommerce/includes/class-wc-checkout.php:1378), después de que esa misma función haya
		 * verificado el nonce en la línea 1357. Se vuelve a verificar aquí, dentro de
		 * apg_rgpd_aceptacion_woocommerce(), para no depender de ese contrato ajeno.
		 */
		$aceptacion = apg_rgpd_aceptacion_woocommerce();
		if ( 'checkout' !== $aceptacion['formulario'] ) {
			return;
		}

		// Variables.
		$textos = apg_rgpd_dame_textos();

		if ( is_checkout() && ! $aceptacion['acepta'] ) {
			wc_add_notice( esc_attr( $textos['validacion'] ), 'error' );
		}
	}
	add_action( 'woocommerce_checkout_process', 'apg_rgpd_valida_checkout' );

	/**
	 * Deja constancia de la aceptación en el pedido de Finalizar compra clásico.
	 *
	 * Hasta la 1.3.0 sólo se validaba y no quedaba rastro en ningún sitio. El pedido se guarda
	 * después de este gancho, así que basta con añadir los metadatos.
	 *
	 * @param WC_Order $pedido Pedido que se está creando.
	 * @return void
	 */
	function apg_rgpd_registra_consentimiento_checkout( $pedido ) {
		$aceptacion = apg_rgpd_aceptacion_woocommerce();
		if ( 'checkout' !== $aceptacion['formulario'] || ! $aceptacion['acepta'] ) {
			return;
		}

		foreach ( apg_rgpd_datos_consentimiento( 'woocommerce_checkout' ) as $clave => $valor ) {
			$pedido->update_meta_data( $clave, $valor );
		}
	}
	add_action( 'woocommerce_checkout_create_order', 'apg_rgpd_registra_consentimiento_checkout' );

	/*
	 * Aquí había un segundo script sólo para Finalizar compra clásico, que volvía a enganchar el
	 * clic de la misma cabecera que el script general. Entre los dos el bloque se abría y se
	 * cerraba en el mismo clic, así que el cliente nunca llegaba a leer la información en la
	 * página donde más falta hace. El manejador general va ahora delegado en el documento, que
	 * sobrevive a los repintados por AJAX sin reenganchar nada, de modo que esto sobra.
	 */


	/**
	 * Declara el dato de consentimiento RGPD en el endpoint de Finalizar compra de la Store API.
	 *
	 * El checkout de bloques no envía el formulario: publica un JSON en la Store API. Sin declarar
	 * el dato, la aceptación que marca el cliente no llega al servidor y no hay nada que validar
	 * ni que guardar, que es lo que pasaba hasta ahora: la casilla sólo se comprobaba en el
	 * navegador y bastaba con desactivar JavaScript o llamar a la API para pedir sin aceptarla.
	 *
	 * @return void
	 */
	function apg_rgpd_registra_store_api() {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}

		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => 'checkout',
				'namespace'       => 'apg-rgpd',
				'schema_callback' => 'apg_rgpd_store_api_schema',
			)
		);

		// Sin RouteException no hay forma de abortar el pedido con un mensaje, así que no se
		// engancha la validación: mejor no registrarla que dejar un error sin controlar.
		if ( class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
			add_action( 'woocommerce_store_api_checkout_update_order_from_request', 'apg_rgpd_valida_checkout_bloques', 10, 2 );
		}
	}
	add_action( 'woocommerce_blocks_loaded', 'apg_rgpd_registra_store_api' );

	/**
	 * Esquema del dato de consentimiento que viaja en las extensiones del checkout.
	 *
	 * @return array Definición del campo.
	 */
	function apg_rgpd_store_api_schema() {
		return array(
			'acepta' => array(
				'description' => __( 'Whether the customer has accepted the privacy policy.', 'apg-gdpr-texts-for-forms' ),
				'type'        => array( 'boolean', 'null' ),
				'context'     => array(),
				'arg_options' => array(
					'sanitize_callback' => 'rest_sanitize_boolean',
				),
			),
		);
	}

	/**
	 * Exige la aceptación de la privacidad y la registra en el pedido en el checkout de bloques.
	 *
	 * @param WC_Order         $pedido   Pedido en curso.
	 * @param WP_REST_Request  $peticion Petición completa de la Store API.
	 * @return void
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException Si no se ha aceptado.
	 */
	function apg_rgpd_valida_checkout_bloques( $pedido, $peticion ) {
		/*
		 * Este gancho también salta en las peticiones PUT que van actualizando el pedido borrador
		 * mientras el cliente rellena el formulario (WC_Checkout route, get_route_update_response).
		 * Exigir la aceptación ahí daría un error en mitad del formulario, así que sólo se valida
		 * el POST que hace el pedido, que es el que dispara get_route_post_response().
		 */
		if ( 'POST' !== $peticion->get_method() ) {
			return;
		}

		$extensiones = $peticion->get_param( 'extensions' );
		$acepta      = is_array( $extensiones ) && ! empty( $extensiones['apg-rgpd']['acepta'] );

		/*
		 * Deja constancia del consentimiento. El pedido se guarda después, en update_status(). Se
		 * apunta antes de mirar el filtro: una tienda que no exige la aceptación sigue queriendo
		 * registrar la de quien sí la marca.
		 */
		if ( $acepta ) {
			foreach ( apg_rgpd_datos_consentimiento( 'woocommerce_checkout_block' ) as $clave => $valor ) {
				$pedido->update_meta_data( $clave, $valor );
			}

			return;
		}

		/**
		 * Permite desactivar la validación en servidor del checkout de bloques.
		 *
		 * Útil si la tienda cobra con métodos exprés (Apple Pay, Google Pay), que publican en la
		 * Store API sin pasar por el formulario y por tanto sin la aceptación.
		 *
		 * @param bool $valida Si se exige la aceptación.
		 */
		if ( apply_filters( 'apg_rgpd_valida_checkout_bloques', true ) ) {
			$textos = apg_rgpd_dame_textos();

			/*
			 * esc_html() es lo que exige el sniff EscapeOutput.ExceptionNotEscaped y es el mismo
			 * patrón que usa WooCommerce al relanzar sus excepciones en esta ruta
			 * (StoreApi/Routes/V1/Checkout.php, esc_html( $e->getMessage() )). El texto ya viene
			 * saneado de apg_rgpd_dame_textos(), así que esto no lo codifica dos veces:
			 * _wp_specialchars() respeta las entidades que ya son válidas.
			 */
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
				'apg_rgpd_privacidad_no_aceptada',
				esc_html( $textos['validacion'] ),
				400
			);
		}
	}

	/**
	 * Encola el script que inserta el bloque de textos RGPD en el checkout basado en bloques.
	 *
	 * @return void
	 */
	function apg_rgpd_checkout_block() {
		global $apg_rgpd_settings;

		if ( is_checkout() ) {
			// Variables.
			$textos = apg_rgpd_dame_textos();

			// Registra el JavaScript.
			wp_register_script( 'apg-rgpd-script-blocks', plugin_dir_url( DIRECCION_apg_rgpd ) . 'assets/js/rgpd.js', array( 'jquery', 'wc-blocks-checkout' ), VERSION_apg_rgpd, true );

			// Estilo del bloque.
			wp_register_style( 'apg-rgpd-style-blocks', false, array(), VERSION_apg_rgpd );
			wp_enqueue_style( 'apg-rgpd-style-blocks' );

			/*
			 * La separación de 16px es la que necesita el bloque para no quedar pegado a lo que
			 * tiene encima, pero sólo se aplica si el usuario no ha configurado la suya en los
			 * ajustes: si no, habría dos reglas iguales compitiendo y mandaría el orden en que se
			 * encolen las hojas, que no es algo de lo que convenga depender.
			 */
			$separacion_propia = isset( $apg_rgpd_settings['css_separacion'] ) && '' !== $apg_rgpd_settings['css_separacion'];

			/*
			 * Hasta la versión anterior la casilla se inyectaba dentro del bloque de términos y
			 * heredaba su separación (.wc-block-checkout__terms lleva margin: 0 0 36px). Ahora se
			 * inserta después de ese bloque, para que WooCommerce no acabe pintando el error de
			 * sus propios términos debajo de esta casilla, así que hay que reponer ese hueco o el
			 * botón de pago queda pegado. Los 36px son los que usa WooCommerce entre bloques.
			 *
			 * El margen va en el bloque del botón y no en la casilla para que el hueco sea el
			 * mismo se muestre o no el mensaje de error, que se inserta entre las dos. El selector
			 * de hermano general lo limita al caso en que la casilla está realmente insertada.
			 */
			$css = $separacion_propia ? '' : ".RGPD { margin-top: 16px; }\n";
			$css .= '#privacy-policy-checkbox ~ .wp-block-woocommerce-checkout-actions-block { margin-top: 36px; }';

			wp_add_inline_style( 'apg-rgpd-style-blocks', $css );

			/*
			 * Textos y casilla, que rgpd.js inserta junto a los términos y condiciones, justo
			 * encima del botón de pago. La casilla la pinta el plugin y no la API de campos
			 * adicionales de WooCommerce porque ésta sólo puede colocarla en el bloque de
			 * información adicional, que va muy por encima del botón y rompe el orden que tiene
			 * el checkout clásico. Lo que sí es nuevo es que su valor viaja a la Store API y se
			 * valida en el servidor: ver apg_rgpd_registra_store_api().
			 */
			$bloque = apg_carga_texto_rgpd( 'woocommerce', true ) .
			'<div id="privacy-policy-checkbox" class="wc-block-components-checkbox">
                <label for="privacy_policy_checkbox">
                    <input id="privacy_policy_checkbox" name="privacy_policy_checkbox" class="wc-block-components-checkbox__input" type="checkbox" aria-invalid="false" required><svg class="wc-block-components-checkbox__mark" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 20"><path d="M9 16.2L4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4L9 16.2z"></path></svg>
                    <span class="wc-block-components-checkbox__label">' . esc_attr( $textos['checkbox'] ) . '</span>
                </label>
            </div>';

			/*
			 * Pasa el contenido del checkout.
			 *
			 * No se usa wp_localize_script(): WP_Scripts::localize() aplica
			 * html_entity_decode( $valor, ENT_QUOTES, 'UTF-8' ) a todos los valores escalares
			 * (wp-includes/class-wp-scripts.php:664), lo que deshace el esc_attr() de los textos.
			 * Como rgpd.js inserta estos valores como HTML (.before(), .prepend(), .html()), un
			 * texto guardado en los ajustes como «&lt;img src=x onerror=...&gt;» volvía a
			 * convertirse en HTML real y se ejecutaba en la página de pago. wp_add_inline_script()
			 * no decodifica nada y las entidades las resuelve el parser de HTML al insertarlas, así
			 * que el texto legítimo se sigue viendo exactamente igual mientras el marcado inyectado
			 * queda como texto plano.
			 */
			$datos = array(
				'html'       => $bloque,
				'cabecera'   => '<strong>' . esc_attr( $textos['titulo'] ) . ':</strong> ' . esc_attr( $textos['conformidad'] ) . ':',
				'validacion' => esc_attr( $textos['validacion'] ),
			);

			wp_add_inline_script(
				'apg-rgpd-script-blocks',
				'var apg_rgpd = ' . wp_json_encode( $datos, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ';',
				'before'
			);

			// Encola el JavaScript en Bloque Finalizar compra.
			wp_enqueue_script( 'apg-rgpd-script-blocks' );
		}
	}
	add_action(
		'woocommerce_init',
		function() {
			if ( has_block( 'woocommerce/checkout', wc_get_page_id( 'checkout' ) ) ) {
				add_action( 'wp_enqueue_scripts', 'apg_rgpd_checkout_block' );
			}
		}
	);
}

/**
 * Muestra el botón de borrado de cuenta para clientes (no administradores).
 *
 * @return void
 */
function apg_rgpd_boton_borra_cuenta() {
	// Variables.
	$textos = apg_rgpd_dame_textos();

	if ( ! current_user_can( 'manage_options' ) ) {
		// Carga el JavaScript sólo si no se ha cargado antes.
		if ( ! wp_script_is( 'apg-rgpd-cuenta', 'enqueued' ) ) {
			apg_rgpd_enqueue_cuenta_script( $textos );
		}

		$borra_cuenta = add_query_arg( 'wc-api', 'wc-delete-account', home_url( '/' ) );
		$borra_cuenta = wp_nonce_url( $borra_cuenta, 'wc_delete_user' );
		?>
<a href="<?php echo esc_url( $borra_cuenta ); ?>" class="button borrar-cuenta"><?php echo esc_attr( $textos['cuenta'] ); ?></a> 
		<?php
	}
}
add_action( 'woocommerce_edit_account_form_end', 'apg_rgpd_boton_borra_cuenta', 10 );

/**
 * Encola el script que confirma el borrado de cuenta en la página de Mi cuenta.
 *
 * @param array $textos Conjunto de textos del plugin.
 * @return void
 */
function apg_rgpd_enqueue_cuenta_script( $textos ) {
	// Registra el JavaScript.
	wp_register_script( 'apg-rgpd-cuenta', false, array( 'jquery' ), VERSION_apg_rgpd, true );

	// Añade el JavaScript en línea.
	$js = "
    // Borrar cuenta.
    jQuery(document).ready(function($) {
        $('a.borrar-cuenta').on('click', function(e) {
            if (!confirm('" . esc_js( $textos['seguro'] ) . "')) {
                e.preventDefault();
            }
        });
    });
    ";
	wp_add_inline_script( 'apg-rgpd-cuenta', $js );

	// Encola.
	wp_enqueue_script( 'apg-rgpd-cuenta' );
}

/**
 * Borra la cuenta del usuario actual si supera validaciones y nonce.
 *
 * @return void
 */
function apg_rgpd_borra_cuenta() {
	/*
	 * ?wc-api=wc-delete-account es un endpoint público: LegacyRestApiStub::maybe_process_wc_api_query_var()
	 * dispara woocommerce_api_{ruta} para cualquier visitante, con o sin sesión. Sin esta comprobación,
	 * un visitante anónimo llegaba a wp_delete_user( get_current_user_id() ) con el id 0 si superaba
	 * el nonce. Se exige sesión antes de cualquier otra cosa.
	 */
	if ( ! is_user_logged_in() ) {
		wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
		exit;
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		if ( check_admin_referer( 'wc_delete_user' ) ) {
			if ( file_exists( ABSPATH . 'wp-admin/includes/user.php' ) ) {
				require_once ABSPATH . 'wp-admin/includes/user.php';
			}
			/*
			 * wp_delete_user() sin segundo argumento borra también todas las entradas del
			 * usuario (wp-admin/includes/user.php, rama $reassign === null), que es lo que pide
			 * un borrado RGPD para un cliente pero es pérdida irreversible para un autor o un
			 * editor. Se mantiene ese comportamiento por omisión y se deja el filtro para que un
			 * sitio con contenido de terceros pueda reasignarlo a otro usuario.
			 */
			$reasignar = apply_filters( 'apg_rgpd_reasignar_contenido', null, get_current_user_id() );

			wp_delete_user( get_current_user_id(), $reasignar );
			wp_safe_redirect( home_url() );
			exit;
		}
	} else {
		wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
		exit;
	}
}
add_action( 'woocommerce_api_' . strtolower( 'wc-delete-account' ), 'apg_rgpd_borra_cuenta' );

/**
 * Shortcode [apg_rgpd] que renderiza el bloque de textos RGPD.
 *
 * @param array $atributos Atributos del shortcode: 'type' y 'class'.
 * @return string HTML del bloque RGPD.
 */
function apg_rgpd_shortcode( $atributos ) {
	$atributos = shortcode_atts(
		array(
		'type'    => 'contact',
		'class'   => '',
		),
		$atributos,
		'rgpd'
	);

	return apg_carga_texto_rgpd( $atributos['type'], false, $atributos['class'] );
}
add_shortcode( 'apg_rgpd', 'apg_rgpd_shortcode' );

// Hack para Contact Form 7.
add_filter( 'wpcf7_form_elements', 'do_shortcode' );

/**
 * Limpia transitorios y borra la opción persistida del plugin.
 *
 * @return void
 */
function apg_rgpd_desinstalar() {
	delete_transient( 'apg_rgpd_plugin' );
	delete_transient( 'apg_rgpd_jetpack' ); // Quedaba huérfano en la base de datos tras desinstalar.
	delete_option( 'apg_rgpd' );

	/*
	 * Las versiones de los textos (apg_rgpd_versiones) y los consentimientos guardados en
	 * comentarios, clientes y pedidos se quedan a propósito: son la prueba de que el visitante
	 * aceptó, y el comercio tiene que poder aportarla aunque haya dejado de usar el plugin.
	 */
}
/*
 * Se registra en cada carga y no en la activación: así queda cubierta también una instalación que
 * se activó antes de existir este hook. register_uninstall_hook() sólo escribe la opción cuando el
 * valor cambia, de modo que en régimen normal es una lectura de opción ya cacheada.
 */
register_uninstall_hook( __FILE__, 'apg_rgpd_desinstalar' );

<?php
/**
 * Frontend: página del certificado, panel del alumno, botones y shortcodes.
 *
 * @package CINSIG_Certificados
 */

defined( 'ABSPATH' ) || exit;

class CINSIG_Frontend {

	const DASHBOARD_SLUG = 'my-certificates';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render_certificate' ), 1 );
		add_filter( 'load_dashboard_template_part_from_other_location', array( __CLASS__, 'dashboard_template' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );

		// Botones del certificado en los distintos puntos de Tutor LMS.
		add_action( 'tutor_course_action_btn', array( __CLASS__, 'dashboard_card_button' ), 20 );
		add_action( 'tutor_course/single/actions_btn_group/after', array( __CLASS__, 'single_course_button' ) );
		add_action( 'tutor_after_lesson_completion_button', array( __CLASS__, 'learning_area_button' ), 10, 3 );

		add_shortcode( 'cinsig_mis_certificados', array( __CLASS__, 'shortcode_list' ) );
		add_shortcode( 'cinsig_certificado_boton', array( __CLASS__, 'shortcode_button' ) );
		add_shortcode( 'cinsig_verificar_certificado', array( __CLASS__, 'shortcode_verify' ) );
	}

	/**
	 * Entrada "Certificados" en el panel del alumno de Tutor.
	 *
	 * @param array $items Menú.
	 * @return array
	 */
	public static function add_dashboard_nav( $items ) {
		if ( ! is_array( $items ) ) {
			return $items;
		}
		$label = class_exists( 'CINSIG_Data' ) ? CINSIG_Data::settings()['menu_label'] : __( 'Certificates', 'insignio-certificados-insignias-tutor-lms' );
		$item  = array(
			'title' => $label,
			'icon'  => 'certificate-2',
		);
		if ( class_exists( '\TUTOR\Icon' ) ) {
			$item['icon']        = \TUTOR\Icon::CERTIFICATE_2;
			$item['active_icon'] = \TUTOR\Icon::CERTIFICATE_2_FILL;
		}
		// Insertar después de "courses" si existe.
		$out = array();
		foreach ( $items as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'courses' === $k || 'enrolled-courses' === $k ) {
				$out[ self::DASHBOARD_SLUG ] = $item;
			}
		}
		if ( ! isset( $out[ self::DASHBOARD_SLUG ] ) ) {
			$out[ self::DASHBOARD_SLUG ] = $item;
		}
		return $out;
	}

	/**
	 * Carga nuestra plantilla dentro del panel del alumno.
	 *
	 * @param string $location Ruta.
	 * @return string
	 */
	public static function dashboard_template( $location ) {
		if ( self::DASHBOARD_SLUG === get_query_var( 'tutor_dashboard_page' ) ) {
			return CINSIG_DIR . 'templates/dashboard-certificates.php';
		}
		return $location;
	}

	/**
	 * CSS del frontend (panel y botones).
	 */
	public static function assets() {
		wp_enqueue_style( 'cinsig-front', CINSIG_URL . 'assets/css/front.css', array(), CINSIG_VERSION );
		wp_add_inline_style( 'cinsig-front', CINSIG_Brand::css_vars() );
	}

	/* ---------------- Página del certificado ---------------- */

	/**
	 * Responde a ?cert_hash=… en cualquier URL (compatible con Tutor LMS Pro).
	 */
	public static function maybe_render_certificate() {
		// Public, read-only verification link shared by the student (no state change), so no nonce applies.
		if ( empty( $_GET['cert_hash'] ) || is_admin() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$hash       = strtolower( preg_replace( '/[^a-zA-Z0-9]/', '', sanitize_text_field( wp_unslash( $_GET['cert_hash'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$hash       = substr( $hash, 0, 64 );
		$completion = CINSIG_Data::get_by_hash( $hash );
		$template   = $completion ? CINSIG_Data::template_for_course( $completion->course_id ) : 0;

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Constante estándar de los plugins de caché.
		}
		nocache_headers();

		if ( ! $completion ) {
			status_header( 404 );
		}

		$values = $completion ? CINSIG_Data::values( $completion ) : array();
		// The certificate page is public: personal data such as the email is only sent to the student or to administrators.
		if ( $completion && ! self::can_see_private_data( $completion ) ) {
			$values['student_email'] = '';
		}

		$data = array(
			'completion' => $completion,
			'hash'       => $hash,
			'template'   => $template ? CINSIG_Data::template_data( $template ) : null,
			'values'     => $values,
			'settings'   => CINSIG_Data::settings(),
		);

		self::render_view( $data );
		exit;
	}

	/**
	 * Whether the current visitor may see the student's private data (owner or administrator).
	 *
	 * @param object $completion Completion row.
	 * @return bool
	 */
	private static function can_see_private_data( $completion ) {
		$uid = get_current_user_id();
		return $uid && ( (int) $completion->user_id === $uid || current_user_can( 'manage_options' ) );
	}

	/**
	 * Imprime la página independiente del certificado.
	 *
	 * @param array $data Datos.
	 */
	private static function render_view( $data ) {
		$fonts = array();
		if ( $data['template'] ) {
			foreach ( $data['template']['fields'] as $f ) {
				if ( ! empty( $f['font'] ) ) {
					$fonts[] = $f['font'];
				}
			}
		}
		$fonts_url = CINSIG_Templates::google_fonts_url( array_unique( $fonts ) );
		if ( $fonts_url ) {
			wp_register_style( 'cinsig-fonts', $fonts_url, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		}
		wp_register_style( 'cinsig-view', CINSIG_URL . 'assets/css/view.css', array(), CINSIG_VERSION );
		wp_add_inline_style( 'cinsig-view', CINSIG_Brand::css_vars() . ':root{--cinsig-accent:var(--cinsig-brand);--cinsig-accent-text:var(--cinsig-brand-on)}' );
		if ( $data['completion'] && $data['template'] ) {
			self::register_render_scripts();
			wp_register_script( 'cinsig-view', CINSIG_URL . 'assets/js/cinsig-view.js', self::render_deps( array( 'cinsig-jspdf' ) ), CINSIG_VERSION, true );
			wp_add_inline_script(
				'cinsig-view',
				'window.CINSIG_VIEW = ' . wp_json_encode(
					array(
						'template' => $data['template'],
						'values'   => $data['values'],
						'fileName' => sanitize_title( __( 'certificate', 'insignio-certificados-insignias-tutor-lms' ) . '-' . $data['values']['course_title'] . '-' . $data['values']['student_name'] ),
						'i18n'     => array(
							'exportBlocked' => __( 'The file could not be exported because the template image is hosted on another domain without permission (CORS). Use “Print” and choose “Save as PDF”.', 'insignio-certificados-insignias-tutor-lms' ),
							'renderFailed'  => __( 'The certificate could not be generated. Please reload the page.', 'insignio-certificados-insignias-tutor-lms' ),
						),
					)
				) . ';',
				'before'
			);
		}
		include CINSIG_DIR . 'templates/certificate-view.php';
	}

	/**
	 * Registra el renderizador del certificado y sus librerías.
	 */
	public static function register_render_scripts() {
		wp_register_script( 'cinsig-qrcode', CINSIG_URL . 'assets/vendor/qrcode.js', array(), '1.4.4', true );
		wp_register_script( 'cinsig-jspdf', CINSIG_URL . 'assets/vendor/jspdf.umd.min.js', array(), '2.5.2', true );
		wp_register_script( 'cinsig-render', CINSIG_URL . 'assets/js/cinsig-render.js', array( 'cinsig-qrcode' ), CINSIG_VERSION, true );
		/**
		 * Permite registrar scripts que extienden el renderizador (por ejemplo, diseños adicionales).
		 */
		do_action( 'cinsig_register_render_scripts' );
	}

	/**
	 * Dependencias de los scripts que dibujan certificados.
	 *
	 * @param array $extra Dependencias adicionales.
	 * @return array
	 */
	public static function render_deps( $extra = array() ) {
		/**
		 * Scripts que deben cargarse junto al renderizador.
		 *
		 * @param array $deps Handles.
		 */
		return array_values( array_unique( array_merge( array( 'cinsig-render' ), $extra, (array) apply_filters( 'cinsig_render_deps', array() ) ) ) );
	}

	/* ---------------- Botones ---------------- */

	/**
	 * URL del certificado si el usuario completó el curso y hay plantilla.
	 *
	 * @param int $course_id Curso.
	 * @param int $user_id   Usuario.
	 * @return string
	 */
	public static function url_for( $course_id, $user_id = 0 ) {
		$user_id = $user_id ? $user_id : get_current_user_id();
		if ( ! $user_id || ! $course_id ) {
			return '';
		}
		$completion = CINSIG_Data::get_completion( $course_id, $user_id );
		if ( ! $completion || '' === $completion->hash || ! CINSIG_Data::template_for_course( $course_id ) ) {
			return '';
		}
		return CINSIG_Data::certificate_url( $completion->hash );
	}

	/**
	 * HTML del botón.
	 *
	 * @param string $url     URL.
	 * @param string $classes Clases extra.
	 * @return string
	 */
	public static function button_html( $url, $classes = '' ) {
		if ( ! $url ) {
			return '';
		}
		$label = CINSIG_Data::settings()['button_label'];
		return '<a class="cinsig-cert-btn ' . esc_attr( $classes ) . '" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">'
			. '<svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="9" r="6"/><path d="M8.5 14.2 7 22l5-3 5 3-1.5-7.8"/></svg>'
			. '<span>' . esc_html( $label ) . '</span></a>';
	}

	/**
	 * Botón en las tarjetas de "Mis cursos" del panel.
	 *
	 * @param int $course_id Curso.
	 */
	public static function dashboard_card_button( $course_id ) {
		echo self::button_html( self::url_for( $course_id ), 'tutor-btn tutor-btn-outline-primary tutor-btn-x-small' ); // phpcs:ignore
	}

	/**
	 * Botón en la barra lateral del curso.
	 */
	public static function single_course_button() {
		$url = self::url_for( get_the_ID() );
		if ( $url ) {
			echo '<div class="cinsig-single-btn">' . self::button_html( $url, 'tutor-btn tutor-btn-primary tutor-btn-block' ) . '</div>'; // phpcs:ignore
		}
	}

	/**
	 * Botón en el área de aprendizaje cuando el curso está completo.
	 *
	 * @param int  $course_id    Curso.
	 * @param int  $user_id      Usuario.
	 * @param bool $is_completed Completo.
	 */
	public static function learning_area_button( $course_id, $user_id = 0, $is_completed = false ) {
		if ( $is_completed ) {
			echo self::button_html( self::url_for( $course_id, $user_id ), 'tutor-btn tutor-btn-primary tutor-btn-small' ); // phpcs:ignore
		}
	}

	/* ---------------- Shortcodes ---------------- */

	/**
	 * [cinsig_mis_certificados]
	 *
	 * @return string
	 */
	public static function shortcode_list() {
		if ( ! is_user_logged_in() ) {
			return '<p class="cinsig-msg">' . esc_html__( 'Log in to view your certificates.', 'insignio-certificados-insignias-tutor-lms' ) . '</p>';
		}
		ob_start();
		include CINSIG_DIR . 'templates/certificates-list.php';
		return ob_get_clean();
	}

	/**
	 * [cinsig_certificado_boton course_id=""]
	 *
	 * @param array $atts Atributos.
	 * @return string
	 */
	public static function shortcode_button( $atts ) {
		$atts      = shortcode_atts( array( 'course_id' => 0 ), $atts );
		$course_id = $atts['course_id'] ? absint( $atts['course_id'] ) : get_the_ID();
		return self::button_html( self::url_for( $course_id ), 'cinsig-cert-btn--solid' );
	}

	/**
	 * [cinsig_verificar_certificado]
	 *
	 * @return string
	 */
	public static function shortcode_verify() {
		$action = remove_query_arg( 'cert_hash' );
		return '<form class="cinsig-verify-form" method="get" action="' . esc_url( $action ) . '">'
			. '<label for="cinsig-verify-id">' . esc_html__( 'Certificate ID', 'insignio-certificados-insignias-tutor-lms' ) . '</label>'
			. '<div class="cinsig-verify-row"><input id="cinsig-verify-id" type="text" name="cert_hash" required placeholder="' . esc_attr__( 'e.g. A1B2C3D4E5F6A7B8', 'insignio-certificados-insignias-tutor-lms' ) . '" autocomplete="off">'
			. '<button type="submit">' . esc_html__( 'Verify', 'insignio-certificados-insignias-tutor-lms' ) . '</button></div></form>';
	}
}

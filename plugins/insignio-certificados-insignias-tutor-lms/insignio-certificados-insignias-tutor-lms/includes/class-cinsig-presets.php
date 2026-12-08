<?php
/**
 * Plantillas prediseñadas: usan el logo, el nombre y los colores del sitio.
 *
 * @package CINSIG_Certificados
 */

defined( 'ABSPATH' ) || exit;

class CINSIG_Presets {

	const META_PRESET = '_cinsig_preset';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_install_on_activation' ) );
		add_action( 'admin_post_cinsig_install_preset', array( __CLASS__, 'handle_install' ) );
	}

	/**
	 * Nombres de los diseños.
	 *
	 * @return array slug => nombre
	 */
	public static function styles() {
		$styles = array(
			'clasico'     => __( 'Classic', 'insignio-certificados-insignias-tutor-lms' ),
			'moderno'     => __( 'Modern', 'insignio-certificados-insignias-tutor-lms' ),
			'minimalista' => __( 'Minimal', 'insignio-certificados-insignias-tutor-lms' ),
			'elegante'    => __( 'Elegant', 'insignio-certificados-insignias-tutor-lms' ),
		);
		/**
		 * Diseños de certificado disponibles (slug => nombre).
		 *
		 * @param array $styles Diseños.
		 */
		return (array) apply_filters( 'cinsig_design_styles', $styles );
	}

	/**
	 * Al activar el plugin se crea una plantilla "Clásico" si no hay ninguna.
	 */
	public static function maybe_install_on_activation() {
		if ( ! get_option( 'cinsig_install_presets' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		delete_option( 'cinsig_install_presets' );
		$existing = get_posts(
			array(
				'post_type'      => CINSIG_Templates::POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'fields'         => 'ids',
				'posts_per_page' => 1,
			)
		);
		if ( ! $existing ) {
			self::install( 'clasico' );
		}
	}

	/**
	 * Botón "Crear plantilla" (Ajustes).
	 */
	public static function handle_install() {
		check_admin_referer( 'cinsig_install_preset' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insignio-certificados-insignias-tutor-lms' ) );
		}
		$style = isset( $_REQUEST['style'] ) ? sanitize_key( wp_unslash( $_REQUEST['style'] ) ) : 'clasico';
		$id    = self::install( $style );
		if ( is_wp_error( $id ) ) {
			wp_die( esc_html( $id->get_error_message() ) );
		}
		wp_safe_redirect( admin_url( 'post.php?action=edit&post=' . (int) $id ) );
		exit;
	}

	/**
	 * Tamaño del logo para que mida ~11 % del alto sin importar su proporción.
	 *
	 * @param int $logo_id Adjunto.
	 * @return float Tamaño relativo (1000 = ancho completo).
	 */
	private static function logo_size( $logo_id ) {
		$src    = wp_get_attachment_image_src( $logo_id, 'full' );
		$aspect = ( $src && $src[2] ) ? $src[1] / $src[2] : 1;
		$size   = 0.115 * 2480 * $aspect / 3508 * 1000;
		return round( max( 55, min( 300, $size ) ), 1 );
	}

	/**
	 * Distribución de elementos sugerida para un diseño.
	 *
	 * @param string $style Diseño.
	 * @return array
	 */
	public static function layout_fields( $style ) {
		$b      = CINSIG_Brand::get();
		$p      = $b['primary'];
		$a      = $b['accent'];
		// Si el acento es claro (p. ej. dorado), se oscurece para leerse sobre blanco.
		$a_text = CINSIG_Brand::luminance( $a ) > 0.35 ? CINSIG_Brand::mix( $a, '#000000', 0.3 ) : $a;
		$dark   = '#24242c';
		$gray   = '#5f6370';
		$serif  = 'elegante' === $style || 'clasico' === $style;
		$title  = $serif ? 'Cinzel' : 'Montserrat';
		$body   = 'Montserrat';
		$name_f = 'moderno' === $style || 'minimalista' === $style ? 'Playfair Display' : 'Great Vibes';
		$name_s = 'Great Vibes' === $name_f ? 58 : 44;
		$qr_x   = in_array( $style, (array) apply_filters( 'cinsig_qr_left_styles', array( 'moderno' ) ), true ) ? 9.5 : 88;

		$fields = array();
		if ( $b['logo_id'] ) {
			$fields[] = array(
				'id'      => 'logo',
				'type'    => 'image',
				'label'   => __( 'Logo', 'insignio-certificados-insignias-tutor-lms' ),
				'src'     => wp_get_attachment_url( $b['logo_id'] ),
				'imgId'   => $b['logo_id'],
				'x'       => 50,
				'y'       => 15,
				'size'    => self::logo_size( $b['logo_id'] ),
				'opacity' => 1,
			);
		} else {
			$fields[] = array(
				'id'      => 'site',
				'type'    => 'text',
				'label'   => __( 'Site name', 'insignio-certificados-insignias-tutor-lms' ),
				'text'    => '{site_name}',
				'x'       => 50,
				'y'       => 15,
				'w'       => 60,
				'size'    => 22,
				'font'    => $body,
				'weight'  => '700',
				'color'   => $p,
				'align'   => 'center',
				'spacing' => 6,
			);
		}
		$text = function ( $id, $label, $txt, $x, $y, $size, $font, $weight, $color, $extra = array() ) {
			return array_merge(
				array(
					'id'     => $id,
					'type'   => 'text',
					'label'  => $label,
					'text'   => $txt,
					'x'      => $x,
					'y'      => $y,
					'w'      => 0,
					'size'   => $size,
					'font'   => $font,
					'weight' => $weight,
					'color'  => $color,
					'align'  => 'center',
				),
				$extra
			);
		};
		$fields[] = $text( 'title', __( 'Title', 'insignio-certificados-insignias-tutor-lms' ), __( 'CERTIFICATE', 'insignio-certificados-insignias-tutor-lms' ), 50, 28.5, $serif ? 50 : 46, $title, '700', $p, array( 'spacing' => 14 ) );
		$fields[] = $text( 'subtitle', __( 'Subtitle', 'insignio-certificados-insignias-tutor-lms' ), __( 'OF COMPLETION', 'insignio-certificados-insignias-tutor-lms' ), 50, 35, 16, $body, '700', $a_text, array( 'spacing' => 28 ) );
		$fields[] = $text( 'given', __( 'Awarded to', 'insignio-certificados-insignias-tutor-lms' ), __( 'This certificate is awarded to', 'insignio-certificados-insignias-tutor-lms' ), 50, 42.5, 15, $body, '400', $gray, array( 'italic' => true ) );
		$fields[] = $text( 'name', __( 'Student name', 'insignio-certificados-insignias-tutor-lms' ), '{student_name}', 50, 51, $name_s, $name_f, 'Great Vibes' === $name_f ? '400' : '700', $dark, array( 'w' => 70, 'fit' => true ) );
		$fields[] = $text( 'intro', __( 'Text before course', 'insignio-certificados-insignias-tutor-lms' ), __( 'for successfully completing the course', 'insignio-certificados-insignias-tutor-lms' ), 50, 59.5, 15, $body, '400', $gray );
		$fields[] = $text( 'course', __( 'Course name', 'insignio-certificados-insignias-tutor-lms' ), '{course_title}', 50, 65, 24, $body, '700', $p, array( 'w' => 64, 'lineHeight' => 1.2 ) );
		$fields[] = $text( 'date', __( 'Date', 'insignio-certificados-insignias-tutor-lms' ), '{completion_date}', 24, 79.5, 15, $body, '700', $dark );
		$fields[] = $text( 'date_label', __( 'Date label', 'insignio-certificados-insignias-tutor-lms' ), __( 'DATE', 'insignio-certificados-insignias-tutor-lms' ), 24, 83.5, 10.5, $body, '400', $gray, array( 'spacing' => 20 ) );
		$fields[] = $text( 'instructor', __( 'Instructor', 'insignio-certificados-insignias-tutor-lms' ), '{instructor_name}', 76, 79.5, 15, $body, '700', $dark );
		$fields[] = $text( 'instructor_label', __( 'Instructor label', 'insignio-certificados-insignias-tutor-lms' ), __( 'INSTRUCTOR', 'insignio-certificados-insignias-tutor-lms' ), 76, 83.5, 10.5, $body, '400', $gray, array( 'spacing' => 20 ) );
		$fields[] = $text( 'cid', __( 'Certificate ID', 'insignio-certificados-insignias-tutor-lms' ), __( 'ID: {certificate_id}', 'insignio-certificados-insignias-tutor-lms' ), 24, 88, 9, $body, '400', $gray, array( 'spacing' => 8 ) );
		$fields[] = array(
			'id'       => 'qr',
			'type'     => 'qr',
			'label'    => __( 'QR code (verification)', 'insignio-certificados-insignias-tutor-lms' ),
			'x'        => $qr_x,
			'y'        => 82,
			'size'     => 62,
			'color'    => $dark,
			'bgColor'  => '#ffffff',
			'qrBg'     => true,
			'qrMargin' => true,
		);
		/**
		 * Distribución sugerida de elementos para un diseño.
		 *
		 * @param array  $fields Elementos.
		 * @param string $style  Diseño.
		 */
		return (array) apply_filters( 'cinsig_layout_fields', $fields, $style );
	}

	/**
	 * Crea una plantilla con un diseño incluido.
	 *
	 * @param string $style Diseño.
	 * @return int|WP_Error ID de la plantilla.
	 */
	public static function install( $style ) {
		$styles = self::styles();
		if ( ! isset( $styles[ $style ] ) ) {
			$style = 'clasico';
		}
		$id = wp_insert_post(
			array(
				'post_type'   => CINSIG_Templates::POST_TYPE,
				/* translators: %s: design style name */
				'post_title'  => sprintf( __( '%s certificate', 'insignio-certificados-insignias-tutor-lms' ), $styles[ $style ] ),
				'post_status' => 'publish',
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$fields = array_map( array( 'CINSIG_Templates', 'sanitize_field' ), self::layout_fields( $style ) );
		update_post_meta( $id, '_cinsig_bg_id', 0 );
		update_post_meta( $id, '_cinsig_fields', wp_slash( wp_json_encode( array_values( array_filter( $fields ) ) ) ) );
		update_post_meta(
			$id,
			'_cinsig_design',
			wp_slash(
				wp_json_encode(
					array(
						'style'   => $style,
						'primary' => 'auto',
						'accent'  => 'auto',
						'seal'    => __( 'OFFICIAL CERTIFICATE', 'insignio-certificados-insignias-tutor-lms' ),
					)
				)
			)
		);
		update_post_meta( $id, self::META_PRESET, $style );

		$settings = CINSIG_Data::settings();
		if ( ! $settings['default_template'] || ! CINSIG_Data::is_valid_template( (int) $settings['default_template'] ) ) {
			CINSIG_Data::update_settings( array( 'default_template' => $id ) );
		}
		return $id;
	}
}

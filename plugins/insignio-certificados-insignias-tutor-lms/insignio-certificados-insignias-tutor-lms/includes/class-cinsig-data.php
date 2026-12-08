<?php
/**
 * Acceso a datos. Todas las consultas a datos de Tutor LMS son de SOLO LECTURA.
 *
 * Tutor LMS guarda cada curso completado como un comentario:
 *   comment_type = 'course_completed', comment_agent = 'TutorLMSPlugin',
 *   comment_post_ID = curso, user_id = alumno, comment_content = hash del certificado.
 * Ese hash es el mismo que usaba Tutor LMS Pro en sus enlaces ?cert_hash=.
 *
 * @package CINSIG_Certificados
 */

defined( 'ABSPATH' ) || exit;

class CINSIG_Data {

	const META_COURSE_TEMPLATE = '_cinsig_template_id';
	const OPTION               = 'cinsig_settings';

	/**
	 * Ajustes con valores por defecto.
	 *
	 * @return array
	 */
	public static function settings() {
		$defaults = array(
			'default_template' => 0,
			'date_format'      => __( 'F j, Y', 'insignio-certificados-insignias-tutor-lms' ),
			'button_label'     => __( 'View certificate', 'insignio-certificados-insignias-tutor-lms' ),
			'menu_label'       => __( 'Certificates', 'insignio-certificados-insignias-tutor-lms' ),
			'verify_page'      => 0,
			'show_verify_box'  => 1,
			'instructor_name'  => '',
			'linkedin_enabled'  => 1,
			'linkedin_org_name' => '',
			'linkedin_org_id'   => '',
			'badges_enabled'    => 1,
			'badges_popup'      => 1,
			'badges_milestones' => 1,
			'badges_menu_label' => __( 'Badges', 'insignio-certificados-insignias-tutor-lms' ),
			'badges_colors'     => 'brand',
			'brand_primary'     => '',
			'brand_accent'      => '',
			'brand_logo'        => 0,
			'brand_name'        => '',
			'google_fonts'      => 1,
		);
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
	}

	/**
	 * Guarda solo las claves indicadas, sin congelar los demás valores por defecto
	 * (que dependen del idioma del sitio).
	 *
	 * @param array $changes Claves y valores.
	 */
	public static function update_settings( $changes ) {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		update_option( self::OPTION, array_merge( $saved, (array) $changes ) );
	}

	/**
	 * Normaliza una fila de finalización.
	 *
	 * @param object|null $row Fila.
	 * @return object|null
	 */
	private static function normalize( $row ) {
		if ( ! $row ) {
			return null;
		}
		return (object) array(
			'id'        => (int) $row->comment_ID,
			'course_id' => (int) $row->comment_post_ID,
			'user_id'   => (int) $row->user_id,
			'date'      => $row->comment_date,
			'hash'      => (string) $row->comment_content,
		);
	}

	/**
	 * Finalización por hash de certificado.
	 *
	 * @param string $hash Hash.
	 * @return object|null
	 */
	public static function get_by_hash( $hash ) {
		global $wpdb;
		$hash = preg_replace( '/[^A-Za-z0-9]/', '', (string) $hash );
		if ( '' === $hash ) {
			return null;
		}
		foreach ( array_unique( array( $hash, strtolower( $hash ) ) ) as $candidate ) {
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT comment_ID, comment_post_ID, user_id, comment_date, comment_content
					 FROM {$wpdb->comments}
					 WHERE comment_type = 'course_completed' AND comment_agent = 'TutorLMSPlugin' AND comment_content = %s
					 LIMIT 1",
					$candidate
				)
			);
			if ( $row ) {
				return self::normalize( $row );
			}
		}
		return null;
	}

	/**
	 * Finalización de un alumno en un curso.
	 *
	 * @param int $course_id Curso.
	 * @param int $user_id   Usuario.
	 * @return object|null
	 */
	public static function get_completion( $course_id, $user_id ) {
		global $wpdb;
		if ( ! $course_id || ! $user_id ) {
			return null;
		}
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT comment_ID, comment_post_ID, user_id, comment_date, comment_content
				 FROM {$wpdb->comments}
				 WHERE comment_type = 'course_completed' AND comment_agent = 'TutorLMSPlugin'
				   AND comment_post_ID = %d AND user_id = %d
				 ORDER BY comment_ID DESC LIMIT 1",
				$course_id,
				$user_id
			)
		);
		return self::normalize( $row );
	}

	/**
	 * Todas las finalizaciones de un alumno.
	 *
	 * @param int $user_id Usuario.
	 * @return object[]
	 */
	public static function get_user_completions( $user_id ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT comment_ID, comment_post_ID, user_id, comment_date, comment_content
				 FROM {$wpdb->comments}
				 WHERE comment_type = 'course_completed' AND comment_agent = 'TutorLMSPlugin' AND user_id = %d
				 ORDER BY comment_date DESC",
				$user_id
			)
		);
		return array_values( array_filter( array_map( array( __CLASS__, 'normalize' ), (array) $rows ) ) );
	}

	/**
	 * Listado paginado de certificados emitidos (para el admin).
	 *
	 * @param int    $page     Página.
	 * @param int    $per_page Por página.
	 * @param string $search   Búsqueda (nombre, email, curso o hash).
	 * @param int    $course   Filtrar por curso.
	 * @return array { rows: object[], total: int }
	 */
	public static function list_completions( $page = 1, $per_page = 30, $search = '', $course = 0 ) {
		global $wpdb;
		$where  = "c.comment_type = 'course_completed' AND c.comment_agent = 'TutorLMSPlugin'";
		$params = array();
		if ( $course ) {
			$where   .= ' AND c.comment_post_ID = %d';
			$params[] = (int) $course;
		}
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where   .= ' AND ( u.display_name LIKE %s OR u.user_email LIKE %s OR p.post_title LIKE %s OR c.comment_content LIKE %s )';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		$from = "{$wpdb->comments} c LEFT JOIN {$wpdb->users} u ON u.ID = c.user_id LEFT JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID";

		$count_sql = "SELECT COUNT(*) FROM {$from} WHERE {$where}";
		$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) ); // phpcs:ignore

		$offset   = max( 0, ( $page - 1 ) * $per_page );
		$list_sql = "SELECT c.comment_ID, c.comment_post_ID, c.user_id, c.comment_date, c.comment_content
			FROM {$from} WHERE {$where} ORDER BY c.comment_date DESC LIMIT %d OFFSET %d";
		$rows     = $wpdb->get_results( $wpdb->prepare( $list_sql, array_merge( $params, array( $per_page, $offset ) ) ) ); // phpcs:ignore

		return array(
			'rows'  => array_map( array( __CLASS__, 'normalize' ), (array) $rows ),
			'total' => $total,
		);
	}

	/**
	 * URL pública del certificado (compatible con Tutor LMS Pro).
	 *
	 * @param string $hash Hash.
	 * @return string
	 */
	public static function certificate_url( $hash ) {
		$settings = self::settings();
		$base     = home_url( '/' );
		if ( $settings['verify_page'] && 'publish' === get_post_status( $settings['verify_page'] ) ) {
			$base = get_permalink( $settings['verify_page'] );
		}
		return add_query_arg( 'cert_hash', rawurlencode( $hash ), $base );
	}

	/**
	 * Plantilla asignada a un curso. 0 = ninguna.
	 *
	 * @param int $course_id Curso.
	 * @return int
	 */
	public static function template_for_course( $course_id ) {
		$assigned = get_post_meta( $course_id, self::META_COURSE_TEMPLATE, true );
		if ( '-1' === (string) $assigned ) {
			return 0; // Certificado desactivado para este curso.
		}
		$assigned = (int) $assigned;
		if ( $assigned && self::is_valid_template( $assigned ) ) {
			return $assigned;
		}
		$default = (int) self::settings()['default_template'];
		return ( $default && self::is_valid_template( $default ) ) ? $default : 0;
	}

	/**
	 * ¿Existe y está publicada la plantilla?
	 *
	 * @param int $id Plantilla.
	 * @return bool
	 */
	public static function is_valid_template( $id ) {
		return CINSIG_Templates::POST_TYPE === get_post_type( $id ) && 'publish' === get_post_status( $id );
	}

	/**
	 * Datos de una plantilla para el renderizador JS.
	 *
	 * @param int $template_id Plantilla.
	 * @return array
	 */
	public static function template_data( $template_id ) {
		$bg_id  = (int) get_post_meta( $template_id, '_cinsig_bg_id', true );
		$fields = json_decode( (string) get_post_meta( $template_id, '_cinsig_fields', true ), true );
		$width  = 0;
		$height = 0;
		$bg     = '';
		if ( $bg_id ) {
			$src = wp_get_attachment_image_src( $bg_id, 'full' );
			if ( $src ) {
				$bg     = $src[0];
				$width  = (int) $src[1];
				$height = (int) $src[2];
			}
			// WordPress reduce las imágenes grandes a 2560 px; usamos el original para mejor calidad.
			if ( function_exists( 'wp_get_original_image_url' ) ) {
				$orig_url  = wp_get_original_image_url( $bg_id );
				$orig_path = wp_get_original_image_path( $bg_id );
				if ( $orig_url && $orig_path && $orig_url !== $bg && file_exists( $orig_path ) ) {
					$size = @getimagesize( $orig_path ); // phpcs:ignore
					if ( $size ) {
						$bg     = $orig_url;
						$width  = (int) $size[0];
						$height = (int) $size[1];
					}
				}
			}
		}
		$design = self::template_design( $template_id );
		if ( ! $bg && $design['style'] ) {
			$width  = 3508;
			$height = 2480;
		}
		return array(
			'id'     => (int) $template_id,
			'bg'     => $bg,
			'width'  => $width ? $width : 1754,
			'height' => $height ? $height : 1240,
			'fields' => is_array( $fields ) ? $fields : array(),
			'design' => $design,
		);
	}

	/**
	 * Diseño incluido de una plantilla (se dibuja cuando no hay imagen de fondo).
	 * Los colores en "auto" siguen a la marca del sitio.
	 *
	 * @param int $template_id Plantilla.
	 * @return array{style:string,primary:string,accent:string,primary_mode:string,accent_mode:string,seal:string}
	 */
	public static function template_design( $template_id ) {
		$raw = json_decode( (string) get_post_meta( $template_id, '_cinsig_design', true ), true );
		$raw = is_array( $raw ) ? $raw : array();
		$d   = wp_parse_args(
			$raw,
			array(
				'style'   => '',
				'primary' => 'auto',
				'accent'  => 'auto',
				'seal'    => __( 'OFFICIAL CERTIFICATE', 'insignio-certificados-insignias-tutor-lms' ),
			)
		);
		$colors = CINSIG_Brand::design_colors( $d );
		return array(
			'style'        => in_array( $d['style'], self::design_styles(), true ) ? $d['style'] : '',
			'primary'      => $colors['primary'],
			'accent'       => $colors['accent'],
			'primary_mode' => 'auto' === $d['primary'] || '' === $d['primary'] ? 'auto' : 'custom',
			'accent_mode'  => 'auto' === $d['accent'] || '' === $d['accent'] ? 'auto' : 'custom',
			'seal'         => (string) $d['seal'],
		);
	}

	/**
	 * Diseños incluidos.
	 *
	 * @return string[]
	 */
	public static function design_styles() {
		return array_keys( CINSIG_Presets::styles() );
	}

	/**
	 * Valores de los marcadores para una finalización.
	 *
	 * @param object $completion Finalización.
	 * @return array
	 */
	public static function values( $completion ) {
		$settings = self::settings();
		$user     = get_userdata( $completion->user_id );
		$course   = get_post( $completion->course_id );

		$first = $user ? trim( (string) $user->first_name ) : '';
		$last  = $user ? trim( (string) $user->last_name ) : '';
		$name  = trim( $first . ' ' . $last );
		if ( '' === $name && $user ) {
			$name = $user->display_name;
		}

		$instructor = trim( (string) $settings['instructor_name'] );
		if ( '' === $instructor && $course ) {
			$author     = get_userdata( $course->post_author );
			$instructor = $author ? $author->display_name : '';
		}

		$ts = strtotime( $completion->date );

		$cats = $course ? get_the_terms( $course->ID, 'course-category' ) : array();
		$cat  = ( $cats && ! is_wp_error( $cats ) ) ? $cats[0]->name : '';

		$values = array(
			'student_name'       => $name,
			'student_first_name' => $first ? $first : $name,
			'student_last_name'  => $last,
			'student_email'      => $user ? $user->user_email : '',
			'course_title'       => $course ? html_entity_decode( get_the_title( $course ), ENT_QUOTES, 'UTF-8' ) : '',
			'course_category'    => html_entity_decode( $cat, ENT_QUOTES, 'UTF-8' ),
			'course_duration'    => self::course_duration( $completion->course_id ),
			'completion_date'    => $ts ? date_i18n( $settings['date_format'], $ts ) : '',
			'instructor_name'    => $instructor,
			'certificate_id'     => strtoupper( $completion->hash ),
			'verify_url'         => self::certificate_url( $completion->hash ),
			'site_name'          => CINSIG_Brand::get()['name'],
		);

		return apply_filters( 'cinsig_certificate_values', $values, $completion );
	}

	/**
	 * Duración del curso legible.
	 *
	 * @param int $course_id Curso.
	 * @return string
	 */
	public static function course_duration( $course_id ) {
		$d = get_post_meta( $course_id, '_course_duration', true );
		if ( ! is_array( $d ) ) {
			return '';
		}
		$h     = isset( $d['hours'] ) ? (int) $d['hours'] : 0;
		$m     = isset( $d['minutes'] ) ? (int) $d['minutes'] : 0;
		$parts = array();
		if ( $h ) {
			/* translators: %d: number of hours */
			$parts[] = sprintf( _n( '%d hour', '%d hours', $h, 'insignio-certificados-insignias-tutor-lms' ), $h );
		}
		if ( $m ) {
			/* translators: %d: number of minutes */
			$parts[] = sprintf( _n( '%d minute', '%d minutes', $m, 'insignio-certificados-insignias-tutor-lms' ), $m );
		}
		return implode( ' ', $parts );
	}

	/**
	 * Marcadores disponibles (para el editor).
	 *
	 * @return array clave => etiqueta
	 */
	public static function placeholders() {
		return array(
			'student_name'       => __( 'Student full name', 'insignio-certificados-insignias-tutor-lms' ),
			'student_first_name' => __( 'Student first name', 'insignio-certificados-insignias-tutor-lms' ),
			'student_last_name'  => __( 'Student last name', 'insignio-certificados-insignias-tutor-lms' ),
			'student_email'      => __( 'Student email', 'insignio-certificados-insignias-tutor-lms' ),
			'course_title'       => __( 'Course title', 'insignio-certificados-insignias-tutor-lms' ),
			'course_category'    => __( 'Course category', 'insignio-certificados-insignias-tutor-lms' ),
			'course_duration'    => __( 'Course duration', 'insignio-certificados-insignias-tutor-lms' ),
			'completion_date'    => __( 'Completion date', 'insignio-certificados-insignias-tutor-lms' ),
			'instructor_name'    => __( 'Instructor', 'insignio-certificados-insignias-tutor-lms' ),
			'certificate_id'     => __( 'Certificate ID', 'insignio-certificados-insignias-tutor-lms' ),
			'verify_url'         => __( 'Verification URL', 'insignio-certificados-insignias-tutor-lms' ),
			'site_name'          => __( 'Site name', 'insignio-certificados-insignias-tutor-lms' ),
		);
	}
}

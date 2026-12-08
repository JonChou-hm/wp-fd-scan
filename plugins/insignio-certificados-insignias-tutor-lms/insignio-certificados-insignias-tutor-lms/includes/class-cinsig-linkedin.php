<?php
/**
 * LinkedIn: "Agregar a mi perfil" (sección Licencias y certificaciones) y "Compartir".
 *
 * @package CINSIG_Certificados
 */

defined( 'ABSPATH' ) || exit;

class CINSIG_LinkedIn {

	/**
	 * ¿Está activo?
	 *
	 * @return bool
	 */
	public static function enabled() {
		return ! empty( CINSIG_Data::settings()['linkedin_enabled'] );
	}

	/**
	 * URL para agregar la certificación al perfil de LinkedIn.
	 *
	 * @param object $completion Finalización.
	 * @param array  $values     Valores (opcional).
	 * @return string
	 */
	public static function add_url( $completion, $values = array() ) {
		if ( ! $completion || '' === (string) $completion->hash ) {
			return '';
		}
		$s      = CINSIG_Data::settings();
		$values = $values ? $values : CINSIG_Data::values( $completion );
		$ts     = strtotime( $completion->date );
		$args   = array(
			'startTask' => 'CERTIFICATION_NAME',
			'name'      => $values['course_title'],
			'issueYear' => $ts ? gmdate( 'Y', $ts ) : '',
			'issueMonth' => $ts ? (int) gmdate( 'n', $ts ) : '',
			'certUrl'   => CINSIG_Data::certificate_url( $completion->hash ),
			'certId'    => strtoupper( $completion->hash ),
		);
		if ( ! empty( $s['linkedin_org_id'] ) ) {
			$args['organizationId'] = preg_replace( '/\D/', '', (string) $s['linkedin_org_id'] );
		} else {
			$args['organizationName'] = $s['linkedin_org_name'] ? $s['linkedin_org_name'] : CINSIG_Brand::get()['name'];
		}
		return 'https://www.linkedin.com/profile/add?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * URL para compartir una publicación con el enlace del certificado.
	 *
	 * @param string $url URL del certificado.
	 * @return string
	 */
	public static function share_url( $url ) {
		return 'https://www.linkedin.com/sharing/share-offsite/?url=' . rawurlencode( $url );
	}

	/**
	 * Ícono de LinkedIn.
	 *
	 * @param int $size Tamaño.
	 * @return string
	 */
	public static function icon( $size = 16 ) {
		return '<svg width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><path d="M20.45 20.45h-3.56v-5.57c0-1.33-.02-3.04-1.85-3.04-1.86 0-2.14 1.45-2.14 2.94v5.67H9.34V9h3.42v1.56h.05c.48-.9 1.64-1.85 3.37-1.85 3.6 0 4.27 2.37 4.27 5.46v6.28zM5.34 7.43a2.06 2.06 0 1 1 0-4.13 2.06 2.06 0 0 1 0 4.13zM7.12 20.45H3.56V9h3.56v11.45zM22.22 0H1.77C.79 0 0 .77 0 1.73v20.54C0 23.23.79 24 1.77 24h20.45c.98 0 1.78-.77 1.78-1.73V1.73C24 .77 23.2 0 22.22 0z"/></svg>';
	}

	/**
	 * Botón "Agregar a LinkedIn".
	 *
	 * @param object $completion Finalización.
	 * @param string $classes    Clases.
	 * @param string $label      Texto.
	 * @return string
	 */
	public static function button( $completion, $classes = '', $label = '' ) {
		if ( '' === $label ) {
			$label = __( 'Add to LinkedIn', 'insignio-certificados-insignias-tutor-lms' );
		}
		if ( ! self::enabled() ) {
			return '';
		}
		$url = self::add_url( $completion );
		if ( ! $url ) {
			return '';
		}
		return '<a class="cinsig-li-btn ' . esc_attr( $classes ) . '" href="' . esc_url( $url ) . '" target="_blank" rel="noopener" title="' . esc_attr__( 'Add to the Licenses & certifications section of your profile', 'insignio-certificados-insignias-tutor-lms' ) . '">' . self::icon() . '<span>' . esc_html( $label ) . '</span></a>';
	}
}

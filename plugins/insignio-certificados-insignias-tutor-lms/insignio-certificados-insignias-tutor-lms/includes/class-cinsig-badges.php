<?php
/**
 * Insignias: una por curso completado + insignias por cantidad de cursos.
 *
 * Se calculan a partir de las finalizaciones de Tutor LMS (no se guarda nada
 * nuevo por alumno salvo qué insignias ya vio, para el aviso de "¡Nueva insignia!").
 *
 * @package CINSIG_Certificados
 */

defined( 'ABSPATH' ) || exit;

class CINSIG_Badges {

	const META_COURSE = '_cinsig_badge';
	const META_SEEN   = '_cinsig_badges_seen';
	const SLUG        = 'my-badges';

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( ! self::enabled() ) {
			return;
		}
		add_shortcode( 'cinsig_insignias', array( __CLASS__, 'shortcode_grid' ) );
		add_shortcode( 'cinsig_insignias_resumen', array( __CLASS__, 'shortcode_summary' ) );
		add_action( 'wp_footer', array( __CLASS__, 'popup' ) );
		add_action( 'wp_ajax_cinsig_badges_seen', array( __CLASS__, 'ajax_seen' ) );
		add_filter( 'load_dashboard_template_part_from_other_location', array( __CLASS__, 'dashboard_template' ) );
	}

	/**
	 * ¿Activas?
	 *
	 * @return bool
	 */
	public static function enabled() {
		// Reads the raw option (no translated defaults) because it runs before init.
		$saved = get_option( CINSIG_Data::OPTION, array() );
		return ! is_array( $saved ) || ! isset( $saved['badges_enabled'] ) || ! empty( $saved['badges_enabled'] );
	}

	/**
	 * Entrada "Insignias" en el panel del alumno.
	 *
	 * @param array $items Menú.
	 * @return array
	 */
	public static function add_dashboard_nav( $items ) {
		if ( ! is_array( $items ) || ! self::enabled() ) {
			return $items;
		}
		$item = array(
			'title' => CINSIG_Data::settings()['badges_menu_label'],
			'icon'  => 'star-bold',
		);
		if ( class_exists( '\TUTOR\Icon' ) && defined( '\TUTOR\Icon::STAR' ) ) {
			$item['icon'] = \TUTOR\Icon::STAR;
		}
		$out = array();
		foreach ( $items as $k => $v ) {
			$out[ $k ] = $v;
			if ( CINSIG_Frontend::DASHBOARD_SLUG === $k ) {
				$out[ self::SLUG ] = $item;
			}
		}
		if ( ! isset( $out[ self::SLUG ] ) ) {
			$out[ self::SLUG ] = $item;
		}
		return $out;
	}

	/**
	 * Plantilla del panel.
	 *
	 * @param string $location Ruta.
	 * @return string
	 */
	public static function dashboard_template( $location ) {
		if ( self::SLUG === get_query_var( 'tutor_dashboard_page' ) ) {
			return CINSIG_DIR . 'templates/dashboard-badges.php';
		}
		return $location;
	}

	/* ---------------- Definición de insignias ---------------- */

	/**
	 * Cursos publicados.
	 *
	 * @return WP_Post[]
	 */
	public static function courses() {
		$type = function_exists( 'tutor' ) ? tutor()->course_post_type : 'courses';
		return get_posts(
			array(
				'post_type'      => $type,
				'post_status'    => array( 'publish', 'private' ),
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
	}

	/**
	 * Configuración de la insignia de un curso.
	 *
	 * @param int $course_id Curso.
	 * @return array
	 */
	public static function course_config( $course_id ) {
		$c = get_post_meta( $course_id, self::META_COURSE, true );
		$c = is_array( $c ) ? $c : array();
		return wp_parse_args(
			$c,
			array(
				'enabled'  => 1,
				'name'     => '',
				'desc'     => '',
				'image_id' => 0,
			)
		);
	}

	/**
	 * Nombre corto del curso (sin " – Nombre del sitio" al final).
	 *
	 * @param string $title Título.
	 * @return string
	 */
	public static function short_title( $title ) {
		$title = html_entity_decode( $title, ENT_QUOTES, 'UTF-8' );
		foreach ( array_unique( array( CINSIG_Brand::get()['name'], html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) ) ) as $site ) {
			if ( '' !== trim( $site ) ) {
				$title = preg_replace( '/\s*[–—|:-]\s*' . preg_quote( trim( $site ), '/' ) . '\s*$/iu', '', $title );
			}
		}
		return trim( $title );
	}

	/**
	 * Datos de la insignia de un curso.
	 *
	 * @param int $course_id Curso.
	 * @return array|null
	 */
	public static function course_badge( $course_id ) {
		$c = self::course_config( $course_id );
		if ( empty( $c['enabled'] ) ) {
			return null;
		}
		$title = self::short_title( get_the_title( $course_id ) );
		$img   = $c['image_id'] ? wp_get_attachment_image_url( (int) $c['image_id'], 'medium' ) : '';
		return array(
			'key'   => 'c' . $course_id,
			'type'  => 'curso',
			'id'    => (int) $course_id,
			'name'  => $c['name'] ? $c['name'] : $title,
			/* translators: %s: course title */
			'desc'  => $c['desc'] ? $c['desc'] : sprintf( __( 'You completed the course “%s”.', 'insignio-certificados-insignias-tutor-lms' ), $title ),
			'img'   => $img ? $img : self::svg_uri( self::icon_for( $title ), self::palette( $course_id ) ),
			/* translators: %s: course title */
			'how'   => sprintf( __( 'Complete the course “%s”.', 'insignio-certificados-insignias-tutor-lms' ), $title ),
			'url'   => get_permalink( $course_id ),
		);
	}

	/**
	 * Insignias por cantidad de cursos completados.
	 *
	 * @return array
	 */
	public static function milestones() {
		if ( empty( CINSIG_Data::settings()['badges_milestones'] ) ) {
			return array();
		}
		$list = array(
			1  => array( __( 'First step', 'insignio-certificados-insignias-tutor-lms' ), __( 'You completed your first course.', 'insignio-certificados-insignias-tutor-lms' ) ),
			3  => array( __( 'On a roll', 'insignio-certificados-insignias-tutor-lms' ), '' ),
			5  => array( __( 'Unstoppable', 'insignio-certificados-insignias-tutor-lms' ), '' ),
			10 => array( __( 'Expert', 'insignio-certificados-insignias-tutor-lms' ), '' ),
			20 => array( __( 'Legend', 'insignio-certificados-insignias-tutor-lms' ), '' ),
		);
		$out = array();
		foreach ( $list as $n => $d ) {
			if ( '' === $d[1] ) {
				/* translators: %d: number of courses */
				$d[1] = sprintf( _n( 'You completed %d course.', 'You completed %d courses.', $n, 'insignio-certificados-insignias-tutor-lms' ), $n );
			}
			$out[ $n ] = array(
				'key'  => 'm' . $n,
				'type' => 'hito',
				'n'    => $n,
				'name' => $d[0],
				'desc' => $d[1],
				'img'  => self::svg_uri( 'star', self::milestone_colors(), (string) $n ),
				/* translators: %d: number of courses */
				'how'  => 1 === $n ? __( 'Complete your first course.', 'insignio-certificados-insignias-tutor-lms' ) : sprintf( _n( 'Complete %d course.', 'Complete %d courses.', $n, 'insignio-certificados-insignias-tutor-lms' ), $n ),
				'url'  => '',
			);
		}
		return $out;
	}

	/**
	 * Todas las insignias del alumno (ganadas y por ganar).
	 *
	 * @param int $user_id Usuario.
	 * @return array{earned:array,locked:array}
	 */
	public static function for_user( $user_id ) {
		$earned = array();
		$done   = array();
		$comps  = CINSIG_Data::get_user_completions( $user_id );
		usort(
			$comps,
			function ( $a, $b ) {
				return strcmp( $a->date, $b->date );
			}
		);
		$count = 0;
		$ms    = self::milestones();
		foreach ( $comps as $c ) {
			if ( ! in_array( get_post_status( $c->course_id ), array( 'publish', 'private' ), true ) || isset( $done[ $c->course_id ] ) ) {
				continue;
			}
			$done[ $c->course_id ] = true;
			++$count;
			$b = self::course_badge( $c->course_id );
			if ( $b ) {
				$b['date']       = $c->date;
				$b['completion'] = $c;
				$b['cert']       = '' !== $c->hash && CINSIG_Data::template_for_course( $c->course_id ) ? CINSIG_Data::certificate_url( $c->hash ) : '';
				$earned[]        = $b;
			}
			if ( isset( $ms[ $count ] ) ) {
				$m         = $ms[ $count ];
				$m['date'] = $c->date;
				$earned[]  = $m;
			}
		}
		$locked = array();
		foreach ( $ms as $n => $m ) {
			if ( $n > $count ) {
				$m['left'] = $n - $count;
				$locked[]  = $m;
			}
		}
		foreach ( self::courses() as $p ) {
			if ( isset( $done[ $p->ID ] ) ) {
				continue;
			}
			$b = self::course_badge( $p->ID );
			if ( $b ) {
				$locked[] = $b;
			}
		}
		usort(
			$earned,
			function ( $a, $b ) {
				return strcmp( $b['date'], $a['date'] );
			}
		);
		return array(
			'earned' => $earned,
			'locked' => $locked,
		);
	}

	/* ---------------- Imagen generada (SVG) ---------------- */

	/**
	 * Paleta según el curso.
	 *
	 * @param int $id Curso.
	 * @return array
	 */
	public static function palette( $id ) {
		if ( 'varied' !== CINSIG_Data::settings()['badges_colors'] ) {
			$p = self::brand_palette();
			return $p[ absint( $id ) % count( $p ) ];
		}
		$p = array(
			array( '#8E2DAA', '#4E1466' ),
			array( '#C2188F', '#6E0F6B' ),
			array( '#5B3BD6', '#3A1C8C' ),
			array( '#1E8F86', '#0E5C66' ),
			array( '#2F6FD6', '#1D3F8F' ),
			array( '#D9562B', '#8C2A3A' ),
		);
		return $p[ absint( $id ) % count( $p ) ];
	}

	/**
	 * Seis tonos derivados del color principal (y el acento) de la marca.
	 *
	 * @return array
	 */
	public static function brand_palette() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$b                 = CINSIG_Brand::get();
		list( $h, $sat )   = CINSIG_Brand::hsl( $b['primary'] );
		list( $ha, $sa )   = CINSIG_Brand::hsl( $b['accent'] );
		$sat               = max( 0.45, min( 0.85, $sat ) );
		$sa                = max( 0.45, min( 0.85, $sa ) );
		$tone              = function ( $hue, $s, $l ) {
			return array( CINSIG_Brand::from_hsl( $hue, $s, $l + 0.12 ), CINSIG_Brand::from_hsl( $hue, $s, $l - 0.12 ) );
		};
		$cache = array(
			$tone( $h, $sat, 0.42 ),
			$tone( $h + 22, $sat, 0.40 ),
			$tone( $h - 22, $sat, 0.44 ),
			$tone( $h, $sat * 0.8, 0.32 ),
			$tone( $ha, $sa, 0.40 ),
			$tone( $h + 40, $sat * 0.9, 0.38 ),
		);
		return $cache;
	}

	/**
	 * Colores de las insignias por cantidad de cursos (acento de la marca).
	 *
	 * @return array
	 */
	public static function milestone_colors() {
		$a = CINSIG_Brand::get()['accent'];
		return array( CINSIG_Brand::mix( $a, '#ffffff', 0.1 ), CINSIG_Brand::mix( $a, '#000000', 0.28 ) );
	}

	/**
	 * Degradado del marco (metálico, a partir del acento).
	 *
	 * @return array
	 */
	public static function ring_colors() {
		$a = CINSIG_Brand::get()['accent'];
		list( , , $l ) = CINSIG_Brand::hsl( $a );
		if ( $l < 0.3 ) {
			$a = CINSIG_Brand::mix( $a, '#ffffff', 0.35 );
		}
		return array( CINSIG_Brand::mix( $a, '#ffffff', 0.5 ), $a, CINSIG_Brand::mix( $a, '#000000', 0.3 ) );
	}

	/**
	 * Ícono según palabras del título.
	 *
	 * @param string $title Título.
	 * @return string
	 */
	public static function icon_for( $title ) {
		$t   = strtolower( remove_accents( $title ) );
		$map = array(
			'social' => array( 'rrss', 'redes', 'instagram', 'facebook', 'contenido', 'marketing', 'social media', 'social network', 'content' ),
			'send'   => array( 'telegram', 'whatsapp', 'chat', 'messaging' ),
			'ship'   => array( 'crucero', 'naviera', 'barco', 'nautic', 'cruise', 'boat', 'sailing' ),
			'castle' => array( 'parque', 'castillo', 'historia', 'theme park', 'castle', 'history' ),
			'globe'  => array( 'viaje', 'turismo', 'europa', 'destino', 'mundo', 'internacional', 'travel', 'tourism', 'europe', 'destination', 'world', 'international' ),
			'chart'  => array( 'venta', 'ventas', 'cierre', 'cotiza', 'sales', 'selling', 'closing', 'quote' ),
			'ticket' => array( 'reserva', 'tutorial', 'evento', 'boleto', 'ticket', 'booking', 'reservation', 'event' ),
			'case'   => array( 'proveedor', 'capacitacion', 'agente', 'negocio', 'empresa', 'emprend', 'supplier', 'vendor', 'training', 'agent', 'business', 'company', 'entrepreneur' ),
			'code'   => array( 'program', 'codigo', 'desarrollo', 'web', 'python', 'javascript', 'software', 'excel', 'datos', 'programming', 'code', 'coding', 'development', 'data' ),
			'brush'  => array( 'diseno', 'arte', 'dibujo', 'foto', 'video', 'creativ', 'ilustra', 'design', ' art', 'arts', 'artist', 'drawing', 'photo', 'illustrat' ),
			'money'  => array( 'finanza', 'contab', 'dinero', 'inversion', 'precio', 'impuesto', 'finance', 'financial', 'accounting', 'money', 'investment', 'investing', 'pricing', 'tax' ),
			'heart'  => array( 'salud', 'bienestar', 'nutricion', 'yoga', 'psicolog', 'cuidado', 'health', 'wellness', 'wellbeing', 'well-being', 'nutrition', 'self-care' ),
			'lang'   => array( 'idioma', 'ingles', 'espanol', 'frances', 'comunicacion', 'oratoria', 'escritura', 'language', 'english', 'spanish', 'french', 'communication', 'public speaking', 'writing' ),
			'leader' => array( 'lider', 'equipo', 'gestion', 'recursos humanos', 'atencion al cliente', 'servicio', 'leader', 'team', 'management', 'manager', 'human resources', 'customer service', 'service' ),
			'shield' => array( 'seguridad', 'normativa', 'legal', 'cumplimiento', 'privacidad', 'security', 'regulation', 'compliance', 'privacy' ),
		);
		foreach ( $map as $icon => $words ) {
			foreach ( $words as $w ) {
				if ( false !== strpos( $t, $w ) ) {
					return $icon;
				}
			}
		}
		return 'cap';
	}

	/**
	 * Trazos de los íconos (24x24).
	 *
	 * @param string $name Ícono.
	 * @return string
	 */
	private static function icon_paths( $name ) {
		$i = array(
			'social' => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 13.5l6.8 4M15.4 6.5l-6.8 4"/>',
			'chart'  => '<path d="M3 17l6-6 4 4 8-8"/><path d="M14 7h7v7"/>',
			'send'   => '<path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/>',
			'ship'   => '<path d="M2 20c2 1 4 1 6 0s4-1 6 0 4 1 6 0"/><path d="M4 17l-1-5h18l-1 5"/><path d="M6 12V7h12v5M12 7V3"/>',
			'castle' => '<path d="M3 21V11l2-2 2 2v2h2V7l3-4 3 4v6h2v-2l2-2 2 2v10z"/><path d="M10 21v-4a2 2 0 0 1 4 0v4"/>',
			'globe'  => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/>',
			'ticket' => '<path d="M3 8a2 2 0 0 0 2-2h14a2 2 0 0 0 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 0-2 2H5a2 2 0 0 0-2-2v-2a2 2 0 0 0 0-4z"/><path d="M14 6v12" stroke-dasharray="2 2"/>',
			'case'   => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M3 13h18"/>',
			'cap'    => '<path d="M22 9L12 4 2 9l10 5 10-5z"/><path d="M6 11v5c3 2 9 2 12 0v-5M22 9v6"/>',
			'star'   => '<path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21l1.2-6.8-5-4.9 6.9-1z"/>',
			'code'   => '<path d="M8 6l-6 6 6 6M16 6l6 6-6 6M14 4l-4 16"/>',
			'brush'  => '<path d="M18 2l4 4-10 10-4-4z"/><path d="M8 12c-3 0-5 2-5 5 0 2-1 3-1 3s4 1 7-1c2-1 2-4 2-4"/>',
			'money'  => '<circle cx="12" cy="12" r="9"/><path d="M15 9c-.5-1-1.6-1.5-3-1.5-1.8 0-3 .9-3 2.2 0 3.2 6 1.8 6 4.9 0 1.3-1.3 2.4-3 2.4-1.5 0-2.7-.6-3.2-1.7M12 6v1.5M12 16.5V18"/>',
			'heart'  => '<path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8l1 1.1L12 21l7.8-7.5 1-1.1a5.5 5.5 0 0 0 0-7.8z"/>',
			'lang'   => '<path d="M4 5h9M8.5 3v2M6 5c0 4 3 7 6 8M11 5c0 4-3 8-7 9"/><path d="M13 21l4-10 4 10M14.5 17.5h5"/>',
			'leader' => '<circle cx="9" cy="7" r="4"/><path d="M2 21v-2a4 4 0 0 1 4-4h6a4 4 0 0 1 4 4v2"/><path d="M16 3.1a4 4 0 0 1 0 7.8M22 21v-2a4 4 0 0 0-3-3.9"/>',
			'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/>',
		);
		return isset( $i[ $name ] ) ? $i[ $name ] : $i['cap'];
	}

	/**
	 * SVG de la insignia.
	 *
	 * @param string $icon  Ícono.
	 * @param array  $col   Colores [claro, oscuro].
	 * @param string $label Número (insignias por cantidad).
	 * @return string
	 */
	public static function svg( $icon, $col, $label = '' ) {
		$ring  = self::ring_colors();
		$u     = substr( md5( $icon . implode( '', $col ) . implode( '', $ring ) . $label ), 0, 6 );
		$inner = '' !== $label
			? '<text x="100" y="114" text-anchor="middle" font-family="Roboto,Arial,sans-serif" font-weight="700" font-size="58" fill="#fff">' . esc_html( $label ) . '</text><text x="100" y="140" text-anchor="middle" font-family="Roboto,Arial,sans-serif" font-weight="700" font-size="13" letter-spacing="2" fill="#fff" opacity=".85">' . esc_html( _n( 'COURSE', 'COURSES', (int) $label, 'insignio-certificados-insignias-tutor-lms' ) ) . '</text>'
			: '<g transform="translate(64 62) scale(3)" fill="none" stroke="#fff" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">' . self::icon_paths( $icon ) . '</g>';
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 224" width="200" height="224">'
			. '<defs><linearGradient id="g' . $u . '" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="' . esc_attr( $col[0] ) . '"/><stop offset="1" stop-color="' . esc_attr( $col[1] ) . '"/></linearGradient>'
			. '<linearGradient id="o' . $u . '" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . esc_attr( $ring[0] ) . '"/><stop offset=".5" stop-color="' . esc_attr( $ring[1] ) . '"/><stop offset="1" stop-color="' . esc_attr( $ring[2] ) . '"/></linearGradient></defs>'
			. '<path d="M66 150l-20 66 24-12 14 18 16-60z" fill="' . esc_attr( $col[1] ) . '"/><path d="M134 150l20 66-24-12-14 18-16-60z" fill="' . esc_attr( $col[1] ) . '"/>'
			. '<polygon points="100,10 178,55 178,145 100,190 22,145 22,55" fill="url(#o' . $u . ')" stroke="url(#o' . $u . ')" stroke-width="10" stroke-linejoin="round"/>'
			. '<polygon points="100,24 166,62 166,138 100,176 34,138 34,62" fill="url(#g' . $u . ')" stroke="url(#g' . $u . ')" stroke-width="6" stroke-linejoin="round"/>'
			. '<path d="M100 24l66 38v20C130 70 70 70 34 82V62z" fill="#fff" opacity=".10"/>'
			. '<circle cx="100" cy="100" r="46" fill="#fff" opacity=".12"/>'
			. $inner
			. '<path d="M100 30l2.4 4.9 5.4.8-3.9 3.8.9 5.3-4.8-2.5-4.8 2.5.9-5.3-3.9-3.8 5.4-.8z" fill="' . esc_attr( $ring[0] ) . '"/>'
			. '</svg>';
	}

	/**
	 * SVG como data URI.
	 *
	 * @param string $icon  Ícono.
	 * @param array  $col   Colores.
	 * @param string $label Número.
	 * @return string
	 */
	public static function svg_uri( $icon, $col, $label = '' ) {
		return 'data:image/svg+xml;base64,' . base64_encode( self::svg( $icon, $col, $label ) ); // phpcs:ignore
	}

	/* ---------------- Vistas ---------------- */

	/**
	 * CSS (una vez).
	 *
	 * @return string
	 */
	public static function css() {
		if ( ! wp_style_is( 'cinsig-badges', 'enqueued' ) ) {
			wp_enqueue_style( 'cinsig-badges', CINSIG_URL . 'assets/css/badges.css', array(), CINSIG_VERSION );
			wp_add_inline_style( 'cinsig-badges', CINSIG_Brand::css_vars( '.cinsigb-wrap,.cinsigb-sum,.cinsigb-pop' ) );
		}
		return '';
	}

	/**
	 * Una tarjeta.
	 *
	 * @param array $b      Insignia.
	 * @param bool  $earned Ganada.
	 * @param int   $i      Índice (animación).
	 * @return string
	 */
	public static function card( $b, $earned, $i = 0 ) {
		$df   = get_option( 'date_format' );
		if ( $earned ) {
			/* translators: %s: date the badge was earned */
			$sub = sprintf( __( 'Earned on %s', 'insignio-certificados-insignias-tutor-lms' ), date_i18n( $df, strtotime( $b['date'] ) ) );
		} elseif ( isset( $b['left'] ) ) {
			/* translators: %d: number of courses left */
			$sub = sprintf( _n( '%d course to go', '%d courses to go', $b['left'], 'insignio-certificados-insignias-tutor-lms' ), $b['left'] );
		} else {
			$sub = $b['how'];
		}
		$acts = '';
		if ( $earned && ! empty( $b['completion'] ) ) {
			if ( ! empty( $b['cert'] ) ) {
				$acts .= '<a class="cinsigb-act" href="' . esc_url( $b['cert'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Certificate', 'insignio-certificados-insignias-tutor-lms' ) . '</a>';
			}
			if ( CINSIG_LinkedIn::enabled() && ! empty( $b['cert'] ) ) {
				$acts .= '<a class="cinsigb-act cinsigb-act-li" href="' . esc_url( CINSIG_LinkedIn::add_url( $b['completion'] ) ) . '" target="_blank" rel="noopener">' . CINSIG_LinkedIn::icon( 13 ) . 'LinkedIn</a>';
			}
		} elseif ( ! $earned && ! empty( $b['url'] ) ) {
			$acts .= '<a class="cinsigb-act" href="' . esc_url( $b['url'] ) . '">' . esc_html__( 'Go to course', 'insignio-certificados-insignias-tutor-lms' ) . '</a>';
		}
		return '<article class="cinsigb-card ' . ( $earned ? 'is-earned' : 'is-locked' ) . ' cinsigb-' . esc_attr( $b['type'] ) . '" style="animation-delay:' . (int) min( $i * 40, 800 ) . 'ms" title="' . esc_attr( $b['desc'] ) . '">'
			. '<div class="cinsigb-img"><img src="' . esc_attr( $b['img'] ) . '" alt="" loading="lazy">' . ( $earned ? '' : '<span class="cinsigb-lock" aria-hidden="true"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg></span>' ) . '</div>'
			. '<h4 class="cinsigb-name">' . esc_html( $b['name'] ) . '</h4>'
			. '<p class="cinsigb-sub">' . esc_html( $sub ) . '</p>'
			. ( $acts ? '<div class="cinsigb-acts">' . $acts . '</div>' : '' )
			. '</article>';
	}

	/**
	 * [cinsig_insignias mostrar="todas|ganadas"]
	 *
	 * @param array $atts Atributos.
	 * @return string
	 */
	public static function shortcode_grid( $atts = array() ) {
		if ( ! is_user_logged_in() ) {
			return '';
		}
		$atts  = shortcode_atts( array( 'mostrar' => 'todas' ), $atts, 'cinsig_insignias' );
		$data  = self::for_user( get_current_user_id() );
		$total = count( $data['earned'] ) + count( $data['locked'] );
		$pct   = $total ? round( count( $data['earned'] ) / $total * 100 ) : 0;
		/* translators: 1: number of badges earned, 2: total number of badges */
		$count = sprintf( esc_html( _n( '%1$s of %2$s badge', '%1$s of %2$s badges', $total, 'insignio-certificados-insignias-tutor-lms' ) ), '<b>' . count( $data['earned'] ) . '</b>', (int) $total );
		$h     = self::css() . '<div class="cinsigb-wrap">'
			. '<div class="cinsigb-head"><div><p class="cinsigb-count">' . $count . '</p><div class="cinsigb-bar"><span style="width:' . (int) $pct . '%"></span></div></div></div>';
		if ( $data['earned'] ) {
			$h .= '<h3 class="cinsigb-h">' . esc_html__( 'Earned', 'insignio-certificados-insignias-tutor-lms' ) . '</h3><div class="cinsigb-grid">';
			foreach ( $data['earned'] as $i => $b ) {
				$h .= self::card( $b, true, $i );
			}
			$h .= '</div>';
		} else {
			$h .= '<p class="cinsigb-empty">' . esc_html__( 'You don’t have any badges yet. Complete your first course to earn your first one.', 'insignio-certificados-insignias-tutor-lms' ) . '</p>';
		}
		if ( 'todas' === $atts['mostrar'] && $data['locked'] ) {
			$h .= '<h3 class="cinsigb-h">' . esc_html__( 'Still to earn', 'insignio-certificados-insignias-tutor-lms' ) . '</h3><div class="cinsigb-grid">';
			foreach ( $data['locked'] as $i => $b ) {
				$h .= self::card( $b, false, $i );
			}
			$h .= '</div>';
		}
		return $h . '</div>';
	}

	/**
	 * [cinsig_insignias_resumen n="6"] — fila compacta para portadas.
	 *
	 * @param array $atts Atributos.
	 * @return string
	 */
	public static function shortcode_summary( $atts = array() ) {
		if ( ! is_user_logged_in() ) {
			return '';
		}
		$atts  = shortcode_atts( array( 'n' => 6 ), $atts, 'cinsig_insignias_resumen' );
		$data  = self::for_user( get_current_user_id() );
		$total = count( $data['earned'] ) + count( $data['locked'] );
		$url   = function_exists( 'tutor_utils' ) ? tutor_utils()->tutor_dashboard_url( self::SLUG ) : '';
		$show  = array_slice( $data['earned'], 0, max( 1, (int) $atts['n'] ) );
		$next  = array_slice( $data['locked'], 0, max( 0, (int) $atts['n'] - count( $show ) ) );
		$h     = self::css() . '<div class="cinsigb-sum"><div class="cinsigb-sum-row">';
		foreach ( $show as $i => $b ) {
			$h .= '<span class="cinsigb-mini is-earned" style="animation-delay:' . ( $i * 60 ) . 'ms" title="' . esc_attr( $b['name'] ) . '"><img src="' . esc_attr( $b['img'] ) . '" alt="' . esc_attr( $b['name'] ) . '"></span>';
		}
		foreach ( $next as $i => $b ) {
			$h .= '<span class="cinsigb-mini is-locked" title="' . esc_attr( $b['name'] . ' · ' . $b['how'] ) . '"><img src="' . esc_attr( $b['img'] ) . '" alt=""></span>';
		}
		/* translators: 1: number of badges earned, 2: total number of badges */
		$of = sprintf( esc_html__( '%1$d of %2$d', 'insignio-certificados-insignias-tutor-lms' ), count( $data['earned'] ), $total );
		/* translators: %s: "X of Y" count of badges (wrapped in bold) */
		$txt = sprintf( esc_html( _n( '%s badge earned', '%s badges earned', $total, 'insignio-certificados-insignias-tutor-lms' ) ), '<b>' . $of . '</b>' );
		$h  .= '</div><div class="cinsigb-sum-txt">' . $txt . ( $url ? ' · <a href="' . esc_url( $url ) . '">' . esc_html__( 'View all', 'insignio-certificados-insignias-tutor-lms' ) . '</a>' : '' ) . '</div></div>';
		return $h;
	}

	/* ---------------- Aviso "¡Nueva insignia!" ---------------- */

	/**
	 * Muestra las insignias nuevas (una vez).
	 */
	public static function popup() {
		if ( is_admin() || ! is_user_logged_in() || empty( CINSIG_Data::settings()['badges_popup'] ) ) {
			return;
		}
		$uid    = get_current_user_id();
		$data   = self::for_user( $uid );
		$keys   = wp_list_pluck( $data['earned'], 'key' );
		$seen   = get_user_meta( $uid, self::META_SEEN, true );
		if ( ! is_array( $seen ) ) {
			// Primera vez: las insignias ya ganadas no se anuncian.
			update_user_meta( $uid, self::META_SEEN, $keys );
			return;
		}
		$new = array_values(
			array_filter(
				$data['earned'],
				function ( $b ) use ( $seen ) {
					return ! in_array( $b['key'], $seen, true );
				}
			)
		);
		if ( ! $new ) {
			return;
		}
		$b    = $new[0];
		$more = count( $new ) - 1;
		$dash = function_exists( 'tutor_utils' ) ? tutor_utils()->tutor_dashboard_url( self::SLUG ) : '';
		$li   = ( CINSIG_LinkedIn::enabled() && ! empty( $b['completion'] ) && ! empty( $b['cert'] ) ) ? CINSIG_LinkedIn::add_url( $b['completion'] ) : '';
		self::css();
		$brand = CINSIG_Brand::get();
		wp_enqueue_script( 'cinsig-badges', CINSIG_URL . 'assets/js/cinsig-badges.js', array(), CINSIG_VERSION, true );
		wp_localize_script(
			'cinsig-badges',
			'CINSIG_BADGES',
			array(
				'keys'   => $keys,
				'nonce'  => wp_create_nonce( 'cinsig_badges_seen' ),
				'ajax'   => admin_url( 'admin-ajax.php' ),
				'colors' => array( $brand['primary'], $brand['accent'], CINSIG_Brand::mix( $brand['primary'], '#ffffff', 0.4 ), CINSIG_Brand::mix( $brand['accent'], '#ffffff', 0.4 ), '#ffffff' ),
			)
		);
		?>
		<div class="cinsigb-pop" id="cinsigb-pop" role="dialog" aria-modal="true" aria-labelledby="cinsigb-pop-t">
			<canvas class="cinsigb-confetti" id="cinsigb-confetti" aria-hidden="true"></canvas>
			<div class="cinsigb-pop-box">
				<p class="cinsigb-pop-k"><?php esc_html_e( 'New badge!', 'insignio-certificados-insignias-tutor-lms' ); ?></p>
				<div class="cinsigb-pop-img"><img src="<?php echo esc_attr( $b['img'] ); ?>" alt=""></div>
				<h3 id="cinsigb-pop-t"><?php echo esc_html( $b['name'] ); ?></h3>
				<p><?php echo esc_html( $b['desc'] ); ?><?php
				/* translators: %d: number of additional new badges */
				echo $more > 0 ? ' ' . esc_html( sprintf( _n( 'And %d more.', 'And %d more.', $more, 'insignio-certificados-insignias-tutor-lms' ), (int) $more ) ) : ''; ?></p>
				<div class="cinsigb-pop-acts">
					<?php if ( $dash ) : ?><a class="cinsigb-btn" href="<?php echo esc_url( $dash ); ?>"><?php esc_html_e( 'View my badges', 'insignio-certificados-insignias-tutor-lms' ); ?></a><?php endif; ?>
					<?php if ( $li ) : ?><a class="cinsigb-btn cinsigb-btn-li" href="<?php echo esc_url( $li ); ?>" target="_blank" rel="noopener"><?php echo CINSIG_LinkedIn::icon( 15 ); // phpcs:ignore ?><?php esc_html_e( 'Add to LinkedIn', 'insignio-certificados-insignias-tutor-lms' ); ?></a><?php endif; ?>
					<button type="button" class="cinsigb-btn cinsigb-btn-ghost" id="cinsigb-pop-x"><?php esc_html_e( 'Close', 'insignio-certificados-insignias-tutor-lms' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Marca insignias como vistas.
	 */
	public static function ajax_seen() {
		check_ajax_referer( 'cinsig_badges_seen' );
		$uid  = get_current_user_id();
		if ( ! $uid || ! current_user_can( 'read' ) ) {
			wp_send_json_error( null, 403 );
		}
		$keys = isset( $_POST['keys'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['keys'] ) ) : array(); // phpcs:ignore
		$seen = get_user_meta( $uid, self::META_SEEN, true );
		$seen = is_array( $seen ) ? $seen : array();
		update_user_meta( $uid, self::META_SEEN, array_values( array_unique( array_merge( $seen, $keys ) ) ) );
		wp_send_json_success();
	}
}

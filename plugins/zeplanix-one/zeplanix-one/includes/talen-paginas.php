<?php
/**
 * 2.2.25: pagina's, header en footer in meerdere talen + meta-omschrijving.
 *
 * Vertaling per bericht in de meta _zeplanix_page_tr = array( 'fr' => array( 'title' => …, 'content' => …, 'excerpt' => … ) ).
 * Geldt voor pagina's, sjabloondelen (header/footer), navigatiemenu's en herbruikbare blokken.
 * Op de website (?lang=fr) krijgt de bezoeker de vertaalde inhoud; interne links blijven in die taal.
 * In het beheer en de blokeditor verandert niets: daar staat altijd de inhoud in de hoofdtaal.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Is dit een gewone weergave op de website (niet beheer, REST of cron)? */
function zeplanix_tr_front() {
	return ! is_admin() && ! wp_doing_cron() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) && ! ( defined( 'WP_CLI' ) && WP_CLI );
}

/** Vertaling van een bericht in een taal (of null). */
function zeplanix_page_tr( $post_id, $lang = null ) {
	$lang = $lang ? $lang : zeplanix_lang();
	if ( ! $post_id || zeplanix_lang_base() === $lang ) {
		return null;
	}
	$all = get_post_meta( (int) $post_id, '_zeplanix_page_tr', true );
	return ( is_array( $all ) && ! empty( $all[ $lang ] ) && is_array( $all[ $lang ] ) ) ? $all[ $lang ] : null;
}

/** Vertaling bewaren (gebruikt door import/beheer en tests). Lege velden worden niet bewaard. */
function zeplanix_page_tr_save( $post_id, $lang, $data ) {
	$lang = sanitize_key( $lang );
	if ( ! $post_id || ! $lang || ! in_array( $lang, zeplanix_langs_all_codes(), true ) ) {
		return false;
	}
	$all          = get_post_meta( (int) $post_id, '_zeplanix_page_tr', true );
	$all          = is_array( $all ) ? $all : array();
	$all[ $lang ] = array_filter(
		array(
			'title'   => isset( $data['title'] ) ? wp_strip_all_tags( (string) $data['title'] ) : '',
			'content' => isset( $data['content'] ) ? ( current_user_can( 'unfiltered_html' ) ? (string) $data['content'] : wp_kses_post( (string) $data['content'] ) ) : '',
			'excerpt' => isset( $data['excerpt'] ) ? sanitize_textarea_field( (string) $data['excerpt'] ) : '',
		),
		'strlen'
	);
	if ( ! $all[ $lang ] ) {
		unset( $all[ $lang ] );
	}
	return (bool) update_post_meta( (int) $post_id, '_zeplanix_page_tr', wp_slash( $all ) );
}

/** Alle taalcodes die de plugin kent. */
function zeplanix_langs_all_codes() {
	return array_keys( (array) zeplanix_langs_all() );
}

/* Vertaalde inhoud in de opgehaalde berichten (pagina's, header/footer, menu's, blokken). */
add_filter(
	'the_posts',
	function ( $posts ) {
		if ( ! zeplanix_tr_front() || ! is_array( $posts ) || zeplanix_lang_base() === zeplanix_lang() ) {
			return $posts;
		}
		foreach ( $posts as $p ) {
			if ( ! $p instanceof WP_Post || ! in_array( $p->post_type, array( 'page', 'wp_template_part', 'wp_navigation', 'wp_block', 'post' ), true ) ) {
				continue;
			}
			$tr = zeplanix_page_tr( $p->ID );
			if ( ! $tr ) {
				continue;
			}
			if ( ! empty( $tr['title'] ) ) {
				$p->post_title = $tr['title'];
			}
			if ( ! empty( $tr['content'] ) ) {
				$p->post_content = $tr['content'];
			}
			if ( ! empty( $tr['excerpt'] ) ) {
				$p->post_excerpt = $tr['excerpt'];
			}
		}
		return $posts;
	},
	5
);

/*
 * Herbruikbare blokken en menu's haalt WordPress op met get_post() (zonder 'the_posts').
 * Blok: vertaalde inhoud renderen. Menu: labels vervangen via een tabel origineel → vertaling (zelfde volgorde van de blokken).
 */
add_filter(
	'pre_render_block',
	function ( $pre, $parsed ) {
		static $diepte = 0;
		if ( null !== $pre || 'core/block' !== ( $parsed['blockName'] ?? '' ) || empty( $parsed['attrs']['ref'] ) || $diepte > 3 || ! zeplanix_tr_front() || zeplanix_lang_base() === zeplanix_lang() ) {
			return $pre;
		}
		$ref = (int) $parsed['attrs']['ref'];
		$tr  = zeplanix_page_tr( $ref );
		if ( ! $tr || empty( $tr['content'] ) || 'publish' !== get_post_status( $ref ) || post_password_required( $ref ) ) {
			return $pre;
		}
		++$diepte;
		$out = do_blocks( $tr['content'] );
		--$diepte;
		return $out;
	},
	10,
	2
);

/** Tabel menulabel (hoofdtaal) → vertaling voor de huidige taal, uit alle vertaalde menu's. */
function zeplanix_tr_nav_map() {
	static $map = null;
	if ( null !== $map ) {
		return $map;
	}
	$map  = array();
	$lang = zeplanix_lang();
	$vlak = function ( $blocks, &$uit ) use ( &$vlak ) {
		foreach ( (array) $blocks as $b ) {
			if ( in_array( $b['blockName'] ?? '', array( 'core/navigation-link', 'core/navigation-submenu', 'core/home-link' ), true ) ) {
				$uit[] = (string) ( $b['attrs']['label'] ?? '' );
			}
			if ( ! empty( $b['innerBlocks'] ) ) {
				$vlak( $b['innerBlocks'], $uit );
			}
		}
	};
	foreach ( get_posts( array( 'post_type' => 'wp_navigation', 'post_status' => 'publish', 'numberposts' => 100 ) ) as $nav ) { // 2.2.27: zonder meta-query; get_posts() vult de metacache
		if ( ! metadata_exists( 'post', $nav->ID, '_zeplanix_page_tr' ) ) {
			continue;
		}
		$tr = zeplanix_page_tr( $nav->ID, $lang );
		if ( ! $tr || empty( $tr['content'] ) ) {
			continue;
		}
		$a = array();
		$b = array();
		$vlak( parse_blocks( $nav->post_content ), $a );
		$vlak( parse_blocks( $tr['content'] ), $b );
		if ( count( $a ) === count( $b ) ) {
			foreach ( $a as $i => $l ) {
				if ( '' !== $l && '' !== $b[ $i ] && ! isset( $map[ $l ] ) ) {
					$map[ $l ] = $b[ $i ];
				}
			}
		}
	}
	return $map;
}
/* Menu-items zijn geneste WP_Block-objecten (geen render_block_data): labels aanpassen op de lijst die het menu rendert. */
function zeplanix_tr_nav_blocks( $list ) {
	if ( ! zeplanix_tr_front() || zeplanix_lang_base() === zeplanix_lang() || ! is_iterable( $list ) ) {
		return $list;
	}
	$map = zeplanix_tr_nav_map();
	if ( ! $map ) {
		return $list;
	}
	foreach ( $list as $b ) {
		if ( ! $b instanceof WP_Block ) {
			continue;
		}
		if ( in_array( $b->name, array( 'core/navigation-link', 'core/navigation-submenu', 'core/home-link' ), true ) && isset( $b->attributes['label'] ) && isset( $map[ $b->attributes['label'] ] ) ) {
			$b->attributes['label'] = $map[ $b->attributes['label'] ];
		}
		if ( ! empty( $b->inner_blocks ) ) {
			zeplanix_tr_nav_blocks( $b->inner_blocks );
		}
	}
	return $list;
}
add_filter( 'block_core_navigation_render_inner_blocks', 'zeplanix_tr_nav_blocks' );

/* Titel in <title> en kruimelpaden (single_post_title gebruikt het onvertaalde object). */
add_filter(
	'single_post_title',
	function ( $title, $post = null ) {
		if ( ! $post instanceof WP_Post || ! zeplanix_tr_front() || zeplanix_lang_base() === zeplanix_lang() ) {
			return $title;
		}
		$tr = zeplanix_page_tr( $post->ID );
		return ( $tr && ! empty( $tr['title'] ) ) ? wp_kses_post( $tr['title'] ) : $title; // 2.2.27: vertaalde titel opgeschoond
	},
	5,
	2
);

/* Titels in menu's en links (get_the_title op een id) ook vertalen. */
add_filter(
	'the_title',
	function ( $title, $id = 0 ) {
		if ( ! $id || ! zeplanix_tr_front() || zeplanix_lang_base() === zeplanix_lang() ) {
			return $title;
		}
		$tr = zeplanix_page_tr( $id );
		return ( $tr && ! empty( $tr['title'] ) ) ? wp_kses_post( $tr['title'] ) : $title; // 2.2.27: vertaalde titel opgeschoond
	},
	5,
	2
);

/**
 * Interne links blijven in de taal van de bezoeker (?lang=fr). Alleen gewone pagina-links:
 * niet naar beheer, bestanden, het dashboard of ankers, en nooit dubbel.
 */
function zeplanix_tr_links( $html ) {
	if ( '' === $html || false === strpos( $html, 'href=' ) ) {
		return $html;
	}
	$lang = zeplanix_lang();
	$home = untrailingslashit( home_url() );
	/* Alleen <a>-tags; een taalkeuzelink (hreflang/lang) of data-zeplanix-nolang blijft zoals hij is. */
	return preg_replace_callback(
		'/<a\b[^>]*>/i',
		function ( $tag ) use ( $home, $lang ) {
			if ( preg_match( '/\s(hreflang|lang|data-zeplanix-nolang)\s*=/i', $tag[0] ) ) {
				return $tag[0];
			}
			return preg_replace_callback(
				'/\bhref=(["\'])([^"\']*)\1/i',
				function ( $m ) use ( $home, $lang ) {
					$u = html_entity_decode( $m[2], ENT_QUOTES );
					if ( '' === $u || '#' === $u[0] || preg_match( '#^(mailto|tel|sms|javascript|data|whatsapp):#i', $u ) ) {
						return $m[0];
					}
					if ( 0 === strpos( $u, '//' ) || ( preg_match( '#^https?://#i', $u ) && 0 !== stripos( $u, $home ) ) ) {
						return $m[0]; // ander domein
					}
					$path = (string) wp_parse_url( $u, PHP_URL_PATH );
					if ( preg_match( '#/(wp-admin|wp-content|wp-includes|wp-json|wp-login\.php|dashboard|feed)(/|$)#', $path ) || preg_match( '#\.[a-z0-9]{2,5}$#i', $path ) || preg_match( '/[?&](amp;)?lang=/', $u ) ) {
						return $m[0];
					}
					$abs = preg_match( '#^https?://#i', $u ) ? $u : ( '/' === $u[0] ? $home . $u : $u );
					return 'href=' . $m[1] . esc_url( add_query_arg( 'lang', $lang, $abs ) ) . $m[1];
				},
				$tag[0],
				1
			);
		},
		$html
	);
}
add_filter(
	'render_block',
	function ( $html, $block ) {
		if ( ! zeplanix_tr_front() || zeplanix_lang_base() === zeplanix_lang() || ! is_string( $html ) ) {
			return $html;
		}
		/* Alleen bovenste lagen die zelf HTML maken; geneste blokken zijn dan al gedaan (idempotent). */
		return zeplanix_tr_links( $html );
	},
	20,
	2
);

/* hreflang voor vertaalde pagina's (voertuigen doet front.php al). */
add_action(
	'wp_head',
	function () {
		if ( ! is_singular() || is_singular( ZEPLANIX_PT ) ) {
			return;
		}
		$id  = get_queried_object_id();
		$all = get_post_meta( $id, '_zeplanix_page_tr', true );
		if ( ! is_array( $all ) || ! $all ) {
			return;
		}
		$url = get_permalink( $id );
		echo '<link rel="alternate" hreflang="' . esc_attr( zeplanix_lang_tag( zeplanix_lang_base() ) ) . '" href="' . esc_url( $url ) . '">' . "\n";
		foreach ( array_keys( $all ) as $l ) {
			if ( in_array( $l, zeplanix_langs_on(), true ) ) {
				echo '<link rel="alternate" hreflang="' . esc_attr( zeplanix_lang_tag( $l ) ) . '" href="' . esc_url( zeplanix_lang_url( $url, $l ) ) . '">' . "\n";
			}
		}
		echo '<link rel="alternate" hreflang="x-default" href="' . esc_url( $url ) . '">' . "\n";
	},
	5
);

/* Samenvatting bij pagina's: dient als meta-omschrijving. */
add_action(
	'init',
	function () {
		add_post_type_support( 'page', 'excerpt' );
	}
);

/** Meta-omschrijving voor de huidige pagina ('' = geen). */
function zeplanix_meta_description() {
	$max  = 158;
	$trim = function ( $s ) use ( $max ) {
		$s = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( html_entity_decode( (string) $s, ENT_QUOTES, 'UTF-8' ) ) ) );
		if ( mb_strlen( $s ) <= $max ) {
			return $s;
		}
		$s = mb_substr( $s, 0, $max - 1 );
		$p = zeplanix_strrpos( $s, ' ' ); // 2.2.31: ook zonder mbstring
		return rtrim( false !== $p ? mb_substr( $s, 0, $p ) : $s, ' ,.;:-–' ) . '…';
	};
	if ( is_singular( ZEPLANIX_PT ) ) {
		$id    = get_queried_object_id();
		$c     = zeplanix_car( $id );
		$parts = array_filter(
			array(
				$c['title'],
				zeplanix_get( $id, 'bouwjaar' ),
				zeplanix_get( $id, 'km' ) ? number_format_i18n( (int) zeplanix_get( $id, 'km' ) ) . ' km' : '',
				'verkocht' === $c['status'] ? zeplanix_l( 'verkocht', 'sold', 'vendu', 'verkauft', 'vendido' ) : ( (float) zeplanix_get( $id, 'prijs' ) ? zeplanix_price( zeplanix_get( $id, 'prijs' ) ) : '' ),
			)
		);
		$stad = preg_match( '/\b\d{4,5}\s+([^,\d]+)$/u', trim( (string) zeplanix_opt( 'adres' ) ), $m ) ? trim( $m[1] ) : '';
		$bij  = sprintf( zeplanix_l( 'Te koop bij %s', 'For sale at %s', 'À vendre chez %s', 'Zu verkaufen bei %s', 'En venta en %s' ), zeplanix_name() )
			. ( $stad ? zeplanix_l( ' in ', ' in ', ' à ', ' in ', ' en ' ) . $stad : '' ) . '.';
		return $trim( implode( ', ', $parts ) . '. ' . $bij );
	}
	if ( is_front_page() ) {
		$id = (int) get_option( 'page_on_front' );
		$p  = $id ? get_post( $id ) : null;
		$tr = $p ? zeplanix_page_tr( $p->ID ) : null;
		if ( $tr && ! empty( $tr['excerpt'] ) ) {
			return $trim( $tr['excerpt'] );
		}
		if ( $p && '' !== trim( $p->post_excerpt ) ) {
			return $trim( $p->post_excerpt );
		}
		$o = trim( (string) zeplanix_opt( 'seo_omschrijving' ) );
		return '' !== $o ? $trim( $o ) : '';
	}
	if ( is_singular() ) {
		$p  = get_queried_object();
		$tr = $p instanceof WP_Post ? zeplanix_page_tr( $p->ID ) : null;
		if ( $tr && ! empty( $tr['excerpt'] ) ) {
			return $trim( $tr['excerpt'] );
		}
		if ( $p instanceof WP_Post && '' !== trim( $p->post_excerpt ) ) {
			return $trim( $p->post_excerpt );
		}
	}
	return '';
}

/* Alleen als er geen SEO-plugin is die dit al doet. */
add_action(
	'wp_head',
	function () {
		if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' ) || defined( 'THE_SEO_FRAMEWORK_VERSION' ) || defined( 'SQ_VERSION' ) ) {
			return;
		}
		$d = zeplanix_meta_description();
		if ( '' !== $d ) {
			echo '<meta name="description" content="' . esc_attr( $d ) . '">' . "\n";
		}
	},
	1
);

/*
 * Vertalingen lezen en bewaren via REST: /wp-json/zeplanix/v1/vertaling/<id> (GET) en POST met lang, title, content, excerpt.
 * Alleen voor wie dat bericht mag bewerken. Werkt voor pagina's, sjabloondelen, menu's en herbruikbare blokken.
 */
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'zeplanix/v1',
			'/vertaling/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => function ( $r ) {
						return current_user_can( 'edit_post', (int) $r['id'] );
					},
					'callback'            => function ( $r ) {
						$all = get_post_meta( (int) $r['id'], '_zeplanix_page_tr', true );
						return rest_ensure_response( is_array( $all ) ? $all : new stdClass() );
					},
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => function ( $r ) {
						$p = get_post( (int) $r['id'] );
						return $p && in_array( $p->post_type, array( 'page', 'post', 'wp_template_part', 'wp_navigation', 'wp_block' ), true ) && current_user_can( 'edit_post', $p->ID );
					},
					'args'                => array(
						'lang' => array( 'required' => true, 'type' => 'string' ),
					),
					'callback'            => function ( $r ) {
						$lang = sanitize_key( (string) $r['lang'] );
						if ( zeplanix_lang_base() === $lang || ! in_array( $lang, zeplanix_langs_all_codes(), true ) ) {
							return new WP_Error( 'zeplanix_lang', 'Onbekende taal of hoofdtaal.', array( 'status' => 400 ) );
						}
						zeplanix_page_tr_save( (int) $r['id'], $lang, array( 'title' => (string) $r['title'], 'content' => (string) $r['content'], 'excerpt' => (string) $r['excerpt'] ) );
						$all = get_post_meta( (int) $r['id'], '_zeplanix_page_tr', true );
						return rest_ensure_response( array( 'ok' => true, 'lang' => $lang, 'velden' => isset( $all[ $lang ] ) ? array_keys( $all[ $lang ] ) : array() ) );
					},
				),
			)
		);
	}
);

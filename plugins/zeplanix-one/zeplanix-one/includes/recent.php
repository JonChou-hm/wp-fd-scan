<?php
/**
 * 1.46.0 – Recente voertuigen: één blok dat de dealer overal kan plaatsen.
 * - shortcode [zeplanix_recent] (ook in Elementor, Divi … via een shortcode-widget)
 * - WordPress-widget "Zeplanix – Recente voertuigen" (Weergave › Widgets, zijbalk of footer)
 * - blok "Recente voertuigen" in de blok-editor (pagina's, berichten en blokthema's)
 * Optioneel een tweede rij "Onlangs verkocht" eronder, en een rustige, doorlopende automatische scroll
 * (pauzeert bij muis, focus of aanraken, stopt buiten beeld en volgt "minder beweging" van het toestel).
 *
 * @package Zeplanix One
 */

defined( 'ABSPATH' ) || exit;

/** Beheertekst in de taal van de gebruiker (Nederlands is de bron). */
function zeplanix_rec_t( $s ) {
	return is_admin() && function_exists( 'zeplanix_admin_tr' ) ? zeplanix_admin_tr( $s ) : $s;
}

/** Standaardinstellingen (shortcode, widget en blok gebruiken dezelfde sleutels). */
function zeplanix_recent_defaults() {
	return array(
		'aantal'          => 6,
		'knop'            => 'ja',
		'stijl'           => 'licht',
		'titel'           => '',
		'soort'           => '',
		'scroll'          => 'auto',
		'snelheid'        => 'normaal',
		'verkocht'        => 'nee',
		'verkocht_aantal' => 6,
		'verkocht_titel'  => '',
	);
}

/** Keuzes voor de instellingen van de widget en het blok. */
function zeplanix_recent_choices() {
	$soort = array( '' => 'Alle soorten' );
	foreach ( zeplanix_soorten_on() as $k => $d ) {
		$soort[ $k ] = $d[0];
	}
	return array(
		'stijl'    => array( 'licht' => 'Licht', 'donker' => 'Donker' ),
		'scroll'   => array( 'auto' => 'Automatisch scrollen', 'knoppen' => 'Alleen met pijltjes' ),
		'snelheid' => array( 'rustig' => 'Rustig', 'normaal' => 'Normaal', 'snel' => 'Snel' ),
		'verkocht' => array( 'nee' => 'Niet tonen', 'ja' => 'Tonen onder de recente voertuigen' ),
		'knop'     => array( 'ja' => 'Ja', 'nee' => 'Nee' ),
		'soort'    => $soort,
	);
}

/** Instellingen nakijken en opschonen. */
function zeplanix_recent_clean( $a ) {
	$d = zeplanix_recent_defaults();
	$a = wp_parse_args( (array) $a, $d );
	$c = zeplanix_recent_choices();
	foreach ( array( 'stijl', 'scroll', 'snelheid', 'verkocht', 'knop' ) as $k ) {
		$a[ $k ] = isset( $c[ $k ][ (string) $a[ $k ] ] ) ? (string) $a[ $k ] : $d[ $k ];
	}
	$a['soort']           = isset( zeplanix_soorten()[ (string) $a['soort'] ] ) ? (string) $a['soort'] : '';
	$a['aantal']          = max( 1, min( 24, (int) $a['aantal'] ) );
	$a['verkocht_aantal'] = max( 1, min( 24, (int) $a['verkocht_aantal'] ) );
	$a['titel']           = sanitize_text_field( (string) $a['titel'] );
	$a['verkocht_titel']  = sanitize_text_field( (string) $a['verkocht_titel'] );
	return $a;
}

/** Eén rij (recent of verkocht). */
function zeplanix_recent_row( $posts, $a, $kick, $title, $all_btn, $total, $is_sold, $uid ) {
	$speed = array( 'rustig' => 24, 'normaal' => 40, 'snel' => 64 );
	$auto  = 'auto' === $a['scroll'];
	$tid   = $uid . ( $is_sold ? '-v' : '-r' );
	$h     = '<div class="zeplanix-rec-row' . ( $is_sold ? ' is-sold' : '' ) . '" data-zeplanix-recent' . ( $auto ? ' data-auto="' . (int) $speed[ $a['snelheid'] ] . '" data-way="' . ( $is_sold ? '-1' : '1' ) . '"' : '' ) . '>';
	$h    .= '<div class="zeplanix-rec-head"><div><span class="zeplanix-kick">' . esc_html( $kick ) . '</span><h2 class="zeplanix-rec-title" id="' . esc_attr( $tid ) . '">' . esc_html( $title ) . '</h2></div>';
	$h    .= '<div class="zeplanix-rec-nav">';
	if ( $auto ) {
		$h .= '<button type="button" class="zeplanix-rec-btn zeplanix-rec-play" aria-controls="' . esc_attr( $tid ) . '-t" data-l-pause="' . esc_attr( zeplanix_l( 'Automatisch scrollen pauzeren', 'Pause automatic scrolling', 'Mettre le défilement en pause', 'Automatisches Scrollen anhalten', 'Pausar el desplazamiento automático' ) ) . '" data-l-play="' . esc_attr( zeplanix_l( 'Automatisch scrollen starten', 'Start automatic scrolling', 'Lancer le défilement automatique', 'Automatisches Scrollen starten', 'Iniciar el desplazamiento automático' ) ) . '" aria-label="' . esc_attr( zeplanix_l( 'Automatisch scrollen pauzeren', 'Pause automatic scrolling', 'Mettre le défilement en pause', 'Automatisches Scrollen anhalten', 'Pausar el desplazamiento automático' ) ) . '"><svg class="zeplanix-i" viewBox="0 0 24 24" aria-hidden="true"><path class="i-pause" d="M8 5v14M16 5v14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/><path class="i-play" d="M8 5.5v13l11-6.5z" fill="currentColor"/></svg></button>';
	}
	$h .= '<button type="button" class="zeplanix-rec-btn" data-dir="-1" aria-controls="' . esc_attr( $tid ) . '-t" aria-label="' . esc_attr( zeplanix_t( 'vorige' ) ) . '">' . zeplanix_icon( 'left' ) . '</button><button type="button" class="zeplanix-rec-btn" data-dir="1" aria-controls="' . esc_attr( $tid ) . '-t" aria-label="' . esc_attr( zeplanix_t( 'volgende' ) ) . '">' . zeplanix_icon( 'right' ) . '</button></div></div>';
	$h .= '<div class="zeplanix-rec-track zeplanix-cards" id="' . esc_attr( $tid ) . '-t" role="region" aria-labelledby="' . esc_attr( $tid ) . '" tabindex="0">';
	foreach ( $posts as $p ) {
		$h .= zeplanix_card( $p->ID );
	}
	if ( $all_btn ) {
		$h .= '<a class="zeplanix-rec-all" href="' . esc_url( zeplanix_lang_url( zeplanix_opt( 'aanbod_url' ) ) ) . '"><span class="zeplanix-rec-count">' . (int) $total . '</span><b>' . esc_html( zeplanix_t( 'volledig' ) ) . '</b><em>' . esc_html( sprintf( zeplanix_t( 'n_wagens' ), $total ) ) . '</em>' . zeplanix_icon( 'arrow' ) . '</a>';
	}
	$h .= '</div><div class="zeplanix-rec-progress" aria-hidden="true"><i></i></div></div>';
	return $h;
}

/**
 * Opmaak en scripts. Ook als het blok pas laat op de pagina komt (widget in de footer, sjabloondeel van een blokthema),
 * zodat de kaarten er overal hetzelfde uitzien als in het aanbod.
 */
function zeplanix_recent_assets() {
	if ( ! wp_style_is( 'zeplanix', 'registered' ) ) {
		wp_register_style( 'zeplanix', ZEPLANIX_URL . 'assets/zeplanix.css', array(), ZEPLANIX_VERSION );
	}
	/* 2.2.19: dezelfde opmaak als het aanbod. In een blokthema komt de inhoud vóór wp_enqueue_scripts: dan daar laden. */
	if ( 'signature' === zeplanix_page_style() ) {
		$GLOBALS['zeplanix_showroom_css'] = true; // showroom.css als laatste in de footer, zoals bij het aanbod
	}
	if ( did_action( 'wp_enqueue_scripts' ) ) {
		zeplanix_recent_styles();
	} elseif ( ! has_action( 'wp_enqueue_scripts', 'zeplanix_recent_styles' ) ) {
		add_action( 'wp_enqueue_scripts', 'zeplanix_recent_styles', 30 );
	}
	if ( ! wp_script_is( 'zeplanix', 'registered' ) ) {
		return; // nog voor wp_enqueue_scripts (bv. in de editor): daar is geen script nodig
	}
	wp_enqueue_script( 'zeplanix' );
	if ( zeplanix_mod( 'favorieten' ) ) {
		wp_enqueue_script( 'zeplanix-showroom', ZEPLANIX_URL . 'assets/showroom-tools.js', array( 'zeplanix' ), ZEPLANIX_VERSION, true );
	}
}

/** 2.2.19: alle stylesheets van de kaarten in het aanbod (stijl, thema, Signature, Modern V1, kaartstijl van Pro). */
function zeplanix_recent_styles() {
	if ( ! wp_style_is( 'zeplanix', 'registered' ) ) {
		wp_register_style( 'zeplanix', ZEPLANIX_URL . 'assets/zeplanix.css', array(), ZEPLANIX_VERSION );
	}
	wp_enqueue_style( 'zeplanix' );
	wp_enqueue_style( 'zeplanix-showroom', ZEPLANIX_URL . 'assets/showroom-cards.css', array( 'zeplanix' ), ZEPLANIX_VERSION );
	wp_enqueue_style( 'zeplanix-stijl-plus', ZEPLANIX_URL . 'assets/stijl-plus.css', array( 'zeplanix-showroom' ), ZEPLANIX_VERSION ); // 2.1.4
	wp_enqueue_style( 'zeplanix-zijbalk', ZEPLANIX_URL . 'assets/zijbalk.css', array( 'zeplanix' ), ZEPLANIX_VERSION ); // kaarten van Modern V1
	$ps = zeplanix_page_style();
	if ( function_exists( 'zeplanix_thema' ) && zeplanix_thema() ) {
		wp_enqueue_style( 'zeplanix-stijl-thema', ZEPLANIX_URL . 'assets/stijl-thema.css', array( 'zeplanix' ), ZEPLANIX_VERSION );
		if ( 'signature' === $ps ) {
			wp_enqueue_style( 'zeplanix-stijl-signature', ZEPLANIX_URL . 'assets/stijl-signature.css', array( 'zeplanix-stijl-thema' ), ZEPLANIX_VERSION );
		}
	}
	if ( ! in_array( $ps, array( 'modern', 'signature' ), true ) && file_exists( ZEPLANIX_DIR . 'assets/stijl-' . $ps . '.css' ) ) {
		wp_enqueue_style( 'zeplanix-stijl-' . $ps, ZEPLANIX_URL . 'assets/stijl-' . $ps . '.css', array( 'zeplanix' ), ZEPLANIX_VERSION );
	}
	wp_enqueue_style( 'zeplanix-aanbod-stijlen', ZEPLANIX_URL . 'assets/aanbod-stijlen.css', array( 'zeplanix' ), ZEPLANIX_VERSION );
	do_action( 'zeplanix_recent_assets' ); // Zeplanix One Pro: kaartstijlen
}

/** De HTML van het blok. */
function zeplanix_recent_html( $atts ) {
	$a = zeplanix_recent_clean( $atts );
	zeplanix_recent_assets();
	$avail = array();
	$sold  = array();
	foreach ( zeplanix_all_cars() as $p ) {
		if ( '' !== $a['soort'] && zeplanix_soort( $p->ID ) !== $a['soort'] ) {
			continue;
		}
		if ( 'verkocht' === zeplanix_status( $p->ID ) ) {
			$sold[] = $p;
		} else {
			$avail[] = $p;
		}
	}
	$out   = array_slice( $avail, 0, $a['aantal'] );
	$sold  = 'ja' === $a['verkocht'] ? array_slice( $sold, 0, $a['verkocht_aantal'] ) : array();
	if ( ! $out && ! $sold ) {
		return '';
	}
	static $n = 0;
	++$n;
	$uid   = 'zeplanix-rec-' . $n;
	$title = '' !== $a['titel'] ? $a['titel'] : zeplanix_l( 'Recent binnengekomen', 'Recently arrived', 'Arrivés récemment', 'Neu eingetroffen', 'Recién llegados' );
	/* 2.2.19: kaarten zoals in het aanbod en de showroom: zelfde klassen (stijl, thema, kaartstijl van Pro) en kleurvariabelen. */
	$cls   = ' zeplanix-inv is-recent' . zeplanix_thema_class() . zeplanix_stijl_class() . (string) apply_filters( 'zeplanix_recent_class', '' );
	$h     = '<section class="zeplanix zeplanix-recent' . esc_attr( $cls ) . ' is-' . ( 'licht' === $a['stijl'] ? 'light' : 'dark' ) . ( 'auto' === $a['scroll'] ? ' is-rec-auto' : '' ) . '">'; // kleurvariabelen: zeplanix_recent_kses()
	if ( $out ) {
		$h .= zeplanix_recent_row( $out, $a, zeplanix_l( 'Ons aanbod', 'Our inventory', 'Nos véhicules', 'Unsere Fahrzeuge', 'Nuestros vehículos' ), $title, 'ja' === $a['knop'], count( $avail ), false, $uid );
	}
	if ( $sold ) {
		$st = '' !== $a['verkocht_titel'] ? $a['verkocht_titel'] : zeplanix_l( 'Onlangs verkocht', 'Recently sold', 'Vendus récemment', 'Kürzlich verkauft', 'Vendidos recientemente' );
		$h .= zeplanix_recent_row( $sold, $a, zeplanix_l( 'Nieuwe eigenaar gevonden', 'Found a new owner', 'Nouveau propriétaire trouvé', 'Neuer Besitzer gefunden', 'Nuevo propietario encontrado' ), $st, false, 0, true, $uid );
	}
	return $h . '</section>';
}

/**
 * 2.2.27: de kleurvariabelen van het thema als style op de sectie, vóór wp_kses(). wp_kses() laat ze staan dankzij
 * zeplanix_kses_allow_theme_vars() (alleen eigen --zx-*-variabelen met een veilige waarde).
 */
function zeplanix_recent_style( $html ) {
	$css = function_exists( 'zeplanix_thema_css' ) ? zeplanix_thema_css() : '';
	if ( '' === $css ) {
		return $html;
	}
	$r = preg_replace( '/<section class="(zeplanix zeplanix-recent[^"]*)">/', '<section class="$1" style="' . esc_attr( $css ) . '">', $html );
	return null === $r ? $html : $r;
}

/** Bestaande naam (ook voor Pro): eerst de stijl, dan wp_kses() als laatste stap. */
function zeplanix_recent_kses( $html ) {
	return wp_kses( zeplanix_recent_style( $html ), zeplanix_kses_html() );
}

/** [zeplanix_recent aantal="6" verkocht="ja" scroll="auto" snelheid="rustig" stijl="donker" soort="motor" titel="…"] */
add_shortcode(
	'zeplanix_recent',
	function ( $atts ) {
		return wp_kses( zeplanix_recent_style( zeplanix_recent_html( shortcode_atts( zeplanix_recent_defaults(), $atts, 'zeplanix_recent' ) ) ), zeplanix_kses_html() ); // 2.2.27: wp_kses als laatste stap
	}
);

/* ---------------------------------------------------------------
 * Widget (klassieke widgets: zijbalk, footer …)
 * ------------------------------------------------------------- */
if ( class_exists( 'WP_Widget' ) ) {
	/** Widget "Zeplanix – Recente voertuigen". */
	class ZEPLANIX_Recent_Widget extends WP_Widget {
		/** Aanmaken. */
		public function __construct() {
			parent::__construct( 'zeplanix_recent', zeplanix_rec_t( 'Zeplanix – Recente voertuigen' ), array( 'description' => zeplanix_rec_t( 'Je nieuwste voertuigen met automatische scroll, optioneel met de laatst verkochte eronder.' ), 'customize_selective_refresh' => true ) );
		}

		/**
		 * Tonen op de website.
		 *
		 * @param array $args     Omhulling van het thema.
		 * @param array $instance Instellingen.
		 */
		public function widget( $args, $instance ) {
			$html = zeplanix_recent_html( (array) $instance );
			if ( '' === $html ) {
				return;
			}
			echo wp_kses( zeplanix_recent_style( $args['before_widget'] . $html . $args['after_widget'] ), zeplanix_kses_html() ); // 2.2.27
		}

		/**
		 * Instellingen in het beheer.
		 *
		 * @param array $instance Instellingen.
		 */
		public function form( $instance ) {
			$a = zeplanix_recent_clean( $instance );
			$c = zeplanix_recent_choices();
			$t = array(
				'titel'           => 'Titel (leeg = "Recent binnengekomen")',
				'aantal'          => 'Aantal voertuigen',
				'soort'           => 'Soort voertuig',
				'scroll'          => 'Scrollen',
				'snelheid'        => 'Snelheid',
				'stijl'           => 'Stijl',
				'knop'            => 'Tegel "Volledig aanbod" tonen',
				'verkocht'        => 'Verkochte voertuigen',
				'verkocht_aantal' => 'Aantal verkochte voertuigen',
				'verkocht_titel'  => 'Titel verkochte rij (leeg = "Onlangs verkocht")',
			);
			foreach ( $t as $k => $label ) {
				$id = $this->get_field_id( $k );
				echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html( zeplanix_rec_t( $label ) ) . '</label>';
				if ( isset( $c[ $k ] ) ) {
					echo '<select class="widefat" id="' . esc_attr( $id ) . '" name="' . esc_attr( $this->get_field_name( $k ) ) . '">';
					foreach ( $c[ $k ] as $v => $l ) {
						echo '<option value="' . esc_attr( $v ) . '"' . selected( (string) $a[ $k ], (string) $v, false ) . '>' . esc_html( zeplanix_rec_t( $l ) ) . '</option>';
					}
					echo '</select>';
				} elseif ( in_array( $k, array( 'aantal', 'verkocht_aantal' ), true ) ) {
					echo '<input class="tiny-text" type="number" min="1" max="24" step="1" id="' . esc_attr( $id ) . '" name="' . esc_attr( $this->get_field_name( $k ) ) . '" value="' . esc_attr( (string) $a[ $k ] ) . '">';
				} else {
					echo '<input class="widefat" type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $this->get_field_name( $k ) ) . '" value="' . esc_attr( $a[ $k ] ) . '">';
				}
				echo '</p>';
			}
		}

		/**
		 * Opslaan.
		 *
		 * @param array $new_instance Nieuwe instellingen.
		 * @param array $old_instance Oude instellingen.
		 */
		public function update( $new_instance, $old_instance ) {
			return zeplanix_recent_clean( $new_instance );
		}
	}
	add_action(
		'widgets_init',
		function () {
			register_widget( 'ZEPLANIX_Recent_Widget' );
		}
	);
}

/* ---------------------------------------------------------------
 * Blok voor de blok-editor (server-side weergave, dus altijd gelijk aan de website)
 * ------------------------------------------------------------- */
add_action(
	'init',
	function () {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		if ( ! wp_style_is( 'zeplanix', 'registered' ) ) {
			wp_register_style( 'zeplanix', ZEPLANIX_URL . 'assets/zeplanix.css', array(), ZEPLANIX_VERSION ); // ook in de editor, zodat het voorbeeld klopt
		}
		if ( ! wp_style_is( 'zeplanix-showroom', 'registered' ) ) {
			wp_register_style( 'zeplanix-showroom', ZEPLANIX_URL . 'assets/showroom-cards.css', array( 'zeplanix' ), ZEPLANIX_VERSION );
		}
		/* 2.2.19: het voorbeeld in de editor toont dezelfde kaart als de website (stijl, thema, Signature, kaartstijl van Pro). */
		$ed = array( 'zeplanix', 'zeplanix-showroom' );
		$ps = zeplanix_page_style();
		$rs = array( 'zeplanix-rec-ed-plus' => 'stijl-plus.css', 'zeplanix-rec-ed-zijbalk' => 'zijbalk.css' );
		if ( function_exists( 'zeplanix_thema' ) && zeplanix_thema() ) {
			$rs['zeplanix-rec-ed-thema'] = 'stijl-thema.css';
			if ( 'signature' === $ps ) {
				$rs['zeplanix-rec-ed-sig']      = 'stijl-signature.css';
				$rs['zeplanix-rec-ed-showroom'] = 'showroom.css';
			}
		} elseif ( file_exists( ZEPLANIX_DIR . 'assets/stijl-' . $ps . '.css' ) ) {
			$rs[ 'zeplanix-rec-ed-' . $ps ] = 'stijl-' . $ps . '.css';
		}
		$rs['zeplanix-rec-ed-stijlen'] = 'aanbod-stijlen.css';
		foreach ( $rs as $hd => $f ) {
			wp_register_style( $hd, ZEPLANIX_URL . 'assets/' . $f, array( 'zeplanix' ), ZEPLANIX_VERSION );
			$ed[] = $hd;
		}
		$ed = (array) apply_filters( 'zeplanix_recent_editor_styles', $ed ); // Zeplanix One Pro: kaartstijlen
		wp_register_script( 'zeplanix-recent-block', ZEPLANIX_URL . 'assets/recent-block.js', array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ), ZEPLANIX_VERSION, true );
		$c = zeplanix_recent_choices();
		$o = array();
		foreach ( $c as $k => $list ) {
			$o[ $k ] = array();
			foreach ( $list as $v => $l ) {
				$o[ $k ][] = array(
					'value' => (string) $v,
					'label' => zeplanix_rec_t( $l ),
				);
			}
		}
		$labels = array();
		foreach ( array( 'Recente voertuigen', 'Je nieuwste voertuigen met automatische scroll, optioneel met de laatst verkochte eronder.', 'Inhoud', 'Titel (leeg = "Recent binnengekomen")', 'Aantal voertuigen', 'Soort voertuig', 'Tegel "Volledig aanbod" tonen', 'Beweging en stijl', 'Scrollen', 'Snelheid', 'Stijl', 'Verkochte voertuigen', 'Aantal verkochte voertuigen', 'Titel verkochte rij (leeg = "Onlangs verkocht")', 'Nog geen voertuigen om te tonen. Voeg eerst een voertuig toe.' ) as $l ) {
			$labels[ $l ] = zeplanix_rec_t( $l );
		}
		wp_add_inline_script( 'zeplanix-recent-block', 'window.zeplanixRecentBlock=' . wp_json_encode( array( 'o' => $o, 't' => $labels ) ) . ';', 'before' );
		$attrs = array();
		foreach ( zeplanix_recent_defaults() as $k => $v ) {
			$attrs[ $k ] = array(
				'type'    => is_int( $v ) ? 'number' : 'string',
				'default' => $v,
			);
		}
		register_block_type(
			'zeplanix/recent-vehicles',
			array(
				'api_version'     => 3,
				'title'           => 'Recente voertuigen',
				'category'        => 'widgets',
				'icon'            => 'car',
				'editor_script'   => 'zeplanix-recent-block',
				'editor_style'    => $ed,
				'attributes'      => $attrs,
				'supports'        => array(
					'align' => array( 'wide', 'full' ),
					'html'  => false,
				),
				'render_callback' => function ( $atts ) {
					$html = zeplanix_recent_html( $atts );
					return '' === $html ? '' : wp_kses( zeplanix_recent_style( '<div ' . get_block_wrapper_attributes( array( 'class' => 'zeplanix-recent-block' ) ) . '>' . $html . '</div>' ), zeplanix_kses_html() ); // 2.2.27
				},
			)
		);
	}
);

/* Styles al in de kop laden als het blok op de pagina staat (geen flits zonder opmaak). */
add_action(
	'wp_enqueue_scripts',
	function () {
		global $post;
		if ( $post instanceof WP_Post && function_exists( 'has_block' ) && has_block( 'zeplanix/recent-vehicles', $post ) ) {
			zeplanix_recent_assets();
		}
	},
	19
);

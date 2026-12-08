<?php
/**
 * Beheer in alle talen (1.42.0).
 *
 * Het beheer is in het Nederlands geschreven. Deze laag vertaalt de schermen van de plugin bij het tonen:
 * alleen tekst tussen tags en een paar attributen (placeholder, title, aria-label, knoppen), op exacte overeenkomst
 * met het woordenboek. Getallen worden bewaard ("3 voertuig(en)" → "3 vehicle(s)"). Wat de gebruiker zelf typte
 * (inhoud van tekstvakken, ingevulde waarden, scripts) wordt nooit aangeraakt.
 *
 * Taal: per gebruiker te kiezen (Functies › Talen › Taal van het beheer); standaard de WordPress-taal van de gebruiker.
 * Woordenboeken: languages/admin/<taal>.php (met de hand: en, fr, de, es). Andere talen: eenmalig via DeepL vanuit het
 * Engels, bewaard in de optie zeplanix_admin_i18n_<taal>. Zonder vertaling: Engels.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Taal van het beheer voor de huidige gebruiker ('nl' = geen vertaling). */
function zeplanix_admin_lang() {
	static $l = null;
	if ( null !== $l ) {
		return $l;
	}
	$pick = (string) get_user_meta( get_current_user_id(), 'zeplanix_admin_lang', true );
	if ( '' === $pick || 'auto' === $pick ) {
		$loc  = function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale();
		$pick = strtolower( substr( (string) $loc, 0, 2 ) );
	}
	$l = zeplanix_lang_alias( $pick );
	return $l;
}

/** Taal voor datums in het beheer: de beheertaal als die vertaald is, anders Engels (zoals de teksten). */
function zeplanix_admin_date_lang() {
	$l = zeplanix_admin_lang();
	if ( 'nl' === $l || 'en' === $l || '' !== zeplanix_lang_path( 'languages/admin/' . sanitize_key( $l ) . '.php' ) || get_option( 'zeplanix_admin_i18n_' . $l ) ) {
		return $l;
	}
	return 'en';
}

/** Woordenboek NL → doeltaal voor het beheer (met terugval op Engels). */
function zeplanix_admin_dict( $l = null ) {
	static $cache = array();
	$l = null === $l ? zeplanix_admin_lang() : $l;
	if ( 'nl' === $l ) {
		return array();
	}
	if ( isset( $cache[ $l ] ) ) {
		return $cache[ $l ];
	}
	$load = function ( $code ) {
		$f = zeplanix_lang_path( 'languages/admin/' . sanitize_key( $code ) . '.php' );
		return $f && file_exists( $f ) ? (array) include $f : array();
	};
	$d = $load( $l );
	if ( ! $d ) {
		$d = (array) get_option( 'zeplanix_admin_i18n_' . $l, array() ); // DeepL (eenmalig opgehaald)
	}
	if ( 'en' !== $l ) {
		$d = $d + $load( 'en' ); // ontbrekend → Engels
	}
	if ( function_exists( 'zeplanix_soort_termen_lang' ) ) {
		$d = $d + zeplanix_soort_termen_lang( $l ); // 2.0.1: types en opties per soort voertuig (fr/de/es, anders Engels)
	}
	$cache[ $l ] = $d;
	return $d;
}

/** Eén tekst vertalen (exacte overeenkomst, getallen bewaard). */
function zeplanix_admin_tr( $s, $dict = null ) {
	$dict    = null === $dict ? zeplanix_admin_dict() : $dict;
	$collect = (bool) get_option( 'zeplanix_admin_i18n_collect' );
	if ( ! $dict && ! $collect ) {
		return $s;
	}
	$t = trim( $s );
	if ( '' === $t || ! preg_match( '/\p{L}/u', $t ) ) {
		return $s;
	}
	$norm = preg_replace( '/\s+/u', ' ', $t );
	if ( isset( $dict[ $norm ] ) ) {
		return str_replace( $t, $dict[ $norm ], $s );
	}
	/* getallen als plaatshouder: "3 voertuig(en) te huur." → "{n} voertuig(en) te huur." */
	$nums = array();
	$tpl  = preg_replace_callback(
		'/\d[\d.,:]*/u',
		function ( $m ) use ( &$nums ) {
			$nums[] = $m[0];
			return '{n}';
		},
		$norm
	);
	if ( $nums && isset( $dict[ $tpl ] ) ) {
		$i   = 0;
		$out = preg_replace_callback(
			'/\{n\}/',
			function () use ( &$i, $nums ) {
				return $nums[ $i++ ] ?? '';
			},
			$dict[ $tpl ]
		);
		return str_replace( $t, $out, $s );
	}
	/* tekst met een variabele midden in de zin: sleutel met {s} ("Verlengd tot {s}.") */
	$hit = zeplanix_admin_tr_tpl( $norm, $dict );
	if ( null !== $hit ) {
		return str_replace( $t, $hit, $s );
	}
	/* samengestelde tekst: "Uitgifte · Golf GTI", "+ Panoramadak" → elk deel apart */
	if ( empty( $GLOBALS['zeplanix_admin_part'] ) && ( false !== strpos( $norm, ' · ' ) || 0 === strpos( $norm, '+ ' ) ) ) {
		$GLOBALS['zeplanix_admin_part'] = true;
		$pre  = 0 === strpos( $norm, '+ ' ) ? '+ ' : '';
		$segs = explode( ' · ', $pre ? substr( $norm, 2 ) : $norm );
		$new  = array();
		foreach ( $segs as $seg ) {
			$new[] = zeplanix_admin_tr( $seg, $dict );
		}
		$GLOBALS['zeplanix_admin_part'] = false;
		$joined = $pre . implode( ' · ', $new );
		if ( $joined !== $norm ) {
			return str_replace( $t, $joined, $s );
		}
		return $s;
	}
	if ( $collect ) {
		$GLOBALS['zeplanix_admin_miss'][ $nums ? $tpl : $norm ] = 1;
	}
	return $s;
}

/**
 * Sleutels met {s} (vrije tekst: naam, datum, foutmelding) en eventueel {n} (getal) als patroon toepassen.
 * De ingevulde stukken komen in dezelfde volgorde in de vertaling; elk stuk wordt zelf ook vertaald als dat kan
 * (bv. een statusnaam). Geeft null als geen patroon past.
 */
function zeplanix_admin_tr_tpl( $norm, $dict ) {
	static $cache = array();
	static $depth = 0;
	if ( $depth > 1 || strlen( $norm ) > 600 ) {
		return null;
	}
	$id = count( $dict ) . '|' . key( array_slice( $dict, -1, 1, true ) );
	if ( ! isset( $cache[ $id ] ) ) {
		$list = array();
		foreach ( $dict as $k => $v ) {
			if ( false === strpos( (string) $k, '{s}' ) ) {
				continue;
			}
			$parts = preg_split( '/(\{s\}|\{n\})/', (string) $k, -1, PREG_SPLIT_DELIM_CAPTURE );
			$re    = '';
			$lead  = '';
			foreach ( $parts as $i => $p ) {
				if ( '{s}' === $p ) {
					$re .= '(.+?)';
				} elseif ( '{n}' === $p ) {
					$re .= '(\d[\d.,:]*)';
				} else {
					$re .= preg_quote( $p, '/' );
					if ( '' === $lead && '' !== trim( $p ) ) {
						$lead = trim( $p );
					}
				}
			}
			$list[] = array( '/^' . $re . '$/su', $lead, (string) $v );
		}
		/* langste patronen eerst: het meest specifieke wint */
		usort(
			$list,
			function ( $a, $b ) {
				return strlen( $b[0] ) - strlen( $a[0] );
			}
		);
		$cache[ $id ] = $list;
	}
	foreach ( $cache[ $id ] as $tp ) {
		if ( '' !== $tp[1] && false === strpos( $norm, $tp[1] ) ) {
			continue;
		}
		if ( ! preg_match( $tp[0], $norm, $m ) ) {
			continue;
		}
		array_shift( $m );
		$i = 0;
		++$depth;
		$out = preg_replace_callback(
			'/\{s\}|\{n\}/',
			function ( $x ) use ( &$i, $m, $dict ) {
				$v = $m[ $i++ ] ?? '';
				if ( '{n}' === $x[0] ) {
					return $v;
				}
				$t = zeplanix_admin_tr( $v, $dict );
				if ( $t === $v && preg_match( '/^\p{Ll}/u', $v ) ) { // "bevestigd" → woordenboek kent "Bevestigd"
					$u = zeplanix_admin_tr( zeplanix_upper( mb_substr( $v, 0, 1 ) ) . mb_substr( $v, 1 ), $dict );
					$t = $u === $v ? $v : zeplanix_lower( mb_substr( $u, 0, 1 ) ) . mb_substr( $u, 1 );
				}
				return $t;
			},
			$tp[2]
		);
		--$depth;
		return $out;
	}
	return null;
}

/**
 * Tekst voor de eigenaar buiten het beheerscherm (e-mails, WhatsApp-teksten): in de hoofdtaal van de website.
 * {naam}-plaatshouders worden na de vertaling ingevuld.
 */
function zeplanix_owner_tr( $nl, $vars = array() ) {
	$l = function_exists( 'zeplanix_lang_base' ) ? zeplanix_lang_base() : 'nl';
	$t = 'nl' === $l ? $nl : zeplanix_admin_tr( $nl, zeplanix_admin_dict( $l ) );
	if ( $vars ) {
		$r = array();
		foreach ( $vars as $k => $v ) {
			$r[ '{' . $k . '}' ] = (string) $v;
		}
		$t = strtr( $t, $r );
	}
	return $t;
}

/**
 * Platte tekst voor de eigenaar (e-mails): per regel vertalen; "Label: waarde" → alleen het label.
 */
function zeplanix_owner_text_tr( $txt, $dict ) {
	$lines = preg_split( '/\r\n|\n/', (string) $txt );
	foreach ( $lines as $i => $line ) {
		if ( '' === trim( $line ) ) {
			continue;
		}
		$t = zeplanix_admin_tr( $line, $dict );
		if ( $t !== $line ) {
			$lines[ $i ] = $t;
			continue;
		}
		$segs = explode( ' · ', $line );
		foreach ( $segs as $j => $seg ) {
			$t = zeplanix_admin_tr( $seg, $dict );
			if ( $t !== $seg ) {
				$segs[ $j ] = $t;
			} elseif ( preg_match( '/^(\s*)([^:\/]{2,60}):(\s+)(.*)$/su', $seg, $m ) ) {
				$lab = zeplanix_admin_tr( $m[2] . ':', $dict );
				$val = $m[4];
				$val = zeplanix_admin_tr( $val, $dict );
				$segs[ $j ] = $m[1] . $lab . $m[3] . $val;
			}
		}
		$lines[ $i ] = implode( ' · ', $segs );
	}
	return implode( "\n", $lines );
}

/* E-mails aan de eigenaar (adres bij Instellingen) in de hoofdtaal van de website, ook als de code ze in het Nederlands opbouwt. */
add_filter(
	'wp_mail',
	function ( $a ) {
		$l = function_exists( 'zeplanix_lang_base' ) ? zeplanix_lang_base() : 'nl';
		if ( 'nl' === $l || ! function_exists( 'zeplanix_opt' ) ) {
			return $a;
		}
		$own = strtolower( trim( (string) zeplanix_opt( 'email' ) ) );
		$to  = array_map( 'strtolower', array_map( 'trim', is_array( $a['to'] ) ? $a['to'] : explode( ',', (string) $a['to'] ) ) );
		if ( '' === $own || ! in_array( $own, $to, true ) ) {
			return $a;
		}
		$dict = zeplanix_admin_dict( $l );
		if ( ! $dict ) {
			return $a;
		}
		$a['subject'] = zeplanix_owner_text_tr( $a['subject'], $dict );
		$a['message'] = preg_match( '/<(p|div|table|br|h\d)\b/i', (string) $a['message'] ) ? zeplanix_admin_translate_text( (string) $a['message'], $dict ) : zeplanix_owner_text_tr( $a['message'], $dict );
		return $a;
	}
);

/** Tekst voor gebruik in inline JavaScript: vertaald naar de beheertaal en als JSON-string ("…"). */
/** Vertaalde tekst voor in een script (2.0.1: escapen gebeurt zichtbaar bij het tonen, met wp_json_encode). */
function zeplanix_admin_txt( $nl ) {
	return ( function_exists( 'zeplanix_admin_lang' ) && 'nl' !== zeplanix_admin_lang() ) || get_option( 'zeplanix_admin_i18n_collect' ) ? zeplanix_admin_tr( $nl ) : $nl;
}

function zeplanix_admin_js( $nl ) {
	$t = ( function_exists( 'zeplanix_admin_lang' ) && 'nl' !== zeplanix_admin_lang() ) || get_option( 'zeplanix_admin_i18n_collect' ) ? zeplanix_admin_tr( $nl ) : $nl;
	return wp_json_encode( $t );
}

/** Vaste teksten met € of km volgen de munt en afstand van de website (alleen tekst tussen tags). */
function zeplanix_admin_units( $html ) {
	$r = zeplanix_admin_protect( $html, 'zeplanix_admin_units_raw' );
	return null === $r ? zeplanix_admin_units_raw( $html ) : $r;
}

function zeplanix_admin_units_raw( $html ) {
	$sym = function_exists( 'zeplanix_valuta_sym' ) ? zeplanix_valuta_sym() : '€';
	$mi  = function_exists( 'zeplanix_mi' ) && zeplanix_mi();
	if ( '€' === $sym && ! $mi ) {
		return $html;
	}
	$parts = preg_split( '/(<[^>]+>)/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
	if ( ! is_array( $parts ) ) {
		return $html;
	}
	$skip = 0;
	foreach ( $parts as $i => $p ) {
		if ( '' === $p ) {
			continue;
		}
		if ( '<' === $p[0] ) {
			if ( preg_match( '~^<(script|style|textarea)\b~i', $p ) ) {
				$skip++;
			} elseif ( $skip && preg_match( '~^</(script|style|textarea)\s*>~i', $p ) ) {
				$skip--;
			}
			continue;
		}
		if ( $skip ) {
			continue;
		}
		if ( '€' !== $sym ) {
			$p = str_replace( '€', $sym, $p );
		}
		if ( $mi ) {
			$p = preg_replace( '/(?<![\p{L}-])km(?![\p{L}-])/u', 'mi', $p );
		}
		$parts[ $i ] = $p;
	}
	return implode( '', $parts );
}

/** HTML-fragment vertalen: tekst tussen tags + veilige attributen. Scripts, stijlen en tekstvakken blijven ongemoeid. */
/** Scherm vertalen en daarna € / km aanpassen aan de website. */
function zeplanix_admin_translate_html( $html ) {
	$out = zeplanix_admin_units( zeplanix_admin_translate_text( $html ) );
	/* Ontwikkelhulp: ontbrekende vertalingen bewaren (ook op schermen die vóór de voettekst stoppen). */
	if ( get_option( 'zeplanix_admin_i18n_collect' ) && ! empty( $GLOBALS['zeplanix_admin_miss'] ) ) {
		$all = (array) get_option( 'zeplanix_admin_i18n_missing', array() );
		update_option( 'zeplanix_admin_i18n_missing', $all + $GLOBALS['zeplanix_admin_miss'], false );
		$GLOBALS['zeplanix_admin_miss'] = array();
	}
	return $out;
}

/**
 * Scripts, stijlen, tekstvakken en code apart zetten vóór het opsplitsen in tags: een "<" in een inline script
 * (bv. "a<0") liet de splitsing anders de rest van het scherm overslaan, waardoor alles erna Nederlands bleef.
 */
function zeplanix_admin_protect( $html, $fn ) {
	$keep = array();
	$tok  = 'zeplanixkeep' . wp_rand( 100000, 999999 );
	$html = preg_replace_callback(
		'~<(script|style|textarea|pre|code)\b[^>]*>.*?</\1\s*>~is',
		function ( $m ) use ( &$keep, $tok ) {
			$keep[] = $m[0];
			return '<' . $tok . ' i="' . ( count( $keep ) - 1 ) . '">';
		},
		(string) $html
	);
	if ( null === $html ) {
		return null;
	}
	$out = $fn( $html );
	return $keep ? preg_replace_callback(
		'~<' . $tok . ' i="(\d+)">~',
		function ( $m ) use ( $keep ) {
			return $keep[ (int) $m[1] ];
		},
		$out
	) : $out;
}

function zeplanix_admin_translate_text( $html, $dict = null ) {
	$r = zeplanix_admin_protect(
		$html,
		function ( $h ) use ( $dict ) {
			return zeplanix_admin_translate_text_raw( $h, $dict );
		}
	);
	return null === $r ? zeplanix_admin_translate_text_raw( $html, $dict ) : $r;
}

function zeplanix_admin_translate_text_raw( $html, $dict = null ) {
	$dict = null === $dict ? zeplanix_admin_dict() : $dict;
	if ( ! $dict && ! get_option( 'zeplanix_admin_i18n_collect' ) ) {
		return $html;
	}
	$parts = preg_split( '/(<[^>]+>)/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
	if ( ! is_array( $parts ) ) {
		return $html;
	}
	$skip = 0; // binnen script-, stijl-, tekstvak- en codeblokken
	$keep = '';
	foreach ( $parts as $i => $p ) {
		if ( '' === $p ) {
			continue;
		}
		if ( '<' === $p[0] ) {
			if ( preg_match( '~^<(script|style|textarea|pre|code)\b~i', $p, $m ) ) {
				$skip++;
				$keep = strtolower( $m[1] );
				continue;
			}
			if ( $skip && preg_match( '~^</(script|style|textarea|pre|code)\s*>~i', $p ) ) {
				$skip = max( 0, $skip - 1 );
				continue;
			}
			if ( $skip ) {
				continue;
			}
			/* attributen */
			$parts[ $i ] = preg_replace_callback(
				'/\b(placeholder|title|aria-label|alt|data-avr-confirm|data-confirm)="([^"]*)"/u',
				function ( $m ) use ( $dict ) {
					$v = html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' );
					$t = zeplanix_admin_tr( $v, $dict );
					return $t === $v ? $m[0] : $m[1] . '="' . esc_attr( $t ) . '"';
				},
				$p
			);
			/* confirm('…') in onclick/onsubmit */
			if ( false !== strpos( $parts[ $i ], 'confirm(' ) ) {
				$parts[ $i ] = preg_replace_callback(
					'/\b(on(?:click|submit))="([^"]*)"/u',
					function ( $m ) use ( $dict ) {
						$js  = html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' );
						$new = preg_replace_callback(
							"/confirm\\(\\s*'((?:[^'\\\\]|\\\\.)*)'\\s*\\)/u",
							function ( $c ) use ( $dict ) {
								$v = stripslashes( $c[1] );
								$t = zeplanix_admin_tr( $v, $dict );
								return $t === $v ? $c[0] : 'confirm(' . wp_json_encode( $t ) . ')';
							},
							$js
						);
						return $new === $js ? $m[0] : $m[1] . '="' . esc_attr( $new ) . '"';
					},
					$parts[ $i ]
				);
			}
			if ( preg_match( '/^<input\b[^>]*\btype="(submit|button)"/i', $p ) ) {
				$parts[ $i ] = preg_replace_callback(
					'/\bvalue="([^"]*)"/u',
					function ( $m ) use ( $dict ) {
						$v = html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
						$t = zeplanix_admin_tr( $v, $dict );
						return 'value="' . esc_attr( $t ) . '"';
					},
					$parts[ $i ]
				);
			}
			continue;
		}
		if ( $skip ) {
			continue;
		}
		$plain = html_entity_decode( $p, ENT_QUOTES, 'UTF-8' );
		$t     = zeplanix_admin_tr( $plain, $dict );
		if ( $t !== $plain ) {
			$parts[ $i ] = esc_html( $t );
		}
	}
	return implode( '', $parts );
}

/** Zijn we op een scherm van de plugin? */
function zeplanix_admin_is_plugin_screen() {
	/* 2.2.27: via WordPress zelf (pagina-slug, scherm, berichttype), niet via $_GET. */
	$page = zeplanix_admin_page_slug();
	if ( 0 === strpos( $page, 'zeplanix-' ) || 0 === strpos( $page, 'zeplanix_' ) ) {
		return true;
	}
	return in_array( zeplanix_admin_post_type(), array( ZEPLANIX_PT, 'zeplanix_aanvraag' ), true );
}

/* ---------- het scherm vertalen ----------
 * 2.2.4: in de browser (assets/admin-i18n.js), zonder output-buffer. Hier enkel ontbrekende teksten van PHP-zijde bewaren
 * (ontwikkelhulp, optie zeplanix_admin_i18n_collect). */
add_action( 'in_admin_footer', function () {
	if ( get_option( 'zeplanix_admin_i18n_collect' ) && ! empty( $GLOBALS['zeplanix_admin_miss'] ) ) {
		$all = (array) get_option( 'zeplanix_admin_i18n_missing', array() );
		update_option( 'zeplanix_admin_i18n_missing', $all + $GLOBALS['zeplanix_admin_miss'], false );
	}
}, 999 );

/* Ontbrekende teksten uit de browser (alleen in de ontwikkelhulp, alleen voor beheerders). */
add_action( 'wp_ajax_zeplanix_admin_i18n_missing', function () {
	check_ajax_referer( 'zeplanix_admin_i18n_missing' );
	if ( ! current_user_can( 'manage_options' ) || ! get_option( 'zeplanix_admin_i18n_collect' ) ) {
		wp_send_json_error( null, 403 );
	}
	$keys = isset( $_POST['keys'] ) ? json_decode( sanitize_text_field( wp_unslash( $_POST['keys'] ) ), true ) : array();
	$add  = array();
	foreach ( array_slice( (array) $keys, 0, 500 ) as $k ) {
		$k = sanitize_text_field( (string) $k );
		if ( '' !== $k ) {
			$add[ $k ] = 1;
		}
	}
	$all = (array) get_option( 'zeplanix_admin_i18n_missing', array() );
	update_option( 'zeplanix_admin_i18n_missing', $all + $add, false );
	wp_send_json_success();
} );

/* ---------- menu (staat op elk scherm) en het zwarte balkje ---------- */
add_action( 'admin_menu', function () {
	global $submenu, $menu;
	if ( 'nl' === zeplanix_admin_lang() ) {
		return;
	}
	$p = 'edit.php?post_type=' . ZEPLANIX_PT;
	if ( ! empty( $submenu[ $p ] ) ) {
		foreach ( $submenu[ $p ] as $k => $it ) {
			$label = preg_replace( '/\s*<span.*$/s', '', (string) $it[0] );
			$badge = substr( (string) $it[0], strlen( $label ) );
			$submenu[ $p ][ $k ][0] = esc_html( zeplanix_admin_tr( wp_strip_all_tags( $label ) ) ) . $badge;
		}
	}
}, 1000 );

/* Menukoppen (Verkoop, Website, Systeem) komen uit CSS. 2.2.27: vertaald in een vast bestand (assets/menu-heads.css),
   gekozen via een klasse op de body; geen vertaalde tekst meer in een inline stijl. */
add_filter( 'admin_body_class', function ( $classes ) {
	if ( ! zeplanix_admin_is_plugin_screen() ) { // 2.2.31: alleen op de eigen schermen
		return $classes;
	}
	$l     = zeplanix_admin_lang();
	$known = array( 'nl', 'en', 'fr', 'de', 'es', 'it', 'pl', 'pt', 'cs', 'ro', 'tr', 'ru', 'hr', 'sv', 'ar', 'zh', 'ja' );
	$l     = in_array( $l, $known, true ) ? $l : 'en';
	return $classes . ' zx-alang-' . sanitize_html_class( $l ) . ' ';
} );
add_action( 'admin_enqueue_scripts', function () {
	if ( ! zeplanix_admin_is_plugin_screen() ) { // 2.2.31: alleen op de eigen schermen
		return;
	}
	wp_enqueue_style( 'zeplanix-menu-heads', ZEPLANIX_URL . 'assets/menu-heads.css', array( 'zeplanix-menu' ), ZEPLANIX_VERSION );
	/* Rechts-naar-links talen (Arabisch): de eigen blokken van rechts naar links tonen als WordPress zelf LTR staat. */
	if ( ! is_rtl() && 'ar' === zeplanix_admin_lang() ) {
		wp_add_inline_style( 'zeplanix-menu', ':is(.zeplanix-admin,.vapp,.vg,.zst,.zxs,.zeplanix-bar){direction:rtl;text-align:right}:is(.zeplanix-admin,.vapp,.vg,.zst,.zxs) :is(code,input[type=url],input[type=email]){direction:ltr;unicode-bidi:embed}' );
	}
}, 20 );

/* Vertaling in de browser + JavaScript-teksten (bevestigingen, live berekeningen). */
add_action( 'admin_enqueue_scripts', function () {
	$plugin = zeplanix_admin_is_plugin_screen();
	$lang   = zeplanix_admin_lang();
	$units  = ( function_exists( 'zeplanix_valuta_sym' ) && '€' !== zeplanix_valuta_sym() ) || ( function_exists( 'zeplanix_mi' ) && zeplanix_mi() );
	$coll   = (bool) get_option( 'zeplanix_admin_i18n_collect' );
	if ( ! $plugin ) {
		return;
	}
	$active = 'nl' !== $lang || $units || $coll;
	$tag    = 'nl' === $lang ? ( function_exists( 'zeplanix_lang_tag' ) ? zeplanix_lang_tag( 'nl' ) : 'nl-BE' ) : zeplanix_admin_date_lang();
	$data   = array(
		'active'  => $active,
		'lang'    => $lang,
		'tag'     => $tag,
		'dict'    => (object) ( 'nl' === $lang ? array() : zeplanix_admin_dict() ),
		'sym'     => function_exists( 'zeplanix_valuta_sym' ) ? zeplanix_valuta_sym() : '€',
		'mi'      => function_exists( 'zeplanix_mi' ) && zeplanix_mi(),
		'collect' => $coll && current_user_can( 'manage_options' ),
		'ajax'    => admin_url( 'admin-ajax.php' ),
		'nonce'   => $coll ? wp_create_nonce( 'zeplanix_admin_i18n_missing' ) : '',
		'root'    => '#wpbody',
	);
	wp_enqueue_script( 'zeplanix-admin-i18n', ZEPLANIX_URL . 'assets/admin-i18n.js', array(), ZEPLANIX_VERSION, false );
	wp_add_inline_script( 'zeplanix-admin-i18n', 'window.zeplanixI18n=' . wp_json_encode( $data ) . ';', 'before' );
	if ( 'nl' !== $lang ) {
		wp_add_inline_script( 'zeplanix-admin-i18n', 'document.documentElement.classList.add("zx-i18n-wait");setTimeout(function(){document.documentElement.classList.remove("zx-i18n-wait");},3000);', 'before' );
		wp_register_style( 'zeplanix-admin-i18n', false, array(), ZEPLANIX_VERSION );
		wp_enqueue_style( 'zeplanix-admin-i18n' );
		wp_add_inline_style( 'zeplanix-admin-i18n', '.zx-i18n-wait :is(.zeplanix-admin,.vapp,.vg,.zst,.zxs,.zeplanix-bar){visibility:hidden}' );
	}
}, 1 );

/* ---------- keuze per gebruiker ---------- */
add_action( 'admin_post_zeplanix_admin_lang', function () {
	check_admin_referer( 'zeplanix_admin_lang' );
	if ( ! current_user_can( 'edit_posts' ) ) { // 2.2.27: rechten expliciet
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'zeplanix-one' ), 403 );
	}
	$l = isset( $_POST['zeplanix_admin_lang'] ) ? sanitize_key( wp_unslash( $_POST['zeplanix_admin_lang'] ) ) : 'auto';
	update_user_meta( get_current_user_id(), 'zeplanix_admin_lang', 'auto' === $l || isset( zeplanix_langs_all()[ $l ] ) ? $l : 'auto' );
	wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
	exit;
} );

/** Keuzelijst "Taal van het beheer" (Functies › Talen). */
function zeplanix_admin_lang_picker() {
	$cur = (string) get_user_meta( get_current_user_id(), 'zeplanix_admin_lang', true );
	$cur = '' === $cur ? 'auto' : $cur;
	$o   = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="zeplanix-alang">' . wp_nonce_field( 'zeplanix_admin_lang', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="zeplanix_admin_lang">';
	$o  .= '<select name="zeplanix_admin_lang" class="zeplanix-alang-sel"><option value="auto"' . selected( 'auto', $cur, false ) . '>Automatisch (je WordPress-taal)</option>';
	foreach ( zeplanix_langs_all() as $code => $name ) {
		$o .= '<option value="' . esc_attr( $code ) . '"' . selected( $code, $cur, false ) . '>' . esc_html( $name ) . '</option>';
	}
	$o .= '</select><noscript><button class="button">OK</button></noscript></form>';
	$l  = zeplanix_admin_lang();
	if ( ! zeplanix_admin_lang_has_dict( $l ) && ! get_option( 'zeplanix_admin_i18n_' . $l ) ) { // 2.1.9: ook Italiaans, Pools en de Pro-talen hebben een woordenboek
		$o .= '<p class="zeplanix-alang-note">' . wp_kses_post( (string) apply_filters( 'zeplanix_admin_lang_note', 'Het beheer is in deze taal nog niet vertaald. Tot dan zie je Engels.', $l ) ) . ' <a href="' . esc_url( zeplanix_admin_lang_request_url( $l ) ) . '" target="_blank" rel="noopener">Vraag je taal aan</a></p>';
	}
	return $o;
}


/* ---------- titel van het browsertabblad, vakken op het bewerkscherm, namen van de berichttypes ---------- */
add_filter(
	'admin_title',
	function ( $title, $orig ) {
		if ( 'nl' === zeplanix_admin_lang() || ! zeplanix_admin_is_plugin_screen() || '' === trim( (string) $orig ) ) {
			return $title;
		}
		$tr = zeplanix_admin_tr( wp_strip_all_tags( (string) $orig ) );
		return $tr === $orig ? $title : str_replace( $orig, $tr, $title );
	},
	20,
	2
);
add_action(
	'add_meta_boxes',
	function () {
		global $wp_meta_boxes;
		if ( 'nl' === zeplanix_admin_lang() ) {
			return;
		}
		foreach ( array( ZEPLANIX_PT, 'zeplanix_aanvraag' ) as $pt ) {
			if ( empty( $wp_meta_boxes[ $pt ] ) ) {
				continue;
			}
			foreach ( $wp_meta_boxes[ $pt ] as $ctx => $prios ) {
				foreach ( (array) $prios as $prio => $boxes ) {
					foreach ( (array) $boxes as $id => $box ) {
						if ( is_array( $box ) && isset( $box['title'] ) && 0 === strpos( (string) $id, 'zeplanix' ) ) {
							$wp_meta_boxes[ $pt ][ $ctx ][ $prio ][ $id ]['title'] = zeplanix_admin_tr( wp_strip_all_tags( (string) $box['title'] ) );
						}
					}
				}
			}
		}
	},
	999
);
add_action(
	'registered_post_type',
	function ( $pt, $obj ) {
		if ( ! is_admin() || ! in_array( $pt, array( ZEPLANIX_PT, 'zeplanix_aanvraag' ), true ) || ! function_exists( 'get_current_user_id' ) || ! get_current_user_id() || 'nl' === zeplanix_admin_lang() ) {
			return;
		}
		$obj->label = zeplanix_admin_tr( (string) $obj->label );
		foreach ( get_object_vars( $obj->labels ) as $k => $v ) {
			if ( is_string( $v ) && '' !== $v ) {
				$obj->labels->$k = zeplanix_admin_tr( $v );
			}
		}
	},
	10,
	2
);

/* ---------- taal van het beheer aanvragen ---------- */

/** Is het beheer in deze taal met de hand vertaald (woordenboek in de plugin)? */
function zeplanix_admin_lang_has_dict( $l ) {
	return 'nl' === $l || 'en' === $l || '' !== zeplanix_lang_path( 'languages/admin/' . sanitize_key( $l ) . '.php' );
}

/**
 * Link om een taal voor het beheer aan te vragen: een e-mail aan Zeplanix met de taal en de site erin.
 * Er wordt niets automatisch verstuurd; de gebruiker beslist zelf. De vertaling komt met een volgende update.
 */
function zeplanix_admin_lang_request_url( $l ) {
	$names = zeplanix_langs_all();
	$name  = isset( $names[ $l ] ) ? $names[ $l ] : $l;
	$subj  = 'Zeplanix One: admin in ' . $name . ' (' . $l . ')';
	$body  = "Please add the admin of Zeplanix One in my language.\n\nLanguage: " . $name . ' (' . $l . ")\nPlugin version: " . ZEPLANIX_VERSION . "\nWebsite: " . home_url( '/' ) . "\n";
	$url   = 'mailto:support@zeplanix.com?subject=' . rawurlencode( $subj ) . '&body=' . rawurlencode( $body );
	return (string) apply_filters( 'zeplanix_admin_lang_request_url', $url, $l );
}

/* Melding op Start (eenmalig weg te klikken): beheer nog niet in jouw taal → aanvragen. */
add_action(
	'admin_notices',
	function () {
		if ( 'zeplanix-home' !== zeplanix_admin_page_slug() ) {
			return;
		}
		$l = zeplanix_admin_lang();
		if ( zeplanix_admin_lang_has_dict( $l ) || get_option( 'zeplanix_admin_i18n_' . $l ) || get_user_meta( get_current_user_id(), 'zeplanix_alang_req_hide', true ) === $l ) {
			return;
		}
		$names = zeplanix_langs_all();
		$hide  = wp_nonce_url( admin_url( 'admin-post.php?action=zeplanix_alang_req_hide' ), 'zeplanix_alang_req_hide' );
		echo '<div class="notice notice-info"><p><strong>' . esc_html( isset( $names[ $l ] ) ? $names[ $l ] : $l ) . '</strong> · '
			. esc_html( zeplanix_admin_tr( 'Het beheer is nog niet in jouw taal vertaald. Vraag je taal aan: ze komt dan met een volgende update. Tot dan zie je Engels.' ) )
			. ' <a class="button button-primary" style="margin-left:6px" href="' . esc_url( zeplanix_admin_lang_request_url( $l ) ) . '" target="_blank" rel="noopener">' . esc_html( zeplanix_admin_tr( 'Vraag je taal aan' ) ) . '</a>'
			. ' <a class="button" href="' . esc_url( $hide ) . '">' . esc_html( zeplanix_admin_tr( 'Niet meer tonen' ) ) . '</a></p></div>';
	}
);
add_action(
	'admin_post_zeplanix_alang_req_hide',
	function () {
		check_admin_referer( 'zeplanix_alang_req_hide' );
		if ( ! current_user_can( 'edit_posts' ) ) { // 2.2.27: rechten expliciet
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'zeplanix-one' ), 403 );
		}
		update_user_meta( get_current_user_id(), 'zeplanix_alang_req_hide', zeplanix_admin_lang() );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
);

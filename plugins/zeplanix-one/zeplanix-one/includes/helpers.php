<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 2.2.4: meldingen van de plugin alleen op de eigen schermen en op Plugins (richtlijn 11 van WordPress.org).
 */
function zeplanix_notice_screen() {
	$s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( $s && 'plugins' === $s->id ) {
		return true;
	}
	return function_exists( 'zeplanix_admin_is_plugin_screen' ) && zeplanix_admin_is_plugin_screen();
}

/**
 * 2.2.31: tekstfuncties die ook werken zonder de PHP-extensie mbstring (die is niet op elke host aanwezig).
 * mb_substr() en mb_strlen() hebben een vervanging in WordPress zelf; deze niet.
 */
function zeplanix_upper( $s ) {
	return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( (string) $s, 'UTF-8' ) : strtoupper( (string) $s );
}
function zeplanix_lower( $s ) {
	return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $s, 'UTF-8' ) : strtolower( (string) $s );
}
/** Laatste positie van $needle (in tekens), of false. */
function zeplanix_strrpos( $s, $needle ) {
	if ( function_exists( 'mb_strrpos' ) ) {
		return mb_strrpos( (string) $s, (string) $needle, 0, 'UTF-8' );
	}
	$p = strrpos( (string) $s, (string) $needle );
	return false === $p ? false : mb_strlen( substr( (string) $s, 0, $p ) ); // mb_strlen: vervanging in WordPress
}

/**
 * 2.2.30: bestaat deze eigen tabel echt? Wordt gebruikt na dbDelta(): pas als de tabel er is, slaan we de databaseversie op.
 * Zo probeert een volgende beheerpagina het opnieuw als het aanmaken mislukte.
 *
 * @param string $table Volledige tabelnaam (met $wpdb->prefix).
 * @return bool
 */
function zeplanix_table_exists( $table ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check of the plugin's own table right after dbDelta(); a live result is required.
	return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
}

/**
 * 2.2.30: resultaat van een tabel-installer bijhouden. Mislukt het, dan bewaren we de fout (geen uitvoer tijdens het activeren)
 * en tonen we ze later als melding; lukt het, dan verdwijnt de melding.
 *
 * @param string $key   Korte naam van de tabel (stats, consent).
 * @param bool   $ok    Bestaat de tabel?
 * @param string $error Laatste databasefout.
 */
function zeplanix_table_status( $key, $ok, $error = '' ) {
	$all = get_option( 'zeplanix_db_errors', array() );
	$all = is_array( $all ) ? $all : array();
	if ( $ok ) {
		if ( ! isset( $all[ $key ] ) ) {
			return;
		}
		unset( $all[ $key ] );
	} else {
		$all[ $key ] = substr( sanitize_text_field( (string) $error ), 0, 300 );
	}
	if ( $all ) {
		update_option( 'zeplanix_db_errors', $all, false );
	} else {
		delete_option( 'zeplanix_db_errors' );
	}
}

/* 2.2.30: melding als een eigen tabel niet aangemaakt kon worden (alleen op de eigen schermen en op Plugins). */
add_action( 'admin_notices', function () {
	$all = get_option( 'zeplanix_db_errors', array() );
	if ( ! $all || ! is_array( $all ) || ! current_user_can( 'manage_options' ) || ! zeplanix_notice_screen() ) {
		return;
	}
	$names = array( 'stats' => 'statistieken', 'consent' => 'toestemmingslog' );
	echo '<div class="notice notice-error"><p><strong>' . esc_html( function_exists( 'zeplanix_brand' ) ? zeplanix_brand() : 'Zeplanix One' ) . ':</strong> '
		. esc_html( 'Een databasetabel kon niet aangemaakt worden. We proberen het automatisch opnieuw bij het volgende beheerbezoek. Blijft deze melding staan, vraag je host dan om CREATE TABLE-rechten voor je databasegebruiker.' ) . '</p><ul>';
	foreach ( $all as $k => $err ) {
		echo '<li><code>' . esc_html( isset( $names[ $k ] ) ? $names[ $k ] : $k ) . '</code>' . ( '' !== $err ? ' – ' . esc_html( $err ) : '' ) . '</li>';
	}
	echo '</ul></div>';
} );

/**
 * 2.2.4: klein stukje JavaScript voor een beheerscherm, via de WordPress-API (wp_add_inline_script) onderaan de pagina.
 */
function zeplanix_admin_inline_js( $js ) {
	if ( ! wp_script_is( 'zeplanix-admin-inline', 'registered' ) ) {
		wp_register_script( 'zeplanix-admin-inline', false, array(), ZEPLANIX_VERSION, true );
	}
	wp_enqueue_script( 'zeplanix-admin-inline' );
	wp_add_inline_script( 'zeplanix-admin-inline', (string) $js );
}

/**
 * 2.2.4: scripts die niet uitgesteld of gebundeld mogen worden door cache-plugins (toestemming, statistieken, kopbalk).
 */
function zeplanix_no_delay_attrs( $attr ) {
	$handles = array( 'zeplanix-consent-mode', 'zeplanix-consent', 'zeplanix-stats', 'zeplanix-header', 'zeplanix-style-guard' );
	$id      = isset( $attr['id'] ) ? (string) $attr['id'] : '';
	foreach ( $handles as $h ) {
		if ( 0 === strpos( $id, $h . '-js' ) ) {
			$attr['data-no-optimize'] = '1';
			$attr['data-cfasync']     = 'false';
			$attr['data-no-defer']    = '1';
			$attr['nowprocket']       = true;
			break;
		}
	}
	return $attr;
}
add_filter( 'wp_script_attributes', 'zeplanix_no_delay_attrs' );
add_filter( 'wp_inline_script_attributes', 'zeplanix_no_delay_attrs' );

/**
 * 2.2.4: korte melding na een actie (doorsturen). Bewaard per gebruiker in plaats van als tekst in het webadres.
 */
function zeplanix_flash_set( $msg, $type = 'success' ) {
	if ( '' !== (string) $msg ) {
		set_transient( 'zeplanix_flash_' . get_current_user_id(), array( 'm' => (string) $msg, 't' => (string) $type ), 300 );
	}
}

/** Melding één keer tonen en daarna wissen. */
function zeplanix_flash_render() {
	$key = 'zeplanix_flash_' . get_current_user_id();
	$f   = get_transient( $key );
	if ( ! is_array( $f ) || empty( $f['m'] ) ) {
		return;
	}
	delete_transient( $key );
	$type = in_array( $f['t'], array( 'success', 'info', 'warning', 'error' ), true ) ? $f['t'] : 'success';
	echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $f['m'] ) . '</p></div>';
}

/**
 * 2.2.6: eenmalige vlag na een eigen doorverwijzing (opgeslagen, fout, aantal ...), per gebruiker.
 * Vervangt elke melding of toestand via de URL: er wordt niets meer uit $_GET gelezen voor meldingen.
 */
function zeplanix_flag_set( $name, $value = '1' ) {
	$key  = 'zeplanix_flag_' . get_current_user_id();
	$f    = get_transient( $key );
	$f    = is_array( $f ) ? $f : array();
	$f[ sanitize_key( $name ) ] = is_scalar( $value ) ? (string) $value : '1';
	set_transient( $key, $f, 300 );
}

/** Vlag één keer uitlezen en wissen; '' als ze niet bestaat. */
function zeplanix_flag_take( $name ) {
	$key  = 'zeplanix_flag_' . get_current_user_id();
	$f    = get_transient( $key );
	$name = sanitize_key( $name );
	if ( ! is_array( $f ) || ! isset( $f[ $name ] ) ) {
		return '';
	}
	$v = (string) $f[ $name ];
	unset( $f[ $name ] );
	if ( $f ) {
		set_transient( $key, $f, 300 );
	} else {
		delete_transient( $key );
	}
	return $v;
}

/**
 * 2.2.6: beheer-URL's die een toestand dragen (importtaak, rapport, CSV-voorbeeld) krijgen een nonce.
 * zeplanix_view_url() voegt ze toe, zeplanix_get_arg() controleert ze vóór er iets uit $_GET gelezen wordt.
 */
function zeplanix_view_url( $url, $action = 'zeplanix_nav' ) {
	return add_query_arg( '_zxv', wp_create_nonce( $action ), $url );
}

/** Oudere naam (Zeplanix One Pro): is de nonce van zeplanix_view_url() geldig? */
function zeplanix_view_ok( $action ) {
	return '' !== (string) zeplanix_get_arg( '_zxv', $action );
}

/**
 * 2.2.27: de enige plek waar de plugin een waarde uit $_GET leest.
 * Eerst de nonce van zeplanix_view_url(), pas daarna de waarde (opgeschoond als platte tekst).
 * Geeft '' terug als de waarde ontbreekt, en null als de waarde er is maar de nonce ontbreekt of verlopen is.
 */
function zeplanix_get_arg( $key, $action = 'zeplanix_nav' ) {
	if ( ! isset( $_GET[ $key ] ) ) {
		return '';
	}
	if ( ! isset( $_GET['_zxv'] ) ) {
		return null;
	}
	$nonce = sanitize_text_field( wp_unslash( $_GET['_zxv'] ) );
	if ( ! wp_verify_nonce( $nonce, $action ) ) {
		return null;
	}
	if ( ! is_scalar( $_GET[ $key ] ) ) {
		return '';
	}
	return sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
}

/**
 * 2.2.27: tijdsbudget voor zwaar werk (import, foto's) zonder de PHP-limieten van de host te wijzigen.
 * Geeft het aantal seconden terug dat één verzoek veilig mag werken: 60 % van max_execution_time, hoogstens 20 s.
 */
function zeplanix_time_budget() {
	$max = (int) ini_get( 'max_execution_time' );
	return $max > 0 ? max( 5, min( 20, (int) floor( $max * 0.6 ) ) ) : 20;
}

/** 2.2.27: een lokaal (geüpload) bestand lezen via WP_Filesystem. Geeft false bij een fout. */
function zeplanix_read_local_file( $path ) {
	global $wp_filesystem;
	if ( ! function_exists( 'WP_Filesystem' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	if ( ! $wp_filesystem && ! WP_Filesystem() ) {
		return false;
	}
	return $wp_filesystem->get_contents( $path );
}

/**
 * 2.2.27: de eerste gepubliceerde pagina met [zeplanix_aanbod], via WP_Query (geen eigen SQL), kort gecachet.
 */
function zeplanix_aanbod_page_id() {
	$id = wp_cache_get( 'aanbod_page', 'zeplanix' );
	if ( false !== $id ) {
		return (int) $id;
	}
	$q  = get_posts(
		array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			's'              => '[zeplanix_aanbod',
			'search_columns' => array( 'post_content' ),
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'numberposts'    => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	$id = $q ? (int) $q[0] : 0;
	wp_cache_set( 'aanbod_page', $id, 'zeplanix', 5 * MINUTE_IN_SECONDS );
	return $id;
}
add_action( 'save_post_page', function () {
	wp_cache_delete( 'aanbod_page', 'zeplanix' );
} );

/** 2.2.27: het huidige beheerscherm zonder $_GET te lezen (pagina-slug en berichttype van WordPress zelf). */
function zeplanix_admin_page_slug() {
	return isset( $GLOBALS['plugin_page'] ) ? sanitize_key( (string) $GLOBALS['plugin_page'] ) : '';
}
function zeplanix_admin_post_type() {
	$s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( $s && $s->post_type ) {
		return (string) $s->post_type;
	}
	return isset( $GLOBALS['typenow'] ) ? sanitize_key( (string) $GLOBALS['typenow'] ) : '';
}

/** 2.2.6: CSS uit opties of filters veilig maken vlak vóór wp_add_inline_style (geen tags, geen </style>). */
function zeplanix_css_clean( $css ) {
	return wp_strip_all_tags( (string) $css );
}

/**
 * 2.2.9: tekst als CSS-string (voor content:"…"). Elk teken buiten a-z, A-Z, 0-9 en spatie wordt een CSS-hex-escape
 * (\22 , \3C , \5C …), dus geen aanhalingsteken, backslash, < of > kan de regel of de stijltag breken.
 */
function zeplanix_css_string( $text ) {
	$out = '';
	foreach ( preg_split( '//u', wp_strip_all_tags( (string) $text ), -1, PREG_SPLIT_NO_EMPTY ) as $ch ) {
		if ( preg_match( '/^[A-Za-z0-9 ]$/', $ch ) ) {
			$out .= $ch;
		} else {
			$cp   = function_exists( 'mb_ord' ) ? mb_ord( $ch, 'UTF-8' ) : ord( $ch );
			$out .= '\\' . dechex( (int) $cp ) . ' ';
		}
	}
	return '"' . $out . '"';
}

/**
 * 2.2.29: mag een bezoeker deze wagen zien? Alleen een gepubliceerde wagen van onze eigen soort, zonder wachtwoord.
 * Gebruik dit bij elk ID dat van een bezoeker komt, voordat er iets van die wagen getoond, gemaild of geteld wordt.
 */
function zeplanix_is_public_listing( $id ) {
	$id = absint( $id );
	return $id > 0
		&& ZEPLANIX_PT === get_post_type( $id )
		&& 'publish' === get_post_status( $id )
		&& ! post_password_required( $id );
}

/**
 * Alleen de gevraagde velden uit het formulier, nooit de hele $_POST (regel van WordPress.org).
 * De aanroeper controleert de nonce (of de spambeveiliging van een publiek formulier).
 * 2.2.4: elk veld wordt meteen opgeschoond: platte tekst (regels blijven), of HTML zoals in een bericht voor de velden in $html.
 */
function zeplanix_post_fields( array $keys, array $html = array(), $nonce_action = '', $nonce_field = '_wpnonce' ) {
	$out = array();
	/* 2.2.7: de nonce wordt hier (ook) gecontroleerd; zonder geldige nonce komt er niets terug. */
	/* 2.2.27: elke voorwaarde apart, zodat de controle niet te omzeilen is. */
	if ( '' === $nonce_action ) {
		return $out;
	}
	if ( ! isset( $_POST[ $nonce_field ] ) ) {
		return $out;
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $nonce_field ] ) ), $nonce_action ) ) {
		return $out;
	}
	foreach ( $keys as $k ) {
		if ( isset( $_POST[ $k ] ) ) {
			$out[ $k ] = in_array( $k, $html, true ) ? map_deep( wp_unslash( $_POST[ $k ] ), 'wp_kses_post' ) : map_deep( wp_unslash( $_POST[ $k ] ), 'sanitize_textarea_field' );
		}
	}
	return $out;
}

/* 2.2.24: standaarden één keer per verzoek opbouwen (zeplanix_opt riep ze honderden keren per voertuigkaart op:
   telkens home_url, privacypagina, taal en admin_email). Opnieuw bij een andere taal, site of gewijzigde bron. */
foreach ( array( 'switch_locale', 'restore_previous_locale', 'switch_blog', 'update_option_admin_email', 'update_option_wp_page_for_privacy_policy', 'update_option_home', 'update_option_siteurl', 'update_option_WPLANG' ) as $zeplanix_h ) {
	add_action( $zeplanix_h, function () {
		$GLOBALS['zeplanix_defaults_v'] = ( isset( $GLOBALS['zeplanix_defaults_v'] ) ? (int) $GLOBALS['zeplanix_defaults_v'] : 0 ) + 1;
	} );
}

function zeplanix_defaults() {
	static $cache = array();
	$key = get_current_blog_id() . '|' . ( isset( $GLOBALS['locale'] ) ? (string) $GLOBALS['locale'] : '' ) . '|' . ( isset( $GLOBALS['zeplanix_defaults_v'] ) ? (int) $GLOBALS['zeplanix_defaults_v'] : 0 ) . '|' . ( did_action( 'init' ) ? 1 : 0 );
	if ( ! isset( $cache[ $key ] ) ) {
		$cache = array( $key => zeplanix_defaults_build() ); // één sleutel bewaren: geen groeiend geheugen
	}
	return $cache[ $key ];
}

function zeplanix_defaults_build() {
	/* Neutrale standaarden: de dealer vult zijn eigen gegevens in (Instellingen). */
	return array(
		'bedrijfsnaam' => '',
		'whatsapp'    => '',
		'telefoon'    => '',
		'email'       => get_option( 'admin_email' ),
		'adres'       => '',
		'land'        => zeplanix_land_default(),
		'valuta'      => '',
		'afstand'     => '',
		'aanbod_tekst' => '',
		'vermogen_toon' => '',
		'rapport'     => '',
		'aanbod_url'  => home_url( '/aanbod/' ),
		'garantie'    => '',
		'belofte_tekst' => '',
		'belofte'     => '',
		'uren'        => "1=09:00-17:00\n2=09:00-17:00\n3=09:00-17:00\n4=09:00-17:00\n5=09:00-17:00\n6=10:00-16:00",
		'sjabloon'    => '0',
		'engels'      => '1',
		'talen'       => '',
		'taal_basis'  => zeplanix_lang_default(),
		'deepl_key'   => '',
		'accent'      => '#2563EB',
		'accent_app'  => '#0284C7', // Zeplanix-blauw (bestaande installaties houden rood, zie zeplanix_migrate_132)
		'vakjes'      => 'licht',
		'vakjes_bg'   => '#111214',
		'vakjes_tekst' => '#FFFFFF',
		'vakjes_icoon' => '#C9A227',
		'weergave'    => 'lijst',
		'vakje_1' => '', 'vakje_2' => '', 'vakje_3' => '', 'vakje_4' => '', 'vakje_5' => '', 'vakje_6' => '', // 2.2.13: gegevensvakjes bovenaan ('' = automatisch)
		'breedte'     => 'auto',
		'lettertype'  => 'thema',
		'carpass_logo' => '',
		'logo'        => '',
		'contact_url' => home_url( '/contact/' ),
		'hero_beeld'  => '',
		'hero_kicker' => '',
		'usp_inspectie' => '0',
		'op_afspraak' => '0',
		'toon_factuur' => '0',
		'rapport_altijd' => '0',
		'header'      => '0',
		'menu_lijsten' => '',
		'pagina_stijl' => 'signature', // 1.42.4: Signature voor iedereen (de master staat vast op modern, zie zeplanix_stijl_1424)
		'thema_modern' => '',
		'thema_luxe'  => '',
		'thema_accent' => '',
		'nl_regio'    => '', // 2.2.29: '' = volg het land; 'be' of 'nl' (Functies › Talen). Stond hier niet, waardoor de keuze niet bewaard werd.
		'beveiliging' => '0',
		'statistieken' => '1',
		'cookiebanner' => '0',
		'cookie_marketing' => '0',
		'foutmeldingen' => '0',
		'data_wissen' => '0',
		'privacy_url' => function_exists( 'get_privacy_policy_url' ) && get_privacy_policy_url() ? get_privacy_policy_url() : home_url( '/privacybeleid/' ),
		'btw'         => '',
		'instagram'   => '',
		'facebook'    => '',
		'hero_titel'  => '',
		'hero_tekst'  => '',
		'seo_omschrijving' => '',
		'soorten'     => '',
	);
}

/** Naam van de zaak: instelling, anders de sitenaam. */
function zeplanix_name() {
	$n = trim( (string) zeplanix_opt( 'bedrijfsnaam' ) );
	return '' !== $n ? $n : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
}

/** Landcode (2 letters) uit de taal van WordPress, bv. nl_BE → BE. */
function zeplanix_land_default() {
	$loc = function_exists( 'get_locale' ) ? (string) get_locale() : '';
	if ( preg_match( '/_([A-Z]{2})/', $loc, $m ) ) {
		return $m[1];
	}
	return 'BE';
}

/** Standaard garantietekst in de taal van de bezoeker ('' = niet tonen). */
function zeplanix_garantie_txt() {
	$g = trim( (string) zeplanix_opt( 'garantie' ) );
	if ( '' === $g || 'nl' === zeplanix_lang() ) {
		return $g;
	}
	if ( '12 tot 24 maanden garantie' === $g ) {
		return zeplanix_t( 'garantie_def' );
	}
	/* 1.42.4: "12 maanden garantie" / "6 tot 12 maanden garantie" ook in FR, EN, DE, ES (anders bleef het Nederlands) */
	if ( preg_match( '~^(\d+)(?:\s*(?:tot|-|–)\s*(\d+))?\s+maanden\s+garantie\.?$~iu', $g, $m ) ) {
		$f = array(
			'fr' => array( '%s mois de garantie', '%s à %s mois de garantie' ),
			'en' => array( '%s months warranty', '%s to %s months warranty' ),
			'de' => array( '%s Monate Garantie', '%s bis %s Monate Garantie' ),
			'es' => array( '%s meses de garantía', 'De %s a %s meses de garantía' ),
		);
		$l = zeplanix_lang();
		if ( isset( $f[ $l ] ) ) {
			return empty( $m[2] ) ? sprintf( $f[ $l ][0], $m[1] ) : sprintf( $f[ $l ][1], $m[1], $m[2] );
		}
	}
	return $g;
}

/** Landen voor de instelling "Land". */
function zeplanix_landen() {
	return array(
		'BE' => 'België', 'NL' => 'Nederland', 'LU' => 'Luxemburg', 'FR' => 'Frankrijk', 'DE' => 'Duitsland', 'AT' => 'Oostenrijk', 'CH' => 'Zwitserland',
		'ES' => 'Spanje', 'PT' => 'Portugal', 'IT' => 'Italië', 'PL' => 'Polen', 'TR' => 'Turkije', 'GB' => 'Verenigd Koninkrijk', 'IE' => 'Ierland',
		'DK' => 'Denemarken', 'SE' => 'Zweden', 'NO' => 'Noorwegen', 'AE' => 'Verenigde Arabische Emiraten', 'US' => 'Verenigde Staten', 'CA' => 'Canada',
	);
}

/** Hoofdtaal van de website uit de taal van WordPress (nl, fr, en, de …), anders Engels. */
function zeplanix_lang_default() {
	$l = strtolower( substr( function_exists( 'get_locale' ) ? (string) get_locale() : 'en', 0, 2 ) );
	return function_exists( 'zeplanix_lang_alias' ) ? zeplanix_lang_alias( $l ) : 'en';
}

/**
 * 1.31.0: de standaarden bevatten geen bedrijfsgegevens meer (nieuwe installaties krijgen neutrale standaarden).
 */
function zeplanix_migrate_131() {
	/* 1.41.0: de oude standaarden zitten niet meer in de code. Elke bestaande installatie is al gemigreerd. */
	if ( ! get_option( 'zeplanix_mig_131' ) ) {
		update_option( 'zeplanix_mig_131', 1, false );
	}
}
add_action( 'plugins_loaded', 'zeplanix_migrate_131', 1 );

/**
 * 1.32.0: nieuwe standaardkleur van het beheer (Zeplanix-blauw).
 * Bestaande installaties met opgeslagen instellingen (zoals de master) houden het rood van vroeger.
 */
function zeplanix_migrate_132() {
	if ( get_option( 'zeplanix_mig_132' ) ) {
		return;
	}
	$s = get_option( 'zeplanix_settings', null );
	if ( is_array( $s ) && ( ! isset( $s['accent_app'] ) || '' === $s['accent_app'] ) ) {
		$s['accent_app'] = '#E1121F';
		update_option( 'zeplanix_settings', $s );
	}
	update_option( 'zeplanix_mig_132', 1, false );
}
add_action( 'plugins_loaded', 'zeplanix_migrate_132', 2 );

/**
 * 1.30.0: nieuwe standaarden (breedte automatisch, lettertype van het thema, header en .htaccess uit).
 * Een bestaande installatie houdt haar huidige gedrag; alleen nieuwe installaties krijgen de nieuwe standaarden.
 */
function zeplanix_migrate_130() {
	if ( get_option( 'zeplanix_mig_130' ) ) {
		return;
	}
	$s     = get_option( 'zeplanix_settings', null );
	$oud   = is_array( $s ) || false !== get_option( 'zeplanix_sec_state', false );
	if ( $oud ) {
		$s = is_array( $s ) ? $s : array();
		foreach ( array( 'breedte' => 'vol', 'lettertype' => 'vast', 'header' => '1', 'beveiliging' => '1' ) as $k => $v ) {
			if ( ! isset( $s[ $k ] ) || '' === $s[ $k ] ) {
				$s[ $k ] = $v;
			}
		}
		update_option( 'zeplanix_settings', $s );
	}
	update_option( 'zeplanix_mig_130', 1, false );
}
add_action( 'plugins_loaded', 'zeplanix_migrate_130' );

function zeplanix_opt( $key ) {
	$o = get_option( 'zeplanix_settings', array() );
	$d = zeplanix_defaults();
	if ( is_array( $o ) && isset( $o[ $key ] ) && '' !== $o[ $key ] ) {
		/* 2.2.2: op de website (en in e-mails) altijd een accentkleur die leesbaar is; in het beheer blijft de eigen keuze staan. */
		if ( 'accent' === $key && ( ! is_admin() || wp_doing_ajax() || wp_doing_cron() ) ) {
			return zeplanix_accent_safe( $o[ $key ] );
		}
		return $o[ $key ];
	}
	return isset( $d[ $key ] ) ? $d[ $key ] : '';
}

/** Relatieve helderheid (WCAG) van een hexkleur, 0–1. */
function zeplanix_hex_luminance( $hex ) {
	$hex = ltrim( (string) $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	if ( 6 !== strlen( $hex ) || 1 !== preg_match( '/^[0-9a-f]+$/i', $hex ) ) {
		return 0.0;
	}
	$l = array();
	foreach ( array( 0, 2, 4 ) as $i ) {
		$c   = hexdec( substr( $hex, $i, 2 ) ) / 255;
		$l[] = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
	}
	return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
}

/**
 * 2.2.2 – Accentkleur die leesbaar blijft: knoppen met witte tekst, symbolen op lichte vakjes en de actieve knop.
 * Is de gekozen kleur te licht (contrast met wit onder 3:1, bv. wit of geel), dan maakt de plugin dezelfde tint donkerder.
 */
function zeplanix_accent_safe( $hex ) {
	$hex = sanitize_hex_color( (string) $hex );
	if ( ! $hex ) {
		return '';
	}
	$min = (float) apply_filters( 'zeplanix_accent_min_contrast', 3.0 );
	$out = $hex;
	for ( $t = 0.05; $t <= 1.0001 && ( 1.05 / ( zeplanix_hex_luminance( $out ) + 0.05 ) ) < $min; $t += 0.05 ) {
		$c   = zeplanix_hex_mix( $hex, array( 0, 0, 0 ), $t );
		$out = sprintf( '#%02x%02x%02x', $c[0], $c[1], $c[2] );
	}
	return $out;
}

function zeplanix_price( $n ) {
	$n = (float) $n;
	if ( $n <= 0 ) {
		return '';
	}
	$c = zeplanix_valutas()[ zeplanix_valuta() ];
	$s = number_format( $n, 0, ',', $c[3] );
	return 'pre' === $c[1] ? $c[0] . $c[2] . $s : $s . $c[2] . $c[0];
}

/* ---------- 1.34.0: valuta, eenheden en historiekrapport per land ---------- */

/** Valuta's: code => [symbool, voor/na, spatie, duizendtal-teken]. */
function zeplanix_valutas() {
	return array(
		'EUR' => array( '€', 'pre', ' ', '.' ), 'GBP' => array( '£', 'pre', '', ',' ), 'USD' => array( '$', 'pre', '', ',' ), 'CAD' => array( 'CA$', 'pre', '', ',' ),
		'CHF' => array( 'CHF', 'pre', ' ', "'" ), 'AED' => array( 'AED', 'pre', ' ', ',' ), 'PLN' => array( 'zł', 'post', ' ', ' ' ), 'SEK' => array( 'kr', 'post', ' ', ' ' ),
		'DKK' => array( 'kr.', 'post', ' ', '.' ), 'NOK' => array( 'kr', 'post', ' ', ' ' ), 'TRY' => array( '₺', 'pre', '', '.' ),
	);
}

/** Valuta van de website: Instellingen › Valuta, anders volgens het land. */
function zeplanix_valuta() {
	$v = strtoupper( (string) zeplanix_opt( 'valuta' ) );
	if ( isset( zeplanix_valutas()[ $v ] ) ) {
		return $v;
	}
	$m = array( 'GB' => 'GBP', 'US' => 'USD', 'CA' => 'CAD', 'CH' => 'CHF', 'AE' => 'AED', 'PL' => 'PLN', 'SE' => 'SEK', 'DK' => 'DKK', 'NO' => 'NOK', 'TR' => 'TRY' );
	$l = strtoupper( (string) zeplanix_opt( 'land' ) );
	return isset( $m[ $l ] ) ? $m[ $l ] : 'EUR';
}

/** Valutasymbool (voor labels in het beheer). */
function zeplanix_valuta_sym() {
	return zeplanix_valutas()[ zeplanix_valuta() ][0];
}

/** Mijl in plaats van km? Instellingen › Afstand, anders automatisch (VK en VS). */
function zeplanix_mi() {
	$a = (string) zeplanix_opt( 'afstand' );
	if ( 'km' === $a || 'mi' === $a ) {
		return 'mi' === $a;
	}
	return in_array( strtoupper( (string) zeplanix_opt( 'land' ) ), array( 'GB', 'US' ), true );
}

/** Eenheid van afstand: km of mi. De dealer vult de kilometerstand in deze eenheid in. */
function zeplanix_dist_u() {
	return zeplanix_mi() ? 'mi' : 'km';
}

/** Decimaalteken volgens de munt van de website (5,5 m in Europa, 5.5 m in VK/VS). */
function zeplanix_dec_sep() {
	$th = zeplanix_valutas()[ zeplanix_valuta() ][3];
	return in_array( $th, array( ',', "'" ), true ) ? '.' : ',';
}

/** Standaardtekst bij de prijs. In de VS en Canada geen btw-vermelding (daar komt de sales tax er later bij). */
function zeplanix_vat_note() {
	if ( in_array( strtoupper( (string) zeplanix_opt( 'land' ) ), array( 'US', 'CA' ), true ) ) {
		return '';
	}
	return zeplanix_l( 'Incl. btw / marge', 'Incl. VAT / margin', 'TVA incl. / marge', 'Inkl. MwSt. / Differenz', 'IVA incl. / REBU' );
}

/** Afstand met eenheid, bv. "12.800 km" of "8,000 mi". */
function zeplanix_dist( $n ) {
	return zeplanix_num( $n ) . ' ' . zeplanix_dist_u();
}

/** Hoe het vermogen getoond wordt: beide (kW + pk), pk of kw. */
function zeplanix_vermogen_toon() {
	$v = (string) zeplanix_opt( 'vermogen_toon' );
	if ( in_array( $v, array( 'beide', 'pk', 'kw' ), true ) ) {
		return $v;
	}
	return in_array( strtoupper( (string) zeplanix_opt( 'land' ) ), array( 'GB', 'US', 'CA', 'AE' ), true ) ? 'pk' : 'beide';
}

/** Vermogen als tekst. $kw = kilowatt (zo wordt het bewaard). $kort = alleen het hoofdgetal (kaartjes). */
function zeplanix_vermogen_txt( $kw, $kort = false ) {
	$kw = (float) $kw;
	if ( $kw <= 0 ) {
		return '';
	}
	$pk = zeplanix_num( round( $kw * 1.35962 ) ) . ' ' . zeplanix_t( 'pk' );
	switch ( zeplanix_vermogen_toon() ) {
		case 'pk':
			return $pk;
		case 'kw':
			return zeplanix_num( $kw ) . ' kW';
	}
	return $kort ? $pk : zeplanix_num( $kw ) . ' kW (' . $pk . ')';
}

/** Historiekrapporten per land (naam die bezoekers kennen). */
function zeplanix_rapporten() {
	return array(
		'Car-Pass'    => 'Car-Pass (België)',
		'NAP'         => 'NAP-tellerrapport (Nederland)',
		'Histovec'    => 'Histovec (Frankrijk)',
		'Informe DGT' => 'Informe DGT (Spanje)',
		'carVertical' => 'carVertical (internationaal)',
		'AutoDNA'     => 'AutoDNA (internationaal)',
		'Carfax'      => 'Carfax (VS, Canada)',
		'HPI Check'   => 'HPI Check (Verenigd Koninkrijk)',
	);
}

/** Naam van het historiekrapport: Instellingen › Historiekrapport, anders volgens het land. */
function zeplanix_rapport() {
	$r = (string) zeplanix_opt( 'rapport' );
	if ( isset( zeplanix_rapporten()[ $r ] ) ) {
		return $r;
	}
	$m = array( 'BE' => 'Car-Pass', 'NL' => 'NAP', 'FR' => 'Histovec', 'ES' => 'Informe DGT', 'US' => 'Carfax', 'CA' => 'Carfax', 'GB' => 'HPI Check' );
	$l = strtoupper( (string) zeplanix_opt( 'land' ) );
	return isset( $m[ $l ] ) ? $m[ $l ] : 'carVertical';
}

/** Keuzes voor de instellingen Valuta, Afstand, Vermogen en Historiekrapport ('' = automatisch volgens land). */
function zeplanix_markt_keuzes( $k ) {
	$auto = array( '' => 'Automatisch volgens land' );
	switch ( $k ) {
		case 'valuta':
			$o = array();
			foreach ( zeplanix_valutas() as $code => $c ) {
				$o[ $code ] = $code . ' (' . $c[0] . ')';
			}
			return $auto + $o;
		case 'afstand':
			return $auto + array( 'km' => 'Kilometer (km)', 'mi' => 'Mijl (mi)' );
		case 'vermogen_toon':
			return $auto + array( 'beide' => 'kW en pk', 'pk' => 'Alleen pk', 'kw' => 'Alleen kW' );
		case 'rapport':
			return $auto + zeplanix_rapporten();
	}
	return $auto;
}

/** Is er in dit land een vast rapport dat bij elke wagen hoort (Car-Pass, NAP …)? */
function zeplanix_rapport_standaard() {
	return in_array( strtoupper( (string) zeplanix_opt( 'land' ) ), array( 'BE', 'NL', 'FR', 'ES' ), true ) || '' !== (string) zeplanix_opt( 'rapport' );
}

/** Vaste tekst met "Car-Pass" erin, omgezet naar het rapport van het land. */
function zeplanix_rapport_txt( $s ) {
	return str_replace( 'Car-Pass', zeplanix_rapport(), (string) $s );
}


function zeplanix_num( $n ) {
	$sep = function_exists( 'zeplanix_valutas' ) ? zeplanix_valutas()[ zeplanix_valuta() ][3] : '.';
	return number_format( (float) $n, 0, '.' === $sep ? ',' : '.', $sep );
}

function zeplanix_status( $id ) {
	$s = zeplanix_get( $id, 'status' );
	return $s ? $s : 'te-koop';
}

/** Landnummer voor telefoon (32 voor België …), volgens Instellingen › Land. */
function zeplanix_landcode() {
	$c = array( 'BE' => '32', 'NL' => '31', 'LU' => '352', 'FR' => '33', 'DE' => '49', 'AT' => '43', 'CH' => '41', 'ES' => '34', 'PT' => '351', 'IT' => '39', 'PL' => '48', 'TR' => '90', 'GB' => '44', 'IE' => '353', 'DK' => '45', 'SE' => '46', 'NO' => '47', 'AE' => '971', 'US' => '1', 'CA' => '1' );
	$l = strtoupper( (string) zeplanix_opt( 'land' ) );
	return isset( $c[ $l ] ) ? $c[ $l ] : '';
}

/** Nationaal nummer (0471 …) naar internationaal zonder + (32471 …) voor wa.me. */
function zeplanix_intl_phone( $digits ) {
	$nr = preg_replace( '/\D/', '', (string) $digits );
	if ( 0 === strpos( $nr, '00' ) ) {
		return substr( $nr, 2 );
	}
	$cc = zeplanix_landcode();
	if ( '' !== $cc && 0 === strpos( $nr, '0' ) ) {
		return $cc . substr( $nr, 1 );
	}
	if ( '' !== $cc && in_array( $cc, array( '1' ), true ) && 10 === strlen( $nr ) ) {
		return '1' . $nr; // VS/Canada zonder voorloopnul
	}
	return $nr;
}

/**
 * 2.2.20: esc_url() schrapt %0A/%0D, dus een regeleinde viel weg en de link plakte aan de tekst → spatie.
 * Titels komen getexturiseerd binnen (&#8220;) → eerst decoderen, anders staat dat letterlijk in WhatsApp.
 */
/**
 * 2.2.24: berichten + meta van een lijst voertuigen in één keer in de cache laden (2 query's i.p.v. 2 per voertuig).
 * Gebruik vóór een lus die per voertuig meta leest. Geeft de ids terug.
 */
function zeplanix_prime( $ids ) {
	$ids = array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
	if ( $ids && function_exists( '_prime_post_caches' ) ) {
		_prime_post_caches( $ids, false, true );
	}
	return $ids;
}

function zeplanix_wa_link( $text ) {
	$nr   = preg_replace( '/\D/', '', zeplanix_opt( 'whatsapp' ) );
	$text = html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = trim( preg_replace( '/[ \t]*[\r\n]+[ \t]*/', ' ', $text ) );
	return 'https://wa.me/' . $nr . '?text=' . rawurlencode( $text );
}

function zeplanix_tel_link() {
	return 'tel:' . preg_replace( '/[^\d+]/', '', zeplanix_opt( 'telefoon' ) );
}

/** Korte naam: Merk Model (zonder de lange advertentietitel). */
function zeplanix_short_name( $id ) {
	$n = trim( zeplanix_get( $id, 'merk' ) . ' ' . zeplanix_get( $id, 'model' ) );
	if ( ! $n ) {
		return get_the_title( $id );
	}
	/* 2.1.4: alleen merk + model, in elke stijl dezelfde titel. De uitvoering staat bij de gegevens. */
	return $n;
}

/** Lijnicoon (SVG), kleur via currentColor. */
function zeplanix_icon( $name ) {
	$p = array(
		'globe'    => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3.5 3 14.5 0 18M12 3c-3 3.5-3 14.5 0 18"/>',
		'palette'  => '<path d="M12 3a9 9 0 1 0 0 18c1.2 0 1.8-.8 1.8-1.7 0-1.4-1.3-1.6-1.3-2.8 0-.9.7-1.5 1.6-1.5H17a4 4 0 0 0 4-4c0-4.4-4-8-9-8z"/><circle cx="7.5" cy="11" r="1.2"/><circle cx="10.5" cy="7" r="1.2"/><circle cx="15" cy="7.5" r="1.2"/>',
		'home'     => '<path d="M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z"/>',
		'lock'     => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
		'link'     => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
		'layers'   => '<path d="M12 3l9 5-9 5-9-5z"/><path d="M3 13l9 5 9-5"/>',
		'list'     => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
		'spark'    => '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5L18 18M6 18l2.5-2.5M15.5 8.5L18 6"/>',
		'code'     => '<path d="M8 8l-4 4 4 4M16 8l4 4-4 4M14 5l-4 14"/>',
		'car'      => '<path d="M5 17h14M3 13l2-5a2 2 0 0 1 2-1h10a2 2 0 0 1 2 1l2 5v4h-2M3 13v4h2M3 13h18"/><circle cx="7.5" cy="17" r="1.5"/><circle cx="16.5" cy="17" r="1.5"/>',
		'tag'      => '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.3"/>',
		'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
		'gauge'    => '<path d="M3.5 17a8.5 8.5 0 1 1 17 0"/><path d="M12 17l4-5"/>',
		'fuel'     => '<path d="M4 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16M3 21h12M4 10h10"/><path d="M14 8l3 3v6a2 2 0 0 0 4 0V9l-3-3"/>',
		'gear'     => '<circle cx="5" cy="6" r="2"/><circle cx="12" cy="6" r="2"/><circle cx="19" cy="6" r="2"/><circle cx="5" cy="18" r="2"/><circle cx="12" cy="18" r="2"/><path d="M5 8v8M12 8v8M19 8v4H5"/>',
		'bolt'     => '<path d="M13 2L4 14h7l-1 8 9-12h-7z"/>',
		'engine'   => '<path d="M4 10h3l2-3h5v3h3l2 2v5h-3v2H8l-2-2H4z"/>',
		'battery'  => '<rect x="2" y="7" width="18" height="10" rx="2"/><path d="M22 11v2M10 9l-2 3h4l-2 3"/>',
		'route'    => '<circle cx="6" cy="19" r="2"/><circle cx="18" cy="5" r="2"/><path d="M8 19h8a3 3 0 0 0 0-6H8a3 3 0 0 1 0-6h8"/>',
		'wheel'    => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="2.5"/><path d="M12 3v6.5M4.5 16l5.3-2.7M19.5 16l-5.3-2.7"/>',
		'check'    => '<path d="M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6z"/><path d="M9 12l2 2 4-4"/>',
		'shield'   => '<path d="M12 3l8 3v6c0 4.5-3.4 8-8 9-4.6-1-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
		'drop'     => '<path d="M12 3s6 6.5 6 11a6 6 0 0 1-12 0c0-4.5 6-11 6-11z"/>',
		'seat'     => '<path d="M7 3h5l1 9h5l1 6H8z"/><path d="M8 18v3M17 18v3"/>',
		'door'     => '<path d="M5 21V8l7-5h7v18zM15 12h2"/>',
		'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
		'leaf'     => '<path d="M5 19c0-9 6-14 15-14 0 9-5 15-14 15"/><path d="M5 19l7-7"/>',
		'doc'      => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/>',
		'phone'    => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>',
		'left'     => '<path d="M15 18l-6-6 6-6"/>',
		'right'    => '<path d="M9 18l6-6-6-6"/>',
		'close'    => '<path d="M6 6l12 12M18 6L6 18"/>',
		'grid'     => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
		'expand'   => '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>',
		'play'     => '<path d="M8 5l11 7-11 7z"/>',
		'share'    => '<circle cx="18" cy="5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="19" r="2.5"/><path d="M8.2 10.8l7.6-4.6M8.2 13.2l7.6 4.6"/>',
		'heart'    => '<path d="M12 20s-7.5-4.6-7.5-10.2A4.3 4.3 0 0 1 12 7a4.3 4.3 0 0 1 7.5 2.8C19.5 15.4 12 20 12 20z"/>',
		'compare'  => '<path d="M4 7h11M11 3l4 4-4 4M20 17H9M13 13l-4 4 4 4"/>',
		'swap'     => '<path d="M7 7h12l-3-3M17 17H5l3 3"/>',
		'bell'     => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4z"/><path d="M10 20a2 2 0 0 0 4 0"/>',
		'mail'     => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
		'eye'      => '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
		'plus'     => '<path d="M12 5v14M5 12h14"/>',
		'edit'     => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M14 6l4 4"/>',
		'trash'    => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
		'star'     => '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>',
		'logout'   => '<path d="M15 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4M10 17l5-5-5-5M15 12H4"/>',
		'store'    => '<path d="M4 9l1.5-5h13L20 9M4 9v11h16V9M4 9h16M9 20v-6h6v6"/>',
		'camera'   => '<path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/>',
		'search'   => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>',
		'filter'   => '<path d="M4 6h16M7 12h10M10 18h4"/>',
		'arrow'    => '<path d="M5 12h14M13 6l6 6-6 6"/>',
		'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		'pin'      => '<path d="M12 21s7-6.2 7-12a7 7 0 0 0-14 0c0 5.8 7 12 7 12z"/><circle cx="12" cy="9" r="2.5"/>',
	);
	if ( 'whatsapp' === $name ) { // 2.1.1: het echte WhatsApp-beeldmerk (gevuld), scherp op elke grootte
		return '<svg class="zeplanix-i zeplanix-i-fill zeplanix-i-wa" viewBox="0 0 24 24" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413z"/></svg>';
	}
	$d = isset( $p[ $name ] ) ? $p[ $name ] : $p['check'];
	return '<svg class="zeplanix-i" viewBox="0 0 24 24" aria-hidden="true">' . $d . '</svg>';
}

/** Toegestane SVG-tags en -attributen voor wp_kses (onze iconen). */
function zeplanix_svg_kses() {
	static $a = null;
	if ( null === $a ) {
		$g = array( 'class' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'transform' => true, 'opacity' => true, 'style' => true );
		$a = array(
			'svg'      => $g + array( 'viewbox' => true, 'xmlns' => true, 'width' => true, 'height' => true, 'aria-hidden' => true, 'focusable' => true, 'role' => true ),
			'g'        => $g,
			'path'     => $g + array( 'd' => true, 'fill-rule' => true, 'clip-rule' => true ),
			'circle'   => $g + array( 'cx' => true, 'cy' => true, 'r' => true ),
			'ellipse'  => $g + array( 'cx' => true, 'cy' => true, 'rx' => true, 'ry' => true ),
			'rect'     => $g + array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ),
			'line'     => $g + array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ),
			'polyline' => $g + array( 'points' => true ),
			'polygon'  => $g + array( 'points' => true ),
		);
	}
	return $a;
}

/** Icoon als veilige HTML (gefilterd met wp_kses). */
function zeplanix_icon_safe( $name ) {
	return wp_kses( zeplanix_icon( $name ), zeplanix_svg_kses() );
}

/**
 * 2.2.27: wp_kses() laat de eigen kleur- en lettervariabelen van de plugin (--zx-*, --sig-*) op een style-attribuut staan,
 * maar alleen met een veilige waarde: kleuren, getallen, rgba()/color-mix()/linear-gradient() en lettertypenamen.
 */
function zeplanix_kses_allow_theme_vars( $allow, $css ) {
	if ( $allow ) {
		return $allow;
	}
	$css = trim( (string) $css );
	if ( ! preg_match( '/^--(zx|sig)-[a-z0-9-]+\s*:\s*(.+)$/i', $css, $m ) ) {
		return $allow;
	}
	$val = $m[2];
	if ( preg_match( '/url\s*\(|expression|javascript|[\\\\{}<>;=&@]/i', $val ) ) {
		return $allow;
	}
	if ( ! preg_match( '/^(?:[#a-z0-9 ,.%"\'()-]|\b(?:rgba?|hsla?|color-mix|linear-gradient|var|in|srgb)\b)+$/i', $val ) ) {
		return $allow;
	}
	return true;
}
add_filter( 'safecss_filter_attr_allow_css', 'zeplanix_kses_allow_theme_vars', 10, 2 );

/** Toegestane HTML voor opgebouwde stukken in het beheer en op de voorkant: berichten-HTML + SVG + formulieren. */
/**
 * 2.2.4: toegestane HTML voor de eigen opgebouwde blokken (kaarten, formulieren, kaart, beheerblokken, kop en voet van
 * een blokthema). Alles gaat door wp_kses() vóór het op het scherm komt; scripts en on*-attributen worden nooit toegelaten.
 */
function zeplanix_kses_html() {
	static $a = null;
	if ( null !== $a ) {
		return $a;
	}
	$a = zeplanix_kses_ui() + wp_kses_allowed_html( 'post' );
	$a['iframe'] = array( 'src' => true, 'width' => true, 'height' => true, 'loading' => true, 'allow' => true, 'allowfullscreen' => true, 'referrerpolicy' => true, 'frameborder' => true, 'sandbox' => true );
	$a['picture'] = array();
	$a['source']  = array( 'srcset' => true, 'sizes' => true, 'media' => true, 'type' => true, 'src' => true );
	$a['img']     = ( isset( $a['img'] ) ? $a['img'] : array() ) + array( 'srcset' => true, 'sizes' => true, 'loading' => true, 'decoding' => true, 'fetchpriority' => true, 'width' => true, 'height' => true );
	$a['video']   = array( 'src' => true, 'poster' => true, 'controls' => true, 'muted' => true, 'loop' => true, 'autoplay' => true, 'playsinline' => true, 'preload' => true, 'width' => true, 'height' => true );
	$a['datalist'] = array();
	$a['label']    = ( isset( $a['label'] ) ? $a['label'] : array() ) + array( 'for' => true );
	$a['a']        = ( isset( $a['a'] ) ? $a['a'] : array() ) + array( 'href' => true, 'target' => true, 'rel' => true, 'download' => true, 'hreflang' => true );
	$a['input']    = ( isset( $a['input'] ) ? $a['input'] : array() ) + array( 'list' => true, 'pattern' => true, 'maxlength' => true, 'minlength' => true, 'size' => true, 'readonly' => true, 'accept' => true, 'multiple' => true, 'form' => true, 'autofocus' => true, 'enterkeyhint' => true );
	$a['button']   = ( isset( $a['button'] ) ? $a['button'] : array() ) + array( 'form' => true, 'formaction' => true, 'popovertarget' => true );
	$a['select']   = ( isset( $a['select'] ) ? $a['select'] : array() ) + array( 'form' => true, 'size' => true );
	foreach ( array( 'details', 'summary', 'dialog', 'nav', 'header', 'footer', 'main', 'article', 'aside', 'section', 'figure', 'figcaption', 'time', 'meter', 'progress', 'output', 'fieldset', 'legend', 'search', 'mark', 'bdi', 'wbr', 'hgroup', 'address' ) as $t ) {
		if ( ! isset( $a[ $t ] ) ) {
			$a[ $t ] = array();
		}
	}
	$global = array( 'class', 'id', 'style', 'title', 'role', 'hidden', 'tabindex', 'lang', 'dir', 'data-*', 'inert', 'popover', 'open', 'datetime', 'value', 'min', 'max', 'low', 'high', 'name', 'translate', 'aria-label', 'aria-labelledby', 'aria-describedby', 'aria-hidden', 'aria-expanded', 'aria-controls', 'aria-current', 'aria-pressed', 'aria-live', 'aria-modal', 'aria-haspopup', 'aria-selected', 'aria-checked', 'aria-valuenow', 'aria-valuemin', 'aria-valuemax', 'aria-valuetext', 'aria-busy', 'aria-disabled', 'aria-invalid', 'aria-required', 'aria-atomic', 'aria-owns', 'aria-orientation', 'aria-roledescription' );
	foreach ( $a as $t => $attrs ) {
		$attrs = is_array( $attrs ) ? $attrs : array();
		foreach ( $global as $g ) {
			$attrs[ $g ] = true;
		}
		$a[ $t ] = $attrs;
	}
	$a = (array) apply_filters( 'zeplanix_kses_html', $a );
	return $a;
}

function zeplanix_kses_ui() {
	static $a = null;
	if ( null === $a ) {
		$f = array( 'class' => true, 'id' => true, 'name' => true, 'value' => true, 'type' => true, 'title' => true, 'aria-label' => true, 'hidden' => true, 'disabled' => true, 'required' => true, 'placeholder' => true, 'data-*' => true, 'style' => true );
		$a = wp_kses_allowed_html( 'post' ) + zeplanix_svg_kses() + array(
			'form'     => array( 'method' => true, 'action' => true, 'class' => true, 'id' => true, 'enctype' => true, 'data-*' => true ),
			'input'    => $f + array( 'checked' => true, 'min' => true, 'max' => true, 'step' => true, 'autocomplete' => true, 'inputmode' => true ),
			'select'   => $f + array( 'multiple' => true ),
			'option'   => array( 'value' => true, 'selected' => true, 'disabled' => true ),
			'optgroup' => array( 'label' => true ),
			'textarea' => $f + array( 'rows' => true, 'cols' => true ),
			'button'   => $f,
			'noscript' => array(),
			'dialog'   => array( 'class' => true, 'id' => true, 'aria-label' => true, 'aria-labelledby' => true, 'data-*' => true ),
		);
		foreach ( array( 'div', 'span', 'a', 'p', 'b', 'i', 'em', 'small', 'strong', 'label', 'li', 'ul', 'img', 'section', 'h2', 'h3' ) as $t ) {
			$a[ $t ] = ( isset( $a[ $t ] ) ? $a[ $t ] : array() ) + array( 'class' => true, 'id' => true, 'style' => true, 'title' => true, 'hidden' => true, 'role' => true, 'aria-label' => true, 'aria-hidden' => true, 'aria-current' => true, 'aria-pressed' => true, 'data-*' => true, 'tabindex' => true );
		}
	}
	return $a;
}

/* ===================================================================== CSV zonder bestandsfuncties (2.2.7) */

/**
 * CSV-tekst naar rijen (RFC 4180: aanhalingstekens, "" binnen een veld, regeleinden in een veld).
 * Werkt op de tekst in het geheugen; geen fopen/fwrite nodig.
 *
 * @param string $raw   Volledige CSV-tekst (UTF-8).
 * @param string $delim Scheidingsteken.
 * @param int    $max   Maximaal aantal rijen (0 = geen grens); daarna stopt het lezen met één extra rij.
 * @return array<int,array<int,string>>
 */
function zeplanix_csv_split( $raw, $delim = ',', $max = 0 ) {
	$raw   = (string) $raw;
	$len   = strlen( $raw );
	$rows  = array();
	$row   = array();
	$field = '';
	$quote = false;
	$i     = 0;
	while ( $i < $len ) {
		$c = $raw[ $i ];
		if ( $quote ) {
			if ( '"' === $c ) {
				if ( $i + 1 < $len && '"' === $raw[ $i + 1 ] ) {
					$field .= '"';
					$i     += 2;
					continue;
				}
				$quote = false;
				++$i;
				continue;
			}
			$field .= $c;
			++$i;
			continue;
		}
		if ( '"' === $c && '' === $field ) {
			$quote = true;
			++$i;
			continue;
		}
		if ( $c === $delim ) {
			$row[] = $field;
			$field = '';
			++$i;
			continue;
		}
		if ( "\r" === $c || "\n" === $c ) {
			$row[]  = $field;
			$rows[] = $row;
			$row    = array();
			$field  = '';
			$i     += ( "\r" === $c && $i + 1 < $len && "\n" === $raw[ $i + 1 ] ) ? 2 : 1;
			if ( $max > 0 && count( $rows ) > $max ) {
				return $rows;
			}
			continue;
		}
		$field .= $c;
		++$i;
	}
	if ( '' !== $field || $row ) {
		$row[]  = $field;
		$rows[] = $row;
	}
	return $rows;
}

/**
 * Het meest waarschijnlijke scheidingsteken op basis van de eerste regel.
 */
function zeplanix_csv_delim( $raw, array $candidates = array( ';', ',', "\t", '|' ) ) {
	$first = strtok( (string) $raw, "\r\n" );
	$best  = 0;
	$delim = ',';
	foreach ( $candidates as $c ) {
		$n = count( str_getcsv( (string) $first, $c, '"', '' ) );
		if ( $n > $best ) {
			$best  = $n;
			$delim = $c;
		}
	}
	return $delim;
}

/**
 * Eén CSV-regel opbouwen (zelfde uitvoer als fputcsv, zonder bestandshandle).
 */
function zeplanix_csv_line( array $fields, $delim = ';' ) {
	$out = array();
	foreach ( $fields as $v ) {
		$v = (string) $v;
		if ( '' !== $v && strpbrk( $v, $delim . "\"\r\n\t " ) !== false ) {
			$v = '"' . str_replace( '"', '""', $v ) . '"';
		}
		$out[] = $v;
	}
	return implode( $delim, $out ) . "\n";
}

/**
 * Een download (CSV) versturen via WP_Filesystem naar php://output.
 * Altijd de directe methode: php://output is geen bestand op de server, FTP-gegevens zijn niet nodig.
 */
function zeplanix_send_download( $contents ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
	$fs = new WP_Filesystem_Direct( null );
	return $fs->put_contents( 'php://output', (string) $contents );
}

/**
 * 2.2.7: de standaardweergave van het aanbod zoals bezoekers die echt zien.
 * Met de Zoek-zijbalk aan telt de keuze bij Functies, anders die bij Instellingen.
 * Alle schermen tonen en bewaren deze ene waarde.
 */
function zeplanix_weergave() {
	if ( function_exists( 'zeplanix_mod' ) && zeplanix_mod( 'zoek_zijbalk' ) && function_exists( 'zeplanix_ms' ) ) {
		return 'lijst' === zeplanix_ms( 'zoek_zijbalk', 'weergave', 'raster' ) ? 'lijst' : 'raster';
	}
	return 'raster' === zeplanix_opt( 'weergave' ) ? 'raster' : 'lijst';
}

/** 2.2.7: alfabetisch zoals mensen lezen (Škoda bij S, niet achteraan). */
function zeplanix_cmp_text( $a, $b ) {
	return strnatcasecmp( remove_accents( (string) $a ), remove_accents( (string) $b ) );
}

/**
 * 2.2.7: Instellingen (weergave) en Functies (Zoek-zijbalk › weergave) bewaren altijd dezelfde waarde,
 * welk scherm ook opslaat. Alleen bijwerken als de waarde verschilt: geen lus.
 */
function zeplanix_weergave_sync( $old, $new, $option ) {
	$new = is_array( $new ) ? $new : array();
	if ( 'zeplanix_settings' === $option ) {
		if ( ! isset( $new['weergave'] ) || ! in_array( $new['weergave'], array( 'raster', 'lijst' ), true ) ) {
			return;
		}
		$ms = get_option( 'zeplanix_modset', array() );
		$ms = is_array( $ms ) ? $ms : array();
		if ( ! isset( $ms['zoek_zijbalk']['weergave'] ) || $ms['zoek_zijbalk']['weergave'] !== $new['weergave'] ) {
			$ms['zoek_zijbalk']['weergave'] = $new['weergave'];
			update_option( 'zeplanix_modset', $ms );
		}
		return;
	}
	if ( ! isset( $new['zoek_zijbalk']['weergave'] ) || ! in_array( $new['zoek_zijbalk']['weergave'], array( 'raster', 'lijst' ), true ) ) {
		return;
	}
	$o = get_option( 'zeplanix_settings', array() );
	$o = is_array( $o ) ? $o : array();
	if ( ! isset( $o['weergave'] ) || $o['weergave'] !== $new['zoek_zijbalk']['weergave'] ) {
		$o['weergave'] = $new['zoek_zijbalk']['weergave'];
		update_option( 'zeplanix_settings', $o );
	}
}
add_action( 'update_option_zeplanix_settings', 'zeplanix_weergave_sync', 10, 3 );
add_action( 'update_option_zeplanix_modset', 'zeplanix_weergave_sync', 10, 3 );
add_action( 'add_option_zeplanix_modset', function ( $option, $value ) {
	zeplanix_weergave_sync( array(), $value, $option );
}, 10, 2 );

/* ---------------------------------------------------------------- 2.2.12: afzender van e-mails */

/** Hoort dit e-mailadres bij het domein van de website? (anders weigeren mailservers het als afzender: SPF/DMARC) */
function zeplanix_mail_same_domain( $mail ) {
	$host = strtolower( preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	$at   = strrchr( (string) $mail, '@' );
	$dom  = $at ? strtolower( substr( $at, 1 ) ) : '';
	return '' !== $dom && '' !== $host && ( $dom === $host || substr( $host, -strlen( '.' . $dom ) ) === '.' . $dom );
}

/* Naam van de zaak in plaats van "WordPress". */
add_filter( 'wp_mail_from_name', function ( $n ) {
	$name = function_exists( 'zeplanix_name' ) ? trim( wp_specialchars_decode( (string) zeplanix_name(), ENT_QUOTES ) ) : '';
	return ( 'WordPress' === $n && '' !== $name ) ? $name : $n;
}, 20 );

/* Adres van de zaak als afzender (alleen op het eigen domein), anders noreply@ in plaats van wordpress@. */
add_filter( 'wp_mail_from', function ( $f ) {
	if ( 0 !== strpos( (string) $f, 'wordpress@' ) ) {
		return $f; // een SMTP-plugin of de site zelf koos al een afzender
	}
	$own = sanitize_email( (string) zeplanix_opt( 'email' ) );
	return ( $own && zeplanix_mail_same_domain( $own ) ) ? $own : 'noreply@' . substr( $f, 10 );
}, 20 );

/* Ander domein: antwoorden gaan naar het adres van de zaak. */
add_filter( 'wp_mail', function ( $a ) {
	$own = sanitize_email( (string) zeplanix_opt( 'email' ) );
	if ( ! $own || zeplanix_mail_same_domain( $own ) || ! is_array( $a ) ) {
		return $a;
	}
	$to = array_map( 'strtolower', array_map( 'trim', is_array( $a['to'] ) ? $a['to'] : explode( ',', (string) $a['to'] ) ) );
	if ( in_array( strtolower( $own ), $to, true ) ) {
		return $a; // mail aan de zaak zelf: Reply-To blijft die van de klant
	}
	$h  = isset( $a['headers'] ) ? $a['headers'] : array();
	$hs = is_array( $h ) ? implode( "\n", $h ) : (string) $h;
	if ( false === stripos( $hs, 'reply-to:' ) ) {
		if ( is_array( $h ) ) {
			$h[] = 'Reply-To: ' . $own;
		} else {
			$h = trim( $h . "\nReply-To: " . $own );
		}
		$a['headers'] = $h;
	}
	return $a;
} );

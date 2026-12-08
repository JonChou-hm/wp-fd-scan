<?php
/**
 * Zeplanix One cookiebanner: licht, in de eigen stijl, met Google Consent Mode v2.
 * - Weigeren is even makkelijk als accepteren (GDPR).
 * - Keuze wordt 6 maanden bewaard en anoniem gelogd (bewijs van toestemming).
 * - Altijd opnieuw te openen via het schildje links onderaan of een link naar #cookie-instellingen.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ZEPLANIX_CONSENT_DB', '2' ); // 2.2.30: eenmalig opnieuw controleren (zie stats.php)

function zeplanix_consent_on() {
	return '1' === zeplanix_opt( 'cookiebanner' );
}

function zeplanix_consent_table() {
	global $wpdb;
	return $wpdb->prefix . 'zeplanix_consent';
}

add_action( 'admin_init', function () {
	if ( ZEPLANIX_CONSENT_DB === get_option( 'zeplanix_consent_db' ) ) {
		return;
	}
	zeplanix_consent_install();
} );

/**
 * 2.2.24: ook bij activeren (WP-CLI, installer): anders bestond het toestemmingslog pas na het eerste beheerbezoek.
 *
 * @return bool true als de tabel bestaat.
 */
function zeplanix_consent_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$t = zeplanix_consent_table();
	dbDelta(
		"CREATE TABLE $t (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		cid varchar(24) NOT NULL,
		stats tinyint(1) NOT NULL DEFAULT 0,
		mkt tinyint(1) NOT NULL DEFAULT 0,
		created datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY cid (cid)
		) " . $wpdb->get_charset_collate() . ';'
	);
	/* 2.2.30: versie pas opslaan als de tabel echt bestaat; anders probeert de volgende beheerpagina het opnieuw. */
	$ok = zeplanix_table_exists( $t );
	zeplanix_table_status( 'consent', $ok, $wpdb->last_error );
	if ( $ok ) {
		update_option( 'zeplanix_consent_db', ZEPLANIX_CONSENT_DB, false );
	} else {
		delete_option( 'zeplanix_consent_db' );
	}
	return $ok;
}

/* Toestemming loggen (anoniem: willekeurige code + keuze + tijdstip, geen IP).
   2.2.4: openbaar REST-eindpunt. Bezoekers zijn niet ingelogd en pagina's staan vaak in een cache; er wordt alleen
   een anonieme keuze bewaard, met strikt opgeschoonde waarden. */
add_action( 'rest_api_init', function () {
	register_rest_route(
		'zeplanix/v1',
		'/consent',
		array(
			'methods'             => 'POST',
			'permission_callback' => '__return_true',
			'args'                => array(
				'cid' => array(
					'type'              => 'string',
					'required'          => true,
					'sanitize_callback' => function ( $v ) {
						return substr( (string) preg_replace( '/[^a-z0-9]/i', '', sanitize_text_field( (string) $v ) ), 0, 24 );
					},
				),
				's'   => array( 'type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint' ),
				'm'   => array( 'type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint' ),
			),
			'callback'            => 'zeplanix_consent_log',
		)
	);
} );

function zeplanix_consent_log( WP_REST_Request $req ) {
	global $wpdb;
	$cid = (string) $req->get_param( 'cid' );
	if ( ! zeplanix_consent_on() || strlen( $cid ) < 8 ) {
		return new WP_REST_Response( null, 204 );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table {prefix}zeplanix_consent (consent log); WordPress has no API for it.
	$wpdb->insert(
		zeplanix_consent_table(),
		array(
			'cid'     => $cid,
			'stats'   => $req->get_param( 's' ) ? 1 : 0,
			'mkt'     => $req->get_param( 'm' ) ? 1 : 0,
			'created' => current_time( 'mysql' ),
		)
	);
	return new WP_REST_Response( null, 204 );
}

/* Zo vroeg mogelijk: Google Consent Mode standaard op "geweigerd", daarna eerder gegeven keuze toepassen. */
add_action( 'wp_enqueue_scripts', function () {
	if ( ! zeplanix_consent_on() ) {
		return;
	}
	wp_enqueue_script( 'zeplanix-consent-mode', ZEPLANIX_URL . 'assets/consent-mode.js', array(), ZEPLANIX_VERSION, false );
}, 1 );

add_action( 'wp_footer', function () {
	if ( ! zeplanix_consent_on() || is_customize_preview() ) {
		return;
	}
	$en      = zeplanix_is_en();
	$privacy = zeplanix_opt( 'privacy_url' );
	$tt      = array(
		'en' => array(
		'title'  => 'Your privacy at ' . zeplanix_name(),
		'text'   => 'We use essential cookies to make this website work. With your permission we also use Google Analytics to understand how visitors use the site, so we can improve it. You decide.',
		'all'    => 'Accept all',
		'none'   => 'Essential only',
		'pref'   => 'Settings',
		'save'   => 'Save my choice',
		'nec'    => 'Essential',
		'nec_d'  => 'Needed for the website to work (security, your cookie choice). Always on.',
		'stat'   => 'Statistics',
		'stat_d' => 'Google Analytics: anonymous insight into visits and popular pages.',
		'mkt'    => 'Marketing',
		'mkt_d'  => 'Advertising and measuring ad campaigns (Google).',
		'policy' => 'Privacy & cookie policy',
		'reopen' => 'Cookie settings',
	),
		'nl' => array(
		'title'  => 'Uw privacy bij ' . zeplanix_name(),
		'text'   => 'We gebruiken noodzakelijke cookies om de website te laten werken. Met uw toestemming gebruiken we ook Google Analytics om te zien hoe bezoekers de site gebruiken, zodat we ze kunnen verbeteren. U kiest.',
		'all'    => 'Alles toestaan',
		'none'   => 'Alleen noodzakelijk',
		'pref'   => 'Instellingen',
		'save'   => 'Keuze opslaan',
		'nec'    => 'Noodzakelijk',
		'nec_d'  => 'Nodig om de website te laten werken (beveiliging, uw cookiekeuze). Altijd aan.',
		'stat'   => 'Statistieken',
		'stat_d' => 'Google Analytics: anoniem inzicht in bezoeken en populaire pagina\'s.',
		'mkt'    => 'Marketing',
		'mkt_d'  => 'Advertenties en het meten van advertentiecampagnes (Google).',
		'policy' => 'Privacy- & cookiebeleid',
		'reopen' => 'Cookie-instellingen',
	),
		'fr' => array(
		'title'  => 'Votre vie privée chez ' . zeplanix_name(),
		'text'   => 'Nous utilisons des cookies essentiels pour faire fonctionner ce site. Avec votre accord, nous utilisons aussi Google Analytics pour voir comment les visiteurs utilisent le site et l\'améliorer. Vous choisissez.',
		'all'    => 'Tout accepter',
		'none'   => 'Uniquement essentiels',
		'pref'   => 'Paramètres',
		'save'   => 'Enregistrer mon choix',
		'nec'    => 'Essentiels',
		'nec_d'  => 'Nécessaires au fonctionnement du site (sécurité, votre choix de cookies). Toujours actifs.',
		'stat'   => 'Statistiques',
		'stat_d' => 'Google Analytics : aperçu anonyme des visites et des pages populaires.',
		'mkt'    => 'Marketing',
		'mkt_d'  => 'Publicité et mesure des campagnes publicitaires (Google).',
		'policy' => 'Politique de confidentialité et cookies',
		'reopen' => 'Paramètres des cookies',
	),
		'de' => array(
		'title'  => 'Ihre Privatsphäre bei ' . zeplanix_name(),
		'text'   => 'Wir verwenden notwendige Cookies, damit diese Website funktioniert. Mit Ihrer Zustimmung nutzen wir auch Google Analytics, um zu sehen, wie Besucher die Website nutzen, und sie zu verbessern. Sie entscheiden.',
		'all'    => 'Alle akzeptieren',
		'none'   => 'Nur notwendige',
		'pref'   => 'Einstellungen',
		'save'   => 'Auswahl speichern',
		'nec'    => 'Notwendig',
		'nec_d'  => 'Erforderlich, damit die Website funktioniert (Sicherheit, Ihre Cookie-Auswahl). Immer aktiv.',
		'stat'   => 'Statistiken',
		'stat_d' => 'Google Analytics: anonymer Einblick in Besuche und beliebte Seiten.',
		'mkt'    => 'Marketing',
		'mkt_d'  => 'Werbung und Messung von Werbekampagnen (Google).',
		'policy' => 'Datenschutz- & Cookie-Richtlinie',
		'reopen' => 'Cookie-Einstellungen',
	),
	);
	$tt['es'] = zeplanix_es_consent();
	$t       = isset( $tt[ zeplanix_lang() ] ) ? $tt[ zeplanix_lang() ] : ( zeplanix_is_xlang() && isset( $tt['en'] ) ? array_map( 'zeplanix_xl', $tt['en'] ) : $tt['nl'] );
	$shield = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l8 3v6c0 4.5-3.4 8-8 9-4.6-1-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/></svg>';
	$row    = function ( $key, $title, $desc, $locked = false ) {
		return '<label class="avc-opt"><span><b>' . esc_html( $title ) . '</b><small>' . esc_html( $desc ) . '</small></span><input type="checkbox" data-avc="' . esc_attr( $key ) . '"' . ( $locked ? ' checked disabled' : '' ) . '><i aria-hidden="true"></i></label>';
	};
	?>
<div class="avc" id="zeplanix-consent" role="dialog" aria-modal="false" aria-labelledby="avc-title" aria-describedby="avc-text" hidden>
	<div class="avc-head"><span class="avc-ico"><?php echo wp_kses( $shield, zeplanix_svg_kses() ); ?></span><h2 id="avc-title"><?php echo esc_html( $t['title'] ); ?></h2></div>
	<p id="avc-text"><?php echo esc_html( $t['text'] ); ?><?php if ( $privacy ) : ?> <a href="<?php echo esc_url( $privacy ); ?>"><?php echo esc_html( $t['policy'] ); ?></a><?php endif; ?></p>
	<div class="avc-panel">
		<?php echo wp_kses( $row( 'n', $t['nec'], $t['nec_d'], true ) . $row( 's', $t['stat'], $t['stat_d'] ) . ( '1' === zeplanix_opt( 'cookie_marketing' ) ? $row( 'm', $t['mkt'], $t['mkt_d'] ) : '' ), zeplanix_kses_ui() ); ?>
	</div>
	<div class="avc-btns">
		<button type="button" class="avc-all"><?php echo esc_html( $t['all'] ); ?></button>
		<button type="button" class="avc-none"><?php echo esc_html( $t['none'] ); ?></button>
		<button type="button" class="avc-save"><?php echo esc_html( $t['save'] ); ?></button>
		<button type="button" class="avc-pref"><?php echo esc_html( $t['pref'] ); ?></button>
	</div>
</div>
<button type="button" class="avc-fab" id="zeplanix-consent-fab" aria-label="<?php echo esc_attr( $t['reopen'] ); ?>" title="<?php echo esc_attr( $t['reopen'] ); ?>"><?php echo wp_kses( $shield, zeplanix_svg_kses() ); ?></button>
<?php
}, 5 );

/* Stijl en script van de banner. */
add_action( 'wp_enqueue_scripts', function () {
	if ( ! zeplanix_consent_on() || is_customize_preview() ) {
		return;
	}
	wp_enqueue_style( 'zeplanix-consent', ZEPLANIX_URL . 'assets/consent.css', array(), ZEPLANIX_VERSION );
	wp_enqueue_script( 'zeplanix-consent', ZEPLANIX_URL . 'assets/consent.js', array(), ZEPLANIX_VERSION, true );
	wp_localize_script( 'zeplanix-consent', 'zeplanixConsentCfg', array( 'url' => rest_url( 'zeplanix/v1/consent' ) ) );
} );

/* [zeplanix_cookie_instellingen] – link om de keuze later te wijzigen (bv. in de footer). */
add_shortcode( 'zeplanix_cookie_instellingen', function ( $atts ) {
	$a = shortcode_atts( array( 'tekst' => zeplanix_l( 'Cookie-instellingen', 'Cookie settings', 'Paramètres des cookies', 'Cookie-Einstellungen' , 'Ajustes de cookies') ), $atts );
	return '<a href="#cookie-instellingen" class="zeplanix-cookie-settings">' . esc_html( $a['tekst'] ) . '</a>';
} );

/* Waarschuwing als iubenda nog actief is naast de eigen banner. */
add_action( 'admin_notices', function () {
	if ( ! zeplanix_consent_on() || ! current_user_can( 'activate_plugins' ) || ! zeplanix_notice_screen() ) {
		return;
	}
	if ( defined( 'IUB_VERSION' ) || class_exists( 'iubenda' ) || zeplanix_plugin_active( 'iubenda-cookie-law-solution/iubenda_cookie_solution.php' ) ) {
		echo '<div class="notice notice-warning is-dismissible"><p><strong>' . esc_html( zeplanix_brand() ) . ':</strong> je eigen cookiebanner staat aan, maar iubenda is ook nog actief. Zo krijgen bezoekers twee banners. Deactiveer iubenda bij Plugins.</p></div>';
	}
} );

function zeplanix_plugin_active( $plugin ) {
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	return is_plugin_active( $plugin );
}

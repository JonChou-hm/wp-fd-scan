<?php
/**
 * 1.36.0: Gezondheidscheck met herstel in één klik + back-up van de instellingen vóór elke update.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* =========================================================
 * BACK-UP VAN DE INSTELLINGEN
 * ======================================================= */
function zeplanix_backup_opties() {
	return array( 'zeplanix_settings', 'zeplanix_modules', 'zeplanix_modset', 'zeplanix_logos', 'zeplanix_belofte_tr' );
}

/** Maak een back-up. $reden = korte uitleg (bv. "voor update naar 1.37.0"). Bewaart de laatste 10. */
function zeplanix_backup_maak( $reden = '' ) {
	$data = array();
	foreach ( zeplanix_backup_opties() as $o ) {
		$data[ $o ] = get_option( $o, null );
	}
	$all = get_option( 'zeplanix_backups', array() );
	$all = is_array( $all ) ? $all : array();
	array_unshift( $all, array( 't' => current_time( 'mysql' ), 'v' => ZEPLANIX_VERSION, 'r' => (string) $reden, 'd' => $data ) );
	update_option( 'zeplanix_backups', array_slice( $all, 0, 10 ), false );
}

/** Zet een back-up terug (eerst een back-up van de huidige toestand). */
function zeplanix_backup_terug( $i ) {
	$all = get_option( 'zeplanix_backups', array() );
	if ( ! isset( $all[ $i ]['d'] ) ) {
		return false;
	}
	$keep = $all[ $i ];
	zeplanix_backup_maak( 'voor terugzetten van de back-up van ' . $keep['t'] );
	foreach ( $keep['d'] as $o => $v ) {
		if ( in_array( $o, zeplanix_backup_opties(), true ) ) {
			if ( null === $v ) {
				delete_option( $o );
			} else {
				update_option( $o, $v );
			}
		}
	}
	return true;
}

/* Automatisch vóór elke update van deze plugin (WordPress-updater, ook bij "Publiceren" op de master). */
add_filter( 'upgrader_pre_install', function ( $ret, $extra ) {
	$p = isset( $extra['plugin'] ) ? (string) $extra['plugin'] : '';
	if ( $p && false !== strpos( $p, basename( ZEPLANIX_DIR ) . '/' ) ) {
		zeplanix_backup_maak( 'automatisch vóór update (was ' . ZEPLANIX_VERSION . ')' );
	}
	return $ret;
}, 10, 2 );

/* Na een nieuwe versie: herschrijfregels verversen (voorkomt lege pagina's en 404 na een update). */
add_action( 'admin_init', function () {
	if ( get_option( 'zeplanix_last_version' ) !== ZEPLANIX_VERSION ) {
		if ( get_option( 'zeplanix_last_version' ) ) {
			flush_rewrite_rules( false );
		}
		update_option( 'zeplanix_last_version', ZEPLANIX_VERSION, false );
	}
} );

/* =========================================================
 * CONTROLES
 * ======================================================= */

/** Aanbodpagina zoeken (pagina met [zeplanix_aanbod]). */
function zeplanix_health_aanbod_page() {
	return zeplanix_aanbod_page_id(); // 2.2.27
}

/**
 * Alle controles: key => [status ok|warn|fout, titel, uitleg, herstelactie of ''].
 */
function zeplanix_health_checks() {
	$c = array();
	/* PHP en WordPress */
	$c['php'] = version_compare( PHP_VERSION, '7.4', '>=' )
		? array( 'ok', 'PHP-versie ' . PHP_VERSION, 'In orde.', '' )
		: array( 'fout', 'PHP-versie ' . PHP_VERSION, 'De plugin heeft minstens PHP 7.4 nodig. Vraag je hostingbedrijf om PHP te updaten.', '' );
	/* aanbodpagina */
	$ap = zeplanix_health_aanbod_page();
	if ( ! $ap ) {
		$c['aanbod'] = array( 'fout', 'Aanbodpagina', 'Er is geen gepubliceerde pagina met [zeplanix_aanbod]. Bezoekers zien je voorraad niet.', 'aanbod' );
	} elseif ( untrailingslashit( get_permalink( $ap ) ) !== untrailingslashit( (string) zeplanix_opt( 'aanbod_url' ) ) ) {
		$c['aanbod'] = array( 'warn', 'Aanbodpagina', 'De link bij Instellingen › Aanbodpagina wijst niet naar je aanbodpagina (' . get_permalink( $ap ) . '). Knoppen zoals "Terug naar het aanbod" kunnen een 404 geven.', 'aanbod_url' );
	} else {
		$c['aanbod'] = array( 'ok', 'Aanbodpagina', get_permalink( $ap ), '' );
	}
	/* permalinks / herschrijfregels */
	$rules = get_option( 'rewrite_rules' );
	$pt    = get_post_type_object( ZEPLANIX_PT );
	$slug  = $pt && ! empty( $pt->rewrite['slug'] ) ? $pt->rewrite['slug'] : ZEPLANIX_PT;
	$has   = false;
	foreach ( (array) $rules as $re => $q ) {
		if ( 0 === strpos( $re, $slug . '/' ) ) {
			$has = true;
			break;
		}
	}
	if ( ! get_option( 'permalink_structure' ) ) {
		$c['links'] = array( 'warn', 'Mooie links', 'Je site gebruikt links als ?p=123. Zet Instellingen › Permalinks op "Berichtnaam" voor nette links naar je voertuigen.', 'permalinks' );
	} elseif ( ! $has ) {
		$c['links'] = array( 'fout', 'Links naar voertuigen', 'De links naar je voertuigen zijn niet geregistreerd: bezoekers krijgen een 404.', 'flush' );
	} else {
		$c['links'] = array( 'ok', 'Links naar voertuigen', 'In orde.', '' );
	}
	/* statistiektabel */
	if ( function_exists( 'zeplanix_stats_table' ) ) {
		$ok = zeplanix_table_exists( zeplanix_stats_table() ); // 2.2.30: gedeelde controle
		$c['stats'] = $ok ? array( 'ok', 'Statistieken-tabel', 'In orde.', '' ) : array( 'fout', 'Statistieken-tabel', 'De tabel voor statistieken ontbreekt.', 'stats' );
	}
	/* 2.2.31: PHP-extensie mbstring (niet op elke host): zonder werkt alles, de gezondheidscheck legt het verschil uit. */
	$c['mbstring'] = extension_loaded( 'mbstring' ) ? array( 'ok', 'PHP-extensie mbstring', 'In orde.', '' ) : array( 'warn', 'PHP-extensie mbstring', 'Deze PHP-extensie ontbreekt op je server. De plugin werkt gewoon; alleen hoofdletters van letters met accenten (zoals š → Š) worden dan niet omgezet. Vraag je host om mbstring aan te zetten.', '' );
	/* 2.2.30: tabel voor het toestemmingslog */
	if ( function_exists( 'zeplanix_consent_table' ) ) {
		$ok = zeplanix_table_exists( zeplanix_consent_table() );
		$c['consent'] = $ok ? array( 'ok', 'Toestemmingslog-tabel', 'In orde.', '' ) : array( 'fout', 'Toestemmingslog-tabel', 'De tabel voor het toestemmingslog ontbreekt.', 'consent' );
	}
	/* e-mail */
	$c['email'] = is_email( zeplanix_opt( 'email' ) ) ? array( 'ok', 'E-mail voor aanvragen', zeplanix_opt( 'email' ), '' ) : array( 'fout', 'E-mail voor aanvragen', 'Geen geldig e-mailadres: proefritaanvragen komen nergens aan. Vul het in bij Instellingen › Bedrijf & contact.', 'naar_instellingen' );
	/* contact */
	$c['contact'] = ( zeplanix_opt( 'telefoon' ) || zeplanix_opt( 'whatsapp' ) ) ? array( 'ok', 'Telefoon of WhatsApp', 'In orde.', '' ) : array( 'warn', 'Telefoon of WhatsApp', 'Geen telefoon en geen WhatsApp-nummer: de knoppen Bellen en WhatsApp werken niet.', 'naar_instellingen' );
	/* voertuigen zonder foto of prijs */
	$ids     = zeplanix_prime( get_posts( array( 'post_type' => ZEPLANIX_PT, 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids' ) ) ); // 2.2.24
	$nofoto  = 0;
	$noprijs = 0;
	foreach ( $ids as $id ) {
		if ( ! zeplanix_gallery_ids( $id ) ) {
			$nofoto++;
		}
		if ( 'verkocht' !== zeplanix_status( $id ) && ! (float) zeplanix_get( $id, 'prijs' ) && ( ! function_exists( 'zeplanix_for_sale' ) || zeplanix_for_sale( $id ) ) ) { // 1.42.0: huurwagens hebben geen verkoopprijs nodig
			$noprijs++;
		}
	}
	$c['fotos'] = $nofoto ? array( 'warn', 'Voertuigen zonder foto', $nofoto . ' gepubliceerde voertuig(en) zonder foto. Die zien er leeg uit in je aanbod.', 'lijst' ) : array( 'ok', 'Foto\'s', count( $ids ) . ' voertuigen, allemaal met foto.', '' );
	$c['prijs'] = $noprijs ? array( 'warn', 'Voertuigen zonder prijs', $noprijs . ' voertuig(en) te koop zonder prijs: ze tonen "Prijs op aanvraag".', 'lijst' ) : array( 'ok', 'Prijzen', 'Alle voertuigen te koop hebben een prijs.', '' );
	/* andere autoplugin */
	if ( defined( 'STM_LISTINGS_V' ) || class_exists( 'STM_Listings' ) || zeplanix_health_plugin_on( 'motors-car-dealership-classified-listings/stm_vehicles_listing.php' ) ) {
		$c['motors'] = array( 'warn', 'Motors staat nog aan', 'Gebruik je Zeplanix One al volledig? Zet Motors dan uit (Plugins). Twee autoplugins tegelijk maken je site trager en kunnen botsen.', '' );
	}
	/* uploads */
	$up = wp_upload_dir();
	$c['uploads'] = empty( $up['error'] ) && wp_is_writable( $up['basedir'] ) ? array( 'ok', 'Uploadmap', 'Beschrijfbaar.', '' ) : array( 'fout', 'Uploadmap', 'WordPress kan geen foto\'s opslaan in de uploadmap. Vraag je hostingbedrijf om de schrijfrechten te herstellen.', '' );
	/* cron */
	$c['cron'] = ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ? array( 'warn', 'Geplande taken', 'WP-Cron staat uit. Controleer dat je hosting een echte cronjob heeft, anders vertrekken maandrapport en automatische posts niet.', '' ) : array( 'ok', 'Geplande taken', 'In orde.', '' );
	return $c;
}

/** Bestaat een plugin en staat hij aan (zonder dat plugin.php al geladen moet zijn)? */
function zeplanix_health_plugin_on( $p ) {
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	return is_plugin_active( $p );
}

/** Herstel uitvoeren. Geeft een korte melding terug. */
function zeplanix_health_fix( $k ) {
	switch ( $k ) {
		case 'aanbod':
			$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => zeplanix_t( 'aanbod' ), 'post_content' => '[zeplanix_aanbod]' ) );
			if ( $id && ! is_wp_error( $id ) ) {
				$s               = get_option( 'zeplanix_settings', array() );
				$s['aanbod_url'] = get_permalink( $id );
				update_option( 'zeplanix_settings', $s );
				flush_rewrite_rules( false );
				return 'Aanbodpagina aangemaakt: ' . get_permalink( $id );
			}
			return 'Aanmaken mislukt.';
		case 'aanbod_url':
			$s               = get_option( 'zeplanix_settings', array() );
			$s['aanbod_url'] = get_permalink( zeplanix_health_aanbod_page() );
			update_option( 'zeplanix_settings', $s );
			return 'Link naar de aanbodpagina hersteld.';
		case 'flush':
			flush_rewrite_rules( false );
			return 'Links opnieuw geregistreerd.';
		case 'permalinks':
			update_option( 'permalink_structure', '/%postname%/' );
			flush_rewrite_rules( false );
			return 'Permalinks op "Berichtnaam" gezet.';
		case 'stats':
			if ( function_exists( 'zeplanix_stats_install' ) ) {
				return zeplanix_stats_install() ? 'Statistieken-tabel aangemaakt.' : 'Statistieken-tabel kon niet aangemaakt worden.';
			}
			return 'Niet mogelijk.';
		case 'consent':
			if ( function_exists( 'zeplanix_consent_install' ) ) {
				return zeplanix_consent_install() ? 'Toestemmingslog-tabel aangemaakt.' : 'Toestemmingslog-tabel kon niet aangemaakt worden.';
			}
			return 'Niet mogelijk.';
	}
	return '';
}

/** Alles herstellen wat automatisch kan. */
function zeplanix_health_fix_all() {
	$done = array();
	foreach ( zeplanix_health_checks() as $k => $c ) {
		if ( 'ok' !== $c[0] && in_array( $c[3], array( 'aanbod', 'aanbod_url', 'flush', 'permalinks', 'stats', 'consent' ), true ) ) {
			$done[] = zeplanix_health_fix( $c[3] );
		}
	}
	return $done ? implode( ' ', $done ) : 'Er was niets automatisch te herstellen.';
}

/* =========================================================
 * BEHEERPAGINA
 * ======================================================= */
add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=' . ZEPLANIX_PT, 'Gezondheidscheck', 'Gezondheidscheck', 'manage_options', 'zeplanix-health', 'zeplanix_health_page', 6 );
}, 30 );

add_action( 'admin_post_zeplanix_health', function () {
	check_admin_referer( 'zeplanix_health' ); // 2.2.27: eerst de nonce (stopt zelf bij een ongeldige), dan de rechten
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Geen toegang.' );
	}
	$do  = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
	$msg = '';
	if ( 'all' === $do ) {
		$msg = zeplanix_health_fix_all();
	} elseif ( 'backup' === $do ) {
		zeplanix_backup_maak( 'handmatig' );
		$msg = 'Back-up gemaakt.';
	} elseif ( 'terug' === $do ) {
		$msg = zeplanix_backup_terug( isset( $_GET['i'] ) ? absint( $_GET['i'] ) : -1 ) ? 'Instellingen teruggezet. Je huidige instellingen staan als back-up bovenaan.' : 'Terugzetten mislukt.';
	} elseif ( $do ) {
		$msg = zeplanix_health_fix( $do );
	}
	delete_transient( 'zeplanix_health_n' );
	zeplanix_flash_set( $msg );
	wp_safe_redirect( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT . '&page=zeplanix-health' ) );
	exit;
} );

/** Kort resultaat voor het dashboard: "Alles in orde" of het aantal punten. */
function zeplanix_health_summary() {
	$bad = 0;
	foreach ( zeplanix_health_checks() as $c ) {
		if ( 'ok' !== $c[0] ) {
			$bad++;
		}
	}
	return $bad;
}

function zeplanix_health_page() {
	$checks = zeplanix_health_checks();
	delete_transient( 'zeplanix_health_n' );
	$bad    = 0;
	$fix    = 0;
	foreach ( $checks as $c ) {
		$bad += 'ok' === $c[0] ? 0 : 1;
		$fix += ( 'ok' !== $c[0] && in_array( $c[3], array( 'aanbod', 'aanbod_url', 'flush', 'permalinks', 'stats', 'consent' ), true ) ) ? 1 : 0;
	}
	$url = function ( $do, $extra = array() ) {
		return wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'zeplanix_health', 'do' => $do ), $extra ), admin_url( 'admin-post.php' ) ), 'zeplanix_health' );
	};
	zeplanix_admin_inline_js( 'document.addEventListener("click",function(e){var a=e.target&&e.target.closest?e.target.closest("a[data-confirm]"):null;if(a&&!window.confirm(a.getAttribute("data-confirm"))){e.preventDefault();}});' ); // 2.2.7: bevestigen zonder inline handler
	$col = array( 'ok' => '#047857', 'warn' => '#b45309', 'fout' => '#b91c1c' );
	$ico = array( 'ok' => '✓', 'warn' => '!', 'fout' => '✕' );
	echo '<div class="wrap zeplanix-admin"><div class="vapp"><div class="vapp-head"><div><h1>Gezondheidscheck</h1><p>Wat er mis is met je voorraad of je website, en herstel in één klik.</p></div></div>';
	zeplanix_flash_render();
	echo '<div class="vapp-card" style="padding:22px 24px;margin:14px 0;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">';
	echo '<div><b style="font-size:20px;color:' . ( $bad ? '#b45309' : '#047857' ) . '">' . ( $bad ? esc_html( $bad . ' punt(en) om na te kijken' ) : 'Alles in orde' ) . '</b><br><span style="color:#6b7280">' . esc_html( count( $checks ) ) . ' controles</span></div>';
	if ( $fix ) {
		echo '<a class="button button-primary button-hero" href="' . esc_url( $url( 'all' ) ) . '">Herstel alles in één klik (' . (int) $fix . ')</a>';
	}
	echo '</div><div class="vapp-card" style="padding:4px 0">';
	foreach ( $checks as $k => $c ) {
		echo '<div style="display:flex;gap:14px;align-items:flex-start;padding:14px 22px;border-bottom:1px solid #eef0f3"><span style="flex:none;width:26px;height:26px;border-radius:50%;display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;background:' . esc_attr( $col[ $c[0] ] ) . '">' . esc_html( $ico[ $c[0] ] ) . '</span><div style="flex:1"><b>' . esc_html( $c[1] ) . '</b><br><span style="color:#4b5563">' . esc_html( $c[2] ) . '</span></div>';
		if ( 'ok' !== $c[0] && $c[3] ) {
			if ( 'naar_instellingen' === $c[3] ) {
				echo '<a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT . '&page=zeplanix-settings#sec-bedrijf' ) ) . '">Invullen</a>';
			} elseif ( 'lijst' === $c[3] ) {
				echo '<a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT ) ) . '">Naar voorraad</a>';
			} else {
				echo '<a class="button button-primary" href="' . esc_url( $url( $c[3] ) ) . '">Herstel</a>';
			}
		}
		echo '</div>';
	}
	echo '</div>';
	/* back-ups */
	$all = get_option( 'zeplanix_backups', array() );
	echo '<h2 style="margin-top:28px">Back-ups van je instellingen</h2><p style="color:#4b5563">Vóór elke update maakt de plugin automatisch een back-up van je instellingen, functies en teksten (niet van je voertuigen: die blijven altijd staan). De laatste 10 worden bewaard.</p>';
	echo '<p><a class="button" href="' . esc_url( $url( 'backup' ) ) . '">Nu een back-up maken</a></p><div class="vapp-card" style="padding:4px 0">';
	if ( ! $all ) {
		echo '<p style="padding:14px 22px;margin:0">Nog geen back-ups.</p>';
	}
	foreach ( (array) $all as $i => $b ) {
		echo '<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;padding:12px 22px;border-bottom:1px solid #eef0f3"><span><b>' . esc_html( $b['t'] ) . '</b> · versie ' . esc_html( $b['v'] ) . ( $b['r'] ? ' · ' . esc_html( $b['r'] ) : '' ) . '</span><a class="button" href="' . esc_url( $url( 'terug', array( 'i' => $i ) ) ) . '" data-confirm="Deze instellingen terugzetten? Je huidige instellingen worden eerst als back-up bewaard.">Terugzetten</a></div>';
	}
	echo '</div>';
	do_action( 'zeplanix_health_after' ); // Zeplanix One Pro: koppelingen testen en logboek
	echo '</div></div>';
}

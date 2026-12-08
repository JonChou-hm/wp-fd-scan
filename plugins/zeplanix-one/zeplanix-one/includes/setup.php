<?php
/**
 * Installatiewizard (1.42.0): korte stappen na het activeren.
 * 1 Taal · 2 Land · 3 Voertuigtypes · 4 Bedrijfsgegevens · 5 Import · 6 Pagina's · 7 Testen (2.1.0)
 * Elke stap bewaart meteen, zodat niets verloren gaat als de dealer halverwege stopt.
 * Altijd opnieuw te starten via Zeplanix › Installatiewizard.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** De stappen: sleutel => [ titel, korte uitleg ]. */
function zeplanix_setup_steps() {
	return array(
		1 => array( 'Taal', 'In welke taal toon je je voertuigen?' ),
		2 => array( 'Land', 'Valuta, eenheden en historiekrapport.' ),
		3 => array( 'Voertuigtypes', 'Wat verkoop of verhuur je?' ),
		4 => array( 'Bedrijfsgegevens', 'Hoe klanten je bereiken.' ),
		5 => array( 'Import', 'Breng je bestaande voorraad mee.' ),
		6 => array( "Pagina's", 'Je aanbod online zetten.' ),
		7 => array( 'Testen', 'Je showroom bekijken zoals een klant.' ),
	);
}

function zeplanix_setup_url( $step = 1, $args = array() ) {
	return zeplanix_view_url( add_query_arg( array_merge( array( 'post_type' => ZEPLANIX_PT, 'page' => 'zeplanix-setup', 'step' => (int) $step ), $args ), admin_url( 'edit.php' ) ) ); // 2.2.27: stap via een link met nonce
}

/** Is de wizard afgerond? */
function zeplanix_setup_done() {
	return (bool) get_option( 'zeplanix_setup_done' );
}

/** Instellingen samenvoegen en bewaren (via dezelfde controle als het instellingenscherm). */
function zeplanix_settings_merge( $values ) {
	$set = get_option( 'zeplanix_settings', array() );
	$set = is_array( $set ) ? $set : array();
	foreach ( (array) $values as $k => $v ) {
		$set[ $k ] = $v;
	}
	update_option( 'zeplanix_settings', $set );
}

/** Wat het land automatisch instelt (valuta, afstand, historiekrapport). */
function zeplanix_land_summary( $land ) {
	$f = function ( $o ) use ( $land ) {
		$o            = is_array( $o ) ? $o : array();
		$o['land']    = $land;
		$o['valuta']  = '';
		$o['afstand'] = '';
		$o['rapport'] = '';
		return $o;
	};
	add_filter( 'option_zeplanix_settings', $f, 99 );
	$cur = zeplanix_valuta();
	$out = array(
		'valuta'  => $cur . ' (' . zeplanix_valutas()[ $cur ][0] . ')',
		'afstand' => zeplanix_mi() ? 'Mijl (mi)' : 'Kilometer (km)',
		'rapport' => isset( zeplanix_rapporten()[ zeplanix_rapport() ] ) ? zeplanix_rapporten()[ zeplanix_rapport() ] : zeplanix_rapport(),
	);
	remove_filter( 'option_zeplanix_settings', $f, 99 );
	return $out;
}

/** Hoeveel voertuigen van Motors zijn nog niet overgenomen? (2.2.4: overgenomen voertuigen krijgen het berichttype van Zeplanix One) */
function zeplanix_setup_motors_count() {
	$q = new WP_Query(
		array(
			'post_type'      => zeplanix_motors_pt(),
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);
	return (int) $q->found_posts;
}

/** Pagina met [zeplanix_aanbod], of 0. */
function zeplanix_setup_aanbod_page() {
	$id = (int) url_to_postid( (string) zeplanix_opt( 'aanbod_url' ) );
	if ( $id && has_shortcode( (string) get_post_field( 'post_content', $id ), 'zeplanix_aanbod' ) && 'publish' === get_post_status( $id ) ) {
		return $id;
	}
	$q = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 's' => '[zeplanix_aanbod', 'numberposts' => 5, 'fields' => 'ids' ) );
	foreach ( $q as $pid ) {
		if ( has_shortcode( (string) get_post_field( 'post_content', $pid ), 'zeplanix_aanbod' ) ) {
			return (int) $pid;
		}
	}
	return 0;
}

/* Menu: Zeplanix › Installatiewizard. */
add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=' . ZEPLANIX_PT, 'Installatiewizard', 'Installatiewizard', 'manage_options', 'zeplanix-setup', 'zeplanix_setup_page', 7 );
}, 23 );

/* Bestaande installaties (al ingesteld vóór 1.42.0) krijgen de wizard niet opgedrongen. */
add_action( 'admin_init', function () {
	if ( get_option( 'zeplanix_setup_done' ) || get_option( 'zeplanix_setup_redirect' ) ) {
		return;
	}
	$set = get_option( 'zeplanix_settings', array() );
	if ( is_array( $set ) && '' !== trim( (string) ( isset( $set['bedrijfsnaam'] ) ? $set['bedrijfsnaam'] : '' ) ) ) {
		update_option( 'zeplanix_setup_done', time(), false );
	}
}, 5 );

/* Na het activeren één keer naar de wizard (niet bij bulk-activeren, niet via WP-CLI, niet als hij al klaar is). */
add_action( 'admin_init', function () {
	if ( ! get_option( 'zeplanix_setup_redirect' ) ) {
		return;
	}
	/* 2.2.23: nooit bij een formulier dat iets opslaat (admin-post.php, POST): de vlag blijft voor de volgende gewone pagina. */
	if ( 'admin-post.php' === ( isset( $GLOBALS['pagenow'] ) ? $GLOBALS['pagenow'] : '' ) || ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) ) {
		return;
	}
	delete_option( 'zeplanix_setup_redirect' );
	if ( wp_doing_ajax() || is_network_admin() || ! current_user_can( 'manage_options' ) || zeplanix_setup_done() ) {
		return;
	}
	wp_safe_redirect( zeplanix_setup_url( 1 ) );
	exit;
} );

/* Stap bewaren. */
add_action( 'admin_post_zeplanix_setup', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Geen toegang.', 403 );
	}
	check_admin_referer( 'zeplanix_setup' );
	$step = isset( $_POST['step'] ) ? max( 1, min( 7, absint( $_POST['step'] ) ) ) : 1;
	$go   = isset( $_POST['go'] ) ? sanitize_key( wp_unslash( $_POST['go'] ) ) : 'next';
	$in   = zeplanix_post_fields( array( 'aanbod_titel', 'adres', 'bedrijfsnaam', 'btw', 'email', 'land', 'maak_aanbod', 'permalinks', 'sjabloon', 'soorten', 'taal_basis', 'talen', 'telefoon', 'uren_dicht', 'uren_tot', 'uren_van', 'whatsapp' ), array(), 'zeplanix_setup' ); // elk veld wordt hieronder opgeschoond
	if ( 'back' === $go ) {
		wp_safe_redirect( zeplanix_setup_url( max( 1, $step - 1 ) ) );
		exit;
	}
	if ( 'skip' !== $go ) {
		switch ( $step ) {
			case 1:
				$all   = zeplanix_langs_all();
				$base  = isset( $in['taal_basis'] ) ? sanitize_key( $in['taal_basis'] ) : zeplanix_lang_base();
				$base  = isset( $all[ $base ] ) ? $base : 'nl';
				$talen = array( $base );
				if ( ! empty( $in['talen'] ) && is_array( $in['talen'] ) ) { // 2.1.5: meerdere talen ook zonder Pro
					foreach ( array_map( 'sanitize_key', $in['talen'] ) as $l ) {
						if ( isset( $all[ $l ] ) && ! in_array( $l, $talen, true ) ) {
							$talen[] = $l;
						}
					}
				}
				zeplanix_settings_merge( array( 'taal_basis' => $base, 'talen' => implode( ',', $talen ) ) );
				break;
			case 2:
				$land = isset( $in['land'] ) ? strtoupper( sanitize_key( $in['land'] ) ) : '';
				if ( isset( zeplanix_landen()[ $land ] ) ) {
					zeplanix_settings_merge( array( 'land' => $land, 'valuta' => '', 'afstand' => '', 'rapport' => '' ) );
				}
				break;
			case 3:
				$keys = array();
				foreach ( ( isset( $in['soorten'] ) && is_array( $in['soorten'] ) ? array_map( 'sanitize_key', $in['soorten'] ) : array() ) as $k ) {
					if ( isset( zeplanix_soorten()[ $k ] ) ) {
						$keys[] = $k;
					}
				}
				if ( ! $keys ) {
					zeplanix_flag_set( 'setup_fout', 'soorten' );
					wp_safe_redirect( zeplanix_setup_url( 3 ) );
					exit;
				}
				zeplanix_settings_merge( array( 'soorten' => implode( ',', $keys ) ) );
				break;
			case 4:
				$uren = array();
				for ( $d = 1; $d <= 7; $d++ ) {
					$van = isset( $in['uren_van'][ $d ] ) ? (string) $in['uren_van'][ $d ] : '';
					$tot = isset( $in['uren_tot'][ $d ] ) ? (string) $in['uren_tot'][ $d ] : '';
					if ( empty( $in['uren_dicht'][ $d ] ) && preg_match( '/^\d{2}:\d{2}$/', $van ) && preg_match( '/^\d{2}:\d{2}$/', $tot ) && $van < $tot ) {
						$uren[] = $d . '=' . $van . '-' . $tot;
					}
				}
				$raw   = isset( $in['email'] ) ? trim( sanitize_text_field( $in['email'] ) ) : '';
				$email = sanitize_email( $raw );
				if ( '' !== $raw && ( '' === $email || ! is_email( $email ) ) ) { // 2.2.6: controleer wat er ingevuld is; sanitize_email() maakt een ongeldig adres leeg
					zeplanix_flag_set( 'setup_fout', 'email' );
					wp_safe_redirect( zeplanix_setup_url( 4 ) );
					exit;
				}
				zeplanix_settings_merge(
					array(
						'bedrijfsnaam' => isset( $in['bedrijfsnaam'] ) ? sanitize_text_field( $in['bedrijfsnaam'] ) : '',
						'adres'        => isset( $in['adres'] ) ? sanitize_text_field( $in['adres'] ) : '',
						'telefoon'     => isset( $in['telefoon'] ) ? sanitize_text_field( $in['telefoon'] ) : '',
						'whatsapp'     => isset( $in['whatsapp'] ) ? sanitize_text_field( $in['whatsapp'] ) : '',
						'email'        => $email,
						'btw'          => isset( $in['btw'] ) ? sanitize_text_field( $in['btw'] ) : '',
						'uren'         => implode( "\n", $uren ),
					)
				);
				break;
			case 6:
				$page = zeplanix_setup_aanbod_page();
				if ( ! $page && ! empty( $in['maak_aanbod'] ) ) {
					$title = isset( $in['aanbod_titel'] ) && '' !== trim( (string) $in['aanbod_titel'] ) ? sanitize_text_field( $in['aanbod_titel'] ) : 'Aanbod';
					$page  = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => '<!-- wp:shortcode -->[zeplanix_aanbod]<!-- /wp:shortcode -->' ) );
					$page  = is_wp_error( $page ) ? 0 : (int) $page;
				}
				$vals = array();
				if ( $page ) {
					$vals['aanbod_url'] = get_permalink( $page );
				}
				if ( ! empty( $in['sjabloon'] ) ) {
					$vals['sjabloon'] = '1';
				}
				if ( $vals ) {
					zeplanix_settings_merge( $vals );
				}
				if ( ! empty( $in['permalinks'] ) && '' === (string) get_option( 'permalink_structure' ) ) {
					update_option( 'permalink_structure', '/%postname%/' );
				}
				zeplanix_register_post_type();
				flush_rewrite_rules();
				update_option( 'zeplanix_setup_done', time(), false );
				delete_user_meta( get_current_user_id(), 'zeplanix_setup_return' );
				if ( function_exists( 'zeplanix_backup_maak' ) ) {
					zeplanix_backup_maak( 'na de installatiewizard' );
				}
				wp_safe_redirect( zeplanix_setup_url( 7 ) ); // 2.1.0: eerst de showroom testen
				exit;
			case 7:
				if ( 'test' === $go ) {
					set_transient( 'zeplanix_setup_test_' . get_current_user_id(), zeplanix_showroom_test(), HOUR_IN_SECONDS );
					wp_safe_redirect( zeplanix_setup_url( 7, array( 'getest' => 1 ) ) . '#zxs-test' );
					exit;
				}
				if ( 'deltest' === $go ) {
					zeplanix_showroom_test_delete();
					wp_safe_redirect( zeplanix_setup_url( 7, array( 'getest' => 1 ) ) . '#zxs-test' );
					exit;
				}
				update_option( 'zeplanix_setup_done', time(), false );
				zeplanix_flag_set( 'setup_klaar' );
				wp_safe_redirect( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT . '&page=zeplanix-home' ) );
				exit;
		}
	} elseif ( 6 === $step || 7 === $step ) {
		update_option( 'zeplanix_setup_done', time(), false );
		delete_user_meta( get_current_user_id(), 'zeplanix_setup_return' );
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT . '&page=zeplanix-home' ) );
		exit;
	}
	wp_safe_redirect( zeplanix_setup_url( $step + 1 ) );
	exit;
} );

/* Importschermen: rustige knop terug naar de wizard zolang die loopt. */
add_action( 'admin_notices', function () {
	$s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $s || ! get_user_meta( get_current_user_id(), 'zeplanix_setup_return', true ) ) {
		return;
	}
	if ( ! preg_match( '/_page_zeplanix-(import|csv-import|migration)$/', (string) $s->id ) ) {
		return;
	}
	echo '<div class="notice notice-info"><p><strong>Installatiewizard</strong> · Klaar met importeren? <a class="button button-primary" style="margin-left:8px" href="' . esc_url( zeplanix_setup_url( 6 ) ) . '">Verder naar de laatste stap</a></p></div>';
} );

/* Start: melding na afronden, of een uitnodiging zolang de wizard niet gedaan is. */
add_action( 'admin_notices', function () {
	$s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $s || false === strpos( (string) $s->id, '_page_zeplanix-home' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( '' !== zeplanix_flag_take( 'setup_klaar' ) ) {
		$p = zeplanix_setup_aanbod_page();
		echo '<div class="notice notice-success"><p><strong>Je website is ingesteld.</strong> ' . ( $p ? '<a href="' . esc_url( get_permalink( $p ) ) . '" target="_blank" rel="noopener">Bekijk je aanbod ↗</a> · ' : '' ) . '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT . '&page=zeplanix-wizard' ) ) . '">Voeg je eerste voertuig toe</a></p></div>';
	} elseif ( ! zeplanix_setup_done() ) {
		echo '<div class="notice notice-info"><p><strong>Zet je website in zeven korte stappen klaar.</strong> <a class="button button-primary" style="margin-left:8px" href="' . esc_url( zeplanix_setup_url( 1 ) ) . '">Installatiewizard starten</a></p></div>';
	}
} );


function zeplanix_setup_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$steps = zeplanix_setup_steps();
	$step  = max( 1, min( 7, absint( (string) zeplanix_get_arg( 'step' ) ) ) );
	$fout  = sanitize_key( zeplanix_flag_take( 'setup_fout' ) );
	if ( 5 === $step ) {
		update_user_meta( get_current_user_id(), 'zeplanix_setup_return', 1 );
	}
	?>
	<div class="wrap zxs">
		<div class="zxs-top"><h1><?php echo esc_html( zeplanix_brand() ); ?> · Installatiewizard</h1><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT . '&page=zeplanix-home' ) ); ?>">Later afmaken ✕</a></div>
		<ol class="zxs-steps">
			<?php foreach ( $steps as $n => $st ) : ?>
				<li class="<?php echo $n < $step ? 'is-done' : ( $n === $step ? 'is-cur' : '' ); ?>"<?php echo $n === $step ? ' aria-current="step"' : ''; ?>><a href="<?php echo esc_url( zeplanix_setup_url( $n ) ); ?>"><?php echo esc_html( $n . '. ' . $st[0] ); ?></a></li>
			<?php endforeach; ?>
		</ol>
		<form class="zxs-card" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="zeplanix_setup"><input type="hidden" name="step" value="<?php echo (int) $step; ?>">
			<?php wp_nonce_field( 'zeplanix_setup' ); ?>
			<?php
			if ( 'soorten' === $fout ) {
				echo '<p class="zxs-err" role="alert">Kies minstens één soort voertuig.</p>';
			} elseif ( 'email' === $fout ) {
				echo '<p class="zxs-err" role="alert">Dat e-mailadres klopt niet. Controleer het even.</p>';
			}
			zeplanix_setup_step_html( $step );
			?>
			<div class="zxs-actions">
				<?php if ( $step > 1 ) : ?><button class="zxs-btn" type="submit" name="go" value="back" formnovalidate>Terug</button><?php endif; ?>
				<?php if ( 5 === $step || 6 === $step ) : ?><button class="zxs-btn is-link" type="submit" name="go" value="skip" formnovalidate><?php echo 6 === $step ? 'Overslaan en afsluiten' : 'Overslaan'; ?></button><?php endif; ?>
				<button class="zxs-btn is-primary" type="submit" name="go" value="next"><?php echo 7 === $step ? 'Afronden' : ( 5 === $step ? 'Verder' : 'Volgende' ); ?></button>
			</div>
		</form>
	</div>
	<?php
}

/** Inhoud van één stap. */
function zeplanix_setup_step_html( $step ) {
	switch ( $step ) {
		case 1:
			$base = zeplanix_lang_base();
			$on   = zeplanix_langs_on();
			echo '<h2>In welke taal toon je je voertuigen?</h2><p class="zxs-lead">Kies de hoofdtaal van je website. Bezoekers zien je aanbod, de voertuigpagina\'s en de knoppen in deze taal.</p>';
			echo '<div class="zxs-grid" role="radiogroup" aria-label="Hoofdtaal">';
			foreach ( zeplanix_langs_all() as $code => $name ) {
				echo '<label class="zxs-opt"' . ( 'ar' === $code ? ' dir="rtl"' : '' ) . '><input type="radio" name="taal_basis" value="' . esc_attr( $code ) . '"' . checked( $base, $code, false ) . '><b>' . esc_html( $name ) . '</b><i class="zxs-check" aria-hidden="true"></i></label>';
			}
			echo '</div>';
			if ( zeplanix_is_pro() && has_action( 'zeplanix_setup_talen_extra' ) ) {
				do_action( 'zeplanix_setup_talen_extra', $on, $base ); // Zeplanix One Pro: alle 17 talen
			} else {
				echo wp_kses( '<p class="zxs-h3">Extra talen <span style="font-weight:400;color:#6b7380">· bezoekers kiezen zelf met een taalknop</span></p><div class="zxs-grid">' . zeplanix_talen_vakjes( $on, $base, 'zxs-opt' ) . '</div><p class="zxs-note">Titels en beschrijvingen vertaal je per voertuig in de assistent.</p>', zeplanix_kses_html() );
			}
			break;

		case 2:
			$land = strtoupper( (string) zeplanix_opt( 'land' ) );
			$map  = array();
			foreach ( zeplanix_landen() as $code => $unused ) {
				$map[ $code ] = zeplanix_land_summary( $code );
			}
			$cur = isset( $map[ $land ] ) ? $map[ $land ] : reset( $map );
			echo '<h2>Waar is je zaak gevestigd?</h2><p class="zxs-lead">Het land bepaalt de valuta, kilometer of mijl en het historiekrapport dat bij elk voertuig hoort. Je kan dit later nog aanpassen bij Instellingen.</p>';
			echo '<label class="zxs-f" style="max-width:420px"><span>Land</span><select name="land" id="zxs-land">';
			foreach ( zeplanix_landen() as $code => $name ) {
				echo '<option value="' . esc_attr( $code ) . '"' . selected( $land, $code, false ) . '>' . esc_html( $name ) . '</option>';
			}
			echo '</select></label>';
			echo '<div class="zxs-sum" aria-live="polite"><div><small>Valuta</small><b data-k="valuta">' . esc_html( $cur['valuta'] ) . '</b></div><div><small>Afstand</small><b data-k="afstand">' . esc_html( $cur['afstand'] ) . '</b></div><div><small>Historiekrapport</small><b data-k="rapport">' . esc_html( $cur['rapport'] ) . '</b></div></div>';
			zeplanix_admin_inline_js( '(function(){var M=' . wp_json_encode( $map ) . ',s=document.getElementById("zxs-land");s.addEventListener("change",function(){var d=M[s.value]||{};document.querySelectorAll(".zxs-sum [data-k]").forEach(function(b){b.textContent=d[b.dataset.k]||"–";});});})();' );
			break;

		case 3:
			$raw = (string) zeplanix_opt( 'soorten' );
			$on  = array_filter( explode( ',', $raw ) );
			if ( ! $on ) {
				$on = array( 'auto' );
			}
			echo '<h2>Welke voertuigen bied je aan?</h2><p class="zxs-lead">Kies alles wat je verkoopt of verhuurt. De plugin toont dan alleen de velden en filters die daarbij horen, zoals draaiuren voor boten en machines.</p><div class="zxs-grid" style="grid-template-columns:repeat(auto-fill,minmax(200px,1fr))">';
			foreach ( zeplanix_soorten() as $k => $d ) {
				$unit = 'uren' === $d[6] ? 'met draaiuren' : ( 'km' === $d[6] ? 'met kilometerstand' : 'zonder teller' );
				echo '<label class="zxs-opt"><input type="checkbox" name="soorten[]" value="' . esc_attr( $k ) . '"' . checked( in_array( $k, $on, true ), true, false ) . '><span><b>' . esc_html( $d[0] ) . '</b><small>' . esc_html( $unit ) . '</small></span><i class="zxs-check" aria-hidden="true"></i></label>';
			}
			echo '</div>';
			break;

		case 4:
			$uren = array();
			foreach ( preg_split( '/\r\n|\r|\n/', (string) zeplanix_opt( 'uren' ) ) as $line ) {
				if ( preg_match( '/^\s*([1-7])\s*=\s*(\d{2}:\d{2})\s*-\s*(\d{2}:\d{2})/', $line, $m ) ) {
					$uren[ (int) $m[1] ] = array( $m[2], $m[3] );
				}
			}
			$dagen = array( 1 => 'Maandag', 2 => 'Dinsdag', 3 => 'Woensdag', 4 => 'Donderdag', 5 => 'Vrijdag', 6 => 'Zaterdag', 7 => 'Zondag' );
			$fld   = function ( $k, $label, $type = 'text', $ph = '', $extra = '', $wide = false, $opt = false ) {
				$val = (string) zeplanix_opt( $k );
				if ( '' === $val && 'bedrijfsnaam' === $k ) {
					$val = (string) get_bloginfo( 'name' );
				}
				echo wp_kses( '<label class="zxs-f' . ( $wide ? ' is-wide' : '' ) . '"><span>' . esc_html( $label ) . ( $opt ? ' <em>(optioneel)</em>' : '' ) . '</span><input type="' . esc_attr( $type ) . '" name="' . esc_attr( $k ) . '" value="' . esc_attr( $val ) . '" placeholder="' . esc_attr( $ph ) . '" ' . $extra . '></label>', zeplanix_kses_html() );
			};
			echo '<h2>Hoe bereiken klanten je?</h2><p class="zxs-lead">Deze gegevens verschijnen op je voertuigpagina\'s, in brochures en in WhatsApp-berichten.</p><div class="zxs-fields">';
			$fld( 'bedrijfsnaam', 'Naam van je zaak', 'text', get_bloginfo( 'name' ), 'autocomplete="organization" required', true );
			$fld( 'adres', 'Adres', 'text', zeplanix_setup_example( 'adres' ), 'autocomplete="street-address"', true );
			$fld( 'telefoon', 'Telefoon', 'tel', '+' . zeplanix_landcode() . ' …', 'autocomplete="tel"' );
			$fld( 'whatsapp', 'WhatsApp', 'tel', '+' . zeplanix_landcode() . ' …', '', false, true );
			$fld( 'email', 'E-mail voor aanvragen', 'email', get_option( 'admin_email' ), 'autocomplete="email"' );
			$fld( 'btw', 'Btw-nummer', 'text', zeplanix_setup_example( 'btw' ), '', false, true );
			echo '</div><p class="zxs-h3">Openingsuren <span style="font-weight:400;color:#6b7380">· ook de uren waarop klanten een proefrit kunnen kiezen</span></p><div class="zxs-hours">';
			foreach ( $dagen as $d => $naam ) {
				$open = isset( $uren[ $d ] );
				echo '<b>' . esc_html( $naam ) . '</b><input type="time" name="uren_van[' . (int) $d . ']" value="' . esc_attr( $open ? $uren[ $d ][0] : '09:00' ) . '" aria-label="' . esc_attr( $naam . ' van' ) . '"><input type="time" name="uren_tot[' . (int) $d . ']" value="' . esc_attr( $open ? $uren[ $d ][1] : '17:00' ) . '" aria-label="' . esc_attr( $naam . ' tot' ) . '"><label class="dicht"><input type="checkbox" name="uren_dicht[' . (int) $d . ']" value="1"' . checked( ! $open, true, false ) . '> Gesloten</label>';
			}
			echo '</div>';
			break;

		case 5:
			$motors = zeplanix_setup_motors_count();
			echo '<h2>Breng je bestaande voorraad mee</h2><p class="zxs-lead">Je bestaande gegevens blijven onaangeroerd: de plugin kopieert alleen. Je kan deze stap ook overslaan en later importeren via Zeplanix › Importeren.</p><div class="zxs-imp">';
			if ( $motors ) {
				echo '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT . '&page=zeplanix-import' ) ) . '"><b>Overnemen uit Motors</b><span>' . esc_html( sprintf( 1 === $motors ? 'We vonden %d voertuig dat nog niet overgenomen is, met foto\'s, prijzen en gegevens.' : 'We vonden %d voertuigen die nog niet overgenomen zijn, met foto\'s, prijzen en gegevens.', $motors ) ) . '</span><i>Bekijk en neem over →</i></a>';
			}
			/* 1.44.0: andere ondersteunde plugins op deze website (Auto Listings, Inventory Presser) */
			if ( function_exists( 'zeplanix_mig_plugin_counts' ) && function_exists( 'zeplanix_migration_page' ) ) {
				foreach ( zeplanix_mig_plugin_counts() as $k => $n ) {
					if ( $n ) {
						echo '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT . '&page=zeplanix-migration' ) ) . '"><b>Overnemen uit <bdi>' . esc_html( zeplanix_mig_plugin_sources()[ $k ][0] ) . '</bdi></b><span>' . esc_html( sprintf( 1 === $n ? 'We vonden %d voertuig in deze plugin. Je ziet eerst een voorbeeld.' : 'We vonden %d voertuigen in deze plugin. Je ziet eerst een voorbeeld.', $n ) ) . '</span><i>Migration Studio openen →</i></a>';
					}
				}
			}
			echo '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT . '&page=' . ( function_exists( 'zeplanix_migration_page' ) ? 'zeplanix-migration' : 'zeplanix-csv-import' ) ) ) . '"><b>Uit een bestand</b><span>CSV' . ( in_array( 'xml', zeplanix_mig_limits()['formats'], true ) ? ', XML of JSON' : '' ) . ' uit Excel of je huidige voorraadsysteem. Je ziet eerst een voorbeeld; er wordt niets overschreven zonder jouw keuze.</span><i>Bestand kiezen →</i></a>';
			echo '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT . '&page=zeplanix-wizard' ) ) . '"><b>Zelf een voertuig toevoegen</b><span>De assistent leidt je stap voor stap, met merken, modellen en foto\'s.</span><i>Assistent openen →</i></a>';
			echo '</div>';
			if ( ! zeplanix_mod( 'import_csv' ) && ! function_exists( 'zeplanix_migration_page' ) ) {
				$o = get_option( 'zeplanix_modules', array() );
				$o = is_array( $o ) ? $o : array();
				$o['import_csv'] = '1'; // de dealer kiest hier zelf voor importeren
				update_option( 'zeplanix_modules', $o );
			}
			break;

		case 6:
			$page  = zeplanix_setup_aanbod_page();
			$plain = '' === (string) get_option( 'permalink_structure' );
			echo '<h2>Zet je aanbod online</h2><p class="zxs-lead">De wizard maakt je aanbodpagina en stelt de webadressen van je voertuigen in. Daarna ben je klaar.</p><div style="display:grid;gap:8px">';
			if ( $page ) {
				echo '<div class="zxs-opt" style="cursor:default"><span><b><span>Aanbodpagina gevonden:</span> ' . esc_html( get_the_title( $page ) ) . '</b><small>' . esc_html( get_permalink( $page ) ) . '</small></span></div>';
			} else {
				echo '<label class="zxs-opt"><input type="checkbox" name="maak_aanbod" value="1" checked><span><b>Aanbodpagina maken</b><small>Een nieuwe pagina met je voorraad, filters en zoekbalk.</small></span><i class="zxs-check" aria-hidden="true"></i></label>';
				echo '<label class="zxs-f" style="max-width:420px;margin:6px 0 8px"><span>Titel van de pagina</span><input type="text" name="aanbod_titel" value="Aanbod"></label>';
			}
			echo '<label class="zxs-opt"><input type="checkbox" name="sjabloon" value="1"' . checked( true, true, false ) . '><span><b>Eigen voertuigpagina gebruiken</b><small>Elke wagen krijgt de pagina van ' . esc_html( zeplanix_brand() ) . ' in plaats van het sjabloon van je thema.</small></span><i class="zxs-check" aria-hidden="true"></i></label>';
			if ( $plain ) {
				echo '<label class="zxs-opt"><input type="checkbox" name="permalinks" value="1" checked><span><b>Mooie webadressen aanzetten</b><small>Bv. /listings/bmw-m3/ in plaats van ?p=123. Nodig voor Google en om te delen.</small></span><i class="zxs-check" aria-hidden="true"></i></label>';
			}
			echo '</div><p class="zxs-note">Op je homepage kan je later blokken plaatsen: <code>[zeplanix_hero]</code> voor een grote foto met zoekbalk en <code>[zeplanix_recent aantal="3"]</code> voor je nieuwste voertuigen.</p>';
			break;

		case 7:
			zeplanix_showroom_test_html(); // 2.1.0
			break;
	}
}

/** Voorbeeldwaarden in de wizard volgens het gekozen land. */
function zeplanix_setup_example( $k ) {
	$l = strtoupper( (string) zeplanix_opt( 'land' ) );
	$x = array(
		'BE' => array( 'Straat 1, 8000 Brugge', 'BE 0123.456.789' ),
		'NL' => array( 'Straat 1, 1011 AB Amsterdam', 'NL123456789B01' ),
		'FR' => array( '1 rue de la Paix, 75002 Paris', 'FR 12 345678901' ),
		'DE' => array( 'Musterstraße 1, 10115 Berlin', 'DE123456789' ),
		'ES' => array( 'Calle Mayor 1, 28013 Madrid', 'ESB12345678' ),
		'GB' => array( '1 High Street, London SW1A 1AA', 'GB123456789' ),
		'US' => array( '1 Main Street, Springfield, IL 62701', 'EIN 12-3456789' ),
	);
	$r = isset( $x[ $l ] ) ? $x[ $l ] : array( '', '' );
	return 'btw' === $k ? $r[1] : $r[0];
}

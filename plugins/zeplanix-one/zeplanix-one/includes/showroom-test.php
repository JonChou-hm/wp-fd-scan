<?php
/**
 * 2.1.0 – Showroom testen (laatste stap van de installatiewizard, ook later via Start).
 *
 * De test opent de openbare aanbodpagina en één voertuigpagina zoals een bezoeker (zonder login), zoekt het
 * aanbod en het proefritformulier, en verstuurt een duidelijk gemarkeerde testaanvraag langs dezelfde weg als
 * het formulier op de website. Het resultaat toont apart:
 *   - of de aanvraag bewaard is (bij Aanvragen, met het label Test);
 *   - of WordPress de verzending van de mail gemeld heeft. Dat zegt niet of de mail aankomt.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Voertuig om mee te testen: het nieuwste gepubliceerde voertuig dat te koop staat. */
function zeplanix_showroom_test_car() {
	$ids = get_posts( array( 'post_type' => ZEPLANIX_PT, 'post_status' => 'publish', 'numberposts' => 20, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'DESC' ) );
	foreach ( $ids as $id ) {
		if ( 'verhuur' !== (string) get_post_meta( $id, '_zeplanix_modus', true ) ) {
			return (int) $id;
		}
	}
	return 0;
}

/**
 * Een openbare pagina ophalen zoals een bezoeker.
 *
 * @return array ok (bool), code (int), error (string), body (string)
 */
function zeplanix_showroom_fetch( $url ) {
	$res = wp_remote_get(
		add_query_arg( 'zeplanix_test', (string) time(), $url ), // langs de cache heen
		array(
			'timeout'     => 15,
			'redirection' => 3,
			'headers'     => array( 'Cache-Control' => 'no-cache' ),
			'user-agent'  => 'Mozilla/5.0 (compatible; ZeplanixShowroomTest/' . ZEPLANIX_VERSION . ')',
		)
	);
	if ( is_wp_error( $res ) ) {
		return array( 'ok' => false, 'code' => 0, 'error' => $res->get_error_message(), 'body' => '' );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	return array( 'ok' => 200 === $code, 'code' => $code, 'error' => '', 'body' => (string) wp_remote_retrieve_body( $res ) );
}

/** De test uitvoeren. Geeft het resultaat terug (wordt een uur bewaard voor de wizard). */
function zeplanix_showroom_test() {
	$out  = array( 'time' => time(), 'checks' => array(), 'rid' => 0 );
	$page = function_exists( 'zeplanix_setup_aanbod_page' ) ? zeplanix_setup_aanbod_page() : 0;
	$car  = zeplanix_showroom_test_car();
	$add  = function ( $key, $state, $label, $detail = '' ) use ( &$out ) {
		$out['checks'][] = array( 'key' => $key, 'state' => $state, 'label' => $label, 'detail' => $detail );
	};

	/* 1. aanbodpagina */
	if ( ! $page ) {
		$add( 'aanbod', 'fout', 'Er is nog geen aanbodpagina', 'Ga terug naar stap 6 en laat de wizard je aanbodpagina maken.' );
	} else {
		$r = zeplanix_showroom_fetch( get_permalink( $page ) );
		if ( $r['ok'] ) {
			$add( 'aanbod', 'ok', 'Aanbodpagina opent voor bezoekers' );
			$has = false !== strpos( $r['body'], 'data-zeplanix-inv' );
			$add( 'aanbod_lijst', $has ? 'ok' : 'fout', $has ? 'Je aanbod staat op de pagina' : 'Je aanbod staat niet op de pagina', $has ? '' : 'Controleer of de pagina de shortcode [zeplanix_aanbod] bevat.' );
		} elseif ( $r['code'] ) {
			$add( 'aanbod', 'fout', 'Aanbodpagina geeft een fout', 'HTTP ' . $r['code'] );
		} else {
			$add( 'aanbod', 'let', 'Je server kon de aanbodpagina niet zelf openen', 'Open ze zelf met de knop hierboven.' . ( '' !== $r['error'] ? ' · ' . $r['error'] : '' ) );
		}
	}

	/* 2. voertuigpagina en proefritformulier */
	if ( ! $car ) {
		$add( 'wagen', 'fout', 'Er staat nog geen voertuig online', 'Voeg eerst een voertuig toe of importeer je voorraad.' );
	} else {
		$r = zeplanix_showroom_fetch( get_permalink( $car ) );
		if ( $r['ok'] ) {
			$add( 'wagen', 'ok', 'Voertuigpagina opent voor bezoekers' );
			$form = false !== strpos( $r['body'], 'value="zeplanix_proefrit"' );
			$add( 'formulier', $form ? 'ok' : 'let', $form ? 'Het proefritformulier staat op de voertuigpagina' : 'Geen proefritformulier gevonden op de voertuigpagina', $form ? '' : 'Staat "Eigen voertuigpagina gebruiken" aan (stap 6)? Met het sjabloon van je thema toont de pagina het formulier niet.' );
		} elseif ( $r['code'] ) {
			$add( 'wagen', 'fout', 'Voertuigpagina geeft een fout', 'HTTP ' . $r['code'] . ( 404 === $r['code'] ? ' · Zet bij stap 6 de mooie webadressen aan, of sla de permalinks één keer opnieuw op.' : '' ) );
		} else {
			$add( 'wagen', 'let', 'Je server kon de voertuigpagina niet zelf openen', 'Open ze zelf met de knop hierboven.' . ( '' !== $r['error'] ? ' · ' . $r['error'] : '' ) );
		}

		/* 3. testaanvraag langs dezelfde weg als het formulier */
		$day = ( new DateTimeImmutable( 'tomorrow', wp_timezone() ) )->format( 'Y-m-d' );
		$res = zeplanix_testdrive_save(
			array(
				'naam'    => 'Testklant Zeplanix',
				'tel'     => '+32 470 00 00 00',
				'mail'    => '',
				'dag'     => $day,
				'uur'     => '10:00',
				'bericht' => 'Testaanvraag van de installatiewizard.',
				'inruil'  => false,
			),
			$car,
			true
		);
		$out['rid'] = (int) $res['rid'];
		$add( 'opgeslagen', $res['rid'] ? 'ok' : 'fout', $res['rid'] ? 'Testaanvraag opgeslagen bij Aanvragen' : 'De testaanvraag kon niet opgeslagen worden' );
		if ( $res['mail'] ) {
			$add( 'mail', 'ok', 'WordPress meldt dat de mail verstuurd is', $res['to'] );
		} else {
			$add( 'mail', 'fout', 'WordPress kon de mail niet versturen', trim( $res['to'] . ( '' !== $res['mail_error'] ? ' · ' . $res['mail_error'] : '' ) ) );
		}
	}
	return $out;
}

/**
 * 2.2.27: de testaanvragen van de wizard: de 50 nieuwste aanvragen, gefilterd op het testvlag (geen meta-query nodig;
 * de test maakt de aanvraag enkele ogenblikken eerder aan).
 */
function zeplanix_showroom_test_ids() {
	$ids = get_posts( array( 'post_type' => 'zeplanix_aanvraag', 'post_status' => 'any', 'numberposts' => 50, 'orderby' => 'ID', 'order' => 'DESC', 'fields' => 'ids' ) );
	update_meta_cache( 'post', $ids );
	return array_values( array_filter( $ids, function ( $id ) {
		return '1' === (string) get_post_meta( $id, '_zeplanix_r_test', true );
	} ) );
}

/** Testaanvragen van de wizard verwijderen. */
function zeplanix_showroom_test_delete() {
	$n = 0;
	foreach ( zeplanix_showroom_test_ids() as $id ) {
		if ( current_user_can( 'delete_post', $id ) && wp_delete_post( $id, true ) ) {
			$n++;
		}
	}
	$r = get_transient( 'zeplanix_setup_test_' . get_current_user_id() );
	if ( is_array( $r ) ) {
		$r['rid']     = 0;
		$r['deleted'] = $n;
		set_transient( 'zeplanix_setup_test_' . get_current_user_id(), $r, HOUR_IN_SECONDS );
	}
	return $n;
}

/** Aantal testaanvragen dat nog bestaat. */
function zeplanix_showroom_test_count() {
	return count( zeplanix_showroom_test_ids() );
}

/** Inhoud van stap 7. */
function zeplanix_showroom_test_html() {
	$page = function_exists( 'zeplanix_setup_aanbod_page' ) ? zeplanix_setup_aanbod_page() : 0;
	$car  = zeplanix_showroom_test_car();
	$res  = get_transient( 'zeplanix_setup_test_' . get_current_user_id() );
	$to   = zeplanix_opt( 'email' );
	$to   = is_email( $to ) ? $to : get_option( 'admin_email' );
	echo '<h2>Test je showroom zoals een klant</h2><p class="zxs-lead">Open je aanbod en een voertuigpagina, en stuur een testaanvraag. Zo weet je dat klanten je vinden en dat hun aanvraag bij jou aankomt.</p>';
	echo '<div class="zxs-imp">';
	if ( $page ) {
		echo '<a href="' . esc_url( get_permalink( $page ) ) . '" target="_blank" rel="noopener"><b>Aanbodpagina openen</b><span>' . esc_html( get_the_title( $page ) ) . '</span><i>Openen ↗</i></a>';
	} else {
		echo '<a href="' . esc_url( zeplanix_setup_url( 6 ) ) . '"><b>Nog geen aanbodpagina</b><span>De wizard maakt ze bij stap 6.</span><i>Naar stap 6 →</i></a>';
	}
	if ( $car ) {
		echo '<a href="' . esc_url( get_permalink( $car ) ) . '" target="_blank" rel="noopener"><b>Voertuigpagina openen</b><span>' . esc_html( get_the_title( $car ) ) . '</span><i>Openen ↗</i></a>';
	} else {
		echo '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT . '&page=zeplanix-wizard' ) ) . '"><b>Nog geen voertuig online</b><span>Voeg een voertuig toe of importeer je voorraad.</span><i>Voertuig toevoegen →</i></a>';
	}
	echo '</div>';
	echo '<div class="zxs-test" id="zxs-test"><p class="zxs-h3">Automatische test</p><p class="zxs-muted">De test opent beide pagina\'s zoals een bezoeker en stuurt een testaanvraag naar dit adres: <b>' . esc_html( $to ) . '</b></p><p class="zxs-muted">De testaanvraag heet "TEST". Je kan ze daarna verwijderen.</p>';
	echo '<button class="zxs-btn is-dark" type="submit" name="go" value="test" formnovalidate>' . ( is_array( $res ) ? 'Opnieuw testen' : 'Showroom testen' ) . '</button>';
	if ( is_array( $res ) && ! empty( $res['checks'] ) ) {
		$icon = array( 'ok' => '✓', 'fout' => '✕', 'let' => '!' );
		echo '<ul class="zxs-res" aria-live="polite">';
		foreach ( $res['checks'] as $c ) {
			echo '<li class="is-' . esc_attr( $c['state'] ) . '"><i aria-hidden="true">' . esc_html( $icon[ $c['state'] ] ?? '•' ) . '</i><div><b>' . esc_html( $c['label'] ) . '</b>' . ( '' !== $c['detail'] ? '<small>' . esc_html( $c['detail'] ) . '</small>' : '' );
			if ( 'opgeslagen' === $c['key'] && ! empty( $res['rid'] ) && get_post( (int) $res['rid'] ) ) {
				echo '<small><a href="' . esc_url( (string) get_edit_post_link( (int) $res['rid'], 'raw' ) ) . '" target="_blank" rel="noopener">Testaanvraag bekijken ↗</a></small>';
			}
			echo '</div></li>';
		}
		echo '</ul>';
		$mail_ok = false;
		foreach ( $res['checks'] as $c ) {
			$mail_ok = $mail_ok || ( 'mail' === $c['key'] && 'ok' === $c['state'] );
		}
		echo '<p class="zxs-note' . ( $mail_ok ? '' : ' is-warn' ) . '">' . esc_html( $mail_ok ? 'Dat WordPress de mail verstuurde, betekent niet dat ze aankwam. Kijk in je inbox, ook bij spam. Komt ze niet aan, gebruik dan een SMTP-plugin of vraag het na bij je webhost.' : 'Zonder werkende mail mis je aanvragen. Gebruik een SMTP-plugin of vraag je webhost om de mail van WordPress in orde te brengen. De aanvragen zelf blijven altijd bewaard bij Aanvragen.' ) . '</p>';
		if ( ! empty( $res['deleted'] ) ) {
			echo '<p class="zxs-note">' . esc_html( sprintf( 1 === (int) $res['deleted'] ? '%d testaanvraag verwijderd.' : '%d testaanvragen verwijderd.', (int) $res['deleted'] ) ) . '</p>';
		}
	}
	if ( zeplanix_showroom_test_count() ) {
		echo '<p style="margin:12px 0 0"><button class="zxs-btn" type="submit" name="go" value="deltest" formnovalidate>Testaanvraag verwijderen</button></p>';
	}
	echo '</div>';
}

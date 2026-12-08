<?php
/**
 * Zeplanix One statistieken: eigen, anonieme bezoekersstatistieken.
 * Geen cookies, geen IP-adressen bewaard. Een bezoeker wordt per dag herkend via een
 * hash met een geheime sleutel die elke dag vervangt (zoals Plausible/Fathom), zodat
 * niemand achteraf te herleiden is.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ZEPLANIX_STATS_DB', '3' ); // 2.2.30: eenmalig opnieuw controleren, ook op sites waar een eerdere versie de tabel als klaar markeerde zonder dat ze bestond

function zeplanix_stats_table() {
	global $wpdb;
	return $wpdb->prefix . 'zeplanix_stats';
}

/**
 * Tabel voor statistieken aanmaken of bijwerken.
 *
 * @return bool true als de tabel bestaat.
 */
function zeplanix_stats_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$t = zeplanix_stats_table();
	$c = $wpdb->get_charset_collate();
	dbDelta(
		"CREATE TABLE $t (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		day date NOT NULL,
		type varchar(20) NOT NULL,
		ref varchar(190) NOT NULL DEFAULT '',
		vhash char(16) NOT NULL DEFAULT '',
		source varchar(60) NOT NULL DEFAULT '',
		device varchar(10) NOT NULL DEFAULT '',
		PRIMARY KEY  (id),
		KEY day_type (day,type),
		KEY day_hash (day,vhash)
		) $c;"
	);
	/* 2.2.30: versie pas opslaan als de tabel echt bestaat; anders probeert de volgende beheerpagina het opnieuw. */
	$ok = zeplanix_table_exists( $t );
	zeplanix_table_status( 'stats', $ok, $wpdb->last_error );
	if ( $ok ) {
		update_option( 'zeplanix_stats_db', ZEPLANIX_STATS_DB, false );
	} else {
		delete_option( 'zeplanix_stats_db' );
	}
	return $ok;
}

add_action( 'admin_init', function () {
	if ( ZEPLANIX_STATS_DB !== get_option( 'zeplanix_stats_db' ) ) {
		zeplanix_stats_install();
	}
} );

function zeplanix_stats_on() {
	return '1' === zeplanix_opt( 'statistieken' );
}

/** Dagelijks wisselende geheime sleutel (vorige sleutels worden niet bewaard). */
function zeplanix_stats_salt() {
	$today = current_time( 'Y-m-d' );
	$s     = get_option( 'zeplanix_stats_salt' );
	if ( ! is_array( $s ) || ( $s['d'] ?? '' ) !== $today ) {
		$s = array( 'd' => $today, 's' => wp_generate_password( 32, true, true ) );
		update_option( 'zeplanix_stats_salt', $s, false );
	}
	return $s['s'];
}

function zeplanix_stats_is_bot( $ua ) {
	return '' === $ua || (bool) preg_match( '/bot|crawl|spider|slurp|lighthouse|headless|pagespeed|preview|facebookexternalhit|whatsapp|curl|wget|python|monitor|uptime/i', $ua );
}

function zeplanix_stats_record( $type, $ref = '', $source = '' ) {
	global $wpdb;
	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 300 ) : '';
	if ( zeplanix_stats_is_bot( $ua ) ) {
		return;
	}
	$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$hash  = substr( hash( 'sha256', zeplanix_stats_salt() . '|' . $ip . '|' . $ua . '|' . home_url() ), 0, 16 );
	$dev   = preg_match( '/iPad|Tablet/i', $ua ) ? 'tablet' : ( preg_match( '/Mobi|Android|iPhone/i', $ua ) ? 'gsm' : 'computer' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table {prefix}zeplanix_stats (visit statistics); WordPress has no API for it, and the admin report must be live.
	$wpdb->insert(
		zeplanix_stats_table(),
		array(
			'day'    => current_time( 'Y-m-d' ),
			'type'   => substr( $type, 0, 20 ),
			'ref'    => substr( (string) $ref, 0, 190 ),
			'vhash'  => $hash,
			'source' => substr( (string) $source, 0, 60 ),
			'device' => $dev,
		)
	);
}

/* ---------- ontvangen van bezoeken en kliks (zonder cookies) ---------- */
/* 2.2.4: openbaar REST-eindpunt. Bezoekers zijn anoniem en pagina's staan vaak in een cache; alleen toegestane
   types en opgeschoonde waarden worden bewaard. */
add_action( 'rest_api_init', function () {
	register_rest_route(
		'zeplanix/v1',
		'/hit',
		array(
			'methods'             => 'POST',
			'permission_callback' => '__return_true',
			'args'                => array(
				'e' => array( 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_key' ),
				'r' => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
				's' => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
			),
			'callback'            => 'zeplanix_stats_hit',
		)
	);
} );

function zeplanix_stats_hit( WP_REST_Request $req ) {
	if ( ! zeplanix_stats_on() ) {
		return new WP_REST_Response( null, 204 );
	}
	$type    = (string) $req->get_param( 'e' );
	$ref     = (string) $req->get_param( 'r' );
	$src     = (string) $req->get_param( 's' );
	$allowed = array( 'view', 'car', 'whatsapp', 'bellen', 'mail', 'carpass', 'route', 'zoek' );
	if ( ! in_array( $type, $allowed, true ) ) {
		return new WP_REST_Response( null, 204 );
	}
	if ( 'view' === $type ) {
		$ref = '/' . ltrim( (string) wp_parse_url( $ref, PHP_URL_PATH ), '/' );
	}
	if ( 'car' === $type ) {
		$ref = (string) absint( $ref );
		if ( ! zeplanix_is_public_listing( (int) $ref ) ) {
			return new WP_REST_Response( null, 204 ); // 2.2.29: alleen gepubliceerde wagens tellen
		}
	}
	$host = $src ? strtolower( (string) wp_parse_url( $src, PHP_URL_HOST ) ) : '';
	$own  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	if ( $host && ( $host === $own || substr( $host, -strlen( '.' . preg_replace( '/^www\./', '', $own ) ) ) === '.' . preg_replace( '/^www\./', '', $own ) ) ) {
		$host = '';
	}
	zeplanix_stats_record( $type, $ref, zeplanix_stats_source_name( $host ) );
	return new WP_REST_Response( null, 204 );
}

function zeplanix_stats_source_name( $host ) {
	if ( ! $host ) {
		return '';
	}
	$map = array(
		'google'    => 'Google',
		'bing'      => 'Bing',
		'facebook'  => 'Facebook',
		'fb.'       => 'Facebook',
		'instagram' => 'Instagram',
		'2dehands'  => '2dehands',
		'2ememain'  => '2dehands',
		'autoscout' => 'AutoScout24',
		'gocar'     => 'Gocar',
		'linkedin'  => 'LinkedIn',
		'tiktok'    => 'TikTok',
		'youtube'   => 'YouTube',
		'chatgpt'   => 'ChatGPT',
		'openai'    => 'ChatGPT',
		'claude'    => 'Claude',
		'perplexity' => 'Perplexity',
		'whatsapp'  => 'WhatsApp',
	);
	foreach ( $map as $needle => $name ) {
		if ( false !== strpos( $host, $needle ) ) {
			return $name;
		}
	}
	return preg_replace( '/^www\./', '', $host );
}

/* Proefrit-aanvragen worden op de server geteld (betrouwbaar, ook zonder JavaScript). */
add_action( 'zeplanix_testdrive_sent', function ( $car_id ) {
	if ( zeplanix_stats_on() ) {
		zeplanix_stats_record( 'proefrit', (string) absint( $car_id ) );
	}
} );

/* Klein script (zonder cookies) dat bezoeken en kliks doorgeeft. Niet voor ingelogde beheerders. */
add_action( 'wp_enqueue_scripts', function () {
	if ( ! zeplanix_stats_on() || current_user_can( 'edit_posts' ) || is_preview() ) {
		return;
	}
	wp_enqueue_script( 'zeplanix-stats', ZEPLANIX_URL . 'assets/stats.js', array(), ZEPLANIX_VERSION, true );
	wp_localize_script(
		'zeplanix-stats',
		'zeplanixStatsCfg',
		array(
			'url' => rest_url( 'zeplanix/v1/hit' ),
			'car' => is_singular( ZEPLANIX_PT ) ? get_queried_object_id() : 0,
		)
	);
}, 30 );

/* Oude gegevens na 13 maanden opruimen. */
add_action( 'zeplanix_stats_cleanup', function () {
	global $wpdb;
	$t = zeplanix_stats_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table {prefix}zeplanix_stats (visit statistics); WordPress has no API for it, and the admin report must be live.
	$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE day < %s", $t, gmdate( 'Y-m-d', strtotime( '-13 months' ) ) ) );
} );
add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'zeplanix_stats_cleanup' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'zeplanix_stats_cleanup' );
	}
} );

/* ---------- gegevens opvragen ---------- */
function zeplanix_stats_data( $days ) {
	global $wpdb;
	$t    = zeplanix_stats_table();
	$from = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' -' . ( $days - 1 ) . ' days' ) );
	$prev = gmdate( 'Y-m-d', strtotime( $from . ' -' . $days . ' days' ) );
	$sum = function ( $a, $b ) use ( $wpdb, $t ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table {prefix}zeplanix_stats (visit statistics); WordPress has no API for it, and the admin report must be live.
		$r = $wpdb->get_results( $wpdb->prepare( "SELECT type, COUNT(*) n, COUNT(DISTINCT CONCAT(day,vhash)) v FROM %i WHERE day BETWEEN %s AND %s GROUP BY type", $t, $a, $b ), ARRAY_A );
		$o = array();
		foreach ( $r as $row ) {
			$o[ $row['type'] ] = array( 'n' => (int) $row['n'], 'v' => (int) $row['v'] );
		}
		return $o;
	};
	$today = current_time( 'Y-m-d' );

	$data  = array(
		'from'    => $from,
		'to'      => $today,
		'now'     => $sum( $from, $today ),
		'before'  => $sum( $prev, gmdate( 'Y-m-d', strtotime( $from . ' -1 day' ) ) ),
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table {prefix}zeplanix_stats (visit statistics); WordPress has no API for it, and the admin report must be live.
		'daily'   => $wpdb->get_results( $wpdb->prepare( "SELECT day, COUNT(DISTINCT vhash) v, COUNT(*) n FROM %i WHERE type='view' AND day >= %s GROUP BY day ORDER BY day", $t, $from ), ARRAY_A ),
		'pages'   => $wpdb->get_results( $wpdb->prepare( "SELECT ref, COUNT(*) n FROM %i WHERE type='view' AND day >= %s GROUP BY ref ORDER BY n DESC LIMIT 10", $t, $from ), ARRAY_A ),
		'cars'    => $wpdb->get_results( $wpdb->prepare( "SELECT ref, COUNT(*) n, COUNT(DISTINCT CONCAT(day,vhash)) v FROM %i WHERE type='car' AND day >= %s GROUP BY ref ORDER BY n DESC LIMIT 10", $t, $from ), ARRAY_A ),
		'carwa'   => $wpdb->get_results( $wpdb->prepare( "SELECT ref, type, COUNT(*) n FROM %i WHERE type IN ('whatsapp','bellen','proefrit') AND ref REGEXP '^[0-9]+$' AND day >= %s GROUP BY ref, type", $t, $from ), ARRAY_A ),
		'sources' => $wpdb->get_results( $wpdb->prepare( "SELECT IF(source='','Rechtstreeks',source) src, COUNT(DISTINCT CONCAT(day,vhash)) v FROM %i WHERE type='view' AND day >= %s GROUP BY src ORDER BY v DESC LIMIT 8", $t, $from ), ARRAY_A ),
		'devices' => $wpdb->get_results( $wpdb->prepare( "SELECT device, COUNT(DISTINCT CONCAT(day,vhash)) v FROM %i WHERE type='view' AND day >= %s GROUP BY device ORDER BY v DESC", $t, $from ), ARRAY_A ),
	);

	return $data;
}

/* ---------- beheerpagina ---------- */
add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=' . ZEPLANIX_PT, 'Statistieken', 'Statistieken', 'edit_posts', 'zeplanix-stats', 'zeplanix_stats_page', 1 );
} );

add_action( 'wp_dashboard_setup', function () {
	if ( zeplanix_stats_on() && current_user_can( 'edit_posts' ) ) {
		wp_add_dashboard_widget( 'zeplanix_stats_widget', zeplanix_brand() . ' – ' . zeplanix_admin_tr( 'laatste 7 dagen' ), function () {
			$d = zeplanix_stats_data( 7 );
			$n = $d['now'];
			echo '<div style="display:grid;grid-template-columns:repeat(2,1fr);gap:10px">';
			foreach ( array( array( 'Bezoekers', $n['view']['v'] ?? 0 ), array( 'Wagens bekeken', $n['car']['n'] ?? 0 ), array( 'WhatsApp-kliks', $n['whatsapp']['n'] ?? 0 ), array( 'Proefrit-aanvragen', $n['proefrit']['n'] ?? 0 ) ) as $k ) {
				echo '<div style="padding:12px;border:1px solid #e3e7ee;border-radius:10px"><div style="font-size:12px;color:#6b7280">' . esc_html( zeplanix_admin_tr( $k[0] ) ) . '</div><div style="font-size:26px;font-weight:700">' . (int) $k[1] . '</div></div>';
			}
			echo '</div><p><a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT . '&page=zeplanix-stats' ) ) . '">' . esc_html( zeplanix_admin_tr( 'Alle statistieken' ) ) . '</a></p>';
		} );
	}
} );

function zeplanix_stats_page() {
	$days = absint( (string) zeplanix_get_arg( 'd' ) ); // 2.2.27: periode via een link met nonce
	$days = $days ? max( 1, min( 365, $days ) ) : 30;
	$d    = zeplanix_stats_data( $days );
	$n    = $d['now'];
	$b    = $d['before'];
	$base = admin_url( 'edit.php?post_type=' . ZEPLANIX_PT . '&page=zeplanix-stats' );
	$kpi  = array(
		array( 'Bezoekers', $n['view']['v'] ?? 0, $b['view']['v'] ?? 0, 'Unieke bezoekers per dag, opgeteld' ),
		array( 'Paginaweergaven', $n['view']['n'] ?? 0, $b['view']['n'] ?? 0, 'Hoeveel pagina\'s er bekeken werden' ),
		array( 'Wagens bekeken', $n['car']['n'] ?? 0, $b['car']['n'] ?? 0, 'Bezoeken aan een autopagina' ),
		array( 'WhatsApp-kliks', $n['whatsapp']['n'] ?? 0, $b['whatsapp']['n'] ?? 0, 'Kliks op een WhatsApp-knop' ),
		array( 'Bel-kliks', $n['bellen']['n'] ?? 0, $b['bellen']['n'] ?? 0, 'Kliks op een telefoonnummer' ),
		array( 'Proefrit-aanvragen', $n['proefrit']['n'] ?? 0, $b['proefrit']['n'] ?? 0, 'Verstuurde formulieren' ),
	);
	echo '<div class="wrap zeplanix-stats">';
	echo '<h1>Statistieken</h1>';
	if ( ! zeplanix_stats_on() ) {
		echo '<div class="notice notice-warning"><p>Statistieken staan uit. Zet ze aan bij <a href="' . esc_url( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT . '&page=zeplanix-settings' ) ) . '">Instellingen</a>.</p></div>';
	}
	echo '<div class="avs-range">';
	foreach ( array( 1 => 'Vandaag', 7 => '7 dagen', 30 => '30 dagen', 90 => '90 dagen', 365 => '12 maanden' ) as $k => $l ) {
		echo '<a class="' . ( $k === $days ? 'on' : '' ) . '" href="' . esc_url( zeplanix_view_url( add_query_arg( 'd', $k, $base ) ) ) . '">' . esc_html( $l ) . '</a>';
	}
	echo '</div><div class="avs-kpis">';
	foreach ( $kpi as $k ) {
		$diff = $k[2] ? round( ( $k[1] - $k[2] ) / $k[2] * 100 ) : ( $k[1] ? 100 : 0 );
		$cls  = $diff > 0 ? 'avs-up' : ( $diff < 0 ? 'avs-down' : 'avs-eq' );
		echo '<div class="avs-kpi" title="' . esc_attr( $k[3] ) . '"><small>' . esc_html( $k[0] ) . '</small><b>' . esc_html( number_format_i18n( $k[1] ) ) . '</b><em class="' . esc_attr( $cls ) . '">' . ( $diff > 0 ? '▲ +' : ( $diff < 0 ? '▼ ' : '' ) ) . esc_html( $diff ) . '% t.o.v. vorige periode</em></div>';
	}
	echo '</div>';

	/* grafiek per dag */
	$byday = array();
	foreach ( $d['daily'] as $r ) {
		$byday[ $r['day'] ] = (int) $r['v'];
	}
	$max = max( 1, max( $byday ? $byday : array( 0 ) ) );
	echo '<div class="avs-card"><h2>Bezoekers per dag</h2><div class="avs-chart">';
	for ( $i = $days - 1; $i >= 0; $i-- ) {
		$day = gmdate( 'Y-m-d', strtotime( $d['to'] . " -$i days" ) );
		$v   = $byday[ $day ] ?? 0;
		echo '<div style="height:' . esc_attr( max( 1, round( $v / $max * 100 ) ) ) . '%" data-t="' . esc_attr( date_i18n( 'D j M', strtotime( $day ) ) . ': ' . $v . ' bezoekers' ) . '"></div>';
	}
	echo '</div></div>';

	$list = function ( $title, $rows, $label_cb, $val_key, $empty = 'Nog geen gegevens.' ) {
		echo '<div class="avs-card"><h2>' . esc_html( $title ) . '</h2>';
		if ( ! $rows ) {
			echo '<p class="avs-note">' . esc_html( $empty ) . '</p></div>';
			return;
		}
		$m = max( 1, max( array_map( function ( $r ) use ( $val_key ) {
			return (int) $r[ $val_key ];
		}, $rows ) ) );
		foreach ( $rows as $r ) {
			echo '<div class="avs-row"><span>' . wp_kses_post( $label_cb( $r ) ) . '</span><i style="width:' . esc_attr( round( (int) $r[ $val_key ] / $m * 120 ) ) . 'px"></i><b>' . esc_html( number_format_i18n( (int) $r[ $val_key ] ) ) . '</b></div>';
		}
		echo '</div>';
	};

	/* wagens met leads */
	$leads = array();
	foreach ( $d['carwa'] as $r ) {
		$leads[ $r['ref'] ][ $r['type'] ] = (int) $r['n'];
	}
	echo '<div class="avs-card"><h2>Populairste wagens</h2>';
	if ( ! $d['cars'] ) {
		echo '<p class="avs-note">Nog geen gegevens.</p>';
	} else {
		echo '<table class="widefat striped" style="border:0"><thead><tr><th>Wagen</th><th style="text-align:right">Bekeken</th><th style="text-align:right">Bezoekers</th><th style="text-align:right">WhatsApp</th><th style="text-align:right">Bellen</th><th style="text-align:right">Proefrit</th></tr></thead><tbody>';
		foreach ( $d['cars'] as $r ) {
			$id = (int) $r['ref'];
			$l  = $leads[ $r['ref'] ] ?? array();
			echo '<tr><td>' . ( $id && get_post( $id ) && get_edit_post_link( $id ) ? '<a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a>' : ( $id && get_post( $id ) ? esc_html( get_the_title( $id ) ) : '#' . (int) $id ) ) . '</td><td style="text-align:right">' . (int) $r['n'] . '</td><td style="text-align:right">' . (int) $r['v'] . '</td><td style="text-align:right">' . (int) ( $l['whatsapp'] ?? 0 ) . '</td><td style="text-align:right">' . (int) ( $l['bellen'] ?? 0 ) . '</td><td style="text-align:right">' . (int) ( $l['proefrit'] ?? 0 ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	echo '</div><div class="avs-grid">';
	$list( 'Meest bekeken pagina\'s', $d['pages'], function ( $r ) {
		$url = home_url( $r['ref'] );
		$pid = url_to_postid( $url );
		$lab = '/' === $r['ref'] ? 'Homepage' : ( $pid && trim( get_the_title( $pid ) ) ? get_the_title( $pid ) : $r['ref'] );
		return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( html_entity_decode( $lab, ENT_QUOTES, 'UTF-8' ) ) . '</a>';
	}, 'n' );
	$list( 'Waar komen bezoekers vandaan?', $d['sources'], function ( $r ) {
		return esc_html( $r['src'] );
	}, 'v' );
	$list( 'Toestel', $d['devices'], function ( $r ) {
		return esc_html( ucfirst( $r['device'] ? $r['device'] : 'onbekend' ) );
	}, 'v' );
	$other = array();
	foreach ( array( 'carpass' => 'Car-Pass geopend', 'route' => 'Route gevraagd', 'mail' => 'E-mail geklikt', 'zoek' => 'Zoekbalk gebruikt' ) as $k => $l ) {
		$other[] = array( 'l' => $l, 'n' => $n[ $k ]['n'] ?? 0 );
	}
	$list( 'Andere acties', $other, function ( $r ) {
		return esc_html( $r['l'] );
	}, 'n' );
	echo '</div><p class="avs-note">Deze statistieken zijn anoniem: er worden geen cookies geplaatst en geen IP-adressen bewaard. Een bezoeker wordt alleen binnen dezelfde dag herkend via een code die elke nacht vervalt. Ingelogde beheerders (jij) en zoekrobots worden niet meegeteld. Gegevens ouder dan 13 maanden worden automatisch gewist.</p></div>';
}

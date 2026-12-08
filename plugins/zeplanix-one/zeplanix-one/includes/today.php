<?php
/**
 * 2.1.0 – Vandaag: wat de dealer 's morgens eerst ziet (Start en het WordPress-dashboard).
 *
 * De kern toont de nieuwe aanvragen van de laatste 14 dagen. Zeplanix One Pro vervangt die groep door de
 * opvolging (status, volgende actie, datum, verantwoordelijke) en voegt Rent (vertrek, retour, te laat,
 * controle), de feed en de voorraad die aandacht vraagt toe. Alles loopt via de filters
 * 'zeplanix_today_groups' en 'zeplanix_today_alerts'; de kern vergrendelt zelf niets.
 *
 * Een groep:  array( 'title', 'items', 'empty', 'count', 'more' => array( url, label ), 'note', 'order', 'max' )
 * Een item:   array( 'tone', 'badge', 'title', 'url', 'sub', 'meta', 'thumb', 'cta', 'actions' )
 *   tone    = err | warn | new | upd | ok | skip
 *   actions = HTML met knoppen (al ge-escaped door wie het item maakt)
 * Teksten zijn Nederlands; zeplanix_today_tr() vertaalt ze naar de taal van het beheer.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Vertaalde beheertekst (werkt ook buiten de schermen van de plugin, zoals het WordPress-dashboard). */
function zeplanix_today_tr( $s ) {
	return function_exists( 'zeplanix_admin_tr' ) ? zeplanix_admin_tr( (string) $s ) : (string) $s;
}

/** Vandaag om middernacht (tijdzone van WordPress), als Unix-tijd. */
function zeplanix_today_midnight() {
	return ( new DateTimeImmutable( 'now', wp_timezone() ) )->setTime( 0, 0 )->getTimestamp();
}

/** "Vandaag", "Gisteren", "3 dagen geleden" voor een tijdstip in het verleden. */
function zeplanix_today_ago( $ts ) {
	$days = (int) floor( ( zeplanix_today_midnight() - ( new DateTimeImmutable( '@' . (int) $ts ) )->setTimezone( wp_timezone() )->setTime( 0, 0 )->getTimestamp() ) / DAY_IN_SECONDS );
	if ( $days <= 0 ) {
		return zeplanix_today_tr( 'Vandaag' );
	}
	if ( 1 === $days ) {
		return zeplanix_today_tr( 'Gisteren' );
	}
	return zeplanix_today_tr( $days . ' dagen geleden' );
}

/** Aanvragen van de laatste 14 dagen (kern, zonder opvolging). */
function zeplanix_today_requests_group() {
	$ids   = get_posts(
		array(
			'post_type'   => 'zeplanix_aanvraag',
			'post_status' => 'publish',
			'numberposts' => 30,
			'fields'      => 'ids',
			'orderby'     => 'date',
			'order'       => 'DESC',
			'date_query'  => array( array( 'after' => '14 days ago' ) ),
		)
	);
	/* 2.2.3: alleen aanvragen die deze gebruiker mag bekijken (klantgegevens) */
	$ids   = array_values( array_filter( $ids, function ( $id ) {
		return current_user_can( 'edit_post', $id );
	} ) );
	$items = array();
	foreach ( array_slice( $ids, 0, 6 ) as $id ) {
		$car     = (int) get_post_meta( $id, '_zeplanix_r_car', true );
		$naam    = trim( (string) get_post_meta( $id, '_zeplanix_r_naam', true ) );
		$items[] = array(
			'tone'  => get_post_meta( $id, '_zeplanix_r_test', true ) ? 'skip' : 'new',
			'badge' => zeplanix_today_tr( get_post_meta( $id, '_zeplanix_r_test', true ) ? 'Test' : 'Proefrit' ),
			'title' => '' !== $naam ? $naam : get_the_title( $id ),
			'url'   => get_edit_post_link( $id, 'raw' ),
			'sub'   => trim( ( $car ? get_the_title( $car ) . ' · ' : '' ) . zeplanix_today_ago( get_post_time( 'U', true, $id ) ) ),
			'thumb' => $car ? (int) get_post_thumbnail_id( $car ) : 0,
			'cta'   => zeplanix_today_tr( 'Openen' ),
		);
	}
	return array(
		'title' => zeplanix_today_tr( 'Nieuwe aanvragen' ),
		'items' => $items,
		'count' => count( $ids ),
		'empty' => zeplanix_today_tr( 'Geen nieuwe aanvragen in de laatste 14 dagen.' ),
		'more'  => array( admin_url( 'edit.php?post_type=zeplanix_aanvraag' ), zeplanix_today_tr( 'Alle aanvragen' ) ),
		'note'  => '',
		'order' => 10,
	);
}

/** Alle groepen, gesorteerd. */
function zeplanix_today_groups() {
	$groups = array();
	if ( zeplanix_can_view_requests() ) { // 2.2.3: eigen recht op aanvragen, niet meer edit_posts
		$groups['aanvragen'] = zeplanix_today_requests_group();
	}
	$groups = (array) apply_filters( 'zeplanix_today_groups', $groups );
	foreach ( $groups as $k => $g ) {
		if ( ! is_array( $g ) || empty( $g['title'] ) ) {
			unset( $groups[ $k ] );
		}
	}
	uasort(
		$groups,
		function ( $a, $b ) {
			return ( isset( $a['order'] ) ? (int) $a['order'] : 50 ) - ( isset( $b['order'] ) ? (int) $b['order'] : 50 );
		}
	);
	return $groups;
}

/** Meldingen bovenaan (bv. een feed die niet bijgewerkt kon worden). */
function zeplanix_today_alerts() {
	return array_values( array_filter( (array) apply_filters( 'zeplanix_today_alerts', array() ), 'is_array' ) );
}

/** Weekdag in het Nederlands; het beheer vertaalt hem. */
function zeplanix_today_weekday() {
	$d = array( 1 => 'Maandag', 2 => 'Dinsdag', 3 => 'Woensdag', 4 => 'Donderdag', 5 => 'Vrijdag', 6 => 'Zaterdag', 7 => 'Zondag' );
	return zeplanix_today_tr( $d[ (int) wp_date( 'N' ) ] );
}

/** HTML die in items mag (knoppen en formulieren voor snelle acties). */
function zeplanix_today_kses() {
	return array(
		'form'   => array( 'method' => true, 'action' => true, 'class' => true ),
		'input'  => array( 'type' => true, 'name' => true, 'value' => true ),
		'button' => array( 'type' => true, 'name' => true, 'value' => true, 'class' => true, 'title' => true ),
		'a'      => array( 'href' => true, 'class' => true, 'title' => true ),
		'span'   => array( 'class' => true ),
		'b'      => array(),
		'small'  => array( 'class' => true ),
	);
}

/**
 * Het overzicht tonen.
 *
 * @param string $context 'start' (volledig) of 'widget' (WordPress-dashboard: kort).
 */
function zeplanix_today_render( $context = 'start' ) {
	$groups = zeplanix_today_groups();
	$alerts = zeplanix_today_alerts();
	$short  = 'widget' === $context;
	$max    = $short ? 3 : 8;
	$total  = 0;
	foreach ( $groups as $g ) {
		$total += isset( $g['count'] ) ? (int) $g['count'] : count( (array) $g['items'] );
	}
	echo '<section class="zeplanix-today' . ( $short ? ' is-widget' : '' ) . '" aria-labelledby="zeplanix-today-h-' . esc_attr( $context ) . '">';
	if ( ! $short ) {
		echo '<header class="zeplanix-today-head"><div><h2 id="zeplanix-today-h-' . esc_attr( $context ) . '">' . esc_html( zeplanix_today_tr( 'Vandaag' ) ) . '</h2><span class="zeplanix-today-date"><span>' . esc_html( zeplanix_today_weekday() ) . '</span> ' . esc_html( wp_date( 'j/n/Y' ) ) . '</span></div>';
		echo '<div class="zeplanix-today-sum">';
		foreach ( $groups as $k => $g ) {
			$n = isset( $g['count'] ) ? (int) $g['count'] : count( (array) $g['items'] );
			echo '<a href="#zeplanix-today-' . esc_attr( $k ) . '" class="' . ( $n ? 'has-n' : '' ) . '"><b>' . (int) $n . '</b> <span>' . esc_html( $g['title'] ) . '</span></a>';
		}
		echo '</div></header>';
	} else {
		echo '<h3 class="screen-reader-text" id="zeplanix-today-h-' . esc_attr( $context ) . '">' . esc_html( zeplanix_today_tr( 'Vandaag' ) ) . '</h3>';
	}
	foreach ( $alerts as $a ) {
		echo '<div class="zeplanix-today-alert is-' . esc_attr( isset( $a['tone'] ) ? $a['tone'] : 'warn' ) . '" role="status"><div><b>' . esc_html( $a['title'] ) . '</b>' . ( ! empty( $a['text'] ) ? '<span>' . esc_html( $a['text'] ) . '</span>' : '' ) . '</div>';
		if ( ! empty( $a['url'] ) ) {
			echo '<a class="zeplanix-today-btn" href="' . esc_url( $a['url'] ) . '">' . esc_html( isset( $a['cta'] ) ? $a['cta'] : zeplanix_today_tr( 'Openen' ) ) . '</a>';
		}
		echo '</div>';
	}
	echo '<div class="zeplanix-today-cols">';
	foreach ( $groups as $k => $g ) {
		$items = array_values( (array) $g['items'] );
		$n     = isset( $g['count'] ) ? (int) $g['count'] : count( $items );
		echo '<div class="zeplanix-today-col" id="zeplanix-today-' . esc_attr( $k ) . '"><h3>' . esc_html( $g['title'] ) . ( $n ? ' <span class="zeplanix-today-n">' . (int) $n . '</span>' : '' ) . '</h3>';
		if ( ! $items ) {
			echo '<p class="zeplanix-today-empty">' . esc_html( isset( $g['empty'] ) ? $g['empty'] : zeplanix_today_tr( 'Niets te doen.' ) ) . '</p>';
		} else {
			echo '<ul class="zeplanix-today-list">';
			foreach ( array_slice( $items, 0, isset( $g['max'] ) ? min( $max, (int) $g['max'] ) : $max ) as $it ) {
				zeplanix_today_item( $it, $short );
			}
			echo '</ul>';
		}
		if ( ! empty( $g['more'][0] ) && ( ! $short || $n > ( isset( $g['max'] ) ? min( $max, (int) $g['max'] ) : $max ) ) ) {
			echo '<a class="zeplanix-today-more" href="' . esc_url( $g['more'][0] ) . '">' . esc_html( $g['more'][1] ) . ' <span aria-hidden="true">›</span></a>';
		}
		if ( ! $short && ! empty( $g['note'] ) ) {
			echo '<p class="zeplanix-today-note">' . esc_html( $g['note'] ) . '</p>';
		}
		echo '</div>';
	}
	echo '</div>';
	if ( $short ) {
		echo '<p class="zeplanix-today-foot"><a class="button button-primary" href="' . esc_url( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT . '&page=zeplanix-home' ) ) . '">' . esc_html( zeplanix_today_tr( 'Vandaag openen' ) ) . '</a></p>';
	}
	echo '</section>';
	return $total;
}

/** Eén regel. */
function zeplanix_today_item( $it, $short = false ) {
	$it  = wp_parse_args( $it, array( 'tone' => 'new', 'badge' => '', 'title' => '', 'url' => '', 'sub' => '', 'meta' => '', 'thumb' => 0, 'cta' => '', 'actions' => '' ) );
	$img = '';
	if ( $it['thumb'] && ! $short ) {
		$img = is_numeric( $it['thumb'] ) ? (string) wp_get_attachment_image_url( (int) $it['thumb'], 'thumbnail' ) : (string) $it['thumb'];
	}
	echo '<li class="zeplanix-today-item is-' . esc_attr( $it['tone'] ) . '">';
	if ( '' !== $img ) {
		echo '<img class="zeplanix-today-thumb" src="' . esc_url( $img ) . '" alt="" width="44" height="44" loading="lazy">';
	}
	echo '<div class="zeplanix-today-main">';
	if ( '' !== $it['badge'] ) {
		echo '<span class="zeplanix-today-badge">' . esc_html( $it['badge'] ) . '</span>';
	}
	echo $it['url'] ? '<a class="zeplanix-today-title" href="' . esc_url( $it['url'] ) . '">' . esc_html( $it['title'] ) . '</a>' : '<b class="zeplanix-today-title">' . esc_html( $it['title'] ) . '</b>';
	if ( '' !== $it['sub'] ) {
		echo '<small class="zeplanix-today-sub">' . esc_html( $it['sub'] ) . '</small>';
	}
	if ( '' !== $it['meta'] && ! $short ) {
		echo '<small class="zeplanix-today-meta">' . esc_html( $it['meta'] ) . '</small>';
	}
	if ( '' !== $it['actions'] && ! $short ) {
		echo '<div class="zeplanix-today-actions">' . wp_kses( $it['actions'], zeplanix_today_kses() ) . '</div>';
	}
	echo '</div>';
	if ( $it['url'] && '' !== $it['cta'] ) {
		echo '<a class="zeplanix-today-go" href="' . esc_url( $it['url'] ) . '">' . esc_html( $it['cta'] ) . '</a>';
	}
	echo '</li>';
}

/* WordPress-dashboard: korte versie bovenaan, met een link naar Start. */
add_action( 'wp_dashboard_setup', function () {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}
	wp_add_dashboard_widget( 'zeplanix_today', zeplanix_brand() . ' · ' . zeplanix_today_tr( 'Vandaag' ), function () {
		zeplanix_today_render( 'widget' );
	} );
	/* bovenaan in de eerste kolom */
	global $wp_meta_boxes;
	if ( isset( $wp_meta_boxes['dashboard']['normal']['core']['zeplanix_today'] ) ) {
		$w = array( 'zeplanix_today' => $wp_meta_boxes['dashboard']['normal']['core']['zeplanix_today'] );
		unset( $wp_meta_boxes['dashboard']['normal']['core']['zeplanix_today'] );
		$wp_meta_boxes['dashboard']['normal']['high'] = $w + ( isset( $wp_meta_boxes['dashboard']['normal']['high'] ) ? (array) $wp_meta_boxes['dashboard']['normal']['high'] : array() );
	}
} );
add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'index.php' === $hook || false !== strpos( (string) $hook, 'zeplanix-home' ) ) {
		wp_enqueue_style( 'zeplanix-today', ZEPLANIX_URL . 'assets/today.css', array(), ZEPLANIX_VERSION );
	}
} );

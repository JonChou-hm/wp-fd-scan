<?php
/**
 * Wagen-assistent: een wagen toevoegen of bewerken in 5 eenvoudige stappen.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', function () {
	$wn = zeplanix_wiz_naam();
	$t1 = 'auto' === $wn[0] ? 'Wagen toevoegen (assistent)' : ( 'een' === $wn[0] ? $wn[1] . ' toevoegen (assistent)' : 'Voertuig toevoegen (assistent)' );
	$t2 = 'auto' === $wn[0] ? '★ Wagen toevoegen' : ( 'een' === $wn[0] ? '★ ' . $wn[1] . ' toevoegen' : '★ Voertuig toevoegen' );
	if ( function_exists( 'zeplanix_admin_tr' ) ) {
		$t1 = zeplanix_admin_tr( $t1 );
		$t2 = zeplanix_admin_tr( $t2 );
	}
	$pto = get_post_type_object( ZEPLANIX_PT ); // 2.2.3: recht om voertuigen aan te maken (berichttype)
	$hook = add_submenu_page( 'edit.php?post_type=' . ZEPLANIX_PT, $t1, $t2, $pto ? $pto->cap->create_posts : 'edit_posts', 'zeplanix-wizard', 'zeplanix_wizard_page', 0 );
	if ( $hook ) {
		/* 2.2.3: toegang controleren vóór er iets van de pagina getoond wordt (echte 403, geen voertuiggegevens) */
		add_action( 'load-' . $hook, function () {
			$id = zeplanix_wizard_car_id();
			if ( false === zeplanix_wizard_access( $id ) ) {
				wp_die( esc_html( zeplanix_admin_tr( 'Geen toegang' ) ), '', array( 'response' => 403, 'back_link' => true ) );
			}
		} );
	}
}, 9 );

/* knop bovenaan de lijst + "Bewerken met assistent" per wagen */
add_filter( 'post_row_actions', function ( $a, $p ) {
	if ( ZEPLANIX_PT === $p->post_type && current_user_can( 'edit_post', $p->ID ) ) {
		$a = array( 'zeplanix_wiz' => '<a href="' . esc_url( zeplanix_wizard_url( $p->ID ) ) . '"><strong>Bewerken met assistent</strong></a>' ) + $a;
	}
	return $a;
}, 10, 2 );
add_action( 'admin_head-edit.php', function () {
	$s = get_current_screen();
	if ( $s && ZEPLANIX_PT === $s->post_type ) {
		zeplanix_admin_inline_js( 'document.addEventListener("DOMContentLoaded",function(){var h=document.querySelector(".wrap .page-title-action");if(!h)return;var a=document.createElement("a");a.href=' . wp_json_encode( esc_url_raw( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT . '&page=zeplanix-wizard' ) ) ) . ';a.className="page-title-action";a.style.cssText="background:var(--vapp);border-color:var(--vapp);color:#fff";a.textContent=' . wp_json_encode( zeplanix_wiz_knop() ) . ';h.parentNode.insertBefore(a,h);});' );
	}
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( false === strpos( $hook, 'zeplanix-wizard' ) ) {
		return;
	}
	wp_enqueue_media();
	wp_enqueue_style( 'zeplanix-wizard', ZEPLANIX_URL . 'assets/wizard.css', array(), ZEPLANIX_VERSION );
	wp_enqueue_script( 'zeplanix-wizard', ZEPLANIX_URL . 'assets/wizard.js', array( 'jquery', 'jquery-ui-sortable' ), ZEPLANIX_VERSION, true );
	wp_localize_script( 'zeplanix-wizard', 'zeplanixWiz', zeplanix_wiz_data() );
} );

/* foto uploaden via slepen */
add_action( 'wp_ajax_zeplanix_upload', function () {
	check_ajax_referer( 'zeplanix_upload', 'nonce' );
	if ( ! current_user_can( 'upload_files' ) ) {
		wp_send_json_error( 'rechten', 403 );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$id = media_handle_upload( 'file', 0 );
	if ( is_wp_error( $id ) ) {
		wp_send_json_error( $id->get_error_message(), 400 );
	}
	wp_send_json_success( array( 'id' => $id, 'url' => wp_get_attachment_image_url( $id, 'medium' ) ) );
} );

/**
 * 2.2.3 – Rechten van de assistent volgens het berichttype van de voertuigen (ook als Motors het berichttype registreert).
 * $id = 0: een nieuw voertuig aanmaken. Anders: dit bestaande voertuig bewerken. Geeft het bericht terug, null (nieuw) of false (geen toegang).
 */
function zeplanix_wizard_access( $id ) {
	$pto = get_post_type_object( ZEPLANIX_PT );
	if ( ! $pto ) {
		return false;
	}
	if ( ! $id ) {
		return current_user_can( $pto->cap->create_posts ) ? null : false;
	}
	$post = get_post( $id );
	if ( ! $post || ZEPLANIX_PT !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
		return false;
	}
	return $post;
}

/** Mag de huidige gebruiker voertuigen publiceren (publish_posts van het berichttype)? */
function zeplanix_wizard_can_publish() {
	$pto = get_post_type_object( ZEPLANIX_PT );
	return $pto && current_user_can( $pto->cap->publish_posts );
}

/* opslaan */
add_action( 'admin_post_zeplanix_wizard_save', function () {
	check_admin_referer( 'zeplanix_wizard' );
	$id     = isset( $_POST['car'] ) ? absint( $_POST['car'] ) : 0;
	$access = zeplanix_wizard_access( $id );
	if ( false === $access ) {
		wp_die( esc_html( zeplanix_admin_tr( 'Geen toegang' ) ), '', array( 'response' => 403 ) );
	}
	$p      = zeplanix_post_fields( array( 'zeplanix', 'beschrijving', 'gallery', 'opties', 'publish', 'titel', 'tr' ), array( 'beschrijving', 'tr' ), 'zeplanix_wizard' ); // elk veld wordt hieronder opgeschoond
	$status = isset( $p['publish'] ) && 'draft' === $p['publish'] ? 'draft' : 'publish';
	/* 2.2.3: zonder publiceerrecht nooit publiceren, ook niet via een aangepast formulier: ter beoordeling indienen (of concept). */
	if ( 'publish' === $status && ! zeplanix_wizard_can_publish() ) {
		$status = 'pending';
	}
	/* Een bestaand, al gepubliceerd voertuig dat iemand zonder publiceerrecht mag bewerken, blijft in zijn huidige staat (WordPress doet hetzelfde). */
	if ( $access instanceof WP_Post && 'publish' === $access->post_status && 'pending' === $status ) {
		$status = 'publish';
	}
	$title  = sanitize_text_field( isset( $p['titel'] ) ? $p['titel'] : '' );
	if ( '' === $title ) {
		$title = trim( sanitize_text_field( ( isset( $p['zeplanix']['merk'] ) ? $p['zeplanix']['merk'] : '' ) . ' ' . ( isset( $p['zeplanix']['model'] ) ? $p['zeplanix']['model'] : '' ) . ' ' . ( isset( $p['zeplanix']['uitvoering'] ) ? $p['zeplanix']['uitvoering'] : '' ) ) );
	}
	$post = array(
		'post_type'    => ZEPLANIX_PT,
		'post_title'   => $title ? $title : ( 'auto' === zeplanix_wiz_naam()[0] ? 'Nieuwe wagen' : 'Nieuw voertuig' ),
		'post_content' => wp_kses_post( isset( $p['beschrijving'] ) ? $p['beschrijving'] : '' ),
		'post_status'  => $status,
	);
	if ( $id ) {
		$post['ID'] = $id;
		$res        = wp_update_post( wp_slash( $post ), true );
	} else {
		$res = wp_insert_post( wp_slash( $post ), true );
	}
	/* 2.2.3: alleen bij succes metadata schrijven en een succesmelding tonen */
	if ( ! $res || is_wp_error( $res ) ) {
		wp_die( esc_html( zeplanix_admin_tr( 'Opslaan mislukt' ) ) . ( is_wp_error( $res ) ? ': ' . esc_html( $res->get_error_message() ) : '' ), esc_html( zeplanix_admin_tr( 'Opslaan mislukt' ) ), array( 'response' => 500, 'back_link' => true ) );
	}
	$id = (int) $res;
	$in = isset( $p['zeplanix'] ) && is_array( $p['zeplanix'] ) ? $p['zeplanix'] : array();
	foreach ( zeplanix_fields() as $k => $f ) {
		if ( ! array_key_exists( $k, $in ) && 'checkbox' !== $f[2] ) {
			continue;
		}
		$v = isset( $in[ $k ] ) ? $in[ $k ] : '';
		if ( 'number' === $f[2] ) {
			$v = '' === trim( (string) $v ) ? '' : (string) ( 0 + str_replace( ',', '.', preg_replace( '/[^\d,.]/', '', (string) $v ) ) );
		} elseif ( 'url' === $f[2] ) {
			$v = esc_url_raw( $v );
		} elseif ( 'checkbox' === $f[2] ) {
			$v = $v ? '1' : '';
		} else {
			$v = sanitize_text_field( $v );
		}
		if ( '' === $v ) {
			delete_post_meta( $id, '_zeplanix_' . $k ); // 2.2.7: geen lege velden bewaren
			continue;
		}
		update_post_meta( $id, '_zeplanix_' . $k, $v );
	}
	/* 2.0.1: velden die niet bij deze soort horen (bv. deuren bij een motor) niet bewaren */
	foreach ( zeplanix_soort_verberg( isset( $in['soort'] ) ? sanitize_key( $in['soort'] ) : '' ) as $hk ) {
		delete_post_meta( $id, '_zeplanix_' . $hk );
	}
	/* 2.2.3: alleen bestaande afbeeldingsbijlagen die de gebruiker mag zien; de koppeling (post_parent) alleen als de bijlage
	   nog nergens bij hoort en de gebruiker die bijlage mag bewerken. Andere berichten en bijlagen blijven onaangeroerd. */
	$ids = array();
	foreach ( array_unique( array_filter( array_map( 'absint', explode( ',', sanitize_text_field( isset( $p['gallery'] ) ? $p['gallery'] : '' ) ) ) ) ) as $aid ) {
		$att = get_post( $aid );
		if ( $att && 'attachment' === $att->post_type && wp_attachment_is_image( $att ) && ( (int) $att->post_parent === $id || current_user_can( 'edit_post', $aid ) || current_user_can( 'read_post', $aid ) ) ) {
			$ids[] = $aid;
		}
	}
	update_post_meta( $id, '_zeplanix_gallery', $ids );
	if ( $ids ) {
		set_post_thumbnail( $id, $ids[0] );
		foreach ( $ids as $aid ) {
			if ( ! wp_get_post_parent_id( $aid ) && current_user_can( 'edit_post', $aid ) ) {
				wp_update_post( array( 'ID' => $aid, 'post_parent' => $id ) );
			}
		}
	} else {
		delete_post_thumbnail( $id );
	}
	$opties = sanitize_textarea_field( isset( $p['opties'] ) ? $p['opties'] : '' );
	if ( '' === trim( $opties ) ) {
		delete_post_meta( $id, '_zeplanix_opties' );
	} else {
		update_post_meta( $id, '_zeplanix_opties', $opties );
	}
	zeplanix_save_translations( $id, $p );
	update_post_meta( $id, '_zeplanix_ok', '1' );
	do_action( 'zeplanix_car_saved', $id );
	zeplanix_flag_set( 'wiz_saved', $status ); // 2.2.6: melding via een eenmalige vlag, niet via de URL
	wp_safe_redirect( zeplanix_wizard_url( $id ) );
	exit;
} );

/**
 * 2.2.27: welk voertuig de assistent opent, uit een link met nonce (zeplanix_wizard_url).
 * Een verlopen link toont een duidelijke melding in plaats van stil een nieuw voertuig te openen.
 */
function zeplanix_wizard_car_id() {
	$id = zeplanix_get_arg( 'car', 'zeplanix_wiz' );
	if ( null === $id ) {
		wp_die(
			esc_html( zeplanix_admin_tr( 'Deze link is verlopen. Open het voertuig opnieuw via Voorraad.' ) ),
			'',
			array(
				'response'  => 403,
				'link_url'  => esc_url( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT ) ),
				'link_text' => esc_html( zeplanix_admin_tr( 'Naar voorraad' ) ),
			)
		);
	}
	return absint( $id );
}

function zeplanix_wizard_url( $id = 0 ) {
	$url = admin_url( 'edit.php?post_type=' . ZEPLANIX_PT . '&page=zeplanix-wizard' );
	return $id ? zeplanix_view_url( add_query_arg( 'car', absint( $id ), $url ), 'zeplanix_wiz' ) : $url;
}

function zeplanix_wizard_page() {
	$id  = zeplanix_wizard_car_id();
	/* 2.2.3: dezelfde controle als bij opslaan, vóór er voertuiggegevens getoond worden */
	$p = zeplanix_wizard_access( $id );
	if ( false === $p ) {
		wp_die( esc_html( zeplanix_admin_tr( 'Geen toegang' ) ), '', array( 'response' => 403, 'back_link' => true ) );
	}
	$v = function ( $k ) use ( $id ) {
		return $id ? (string) get_post_meta( $id, '_zeplanix_' . $k, true ) : '';
	};
	$f       = zeplanix_fields();
	$gallery = $id ? zeplanix_gallery_ids( $id ) : array();
	$opts    = $id ? zeplanix_options_list( $id ) : array();
	$common  = array( 'Panoramadak', 'Head-up display', '360° camera', 'Achteruitrijcamera', 'Adaptive Cruise Control', 'Keyless entry', 'Luchtvering', 'Burmester', 'Harman Kardon', 'Bang & Olufsen', 'Stoelverwarming', 'Stoelventilatie', 'Stoelmassage', 'Stuurwielverwarming', 'Elektrische koffer', 'Trekhaak', 'Sfeerverlichting', 'Apple Carplay', 'Android Auto', 'Draadloos laden', 'Navigatiesysteem', 'LED verlichting', 'Matrix LED', 'Lederen bekleding', 'Sportpakket', 'AMG Line', 'M Sport', 'S-line', 'Dodehoekdetectie', 'Lane Keeping Assist', 'Parkeersensoren', 'Parkeerassistent', 'Getinte ramen', 'Lichtmetalen velgen', 'Elektrische stoelverstelling', 'Memory-zetels', 'Climate control', 'Verwarmde voorruit', 'Night pakket', 'Soft-close deuren' );
	$all     = array_values( array_unique( array_merge( $common, $opts ) ) ); // tekstvoorstel: vertalingen
	/* 1.43.0: de voorgestelde verkooptekst volgt de hoofdtaal van de website en belooft alleen wat de zaak echt aanbiedt. */
	$tl = in_array( zeplanix_lang_base(), array( 'nl', 'fr', 'en', 'de', 'es' ), true ) ? zeplanix_lang_base() : 'en';
	$tv = array();
	$GLOBALS['zeplanix_lang_force'] = $tl;
	$alle_termen = array();
	foreach ( array_keys( zeplanix_soort_profielen() ) as $sk ) {
		$pp          = zeplanix_soort_profiel( $sk );
		$alle_termen = array_merge( $alle_termen, $pp['opties'], $pp['brandstof'], $pp['transmissie'], $pp['aandrijving'] );
	}
	foreach ( array_unique( array_merge( $all, $f['brandstof'][3], $f['transmissie'][3], $f['aandrijving'][3], $alle_termen ) ) as $o ) {
		$t = zeplanix_tr( $o );
		if ( $t !== $o ) {
			$tv[ $o ] = $t;
		}
	}
	unset( $GLOBALS['zeplanix_lang_force'] );
	$wn   = zeplanix_wiz_naam();
	$wtxt = array(
		'lang'     => $tl,
		'factuur'  => '1' === zeplanix_opt( 'toon_factuur' ),
		'rapport'  => '1' === zeplanix_opt( 'rapport_altijd' ) ? zeplanix_rapport() : '',
		'garantie' => (string) zeplanix_opt( 'garantie' ),
		'inruil'   => zeplanix_mod( 'inruil' ),
		'naam'     => $wn[0],
		'tr'       => (object) $tv,
	);
	$saved   = sanitize_key( zeplanix_flag_take( 'wiz_saved' ) );
	/* 2.0.1: alles volgt de soort voertuig (merken, types, opties, velden) */
	$keuzes = zeplanix_soort_keuzes( $v( 'soort' ) );
	$sv     = (string) $v( 'soort' );
	if ( ! array_key_exists( $sv, $keuzes ) ) {
		$sv = (string) key( $keuzes ); // bv. een zaak met alleen motoren: Motor staat meteen aan
	}
	$ss = array(); // soorten in deze assistent
	foreach ( array_keys( $keuzes ) as $sk ) {
		$ss[] = '' === (string) $sk ? 'auto' : (string) $sk;
	}
	/* per waarde: bij welke soorten hoort ze? */
	$per = function ( $key ) use ( $ss ) {
		$o = array();
		foreach ( $ss as $sk ) {
			$l = 'merk' === $key ? zeplanix_soort_profiel( $sk )['top'] : zeplanix_soort_lijst( $sk, $key );
			foreach ( $l as $x ) {
				$o[ $x ][] = $sk;
			}
		}
		return $o;
	};
	$t_titel = $id ? ( 'auto' === $wn[0] ? 'Wagen bewerken' : 'Voertuig bewerken' ) : ( 'auto' === $wn[0] ? 'Nieuwe wagen toevoegen' : 'Nieuw voertuig toevoegen' );
	$t_stap  = 'auto' === $wn[0] ? 'Wagen & prijs' : ( 'een' === $wn[0] ? $wn[1] . ' & prijs' : 'Voertuig & prijs' );

	/* $choices = lijst, of [waarde => [soorten]] (2.0.1: knoppen per soort voertuig) */
	$chips = function ( $key, $choices, $cur ) {
		echo '<div class="zxwiz-chips" data-chips="' . esc_attr( $key ) . '">';
		$vals = array();
		foreach ( $choices as $ck => $cv ) {
			$c      = is_array( $cv ) ? (string) $ck : (string) $cv;
			$vals[] = $c;
			echo '<button type="button" class="zxwiz-chip' . ( 0 === strcasecmp( $c, $cur ) ? ' on' : '' ) . '" data-v="' . esc_attr( $c ) . '"' . ( is_array( $cv ) ? ' data-s="' . esc_attr( implode( ' ', $cv ) ) . '"' : '' ) . '>' . esc_html( $c ) . '</button>';
		}
		echo '<input type="text" class="zxwiz-other" placeholder="Anders…"' . ( 'merk' === $key ? ' list="zxwiz-brands"' : '' ) . ' value="' . esc_attr( in_array( $cur, $vals, true ) ? '' : $cur ) . '"></div>';
		echo '<input type="hidden" name="zeplanix[' . esc_attr( $key ) . ']" value="' . esc_attr( $cur ) . '">';
	};
	$inp = function ( $key, $type = 'text', $ph = '', $extra = '' ) use ( $v, $f ) {
		echo wp_kses( '<label class="zxwiz-f" data-k="' . esc_attr( $key ) . '"><span>' . esc_html( $f[ $key ][0] ) . '</span><input type="' . esc_attr( $type ) . '" name="zeplanix[' . esc_attr( $key ) . ']" value="' . esc_attr( $v( $key ) ) . '" placeholder="' . esc_attr( $ph ) . '" ' . $extra . '></label>', zeplanix_kses_html() );
	};
	?>
<div class="wrap zxwiz"><hr class="wp-header-end"><?php /* 2.1.11: WordPress-meldingen boven het donkere kader */ ?>
	<div class="zxwiz-top">
		<div>
			<span class="zxwiz-kick"><?php echo esc_html( zeplanix_brand() ); ?></span>
			<h1><?php echo esc_html( $t_titel ); ?></h1>
		</div>
		<?php if ( $id ) : ?><a class="zxwiz-ghost" href="<?php echo esc_url( get_permalink( $id ) ); ?>" target="_blank">Bekijk op de site ↗</a><?php endif; ?>
	</div>
	<?php if ( $saved ) : ?>
		<div class="zxwiz-ok"><?php echo esc_html( 'draft' === $saved ? 'Opgeslagen als concept.' : ( 'pending' === $saved ? 'Ingediend ter beoordeling. Een beheerder zet het voertuig online.' : ( 'auto' === $wn[0] ? 'Gepubliceerd! De wagen staat online.' : 'Gepubliceerd! Het voertuig staat online.' ) ) ); ?> <a href="<?php echo esc_url( get_permalink( $id ) ); ?>" target="_blank"><?php echo 'auto' === $wn[0] ? 'Bekijk de wagen ↗' : 'Bekijk het voertuig ↗'; ?></a> · <a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT . '&page=zeplanix-wizard' ) ); ?>"><?php echo 'auto' === $wn[0] ? 'Nog een wagen toevoegen' : 'Nog een voertuig toevoegen'; ?></a></div>
	<?php endif; ?>

	<ol class="zxwiz-steps">
		<li class="on" data-s="1"><b>1</b>Foto's</li>
		<li data-s="2"><b>2</b><?php echo esc_html( $t_stap ); ?></li>
		<li data-s="3"><b>3</b>Techniek</li>
		<li data-s="4"><b>4</b>Opties</li>
		<li data-s="5"><b>5</b>Tekst &amp; publiceren</li>
	</ol>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="zxwiz-form" id="zxwiz-form" data-soort="<?php echo esc_attr( '' === $sv ? 'auto' : $sv ); ?>">
		<?php wp_nonce_field( 'zeplanix_wizard' ); ?>
		<input type="hidden" name="action" value="zeplanix_wizard_save">
		<input type="hidden" name="car" value="<?php echo (int) $id; ?>">
		<input type="hidden" name="gallery" id="zxwiz-gal-ids" value="<?php echo esc_attr( implode( ',', $gallery ) ); ?>">

		<!-- 1 FOTO'S -->
		<section class="zxwiz-step on" data-s="1">
			<h2>Foto's</h2>
			<p class="zxwiz-sub">Sleep je foto's hierheen of klik om te kiezen. Sleep daarna om de volgorde te wijzigen: de eerste foto is de hoofdfoto.</p>
			<label class="zxwiz-drop" id="zxwiz-drop">
				<input type="file" id="zxwiz-file" accept="image/*" multiple hidden>
				<span class="zxwiz-drop-in"><svg viewBox="0 0 24 24"><path d="M12 16V4M7 9l5-5 5 5M4 16v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"/></svg><b>Foto's hierheen slepen</b><em>of klik om te kiezen · JPG, PNG, WEBP</em></span>
			</label>
			<ul class="zxwiz-gal" id="zxwiz-gal">
				<?php foreach ( $gallery as $aid ) : ?>
					<li data-id="<?php echo (int) $aid; ?>"><img src="<?php echo esc_url( wp_get_attachment_image_url( $aid, 'medium' ) ); ?>" alt=""><button type="button" class="zxwiz-x" aria-label="Verwijderen">×</button></li>
				<?php endforeach; ?>
			</ul>
			<p><button type="button" class="zxwiz-ghost" id="zxwiz-lib">Kies uit mediabibliotheek</button></p>
			<?php do_action( 'zeplanix_wizard_photos', $id ); // 2.2.13: o.a. 360°-weergave (Zeplanix One Pro) ?>
		</section>

		<!-- 2 WAGEN & PRIJS -->
		<section class="zxwiz-step" data-s="2">
			<h2><?php echo esc_html( $t_stap ); ?></h2>
			<div class="zxwiz-grid">
				<div class="zxwiz-f is-wide zxwiz-soort"<?php echo count( $keuzes ) < 2 ? ' hidden' : ''; ?>><span>Soort voertuig</span>
					<div class="zxwiz-seg">
						<?php foreach ( $keuzes as $ov => $ol ) { echo '<label><input type="radio" name="zeplanix[soort]" value="' . esc_attr( $ov ) . '"' . checked( $sv, (string) $ov, false ) . '><span>' . esc_html( $ol ) . '</span></label>'; } ?>
					</div>
				</div>
				<div class="zxwiz-f is-wide zxwiz-boot" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:12px"<?php echo 'boot' === $sv ? '' : ' hidden'; ?>>
					<?php foreach ( array( 'lengte' => 'bv. 24,5', 'breedte_m' => 'bv. 6,2', 'motoren' => 'bv. 2 × MAN 1.400 pk', 'gasten' => 'bv. 8', 'hutten' => 'bv. 4', 'ligplaats' => 'bv. Nieuwpoort' ) as $bk => $bph ) { $inp( $bk, in_array( $bk, array( 'motoren', 'ligplaats' ), true ) ? 'text' : 'text', $bph, in_array( $bk, array( 'motoren', 'ligplaats' ), true ) ? '' : 'inputmode="decimal"' ); } ?>
				</div>
				<?php $units = array(); foreach ( zeplanix_soorten() as $sk => $sd ) { $units[ 'auto' === $sk ? '' : $sk ] = $sd[6]; } ?>
				<div class="zxwiz-uren"<?php echo isset( $units[ (string) $sv ] ) && 'uren' === $units[ (string) $sv ] ? '' : ' hidden'; ?>><?php $inp( 'uren', 'text', 'bv. 650', 'inputmode="decimal"' ); ?></div>
				<div class="zxwiz-f is-wide" data-k="merk"><span>Merk</span><?php $chips( 'merk', $per( 'merk' ), $v( 'merk' ) ); ?><datalist id="zxwiz-brands"><?php foreach ( zeplanix_soort_lijst( $sv, 'merk' ) as $bm ) { echo '<option value="' . esc_attr( $bm ) . '">'; } ?></datalist></div>
				<label class="zxwiz-f"><span><?php echo esc_html( $f['model'][0] ); ?></span><input type="text" name="zeplanix[model]" id="zxwiz-model" list="zxwiz-models" autocomplete="off" value="<?php echo esc_attr( $v( 'model' ) ); ?>" placeholder="Kies eerst een merk"><datalist id="zxwiz-models"></datalist></label>
				<div class="zxwiz-f is-wide zxwiz-mwrap" id="zxwiz-mwrap" hidden><span>Modellen van <b id="zxwiz-mbrand"></b> <em>(klik om te kiezen, of typ zelf)</em></span><div class="zxwiz-chips" id="zxwiz-mchips"></div></div>
				<?php $inp( 'uitvoering', 'text', 'bv. AMG Line 4MATIC' ); ?>
				<?php $inp( 'bouwjaar', 'number', '2023', 'min="1990" max="2100"' ); ?>
				<?php $inp( 'inschrijving', 'text', 'bv. 03/2023' ); ?>
				<div class="zxwiz-km"><?php $inp( 'km', 'number', 'bv. 25000' ); ?></div>
				<label class="zxwiz-f is-price"><span>Prijs (€)</span><input type="number" name="zeplanix[prijs]" value="<?php echo esc_attr( $v( 'prijs' ) ); ?>" placeholder="bv. 54950"></label>
				<?php $inp( 'oude_prijs', 'number', 'optioneel' ); ?>
				<?php do_action( 'zeplanix_wizard_price_fields', $v, $f ); // Zeplanix One Pro: stock/consignatie, vestiging en financiering ?>
				<label class="zxwiz-f"><span>BTW</span><select name="zeplanix[btw]"><?php foreach ( $f['btw'][3] as $ov => $ol ) { echo '<option value="' . esc_attr( $ov ) . '"' . selected( $v( 'btw' ), $ov, false ) . '>' . esc_html( $ol ) . '</option>'; } ?></select></label>
				<?php $zeplanix_wm = (array) apply_filters( 'zeplanix_wizard_modi', zeplanix_modi() ); /* 2.0.4: Zeplanix Rent heeft een eigen editor voor huurvoertuigen */ ?>
				<?php if ( count( $zeplanix_wm ) > 2 || ! in_array( (string) $v( 'modus' ), array( '', 'pauze' ), true ) ) : $mo = (string) $v( 'modus' ); ?>
				<div class="zxwiz-f is-wide"><span>Werkwijze</span>
					<div class="zxwiz-seg">
						<?php foreach ( $zeplanix_wm as $ov => $ol ) { echo '<label><input type="radio" name="zeplanix[modus]" value="' . esc_attr( $ov ) . '"' . checked( $mo, $ov, false ) . '><span>' . esc_html( $ol ) . '</span></label>'; } ?>
					</div>
				</div>
				<?php do_action( 'zeplanix_wizard_after_modus', $id ); ?>
				<?php else : ?>
				<input type="hidden" name="zeplanix[modus]" value=""><label class="zxwiz-f zxwiz-switch"><input type="checkbox" name="zeplanix[modus]" value="pauze" <?php checked( $v( 'modus' ), 'pauze' ); ?>><i></i><span>Tijdelijk niet beschikbaar (niet tonen in het aanbod)</span></label>
				<?php endif; ?>
				<div class="zxwiz-f is-wide"><span>Status</span>
					<div class="zxwiz-seg">
						<?php
						$st = $v( 'status' ) ? $v( 'status' ) : 'te-koop';
						foreach ( $f['status'][3] as $ov => $ol ) {
							echo '<label><input type="radio" name="zeplanix[status]" value="' . esc_attr( $ov ) . '"' . checked( $st, $ov, false ) . '><span class="is-' . esc_attr( $ov ) . '">' . esc_html( $ol ) . '</span></label>';
						}
						?>
					</div>
				</div>
				<label class="zxwiz-f zxwiz-switch"><input type="checkbox" name="zeplanix[uitgelicht]" value="1" <?php checked( $v( 'uitgelicht' ), '1' ); ?>><i></i><span>Uitgelicht (bovenaan in het aanbod)</span></label>
				<?php $inp( 'garantie', 'text', zeplanix_opt( 'garantie' ) ); ?>
				<?php $inp( 'carpass', 'url', 'https://public.car-pass.be/…' ); ?>
				<?php $inp( 'stock', 'text', 'intern' ); ?>
				<?php $inp( 'vin', 'text', 'intern, bv. WBA…' ); ?>
				<?php $inp( 'kenteken', 'text', 'intern' ); ?>
			</div>
		</section>

		<!-- 3 TECHNIEK -->
		<section class="zxwiz-step" data-s="3">
			<h2>Techniek</h2>
			<div class="zxwiz-grid">
				<div class="zxwiz-f is-wide" data-k="brandstof"><span class="zxwiz-lbl">Brandstof</span><?php $chips( 'brandstof', $per( 'brandstof' ), $v( 'brandstof' ) ); ?></div>
				<div class="zxwiz-f is-wide" data-k="transmissie"><span class="zxwiz-lbl">Transmissie</span><?php $chips( 'transmissie', $per( 'transmissie' ), $v( 'transmissie' ) ); ?></div>
				<div class="zxwiz-f is-wide" data-k="carrosserie"><span class="zxwiz-lbl">Carrosserie</span><?php $chips( 'carrosserie', $per( 'carrosserie' ), $v( 'carrosserie' ) ); ?></div>
				<div class="zxwiz-f is-wide" data-k="aandrijving"><span class="zxwiz-lbl">Aandrijving</span><?php $chips( 'aandrijving', $per( 'aandrijving' ), $v( 'aandrijving' ) ); ?></div>
				<div class="zxwiz-f is-wide"><span>Conditie</span><?php $chips( 'conditie', $f['conditie'][3], $v( 'conditie' ) ? $v( 'conditie' ) : 'Gebruikt' ); ?></div>
				<label class="zxwiz-f" data-k="vermogen"><span>Vermogen (kW)</span><input type="number" name="zeplanix[vermogen]" id="zxwiz-kw" value="<?php echo esc_attr( $v( 'vermogen' ) ); ?>" placeholder="bv. 190"><em class="zxwiz-hint" id="zxwiz-pk"></em></label>
				<?php $inp( 'motorinhoud', 'number', 'cc' ); ?>
				<?php $inp( 'batterij', 'number', 'kWh (EV / plug-in)' ); ?>
				<?php $inp( 'bereik', 'number', 'km (EV)' ); ?>
				<?php $inp( 'kleur', 'text', 'bv. Obsidiaanzwart metallic' ); ?>
				<?php $inp( 'interieur', 'text', 'bv. Zwart leder' ); ?>
				<?php $inp( 'deuren', 'number', '' ); ?>
				<?php $inp( 'zitplaatsen', 'number', '' ); ?>
				<?php $inp( 'eigenaars', 'number', '' ); ?>
				<label class="zxwiz-f zxwiz-switch"><input type="checkbox" name="zeplanix[onderhoud]" value="1" <?php checked( $v( 'onderhoud' ), '1' ); ?>><i></i><span>Volledige onderhoudshistoriek</span></label>
				<label class="zxwiz-f zxwiz-switch"><input type="checkbox" name="zeplanix[ongevalvrij]" value="1" <?php checked( $v( 'ongevalvrij' ), '1' ); ?>><i></i><span>Ongevalvrij</span></label>
				<label class="zxwiz-f zxwiz-switch"><input type="checkbox" name="zeplanix[rijklaar]" value="1" <?php checked( $v( 'rijklaar' ), '1' ); ?>><i></i><span>Rijklaar (gekeurd, klaar voor aflevering)</span></label>
				<?php $inp( 'co2', 'number', 'g/km' ); ?>
				<?php $inp( 'euronorm', 'text', 'bv. Euro 6d' ); ?>
				<?php $inp( 'video', 'url', 'YouTube-link (optioneel)' ); ?>
			</div>
		</section>

		<!-- 4 OPTIES -->
		<section class="zxwiz-step" data-s="4">
			<h2>Opties &amp; uitrusting</h2>
			<p class="zxwiz-sub">Klik om aan of uit te zetten. Eigen optie? Typ ze hieronder en druk op Enter. <b id="zxwiz-optcount"></b></p>
			<?php wp_add_inline_script( 'zeplanix-wizard', 'window.zeplanixWizTxt=' . wp_json_encode( $wtxt ) . ';', 'before' ); ?>
			<div class="zxwiz-optgrid" id="zxwiz-opts">
				<?php
				$optper = array();
				foreach ( $ss as $sk ) {
					foreach ( zeplanix_soort_profiel( $sk )['opties'] as $o ) {
						$optper[ $o ][] = $sk;
					}
				}
				foreach ( $opts as $o ) {
					$optper[ $o ] = array( '*' ); // al gekozen: altijd tonen
				}
				foreach ( $optper as $o => $os ) :
					$o = (string) $o;
					?>
					<button type="button" class="zxwiz-opt<?php echo in_array( $o, $opts, true ) ? ' on' : ''; ?>" data-v="<?php echo esc_attr( $o ); ?>" data-s="<?php echo esc_attr( implode( ' ', $os ) ); ?>"><?php echo esc_html( $o ); ?></button>
				<?php endforeach; ?>
			</div>
			<input type="text" class="zxwiz-addopt" id="zxwiz-addopt" placeholder="+ Eigen optie toevoegen en Enter">
			<textarea name="opties" id="zxwiz-opties" hidden><?php echo esc_textarea( implode( "\n", $opts ) ); ?></textarea>
		</section>

		<!-- 5 TEKST & PUBLICEREN -->
		<section class="zxwiz-step" data-s="5">
			<h2>Tekst &amp; publiceren</h2>
			<div class="zxwiz-grid">
				<label class="zxwiz-f is-wide"><span>Advertentietitel <em>(leeg = Merk + Model + Uitvoering)</em></span><input type="text" name="titel" id="zxwiz-titel" value="<?php echo esc_attr( $p ? $p->post_title : '' ); ?>" placeholder="bv. Mercedes-Benz GLC 300 e AMG Line | Pano | Burmester"></label>
				<label class="zxwiz-f is-wide"><span>Beschrijving <button type="button" class="zxwiz-mini" id="zxwiz-gen">Tekst voorstellen</button></span><textarea name="beschrijving" id="zxwiz-desc" rows="9"><?php echo esc_textarea( $p ? $p->post_content : '' ); ?></textarea></label>
				<?php zeplanix_translation_fields( $id, 'zxwiz-f' ); ?>
			</div>
			<div class="zxwiz-preview" id="zxwiz-preview"></div>
		</section>

		<div class="zxwiz-nav">
			<button type="button" class="zxwiz-ghost" id="zxwiz-prev">← Vorige</button>
			<span class="zxwiz-spacer"></span>
			<button type="submit" name="publish" value="draft" class="zxwiz-ghost">Opslaan als concept</button>
			<button type="button" class="zxwiz-btn" id="zxwiz-next">Volgende →</button>
			<button type="submit" name="publish" value="publish" class="zxwiz-btn is-go" id="zxwiz-pub"><?php echo esc_html( ! zeplanix_wizard_can_publish() && ! ( $p instanceof WP_Post && 'publish' === $p->post_status ) ? 'Ter beoordeling indienen' : ( $id ? 'Opslaan & publiceren' : 'Publiceren' ) ); // 2.2.3: zonder publiceerrecht ?></button>
		</div>
	</form>
</div>
	<?php
}

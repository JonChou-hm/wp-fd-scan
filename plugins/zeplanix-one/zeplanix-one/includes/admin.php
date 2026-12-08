<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------------------------------------------------------------
 * Invoerscherm van een wagen
 * ------------------------------------------------------------- */
add_action( 'add_meta_boxes', function () {
	add_meta_box( 'zeplanix_data', zeplanix_brand() . ' · Wagengegevens', 'zeplanix_box_data', ZEPLANIX_PT, 'normal', 'high' );
	add_meta_box( 'zeplanix_photos', zeplanix_brand() . " · Foto's (sleep om de volgorde te wijzigen)", 'zeplanix_box_photos', ZEPLANIX_PT, 'normal', 'high' );
	add_meta_box( 'zeplanix_opts', zeplanix_brand() . ' · Opties & uitrusting', 'zeplanix_box_opts', ZEPLANIX_PT, 'normal', 'default' );
	add_meta_box( 'zeplanix_en', zeplanix_brand() . ' · Vertalingen', 'zeplanix_box_en', ZEPLANIX_PT, 'normal', 'default' );
	add_meta_box( 'zeplanix_req', 'Aanvraag', 'zeplanix_box_request', 'zeplanix_aanvraag', 'normal', 'high' );
} );

function zeplanix_box_data( $post ) {
	wp_nonce_field( 'zeplanix_save', 'zeplanix_nonce' );
	$groups = array(
		'verkoop'  => 'Verkoop',
		'wagen'    => 'Wagen',
		'techniek' => 'Techniek & uiterlijk',
		'boot'     => 'Boot en draaiuren',
		'ident'    => 'Identificatie (intern)',
		'media'    => 'Links',
	);
	$groups = (array) apply_filters( 'zeplanix_field_groups', $groups ); // Zeplanix One Pro: tabblad Intern
	echo '<div class="zeplanix-admin">';
	echo '<nav class="zeplanix-tabs">';
	$first = true;
	foreach ( $groups as $g => $label ) {
		echo '<button type="button" class="zeplanix-tab' . ( $first ? ' on' : '' ) . '" data-g="' . esc_attr( $g ) . '">' . esc_html( $label ) . '</button>';
		$first = false;
	}
	echo '</nav>';
	$first = true;
	foreach ( $groups as $g => $label ) {
		echo '<div class="zeplanix-pane' . ( $first ? ' on' : '' ) . '" data-g="' . esc_attr( $g ) . '"><div class="zeplanix-fgrid">';
		$first = false;
		foreach ( zeplanix_fields() as $k => $f ) {
			if ( $f[4] !== $g ) {
				continue;
			}
			$v  = get_post_meta( $post->ID, '_zeplanix_' . $k, true );
			$id = 'zeplanix_' . $k;
			echo '<label class="zeplanix-f zeplanix-f-' . esc_attr( $f[2] ) . '" for="' . esc_attr( $id ) . '"><span>' . esc_html( $f[0] ) . '</span>';
			switch ( $f[2] ) {
				case 'select':
					echo '<select id="' . esc_attr( $id ) . '" name="zeplanix[' . esc_attr( $k ) . ']">';
					foreach ( $f[3] as $ov => $ol ) {
						echo '<option value="' . esc_attr( $ov ) . '"' . selected( (string) $v, (string) $ov, false ) . '>' . esc_html( $ol ) . '</option>';
					}
					echo '</select>';
					break;
				case 'list':
					echo '<input type="text" id="' . esc_attr( $id ) . '" name="zeplanix[' . esc_attr( $k ) . ']" value="' . esc_attr( $v ) . '" list="' . esc_attr( $id ) . '_l" autocomplete="off">';
					echo '<datalist id="' . esc_attr( $id ) . '_l">';
					$lst = in_array( $k, array( 'merk', 'carrosserie', 'brandstof', 'transmissie', 'aandrijving' ), true ) && function_exists( 'zeplanix_soort_lijst' ) ? zeplanix_soort_lijst( (string) get_post_meta( $post->ID, '_zeplanix_soort', true ), $k ) : $f[3]; // 2.0.1: keuzes van deze soort
					foreach ( ( $lst ? $lst : $f[3] ) as $ol ) {
						echo '<option value="' . esc_attr( $ol ) . '">';
					}
					echo '</datalist>';
					break;
				case 'checkbox':
					echo '<input type="checkbox" id="' . esc_attr( $id ) . '" name="zeplanix[' . esc_attr( $k ) . ']" value="1"' . checked( $v, '1', false ) . '>';
					break;
				case 'number':
					echo '<input type="number" step="any" min="0" id="' . esc_attr( $id ) . '" name="zeplanix[' . esc_attr( $k ) . ']" value="' . esc_attr( $v ) . '">';
					break;
				case 'url':
					echo '<input type="url" id="' . esc_attr( $id ) . '" name="zeplanix[' . esc_attr( $k ) . ']" value="' . esc_attr( $v ) . '" placeholder="https://">';
					break;
				default:
					$ph = 'garantie' === $k ? zeplanix_opt( 'garantie' ) : '';
					echo '<input type="text" id="' . esc_attr( $id ) . '" name="zeplanix[' . esc_attr( $k ) . ']" value="' . esc_attr( $v ) . '" placeholder="' . esc_attr( $ph ) . '">';
			}
			echo '</label>';
		}
		echo '</div></div>';
	}
	$extra = zeplanix_extra_specs( $post->ID );
	if ( $extra ) {
		echo '<p class="zeplanix-note"><strong>Extra gegevens uit Motors:</strong> ';
		$bits = array();
		foreach ( $extra as $l => $val ) {
			$bits[] = esc_html( $l . ': ' . $val );
		}
		echo wp_kses( implode( ' · ', $bits ) . '</p>', zeplanix_kses_html() );
	}
	echo '<p class="zeplanix-note">Titel = de volledige advertentietitel (bovenaan). De beschrijving schrijf je in het grote tekstvak.</p>';
	echo '</div>';
}

function zeplanix_box_photos( $post ) {
	$ids = zeplanix_gallery_ids( $post->ID );
	echo '<div class="zeplanix-admin"><ul class="zeplanix-gal" id="zeplanix-gal">';
	foreach ( $ids as $aid ) {
		$src = wp_get_attachment_image_url( $aid, 'thumbnail' );
		if ( $src ) {
			echo '<li data-id="' . esc_attr( $aid ) . '"><img src="' . esc_url( $src ) . '" alt=""><button type="button" class="zeplanix-x" aria-label="Verwijderen">×</button></li>';
		}
	}
	echo '</ul><input type="hidden" name="zeplanix_gallery" id="zeplanix-gal-ids" value="' . esc_attr( implode( ',', $ids ) ) . '">';
	echo '<p><button type="button" class="button button-primary" id="zeplanix-gal-add">Foto\'s toevoegen</button> <span class="zeplanix-note">De eerste foto is de hoofdfoto (ook in het aanbod en bij delen op sociale media). Gebruik liefst foto\'s in 16:9.</span></p></div>';
}

function zeplanix_box_opts( $post ) {
	$o      = implode( "\n", zeplanix_options_list( $post->ID ) );
	$common = array( 'Panoramadak', 'Head-up display', '360° camera', 'Achteruitrijcamera', 'Adaptive Cruise Control', 'Keyless entry', 'Luchtvering', 'Burmester', 'Harman Kardon', 'Stoelverwarming', 'Stoelventilatie', 'Stoelmassage', 'Stuurwielverwarming', 'Elektrische koffer', 'Trekhaak', 'Sfeerverlichting', 'Apple Carplay', 'Android Auto', 'Draadloos laden', 'Navigatiesysteem', 'LED verlichting', 'Matrix LED', 'Lederen bekleding', 'Sportpakket', 'AMG Line', 'Dodehoekdetectie', 'Lane Keeping Assist', 'Parkeersensoren', 'Parkeerassistent', 'Getinte ramen', 'Lichtmetalen velgen', 'Elektrische stoelverstelling', 'Memory-zetels', 'Climate control' );
	if ( function_exists( 'zeplanix_soort_profiel' ) && '' !== (string) get_post_meta( $post->ID, '_zeplanix_soort', true ) ) {
		$common = zeplanix_soort_profiel( (string) get_post_meta( $post->ID, '_zeplanix_soort', true ) )['opties']; // 2.0.1: opties van deze soort
	}
	echo '<div class="zeplanix-admin"><p class="zeplanix-note">Eén optie per regel. Klik op een knop om snel toe te voegen.</p><div class="zeplanix-chips">';
	foreach ( $common as $c ) {
		echo '<button type="button" class="zeplanix-chip" data-v="' . esc_attr( $c ) . '">+ ' . esc_html( $c ) . '</button>';
	}
	echo '</div><textarea name="zeplanix_opties" id="zeplanix-opties" rows="10">' . esc_textarea( $o ) . '</textarea></div>';
}

function zeplanix_box_en( $post ) {
	echo '<div class="zeplanix-admin">';
	if ( ! zeplanix_target_langs() ) {
		echo '<p class="zeplanix-note">Zet extra talen aan bij Wagens &gt; Functies om hier vertalingen te zien.</p>';
	}
	zeplanix_translation_fields( $post->ID, 'zeplanix-f' );
	echo '</div>';
}

add_action( 'save_post_' . ZEPLANIX_PT, function ( $post_id ) {
	if ( ! isset( $_POST['zeplanix_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['zeplanix_nonce'] ) ), 'zeplanix_save' ) ) {
		return;
	}
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$in = isset( $_POST['zeplanix'] ) ? (array) map_deep( wp_unslash( $_POST['zeplanix'] ), 'sanitize_textarea_field' ) : array();
	foreach ( zeplanix_fields() as $k => $f ) {
		if ( 'intern' === $f[4] && ! array_key_exists( $k, $in ) ) {
			continue;
		}
		$v = isset( $in[ $k ] ) ? $in[ $k ] : '';
		switch ( $f[2] ) {
			case 'number':
				$v = '' === trim( (string) $v ) ? '' : (string) ( 0 + str_replace( ',', '.', preg_replace( '/[^\d,.]/', '', (string) $v ) ) );
				break;
			case 'url':
				$v = esc_url_raw( $v );
				break;
			case 'checkbox':
				$v = $v ? '1' : '';
				break;
			default:
				$v = sanitize_text_field( $v );
		}
		update_post_meta( $post_id, '_zeplanix_' . $k, $v );
	}
	$ids = isset( $_POST['zeplanix_gallery'] ) ? array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['zeplanix_gallery'] ) ) ) ) ) : array();
	update_post_meta( $post_id, '_zeplanix_gallery', array_values( $ids ) );
	if ( $ids ) {
		set_post_thumbnail( $post_id, $ids[0] );
	}
	if ( isset( $_POST['zeplanix_opties'] ) ) {
		update_post_meta( $post_id, '_zeplanix_opties', sanitize_textarea_field( wp_unslash( $_POST['zeplanix_opties'] ) ) );
	}
	zeplanix_save_translations( $post_id, zeplanix_post_fields( array( 'tr' ), array( 'tr' ), 'zeplanix_save', 'zeplanix_nonce' ) );
	update_post_meta( $post_id, '_zeplanix_ok', '1' );
	do_action( 'zeplanix_car_saved', $post_id );
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	$s = get_current_screen();
	if ( ! $s ) {
		return;
	}
	if ( in_array( $s->post_type, array( ZEPLANIX_PT, 'zeplanix_aanvraag' ), true ) || false !== strpos( $hook, 'zeplanix' ) ) {
		wp_enqueue_style( 'zeplanix-admin', ZEPLANIX_URL . 'assets/admin.css', array(), ZEPLANIX_VERSION );
		wp_enqueue_style( 'zeplanix-admin-pages', ZEPLANIX_URL . 'assets/admin-pages.css', array( 'zeplanix-admin' ), ZEPLANIX_VERSION );
		if ( false !== strpos( $hook, 'zeplanix-settings' ) || false !== strpos( $hook, 'zeplanix-modules' ) ) {
			wp_enqueue_script( 'zeplanix-vapp', ZEPLANIX_URL . 'assets/vapp.js', array(), ZEPLANIX_VERSION, true );
		}
		if ( false !== strpos( $hook, 'zeplanix-settings' ) ) {
			wp_enqueue_media();
			wp_enqueue_script( 'zeplanix-admin', ZEPLANIX_URL . 'assets/admin.js', array( 'jquery' ), ZEPLANIX_VERSION, true );
		}
		if ( ZEPLANIX_PT === $s->post_type && 'post' === $s->base ) {
			wp_enqueue_media();
			wp_enqueue_script( 'zeplanix-admin', ZEPLANIX_URL . 'assets/admin.js', array( 'jquery', 'jquery-ui-sortable' ), ZEPLANIX_VERSION, true );
		}
	}
} );

/* ---------------------------------------------------------------
 * Kolommen in de lijst met wagens
 * ------------------------------------------------------------- */
add_filter( 'manage_' . ZEPLANIX_PT . '_posts_columns', function ( $c ) {
	$n = array();
	foreach ( $c as $k => $v ) {
		if ( 'title' === $k ) {
			$n['zeplanix_foto'] = 'Foto';
		}
		/* kolommen van andere plugins (Yoast, WP Rocket, weergaven) weglaten: zo blijft de titel leesbaar */
		if ( preg_match( '/wpseo|rocket|views|jetpack|stats|^author$|^comments$/i', $k ) ) {
			continue;
		}
		$n[ $k ] = $v;
		if ( 'title' === $k ) {
			$n['zeplanix_prijs']  = 'Prijs';
			$n['zeplanix_status'] = 'Status';
			$n['zeplanix_km']     = 'Km';
			$n['zeplanix_jaar']   = 'Bouwjaar';
			$n = (array) apply_filters( 'zeplanix_list_columns_after_title', $n ); // Zeplanix One Pro: kolom stock / consignatie
		}
	}
	return $n;
}, 999 );

/* Lijst altijd compact tonen (geen beschrijvingstekst onder de titel) en de titel genoeg ruimte geven. */
add_filter( 'get_user_option_edit_' . ZEPLANIX_PT . '_per_page', function ( $v ) {
	return $v ? $v : 30;
} );
/* 2.2.27: geen keuzeknop lijst/uittreksel voor voertuigen (zonder $_GET/$_REQUEST te wijzigen); het berichttype heeft geen uittreksel. */
add_filter( 'view_mode_post_types', function ( $types ) {
	unset( $types[ ZEPLANIX_PT ] );
	return $types;
} );
add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'edit.php' !== $hook || ! get_current_screen() || ZEPLANIX_PT !== get_current_screen()->post_type ) {
		return;
	}
	wp_enqueue_style( 'zeplanix-admin-list', ZEPLANIX_URL . 'assets/admin-list.css', array(), ZEPLANIX_VERSION ); // 2.2.27: vast bestand i.p.v. inline
}, 20 );

add_action( 'manage_' . ZEPLANIX_PT . '_posts_custom_column', function ( $col, $id ) {
	switch ( $col ) {
		case 'zeplanix_foto':
			$g = zeplanix_gallery_ids( $id );
			if ( $g ) {
				echo wp_kses( wp_get_attachment_image( $g[0], array( 90, 60 ), false, array( 'class' => 'zeplanix-col-thumb' ) ), zeplanix_kses_html() ); // 2.2.9: opmaak via CSS, uitvoer via wp_kses
			}
			break;
		case 'zeplanix_prijs':
			echo esc_html( zeplanix_price( zeplanix_get( $id, 'prijs' ) ) );
			break;
		case 'zeplanix_status':
			$s = zeplanix_status( $id );
			$c = array( 'te-koop' => '#16a34a', 'gereserveerd' => '#d97706', 'verkocht' => '#dc2626' );
			echo '<span style="display:inline-block;padding:3px 9px;border-radius:99px;color:#fff;font-weight:600;font-size:12px;background:' . esc_attr( isset( $c[ $s ] ) ? $c[ $s ] : '#555' ) . '">' . esc_html( ucfirst( str_replace( '-', ' ', $s ) ) ) . '</span>';
			break;
		case 'zeplanix_km':
			$k = zeplanix_get( $id, 'km' );
			echo $k ? esc_html( zeplanix_num( $k ) ) : '';
			break;
		case 'zeplanix_jaar':
			echo esc_html( zeplanix_get( $id, 'bouwjaar' ) );
			break;
	}
}, 10, 2 );

/* ---------------------------------------------------------------
 * Proefrit-aanvragen
 * ------------------------------------------------------------- */
function zeplanix_box_request( $post ) {
	if ( function_exists( 'zeplanix_lead_type' ) && function_exists( 'zeplanix_lead_details' ) && 'proefrit' !== zeplanix_lead_type( $post->ID ) ) {
		zeplanix_lead_details( $post ); // 1.43.0: bod, inruil, bericht aan verkoper
		return;
	}
	$m    = get_post_meta( $post->ID );
	$rows = array(
		'Wagen'    => isset( $m['_zeplanix_r_wagen'][0] ) ? $m['_zeplanix_r_wagen'][0] : '',
		'Dag'      => isset( $m['_zeplanix_r_dag'][0] ) ? $m['_zeplanix_r_dag'][0] : '',
		'Tijdstip' => isset( $m['_zeplanix_r_uur'][0] ) ? $m['_zeplanix_r_uur'][0] : '',
		'Naam'     => isset( $m['_zeplanix_r_naam'][0] ) ? $m['_zeplanix_r_naam'][0] : '',
		'Telefoon' => isset( $m['_zeplanix_r_tel'][0] ) ? $m['_zeplanix_r_tel'][0] : '',
		'E-mail'   => isset( $m['_zeplanix_r_mail'][0] ) ? $m['_zeplanix_r_mail'][0] : '',
		'Inruil'   => ! empty( $m['_zeplanix_r_inruil'][0] ) ? 'Ja' : 'Nee',
		'Bericht'  => isset( $m['_zeplanix_r_bericht'][0] ) ? $m['_zeplanix_r_bericht'][0] : '',
	);
	echo '<table class="widefat striped" style="max-width:640px">';
	foreach ( $rows as $l => $v ) {
		echo '<tr><th style="width:140px">' . esc_html( $l ) . '</th><td>' . wp_kses( nl2br( esc_html( $v ) ), array( 'br' => array() ) ) . '</td></tr>';
	}
	echo '</table>';
	if ( ! empty( $m['_zeplanix_r_tel'][0] ) ) {
		$nr = preg_replace( '/\D/', '', $m['_zeplanix_r_tel'][0] );
		$nr = zeplanix_intl_phone( $nr );
		$g = function ( $k ) use ( $m ) {
			return isset( $m[ '_zeplanix_r_' . $k ][0] ) ? $m[ '_zeplanix_r_' . $k ][0] : '';
		};
		$txt = zeplanix_owner_tr( 'Hallo {naam}, hierbij bevestigen wij uw proefrit met de {wagen} op {dag} om {uur}. Adres: {adres}. Tot dan! {bedrijf}', array( 'naam' => $g( 'naam' ), 'wagen' => $g( 'wagen' ), 'dag' => $g( 'dag' ), 'uur' => $g( 'uur' ), 'adres' => zeplanix_opt( 'adres' ), 'bedrijf' => zeplanix_opt( 'bedrijfsnaam' ) ) );
		echo '<p><a class="button button-primary" target="_blank" rel="noopener" href="' . esc_url( 'https://wa.me/' . $nr . '?text=' . rawurlencode( $txt ) ) . '">Bevestigen via WhatsApp</a></p>';
	}
}

add_filter( 'manage_zeplanix_aanvraag_posts_columns', function () {
	return array( 'cb' => '<input type="checkbox">', 'title' => 'Aanvraag', 'zeplanix_dag' => 'Dag & tijd', 'zeplanix_tel' => 'Telefoon', 'date' => 'Ontvangen' );
} );
add_action( 'manage_zeplanix_aanvraag_posts_custom_column', function ( $col, $id ) {
	if ( 'zeplanix_dag' === $col ) {
		echo esc_html( get_post_meta( $id, '_zeplanix_r_dag', true ) . ' · ' . get_post_meta( $id, '_zeplanix_r_uur', true ) );
	}
	if ( 'zeplanix_tel' === $col ) {
		echo esc_html( get_post_meta( $id, '_zeplanix_r_tel', true ) );
	}
}, 10, 2 );

/* ---------------------------------------------------------------
 * Instellingen
 * ------------------------------------------------------------- */
add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=' . ZEPLANIX_PT, 'Instellingen', 'Instellingen', 'manage_options', 'zeplanix-settings', 'zeplanix_settings_page' );
}, 20 );

function zeplanix_settings_page() {
	$secs = array(
		'bedrijf'  => array( 'Bedrijf & contact', 'user', 'Hoe klanten je bereiken. Deze gegevens verschijnen op elke wagenpagina.' ),
		'home'     => array( 'Homepage', 'home', 'De grote foto en tekst bovenaan je homepage ([zeplanix_hero]).' ),
		'verkoop'  => array( 'Verkoop & belofte', 'shield', 'Garantie en het blok "Onze belofte" op elke wagenpagina.' ),
		'proefrit' => array( 'Proefritten', 'clock', 'Wanneer klanten een proefrit kunnen aanvragen.' ),
		'uiterlijk' => array( 'Uiterlijk', 'palette', 'Weergave van je aanbod, kleuren en header.' ),
		'links'    => array( 'Links & pagina\'s', 'link', 'Waar de knoppen naartoe gaan.' ),
		'social'   => array( 'Sociale media', 'share', 'Je profielen, voor Google en de footer.' ),
		'privacy'  => array( 'Privacy & veiligheid', 'lock', 'Cookiebanner, statistieken en beveiliging.' ),
	);
	/* key => [label, type, uitleg, sectie] */
	$rows = array(
		'bedrijfsnaam'  => array( 'Naam van je zaak', 'text', 'Zoals klanten je kennen. Leeg = de naam van je website.', 'bedrijf' ),
		'logo'          => array( 'Logo van je zaak', 'image', 'Komt bovenaan op elke PDF-brochure. Gebruik de versie voor een witte achtergrond.', 'bedrijf' ),
		'whatsapp'      => array( 'WhatsApp-nummer', 'text', 'Internationaal, zonder +. Bv. 32470123456', 'bedrijf' ),
		'telefoon'      => array( 'Telefoon', 'text', 'Zoals het op je website getoond wordt.', 'bedrijf' ),
		'email'         => array( 'E-mail', 'text', 'Hier komen proefrit-aanvragen binnen.', 'bedrijf' ),
		'adres'         => array( 'Adres', 'text', 'Straat en nummer, postcode en gemeente.', 'bedrijf' ),
		'btw'           => array( 'Btw-nummer', 'text', 'Voor de bedrijfsgegevens die Google leest.', 'bedrijf' ),
		'land'          => array( 'Land', 'select', 'Stelt automatisch valuta, km of mijl, pk/kW en het historiekrapport in. Hieronder kun je elk onderdeel apart kiezen.', 'bedrijf' ),
		'valuta'        => array( 'Valuta', 'select', 'Hoe prijzen getoond worden. De plugin rekent niets om: vul je prijzen in deze munt in.', 'bedrijf' ),
		'afstand'       => array( 'Kilometerstand in', 'select', 'Km of mijl. De plugin rekent niets om: vul de stand in deze eenheid in.', 'bedrijf' ),
		'vermogen_toon' => array( 'Vermogen tonen als', 'select', 'Je vult het vermogen altijd in kW in; pk wordt automatisch berekend.', 'bedrijf' ),
		'rapport'       => array( 'Historiekrapport', 'select', 'De naam bij de link naar het rapport op elke wagenpagina (veld "Link historiekrapport" bij de wagen).', 'bedrijf' ),
		'seo_omschrijving' => array( 'Korte omschrijving van je zaak', 'textarea', 'Eén of twee zinnen voor zoekmachines en AI-assistenten (llms.txt). Bv. "Familiebedrijf in occasions sinds 1998."', 'bedrijf' ),
		'hero_beeld'    => array( 'Grote foto', 'image', 'Kies een foto uit je mediabibliotheek of upload een nieuwe, liefst 2560 px breed.', 'home' ),
		'hero_kicker'   => array( 'Kleine tekst boven de titel', 'text', 'Bv. "Garage Janssens · Gent". Leeg = naam van je zaak.', 'home' ),
		'hero_titel'    => array( 'Titel', 'text', 'Leeg = "Welkom bij" + naam van je zaak.', 'home' ),
		'usp_inspectie' => array( 'Toon "40-punten inspectie" onder de zoekbalk', 'checkbox', 'Alleen aanzetten als je elke wagen echt zo controleert.', 'home' ),
		'hero_tekst'    => array( 'Tekst', 'textarea', '', 'home' ),
		'garantie'      => array( 'Standaard garantietekst', 'text', 'Bv. 12 maanden garantie. Leeg = niet tonen.', 'verkoop' ),
		'aanbod_tekst'  => array( 'Tekst onder "Ons aanbod"', 'text', 'Leeg = geen tekst. Bv. "Zorgvuldig geselecteerde wagens, met garantie en Car-Pass."', 'verkoop' ),
		'toon_factuur'  => array( 'Toon "Officiële dealerfactuur"', 'checkbox', 'Bij de prijs op elke wagenpagina. Alleen aanzetten als je elke wagen met een officiële factuur verkoopt.', 'verkoop' ),
		'rapport_altijd' => array( 'Historiekrapport bij elke wagen vermelden', 'checkbox', 'Toont "Car-Pass inbegrepen" (of NAP, Histovec … volgens je land) ook als er bij de wagen nog geen link naar het rapport staat.', 'verkoop' ),
		'op_afspraak'   => array( 'Bezoek alleen op afspraak', 'checkbox', 'Toont "Steeds op afspraak" naast je adres op de wagenpagina.', 'verkoop' ),
		'belofte_tekst' => array( 'Tekst "Onze belofte"', 'textarea', '', 'verkoop' ),
		'belofte'       => array( 'Beloftepunten', 'textarea', 'Eén punt per regel.', 'verkoop' ),
		'uren'          => array( 'Uren voor proefritten', 'textarea', 'Eén dag per regel: dag=van-tot. 1 = maandag … 7 = zondag. Bv. 2=09:00-15:00', 'proefrit' ),
		'weergave'      => array( 'Standaardweergave aanbod', 'select', 'Bezoekers kunnen zelf wisselen.', 'uiterlijk' ),
		'breedte'       => array( 'Breedte van aanbod en homepage-slider', 'select', 'Automatisch: volle schermbreedte op een gewone pagina, maar binnen de kolom in Elementor, Divi, Bricks, een kolommenblok of naast een zijbalk.', 'uiterlijk' ),
		'lettertype'    => array( 'Lettertype', 'select', 'Met het lettertype van je thema past je aanbod bij je eigen huisstijl.', 'uiterlijk' ),
		'accent'        => array( 'Accentkleur van de website', 'color', 'Knoppen, labels en prijsaccenten op je site.', 'uiterlijk' ),
		'vakjes'        => array( 'Stijl van de gegevensvakjes', 'select', 'De vakjes met bouwjaar, km-stand, brandstof en transmissie op de wagenkaarten in je aanbod.', 'uiterlijk' ),
		'vakjes_bg'     => array( 'Vakjes: achtergrond', 'color', 'Alleen bij de stijl "Eigen kleuren".', 'uiterlijk' ),
		'vakjes_tekst'  => array( 'Vakjes: tekst', 'color', 'Alleen bij de stijl "Eigen kleuren".', 'uiterlijk' ),
		'vakjes_icoon'  => array( 'Vakjes: icoon', 'color', 'Alleen bij de stijl "Eigen kleuren".', 'uiterlijk' ),
		'accent_app'    => array( 'Accentkleur van de app', 'color', 'Het beheer van de plugin. Alleen jij ziet dit.', 'uiterlijk' ),
		'header'        => array( 'Moderne header', 'checkbox', 'Alleen voor het Kadence-thema: glazen menubalk, knoppen Bellen + WhatsApp en een volledig gsm-menu.', 'uiterlijk' ),
		'menu_lijsten'  => array( 'Lijsten van andere plugins in het menu', 'checkbox', 'Toon Merk, Model, Bouwjaar … van bv. Motors in het menu van de plugin. Standaard verborgen voor een rustig menu.', 'uiterlijk' ),
		'sjabloon'      => array( 'Eigen autopagina gebruiken', 'checkbox', 'In plaats van het sjabloon van je thema of een andere plugin.', 'uiterlijk' ),
		'aanbod_url'    => array( 'Aanbodpagina', 'text', 'De pagina met [zeplanix_aanbod].', 'links' ),
		'contact_url'   => array( 'Contactpagina', 'text', '', 'links' ),
		'privacy_url'   => array( 'Privacy- en cookiebeleid', 'text', '', 'links' ),
		'carpass_logo'  => array( 'Car-Pass-logo', 'image', 'Upload het logo of de Trusted Provider-sticker van Car-Pass. Het verschijnt op je wagenkaarten en wagenpagina\'s.', 'links' ),
		'instagram'     => array( 'Instagram', 'text', '', 'social' ),
		'facebook'      => array( 'Facebook', 'text', '', 'social' ),
		'cookiebanner'  => array( 'Eigen cookiebanner', 'checkbox', 'Zet daarna een andere cookieplugin (bv. iubenda) uit.', 'privacy' ),
		'cookie_marketing' => array( 'Keuze "Marketing" in de cookiebanner', 'checkbox', 'Alleen nodig als je Google Ads of Meta-advertenties gebruikt.', 'privacy' ),
		'statistieken'  => array( 'Eigen statistieken', 'checkbox', 'Anoniem en zonder cookies. Zie Statistieken in het menu.', 'privacy' ),
		'data_wissen'   => array( 'Alles wissen bij verwijderen', 'checkbox', 'Verwijder je de plugin (Plugins › Verwijderen), dan worden ook alle wagens (ook die van Motors: zelfde berichttype), aanvragen, statistieken en instellingen gewist. Foto\'s blijven in de mediabibliotheek. Standaard uit: je gegevens blijven bewaard.', 'privacy' ),
		'beveiliging'   => array( 'Beveiligingsheaders', 'checkbox', 'Schrijft HSTS, bescherming tegen klikkaping en meer in je .htaccess. Alleen voor Apache- of LiteSpeed-servers en alleen als je hele site via https werkt.', 'privacy' ),
	);
	echo '<div class="wrap zeplanix-admin"><div class="vapp">';
	echo wp_kses( '<div class="vapp-head"><div><h1>Instellingen</h1><p>De gegevens van je zaak en hoe je website eruitziet.</p></div><label class="vapp-search">' . zeplanix_icon( 'search' ) . '<input type="search" placeholder="Zoek een instelling…  ( / )" aria-label="Zoek een instelling"></label></div>', zeplanix_kses_html() );
	settings_errors();
	echo '<div class="vapp-shell"><nav class="vapp-nav" aria-label="Onderdelen">';
	foreach ( $secs as $sk => $sd ) {
		echo wp_kses( '<a href="#sec-' . esc_attr( $sk ) . '">' . zeplanix_icon( $sd[1] ) . esc_html( $sd[0] ) . '</a>', zeplanix_kses_html() );
	}
	do_action( 'zeplanix_settings_nav' ); // 2.2.13: extra onderdelen (bv. Inlogknop uit Zeplanix One Pro)
	echo wp_kses( '<a href="#sec-logos">' . zeplanix_icon( 'tag' ) . 'Merklogo\'s</a><a href="#sec-codes">' . zeplanix_icon( 'code' ) . 'Shortcodes &amp; blog</a></nav><div class="vapp-main">', zeplanix_kses_html() );
	echo '<form method="post" action="options.php">';
	settings_fields( 'zeplanix_settings_group' );
	foreach ( $secs as $sk => $sd ) {
		echo '<section class="vapp-sec" id="sec-' . esc_attr( $sk ) . '"><h2>' . esc_html( $sd[0] ) . '</h2><p class="vapp-desc">' . esc_html( $sd[2] ) . '</p><div class="vapp-card">';
		foreach ( $rows as $k => $r ) {
			/* 2.2.4: instellingen van Zeplanix One Pro verschijnen pas als Pro actief is. */
			if ( ( 'vakjes' === $k && ! function_exists( 'zeplanix_vakjes_stijlen' ) ) || ( 'color' === $r[1] && 'accent' !== $k && ! zeplanix_pro_active() ) ) {
				continue;
			}
			if ( $r[3] !== $sk ) {
				continue;
			}
			$v  = zeplanix_opt( $k );
			$id = 'zeplanix_s_' . $k;
			$n  = 'zeplanix_settings[' . $k . ']';
			echo '<div class="vapp-row' . ( 'checkbox' === $r[1] ? ' is-toggle' : '' ) . '" data-vs><div><b><label for="' . esc_attr( $id ) . '">' . esc_html( $r[0] ) . '</label></b>' . ( $r[2] ? '<span>' . esc_html( $r[2] ) . '</span>' : '' ) . '</div><div>';
			if ( 'textarea' === $r[1] ) {
				echo '<textarea rows="5" id="' . esc_attr( $id ) . '" name="' . esc_attr( $n ) . '">' . esc_textarea( $v ) . '</textarea>';
			} elseif ( 'vakjes' === $k ) {
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $n ) . '">';
				foreach ( ( function_exists( 'zeplanix_vakjes_stijlen' ) ? zeplanix_vakjes_stijlen() : array( 'licht' => 'Licht' ) ) as $sv => $sl ) {
					echo '<option value="' . esc_attr( $sv ) . '"' . selected( $v, $sv, false ) . '>' . esc_html( $sl ) . '</option>';
				}
				echo '</select>';
			} elseif ( in_array( $k, array( 'valuta', 'afstand', 'vermogen_toon', 'rapport' ), true ) ) {
				$keuzes = zeplanix_markt_keuzes( $k );
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $n ) . '">';
				foreach ( $keuzes as $sv => $sl ) {
					echo '<option value="' . esc_attr( $sv ) . '"' . selected( (string) $v, (string) $sv, false ) . '>' . esc_html( $sl ) . '</option>';
				}
				echo '</select>';
			} elseif ( 'land' === $k ) {
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $n ) . '">';
				foreach ( zeplanix_landen() as $sv => $sl ) {
					echo '<option value="' . esc_attr( $sv ) . '"' . selected( $v, $sv, false ) . '>' . esc_html( $sl ) . '</option>';
				}
				echo '</select>';
			} elseif ( 'breedte' === $k || 'lettertype' === $k ) {
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $n ) . '">';
				foreach ( ( 'breedte' === $k ? zeplanix_breedte_keuzes() : zeplanix_lettertype_keuzes() ) as $sv => $sl ) {
					echo '<option value="' . esc_attr( $sv ) . '"' . selected( $v, $sv, false ) . '>' . esc_html( $sl ) . '</option>';
				}
				echo '</select>';
			} elseif ( 'header' === $k && ! zeplanix_is_kadence() ) {
				echo '<span style="color:#6b7280;font-size:13px">Niet beschikbaar: je thema is geen Kadence.</span>';
			} elseif ( 'select' === $r[1] ) {
				$v = 'weergave' === $k ? zeplanix_weergave() : $v; // 2.2.7: dezelfde waarde als Vormgeving en Functies
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $n ) . '"><option value="lijst"' . selected( $v, 'lijst', false ) . '>Lijst (groot, met knoppen)</option><option value="raster"' . selected( $v, 'raster', false ) . '>Raster (3 naast elkaar)</option></select>';
			} elseif ( 'color' === $r[1] ) {
				echo wp_kses( zeplanix_color_field( $n, $v ), zeplanix_kses_html() );
			} elseif ( 'image' === $r[1] ) { // 2.2.10: afbeelding kiezen of uploaden (de link blijft ook met de hand in te vullen)
				if ( is_string( $v ) && '/' === substr( $v, 0, 1 ) && '//' !== substr( $v, 0, 2 ) ) {
					$v = home_url( $v ); // 2.2.20: relatief pad (verhuisde site) blokkeerde type="url" → hele formulier stil niet opgeslagen
				}
				echo '<div class="zeplanix-img-field"><span class="zeplanix-img-prev">' . ( $v ? '<img src="' . esc_url( $v ) . '" alt="">' : '' ) . '</span>';
				echo '<input type="url" id="' . esc_attr( $id ) . '" name="' . esc_attr( $n ) . '" value="' . esc_attr( $v ) . '" placeholder="https://">';
				echo '<button type="button" class="button zeplanix-img-pick">' . 'Kiezen of uploaden' . '</button> <button type="button" class="button-link zeplanix-img-del">' . 'Wissen' . '</button></div>';
			} elseif ( 'checkbox' === $r[1] ) {
				echo '<input type="hidden" name="zeplanix_settings[_cb][]" value="' . esc_attr( $k ) . '">'; // 2.2.23: deze checkbox staat op dit formulier
				echo '<span class="vapp-sw"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $n ) . '" value="1"' . checked( $v, '1', false ) . '><i></i></span>';
			} else {
				echo '<input type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $n ) . '" value="' . esc_attr( $v ) . '">';
			}
			echo '</div></div>';
		}
		if ( 'privacy' === $sk && function_exists( 'zeplanix_errors_local_html' ) ) {
			echo wp_kses( '<div class="vapp-row" data-vs><div><b>Fouten op deze website</b><span>Alleen zichtbaar voor jou.</span></div><div>' . zeplanix_errors_local_html() . '</div></div>', zeplanix_kses_html() );
		}
		echo '</div></section>';
	}

	do_action( 'zeplanix_settings_sections' ); // 2.2.13: extra onderdelen binnen hetzelfde formulier (opslaan via options.php)

	/* merklogo's */
	$merken = array();
	foreach ( zeplanix_brands() as $bm ) {
		$merken[ sanitize_title( $bm ) ] = $bm;
	}
	foreach ( get_posts( array( 'post_type' => ZEPLANIX_PT, 'posts_per_page' => -1, 'post_status' => 'any', 'fields' => 'ids' ) ) as $pid ) {
		$m = zeplanix_get( $pid, 'merk' );
		if ( $m ) {
			$merken[ sanitize_title( $m ) ] = $m;
		}
	}
	ksort( $merken );
	$logos = get_option( 'zeplanix_logos', array() );
	echo '<section class="vapp-sec" id="sec-logos"><h2>Merklogo\'s</h2><p class="vapp-desc">Kies één keer een logo per merk: het verschijnt automatisch bij elke wagen van dat merk. Liefst vierkant (PNG of SVG, transparante achtergrond).</p><div class="vapp-card"><div class="zeplanix-logos">';
	foreach ( $merken as $k => $m ) {
		$v   = isset( $logos[ $k ] ) ? $logos[ $k ] : '';
		$src = $v ? ( is_numeric( $v ) ? wp_get_attachment_image_url( (int) $v, 'thumbnail' ) : $v ) : '';
		echo '<div class="zeplanix-logo-item" data-vs><span class="zeplanix-logo-prev">' . ( $src ? '<img src="' . esc_url( $src ) . '" alt="">' : '' ) . '</span><b>' . esc_html( $m ) . '</b>';
		echo '<input type="hidden" name="zeplanix_logos[' . esc_attr( $k ) . ']" value="' . esc_attr( $v ) . '">';
		echo '<button type="button" class="button zeplanix-logo-pick">Kiezen</button> <button type="button" class="button-link zeplanix-logo-del">Wissen</button></div>';
	}
	if ( ! $merken ) {
		echo '<p><em>Nog geen merken gevonden. Neem eerst je wagens over.</em></p>';
	}
	echo '</div></div></section>';
	echo '<div class="vapp-empty">Geen instelling gevonden. Probeer een ander woord.</div>';
	echo '<div class="vapp-save"><span data-dirty="Niet-opgeslagen wijzigingen">Alles is opgeslagen</span><button type="submit" class="button button-primary vapp-btn">Opslaan</button></div>';
	echo '</form>';
	echo '<section class="vapp-sec" id="sec-codes" style="margin-top:26px"><h2>Shortcodes &amp; blog</h2><p class="vapp-desc">Plaats deze in een Elementor <em>Shortcode</em>-widget of in een gewoon blok.</p><div class="vapp-card"><ul class="vapp-codes">';
	echo '<li><code>[zeplanix_aanbod]</code> volledige aanbodpagina met filters (zet <code>verkocht="nee"</code> om verkochte wagens te verbergen, <code>breedte="kolom"</code> of <code>breedte="vol"</code> om de breedte voor deze pagina te kiezen)</li>';
	echo '<li><code>[zeplanix_recent aantal="6"]</code> de nieuwste voertuigen, bv. op de homepage. Ook als blok <em>Recente voertuigen</em> en als widget <em>Zeplanix – Recente voertuigen</em>, dus overal te plaatsen. Opties: <code>verkocht="ja"</code> toont eronder de laatst verkochte voertuigen, <code>scroll="auto"</code> of <code>scroll="knoppen"</code>, <code>snelheid="rustig"</code>, <code>"normaal"</code> of <code>"snel"</code>, <code>soort="motor"</code>, <code>stijl="donker"</code></li>';
	echo '<li><code>[zeplanix_hero]</code> grote foto + slider + zoekbalk voor de homepage (ook met <code>breedte="..."</code>)</li>';
	echo '<li><code>[zeplanix_blog aantal="3"]</code> de nieuwste blogartikels (bv. boven de recente wagens)</li>';
	echo '<li><code>[zeplanix_taal]</code> taalknop</li></ul>';
	echo '<div class="vapp-row"><div><b>Blog: startartikels</b><span>Maakt 3 artikels over elektrisch rijden aan als concept. Lees ze na, voeg een foto toe en publiceer.</span></div><div>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="zeplanix_starter_posts">';
	wp_nonce_field( 'zeplanix_starter_posts' );
	submit_button( '3 startartikels aanmaken', 'secondary', 'submit', false );
	echo '</form></div></div></div></section>';
	echo '</div></div></div></div>';
}

/* ---------------------------------------------------------------
 * Eenvoudig menu: dagelijkse taken vooraan, details achter hun hubpagina.
 * ------------------------------------------------------------- */
add_action( 'admin_menu', function () {
	global $submenu;
	$p = 'edit.php?post_type=' . ZEPLANIX_PT;
	if ( empty( $submenu[ $p ] ) ) {
		return;
	}
	/* 1.37.0: één strak menu voor iedereen (ook de master), in drie groepen. */
	$order = array(
		'zeplanix-home'                        => 'Start',
		$p                                => 'Voorraad',
		'zeplanix-wizard'                      => 'Nieuw voertuig',
		'zeplanix-vestigingen'                 => 'Vestigingen',
		'edit.php?post_type=zeplanix_aanvraag' => 'Aanvragen',
		'zeplanix-rent'                        => 'Verhuur',
		'zeplanix-stats'                       => 'Statistieken',
		'zeplanix-alerts'                      => 'Zoekmeldingen',
		'zeplanix-modules'                     => 'Functies',
		'zeplanix-vormgeving'                  => 'Vormgeving',
		'zeplanix-settings'                    => 'Instellingen',
		'zeplanix-import-center'               => 'Importeren',
		'zeplanix-health'                      => 'Gezondheid',
		'zeplanix-setup'                       => 'Installatiewizard',
		'zeplanix-updates'                     => 'Hulp & updates',
	);
	$grouped = array( 'zeplanix-import', 'zeplanix-csv-import', 'zeplanix-migration', 'zeplanix-website' ); // blijven bereikbaar via hun hubpagina, niet in het menu
	$keep  = array();
	$rest  = array();
	foreach ( $submenu[ $p ] as $item ) {
		$slug = $item[2];
		if ( in_array( $slug, $grouped, true ) ) {
			/* 2.2.31: niet met CSS op elke beheerpagina verbergen, maar uit het menu halen. Alleen op dat scherm zelf blijft
			   het item staan (WordPress haalt er de paginatitel uit); daar verbergt de eigen stylesheet het. */
			if ( ( isset( $GLOBALS['plugin_page'] ) ? $GLOBALS['plugin_page'] : '' ) !== $slug ) {
				continue;
			}
			$item[4]  = ( isset( $item[4] ) ? $item[4] . ' ' : '' ) . 'zeplanix-menu-hidden';
			$rest[]   = $item;
			continue;
		}
		if ( 0 === strpos( $slug, 'post-new.php' ) || ( 0 === strpos( $slug, 'edit-tags.php' ) && '1' !== zeplanix_opt( 'menu_lijsten' ) ) ) {
			continue; // klassiek toevoegen + taxonomieën van andere plugins verbergen (blijven bereikbaar)
		}
		if ( isset( $order[ $slug ] ) ) {
			$item[0]       = $order[ $slug ] . zeplanix_menu_badge( $slug );
			$item[4]       = ( isset( $item[4] ) ? $item[4] . ' ' : '' ) . 'zx-m zx-m-' . sanitize_html_class( str_replace( array( 'edit.php?post_type=', 'zeplanix-' ), '', $slug ) );
			$keep[ $slug ] = $item;
		} else {
			$rest[] = $item;
		}
	}
	$new = array();
	foreach ( array_keys( $order ) as $s ) {
		if ( isset( $keep[ $s ] ) ) {
			$new[] = $keep[ $s ];
		}
	}
	$submenu[ $p ] = array_merge( $new, $rest );
}, 999 );

/* Verborgen schermen: menu-item onzichtbaar, hub-pagina gemarkeerd als actief. */
/* 2.2.31: de menustijl alleen op de eigen schermen; elders ziet het menu eruit zoals WordPress het toont. */
add_action( 'admin_enqueue_scripts', function () {
	if ( ! zeplanix_admin_is_plugin_screen() ) {
		return;
	}
	wp_enqueue_style( 'zeplanix-menu', ZEPLANIX_URL . 'assets/menu.css', array(), ZEPLANIX_VERSION );
	wp_add_inline_style( 'zeplanix-menu', '#adminmenu #menu-posts-zeplanix_listing li:has(>a.zeplanix-menu-hidden),#adminmenu #menu-posts-zeplanix_listing .zeplanix-menu-hidden{display:none!important}' );
} );
add_filter( 'submenu_file', function ( $submenu_file ) {
	$page = zeplanix_admin_page_slug();
	$map  = array( 'zeplanix-website' => 'zeplanix-modules', 'zeplanix-import' => 'zeplanix-import-center', 'zeplanix-csv-import' => 'zeplanix-import-center' );
	return isset( $map[ $page ] ) ? $map[ $page ] : $submenu_file;
} );

/* ---------- Bulkstatus in Voorraad (1.32.0) ----------
 * Meerdere wagens tegelijk op Te koop, Gereserveerd of Verkocht zetten.
 * Verandert alleen de status; de wagen blijft gepubliceerd.
 */
add_filter( 'bulk_actions-edit-' . ZEPLANIX_PT, function ( $acties ) {
	$acties['zeplanix_st_te-koop']      = 'Status: Te koop';
	$acties['zeplanix_st_gereserveerd'] = 'Status: Gereserveerd';
	$acties['zeplanix_st_verkocht']     = 'Status: Verkocht';
	return $acties;
} );

add_filter( 'handle_bulk_actions-edit-' . ZEPLANIX_PT, function ( $terug, $actie, $ids ) {
	if ( 0 !== strpos( (string) $actie, 'zeplanix_st_' ) ) {
		return $terug;
	}
	$st = substr( $actie, strlen( 'zeplanix_st_' ) ); // 2.2.6: lengte van het voorvoegsel, niet een vast getal (was 7 sinds avw_st_)
	if ( ! in_array( $st, array( 'te-koop', 'gereserveerd', 'verkocht' ), true ) ) {
		return $terug;
	}
	$n = 0;
	foreach ( (array) $ids as $id ) {
		$id = absint( $id );
		if ( $id && ZEPLANIX_PT === get_post_type( $id ) && current_user_can( 'edit_post', $id ) ) {
			update_post_meta( $id, '_zeplanix_status', $st );
			clean_post_cache( $id );
			++$n;
		}
	}
	if ( $n && function_exists( 'rocket_clean_domain' ) ) {
		rocket_clean_domain();
	}
	zeplanix_flag_set( 'bulk', $st . ':' . $n ); // 2.2.6: melding via een eenmalige vlag, niet via de URL
	return $terug;
}, 10, 3 );

add_action( 'admin_notices', function () {
	$s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $s || 'edit-' . ZEPLANIX_PT !== $s->id ) {
		return;
	}
	$flag = explode( ':', zeplanix_flag_take( 'bulk' ) . ':' );
	if ( '' === $flag[0] ) {
		return;
	}
	$labels = array( 'te-koop' => 'Te koop', 'gereserveerd' => 'Gereserveerd', 'verkocht' => 'Verkocht' );
	$st     = sanitize_key( $flag[0] );
	$n      = absint( $flag[1] );
	if ( isset( $labels[ $st ] ) ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( str_replace( '{s}', zeplanix_admin_tr( $labels[ $st ] ), zeplanix_admin_tr( sprintf( 1 === $n ? '%d wagen staat nu op {s}.' : '%d wagens staan nu op {s}.', $n ) ) ) ) . '</p></div>';
	}
} );

/** Telbolletje in het menu: nieuwe aanvragen (7 dagen) en punten van de gezondheidscheck. */
function zeplanix_menu_badge( $slug ) {
	$n = 0;
	if ( 'edit.php?post_type=zeplanix_aanvraag' === $slug ) {
		$n = ! zeplanix_can_view_requests() ? 0 : count( get_posts( array( 'post_type' => 'zeplanix_aanvraag', 'numberposts' => 50, 'fields' => 'ids', 'date_query' => array( array( 'after' => '7 days ago' ) ) ) ) );
	} elseif ( 'zeplanix-rent' === $slug && function_exists( 'zeplanix_rent_badge_count' ) ) {
		$n = zeplanix_rent_badge_count();
	} elseif ( 'zeplanix-health' === $slug && function_exists( 'zeplanix_health_summary' ) ) {
		$n = get_transient( 'zeplanix_health_n' );
		if ( false === $n ) {
			$n = zeplanix_health_summary();
			set_transient( 'zeplanix_health_n', $n, HOUR_IN_SECONDS );
		}
	}
	return $n ? ' <span class="awaiting-mod count-' . (int) $n . ' zx-badge' . ( 'zeplanix-health' === $slug ? ' is-warn' : '' ) . '"><span class="pending-count">' . (int) $n . '</span></span>' : ''; // 2.2.31: opmaak van WordPress zelf
}

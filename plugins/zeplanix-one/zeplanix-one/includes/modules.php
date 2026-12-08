<?php
/**
 * Functies (modules): elke functie apart aan/uit te zetten onder Wagens > Functies.
 * Nieuwe functies staan standaard UIT; je zet ze zelf aan wanneer je wilt.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function zeplanix_modules_def() {
	/* Titels en uitleg van de functies van deze plugin. Uitbreidingen voegen hun eigen functies toe via deze filter. */
	return (array) apply_filters(
		'zeplanix_modules_def',
		array(
			/* sleutel => array( titel, uitleg, standaard, groep, status ) */
			'filter_zoek'      => array( 'Zoekveld', 'Vrij zoeken op merk, model of optie in het aanbod.', '1', 'Aanbod & filters', 'actief' ),
			'filter_model'     => array( 'Model-filter gekoppeld aan merk', 'Extra keuzelijst "Model". Kies je eerst een merk, dan zie je enkel de modellen van dat merk.', '0', 'Aanbod & filters', 'actief' ),
			'filter_aantallen' => array( 'Aantallen bij de filters', 'Toont hoeveel wagens er bij elke keuze zijn, bv. "BMW (4)". Keuzes zonder wagens worden grijs.', '0', 'Aanbod & filters', 'actief' ),
			'filter_sort'      => array( 'Sorteren', 'Sorteren op nieuwste, prijs, kilometerstand en bouwjaar.', '1', 'Aanbod & filters', 'actief' ),
			'zoek_zijbalk'     => array( 'Filterzijbalk (zoals de showroom)', 'Het aanbod krijgt links een vaste zijbalk zoals in de showroom: zoeken, soort, merklogo\'s, model, schuiven voor prijs, bouwjaar, km en vermogen, brandstof, transmissie, kleur, troeven, alleen prijsdalingen en verkochte verbergen. Op de gsm schuift de zijbalk van rechts in beeld met onderaan "Toon N voertuigen". Uit = de vertrouwde filterbalk bovenaan.', '1', 'Aanbod & filters', 'actief' ),
			'toon_verkocht'    => array( 'Verkochte wagens tonen', 'Onderaan het aanbod de laatst verkochte wagens tonen (als bewijs voor nieuwe klanten).', '1', 'Aanbod & filters', 'actief' ),
			'label_nieuw'      => array( 'Label "Nieuw binnen"', 'Wagens die minder dan 14 dagen online staan krijgen een label.', '1', 'Aanbod & filters', 'actief' ),
			'proefrit'         => array( 'Proefrit aanvragen', 'Proefritknop op de kaarten en het proefritformulier op de wagenpagina.', '1', 'Wagenpagina', 'actief' ),
			'favorieten'       => array( 'Favorieten', 'Een hartje op elke kaart: bezoekers bewaren voertuigen (in hun eigen browser, zonder account) en zien ze terug via "Mijn favorieten" bovenaan het aanbod.', '1', 'Aanbod & filters', 'actief' ),
			'import_csv'       => array( 'CSV-voorraad importeren', 'Wagens uit een CSV-bestand overnemen met voorbeeldweergave, kolomkoppeling en optionele foto-import.', '0', 'Beheer', 'actief' ),
		)
	);
}

/**
 * Pakket per functie, aangeleverd door uitbreidingen. Niet in de lijst = deze plugin zelf (gratis).
 */
function zeplanix_module_plans() {
	return (array) apply_filters( 'zeplanix_module_plans', array() ); // 2.2.7: uitbreidingen (zoals Zeplanix One Pro) brengen hun eigen functies en pakketten mee
}

/** Pakket van een functie ('free' als ze gratis is). */
function zeplanix_module_plan( $key ) {
	$m = zeplanix_module_plans();
	return isset( $m[ $key ] ) ? (string) $m[ $key ] : 'free';
}

/** Mag deze website de functie gebruiken (los van aan/uit)? */
function zeplanix_mod_allowed( $key ) {
	return zeplanix_has_plan( zeplanix_module_plan( $key ) );
}

/** Functies die niet gratis zijn (oude naam, blijft voor bestaande code). */
function zeplanix_pro_modules() {
	return array_keys( zeplanix_module_plans() );
}


/** Stijl van de wagenpagina (Signature als de gekozen stijl hier niet beschikbaar is). */
function zeplanix_page_style() {
	$s = (string) zeplanix_opt( 'pagina_stijl' );
	return in_array( $s, zeplanix_page_styles_allowed(), true ) ? $s : 'signature'; // 1.42.4: lege of ongeldige keuze = Signature
}

/** Stijlen die deze website kan kiezen: Signature en Basis; Zeplanix One Pro voegt Modern, Luxe en Klassiek toe. */
function zeplanix_page_styles_allowed() {
	return (array) apply_filters( 'zeplanix_page_styles', array( 'signature', 'klassiek', 'basis' ) ); // 2.1.6: Signature, Klassiek en Basis; Modern en Luxe zitten alleen in Zeplanix One Pro
}

/** Staat een functie aan? */
function zeplanix_mod( $key ) {
	$def = zeplanix_modules_def();
	if ( ! isset( $def[ $key ] ) ) { // 2.2.7: functie van een uitbreiding die haar lijst (nog) niet meegeeft: de bewaarde keuze telt
		$o = get_option( 'zeplanix_modules', array() );
		return is_array( $o ) && isset( $o[ $key ] ) && '1' === (string) $o[ $key ];
	}
	if ( 'actief' !== $def[ $key ][4] ) {
		return false;
	}
	if ( ! zeplanix_mod_allowed( $key ) ) {
		return false;
	}
	$o = get_option( 'zeplanix_modules', array() );
	$v = is_array( $o ) && isset( $o[ $key ] ) ? $o[ $key ] : $def[ $key ][2];
	return '1' === (string) $v;
}

add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=' . ZEPLANIX_PT, 'Functies', '⚙ Functies', 'manage_options', 'zeplanix-modules', 'zeplanix_modules_page', 2 );
}, 20 );

add_action( 'admin_post_zeplanix_save_modules', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Geen toegang.' );
	}
	check_admin_referer( 'zeplanix_save_modules' );
	$in  = isset( $_POST['mod'] ) ? (array) map_deep( wp_unslash( $_POST['mod'] ), 'sanitize_textarea_field' ) : array();
	$out = array();
	foreach ( zeplanix_modules_def() as $k => $d ) {
		if ( 'actief' === $d[4] ) {
			$out[ $k ] = ! empty( $in[ $k ] ) ? '1' : '0';
		}
	}
	update_option( 'zeplanix_modules', $out );
	/* instellingen per functie */
	$ms_in = isset( $_POST['ms'] ) ? (array) map_deep( wp_unslash( $_POST['ms'] ), 'sanitize_textarea_field' ) : array();
	$ms    = array();
	foreach ( zeplanix_modset_fields() as $mk => $fields ) {
		foreach ( $fields as $fk => $fd ) {
			$v = isset( $ms_in[ $mk ][ $fk ] ) ? $ms_in[ $mk ][ $fk ] : '';
			if ( 'textarea' === $fd[1] ) {
				$v = sanitize_textarea_field( $v );
			} elseif ( 'image' === $fd[1] ) {
				$v = esc_url_raw( $v );
			} elseif ( 'select' === $fd[1] ) {
				$v = isset( $fd[3][ $v ] ) ? $v : $fd[2];
			} elseif ( 'number' === $fd[1] ) {
				$v = '' === trim( $v ) ? '' : (string) (float) str_replace( ',', '.', $v );
			} else {
				$v = sanitize_text_field( $v );
			}
			$ms[ $mk ][ $fk ] = $v;
		}
	}
	update_option( 'zeplanix_modset', $ms );
	/* talen */
	$all   = zeplanix_langs_all();
	$base  = isset( $_POST['taal_basis'] ) ? sanitize_key( wp_unslash( $_POST['taal_basis'] ) ) : 'nl';
	$base  = isset( $all[ $base ] ) ? $base : 'nl';
	$talen = array( $base ); // 2.1.5: extra talen ook zonder Pro (Pro vult dit aan via zeplanix_modules_save_settings)
	foreach ( ( isset( $_POST['talen'] ) && is_array( $_POST['talen'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['talen'] ) ) : array() ) as $l ) {
		if ( isset( $all[ $l ] ) && ! in_array( $l, $talen, true ) ) {
			$talen[] = $l;
		}
	}
	$set               = get_option( 'zeplanix_settings', array() );
	$set               = is_array( $set ) ? $set : array();
	$set['taal_basis'] = $base;
	$set['talen']      = implode( ',', $talen );
	$set['nl_regio']   = isset( $_POST['nl_regio'] ) && 'nl' === sanitize_key( wp_unslash( $_POST['nl_regio'] ) ) ? 'nl' : 'be';
	$stijl             = isset( $_POST['pagina_stijl'] ) ? sanitize_key( wp_unslash( $_POST['pagina_stijl'] ) ) : '';
	if ( '' !== $stijl && in_array( $stijl, zeplanix_page_styles_allowed(), true ) ) {
		$set['pagina_stijl'] = $stijl;
	}
	foreach ( array( 'accent' ) as $ak ) { // accentkleur van de app: Zeplanix One Pro
		if ( isset( $_POST[ $ak ] ) ) {
			$ac = sanitize_hex_color( wp_unslash( $_POST[ $ak ] ) );
			if ( $ac ) {
				$set[ $ak ] = $ac;
			}
		}
	}
	/* 2.2.28: accentpalet van het thema (ook zonder Pro). Een oudere Pro slaat het zelf op via de filter hieronder. */
	if ( zeplanix_accent_palet_core() && isset( $_POST['thema_accent'] ) ) {
		$pal = zeplanix_accent_palet_clean( sanitize_key( wp_unslash( $_POST['thema_accent'] ) ) ); // daarna gecontroleerd tegen de vaste lijst
		if ( null !== $pal ) {
			$set['thema_accent'] = $pal;
		}
	}
	$set = (array) apply_filters( 'zeplanix_modules_save_settings', $set ); // Zeplanix One Pro: eigen instellingen (bv. DeepL)
	update_option( 'zeplanix_settings', $set );
	do_action( 'zeplanix_modules_saved' );
	zeplanix_flash_set( 'Opgeslagen. De wijzigingen zijn meteen zichtbaar op de website.' ); // 2.2.6: melding per gebruiker, niet via de URL
	wp_safe_redirect( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT . '&page=zeplanix-modules' ) );
	exit;
} );

/* na wijzigen: cache van WP Rocket legen zodat het meteen zichtbaar is */
add_action( 'zeplanix_modules_saved', function () {
	if ( function_exists( 'rocket_clean_domain' ) ) {
		rocket_clean_domain();
	}
} );

function zeplanix_modules_page() {
	$groups = array();
	foreach ( zeplanix_modules_def() as $k => $d ) {
		if ( 'binnenkort' !== $d[4] && ! zeplanix_mod_allowed( $k ) ) {
			continue; // 2.2.4: functies van Zeplanix One Pro verschijnen pas als Pro actief is
		}
		$groups[ $d[3] ][ $k ] = $d;
	}
	zeplanix_admin_inline_js( '(function(){document.addEventListener("change",function(e){var t=e.target;if(!t||!t.closest)return;if(t.closest(".zeplanix-stylepick")){document.querySelectorAll(".zeplanix-stylepick .sp").forEach(function(x){var i=x.querySelector("input");x.classList.toggle("on",!!(i&&i.checked));});}else if(t.matches(".zeplanix-mods .m .sw input[type=checkbox]")){var m=t.closest(".m");if(m)m.classList.toggle("on",t.checked);}});})();' ); // 2.2.7: geen inline handlers
	?>
<div class="wrap zeplanix-mods">
	<?php
	$is_pro  = zeplanix_is_pro();
	$gicon = array( 'Aanbod & filters' => 'filter', 'Wagenpagina' => 'car', 'Vertalen' => 'globe', 'Beheer' => 'layers', 'Binnenkort' => 'spark' );
	$slug  = function ( $g ) { return 'sec-' . sanitize_title( $g ); };
	?>
	<div class="vapp">
	<div class="vapp-head">
		<div><h1>Functies <span class="vapp-plan<?php echo $is_pro ? ' is-pro' : ''; ?>"><?php echo esc_html( zeplanix_plan_name( zeplanix_plan_level() ) ); ?></span></h1><p>Zet elke functie aan of uit wanneer je wilt. Nieuwe functies staan standaard uit. Na opslaan wordt de cache automatisch geleegd.</p>
		<label class="vapp-search"><?php echo wp_kses( zeplanix_icon( 'search' ), zeplanix_svg_kses() ); ?><input type="search" placeholder="Zoek een functie…  ( / )" aria-label="Zoek een functie"></label>
	</div>
	<?php zeplanix_flash_render(); ?>
	<?php if ( get_option( 'zeplanix_tr_error' ) ) : ?>
		<div class="notice notice-warning"><p>Vertalen: <?php echo esc_html( get_option( 'zeplanix_tr_error' ) ); ?></p></div>
	<?php endif; ?>
	<div class="vapp-shell">
	<nav class="vapp-nav" aria-label="Onderdelen">
		<a href="#sec-talen"><?php echo wp_kses( zeplanix_icon( 'globe' ), zeplanix_svg_kses() ); ?>Talen</a>
		<a href="#sec-stijl"><?php echo wp_kses( zeplanix_icon( 'palette' ), zeplanix_svg_kses() ); ?>Stijl &amp; kleuren</a>
		<?php foreach ( $groups as $g => $mods ) : ?>
			<a href="#<?php echo esc_attr( $slug( $g ) ); ?>"><?php echo wp_kses( zeplanix_icon( isset( $gicon[ $g ] ) ? $gicon[ $g ] : 'list' ), zeplanix_svg_kses() ); ?><?php echo esc_html( $g ); ?><?php if ( false === strpos( $g, 'Binnenkort' ) ) : ?><em data-c></em><?php endif; ?></a>
		<?php endforeach; ?>
	</nav>
	<div class="vapp-main">
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'zeplanix_save_modules' ); ?>
		<input type="hidden" name="action" value="zeplanix_save_modules">
		<section class="vapp-sec" id="sec-talen"><h2>Talen van de website</h2><p class="vapp-desc">In welke talen bezoekers je aanbod kunnen lezen.</p>
		<div class="grid">
			<div class="m on is-static" data-vs style="cursor:default;display:block">
				<b>Hoofdtaal van je website</b><span>De taal waarin je website opent. Hieronder zet je extra talen aan; bezoekers kiezen dan zelf met een taalknop.</span>
				<p style="margin:10px 0 0"><select name="taal_basis"><?php foreach ( zeplanix_langs_all() as $code => $nm ) { echo '<option value="' . esc_attr( $code ) . '"' . selected( zeplanix_lang_base(), $code, false ) . '>' . esc_html( $nm ) . '</option>'; } ?></select></p>
				<p style="margin:8px 0 0"><label style="font-size:12.5px;color:#50575e">Nederlands voor <select name="nl_regio"><option value="be"<?php selected( 'be', zeplanix_nl_variant() ); ?>>België (wagen, gsm)</option><option value="nl"<?php selected( 'nl', zeplanix_nl_variant() ); ?>>Nederland (auto, mobiel)</option></select></label></p>
			</div>
			<?php if ( zeplanix_is_pro() && has_action( 'zeplanix_modules_talen_extra' ) ) : ?>
				<?php do_action( 'zeplanix_modules_talen_extra' ); // Zeplanix One Pro: alle 17 talen en DeepL ?>
			<?php else : ?>
			<div class="m on is-static" data-vs style="cursor:default;display:block;grid-column:1/-1">
				<b>Extra talen</b><span>Aangevinkte talen komen in de taalkeuze op de website. Teksten van de plugin zijn al vertaald; titels en beschrijvingen vertaal je per voertuig.</span>
				<p class="zeplanix-talen-grid" style="margin:10px 0 0;display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:6px 14px"><?php echo wp_kses( zeplanix_talen_vakjes( zeplanix_langs_on(), zeplanix_lang_base() ), zeplanix_kses_html() ); ?></p>
			</div>
			<?php endif; ?>
		</div>
		</section>
		<section class="vapp-sec" id="sec-stijl"><h2>Stijl van de website en de app</h2><p class="vapp-desc">Kies hoe je wagenpagina eruitziet en welke kleuren bij je zaak passen. <a class="button button-primary" style="margin-left:6px" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . ZEPLANIX_PT . '&page=zeplanix-vormgeving' ) ); ?>">Vormgeving aanpassen met live voorbeeld</a></p>
		<div class="zeplanix-stylepick" data-vs>
			<?php
			$cur_ps = zeplanix_page_style();
			$styles = array(
				'signature' => array( 'Signature', 'Zwarte bovenkant, parelwitte vakjes en prijspaneel, knoppen in elektrisch blauw. Grote foto\'s en duidelijke prijzen. Inbegrepen in elk pakket.' ),
				'modern'   => array( 'Modern', 'Donkere hero met gloed, glazen prijskader, kaarten met iconen. Strak en hightech.' ),
				'luxe'     => array( 'Luxe', 'Donker en exclusief: schreeftitels, goud- en champagnetinten, fijne lijnen. Voor supercars, jachten en topmerken.' ),
				'klassiek' => array( 'Klassiek', 'Licht en ingetogen, elegante schreeflettertypes, fijne lijnen en een specificatietabel. Voor luxe- en premiumwagens.' ),
				'basis'    => array( 'Basis', 'De eenvoudige, gecentreerde voertuigpagina van vroeger.' ),
			);
			$styles = array_intersect_key( $styles, array_flip( zeplanix_page_styles_allowed() ) ); // 2.1.6: alleen de stijlen die deze website heeft
			foreach ( $styles as $sk => $sd ) :
				?>
				<?php $sp_ok = true; ?>
				<label class="sp<?php echo $sk === $cur_ps ? ' on' : ''; ?><?php echo $sp_ok ? '' : ' locked'; ?>">
					<input type="radio" name="pagina_stijl" value="<?php echo esc_attr( $sk ); ?>" <?php checked( $sk, $cur_ps ); ?> <?php disabled( ! $sp_ok ); ?>>
					<?php $pv = zeplanix_preview_url( 'stijl_' . $sk ); ?>
					<span class="sp-img"><?php if ( $pv ) : ?><img src="<?php echo esc_url( $pv ); ?>" alt="" loading="lazy"><?php endif; ?></span>
					<span class="sp-t"><b><?php echo esc_html( $sd[0] ); ?></b><span><?php echo esc_html( $sd[1] ); ?></span></span>
				</label>
			<?php endforeach; ?>
		</div>
		<div class="grid">
			<?php if ( zeplanix_thema_presets_allowed() ) : ?>
				<?php do_action( 'zeplanix_modules_stijl_extra' ); // Zeplanix One Pro: 25 Modern- en 25 Luxe-stijlen en accentkleur van het thema ?>
			<?php endif; ?>
		</div>
		<div class="grid">
			<?php zeplanix_accent_palet_field(); // 2.2.28: accentpalet van het thema, ook zonder Pro ?>
		</div>
		<div class="grid">
			<div class="m on is-static" data-vs style="cursor:default;display:block">
				<b>Accentkleur van de website</b><span>De kleur van knoppen, labels, prijsaccenten en de taalknop op je website.</span>
				<div style="margin-top:12px"><?php echo wp_kses( zeplanix_color_field( 'accent', zeplanix_opt( 'accent' ) ), zeplanix_kses_html() ); ?></div>
			</div>
			<?php if ( has_action( 'zeplanix_modules_app_accent' ) ) : ?>
			<div class="m on is-static" data-vs style="cursor:default;display:block">
				<b>Accentkleur van de app</b><span>De kleur van het beheer: knoppen, schakelaars, de assistent en statistieken. Alleen jij ziet dit.</span>
				<?php do_action( 'zeplanix_modules_app_accent' ); ?>
			</div>
			<?php endif; ?>
		</div></section>
		<?php foreach ( $groups as $g => $mods ) : ?>
			<section class="vapp-sec" id="<?php echo esc_attr( $slug( $g ) ); ?>"><h2><?php echo esc_html( $g ); ?></h2>
			<div class="grid">
			<?php
			foreach ( $mods as $k => $d ) :
				$dev    = 'binnenkort' === $d[4];
				$soon   = $dev;
				$locked = ! $soon && ! zeplanix_mod_allowed( $k );
				$saved  = get_option( 'zeplanix_modules', array() );
				$on     = ! $soon && ! $locked && ( $dev ? ( is_array( $saved ) && ! empty( $saved[ $k ] ) && '1' === (string) $saved[ $k ] ) : zeplanix_mod( $k ) );
				?>
				<div class="m<?php echo $on ? ' on' : ''; ?><?php echo $soon ? ' soon' : ''; ?><?php echo $locked ? ' locked' : ''; ?>" data-vs>
					<label class="mh">
					<?php if ( ! $locked ) : /* 2.2.2: functies van Zeplanix One Pro krijgen geen (uitgeschakelde) schakelaar, alleen uitleg en een link */ ?>
					<span class="sw"><input type="checkbox" name="mod[<?php echo esc_attr( $k ); ?>]" value="1" <?php checked( $on ); ?> <?php disabled( $soon ); ?>><i></i></span>
					<?php endif; ?>
					<span><b><?php echo esc_html( $d[0] ); ?><?php echo wp_kses( zeplanix_preview_link( $k ), zeplanix_kses_html() ); ?><?php echo $soon ? '<em class="tag">binnenkort</em>' : ( $dev ? '<em class="tag is-dev">in ontwikkeling</em>' : '' ); ?></b><span><?php echo esc_html( $d[1] ); ?></span></span>
					</label>
					<?php echo wp_kses( zeplanix_preview_pop( $k ), zeplanix_kses_html() ); ?>
					<?php if ( ! $locked ) : zeplanix_modset_render( $k ); endif; ?>
				</div>
			<?php endforeach; ?>
			</div></section>
		<?php endforeach; ?>
		<div class="vapp-empty">Geen functie gevonden. Probeer een ander woord.</div>
		<div class="vapp-save"><span data-dirty="Niet-opgeslagen wijzigingen">Alles is opgeslagen</span><button class="button button-primary vapp-btn">Opslaan</button></div>
	</form>
	<?php do_action( 'zeplanix_modules_page_after' ); // Zeplanix One Pro: bestaande voertuigen vertalen ?>
	</div></div></div>
</div>
	<?php
}

/** Instellingen onder een functie (alleen zichtbaar als ze aan staat). */
function zeplanix_modset_render( $k ) {
	if ( has_action( 'zeplanix_modset_render_' . $k ) ) { // Zeplanix One Pro: eigen weergave voor een functie
		do_action( 'zeplanix_modset_render_' . $k );
		return;
	}
	if ( ! function_exists( 'zeplanix_modset_fields' ) ) {
		return;
	}
	$all = zeplanix_modset_fields();
	if ( empty( $all[ $k ] ) ) {
		return;
	}
	echo '<div class="set">';
	foreach ( $all[ $k ] as $fk => $fd ) {
		$name = 'ms[' . $k . '][' . $fk . ']';
		$val  = zeplanix_ms( $k, $fk, $fd[2] );
		echo '<div><em>' . esc_html( $fd[0] ) . '</em>';
		if ( 'textarea' === $fd[1] ) {
			echo '<textarea name="' . esc_attr( $name ) . '" rows="5">' . esc_textarea( $val ) . '</textarea>';
		} elseif ( 'image' === $fd[1] ) {
			echo '<span class="img"><img src="' . esc_url( $val ) . '" alt=""' . ( $val ? '' : ' style="visibility:hidden"' ) . '><input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $val ) . '"><button type="button" class="button zeplanix-pick">Foto kiezen</button></span>';
		} elseif ( 'select' === $fd[1] ) {
			echo '<select name="' . esc_attr( $name ) . '">';
			foreach ( $fd[3] as $ov => $ol ) {
				echo '<option value="' . esc_attr( $ov ) . '"' . selected( $val, $ov, false ) . '>' . esc_html( $ol ) . '</option>';
			}
			echo '</select>';
		} else {
			echo '<input type="' . ( 'number' === $fd[1] ? 'number" step="any' : 'text' ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $val ) . '">';
		}
		echo '</div>';
	}
	do_action( 'zeplanix_modset_render_after', $k ); // Zeplanix One Pro: extra uitleg onder de instellingen
	echo '</div>';
}

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( false === strpos( (string) $hook, 'zeplanix-modules' ) ) {
		return;
	}
	wp_enqueue_media();
	wp_add_inline_script( 'media-editor', 'jQuery(function($){$(document).on("click",".zeplanix-pick",function(e){e.preventDefault();var w=$(this).closest(".img"),f=wp.media({title:"Foto kiezen",multiple:false,library:{type:"image"}});f.on("select",function(){var a=f.state().get("selection").first().toJSON();w.find("input").val(a.url);w.find("img").attr("src",(a.sizes&&a.sizes.thumbnail?a.sizes.thumbnail.url:a.url)).css("visibility","visible");});f.open();});});' );
} );

/** Voorbeeldafbeelding van een functie (assets/previews/<functie>.webp). */
function zeplanix_preview_url( $k ) {
	$u = file_exists( ZEPLANIX_DIR . 'assets/previews/' . $k . '.webp' ) ? ZEPLANIX_URL . 'assets/previews/' . $k . '.webp?v=' . ZEPLANIX_VERSION : '';
	return (string) apply_filters( 'zeplanix_preview_url', $u, $k ); // 2.2.4: voorbeelden van Pro-functies staan in Zeplanix One Pro
}
function zeplanix_preview_link( $k ) {
	return zeplanix_preview_url( $k ) ? '<button type="button" class="pv" data-zeplanix-pv>Voorbeeld</button>' : '';
}
function zeplanix_preview_pop( $k ) {
	$u = zeplanix_preview_url( $k );
	return $u ? '<div class="pop"><img src="' . esc_url( $u ) . '" alt="Voorbeeld" loading="lazy"><small>Zo ziet het eruit op je website.</small></div>' : '';
}

/**
 * Logo in de balk bovenaan: het Zeplanix One-logo horizontaal in wit (assets/brand/zeplanix-one-logo-horizontaal-wit.svg).
 * Ontbreekt het bestand, dan de naam in tekst.
 */
function zeplanix_brand_mark() {
	if ( 'Zeplanix One' === zeplanix_brand() && file_exists( ZEPLANIX_DIR . 'assets/brand/zeplanix-one-logo-horizontaal-wit.svg' ) ) {
		return '<img class="vb-logo" src="' . esc_url( ZEPLANIX_URL . 'assets/brand/zeplanix-one-logo-horizontaal-wit.svg' ) . '" alt="Zeplanix One" width="245" height="26">';
	}
	return '<b class="vb-word">' . esc_html( zeplanix_brand() ) . '</b>';
}

/* ---------- Huisstijl-balk bovenaan de pagina's van de plugin ---------- */
add_action( 'in_admin_header', function () {
	$s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $s || ( ZEPLANIX_PT !== $s->post_type && false === strpos( (string) $s->id, '_page_zeplanix-' ) ) ) { // 2.2.6: ook via admin.php?page=zeplanix-…
		return;
	}
	echo '<div class="zeplanix-bar" data-zeplanix-i18n>' . wp_kses( zeplanix_brand_mark(), zeplanix_kses_ui() )
		. '<em>' . esc_html( zeplanix_plan_label() ) . '</em>'
		. ( function_exists( 'zeplanix_admin_lang_picker' ) ? '<span class="vb-lang" title="Taal van het beheer">' . wp_kses( zeplanix_icon( 'globe' ), zeplanix_svg_kses() ) . wp_kses( zeplanix_admin_lang_picker(), zeplanix_kses_ui() ) . '</span>' : '' )
		. '<small>v' . esc_html( ZEPLANIX_VERSION ) . '</small></div>';
	
} );

/** Kleurkiezer met voorbeelden. */
function zeplanix_color_field( $name, $value ) {
	$value   = sanitize_hex_color( $value ) ? $value : '#2563EB';
	$presets = array( '#2563EB' => 'Blauw', '#0EA5E9' => 'Hemelsblauw', '#E1121F' => 'Rood', '#16A34A' => 'Groen', '#0F766E' => 'Petrol', '#F97316' => 'Oranje', '#C9A227' => 'Goud', '#7C3AED' => 'Paars', '#111827' => 'Zwart' );
	$id      = 'c' . substr( md5( $name ), 0, 6 );
	$h       = '<div class="zeplanix-color" id="' . esc_attr( $id ) . '" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">';
	foreach ( $presets as $hex => $nm ) {
		$h .= '<button type="button" title="' . esc_attr( $nm ) . '" data-c="' . esc_attr( $hex ) . '" style="width:28px;height:28px;border-radius:50%;border:2px solid ' . ( strtolower( $hex ) === strtolower( $value ) ? '#1d2327' : '#fff' ) . ';box-shadow:0 0 0 1px #c3c4c7;background:' . esc_attr( $hex ) . ';cursor:pointer;padding:0"></button>';
	}
	$h .= '<input type="color" value="' . esc_attr( $value ) . '" style="width:44px;height:32px;padding:0;border:1px solid #c3c4c7;border-radius:6px;cursor:pointer" title="Eigen kleur">';
	$h .= '<input type="text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" maxlength="7" style="width:90px;font-family:monospace">';
	$h .= '<span class="zeplanix-color-prev" style="margin-left:6px;display:inline-flex;align-items:center;gap:8px"><span style="background:' . esc_attr( $value ) . ';color:#fff;padding:6px 14px;border-radius:99px;font-weight:700;font-size:12.5px">Knop</span><span style="color:' . esc_attr( $value ) . ';font-weight:800;letter-spacing:.12em;font-size:11px">LABEL</span></span></div>';
	zeplanix_admin_inline_js( '(function(){var w=document.getElementById(' . wp_json_encode( $id ) . ');if(!w)return;var t=w.querySelector("input[type=text]"),c=w.querySelector("input[type=color]"),p=w.querySelectorAll(".zeplanix-color-prev span");function set(v){if(!/^#[0-9a-f]{6}$/i.test(v))return;t.value=v;c.value=v;p[0].style.background=v;p[1].style.color=v;w.querySelectorAll("button").forEach(function(b){b.style.borderColor=b.getAttribute("data-c").toLowerCase()===v.toLowerCase()?"#1d2327":"#fff";});}w.querySelectorAll("button").forEach(function(b){b.addEventListener("click",function(){set(b.getAttribute("data-c"));});});c.addEventListener("input",function(){set(c.value);});t.addEventListener("input",function(){set(t.value);});})();' );
	return $h;
}

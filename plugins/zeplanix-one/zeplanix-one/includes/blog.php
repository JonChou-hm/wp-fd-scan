<?php
/**
 * [zeplanix_blog]  blok met de nieuwste blogartikels (bv. over elektrisch rijden) voor de homepage.
 * Artikels schrijf je als gewone WordPress-berichten (Berichten > Nieuw bericht).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function zeplanix_post_cat( $id ) {
	foreach ( (array) get_the_category( $id ) as $c ) {
		if ( ! in_array( $c->slug, array( 'geen-categorie', 'uncategorized' ), true ) ) {
			return $c;
		}
	}
	return null;
}

/** [zeplanix_blog aantal="3" categorie="elektrisch-rijden" titel="" stijl="donker" link=""] */
add_shortcode( 'zeplanix_blog', function ( $atts ) {
	return wp_kses( zeplanix_blog_html( $atts ), zeplanix_kses_html() ); // 2.2.9: alles wat terugkomt is opgeschoond
} );

/** HTML van [zeplanix_blog]. */
function zeplanix_blog_html( $atts ) {
	$a = shortcode_atts( array( 'aantal' => 3, 'categorie' => '', 'titel' => '', 'kick' => '', 'tekst' => '', 'stijl' => 'donker', 'link' => '' ), $atts, 'zeplanix_blog' );
	wp_enqueue_style( 'zeplanix' );
	$en   = zeplanix_is_en();
	$args = array( 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => max( 1, (int) $a['aantal'] ), 'ignore_sticky_posts' => false, 'no_found_rows' => true );
	if ( $a['categorie'] ) {
		$args['category_name'] = sanitize_title( $a['categorie'] );
	}
	$posts = get_posts( $args );
	if ( ! $posts ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		$btn = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:14px 0 0"><input type="hidden" name="action" value="zeplanix_starter_posts">' . wp_nonce_field( 'zeplanix_starter_posts', '_wpnonce', true, false ) . '<button type="submit" class="zeplanix-btn is-wa" style="min-height:46px">3 startartikels aanmaken</button></form>';
		return '<div class="zeplanix zeplanix-blog-empty" style="padding:22px;border:1px dashed rgba(59,130,246,.6);border-radius:16px;text-align:center;background:#0b0c0e;color:#cfd3d9;font:400 15px/1.5 \'Nunito Sans\',sans-serif"><b style="color:#fff">Blogblok: nog geen gepubliceerde artikels.</b><br>Alleen jij ziet dit. Bezoekers zien hier niets tot er artikels gepubliceerd zijn.' . $btn . '</div>';
	}
	$link = $a['link'];
	if ( ! $link ) {
		$pfp  = (int) get_option( 'page_for_posts' );
		$link = $pfp ? get_permalink( $pfp ) : '';
		if ( ! $link && $a['categorie'] ) {
			$t    = get_category_by_slug( sanitize_title( $a['categorie'] ) );
			$link = $t ? get_category_link( $t ) : '';
		}
	}
	$kick  = $a['kick'] ? $a['kick'] : ( zeplanix_l( 'Kennis & advies', 'Knowledge & advice', 'Conseils & infos', 'Wissen & Tipps' , 'Conocimiento y consejos') );
	$title = $a['titel'] ? $a['titel'] : ( zeplanix_l( 'Alles over elektrisch rijden', 'Everything about driving electric', 'Tout sur la conduite électrique', 'Alles über elektrisches Fahren' , 'Todo sobre la conducción eléctrica') );
	$text  = $a['tekst'] ? $a['tekst'] : ( zeplanix_l( 'Praktische tips over batterijen, laden en de juiste wagen kiezen.', 'Practical tips on batteries, charging and choosing the right car.', 'Conseils pratiques sur les batteries, la recharge et le choix du bon véhicule.', 'Praktische Tipps zu Batterie, Laden und der Wahl des richtigen Fahrzeugs.' , 'Consejos prácticos sobre baterías, carga y cómo elegir el coche adecuado.') );

	$h  = '<section class="zeplanix zeplanix-blog is-' . ( 'licht' === $a['stijl'] ? 'light' : 'dark' ) . '"><div class="zeplanix-blog-head"><div><span class="zeplanix-kick">' . esc_html( $kick ) . '</span><h2 class="zeplanix-blog-title">' . esc_html( $title ) . '</h2><p class="zeplanix-blog-sub">' . esc_html( $text ) . '</p></div>';
	if ( $link ) {
		$h .= '<a class="zeplanix-blog-all" href="' . esc_url( $link ) . '">' . esc_html( zeplanix_l( 'Alle artikels', 'All articles', 'Tous les articles', 'Alle Artikel' , 'Todos los artículos') ) . zeplanix_icon( 'arrow' ) . '</a>';
	}
	$h .= '</div><div class="zeplanix-blog-grid">';
	foreach ( $posts as $i => $p ) {
		$url   = get_permalink( $p );
		$cat   = zeplanix_post_cat( $p->ID );
		$words = str_word_count( wp_strip_all_tags( $p->post_content ) );
		$min   = max( 1, (int) ceil( $words / 200 ) );
		$img   = get_the_post_thumbnail( $p, 'large', array( 'class' => 'zeplanix-blog-img', 'loading' => 'lazy', 'sizes' => '(max-width:640px) 84vw, (max-width:1000px) 50vw, 420px', 'alt' => '' ) );
		$ex    = has_excerpt( $p ) ? get_the_excerpt( $p ) : wp_trim_words( wp_strip_all_tags( strip_shortcodes( $p->post_content ) ), 22, '…' );
		$h    .= '<article class="zeplanix-post' . ( 0 === $i ? ' is-first' : '' ) . '"><div class="zeplanix-post-media">' . ( $img ? $img : '<div class="zeplanix-post-ph">' . zeplanix_icon( 'bolt' ) . '</div>' );
		if ( $cat ) {
			$h .= '<span class="zeplanix-post-cat">' . esc_html( $cat->name ) . '</span>';
		}
		$h .= '</div><div class="zeplanix-post-body"><div class="zeplanix-post-meta"><span>' . esc_html( get_the_date( 'j M Y', $p ) ) . '</span><span>' . zeplanix_icon( 'clock' ) . esc_html( $min . ( zeplanix_l( ' min lezen', ' min read', ' min de lecture', ' Min. Lesezeit' , ' min de lectura') ) ) . '</span></div>';
		$h .= '<h3 class="zeplanix-post-title"><a href="' . esc_url( $url ) . '">' . esc_html( get_the_title( $p ) ) . '</a></h3><p class="zeplanix-post-ex">' . esc_html( $ex ) . '</p>';
		$h .= '<span class="zeplanix-post-more">' . esc_html( zeplanix_l( 'Lees artikel', 'Read article', 'Lire l\'article', 'Artikel lesen' , 'Leer artículo') ) . zeplanix_icon( 'arrow' ) . '</span></div></article>';
	}
	return $h . '</div></section>';
}

/* ---------- 3 startartikels (als concept) ---------- */
function zeplanix_starter_posts() {
	$nr = zeplanix_opt( 'whatsapp' ) ? '+' . preg_replace( '/\D/', '', zeplanix_opt( 'whatsapp' ) ) : zeplanix_opt( 'telefoon' );
	$w  = '<p>Twijfelt u of een wagen bij u past? ' . ( $nr ? 'Stuur ons gerust een berichtje' . ( zeplanix_opt( 'whatsapp' ) ? ' via WhatsApp' : '' ) . ' op ' . esc_html( $nr ) . ', we helpen u graag verder.' : 'Neem gerust contact met ons op, we helpen u graag verder.' ) . '</p>';
	$gar = zeplanix_opt( 'garantie' );
	return array(
		array(
			'title'   => 'Een tweedehands elektrische wagen kopen: hierop let u',
			'excerpt' => 'Batterij, laadsnelheid, garantie en papieren: de punten die echt het verschil maken bij een elektrische occasion.',
			'content' => '<p>Een elektrische wagen heeft veel minder bewegende onderdelen dan een benzine- of dieselwagen. Geen olie verversen, geen distributieriem, minder slijtage aan de remmen. Toch zijn er een paar punten waar u bij een tweedehands exemplaar extra op let.</p>
<h2>1. De gezondheid van de batterij</h2>
<p>De batterij is het duurste onderdeel van een elektrische wagen. Haar conditie wordt uitgedrukt als <strong>State of Health (SoH)</strong>: het percentage van de oorspronkelijke capaciteit dat nog over is. Een batterij verliest vooral in de eerste jaren wat capaciteit en blijft daarna meestal vrij stabiel. Vraag altijd naar een recent batterijrapport of laat de batterij uitlezen met diagnoseapparatuur.</p>
<h2>2. Batterijgarantie van de fabrikant</h2>
<p>De meeste merken geven een aparte garantie op de batterij, vaak 8 jaar of 160.000 km (wat eerst komt) met een minimale restcapaciteit. Die garantie gaat meestal mee over naar de volgende eigenaar. Controleer de exacte voorwaarden per merk en de datum van eerste inschrijving.</p>
<h2>3. Laadmogelijkheden</h2>
<p>Kijk hoe snel de wagen kan laden, zowel thuis (AC, bv. 7 of 11 kW) als aan een snellader (DC). Een wagen die snel kan snelladen is handig als u vaak lange ritten maakt. Controleer ook of de laadkabel(s) erbij zitten.</p>
<h2>4. Uitrusting die het verschil maakt</h2>
<p>Een <strong>warmtepomp</strong> verbruikt in de winter minder energie om het interieur te verwarmen, wat uw bereik ten goede komt. Ook voorverwarmen via de app en recente software-updates zijn een plus.</p>
<h2>5. Papieren en historiek</h2>
<p>Net als bij elke occasion wilt u een duidelijk onderhoudsboekje, een ' . esc_html( zeplanix_rapport() ) . '-rapport en een officiële factuur. ' . ( $gar ? 'Bij ' . esc_html( zeplanix_name() ) . ' krijgt u bij elke wagen een officiële factuur en ' . esc_html( $gar ) . '.' : '' ) . '</p>' . $w,
		),
		array(
			'title'   => 'Thuis laden, publiek laden of snelladen: zo werkt het',
			'excerpt' => 'Het verschil tussen AC en DC, wat een laadpaal thuis vraagt en waarom u beter tot 80% snellaadt.',
			'content' => '<p>Wie elektrisch rijdt, laadt niet zoals u tankt. U laadt vooral op momenten dat de wagen toch stilstaat: \'s nachts thuis, op het werk of tijdens het winkelen. Zo ziet dat eruit.</p>
<h2>Thuis laden (AC)</h2>
<p>De meeste elektrische rijders laden het grootste deel van de tijd thuis. Een gewoon stopcontact kan in nood, maar is traag en niet gemaakt voor uren aan een stuk vol vermogen. Een <strong>laadpaal</strong> (wallbox) is veiliger en sneller, meestal 7,4 of 11 kW. Laat een laadpaal altijd plaatsen door een erkende elektricien en laat de installatie keuren.</p>
<h2>Publiek laden (AC)</h2>
<p>Publieke laadpalen vindt u op parkings, aan winkels en in veel straten. Ideaal om bij te laden terwijl u toch ergens bent. U betaalt meestal met een laadpas of een app.</p>
<h2>Snelladen (DC)</h2>
<p>Langs de snelweg vindt u snelladers die met gelijkstroom rechtstreeks de batterij laden. Daarmee laadt u vaak in 20 tot 40 minuten van ongeveer 10 tot 80%. Boven de 80% gaat het laden bewust trager om de batterij te sparen, dus op een lange rit is het meestal sneller om twee keer kort te laden dan één keer tot 100%.</p>
<h2>Tips voor een gezonde batterij</h2>
<ul><li>Laad voor dagelijks gebruik tot ongeveer 80%, en tot 100% vlak voor een lange rit.</li><li>Laat de wagen niet lang met een bijna lege batterij staan.</li><li>Gebruik de planner in de wagen of app, zodat de batterij voorverwarmd is voor u gaat snelladen.</li></ul>' . $w,
		),
		array(
			'title'   => 'Elektrisch, plug-in hybride of benzine: wat past bij u?',
			'excerpt' => 'Uw rijgedrag bepaalt welke aandrijving het best past. Een eenvoudige vergelijking zonder vakjargon.',
			'content' => '<p>Er bestaat geen beste aandrijving voor iedereen. De juiste keuze hangt af van hoeveel u rijdt, waar u kunt laden en welke ritten u meestal maakt.</p>
<h2>Volledig elektrisch</h2>
<p>Ideaal als u thuis of op het werk kunt laden. U rijdt stil, vlot en goedkoop per kilometer, en het onderhoud is beperkt. Maakt u vaak lange ritten, kies dan een wagen met voldoende bereik en snelle DC-laadmogelijkheid.</p>
<h2>Plug-in hybride</h2>
<p>Een plug-in hybride combineert een elektromotor met een batterij van beperkte grootte en een benzinemotor. Korte ritten doet u elektrisch, voor lange ritten springt de benzinemotor bij. Dit werkt het best als u de wagen ook echt regelmatig oplaadt; wie nooit laadt, rijdt eigenlijk met een zwaardere benzinewagen.</p>
<h2>Benzine of mild hybride</h2>
<p>Geen laadmogelijkheid thuis en veel lange ritten? Dan blijft een zuinige benzinewagen of mild hybride een logische keuze. Ze tanken snel en u bent niet afhankelijk van laadpalen.</p>
<h2>Bedrijfswagen of privé?</h2>
<p>Voor bedrijfswagens spelen fiscale regels een grote rol, en die veranderen regelmatig. Vraag daarom altijd advies aan uw boekhouder voor u een keuze maakt.</p>
<h2>Snel overzicht</h2>
<ul><li><strong>U kunt thuis laden en rijdt vooral in de buurt:</strong> elektrisch.</li><li><strong>U kunt laden, maar maakt ook geregeld lange ritten:</strong> elektrisch met snelladen, of een plug-in hybride.</li><li><strong>U kunt niet laden:</strong> benzine of mild hybride.</li></ul>' . $w,
		),
	);
}

function zeplanix_blog_find( $title ) {
	$ids = get_posts( array( 'post_type' => 'post', 'title' => $title, 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids' ) );
	return $ids ? (int) $ids[0] : 0;
}

add_action( 'admin_post_zeplanix_starter_posts', function () {
	if ( ! current_user_can( 'edit_posts' ) || ! check_admin_referer( 'zeplanix_starter_posts' ) ) {
		wp_die( 'Geen toegang.' );
	}
	$cat = get_category_by_slug( 'elektrisch-rijden' );
	$cid = $cat ? $cat->term_id : wp_insert_term( 'Elektrisch rijden', 'category', array( 'slug' => 'elektrisch-rijden' ) );
	if ( is_array( $cid ) ) {
		$cid = $cid['term_id'];
	}
	$n = 0;
	foreach ( zeplanix_starter_posts() as $p ) {
		if ( zeplanix_blog_find( $p['title'] ) ) {
			continue;
		}
		$id = wp_insert_post( array( 'post_title' => $p['title'], 'post_content' => $p['content'], 'post_excerpt' => $p['excerpt'], 'post_status' => 'draft', 'post_type' => 'post', 'post_category' => array( (int) $cid ) ) );
		if ( $id && ! is_wp_error( $id ) ) {
			$n++;
		}
	}
	zeplanix_flag_set( 'starters', (int) $n ); // 2.2.6: melding via een eenmalige vlag, niet via de URL
	wp_safe_redirect( admin_url( 'edit.php?post_status=draft&post_type=post' ) );
	exit;
} );

add_action( 'admin_notices', function () {
	$s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $s || 'edit-post' !== $s->id ) {
		return;
	}
	$starters = absint( zeplanix_flag_take( 'starters' ) );
	if ( $starters ) {
		$tr = function_exists( 'zeplanix_admin_tr' ) ? 'zeplanix_admin_tr' : 'strval'; // 2.2.6: melding in de taal van het beheer
		echo '<div class="notice notice-success"><p><strong>' . esc_html( $tr( (int) $starters . ' startartikels aangemaakt als concept.' ) ) . '</strong> ' . esc_html( $tr( 'Lees ze na, voeg een uitgelichte afbeelding toe en klik op Publiceren.' ) ) . '</p></div>';
	}
} );

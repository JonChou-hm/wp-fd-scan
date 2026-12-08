<?php
/**
 * Zeplanix One - voertuigpagina.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/* 2.1.11: alles binnen een functie, zodat geen enkele variabele van dit sjabloon globaal wordt. */
( function () {
/* 1.40.3: stijl "Standaard" houdt de vertrouwde Modern-opmaak. */
if ( function_exists( 'zeplanix_zxp_is_std' ) && zeplanix_zxp_is_std() ) {
	/* 2.1.6: de Modern-opmaak "Standaard" zit in Zeplanix One Pro. Zonder dat sjabloon: de gewone opbouw hieronder. */
	$zeplanix_std_tpl = (string) apply_filters( 'zeplanix_std_template', '' );
	if ( '' !== $zeplanix_std_tpl && is_file( $zeplanix_std_tpl ) ) {
		include $zeplanix_std_tpl;
		return;
	}
}
zeplanix_theme_header();

while ( have_posts() ) :
	the_post();
	$id      = get_the_ID();
	$c       = zeplanix_car( $id );
	$en      = zeplanix_is_en();
	$sold    = 'verkocht' === $c['status'];
	$gal     = $c['gallery'];
	$n       = count( $gal );
	$video   = zeplanix_get( $id, 'video' );
	$yt      = '';
	if ( $video && preg_match( '~(?:youtu\.be/|v=|embed/|shorts/)([A-Za-z0-9_-]{6,})~', $video, $m ) ) {
		$yt = $m[1];
	}
	$perma   = get_permalink( $id );
	$cpUrl   = zeplanix_get( $id, 'carpass' );
	$gar     = zeplanix_get( $id, 'garantie' );
	$gar     = $gar ? $gar : zeplanix_garantie_txt();
	$name    = $c['title'];
	$wa_txt  = $sold
		? sprintf( zeplanix_l( 'Hallo %1$s, ik zag de %2$s (verkocht). Kunt u een gelijkaardige wagen voor mij zoeken?', 'Hello %1$s, I saw the %2$s (sold). Are you able to find a similar car for me?', 'Bonjour %1$s, j\'ai vu la %2$s (vendue). Pouvez-vous me trouver un véhicule similaire ?', 'Hallo %1$s, ich habe den %2$s (verkauft) gesehen. Können Sie ein ähnliches Fahrzeug für mich finden?' , 'Hola %1$s, he visto el %2$s (vendido). ¿Pueden buscarme un vehículo similar?'), zeplanix_name(), $name )
		: sprintf( zeplanix_l( 'Hallo %1$s, ik ben geïnteresseerd in de %2$s. Is deze nog beschikbaar?', 'Hello %1$s, I am interested in the %2$s. Is it still available?', 'Bonjour %1$s, je suis intéressé par la %2$s. Est-elle encore disponible ?', 'Hallo %1$s, ich interessiere mich für den %2$s. Ist er noch verfügbar?' , 'Hola %1$s, me interesa el %2$s. ¿Sigue disponible?'), zeplanix_name(), $name );
	$wa      = zeplanix_wa_link( $wa_txt . "\n" . $perma );
	$opts    = $c['opties'];
	$desc_tr = zeplanix_car_tr( $id, 'beschrijving' );
	if ( $desc_tr ) {
		$desc = wpautop( $desc_tr );
	} else {
		/* 2.2.27: de tekst zoals WordPress hem toont (the_content() met alle filters), opgevangen om hieronder te escapen */
		ob_start();
		the_content();
		$desc = (string) ob_get_clean();
	}
	$aanbod  = zeplanix_lang_url( zeplanix_opt( 'aanbod_url' ) );
	?>
<main id="zeplanix-main" class="zeplanix zeplanix-car-page zxp zx-<?php echo esc_attr( zeplanix_zxp_layout() ); ?> is-<?php echo esc_attr( $c['status'] ); ?> is-style-<?php echo esc_attr( zeplanix_page_style() ); ?><?php echo esc_attr( zeplanix_thema_class() ); ?><?php echo ( ! zeplanix_thema() && 'modern' === zeplanix_zxp_layout() ) ? ' is-std' : ''; ?><?php echo zeplanix_opt( 'thema_accent' ) ? ' has-acc' : ''; ?><?php echo esc_attr( zeplanix_car_breed() ); ?>"<?php echo zeplanix_thema_css() ? ' style="' . esc_attr( zeplanix_thema_css() ) . '"' : ''; ?>>

	<section class="zeplanix-hero zxp-hero">
		<div class="zeplanix-w">
			<div class="zeplanix-topbar">
				<nav class="zeplanix-crumb" aria-label="Breadcrumb">
					<a href="<?php echo esc_url( zeplanix_lang_url( home_url( '/' ) ) ); ?>"><?php zeplanix_e( 'home' ); ?></a><span>/</span>
					<a href="<?php echo esc_url( $aanbod ); ?>"><?php zeplanix_e( 'aanbod' ); ?></a><span>/</span>
					<span><?php echo esc_html( $c['merk'] ? $c['merk'] : $c['short'] ); ?></span>
				</nav>
				<div class="zeplanix-tools"><?php echo wp_kses( zeplanix_lang_switch( $perma ), zeplanix_kses_html() ); ?></div>
			</div>
			<?php echo wp_kses( zeplanix_zxp_render( $id, $c, array( 'yt' => $yt, 'perma' => $perma, 'wa' => $wa, 'aanbod' => $aanbod, 'gar' => $gar, 'cp' => $cpUrl ) ), zeplanix_kses_html() ); ?>
		</div>
	</section>

	<div class="zeplanix-body">
		<div class="zeplanix-w">

			<?php
			$specs = array();
			foreach ( zeplanix_spec_keys() as $k => $ic ) {
				$v = zeplanix_spec_value( $id, $k );
				if ( '' !== $v ) {
					$specs[] = array( function_exists( 'zeplanix_label_soort' ) ? zeplanix_label_soort( $k, $id ) : zeplanix_label( $k ), $v, $ic );
				}
			}
			foreach ( zeplanix_extra_specs( $id ) as $l => $v ) {
				if ( '' !== trim( (string) $v ) ) {
					$specs[] = array( $l, zeplanix_tr( $v ), 'check' );
				}
			}
			if ( $specs ) :
				?>
			<section class="zeplanix-sec" id="specs">
				<div class="zeplanix-h"><h2><?php zeplanix_e( 'specs' ); ?></h2></div>
				<div class="zeplanix-specs">
					<?php foreach ( $specs as $s ) : ?>
						<div class="zeplanix-spec"><i><?php echo wp_kses( zeplanix_icon( $s[2] ), zeplanix_svg_kses() ); ?></i><span><small><?php echo esc_html( $s[0] ); ?></small><strong><?php echo esc_html( $s[1] ); ?></strong></span></div>
					<?php endforeach; ?>
				</div>
			</section>
			<?php endif; ?>

			<?php if ( $opts ) : ?>
			<section class="zeplanix-sec" id="opties">
				<div class="zeplanix-h"><h2><?php zeplanix_e( 'opties' ); ?></h2><em><?php echo esc_html( sprintf( zeplanix_t( 'n_opties' ), count( $opts ) ) ); ?></em></div>
				<?php if ( count( $opts ) > 14 ) : ?>
				<label class="zeplanix-search"><?php echo wp_kses( zeplanix_icon( 'search' ), zeplanix_svg_kses() ); ?><input type="search" placeholder="<?php echo esc_attr( zeplanix_t( 'zoek_optie' ) ); ?>" data-zeplanix-optsearch></label>
				<?php endif; ?>
				<div class="zeplanix-opts<?php echo count( $opts ) > 18 ? ' is-cut' : ''; ?>" data-total="<?php echo (int) count( $opts ); ?>">
					<?php foreach ( $opts as $o ) : ?>
						<span><?php echo esc_html( zeplanix_tr( $o ) ); ?></span>
					<?php endforeach; ?>
				</div>
				<?php if ( count( $opts ) > 18 ) : ?>
				<button type="button" class="zeplanix-more" data-zeplanix-optmore><?php echo esc_html( sprintf( zeplanix_t( 'toon_alle' ), count( $opts ) ) ); ?></button>
				<?php endif; ?>
			</section>
			<?php endif; ?>

			<?php if ( trim( wp_strip_all_tags( $desc ) ) ) : ?>
			<section class="zeplanix-sec" id="beschrijving">
				<div class="zeplanix-h"><h2><?php zeplanix_e( 'beschrijving' ); ?></h2></div>
				<div class="zeplanix-desc" data-zeplanix-desc><?php echo wp_kses_post( $desc ); ?></div>
				<button type="button" class="zeplanix-more" data-zeplanix-descmore hidden><?php zeplanix_e( 'lees_meer' ); ?></button>
			</section>
			<?php endif; ?>

			<?php do_action( 'zeplanix_single_sections', $id ); // 1.42.0: o.a. Rent ?>
			<?php if ( ! $sold && zeplanix_mod( 'proefrit' ) && apply_filters( 'zeplanix_dealer_extras', true, $id ) ) : ?>
			<section class="zeplanix-sec zeplanix-td" id="proefrit">
				<div class="zeplanix-td-grid">
					<div class="zeplanix-td-intro">
						<div class="zeplanix-h"><h2><?php echo esc_html( zeplanix_afspraak_txt( $id, false ) ); ?></h2></div>
						<p><?php zeplanix_e( 'pr_sub' ); ?></p>
						<div class="zeplanix-td-car">
							<?php if ( $gal ) { echo wp_kses( wp_get_attachment_image( $gal[0], 'medium', false, array( 'loading' => 'lazy', 'alt' => '' ) ), zeplanix_kses_html() ); } ?>
							<span><b><?php echo esc_html( $name ); ?></b><?php echo $c['prijs'] ? esc_html( zeplanix_price( $c['prijs'] ) ) : ''; ?></span>
						</div>
						<ul class="zeplanix-trust is-light">
							<li><?php echo wp_kses( zeplanix_icon( 'clock' ), zeplanix_svg_kses() ); ?><?php zeplanix_e( 'pr_afspraak' ); ?></li>
							<?php $zeplanix_ad = zeplanix_car_adres_html( $id ); if ( '' !== trim( wp_strip_all_tags( $zeplanix_ad ) ) && '' === zeplanix_car_map_html( $id ) ) : ?><li><?php echo wp_kses( zeplanix_icon( 'pin' ), zeplanix_svg_kses() ); ?><?php echo wp_kses( $zeplanix_ad, zeplanix_kses_html() ); ?></li><?php endif; ?>
						</ul>
						<?php echo wp_kses( zeplanix_car_map_html( $id ), zeplanix_kses_html() ); ?>
					</div>
					<form class="zeplanix-form" data-zeplanix-form novalidate>
						<input type="hidden" name="action" value="zeplanix_proefrit">
						<input type="hidden" name="car" value="<?php echo (int) $id; ?>">
						<input type="hidden" name="t" value="">
						<label class="zeplanix-hp" aria-hidden="true">Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>
						<div class="zeplanix-days" role="radiogroup" aria-label="<?php zeplanix_e( 'pr_dag' ); ?>">
							<?php foreach ( zeplanix_testdrive_days() as $d ) : ?>
								<label class="zeplanix-day"><input type="radio" name="dag" value="<?php echo esc_attr( $d['l'] . ' (' . $d['v'] . ')' ); ?>" data-f="<?php echo esc_attr( $d['f'] ); ?>" data-t="<?php echo esc_attr( $d['t'] ); ?>" required><span><?php echo esc_html( $d['l'] ); ?></span></label>
							<?php endforeach; ?>
						</div>
						<div class="zeplanix-times" data-zeplanix-times><em><?php zeplanix_e( 'pr_kies' ); ?></em></div>
						<div class="zeplanix-fields">
							<label><span><?php zeplanix_e( 'pr_naam' ); ?> *</span><input type="text" name="naam" required autocomplete="name"></label>
							<label><span><?php zeplanix_e( 'pr_tel' ); ?> *</span><input type="tel" name="tel" required autocomplete="tel"></label>
							<label class="is-wide"><span><?php zeplanix_e( 'pr_mail' ); ?></span><input type="email" name="mail" autocomplete="email"></label>
							<label class="is-wide"><span><?php zeplanix_e( 'pr_bericht' ); ?></span><textarea name="bericht" rows="3"></textarea></label>
							<label class="zeplanix-check is-wide"><input type="checkbox" name="inruil" value="1"><span><?php zeplanix_e( 'pr_inruil' ); ?></span></label>
							<?php echo function_exists( 'zeplanix_consent_field' ) ? wp_kses( zeplanix_consent_field(), zeplanix_kses_html() ) : ''; ?>
						</div>
						<button type="submit" class="zeplanix-btn is-wa"><?php echo wp_kses( zeplanix_icon( 'calendar' ), zeplanix_svg_kses() ); ?><?php zeplanix_e( 'pr_verstuur' ); ?></button>
						<a class="zeplanix-alt" href="<?php echo esc_url( zeplanix_wa_link( ( zeplanix_l( 'Hallo ' . zeplanix_name() . ', ik wil graag een proefrit plannen met de ', 'Hello ' . zeplanix_name() . ', I would like to book a test drive with the ', 'Bonjour ' . zeplanix_name() . ', je souhaite réserver un essai avec la ', 'Hallo ' . zeplanix_name() . ', ich möchte eine Probefahrt vereinbaren mit dem ' , 'Hola ' . zeplanix_name() . ', me gustaría reservar una prueba con el ') ) . $name . ".\n" . $perma ) ); ?>" target="_blank" rel="noopener"><?php echo wp_kses( zeplanix_icon( 'whatsapp' ), zeplanix_svg_kses() ); ?><?php zeplanix_e( 'pr_of' ); ?></a>
						<p class="zeplanix-msg" role="status" aria-live="polite"></p>
					</form>
				</div>
			</section>
			<?php endif; ?>

			<?php
			$why = apply_filters( 'zeplanix_dealer_extras', true, $id ) ? array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', zeplanix_belofte( 'punten' ) ) ) ) : array();
			if ( $why ) :
				?>
			<section class="zeplanix-sec zeplanix-why">
				<div class="zeplanix-h"><h2><?php zeplanix_e( 'belofte' ); ?></h2></div>
				<?php if ( zeplanix_belofte( 'tekst' ) ) : ?><p class="zeplanix-lead"><?php echo esc_html( zeplanix_belofte( 'tekst' ) ); ?></p><?php endif; ?>
				<div class="zeplanix-whyg">
					<?php
					$i = 0;
					foreach ( $why as $w ) :
						$i++;
						?>
						<div><b><?php echo (int) $i; ?></b><span><?php echo esc_html( $w ); ?></span></div>
					<?php endforeach; ?>
				</div>
			</section>
			<?php endif; ?>


			<?php echo wp_kses( zeplanix_zxp_sim( $id, $c ), zeplanix_kses_html() ); ?>
		</div>
	</div>

	<?php /* Lightbox + fotogrid */ ?>
	<div class="zeplanix-lb" data-zeplanix-lb hidden>
		<div class="zeplanix-lb-top">
			<span class="zeplanix-lb-count"><b class="zeplanix-lb-cur">1</b> / <?php echo (int) $n; ?></span>
			<span class="zeplanix-lb-name"><?php echo esc_html( $name ); ?></span>
			<span class="zeplanix-lb-btns">
				<button type="button" class="zeplanix-lb-grid" aria-label="<?php zeplanix_e( 'fotos' ); ?>"><?php echo wp_kses( zeplanix_icon( 'grid' ), zeplanix_svg_kses() ); ?></button>
				<button type="button" class="zeplanix-lb-close" aria-label="<?php zeplanix_e( 'sluiten' ); ?>"><?php echo wp_kses( zeplanix_icon( 'close' ), zeplanix_svg_kses() ); ?></button>
			</span>
		</div>
		<div class="zeplanix-lb-track">
			<?php foreach ( $gal as $i => $aid ) : ?>
				<figure class="zeplanix-lb-slide"><img data-src="<?php echo esc_url( wp_get_attachment_image_url( $aid, 'full' ) ); ?>" alt="" draggable="false"></figure>
			<?php endforeach; ?>
		</div>
		<button type="button" class="zeplanix-nav zeplanix-prev" aria-label="<?php zeplanix_e( 'vorige' ); ?>"><?php echo wp_kses( zeplanix_icon( 'left' ), zeplanix_svg_kses() ); ?></button>
		<button type="button" class="zeplanix-nav zeplanix-next" aria-label="<?php zeplanix_e( 'volgende' ); ?>"><?php echo wp_kses( zeplanix_icon( 'right' ), zeplanix_svg_kses() ); ?></button>
		<div class="zeplanix-lb-thumbs">
			<?php foreach ( $gal as $i => $aid ) : ?>
				<button type="button" data-i="<?php echo (int) $i; ?>"><?php echo wp_kses( wp_get_attachment_image( $aid, 'thumbnail', false, array( 'loading' => 'lazy', 'alt' => '' ) ), zeplanix_kses_html() ); ?></button>
			<?php endforeach; ?>
		</div>
		<div class="zeplanix-lb-gridview">
			<?php foreach ( $gal as $i => $aid ) : ?>
				<button type="button" data-i="<?php echo (int) $i; ?>"><?php echo wp_kses( wp_get_attachment_image( $aid, 'medium_large', false, array( 'loading' => 'lazy', 'alt' => '' ) ), zeplanix_kses_html() ); ?></button>
			<?php endforeach; ?>
		</div>
		<div class="zeplanix-lb-video"></div>
	</div>
</main>
	<?php
endwhile;

zeplanix_theme_footer();
} )();

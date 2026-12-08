<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gepubliceerde voertuigen voor de website.
 * $wat: 'sale' = te koop (aanbod, homepage) · 'rent' = te huur · 'public' = alles behalve tijdelijk niet beschikbaar.
 */
function zeplanix_all_cars( $wat = 'sale' ) {
	static $cache = null;
	if ( null === $cache ) {
		/*
		 * 2.1.8: alle voertuigen die niet verkocht zijn (geen grens meer van 300) en de laatste verkochte.
		 * Verkochte voertuigen duwden vroeger oudere voertuigen in stock uit het aanbod.
		 */
		$base  = array(
			'post_type'     => ZEPLANIX_PT,
			'post_status'   => 'publish',
			'no_found_rows' => true,
			'orderby'       => 'date',
			'order'         => 'DESC',
		);
		$stock = get_posts(
			$base + array(
				'posts_per_page' => (int) apply_filters( 'zeplanix_max_vehicles', -1 ),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- inventory: vehicles split by sale status (meta key is indexed, cached per request).
				'meta_query'     => array(
					'relation' => 'OR',
					array(
						'key'     => '_zeplanix_status',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_zeplanix_status',
						'value'   => 'verkocht',
						'compare' => '!=',
					),
				),
			)
		);
		$sold  = get_posts(
			$base + array(
				'posts_per_page' => max( 1, (int) apply_filters( 'zeplanix_max_sold_vehicles', 60 ) ),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- inventory: vehicles split by sale status (meta key is indexed, cached per request).
				'meta_key'       => '_zeplanix_status',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- inventory: vehicles split by sale status (meta key is indexed, cached per request).
				'meta_value'     => 'verkocht',
			)
		);
		$cache = array_merge( $stock, $sold );
		usort(
			$cache,
			function ( $x, $y ) {
				return strcmp( $y->post_date, $x->post_date ) ?: ( $y->ID - $x->ID );
			}
		);
	}
	return array_values( array_filter( $cache, function ( $p ) use ( $wat ) {
		$m = zeplanix_modus( $p->ID );
		/* 2.0.4: een voertuig dat alleen verhuurd wordt, verschijnt pas als het een huurprijs heeft (filter van Zeplanix Rent). */
		if ( 'verhuur' === $m && ! apply_filters( 'zeplanix_rent_listable', true, $p->ID ) ) {
			return false;
		}
		if ( 'rent' === $wat ) {
			return zeplanix_for_rent( $p->ID );
		}
		if ( 'public' === $wat ) {
			return 'pauze' !== $m;
		}
		return zeplanix_for_sale( $p->ID );
	} ) );
}

/** [zeplanix_aanbod verkocht="ja" titel="ja" modus="alles|verkoop|verhuur"] — modus (1.42.0): met Rent standaard alles, anders verkoop. */
add_shortcode( 'zeplanix_aanbod', function ( $atts ) {
	$a = shortcode_atts( array( 'verkocht' => 'ja', 'titel' => 'ja', 'weergave' => zeplanix_opt( 'weergave' ), 'breedte' => '', 'modus' => '', 'verkoper' => '' ), $atts, 'zeplanix_aanbod' );
	$list = 'raster' !== $a['weergave'];
	$side = zeplanix_mod( 'zoek_zijbalk' );
	if ( $side && empty( $atts['weergave'] ) ) {
		$list = 'lijst' === zeplanix_ms( 'zoek_zijbalk', 'weergave', 'raster' ); // eigen keuze bij Functies
	}
	wp_enqueue_style( 'zeplanix' );
	wp_enqueue_script( 'zeplanix' );

	$has_rent = function_exists( 'zeplanix_has_rent' ) && zeplanix_has_rent();
	$modus    = in_array( $a['modus'], array( 'verkoop', 'verhuur', 'alles' ), true ) ? $a['modus'] : ( $has_rent ? 'alles' : 'verkoop' );
	$cars     = zeplanix_all_cars( ! $has_rent || 'verkoop' === $modus ? 'sale' : ( 'verhuur' === $modus ? 'rent' : 'public' ) );
	$cars     = (array) apply_filters( 'zeplanix_aanbod_cars', $cars, $a ); // 1.43.0: o.a. profielpagina verkoper
	$GLOBALS['zeplanix_aanbod_modus'] = $modus; // kaarten weten zo of ze op de pagina Huren staan
	$avail    = array();
	$sold  = array();
	foreach ( $cars as $p ) {
		if ( 'verkocht' === zeplanix_status( $p->ID ) ) {
			$sold[] = $p;
		} else {
			$avail[] = $p;
		}
	}
	usort(
		$avail,
		function ( $x, $y ) {
			return (int) ( '1' === zeplanix_get( $y->ID, 'uitgelicht' ) ) - (int) ( '1' === zeplanix_get( $x->ID, 'uitgelicht' ) );
		}
	);

	/* keuzes voor de filters */
	$opts = array( 'soort' => array(), 'merk' => array(), 'brandstof' => array(), 'transmissie' => array(), 'carrosserie' => array() );
	$maxp   = 0;
	$years  = array();
	$models = array();
	foreach ( $avail as $p ) {
		$mm = zeplanix_get( $p->ID, 'model' );
		if ( $mm ) {
			$models[ zeplanix_get( $p->ID, 'merk' ) . '|' . $mm ] = array( zeplanix_get( $p->ID, 'merk' ), $mm );
		}
		foreach ( $opts as $k => $arr ) {
			$v = 'soort' === $k ? zeplanix_soort( $p->ID ) : zeplanix_get( $p->ID, $k );
			if ( $v ) {
				$opts[ $k ][ $v ] = 'soort' === $k ? zeplanix_soort_naam( $v ) : zeplanix_tr( $v );
			}
		}
		$maxp = max( $maxp, (float) zeplanix_get( $p->ID, 'prijs' ) );
		if ( zeplanix_get( $p->ID, 'bouwjaar' ) ) {
			$years[] = (int) zeplanix_get( $p->ID, 'bouwjaar' );
		}
	}
	foreach ( $opts as $k => $arr ) {
		uasort( $opts[ $k ], 'zeplanix_cmp_text' );
	}
	$years = array_unique( $years );
	rsort( $years );
	$steps = array();
	foreach ( array( 20000, 30000, 40000, 50000, 60000, 75000, 100000, 150000 ) as $s ) {
		if ( $s < $maxp * 1.2 ) {
			$steps[] = $s;
		}
	}

	ob_start();
	?>
<div class="zeplanix zeplanix-inv<?php echo esc_attr( zeplanix_breedte_class( $a['breedte'] ) . zeplanix_thema_class() . zeplanix_stijl_class() ); ?>"<?php echo zeplanix_thema_css() ? ' style="' . esc_attr( zeplanix_thema_css() ) . '"' : ''; ?> data-zeplanix-inv data-view="<?php echo $list ? 'lijst' : 'raster'; ?>">
	<?php if ( 'ja' === $a['titel'] ) : ?>
	<header class="zeplanix-inv-head">
		<?php
		/* 1.42.4: Signature — groot beeld van de uitgelichte (anders eerste) wagen rechts in de kop, voor een sterke eerste indruk. */
		if ( 'signature' === zeplanix_page_style() && apply_filters( 'zeplanix_inv_shot', false ) ) { // 2.2.17: zoals de showroom geen grote foto in de kop (terug aan met de filter zeplanix_inv_shot)
			foreach ( $avail as $zeplanix_hp ) {
				$zeplanix_hi = get_post_thumbnail_id( $zeplanix_hp->ID );
				if ( $zeplanix_hi ) {
					echo '<div class="zeplanix-inv-shot" aria-hidden="true">' . wp_kses( wp_get_attachment_image( $zeplanix_hi, 'large', false, array( 'alt' => '', 'loading' => 'eager', 'fetchpriority' => 'high', 'decoding' => 'async', 'sizes' => '(max-width:900px) 100vw, 60vw' ) ), zeplanix_kses_html() ) . '</div>';
					break;
				}
			}
		}
		?>
		<div class="zeplanix-w">
			<div class="zeplanix-inv-hrow">
				<div>
					<span class="zeplanix-kick"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></span>
					<?php if ( 'verhuur' === $modus ) : /* 1.42.0: pagina Huren */ ?>
					<h1 class="zeplanix-inv-title"><?php echo esc_html( zeplanix_l( 'Te huur', 'For rent', 'À louer', 'Zu mieten', 'En alquiler' ) ); ?> <?php $zeplanix_cf = zeplanix_count_fmt( $avail ); ?><em data-zeplanix-count data-fmt="<?php echo esc_attr( $zeplanix_cf ); ?>"><?php echo esc_html( zeplanix_count_txt( $zeplanix_cf, count( $avail ) ) ); ?></em></h1>
					<p><?php echo esc_html( zeplanix_l( 'Kies uw data, zie meteen de prijs en reserveer online. Kilometers, borg en voorwaarden staan bij elk voertuig.', 'Choose your dates, see the price instantly and book online. Mileage, deposit and terms are shown with every vehicle.', 'Choisissez vos dates, voyez le prix immédiatement et réservez en ligne. Kilométrage, caution et conditions figurent pour chaque véhicule.', 'Wählen Sie Ihre Daten, sehen Sie sofort den Preis und buchen Sie online. Kilometer, Kaution und Bedingungen stehen bei jedem Fahrzeug.', 'Elija sus fechas, vea el precio al instante y reserve en línea. Kilometraje, fianza y condiciones figuran en cada vehículo.' ) ); ?></p>
					<?php else : ?>
					<h1 class="zeplanix-inv-title"><?php zeplanix_e( 'ons_aanbod' ); ?> <?php $zeplanix_cf = zeplanix_count_fmt( $avail ); ?><em data-zeplanix-count data-fmt="<?php echo esc_attr( $zeplanix_cf ); ?>"><?php echo esc_html( zeplanix_count_txt( $zeplanix_cf, count( $avail ) ) ); ?></em></h1>
					<?php $zeplanix_at = function_exists( 'zeplanix_aanbod_tekst' ) ? zeplanix_aanbod_tekst() : trim( (string) zeplanix_opt( 'aanbod_tekst' ) ); ?>
					<?php if ( '' !== $zeplanix_at ) : /* 1.42.3: eigen tekst van de dealer, standaard leeg; 1.42.4: in de taal van de bezoeker */ ?>
					<p><?php echo esc_html( $zeplanix_at ); ?></p>
					<?php endif; ?>
					<?php endif; ?>
				</div>
				<?php echo wp_kses( do_shortcode( '[zeplanix_taal achtergrond="donker"]' ), zeplanix_kses_html() ); ?>
			</div>
		</div>
	</header>
	<?php endif; ?>
	<?php echo wp_kses( (string) apply_filters( 'zeplanix_inv_notice', '' ), zeplanix_kses_ui() ); ?>

	<?php
	static $zeplanix_fn = 0;
	$zeplanix_fid  = 'zeplanix-f-' . ( ++$zeplanix_fn );
	$zeplanix_sold = ( 'ja' === $a['verkocht'] && $sold && zeplanix_mod( 'toon_verkocht' ) ) ? count( $sold ) : 0;
	wp_enqueue_style( 'zeplanix-zijbalk', ZEPLANIX_URL . 'assets/zijbalk.css', array( 'zeplanix' ), ZEPLANIX_VERSION );
	if ( 'signature' === zeplanix_page_style() ) {
		$GLOBALS['zeplanix_showroom_css'] = true; // 2.0.4: zoals de showroom; wordt als laatste geladen (zie zeplanix_showroom_css)
	}
	?>
	<?php ob_start(); ?>
			<form class="zeplanix-filters" data-zeplanix-filters<?php echo zeplanix_mod( 'filter_aantallen' ) ? ' data-zeplanix-counts' : ''; ?> data-zeplanix-nosubmit>
				<?php if ( zeplanix_mod( 'filter_zoek' ) ) : ?><label class="zeplanix-search"><?php echo wp_kses( zeplanix_icon( 'search' ), zeplanix_svg_kses() ); ?><input type="search" name="q" placeholder="<?php echo esc_attr( zeplanix_t( 'zoeken' ) ); ?>"></label><?php endif; ?>
				<?php echo wp_kses( (string) apply_filters( 'zeplanix_rbar_extra', '' ), zeplanix_kses_ui() ); ?>
				<div class="zeplanix-view" role="group" aria-label="Weergave"><button type="button" data-zeplanix-v="lijst" class="<?php echo $list ? 'on' : ''; ?>" aria-label="Lijst"><svg class="zeplanix-i" viewBox="0 0 24 24"><rect x="3" y="4" width="6" height="6" rx="1.5"/><rect x="3" y="14" width="6" height="6" rx="1.5"/><path d="M12 6h9M12 9h6M12 16h9M12 19h6"/></svg></button><button type="button" data-zeplanix-v="raster" class="<?php echo $list ? '' : 'on'; ?>" aria-label="Raster"><?php echo wp_kses( zeplanix_icon( 'grid' ), zeplanix_svg_kses() ); ?></button></div>
				<button type="button" class="zeplanix-ftoggle" data-zeplanix-ftoggle><?php echo wp_kses( zeplanix_icon( 'filter' ), zeplanix_svg_kses() ); ?><?php zeplanix_e( 'filters' ); ?><b data-zeplanix-fcount hidden></b></button>
				<div class="zeplanix-fpanel">
					<?php
					if ( $side && count( $opts['merk'] ) > 1 ) {
						$bc = array();
						foreach ( $avail as $p ) {
							$bm = zeplanix_get( $p->ID, 'merk' );
							if ( $bm ) {
								$bc[ $bm ] = isset( $bc[ $bm ] ) ? $bc[ $bm ] + 1 : 1;
							}
						}
						arsort( $bc );
						echo '<div class="zeplanix-brands" data-zeplanix-brands><span class="zeplanix-side-h">' . esc_html( zeplanix_l( 'Merk', 'Make', 'Marque', 'Marke' , 'Marca') ) . '</span><div class="zeplanix-brands-g">';
						foreach ( $bc as $bm => $n ) {
							$lg = zeplanix_logo( $bm, 'zeplanix-brand-logo' );
							echo '<button type="button" class="zeplanix-brand" data-zeplanix-brand="' . esc_attr( $bm ) . '" aria-pressed="false">' . ( $lg ? wp_kses_post( $lg ) : '<span class="zeplanix-brand-ini">' . esc_html( mb_substr( $bm, 0, 2 ) ) . '</span>' ) . '<b>' . esc_html( $bm ) . '</b><em>' . (int) $n . '</em></button>';
						}
						echo '</div></div><span class="zeplanix-side-h">' . esc_html( zeplanix_l( 'Verfijnen', 'Refine', 'Affiner', 'Verfeinern' , 'Afinar') ) . '</span>';
					}
					$sel = array(
						'soort'       => zeplanix_l( 'Alle voertuigen', 'All vehicles', 'Tous les véhicules', 'Alle Fahrzeuge', 'Todos los vehículos' ),
						'merk'        => zeplanix_t( 'alle_merken' ),
						'brandstof'   => zeplanix_t( 'brandstof_all' ),
						'transmissie' => zeplanix_t( 'trans_all' ),
						'carrosserie' => zeplanix_t( 'carr_all' ),
					);
					foreach ( $sel as $k => $all ) {
						if ( count( $opts[ $k ] ) < 2 ) {
							continue;
						}
						echo '<select name="' . esc_attr( $k ) . '" aria-label="' . esc_attr( zeplanix_label( $k ) ) . '"><option value="">' . esc_html( $all ) . '</option>';
						foreach ( $opts[ $k ] as $v => $l ) {
							echo '<option value="' . esc_attr( $v ) . '">' . esc_html( $l ) . '</option>';
						}
						echo '</select>';
						if ( 'merk' === $k && zeplanix_mod( 'filter_model' ) && count( $models ) > 1 ) {
							uasort( $models, function ( $x, $y ) {
								return zeplanix_cmp_text( $x[1], $y[1] );
							} );
							echo '<select name="model" aria-label="Model"><option value="">' . esc_html( zeplanix_l( 'Alle modellen', 'All models', 'Tous les modèles', 'Alle Modelle' , 'Todos los modelos') ) . '</option>';
							foreach ( $models as $mv ) {
								echo '<option value="' . esc_attr( $mv[1] ) . '" data-merk="' . esc_attr( $mv[0] ) . '">' . esc_html( $mv[1] ) . '</option>';
							}
							echo '</select>';
						}
					}
					if ( $steps ) {
						echo '<select name="maxprijs" aria-label="' . esc_attr( zeplanix_t( 'max_prijs' ) ) . '"><option value="">' . esc_html( zeplanix_t( 'max_prijs' ) ) . '</option>';
						foreach ( $steps as $s ) {
							echo '<option value="' . esc_attr( $s ) . '">' . esc_html( zeplanix_price( $s ) ) . '</option>';
						}
						echo '</select>';
					}
					if ( count( $years ) > 1 ) {
						echo '<select name="minjaar" aria-label="' . esc_attr( zeplanix_t( 'min_jaar' ) ) . '"><option value="">' . esc_html( zeplanix_t( 'min_jaar' ) ) . '</option>';
						foreach ( $years as $y ) {
							echo '<option value="' . esc_attr( $y ) . '">' . esc_html( $y ) . '</option>';
						}
						echo '</select>';
					}
					echo '<select name="maxkm" aria-label="' . esc_attr( zeplanix_t( 'max_km' ) ) . '"><option value="">' . esc_html( zeplanix_t( 'max_km' ) ) . '</option>';
					foreach ( array( 10000, 25000, 50000, 75000, 100000, 150000 ) as $k ) {
						echo '<option value="' . esc_attr( $k ) . '">' . esc_html( zeplanix_dist( $k ) ) . '</option>';
					}
					echo '</select>';
					?>
					<?php if ( zeplanix_mod( 'filter_sort' ) ) : ?><select name="sort" aria-label="<?php zeplanix_e( 'sorteer' ); ?>">
						<option value="new"><?php zeplanix_e( 's_nieuw' ); ?></option>
						<option value="pl"><?php zeplanix_e( 's_prijs_l' ); ?></option>
						<option value="ph"><?php zeplanix_e( 's_prijs_h' ); ?></option>
						<option value="km"><?php zeplanix_e( 's_km' ); ?></option>
						<option value="jaar"><?php zeplanix_e( 's_jaar' ); ?></option>
					</select><?php endif; ?>
					<button type="button" class="zeplanix-reset" data-zeplanix-reset hidden><?php zeplanix_e( 'wissen' ); ?></button>
					<button type="button" class="zeplanix-btn is-wa zeplanix-fapply" data-zeplanix-fapply></button>
				</div>
			</form>
	<?php $zeplanix_form = ob_get_clean(); ?>
	<?php if ( ! $side ) : ?>
	<div class="zeplanix-bar"><div class="zeplanix-w"><?php echo wp_kses( $zeplanix_form, zeplanix_kses_html() ); ?></div></div>
	<div class="zeplanix-w zeplanix-inv-body">
	<?php else : ?>
	<div class="zeplanix-w zeplanix-side-wrap is-zxf">
	<aside class="zxf-side" data-zxf-side><?php echo wp_kses( zeplanix_zxf_form( $avail, $zeplanix_sold, $models, $zeplanix_fid ), zeplanix_kses_html() ); ?></aside>
	<div class="zxf-ov" data-zeplanix-fclose></div>
	<div class="zeplanix-inv-body">
		<?php echo wp_kses( zeplanix_zxf_rbar( $zeplanix_fid, $list, count( $avail ), zeplanix_count_fmt( $avail ) ), zeplanix_kses_html() ); ?>
	<?php endif; ?>
		<div class="zeplanix-cards<?php echo $list ? ' is-list' : ''; ?>" data-zeplanix-grid>
			<?php
			$i = 0;
			foreach ( $avail as $p ) {
				echo wp_kses( zeplanix_card( $p->ID, $i++ > 2 ), zeplanix_kses_html() );
			}
			?>
		</div>
		<div class="zeplanix-empty" data-zeplanix-empty hidden>
			<?php echo wp_kses( zeplanix_icon( 'search' ), zeplanix_svg_kses() ); ?>
			<h3><?php zeplanix_e( 'geen' ); ?></h3>
			<p><?php zeplanix_e( 'geen_sub' ); ?></p>
			<a class="zeplanix-btn is-wa" href="<?php echo esc_url( zeplanix_wa_link( zeplanix_l( 'Hallo ' . zeplanix_name() . ', ik zoek een wagen: ', 'Hello ' . zeplanix_name() . ', I am looking for a car: ', 'Bonjour ' . zeplanix_name() . ', je cherche un véhicule : ', 'Hallo ' . zeplanix_name() . ', ich suche ein Fahrzeug: ' , 'Hola ' . zeplanix_name() . ', busco un vehículo: ') ) ); ?>" target="_blank" rel="noopener"><?php echo wp_kses( zeplanix_icon( 'whatsapp' ), zeplanix_svg_kses() ); ?><?php zeplanix_e( 'zoekopdracht' ); ?></a>
		</div>

		<?php if ( 'ja' === $a['verkocht'] && $sold && zeplanix_mod( 'toon_verkocht' ) ) : ?>
		<section class="zeplanix-sold-wrap" data-zeplanix-sold>
			<div class="zeplanix-h"><h2><?php zeplanix_e( 'verkochte' ); ?></h2></div>
			<div class="zeplanix-cards is-sold">
				<?php
				foreach ( array_slice( $sold, 0, 6 ) as $p ) {
					echo wp_kses( zeplanix_card( $p->ID ), zeplanix_kses_html() );
				}
				?>
			</div>
		</section>
		<?php endif; ?>
	</div>
	<?php echo $side ? '</div>' : ''; ?>
</div>
	<?php
	$GLOBALS['zeplanix_aanbod_modus'] = '';
	return wp_kses( ob_get_clean(), zeplanix_kses_html() ); // 2.2.27: wp_kses als laatste stap
} );

/**
 * 2.0.4: stijl van de showroom (thema Signature) als allerlaatste stijl op de pagina,
 * zodat geen andere stijl van het thema of de plugin ze overschrijft.
 */
function zeplanix_showroom_css() {
	if ( empty( $GLOBALS['zeplanix_showroom_css'] ) && ! ( is_singular( ZEPLANIX_PT ) && 'signature' === zeplanix_page_style() ) ) {
		return;
	}
	$f = ZEPLANIX_DIR . 'assets/showroom.css';
	if ( ! file_exists( $f ) ) {
		return;
	}
	/* Bewust na alle andere stijlen: via de WordPress-API, op deze plek in de footer. */
	wp_register_style( 'zeplanix-showroom-sig', ZEPLANIX_URL . 'assets/showroom.css', array(), ZEPLANIX_VERSION );
	wp_print_styles( 'zeplanix-showroom-sig' );
}
add_action( 'wp_footer', 'zeplanix_showroom_css', 99 );

/* [zeplanix_recent]: zie includes/recent.php (1.46.0: ook als widget en blok, met verkochte voertuigen en automatische scroll). */

/** [zeplanix_taal] */
add_shortcode( 'zeplanix_taal', function ( $atts ) {
	$atts = shortcode_atts( array( 'achtergrond' => 'licht' ), $atts, 'zeplanix_taal' );
	if ( wp_style_is( 'zeplanix', 'registered' ) ) {
		wp_enqueue_style( 'zeplanix' );
	}
	$url = ( is_ssl() ? 'https://' : 'http://' ) . ( isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '' ) . ( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/' );
	$html = zeplanix_lang_switch( $url );
	if ( '' === $html || 'donker' === $atts['achtergrond'] ) {
		return wp_kses( $html, zeplanix_kses_html() ); // 2.2.9
	}
	return wp_kses( '<div class="zeplanix-taal-sc">' . $html . '</div>', zeplanix_kses_html() ); // 2.2.7: leesbaar op een lichte achtergrond
} );

/**
 * 2.2.7: shortcodes van Zeplanix One Pro tonen zonder Pro niets (geen ruwe [zeplanix_…]-tekst op de pagina).
 */
add_action( 'init', function () {
	foreach ( array( 'zeplanix_markt', 'zeplanix_inruil', 'zeplanix_huren' ) as $zeplanix_tag ) {
		if ( ! shortcode_exists( $zeplanix_tag ) ) {
			add_shortcode( $zeplanix_tag, '__return_empty_string' );
		}
	}
}, 99 );

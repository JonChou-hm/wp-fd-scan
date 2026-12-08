<?php
/**
 * 2.2.28: accentpalet van het thema voor iedereen (vroeger alleen Zeplanix One Pro).
 *
 * Keuzes: kleur van de stijl, blauw, rood, goud, groen, paars of de eigen accentkleur.
 * Opslag: zeplanix_settings['thema_accent'] (dezelfde sleutel als in Pro, dus geen migratie nodig).
 *
 * Werking per stijl:
 * - Signature, Modern en Luxe (thema-engine): de kleur van knoppen, labels en de taalknop (--zx-acc).
 * - Klassiek en Basis (geen thema-engine): de accentkleur van de website (--zeplanix-b en verwante tinten).
 *
 * Samen met een oudere Zeplanix One Pro (vóór 2.7.2, met Pro-licentie) blijft Pro het palet regelen,
 * zodat er nooit twee keuzelijsten of twee filters tegelijk actief zijn.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Keuzes van het palet: sleutel => [label, hex]. '' = kleur van de stijl, 'eigen' = accentkleur van de website. */
function zeplanix_accent_palet() {
	return array(
		''      => array( 'Kleur van de stijl', '' ),
		'blauw' => array( 'Blauw', '#2F6BFF' ),
		'rood'  => array( 'Rood', '#D7263D' ),
		'goud'  => array( 'Goud', '#B8892B' ),
		'groen' => array( 'Groen', '#0E8A5F' ),
		'paars' => array( 'Paars', '#6D3BE0' ),
		'eigen' => array( 'Eigen accentkleur', '' ),
	);
}

/**
 * Regelt deze plugin het palet? Ja, behalve wanneer een Zeplanix One Pro van vóór 2.7.2 met Pro-licentie draait:
 * die heeft zijn eigen keuzelijst, filter en opslag.
 */
function zeplanix_accent_palet_core() {
	if ( ! defined( 'ZOP_VERSION' ) ) {
		return true;
	}
	if ( version_compare( (string) ZOP_VERSION, '2.7.2', '>=' ) ) {
		return true;
	}
	return ! zeplanix_is_pro();
}

/** Gekozen paletkleur als geldige hex, of '' (kleur van de stijl / ongeldig). */
function zeplanix_accent_palet_hex() {
	$key = (string) zeplanix_opt( 'thema_accent' );
	$all = zeplanix_accent_palet();
	if ( '' === $key || ! isset( $all[ $key ] ) ) {
		return '';
	}
	if ( 'eigen' === $key ) {
		return (string) sanitize_hex_color( (string) zeplanix_opt( 'accent' ) ); // zeplanix_opt maakt een te lichte kleur al leesbaar op de website
	}
	return (string) zeplanix_accent_safe( $all[ $key ][1] );
}

/**
 * Accentkleur voor :root bij Klassiek en Basis (stijlen zonder thema-engine), of ''.
 * Bij Signature, Modern en Luxe blijft :root ongewijzigd, zoals vroeger in Pro: daar werkt het palet via --zx-acc.
 * 'eigen' is al de accentkleur van de website en verandert hier dus niets.
 */
function zeplanix_accent_palet_root() {
	if ( ! zeplanix_accent_palet_core() || 'eigen' === (string) zeplanix_opt( 'thema_accent' ) || zeplanix_thema() ) {
		return '';
	}
	return zeplanix_accent_palet_hex();
}

/* Thema-engine (Signature, Modern, Luxe): knoppen, labels en taalknop in de paletkleur. Prioriteit 20: na eventuele eigen filters. */
add_filter(
	'zeplanix_thema_vars',
	function ( $v, $t = null ) {
		if ( ! zeplanix_accent_palet_core() ) {
			return $v;
		}
		$hex = zeplanix_accent_palet_hex();
		if ( '' === $hex ) {
			return $v;
		}
		$v['--zx-acc']   = $hex;
		$v['--zx-acctx'] = '#FFFFFF';
		if ( is_array( $t ) && ! empty( $t['sig'] ) ) {
			/* Signature: ook het verloop van de hoofdknoppen, anders blijven die blauw naast een rode of gouden rest. */
			$v['--sig-grad'] = 'linear-gradient(115deg,' . $hex . ' 0%,color-mix(in srgb,' . $hex . ' 82%,#000) 100%)';
		}
		return $v;
	},
	20,
	2
);

/** Geldige sleutel uit een invoer, of null als de invoer niet geldig is. */
function zeplanix_accent_palet_clean( $raw ) {
	$key = is_scalar( $raw ) ? sanitize_key( (string) $raw ) : null;
	return ( null !== $key && array_key_exists( $key, zeplanix_accent_palet() ) ) ? $key : null;
}

/** Keuzelijst in Functies › Stijl & kleuren (rondjes met de kleur, toegankelijk als radiogroep). */
function zeplanix_accent_palet_field() {
	if ( ! zeplanix_accent_palet_core() ) {
		return; // oudere Pro toont zijn eigen keuzelijst
	}
	$cur  = (string) zeplanix_opt( 'thema_accent' );
	$own  = sanitize_hex_color( (string) zeplanix_opt( 'accent' ) );
	$own  = $own ? $own : '#2563EB';
	$desc = zeplanix_thema()
		? 'De kleur van knoppen, labels en de taalknop op je aanbod en je wagenpagina. "Kleur van de stijl" houdt de kleur van de gekozen stijl.'
		: 'De kleur van knoppen, labels, prijsaccenten en de taalknop. "Kleur van de stijl" gebruikt de accentkleur van de website hieronder.';
	?>
	<div class="m on is-static zx-pal" data-vs style="cursor:default;display:block;grid-column:1/-1">
		<b id="zx-pal-h">Accentkleur van het thema</b><span><?php echo esc_html( $desc ); ?></span>
		<div class="zx-swatches" role="radiogroup" aria-labelledby="zx-pal-h">
			<?php
			foreach ( zeplanix_accent_palet() as $key => $item ) :
				$bg = 'eigen' === $key ? $own : $item[1];
				?>
				<label class="zx-sw">
					<input type="radio" name="thema_accent" value="<?php echo esc_attr( $key ); ?>" <?php checked( $cur, (string) $key ); ?>>
					<i aria-hidden="true" class="<?php echo esc_attr( '' === $bg ? 'is-style' : '' ); ?>"<?php echo '' !== $bg ? ' style="background:' . esc_attr( $bg ) . '"' : ''; ?>></i>
					<span><?php echo esc_html( $item[0] ); ?></span>
				</label>
			<?php endforeach; ?>
		</div>
	</div>
	<?php
}

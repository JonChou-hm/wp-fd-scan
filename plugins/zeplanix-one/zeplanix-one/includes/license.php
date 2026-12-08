<?php
/**
 * Pakketten in de gratis kern.
 *
 * De kern (deze plugin, WordPress.org) is volledig gratis en bevat geen betaalde code.
 * Betaalde functies zitten in de aparte plugin "Zeplanix One Pro" (licentie via Freemius, net zoals Elementor Pro).
 * Die plugin vertelt de kern via de filter 'zeplanix_plan_level' welk pakket de website heeft; de kern zelf
 * gebruikt dat niveau alleen voor labels en uitleg in het beheer, nooit om code in de kern te vergrendelen.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* Productnaam. Eén plek: wijzig je de naam, dan verandert hij overal in het beheer. */
if ( ! defined( 'ZEPLANIX_BRAND' ) ) {
	define( 'ZEPLANIX_BRAND', 'Zeplanix One' );
}
if ( ! defined( 'ZEPLANIX_BRAND_URL' ) ) {
	define( 'ZEPLANIX_BRAND_URL', 'https://zeplanix.com/' );
}

/** Productnaam voor het beheer. */
function zeplanix_brand() {
	return (string) apply_filters( 'zeplanix_brand', ZEPLANIX_BRAND );
}

/** De eigenaarsinstallatie bestaat niet in de kern (compatibiliteit met oudere code). */
function zeplanix_is_master() {
	return false;
}

/**
 * De gratis kern gebruikt geen Freemius (geen opt-in, niets naar buiten). Licenties en updates van Pro lopen via
 * Zeplanix One Pro. Deze functie blijft bestaan voor oudere code en uitbreidingen.
 *
 * @return null
 */
function zeplanix_fs() {
	return null;
}

/* ---------- Pakketten ----------
 * 0 = Free (deze plugin) · 1 = Pro · 2 = Pro Suite (beide via Zeplanix One Pro).
 */
function zeplanix_plans() {
	return array(
		0 => array( 'free', 'Free' ),
		1 => array( 'pro', 'Pro' ),
		2 => array( 'prosuite', 'Pro Suite' ),
	);
}

/**
 * Prijzen per pakket (excl. btw), alleen voor uitleg in het beheer. De echte prijs komt bij het afrekenen uit Freemius.
 */
function zeplanix_prices() {
	return (array) apply_filters(
		'zeplanix_prices',
		array(
			'currency'   => 'EUR',
			'pro'        => array( 'month' => array( 1 => 29.99, 5 => 99.99, 25 => 349.99 ), 'year' => array( 1 => 299.88, 5 => 999.88, 25 => 3499.88 ) ), // 2.2.32: 5 sites = 999,88 zoals Freemius en zeplanix.com
			'prosuite'   => array( 'month' => array( 1 => 59.99, 5 => 199.99, 25 => 699.99 ), 'year' => array( 1 => 598.88, 5 => 1998.88, 25 => 6998.88 ) ),
			'rent_addon' => array( 'month' => array( 1 => 20.00 ), 'year' => array( 1 => 198.11 ) ), // verschil Pro → Pro + Rent in Freemius (49,99 − 29,99; 497,99 − 299,88)
			'trial_days' => 3, // 2.2.32: proef 3 dagen zoals Freemius (One Pro 2.7.3)
		)
	);
}

/** Bedrag als "€ 29,99". */
function zeplanix_price_txt( $amount ) {
	return '€ ' . number_format_i18n( (float) $amount, 2 );
}

/** Hoogste pakketniveau. */
function zeplanix_plan_max() {
	return count( zeplanix_plans() ) - 1;
}

/** Pakketcode (free, pro, prosuite) → niveau 0–2. Oude code 'proplus' = Pro Suite. */
function zeplanix_plan_level_of( $code ) {
	if ( 'proplus' === $code ) {
		$code = 'prosuite';
	}
	foreach ( zeplanix_plans() as $lvl => $p ) {
		if ( $p[0] === $code ) {
			return $lvl;
		}
	}
	return 0;
}

/** Naam van een pakket ("Pro Suite"). */
function zeplanix_plan_name( $code_or_level ) {
	$plans = zeplanix_plans();
	$lvl   = is_int( $code_or_level ) ? $code_or_level : zeplanix_plan_level_of( (string) $code_or_level );
	return isset( $plans[ $lvl ] ) ? $plans[ $lvl ][1] : $plans[0][1];
}

/** Is de plugin Zeplanix One Pro geïnstalleerd en geladen? */
function zeplanix_pro_active() {
	return defined( 'ZOP_VERSION' ) && version_compare( ZOP_VERSION, '2.2.6', '>=' ); // 2.2.6: Pro-functies volledig in Pro (Zeplanix One 2.2.5) // 2.2.0: een oudere Pro start niet meer (nieuw voorvoegsel)
}

/** Pakketniveau zoals Zeplanix One Pro het doorgeeft (zonder Pro: 0 = Free). */
function zeplanix_plan_level() {
	return max( 0, min( zeplanix_plan_max(), (int) apply_filters( 'zeplanix_plan_level', 0 ) ) );
}

/** Echt pakketniveau (compatibiliteit; gelijk aan zeplanix_plan_level). */
function zeplanix_plan_level_real() {
	return zeplanix_plan_level();
}

/** Heeft deze website minstens dit pakket? */
function zeplanix_has_plan( $code ) {
	return zeplanix_plan_level() >= zeplanix_plan_level_of( $code );
}

/** Minstens Pro? */
function zeplanix_is_pro() {
	return zeplanix_plan_level() >= 1;
}

/** Heeft deze website Zeplanix Rent? Alleen Zeplanix One Pro kan dit aanzetten. */
function zeplanix_has_rent() {
	return (bool) apply_filters( 'zeplanix_has_rent', false );
}

/** Is de Rent-uitbreiding actief? (ingevuld door de plugin Zeplanix Rent). */
function zeplanix_rent_addon_active() {
	return (bool) apply_filters( 'zeplanix_rent_addon_active', false );
}

/** Pagina met de prijzen (zeplanix.com). */
function zeplanix_pricing_url() {
	/* 2.1.12: de prijspagina in de taal van het beheer (zeplanix.com heeft en, nl, fr, de en es). */
	$lang = function_exists( 'zeplanix_admin_lang' ) && is_admin() ? zeplanix_admin_lang() : '';
	$pre  = in_array( $lang, array( 'nl', 'fr', 'de', 'es' ), true ) ? $lang . '/' : '';
	return (string) apply_filters( 'zeplanix_pricing_url', trailingslashit( ZEPLANIX_BRAND_URL ) . $pre . 'one/pricing/' );
}

/** Link om Zeplanix One Pro te bekijken of te kopen. */
function zeplanix_upgrade_url() {
	return (string) apply_filters( 'zeplanix_upgrade_url', zeplanix_pricing_url() );
}

/** Proef starten: zonder Pro is dat dezelfde link als upgraden. */
function zeplanix_trial_url() {
	return (string) apply_filters( 'zeplanix_trial_url', zeplanix_upgrade_url() );
}

/** Link om de Rent-uitbreiding te kopen. */
function zeplanix_rent_addon_url() {
	return (string) apply_filters( 'zeplanix_rent_addon_url', zeplanix_pricing_url() . '#plans' );
}

/** Korte omschrijving van het pakket voor in de balk bovenaan. */
function zeplanix_plan_label() {
	return (string) apply_filters( 'zeplanix_plan_label', strtoupper( zeplanix_plan_name( zeplanix_plan_level() ) ) );
}

/** Klein label met de pakketnaam ("PRO SUITE") bij een functie uit Zeplanix One Pro. */
function zeplanix_plan_tag( $code ) {
	return '<em class="tag is-pro">' . esc_html( strtoupper( zeplanix_plan_name( $code ) ) ) . '</em>';
}

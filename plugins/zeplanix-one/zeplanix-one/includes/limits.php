<?php
/**
 * 2.1.5 – Geen grens op het aantal voertuigen. De gratis plugin beperkt niets van wat ze zelf kan
 * (regels 5 en 6 van WordPress.org). Deze functies blijven bestaan voor bestaande aanroepen.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Geen grens (0). */
function zeplanix_vehicle_limit() {
	return 0;
}

/** Geen melding meer over een grens. */
function zeplanix_limit_box( $context = 'notice' ) {
	return '';
}

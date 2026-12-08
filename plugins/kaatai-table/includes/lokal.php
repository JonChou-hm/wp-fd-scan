<?php
/**
 * Regeln fuer das Essen IM LOKAL - sie gelten nur, solange das Geraet an
 * einem Tisch bestellt (kaatai_tisch_aktuell()), nicht im Liefer- und
 * Abholshop.
 *
 * STEUER (Stand 01.01.2026, Steueraenderungsgesetz 2025): Speisen 7 % - im
 * Lokal wie ausser Haus. Getraenke im Lokal 19 %: Die Restaurantdienstleistung
 * ist ermaessigt "mit Ausnahme der Abgabe von Getraenken". Das trifft auch
 * Milchmischgetraenke wie Ayran, die ausser Haus als Lieferung 7 % tragen und
 * im Shop deshalb mit der ermaessigten Steuerklasse gepflegt sind. Am Tisch
 * kommt jedes Getraenk darum in die Standardklasse. Der Bruttopreis der Karte
 * bleibt, nur der Steueranteil darin aendert sich.
 *
 * PFAND: Im Lokal wird keins berechnet (Kahraman 09.11.2026) - die Dose
 * bleibt im Lokal. Nimmt der Gast sie mit, schlaegt der Kellner das Pfand
 * beim Abrechnen auf. Der Betrag je Posten wird trotzdem an der Bestellung
 * gemerkt (betrieb.php, `_kaatai_pfand`), damit der Kellner ihn kennt.
 *
 * @package kaatai-tisch
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Kategorie-Slugs der Getraenke, samt Unterkategorien.
 *
 * @return int[] Term-IDs.
 */
function kaatai_tisch_getraenke_terme() {
	static $ids = null;
	if (null === $ids) {
		$ids = array();
		foreach ((array) apply_filters('kaatai_tisch_getraenke_kategorien', array('getraenke', 'getranke', 'drinks')) as $slug) {
			$term = get_term_by('slug', $slug, 'product_cat');
			if (!$term) {
				continue;
			}
			$ids[] = (int) $term->term_id;
			foreach ((array) get_term_children($term->term_id, 'product_cat') as $kind) {
				$ids[] = (int) $kind;
			}
		}
	}
	return $ids;
}

/**
 * Ist das Produkt (oder bei einer Variante: das Hauptprodukt) ein Getraenk?
 *
 * @param WC_Product $produkt
 */
function kaatai_tisch_ist_getraenk($produkt) {
	$terme = kaatai_tisch_getraenke_terme();
	if (!$terme) {
		return false;
	}
	$id = $produkt->get_parent_id() ? $produkt->get_parent_id() : $produkt->get_id();
	return (bool) array_intersect($terme, array_map('intval', wc_get_product_term_ids($id, 'product_cat')));
}

/** Getraenke am Tisch: Standardsteuerklasse (19 %). */
function kaatai_tisch_steuerklasse_im_lokal($klasse, $produkt) {
	if ('' === $klasse || '' === kaatai_tisch_aktuell() || !$produkt instanceof WC_Product) {
		return $klasse;
	}
	return kaatai_tisch_ist_getraenk($produkt) ? '' : $klasse;
}
add_filter('woocommerce_product_get_tax_class', 'kaatai_tisch_steuerklasse_im_lokal', 20, 2);
add_filter('woocommerce_product_variation_get_tax_class', 'kaatai_tisch_steuerklasse_im_lokal', 20, 2);

/*
 * DER KARTENPREIS BLEIBT. Mit Preisen inklusive Steuer rechnet WooCommerce bei
 * einer abweichenden Steuerklasse den Bruttopreis um: Es nimmt die Basissteuer
 * der UNGEFILTERTEN Klasse heraus (Ayran: 7 %) und schlaegt den neuen Satz auf
 * (19 %) - 1,50 EUR wurden so 1,67 EUR (gemessen 09.11.2026, Bestellung #1620).
 * Am Tisch gilt der Preis der Karte; geaendert wird nur der Steueranteil darin.
 * Ohne Folgen fuer die uebrigen Posten: Im Lokal sind Basis- und Kundenstandort
 * derselbe, die Anpassung greift sonst nie.
 */
add_filter('woocommerce_adjust_non_base_location_prices', function ($anpassen) {
	return '' === kaatai_tisch_aktuell() ? $anpassen : false;
}, 20);

/* Kein Pfand am Tisch - abgeschaltet an der Quelle (wc-simple-csv ab 1.10.2). */
add_filter('wcsc_pfand_aktiv', function ($aktiv) {
	return '' === kaatai_tisch_aktuell() ? $aktiv : false;
});

/*
 * Seiten im Tischmodus zeigen andere Steueranteile und keinen Pfandhinweis.
 * Ein Seiten-Cache darf sie nicht an Liefergaeste ausliefern (und umgekehrt
 * fragt ein Cache bei gesetztem Warenkorb-Cookie ohnehin den Server).
 */
add_action('template_redirect', function () {
	if ('' !== kaatai_tisch_aktuell()) {
		nocache_headers();
	}
}, 1);

<?php
/**
 * Kuechenbon: jede neue Bestellung als knapper Bon an die Kueche (#174).
 *
 * Seit #177 im Plugin statt im Theme: Der Bon muss auch in Shops laufen, die
 * ein anderes Theme tragen (die mor3-Shops laufen noch auf Salient), und die
 * Tischbestellung braucht ihn mit der Art „Tisch".
 *
 * Kahraman am 06.11.2026: „das ist eigentlich nur ein Speisennamen mit
 * Anpassungen". Genau das steht auf dem Bon - Art, Termin, Positionen mit
 * Optionen, Anmerkung. KEINE Preise: Die Kueche kocht, sie kassiert nicht,
 * und jede Zahl auf dem Bon ist eine Zahl, die beim Lesen im Weg steht.
 *
 * Eine eigene WooCommerce-Mail statt eines zweiten Empfaengers bei
 * „Neue Bestellung": Die Admin-Mail traegt Preise, Steuern und Adressblock in
 * Kleinschrift - fuer den Inhaber richtig, fuer den Pass falsch. Als eigene
 * Mail steht sie unter WooCommerce -> Einstellungen -> E-Mails, mit eigenem
 * Empfaenger (Kueche, Tresen, spaeter die Adresse eines Druckers) und eigenem
 * Schalter.
 *
 * Standard ist AUS. Ohne eingetragene Kuechenadresse ginge der Bon an die
 * Admin-Adresse, also doppelt an den Inhaber - das schaltet jeder Shop
 * bewusst ein.
 *
 * @package kaatai-tisch
 */

if (!defined('ABSPATH')) {
	exit;
}

add_filter('woocommerce_email_classes', function ($emails) {
	// Erst hier laden: WC_Email existiert erst, wenn WooCommerce seine Mails aufbaut.
	require_once __DIR__ . '/class-kaatai-kuechenbon-email.php';
	/*
	 * EINE Instanz je Anfrage. Der Konstruktor haengt die Statushaken an; laeuft
	 * dieser Filter ein zweites Mal (Vorschau, ein anderes Plugin), haengen sie
	 * sonst doppelt - und der Bon kommt doppelt.
	 */
	static $bon = null;
	if (null === $bon) {
		$bon = new Kaatai_Tisch_Email_Kuechenbon();
	}
	$emails['Kaatai_Tisch_Email_Kuechenbon'] = $bon;
	return $emails;
});

/**
 * Text fuer den Bon: ohne weiche Trennstriche.
 *
 * `Speise&shy;gruppe` hilft dem Umbruch im Shop (kaatai_shop_trennstellen);
 * ein Textdrucker macht daraus einen sichtbaren Strich - auch mitten im
 * Gerichtnamen.
 *
 * @param string $text
 * @return string
 */
function kaatai_tisch_kuechenbon_text($text) {
	$text = html_entity_decode(wp_strip_all_tags((string) $text), ENT_QUOTES, 'UTF-8');
	return trim(str_replace("\u{00AD}", '', $text));
}

/**
 * Wie die Bestellung zum Gast kommt - die erste Zeile des Bons.
 *
 * Gelesen an der Versandart, nicht am Wunschtermin: Abholung haengt hier als
 * eigenes Verfahren (`pickup_location`, siehe tools/einrichtung/
 * kasse-lieferdienst.php), in aelteren Shops noch als `local_pickup` in der
 * Zone. Beides ist Abholung.
 *
 * Eine Tischbestellung (Meta `_kaatai_tisch`) geht vor: Sie hat gar keine
 * Versandart.
 *
 * @param WC_Order $order
 * @return string 'tisch', 'lieferung', 'abholung' oder 'bestellung' (ohne Versandart).
 */
function kaatai_tisch_kuechenbon_art($order) {
	if ('' !== (string) $order->get_meta('_kaatai_tisch')) {
		return 'tisch';
	}
	$methoden = $order->get_shipping_methods();
	if (!$methoden) {
		return 'bestellung';
	}
	foreach ($methoden as $methode) {
		if (in_array($methode->get_method_id(), array('pickup_location', 'local_pickup'), true)) {
			return 'abholung';
		}
	}
	return 'lieferung';
}

/**
 * Die Art als Wort fuer Bon und Betreff.
 *
 * @param string   $art   Ergebnis von kaatai_tisch_kuechenbon_art().
 * @param WC_Order $order Fuer die Tischnummer.
 * @return string
 */
function kaatai_tisch_kuechenbon_art_text($art, $order) {
	if ('tisch' === $art) {
		/* translators: %s: Tischnummer. */
		return sprintf(__('Table %s', 'kaatai-table'), (string) $order->get_meta('_kaatai_tisch'));
	}
	$texte = array(
		'lieferung'  => __('Delivery', 'kaatai-table'),
		'abholung'   => __('Pickup', 'kaatai-table'),
		'bestellung' => __('Order', 'kaatai-table'),
	);
	return isset($texte[$art]) ? $texte[$art] : $texte['bestellung'];
}

/**
 * Ein Merkmal ohne Wahl - das Produkt kennt dafuer genau einen Wert?
 *
 * Kahraman am 18.11.2026: „es kommt immer wieder Speisegruppe: xyz". Der Shop
 * schreibt Merkmale wie „Speisegruppe: Vegetarisch" an den Posten, auch wenn das
 * Gericht nur diesen einen Wert hat - fuer Kellner und Kueche Rauschen. Hat das
 * Produkt (bei einer Variante: das Elternprodukt) mehrere Werte, hat der Gast
 * gewaehlt (Doener: Gefluegel oder Kalb & Rind), und das gehoert auf den Bon.
 *
 * @param WC_Product|null $produkt
 * @param string          $schluessel Anzeigename des Merkmals am Posten.
 * @return bool
 */
function kaatai_tisch_merkmal_ohne_wahl($produkt, $schluessel) {
	if (!$produkt instanceof WC_Product) {
		return false;
	}
	$eltern = $produkt->get_parent_id() ? wc_get_product($produkt->get_parent_id()) : $produkt;
	if (!$eltern instanceof WC_Product) {
		return false;
	}
	$gleich = function ($text) {
		return strtolower(kaatai_tisch_kuechenbon_text($text));
	};
	$suche = $gleich($schluessel);
	foreach ($eltern->get_attributes() as $name => $merkmal) {
		if (!$merkmal instanceof WC_Product_Attribute) {
			continue;
		}
		if (in_array($suche, array($gleich(wc_attribute_label($name, $eltern)), $gleich(preg_replace('/^pa_/', '', $name))), true)) {
			return count($merkmal->get_options()) <= 1;
		}
	}
	return false;
}

/**
 * Die Positionen ohne Preise, die Optionen ohne Aufpreis.
 *
 * wc-simple-csv legt Extras als `Gruppe: Name (+1,50 €)` an den Posten
 * (class-extras.php). Der Aufpreis gehoert auf die Rechnung, nicht auf den
 * Bon - er wird hier abgeschnitten, der Name bleibt.
 *
 * NUR EIN PREIS WIRD ABGESCHNITTEN: Die Klammer muss mit `+` und einer Ziffer
 * beginnen. „Pizza (+Käse)" als Optionsname bleibt stehen. Das liest eine
 * Anzeige-Zeichenkette statt strukturierter Daten - aendert wc-simple-csv das
 * Format, stehen die Aufpreise wieder auf dem Bon, aber kein Name geht verloren.
 *
 * Die Artikelnummer steht VORN, wie in der Mail an den Betrieb
 * (gastro-bestellung.php, „DIE ARTIKELNUMMER AUF DEN BON"): Wer vom Bon in
 * die Kasse tippt, tippt Nummern.
 *
 * @param WC_Order $order
 * @return array<int, array{id:int, menge:int, nummer:string, name:string, optionen:array<int, array{0:string,1:string}>}>
 */
function kaatai_tisch_kuechenbon_positionen($order) {
	$raus = array();
	foreach ($order->get_items() as $posten) {
		$optionen = array();
		$produkt  = is_callable(array($posten, 'get_product')) ? $posten->get_product() : null;
		foreach ($posten->get_all_formatted_meta_data('_') as $meta) {
			if (kaatai_tisch_merkmal_ohne_wahl($produkt, $meta->display_key)) {
				continue;
			}
			$wert = kaatai_tisch_kuechenbon_text($meta->display_value);
			$wert = trim(preg_replace('/\s*\(\+\s*\d[^()]*\)$/u', '', $wert));
			if ('' === $wert) {
				continue;
			}
			$optionen[] = array(kaatai_tisch_kuechenbon_text($meta->display_key), $wert);
		}
		// Platz am Tisch (0.7.0): zuerst, damit an den richtigen Stuhl gebracht wird.
		if ('' !== (string) $posten->get_meta('_kaatai_platz')) {
			array_unshift($optionen, array('', function_exists('kaatai_tisch_platz_text') ? kaatai_tisch_platz_text((int) $posten->get_meta('_kaatai_platz')) : ''));
		}
		$raus[] = array(
			'id'       => (int) $posten->get_id(),
			'menge'    => (int) $posten->get_quantity(),
			'nummer'   => $produkt instanceof WC_Product ? (string) $produkt->get_sku() : '',
			'name'     => kaatai_tisch_kuechenbon_text($posten->get_name()),
			'optionen' => $optionen,
		);
	}
	return $raus;
}

/**
 * Der Wunschtermin als Satz - aus dem Theme, wenn es da ist.
 *
 * Das Theme kaatai-shop schreibt den Termin bereits in Bestellansicht und
 * Betriebs-Mail (`kaatai_shop_wunschtermin_text`); derselbe Satz gehoert auf den
 * Bon. Ohne das Theme (Salient) gibt es die Wunschzeit-Felder gar nicht - dann
 * steht auch kein Termin auf dem Bon.
 *
 * @param WC_Order $order
 * @return string
 */
function kaatai_tisch_kuechenbon_termin($order) {
	return function_exists('kaatai_shop_wunschtermin_text') ? (string) kaatai_shop_wunschtermin_text($order) : '';
}

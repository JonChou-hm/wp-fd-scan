<?php
/**
 * FUNKTIONEN AN UND AUS (1.1.0, #222) - Kahraman 16.11.2026: „eine zentrale
 * Einstellungsseite, auf der ich Lieferung, Abholung, Tisch reservieren und
 * Am Tisch bestellen an- und wieder ausschalten kann".
 *
 *   Lieferung, Abholung   WooCommerce-Versandarten. Abgeschaltet verschwinden
 *                         ihre Raten an der Kasse - in jedem Theme (Salient in
 *                         den mor3-Shops genauso wie kaatai-shop). Abholung =
 *                         local_pickup und pickup_location (Blocks), alles
 *                         andere zaehlt als Lieferung.
 *   Tisch reservieren     derselbe Schalter wie bisher (`kaatai_tisch_reservierung[an]`),
 *                         nur hierher verlegt - eine Quelle, kein zweiter Wert.
 *   Am Tisch bestellen    Tischmodus. Abgeschaltet zeigen QR-Code und /tisch/
 *                         „gerade nicht moeglich", und kein Shop-Besuch landet
 *                         im Tischmodus. Tische, Tokens und gedruckte QR-Codes
 *                         bleiben - wieder an, gilt alles wie vorher.
 *
 *   kaatai_tisch_funktionen   array{lieferung:bool, abholung:bool, am_tisch:bool}
 *
 * Fehlt die Option (Shop von vor 1.1.0), ist alles an: Ein Update schaltet
 * nichts ab, was vorher lief.
 *
 * @package kaatai-table
 */

if (!defined('ABSPATH')) {
	exit;
}

/** @return array{lieferung:bool, abholung:bool, reservieren:bool, am_tisch:bool} */
function kaatai_tisch_funktionen() {
	$f = (array) get_option('kaatai_tisch_funktionen', array());
	return array(
		'lieferung'   => !isset($f['lieferung']) || (bool) $f['lieferung'],
		'abholung'    => !isset($f['abholung']) || (bool) $f['abholung'],
		'reservieren' => kaatai_tisch_res_an(),
		'am_tisch'    => !isset($f['am_tisch']) || (bool) $f['am_tisch'],
	);
}

/** @param string $funktion lieferung, abholung, reservieren oder am_tisch. */
function kaatai_tisch_funktion_an($funktion) {
	$f = kaatai_tisch_funktionen();
	return !empty($f[$funktion]);
}

/** Zaehlt eine Versandart als Abholung? Alles andere ist Lieferung. */
function kaatai_tisch_ist_abholung($methode) {
	$abholung = (array) apply_filters('kaatai_tisch_abholung_versandarten', array('local_pickup', 'pickup_location'));
	return in_array((string) $methode, $abholung, true);
}

/* ==================================================================
   LIEFERUNG UND ABHOLUNG: die Raten an der Kasse
   ================================================================== */

add_filter('woocommerce_package_rates', function ($raten) {
	$lieferung = kaatai_tisch_funktion_an('lieferung');
	$abholung  = kaatai_tisch_funktion_an('abholung');
	if ($lieferung && $abholung) {
		return $raten;
	}
	foreach ($raten as $id => $rate) {
		$ist_abholung = kaatai_tisch_ist_abholung($rate->get_method_id());
		if (($ist_abholung && !$abholung) || (!$ist_abholung && !$lieferung)) {
			unset($raten[$id]);
		}
	}
	return $raten;
}, 100);

/*
 * WooCommerce merkt sich die Raten je Warenkorb in der Sitzung. Ohne den
 * Schalterstand im Paket saehe ein Gast mit vollem Korb die abgeschaltete
 * Lieferung weiter, bis sich am Korb etwas aendert.
 */
add_filter('woocommerce_cart_shipping_packages', function ($pakete) {
	$stand = (kaatai_tisch_funktion_an('lieferung') ? 'L' : 'l') . (kaatai_tisch_funktion_an('abholung') ? 'A' : 'a');
	foreach ($pakete as $i => $paket) {
		$pakete[$i]['kaatai_funktionen'] = $stand;
	}
	return $pakete;
});

/*
 * Die Block-Kasse zeigt den Umschalter „Versand | Abholung", sobald „Abholung
 * vor Ort" (pickup_location) eingeschaltet ist - unabhaengig von den Raten.
 * Abholung aus heisst deshalb auch: diese Einstellung gilt als aus. Gespeichert
 * wird nichts; wieder an, steht dort, was der Betrieb eingerichtet hatte.
 */
add_filter('option_woocommerce_pickup_location_settings', function ($einstellung) {
	// Nicht im Admin: Speichert dort jemand die Abholung, schriebe er sonst „aus" fest (Review #226).
	if (is_array($einstellung) && !is_admin() && !kaatai_tisch_funktion_an('abholung')) {
		$einstellung['enabled'] = 'no';
	}
	return $einstellung;
});

/* Fuer das Theme kaatai-shop (Vorwahl-Popup): Welche Wege bietet der Shop? */
add_filter('kaatai_shop_lieferung_an', function ($an) {
	return $an && kaatai_tisch_funktion_an('lieferung');
});
add_filter('kaatai_shop_abholung_an', function ($an) {
	return $an && kaatai_tisch_funktion_an('abholung');
});

/* ==================================================================
   SPEICHERN
   ================================================================== */

add_action('admin_post_kaatai_funktionen_speichern', function () {
	if (!current_user_can('manage_woocommerce')) {
		wp_die(esc_html__('Not allowed.', 'kaatai-table'), 403);
	}
	check_admin_referer('kaatai_funktionen_speichern');
	// Erst jeden Wert bereinigen, dann zaehlen nur die Schluessel (die angehakten Funktionen).
	$roh = isset($_POST['funktion']) && is_array($_POST['funktion']) ? map_deep(wp_unslash($_POST['funktion']), 'sanitize_key') : array();
	$an  = array_map('sanitize_key', array_keys($roh));
	update_option('kaatai_tisch_funktionen', array(
		'lieferung' => in_array('lieferung', $an, true),
		'abholung'  => in_array('abholung', $an, true),
		'am_tisch'  => in_array('am_tisch', $an, true),
	), true);
	$res       = (array) get_option('kaatai_tisch_reservierung', array());
	$res['an'] = in_array('reservieren', $an, true);
	update_option('kaatai_tisch_reservierung', $res, false);
	wp_safe_redirect(kaatai_tisch_get_adresse('kaatai_tische_reiter', array('gespeichert' => '1'), admin_url('admin.php?page=kaatai-tische')));
	exit;
});

/* ==================================================================
   DIE UEBERSICHT: WooCommerce -> KaaTai Table
   ================================================================== */

/**
 * Je Funktion: Name, was sie tut, wohin sie fuehrt und was ihr fehlt.
 *
 * @return array<string, array{name:string, text:string, link:string, fehlt:string}>
 */
function kaatai_tisch_funktionen_beschreibung() {
	$d          = kaatai_tisch_daten();
	$methoden   = array('lieferung' => 0, 'abholung' => 0);
	if (class_exists('WC_Shipping_Zones')) {
		$zonen   = WC_Shipping_Zones::get_zones();
		$zonen[] = array('shipping_methods' => (new WC_Shipping_Zone(0))->get_shipping_methods(true));
		foreach ($zonen as $zone) {
			foreach ((array) $zone['shipping_methods'] as $m) {
				if ('yes' === $m->enabled) {
					$methoden[kaatai_tisch_ist_abholung($m->id) ? 'abholung' : 'lieferung']++;
				}
			}
		}
	}
	// Abholung vor Ort der Block-Kasse - ungefiltert gelesen, sonst hiesse „aus" hier „fehlt".
	$abholort = (array) get_option('woocommerce_pickup_location_settings', array());
	if (kaatai_tisch_funktion_an('abholung') && 'yes' === ($abholort['enabled'] ?? 'no')) {
		$methoden['abholung']++;
	}
	$versand = admin_url('admin.php?page=wc-settings&tab=shipping');
	return array(
		'lieferung'   => array(
			'name'  => __('Delivery', 'kaatai-table'),
			'text'  => __('Guests can choose delivery at checkout.', 'kaatai-table'),
			'link'  => $versand,
			'fehlt' => $methoden['lieferung'] ? '' : __('No delivery method is set up in WooCommerce → Shipping.', 'kaatai-table'),
		),
		'abholung'    => array(
			'name'  => __('Pickup', 'kaatai-table'),
			'text'  => __('Guests can choose pickup at checkout.', 'kaatai-table'),
			'link'  => $versand,
			'fehlt' => $methoden['abholung'] ? '' : __('No pickup method (Local pickup) is set up in WooCommerce → Shipping.', 'kaatai-table'),
		),
		'reservieren' => array(
			'name'  => __('Reserve a table', 'kaatai-table'),
			'text'  => __('Guests reserve online on the floor plan. Staff can always add reservations in the staff view.', 'kaatai-table'),
			'link'  => kaatai_tisch_url('reservieren'),
			'fehlt' => kaatai_tisch_res_max_plaetze() ? '' : __('No table can be booked online yet – add tables under Settings.', 'kaatai-table'),
		),
		'am_tisch'    => array(
			'name'  => __('Order at the table', 'kaatai-table'),
			'text'  => __('Guests scan the QR code on the table and order; staff open the table with a PIN. When off, QR codes show “not available right now” and stay valid.', 'kaatai-table'),
			'link'  => kaatai_tisch_url('tisch'),
			'fehlt' => $d['tische'] ? '' : __('No tables set up yet – add them under Settings.', 'kaatai-table'),
		),
	);
}

/* CSS der Schalter ueber den regulaeren Weg (wp.org, wie Review #221). */
add_action('admin_enqueue_scripts', function ($seite) {
	if ('woocommerce_page_kaatai-tische' !== $seite) {
		return;
	}
	wp_register_style('kaatai-table-schalter', false, array(), KAATAI_TISCH_VERSION);
	wp_enqueue_style('kaatai-table-schalter');
	wp_add_inline_style('kaatai-table-schalter', '.kaatai-schalter{max-width:820px}'
		. '.kaatai-schalter .zeile{display:flex;gap:16px;align-items:flex-start;background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:16px;margin:0 0 12px}'
		. '.kaatai-schalter .zeile.ist-aus{background:#f6f7f7}'
		. '.kaatai-schalter .knipser{position:relative;flex:0 0 52px;height:28px;margin-top:2px}'
		. '.kaatai-schalter .knipser input{position:absolute;opacity:0;width:52px;height:28px;margin:0;cursor:pointer;z-index:1}'
		. '.kaatai-schalter .knipser span{position:absolute;inset:0;border-radius:14px;background:#c3c4c7;transition:background .15s}'
		. '.kaatai-schalter .knipser span:after{content:"";position:absolute;top:3px;left:3px;width:22px;height:22px;border-radius:50%;background:#fff;transition:left .15s}'
		. '.kaatai-schalter .knipser input:checked+span{background:#1f7a4d}'
		. '.kaatai-schalter .knipser input:checked+span:after{left:27px}'
		. '.kaatai-schalter .knipser input:focus-visible+span{outline:2px solid #2271b1;outline-offset:2px}'
		. '.kaatai-schalter h3{margin:0 0 4px;font-size:16px}.kaatai-schalter p{margin:2px 0}'
		. '.kaatai-schalter .zustand{font-weight:600}.kaatai-schalter .fehlt{color:#b32d2e}');
});

function kaatai_tisch_funktionen_uebersicht() {
	$an = kaatai_tisch_funktionen();
	?>
	<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="kaatai-schalter">
		<input type="hidden" name="action" value="kaatai_funktionen_speichern">
		<?php wp_nonce_field('kaatai_funktionen_speichern'); ?>
		<p class="description"><?php esc_html_e('Switch the shop\'s ways to order on and off. Settings and data stay when a function is off.', 'kaatai-table'); ?></p>
		<?php foreach (kaatai_tisch_funktionen_beschreibung() as $schluessel => $f) : ?>
			<div class="zeile<?php echo $an[$schluessel] ? '' : ' ist-aus'; ?>" data-funktion="<?php echo esc_attr($schluessel); ?>">
				<label class="knipser"><input type="checkbox" name="funktion[<?php echo esc_attr($schluessel); ?>]" value="1" <?php checked($an[$schluessel]); ?> aria-label="<?php echo esc_attr($f['name']); ?>"><span></span></label>
				<div>
					<h3><?php echo esc_html($f['name']); ?> · <span class="zustand"><?php echo $an[$schluessel] ? esc_html__('on', 'kaatai-table') : esc_html__('off', 'kaatai-table'); ?></span></h3>
					<p><?php echo esc_html($f['text']); ?> <a href="<?php echo esc_url($f['link']); ?>"><?php echo esc_html(in_array($schluessel, array('lieferung', 'abholung'), true) ? __('Shipping settings', 'kaatai-table') : preg_replace('#^https?://#', '', $f['link'])); ?></a></p>
					<?php if ($an[$schluessel] && '' !== $f['fehlt']) : ?><p class="fehlt"><?php echo esc_html($f['fehlt']); ?></p><?php endif; ?>
				</div>
			</div>
		<?php endforeach; ?>
		<?php submit_button(__('Save', 'kaatai-table')); ?>
	</form>
	<?php
}

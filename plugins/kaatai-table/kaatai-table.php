<?php
/**
 * Plugin Name: KaaTai Table – QR Table Ordering & Reservations for WooCommerce
 * Plugin URI: https://ki-agentur.kaatai.de/en/loesungen/bestellsystem-gastronomie
 * Description: Guests order from their table via QR code, staff open tables with a PIN, the kitchen gets a ticket. Plus table reservations on your floor plan.
 * Version: 1.4.5
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: KaaTai
 * Author URI: https://kaatai.de
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: kaatai-table
 * WC requires at least: 8.0
 *
 * Entwurf: Vault github-GastroMarketing/design-tischbestellung.md (#173, #174, #177).
 *
 * Bewusst ein Plugin und kein Theme-Code: Tische, Sitzungen und Bestellwege
 * sind Funktion und Daten. Sie muessen in jedem Shop laufen - auch in den
 * mor3-Shops, die noch das Theme Salient tragen. Deshalb rendern Gast- und
 * Service-Seite ihr eigenes, schlichtes HTML statt eines Theme-Templates.
 *
 * Seit 1.0.0 heisst das Plugin im WordPress-Verzeichnis „KaaTai Table" (Slug
 * kaatai-table). Optionen, Hooks und Funktionen tragen weiter `kaatai_tisch_`,
 * damit bestehende Shops ihre Tische, QR-Codes und Reservierungen behalten.
 *
 * @package kaatai-table
 */

if (!defined('ABSPATH')) {
	exit;
}

define('KAATAI_TISCH_VERSION', '1.4.5');
define('KAATAI_TISCH_DIR', __DIR__);

/*
 * Uebersetzungen laedt WordPress selbst (just in time aus
 * wp-content/languages/plugins/, Paket von translate.wordpress.org).
 * Darum hier kein eigenes Laden und keine Sprachdateien im Paket (#247).
 */

/**
 * URL-Pfad eines Bereichs: 'tisch', 'service' oder 'reservieren'.
 *
 * Einmal festgelegt und gespeichert, nie aus der Sprache abgeleitet: Ein
 * Sprachwechsel der Seite darf gedruckte QR-Codes nicht ungueltig machen.
 * Deutschsprachige Seiten und Shops mit Tischen von vor 1.0.0 behalten
 * /tisch/, /service/, /reservieren/; alle anderen bekommen englische Pfade.
 */
function kaatai_tisch_pfad($teil) {
	static $pfade = null;
	if (null === $pfade) {
		$pfade = get_option('kaatai_tisch_pfade');
		if (!is_array($pfade)) {
			// Die Sprache der Seite (Einstellungen -> Allgemein), nicht get_locale() dieser Anfrage:
			// Polylang/WPML, Cron oder WP-CLI duerfen die Wahl nicht bestimmen (Review 1.0.0).
			$deutsch = 0 === strpos((string) get_option('WPLANG'), 'de') || false !== get_option('kaatai_tisch_tische', false);
			$pfade   = $deutsch
				? array('tisch' => 'tisch', 'service' => 'service', 'reservieren' => 'reservieren')
				: array('tisch' => 'table', 'service' => 'staff', 'reservieren' => 'reserve');
			update_option('kaatai_tisch_pfade', $pfade, true);
		}
		$pfade = (array) apply_filters('kaatai_tisch_pfade', $pfade);
	}
	return isset($pfade[$teil]) ? sanitize_title($pfade[$teil]) : $teil;
}

/** Kommt die Anfrage per POST? */
function kaatai_tisch_ist_post() {
	return isset($_SERVER['REQUEST_METHOD']) && 'POST' === sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']));
}

/** Volle Adresse eines Bereichs, optional mit Rest („tablet/"). */
function kaatai_tisch_url($teil, $rest = '') {
	return home_url('/' . kaatai_tisch_pfad($teil) . '/' . $rest);
}

require_once __DIR__ . '/includes/eingabe.php';
require_once __DIR__ . '/includes/kuechenbon.php';
require_once __DIR__ . '/includes/tische.php';
require_once __DIR__ . '/includes/qr-bogen.php';
require_once __DIR__ . '/includes/tablet.php';
require_once __DIR__ . '/includes/ruf.php';
require_once __DIR__ . '/includes/gast.php';
require_once __DIR__ . '/includes/lokal.php';
require_once __DIR__ . '/includes/plaetze.php';
require_once __DIR__ . '/includes/reservierung.php';
require_once __DIR__ . '/includes/service.php';
require_once __DIR__ . '/includes/betrieb.php';
require_once __DIR__ . '/includes/funktionen.php';
require_once __DIR__ . '/includes/lageplan-editor.php';
require_once __DIR__ . '/includes/web-bestellung.php';
require_once __DIR__ . '/includes/bon-druck.php';

/*
 * ADRESSEN /tisch/... UND /service/ - und die Umschreibregeln einmal je
 * Version auffrischen. Ein `flush_rewrite_rules()` bei jedem Aufruf waere
 * teuer; nur bei der Aktivierung reicht nicht, weil ein Update per Kopieren
 * (sync-plugin.sh) keine Aktivierung ausloest.
 */
add_action('init', function () {
	add_rewrite_rule('^' . kaatai_tisch_pfad('tisch') . '/([0-9A-Za-z_-]+)/([a-f0-9]{32})/?$', 'index.php?kaatai_tisch_nr=$matches[1]&kaatai_tisch_token=$matches[2]', 'top');
	add_rewrite_rule('^' . kaatai_tisch_pfad('tisch') . '/tablet/?$', 'index.php?kaatai_tisch_tablet=1', 'top');
	add_rewrite_rule('^' . kaatai_tisch_pfad('tisch') . '/?$', 'index.php?kaatai_tisch_seite=1', 'top');
	add_rewrite_rule('^' . kaatai_tisch_pfad('service') . '/?$', 'index.php?kaatai_service=1', 'top');
});

/*
 * Erst bei `wp_loaded` neu schreiben, wenn ALLE Plugins ihre Regeln auf
 * `init` angemeldet haben. Auf `init` selbst liefe das vor WooCommerce
 * (alphabetisch spaeter geladen) - und die gespeicherten Regeln verloeren
 * order-received, Mein Konto & Co. (Review #178).
 */
add_action('wp_loaded', function () {
	// Version plus Pfade: Auch eine Pfadaenderung per Filter schreibt die Regeln neu (Review 1.0.0).
	$stand = KAATAI_TISCH_VERSION . '|' . kaatai_tisch_pfad('tisch') . '|' . kaatai_tisch_pfad('service') . '|' . kaatai_tisch_pfad('reservieren');
	if (get_option('kaatai_tisch_regeln_version') !== $stand) {
		flush_rewrite_rules(false);
		update_option('kaatai_tisch_regeln_version', $stand, false);
	}
});

add_filter('query_vars', function ($vars) {
	return array_merge($vars, array('kaatai_tisch_nr', 'kaatai_tisch_token', 'kaatai_tisch_seite', 'kaatai_tisch_tablet', 'kaatai_service'));
});

/* „Settings" in der Plugin-Liste fuehrt zur Uebersicht (1.1.0). */
add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
	array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=kaatai-tische')) . '">' . esc_html__('Settings', 'kaatai-table') . '</a>');
	return $links;
});

register_deactivation_hook(__FILE__, function () {
	delete_option('kaatai_tisch_regeln_version');
	wp_clear_scheduled_hook('kaatai_tisch_res_aufraeumen');
	wp_clear_scheduled_hook('kaatai_tisch_res_erinnern');
	flush_rewrite_rules(false);
});

add_action('before_woocommerce_init', function () {
	if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
	}
});

/**
 * Akzentfarbe des Shops und die Schrift darauf - fuer Knoepfe, die zurueck in
 * den Shop fuehren (0.10.1, Kahraman 12.11.2026: „als Button im CD").
 *
 * Reihenfolge: Theme kaatai-shop (Palette `akzent` / `akzent-kontrast`, mit
 * vorgefuehrter Stilvariante - `custom` vor `theme`), dann Salient (mor3-Shops,
 * `accent-color`), sonst das Schwarz dieser Seiten.
 *
 * @return array{0:string, 1:string}
 */
function kaatai_tisch_cd_farben() {
	static $farben = null;
	if (null !== $farben) {
		return $farben;
	}
	$farbe = function ($wert) {
		return is_string($wert) && preg_match('/^#[0-9a-fA-F]{3,8}$/', $wert) ? $wert : '';
	};
	$palette = function_exists('wp_get_global_settings') ? (array) wp_get_global_settings(array('color', 'palette')) : array();
	foreach (array('custom', 'theme') as $ursprung) {
		$je = array();
		foreach ((array) ($palette[$ursprung] ?? array()) as $c) {
			if (is_array($c)) {
				$je[(string) ($c['slug'] ?? '')] = $farbe($c['color'] ?? '');
			}
		}
		if (!empty($je['akzent'])) {
			return $farben = array($je['akzent'], !empty($je['akzent-kontrast']) ? $je['akzent-kontrast'] : '#ffffff');
		}
	}
	$salient = (array) get_option('salient_redux', array());
	if ($farbe($salient['accent-color'] ?? '')) {
		return $farben = array($salient['accent-color'], kaatai_tisch_schrift_auf($salient['accent-color']));
	}
	return $farben = array('#1b1b1b', '#ffffff');
}

/**
 * Schwarz oder Weiss auf einer Farbe - je nachdem, was mehr Kontrast hat
 * (relative Leuchtdichte nach WCAG). Salient kennt keine Gegenfarbe, und auf
 * einem hellen Akzent waere weisse Schrift kaum lesbar (Review 0.10.1).
 */
function kaatai_tisch_schrift_auf($hex) {
	$hex = ltrim((string) $hex, '#');
	if (3 === strlen($hex)) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	$l = 0.0;
	foreach (array(0.2126, 0.7152, 0.0722) as $i => $g) {
		$c  = hexdec(substr($hex, $i * 2, 2)) / 255;
		$l += $g * ($c <= 0.03928 ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4));
	}
	// Kontrast zu Weiss (1.05 / (L + 0.05)) gegen Kontrast zu Schwarz ((L + 0.05) / 0.05).
	return 1.05 / ($l + 0.05) >= ($l + 0.05) / 0.05 ? '#ffffff' : '#111111';
}

/**
 * DER TISCH ALS FORM AUF DEM PLAN (1.2.0, Kahraman 16.11.2026: „die grauen
 * Tischsymbole entfernen … eine saubere, bearbeitbare Flaeche"). Der Lageplan
 * ist nur noch der Grundriss; die Tische zeichnet das Plugin selbst - gleich
 * gross im Editor, in der Reservierung und im Service. Breite in Prozent des
 * Plans nach Plaetzen (2 → 9 %, 4 → 13 %, 6 → 16 %, 8 → 19 %), Hoehe immer
 * gleich: So bleiben die Verhaeltnisse auf Handy, iPad und Bildschirm gleich.
 *
 * @return string CSS fuer eine absolut gesetzte Tischform (ohne left/top).
 */
function kaatai_tisch_form_css($plaetze) {
	$breite = min(22.0, 6 + 3.3 * (int) ceil(max(1, (int) $plaetze) / 2));
	return 'width:' . $breite . '%;aspect-ratio:' . round(max(1, $breite / 8.3), 2) . ';box-sizing:border-box;display:flex;flex-direction:column;align-items:center;justify-content:center;';
}

/** Ein Knopf zurueck in den Shop, in dessen Akzentfarbe. */
function kaatai_tisch_cd_knopf($text, $adresse) {
	list($grund, $schrift) = kaatai_tisch_cd_farben();
	return '<a class="knopf knopf--breit" data-cd-knopf href="' . esc_url($adresse) . '" style="background:' . esc_attr($grund) . ';color:' . esc_attr($schrift) . '">' . esc_html($text) . '</a>';
}

/** Grund-CSS der eigenen Seiten (Gast, Service, Reservierung). */
function kaatai_tisch_seiten_css() {
	return <<<'CSS'
*{box-sizing:border-box}
body{margin:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;background:#f4f2ee;color:#1b1b1b;font-size:17px;line-height:1.45}
main{max-width:720px;margin:0 auto;padding:20px 16px 48px}
h1{font-size:28px;margin:0 0 4px}
h2{font-size:20px;margin:24px 0 8px}
.leise{color:#5c5650}
.karte{background:#fff;border-radius:12px;padding:16px;margin:12px 0;box-shadow:0 1px 2px rgba(0,0,0,.08)}
.knopf{display:inline-block;border:0;border-radius:10px;padding:14px 20px;font-size:18px;font-weight:600;background:#1b1b1b;color:#fff;text-decoration:none;cursor:pointer;-webkit-appearance:none}
.knopf--breit{display:block;width:100%;text-align:center}
.knopf--hell{background:#e7e2da;color:#1b1b1b}
.knopf--rot{background:#a32020}
.knopf--gruen{background:#1f7a4d}
.knopf[disabled]{opacity:.5;cursor:default}
[data-kurz]{max-height:300px;overflow:hidden;transition:opacity .6s,max-height .6s,margin .6s,padding .6s}
[data-kurz].weg{opacity:0;max-height:0;margin:0;padding-top:0;padding-bottom:0}
.kopf{position:relative;display:flex;align-items:center;gap:10px}
.info>summary{list-style:none;cursor:pointer;width:32px;height:32px;border-radius:50%;border:2px solid #5c5650;color:#5c5650;font:700 18px/28px Georgia,serif;text-align:center}
.info>summary::-webkit-details-marker,.auf>summary::-webkit-details-marker,#rechnung>summary::-webkit-details-marker{display:none}
.info>p{position:absolute;left:0;right:0;top:100%;z-index:5;margin:6px 0 0;padding:12px 14px;background:#fff;border-radius:10px;box-shadow:0 4px 16px rgba(0,0,0,.15)}
.auf>summary{list-style:none;cursor:pointer}
.pfeil{display:inline-block;transition:transform .2s}
.auf[open]>summary .pfeil{transform:rotate(90deg)}
.hinweis{border-left:4px solid #1f7a4d;padding:10px 12px;background:#e9f5ee;border-radius:6px}
.warnung{border-left:4px solid #a32020;padding:10px 12px;background:#fbeaea;border-radius:6px}
table{width:100%;border-collapse:collapse}
td,th{padding:8px 4px;border-bottom:1px solid #e7e2da;text-align:left;vertical-align:top}
td.zahl,th.zahl{text-align:right;white-space:nowrap}
.optionen{font-size:15px;color:#5c5650}
input[type=text],input[type=password],input[type=tel]{width:100%;font-size:20px;padding:12px;border:2px solid #b9b2a8;border-radius:8px}
label{display:block;font-weight:600;margin:12px 0 6px}
CSS;
}

/**
 * Zusaetzliches CSS fuer die naechste Seite sammeln - statt eines <style> im
 * Inhalt (wp.org: CSS ueber wp_add_inline_style, nicht als rohes Tag).
 *
 * @return string[] Alles bisher Gesammelte.
 */
function kaatai_tisch_css_dazu($css = '') {
	static $alles = array();
	if ('' !== $css) {
		$alles[] = $css;
	}
	return $alles;
}

/**
 * Eine schlichte Seite ohne Theme.
 *
 * @param string $titel
 * @param string $inhalt Fertiges HTML.
 * @param int    $neu_laden Sekunden bis zum automatischen Neuladen, 0 = nie.
 * @param string $fuss JavaScript (ohne Tags) nach <main> - es soll stehen
 *                     bleiben, wenn ein Skript den Inhalt von <main> tauscht.
 */
function kaatai_tisch_seite_ausgeben($titel, $inhalt, $neu_laden = 0, $fuss = '') {
	nocache_headers();
	header('X-Robots-Tag: noindex, nofollow');
	header('Content-Type: text/html; charset=utf-8');
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<?php if ($neu_laden > 0) : ?><meta http-equiv="refresh" content="<?php echo (int) $neu_laden; ?>"><?php endif; ?>
<title><?php echo esc_html($titel . ' · ' . get_bloginfo('name')); ?></title>
<?php
wp_register_style('kaatai-table-seite', false, array(), KAATAI_TISCH_VERSION);
// Spaet escapen (wp.org-Review 23.11.2026): CSS kann kein HTML enthalten, also alle Tags weg.
wp_add_inline_style('kaatai-table-seite', wp_strip_all_tags(kaatai_tisch_seiten_css() . implode('', kaatai_tisch_css_dazu())));
wp_print_styles('kaatai-table-seite');
?>
</head>
<body>
<main>
<?php echo $inhalt; // phpcs:ignore WordPress.Security.EscapeOutput -- fertig escaptes HTML der Aufrufer ?>
</main>
<?php
if ('' !== $fuss) {
	wp_print_inline_script_tag($fuss);
}
?>
</body>
</html>
	<?php
	exit;
}

<?php
/**
 * Plugin Name: Belltime Events Calendar – Recurring Events & iCal Feed
 * Plugin URI: https://belltimecalendar.pages.dev/
 * Description: Events with full recurrence, per-event time zones and an outgoing iCal feed. The times stay right across daylight saving and time zone database changes.
 * Version: 0.1.1
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: WeCode
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: belltime-events-calendar
 *
 * @package Belltime_Events_Calendar
 */

/*
 * DEN HER FIL SKAL KUNNE PARSES AF EN FOR GAMMEL PHP.
 *
 * Den er den eneste fil i pluginnet, som en PHP 5.6 nogensinde faar at se:
 * alt andet ligger bag `require_once` NEDENFOR vagten. Derfor er der ingen
 * typede egenskaber, ingen pilefunktioner, ingen `??` og ingen `match` her.
 * PLAN.md mine 7: lederens hovedfil indlaeser sin autoloader FOER sin egen
 * versionskontrol, og saa er der ingen paen besked - der er hvid skaerm.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Hvad der mangler, for at pluginnet maa indlaese sig selv.
 *
 * Bevidst skrevet uden en eneste WordPress-funktion ud over `version_compare`,
 * saa den kan koere paa det tidligst mulige tidspunkt.
 *
 * @return array Liste over uopfyldte krav. Tom = alt er i orden.
 */
function belltime_requirements_unmet() {
	$problems = array();
	if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
		$problems[] = 'PHP 7.4';
	}
	if ( isset( $GLOBALS['wp_version'] ) && version_compare( $GLOBALS['wp_version'], '6.5', '<' ) ) {
		$problems[] = 'WordPress 6.5';
	}
	return $problems;
}

/**
 * Besked, naar kravene ikke er opfyldt. `admin_notice`, aldrig `wp_die()`.
 *
 * @return void
 */
function belltime_requirements_notice() {
	// Kun til den, der kan goere noget ved det. Den stod foer paa hver
	// admin-side til hver bruger, ogsaa en abonnent (21-09-2026).
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	$problems = belltime_requirements_unmet();
	if ( empty( $problems ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>';
	echo esc_html(
		sprintf(
			/* translators: %s: comma separated list of unmet requirements, e.g. "PHP 7.4". */
			__( 'Belltime Events Calendar is not running: it needs %s. The rest of your site is unaffected.', 'belltime-events-calendar' ),
			implode( ', ', $problems )
		)
	);
	echo '</p></div>';
}

/**
 * Aktiveringen. Fire ting og ikke mere - den booter IKKE pluginnet.
 *
 * PLAN.md §3 regel 1: lederen kalder sin egen `plugins_loaded`-rutine inde fra
 * aktiveringen, og det er en fatal, der venter paa at ske. Vi roerer hverken
 * indholdstyper, omskrivningsregler eller eksterne kald herinde.
 *
 * @param bool $network_wide Sandt, naar et netvaerk aktiverer for alle sine sites.
 * @return void
 */
function belltime_activate( $network_wide = false ) {
	$problems = belltime_requirements_unmet();
	if ( ! empty( $problems ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		deactivate_plugins( plugin_basename( __FILE__ ) );
		update_option( 'belltime_boot_failed', 'requirements: ' . implode( ', ', $problems ), false );
		// WordPress skriver ellers "Plugin activated" over vores besked.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WordPress har allerede kontrolleret nonce paa aktiveringen; her nulstilles kun dens egen visningsflag.
		unset( $_GET['activate'] );
		return;
	}

	/*
	 * Optionerne ligger per site. Ved en netvaerksaktivering koerer kroget
	 * kun paa hovedsitet, saa undersiterne fik aldrig `belltime_flush_needed`
	 * og dermed aldrig deres omskrivningsregler. Loebes igennem her; hvert
	 * site faar de samme fire skrivninger som ét site.
	 */
	if ( $network_wide && function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_sites' ) ) {
		foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $belltime_site_id ) {
			switch_to_blog( (int) $belltime_site_id );
			belltime_activate_site();
			restore_current_blog();
		}
		return;
	}

	belltime_activate_site();
}

/**
 * De fire skrivninger, ét site faar ved aktivering.
 *
 * @return void
 */
function belltime_activate_site() {
	update_option( 'belltime_version', '0.1.1', false );
	update_option( 'belltime_flush_needed', 1, false );
	update_option(
		'belltime_tz_version',
		function_exists( 'timezone_version_get' ) ? timezone_version_get() : '0',
		false
	);
	delete_option( 'belltime_boot_failed' );
	delete_option( 'belltime_save_failed' );
}

// Registreres FOER vagten kalder: ellers findes kroget ikke paa en for gammel
// PHP, og saa kan pluginnet ikke slaa sig selv fra igen.
register_activation_hook( __FILE__, 'belltime_activate' );

$belltime_problems = belltime_requirements_unmet();
if ( ! empty( $belltime_problems ) ) {
	add_action( 'admin_notices', 'belltime_requirements_notice' );
	// Returner. Kast ikke, doe ikke. Sitet skal blive staaende uden pluginnet.
	return;
}
unset( $belltime_problems );

/*
 * Konstante UDTRYK, ikke funktionskald.
 *
 * `__FILE__` og `__DIR__` kan laeses af en statisk analysator; det kan
 * `plugin_dir_path( __FILE__ )` ikke. Det er ikke kosmetik: PHPStan i lag 3
 * skal kunne se, at konstanten FINDES, ellers drukner de rigtige fund i
 * "Constant not found" fra hver eneste fil, der bruger en sti.
 *
 * Adresser bygges med `plugins_url( '<sti>', BELLTIME_FILE )` paa kaldestedet.
 */
define( 'BELLTIME_FILE', __FILE__ );
define( 'BELLTIME_DIR', __DIR__ . '/' );

/*
 * DER STAAR IKKE EN `BELLTIME_MIN_PHP` HER, OG DET ER MED VILJE.
 *
 * Mindstekravene staar tre steder, og de skal foelges ad: headerens
 * `Requires PHP:`/`Requires at least:`, `belltime_requirements_unmet()`
 * ovenfor, og `readme.txt`. En konstant ville vaere et FJERDE sted - og den
 * kan ikke bruges af vagten, for vagten koerer FOER den her linje. To tal, hvor
 * kun det ene bliver laest, er en faelde, ikke en oplysning.
 */

/*
 * SOEMMENS VERSIONSNUMMER. PLAN.md §2.2.
 *
 * Den staar HER og ikke i keys.php, og den staar EFTER vagten - med vilje.
 * Et tillaeg spoerger `defined( 'BELLTIME_API_VERSION' )` for at vide, om
 * soemmen findes. Blev konstanten defineret over vagten, ville et tillaeg
 * tro, at soemmen var der, paa praecis den installation hvor gratis-pluginnet
 * har slaaet sig selv fra.
 *
 * Taelles KUN op ved et brud paa tabellen i PLAN.md §2.2.
 */
define( 'BELLTIME_API_VERSION', 1 );

require_once __DIR__ . '/shared/keys.php';
require_once __DIR__ . '/includes/class-plugin.php';

/**
 * Bootstrap. Alt herinde er inde i en `try` - PLAN.md §3 regel 2.
 *
 * @return void
 */
function belltime_boot() {
	try {
		Belltime_Plugin::instance()->boot();
	} catch ( \Throwable $e ) {
		// \Throwable og ikke \Exception: en manglende klasse eller et forkert
		// argumentantal kaster `Error`. Det er nummer to's fatale klasse-traad,
		// og en `catch ( Exception )` ville ikke have fanget den.
		update_option( 'belltime_boot_failed', $e->getMessage(), false );
		// Sig det NU, i den forespoergsel, der fejlede - ikke i den naeste,
		// hvor alt maaske virker igen. Klassen er indlaest ovenfor, foer
		// opstarten; vagten er kun til, hvis den linje en dag flytter sig.
		if ( class_exists( 'Belltime_Plugin', false ) ) {
			add_action( 'admin_notices', array( 'Belltime_Plugin', 'boot_failed_notice' ) );
		}
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- kun under WP_DEBUG, og det er den eneste maade at faa fejlen ud af en fejlet bootstrap.
			error_log( 'Belltime Events Calendar: ' . $e->getMessage() );
		}
	}
}
add_action( 'plugins_loaded', 'belltime_boot' );

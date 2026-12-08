<?php

/**
 * Main plugin class.
 *
 * @package Nestero\Fakturownia
 */

declare(strict_types=1);

namespace Nestero\Fakturownia;

use Nestero\Fakturownia\Admin\Admin;
use Nestero\Fakturownia\Core\Activator;
use Nestero\Fakturownia\Database\Schema;
use Nestero\Fakturownia\Integrations\WooCommerce\Hooks;
use Nestero\Fakturownia\Integrations\WordPress\Privacy;
use Nestero\Fakturownia\Rest\RestApi;

/**
 * Bootstraps the plugin.
 */
final class Plugin
{
    /**
     * Initialize plugin services and hooks.
     */
    public function run(): void
    {
        $this->registerTranslationsPath();

        $this->maybeUpgradeSchema();

        if ( is_admin() ) {
            ( new Admin() )->register();
        }

        ( new Hooks() )->register();
        ( new RestApi() )->register();
        ( new Privacy() )->register();

        // Action Scheduler zakłada magazyn akcji dopiero na `init` (priorytet 1).
        // Wołane wcześniej — tu, na `plugins_loaded` — `as_next_scheduled_action()`
        // zwraca `false`, a `as_schedule_recurring_action()` nic nie zapisuje:
        // kontrola połączenia i czyszczenie logów nigdy nie trafiały do kolejki.
        add_action( 'init', array( $this, 'scheduleRecurringJobs' ), 20 );
    }

    /**
     * Run database migrations when the plugin version changes.
     */
    private function maybeUpgradeSchema(): void
    {
        $installed_version = get_option( 'nestero_fakt_db_version', '0.0.0' );

        if ( version_compare( $installed_version, NESTERO_FAKT_DB_VERSION, '>=' ) ) {
            return;
        }

        Schema::install();
        Activator::migrate();

        // Ustawienia czyta każde żądanie (checkout, panel), a znacznik kreatora
        // każdy ekran panelu — bez autoloadu to dwa dodatkowe zapytania na
        // stronę. Token zostaje poza autoloadem: rzadko potrzebny, a szyfrowany.
        if ( function_exists( 'wp_set_option_autoload' ) ) {
            wp_set_option_autoload( 'nestero_fakt_settings', true );
            wp_set_option_autoload( 'nestero_fakt_wizard_completed', true );
        }
    }

    /**
     * Schedule recurring background jobs.
     *
     * Publiczna, bo woła ją hook `init` — nie jest częścią kontraktu rozszerzeń.
     */
    public function scheduleRecurringJobs(): void
    {
        if ( ! function_exists( 'as_next_scheduled_action' ) ) {
            return;
        }

        // Trzy zapytania do harmonogramu przy każdym wejściu na sklep to koszt
        // ponoszony po to, żeby odpowiedź brzmiała „nic nie trzeba robić".
        // Kolejkę zakłada i naprawia panel oraz cron — i tam wystarczy pytać.
        if ( ! is_admin() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
            return;
        }

        // Odpowiedź „wszystko zaplanowane" jest ta sama przez cały dzień — nie
        // ma po co pytać magazynu akcji przy każdym ekranie panelu.
        if ( get_transient( 'nestero_fakt_jobs_checked' ) ) {
            return;
        }

        // Synchronizacja KSeF przeniesiona do wersji Pro — jej cron sprzątamy.
        if ( as_next_scheduled_action( 'nestero_fakt_daily_sync', array(), 'nestero_fakt' ) ) {
            as_unschedule_all_actions( 'nestero_fakt_daily_sync', array(), 'nestero_fakt' );
        }

        // `$unique` — dwa równoległe żądania panelu nie założą zadania dwa razy.
        $jobs = array(
            'nestero_fakt_daily_connection_check' => DAY_IN_SECONDS,
            'nestero_fakt_prune_logs'             => DAY_IN_SECONDS,
            'nestero_fakt_sweep_temp_files'       => HOUR_IN_SECONDS,
            'nestero_fakt_recover_stuck'          => HOUR_IN_SECONDS,
            'nestero_fakt_daily_digest'           => DAY_IN_SECONDS,
        );

        foreach ( $jobs as $hook => $interval ) {
            if ( ! as_next_scheduled_action( $hook, array(), 'nestero_fakt' ) ) {
                as_schedule_recurring_action( time(), $interval, $hook, array(), 'nestero_fakt', true );
            }
        }

        set_transient( 'nestero_fakt_jobs_checked', 1, DAY_IN_SECONDS );
    }

    /**
     * Point WordPress at the translations bundled with the plugin.
     *
     * Mechanizm „just in time" wczytuje tłumaczenia sam, ale szuka ich tylko
     * w `WP_LANG_DIR` oraz w katalogach zgłoszonych do rejestru ścieżek — tak
     * wynika z `WP_Textdomain_Registry::get_paths_for_domain()`. Dołączony
     * pakiet `pl_PL` leży w katalogu wtyczki, więc rejestr musi się o nim
     * dowiedzieć. Zgłaszamy samą ścieżkę zamiast wołać odradzaną funkcję
     * ładującą text domain wtyczki: robi ona wewnątrz dokładnie to samo, a
     * Plugin Check odradza ją wtyczkom z wordpress.org. Niczego tu nie
     * wczytujemy, więc wpis może powstać przed `init` bez ostrzeżeń.
     */
    private function registerTranslationsPath(): void
    {
        global $wp_textdomain_registry;

        if ( ! $wp_textdomain_registry instanceof \WP_Textdomain_Registry ) {
            return;
        }

        $wp_textdomain_registry->set_custom_path(
            NESTERO_FAKT_TEXTDOMAIN,
            NESTERO_FAKT_PLUGIN_DIR . '/languages'
        );
    }
}

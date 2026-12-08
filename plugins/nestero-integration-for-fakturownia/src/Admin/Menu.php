<?php

/**
 * Admin menu registration.
 *
 * @package Nestero\Fakturownia\Admin
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Admin;

use Nestero\Fakturownia\Admin\Pages\Dashboard;
use Nestero\Fakturownia\Admin\Pages\Documents;
use Nestero\Fakturownia\Admin\Pages\Logs;
use Nestero\Fakturownia\Admin\Pages\Settings;
use Nestero\Fakturownia\Admin\Pages\Sync;
use Nestero\Fakturownia\Admin\Pages\Wizard;
use Nestero\Fakturownia\Container;

/**
 * Adds plugin pages to the WordPress admin menu.
 */
final class Menu
{
    public const PARENT = 'nestero-fakturownia-dashboard';

    /**
     * Submenu order: daily work first, configuration last.
     *
     * Podstrony dokładane przez rozszerzenie (np. raport) stają za Dokumentami,
     * a przed Logami — to też praca z dokumentami, nie konfiguracja.
     */
    private const ORDER = array(
        'nestero-fakturownia-dashboard',
        'nestero-fakturownia-documents',
        'nestero-fakturownia-sync',
        '*',
        'nestero-fakturownia-logs',
        'nestero-fakturownia-settings',
        'nestero-fakturownia-wizard',
    );

    /**
     * Register menu pages.
     */
    public function register(): void
    {
        add_action( 'admin_menu', array( $this, 'addMenuPages' ) );
        add_action( 'admin_menu', array( $this, 'sortSubmenu' ), 999 );

        // Nie na `admin_menu`: WordPress ustala hook strony po jej rodzicu
        // z `$submenu`, więc podstrona usunięta tak wcześnie przestaje się
        // otwierać. Na `admin_head` dostęp jest już sprawdzony, a menu jeszcze
        // nie narysowane.
        add_action( 'admin_head', array( $this, 'hideWizard' ) );
    }

    /**
     * Add top-level menu and subpages.
     */
    public function addMenuPages(): void
    {
        add_menu_page(
            esc_html__( 'Nestero Fakturownia', 'nestero-integration-for-fakturownia' ),
            esc_html__( 'Fakturownia', 'nestero-integration-for-fakturownia' ),
            'manage_woocommerce',
            self::PARENT,
            array( new Dashboard(), 'render' ),
            'dashicons-media-document',
            58
        );

        add_submenu_page(
            self::PARENT,
            esc_html__( 'Dashboard', 'nestero-integration-for-fakturownia' ),
            esc_html__( 'Dashboard', 'nestero-integration-for-fakturownia' ),
            'manage_woocommerce',
            self::PARENT,
            ''
        );

        $documents      = new Documents();
        $documents_hook = add_submenu_page(
            self::PARENT,
            esc_html__( 'Documents', 'nestero-integration-for-fakturownia' ),
            esc_html__( 'Documents', 'nestero-integration-for-fakturownia' ),
            'manage_woocommerce',
            'nestero-fakturownia-documents',
            array( $documents, 'render' )
        );

        if ( $documents_hook ) {
            add_action( 'load-' . $documents_hook, array( $documents, 'handleRequest' ) );
        }

        $sync      = new Sync();
        $sync_hook = add_submenu_page(
            self::PARENT,
            esc_html__( 'Synchronisation', 'nestero-integration-for-fakturownia' ),
            esc_html__( 'Synchronisation', 'nestero-integration-for-fakturownia' ),
            'manage_woocommerce',
            Sync::PAGE,
            array( $sync, 'render' )
        );

        if ( $sync_hook ) {
            add_action( 'load-' . $sync_hook, array( $sync, 'handleRequest' ) );
        }

        $logs      = new Logs();
        $logs_hook = add_submenu_page(
            self::PARENT,
            esc_html__( 'Logs', 'nestero-integration-for-fakturownia' ),
            esc_html__( 'Logs', 'nestero-integration-for-fakturownia' ),
            'manage_woocommerce',
            'nestero-fakturownia-logs',
            array( $logs, 'render' )
        );

        if ( $logs_hook ) {
            add_action( 'load-' . $logs_hook, array( $logs, 'handleRequest' ) );
        }

        $settings      = new Settings();
        $settings_hook = add_submenu_page(
            self::PARENT,
            esc_html__( 'Settings', 'nestero-integration-for-fakturownia' ),
            esc_html__( 'Settings', 'nestero-integration-for-fakturownia' ),
            'manage_woocommerce',
            'nestero-fakturownia-settings',
            array( $settings, 'render' )
        );

        if ( $settings_hook ) {
            $settings->registerHandlers( $settings_hook );
        }

        // Kreator ma adres zawsze: wtyczka nie przejmuje ekranu po aktywacji
        // (wytyczne wordpress.org, punkt 11), więc prowadzą do niego lista startowa
        // na pulpicie i komunikat o braku połączenia. W menu stoi tylko do czasu
        // pierwszej konfiguracji — potem „Konfiguracja" obok „Ustawień" to dwie
        // pozycje o tym samym znaczeniu.
        $wizard      = new Wizard();
        $wizard_hook = add_submenu_page(
            self::PARENT,
            esc_html__( 'Setup', 'nestero-integration-for-fakturownia' ),
            esc_html__( 'Setup', 'nestero-integration-for-fakturownia' ),
            'manage_woocommerce',
            'nestero-fakturownia-wizard',
            array( $wizard, 'render' )
        );

        if ( $wizard_hook ) {
            add_action( 'load-' . $wizard_hook, array( $wizard, 'handleRequest' ) );
        }
    }

    /**
     * Order the submenu: daily work first, configuration last.
     */
    public function sortSubmenu(): void
    {
        global $submenu;

        if ( ! isset( $submenu[ self::PARENT ] ) || ! is_array( $submenu[ self::PARENT ] ) ) {
            return;
        }

        $submenu[ self::PARENT ] = self::sort( $submenu[ self::PARENT ] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- porządkujemy własne podmenu.
    }

    /**
     * Drop the wizard from the menu once the plugin is set up.
     *
     * Na samym kreatorze pozycja zostaje, żeby menu pokazywało, gdzie jesteśmy.
     */
    public function hideWizard(): void
    {
        global $plugin_page;

        if ( $plugin_page === 'nestero-fakturownia-wizard' || ! self::isSetUp() ) {
            return;
        }

        remove_submenu_page( self::PARENT, 'nestero-fakturownia-wizard' );
    }

    /**
     * Whether the first setup is behind the shop.
     */
    public static function isSetUp(): bool
    {
        if ( (bool) get_option( 'nestero_fakt_wizard_completed', false ) ) {
            return true;
        }

        $container = Container::getInstance();

        return $container->settings()->subdomain() !== '' && $container->credentials()->getToken() !== '';
    }

    /**
     * Sort submenu rows by slug, keeping unknown rows in their original order.
     *
     * @param array<int, mixed> $items Wiersze `$submenu` (index 2 = slug).
     * @return array<int, mixed>
     */
    public static function sort( array $items ): array
    {
        $wildcard = (int) array_search( '*', self::ORDER, true );

        $weighted = array();

        foreach ( array_values( $items ) as $index => $item ) {
            $slug     = is_array( $item ) ? (string) ( $item[2] ?? '' ) : '';
            $position = array_search( $slug, self::ORDER, true );

            $weighted[] = array(
                'weight' => $position === false ? $wildcard : (int) $position,
                'index'  => $index,
                'item'   => $item,
            );
        }

        usort(
            $weighted,
            static fn ( array $a, array $b ): int => array( $a['weight'], $a['index'] ) <=> array( $b['weight'], $b['index'] )
        );

        return array_column( $weighted, 'item' );
    }
}

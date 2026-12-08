<?php

/**
 * Admin notices for critical plugin states.
 *
 * @package Nestero\Fakturownia\Admin
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Admin;

use Nestero\Fakturownia\Container;
use Nestero\Fakturownia\Infrastructure\Settings\SiteIdentity;
use Nestero\Fakturownia\Security\Capabilities;

/**
 * Displays actionable admin notices.
 */
final class AdminNotices
{
    /**
     * Register notice hooks.
     */
    public const CONFIRM_SITE_ACTION = 'nestero_fakt_confirm_site';

    public function register(): void
    {
        add_action( 'admin_notices', array( $this, 'renderNotices' ) );
        add_action( 'admin_post_' . self::CONFIRM_SITE_ACTION, array( $this, 'confirmSite' ) );
    }

    /**
     * "This is the production store": remember the address and resume paused documents.
     */
    public function confirmSite(): void
    {
        check_admin_referer( self::CONFIRM_SITE_ACTION );

        if ( ! Capabilities::canManageSettings() ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'nestero-integration-for-fakturownia' ) );
        }

        SiteIdentity::confirmCurrent();

        $resumed = Container::getInstance()->invoiceRepository()->requeueByErrorCode( array( 'site_moved' ) );

        Container::getInstance()->logger()->log(
            'site_confirmed',
            array(
                'site'    => SiteIdentity::fingerprint(),
                'resumed' => $resumed,
            ),
            null,
            null,
            null,
            null,
            null,
            null,
            1,
            null,
            null
        );

        wp_safe_redirect(
            add_query_arg(
                FlashNotice::queryArgs(
                    'success',
                    sprintf(
                        /* translators: %d = number of documents queued again */
                        _n( 'This address is now the production store. %d paused document was queued again.', 'This address is now the production store. %d paused documents were queued again.', $resumed, 'nestero-integration-for-fakturownia' ),
                        $resumed
                    )
                ),
                admin_url( 'admin.php?page=' . Menu::PARENT )
            )
        );
        exit;
    }

    /**
     * Render all plugin notices.
     */
    public function renderNotices(): void
    {
        if ( ! Capabilities::canManageSettings() ) {
            return;
        }

        $this->renderOrderActionNotice();

        // Kopia sklepu wstrzymuje wysyłkę wszystkiego. To jedyny komunikat, który
        // musi być widoczny także na pulpicie — inaczej sklep stoi po cichu.
        if ( $this->isRelevantScreen() ) {
            $this->renderSiteNotice();
            $this->renderTaxesOffNotice();
            $this->renderConflictingPluginsNotice();
        }

        // Wytyczne wordpress.org (#11): komunikaty wtyczki należą do jej
        // własnych ekranów i do zamówień, na których da się z nimi cokolwiek
        // zrobić. Nigdzie indziej — także nie na liście wtyczek.
        if ( ! $this->isRelevantScreen() ) {
            return;
        }

        // Pulpit pokazuje stan połączenia i listę „wymaga uwagi" sam. Te same
        // ostrzeżenia jako komunikaty nad nim dublowały każdy problem — a jeden
        // z nich prowadził „do szczegółów" na ten sam ekran.
        if ( $this->isDashboard() ) {
            return;
        }

        $this->renderConnectionNotice();
        $this->renderConnectionFailuresNotice();
        $this->renderDocumentNotices();
    }

    /**
     * Whether the current screen can act on the plugin's notices.
     *
     * Ekrany wtyczki oraz lista i karta zamówienia — wszędzie indziej
     * ostrzeżenie jest tylko szumem.
     */
    private function isRelevantScreen(): bool
    {
        if ( ! function_exists( 'get_current_screen' ) ) {
            return true;
        }

        $screen = get_current_screen();

        if ( $screen === null ) {
            return true;
        }

        $id = (string) $screen->id;

        if ( strpos( $id, 'nestero-fakturownia' ) !== false ) {
            return true;
        }

        return in_array( $id, array( 'shop_order', 'edit-shop_order', 'woocommerce_page_wc-orders' ), true );
    }

    /**
     * Whether this is the plugin dashboard.
     */
    private function isDashboard(): bool
    {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

        return $screen !== null && (string) $screen->id === 'toplevel_page_' . Menu::PARENT;
    }

    /**
     * WooCommerce charges no VAT and the plugin was not told what to put on invoices.
     *
     * Do 0.9.0 takie pozycje szły jako „0%" — dla sprzedawcy zwolnionego
     * podmiotowo (art. 113) to błędna stawka na każdej fakturze. Teraz faktura
     * czeka na wybór, więc sklep po aktualizacji musi o tym wiedzieć od razu,
     * także na pulpicie wtyczki — inaczej stoi po cichu.
     */
    private function renderTaxesOffNotice(): void
    {
        $container = Container::getInstance();

        if ( $container->credentials()->getToken() === '' || get_option( 'woocommerce_calc_taxes', 'no' ) === 'yes' ) {
            return;
        }

        if ( (string) $container->settings()->get( 'vat', 'untaxed_code', 'auto' ) !== 'auto' ) {
            return;
        }

        printf(
            '<div class="notice notice-warning"><p><strong>%s</strong> %s</p><p><a href="%s" class="button button-primary">%s</a></p></div>',
            esc_html__( 'Fakturownia: choose the VAT code for your invoices.', 'nestero-integration-for-fakturownia' ),
            esc_html__( 'Taxes are switched off in WooCommerce, so no order line has VAT. Since version 0.9.0 the plugin no longer puts such lines on invoices as 0% — choose what they should be (usually "zw" for sellers exempt under art. 113). Until then new invoices wait.', 'nestero-integration-for-fakturownia' ),
            esc_url( admin_url( 'admin.php?page=nestero-fakturownia-settings&tab=taxes#nestero_fakt_untaxed_code' ) ),
            esc_html__( 'Choose "Items without VAT"', 'nestero-integration-for-fakturownia' )
        );
    }

    /**
     * Another integration that issues documents in Fakturownia.
     *
     * Dwie integracje reagują na tę samą zmianę statusu i wystawiają dwie
     * faktury w tej samej sekundzie — wtyczka nie widzi cudzego dokumentu,
     * który dopiero powstaje (zgłoszenia z 2026-10-18: 29539 i 29550).
     */
    private function renderConflictingPluginsNotice(): void
    {
        $plugins     = self::conflictingPlugins();
        $connections = self::conflictingConnections();

        if ( count( $plugins ) === 0 && count( $connections ) === 0 ) {
            return;
        }

        $details = array();

        if ( count( $plugins ) > 0 ) {
            $details[] = sprintf(
                /* translators: %s = plugin names */
                __( 'Plugins that also issue documents in Fakturownia: %s.', 'nestero-integration-for-fakturownia' ),
                implode( ', ', $plugins )
            );
        }

        if ( count( $connections ) > 0 ) {
            $details[] = sprintf(
                /* translators: %s = webhook and REST API key names */
                __( 'WooCommerce sends orders to Fakturownia through: %s — that is how the WooCommerce module in your Fakturownia account works.', 'nestero-integration-for-fakturownia' ),
                implode( ', ', $connections )
            );
        }

        $details[] = __( 'Two integrations issue two invoices for one order. Keep one of them: switch the module off in Fakturownia (Settings → Integrations and add-ons → E-commerce → WooCommerce) or deactivate the other plugin.', 'nestero-integration-for-fakturownia' );

        printf(
            '<div class="notice notice-error"><p><strong>%s</strong> %s</p></div>',
            esc_html__( 'Fakturownia: another integration is active.', 'nestero-integration-for-fakturownia' ),
            esc_html( implode( ' ', $details ) )
        );
    }

    /**
     * Active WooCommerce webhooks and REST API keys that point to Fakturownia.
     *
     * Moduł WooCommerce w Fakturowni nie jest wtyczką — łączy się kluczem
     * REST API i odbiera zamówienia webhookami na serwery Intum (firmy, która
     * prowadzi Fakturownię), więc lista wtyczek go nie pokazuje (zamówienie
     * 29550: drugi dokument sekundę po naszym).
     *
     * @return array<int, string>
     */
    public static function conflictingConnections(): array
    {
        $found = wp_cache_get( 'conflicting_connections', 'nestero_fakt' );

        if ( ! is_array( $found ) ) {
            global $wpdb;

            $fakturownia = '%' . $wpdb->esc_like( 'fakturown' ) . '%';
            $intum       = '%' . $wpdb->esc_like( 'intum' ) . '%';

            // WooCommerce nie ma API do listy kluczy REST, a listę webhooków
            // daje tylko przez magiczny `WC_Data_Store` — wystarczą dwa SELECT-y.
            $found = array(
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
                'webhooks' => (array) $wpdb->get_results( $wpdb->prepare( 'SELECT name, delivery_url FROM %i WHERE status = %s AND ( delivery_url LIKE %s OR delivery_url LIKE %s )', $wpdb->prefix . 'wc_webhooks', 'active', $fakturownia, $intum ), ARRAY_A ),
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
                'keys'     => (array) $wpdb->get_col( $wpdb->prepare( 'SELECT description FROM %i WHERE description LIKE %s OR description LIKE %s', $wpdb->prefix . 'woocommerce_api_keys', $fakturownia, $intum ) ),
            );

            wp_cache_set( 'conflicting_connections', $found, 'nestero_fakt', MINUTE_IN_SECONDS );
        }

        $names = array();

        foreach ( $found['webhooks'] ?? array() as $webhook ) {
            if ( ! is_array( $webhook ) || ! self::isFakturowniaHost( (string) ( $webhook['delivery_url'] ?? '' ) ) ) {
                continue;
            }

            $names[] = sprintf(
                /* translators: %s = webhook name */
                __( 'webhook "%s"', 'nestero-integration-for-fakturownia' ),
                sanitize_text_field( (string) ( $webhook['name'] ?? '' ) )
            );
        }

        foreach ( $found['keys'] ?? array() as $description ) {
            $names[] = sprintf(
                /* translators: %s = REST API key description */
                __( 'REST API key "%s"', 'nestero-integration-for-fakturownia' ),
                sanitize_text_field( (string) $description )
            );
        }

        return $names;
    }

    /**
     * Whether a webhook delivery URL belongs to Fakturownia or Intum.
     *
     * Po hoście, nie po fragmencie adresu: „intum" bywa częścią innych słów.
     */
    public static function isFakturowniaHost( string $url ): bool
    {
        $host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

        if ( $host === '' ) {
            return false;
        }

        return str_contains( $host, 'fakturownia' ) || preg_match( '/(^|\.)intum\.[a-z]{2,}$/', $host ) === 1;
    }

    /**
     * Names of active plugins, other than this one and its extension, that mention Fakturownia.
     *
     * @return array<int, string>
     */
    public static function conflictingPlugins(): array
    {
        $active = (array) get_option( 'active_plugins', array() );

        if ( is_multisite() ) {
            $active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
        }

        $all   = function_exists( 'get_plugins' ) ? get_plugins() : array();
        $names = array();

        foreach ( array_unique( array_map( 'strval', $active ) ) as $basename ) {
            $folder = strtolower( (string) strtok( $basename, '/' ) );

            if ( strpos( $folder, 'nestero-integration-for-fakturownia' ) === 0 ) {
                continue;
            }

            $name = isset( $all[ $basename ]['Name'] ) ? (string) $all[ $basename ]['Name'] : $folder;

            if ( stripos( $basename, 'fakturownia' ) === false && stripos( $name, 'fakturownia' ) === false ) {
                continue;
            }

            $names[] = sanitize_text_field( $name );
        }

        return $names;
    }

    /**
     * Sending is paused: the store moved, or WordPress reports a non-production site.
     */
    private function renderSiteNotice(): void
    {
        $container = Container::getInstance();

        if ( $container->credentials()->getToken() === '' ) {
            return;
        }

        $reason = SiteIdentity::blockReason( $container->settings()->allowsNonProduction() );

        if ( $reason === 'site_moved' ) {
            $url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::CONFIRM_SITE_ACTION ), self::CONFIRM_SITE_ACTION );

            printf(
                '<div class="notice notice-error"><p><strong>%s</strong> %s</p><p><a href="%s" class="button button-primary">%s</a> <a href="%s" class="button">%s</a></p></div>',
                esc_html__( 'Fakturownia: sending is paused on this copy of the store.', 'nestero-integration-for-fakturownia' ),
                esc_html(
                    sprintf(
                        /* translators: 1: address the account was connected on, 2: current address */
                        __( 'The account was connected on %1$s, and the store now runs on %2$s. If this is a staging or test copy, disconnect it or connect it to a test account. If the store moved for good, confirm it.', 'nestero-integration-for-fakturownia' ),
                        SiteIdentity::connectedFingerprint(),
                        SiteIdentity::fingerprint()
                    )
                ),
                esc_url( $url ),
                esc_html__( 'This is the production store', 'nestero-integration-for-fakturownia' ),
                esc_url( admin_url( 'admin.php?page=nestero-fakturownia-settings&tab=connection' ) ),
                esc_html__( 'Connection settings', 'nestero-integration-for-fakturownia' )
            );

            return;
        }

        if ( $reason === 'non_production' ) {
            printf(
                '<div class="notice notice-warning"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
                esc_html__( 'Fakturownia: sending is paused on a non-production site.', 'nestero-integration-for-fakturownia' ),
                esc_html(
                    sprintf(
                        /* translators: %s = environment type */
                        __( 'WordPress reports the environment "%s", so no document is sent. Allow it only if this site is connected to a test Fakturownia account.', 'nestero-integration-for-fakturownia' ),
                        wp_get_environment_type()
                    )
                ),
                esc_url( admin_url( 'admin.php?page=nestero-fakturownia-settings&tab=advanced' ) ),
                esc_html__( 'Advanced settings', 'nestero-integration-for-fakturownia' )
            );
        }
    }

    /**
     * Show notice after 3+ consecutive failed daily connection checks (FR-C-10).
     */
    private function renderConnectionFailuresNotice(): void
    {
        $failures = (int) get_option( 'nestero_fakt_connection_failures', 0 );

        if ( $failures < 3 ) {
            return;
        }

        printf(
            '<div class="notice notice-warning"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
            esc_html__( 'Fakturownia is not responding.', 'nestero-integration-for-fakturownia' ),
            esc_html(
                sprintf(
                    /* translators: %d = number of consecutive failed checks */
                    __( 'The daily check failed %d times in a row. Check the subdomain and the token; if they are right, Fakturownia itself may be down.', 'nestero-integration-for-fakturownia' ),
                    $failures
                )
            ),
            esc_url( admin_url( 'admin.php?page=nestero-fakturownia-settings&tab=connection' ) ),
            esc_html__( 'Connection settings', 'nestero-integration-for-fakturownia' )
        );
    }

    /**
     * Show notice after manual order action (retry, send email, correction).
     */
    private function renderOrderActionNotice(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice; the key only points at a transient of the current user.
        if ( ! isset( $_GET[ FlashNotice::QUERY_ARG ] ) ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $notice = FlashNotice::consume( sanitize_text_field( wp_unslash( $_GET[ FlashNotice::QUERY_ARG ] ) ) );

        if ( $notice === null ) {
            return;
        }

        printf(
            '<div class="notice %s is-dismissible"><p>%s</p></div>',
            esc_attr( $notice['type'] === 'success' ? 'notice-success' : 'notice-error' ),
            esc_html( $notice['message'] )
        );
    }

    /**
     * Show notice when credentials are not configured.
     */
    private function renderConnectionNotice(): void
    {
        $credentials = Container::getInstance()->credentials();

        if ( $credentials->getToken() !== '' ) {
            return;
        }

        if ( $credentials->isUnreadable() ) {
            printf(
                '<div class="notice notice-error"><p><strong>%s</strong> %s <a href="%s" class="button">%s</a></p></div>',
                esc_html__( 'The Fakturownia API token can no longer be read.', 'nestero-integration-for-fakturownia' ),
                esc_html__( 'The encryption keys of the site have changed (for example after moving the store or editing wp-config.php). Enter the token again — until then no invoice is issued.', 'nestero-integration-for-fakturownia' ),
                esc_url( admin_url( 'admin.php?page=nestero-fakturownia-settings&tab=connection' ) ),
                esc_html__( 'Enter the token', 'nestero-integration-for-fakturownia' )
            );

            return;
        }

        // Na samych ustawieniach połączenia pola są tuż pod komunikatem —
        // przycisk prowadzący na ten sam ekran byłby pustym kliknięciem.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nazwa ekranu.
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

        if ( in_array( $page, array( 'nestero-fakturownia-settings', 'nestero-fakturownia-wizard' ), true ) ) {
            return;
        }

        $url = Menu::isSetUp()
            ? admin_url( 'admin.php?page=nestero-fakturownia-settings&tab=connection' )
            : admin_url( 'admin.php?page=nestero-fakturownia-wizard' );

        printf(
            '<div class="notice notice-warning"><p>%s <a href="%s" class="button button-primary">%s</a></p></div>',
            esc_html__( 'Connect the store to Fakturownia — until then no invoice can be issued.', 'nestero-integration-for-fakturownia' ),
            esc_url( $url ),
            esc_html__( 'Connect Fakturownia', 'nestero-integration-for-fakturownia' )
        );
    }

    /**
     * Notices about documents: rejected token, data to fix, documents from outside.
     */
    private function renderDocumentNotices(): void
    {
        $summary = Container::getInstance()->invoiceRepository()->noticeSummary();

        if ( $summary['last_failed_code'] === 'auth_failed' ) {
            printf(
                '<div class="notice notice-error"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
                esc_html__( 'Fakturownia rejects the API token.', 'nestero-integration-for-fakturownia' ),
                esc_html__( 'No invoice is issued until the subdomain and the token are correct. Documents waiting on this are retried once you save working details.', 'nestero-integration-for-fakturownia' ),
                esc_url( admin_url( 'admin.php?page=nestero-fakturownia-settings&tab=connection' ) ),
                esc_html__( 'Connection settings', 'nestero-integration-for-fakturownia' )
            );
        }

        if ( $summary['validation'] > 0 ) {
            printf(
                '<div class="notice notice-error"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
                esc_html(
                    sprintf(
                        /* translators: %d = number of documents with order data to fix */
                        _n( '%d invoice is waiting for corrected order data.', '%d invoices are waiting for corrected order data.', $summary['validation'], 'nestero-integration-for-fakturownia' ),
                        $summary['validation']
                    )
                ),
                esc_html__( 'The tax number, e-mail, phone or a field that is too long does not pass the check before sending. Fix it on the order and retry.', 'nestero-integration-for-fakturownia' ),
                esc_url( admin_url( 'admin.php?page=nestero-fakturownia-documents&state=failed' ) ),
                esc_html__( 'Show these documents', 'nestero-integration-for-fakturownia' )
            );
        }

        // Dokumenty, które nie powstały albo czekają na decyzję — wcześniej widoczne
        // tylko na pulpicie wtyczki, czyli dla kogoś, kto akurat tam zajrzał.
        $attention = (int) $summary['failed'] - (int) $summary['validation'] - (int) $summary['site_blocked'] + (int) $summary['needs_review'] + (int) $summary['flagged'];

        if ( $attention > 0 ) {
            printf(
                '<div class="notice notice-warning"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
                esc_html(
                    sprintf(
                        /* translators: %d = number of documents that need attention */
                        _n( '%d invoicing problem needs your attention.', '%d invoicing problems need your attention.', $attention, 'nestero-integration-for-fakturownia' ),
                        $attention
                    )
                ),
                esc_html__( 'Documents that failed, wait for your decision or no longer match their order.', 'nestero-integration-for-fakturownia' ),
                esc_url( admin_url( 'admin.php?page=nestero-fakturownia-sync' ) ),
                esc_html__( 'Open the synchronisation list', 'nestero-integration-for-fakturownia' )
            );
        }

        if ( $summary['external'] > 0 ) {
            printf(
                '<div class="notice notice-warning"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
                esc_html(
                    sprintf(
                        /* translators: %d = number of documents issued outside the plugin */
                        _n( '%d document was issued outside this plugin.', '%d documents were issued outside this plugin.', $summary['external'], 'nestero-integration-for-fakturownia' ),
                        $summary['external']
                    )
                ),
                esc_html__( 'Check whether a second Fakturownia integration is running — otherwise the same order may get two documents.', 'nestero-integration-for-fakturownia' ),
                esc_url( admin_url( 'admin.php?page=nestero-fakturownia-documents&source=external' ) ),
                esc_html__( 'Show these documents', 'nestero-integration-for-fakturownia' )
            );
        }
    }
}

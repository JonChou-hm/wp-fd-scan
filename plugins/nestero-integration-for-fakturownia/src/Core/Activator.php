<?php

/**
 * Plugin activation logic.
 *
 * @package Nestero\Fakturownia\Core
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Core;

use Nestero\Fakturownia\Database\Schema;
use Nestero\Fakturownia\Infrastructure\Logging\Logger;
use Nestero\Fakturownia\Infrastructure\Queue\ActionSchedulerQueue;
use Nestero\Fakturownia\Infrastructure\Settings\SiteIdentity;
use Nestero\Fakturownia\Integrations\WooCommerce\OrderStatusHelper;

/**
 * Runs during plugin activation.
 */
final class Activator
{
    /**
     * Activate the plugin.
     */
    public static function activate(): void
    {
        self::checkRequirements();

        Schema::install();

        add_option( 'nestero_fakt_db_version', NESTERO_FAKT_DB_VERSION );
        add_option( 'nestero_fakt_settings', self::defaultSettings(), '', true );
        add_option( 'nestero_fakt_credentials', '', '', false );
        add_option( 'nestero_fakt_activation_date', gmdate( 'Y-m-d H:i:s' ), '', false );

        self::migrate();
        self::resumeInterruptedDocuments();
    }

    /**
     * One-off data changes for installs upgraded from an older version.
     *
     * Wołane przy aktywacji i przy zmianie wersji schematu. Każdy krok jest
     * idempotentny — drugi przebieg niczego nie zmienia.
     */
    public static function migrate(): void
    {
        // Identyfikator instalacji powstaje od razu, a nie przy pierwszej fakturze:
        // dwa równoległe zadania nie mogą wylosować dwóch różnych.
        SiteIdentity::id();

        // Sklep połączony przed 0.9.0 nie ma zapisanego adresu. Uznajemy obecny
        // za produkcyjny — inaczej po aktualizacji wszystko by stanęło.
        if ( SiteIdentity::connectedFingerprint() === '' && get_option( 'nestero_fakt_credentials', '' ) !== '' ) {
            SiteIdentity::confirmCurrent();
        }

        // Nowe klucze ustawień z wartościami domyślnymi, bez ruszania istniejących.
        $stored = get_option( 'nestero_fakt_settings', array() );

        if ( is_array( $stored ) ) {
            // Tylko brakujące klucze sekcji. Rekurencyjne łączenie list (statusy,
            // mapowanie stawek) dokładałoby do nich domyślne wartości, które
            // właściciel sklepu świadomie usunął.
            $merged = $stored;

            foreach ( self::defaultSettings() as $section => $values ) {
                if ( ! isset( $merged[ $section ] ) || ! is_array( $merged[ $section ] ) ) {
                    $merged[ $section ] = $values;

                    continue;
                }

                foreach ( $values as $key => $value ) {
                    if ( ! array_key_exists( $key, $merged[ $section ] ) ) {
                        $merged[ $section ][ $key ] = $value;
                    }
                }
            }

            // Statusy, które nigdy nie powinny wystawiać faktury, znikają z listy.
            if ( isset( $merged['automation']['trigger_statuses'] ) && is_array( $merged['automation']['trigger_statuses'] ) ) {
                $merged['automation']['trigger_statuses'] = array_values( array_diff( $merged['automation']['trigger_statuses'], OrderStatusHelper::NOT_TRIGGERS ) );
            }

            if ( $merged !== $stored ) {
                update_option( 'nestero_fakt_settings', $merged, true );
            }
        }

        // Nowa lista zadań cyklicznych ma się założyć od razu, nie za dobę.
        delete_transient( 'nestero_fakt_jobs_checked' );
    }

    /**
     * Put back into the queue documents whose jobs were cancelled on deactivation.
     *
     * Dezaktywacja anuluje zadania, ale nie rusza wierszy: dokument „w kolejce"
     * albo czekający na ponowienie po błędzie sieci zostawał tak na zawsze.
     * Każdy z nich raz już przeszedł reguły automatyzacji (albo zlecił go
     * administrator), więc wraca z `forced` — inaczej tryb ręczny lub filtr
     * B2B pominąłby go po cichu.
     *
     * Maili nie wznawiamy: po długiej przerwie wysyłka starej faktury do
     * klienta byłaby niespodzianką, a ręczna wysyłka jest w metaboksie.
     */
    private static function resumeInterruptedDocuments(): void
    {
        global $wpdb;

        if ( ! function_exists( 'as_enqueue_async_action' ) ) {
            return;
        }

        $table = $wpdb->prefix . 'nestero_fakt_invoices';
        $queue = new ActionSchedulerQueue();
        $last  = 0;

        // Porcjami do skutku: limit 500 bez pętli zostawiał resztę zaległości
        // (dłuższa awaria, duży sklep) poza kolejką na zawsze.
        do {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT id, order_id, document_kind, refund_id, forced FROM %i
                     WHERE remote_id IS NULL
                       AND id > %d
                       AND ( state IN ( 'queued', 'creating' )
                             OR ( state = 'failed' AND last_error_code IN ( 'create_failed', 'rate_limited', 'deferred_too_long' ) ) )
                     ORDER BY id ASC
                     LIMIT 500",
                    $table,
                    $last
                ),
                ARRAY_A
            );

            $found = is_array( $rows ) ? count( $rows ) : 0;

            if ( $found === 0 ) {
                break;
            }

            foreach ( $rows as $row ) {
                $last = (int) $row['id'];

                // Flaga z chwili zlecenia: zadanie administratora pomija reguły,
                // automatyczne przechodzi je jeszcze raz — zamówienie mogło zostać
                // w międzyczasie anulowane.
                $queue->schedule(
                    'nestero_fakt_create_invoice',
                    array( (int) $row['order_id'], (string) $row['document_kind'], (int) $row['refund_id'], ! empty( $row['forced'] ) )
                );
            }
        } while ( $found === 500 );
    }

    /**
     * Check PHP/WooCommerce requirements.
     */
    private static function checkRequirements(): void
    {
        if ( version_compare( PHP_VERSION, '8.1.0', '<' ) ) {
            deactivate_plugins( plugin_basename( NESTERO_FAKT_PLUGIN_FILE ) );
            wp_die(
                esc_html__( 'Nestero Integration for Fakturownia requires PHP 8.1 or newer.', 'nestero-integration-for-fakturownia' )
            );
        }

        if ( ! class_exists( \WooCommerce::class ) ) {
            deactivate_plugins( plugin_basename( NESTERO_FAKT_PLUGIN_FILE ) );
            wp_die(
                esc_html__( 'Nestero Integration for Fakturownia requires WooCommerce to be active.', 'nestero-integration-for-fakturownia' )
            );
        }

        // Token API szyfrujemy libsodium. WordPress dostarcza `sodium_compat`,
        // który podstawia te same funkcje bez rozszerzenia PHP — pytamy więc
        // o funkcję, nie o rozszerzenie. Bez niej pierwsza próba zapisu tokenu
        // kończyłaby się błędem krytycznym.
        if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
            deactivate_plugins( plugin_basename( NESTERO_FAKT_PLUGIN_FILE ) );
            wp_die(
                esc_html__( 'Nestero Integration for Fakturownia requires the "sodium" PHP extension. Without it the API token cannot be stored securely — ask your host to enable it.', 'nestero-integration-for-fakturownia' )
            );
        }
    }

    /**
     * Default plugin settings.
     *
     * @return array<string, mixed>
     */
    private static function defaultSettings(): array
    {
        return array(
            'connection'    => array(
                'subdomain'     => '',
                'token'         => '',
                'department_id' => null,
            ),
            // `b2c_document_kind` (paragony) i `block_duplicates` zniknęły —
            // pierwsze to funkcja Pro, drugiego nic nie czytało (duplikatów
            // pilnuje idempotencja, nie przełącznik).
            'invoices'      => array(
                'document_kind'      => 'vat',
                'language'           => 'pl',
                'place'              => '',
                'payment_days'       => 7,
                'description_footer' => '',
                'sell_date_source'   => 'order_date',
                'internal_note'      => true,
                'customer_note'      => false,
            ),
            'automation'    => array(
                'enabled'          => true,
                'trigger_statuses' => array( 'processing', 'completed' ),
                'mode'             => 'auto_always',
                'b2b_filter'       => 'all',
                'skip_zero'        => true,
                'max_retries'      => 5,
            ),
            'customers'     => array(
                'add_nip_field'          => true,
                'nip_required_b2b'       => false,
                'validate_nip'           => true,
                'nip_hard_block'         => false,
                'company_name_means_b2b' => false,
                'nip_meta_key'           => '',
                'company_meta_key'       => '',
            ),
            'vat'           => array(
                'rate_mapping'    => array(
                    '23' => '23',
                    '8'  => '8',
                    '5'  => '5',
                    '0'  => '0',
                ),
                'price_kind'      => 'gross',
                'exempt_tax_kind' => '',
                'np_tax_kind'     => '',
                'untaxed_code'    => 'auto',
                'tolerance'       => '0.02',
            ),
            'payments'      => array(
                'map'                => array(
                    'bacs'   => 'transfer',
                    'cod'    => 'cash_on_delivery',
                    'cheque' => 'cheque',
                    'paypal' => 'paypal',
                    'payu'   => 'payu',
                    'stripe' => 'card',
                ),
                'mark_paid'          => true,
                'mark_paid_on_issue' => true,
            ),
            'emails'        => array(
                'auto_send'           => true,
                'channel'             => 'woocommerce',
                'attach_pdf'          => true,
                'subject'             => '',
                'message'             => '',
                'from_name'           => '',
                'from_email'          => '',
                'reply_to'            => '',
                'attach_to_wc_emails' => array(),
                'additional_to'       => array(),
            ),
            'logs'          => array(
                'enabled'        => true,
                'level'          => 'info',
                'retention_days' => Logger::DEFAULT_RETENTION_DAYS,
            ),
            'advanced'      => array(
                'timeout'                  => 15,
                'throttle'                 => 30,
                'debug'                    => false,
                'debug_enabled_at'         => 0,
                'allow_non_production'     => false,
                'delete_data_on_uninstall' => false,
            ),
            'notifications' => array(
                'daily_digest' => false,
                'digest_email' => '',
            ),
        );
    }
}

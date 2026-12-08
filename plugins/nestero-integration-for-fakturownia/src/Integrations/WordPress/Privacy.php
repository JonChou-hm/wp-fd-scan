<?php

/**
 * Personal data export, erasure and the privacy policy text.
 *
 * @package Nestero\Fakturownia\Integrations\WordPress
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Integrations\WordPress;

use Nestero\Fakturownia\Integrations\WooCommerce\OrderFields;
use WC_Order;

/**
 * Hooks the plugin into Tools → Export / Erase Personal Data.
 *
 * Wtyczka trzyma dane kupujących w dwóch miejscach poza zamówieniem: NIP
 * (meta zamówienia i profilu) oraz historię operacji, w której bywają adresy
 * i nazwy z odpowiedzi API. Żądanie RODO ich nie obejmowało.
 *
 * Dokumentów sprzedaży nie usuwamy: ustawa o VAT każe przechowywać faktury
 * przez okres przedawnienia, a ich treść i tak żyje w Fakturowni.
 */
final class Privacy
{
    private const PER_PAGE = 50;

    /**
     * Register exporter, eraser and the suggested policy text.
     */
    public function register(): void
    {
        add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'addExporter' ) );
        add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'addEraser' ) );
        add_action( 'admin_init', array( $this, 'addPolicyContent' ) );
    }

    /**
     * @param array<string, mixed> $exporters
     * @return array<string, mixed>
     */
    public function addExporter( array $exporters ): array
    {
        $exporters['nestero-fakturownia'] = array(
            'exporter_friendly_name' => __( 'Invoices (Fakturownia)', 'nestero-integration-for-fakturownia' ),
            'callback'               => array( $this, 'export' ),
        );

        return $exporters;
    }

    /**
     * @param array<string, mixed> $erasers
     * @return array<string, mixed>
     */
    public function addEraser( array $erasers ): array
    {
        $erasers['nestero-fakturownia'] = array(
            'eraser_friendly_name' => __( 'Invoices (Fakturownia)', 'nestero-integration-for-fakturownia' ),
            'callback'             => array( $this, 'erase' ),
        );

        return $erasers;
    }

    /**
     * Export the documents and tax numbers of the customer's orders.
     *
     * @return array{data: array<int, array<string, mixed>>, done: bool}
     */
    public function export( string $email, int $page = 1 ): array
    {
        global $wpdb;

        $order_ids = $this->orderIds( $email, $page );
        $data      = array();

        foreach ( $order_ids as $order_id ) {
            $order = wc_get_order( $order_id );

            if ( ! $order instanceof WC_Order ) {
                continue;
            }

            $nip = OrderFields::nip( $order );

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $records = $wpdb->get_results( $wpdb->prepare( "SELECT document_kind, document_number, state, created_at FROM {$wpdb->prefix}nestero_fakt_invoices WHERE order_id = %d", $order_id ), ARRAY_A );

            foreach ( is_array( $records ) ? $records : array() as $record ) {
                $item = array(
                    array(
                        'name'  => __( 'Order', 'nestero-integration-for-fakturownia' ),
                        'value' => '#' . $order->get_order_number(),
                    ),
                    array(
                        'name'  => __( 'Document', 'nestero-integration-for-fakturownia' ),
                        'value' => (string) $record['document_kind'] . ' ' . (string) $record['document_number'],
                    ),
                    array(
                        'name'  => __( 'Created', 'nestero-integration-for-fakturownia' ),
                        'value' => (string) $record['created_at'],
                    ),
                );

                if ( $nip !== '' ) {
                    $item[] = array(
                        'name'  => __( 'Tax number (NIP)', 'nestero-integration-for-fakturownia' ),
                        'value' => $nip,
                    );
                }

                $data[] = array(
                    'group_id'    => 'nestero-fakturownia',
                    'group_label' => __( 'Invoices (Fakturownia)', 'nestero-integration-for-fakturownia' ),
                    'item_id'     => 'nestero-fakt-' . $order_id . '-' . sanitize_key( (string) $record['document_kind'] ),
                    'data'        => $item,
                );
            }
        }

        return array(
            'data' => $data,
            'done' => count( $order_ids ) < self::PER_PAGE,
        );
    }

    /**
     * Erase the customer's data from the operation history.
     *
     * @return array{items_removed: bool, items_retained: bool, messages: array<int, string>, done: bool}
     */
    public function erase( string $email, int $page = 1 ): array
    {
        global $wpdb;

        $order_ids = $this->orderIds( $email, $page );
        $removed   = false;
        $retained  = false;

        foreach ( $order_ids as $order_id ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $changed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}nestero_fakt_logs SET context = '{}', message = NULL WHERE order_id = %d", $order_id ) );
            $removed = $removed || (int) $changed > 0;

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $documents = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}nestero_fakt_invoices WHERE order_id = %d", $order_id ) );
            $retained  = $retained || $documents > 0;
        }

        return array(
            'items_removed'  => $removed,
            'items_retained' => $retained,
            'messages'       => $retained ? array( __( 'Links between orders and invoices were kept: tax law requires keeping invoices. The invoices themselves are stored in Fakturownia.', 'nestero-integration-for-fakturownia' ) ) : array(),
            'done'           => count( $order_ids ) < self::PER_PAGE,
        );
    }

    /**
     * Suggested privacy policy text.
     */
    public function addPolicyContent(): void
    {
        if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
            return;
        }

        wp_add_privacy_policy_content(
            __( 'Nestero Integration for Fakturownia', 'nestero-integration-for-fakturownia' ),
            wp_kses_post(
                wpautop(
                    __( 'When an invoice is issued for an order, the billing details of the order (name or company name, address, tax number, e-mail address, phone number) together with the order items are sent to Fakturownia.pl, the invoicing service the store uses. The invoice is stored in the store\'s Fakturownia account and kept for the period required by tax law. The store keeps a record of which invoice belongs to which order and a history of invoicing operations for a limited time.', 'nestero-integration-for-fakturownia' )
                )
            )
        );
    }

    /**
     * Orders of a customer, one page at a time.
     *
     * @return array<int, int>
     */
    private function orderIds( string $email, int $page ): array
    {
        if ( ! is_email( $email ) || ! function_exists( 'wc_get_orders' ) ) {
            return array();
        }

        /** @var mixed $ids */
        $ids = wc_get_orders(
            array(
                'billing_email' => $email,
                'limit'         => self::PER_PAGE,
                'paged'         => max( 1, $page ),
                'return'        => 'ids',
                'type'          => 'shop_order',
            )
        );

        return is_array( $ids ) ? array_values( array_map( 'intval', $ids ) ) : array();
    }
}

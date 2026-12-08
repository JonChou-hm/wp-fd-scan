<?php

/**
 * Adds an invoice column to the WooCommerce orders list.
 *
 * @package Nestero\Fakturownia\Admin
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Admin;

use Nestero\Fakturownia\Infrastructure\Persistence\InvoiceRepository;
use WC_Order;

/**
 * Renders the invoice column on the WooCommerce orders list.
 */
final class OrderListColumn
{
    /**
     * Arguments of the order query behind the current list screen (HPOS).
     *
     * @var array<string, mixed>
     */
    private array $query_args = array();

    /**
     * Documents of the orders shown on this page, keyed by order ID.
     *
     * @var array<int, array<int, array<string, mixed>>>|null
     */
    private ?array $records = null;

    /**
     * Register hooks.
     */
    public function register(): void
    {
        // Ostatni filtr przed zapytaniem listy — mamy te same argumenty, z którymi
        // WooCommerce pobierze zamówienia strony.
        add_filter( 'woocommerce_shop_order_list_table_prepare_items_query_args', array( $this, 'captureQueryArgs' ), PHP_INT_MAX );
        add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'addColumn' ), 20 );
        add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'renderColumn' ), 10, 2 );

        // Legacy shop_order screen.
        add_filter( 'manage_edit-shop_order_columns', array( $this, 'addColumn' ), 20 );
        add_action( 'manage_shop_order_posts_custom_column', array( $this, 'renderLegacyColumn' ), 10, 2 );

        // Filtr „Faktura: brak / błąd / wystawiona". Bez niego zamówienia bez
        // dokumentu dało się znaleźć tylko, przeglądając listę wiersz po wierszu.
        add_action( 'woocommerce_order_list_table_restrict_manage_orders', array( $this, 'renderFilter' ), 20 );
        add_action( 'restrict_manage_posts', array( $this, 'renderLegacyFilter' ), 20 );
        add_filter( 'woocommerce_orders_table_query_clauses', array( $this, 'filterHposQuery' ), 10, 3 );
        add_filter( 'posts_where', array( $this, 'filterLegacyQuery' ), 10, 2 );
    }

    /**
     * Filter choices, slug => label.
     *
     * @return array<string, string>
     */
    public static function filterChoices(): array
    {
        return array(
            'none'    => __( 'Invoice: none', 'nestero-integration-for-fakturownia' ),
            'pending' => __( 'Invoice: in the queue', 'nestero-integration-for-fakturownia' ),
            'failed'  => __( 'Invoice: error or decision needed', 'nestero-integration-for-fakturownia' ),
            'issued'  => __( 'Invoice: issued', 'nestero-integration-for-fakturownia' ),
            'flagged' => __( 'Invoice: does not match the order', 'nestero-integration-for-fakturownia' ),
            'unsent'  => __( 'Invoice: not e-mailed (no address)', 'nestero-integration-for-fakturownia' ),
        );
    }

    /**
     * Selected filter value, or an empty string.
     */
    private function selectedFilter(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filtr listy, nic nie zmienia.
        $value = isset( $_GET['nestero_fakt_invoice'] ) ? sanitize_key( wp_unslash( $_GET['nestero_fakt_invoice'] ) ) : '';

        return isset( self::filterChoices()[ $value ] ) ? $value : '';
    }

    /**
     * Render the dropdown on the HPOS orders list.
     *
     * @param mixed $order_type Typ zamówień listy.
     */
    public function renderFilter( $order_type = 'shop_order' ): void
    {
        if ( $order_type !== 'shop_order' ) {
            return;
        }

        $this->renderSelect();
    }

    /**
     * Render the dropdown on the legacy orders list.
     *
     * @param mixed $post_type Typ wpisów listy.
     */
    public function renderLegacyFilter( $post_type = '' ): void
    {
        if ( $post_type !== 'shop_order' ) {
            return;
        }

        $this->renderSelect();
    }

    /**
     * The dropdown itself.
     */
    private function renderSelect(): void
    {
        $selected = $this->selectedFilter();

        echo '<label for="nestero-fakt-invoice-filter" class="screen-reader-text">' . esc_html__( 'Filter by invoice', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '<select name="nestero_fakt_invoice" id="nestero-fakt-invoice-filter">';
        echo '<option value="">' . esc_html__( 'Invoice: any', 'nestero-integration-for-fakturownia' ) . '</option>';

        foreach ( self::filterChoices() as $value => $label ) {
            echo '<option value="' . esc_attr( $value ) . '" ' . selected( $selected, $value, false ) . '>' . esc_html( $label ) . '</option>';
        }

        echo '</select>';
    }

    /**
     * SQL condition on the order ID column for the selected filter.
     */
    private function condition( string $id_column ): string
    {
        global $wpdb;

        $filter   = $this->selectedFilter();
        $invoices = $wpdb->prefix . 'nestero_fakt_invoices';

        return match ( $filter ) {
            'none'    => "{$id_column} NOT IN ( SELECT order_id FROM {$invoices} WHERE refund_id = 0 )",
            'pending' => "{$id_column} IN ( SELECT order_id FROM {$invoices} WHERE state IN ('queued', 'creating') )",
            'failed'  => "{$id_column} IN ( SELECT order_id FROM {$invoices} WHERE state IN ('failed', 'needs_review') )",
            'issued'  => "{$id_column} IN ( SELECT order_id FROM {$invoices} WHERE state IN ('created', 'sent', 'paid') AND refund_id = 0 )",
            'flagged' => "{$id_column} IN ( SELECT order_id FROM {$invoices} WHERE review_code IS NOT NULL AND state IN ('created', 'sent', 'paid') )",
            'unsent'  => "{$id_column} IN ( SELECT order_id FROM {$invoices} WHERE email_skipped IS NOT NULL AND state IN ('created', 'sent', 'paid') )",
            default   => '',
        };
    }

    /**
     * Narrow the HPOS orders query.
     *
     * @param mixed $clauses Fragmenty zapytania.
     * @param mixed $query   Zapytanie.
     * @param mixed $args    Argumenty.
     * @return mixed
     */
    public function filterHposQuery( $clauses, $query = null, $args = array() )
    {
        if ( ! is_admin() || ! is_array( $clauses ) || $this->selectedFilter() === '' ) {
            return $clauses;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tylko lista zamówień.
        if ( ! isset( $_GET['page'] ) || sanitize_key( wp_unslash( $_GET['page'] ) ) !== 'wc-orders' ) {
            return $clauses;
        }

        global $wpdb;

        $condition = $this->condition( $wpdb->prefix . 'wc_orders.id' );

        if ( $condition !== '' ) {
            $clauses['where'] = ( isset( $clauses['where'] ) && $clauses['where'] !== '' ? $clauses['where'] . ' AND ' : '' ) . $condition;
        }

        return $clauses;
    }

    /**
     * Narrow the legacy orders query.
     *
     * @param mixed $where WHERE fragment.
     * @param mixed $query The query.
     * @return mixed
     */
    public function filterLegacyQuery( $where, $query = null )
    {
        if ( ! is_admin() || ! $query instanceof \WP_Query || ! $query->is_main_query() || $query->get( 'post_type' ) !== 'shop_order' || $this->selectedFilter() === '' ) {
            return $where;
        }

        global $wpdb;

        $condition = $this->condition( $wpdb->posts . '.ID' );

        return $condition !== '' ? $where . ' AND ' . $condition : $where;
    }

    /**
     * Remember the order query of the list screen.
     *
     * @param mixed $args Arguments passed to `wc_get_orders()`.
     * @return mixed
     */
    public function captureQueryArgs( $args )
    {
        if ( is_array( $args ) ) {
            $this->query_args = $args;
        }

        return $args;
    }

    /**
     * Add the invoice column.
     *
     * @param array<string, string> $columns
     * @return array<string, string>
     */
    public function addColumn( array $columns ): array
    {
        $new_columns = array();

        foreach ( $columns as $key => $label ) {
            $new_columns[ $key ] = $label;

            if ( $key === 'order_status' ) {
                $new_columns['nestero_fakt_invoice'] = __( 'Fakturownia', 'nestero-integration-for-fakturownia' );
            }
        }

        if ( ! isset( $new_columns['nestero_fakt_invoice'] ) ) {
            $new_columns['nestero_fakt_invoice'] = __( 'Fakturownia', 'nestero-integration-for-fakturownia' );
        }

        return $new_columns;
    }

    /**
     * Render column value for HPOS orders list.
     *
     * @param string          $column
     * @param int|WC_Order    $order_or_id Order object (HPOS) or order ID.
     */
    public function renderColumn( string $column, $order_or_id ): void
    {
        if ( $column !== 'nestero_fakt_invoice' ) {
            return;
        }

        $order_id = $order_or_id instanceof WC_Order ? $order_or_id->get_id() : (int) $order_or_id;

        $this->renderCell( $order_id );
    }

    /**
     * Render column value for legacy orders list.
     *
     * @param string $column
     * @param int    $post_id
     */
    public function renderLegacyColumn( string $column, int $post_id ): void
    {
        if ( $column !== 'nestero_fakt_invoice' ) {
            return;
        }

        $this->renderCell( $post_id );
    }

    /**
     * Render the column cell.
     */
    private function renderCell( int $order_id ): void
    {
        if ( $order_id <= 0 ) {
            return;
        }

        $records = $this->recordsFor( $order_id );

        if ( count( $records ) === 0 ) {
            echo '<span class="nestero-fakt-muted" aria-hidden="true">–</span><span class="screen-reader-text">' . esc_html__( 'No document', 'nestero-integration-for-fakturownia' ) . '</span>';
            return;
        }

        echo '<ul class="nestero-fakt-order-docs">';

        foreach ( $records as $record ) {
            $state       = sanitize_key( (string) ( $record['state'] ?? 'queued' ) );
            $number      = sanitize_text_field( (string) ( $record['document_number'] ?? '' ) );
            $is_external = ( $record['source'] ?? 'plugin' ) === 'external';

            // Ten sam słownik badge'ów co w metaboksie i na liście Dokumentów —
            // jeden stan nie może mieć trzech wyglądów. Numer dokumentu stoi obok
            // stanu, bo po numerze operator szuka faktury, a po stanie — kłopotu.
            echo '<li>';
            echo DocumentLabels::stateBadge( $state ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- stateBadge() escapes.

            if ( $number !== '' ) {
                echo ' <span class="nestero-fakt-order-docs__number">' . esc_html( $number ) . '</span>';
            }

            if ( $is_external ) {
                echo ' ' . DocumentLabels::badge( __( 'Outside the plugin', 'nestero-integration-for-fakturownia' ), DocumentLabels::TONE_WARNING ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge() escapes.
            }

            // Dokument do sprawdzenia (rozjazd kwot, zmiana zamówienia) i faktura
            // niewysłana z braku adresu — widoczne bez otwierania zamówienia.
            if ( ! empty( $record['review_code'] ) && in_array( $state, array( 'created', 'sent', 'paid' ), true ) ) {
                echo ' ' . DocumentLabels::badge( __( 'Check', 'nestero-integration-for-fakturownia' ), DocumentLabels::TONE_WARNING ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge() escapes.
            }

            if ( ( $record['email_skipped'] ?? '' ) === 'no_address' ) {
                echo ' ' . DocumentLabels::badge( __( 'Not e-mailed', 'nestero-integration-for-fakturownia' ), DocumentLabels::TONE_WARNING ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge() escapes.
            }

            echo '</li>';
        }

        echo '</ul>';
    }

    /**
     * Documents of one order, loaded for the whole page on first use.
     *
     * @return array<int, array<string, mixed>>
     */
    private function recordsFor( int $order_id ): array
    {
        $repository = new InvoiceRepository();

        if ( $this->records === null ) {
            $this->records = $repository->findAllByOrders( $this->pageOrderIds() );
        }

        // Zamówienie spoza pobranej strony (inna lista, filtr innej wtyczki) —
        // pytamy o nie osobno, zamiast pokazywać pustą kolumnę.
        if ( ! array_key_exists( $order_id, $this->records ) ) {
            $this->records[ $order_id ] = $repository->findAllByOrder( $order_id );
        }

        return $this->records[ $order_id ];
    }

    /**
     * IDs of the orders listed on the current screen.
     *
     * @return array<int, int>
     */
    private function pageOrderIds(): array
    {
        global $wp_query;

        // Starszy ekran (wpisy): zamówienia strony są już w głównym zapytaniu.
        if ( $wp_query instanceof \WP_Query && is_array( $wp_query->posts ) && count( $wp_query->posts ) > 0 ) {
            return array_map(
                static fn ( $post ): int => (int) ( is_object( $post ) ? $post->ID : $post ),
                $wp_query->posts
            );
        }

        if ( count( $this->query_args ) === 0 || ! function_exists( 'wc_get_orders' ) ) {
            return array();
        }

        $args             = $this->query_args;
        $args['return']   = 'ids';
        $args['paginate'] = false;

        /** @var mixed $ids Z `return => ids` przychodzą identyfikatory, choć stuby WooCommerce zakładają obiekty. */
        $ids = wc_get_orders( $args );

        if ( ! is_array( $ids ) ) {
            return array();
        }

        return array_values( array_filter( array_map( static fn ( $id ): int => is_numeric( $id ) ? (int) $id : 0, $ids ) ) );
    }
}

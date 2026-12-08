<?php

/**
 * Documents admin page.
 *
 * @package Nestero\Fakturownia\Admin\Pages
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Admin\Pages;

use Exception;
use Nestero\Fakturownia\Admin\AdminDate;
use Nestero\Fakturownia\Admin\DocumentLabels;
use Nestero\Fakturownia\Admin\EmailDelivery;
use Nestero\Fakturownia\Admin\FlashNotice;
use Nestero\Fakturownia\Admin\Upsell;
use Nestero\Fakturownia\Api;
use Nestero\Fakturownia\Application\EmailThrottle;
use Nestero\Fakturownia\Container;
use Nestero\Fakturownia\Infrastructure\Queue\ActionSchedulerQueue;
use Nestero\Fakturownia\Integrations\WooCommerce\OrderFields;
use Nestero\Fakturownia\Security\Capabilities;
use Nestero\Fakturownia\Security\Nonce;

/**
 * Renders the paginated document list with filters and row actions.
 *
 * Układ listy jest natywny dla WordPressa: widoki stanów nad tabelą, pole
 * wyszukiwania, akcje pod numerem dokumentu i przycisk rozwinięcia wiersza na
 * wąskim ekranie. Wcześniej WordPress chował na telefonie wszystkie kolumny za
 * numerem, a bez przycisku rozwinięcia stan i akcje były nie do wyciągnięcia.
 */
final class Documents
{
    private const PAGE     = 'nestero-fakturownia-documents';
    private const PER_PAGE = 20;

    /**
     * Filters read from the query string, with their type.
     */
    private const FILTERS = array(
        'state'         => 'text',
        'gov_status'    => 'text',
        'document_kind' => 'text',
        'source'        => 'text',
        'order_id'      => 'int',
        'search'        => 'text',
        'date_from'     => 'text',
        'date_to'       => 'text',
    );

    /**
     * Filters kept behind "More filters".
     */
    private const ADVANCED_FILTERS = array( 'gov_status', 'document_kind', 'source', 'order_id', 'date_from', 'date_to' );

    /**
     * Run a row action before any output, then redirect back to the list.
     *
     * Akcja wykonywana w trakcie renderowania zostawiała w adresie
     * `action=send&_wpnonce=…`. Odświeżenie strony albo „Następna strona"
     * (link dziedziczył adres) wysyłały klientowi maila ponownie.
     */
    public function handleRequest(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- nonce sprawdzany niżej, przed jakąkolwiek akcją.
        if ( ! isset( $_GET['action'], $_GET['id'], $_GET[ Nonce::FIELD_ORDER_ACTION ] ) ) {
            return;
        }

        $action = sanitize_key( wp_unslash( $_GET['action'] ) );
        $id     = absint( wp_unslash( $_GET['id'] ) );
        $nonce  = sanitize_text_field( wp_unslash( $_GET[ Nonce::FIELD_ORDER_ACTION ] ) );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ( ! in_array( $action, array( 'retry', 'send' ), true ) ) {
            return;
        }

        if ( ! wp_verify_nonce( $nonce, Nonce::ACTION_ORDER_ACTION . '_' . $action . '_' . $id ) ) {
            wp_die( esc_html__( 'The link has expired. Go back to the document list and try again.', 'nestero-integration-for-fakturownia' ) );
        }

        if ( ! Capabilities::canManageSettings() ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'nestero-integration-for-fakturownia' ) );
        }

        list( $type, $message ) = $this->runAction( $action, $id );

        wp_safe_redirect( add_query_arg( FlashNotice::queryArgs( $type, $message ), $this->listUrl( $this->filters(), $this->page() ) ) );
        exit;
    }

    /**
     * Render the documents page.
     */
    public function render(): void
    {
        if ( ! Capabilities::canManageSettings() ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'nestero-integration-for-fakturownia' ) );
        }

        $filters     = $this->filters();
        $page        = $this->page();
        $repository  = Container::getInstance()->invoiceRepository();
        $total       = $repository->countFiltered( $filters );
        $total_pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
        $page        = min( $page, $total_pages );
        $items       = $total > 0 ? $repository->findPaginated( $filters, 'created_at', 'DESC', self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE ) : array();
        $counts      = $repository->countByState();

        echo '<div class="wrap nestero-fakt nestero-fakt-documents">';
        echo '<h1 class="wp-heading-inline">' . esc_html( get_admin_page_title() ) . '</h1>';
        echo '<hr class="wp-header-end" />';

        $this->renderViews( $filters, $counts );

        echo '<form method="get" class="nestero-fakt-list-filters">';
        echo '<input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '" />';

        if ( isset( $filters['state'] ) ) {
            echo '<input type="hidden" name="state" value="' . esc_attr( (string) $filters['state'] ) . '" />';
        }

        $this->renderSearch( $filters );
        $this->renderMoreFilters( $filters );
        echo '</form>';

        /**
         * Miejsce na narzędzia listy dokładane przez rozszerzenie (np. eksport CSV).
         */
        do_action( 'nestero_fakt_documents_before_table' );

        $this->renderTable( $items, $filters, $total, $page, $total_pages, array_sum( $counts ) );

        Upsell::renderInline(
            __( 'Issuing and sending many documents at once is handled by the Pro extension.', 'nestero-integration-for-fakturownia' ),
            'documents'
        );

        echo '</div>';
    }

    /**
     * Status views above the table, WordPress style.
     *
     * Stan to filtr, po który sięga się najczęściej („pokaż błędy"). W selekcie
     * wymagał dwóch kliknięć i nie mówił, ile czego jest.
     *
     * @param array<string, mixed> $filters
     * @param array<string, int>   $counts
     */
    private function renderViews( array $filters, array $counts ): void
    {
        $current = (string) ( $filters['state'] ?? '' );
        $base    = $filters;

        unset( $base['state'] );

        $views = array(
            '' => array( __( 'All', 'nestero-integration-for-fakturownia' ), array_sum( $counts ) ),
        );

        foreach ( DocumentLabels::states() as $state => $label ) {
            $count = (int) ( $counts[ $state ] ?? 0 );

            // Pusty widok to klik prowadzący donikąd. Wyjątek: aktualnie wybrany.
            if ( $count === 0 && $state !== $current ) {
                continue;
            }

            $views[ $state ] = array( $label, $count );
        }

        echo '<ul class="subsubsub">';

        $links = array();

        foreach ( $views as $state => $view ) {
            $args = $base;

            if ( $state !== '' ) {
                $args['state'] = $state;
            }

            $is_current = (string) $state === $current;

            $links[] = '<li class="' . esc_attr( $state === '' ? 'all' : $state ) . '"><a href="' . esc_url( $this->listUrl( $args ) ) . '"' . ( $is_current ? ' class="current" aria-current="page"' : '' ) . '>'
                . esc_html( $view[0] ) . ' <span class="count">(' . esc_html( number_format_i18n( $view[1] ) ) . ')</span></a>';
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- każdy element złożony z escapowanych części powyżej.
        echo implode( ' |</li>', $links ) . '</li>';
        echo '</ul>';
    }

    /**
     * Search box: invoice number or order number.
     *
     * @param array<string, mixed> $filters
     */
    private function renderSearch( array $filters ): void
    {
        echo '<p class="search-box">';
        echo '<label class="screen-reader-text" for="nestero-fakt-document-search">' . esc_html__( 'Search documents', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '<input type="search" id="nestero-fakt-document-search" name="search" value="' . esc_attr( (string) ( $filters['search'] ?? '' ) ) . '" placeholder="' . esc_attr__( 'Invoice or order number', 'nestero-integration-for-fakturownia' ) . '" />';
        echo '<button type="submit" class="button">' . esc_html__( 'Search documents', 'nestero-integration-for-fakturownia' ) . '</button>';
        echo '</p>';
    }

    /**
     * Rarely used filters, collapsed until needed.
     *
     * @param array<string, mixed> $filters
     */
    private function renderMoreFilters( array $filters ): void
    {
        $active = array_intersect( array_keys( $filters ), self::ADVANCED_FILTERS );

        $source_options = array(
            ''         => __( 'Any', 'nestero-integration-for-fakturownia' ),
            'plugin'   => __( 'This plugin', 'nestero-integration-for-fakturownia' ),
            'external' => __( 'Outside the plugin', 'nestero-integration-for-fakturownia' ),
        );

        echo '<details class="nestero-fakt-disclosure nestero-fakt-more-filters"' . ( count( $active ) > 0 ? ' open' : '' ) . '>';
        echo '<summary>' . esc_html__( 'More filters', 'nestero-integration-for-fakturownia' );

        if ( count( $active ) > 0 ) {
            echo ' <span class="count">(' . esc_html( number_format_i18n( count( $active ) ) ) . ')</span>';
        }

        echo '</summary>';
        echo '<div class="nestero-fakt-filter-grid">';

        $this->renderSelectField( 'gov_status', __( 'KSeF', 'nestero-integration-for-fakturownia' ), array( '' => __( 'Any', 'nestero-integration-for-fakturownia' ) ) + DocumentLabels::ksefStatuses(), (string) ( $filters['gov_status'] ?? '' ) );
        $this->renderSelectField( 'document_kind', __( 'Document kind', 'nestero-integration-for-fakturownia' ), array( '' => __( 'Any', 'nestero-integration-for-fakturownia' ) ) + Api::documentKinds(), (string) ( $filters['document_kind'] ?? '' ) );
        $this->renderSelectField( 'source', __( 'Created by', 'nestero-integration-for-fakturownia' ), $source_options, (string) ( $filters['source'] ?? '' ) );

        echo '<p class="nestero-fakt-field"><label for="nestero-fakt-filter-order">' . esc_html__( 'Order ID', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '<input type="number" min="1" id="nestero-fakt-filter-order" name="order_id" value="' . esc_attr( (string) ( $filters['order_id'] ?? '' ) ) . '" /></p>';

        echo '<p class="nestero-fakt-field"><label for="nestero-fakt-filter-from">' . esc_html__( 'Created from', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '<input type="date" id="nestero-fakt-filter-from" name="date_from" value="' . esc_attr( (string) ( $filters['date_from'] ?? '' ) ) . '" /></p>';

        echo '<p class="nestero-fakt-field"><label for="nestero-fakt-filter-to">' . esc_html__( 'Created to', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '<input type="date" id="nestero-fakt-filter-to" name="date_to" value="' . esc_attr( (string) ( $filters['date_to'] ?? '' ) ) . '" /></p>';

        echo '</div>';
        echo '<p class="nestero-fakt-filter-actions">';
        echo '<button type="submit" class="button">' . esc_html__( 'Apply filters', 'nestero-integration-for-fakturownia' ) . '</button> ';

        if ( count( $filters ) > 0 ) {
            echo '<a href="' . esc_url( $this->listUrl( array() ) ) . '">' . esc_html__( 'Clear all filters', 'nestero-integration-for-fakturownia' ) . '</a>';
        }

        echo '</p>';
        echo '</details>';
    }

    /**
     * Labelled select inside the filter panel.
     *
     * @param array<string, string> $options
     */
    private function renderSelectField( string $name, string $label, array $options, string $value ): void
    {
        $id = 'nestero-fakt-filter-' . $name;

        echo '<p class="nestero-fakt-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
        echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';

        foreach ( $options as $key => $option ) {
            echo '<option value="' . esc_attr( (string) $key ) . '" ' . selected( $value, (string) $key, false ) . '>' . esc_html( $option ) . '</option>';
        }

        echo '</select></p>';
    }

    /**
     * Render the documents table.
     *
     * @param array<int, array<string, mixed>> $items
     * @param array<string, mixed>             $filters
     */
    private function renderTable( array $items, array $filters, int $total, int $page, int $total_pages, int $all ): void
    {
        if ( count( $items ) === 0 ) {
            $this->renderEmpty( $filters, $all );
            return;
        }

        $this->renderPagination( $filters, $total, $page, $total_pages, 'top' );

        $can_send = EmailDelivery::canSend( Container::getInstance()->settings()->emailChannel() );

        echo '<table class="wp-list-table widefat fixed striped nestero-fakt-documents-table">';
        echo '<caption class="screen-reader-text">' . esc_html__( 'Documents, newest first', 'nestero-integration-for-fakturownia' ) . '</caption>';
        echo '<thead><tr>';
        echo '<th scope="col" class="column-primary">' . esc_html__( 'Document', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<th scope="col" class="column-order">' . esc_html__( 'Order', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<th scope="col" class="column-amount num">' . esc_html__( 'Amount', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<th scope="col" class="column-state">' . esc_html__( 'Status', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<th scope="col" class="column-ksef">' . esc_html__( 'KSeF', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<th scope="col" class="column-date">' . esc_html__( 'Created', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '</tr></thead>';
        echo '<tbody>';

        foreach ( $items as $row ) {
            $this->renderRow( $row, $filters, $page, $can_send );
        }

        echo '</tbody></table>';

        $this->renderPagination( $filters, $total, $page, $total_pages, 'bottom' );
    }

    /**
     * Say why the list is empty and what to do about it.
     *
     * @param array<string, mixed> $filters
     */
    private function renderEmpty( array $filters, int $all ): void
    {
        echo '<div class="nestero-fakt-card nestero-fakt-empty">';

        if ( $all > 0 && count( $filters ) > 0 ) {
            echo '<h2>' . esc_html__( 'Nothing matches these filters', 'nestero-integration-for-fakturownia' ) . '</h2>';
            echo '<p>' . esc_html__( 'Documents exist, but none fits every filter at once. Loosen the filters or start over.', 'nestero-integration-for-fakturownia' ) . '</p>';
            echo '<p><a href="' . esc_url( $this->listUrl( array() ) ) . '" class="button">' . esc_html__( 'Clear all filters', 'nestero-integration-for-fakturownia' ) . '</a></p>';
        } else {
            echo '<h2>' . esc_html__( 'No documents yet', 'nestero-integration-for-fakturownia' ) . '</h2>';
            echo '<p>' . esc_html__( 'Invoices appear here once an order reaches a status that triggers them, or when you issue one from the order screen.', 'nestero-integration-for-fakturownia' ) . '</p>';
            echo '<p><a href="' . esc_url( OrderFields::listUrl() ) . '" class="button button-primary">' . esc_html__( 'Go to orders', 'nestero-integration-for-fakturownia' ) . '</a> ';
            echo '<a href="' . esc_url( admin_url( 'admin.php?page=nestero-fakturownia-settings&tab=invoicing' ) ) . '" class="button">' . esc_html__( 'Invoicing rules', 'nestero-integration-for-fakturownia' ) . '</a></p>';
        }

        echo '</div>';
    }

    /**
     * Render a single table row.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $filters
     */
    private function renderRow( array $row, array $filters, int $page, bool $can_send ): void
    {
        $order_id    = (int) $row['order_id'];
        $number      = sanitize_text_field( (string) ( $row['document_number'] ?? '' ) );
        $kind        = sanitize_key( (string) ( $row['document_kind'] ?? 'vat' ) );
        $state       = sanitize_key( (string) ( $row['state'] ?? 'queued' ) );
        $gov_status  = isset( $row['gov_status'] ) ? sanitize_key( (string) $row['gov_status'] ) : '';
        $is_external = ( $row['source'] ?? 'plugin' ) === 'external';
        $is_failed   = $state === 'failed';

        echo '<tr' . ( $is_failed ? ' class="nestero-fakt-row--failed"' : '' ) . '>';

        // Bez `data-colname`: WordPress na wąskim ekranie wypisuje tę etykietę
        // absolutnie w lewym górnym rogu komórki — na kolumnie głównej nachodziła
        // na numer dokumentu.
        echo '<td class="column-primary">';
        echo '<strong>' . esc_html( $number !== '' ? $number : __( 'No number yet', 'nestero-integration-for-fakturownia' ) ) . '</strong>';
        echo '<span class="nestero-fakt-kind">' . esc_html( DocumentLabels::kind( $kind ) ) . '</span>';

        if ( $is_external ) {
            echo ' ' . DocumentLabels::badge( __( 'Outside the plugin', 'nestero-integration-for-fakturownia' ), DocumentLabels::TONE_WARNING ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge() escapes.
        }

        if ( $is_failed && ! empty( $row['last_error_message'] ) ) {
            echo '<span class="nestero-fakt-row-error">' . esc_html( (string) $row['last_error_message'] ) . '</span>';
        }

        // Akcje przy dokumencie z błędem są widoczne od razu — to po nie się tu
        // przychodzi. Przy pozostałych pokazują się pod kursorem, jak w WordPressie.
        echo '<div class="row-actions' . ( $is_failed ? ' visible' : '' ) . '">';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderRowActions() returns escaped HTML.
        echo $this->renderRowActions( $row, $filters, $page, $can_send );
        echo '</div>';
        echo '<button type="button" class="toggle-row"><span class="screen-reader-text">' . esc_html__( 'Show more details', 'nestero-integration-for-fakturownia' ) . '</span></button>';
        echo '</td>';

        echo '<td class="column-order" data-colname="' . esc_attr__( 'Order', 'nestero-integration-for-fakturownia' ) . '">';
        echo $order_id > 0 ? '<a href="' . esc_url( OrderFields::editUrl( $order_id ) ) . '">#' . esc_html( (string) $order_id ) . '</a>' : '—';
        echo '</td>';

        echo '<td class="column-amount num" data-colname="' . esc_attr__( 'Amount', 'nestero-integration-for-fakturownia' ) . '">' . wp_kses_post( $this->amount( $row ) ) . '</td>';

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- stateBadge() escapes.
        echo '<td class="column-state" data-colname="' . esc_attr__( 'Status', 'nestero-integration-for-fakturownia' ) . '">' . DocumentLabels::stateBadge( $state ) . '</td>';

        echo '<td class="column-ksef" data-colname="' . esc_attr__( 'KSeF', 'nestero-integration-for-fakturownia' ) . '">';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge() escapes.
        echo $gov_status !== '' ? DocumentLabels::badge( DocumentLabels::ksef( $gov_status ), DocumentLabels::ksefTone( $gov_status ) ) : '<span aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'No KSeF status', 'nestero-integration-for-fakturownia' ) . '</span>';
        echo '</td>';

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- AdminDate::html() escapes.
        echo '<td class="column-date" data-colname="' . esc_attr__( 'Created', 'nestero-integration-for-fakturownia' ) . '">' . AdminDate::html( (string) ( $row['created_at'] ?? '' ) ) . '</td>';
        echo '</tr>';
    }

    /**
     * Gross amount in the document currency.
     *
     * @param array<string, mixed> $row
     */
    private function amount( array $row ): string
    {
        if ( ! isset( $row['total_gross'] ) || $row['total_gross'] === '' ) {
            return '<span aria-hidden="true">—</span>';
        }

        $currency = sanitize_text_field( (string) ( $row['currency'] ?? '' ) );

        if ( function_exists( 'wc_price' ) ) {
            return (string) wc_price( (float) $row['total_gross'], $currency !== '' ? array( 'currency' => $currency ) : array() );
        }

        return esc_html( number_format_i18n( (float) $row['total_gross'], 2 ) . ' ' . $currency );
    }

    /**
     * Render action links for a single row.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $filters
     */
    private function renderRowActions( array $row, array $filters, int $page, bool $can_send ): string
    {
        $id        = (int) $row['id'];
        $order_id  = (int) $row['order_id'];
        $remote_id = isset( $row['remote_id'] ) ? (int) $row['remote_id'] : 0;
        $state     = sanitize_key( (string) ( $row['state'] ?? 'queued' ) );
        $pdf_token = sanitize_text_field( (string) ( $row['pdf_token'] ?? '' ) );
        $base      = Container::getInstance()->settings()->apiBaseUrl();
        $actions   = array();

        if ( in_array( $state, array( 'failed', 'needs_review' ), true ) && $remote_id === 0 ) {
            $actions['retry'] = '<a href="' . esc_url( $this->actionUrl( 'retry', $id, $filters, $page ) ) . '" class="nestero-fakt-js-busy">' . esc_html__( 'Retry issuing', 'nestero-integration-for-fakturownia' ) . '</a>';
        }

        if ( $remote_id > 0 && $base !== '' ) {
            if ( $pdf_token !== '' ) {
                $actions['pdf'] = '<a href="' . esc_url( $base . '/invoice/' . $pdf_token . '.pdf' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'PDF', 'nestero-integration-for-fakturownia' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'nestero-integration-for-fakturownia' ) . '</span></a>';
            }

            if ( $can_send && in_array( $state, array( 'created', 'sent', 'paid' ), true ) ) {
                $actions['send'] = '<a href="' . esc_url( $this->actionUrl( 'send', $id, $filters, $page ) ) . '" class="nestero-fakt-js-busy">' . esc_html__( 'Send to customer', 'nestero-integration-for-fakturownia' ) . '</a>';
            }

            $actions['fakturownia'] = '<a href="' . esc_url( $base . '/invoices/' . $remote_id ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open in Fakturownia', 'nestero-integration-for-fakturownia' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'nestero-integration-for-fakturownia' ) . '</span></a>';
        }

        $actions['logs'] = '<a href="' . esc_url( admin_url( 'admin.php?page=nestero-fakturownia-logs&order_id=' . $order_id ) ) . '">' . esc_html__( 'Logs', 'nestero-integration-for-fakturownia' ) . '</a>';

        /**
         * Akcje przy pojedynczym dokumencie na liście.
         *
         * Każdy element to gotowy, już zabezpieczony HTML — filtr jest doklejany
         * do wiersza bez dalszego escapowania.
         *
         * @param array<int|string, string> $actions Gotowe znaczniki akcji.
         * @param array<string, mixed>      $row     Wiersz dokumentu.
         */
        $actions = (array) apply_filters( 'nestero_fakt_documents_row_actions', $actions, $row );

        $spans = array();

        foreach ( $actions as $key => $html ) {
            $spans[] = '<span class="' . esc_attr( is_string( $key ) ? $key : 'action' ) . '">' . $html . '</span>';
        }

        return implode( ' | ', $spans );
    }

    /**
     * Nonce'd URL of a row action, carrying the current view.
     *
     * @param array<string, mixed> $filters
     */
    private function actionUrl( string $action, int $id, array $filters, int $page ): string
    {
        return wp_nonce_url(
            add_query_arg(
                array(
                    'action' => $action,
                    'id'     => $id,
                ),
                $this->listUrl( $filters, $page )
            ),
            Nonce::ACTION_ORDER_ACTION . '_' . $action . '_' . $id,
            Nonce::FIELD_ORDER_ACTION
        );
    }

    /**
     * WordPress-style pagination built from the filters, never from the current URL.
     *
     * @param array<string, mixed> $filters
     */
    private function renderPagination( array $filters, int $total, int $page, int $total_pages, string $which ): void
    {
        echo '<div class="tablenav ' . esc_attr( $which ) . '">';
        echo '<div class="tablenav-pages' . ( $total_pages <= 1 ? ' one-page' : '' ) . '">';
        echo '<span class="displaying-num">' . esc_html(
            sprintf(
                /* translators: %s = number of documents */
                _n( '%s document', '%s documents', $total, 'nestero-integration-for-fakturownia' ),
                number_format_i18n( $total )
            )
        ) . '</span>';

        if ( $total_pages > 1 ) {
            echo '<span class="pagination-links">';

            if ( $page > 1 ) {
                echo '<a class="prev-page button" href="' . esc_url( $this->listUrl( $filters, $page - 1 ) ) . '"><span class="screen-reader-text">' . esc_html__( 'Previous page', 'nestero-integration-for-fakturownia' ) . '</span><span aria-hidden="true">‹</span></a> ';
            } else {
                echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">‹</span> ';
            }

            echo '<span class="paging-input">' . esc_html(
                sprintf(
                    /* translators: 1: current page, 2: total pages */
                    __( '%1$s of %2$s', 'nestero-integration-for-fakturownia' ),
                    number_format_i18n( $page ),
                    number_format_i18n( $total_pages )
                )
            ) . '</span> ';

            if ( $page < $total_pages ) {
                echo '<a class="next-page button" href="' . esc_url( $this->listUrl( $filters, $page + 1 ) ) . '"><span class="screen-reader-text">' . esc_html__( 'Next page', 'nestero-integration-for-fakturownia' ) . '</span><span aria-hidden="true">›</span></a>';
            } else {
                echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">›</span>';
            }

            echo '</span>';
        }

        echo '</div>';
        echo '<br class="clear" />';
        echo '</div>';
    }

    /**
     * Queue the action and describe the outcome.
     *
     * @return array{0: string, 1: string} Typ komunikatu i jego treść.
     */
    private function runAction( string $action, int $id ): array
    {
        $repository = Container::getInstance()->invoiceRepository();
        $record     = $repository->findById( $id );

        if ( $record === null ) {
            return array( 'error', __( 'The document was not found. It may have been unlinked in the meantime.', 'nestero-integration-for-fakturownia' ) );
        }

        try {
            if ( $action === 'retry' ) {
                // Jak w metaboksie: dokument, który już jest w Fakturowni, nie wraca
                // do kolejki. Korekta czy proforma wystawiłaby się drugi raz.
                if ( ! empty( $record['remote_id'] ) ) {
                    return array( 'error', __( 'This document already exists in Fakturownia. Cancel it or remove the link to issue a new one.', 'nestero-integration-for-fakturownia' ) );
                }

                // Ponowić można tylko to, co stoi: błąd albo dokument do sprawdzenia.
                // Stary link kliknięty w trakcie wystawiania zakładał drugie zadanie.
                if ( ! in_array( (string) $record['state'], array( 'failed', 'needs_review' ), true ) ) {
                    return array( 'error', __( 'This document is already being issued. Refresh the page in a minute or two.', 'nestero-integration-for-fakturownia' ) );
                }

                $repository->update(
                    $id,
                    array(
                        'state'              => 'queued',
                        'last_error_code'    => null,
                        'last_error_message' => null,
                    )
                );

                // Jedno zadanie dla każdego rodzaju dokumentu: worker przyjmuje
                // (zamówienie, rodzaj, zwrot, wymuszenie), a payload buduje ten,
                // kto dany rodzaj wprowadził.
                ( new ActionSchedulerQueue() )->schedule(
                    'nestero_fakt_create_invoice',
                    array( (int) $record['order_id'], (string) $record['document_kind'], (int) $record['refund_id'], true )
                );

                return array( 'success', __( 'Queued again. The document will be issued within a few minutes.', 'nestero-integration-for-fakturownia' ) );
            }

            if ( empty( $record['remote_id'] ) ) {
                return array( 'error', __( 'The document has not been issued in Fakturownia yet.', 'nestero-integration-for-fakturownia' ) );
            }

            if ( ! EmailDelivery::canSend( Container::getInstance()->settings()->emailChannel() ) ) {
                return array( 'error', __( 'Invoice e-mails are switched off in the settings, so nothing was sent.', 'nestero-integration-for-fakturownia' ) );
            }

            if ( ! EmailThrottle::acquire( $id ) ) {
                return array( 'error', __( 'This document was sent less than a minute ago. Wait a moment before sending it again.', 'nestero-integration-for-fakturownia' ) );
            }

            ( new ActionSchedulerQueue() )->schedule( 'nestero_fakt_send_email', array( $id ) );

            return array( 'success', __( 'The e-mail to the customer will be sent within a few minutes.', 'nestero-integration-for-fakturownia' ) );
        } catch ( Exception $e ) {
            return array( 'error', $e->getMessage() );
        }
    }

    /**
     * Filters from the query string, sanitized.
     *
     * @return array<string, mixed>
     */
    private function filters(): array
    {
        $filters = array();

        foreach ( self::FILTERS as $key => $type ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filtry widoku, bez akcji.
            $raw = isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';

            if ( $raw === '' ) {
                continue;
            }

            if ( $type === 'int' ) {
                if ( (int) $raw > 0 ) {
                    $filters[ $key ] = (int) $raw;
                }

                continue;
            }

            $filters[ $key ] = $raw;
        }

        return $filters;
    }

    /**
     * Current page number.
     */
    private function page(): int
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- numer strony, bez akcji.
        return isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
    }

    /**
     * List URL for the given filters and page.
     *
     * @param array<string, mixed> $filters
     */
    private function listUrl( array $filters, int $page = 1 ): string
    {
        $args = array_merge( array( 'page' => self::PAGE ), $filters );

        if ( $page > 1 ) {
            $args['paged'] = $page;
        }

        return add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $args ) ), admin_url( 'admin.php' ) );
    }
}

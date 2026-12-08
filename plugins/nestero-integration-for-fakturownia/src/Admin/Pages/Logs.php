<?php

/**
 * Logs and diagnostics admin page.
 *
 * @package Nestero\Fakturownia\Admin\Pages
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Admin\Pages;

use Nestero\Fakturownia\Admin\AdminDate;
use Nestero\Fakturownia\Admin\DocumentLabels;
use Nestero\Fakturownia\Admin\LogsCsv;
use Nestero\Fakturownia\Admin\OperationLabels;
use Nestero\Fakturownia\Container;
use Nestero\Fakturownia\Infrastructure\Logging\Redactor;
use Nestero\Fakturownia\Integrations\WooCommerce\OrderFields;
use Nestero\Fakturownia\Security\Capabilities;

/**
 * Renders paginated logs and a diagnostic report.
 */
final class Logs
{
    private const PAGE     = 'nestero-fakturownia-logs';
    private const PER_PAGE = 20;

    /**
     * Filters read from the query string, with their type.
     */
    private const FILTERS = array(
        'level'     => 'text',
        'operation' => 'text',
        'order_id'  => 'int',
        'date_from' => 'text',
        'date_to'   => 'text',
    );

    /**
     * Stream the CSV export before any output, when it was asked for.
     */
    public function handleRequest(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce sprawdzany niżej.
        if ( ! isset( $_GET['nestero_fakt_export'] ) ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- to jest właśnie sprawdzenie nonce'a.
        $nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

        if ( ! wp_verify_nonce( $nonce, 'nestero_fakt_export_logs' ) ) {
            wp_die( esc_html__( 'The link has expired. Go back to the logs and try again.', 'nestero-integration-for-fakturownia' ) );
        }

        if ( ! Capabilities::canViewLogs() ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'nestero-integration-for-fakturownia' ) );
        }

        LogsCsv::send( $this->filters() );
    }

    /**
     * Render the logs page.
     */
    public function render(): void
    {
        if ( ! Capabilities::canViewLogs() ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'nestero-integration-for-fakturownia' ) );
        }

        $filters     = $this->filters();
        $logger      = Container::getInstance()->logger();
        $total       = $logger->countFiltered( $filters );
        $total_pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
        $page        = min( $this->page(), $total_pages );
        $items       = $total > 0 ? $logger->findFiltered( $filters, 'created_at', 'DESC', self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE ) : array();

        echo '<div class="wrap nestero-fakt nestero-fakt-logs">';
        echo '<h1>' . esc_html( get_admin_page_title() ) . '</h1>';
        echo '<hr class="wp-header-end" />';
        echo '<p class="nestero-fakt-lede">' . esc_html__( 'Everything the plugin did and why, newest first. Start here when an invoice did not appear.', 'nestero-integration-for-fakturownia' ) . '</p>';

        $this->renderToolbar( $filters, $logger->findOperations() );
        $this->renderTable( $items, $filters, $total, $page, $total_pages );
        $this->renderDiagnosticReport();

        echo '</div>';
    }

    /**
     * Render the filter toolbar, every field with a visible label.
     *
     * @param array<string, mixed> $filters
     * @param array<int, string>   $operations
     */
    private function renderToolbar( array $filters, array $operations ): void
    {
        echo '<form method="get" class="nestero-fakt-card nestero-fakt-toolbar">';
        echo '<input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '" />';

        echo '<p class="nestero-fakt-field"><label for="nestero-fakt-log-level">' . esc_html__( 'Level', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '<select id="nestero-fakt-log-level" name="level">';
        echo '<option value="">' . esc_html__( 'Any', 'nestero-integration-for-fakturownia' ) . '</option>';

        foreach ( DocumentLabels::levels() as $key => $label ) {
            echo '<option value="' . esc_attr( $key ) . '" ' . selected( (string) ( $filters['level'] ?? '' ), $key, false ) . '>' . esc_html( $label ) . '</option>';
        }

        echo '</select></p>';

        echo '<p class="nestero-fakt-field"><label for="nestero-fakt-log-operation">' . esc_html__( 'Event', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '<select id="nestero-fakt-log-operation" name="operation">';
        echo '<option value="">' . esc_html__( 'Any', 'nestero-integration-for-fakturownia' ) . '</option>';

        foreach ( $operations as $operation ) {
            echo '<option value="' . esc_attr( $operation ) . '" ' . selected( (string) ( $filters['operation'] ?? '' ), $operation, false ) . '>' . esc_html( OperationLabels::label( $operation ) ) . '</option>';
        }

        echo '</select></p>';

        echo '<p class="nestero-fakt-field"><label for="nestero-fakt-log-order">' . esc_html__( 'Order ID', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '<input type="number" min="1" id="nestero-fakt-log-order" name="order_id" value="' . esc_attr( (string) ( $filters['order_id'] ?? '' ) ) . '" /></p>';

        echo '<p class="nestero-fakt-field"><label for="nestero-fakt-log-from">' . esc_html__( 'From', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '<input type="date" id="nestero-fakt-log-from" name="date_from" value="' . esc_attr( (string) ( $filters['date_from'] ?? '' ) ) . '" /></p>';

        echo '<p class="nestero-fakt-field"><label for="nestero-fakt-log-to">' . esc_html__( 'To', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '<input type="date" id="nestero-fakt-log-to" name="date_to" value="' . esc_attr( (string) ( $filters['date_to'] ?? '' ) ) . '" /></p>';

        echo '<p class="nestero-fakt-filter-actions">';
        echo '<button type="submit" class="button">' . esc_html__( 'Apply filters', 'nestero-integration-for-fakturownia' ) . '</button> ';

        if ( count( $filters ) > 0 ) {
            echo '<a href="' . esc_url( $this->listUrl( array() ) ) . '">' . esc_html__( 'Clear all filters', 'nestero-integration-for-fakturownia' ) . '</a>';
        }

        echo '</p>';
        echo '</form>';
    }

    /**
     * Render the logs table.
     *
     * @param array<int, array<string, mixed>> $items
     * @param array<string, mixed>             $filters
     */
    private function renderTable( array $items, array $filters, int $total, int $page, int $total_pages ): void
    {
        if ( count( $items ) === 0 ) {
            echo '<div class="nestero-fakt-card nestero-fakt-empty">';

            if ( count( $filters ) > 0 ) {
                echo '<h2>' . esc_html__( 'Nothing matches these filters', 'nestero-integration-for-fakturownia' ) . '</h2>';
                echo '<p>' . esc_html__( 'Try a wider date range or another event. Entries older than the retention period set in the settings are removed automatically.', 'nestero-integration-for-fakturownia' ) . '</p>';
                echo '<p><a href="' . esc_url( $this->listUrl( array() ) ) . '" class="button">' . esc_html__( 'Clear all filters', 'nestero-integration-for-fakturownia' ) . '</a></p>';
            } else {
                echo '<h2>' . esc_html__( 'No log entries yet', 'nestero-integration-for-fakturownia' ) . '</h2>';
                echo '<p>' . esc_html__( 'Entries appear once the plugin issues, sends or skips a document.', 'nestero-integration-for-fakturownia' ) . '</p>';
            }

            echo '</div>';

            return;
        }

        $this->renderPagination( $filters, $total, $page, $total_pages, 'top' );

        echo '<table class="wp-list-table widefat fixed striped nestero-fakt-logs-table">';
        echo '<caption class="screen-reader-text">' . esc_html__( 'Log entries, newest first', 'nestero-integration-for-fakturownia' ) . '</caption>';
        echo '<thead><tr>';
        echo '<th scope="col" class="column-primary">' . esc_html__( 'Event', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<th scope="col" class="column-level">' . esc_html__( 'Level', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<th scope="col" class="column-order">' . esc_html__( 'Order', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<th scope="col" class="column-date">' . esc_html__( 'Date', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '</tr></thead>';
        echo '<tbody>';

        foreach ( $items as $row ) {
            $this->renderRow( $row );
        }

        echo '</tbody></table>';

        $this->renderPagination( $filters, $total, $page, $total_pages, 'bottom' );
    }

    /**
     * Render a single log row.
     *
     * @param array<string, mixed> $row
     */
    private function renderRow( array $row ): void
    {
        $id        = (int) $row['id'];
        $order_id  = isset( $row['order_id'] ) ? (int) $row['order_id'] : 0;
        $level     = sanitize_key( (string) ( $row['level'] ?? 'info' ) );
        $operation = OperationLabels::describe( $row );
        $message   = sanitize_text_field( (string) ( $row['message'] ?? '' ) );
        $decoded   = json_decode( isset( $row['context'] ) ? (string) $row['context'] : '', true );
        $context   = is_array( $decoded ) && count( $decoded ) > 0 ? (string) wp_json_encode( $decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : '';

        echo '<tr>';
        echo '<td class="column-primary">';
        echo '<strong>' . esc_html( $operation !== '' ? $operation : __( '(unnamed)', 'nestero-integration-for-fakturownia' ) ) . '</strong>';

        if ( $message !== '' ) {
            echo '<span class="nestero-fakt-log-message">' . esc_html( $message ) . '</span>';
        }

        if ( $context !== '' ) {
            echo '<button type="button" class="button-link nestero-fakt-toggle-context" aria-expanded="false" aria-controls="nestero-fakt-context-' . esc_attr( (string) $id ) . '">' . esc_html__( 'Details', 'nestero-integration-for-fakturownia' ) . '</button>';
            echo '<pre id="nestero-fakt-context-' . esc_attr( (string) $id ) . '" class="nestero-fakt-context" hidden>' . esc_html( $context ) . '</pre>';
        }

        echo '<button type="button" class="toggle-row"><span class="screen-reader-text">' . esc_html__( 'Show more details', 'nestero-integration-for-fakturownia' ) . '</span></button>';
        echo '</td>';

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge() escapes.
        echo '<td class="column-level" data-colname="' . esc_attr__( 'Level', 'nestero-integration-for-fakturownia' ) . '">' . DocumentLabels::badge( DocumentLabels::level( $level ), DocumentLabels::levelTone( $level ) ) . '</td>';

        echo '<td class="column-order" data-colname="' . esc_attr__( 'Order', 'nestero-integration-for-fakturownia' ) . '">';
        echo $order_id > 0 ? '<a href="' . esc_url( OrderFields::editUrl( $order_id ) ) . '">#' . esc_html( (string) $order_id ) . '</a>' : '<span aria-hidden="true">—</span>';
        echo '</td>';

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- AdminDate::html() escapes.
        echo '<td class="column-date" data-colname="' . esc_attr__( 'Date', 'nestero-integration-for-fakturownia' ) . '">' . AdminDate::html( (string) ( $row['created_at'] ?? '' ) ) . '</td>';
        echo '</tr>';
    }

    /**
     * WordPress-style pagination built from the filters.
     *
     * @param array<string, mixed> $filters
     */
    private function renderPagination( array $filters, int $total, int $page, int $total_pages, string $which ): void
    {
        echo '<div class="tablenav ' . esc_attr( $which ) . '">';

        if ( $which === 'top' ) {
            // Eksport bierze te same filtry co tabela — „to, co widzę" i „to,
            // co pobieram" się nie rozjeżdżają.
            $export_url = wp_nonce_url( add_query_arg( 'nestero_fakt_export', '1', $this->listUrl( $filters ) ), 'nestero_fakt_export_logs' );

            echo '<div class="alignleft actions">';
            echo '<a href="' . esc_url( $export_url ) . '" class="button">' . esc_html__( 'Export to CSV', 'nestero-integration-for-fakturownia' ) . '</a>';
            echo '</div>';
        }

        echo '<div class="tablenav-pages' . ( $total_pages <= 1 ? ' one-page' : '' ) . '">';
        echo '<span class="displaying-num">' . esc_html(
            sprintf(
                /* translators: %s = number of log entries */
                _n( '%s entry', '%s entries', $total, 'nestero-integration-for-fakturownia' ),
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
     * Render the diagnostic report, collapsed — it is for support, not for daily use.
     */
    private function renderDiagnosticReport(): void
    {
        $settings = Container::getInstance()->settings()->all();

        // Token nie leży w ustawieniach (osobna, szyfrowana opcja), ale starsze
        // instalacje mogły zostawić tu pusty klucz — nie ma powodu go pokazywać.
        unset( $settings['connection']['token'] );

        // Raport ma trafić do supportu, więc nie niesie kontekstu żądań: przy
        // szczegółowych logach to komplet danych rozliczeniowych klientów.
        $errors = array();

        foreach ( Container::getInstance()->logger()->findRecent( 10, 'error' ) as $row ) {
            $errors[] = array(
                'created_at' => $row['created_at'] ?? null,
                'operation'  => $row['operation'] ?? null,
                'order_id'   => $row['order_id'] ?? null,
                'http_code'  => $row['http_code'] ?? null,
                'error_code' => $row['error_code'] ?? null,
                'message'    => Redactor::scrubText( (string) ( $row['message'] ?? '' ) ),
            );
        }

        $report = array(
            'plugin_version' => NESTERO_FAKT_VERSION,
            'wordpress'      => get_bloginfo( 'version' ),
            'woocommerce'    => defined( 'WC_VERSION' ) ? WC_VERSION : 'n/a',
            'php'            => PHP_VERSION,
            'url'            => home_url(),
            'settings'       => $settings,
            'recent_errors'  => $errors,
        );

        $json = wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );

        echo '<details class="nestero-fakt-card nestero-fakt-disclosure nestero-fakt-diagnostics">';
        echo '<summary>' . esc_html__( 'Diagnostic report for support', 'nestero-integration-for-fakturownia' ) . '</summary>';
        echo '<p>' . esc_html__( 'Copy it into your support request. It holds versions, settings and the last ten errors — no API token, no passwords and no customer data.', 'nestero-integration-for-fakturownia' ) . '</p>';
        echo '<label class="screen-reader-text" for="nestero-fakt-diagnostic-report">' . esc_html__( 'Diagnostic report', 'nestero-integration-for-fakturownia' ) . '</label>';
        echo '<textarea id="nestero-fakt-diagnostic-report" class="large-text code" rows="10" readonly>' . esc_textarea( (string) $json ) . '</textarea>';
        echo '<p><button type="button" class="button" id="nestero-fakt-copy-report">' . esc_html__( 'Copy the report', 'nestero-integration-for-fakturownia' ) . '</button> ';
        echo '<span id="nestero-fakt-copy-status" class="nestero-fakt-muted" role="status" aria-live="polite"></span></p>';
        echo '</details>';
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

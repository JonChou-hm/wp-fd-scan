<?php

/**
 * Synchronisation centre: what did not go through and what to do about it.
 *
 * @package Nestero\Fakturownia\Admin\Pages
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Admin\Pages;

use Nestero\Fakturownia\Admin\AdminDate;
use Nestero\Fakturownia\Admin\DocumentLabels;
use Nestero\Fakturownia\Admin\FlashNotice;
use Nestero\Fakturownia\Admin\OperationLabels;
use Nestero\Fakturownia\Application\CreateInvoiceForOrder;
use Nestero\Fakturownia\Application\DailyDigest;
use Nestero\Fakturownia\Container;
use Nestero\Fakturownia\Infrastructure\Queue\ActionSchedulerQueue;
use Nestero\Fakturownia\Integrations\WooCommerce\OrderFields;
use Nestero\Fakturownia\Integrations\WooCommerce\OrderStatusHelper;
use Nestero\Fakturownia\Security\Capabilities;
use WC_Order;

/**
 * One screen for every invoicing problem, including the silent ones.
 *
 * Pulpit pokazywał błędy wystawienia, ale nie to, co się nie wydarzyło:
 * opłacone zamówienie bez żadnego dokumentu i bez błędu, faktura, która po
 * edycji zamówienia przestała mu odpowiadać, zadanie, które utknęło. To są
 * rzeczy, które księgowa znajduje przy zamknięciu miesiąca — tu widać je od razu.
 */
final class Sync
{
    public const PAGE = 'nestero-fakturownia-sync';

    private const NONCE    = 'nestero_fakt_sync';
    private const PER_PAGE = 50;
    private const DAYS     = 30;

    /**
     * Run a bulk action posted from the screen.
     */
    public function handleRequest(): void
    {
        if ( ! Capabilities::canManageInvoices() ) {
            return;
        }

        if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) !== 'POST' ) {
            return;
        }

        if ( ! isset( $_POST['_nf_sync_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_nf_sync_nonce'] ) ), self::NONCE ) ) {
            wp_die( esc_html__( 'The security check failed.', 'nestero-integration-for-fakturownia' ) );
        }

        $action = isset( $_POST['nf_sync_action'] ) ? sanitize_key( wp_unslash( $_POST['nf_sync_action'] ) ) : '';
        $ids    = isset( $_POST['nf_ids'] ) && is_array( $_POST['nf_ids'] ) ? array_values( array_filter( array_map( 'absint', wp_unslash( $_POST['nf_ids'] ) ) ) ) : array();
        $view   = isset( $_POST['view'] ) ? sanitize_key( wp_unslash( $_POST['view'] ) ) : 'missing';
        $done   = 0;

        if ( $action === 'issue' ) {
            foreach ( array_slice( $ids, 0, self::PER_PAGE ) as $order_id ) {
                if ( wc_get_order( $order_id ) instanceof WC_Order ) {
                    Container::getInstance()->createInvoiceForOrder()->enqueue( $order_id, true );
                    ++$done;
                }
            }
        }

        if ( $action === 'retry' ) {
            $repository = Container::getInstance()->invoiceRepository();
            $queue      = new ActionSchedulerQueue();

            foreach ( array_slice( $ids, 0, self::PER_PAGE ) as $record_id ) {
                $record = $repository->findById( $record_id );

                // Tylko to, co stoi: błąd albo zadanie, które zgubiło kolejkę.
                if ( $record === null || ! empty( $record['remote_id'] ) || ! in_array( (string) $record['state'], array( 'failed', 'queued', 'creating' ), true ) ) {
                    continue;
                }

                $repository->update(
                    $record_id,
                    array(
                        'state'              => 'queued',
                        'last_error_code'    => null,
                        'last_error_message' => null,
                    )
                );

                $queue->schedule( 'nestero_fakt_create_invoice', array( (int) $record['order_id'], (string) $record['document_kind'], (int) $record['refund_id'], true ) );
                ++$done;
            }
        }

        $message = sprintf(
            /* translators: %d = number of queued documents */
            _n( '%d document queued. Results show up here within a few minutes.', '%d documents queued. Results show up here within a few minutes.', $done, 'nestero-integration-for-fakturownia' ),
            $done
        );

        wp_safe_redirect(
            add_query_arg(
                array_merge(
                    array(
                        'page' => self::PAGE,
                        'view' => $view,
                    ),
                    FlashNotice::queryArgs( $done > 0 ? 'success' : 'error', $done > 0 ? $message : __( 'Nothing was selected that could be queued.', 'nestero-integration-for-fakturownia' ) )
                ),
                admin_url( 'admin.php' )
            )
        );
        exit;
    }

    /**
     * Render the screen.
     */
    public function render(): void
    {
        if ( ! Capabilities::canManageInvoices() ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'nestero-integration-for-fakturownia' ) );
        }

        $counts = ( new DailyDigest() )->counts();
        $labels = DailyDigest::labels();
        $view   = $this->view( $counts );

        echo '<div class="wrap nestero-fakt nestero-fakt-sync">';
        echo '<h1>' . esc_html( get_admin_page_title() ) . '</h1>';
        echo '<hr class="wp-header-end" />';
        echo '<p class="nestero-fakt-lede">' . esc_html__( 'Orders and documents that did not go through, including the ones that failed silently. Nothing here needs attention when every number is zero.', 'nestero-integration-for-fakturownia' ) . '</p>';

        echo '<ul class="subsubsub">';
        $links = array();

        foreach ( $labels as $key => $label ) {
            $url     = add_query_arg(
                array(
                    'page' => self::PAGE,
                    'view' => $key,
                ),
                admin_url( 'admin.php' )
            );
            $links[] = '<li><a href="' . esc_url( $url ) . '"' . ( $key === $view ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . ' <span class="count">(' . (int) $counts[ $key ] . ')</span></a>';
        }

        echo implode( ' |</li>', $links ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- elementy zbudowane i escapowane wyżej.
        echo '</ul><br class="clear" />';

        if ( $view === 'missing' ) {
            $this->renderMissing();
        } else {
            $this->renderRecords( $view );
        }

        echo '</div>';
    }

    /**
     * Paid orders without any sales document.
     */
    private function renderMissing(): void
    {
        $container = Container::getInstance();
        $settings  = $container->settings();
        $page      = $this->page();
        $statuses  = array_values( array_filter( $settings->triggerStatuses(), array( OrderStatusHelper::class, 'isInvoiceable' ) ) );

        if ( ! $settings->isAutomationEnabled() || $settings->automationMode() === 'manual' ) {
            echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Automatic invoicing is off, so orders without documents are expected. Issue them from the order screen.', 'nestero-integration-for-fakturownia' ) . '</p></div>';

            return;
        }

        $found = $container->invoiceRepository()->findOrdersWithoutDocument( $statuses, CreateInvoiceForOrder::salesKinds(), self::DAYS, self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE );

        echo '<p>' . esc_html(
            sprintf(
                /* translators: %d = number of days */
                __( 'Orders from the last %d days in an invoicing status, worth more than zero, with no document at all. Some of them were skipped on purpose (manual mode, business/private rule, no request) — the last column says why.', 'nestero-integration-for-fakturownia' ),
                self::DAYS
            )
        ) . '</p>';

        if ( count( $found['ids'] ) === 0 ) {
            echo '<div class="nestero-fakt-card nestero-fakt-empty"><p>' . esc_html__( 'Every paid order has its document.', 'nestero-integration-for-fakturownia' ) . '</p></div>';

            return;
        }

        $reasons = $container->logger()->lastSkipReasons( $found['ids'] );

        $this->openForm( 'missing' );
        echo '<table class="wp-list-table widefat fixed striped">';
        echo '<thead><tr><td class="manage-column check-column"><input type="checkbox" data-nf-check-all /></td>';
        echo '<th scope="col">' . esc_html__( 'Order', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<th scope="col">' . esc_html__( 'Status', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<th scope="col" class="num">' . esc_html__( 'Amount', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<th scope="col">' . esc_html__( 'Created', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<th scope="col">' . esc_html__( 'Why there is no document', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '</tr></thead><tbody>';

        foreach ( $found['ids'] as $order_id ) {
            $order = wc_get_order( $order_id );

            if ( ! $order instanceof WC_Order ) {
                continue;
            }

            $reason  = $reasons[ $order_id ] ?? '';
            $created = $order->get_date_created();

            echo '<tr>';
            echo '<th scope="row" class="check-column"><input type="checkbox" name="nf_ids[]" value="' . esc_attr( (string) $order_id ) . '" /></th>';
            echo '<td><a href="' . esc_url( OrderFields::editUrl( $order_id ) ) . '">#' . esc_html( (string) $order->get_order_number() ) . '</a></td>';
            echo '<td>' . esc_html( wc_get_order_status_name( $order->get_status() ) ) . '</td>';
            echo '<td class="num">' . wp_kses_post( wc_price( (float) $order->get_total(), array( 'currency' => $order->get_currency() ) ) ) . '</td>';
            echo '<td>' . ( $created ? esc_html( $created->date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ) : '–' ) . '</td>';
            echo '<td>' . esc_html( $reason !== '' ? OperationLabels::skipReason( $reason ) : __( 'No trace at all — the order never reached the plugin.', 'nestero-integration-for-fakturownia' ) ) . '</td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
        $this->closeForm( 'issue', __( 'Issue invoices for the selected orders', 'nestero-integration-for-fakturownia' ), (int) $found['total'] );
    }

    /**
     * Document records of one attention group.
     */
    private function renderRecords( string $view ): void
    {
        $repository = Container::getInstance()->invoiceRepository();
        $page       = $this->page();
        $rows       = $repository->findForAttention( $view, self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE );
        $total      = $repository->countForAttention( $view );
        $retryable  = in_array( $view, array( 'failed', 'stuck' ), true );

        if ( count( $rows ) === 0 ) {
            echo '<div class="nestero-fakt-card nestero-fakt-empty"><p>' . esc_html__( 'Nothing here.', 'nestero-integration-for-fakturownia' ) . '</p></div>';

            return;
        }

        if ( $retryable ) {
            $this->openForm( $view );
        }

        echo '<table class="wp-list-table widefat fixed striped">';
        echo '<thead><tr>';

        if ( $retryable ) {
            echo '<td class="manage-column check-column"><input type="checkbox" data-nf-check-all /></td>';
        }

        echo '<th scope="col">' . esc_html__( 'Order', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<th scope="col">' . esc_html__( 'Document', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<th scope="col">' . esc_html__( 'Status', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<th scope="col">' . esc_html__( 'What happened', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '<th scope="col">' . esc_html__( 'Updated', 'nestero-integration-for-fakturownia' ) . '</th>';
        echo '</tr></thead><tbody>';

        foreach ( $rows as $row ) {
            $order_id = (int) $row['order_id'];
            $message  = (string) ( $row['review_note'] ?? '' ) !== '' && $view === 'flagged' ? (string) $row['review_note'] : (string) ( $row['last_error_message'] ?? '' );
            $code     = (string) ( $row['last_error_code'] ?? '' );

            if ( $view === 'ksef' ) {
                $message = DocumentLabels::ksef( (string) ( $row['gov_status'] ?? '' ) );
            }

            echo '<tr>';

            if ( $retryable ) {
                echo '<th scope="row" class="check-column"><input type="checkbox" name="nf_ids[]" value="' . esc_attr( (string) $row['id'] ) . '" /></th>';
            }

            echo '<td><a href="' . esc_url( OrderFields::editUrl( $order_id ) ) . '">#' . esc_html( (string) $order_id ) . '</a></td>';
            echo '<td>' . esc_html( DocumentLabels::kind( (string) $row['document_kind'] ) ) . ( ! empty( $row['document_number'] ) ? ' ' . esc_html( (string) $row['document_number'] ) : '' ) . '</td>';
            echo '<td>' . DocumentLabels::stateBadge( (string) $row['state'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- stateBadge() escapes.
            echo '<td>' . ( $code !== '' && $view !== 'flagged' ? '<strong>' . esc_html( DocumentLabels::errorCode( $code ) ) . '</strong><br />' : '' ) . esc_html( $message ) . '</td>';
            echo '<td>' . AdminDate::html( (string) $row['updated_at'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- AdminDate::html() escapes.
            echo '</tr>';
        }

        echo '</tbody></table>';

        if ( $retryable ) {
            $this->closeForm( 'retry', __( 'Retry the selected documents', 'nestero-integration-for-fakturownia' ), $total );
        } else {
            $this->renderPager( $total );
        }
    }

    /**
     * Open the bulk form of a view.
     */
    private function openForm( string $view ): void
    {
        echo '<form method="post" action="' . esc_url( add_query_arg( 'page', self::PAGE, admin_url( 'admin.php' ) ) ) . '">';
        wp_nonce_field( self::NONCE, '_nf_sync_nonce' );
        echo '<input type="hidden" name="view" value="' . esc_attr( $view ) . '" />';
    }

    /**
     * Submit button and pagination closing a bulk form.
     */
    private function closeForm( string $action, string $label, int $total ): void
    {
        echo '<p><button type="submit" name="nf_sync_action" value="' . esc_attr( $action ) . '" class="button button-primary">' . esc_html( $label ) . '</button></p>';
        echo '</form>';
        $this->renderPager( $total );
    }

    /**
     * Previous / next links.
     */
    private function renderPager( int $total ): void
    {
        $page  = $this->page();
        $pages = (int) ceil( $total / self::PER_PAGE );

        if ( $pages <= 1 ) {
            return;
        }

        echo '<p class="nestero-fakt-pager">';

        if ( $page > 1 ) {
            echo '<a class="button" href="' . esc_url( add_query_arg( 'paged', $page - 1 ) ) . '">' . esc_html__( 'Previous', 'nestero-integration-for-fakturownia' ) . '</a> ';
        }

        /* translators: 1: current page, 2: number of pages */
        echo esc_html( sprintf( __( 'Page %1$d of %2$d', 'nestero-integration-for-fakturownia' ), $page, $pages ) );

        if ( $page < $pages ) {
            echo ' <a class="button" href="' . esc_url( add_query_arg( 'paged', $page + 1 ) ) . '">' . esc_html__( 'Next', 'nestero-integration-for-fakturownia' ) . '</a>';
        }

        echo '</p>';
    }

    /**
     * Current view: the requested one, or the first that has anything in it.
     *
     * @param array<string, int> $counts
     */
    private function view( array $counts ): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- wybór widoku, nic nie zmienia.
        $requested = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';

        if ( isset( $counts[ $requested ] ) ) {
            return $requested;
        }

        foreach ( $counts as $key => $count ) {
            if ( $count > 0 ) {
                return $key;
            }
        }

        return 'missing';
    }

    /**
     * Current page number.
     */
    private function page(): int
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- paginacja.
        return isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
    }
}

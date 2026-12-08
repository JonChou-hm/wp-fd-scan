<?php

/**
 * Dashboard admin page.
 *
 * @package Nestero\Fakturownia\Admin\Pages
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Admin\Pages;

use Nestero\Fakturownia\Admin\AdminDate;
use Nestero\Fakturownia\Admin\DocumentLabels;
use Nestero\Fakturownia\Admin\EmailDelivery;
use Nestero\Fakturownia\Admin\Menu;
use Nestero\Fakturownia\Admin\OperationLabels;
use Nestero\Fakturownia\Admin\Upsell;
use Nestero\Fakturownia\Application\ConnectionStatus;
use Nestero\Fakturownia\Container;
use Nestero\Fakturownia\Integrations\WooCommerce\OrderFields;
use Nestero\Fakturownia\Integrations\WooCommerce\OrderStatusHelper;
use Nestero\Fakturownia\Security\Capabilities;

/**
 * Renders the plugin dashboard.
 *
 * Układ odpowiada na trzy pytania, w tej kolejności:
 *   1. Czy integracja w ogóle działa? (pasek stanu)
 *   2. Czy coś czeka na moją reakcję? (jedna lista „wymaga uwagi")
 *   3. Ile tego przeszło i gdzie utknęło? (jedna karta z liczbami)
 *
 * Każdy problem pojawia się tu raz. Wcześniej ten sam błąd stał w globalnym
 * komunikacie, w karcie „wymaga uwagi", w legendzie i na liście ostatnich
 * błędów — a zachęta do Pro była pierwszym, co widział właściciel sklepu.
 */
final class Dashboard
{
    /**
     * Render the dashboard page.
     */
    public function render(): void
    {
        if ( ! Capabilities::canManageSettings() ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'nestero-integration-for-fakturownia' ) );
        }

        $data  = Container::getInstance()->dashboardData()->build();
        $total = (int) $data['total'];

        echo '<div class="wrap nestero-fakt nestero-fakt-dashboard">';
        echo '<h1>' . esc_html( get_admin_page_title() ) . '</h1>';
        echo '<hr class="wp-header-end" />';
        echo '<p class="nestero-fakt-lede">' . esc_html__( 'Whether invoicing works and what needs your attention.', 'nestero-integration-for-fakturownia' ) . '</p>';

        $this->renderSystemStrip( $data );

        if ( $total === 0 ) {
            $this->renderGettingStarted( $data );
            echo '</div>';
            return;
        }

        $this->renderAttention( $data );
        $this->renderDocumentsSummary( $data['volume'], $data['counts'], $total, (int) $data['pending_ksef'] );

        echo '<div class="nestero-fakt-two-columns">';
        $this->renderRecentFailed( $data['failed_recent'] );
        $this->renderRecentLogs( $data['logs_recent'] );
        echo '</div>';

        Upsell::renderCard( 'dashboard' );

        echo '</div>';
    }

    /* ---------------------------------------------------------------------
     * Pasek stanu systemu
     * ------------------------------------------------------------------ */

    /**
     * Render the three system health tiles.
     *
     * @param array<string, mixed> $data
     */
    private function renderSystemStrip( array $data ): void
    {
        echo '<div class="nestero-fakt-system" role="region" aria-label="' . esc_attr__( 'Integration status', 'nestero-integration-for-fakturownia' ) . '">';

        $this->renderConnectionTile( $data['connection'] );
        $this->renderQueueTile( $data['queue'], $data['last_ksef_sync'] );
        $this->renderAutomationTile( $data['automation'] );

        echo '</div>';
    }

    /**
     * Connection tile with an inline re-test button.
     *
     * @param array<string, mixed> $connection
     */
    private function renderConnectionTile( array $connection ): void
    {
        $ok      = (bool) $connection['ok'];
        $checked = isset( $connection['checked_at'] ) ? (int) $connection['checked_at'] : 0;
        $state   = isset( $connection['state'] ) ? (string) $connection['state'] : ( $ok ? ConnectionStatus::STATE_CONNECTED : ConnectionStatus::STATE_UNAVAILABLE );

        // Cztery stany, bo każdy znaczy co innego dla sklepu (FR-C-05):
        // działa / błędne dane / usługa niedostępna / brak konfiguracji.
        $presentation = array(
            ConnectionStatus::STATE_CONNECTED      => array( 'ok', __( 'Working', 'nestero-integration-for-fakturownia' ) ),
            ConnectionStatus::STATE_AUTH_ERROR     => array( 'error', __( 'Wrong API token', 'nestero-integration-for-fakturownia' ) ),
            ConnectionStatus::STATE_UNAVAILABLE    => array( 'warning', __( 'Fakturownia is not responding', 'nestero-integration-for-fakturownia' ) ),
            ConnectionStatus::STATE_NOT_CONFIGURED => array( 'neutral', __( 'Not connected yet', 'nestero-integration-for-fakturownia' ) ),
            ConnectionStatus::STATE_UNKNOWN        => array( 'neutral', __( 'Checking…', 'nestero-integration-for-fakturownia' ) ),
        );

        list( $tone, $headline ) = $presentation[ $state ] ?? $presentation[ ConnectionStatus::STATE_UNAVAILABLE ];

        $this->openTile( $tone, __( 'Connection to Fakturownia', 'nestero-integration-for-fakturownia' ) );

        echo '<p class="nestero-fakt-tile__headline">' . esc_html( $headline ) . '</p>';
        echo '<p class="nestero-fakt-tile__detail">' . esc_html( (string) $connection['message'] ) . '</p>';

        if ( $checked > 0 ) {
            echo '<p class="nestero-fakt-tile__meta">' . esc_html(
                sprintf(
                    /* translators: %s = human-readable time difference, e.g. "5 minut" */
                    __( 'Checked %s ago', 'nestero-integration-for-fakturownia' ),
                    human_time_diff( $checked, time() )
                )
            ) . '</p>';
        }

        echo '<div class="nestero-fakt-tile__actions">';

        if ( $state === ConnectionStatus::STATE_NOT_CONFIGURED ) {
            echo '<a href="' . esc_url( $this->setupUrl() ) . '" class="button button-primary">' . esc_html__( 'Connect Fakturownia', 'nestero-integration-for-fakturownia' ) . '</a>';
        } else {
            // Bez subdomeny i tokenu nie ma czego sprawdzać — przycisk jest tylko
            // przy skonfigurowanym połączeniu.
            echo '<button type="button" id="nestero-fakt-test-connection" class="button" data-rest-url="' . esc_url( rest_url( 'nestero-fakt/v1/connection/test' ) ) . '" data-rest-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '">' . esc_html__( 'Check now', 'nestero-integration-for-fakturownia' ) . '</button>';
            echo '<span class="spinner" aria-hidden="true"></span>';

            if ( ! $ok && $state !== ConnectionStatus::STATE_UNKNOWN ) {
                echo '<a href="' . esc_url( admin_url( 'admin.php?page=nestero-fakturownia-settings&tab=connection' ) ) . '" class="button button-primary">' . esc_html__( 'Fix the connection', 'nestero-integration-for-fakturownia' ) . '</a>';
            }
        }

        echo '</div>';
        echo '<p id="nestero-fakt-connection-result" class="nestero-fakt-note" role="status" aria-live="polite" hidden></p>';

        $this->closeTile();
    }

    /**
     * Queue tile — the silent-failure detector.
     *
     * @param array<string, mixed> $queue
     * @param string|null          $last_sync
     */
    private function renderQueueTile( array $queue, ?string $last_sync ): void
    {
        $pending  = (int) $queue['pending'];
        $stalled  = (bool) $queue['stalled'];
        $cron_off = (bool) $queue['cron_off'];
        $tone     = 'ok';

        if ( $stalled || $cron_off ) {
            $tone = 'error';
        } elseif ( $pending > 0 ) {
            $tone = 'warning';
        }

        $this->openTile( $tone, __( 'Issuing queue', 'nestero-integration-for-fakturownia' ) );

        if ( ! (bool) $queue['available'] ) {
            echo '<p class="nestero-fakt-tile__headline">' . esc_html__( 'Unavailable', 'nestero-integration-for-fakturownia' ) . '</p>';
            echo '<p class="nestero-fakt-tile__detail">' . esc_html__( 'Action Scheduler is missing — check whether WooCommerce is active.', 'nestero-integration-for-fakturownia' ) . '</p>';
            $this->closeTile();
            return;
        }

        echo '<p class="nestero-fakt-tile__headline">' . esc_html(
            $pending === 0
                ? __( 'Nothing waiting', 'nestero-integration-for-fakturownia' )
                : sprintf(
                    /* translators: %d = number of queued jobs */
                    _n( '%d job in the queue', '%d jobs in the queue', $pending, 'nestero-integration-for-fakturownia' ),
                    $pending
                )
        ) . '</p>';

        if ( $cron_off ) {
            echo '<p class="nestero-fakt-tile__detail">' . esc_html__( 'The WordPress scheduler is switched off in wp-config.php. Until you set up a server cron, no invoice will be issued.', 'nestero-integration-for-fakturownia' ) . '</p>';
        } elseif ( $stalled && $queue['oldest_due'] !== null ) {
            echo '<p class="nestero-fakt-tile__detail">' . esc_html(
                sprintf(
                    /* translators: %s = human-readable time difference */
                    __( 'The oldest invoice has been waiting %s longer than it should. Something has stopped the issuing.', 'nestero-integration-for-fakturownia' ),
                    human_time_diff( (int) $queue['oldest_due'], time() )
                )
            ) . '</p>';
        } elseif ( $pending > 0 ) {
            echo '<p class="nestero-fakt-tile__detail">' . esc_html__( 'Invoices are waiting their turn. For a few minutes that is normal.', 'nestero-integration-for-fakturownia' ) . '</p>';
        } else {
            echo '<p class="nestero-fakt-tile__detail">' . esc_html__( 'Every requested document has been processed.', 'nestero-integration-for-fakturownia' ) . '</p>';
        }

        // Status KSeF przychodzi z Fakturowni przy wystawieniu i odświeżeniu
        // dokumentu — pokazujemy go, gdy konto faktycznie go zwraca.
        if ( $last_sync !== null ) {
            $timestamp = strtotime( $last_sync . ' UTC' );

            if ( $timestamp !== false ) {
                echo '<p class="nestero-fakt-tile__meta">' . esc_html(
                    sprintf(
                        /* translators: %s = human-readable time difference */
                        __( 'Last KSeF status update: %s ago', 'nestero-integration-for-fakturownia' ),
                        human_time_diff( $timestamp, time() )
                    )
                ) . '</p>';
            }
        }

        $this->closeTile();
    }

    /**
     * Automation tile — what will happen with the next order.
     *
     * @param array<string, mixed> $automation
     */
    private function renderAutomationTile( array $automation ): void
    {
        $mode   = (string) $automation['mode'];
        $labels = array(
            'auto_always'         => __( 'Invoice for every order', 'nestero-integration-for-fakturownia' ),
            'auto_when_requested' => __( 'Invoice on request and for companies', 'nestero-integration-for-fakturownia' ),
            'manual'              => __( 'Invoices issued by hand', 'nestero-integration-for-fakturownia' ),
        );

        $this->openTile( 'manual' === $mode ? 'warning' : 'ok', __( 'New orders', 'nestero-integration-for-fakturownia' ) );

        echo '<p class="nestero-fakt-tile__headline">' . esc_html( $labels[ $mode ] ?? $mode ) . '</p>';

        if ( 'manual' !== $mode ) {
            // Nazwy statusów z WooCommerce, a nie slugi — „processing" nic nie
            // mówi komuś, kto zna ten status jako „W trakcie realizacji".
            $known    = OrderStatusHelper::getStatuses();
            $statuses = array_map(
                static fn ( $slug ): string => (string) ( $known[ (string) $slug ] ?? sanitize_text_field( (string) $slug ) ),
                (array) $automation['trigger_statuses']
            );

            echo '<p class="nestero-fakt-tile__detail">' . esc_html(
                count( $statuses ) > 0
                    ? sprintf(
                        /* translators: %s = comma separated list of order statuses */
                        __( 'Issued when the order is: %s', 'nestero-integration-for-fakturownia' ),
                        implode( ', ', $statuses )
                    )
                    : __( 'No order status is selected — the automation will never start.', 'nestero-integration-for-fakturownia' )
            ) . '</p>';
        } else {
            echo '<p class="nestero-fakt-tile__detail">' . esc_html__( 'Use the button on the order screen to issue an invoice.', 'nestero-integration-for-fakturownia' ) . '</p>';
        }

        $when   = EmailDelivery::when( (bool) $automation['auto_send'], Container::getInstance()->settings()->emailChannel() );
        $emails = array(
            EmailDelivery::WHEN_AUTO   => __( 'Invoice e-mail: sent automatically', 'nestero-integration-for-fakturownia' ),
            EmailDelivery::WHEN_MANUAL => __( 'Invoice e-mail: sent by hand', 'nestero-integration-for-fakturownia' ),
            EmailDelivery::WHEN_NEVER  => __( 'Invoice e-mail: off', 'nestero-integration-for-fakturownia' ),
        );

        echo '<p class="nestero-fakt-tile__meta">' . esc_html( $emails[ $when ] ) . '</p>';

        echo '<div class="nestero-fakt-tile__actions">';
        echo '<a href="' . esc_url( admin_url( 'admin.php?page=nestero-fakturownia-settings&tab=invoicing' ) ) . '" class="button">' . esc_html__( 'Change the rules', 'nestero-integration-for-fakturownia' ) . '</a>';
        echo '</div>';

        $this->closeTile();
    }

    /**
     * Open a system tile wrapper.
     */
    private function openTile( string $tone, string $title ): void
    {
        $status = array(
            'ok'      => __( 'OK', 'nestero-integration-for-fakturownia' ),
            'warning' => __( 'Needs a look', 'nestero-integration-for-fakturownia' ),
            'error'   => __( 'Problem', 'nestero-integration-for-fakturownia' ),
            'neutral' => '',
        );

        echo '<section class="nestero-fakt-tile is-' . esc_attr( $tone ) . '">';
        echo '<h2 class="nestero-fakt-tile__title">' . esc_html( $title );

        // Kolor paska niesie stan tylko dla oczu — czytnik ekranu dostaje słowo.
        if ( ( $status[ $tone ] ?? '' ) !== '' ) {
            echo '<span class="screen-reader-text">: ' . esc_html( $status[ $tone ] ) . '</span>';
        }

        echo '</h2>';
    }

    /**
     * Close a system tile wrapper.
     */
    private function closeTile(): void
    {
        echo '</section>';
    }

    /* ---------------------------------------------------------------------
     * Pusty stan
     * ------------------------------------------------------------------ */

    /**
     * First-run checklist shown while no document exists yet.
     *
     * @param array<string, mixed> $data
     */
    private function renderGettingStarted( array $data ): void
    {
        $connection_ok = (bool) $data['connection']['ok'];
        $checking      = ( $data['connection']['state'] ?? '' ) === ConnectionStatus::STATE_UNKNOWN;
        $statuses      = (array) $data['automation']['trigger_statuses'];
        $manual        = 'manual' === (string) $data['automation']['mode'];

        echo '<section class="nestero-fakt-card nestero-fakt-getting-started">';
        echo '<h2>' . esc_html__( 'No document has been created yet', 'nestero-integration-for-fakturownia' ) . '</h2>';
        echo '<p>' . esc_html__( 'That is normal right after installation. Three steps stand between you and the first invoice.', 'nestero-integration-for-fakturownia' ) . '</p>';

        echo '<ol class="nestero-fakt-checklist">';

        $this->renderChecklistItem(
            $connection_ok,
            __( 'Connect Fakturownia', 'nestero-integration-for-fakturownia' ),
            $connection_ok
                ? __( 'The token works — documents can be issued.', 'nestero-integration-for-fakturownia' )
                : ( $checking
                    ? __( 'The connection is being checked — refresh the page in a moment.', 'nestero-integration-for-fakturownia' )
                    : __( 'Enter the subdomain and the API token of your Fakturownia account.', 'nestero-integration-for-fakturownia' ) ),
            $this->setupUrl(),
            Menu::isSetUp() ? __( 'Connection settings', 'nestero-integration-for-fakturownia' ) : __( 'Start the setup', 'nestero-integration-for-fakturownia' ),
            ! $connection_ok && ! $checking
        );

        $this->renderChecklistItem(
            ! $manual && count( $statuses ) > 0,
            __( 'Decide when invoices are issued', 'nestero-integration-for-fakturownia' ),
            $manual
                ? __( 'Manual mode — invoices appear only once you request them from the order screen.', 'nestero-integration-for-fakturownia' )
                : ( count( $statuses ) > 0
                    ? __( 'The automation is waiting for an order in a selected status.', 'nestero-integration-for-fakturownia' )
                    : __( 'Select at least one order status that triggers an invoice.', 'nestero-integration-for-fakturownia' ) ),
            admin_url( 'admin.php?page=nestero-fakturownia-settings&tab=invoicing' ),
            __( 'Invoicing rules', 'nestero-integration-for-fakturownia' ),
            false
        );

        $this->renderChecklistItem(
            false,
            __( 'Wait for the first order', 'nestero-integration-for-fakturownia' ),
            __( 'Move any order into a selected status — the document shows up here within a few minutes.', 'nestero-integration-for-fakturownia' ),
            OrderFields::listUrl(),
            __( 'Go to orders', 'nestero-integration-for-fakturownia' ),
            false
        );

        echo '</ol>';
        echo '</section>';
    }

    /**
     * Render a single checklist row.
     */
    private function renderChecklistItem( bool $done, string $title, string $description, string $url, string $action, bool $primary ): void
    {
        echo '<li class="nestero-fakt-checklist__item' . ( $done ? ' is-done' : '' ) . '">';
        echo '<span class="nestero-fakt-checklist__mark dashicons ' . ( $done ? 'dashicons-yes-alt' : 'dashicons-marker' ) . '" aria-hidden="true"></span>';
        echo '<div class="nestero-fakt-checklist__body">';
        echo '<strong>' . esc_html( $title ) . '</strong>';

        if ( $done ) {
            echo '<span class="screen-reader-text"> (' . esc_html__( 'done', 'nestero-integration-for-fakturownia' ) . ')</span>';
        }

        echo '<p>' . esc_html( $description ) . '</p>';
        echo '</div>';
        echo '<a href="' . esc_url( $url ) . '" class="button' . ( $primary ? ' button-primary' : '' ) . '">' . esc_html( $action ) . '</a>';
        echo '</li>';
    }

    /* ---------------------------------------------------------------------
     * Wymaga uwagi
     * ------------------------------------------------------------------ */

    /**
     * Render actionable problems, most urgent first — each one once.
     *
     * @param array<string, mixed> $data
     */
    private function renderAttention( array $data ): void
    {
        $failed      = (int) ( $data['counts']['failed'] ?? 0 );
        $external    = (int) $data['external_count'];
        $validations = min( (int) $data['validation_errors'], $failed );

        if ( $failed === 0 && $external === 0 ) {
            return;
        }

        echo '<section class="nestero-fakt-card nestero-fakt-attention" aria-labelledby="nestero-fakt-attention-title">';
        echo '<h2 id="nestero-fakt-attention-title">' . esc_html__( 'Needs attention', 'nestero-integration-for-fakturownia' ) . '</h2>';
        echo '<ul class="nestero-fakt-attention__list">';

        if ( $failed > 0 ) {
            // Błędy walidacji to część nieudanych dokumentów, nie osobny problem.
            // Dwie karty prowadzące do tej samej listy wyglądały jak 3 + 2 błędy.
            $detail = $validations > 0
                ? sprintf(
                    /* translators: %d = number of documents with order data to fix */
                    _n( '%d of them has order data that Fakturownia or KSeF will not accept — fix it on the order, then retry.', '%d of them have order data that Fakturownia or KSeF will not accept — fix it on the order, then retry.', $validations, 'nestero-integration-for-fakturownia' ),
                    $validations
                )
                : __( 'Each one shows the reason. Most can be retried with one click.', 'nestero-integration-for-fakturownia' );

            $this->renderAttentionItem(
                'error',
                sprintf(
                    /* translators: %d = number of failed documents */
                    _n( '%d document was not issued', '%d documents were not issued', $failed, 'nestero-integration-for-fakturownia' ),
                    $failed
                ),
                $detail,
                admin_url( 'admin.php?page=nestero-fakturownia-documents&state=failed' ),
                __( 'Review and retry', 'nestero-integration-for-fakturownia' )
            );
        }

        if ( $external > 0 ) {
            $this->renderAttentionItem(
                'warning',
                sprintf(
                    /* translators: %d = number of external invoices */
                    _n( '%d document was created outside the plugin', '%d documents were created outside the plugin', $external, 'nestero-integration-for-fakturownia' ),
                    $external
                ),
                __( 'Another Fakturownia integration may be running — check whether these are duplicates.', 'nestero-integration-for-fakturownia' ),
                admin_url( 'admin.php?page=nestero-fakturownia-documents&source=external' ),
                __( 'Check', 'nestero-integration-for-fakturownia' )
            );
        }

        echo '</ul>';
        echo '</section>';
    }

    /**
     * Render one attention row.
     */
    private function renderAttentionItem( string $tone, string $title, string $description, string $url, string $action ): void
    {
        echo '<li class="nestero-fakt-attention__item is-' . esc_attr( $tone ) . '">';
        echo '<span class="dashicons ' . ( $tone === 'error' ? 'dashicons-warning' : 'dashicons-info-outline' ) . '" aria-hidden="true"></span>';
        echo '<div class="nestero-fakt-attention__body">';
        echo '<strong>' . esc_html( $title ) . '</strong>';
        echo '<p>' . esc_html( $description ) . '</p>';
        echo '</div>';
        echo '<a href="' . esc_url( $url ) . '" class="button">' . esc_html( $action ) . '</a>';
        echo '</li>';
    }

    /* ---------------------------------------------------------------------
     * Liczby
     * ------------------------------------------------------------------ */

    /**
     * Issued volume and the state of all documents, in one card.
     *
     * @param array<string, int> $volume
     * @param array<string, int> $counts
     */
    private function renderDocumentsSummary( array $volume, array $counts, int $total, int $pending_ksef ): void
    {
        echo '<section class="nestero-fakt-card nestero-fakt-summary" aria-labelledby="nestero-fakt-summary-title">';
        echo '<h2 id="nestero-fakt-summary-title">' . esc_html__( 'Documents', 'nestero-integration-for-fakturownia' ) . '</h2>';

        echo '<dl class="nestero-fakt-volume">';
        $this->renderVolumeItem( __( 'Issued today', 'nestero-integration-for-fakturownia' ), (int) $volume['today'] );
        $this->renderVolumeItem( __( 'Last 7 days', 'nestero-integration-for-fakturownia' ), (int) $volume['week'] );
        $this->renderVolumeItem( __( 'Last 30 days', 'nestero-integration-for-fakturownia' ), (int) $volume['month'] );
        $this->renderVolumeItem( __( 'All documents', 'nestero-integration-for-fakturownia' ), $total );
        echo '</dl>';

        // Pasek zamiast równorzędnych kafelków: stany są etapami jednego procesu,
        // więc ich udział niesie więcej informacji niż same liczby.
        echo '<div class="nestero-fakt-pipeline__bar" aria-hidden="true">';

        foreach ( DocumentLabels::states() as $state => $label ) {
            $value = (int) ( $counts[ $state ] ?? 0 );

            if ( $value === 0 ) {
                continue;
            }

            printf(
                '<span class="nestero-fakt-pipeline__segment nestero-fakt-pipeline__segment--%1$s" style="width:%2$s%%" title="%3$s"></span>',
                esc_attr( $state ),
                esc_attr( (string) round( ( $value / max( 1, $total ) ) * 100, 2 ) ),
                esc_attr( $label . ': ' . number_format_i18n( $value ) )
            );
        }

        echo '</div>';

        echo '<ul class="nestero-fakt-pipeline__legend">';

        foreach ( DocumentLabels::states() as $state => $label ) {
            $value = (int) ( $counts[ $state ] ?? 0 );

            // Anulowanych zwykle nie ma — pusty licznik tylko by zaśmiecał legendę.
            if ( $state === 'cancelled' && $value === 0 ) {
                continue;
            }

            $this->renderLegendItem( $state, $label, $value, admin_url( 'admin.php?page=nestero-fakturownia-documents&state=' . $state ) );
        }

        // Legenda KSeF tylko wtedy, gdy są dokumenty czekające na numer KSeF —
        // sklep bez KSeF nie potrzebuje stale wyzerowanego licznika.
        if ( $pending_ksef > 0 ) {
            $this->renderLegendItem( 'ksef', DocumentLabels::ksef( 'pending' ), $pending_ksef, admin_url( 'admin.php?page=nestero-fakturownia-documents&gov_status=pending' ) );
        }

        echo '</ul>';
        echo '</section>';
    }

    /**
     * Render a single volume figure.
     */
    private function renderVolumeItem( string $label, int $value ): void
    {
        echo '<div class="nestero-fakt-volume__item">';
        echo '<dt>' . esc_html( $label ) . '</dt>';
        echo '<dd>' . esc_html( number_format_i18n( $value ) ) . '</dd>';
        echo '</div>';
    }

    /**
     * Render one legend entry linking to the filtered list.
     */
    private function renderLegendItem( string $key, string $label, int $value, string $url ): void
    {
        echo '<li class="nestero-fakt-pipeline__legend-item' . ( $value === 0 ? ' is-empty' : '' ) . '">';
        echo '<a href="' . esc_url( $url ) . '">';
        echo '<span class="nestero-fakt-pipeline__dot nestero-fakt-pipeline__dot--' . esc_attr( $key ) . '" aria-hidden="true"></span>';
        echo '<span class="nestero-fakt-pipeline__legend-label">' . esc_html( $label ) . '</span> ';
        echo '<span class="nestero-fakt-pipeline__legend-value">' . esc_html( number_format_i18n( $value ) ) . '</span>';
        echo '</a>';
        echo '</li>';
    }

    /* ---------------------------------------------------------------------
     * Listy
     * ------------------------------------------------------------------ */

    /**
     * Render recent failures with a direct way out of each one.
     *
     * @param array<int, array<string, mixed>> $rows
     */
    private function renderRecentFailed( array $rows ): void
    {
        echo '<section class="nestero-fakt-card" aria-labelledby="nestero-fakt-recent-failed">';
        echo '<h2 id="nestero-fakt-recent-failed">' . esc_html__( 'Recent errors', 'nestero-integration-for-fakturownia' ) . '</h2>';

        if ( count( $rows ) === 0 ) {
            echo '<p class="nestero-fakt-muted">' . esc_html__( 'No document ended with an error. Nothing for you to do here.', 'nestero-integration-for-fakturownia' ) . '</p>';
            echo '</section>';
            return;
        }

        echo '<ul class="nestero-fakt-feed">';

        foreach ( array_slice( $rows, 0, 5 ) as $row ) {
            $order_id = (int) $row['order_id'];
            $code     = sanitize_key( (string) ( $row['last_error_code'] ?? '' ) );
            $message  = (string) ( $row['last_error_message'] ?? '' );

            echo '<li class="nestero-fakt-feed__item is-error">';
            echo '<div class="nestero-fakt-feed__head">';
            echo '<strong>' . esc_html( DocumentLabels::errorCode( $code ) ) . '</strong>';
            echo '<span class="nestero-fakt-feed__time">' . AdminDate::html( (string) ( $row['updated_at'] ?? '' ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- AdminDate::html() escapes.
            echo '</div>';
            echo '<p class="nestero-fakt-feed__message">' . esc_html( $message !== '' ? $message : __( 'No error details.', 'nestero-integration-for-fakturownia' ) ) . '</p>';
            echo '<p class="nestero-fakt-feed__actions">';
            echo '<a href="' . esc_url( OrderFields::editUrl( $order_id ) ) . '">' . esc_html(
                sprintf(
                    /* translators: %d = order number */
                    __( 'Open order #%d', 'nestero-integration-for-fakturownia' ),
                    $order_id
                )
            ) . '</a>';
            echo ' <span aria-hidden="true">·</span> ';
            echo '<a href="' . esc_url( admin_url( 'admin.php?page=nestero-fakturownia-logs&order_id=' . $order_id ) ) . '">' . esc_html__( 'Logs', 'nestero-integration-for-fakturownia' ) . '</a>';
            echo '</p>';
            echo '</li>';
        }

        echo '</ul>';
        echo '<p class="nestero-fakt-card__footer"><a href="' . esc_url( admin_url( 'admin.php?page=nestero-fakturownia-documents&state=failed' ) ) . '">' . esc_html__( 'All documents with an error', 'nestero-integration-for-fakturownia' ) . '</a></p>';
        echo '</section>';
    }

    /**
     * Render recent activity log.
     *
     * @param array<int, array<string, mixed>> $rows
     */
    private function renderRecentLogs( array $rows ): void
    {
        echo '<section class="nestero-fakt-card" aria-labelledby="nestero-fakt-recent-events">';
        echo '<h2 id="nestero-fakt-recent-events">' . esc_html__( 'Recent events', 'nestero-integration-for-fakturownia' ) . '</h2>';

        if ( count( $rows ) === 0 ) {
            echo '<p class="nestero-fakt-muted">' . esc_html__( 'No events yet. They appear once the plugin issues or sends a document.', 'nestero-integration-for-fakturownia' ) . '</p>';
            echo '</section>';
            return;
        }

        echo '<ul class="nestero-fakt-feed">';

        foreach ( array_slice( $rows, 0, 5 ) as $row ) {
            $level     = sanitize_key( (string) ( $row['level'] ?? 'info' ) );
            $operation = OperationLabels::describe( $row );
            $message   = (string) ( $row['message'] ?? '' );

            echo '<li class="nestero-fakt-feed__item is-' . esc_attr( DocumentLabels::levelTone( $level ) ) . '">';
            echo '<div class="nestero-fakt-feed__head">';
            echo '<strong>' . esc_html( $operation !== '' ? $operation : __( '(unnamed)', 'nestero-integration-for-fakturownia' ) ) . '</strong>';

            if ( $level !== 'info' ) {
                echo ' ' . DocumentLabels::badge( DocumentLabels::level( $level ), DocumentLabels::levelTone( $level ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge() escapes.
            }

            echo '<span class="nestero-fakt-feed__time">' . AdminDate::html( (string) ( $row['created_at'] ?? '' ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- AdminDate::html() escapes.
            echo '</div>';

            if ( $message !== '' ) {
                echo '<p class="nestero-fakt-feed__message">' . esc_html( $message ) . '</p>';
            }

            echo '</li>';
        }

        echo '</ul>';
        echo '<p class="nestero-fakt-card__footer"><a href="' . esc_url( admin_url( 'admin.php?page=nestero-fakturownia-logs' ) ) . '">' . esc_html__( 'All logs', 'nestero-integration-for-fakturownia' ) . '</a></p>';
        echo '</section>';
    }

    /**
     * Where to send someone who has not connected the account yet.
     */
    private function setupUrl(): string
    {
        return Menu::isSetUp()
            ? admin_url( 'admin.php?page=nestero-fakturownia-settings&tab=connection' )
            : admin_url( 'admin.php?page=nestero-fakturownia-wizard' );
    }
}

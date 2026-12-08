<?php

namespace JobMonetizer\Modules\Earnings;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EarningsPage {

    public function init(): void {
        add_action( 'admin_menu', [ $this, 'add_submenu_page' ] );
    }

    public function add_submenu_page(): void {
        add_submenu_page(
            'job-monetizer',
            __( 'Earnings', 'job-monetizer' ),
            __( 'Earnings', 'job-monetizer' ),
            'manage_options',
            'job-monetizer-earnings',
            [ $this, 'render_page' ]
        );
    }

    /**
     * Build WHERE clause parts from active filters (excludes type filter).
     * Returns [ $parts[], $values[] ] for use with $wpdb->prepare().
     */
    private function build_base_where( string $period, string $date_from, string $date_to, string $location, string $title ): array {
        $parts  = [];
        $values = [];

        // Date period.
        switch ( $period ) {
            case 'today':
                $parts[]  = 'DATE(created_at) = %s';
                $values[] = gmdate( 'Y-m-d' );
                break;
            case 'week':
                $parts[]  = 'created_at >= %s';
                $values[] = gmdate( 'Y-m-d 00:00:00', strtotime( 'monday this week' ) );
                break;
            case 'month':
                $parts[]  = 'created_at >= %s';
                $values[] = gmdate( 'Y-m-01 00:00:00' );
                break;
            case 'year':
                $parts[]  = 'created_at >= %s';
                $values[] = gmdate( 'Y-01-01 00:00:00' );
                break;
            case 'custom':
                if ( $date_from ) {
                    $parts[]  = 'DATE(created_at) >= %s';
                    $values[] = $date_from;
                }
                if ( $date_to ) {
                    $parts[]  = 'DATE(created_at) <= %s';
                    $values[] = $date_to;
                }
                break;
        }

        // Location search.
        if ( '' !== $location ) {
            global $wpdb;
            $parts[]  = 'location LIKE %s';
            $values[] = '%' . $wpdb->esc_like( $location ) . '%';
        }

        // Job title search.
        if ( '' !== $title ) {
            global $wpdb;
            $parts[]  = 'job_title LIKE %s';
            $values[] = '%' . $wpdb->esc_like( $title ) . '%';
        }

        return [ $parts, $values ];
    }

    /**
     * Execute a COUNT query with optional WHERE parts.
     */
    private function count_where( string $table, array $parts, array $values ): int {
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $sql = "SELECT COUNT(*) FROM {$table}";
        if ( ! empty( $parts ) ) {
            $sql .= ' WHERE ' . implode( ' AND ', $parts );
        }
        if ( ! empty( $values ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
            return (int) $wpdb->get_var( $wpdb->prepare( $sql, ...$values ) );
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return (int) $wpdb->get_var( $sql );
    }

    public function render_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        global $wpdb;
        $table = esc_sql( $wpdb->prefix . 'jobmo_tracking' );

        // ── Parse filters ────────────────────────────────────────────────
        $has_filters = isset( $_GET['filter_period'] ) || isset( $_GET['filter_type'] );
        if ( $has_filters && ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'jobmo_earnings_filter' ) ) ) {
            // Invalid nonce — ignore filter params and show defaults.
            $has_filters = false;
        }

        $filter_period   = $has_filters && isset( $_GET['filter_period'] ) ? sanitize_key( wp_unslash( $_GET['filter_period'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified above.
        $filter_type     = $has_filters && isset( $_GET['filter_type'] ) ? sanitize_key( wp_unslash( $_GET['filter_type'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified above.
        $filter_location = $has_filters && isset( $_GET['filter_location'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_location'] ) ) : '';
        $filter_title    = $has_filters && isset( $_GET['filter_title'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_title'] ) ) : '';
        $filter_from     = $has_filters && isset( $_GET['filter_from'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_from'] ) ) : '';
        $filter_to       = $has_filters && isset( $_GET['filter_to'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_to'] ) ) : '';

        $valid_periods = [ 'all', 'today', 'week', 'month', 'year', 'custom' ];
        $valid_types   = [ 'all', 'rpa', 'rpc' ];
        if ( ! in_array( $filter_period, $valid_periods, true ) ) { $filter_period = 'all'; }
        if ( ! in_array( $filter_type, $valid_types, true ) ) { $filter_type = 'all'; }

        $is_filtered = ( 'all' !== $filter_period || 'all' !== $filter_type || '' !== $filter_location || '' !== $filter_title );

        // ── Build WHERE ──────────────────────────────────────────────────
        [ $base_parts, $base_values ] = $this->build_base_where( $filter_period, $filter_from, $filter_to, $filter_location, $filter_title );

        // Type-aware parts (for total + table).
        // 'cpa' is the legacy value for 'rpa' — treat them as equivalent.
        $typed_parts  = $base_parts;
        $typed_values = $base_values;
        if ( 'rpa' === $filter_type ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $typed_parts[]  = "click_type IN ('rpa','cpa')";
        } elseif ( 'rpc' === $filter_type ) {
            $typed_parts[]  = 'click_type = %s';
            $typed_values[] = 'rpc';
        }

        // RPA-only parts (for RPA stat card) — includes legacy 'cpa' records.
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $rpa_parts    = array_merge( $base_parts, [ "click_type IN ('rpa','cpa')" ] );
        $rpa_values   = $base_values;

        // RPC-only parts (for RPC stat card).
        $rpc_parts    = array_merge( $base_parts, [ 'click_type = %s' ] );
        $rpc_values   = array_merge( $base_values, [ 'rpc' ] );

        // ── Stats ────────────────────────────────────────────────────────
        $total_clicks = $this->count_where( $table, $typed_parts, $typed_values );
        $rpa_clicks   = $this->count_where( $table, $rpa_parts, $rpa_values );
        $rpc_clicks   = $this->count_where( $table, $rpc_parts, $rpc_values );

        // 4th card: always this month (unfiltered context reference).
        $month_clicks = $this->count_where( $table, [ 'created_at >= %s' ], [ gmdate( 'Y-m-01 00:00:00' ) ] );

        // ── Recent clicks ────────────────────────────────────────────────
        $select_sql = "SELECT job_title, click_type, location, created_at FROM {$table}"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if ( ! empty( $typed_parts ) ) {
            $select_sql .= ' WHERE ' . implode( ' AND ', $typed_parts );
        }
        $select_sql .= ' ORDER BY created_at DESC LIMIT 50';

        if ( ! empty( $typed_values ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
            $recent = $wpdb->get_results( $wpdb->prepare( $select_sql, ...$typed_values ), ARRAY_A );
        } else {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
            $recent = $wpdb->get_results( $select_sql, ARRAY_A );
        }

        // ── Email CTA ────────────────────────────────────────────────────
        $domain         = wp_parse_url( home_url(), PHP_URL_HOST );
        $mailto_subject = rawurlencode( 'Earnings Report Request – ' . $domain );
        $mailto_body    = rawurlencode( 'Hi Artha.Link Team,' . "\n\n" . 'I would like to request my earnings report for the domain: ' . $domain . "\n\nThank you." );
        $mailto         = 'mailto:support@artha.link?subject=' . $mailto_subject . '&body=' . $mailto_body;

        // Base URL for filter form action.
        $page_url = admin_url( 'admin.php?page=job-monetizer-earnings' );
        ?>
        <div class="jobmo-admin-wrap">

            <!-- Page header -->
            <div class="jobmo-admin-header">
                <h1>
                    <span class="jobmo-logo-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                    </span>
                    <?php esc_html_e( 'Earnings', 'job-monetizer' ); ?>
                </h1>
                <p class="jobmo-subtitle"><?php esc_html_e( 'Your RPA &amp; RPC click activity recorded on this site.', 'job-monetizer' ); ?></p>
            </div>

            <!-- Filter bar -->
            <div class="jobmo-earnings-filters">
                <form method="get" action="<?php echo esc_url( $page_url ); ?>" class="jobmo-filter-form">
                    <input type="hidden" name="page" value="job-monetizer-earnings">
                    <?php wp_nonce_field( 'jobmo_earnings_filter', '_wpnonce', false ); ?>

                    <!-- Period quick tabs -->
                    <div class="jobmo-filter-group">
                        <label class="jobmo-filter-label"><?php esc_html_e( 'Period', 'job-monetizer' ); ?></label>
                        <div class="jobmo-period-tabs">
                            <?php
                            $periods = [
                                'all'   => __( 'All Time', 'job-monetizer' ),
                                'today' => __( 'Today', 'job-monetizer' ),
                                'week'  => __( 'This Week', 'job-monetizer' ),
                                'month' => __( 'This Month', 'job-monetizer' ),
                                'year'  => __( 'This Year', 'job-monetizer' ),
                            ];
                            foreach ( $periods as $val => $label ) :
                                ?>
                                <button type="submit" name="filter_period" value="<?php echo esc_attr( $val ); ?>"
                                    class="jobmo-period-tab <?php echo esc_attr( $val === $filter_period ? 'active' : '' ); ?>"
                                    <?php if ( 'all' !== $filter_type ) : ?>
                                        data-type="<?php echo esc_attr( $filter_type ); ?>"
                                    <?php endif; ?>
                                ><?php echo esc_html( $label ); ?></button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Row 2: type + location + title + custom dates + reset -->
                    <div class="jobmo-filter-row">

                        <div class="jobmo-filter-group">
                            <label class="jobmo-filter-label" for="filter_type"><?php esc_html_e( 'Type', 'job-monetizer' ); ?></label>
                            <select name="filter_type" id="filter_type" class="jobmo-filter-select">
                                <option value="all"  <?php selected( $filter_type, 'all' ); ?>><?php esc_html_e( 'All Types', 'job-monetizer' ); ?></option>
                                <option value="rpa"  <?php selected( $filter_type, 'rpa' ); ?>><?php esc_html_e( 'RPA Only', 'job-monetizer' ); ?></option>
                                <option value="rpc"  <?php selected( $filter_type, 'rpc' ); ?>><?php esc_html_e( 'RPC Only', 'job-monetizer' ); ?></option>
                            </select>
                        </div>

                        <div class="jobmo-filter-group">
                            <label class="jobmo-filter-label" for="filter_location"><?php esc_html_e( 'Location', 'job-monetizer' ); ?></label>
                            <input type="text" name="filter_location" id="filter_location"
                                class="jobmo-filter-input"
                                placeholder="<?php esc_attr_e( 'e.g. New York', 'job-monetizer' ); ?>"
                                value="<?php echo esc_attr( $filter_location ); ?>">
                        </div>

                        <div class="jobmo-filter-group">
                            <label class="jobmo-filter-label" for="filter_title"><?php esc_html_e( 'Job Title', 'job-monetizer' ); ?></label>
                            <input type="text" name="filter_title" id="filter_title"
                                class="jobmo-filter-input"
                                placeholder="<?php esc_attr_e( 'e.g. Software Engineer', 'job-monetizer' ); ?>"
                                value="<?php echo esc_attr( $filter_title ); ?>">
                        </div>

                        <div class="jobmo-filter-group jobmo-filter-group--date <?php echo esc_attr( 'custom' === $filter_period ? 'visible' : '' ); ?>" id="jobmo-custom-dates">
                            <label class="jobmo-filter-label"><?php esc_html_e( 'Date Range', 'job-monetizer' ); ?></label>
                            <div class="jobmo-date-range">
                                <input type="date" name="filter_from" class="jobmo-filter-input" value="<?php echo esc_attr( $filter_from ); ?>">
                                <span>—</span>
                                <input type="date" name="filter_to" class="jobmo-filter-input" value="<?php echo esc_attr( $filter_to ); ?>">
                            </div>
                        </div>

                        <div class="jobmo-filter-group jobmo-filter-group--actions">
                            <label class="jobmo-filter-label">&nbsp;</label>
                            <div class="jobmo-filter-actions">
                                <button type="submit" class="jobmo-filter-apply-btn">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                    <?php esc_html_e( 'Apply', 'job-monetizer' ); ?>
                                </button>
                                <?php if ( $is_filtered ) : ?>
                                    <a href="<?php echo esc_url( $page_url ); ?>" class="jobmo-filter-reset-btn">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                                        <?php esc_html_e( 'Clear', 'job-monetizer' ); ?>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Custom period button -->
                        <input type="hidden" name="filter_period" value="<?php echo esc_attr( $filter_period ); ?>" id="jobmo-period-hidden">

                    </div>
                </form>
            </div><!-- /.jobmo-earnings-filters -->

            <?php if ( $is_filtered ) : ?>
            <div class="jobmo-filter-active-notice">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
                <?php esc_html_e( 'Showing filtered results — stats and table below reflect active filters.', 'job-monetizer' ); ?>
                <a href="<?php echo esc_url( $page_url ); ?>"><?php esc_html_e( 'Clear all filters', 'job-monetizer' ); ?></a>
            </div>
            <?php endif; ?>

            <!-- Stats row -->
            <div class="jobmo-earnings-stats">

                <div class="jobmo-stat-card">
                    <div class="jobmo-stat-icon icon-total">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                    </div>
                    <div class="jobmo-stat-body">
                        <span class="jobmo-stat-value"><?php echo esc_html( number_format( $total_clicks ) ); ?></span>
                        <span class="jobmo-stat-label"><?php esc_html_e( 'Total Clicks', 'job-monetizer' ); ?></span>
                    </div>
                </div>

                <div class="jobmo-stat-card">
                    <div class="jobmo-stat-icon icon-rpa">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="16 12 12 8 8 12"/><line x1="12" y1="16" x2="12" y2="8"/></svg>
                    </div>
                    <div class="jobmo-stat-body">
                        <span class="jobmo-stat-value"><?php echo esc_html( number_format( $rpa_clicks ) ); ?></span>
                        <span class="jobmo-stat-label"><?php esc_html_e( 'RPA Clicks', 'job-monetizer' ); ?></span>
                    </div>
                </div>

                <div class="jobmo-stat-card">
                    <div class="jobmo-stat-icon icon-rpc">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                    </div>
                    <div class="jobmo-stat-body">
                        <span class="jobmo-stat-value"><?php echo esc_html( number_format( $rpc_clicks ) ); ?></span>
                        <span class="jobmo-stat-label"><?php esc_html_e( 'RPC Clicks', 'job-monetizer' ); ?></span>
                    </div>
                </div>

                <div class="jobmo-stat-card">
                    <div class="jobmo-stat-icon icon-month">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    </div>
                    <div class="jobmo-stat-body">
                        <span class="jobmo-stat-value"><?php echo esc_html( number_format( $month_clicks ) ); ?></span>
                        <span class="jobmo-stat-label"><?php esc_html_e( 'This Month', 'job-monetizer' ); ?></span>
                    </div>
                </div>

            </div><!-- /.jobmo-earnings-stats -->

            <div class="jobmo-earnings-grid">

                <!-- Coming Soon card -->
                <div class="jobmo-card jobmo-earnings-coming-soon">
                    <div class="jobmo-coming-soon-badge"><?php esc_html_e( 'Coming Soon', 'job-monetizer' ); ?></div>
                    <div class="jobmo-coming-soon-icon">
                        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                    </div>
                    <h2><?php esc_html_e( 'Earnings Dashboard', 'job-monetizer' ); ?></h2>
                    <p><?php esc_html_e( 'A full earnings dashboard with payout history, RPA/RPC breakdowns, and invoice downloads is on its way.', 'job-monetizer' ); ?></p>
                    <p class="jobmo-coming-soon-sub">
                        <?php
                        echo wp_kses(
                            sprintf(
                                /* translators: %s: domain name */
                                __( 'In the meantime, email us with your domain name (%s) to request your current earnings statement.', 'job-monetizer' ),
                                '<strong>' . esc_html( $domain ) . '</strong>'
                            ),
                            [ 'strong' => [] ]
                        );
                        ?>
                    </p>
                    <a href="<?php echo esc_url( $mailto ); ?>" class="jobmo-earnings-email-btn">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                        <?php esc_html_e( 'Request Earnings Report', 'job-monetizer' ); ?>
                    </a>
                    <p class="jobmo-coming-soon-email">support@artha.link</p>
                </div>

                <!-- Click activity table -->
                <div class="jobmo-card">
                    <div class="jobmo-card-header">
                        <div class="jobmo-card-icon icon-faq">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                        </div>
                        <h2 class="jobmo-card-title">
                            <?php
                            if ( $is_filtered ) {
                                printf(
                                    /* translators: %d: number of results */
                                    esc_html__( 'Click Activity (%d results)', 'job-monetizer' ),
                                    count( $recent )
                                );
                            } else {
                                esc_html_e( 'Recent Click Activity', 'job-monetizer' );
                            }
                            ?>
                        </h2>
                    </div>

                    <?php if ( empty( $recent ) ) : ?>
                        <div class="jobmo-no-clicks">
                            <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                            <p>
                                <?php
                                if ( $is_filtered ) {
                                    esc_html_e( 'No results match the active filters.', 'job-monetizer' );
                                } else {
                                    esc_html_e( 'No clicks recorded yet. Once visitors start applying to jobs, activity will appear here.', 'job-monetizer' );
                                }
                                ?>
                            </p>
                        </div>
                    <?php else : ?>
                        <table class="jobmo-clicks-table">
                            <thead>
                                <tr>
                                    <th><?php esc_html_e( 'Job Title', 'job-monetizer' ); ?></th>
                                    <th><?php esc_html_e( 'Type', 'job-monetizer' ); ?></th>
                                    <th><?php esc_html_e( 'Location', 'job-monetizer' ); ?></th>
                                    <th><?php esc_html_e( 'Date', 'job-monetizer' ); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ( $recent as $row ) : ?>
                                    <tr>
                                        <td class="jobmo-click-title"><?php echo esc_html( $row['job_title'] ?: '—' ); ?></td>
                                        <td>
                                            <?php
                                            // Normalise legacy 'cpa' → 'rpa' for display.
                                            $display_type = strtolower( $row['click_type'] );
                                            if ( 'cpa' === $display_type ) {
                                                $display_type = 'rpa';
                                            }
                                            ?>
                                            <span class="jobmo-click-type jobmo-click-type--<?php echo esc_attr( $display_type ); ?>">
                                                <?php echo esc_html( strtoupper( $display_type ) ); ?>
                                            </span>
                                        </td>
                                        <td class="jobmo-click-location"><?php echo esc_html( $row['location'] ?: '—' ); ?></td>
                                        <td class="jobmo-click-date"><?php echo esc_html( gmdate( 'M j, Y', strtotime( $row['created_at'] ) ) ); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>

            </div><!-- /.jobmo-earnings-grid -->

        </div><!-- /.jobmo-admin-wrap -->

        <?php
    }
}

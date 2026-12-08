<?php
/**
 * GreenOrbStatistics_Reports_Sessions — Shared helpers, live AJAX, entry/exit, journeys & sessions.
 * Extracted from modules/reports/module.php for maintainability; composed into
 * GreenOrbStatistics_Reports_Module via `use`. Public API unchanged.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.SlowDBQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Analytics plugin: direct, uncached queries over the plugin's custom tables are intentional. Table names come from $wpdb->prefix via *_table() helpers (never user input); every dynamic value is bound via $wpdb->prepare() with %s/%d. PreparedSQL / UnescapedDBParameter flags are false positives on that safe table interpolation; placeholder-count flags are false positives on conditionally-assembled prepare() arg lists.

trait GreenOrbStatistics_Reports_Sessions {
    // Read-only admin report view-state (sort / paginate / filter / range / journey
    // route) is read from the query string; these screens are capability-gated and
    // change nothing, so no nonce is required. State-changing actions use POST and
    // are nonce-verified separately (and still trip NonceVerification.Missing).
    // phpcs:disable WordPress.Security.NonceVerification.Recommended

    // ── Shared UI helpers ────────────────────────────────────────────────────

    /**
     * Render standard WordPress-style pagination controls.
     */
    public static function render_pagination( int $current_pg, int $total_pgs, int $total_rows, string $base_url ): void {
        if ( $total_pgs <= 1 ) return;
        GreenOrbStatistics_View::component( 'pagination', array(
            'current_pg' => $current_pg,
            'total_pgs'  => $total_pgs,
            'total_rows' => $total_rows,
            'base_url'   => $base_url,
        ) );
    }

    /**
     * Render the date range picker bar.
     *
     * Public signature unchanged — all 8+ callers across modules work without
     * modification.  Data preparation stays here; HTML lives in the template.
     */
    public static function render_date_picker(
        string $active_range,
        string $from,
        string $to,
        string $base_url,
        array  $extra_params = array()
    ): void {
        // Named ranges shown as buttons (custom is handled by the date inputs).
        $ranges = array(
            'today'  => 'Today',
            '7days'  => 'Last 7 days',
            '30days' => 'Last 30 days',
            '90days' => 'Last 90 days',
        );

        // Page slug extracted here so the template doesn't need to parse URLs.
        parse_str( (string) wp_parse_url( $base_url, PHP_URL_QUERY ), $_bq );
        $page_slug = sanitize_key( $_bq['page'] ?? '' );

        // Clean JSON (not sanitize_text_field'd, which strips %XX) for the hidden
        // form field; the template rawurlencodes it onto the range buttons.
        $greenorb_crumbs_trail = GreenOrbStatistics_Breadcrumbs::get_incoming();
        $greenorb_crumbs       = empty( $greenorb_crumbs_trail )
            ? ''
            : GreenOrbStatistics_Breadcrumbs::encode( $greenorb_crumbs_trail );

        // "vs:" comparison control — rendered INSIDE the date bar (one bar, not
        // two) on pages that draw period-over-period overlays (the same pages
        // whose render methods call resolve_comparison()). The active mode is
        // read from the request and reflected back into the dropdown.
        $compare_pages = array( 'greenorb-reports', 'greenorb-post-detail', 'greenorb-devices', 'greenorb-geography', 'greenorb-referrers', 'greenorb-broken-pages', 'greenorb-woo-overview' );
        $show_compare  = in_array( $page_slug, $compare_pages, true );
        $cmp           = $show_compare
            ? GreenOrbStatistics_View::get_compare_from_request()
            : array( 'mode' => 'previous_period', 'from' => '', 'to' => '' );
        if ( $show_compare ) {
            GreenOrbStatistics_Chart_Helper::enqueue_compare_script();
        }

        GreenOrbStatistics_View::component( 'date-picker', array(
            'active_range' => $active_range,
            'ranges'       => $ranges,
            'from'         => $from,
            'to'           => $to,
            'base_url'     => $base_url,
            'page_slug'    => $page_slug,
            'extra_params' => $extra_params,
            'today'        => current_time( 'Y-m-d' ),
            'greenorb_crumbs'   => $greenorb_crumbs,
            // "Last N days" quick input — reflect the value the visitor typed.
            'days'         => isset( $_GET['days'] ) ? min( absint( wp_unslash( $_GET['days'] ) ), 1825 ) : 0, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            'show_compare' => $show_compare,
            'compare'      => $cmp['mode'],
            'comp_from'    => $cmp['from'],
            'comp_to'      => $cmp['to'],
        ) );
    }

    /**
     * Render a single stat card with optional trend arrow vs previous period.
     *
     * Both stat_card() and stat_card_decimal() share the same template —
     * the only difference is how they format $display and $trend before
     * handing off to the view.
     */
    public static function stat_card(
        string $label,
        int    $value,
        int    $prev_value,
        string $suffix     = '',
        bool   $format_num = true,
        string $sub_label  = '',
        string $link       = ''
    ): void {
        $display = $format_num ? number_format( $value ) : (string) $value;
        if ( $suffix ) $display .= $suffix;

        $trend = '';
        if ( $prev_value > 0 ) {
            $pct   = round( ( $value - $prev_value ) / $prev_value * 100 );
            $color = $pct >= 0 ? 'var(--greenorb-color-success)' : 'var(--greenorb-color-danger)';
            $arrow = $pct >= 0 ? '▲' : '▼';
            $trend = sprintf(
                '<span class="greenorb-trend-badge" style="--greenorb-trend-c:%s;">%s %d%%</span>',
                esc_attr( $color ),
                esc_html( $arrow ),
                abs( (int) $pct )
            );
        }

        GreenOrbStatistics_View::component( 'stat-card', array(
            'label'     => $label,
            'display'   => $display,
            'trend'     => $trend,
            'sub_label' => $sub_label,
            'link'      => $link,
        ) );
    }

    /**
     * Render a stat card for a decimal (float) value with optional trend arrow.
     */
    public static function stat_card_decimal(
        string $label,
        float  $value,
        float  $prev_value,
        string $suffix    = '',
        string $sub_label = '',
        string $link      = ''
    ): void {
        $display = number_format( $value, 2 );
        if ( $suffix ) $display .= $suffix;

        $trend = '';
        if ( $prev_value > 0 ) {
            $diff  = $value - $prev_value;
            $pct   = round( abs( $diff ) / $prev_value * 100 );
            $color = $diff >= 0 ? 'var(--greenorb-color-success)' : 'var(--greenorb-color-danger)';
            $arrow = $diff >= 0 ? '▲' : '▼';
            $trend = sprintf(
                '<span class="greenorb-trend-badge" style="--greenorb-trend-c:%s;">%s %d%%</span>',
                esc_attr( $color ),
                esc_html( $arrow ),
                (int) $pct
            );
        }

        GreenOrbStatistics_View::component( 'stat-card', array(
            'label'     => $label,
            'display'   => $display,
            'trend'     => $trend,
            'sub_label' => $sub_label,
            'link'      => $link,
        ) );
    }

    /**
     * Resolve a named date range to from/to/label.
     */
    public static function resolve_range( string $range, string $custom_from, string $custom_to ): array {
        $to = current_time( 'Y-m-d' );
        switch ( $range ) {
            case 'today':
                return array( $to, $to, 'Today' );
            case '7days':
                return array( gmdate( 'Y-m-d', strtotime( $to . ' -6 days' ) ), $to, 'Last 7 days' );
            case '90days':
                return array( gmdate( 'Y-m-d', strtotime( $to . ' -89 days' ) ), $to, 'Last 90 days' );
            case 'custom':
                if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $custom_from ) &&
                     preg_match( '/^\d{4}-\d{2}-\d{2}$/', $custom_to ) &&
                     $custom_from <= $custom_to ) {
                    // Show the boundary dates in the site's configured date format
                    // (Settings → General → Date Format), locale- and timezone-safe.
                    $df    = (string) get_option( 'date_format' );
                    $label = greenorb_statistics_local_time( $df, (int) strtotime( $custom_from ) )
                           . ' to ' . greenorb_statistics_local_time( $df, (int) strtotime( $custom_to ) );
                    return array( $custom_from, $custom_to, $label );
                }
                // Fall through to 30days default
            default:
                return array( gmdate( 'Y-m-d', strtotime( $to . ' -29 days' ) ), $to, 'Last 30 days' );
        }
    }

    /**
     * Wrap a referrer label in an external link to the referring site itself
     * (https://<host>), carrying the ↗ marker — the consistent treatment
     * wherever a referrer domain is shown. Returns $label unchanged (no link)
     * for "Direct" (empty host).
     *
     * @param string $host  Referrer host, '' for direct.
     * @param string $label Pre-built, already-escaped inner HTML (icon + host, chip, …).
     */
    public static function referrer_link( string $host, string $label ): string {
        if ( $host === '' ) {
            return $label;
        }
        return '<a class="greenorb-ext-link" href="' . esc_url( 'https://' . $host ) . '" target="_blank" rel="noopener noreferrer">' . $label . '</a>';
    }

    // ── AJAX: Live visitors ─────────────────────────────────────────────────

    public static function ajax_live_visitors(): void {
        if ( ! check_ajax_referer( 'greenorb_statistics_live_visitors', '_wpnonce', false ) ) {
            wp_send_json_error( 'Invalid nonce', 403 );
        }
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) {
            wp_send_json_error( 'Unauthorised', 403 );
        }

        $rows    = GreenOrbStatistics_Database::get_live_visitors( 5 );
        $visitors = array();

        foreach ( $rows as $row ) {
            $pt = isset( $row->page_type ) ? $row->page_type : 'single';
            if ( $pt === 'single' && (int) $row->post_id > 0 ) {
                $post  = get_post( (int) $row->post_id );
                $title = $post ? $post->post_title : '(deleted)';
                $url   = $post ? get_permalink( $post ) : '';
            } elseif ( $pt !== 'single' ) {
                $title = class_exists( 'GreenOrbStatistics_PageType' ) ? GreenOrbStatistics_PageType::get_label( $pt ) : $pt;
                $url   = class_exists( 'GreenOrbStatistics_PageType' ) ? GreenOrbStatistics_PageType::get_archive_url( $pt ) : '';
            } else {
                $title = '(unknown)';
                $url   = '';
            }

            $active_at = ! empty( $row->last_active_at ) ? $row->last_active_at : $row->visited_at;
            $ago_secs  = current_time( 'timestamp' ) - strtotime( $active_at );

            if ( $ago_secs < 60 ) {
                $ago = 'just now';
            } elseif ( $ago_secs < 3600 ) {
                $ago = (int) floor( $ago_secs / 60 ) . 'm ago';
            } else {
                $ago = (int) floor( $ago_secs / 3600 ) . 'h ago';
            }

            $visitors[] = array(
                'page_title'   => esc_html( $title ),
                'page_url'     => esc_url( $url ),
                'device'       => esc_html( $row->device_type ?? 'unknown' ),
                'browser'      => esc_html( $row->browser ?? 'unknown' ),
                'country_code' => esc_attr( $row->country_code ?? '' ),
                'country_name' => esc_html( GreenOrbStatistics_Geo_Detector::get_country_name( $row->country_code ?? '' ) ),
                'referrer'     => esc_html( $row->referrer_host ?? '' ),
                'duration'     => (int) ( $row->duration_seconds ?? 0 ),
                'last_active'  => $ago,
                'pages_viewed' => (int) ( $row->pages_viewed ?? 1 ),
            );
        }

        wp_send_json_success( array(
            'count'          => count( $visitors ),
            'visitors'       => $visitors,
            'active_sessions'=> GreenOrbStatistics_Database::get_active_session_count(),
        ) );
    }


    // ── Entry & Exit Pages ───────────────────────────────────────────────────

    public static function render_entry_exit(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) {
            wp_die( esc_html__( 'You do not have permission to view this page.', 'greenorb-statistics' ) );
        }

        $rp           = GreenOrbStatistics_View::get_range_from_request();


        $range        = $rp['range'];


        $custom_from  = $rp['from'];


        $custom_to    = $rp['to'];
        list( $from, $to, $range_label ) = self::resolve_range( $range, $custom_from, $custom_to );

        $raw_entry       = GreenOrbStatistics_Database::get_top_entry_pages( $from, $to, 20 );
        $raw_exit        = GreenOrbStatistics_Database::get_top_exit_pages( $from, $to, 20 );
        $session_metrics = GreenOrbStatistics_Database::get_session_metrics( $from, $to );
        // Denominator for the entry "% of Entries" column. We use the count of
        // entry-attributable sessions (same filter as get_top_entry_pages) so the
        // per-page percentages reconcile to ~100%. This is deliberately smaller
        // than $session_metrics->total_sessions, which also counts sessions that
        // have no attributable entry page. Fall back to the sum of raw entry
        // counts if session tracking is unavailable.
        $entry_total      = GreenOrbStatistics_Database::get_total_entry_sessions( $from, $to );
        $entry_denominator = $entry_total > 0
            ? $entry_total
            : max( 1, array_sum( array_map( fn( $r ) => (int) $r->entry_count, $raw_entry ) ) );
        $current_url = admin_url( 'admin.php?page=greenorb-entry-exit' );
        $back_url    = admin_url( 'admin.php?page=greenorb-reports&range=' . urlencode( $range ) . '&from=' . $from . '&to=' . $to );
        $ee_crumbs   = GreenOrbStatistics_Breadcrumbs::get_incoming();
        $ee_trail    = GreenOrbStatistics_Breadcrumbs::append( $ee_crumbs, 'greenorb-entry-exit', 'Entry & Exit', $current_url );
        $no_data     = empty( $raw_entry ) && empty( $raw_exit );

        $entry_pages = array();
        foreach ( $raw_entry as $i => $row ) {
            $post_id   = (int) $row->post_id;
            $page_type = $row->page_type ?? 'single';
            if ( $page_type === 'single' && $post_id > 0 ) {
                $title = $row->post_title ?: get_the_title( $post_id ) ?: '(deleted)';
                $url   = get_permalink( $post_id ) ?: '';
                $link  = GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-post-detail&post_id=' . $post_id . '&range=' . urlencode( $range ) . '&from=' . $from . '&to=' . $to ), $ee_trail );
            } else {
                $title = class_exists( 'GreenOrbStatistics_PageType' ) ? GreenOrbStatistics_PageType::get_label( $page_type ) : $page_type;
                $url   = '';
                $link  = '';
            }
            $count         = (int) $row->entry_count;
            $entry_pages[] = array(
                'rank'  => $i + 1,
                'title' => $title,
                'url'   => $url,
                'link'  => $link,
                'count' => $count,
                // pct = share of entry-attributable sessions, so the column sums to ~100%
                'pct'   => round( $count / $entry_denominator * 100, 1 ),
            );
        }

        // Exit table is sorted by raw exit volume (see get_top_exit_pages), so the
        // bars are drawn relative to the largest exit count — they decrease down
        // the list and never mislead the way raw exit-rate bars did on tiny pages.
        $max_exit_count = 0;
        foreach ( $raw_exit as $row ) {
            $max_exit_count = max( $max_exit_count, (int) $row->exit_count );
        }

        // A page must have at least this many views before its exit RATE is
        // trusted enough to headline the "Highest Exit Rate" card. Without this
        // guard a page with 1 view / 1 exit would show a misleading 100%.
        $min_exit_rate_views = 10;

        $exit_pages = array();
        foreach ( $raw_exit as $i => $row ) {
            $post_id   = (int) $row->post_id;
            $page_type = $row->page_type ?? 'single';
            if ( $page_type === 'single' && $post_id > 0 ) {
                $title = $row->post_title ?: get_the_title( $post_id ) ?: '(deleted)';
                $url   = get_permalink( $post_id ) ?: '';
                $link  = GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-post-detail&post_id=' . $post_id . '&range=' . urlencode( $range ) . '&from=' . $from . '&to=' . $to ), $ee_trail );
            } else {
                $title = class_exists( 'GreenOrbStatistics_PageType' ) ? GreenOrbStatistics_PageType::get_label( $page_type ) : $page_type;
                $url   = '';
                $link  = '';
            }
            $count        = (int) $row->exit_count;
            $exit_rate    = isset( $row->exit_rate_pct ) ? (float) $row->exit_rate_pct : 0.0;
            $total_views  = isset( $row->total_views ) ? (int) $row->total_views : 0;
            $exit_pages[] = array(
                'rank'        => $i + 1,
                'title'       => $title,
                'url'         => $url,
                'link'        => $link,
                'count'       => $count,
                // bar width = exit count relative to the busiest exit page, so the
                // bars visualise the volume-based sort order rather than the rate
                'bar_pct'     => $max_exit_count > 0 ? round( $count / $max_exit_count * 100, 1 ) : 0,
                'exit_rate'   => $exit_rate,
                'total_views' => $total_views,
            );
        }

        // Stat card values
        $top_entry_title      = ! empty( $entry_pages ) ? $entry_pages[0]['title']    : '—';
        $top_entry_count      = ! empty( $entry_pages ) ? $entry_pages[0]['count']    : 0;
        // "Highest Exit Rate" headlines the page with the largest exit rate AMONG
        // pages with enough views to be meaningful — decoupled from the table's
        // volume sort so a high-traffic leaky page surfaces, not a 1-view fluke.
        $top_exit_title = '—';
        $top_exit_rate  = 0.0;
        foreach ( $exit_pages as $ep ) {
            if ( $ep['total_views'] >= $min_exit_rate_views && $ep['exit_rate'] > $top_exit_rate ) {
                $top_exit_rate  = $ep['exit_rate'];
                $top_exit_title = $ep['title'];
            }
        }
        $total_entry_sessions = $session_metrics->total_sessions;
        $bounce_rate          = $session_metrics->bounce_rate;

        $registry = array(
            'stat_cards'        => array( 'label' => 'Summary Cards',      'can_hide' => false, 'default_order' => 1 ),
            'explainer'         => array( 'label' => 'How to Read This',   'can_hide' => true,  'default_order' => 2 ),
            'entry_exit_tables' => array( 'label' => 'Entry & Exit Tables', 'can_hide' => false, 'default_order' => 3 ),
        );
        $user_layout = GreenOrbStatistics_Layout_Helper::get_user_layout( 'entry_exit', $registry );
        GreenOrbStatistics_Layout_Helper::enqueue( 'entry_exit' );

        GreenOrbStatistics_View::page( 'reports/entry-exit', array(
            'breadcrumbs'      => $ee_crumbs,
            'breadcrumb_title' => 'Entry & Exit',
            'range'       => $range,
            'from'        => $from,
            'to'          => $to,
            'range_label' => $range_label,
            'current_url' => $current_url,
            'back_url'    => $back_url,
            'no_data'     => $no_data,
            'entry_pages' => $entry_pages,
            'exit_pages'  => $exit_pages,
            'top_entry_title'      => $top_entry_title,
            'top_entry_count'      => $top_entry_count,
            'top_exit_title'       => $top_exit_title,
            'top_exit_rate'        => $top_exit_rate,
            'total_entry_sessions' => $total_entry_sessions,
            'bounce_rate'          => $bounce_rate,
            'layout_order'         => $user_layout['order'],
            'layout_hidden'        => $user_layout['hidden'],
            'layout_registry'      => $registry,
            'layout_widths'        => $user_layout['widths'],
            'layout_visible_rows'  => $user_layout['visible_rows'],
        ) );
    }


    // ── User Journeys ────────────────────────────────────────────────────────

    public static function render_journeys(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) {
            wp_die( esc_html__( 'You do not have permission to view this page.', 'greenorb-statistics' ) );
        }

        $rp          = GreenOrbStatistics_View::get_range_from_request();
        $range       = $rp['range'];
        $custom_from = $rp['from'];
        $custom_to   = $rp['to'];
        list( $from, $to, $range_label ) = self::resolve_range( $range, $custom_from, $custom_to );

        // ── Top-paths table sorting ───────────────────────────────────────
        $allowed_p_orderby = array( 'route', 'pages', 'visitors', 'count', 'ratio' );
        $p_orderby = isset( $_GET['p_orderby'] ) ? sanitize_key( wp_unslash( $_GET['p_orderby'] ) ) : 'count';
        if ( ! in_array( $p_orderby, $allowed_p_orderby, true ) ) $p_orderby = 'count';
        $p_order   = isset( $_GET['p_order'] ) && strtoupper( sanitize_text_field( wp_unslash( $_GET['p_order'] ) ) ) === 'ASC' ? 'ASC' : 'DESC';

        // ── Data ─────────────────────────────────────────────────────────
        $summary   = GreenOrbStatistics_Database::get_journey_summary( $from, $to );
        $raw_paths = GreenOrbStatistics_Database::get_top_paths( $from, $to );

        $summary->avg_duration_fmt = self::format_duration(
            $summary->avg_duration_seconds > 0 ? $summary->avg_duration_seconds : null
        );

        // Pre-compute breadcrumb trail so the per-row View link can stamp it.
        $jny_current_url = admin_url( 'admin.php?page=greenorb-journeys' );
        $jny_crumbs      = GreenOrbStatistics_Breadcrumbs::get_incoming();
        $jny_out_trail   = GreenOrbStatistics_Breadcrumbs::append( $jny_crumbs, 'greenorb-journeys', 'Journeys', $jny_current_url );

        // Resolve path tokens to labels/URLs.
        $path_rows = array();
        foreach ( $raw_paths as $path_key => $path_count ) {

            $tokens = explode( "\x00", $path_key );
            $steps  = array();
            foreach ( $tokens as $token ) {
                list( $tok_post_id, $tok_page_type ) = array_pad( explode( ':', $token, 2 ), 2, '' );
                $tok_post_id = (int) $tok_post_id;
                $full_title  = '';
                $step_url    = '';

                if ( $tok_page_type === 'single' ) {
                    $step_post  = $tok_post_id ? get_post( $tok_post_id ) : null;
                    $full_title = $step_post ? $step_post->post_title : "Post #{$tok_post_id}";
                    $step_url   = $tok_post_id ? (string) get_permalink( $tok_post_id ) : '';
                } else {
                    $full_title = GreenOrbStatistics_PageType::get_label( $tok_page_type );
                    $step_url   = (string) ( GreenOrbStatistics_PageType::get_archive_url( $tok_page_type ) ?? '' );
                }

                $label   = mb_strlen( $full_title ) > 40 ? mb_substr( $full_title, 0, 39 ) . '…' : $full_title;
                $steps[] = array(
                    'label'      => $label,
                    'full_title' => $full_title,
                    'url'        => filter_var( $step_url, FILTER_VALIDATE_URL ) ? $step_url : '',
                );
            }
            $visitors    = $path_count['visitors'];
            $sessions    = $path_count['sessions'];

            // URL-safe route signature: comma-joined tokens (post_id:page_type).
            $route_param = implode( ',', $tokens );
            $journey_url = GreenOrbStatistics_Breadcrumbs::stamp(
                admin_url( 'admin.php?page=greenorb-journey-detail' )
                . '&route=' . urlencode( $route_param )
                . '&range=' . urlencode( $range )
                . '&from='  . $from
                . '&to='    . $to,
                $jny_out_trail
            );

            $path_rows[] = array(
                'steps'        => $steps,
                'sessions'     => $sessions,
                'visitors'     => $visitors,
                'ratio'        => $visitors > 0 ? round( $sessions / $visitors, 1 ) : 0.0,
                'journey_url'  => $journey_url,
            );
        }

        // Sort path_rows.
        if ( $p_orderby === 'route' ) {
            usort( $path_rows, function( $a, $b ) use ( $p_order ) {
                $ak  = implode( ' > ', array_column( $a['steps'], 'full_title' ) );
                $bk  = implode( ' > ', array_column( $b['steps'], 'full_title' ) );
                $cmp = strcmp( $ak, $bk );
                return $p_order === 'ASC' ? $cmp : -$cmp;
            } );
        } elseif ( $p_orderby === 'pages' ) {
            usort( $path_rows, function( $a, $b ) use ( $p_order ) {
                $cmp = count( $a['steps'] ) <=> count( $b['steps'] );
                return $p_order === 'ASC' ? $cmp : -$cmp;
            } );
        } elseif ( $p_orderby === 'visitors' ) {
            usort( $path_rows, function( $a, $b ) use ( $p_order ) {
                $cmp = $a['visitors'] <=> $b['visitors'];
                return $p_order === 'ASC' ? $cmp : -$cmp;
            } );
        } elseif ( $p_orderby === 'ratio' ) {
            usort( $path_rows, function( $a, $b ) use ( $p_order ) {
                $cmp = $a['ratio'] <=> $b['ratio'];
                return $p_order === 'ASC' ? $cmp : -$cmp;
            } );
        } else {
            usort( $path_rows, function( $a, $b ) use ( $p_order ) {
                $cmp = $a['sessions'] <=> $b['sessions'];
                return $p_order === 'ASC' ? $cmp : -$cmp;
            } );
        }

        $current_url = $jny_current_url;
        $base_url    = $current_url . '&range=' . urlencode( $range ) . '&from=' . $from . '&to=' . $to
                     . '&p_orderby=' . $p_orderby . '&p_order=' . $p_order;
        $p_sort_base = $current_url . '&range=' . urlencode( $range ) . '&from=' . $from . '&to=' . $to;

        GreenOrbStatistics_View::page( 'reports/journeys', array(
            'breadcrumbs'        => $jny_crumbs,
            'breadcrumb_title'   => 'Journeys',
            'range'              => $range,
            'from'               => $from,
            'to'                 => $to,
            'range_label'        => $range_label,
            'current_url'        => $current_url,
            'base_url'           => $base_url,
            'p_orderby'          => $p_orderby,
            'p_order'            => $p_order,
            'p_sort_base'        => $p_sort_base,
            'summary'            => $summary,
            'path_rows'          => $path_rows,
        ) );
    }


    // ── Sessions List ────────────────────────────────────────────────────────

    public static function render_sessions_list(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) {
            wp_die( esc_html__( 'You do not have permission to view this page.', 'greenorb-statistics' ) );
        }

        // ── Parameters ────────────────────────────────────────────────────
        $rp          = GreenOrbStatistics_View::get_range_from_request();
        $range       = $rp['range'];
        $custom_from = $rp['from'];
        $custom_to   = $rp['to'];
        list( $from, $to, $range_label ) = self::resolve_range( $range, $custom_from, $custom_to );

        $per_page   = 50;
        $current_pg = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
        $offset     = ( $current_pg - 1 ) * $per_page;

        // ── Sorting ──────────────────────────────────────────────────────
        $orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'started_at';
        $order   = isset( $_GET['order'] ) && strtoupper( sanitize_text_field( wp_unslash( $_GET['order'] ) ) ) === 'ASC' ? 'ASC' : 'DESC';

        // ── Filters ──────────────────────────────────────────────────────
        $device_filter = isset( $_GET['device'] ) ? sanitize_key( wp_unslash( $_GET['device'] ) ) : '';
        if ( ! in_array( $device_filter, array( 'desktop', 'mobile', 'tablet', '' ), true ) ) {
            $device_filter = '';
        }
        $bounce_filter = isset( $_GET['bounce'] ) ? sanitize_key( wp_unslash( $_GET['bounce'] ) ) : '';
        if ( ! in_array( $bounce_filter, array( '1', '0', '' ), true ) ) {
            $bounce_filter = '';
        }

        // ── Data ─────────────────────────────────────────────────────────
        // Cards mirror the active filter pills — a "Bounced" view shows that
        // cohort's own count/pages/duration (bounce rate stays period-wide).
        $metrics    = GreenOrbStatistics_Database::get_session_metrics( $from, $to, $device_filter, $bounce_filter );
        $total      = GreenOrbStatistics_Database::count_sessions_list( $from, $to, $device_filter, $bounce_filter );
        $total_pgs  = max( 1, (int) ceil( $total / $per_page ) );
        $sessions   = GreenOrbStatistics_Database::get_sessions_list( $from, $to, $per_page, $offset, $orderby, $order, $device_filter, $bounce_filter );

        // ── URLs ─────────────────────────────────────────────────────────
        $current_url = admin_url( 'admin.php?page=greenorb-sessions' );
        $qs_period   = '&range=' . urlencode( $range ) . '&from=' . $from . '&to=' . $to;
        $qs_filters  = ( $device_filter ? '&device=' . $device_filter : '' ) . ( $bounce_filter !== '' ? '&bounce=' . $bounce_filter : '' );
        $base_url    = $current_url . $qs_period . '&orderby=' . $orderby . '&order=' . $order . $qs_filters;
        $sort_base   = $current_url . $qs_period . $qs_filters;
        $filter_base = $current_url . $qs_period . '&orderby=' . $orderby . '&order=' . $order;

        // ── Breadcrumbs ──────────────────────────────────────────────────
        $sl_crumbs    = GreenOrbStatistics_Breadcrumbs::get_incoming();
        $sl_out_trail = GreenOrbStatistics_Breadcrumbs::append( $sl_crumbs, 'greenorb-sessions', 'Sessions', $current_url );

        // ── Pre-process rows ─────────────────────────────────────────────
        $device_icons = array( 'mobile' => '📱', 'tablet' => '⬜', 'desktop' => '🖥️' );
        $ref_icons    = array( 'search' => '🔍', 'social' => '📣', 'ai' => '🤖', 'other' => '🔗' );

        $processed = array();
        foreach ( $sessions as $i => $row ) {
            $device     = strtolower( $row->device_type ?? 'unknown' );
            $ref_type   = strtolower( $row->referrer_type ?? '' );
            // engaged_seconds is real visible time; is_engaged reflects the full
            // engagement rule (pages OR time OR scroll) — see sessions_engagement_sql().
            $duration   = (int) ( $row->engaged_seconds ?? 0 );
            $is_engaged = ! empty( $row->is_engaged );
            $sl_pages   = (int) $row->page_count;

            $country_html = $row->country_code
                ? self::flag_emoji( $row->country_code ) . ' ' . esc_html( GreenOrbStatistics_Geo_Detector::get_country_name( $row->country_code ) )
                : '<span class="greenorb-muted-em">—</span>';

            $source_html = '';
            if ( $row->referrer_host ) {
                $source_label = ( $ref_icons[ $ref_type ] ?? '🔗' ) . ' ' . esc_html( $row->referrer_host );
                $source_html  = self::referrer_link( $row->referrer_host, $source_label );
            } else {
                $source_html = '<span class="greenorb-muted-em">Direct</span>';
            }

            $entry_label = '';
            if ( $row->entry_url ) {
                $path        = wp_parse_url( $row->entry_url, PHP_URL_PATH ) ?: '/';
                $entry_label = mb_strlen( $path ) > 40 ? mb_substr( $path, 0, 39 ) . '…' : $path;
            }

            $detail_url = GreenOrbStatistics_Breadcrumbs::stamp(
                admin_url( 'admin.php?page=greenorb-session-detail&session_id=' . urlencode( $row->session_token )
                    . '&back_page=greenorb-sessions' . $qs_period ),
                $sl_out_trail
            );

            // The chip must carry the SAME outgoing trail as the session link:
            // without a stamped URL visitor_chip_html() falls back to a bare
            // visitor-detail link, which starts a fresh trail and loses the
            // "> Sessions" step on the way in.
            $sl_visitor_url = ( $row->visitor_hash ?? '' ) !== ''
                ? GreenOrbStatistics_Breadcrumbs::stamp(
                    admin_url( 'admin.php?page=greenorb-visitor-detail&hash=' . rawurlencode( (string) $row->visitor_hash )
                        . $qs_period ),
                    $sl_out_trail
                )
                : '';

            $processed[] = array(
                'row_num'      => $offset + $i + 1,
                // Shared coloured visitor chip — links to the visitor's profile.
                'visitor_chip' => self::visitor_chip_html( $row->visitor_hash ?? '', 0, $sl_visitor_url ),
                'started_date' => greenorb_statistics_local_time( 'M j, Y', strtotime( $row->started_at ) ),
                'started_time' => greenorb_statistics_local_time( 'H:i', strtotime( $row->started_at ) ),
                'duration_fmt' => $duration > 0 ? self::format_duration( $duration ) : '<span class="greenorb-muted-em">—</span>',
                'page_count'   => $sl_pages,
                // Multiple views but only one DISTINCT page (is_bounce is
                // distinct-page based) = refreshes of the same page. Flagged so
                // the table can explain why "3 pages" can still be a bounce.
                'same_page'    => ! empty( $row->is_bounce ) && $sl_pages > 1,
                'is_engaged'   => $is_engaged,
                // Sits under the Engaged/Bounce badge: engagement says whether the
                // session meant anything, the input chip says whether a person was
                // even there. Read together they separate real visits from automation.
                'input_chip'   => self::input_signal_chip(
                    (int) ( $row->human_input ?? 0 ) === 1,
                    (int) ( $row->has_play ?? 0 ) === 1,
                    true
                ),
                'device_icon'  => $device_icons[ $device ] ?? '?',
                'device_label' => ucfirst( $device ),
                'browser'      => ucfirst( $row->browser ?? '' ),
                'country_html' => $country_html,
                'source_html'  => $source_html,
                'entry_label'  => $entry_label,
                'detail_url'   => $detail_url,
            );
        }

        $registry = array(
            'stat_cards'      => array( 'label' => 'Summary Cards',  'can_hide' => false, 'default_order' => 1 ),
            'sessions_table'  => array( 'label' => 'Sessions Table', 'can_hide' => false, 'default_order' => 2 ),
        );
        $user_layout = GreenOrbStatistics_Layout_Helper::get_user_layout( 'sessions', $registry );
        GreenOrbStatistics_Layout_Helper::enqueue( 'sessions' );

        GreenOrbStatistics_View::page( 'reports/sessions-list', array(
            'breadcrumbs'        => $sl_crumbs,
            'breadcrumb_title'   => 'Sessions',
            'range'              => $range,
            'from'               => $from,
            'to'                 => $to,
            'range_label'        => $range_label,
            'current_url'        => $current_url,
            'base_url'           => $base_url,
            'sort_base'          => $sort_base,
            'filter_base'        => $filter_base,
            'total'              => $total,
            'total_pgs'          => $total_pgs,
            'current_pg'         => $current_pg,
            'orderby'            => $orderby,
            'order'              => $order,
            'device_filter'      => $device_filter,
            'bounce_filter'      => $bounce_filter,
            'metrics'            => $metrics,
            'sessions'           => $processed,
            'layout_order'       => $user_layout['order'],
            'layout_hidden'      => $user_layout['hidden'],
            'layout_registry'    => $registry,
            'layout_widths'      => $user_layout['widths'],
            'layout_visible_rows' => $user_layout['visible_rows'],
        ) );
    }


    // ── Session Detail ───────────────────────────────────────────────────────

    public static function render_session_detail(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) {
            wp_die( esc_html__( 'You do not have permission to view this page.', 'greenorb-statistics' ) );
        }

        $session_id = isset( $_GET['session_id'] ) ? sanitize_text_field( wp_unslash( $_GET['session_id'] ) ) : '';
        $back_range = isset( $_GET['back_range'] ) ? sanitize_key( wp_unslash( $_GET['back_range'] ) ) : '7days';
        $from       = isset( $_GET['from'] )       ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
        $to         = isset( $_GET['to'] )         ? sanitize_text_field( wp_unslash( $_GET['to'] ) )   : '';
        $back_page  = isset( $_GET['back_page'] )  ? sanitize_key( wp_unslash( $_GET['back_page'] ) ) : 'greenorb-journeys';
        if ( ! in_array( $back_page, array( 'greenorb-journeys', 'greenorb-sessions', 'greenorb-journey-detail' ), true ) ) {
            $back_page = 'greenorb-journeys';
        }

        if ( ! $session_id ) {
            echo '<div class="wrap"><p>No session specified.</p></div>';
            return;
        }

        $steps    = GreenOrbStatistics_Database::get_session_flow( $session_id );
        $back_url = admin_url( 'admin.php?page=' . $back_page . '&range=' . urlencode( $back_range ) . '&from=' . $from . '&to=' . $to );
        // Preserve the journey route when returning to the Journey Detail page.
        if ( $back_page === 'greenorb-journey-detail' ) {
            $back_route = isset( $_GET['route'] ) ? sanitize_text_field( wp_unslash( $_GET['route'] ) ) : '';
            if ( $back_route !== '' ) {
                $back_url .= '&route=' . urlencode( $back_route );
            }
        }
        $back_labels = array(
            'greenorb-sessions'       => 'Sessions',
            'greenorb-journey-detail' => 'Journey Detail',
            'greenorb-journeys'       => 'Journeys',
        );
        // No ?? fallback: $back_page is whitelisted to exactly these three keys
        // a few lines above, so a default here would be unreachable code that
        // reads like a safety net.
        $back_label = $back_labels[ $back_page ];
        $sd_crumbs  = GreenOrbStatistics_Breadcrumbs::get_incoming();
        $sd_trail   = GreenOrbStatistics_Breadcrumbs::append( $sd_crumbs, 'greenorb-session-detail', 'Session Detail' );

        if ( empty( $steps ) ) {
            echo '<div class="wrap greenorb-wrap"><p><a href="' . esc_url( $back_url ) . '">&larr; Back to ' . esc_html( $back_label ) . '</a></p><p>Session not found.</p></div>';
            return;
        }

        $first       = reset( $steps );
        $last        = end( $steps );

        // ── Session context (device, location, referrer) ──────────────────────
        $sd_device        = ucfirst( strtolower( $first->device_type ?? 'unknown' ) );
        $sd_browser       = ucfirst( $first->browser ?? 'unknown' );
        $sd_os            = ucfirst( $first->os_name ?? '' );
        $sd_country_code  = $first->country_code ?? '';
        $sd_country_name  = GreenOrbStatistics_Geo_Detector::get_country_name( $first->country_code ?? '' );
        $sd_referrer      = $first->referrer_host ?? '';
        $sd_referrer_type = $first->referrer_type ?? '';
        $sd_flag          = $sd_country_code ? self::flag_emoji( $sd_country_code ) : '';

        $device_icons = array( 'mobile' => '📱', 'tablet' => '⬜', 'desktop' => '🖥️' );
        $ref_icons    = array( 'search' => '🔍', 'social' => '📣', 'ai' => '🤖', 'other' => '🔗' );

        $sd_meta_parts = array();
        if ( $sd_country_code ) {
            $sd_meta_parts[] = '<span>' . $sd_flag . ' ' . esc_html( $sd_country_name ?: $sd_country_code ) . '</span>';
        }
        $sd_dv_key = strtolower( $first->device_type ?? '' );
        $sd_meta_parts[] = '<span>' . ( $device_icons[ $sd_dv_key ] ?? '?' ) . ' ' . esc_html( $sd_device ) . '</span>';
        $sd_meta_parts[] = '<span>🌐 ' . esc_html( $sd_browser ) . ( $sd_os ? ' / ' . esc_html( $sd_os ) : '' ) . '</span>';
        if ( $sd_referrer ) {
            $sd_ref_label    = ( $ref_icons[ $sd_referrer_type ] ?? '🔗' ) . ' ' . esc_html( $sd_referrer );
            $sd_meta_parts[] = '<span>' . self::referrer_link( $sd_referrer, $sd_ref_label ) . '</span>';
        } else {
            $sd_meta_parts[] = '<span class="greenorb-sd-direct-ref">direct / no referrer</span>';
        }
        $sd_meta_html = implode( '', $sd_meta_parts );

        // ── Pre-fetch events keyed by visit id ────────────────────────────────
        $sd_visit_ids       = array_map( fn( $s ) => (int) $s->id, $steps );
        $sd_events_by_visit = ( class_exists( 'GreenOrbStatistics_Events' ) && ! empty( $sd_visit_ids ) )
            ? GreenOrbStatistics_Events::get_events_for_visits( $sd_visit_ids )
            : array();
        $started_at  = strtotime( $first->visited_at );
        $visitor_url = GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-visitor-detail&hash=' . urlencode( $first->visitor_hash ?? '' ) . '&back_range=' . urlencode( $back_range ) ), $sd_trail );
        $page_count  = count( $steps );

        $span_end = strtotime( $last->visited_at );
        foreach ( $steps as $step ) {
            if ( ! empty( $step->last_active_at ) ) {
                $la = strtotime( $step->last_active_at );
                if ( $la > $span_end ) {
                    $span_end = $la;
                }
            } elseif ( $step->duration_seconds !== null && (int) $step->duration_seconds > 0 ) {
                $candidate = strtotime( $step->visited_at ) + (int) $step->duration_seconds;
                if ( $candidate > $span_end ) {
                    $span_end = $candidate;
                }
            }
        }
        $total_dur = max( 0, $span_end - $started_at );

        $engaged_sec     = 0;
        $has_any_engaged = false;
        foreach ( $steps as $step ) {
            if ( $step->duration_seconds !== null ) {
                $engaged_sec    += (int) $step->duration_seconds;
                $has_any_engaged = true;
            } elseif ( ! empty( $step->last_active_at ) ) {
                $dur = max( 0, strtotime( $step->last_active_at ) - strtotime( $step->visited_at ) );
                $engaged_sec    += $dur;
                $has_any_engaged = true;
            }
        }

        // Cosmetic clamp: engaged can exceed span when the visitor has the same
        // site open in two side-by-side windows (both report document.hidden=false).
        // The underlying per-page durations are still stored correctly; this only
        // prevents the "8 min engaged out of 5 min span" display contradiction.
        if ( $engaged_sec > $total_dur ) {
            $engaged_sec = $total_dur;
        }

        $prev_time       = null;
        $processed_steps = array();
        $total_steps     = count( $steps );
        foreach ( $steps as $step_idx => $step ) {
            $post_id   = (int) $step->post_id;
            $page_type = $step->page_type ?? 'single';
            if ( $page_type === 'single' && $post_id > 0 ) {
                $title    = $step->post_title ?: get_the_title( $post_id ) ?: '(deleted)';
                $page_url = get_permalink( $post_id ) ?: '';
                $detail   = GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-post-detail&post_id=' . $post_id . '&range=' . urlencode( $back_range ) . '&from=' . $from . '&to=' . $to ), $sd_trail );
            } else {
                $title    = class_exists( 'GreenOrbStatistics_PageType' ) ? GreenOrbStatistics_PageType::get_label( $page_type ) : $page_type;
                $page_url = '';
                $detail   = '';
            }
            $step_time = strtotime( $step->visited_at );
            $gap       = $prev_time !== null ? max( 0, $step_time - $prev_time ) : null;
            $prev_time = $step_time;
            // Entry = first step in chronological order; exit = last step.
            // Previously derived from is_entry/is_exit DB columns (now dropped).
            $is_entry  = ( $step_idx === 0 );
            $is_exit   = ( $step_idx === $total_steps - 1 );
            $dur       = isset( $step->duration_seconds ) && $step->duration_seconds !== null ? (int) $step->duration_seconds : null;

            if ( $is_entry && $is_exit ) $icon = '🔄';
            elseif ( $is_entry )         $icon = '🟢';
            elseif ( $is_exit )          $icon = '🔴';
            else                         $icon = '&rarr;';

            // Event chips for this step
            $event_chips   = array();
            $v_events      = $sd_events_by_visit[ (int) $step->id ] ?? array();
            $ev_plays      = array();
            $ev_downloads  = array();
            $ev_outbound   = array();
            $ev_affiliates = array();
            $ev_clicks     = array();
            $ev_scrolls    = array();
            foreach ( $v_events as $ev ) {
                switch ( $ev->event_type ) {
                    case 'play':      $ev_plays[]      = $ev; break;
                    case 'download':  $ev_downloads[]  = $ev; break;
                    case 'outbound':  $ev_outbound[]   = $ev; break;
                    case 'affiliate': $ev_affiliates[] = $ev; break;
                    case 'click':     $ev_clicks[]     = $ev; break;
                    case 'scroll':    $ev_scrolls[]    = $ev; break;
                }
            }
            foreach ( $ev_plays as $ep ) {
                $ep_name = self::play_label( $ep->event_target );
                $ep_pos  = ( $ep->event_value !== null && (int) $ep->event_value > 0 ) ? ' @' . self::format_duration( (int) $ep->event_value ) : '';
                $event_chips[] = '<span class="greenorb-tl-chip greenorb-tl-chip--green" title="Played: ' . esc_attr( $ep->event_target ) . '">🎵 ' . esc_html( $ep_name . $ep_pos ) . '</span>';
            }
            foreach ( $ev_downloads as $ed ) {
                $ed_path = wp_parse_url( $ed->event_target, PHP_URL_PATH );
                $ed_name = $ed_path ? basename( $ed_path ) : $ed->event_target;
                $event_chips[] = '<span class="greenorb-tl-chip" title="Downloaded: ' . esc_attr( $ed->event_target ) . '">⬇️ ' . esc_html( $ed_name ) . '</span>';
            }
            foreach ( $ev_outbound as $eo ) {
                $eo_host = wp_parse_url( $eo->event_target, PHP_URL_HOST ) ?: $eo->event_target;
                $event_chips[] = '<a class="greenorb-ext-link" href="' . esc_url( $eo->event_target ) . '" target="_blank" rel="noopener noreferrer"><span class="greenorb-tl-chip greenorb-tl-chip--grey" title="Clicked outbound: ' . esc_attr( $eo->event_target ) . '">🔗 ' . esc_html( $eo_host ) . '</span></a>';
            }
            foreach ( $ev_affiliates as $ea ) {
                $ea_path = wp_parse_url( $ea->event_target, PHP_URL_PATH ) ?: $ea->event_target;
                $event_chips[] = '<span class="greenorb-tl-chip greenorb-tl-chip--green" title="Clicked affiliate: ' . esc_attr( $ea->event_target ) . '">💰 ' . esc_html( $ea_path ) . '</span>';
            }
            // Tracked clicks are grouped by label: a visitor who hits the same
            // button five times should read as one chip carrying a count, not
            // five identical chips crowding the row.  The tracker already drops
            // repeats inside a second, so every one of these was deliberate.
            $click_groups = array();
            foreach ( $ev_clicks as $ec ) {
                $ec_key = (string) $ec->event_target;
                if ( ! isset( $click_groups[ $ec_key ] ) ) {
                    $click_groups[ $ec_key ] = array( 'count' => 0, 'href' => self::click_href( $ec ) );
                }
                $click_groups[ $ec_key ]['count']++;
            }
            foreach ( $click_groups as $ec_target => $ec_group ) {
                $ec_text = self::click_label( (string) $ec_target );
                if ( $ec_group['count'] > 1 ) {
                    $ec_text .= ' ×' . (int) $ec_group['count'];
                }
                $ec_tip = 'Clicked: ' . (string) $ec_target
                    . ( $ec_group['href'] !== '' ? ' → ' . $ec_group['href'] : '' );
                $event_chips[] = '<span class="greenorb-tl-chip greenorb-tl-chip--blue" title="' . esc_attr( $ec_tip ) . '">👆 ' . esc_html( $ec_text ) . '</span>';
            }
            if ( ! empty( $ev_scrolls ) ) {
                $max_scroll    = max( array_map( fn( $s ) => (int) $s->event_value, $ev_scrolls ) );
                $event_chips[] = '<span class="greenorb-tl-chip greenorb-tl-chip--grey" title="Scrolled to ' . $max_scroll . '% of page">📜 ' . $max_scroll . '%</span>';
            }

            $processed_steps[] = compact( 'icon', 'title', 'page_url', 'detail', 'step_time', 'gap', 'is_entry', 'is_exit', 'dur', 'event_chips' );
        }

        GreenOrbStatistics_View::page( 'reports/session-detail', array(
            'breadcrumbs'      => $sd_crumbs,
            'breadcrumb_title' => 'Session Detail',
            'session_id'       => $session_id,
            'back_url'         => $back_url,
            'started_at'       => $started_at,
            'page_count'       => $page_count,
            'total_dur'        => $total_dur,
            'engaged_sec'      => $engaged_sec,
            'has_any_engaged'  => $has_any_engaged,
            'visitor_hash'     => $first->visitor_hash ?? '',
            'visitor_url'      => $visitor_url,
            'meta_html'        => $sd_meta_html,
            'steps'            => $processed_steps,
        ) );
    }


    // ── Journey Detail ───────────────────────────────────────────────────────

    public static function render_journey_detail(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) {
            wp_die( esc_html__( 'You do not have permission to view this page.', 'greenorb-statistics' ) );
        }

        // ── Parse the route param into tokens ────────────────────────────
        $raw_route    = isset( $_GET['route'] ) ? sanitize_text_field( wp_unslash( $_GET['route'] ) ) : '';
        $route_tokens = array();
        if ( $raw_route ) {
            foreach ( explode( ',', $raw_route ) as $tok ) {
                $tok = trim( $tok );
                // Whitelist format: "<digits>:<word>" only.
                if ( preg_match( '/^\d+:[a-z0-9_-]+$/i', $tok ) ) {
                    $route_tokens[] = $tok;
                }
            }
        }

        $rp = GreenOrbStatistics_View::get_range_from_request();
        list( $from, $to, $range_label ) = self::resolve_range( $rp['range'], $rp['from'], $rp['to'] );

        $current_url = admin_url( 'admin.php?page=greenorb-journey-detail' );
        $back_url    = admin_url( 'admin.php?page=greenorb-journeys&range=' . urlencode( $rp['range'] ) . '&from=' . $from . '&to=' . $to );
        $jd_crumbs   = GreenOrbStatistics_Breadcrumbs::get_incoming();

        if ( count( $route_tokens ) < 2 ) {
            echo '<div class="wrap greenorb-wrap">';
            GreenOrbStatistics_Breadcrumbs::render( $jd_crumbs, 'Journey Detail' );
            echo '<p><a href="' . esc_url( $back_url ) . '">&larr; Back to Journeys</a></p>';
            echo '<div class="greenorb-panel"><p>No journey specified.</p></div></div>';
            return;
        }

        $detail = GreenOrbStatistics_Database::get_journey_detail( $route_tokens, $from, $to );

        if ( $detail === null ) {
            echo '<div class="wrap greenorb-wrap">';
            GreenOrbStatistics_Breadcrumbs::render( $jd_crumbs, 'Journey Detail' );
            echo '<p><a href="' . esc_url( $back_url ) . '">&larr; Back to Journeys</a></p>';
            echo '<div class="greenorb-panel"><p>No sessions matched this journey in the selected period.</p></div></div>';
            return;
        }

        // ── Resolve route tokens into label/url metadata for display ─────
        $steps_meta = array();
        foreach ( $detail['route_tokens'] as $token ) {
            list( $tok_post_id, $tok_page_type ) = array_pad( explode( ':', $token, 2 ), 2, '' );
            $tok_post_id = (int) $tok_post_id;
            $full_title  = '';
            $step_url    = '';

            if ( $tok_page_type === 'single' ) {
                $step_post  = $tok_post_id ? get_post( $tok_post_id ) : null;
                $full_title = $step_post ? $step_post->post_title : "Post #{$tok_post_id}";
                $step_url   = $tok_post_id ? (string) get_permalink( $tok_post_id ) : '';
            } else {
                $full_title = GreenOrbStatistics_PageType::get_label( $tok_page_type );
                $step_url   = (string) ( GreenOrbStatistics_PageType::get_archive_url( $tok_page_type ) ?? '' );
            }

            $label = mb_strlen( $full_title ) > 40 ? mb_substr( $full_title, 0, 39 ) . '…' : $full_title;
            $steps_meta[] = array(
                'label'      => $label,
                'full_title' => $full_title,
                'url'        => filter_var( $step_url, FILTER_VALIDATE_URL ) ? $step_url : '',
            );
        }

        // ── Enrich funnel rows with the resolved labels ──────────────────
        $max_reached = $detail['funnel'][ 0 ]['reached'] ?? 1;
        if ( $max_reached < 1 ) $max_reached = 1;
        foreach ( $detail['funnel'] as $i => &$f ) {
            $f['label']      = $steps_meta[ $i ]['label'];
            $f['full_title'] = $steps_meta[ $i ]['full_title'];
            $f['url']        = $steps_meta[ $i ]['url'];
            $f['bar_pct']    = (int) round( $f['reached'] / $max_reached * 100 );
        }
        unset( $f );

        // ── Resolve referrer IDs to host/type via a single grouped lookup ──
        $referrer_ids   = array_keys( $detail['referrer_ids'] );
        $ref_lookup     = array();
        if ( ! empty( $referrer_ids ) ) {
            global $wpdb;
            $ref_table = $wpdb->prefix . 'greenorb_statistics_referrers';
            $in_list   = implode( ',', array_map( 'intval', $referrer_ids ) );
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- in_list is sanitised intvals
            $rows = $wpdb->get_results( "SELECT id, referrer_host, referrer_type FROM `{$ref_table}` WHERE id IN ({$in_list})" );
            foreach ( $rows as $r ) {
                $ref_lookup[ (int) $r->id ] = array( 'host' => $r->referrer_host, 'type' => $r->referrer_type );
            }
        }

        $referrer_rows = array();
        foreach ( $detail['referrer_ids'] as $rid => $count ) {
            $rid = (int) $rid;
            if ( $rid === 0 || ! isset( $ref_lookup[ $rid ] ) ) {
                $referrer_rows[] = array(
                    'host'  => '',
                    'type'  => 'direct',
                    'label' => 'Direct / none',
                    'count' => (int) $count,
                );
            } else {
                $referrer_rows[] = array(
                    'host'  => $ref_lookup[ $rid ]['host'],
                    'type'  => $ref_lookup[ $rid ]['type'],
                    'label' => $ref_lookup[ $rid ]['host'],
                    'count' => (int) $count,
                );
            }
        }
        // Collapse any duplicate "direct" rows (referrer_id 0 + missing lookups).
        $collapsed = array();
        foreach ( $referrer_rows as $rr ) {
            $key = $rr['type'] === 'direct' ? 'direct' : $rr['host'];
            if ( isset( $collapsed[ $key ] ) ) {
                $collapsed[ $key ]['count'] += $rr['count'];
            } else {
                $collapsed[ $key ] = $rr;
            }
        }
        $referrer_rows = array_values( $collapsed );
        usort( $referrer_rows, fn( $a, $b ) => $b['count'] <=> $a['count'] );
        $referrer_rows = array_slice( $referrer_rows, 0, 8 );

        // ── Country rows ─────────────────────────────────────────────────
        $country_rows = array();
        foreach ( $detail['countries'] as $code => $count ) {
            $country_rows[] = array(
                'code'  => $code,
                'flag'  => self::flag_emoji( $code ),
                'name'  => GreenOrbStatistics_Geo_Detector::get_country_name( $code ) ?: $code,
                'count' => (int) $count,
            );
        }
        $country_rows = array_slice( $country_rows, 0, 8 );

        // ── Sample session rows ──────────────────────────────────────────
        $jd_trail   = GreenOrbStatistics_Breadcrumbs::append(
            $jd_crumbs,
            'greenorb-journey-detail',
            'Journey Detail',
            $current_url . '&route=' . urlencode( $raw_route ) . '&range=' . urlencode( $rp['range'] ) . '&from=' . $from . '&to=' . $to
        );
        $device_icons = array( 'mobile' => '📱', 'tablet' => '⬜', 'desktop' => '🖥️' );

        $sample_rows = array();
        foreach ( $detail['sample_sessions'] as $s ) {
            $detail_url = GreenOrbStatistics_Breadcrumbs::stamp(
                admin_url( 'admin.php?page=greenorb-session-detail&session_id=' . urlencode( $s->session_id )
                    . '&back_page=greenorb-journey-detail&back_range=' . urlencode( $rp['range'] )
                    . '&from=' . $from . '&to=' . $to
                    . '&route=' . urlencode( $raw_route ) ),
                $jd_trail
            );

            $country_html = $s->country_code
                ? self::flag_emoji( $s->country_code ) . ' ' . esc_html( GreenOrbStatistics_Geo_Detector::get_country_name( $s->country_code ) ?: $s->country_code )
                : '<span class="greenorb-muted-em">—</span>';

            $device = strtolower( $s->device_type ?? '' );
            $sample_rows[] = array(
                'started_fmt'  => greenorb_statistics_local_time( 'M j, Y H:i', strtotime( $s->started_at ) ),
                'pages'        => (int) $s->total_pages,
                'device_icon'  => $device_icons[ $device ] ?? '?',
                'device_label' => ucfirst( $device ),
                'country_html' => $country_html,
                'visitor_short'=> $s->visitor_hash ? substr( $s->visitor_hash, 0, 8 ) . '…' : '',
                'detail_url'   => $detail_url,
            );
        }

        GreenOrbStatistics_View::page( 'reports/journey-detail', array(
            'breadcrumbs'      => $jd_crumbs,
            'breadcrumb_title' => 'Journey Detail',
            'range'            => $rp['range'],
            'from'             => $from,
            'to'               => $to,
            'range_label'      => $range_label,
            'back_url'         => $back_url,
            'steps_meta'       => $steps_meta,
            'total_sessions'   => $detail['total_sessions'],
            'exact_sessions'   => $detail['exact_sessions'],
            'unique_visitors'  => $detail['unique_visitors'],
            'avg_route_dur'    => $detail['avg_route_dur'],
            'ratio'            => $detail['unique_visitors'] > 0
                ? round( $detail['total_sessions'] / $detail['unique_visitors'], 1 )
                : 0.0,
            'funnel'           => $detail['funnel'],
            'devices'          => $detail['devices'],
            'referrer_rows'    => $referrer_rows,
            'country_rows'     => $country_rows,
            'sample_rows'      => $sample_rows,
        ) );
    }


}

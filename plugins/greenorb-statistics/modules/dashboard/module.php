<?php
/**
 * GreenOrbStatistics — Dashboard Module
 *
 * Adds two at-a-glance surfaces to the WordPress admin:
 *
 *   1. Dashboard Widget  (Dashboard → Home)
 *      Quick 7-day traffic summary with stat cards, today's count,
 *      top-5 posts bar chart, and a link to full reports.
 *      Respects the greenorb_statistics_view_stats capability.
 *
 *   2. Post Metabox  (Post edit screen — classic editor and Gutenberg)
 *      Inline per-post analytics showing all-time views, this week,
 *      this month, and a 14-day SVG sparkline. Only shown on published
 *      posts. Respects the greenorb_statistics_view_stats capability.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// phpcs:disable WordPress.DateTime.RestrictedFunctions.date_date -- date() here is intentional site-local calendar arithmetic: range bounds are derived from current_time()/strtotime() and must align with the site-local day-buckets used for stored visit data; gmdate() (UTC) would shift the buckets by a day near midnight.

class GreenOrbStatistics_Dashboard_Module implements GreenOrbStatistics_Module {

    public static function activate(): void {}
    public static function deactivate(): void {}

    public static function init(): void {
        add_action( 'wp_dashboard_setup',   array( __CLASS__, 'register_dashboard_widget' ) );
        add_action( 'add_meta_boxes_post',  array( __CLASS__, 'register_metabox' ) );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_styles' ) );
    }


    // ═══════════════════════════════════════════════════════════════════════
    // DASHBOARD WIDGET
    // ═══════════════════════════════════════════════════════════════════════

    public static function register_dashboard_widget(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) return;

        wp_add_dashboard_widget(
            'greenorb_statistics_dashboard_widget',
            // The widget a client meets on their own Dashboard, which is why
            // this one matters more than the plugin's own screens.
            '📊 ' . greenorb_statistics_brand_name() . ' — Traffic Summary',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render_dashboard_widget' ), 'dashboard:widget' )
        );
    }

    public static function render_dashboard_widget(): void {
        $today      = current_time( 'Y-m-d' );
        $week_from  = date( 'Y-m-d', strtotime( $today . ' -6 days' ) );
        $prev_from  = date( 'Y-m-d', strtotime( $today . ' -13 days' ) );
        $prev_to    = date( 'Y-m-d', strtotime( $today . ' -7 days' ) );

        $week    = GreenOrbStatistics_Database::get_site_totals( $week_from, $today );
        $prev    = GreenOrbStatistics_Database::get_site_totals( $prev_from, $prev_to );
        $today_t = GreenOrbStatistics_Database::get_site_totals( $today, $today );
        $posts   = GreenOrbStatistics_Database::get_top_posts( 5, $week_from, $today, true );

        // 30-day views sparkline — shows the momentum behind the 7-day headline numbers.
        $spark_from = date( 'Y-m-d', (int) strtotime( $today . ' -29 days' ) );
        $spark_rows = GreenOrbStatistics_Database::get_daily_chart_data( $spark_from, $today );

        // Visitors active right now (within the last 5 minutes).
        $online = GreenOrbStatistics_Database::count_live_visitors( 5 );

        // Filtered-traffic receipt — bots rejected before counting this week, so
        // the widget's lower numbers carry their own explanation. Bot reasons
        // only (privacy/housekeeping exclusions are the owner's own choices).
        $filtered_bots = GreenOrbStatistics_Database::get_bot_filtered_count( $week_from, $today );
        $filtered_url  = current_user_can( GreenOrbStatistics_Capabilities::MANAGE )
            ? admin_url( 'admin.php?page=greenorb-settings' ) . '#greenorb-tab-bots'
            : '';

        $views      = (int) $week->total_views;
        $visitors   = (int) $week->unique_visitors;
        $p_views    = (int) $prev->total_views;
        $p_visitors = (int) $prev->unique_visitors;

        $cards = array(
            array(
                'label' => 'Views',
                'val'   => $views,
                'color' => 'var(--greenorb-color-primary)',
                'trend' => self::trend_html( $views, $p_views ),
            ),
            array(
                'label' => 'Unique Visitors',
                'val'   => $visitors,
                'color' => 'var(--greenorb-color-success)',
                'trend' => self::trend_html( $visitors, $p_visitors ),
            ),
        );

        // WooCommerce revenue card — active store AND this build ships the module.
        if ( GreenOrbStatistics_Module_Loader::woo_analytics_available() ) {
            $woo      = GreenOrbStatistics_Database::woo_get_overview_stats( $week_from, $today );
            $woo_prev = GreenOrbStatistics_Database::woo_get_overview_stats( $prev_from, $prev_to );
            $revenue  = (float) $woo->total_revenue;
            $orders   = (int) $woo->order_count;
            $currency = html_entity_decode( get_woocommerce_currency_symbol() );
            $cards[]  = array(
                'label'   => 'Revenue · ' . number_format( $orders ) . ' order' . ( $orders === 1 ? '' : 's' ),
                'val'     => (int) round( $revenue ),
                'display' => $currency . number_format( $revenue ),
                'color'   => 'var(--greenorb-color-accent)',
                'trend'   => self::trend_html( (int) round( $revenue ), (int) round( (float) $woo_prev->total_revenue ) ),
            );
        }

        $max_views     = ! empty( $posts ) ? max( 1, (int) $posts[0]->total_views ) : 1;
        $processed_posts = array();
        foreach ( $posts as $row ) {
            $pt = isset( $row->page_type ) ? $row->page_type : 'single';
            if ( $pt === 'single' ) {
                $wp_post = get_post( (int) $row->post_id );
                if ( ! $wp_post ) continue;
                $title = $wp_post->post_title;
                $url   = get_permalink( $wp_post->ID );
            } else {
                $title = GreenOrbStatistics_PageType::get_label( $pt );
                $url   = GreenOrbStatistics_PageType::get_archive_url( $pt );
            }
            $v               = (int) $row->total_views;
            $processed_posts[] = array(
                'title' => $title,
                'url'   => $url,
                'views' => $v,
                'pct'   => round( $v / $max_views * 100 ),
            );
        }

        GreenOrbStatistics_View::render( 'dashboard/widget', array(
            'cards'       => $cards,
            'online'      => $online,
            'spark_svg'   => self::build_sparkline( $spark_rows, $spark_from, $today ),
            'today_v'       => (int) $today_t->total_views,
            'today_uv'      => (int) $today_t->unique_visitors,
            'reports_url'   => admin_url( 'admin.php?page=greenorb-reports&range=7days' ),
            'posts'         => $processed_posts,
            'filtered_bots' => $filtered_bots,
            'filtered_url'  => $filtered_url,
        ) );
    }


    // ═══════════════════════════════════════════════════════════════════════
    // POST METABOX
    // ═══════════════════════════════════════════════════════════════════════

    public static function register_metabox( WP_Post $post ): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) return;

        add_meta_box(
            'greenorb_statistics_post_stats',
            '📊 GreenOrb Statistics',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render_metabox' ), 'dashboard:metabox' ),
            'post',
            'side',
            'default'
        );
    }

    public static function render_metabox( WP_Post $post ): void {
        // Only show stats for published posts — new/draft posts have no data
        if ( ! in_array( $post->post_status, array( 'publish', 'private' ), true ) ) {
            echo '<p class="greenorb-mb-empty">Stats will appear once this post is published.</p>';
            return;
        }

        $post_id    = $post->ID;
        $today      = current_time( 'Y-m-d' );
        $week_from  = date( 'Y-m-d', strtotime( $today . ' -6 days' ) );
        $month_from = date( 'Y-m-d', strtotime( $today . ' -29 days' ) );
        $spark_from = date( 'Y-m-d', strtotime( $today . ' -27 days' ) ); // 28-day sparkline

        $chart = GreenOrbStatistics_Database::get_post_daily_chart( $post_id, $spark_from, $today );

        GreenOrbStatistics_View::render( 'dashboard/metabox', array(
            'total'      => GreenOrbStatistics_Database::get_total_views( $post_id ),
            'week'       => GreenOrbStatistics_Database::get_views_for_range( $post_id, $week_from, $today ),
            'month'      => GreenOrbStatistics_Database::get_views_for_range( $post_id, $month_from, $today ),
            'spark_svg'  => self::build_sparkline( $chart, $spark_from, $today ),
            'detail_url' => admin_url( 'admin.php?page=greenorb-post-detail&post_id=' . $post_id ),
        ) );
    }


    // ═══════════════════════════════════════════════════════════════════════
    // SVG SPARKLINE
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * Build a filled-area SVG sparkline for a series of daily view counts.
     * Fills missing dates with zero. Returns an inline <svg> string.
     *
     * @param  array  $rows  Objects with summary_date and total_views properties.
     * @param  string $from  'Y-m-d'
     * @param  string $to    'Y-m-d'
     * @return string        Safe inline SVG markup.
     */
    private static function build_sparkline( array $rows, string $from, string $to ): string {
        // Build date-keyed map, fill every day in the range
        $days    = array();
        $cursor  = strtotime( $from );
        $end     = strtotime( $to );
        while ( $cursor <= $end ) {
            $days[ gmdate( 'Y-m-d', $cursor ) ] = 0;
            $cursor = strtotime( '+1 day', $cursor );
        }

        foreach ( $rows as $row ) {
            $date  = is_object( $row ) ? (string) $row->summary_date : (string) $row['summary_date'];
            $value = is_object( $row ) ? (int) $row->total_views     : (int) $row['total_views'];
            $date  = substr( $date, 0, 10 ); // strip time portion if present
            if ( array_key_exists( $date, $days ) ) {
                $days[ $date ] = $value;
            }
        }

        $values  = array_values( $days );

        // Both current callers pass $from as a fixed offset behind $to, so the
        // while() above always fills at least one day. That invariant is the only
        // thing standing between this and a fatal: max() on an empty array is a
        // ValueError on PHP 8 (the same trap already guarded in the referrers
        // chart), and end()/$pts[0] below would read off an empty array. Make it
        // explicit rather than assumed, so a future caller passing a user-supplied
        // — and possibly inverted — range gets no sparkline instead of a crash.
        if ( empty( $values ) ) {
            return '';
        }

        $count   = count( $values );
        $max     = max( 1, max( $values ) );
        $w       = 240;
        $h       = 48;
        $pad_x   = 2;
        $pad_y   = 4;

        // Compute (x, y) for each day
        $pts = array();
        foreach ( $values as $i => $v ) {
            $x     = $count > 1 ? $pad_x + ( $i / ( $count - 1 ) ) * ( $w - $pad_x * 2 ) : $w / 2;
            $y     = $h - $pad_y - ( $v / $max ) * ( $h - $pad_y * 2 );
            $pts[] = array( round( $x, 1 ), round( $y, 1 ) );
        }

        // Polyline string (the visible line)
        $line_pts = implode( ' ', array_map( fn( $p ) => $p[0] . ',' . $p[1], $pts ) );

        // Closed polygon for the filled area (add bottom-right, bottom-left corners)
        $area_pts   = $pts;
        $area_pts[] = array( $pts[ count( $pts ) - 1 ][0], $h );
        $area_pts[] = array( $pts[0][0], $h );
        $area_str   = implode( ' ', array_map( fn( $p ) => $p[0] . ',' . $p[1], $area_pts ) );

        // Today marker (last point)
        $last = end( $pts );

        $svg  = '<svg xmlns="http://www.w3.org/2000/svg"';
        $svg .= ' viewBox="0 0 ' . $w . ' ' . $h . '"';
        $svg .= ' class="greenorb-spark-svg" style="--greenorb-spark-h:' . $h . 'px" aria-hidden="true">';
        $svg .= '<polygon points="' . esc_attr( $area_str ) . '"'
              . ' fill="rgba(34,113,177,0.12)"/>';
        $svg .= '<polyline points="' . esc_attr( $line_pts ) . '"'
              . ' fill="none" stroke="#2271b1" stroke-width="1.75"'
              . ' stroke-linejoin="round" stroke-linecap="round"/>';
        // Today dot
        $svg .= '<circle cx="' . $last[0] . '" cy="' . $last[1] . '" r="3"'
              . ' fill="#2271b1"/>';
        $svg .= '</svg>';

        return $svg;
    }


    // ═══════════════════════════════════════════════════════════════════════
    // SHARED HELPERS
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * Render a trend indicator comparing current to previous value.
     * Returns safe HTML — callers must echo without escaping.
     */
    private static function trend_html( int $current, int $previous ): string {
        if ( $previous === 0 ) {
            return $current > 0
                ? '<span class="greenorb-dw-trend-up">new</span>'
                : '<span class="greenorb-dw-trend-flat">—</span>';
        }
        $pct = round( ( $current - $previous ) / $previous * 100 );
        if ( $pct > 0 ) return '<span class="greenorb-dw-trend-up">↑ ' . $pct . '%</span>';
        if ( $pct < 0 ) return '<span class="greenorb-dw-trend-down">↓ ' . abs( $pct ) . '%</span>';
        return '<span class="greenorb-dw-trend-flat">no change</span>';
    }

    /**
     * Enqueue metabox styles only on post edit screens.
     * The dashboard widget inlines its own styles to avoid a separate request.
     */
    public static function maybe_enqueue_styles( string $hook ): void {
        if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) return;
        // No nullsafe (?->) here — the plugin supports PHP 7.4.
        $screen = get_current_screen();
        if ( ! $screen || $screen->post_type !== 'post' ) return;
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) return;

        // All metabox styles are inlined to keep the module self-contained.
        // Registered as inline to benefit from WordPress's dependency/handle system.
        wp_register_style( 'greenorb-metabox', false, array(), GREENORB_STATISTICS_VERSION );
        wp_enqueue_style( 'greenorb-metabox' );
        wp_add_inline_style( 'greenorb-metabox', self::metabox_css() );
    }

    private static function metabox_css(): string {
        return '
        #greenorb_statistics_post_stats .inside { padding:0; margin:0; }
        .greenorb-mb { font-family:-apple-system,"Helvetica Neue",Arial,sans-serif; font-size:13px; }
        .greenorb-mb-stats { display:flex; align-items:stretch; border-bottom:1px solid #f0f0f0; }
        .greenorb-mb-stat { flex:1; text-align:center; padding:12px 4px; }
        .greenorb-mb-stat-val { font-size:20px; font-weight:700; color:#1d2327; line-height:1; }
        .greenorb-mb-stat-label { font-size:10px; color:#646970; margin-top:4px; text-transform:uppercase; letter-spacing:0.04em; }
        .greenorb-mb-stat-divider { width:1px; background:#f0f0f0; flex-shrink:0; }
        .greenorb-mb-spark-wrap { padding:10px 12px 6px; }
        .greenorb-mb-spark-label { font-size:10px; color:#646970; text-transform:uppercase; letter-spacing:0.04em; margin-bottom:5px; }
        .greenorb-mb-footer { padding:8px 12px 10px; border-top:1px solid #f0f0f0; text-align:right; }
        .greenorb-mb-footer a { font-size:12px; color:#2271b1; text-decoration:none; }
        .greenorb-mb-footer a:hover { text-decoration:underline; }
        .greenorb-mb-empty { font-size:12px; color:#999; font-style:italic; padding:8px 0; margin:0; }
        ';
    }
}

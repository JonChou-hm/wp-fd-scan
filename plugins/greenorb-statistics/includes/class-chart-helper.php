<?php
/**
 * GreenOrbStatistics_Chart_Helper
 *
 * Converts raw database rows into Chart.js-ready data structures.
 *
 * HOW RENDERING WORKS (important):
 *   Chart.js is enqueued for the footer via wp_enqueue_script().
 *   Each call to render_canvas() outputs the <canvas> element immediately
 *   but queues the chart config to be initialised in a single footer script
 *   registered via wp_add_inline_script(). This guarantees Chart.js is fully
 *   loaded before any chart is initialised, avoiding the "Chart is not defined"
 *   error that occurs when inline scripts run before the library loads.
 *
 *   Flow:
 *     1. enqueue_chartjs()   — called at top of each report page
 *     2. render_canvas()     — outputs <canvas id="X">, stores config
 *     3. WordPress footer    — Chart.js loads, then our init script runs
 *     4. init script         — loops stored configs, calls new Chart() for each
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.SlowDBQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Analytics plugin: direct, uncached queries over the plugin's custom tables are intentional. Table names come from $wpdb->prefix via *_table() helpers (never user input); every dynamic value is bound via $wpdb->prepare() with %s/%d. PreparedSQL / UnescapedDBParameter flags are false positives on that safe table interpolation; placeholder-count flags are false positives on conditionally-assembled prepare() arg lists.

class GreenOrbStatistics_Chart_Helper {

    // ── Colour palette ───────────────────────────────────────────────────────

    const COLOR_PRIMARY   = 'rgba(34, 113, 177, 1)';
    const COLOR_PRIMARY_A = 'rgba(34, 113, 177, 0.15)';
    const COLOR_ACCENT    = 'rgba(198, 77, 47, 1)';
    const COLOR_ACCENT_A  = 'rgba(198, 77, 47, 0.15)';
    const PALETTE = array(
        'rgba(34,  113, 177, 0.85)',
        'rgba(198,  77,  47, 0.85)',
        'rgba(40,  167,  69, 0.85)',
        'rgba(255, 193,   7, 0.85)',
        'rgba(111,  66, 193, 0.85)',
        'rgba(23,  162, 184, 0.85)',
        'rgba(232, 180,   0, 0.85)',
        'rgba(102, 102, 102, 0.85)',
    );

    /**
     * Pending chart configs keyed by canvas ID.
     * Populated by render_canvas(), flushed in the footer init script.
     */
    private static array $pending_charts = array();

    /** Track whether we've already registered the footer hook. */
    private static bool $footer_hook_added = false;

    /** Track whether we've already registered the compare UI script hook. */
    private static bool $compare_script_added = false;


    // ── Enqueue ──────────────────────────────────────────────────────────────

    /**
     * Enqueue Chart.js and register the footer initialisation hook.
     * Call once per page at the top of each report render method.
     */
    public static function enqueue_chartjs(): void {
        // Enqueue the bundled Chart.js library in the footer.
        // Bundled locally (not from a CDN) because WordPress.org disallows
        // offloading scripts to remote services.
        wp_enqueue_script(
            'greenorb-chartjs',
            GREENORB_STATISTICS_URL . 'assets/js/vendor/chart.umd.min.js',
            array(),
            '4.5.1',
            true  // footer = true
        );

        // Register the footer hook only once.
        // Priority 99 is intentionally very late — WordPress prints enqueued
        // scripts at priority 20 via wp_print_footer_scripts, so priority 99
        // guarantees Chart.js is already in the DOM before our init script runs.
        if ( ! self::$footer_hook_added ) {
            add_action( 'admin_print_footer_scripts', array( __CLASS__, 'flush_charts' ), 5 );
            self::$footer_hook_added = true;
        }
    }

    /**
     * Register the compare UI toggle script once per page.
     * Called by render_date_picker() on pages that show the "vs:" control.
     */
    public static function enqueue_compare_script(): void {
        if ( ! self::$compare_script_added ) {
            add_action( 'admin_print_footer_scripts', array( __CLASS__, 'flush_compare_script' ), 5 );
            self::$compare_script_added = true;
        }
    }

    /**
     * Output the compare select toggle script (show/hide custom date inputs).
     * Runs at admin_print_footer_scripts priority 5, before core prints the queue.
     */
    public static function flush_compare_script(): void {
        GreenOrbStatistics_Inline_Script::add( <<<'JS'
document.querySelectorAll( '.greenorb-compare-select' ).forEach( function( sel ) {
    var form = sel.closest( '.greenorb-compare-form' );
    if ( ! form ) return;
    var custom = form.querySelector( '.greenorb-compare-custom' );
    var apply  = form.querySelector( '.greenorb-vs-apply' );
    // With JS, preset modes apply on change; the Go button is only
    // needed to submit the custom comparison dates. Without JS the
    // button stays visible and the form posts normally.
    if ( apply && sel.value !== 'custom' ) {
        apply.style.display = 'none';
    }
    sel.addEventListener( 'change', function() {
        if ( this.value === 'custom' ) {
            if ( custom ) custom.style.display = 'inline-flex';
            if ( apply )  apply.style.display  = '';
            return;
        }
        form.submit();
    } );
} );
JS
        , 'compare-select' );
    }


    // ── Canvas output ────────────────────────────────────────────────────────

    /**
     * Output a <canvas> element and register its chart config for footer init.
     *
     * @param  string $canvas_id  Unique HTML id for the canvas
     * @param  array  $config     Chart.js config array
     * @param  string $height     CSS height for the wrapper div
     */
    public static function render_canvas( string $canvas_id, array $config, string $height = '300px' ): void {
        // Store config for footer output — do NOT inline a script here
        self::$pending_charts[ $canvas_id ] = $config;
        ?>
        <div class="greenorb-chart-wrap" style="--greenorb-chart-h:<?php echo esc_attr( $height ); ?>">
            <canvas id="<?php echo esc_attr( $canvas_id ); ?>"></canvas>
        </div>
        <?php
    }

    /**
     * Hand the collected chart configs to the enqueue API.
     *
     * Runs on admin_print_footer_scripts at priority 5. Every template has
     * finished rendering by then (so the collection is complete) but core's
     * _wp_footer_scripts, which prints the footer queue, is at priority 10 --
     * so wp_add_inline_script() still lands.
     */
    public static function flush_charts(): void {
        if ( empty( self::$pending_charts ) ) return;

        // Attached to the Chart.js handle rather than echoed, so it goes through
        // the enqueue API and is guaranteed to print immediately after the
        // library it depends on. This runs at admin_print_footer_scripts
        // priority 5 -- before core's _wp_footer_scripts at 10 prints the queue,
        // which is the window in which wp_add_inline_script() still has effect.
        wp_add_inline_script(
            'greenorb-chartjs',
            'window.greenorbStatisticsCharts = '
                . wp_json_encode( self::$pending_charts, JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
            'after'
        );
        wp_add_inline_script( 'greenorb-chartjs', "( function() {\n" . self::init_script() . "\n}() );", 'after' );

        self::$pending_charts    = array();
        self::$footer_hook_added = false;
    }

    /**
     * The chart bootstrap, as a constant string.
     *
     * Reads its configs from window.greenorbStatisticsCharts, which flush_charts()
     * emits just above it -- no PHP is interpolated into the JS itself.
     *
     * @return string
     */
    private static function init_script(): string {
        return <<<'JS'
var charts = window.greenorbStatisticsCharts || {};

// Register the vertical-line annotation plugin once per page load.
if (typeof Chart !== 'undefined' && !window._greenorbAnnotPluginReg) {
    window._greenorbAnnotPluginReg = true;
    Chart.register({
        id: 'greenorbAnnotations',
        afterDraw: function(chart) {
            var anns = chart.config.data && chart.config.data.greenorbAnnotations;
            if (!anns || !anns.length) return;
            var ctx   = chart.ctx;
            var xAxis = chart.scales['x'];
            var yAxis = chart.scales['y'];
            if (!xAxis || !yAxis) return;
            anns.forEach(function(ann) {
                var x = xAxis.getPixelForValue(ann.index);
                if (isNaN(x)) return;
                ctx.save();
                // Vertical dashed marker line
                ctx.beginPath();
                ctx.setLineDash([4, 4]);
                ctx.strokeStyle = ann.color || '#e87200';
                ctx.lineWidth = 1.5;
                ctx.moveTo(x, yAxis.top);
                ctx.lineTo(x, yAxis.bottom);
                ctx.stroke();
                // Label badge at the top of the line
                ctx.setLineDash([]);
                ctx.font = 'bold 10px -apple-system,sans-serif';
                var rawLabel = ann.label || '';
                var maxW = 90;
                var label = rawLabel;
                while (label.length > 3 && ctx.measureText(label).width > maxW) {
                    label = label.slice(0, -1);
                }
                if (label !== rawLabel) label += '\u2026';
                var pad = 4;
                var tw  = ctx.measureText(label).width;
                var bw  = tw + pad * 2;
                var bh  = 16;
                var bx  = x - bw / 2;
                var by  = yAxis.top;
                if (bx < xAxis.left)           bx = xAxis.left;
                if (bx + bw > xAxis.right)     bx = xAxis.right - bw;
                ctx.fillStyle = ann.color || '#e87200';
                ctx.fillRect(bx, by, bw, bh);
                ctx.fillStyle = '#fff';
                ctx.textBaseline = 'middle';
                ctx.fillText(label, bx + pad, by + bh / 2 + 1);
                ctx.restore();
            });
        }
    });
}

Object.keys(charts).forEach(function(id) {
    var el = document.getElementById(id);
    if (!el) {
        console.warn('GreenOrb Statistics: canvas #' + id + ' not found');
        return;
    }
    if (typeof Chart === 'undefined') {
        console.error('GreenOrb Statistics: Chart.js not loaded. Check CDN connectivity.');
        return;
    }
    try {
        if (el._greenorbStatisticsChart) {
            el._greenorbStatisticsChart.destroy();
        }
        el._greenorbStatisticsChart = new Chart(el, charts[id]);
    } catch(e) {
        console.error('GreenOrb Statistics chart error (#' + id + '):', e);
    }
});
JS;
    }


    // ── Comparison helpers ────────────────────────────────────────────────────

    /**
     * Resolve a comparison mode into from/to/label.
     *
     * @param string $compare           Mode: 'none', 'previous_period', 'previous_year', 'custom'
     * @param string $from              Primary period start (Y-m-d)
     * @param string $to                Primary period end (Y-m-d)
     * @param string $custom_comp_from  Custom comparison start (Y-m-d), used when $compare='custom'
     * @param string $custom_comp_to    Custom comparison end (Y-m-d), used when $compare='custom'
     * @return array [comp_from, comp_to, comp_label] — comp_from/to are '' when $compare='none'
     */
    public static function resolve_comparison(
        string $compare,
        string $from,
        string $to,
        string $custom_comp_from = '',
        string $custom_comp_to   = ''
    ): array {
        if ( $compare === 'none' || $compare === '' ) {
            return array( '', '', '' );
        }
        $days_diff = max( 1, (int) round( ( strtotime( $to ) - strtotime( $from ) ) / 86400 ) );
        switch ( $compare ) {
            case 'previous_period':
                $comp_to   = gmdate( 'Y-m-d', strtotime( $from . ' -1 day' ) );
                $comp_from = gmdate( 'Y-m-d', strtotime( $comp_to . ' -' . $days_diff . ' days' ) );
                return array( $comp_from, $comp_to, 'Prev. period' );
            case 'previous_year':
                return array(
                    gmdate( 'Y-m-d', strtotime( $from . ' -1 year' ) ),
                    gmdate( 'Y-m-d', strtotime( $to   . ' -1 year' ) ),
                    'Prev. year'
                );
            case 'custom':
                if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $custom_comp_from ) &&
                     preg_match( '/^\d{4}-\d{2}-\d{2}$/', $custom_comp_to )   &&
                     $custom_comp_from <= $custom_comp_to ) {
                    // Comparison boundary dates in the site's configured date format.
                    $df = (string) get_option( 'date_format' );
                    return array(
                        $custom_comp_from,
                        $custom_comp_to,
                        greenorb_statistics_local_time( $df, (int) strtotime( $custom_comp_from ) )
                            . ' – ' . greenorb_statistics_local_time( $df, (int) strtotime( $custom_comp_to ) )
                    );
                }
        }
        return array( '', '', '' );
    }


    // ── Chart config builders ─────────────────────────────────────────────────

    /**
     * Dual-dataset line chart: total views + unique visitors over a date range.
     *
     * When $comp_rows is provided, two additional dashed datasets are overlaid
     * representing the comparison period, aligned by day offset so Day 1 of the
     * comparison period maps to the first x-axis position.
     *
     * @param array  $comp_rows   DB rows for the comparison period (same schema as $db_rows).
     * @param string $comp_from   Start date of the comparison period (Y-m-d).
     * @param string $comp_label  Human-readable label, e.g. "Prev. period".
     */
    public static function line_chart_dual(
        string $from,
        string $to,
        array  $db_rows,
        array  $comp_rows   = [],
        string $comp_from   = '',
        string $comp_label  = '',
        array  $annotations = []
    ): array {
        $indexed_v = array();
        $indexed_u = array();
        foreach ( $db_rows as $row ) {
            $indexed_v[ $row->summary_date ] = (int) $row->total_views;
            $indexed_u[ $row->summary_date ] = (int) ( $row->unique_visitors ?? 0 );
        }

        $labels = $views = $uniques = $label_dates = array();
        $cursor = strtotime( $from );
        $end    = strtotime( $to );
        while ( $cursor <= $end ) {
            $date          = gmdate( 'Y-m-d', $cursor );
            $labels[]      = gmdate( 'M j', $cursor );
            $label_dates[] = $date;
            $views[]       = $indexed_v[ $date ] ?? 0;
            $uniques[]     = $indexed_u[ $date ] ?? 0;
            $cursor        = strtotime( '+1 day', $cursor );
        }

        $pt = count( $labels ) > 60 ? 0 : 3;

        $datasets = array(
            array(
                'label'           => 'Total Views',
                'data'            => $views,
                'borderColor'     => self::COLOR_PRIMARY,
                'backgroundColor' => self::COLOR_PRIMARY_A,
                'borderWidth'     => 2,
                'pointRadius'     => $pt,
                'fill'            => true,
                'tension'         => 0.3,
            ),
            array(
                'label'           => 'Unique Visitors',
                'data'            => $uniques,
                'borderColor'     => self::COLOR_ACCENT,
                'backgroundColor' => self::COLOR_ACCENT_A,
                'borderWidth'     => 2,
                'pointRadius'     => $pt,
                'fill'            => false,
                'tension'         => 0.3,
            ),
        );

        // Overlay comparison period as dashed lines aligned by day offset
        if ( ! empty( $comp_rows ) && $comp_from !== '' ) {
            $comp_v = $comp_u = array();
            foreach ( $comp_rows as $row ) {
                $comp_v[ $row->summary_date ] = (int) $row->total_views;
                $comp_u[ $row->summary_date ] = (int) ( $row->unique_visitors ?? 0 );
            }
            $comp_views = $comp_uniques = array();
            $cc         = strtotime( $comp_from );
            $len        = count( $labels );
            for ( $i = 0; $i < $len; $i++ ) {
                $d              = gmdate( 'Y-m-d', $cc );
                $comp_views[]   = $comp_v[ $d ] ?? 0;
                $comp_uniques[] = $comp_u[ $d ] ?? 0;
                $cc             = strtotime( '+1 day', $cc );
            }
            $suffix     = $comp_label ? " ({$comp_label})" : ' (prev)';
            $pt_comp    = $pt > 0 ? 2 : 0;
            $datasets[] = array(
                'label'           => 'Total Views' . $suffix,
                'data'            => $comp_views,
                'borderColor'     => 'rgba(34, 113, 177, 0.45)',
                'backgroundColor' => 'rgba(0,0,0,0)',
                'borderWidth'     => 2,
                'borderDash'      => array( 5, 5 ),
                'pointRadius'     => $pt_comp,
                'fill'            => false,
                'tension'         => 0.3,
            );
            $datasets[] = array(
                'label'           => 'Unique Visitors' . $suffix,
                'data'            => $comp_uniques,
                'borderColor'     => 'rgba(198, 77, 47, 0.45)',
                'backgroundColor' => 'rgba(0,0,0,0)',
                'borderWidth'     => 2,
                'borderDash'      => array( 5, 5 ),
                'pointRadius'     => $pt_comp,
                'fill'            => false,
                'tension'         => 0.3,
            );
        }

        $config = array(
            'type' => 'line',
            'data' => array(
                'labels'   => $labels,
                'datasets' => $datasets,
            ),
            'options' => self::line_options(),
        );

        // Map each annotation date to an x-axis label index and attach.
        if ( ! empty( $annotations ) ) {
            $ann_data = array();
            foreach ( $annotations as $ann ) {
                $idx = array_search( $ann->annotation_date, $label_dates, true );
                if ( $idx !== false ) {
                    $ann_data[] = array(
                        'index' => (int) $idx,
                        'label' => $ann->label,
                        'color' => $ann->color,
                        'date'  => gmdate( 'M j', strtotime( $ann->annotation_date ) ),
                    );
                }
            }
            if ( ! empty( $ann_data ) ) {
                $config['data']['greenorbAnnotations'] = $ann_data;
            }
        }

        return $config;
    }

    /**
     * Single-dataset line chart for a date range.
     *
     * When $comp_rows is provided, a dashed overlay dataset is added for the
     * comparison period, aligned by day offset.
     *
     * @param array  $comp_rows   DB rows for the comparison period.
     * @param string $comp_from   Start date of the comparison period (Y-m-d).
     * @param string $comp_label  Human-readable label for the comparison period.
     */
    public static function line_chart(
        string $from, string $to, array $db_rows,
        string $label    = 'Views',
        string $color    = '',
        string $color_a  = '',
        array  $comp_rows  = [],
        string $comp_from  = '',
        string $comp_label = ''
    ): array {
        $color   = $color   ?: self::COLOR_PRIMARY;
        $color_a = $color_a ?: self::COLOR_PRIMARY_A;

        $indexed = array();
        foreach ( $db_rows as $row ) {
            $key = property_exists( $row, 'summary_date' ) ? $row->summary_date : '';
            if ( $key ) $indexed[ $key ] = (int) $row->total_views;
        }

        $labels = $data = array();
        $cursor = strtotime( $from );
        $end    = strtotime( $to );
        while ( $cursor <= $end ) {
            $date     = gmdate( 'Y-m-d', $cursor );
            $labels[] = gmdate( 'M j', $cursor );
            $data[]   = $indexed[ $date ] ?? 0;
            $cursor   = strtotime( '+1 day', $cursor );
        }

        $pt       = count( $data ) > 60 ? 0 : 3;
        $datasets = array( array(
            'label'           => $label,
            'data'            => $data,
            'borderColor'     => $color,
            'backgroundColor' => $color_a,
            'borderWidth'     => 2,
            'pointRadius'     => $pt,
            'fill'            => true,
            'tension'         => 0.3,
        ) );

        // Overlay comparison period
        if ( ! empty( $comp_rows ) && $comp_from !== '' ) {
            $comp_indexed = array();
            foreach ( $comp_rows as $row ) {
                $key = property_exists( $row, 'summary_date' ) ? $row->summary_date : '';
                if ( $key ) $comp_indexed[ $key ] = (int) $row->total_views;
            }
            $comp_data = array();
            $cc        = strtotime( $comp_from );
            $len       = count( $labels );
            for ( $i = 0; $i < $len; $i++ ) {
                $d           = gmdate( 'Y-m-d', $cc );
                $comp_data[] = $comp_indexed[ $d ] ?? 0;
                $cc          = strtotime( '+1 day', $cc );
            }
            // Derive a muted version of the primary border color
            if ( preg_match( '/^rgba\(\s*(\d+),\s*(\d+),\s*(\d+)/', $color, $m ) ) {
                $comp_color = "rgba({$m[1]},{$m[2]},{$m[3]},0.45)";
            } elseif ( preg_match( '/^#([0-9a-fA-F]{2})([0-9a-fA-F]{2})([0-9a-fA-F]{2})$/', $color, $m ) ) {
                $comp_color = sprintf( 'rgba(%d,%d,%d,0.45)', hexdec( $m[1] ), hexdec( $m[2] ), hexdec( $m[3] ) );
            } else {
                $comp_color = $color;
            }
            $suffix     = $comp_label ? " ({$comp_label})" : ' (prev)';
            $datasets[] = array(
                'label'           => $label . $suffix,
                'data'            => $comp_data,
                'borderColor'     => $comp_color,
                'backgroundColor' => 'rgba(0,0,0,0)',
                'borderWidth'     => 2,
                'borderDash'      => array( 5, 5 ),
                'pointRadius'     => $pt > 0 ? 2 : 0,
                'fill'            => false,
                'tension'         => 0.3,
            );
        }

        return array(
            'type' => 'line',
            'data' => array(
                'labels'   => $labels,
                'datasets' => $datasets,
            ),
            'options' => self::line_options(),
        );
    }

    /**
     * Doughnut chart from labelled value rows.
     */
    public static function doughnut_chart( array $rows, string $label_field,
                                           string $value_field, string $title = '',
                                           bool $show_legend = true ): array {
        $labels = $data = $colors = array();
        foreach ( $rows as $i => $row ) {
            $labels[] = ucfirst( (string) ( $row->$label_field ?? 'Unknown' ) );
            $data[]   = (int) $row->$value_field;
            $colors[] = self::PALETTE[ $i % count( self::PALETTE ) ];
        }

        return array(
            'type' => 'doughnut',
            'data' => array(
                'labels'   => $labels,
                'datasets' => array( array(
                    'data'            => $data,
                    'backgroundColor' => $colors,
                    'borderWidth'     => 2,
                    'borderColor'     => '#fff',
                ) ),
            ),
            'options' => array(
                'responsive'          => true,
                'maintainAspectRatio' => true,
                'plugins' => array(
                    'legend' => $show_legend
                        ? array( 'display' => true, 'position' => 'bottom' )
                        : array( 'display' => false ),
                    'title'  => $title
                        ? array( 'display' => true, 'text' => $title )
                        : array( 'display' => false ),
                ),
            ),
        );
    }

    /**
     * Bar chart showing views by hour of day (0–23).
     */
    /**
     * Dual-line chart for the "Today" view — x-axis shows each hour of the day
     * (12am … 11pm) instead of calendar dates.
     *
     * Accepts rows from GreenOrbStatistics_Database::get_hourly_chart_data(), which
     * returns hour_of_day (0–23), total_views, and unique_visitors.
     *
     * @param  array $db_rows  Rows from get_hourly_chart_data().
     * @return array           Chart.js config array.
     */
    public static function line_chart_hourly( array $db_rows, array $comp_rows = [], string $comp_label = '' ): array {
        // Index the DB rows by hour so missing hours default to 0.
        $indexed_v = array();
        $indexed_u = array();
        foreach ( $db_rows as $row ) {
            $h               = (int) $row->hour_of_day;
            $indexed_v[ $h ] = (int) $row->total_views;
            $indexed_u[ $h ] = (int) ( $row->unique_visitors ?? 0 );
        }

        $labels = $views = $uniques = array();
        for ( $h = 0; $h < 24; $h++ ) {
            // 12-hour clock labels: 12am, 1am … 11am, 12pm, 1pm … 11pm
            if ( $h === 0 ) {
                $labels[] = '12am';
            } elseif ( $h < 12 ) {
                $labels[] = $h . 'am';
            } elseif ( $h === 12 ) {
                $labels[] = '12pm';
            } else {
                $labels[] = ( $h - 12 ) . 'pm';
            }
            $views[]   = $indexed_v[ $h ] ?? 0;
            $uniques[]  = $indexed_u[ $h ] ?? 0;
        }

        $datasets = array(
            array(
                'label'           => 'Total Views',
                'data'            => $views,
                'borderColor'     => self::COLOR_PRIMARY,
                'backgroundColor' => self::COLOR_PRIMARY_A,
                'borderWidth'     => 2,
                'pointRadius'     => 3,
                'fill'            => true,
                'tension'         => 0.3,
            ),
            array(
                'label'           => 'Unique Visitors',
                'data'            => $uniques,
                'borderColor'     => self::COLOR_ACCENT,
                'backgroundColor' => self::COLOR_ACCENT_A,
                'borderWidth'     => 2,
                'pointRadius'     => 3,
                'fill'            => false,
                'tension'         => 0.3,
            ),
        );

        // Optional previous-period (yesterday) comparison overlay
        if ( ! empty( $comp_rows ) ) {
            $indexed_cv = $indexed_cu = array();
            foreach ( $comp_rows as $row ) {
                $h                = (int) $row->hour_of_day;
                $indexed_cv[ $h ] = (int) $row->total_views;
                $indexed_cu[ $h ] = (int) ( $row->unique_visitors ?? 0 );
            }
            $comp_views = $comp_uniques = array();
            for ( $h = 0; $h < 24; $h++ ) {
                $comp_views[]   = $indexed_cv[ $h ] ?? 0;
                $comp_uniques[] = $indexed_cu[ $h ] ?? 0;
            }
            $suffix     = $comp_label ? " ({$comp_label})" : ' (prev)';
            $datasets[] = array(
                'label'           => 'Total Views' . $suffix,
                'data'            => $comp_views,
                'borderColor'     => 'rgba(34, 113, 177, 0.45)',
                'backgroundColor' => 'rgba(0,0,0,0)',
                'borderWidth'     => 2,
                'borderDash'      => array( 5, 5 ),
                'pointRadius'     => 2,
                'fill'            => false,
                'tension'         => 0.3,
            );
            $datasets[] = array(
                'label'           => 'Unique Visitors' . $suffix,
                'data'            => $comp_uniques,
                'borderColor'     => 'rgba(198, 77, 47, 0.45)',
                'backgroundColor' => 'rgba(0,0,0,0)',
                'borderWidth'     => 2,
                'borderDash'      => array( 5, 5 ),
                'pointRadius'     => 2,
                'fill'            => false,
                'tension'         => 0.3,
            );
        }

        return array(
            'type' => 'line',
            'data' => array(
                'labels'   => $labels,
                'datasets' => $datasets,
            ),
            'options' => self::line_options(),
        );
    }

    /**
     * Single-series line chart across the 24 hours of one day (12am … 11pm), with an
     * optional dashed comparison overlay. The hourly counterpart to line_chart():
     * reads hour_of_day (0–23) + total_views from each row, so remap other metrics
     * (e.g. revenue) into that shape first. Used by the WooCommerce overview's
     * single-day mode.
     *
     * @param \stdClass[] $db_rows    Rows with hour_of_day + total_views.
     * @param string      $label      Series label, e.g. 'Revenue'.
     * @param \stdClass[] $comp_rows  Comparison-day rows (same shape), or empty for none.
     * @param string      $comp_label Overlay label, e.g. 'Yesterday'.
     * @return array<string, mixed> Chart.js config.
     */
    public static function line_chart_hourly_single(
        array  $db_rows,
        string $label,
        string $color      = '',
        string $color_a    = '',
        array  $comp_rows  = [],
        string $comp_label = ''
    ): array {
        $color   = $color   ?: self::COLOR_PRIMARY;
        $color_a = $color_a ?: self::COLOR_PRIMARY_A;

        $indexed = array();
        foreach ( $db_rows as $row ) {
            $indexed[ (int) $row->hour_of_day ] = (int) $row->total_views;
        }

        $labels = $data = array();
        for ( $h = 0; $h < 24; $h++ ) {
            if ( $h === 0 ) {
                $labels[] = '12am';
            } elseif ( $h < 12 ) {
                $labels[] = $h . 'am';
            } elseif ( $h === 12 ) {
                $labels[] = '12pm';
            } else {
                $labels[] = ( $h - 12 ) . 'pm';
            }
            $data[] = $indexed[ $h ] ?? 0;
        }

        $datasets = array( array(
            'label'           => $label,
            'data'            => $data,
            'borderColor'     => $color,
            'backgroundColor' => $color_a,
            'borderWidth'     => 2,
            'pointRadius'     => 3,
            'fill'            => true,
            'tension'         => 0.3,
        ) );

        if ( ! empty( $comp_rows ) ) {
            $cidx = array();
            foreach ( $comp_rows as $row ) {
                $cidx[ (int) $row->hour_of_day ] = (int) $row->total_views;
            }
            $comp_data = array();
            for ( $h = 0; $h < 24; $h++ ) {
                $comp_data[] = $cidx[ $h ] ?? 0;
            }
            if ( preg_match( '/^rgba\(\s*(\d+),\s*(\d+),\s*(\d+)/', $color, $m ) ) {
                $comp_color = "rgba({$m[1]},{$m[2]},{$m[3]},0.45)";
            } elseif ( preg_match( '/^#([0-9a-fA-F]{2})([0-9a-fA-F]{2})([0-9a-fA-F]{2})$/', $color, $m ) ) {
                $comp_color = sprintf( 'rgba(%d,%d,%d,0.45)', hexdec( $m[1] ), hexdec( $m[2] ), hexdec( $m[3] ) );
            } else {
                $comp_color = $color;
            }
            $suffix     = $comp_label ? " ({$comp_label})" : ' (prev)';
            $datasets[] = array(
                'label'           => $label . $suffix,
                'data'            => $comp_data,
                'borderColor'     => $comp_color,
                'backgroundColor' => 'rgba(0,0,0,0)',
                'borderWidth'     => 2,
                'borderDash'      => array( 5, 5 ),
                'pointRadius'     => 2,
                'fill'            => false,
                'tension'         => 0.3,
            );
        }

        return array(
            'type'    => 'line',
            'data'    => array( 'labels' => $labels, 'datasets' => $datasets ),
            'options' => self::line_options(),
        );
    }

    public static function hourly_bar_chart( array $db_rows ): array {
        $indexed = array();
        foreach ( $db_rows as $row ) {
            $indexed[ (int) $row->hour_of_day ] = (int) $row->view_count;
        }
        $labels = $data = array();
        for ( $h = 0; $h < 24; $h++ ) {
            $labels[] = sprintf( '%02d:00', $h );
            $data[]   = $indexed[ $h ] ?? 0;
        }
        return array(
            'type' => 'bar',
            'data' => array(
                'labels'   => $labels,
                'datasets' => array( array(
                    'label'           => 'Views',
                    'data'            => $data,
                    'backgroundColor' => self::COLOR_PRIMARY_A,
                    'borderColor'     => self::COLOR_PRIMARY,
                    'borderWidth'     => 1,
                ) ),
            ),
            'options' => array(
                'responsive'          => true,
                'maintainAspectRatio' => false,
                'plugins' => array( 'legend' => array( 'display' => false ) ),
                'scales'  => array(
                    'y' => array( 'beginAtZero' => true, 'ticks' => array( 'precision' => 0 ) ),
                    'x' => array( 'grid' => array( 'display' => false ) ),
                ),
            ),
        );
    }

    /**
     * Horizontal bar chart for top posts.
     */
    public static function top_posts_bar( array $rows, int $limit = 10 ): array {
        $labels = $data = array();
        foreach ( array_slice( $rows, 0, $limit ) as $row ) {
            $ch_pt = isset( $row->page_type ) ? $row->page_type : 'single';
            if ( $ch_pt === 'single' ) {
                $post = get_post( (int) $row->post_id );
                if ( ! $post ) continue;
                $raw_title = $post->post_title;
            } else {
                $raw_title = GreenOrbStatistics_PageType::get_label( $ch_pt );
            }
            $title    = mb_strlen( $raw_title ) > 40
                ? mb_substr( $raw_title, 0, 37 ) . '…'
                : $raw_title;
            $labels[] = $title;
            $data[]   = (int) $row->total_views;
        }
        return array(
            'type' => 'bar',
            'data' => array(
                'labels'   => $labels,
                'datasets' => array( array(
                    'label'           => 'Views',
                    'data'            => $data,
                    'backgroundColor' => self::COLOR_PRIMARY_A,
                    'borderColor'     => self::COLOR_PRIMARY,
                    'borderWidth'     => 1,
                ) ),
            ),
            'options' => array(
                'indexAxis'           => 'y',
                'responsive'          => true,
                'maintainAspectRatio' => false,
                'plugins' => array( 'legend' => array( 'display' => false ) ),
                'scales'  => array(
                    'x' => array( 'beginAtZero' => true, 'ticks' => array( 'precision' => 0 ) ),
                    'y' => array( 'grid' => array( 'display' => false ) ),
                ),
            ),
        );
    }

    /**
     * Mobile vs desktop stacked line chart.
     */
    public static function mobile_trend_chart( string $from, string $to ): array {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT summary_date,
                    SUM(mobile_views) AS mobile_views,
                    SUM(total_views)  AS total_views
             FROM " . GreenOrbStatistics_Database::summary_table() . "
             WHERE summary_date BETWEEN %s AND %s
             GROUP BY summary_date
             ORDER BY summary_date ASC",
            $from, $to
        ) );

        $im = $it = array();
        foreach ( (array) $rows as $row ) {
            $im[ $row->summary_date ] = (int) $row->mobile_views;
            $it[ $row->summary_date ] = (int) $row->total_views;
        }

        $labels = $mobile = $desktop = array();
        $cursor = strtotime( $from );
        $end    = strtotime( $to );
        $pt     = ( ( strtotime( $to ) - strtotime( $from ) ) / 86400 ) > 60 ? 0 : 3;

        while ( $cursor <= $end ) {
            $date      = gmdate( 'Y-m-d', $cursor );
            $labels[]  = gmdate( 'M j', $cursor );
            $m         = $im[ $date ] ?? 0;
            $t         = $it[ $date ] ?? 0;
            $mobile[]  = $m;
            $desktop[] = max( 0, $t - $m );
            $cursor    = strtotime( '+1 day', $cursor );
        }

        return array(
            'type' => 'line',
            'data' => array(
                'labels'   => $labels,
                'datasets' => array(
                    array(
                        'label'           => 'Mobile',
                        'data'            => $mobile,
                        'borderColor'     => self::COLOR_ACCENT,
                        'backgroundColor' => self::COLOR_ACCENT_A,
                        'borderWidth'     => 2,
                        'pointRadius'     => $pt,
                        'fill'            => true,
                        'tension'         => 0.3,
                    ),
                    array(
                        'label'           => 'Desktop & Tablet',
                        'data'            => $desktop,
                        'borderColor'     => self::COLOR_PRIMARY,
                        'backgroundColor' => self::COLOR_PRIMARY_A,
                        'borderWidth'     => 2,
                        'pointRadius'     => $pt,
                        'fill'            => true,
                        'tension'         => 0.3,
                    ),
                ),
            ),
            'options' => array_merge( self::line_options(), array( 'interaction' => array( 'mode' => 'index', 'intersect' => false ) ) ),
        );
    }

    /**
     * Referrer trend line chart.
     */
    public static function referrer_trend_chart( string $from, string $to, array $rows ): array {
        $indexed = array();
        foreach ( $rows as $row ) {
            $indexed[ $row->summary_date ] = (int) $row->referrer_views;
        }
        $labels = $data = array();
        $cursor = strtotime( $from );
        $end    = strtotime( $to );
        while ( $cursor <= $end ) {
            $date     = gmdate( 'Y-m-d', $cursor );
            $labels[] = gmdate( 'M j', $cursor );
            $data[]   = $indexed[ $date ] ?? 0;
            $cursor   = strtotime( '+1 day', $cursor );
        }
        return array(
            'type' => 'line',
            'data' => array(
                'labels'   => $labels,
                'datasets' => array( array(
                    'label'           => 'Referral Views',
                    'data'            => $data,
                    'borderColor'     => self::COLOR_ACCENT,
                    'backgroundColor' => self::COLOR_ACCENT_A,
                    'borderWidth'     => 2,
                    'pointRadius'     => count( $data ) > 60 ? 0 : 3,
                    'fill'            => true,
                    'tension'         => 0.3,
                ) ),
            ),
            'options' => self::line_options(),
        );
    }


    // ── Shared option builders ────────────────────────────────────────────────

    public static function line_options(): array {
        return array(
            'responsive'          => true,
            'maintainAspectRatio' => false,
            'interaction'         => array( 'mode' => 'index', 'intersect' => false ),
            'plugins'             => array(
                'legend' => array( 'position' => 'top' ),
            ),
            'scales' => array(
                'x' => array(
                    'grid'  => array( 'display' => false ),
                    'ticks' => array( 'maxTicksLimit' => 12 ),
                ),
                'y' => array(
                    'beginAtZero' => true,
                    'ticks'       => array( 'precision' => 0 ),
                ),
            ),
        );
    }

    // ── Overview sparkline ────────────────────────────────────────────────────

    /**
     * Minimal single-line sparkline for the Overview traffic trend.
     * No axes, no legend — just the shape of the traffic curve.
     * Daily version (multi-day ranges).
     */
    public static function sparkline_chart( string $from, string $to, array $db_rows ): array {
        $indexed = array();
        foreach ( $db_rows as $row ) {
            $indexed[ $row->summary_date ] = (int) $row->total_views;
        }
        $data   = array();
        $cursor = strtotime( $from );
        $end    = strtotime( $to );
        while ( $cursor <= $end ) {
            $date   = gmdate( 'Y-m-d', $cursor );
            $data[] = $indexed[ $date ] ?? 0;
            $cursor = strtotime( '+1 day', $cursor );
        }
        return self::_sparkline_config( $data );
    }

    /**
     * Hourly sparkline for the "Today" overview.
     */
    public static function sparkline_chart_hourly( array $db_rows ): array {
        $indexed = array();
        foreach ( $db_rows as $row ) {
            $indexed[ (int) $row->hour_of_day ] = (int) $row->total_views;
        }
        $data = array();
        for ( $h = 0; $h < 24; $h++ ) {
            $data[] = $indexed[ $h ] ?? 0;
        }
        return self::_sparkline_config( $data );
    }

    private static function _sparkline_config( array $data ): array {
        return array(
            'type' => 'line',
            'data' => array(
                'labels'   => array_fill( 0, count( $data ), '' ),
                'datasets' => array( array(
                    'data'            => $data,
                    'borderColor'     => self::COLOR_PRIMARY,
                    'backgroundColor' => self::COLOR_PRIMARY_A,
                    'borderWidth'     => 2,
                    'pointRadius'     => 0,
                    'fill'            => true,
                    'tension'         => 0.4,
                ) ),
            ),
            'options' => array(
                'responsive'          => true,
                'maintainAspectRatio' => false,
                'animation'           => array( 'duration' => 0 ),
                'plugins'             => array(
                    'legend'  => array( 'display' => false ),
                    'tooltip' => array( 'enabled' => false ),
                ),
                'scales' => array(
                    'x' => array( 'display' => false ),
                    'y' => array( 'display' => false, 'beginAtZero' => true ),
                ),
            ),
        );
    }

    // ── Media Report charts ───────────────────────────────────────────────────

    /**
     * Stacked bar chart: plays + downloads per calendar day.
     * Used for multi-day ranges on the media report.
     */
    public static function media_trend_chart_daily( string $from, string $to, array $db_rows, string $event_type = '' ): array {
        $indexed_p = $indexed_d = array();
        foreach ( $db_rows as $row ) {
            $indexed_p[ $row->event_date ] = (int) $row->play_count;
            $indexed_d[ $row->event_date ] = (int) $row->download_count;
        }

        $labels = $plays = $downloads = array();
        $cursor = strtotime( $from );
        $end    = strtotime( $to );
        while ( $cursor <= $end ) {
            $date        = gmdate( 'Y-m-d', $cursor );
            $labels[]    = gmdate( 'M j', $cursor );
            $plays[]     = $indexed_p[ $date ] ?? 0;
            $downloads[] = $indexed_d[ $date ] ?? 0;
            $cursor      = strtotime( '+1 day', $cursor );
        }

        return self::_media_bar( $labels, $plays, $downloads, $event_type );
    }

    /**
     * Stacked bar chart: plays + downloads by hour of day (0-23).
     * Used both for the "today" trend and the peak-hours panel.
     */
    public static function media_trend_chart_hourly( array $db_rows, string $event_type = '' ): array {
        $indexed_p = $indexed_d = array();
        foreach ( $db_rows as $row ) {
            $h = (int) $row->hour_of_day;
            $indexed_p[ $h ] = (int) $row->play_count;
            $indexed_d[ $h ] = (int) $row->download_count;
        }

        $labels = $plays = $downloads = array();
        for ( $h = 0; $h < 24; $h++ ) {
            if ( $h === 0 )      $labels[] = '12am';
            elseif ( $h < 12 )   $labels[] = $h . 'am';
            elseif ( $h === 12 ) $labels[] = '12pm';
            else                 $labels[] = ( $h - 12 ) . 'pm';
            $plays[]     = $indexed_p[ $h ] ?? 0;
            $downloads[] = $indexed_d[ $h ] ?? 0;
        }

        return self::_media_bar( $labels, $plays, $downloads, $event_type );
    }

    /**
     * Shared bar-chart config builder for media charts.
     *
     * When $event_type is 'play' or 'download' the chart shows that single
     * series (no stacking, no legend — the panel title already names it).
     * When empty, both series are stacked together (combined media view).
     */
    private static function _media_bar( array $labels, array $plays, array $downloads, string $event_type = '' ): array {
        $plays_ds = array(
            'label'           => '▶ Plays',
            'data'            => $plays,
            'backgroundColor' => self::COLOR_PRIMARY_A,
            'borderColor'     => self::COLOR_PRIMARY,
            'borderWidth'     => 1,
            'stack'           => 'media',
        );
        $downloads_ds = array(
            'label'           => '⬇ Downloads',
            'data'            => $downloads,
            'backgroundColor' => self::COLOR_ACCENT_A,
            'borderColor'     => self::COLOR_ACCENT,
            'borderWidth'     => 1,
            'stack'           => 'media',
        );

        if ( $event_type === 'play' ) {
            $datasets = array( $plays_ds );
        } elseif ( $event_type === 'download' ) {
            $datasets = array( $downloads_ds );
        } else {
            $datasets = array( $plays_ds, $downloads_ds );
        }

        $multi = count( $datasets ) > 1;

        return array(
            'type' => 'bar',
            'data' => array(
                'labels'   => $labels,
                'datasets' => $datasets,
            ),
            'options' => array(
                'responsive'          => true,
                'maintainAspectRatio' => false,
                'interaction'         => array( 'mode' => 'index', 'intersect' => false ),
                'plugins'             => array(
                    'legend' => array( 'display' => $multi, 'position' => 'top' ),
                ),
                'scales' => array(
                    'x' => array(
                        'stacked' => $multi,
                        'grid'    => array( 'display' => false ),
                        'ticks'   => array( 'maxTicksLimit' => 12 ),
                    ),
                    'y' => array(
                        'stacked'     => $multi,
                        'beginAtZero' => true,
                        'ticks'       => array( 'precision' => 0 ),
                    ),
                ),
            ),
        );
    }

    /**
     * Safely JSON-encode chart config.
     */
    public static function to_json( array $config ): string {
        return wp_json_encode( $config ) ?: '{}';
    }
}

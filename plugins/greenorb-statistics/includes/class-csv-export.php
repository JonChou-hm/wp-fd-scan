<?php
/**
 * GreenOrbStatistics_CSV_Export
 *
 * Handles CSV file generation and download for report data.
 * Called from the Reports module when the admin clicks "Export CSV".
 *
 * Security: all export requests are validated with a WordPress nonce
 * and require manage_options capability before any data is output.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.DateTime.RestrictedFunctions.date_date -- CSV is streamed directly to php://output (fopen/fputs/fclose), which the WP_Filesystem API cannot write. date() is intentional site-local calendar arithmetic for the export's default date range (paired with current_time()/strtotime()); gmdate() would shift the range by a day near midnight.

class GreenOrbStatistics_CSV_Export {

    /**
     * Register the AJAX handler for CSV download requests.
     * Call this from a module's init() method.
     */
    public static function register(): void {
        add_action( 'admin_post_greenorb_statistics_export_csv', array( __CLASS__, 'handle_export' ) );
    }

    /**
     * Handle the CSV export POST request.
     * Validates nonce and capability, queries data, streams the CSV file.
     */
    public static function handle_export(): void {
        // ── Security checks ──────────────────────────────────────────────
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) {
            wp_die( 'Unauthorised', 403 );
        }
        if ( ! isset( $_POST['_wpnonce'] ) ||
             ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'greenorb_statistics_export_csv' ) ) {
            wp_die( 'Invalid nonce', 403 );
        }

        // ── Parse date range ─────────────────────────────────────────────
        $to   = isset( $_POST['to'] )
            ? sanitize_text_field( wp_unslash( $_POST['to'] ) )
            : current_time( 'Y-m-d' );
        $from = isset( $_POST['from'] )
            ? sanitize_text_field( wp_unslash( $_POST['from'] ) )
            : date( 'Y-m-d', strtotime( $to . ' -30 days' ) );

        // Validate date format
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) )   $to   = current_time( 'Y-m-d' );
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ) $from = date( 'Y-m-d', strtotime( $to . ' -30 days' ) );

        // Clamp range to maximum 1 year to prevent memory issues
        if ( strtotime( $from ) < strtotime( $to . ' -1 year' ) ) {
            $from = date( 'Y-m-d', strtotime( $to . ' -1 year' ) );
        }

        $export_type = isset( $_POST['export_type'] )
            ? sanitize_key( wp_unslash( $_POST['export_type'] ) )
            : 'summary';

        // Extra params only used by specific export types
        $author_id    = isset( $_POST['author_id'] )    ? absint( $_POST['author_id'] )                                : 0;
        $term_id      = isset( $_POST['term_id'] )      ? absint( $_POST['term_id'] )                                  : 0;
        $taxonomy     = isset( $_POST['taxonomy'] )     ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) )             : 'category';
        $post_id      = isset( $_POST['post_id'] )      ? absint( $_POST['post_id'] )                                  : 0;
        $post_type    = isset( $_POST['post_type'] )    ? sanitize_key( wp_unslash( $_POST['post_type'] ) )            : '';
        $title_search = isset( $_POST['title_search'] ) ? sanitize_text_field( wp_unslash( $_POST['title_search'] ) )  : '';
        $orderby      = isset( $_POST['orderby'] )      ? sanitize_key( wp_unslash( $_POST['orderby'] ) )              : 'visited_at';
        $order        = ( isset( $_POST['order'] ) && strtoupper( sanitize_text_field( wp_unslash( $_POST['order'] ) ) ) === 'ASC' ) ? 'ASC' : 'DESC';
        // Visits-log filters — mirror the on-screen Visits Log so the CSV matches what's shown.
        $referrer_host = isset( $_POST['referrer_host'] ) ? sanitize_text_field( wp_unslash( $_POST['referrer_host'] ) ) : '';
        $country       = isset( $_POST['country'] )       ? sanitize_text_field( wp_unslash( $_POST['country'] ) )       : '';
        $event_type    = isset( $_POST['event_type'] )    ? sanitize_key( wp_unslash( $_POST['event_type'] ) )           : '';
        $event_target  = isset( $_POST['event_target'] )  ? esc_url_raw( wp_unslash( $_POST['event_target'] ) )          : '';
        $page_type     = isset( $_POST['page_type'] )     ? sanitize_key( wp_unslash( $_POST['page_type'] ) )            : ''; // archive page-type (post-detail of an archive)

        // ── Stream the CSV ────────────────────────────────────────────────
        $filename = 'greenorb-' . $export_type . '-' . $from . '-to-' . $to . '.csv';

        // Prevent any output buffering from garbling the download
        while ( ob_get_level() ) {
            ob_end_clean();
        }

        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Pragma: no-cache' );
        header( 'Expires: 0' );

        $output = fopen( 'php://output', 'w' );
        if ( ! $output ) {
            wp_die( 'Could not open output stream' );
        }

        // UTF-8 BOM so Excel opens the file correctly
        fputs( $output, "\xEF\xBB\xBF" );

        // Allow modules to register their own export types via filter.
        // Each entry in the returned array must be: [ 'callback' => callable ].
        // The callback receives ( $from, $to ) and is expected to echo CSV rows
        // directly to php://output (headers are already sent by this point).
        $module_exports = apply_filters( 'greenorb_statistics_csv_exports', array() );

        if ( isset( $module_exports[ $export_type ] ) ) {
            $cb = $module_exports[ $export_type ]['callback'] ?? null;
            if ( is_callable( $cb ) ) {
                call_user_func( $cb, $from, $to );
            }
        } else {
            switch ( $export_type ) {
                case 'visits_log':
                    self::export_visits_log( $output, $from, $to, $post_id, $post_type, $title_search, $orderby, $order, $referrer_host, $country, $event_type, $event_target, $page_type );
                    break;
                case 'referrers':
                    self::export_referrers( $output, $from, $to );
                    break;
                case 'devices':
                    self::export_devices( $output, $from, $to );
                    break;
                case 'geography':
                    self::export_geography( $output, $from, $to );
                    break;
                case 'authors':
                    self::export_authors( $output, $from, $to, $author_id );
                    break;
                case 'taxonomy':
                    self::export_taxonomy( $output, $from, $to, $taxonomy, $term_id );
                    break;
                default:
                    self::export_summary( $output, $from, $to );
                    break;
            }
        }

        fclose( $output );
        exit;
    }

    /**
     * Export daily summary data (views per post per day).
     */
    private static function export_summary( $output, string $from, string $to ): void {
        fputcsv( $output, array(
            'Date', 'Post ID', 'Page Type', 'Post Title', 'Post Type',
            'Total Views', 'Unique Visitors', 'Referral Views', 'Mobile Views',
        ) );

        $rows = GreenOrbStatistics_Database::get_summary_for_export( $from, $to );
        foreach ( $rows as $row ) {
            $csv_pt = isset( $row->page_type ) ? $row->page_type : 'single';
            if ( $csv_pt !== 'single' && empty( $row->post_title ) ) {
                $csv_title = GreenOrbStatistics_PageType::get_label( $csv_pt );
            } else {
                $csv_title = $row->post_title ?? '(deleted)';
            }
            fputcsv( $output, array(
                $row->summary_date,
                $row->post_id,
                $csv_pt,
                $csv_title,
                $row->post_type ?? '',
                $row->total_views,
                $row->unique_visitors,
                $row->referrer_views,
                $row->mobile_views,
            ) );
        }
    }

    /**
     * Export referrer data.
     */
    private static function export_referrers( $output, string $from, string $to ): void {
        fputcsv( $output, array( 'Referrer Host', 'Type', 'View Count' ) );
        $rows = GreenOrbStatistics_Database::get_referrer_breakdown( $from, $to, 500 );
        foreach ( $rows as $row ) {
            fputcsv( $output, array(
                $row->referrer_host,
                $row->referrer_type,
                $row->view_count,
            ) );
        }
    }

    /**
     * Export device/browser data.
     */
    private static function export_devices( $output, string $from, string $to ): void {
        fputcsv( $output, array( 'Category', 'Value', 'View Count' ) );

        $devices  = GreenOrbStatistics_Database::get_device_breakdown( $from, $to );
        $browsers = GreenOrbStatistics_Database::get_browser_breakdown( $from, $to );

        foreach ( $devices as $row ) {
            fputcsv( $output, array( 'Device', $row->device_type, $row->view_count ) );
        }
        foreach ( $browsers as $row ) {
            fputcsv( $output, array( 'Browser', $row->browser, $row->view_count ) );
        }
    }

    /**
     * Export geography (country) data.
     */
    private static function export_geography( $output, string $from, string $to ): void {
        fputcsv( $output, array( 'Country Code', 'Country Name', 'Views', 'Unique Visitors' ) );
        $rows = GreenOrbStatistics_Database::get_country_breakdown( $from, $to, 500 );
        foreach ( $rows as $row ) {
            fputcsv( $output, array(
                $row->country_code,
                class_exists( 'GreenOrbStatistics_Geo_Detector' ) ? GreenOrbStatistics_Geo_Detector::get_country_name( $row->country_code ?? '' ) : ( $row->country_name ?? '' ),
                $row->view_count,
                $row->unique_visitors,
            ) );
        }
    }

    /**
     * Export taxonomy analytics.
     *
     * When $term_id > 0: exports the posts within that specific term (detail view).
     * When $term_id = 0: exports the top-terms list for the given taxonomy.
     *
     * @param resource $output   fopen output stream.
     * @param string   $from     Y-m-d start date.
     * @param string   $to       Y-m-d end date.
     * @param string   $taxonomy WordPress taxonomy slug, e.g. 'category'.
     * @param int      $term_id  0 = list of terms; > 0 = posts in that term.
     */
    private static function export_taxonomy( $output, string $from, string $to, string $taxonomy = 'category', int $term_id = 0 ): void {
        if ( $term_id > 0 ) {
            // Detail: posts in this term
            fputcsv( $output, array( 'Rank', 'Post ID', 'Post Title', 'Total Views', 'Unique Visitors', 'Avg. time (s)' ) );
            $rows    = GreenOrbStatistics_Database::get_top_posts_by_term( $term_id, $taxonomy, $from, $to, 500 );
            $uv_map  = GreenOrbStatistics_Database::get_unique_visitors_by_post_keys( $from, $to );
            $dur_map = GreenOrbStatistics_Database::get_avg_duration_by_post_keys( $from, $to );
            foreach ( $rows as $rank => $row ) {
                $post     = get_post( (int) $row->post_id );
                $post_key = $row->post_id . '|single';
                $dur      = $dur_map[ $post_key ] ?? null;
                fputcsv( $output, array(
                    $rank + 1,
                    $row->post_id,
                    $post ? $post->post_title : 'Post #' . $row->post_id,
                    $row->total_views,
                    $uv_map[ $post_key ] ?? 0,
                    $dur !== null ? round( $dur, 1 ) : '',
                ) );
            }
        } else {
            // Overview: top terms
            fputcsv( $output, array( 'Rank', 'Term ID', 'Term Name', 'Total Views', 'Unique Visitors' ) );
            $rows = GreenOrbStatistics_Database::get_views_by_taxonomy( $taxonomy, $from, $to, 500 );
            foreach ( $rows as $rank => $row ) {
                fputcsv( $output, array(
                    $rank + 1,
                    $row->term_id,
                    $row->name,
                    $row->total_views,
                    $row->unique_visitors,
                ) );
            }
        }
    }

    /**
     * Export author analytics — one row per author with aggregate totals.
     *
     * When $author_id > 0 the export is scoped to that author's posts only
     * (used for the "My Stats" CSV on the author-scoped detail view).
     *
     * @param resource $output    fopen output stream.
     * @param string   $from      Y-m-d start date.
     * @param string   $to        Y-m-d end date.
     * @param int      $author_id 0 = all authors; > 0 = restrict to this author.
     */
    private static function export_authors( $output, string $from, string $to, int $author_id = 0 ): void {
        fputcsv( $output, array(
            'Rank', 'Author ID', 'Display Name', 'Email', 'Role',
            'Tracked Posts', 'Total Views', 'Unique Visitors', 'Avg. time (s)',
        ) );

        $rows     = GreenOrbStatistics_Database::get_views_by_author( $from, $to, 500, $author_id );
        $uv_map   = GreenOrbStatistics_Database::get_unique_visitors_by_author( $from, $to, $author_id );
        $dur_map  = GreenOrbStatistics_Database::get_avg_duration_by_author( $from, $to, $author_id );

        foreach ( $rows as $rank => $row ) {
            $user     = get_userdata( (int) $row->author_id );
            $roles    = $user ? implode( ', ', (array) $user->roles ) : '';
            fputcsv( $output, array(
                $rank + 1,
                $row->author_id,
                $user ? $user->display_name : 'User #' . $row->author_id,
                $user ? $user->user_email   : '',
                $roles,
                $row->post_count,
                $row->total_views,
                $uv_map[ (int) $row->author_id ] ?? 0,
                isset( $dur_map[ (int) $row->author_id ] )
                    ? round( $dur_map[ (int) $row->author_id ], 1 )
                    : '',
            ) );
        }
    }

    /**
     * Export the individual visits log — one row per visit page-view.
     *
     * Mirrors all filters available on the Visits Log screen: date range,
     * optional post-ID, post-type, title search, sort column and direction.
     * Capped at 50,000 rows to protect server memory.
     *
     * Columns: Date, Time, Visitor, Total Visits, Session ID,
     *          Duration (s), Duration, Device, Browser, Country, City,
     *          Referrer, Post Title
     */
    private static function export_visits_log(
        $output,
        string $from,
        string $to,
        int    $post_id       = 0,
        string $post_type     = '',
        string $title_search  = '',
        string $orderby       = 'visited_at',
        string $order         = 'DESC',
        string $referrer_host = '',
        string $country_code  = '',
        string $event_type    = '',
        string $event_target  = '',
        string $archive_page_type = ''
    ): void {
        fputcsv( $output, array(
            'Date', 'Time', 'Visitor (8-char)', 'Total Visits', 'Session ID',
            'Duration (s)', 'Duration', 'Device', 'Browser',
            'Country', 'City', 'Referrer', 'Post Title',
        ) );

        $rows = GreenOrbStatistics_Database::get_individual_visits(
            $from, $to, $post_id, 50000, 0, $orderby, $order, $post_type, $title_search,
            $referrer_host, $country_code, $event_type, $event_target, $archive_page_type
        );

        foreach ( $rows as $row ) {
            // Resolve post title
            $page_type = $row->page_type ?? 'single';
            if ( $page_type === 'single' ) {
                $wp_post    = get_post( (int) $row->post_id );
                $post_title = $wp_post ? $wp_post->post_title : 'Post ID ' . (int) $row->post_id . ' (deleted)';
            } else {
                $post_title = class_exists( 'GreenOrbStatistics_PageType' )
                    ? GreenOrbStatistics_PageType::get_label( $page_type )
                    : $page_type;
            }

            // Human-readable duration
            $dur = $row->duration_seconds !== null ? (int) $row->duration_seconds : null;
            if ( $dur === null ) {
                $dur_fmt = '';
            } elseif ( $dur < 60 ) {
                $dur_fmt = $dur . 's';
            } elseif ( $dur < 3600 ) {
                $dur_fmt = floor( $dur / 60 ) . 'm ' . ( $dur % 60 ) . 's';
            } else {
                $dur_fmt = floor( $dur / 3600 ) . 'h ' . ( floor( $dur / 60 ) % 60 ) . 'm';
            }

            fputcsv( $output, array(
                gmdate( 'Y-m-d', strtotime( $row->visited_at ) ),
                gmdate( 'H:i:s', strtotime( $row->visited_at ) ),
                substr( $row->visitor_hash ?? '', 0, 8 ),
                $row->view_count ?? '',
                $row->session_id ?? '',
                $dur ?? '',
                $dur_fmt,
                ucfirst( $row->device_type ?? '' ),
                ucfirst( $row->browser ?? '' ),
                class_exists( 'GreenOrbStatistics_Geo_Detector' ) ? GreenOrbStatistics_Geo_Detector::get_country_name( $row->country_code ?? '' ) : ( $row->country_code ?? '' ),
                $row->city_name ?? '',
                $row->referrer_host ?? '',
                $post_title,
            ) );
        }
    }

    /**
     * Render the export form HTML.
     * Outputs a small form with date range inputs and an Export button.
     *
     * @param  string $from         Current from date
     * @param  string $to           Current to date
     * @param  string $export_type  'summary' | 'referrers' | 'devices' | 'geography' | 'authors'
     */
    public static function render_export_form( string $from, string $to, string $export_type = 'summary' ): void {
        ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
              class="greenorb-export-form">
            <?php wp_nonce_field( 'greenorb_statistics_export_csv' ); ?>
            <input type="hidden" name="action"      value="greenorb_statistics_export_csv">
            <input type="hidden" name="export_type" value="<?php echo esc_attr( $export_type ); ?>">
            <input type="hidden" name="from"        value="<?php echo esc_attr( $from ); ?>">
            <input type="hidden" name="to"          value="<?php echo esc_attr( $to ); ?>">
            <button type="submit" class="button button-secondary">
                ⬇ Export CSV
            </button>
        </form>
        <?php
    }

    /**
     * Extended export form that supports arbitrary extra hidden fields.
     *
     * @param  array $params  Must include: export_type, from, to.
     *                        Any additional key/value pairs are added as hidden inputs.
     *                        Allowed extra keys: author_id, post_id, post_type.
     */
    public static function render_export_form_extended( array $params ): void {
        $export_type = sanitize_key( $params['export_type'] ?? 'summary' );
        $from        = sanitize_text_field( $params['from'] ?? '' );
        $to          = sanitize_text_field( $params['to']   ?? '' );
        $allowed_extra = array( 'author_id', 'post_id', 'post_type', 'taxonomy', 'term_id', 'page_type' );
        ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
              class="greenorb-export-form">
            <?php wp_nonce_field( 'greenorb_statistics_export_csv' ); ?>
            <input type="hidden" name="action"      value="greenorb_statistics_export_csv">
            <input type="hidden" name="export_type" value="<?php echo esc_attr( $export_type ); ?>">
            <input type="hidden" name="from"        value="<?php echo esc_attr( $from ); ?>">
            <input type="hidden" name="to"          value="<?php echo esc_attr( $to ); ?>">
            <?php foreach ( $allowed_extra as $key ) : ?>
                <?php if ( isset( $params[ $key ] ) ) : ?>
                <input type="hidden" name="<?php echo esc_attr( $key ); ?>"
                       value="<?php echo esc_attr( $params[ $key ] ); ?>">
                <?php endif; ?>
            <?php endforeach; ?>
            <button type="submit" class="button button-secondary">
                ⬇ Export CSV
            </button>
        </form>
        <?php
    }
}

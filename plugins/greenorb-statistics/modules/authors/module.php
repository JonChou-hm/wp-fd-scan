<?php
/**
 * GreenOrbStatistics — Authors Module
 *
 * Multi-author analytics: aggregate views, unique visitors, avg duration,
 * and post count per WordPress user, with drill-down to individual posts.
 *
 * Features:
 *   - Overview table: all authors ranked by views, with trend vs previous period
 *   - Bar chart: top authors visualised via Chart.js
 *   - Author detail: scoped "All Posts by Traffic" view for a single author
 *   - Author-scoped access: users with VIEW but not MANAGE see only their own stats
 *   - CSV export for both overview and individual author data
 *   - Date range picker matching every other GreenOrb Statistics page
 *
 * No schema changes are required — the module joins wp_posts on the existing
 * post_id column in the visits and summary tables.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_Authors_Module implements GreenOrbStatistics_Module {
    // Read-only admin report view-state (sort / paginate / filter / range) comes from
    // the query string; these screens are capability-gated and change nothing, so no
    // nonce is required. State-changing actions use POST and are nonce-verified
    // separately (and still trip NonceVerification.Missing).
    // phpcs:disable WordPress.Security.NonceVerification.Recommended


    public static function activate(): void {}
    public static function deactivate(): void {}

    public static function init(): void {
        // Priority 28 — sits between Geography (25) and Devices (30) in the nav.
        add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 28 );
    }

    // ── Menu ─────────────────────────────────────────────────────────────

    public static function register_menu(): void {
        $scope = GreenOrbStatistics_Capabilities::get_author_scope();

        // Scoped users (Authors) see "My Stats"; full-access users see "Authors".
        $menu_label = $scope > 0 ? '✍ My Stats' : '✍ Authors';

        add_submenu_page(
            'greenorb-statistics',
            'GreenOrb Statistics — Author Analytics',
            $menu_label,
            GreenOrbStatistics_Capabilities::VIEW,
            'greenorb-authors',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render' ), 'authors:report' )
        );
    }

    // ── Router ───────────────────────────────────────────────────────────

    public static function render(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) {
            wp_die( esc_html__( 'You do not have permission to view this page.', 'greenorb-statistics' ) );
        }

        $scope = GreenOrbStatistics_Capabilities::get_author_scope();

        // Scoped users always see their own detail page.
        if ( $scope > 0 ) {
            self::render_author_detail( $scope );
            return;
        }

        // Full-access: show overview or a specific author's detail.
        $author_id = isset( $_GET['author_id'] ) ? absint( $_GET['author_id'] ) : 0;
        if ( $author_id > 0 ) {
            self::render_author_detail( $author_id );
        } else {
            self::render_overview();
        }
    }

    // ── Overview: all authors ─────────────────────────────────────────────

    private static function render_overview(): void {
        GreenOrbStatistics_Chart_Helper::enqueue_chartjs();
        $rp   = GreenOrbStatistics_View::get_range_from_request();
        $range = $rp['range'];
        $from  = $rp['from'];
        $to    = $rp['to'];

        list( $from, $to, $range_label ) = GreenOrbStatistics_Reports_Module::resolve_range( $range, $from, $to );

        $base_url = add_query_arg( array(
            'page'  => 'greenorb-authors',
            'range' => $range,
            'from'  => $from,
            'to'    => $to,
        ), admin_url( 'admin.php' ) );

        // ── Primary data ──────────────────────────────────────────────────
        $rows    = GreenOrbStatistics_Database::get_views_by_author( $from, $to, 100 );
        $uv_map  = GreenOrbStatistics_Database::get_unique_visitors_by_author( $from, $to );
        $dur_map = GreenOrbStatistics_Database::get_avg_duration_by_author( $from, $to );

        // ── Previous period for trend ─────────────────────────────────────
        $days_diff = max( 1, (int) round( ( strtotime( $to ) - strtotime( $from ) ) / 86400 ) );
        $prev_to   = gmdate( 'Y-m-d', strtotime( $from . ' -1 day' ) );
        $prev_from = gmdate( 'Y-m-d', strtotime( $prev_to . ' -' . $days_diff . ' days' ) );
        $prev_rows = GreenOrbStatistics_Database::get_views_by_author( $prev_from, $prev_to, 100 );
        $prev_map  = array();
        foreach ( $prev_rows as $pr ) {
            $prev_map[ (int) $pr->author_id ] = (int) $pr->total_views;
        }

        // ── Enrich rows ───────────────────────────────────────────────────
        $authors      = array();
        $chart_labels = array();
        $chart_data   = array();
        $max_views    = 0;

        foreach ( $rows as $i => $row ) {
            $aid      = (int) $row->author_id;
            $user     = get_userdata( $aid );
            if ( ! $user ) continue;

            $total    = (int) $row->total_views;
            $prev     = $prev_map[ $aid ] ?? null;
            $max_views = max( $max_views, $total );

            if ( $prev !== null ) {
                if ( $prev > 0 ) {
                    $trend_pct   = round( ( $total - $prev ) / $prev * 100 );
                    $trend_class = $trend_pct >= 0 ? 'greenorb-trend--positive' : 'greenorb-trend--negative';
                    $trend_label = ( $trend_pct >= 0 ? '↑' : '↓' ) . abs( $trend_pct ) . '%';
                } else {
                    $trend_class = 'greenorb-trend--positive';
                    $trend_label = 'New';
                }
            } else {
                $trend_class = '';
                $trend_label = '—';
            }

            $dur      = $dur_map[ $aid ] ?? null;
            $dur_fmt  = self::format_duration( $dur !== null ? (int) round( $dur ) : null );

            $visits_url = add_query_arg( array(
                'page'      => 'greenorb-visits',
                'range'     => $range,
                'from'      => $from,
                'to'        => $to,
                'author_id' => $aid,
            ), admin_url( 'admin.php' ) );

            $detail_url = add_query_arg( array(
                'page'      => 'greenorb-authors',
                'range'     => $range,
                'from'      => $from,
                'to'        => $to,
                'author_id' => $aid,
            ), admin_url( 'admin.php' ) );

            $authors[] = array(
                'rank'        => $i + 1,
                'author_id'   => $aid,
                'display_name'=> $user->display_name,
                'avatar'      => get_avatar( $aid, 32, '', '', array( 'class' => 'greenorb-au-avatar-img' ) ),
                'roles'       => implode( ', ', (array) $user->roles ),
                'post_count'  => (int) $row->post_count,
                'total_views' => $total,
                'visitors'    => $uv_map[ $aid ] ?? 0,
                'avg_duration'=> $dur_fmt,
                'trend_class' => $trend_class,
                'trend_label' => $trend_label,
                'bar_pct'     => $max_views > 0 ? round( $total / $max_views * 100 ) : 0,
                'detail_url'  => $detail_url,
                'visits_url'  => $visits_url,
            );

            // Chart: top 10 only
            if ( $i < 10 ) {
                $chart_labels[] = $user->display_name;
                $chart_data[]   = $total;
            }
        }

        // ── Summary stats ─────────────────────────────────────────────────
        $total_period_views   = array_sum( array_column( $authors, 'total_views' ) );
        $top_author_name      = ! empty( $authors ) ? $authors[0]['display_name'] : '—';
        $top_author_views     = ! empty( $authors ) ? $authors[0]['total_views']  : 0;
        $prev_total_views     = array_sum( $prev_map );
        $site_trend_pct       = ( $prev_total_views > 0 )
            ? round( ( $total_period_views - $prev_total_views ) / $prev_total_views * 100 )
            : null;

        $data = array(
            'range'             => $range,
            'from'              => $from,
            'to'                => $to,
            'range_label'       => $range_label,
            'base_url'          => $base_url,
            'authors'           => $authors,
            'author_count'      => count( $authors ),
            'total_period_views'=> $total_period_views,
            'top_author_name'   => $top_author_name,
            'top_author_views'  => $top_author_views,
            'site_trend_pct'    => $site_trend_pct,
            'chart_labels'      => $chart_labels,
            'chart_data'        => $chart_data,
            'export_from'       => $from,
            'export_to'         => $to,
            'breadcrumbs'       => GreenOrbStatistics_Breadcrumbs::get_incoming(),
            'breadcrumb_title'  => 'Author Analytics',
        );

        GreenOrbStatistics_View::page( 'authors/report', $data );
    }

    // ── Detail: single author's posts ────────────────────────────────────

    private static function render_author_detail( int $author_id ): void {
        $user = get_userdata( $author_id );
        if ( ! $user ) {
            wp_die( esc_html__( 'Author not found.', 'greenorb-statistics' ) );
        }

        $scope    = GreenOrbStatistics_Capabilities::get_author_scope();
        $is_scoped = ( $scope > 0 );

        $rp    = GreenOrbStatistics_View::get_range_from_request();
        $range = $rp['range'];
        $from  = $rp['from'];
        $to    = $rp['to'];

        list( $from, $to, $range_label ) = GreenOrbStatistics_Reports_Module::resolve_range( $range, $from, $to );

        $base_url = add_query_arg( array(
            'page'      => 'greenorb-authors',
            'author_id' => $author_id,
            'range'     => $range,
            'from'      => $from,
            'to'        => $to,
        ), admin_url( 'admin.php' ) );

        // Back link: scoped users have nowhere to go back to, so link to dashboard.
        $back_url = $is_scoped
            ? admin_url( 'admin.php?page=greenorb-statistics' )
            : add_query_arg( array(
                'page'  => 'greenorb-authors',
                'range' => $range,
                'from'  => $from,
                'to'    => $to,
              ), admin_url( 'admin.php' ) );

        // ── Posts for this author ─────────────────────────────────────────
        // Use get_top_posts() and filter by author — avoids duplicating the
        // complex live+historical merge logic.
        $all_rows = GreenOrbStatistics_Database::get_top_posts( 9999, $from, $to, false );
        $filtered = array();
        foreach ( $all_rows as $row ) {
            if ( empty( $row->post_id ) ) continue;
            $post = get_post( (int) $row->post_id );
            if ( ! $post || $post->post_author != $author_id ) continue;
            if ( isset( $row->page_type ) && $row->page_type !== 'single' ) continue;
            $filtered[] = $row;
        }

        $per_page    = 50;
        $paged       = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
        $total       = count( $filtered );
        $total_pages = max( 1, (int) ceil( $total / $per_page ) );
        $paged       = min( $paged, $total_pages );
        $offset      = ( $paged - 1 ) * $per_page;
        $page_items  = array_slice( $filtered, $offset, $per_page );

        // ── Enrichment ────────────────────────────────────────────────────
        $avg_dur_map = GreenOrbStatistics_Database::get_avg_duration_by_post_keys( $from, $to );
        $uv_map      = GreenOrbStatistics_Database::get_unique_visitors_by_post_keys( $from, $to );

        $days_diff = max( 1, (int) round( ( strtotime( $to ) - strtotime( $from ) ) / 86400 ) );
        $prev_to   = gmdate( 'Y-m-d', strtotime( $from . ' -1 day' ) );
        $prev_from = gmdate( 'Y-m-d', strtotime( $prev_to . ' -' . $days_diff . ' days' ) );
        $prev_all  = GreenOrbStatistics_Database::get_top_posts( 9999, $prev_from, $prev_to, false );
        $prev_map  = array();
        foreach ( $prev_all as $pr ) {
            $prev_map[ $pr->post_id . '|single' ] = (int) $pr->total_views;
        }

        $items = array();
        foreach ( $page_items as $i => $row ) {
            $post = get_post( (int) $row->post_id );
            if ( ! $post ) continue;
            $post_key   = $row->post_id . '|single';
            $prev_views = $prev_map[ $post_key ] ?? null;

            if ( $prev_views !== null ) {
                if ( $prev_views > 0 ) {
                    $trend_pct   = round( ( (int) $row->total_views - $prev_views ) / $prev_views * 100 );
                    $trend_class = $trend_pct >= 0 ? 'greenorb-trend--positive' : 'greenorb-trend--negative';
                    $trend_label = ( $trend_pct >= 0 ? '↑' : '↓' ) . abs( $trend_pct ) . '%';
                } else {
                    $trend_class = 'greenorb-trend--positive';
                    $trend_label = 'New';
                }
            } else {
                $trend_class = '';
                $trend_label = '—';
            }

            $dur     = $avg_dur_map[ $post_key ] ?? null;
            $dur_fmt = self::format_duration( $dur !== null ? (int) round( $dur ) : null );

            $items[] = array(
                'rank'        => $offset + $i + 1,
                'title'       => $post->post_title,
                'detail_url'  => add_query_arg( array(
                    'page'    => 'greenorb-post-detail',
                    'post_id' => (int) $row->post_id,
                    'range'   => $range,
                    'from'    => $from,
                    'to'      => $to,
                ), admin_url( 'admin.php' ) ),
                'total_views' => (int) $row->total_views,
                'visitors'    => $uv_map[ $post_key ] ?? 0,
                'trend_class' => $trend_class,
                'trend_label' => $trend_label,
                'avg_duration'=> $dur_fmt,
            );
        }

        // ── Author-level aggregates ───────────────────────────────────────
        $au_rows  = GreenOrbStatistics_Database::get_views_by_author( $from, $to, 1, $author_id );
        $au_uv    = GreenOrbStatistics_Database::get_unique_visitors_by_author( $from, $to, $author_id );
        $au_dur   = GreenOrbStatistics_Database::get_avg_duration_by_author( $from, $to, $author_id );

        $au_views    = ! empty( $au_rows ) ? (int) $au_rows[0]->total_views : 0;
        $au_visitors = $au_uv[ $author_id ] ?? 0;
        $au_dur_fmt  = self::format_duration(
            isset( $au_dur[ $author_id ] ) ? (int) round( $au_dur[ $author_id ] ) : null
        );

        $data = array(
            'range'             => $range,
            'from'              => $from,
            'to'                => $to,
            'range_label'       => $range_label,
            'base_url'          => $base_url,
            'back_url'          => $back_url,
            'author_id'         => $author_id,
            'display_name'      => $user->display_name,
            'avatar'            => get_avatar( $author_id, 64, '', '', array( 'class' => 'greenorb-au-hero-avatar-img' ) ),
            'roles'             => implode( ', ', (array) $user->roles ),
            'user_email'        => $user->user_email,
            'is_scoped'         => $is_scoped,
            'items'             => $items,
            'total'             => $total,
            'paged'             => $paged,
            'total_pages'       => $total_pages,
            'per_page'          => $per_page,
            'total_views'       => $au_views,
            'total_visitors'    => $au_visitors,
            'avg_duration'      => $au_dur_fmt,
            'tracked_posts'     => count( $filtered ),
            'export_from'       => $from,
            'export_to'         => $to,
            'breadcrumbs'       => GreenOrbStatistics_Breadcrumbs::get_incoming(),
            'breadcrumb_title'  => $is_scoped ? 'My Stats' : $user->display_name,
        );

        GreenOrbStatistics_View::page( 'authors/author-posts', $data );
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /**
     * Format a duration in seconds to a human-readable string.
     *
     * @param  int|null $seconds  null = no data.
     * @return string             e.g. "2m 34s", "45s", or "—".
     */
    public static function format_duration( ?int $seconds ): string {
        if ( $seconds === null ) return '—';
        if ( $seconds < 60 )    return $seconds . 's';
        if ( $seconds < 3600 )  return floor( $seconds / 60 ) . 'm ' . ( $seconds % 60 ) . 's';
        return floor( $seconds / 3600 ) . 'h ' . ( floor( $seconds / 60 ) % 60 ) . 'm';
    }
}

<?php
/**
 * GreenOrbStatistics_Reports_Misc — Annotation AJAX, layout customiser, full-list & taxonomy pages.
 * Extracted from modules/reports/module.php for maintainability; composed into
 * GreenOrbStatistics_Reports_Module via `use`. Public API unchanged.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

trait GreenOrbStatistics_Reports_Misc {

    /**
     * Numeric sort key for a rendered trend label ('↑23%', '↓8%', 'New', '—') —
     * emitted as data-sort-value for the client-side table sorter, since the
     * visible label isn't parseable as a number. "New" ranks above any measured
     * growth; '—' (no prior-period data) sinks below any measured trend.
     */
    public static function trend_sort_value( string $label ): int {
        if ( 'New' === $label ) {
            return 999999;
        }
        if ( '' === $label || '—' === $label ) {
            return -999999;
        }
        $pct = (int) preg_replace( '/[^0-9]/', '', $label );
        return ( false !== strpos( $label, '↓' ) ) ? -$pct : $pct;
    }

    // Read-only admin report view-state (paginate / filter / range) comes from the
    // query string; these screens are capability-gated and change nothing, so no
    // nonce is required. State-changing actions use POST and are nonce-verified
    // separately (and still trip NonceVerification.Missing).
    // phpcs:disable WordPress.Security.NonceVerification.Recommended

    // ── Annotation AJAX handlers ─────────────────────────────────────────────

    public static function ajax_annotation_save(): void {
        check_ajax_referer( 'greenorb_statistics_annotations', '_wpnonce' );

        if ( ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) {
            wp_send_json_error( array( 'message' => 'Insufficient permissions.' ) );
        }

        $date  = isset( $_POST['date'] )  ? sanitize_text_field( wp_unslash( $_POST['date'] ) )  : '';
        $label = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';
        $color = isset( $_POST['color'] ) ? sanitize_text_field( wp_unslash( $_POST['color'] ) ) : '#e87200';

        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || $label === '' ) {
            wp_send_json_error( array( 'message' => 'Date and note are required.' ) );
        }

        $id = class_exists( 'GreenOrbStatistics_Annotations' ) ? GreenOrbStatistics_Annotations::save( $date, $label, $color ) : false;

        if ( $id ) {
            wp_send_json_success( array( 'id' => $id ) );
        } else {
            wp_send_json_error( array( 'message' => 'Could not save annotation.' ) );
        }
    }

    public static function ajax_annotation_delete(): void {
        check_ajax_referer( 'greenorb_statistics_annotations', '_wpnonce' );

        if ( ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) {
            wp_send_json_error( array( 'message' => 'Insufficient permissions.' ) );
        }

        $id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;

        if ( ! $id ) {
            wp_send_json_error( array( 'message' => 'Invalid ID.' ) );
        }

        if ( class_exists( 'GreenOrbStatistics_Annotations' ) ) {
            GreenOrbStatistics_Annotations::delete( $id );
        }

        wp_send_json_success();
    }


    // ── Overview layout customiser ───────────────────────────────────────────

    /**
     * Canonical list of overview panels with display labels and hide permissions.
     * Add new panels here — existing users will see them appended at the end.
     */
    private static function get_panel_registry(): array {
        return array(
            'stat_cards'    => array( 'label' => 'Summary Stat Cards',                 'can_hide' => false, 'default_order' => 1  ),
            'main_chart'    => array( 'label' => 'Views Over Time Chart',              'can_hide' => true,  'default_order' => 2  ),
            'plays'         => array( 'label' => 'Top Played Tracks',                  'can_hide' => true,  'default_order' => 3  ),
            'downloads'     => array( 'label' => 'Top Downloads',                      'can_hide' => true,  'default_order' => 4  ),
            'top_content'   => array( 'label' => 'Top Content',                        'can_hide' => true,  'default_order' => 5  ),
            'top_authors'   => array( 'label' => 'Top Authors',                        'can_hide' => true,  'default_order' => 6  ),
            'categories'    => array( 'label' => 'Top 10 Categories',                   'can_hide' => true,  'default_order' => 7  ),
            'tags'          => array( 'label' => 'Top 10 Tags',                        'can_hide' => true,  'default_order' => 8  ),
            'utm'           => array( 'label' => 'Campaign Attribution (UTM)',          'can_hide' => true,  'default_order' => 9  ),
            'search_terms'  => array( 'label' => 'On-Site Search Terms',               'can_hide' => true,  'default_order' => 10 ),
            'outbound'      => array( 'label' => 'Top Outbound Destinations',          'can_hide' => true,  'default_order' => 11 ),
            'affiliates'    => array( 'label' => 'Top Affiliate Links',                'can_hide' => true,  'default_order' => 12 ),
            'scroll_depth'  => array( 'label' => 'Scroll Depth Funnel',                'can_hide' => true,  'default_order' => 13 ),
            // 'live_visitors' removed in 2.26.1 — it duplicated the Overview's
            // live panel on a date-ranged page; saved layouts referencing it
            // are filtered out below.
            'annotations'    => array( 'label' => 'Chart Annotations',                  'can_hide' => true,  'default_order' => 15 ),
            'busiest_hours'  => array( 'label' => '⏰ Busiest Hour of Day',             'can_hide' => true,  'default_order' => 16 ),
            'busiest_dow'    => array( 'label' => '📅 Busiest Day of Week',             'can_hide' => true,  'default_order' => 17 ),
            'session_depth'  => array( 'label' => '📊 Session Depth',                  'can_hide' => true,  'default_order' => 18 ),
            'session_duration_bands' => array( 'label' => '⏱ Session Duration Bands',  'can_hide' => true,  'default_order' => 19 ),
            'entry_bounce'   => array( 'label' => '🚪 Entry Page Bounce Rates',         'can_hide' => true,  'default_order' => 20 ),
            'visitor_loyalty'=> array( 'label' => '🏆 Visitor Loyalty Segments',        'can_hide' => true,  'default_order' => 21 ),
            'session_conversion' => array( 'label' => '🎵 Session Conversion (Media)',  'can_hide' => true,  'default_order' => 22 ),
            'clicks'         => array( 'label' => '👆 Top Tracked Clicks',             'can_hide' => true,  'default_order' => 23 ),
        );
    }

    /**
     * Load the current user's saved layout, merged with the registry so new
     * panels are always appended and removed panels are silently ignored.
     *
     * @return array{ order: string[], hidden: string[], widths: array<string,string>, visible_rows: array[] }
     */
    private static function get_user_layout(): array {
        $registry    = self::get_panel_registry();
        $default_ids = array_keys( $registry );
        $saved       = get_user_meta( get_current_user_id(), 'greenorb_statistics_overview_layout', true );

        if ( empty( $saved ) || ! is_array( $saved ) ) {
            $default_rows = GreenOrbStatistics_Layout_Helper::get_layout_rows( $default_ids, array() );
            return array(
                'order'        => $default_ids,
                'hidden'       => array(),
                'widths'       => array(),
                'visible_rows' => GreenOrbStatistics_Layout_Helper::visible_rows( $default_rows, array() ),
            );
        }

        $valid_ids    = $default_ids;
        $saved_order  = ( isset( $saved['order'] )  && is_array( $saved['order'] ) )  ? $saved['order']  : $default_ids;
        $saved_hidden = ( isset( $saved['hidden'] ) && is_array( $saved['hidden'] ) ) ? $saved['hidden'] : array();

        // Keep only IDs the registry still knows about.
        $saved_order  = array_values( array_filter( $saved_order,  static function( $id ) use ( $valid_ids ) { return in_array( $id, $valid_ids, true ); } ) );
        $saved_hidden = array_values( array_filter( $saved_hidden, static function( $id ) use ( $valid_ids ) { return in_array( $id, $valid_ids, true ); } ) );

        // Append any panels added to the registry since the user last saved.
        foreach ( $valid_ids as $id ) {
            if ( ! in_array( $id, $saved_order, true ) ) {
                $saved_order[] = $id;
            }
        }

        // Panels with can_hide = false must always remain visible.
        foreach ( $registry as $id => $meta ) {
            if ( ! $meta['can_hide'] ) {
                $saved_hidden = array_values( array_diff( $saved_hidden, array( $id ) ) );
            }
        }

        // Widths: 'full', 'half', or 'third' per panel.
        $allowed_widths = array( 'full', 'half', 'third' );
        $saved_widths   = isset( $saved['widths'] ) && is_array( $saved['widths'] ) ? $saved['widths'] : array();
        $widths         = array();
        foreach ( $saved_widths as $panel_id => $width ) {
            $panel_id = sanitize_key( (string) $panel_id );
            if ( in_array( $panel_id, $valid_ids, true ) && in_array( $width, $allowed_widths, true ) ) {
                $widths[ $panel_id ] = $width;
            }
        }

        $hidden_map   = array_flip( $saved_hidden );
        $rows         = GreenOrbStatistics_Layout_Helper::get_layout_rows( $saved_order, $widths );
        $visible_rows = GreenOrbStatistics_Layout_Helper::visible_rows( $rows, $hidden_map );

        return array(
            'order'        => $saved_order,
            'hidden'       => $saved_hidden,
            'widths'       => $widths,
            'visible_rows' => $visible_rows,
        );
    }

    /**
     * AJAX: Save the current user's panel order and visibility preferences.
     */
    public static function ajax_save_layout(): void {
        check_ajax_referer( 'greenorb_statistics_layout', '_wpnonce' );

        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) {
            wp_send_json_error( array( 'message' => 'Permission denied.' ) );
        }

        $registry  = self::get_panel_registry();
        $valid_ids = array_keys( $registry );

        // Nonce verified above; raw arrays are unslashed here and every value is sanitised
        // with sanitize_key() + whitelisted against $valid_ids / the registry below.
        // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $raw_order  = isset( $_POST['order'] )  ? (array) wp_unslash( $_POST['order'] )  : array();
        $raw_hidden = isset( $_POST['hidden'] ) ? (array) wp_unslash( $_POST['hidden'] ) : array();
        $raw_widths = isset( $_POST['widths'] ) ? (array) wp_unslash( $_POST['widths'] ) : array();
        // phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

        $order  = array_values( array_filter( array_map( 'sanitize_key', $raw_order ),  static function( $id ) use ( $valid_ids ) { return in_array( $id, $valid_ids, true ); } ) );
        $hidden = array_values( array_filter( array_map( 'sanitize_key', $raw_hidden ), static function( $id ) use ( $valid_ids ) { return in_array( $id, $valid_ids, true ); } ) );

        // Never allow non-hideable panels to be marked hidden.
        foreach ( $registry as $id => $meta ) {
            if ( ! $meta['can_hide'] ) {
                $hidden = array_values( array_diff( $hidden, array( $id ) ) );
            }
        }

        $allowed_widths = array( 'full', 'half', 'third' );
        $widths         = array();
        foreach ( $raw_widths as $panel_id => $width ) {
            $panel_id = sanitize_key( (string) $panel_id );
            $width    = sanitize_key( (string) $width );
            if ( in_array( $panel_id, $valid_ids, true ) && in_array( $width, $allowed_widths, true ) ) {
                $widths[ $panel_id ] = $width;
            }
        }

        update_user_meta( get_current_user_id(), 'greenorb_statistics_overview_layout', array(
            'order'  => $order,
            'hidden' => $hidden,
            'widths' => $widths,
        ) );

        wp_send_json_success();
    }

    /**
     * AJAX: Reset the current user's layout to the registry default order.
     */
    public static function ajax_reset_layout(): void {
        check_ajax_referer( 'greenorb_statistics_layout', '_wpnonce' );

        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) {
            wp_send_json_error( array( 'message' => 'Permission denied.' ) );
        }

        delete_user_meta( get_current_user_id(), 'greenorb_statistics_overview_layout' );
        wp_send_json_success();
    }


    // ── Full-list pages ──────────────────────────────────────────────────────

    /** Shared helper: resolve range + prev period for list pages. */
    private static function list_page_range(): array {
        $rp          = GreenOrbStatistics_View::get_range_from_request();
        $range       = $rp['range'];
        $custom_from = $rp['from'];
        $custom_to   = $rp['to'];
        list( $from, $to, $range_label ) = self::resolve_range( $range, $custom_from, $custom_to );
        $prev_days = max( 1, (int) round( ( strtotime( $to ) - strtotime( $from ) ) / 86400 ) );
        $prev_to   = gmdate( 'Y-m-d', strtotime( $from . ' -1 day' ) );
        $prev_from = gmdate( 'Y-m-d', strtotime( $prev_to . ' -' . ( $prev_days - 1 ) . ' days' ) );
        return compact( 'range', 'from', 'to', 'range_label', 'prev_from', 'prev_to' );
    }

    /** Paginate a pre-fetched array and return current-page slice + metadata. */
    private static function paginate_array( array $rows, int $per_page = 50 ): array {
        $current_pg  = max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) );
        $total       = count( $rows );
        $total_pages = max( 1, (int) ceil( $total / $per_page ) );
        $current_pg  = min( $current_pg, $total_pages );
        $offset      = ( $current_pg - 1 ) * $per_page;
        return array(
            'items'       => array_slice( $rows, $offset, $per_page ),
            'total'       => $total,
            'total_pages' => $total_pages,
            'current_pg'  => $current_pg,
            'offset'      => $offset,
        );
    }

    // ── UTM full list ────────────────────────────────────────────────────────

    public static function render_utm_list(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) wp_die();
        $r      = self::list_page_range();
        $crumbs = GreenOrbStatistics_Breadcrumbs::get_incoming();
        $trail  = GreenOrbStatistics_Breadcrumbs::append( $crumbs, 'greenorb-utm-list', 'All UTM Campaigns' );

        $all_raw  = GreenOrbStatistics_Database::get_utm_combinations( $r['from'], $r['to'], 999 );
        $base_url = add_query_arg( array( 'page' => 'greenorb-utm-list', 'range' => $r['range'], 'from' => $r['from'], 'to' => $r['to'] ), admin_url( 'admin.php' ) );
        $pg       = self::paginate_array( $all_raw );

        $items = array();
        foreach ( $pg['items'] as $combo ) {
            $items[] = array(
                'utm_source'   => (string) $combo->utm_source,
                'utm_medium'   => (string) $combo->utm_medium,
                'utm_campaign' => (string) $combo->utm_campaign,
                'visit_count'  => (int) $combo->visit_count,
                'unique_visitors' => (int) $combo->unique_visitors,
                'detail_url'   => GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array(
                    'page'         => 'greenorb-utm-detail',
                    'utm_source'   => $combo->utm_source,
                    'utm_medium'   => $combo->utm_medium,
                    'utm_campaign' => $combo->utm_campaign,
                    'range'        => $r['range'], 'from' => $r['from'], 'to' => $r['to'],
                ), admin_url( 'admin.php' ) ), $trail ),
            );
        }

        GreenOrbStatistics_View::page( 'reports/list-utm', array(
            'breadcrumbs' => $crumbs, 'range' => $r['range'], 'from' => $r['from'],
            'to' => $r['to'], 'range_label' => $r['range_label'],
            'current_url' => admin_url( 'admin.php?page=greenorb-utm-list' ),
            'base_url' => $base_url, 'items' => $items,
            'total' => $pg['total'], 'total_pages' => $pg['total_pages'], 'current_pg' => $pg['current_pg'],
        ) );
    }

    // ── Search Terms full list ───────────────────────────────────────────────

    public static function render_search_terms_list(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) wp_die();
        $r      = self::list_page_range();
        $crumbs = GreenOrbStatistics_Breadcrumbs::get_incoming();
        $base_url = add_query_arg( array( 'page' => 'greenorb-search-terms', 'range' => $r['range'], 'from' => $r['from'], 'to' => $r['to'] ), admin_url( 'admin.php' ) );

        $all_raw = GreenOrbStatistics_Database::get_top_search_terms( $r['from'], $r['to'], 999 );
        $pg      = self::paginate_array( $all_raw );

        $items = array();
        foreach ( $pg['items'] as $i => $row ) {
            $items[] = array(
                'rank'  => $pg['offset'] + $i + 1,
                'term'  => (string) $row->value,
                'count' => (int) $row->views,
            );
        }

        GreenOrbStatistics_View::page( 'reports/list-search-terms', array(
            'breadcrumbs' => $crumbs, 'range' => $r['range'], 'from' => $r['from'],
            'to' => $r['to'], 'range_label' => $r['range_label'],
            'current_url' => admin_url( 'admin.php?page=greenorb-search-terms' ),
            'base_url' => $base_url, 'items' => $items,
            'total' => $pg['total'], 'total_pages' => $pg['total_pages'], 'current_pg' => $pg['current_pg'],
        ) );
    }

    // ── Outbound full list ───────────────────────────────────────────────────

    public static function render_outbound_list(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) wp_die();
        $r      = self::list_page_range();
        $crumbs = GreenOrbStatistics_Breadcrumbs::get_incoming();
        $trail  = GreenOrbStatistics_Breadcrumbs::append( $crumbs, 'greenorb-outbound', 'All Outbound Links' );
        $base_url = add_query_arg( array( 'page' => 'greenorb-outbound', 'range' => $r['range'], 'from' => $r['from'], 'to' => $r['to'] ), admin_url( 'admin.php' ) );

        $all_raw = GreenOrbStatistics_Database::get_top_outbound_hosts( $r['from'], $r['to'], 999 );
        $pg      = self::paginate_array( $all_raw );

        $items = array();
        foreach ( $pg['items'] as $i => $row ) {
            $items[] = array(
                'rank'       => $pg['offset'] + $i + 1,
                'host'       => (string) $row->host,
                'count'      => (int) $row->count,
                'visitors'   => (int) ( $row->unique_visitors ?? 0 ),
                'detail_url' => GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array(
                    'page' => 'greenorb-visits', 'outbound_host' => $row->host,
                    'range' => $r['range'], 'from' => $r['from'], 'to' => $r['to'],
                ), admin_url( 'admin.php' ) ), $trail ),
            );
        }

        GreenOrbStatistics_View::page( 'reports/list-outbound', array(
            'breadcrumbs' => $crumbs, 'range' => $r['range'], 'from' => $r['from'],
            'to' => $r['to'], 'range_label' => $r['range_label'],
            'current_url' => admin_url( 'admin.php?page=greenorb-outbound' ),
            'base_url' => $base_url, 'items' => $items,
            'total' => $pg['total'], 'total_pages' => $pg['total_pages'], 'current_pg' => $pg['current_pg'],
        ) );
    }

    // ── Affiliates full list ─────────────────────────────────────────────────

    public static function render_affiliates_list(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) wp_die();
        $r      = self::list_page_range();
        $crumbs = GreenOrbStatistics_Breadcrumbs::get_incoming();
        $trail  = GreenOrbStatistics_Breadcrumbs::append( $crumbs, 'greenorb-affiliates', 'All Affiliate Links' );
        $base_url = add_query_arg( array( 'page' => 'greenorb-affiliates', 'range' => $r['range'], 'from' => $r['from'], 'to' => $r['to'] ), admin_url( 'admin.php' ) );

        $has_events = class_exists( 'GreenOrbStatistics_Events' );
        $all_raw    = $has_events
            ? GreenOrbStatistics_Events::get_top_targets( GreenOrbStatistics_Events::TYPE_AFFILIATE, $r['from'], $r['to'], 999 )
            : array();
        $pg = self::paginate_array( $all_raw );

        $items = array();
        foreach ( $pg['items'] as $i => $row ) {
            $path    = (string) wp_parse_url( $row->event_target, PHP_URL_PATH );
            $items[] = array(
                'rank'       => $pg['offset'] + $i + 1,
                'label'      => $path ?: $row->event_target,
                'target'     => $row->event_target,
                'count'      => (int) $row->count,
                'visitors'   => (int) $row->unique_visitors,
                'detail_url' => GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array(
                    'page' => 'greenorb-visits', 'event_type' => 'affiliate',
                    'event_target' => $row->event_target,
                    'range' => $r['range'], 'from' => $r['from'], 'to' => $r['to'],
                ), admin_url( 'admin.php' ) ), $trail ),
            );
        }

        GreenOrbStatistics_View::page( 'reports/list-affiliates', array(
            'breadcrumbs' => $crumbs, 'range' => $r['range'], 'from' => $r['from'],
            'to' => $r['to'], 'range_label' => $r['range_label'],
            'current_url' => admin_url( 'admin.php?page=greenorb-affiliates' ),
            'base_url' => $base_url, 'items' => $items,
            'total' => $pg['total'], 'total_pages' => $pg['total_pages'], 'current_pg' => $pg['current_pg'],
        ) );
    }

    // ── Taxonomy analytics (categories / tags) ───────────────────────────────

    public static function render_categories_analytics(): void {
        self::render_taxonomy_analytics( 'category', 'greenorb-categories', '🗂 Categories', 'Category' );
    }

    public static function render_tags_analytics(): void {
        self::render_taxonomy_analytics( 'post_tag', 'greenorb-tags', '🏷 Tags', 'Tag' );
    }

    private static function render_taxonomy_analytics( string $taxonomy, string $page_slug, string $heading, string $singular ): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) wp_die();
        $r      = self::list_page_range();
        $crumbs = GreenOrbStatistics_Breadcrumbs::get_incoming();
        $trail  = GreenOrbStatistics_Breadcrumbs::append( $crumbs, $page_slug, $heading );
        $base_url = add_query_arg( array( 'page' => $page_slug, 'range' => $r['range'], 'from' => $r['from'], 'to' => $r['to'] ), admin_url( 'admin.php' ) );

        $all_raw      = GreenOrbStatistics_Database::get_views_by_taxonomy( $taxonomy, $r['from'], $r['to'], 999 );
        $prev_raw     = GreenOrbStatistics_Database::get_views_by_taxonomy( $taxonomy, $r['prev_from'], $r['prev_to'], 999 );
        $tax_avg_dur  = GreenOrbStatistics_Database::get_avg_duration_by_taxonomy( $taxonomy, $r['from'], $r['to'] );

        $prev_views_map = array();
        foreach ( $prev_raw as $prow ) {
            $prev_views_map[ (int) $prow->term_id ] = (int) $prow->total_views;
        }

        $pg            = self::paginate_array( $all_raw );
        $wp_manage_url = admin_url( 'edit-tags.php?taxonomy=' . $taxonomy );

        $items = array();
        foreach ( $pg['items'] as $i => $row ) {
            $term_id   = (int) $row->term_id;
            $term_link = get_term_link( $term_id, $taxonomy );
            $prev_v    = $prev_views_map[ $term_id ] ?? null;
            if ( $prev_v !== null ) {
                if ( $prev_v > 0 ) {
                    $tx_pct   = round( ( (int) $row->total_views - $prev_v ) / $prev_v * 100 );
                    $tx_class = $tx_pct >= 0 ? 'greenorb-trend--positive' : 'greenorb-trend--negative';
                    $tx_label = ( $tx_pct >= 0 ? '↑' : '↓' ) . abs( $tx_pct ) . '%';
                    $tx_sort  = (int) $tx_pct;
                } else {
                    $tx_class = 'greenorb-trend--positive';
                    $tx_label = 'New';
                    $tx_sort  = 999999;  // "New" sorts above any measured growth
                }
            } else {
                $tx_class = '';
                $tx_label = '—';
                $tx_sort  = -999999;     // no data sorts below any measured trend
            }
            $items[] = array(
                'rank'           => $pg['offset'] + $i + 1,
                'name'           => (string) $row->name,
                'term_id'        => $term_id,
                'front_url'      => is_wp_error( $term_link ) ? '' : $term_link,
                'total_views'    => (int) $row->total_views,
                'unique_visitors'=> (int) $row->unique_visitors,
                'trend_class'    => $tx_class,
                'trend_label'    => $tx_label,
                'trend_sort'     => $tx_sort,
                'avg_duration'   => $tax_avg_dur[ $term_id ] ?? null,
                'detail_url'     => GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array(
                    'page'     => 'greenorb-taxonomy-detail',
                    'taxonomy' => $taxonomy,
                    'term_id'  => $row->term_id,
                    'range'    => $r['range'], 'from' => $r['from'], 'to' => $r['to'],
                ), admin_url( 'admin.php' ) ), $trail ),
            );
        }

        GreenOrbStatistics_View::page( 'reports/list-taxonomy', array(
            'breadcrumbs'   => $crumbs, 'range' => $r['range'], 'from' => $r['from'],
            'to' => $r['to'], 'range_label' => $r['range_label'],
            'current_url'   => admin_url( 'admin.php?page=' . $page_slug ),
            'base_url'      => $base_url,
            'taxonomy'      => $taxonomy,
            'heading'       => $heading,
            'singular'      => $singular,
            'wp_manage_url' => $wp_manage_url,
            'max_views'     => ! empty( $all_raw ) ? (int) $all_raw[0]->total_views : 1,
            'items'         => $items,
            'total'         => $pg['total'], 'total_pages' => $pg['total_pages'], 'current_pg' => $pg['current_pg'],
        ) );
    }

    // ── Taxonomy term detail: posts in a category / tag by traffic ────────────

    public static function render_taxonomy_detail(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) wp_die();

        $term_id  = isset( $_GET['term_id'] )  ? absint( $_GET['term_id'] )                              : 0;
        $taxonomy = isset( $_GET['taxonomy'] ) ? sanitize_key( wp_unslash( $_GET['taxonomy'] ) )         : 'category';

        if ( ! $term_id ) wp_die( esc_html__( 'Invalid term.', 'greenorb-statistics' ) );

        $term = get_term( $term_id, $taxonomy );
        if ( ! $term || is_wp_error( $term ) ) wp_die( esc_html__( 'Term not found.', 'greenorb-statistics' ) );

        $r      = self::list_page_range();
        $crumbs = GreenOrbStatistics_Breadcrumbs::get_incoming();

        $tax_icon    = $taxonomy === 'category' ? '🗂' : '🏷';
        $heading     = $tax_icon . ' ' . $term->name;
        $list_slug   = $taxonomy === 'category' ? 'greenorb-categories' : 'greenorb-tags';
        $list_label  = $taxonomy === 'category' ? '🗂 Categories'  : '🏷 Tags';
        $base_url    = add_query_arg( array(
            'page'     => 'greenorb-taxonomy-detail',
            'taxonomy' => $taxonomy,
            'term_id'  => $term_id,
            'range'    => $r['range'],
            'from'     => $r['from'],
            'to'       => $r['to'],
        ), admin_url( 'admin.php' ) );

        $back_url = add_query_arg( array(
            'page'  => $list_slug,
            'range' => $r['range'],
            'from'  => $r['from'],
            'to'    => $r['to'],
        ), admin_url( 'admin.php' ) );

        // ── Posts in this term ─────────────────────────────────────────
        $all_rows = GreenOrbStatistics_Database::get_top_posts_by_term( $term_id, $taxonomy, $r['from'], $r['to'], 500 );

        $per_page    = 50;
        $pg          = self::paginate_array( $all_rows, $per_page );
        $page_items  = $pg['items'];

        // ── Enrichment ─────────────────────────────────────────────────
        $avg_dur_map = GreenOrbStatistics_Database::get_avg_duration_by_post_keys( $r['from'], $r['to'] );
        $uv_map      = GreenOrbStatistics_Database::get_unique_visitors_by_post_keys( $r['from'], $r['to'] );

        $prev_raw  = GreenOrbStatistics_Database::get_top_posts_by_term( $term_id, $taxonomy, $r['prev_from'], $r['prev_to'], 500 );
        $prev_map  = array();
        foreach ( $prev_raw as $pr ) {
            $prev_map[ (int) $pr->post_id ] = (int) $pr->total_views;
        }

        $items     = array();
        $max_views = ! empty( $all_rows ) ? (int) $all_rows[0]->total_views : 1;

        foreach ( $page_items as $i => $row ) {
            $post = get_post( (int) $row->post_id );
            if ( ! $post ) continue;

            $post_key   = $row->post_id . '|single';
            $prev_views = $prev_map[ (int) $row->post_id ] ?? null;

            if ( $prev_views !== null ) {
                if ( $prev_views > 0 ) {
                    $pct   = round( ( (int) $row->total_views - $prev_views ) / $prev_views * 100 );
                    $cls   = $pct >= 0 ? 'greenorb-trend--positive' : 'greenorb-trend--negative';
                    $lbl   = ( $pct >= 0 ? '↑' : '↓' ) . abs( $pct ) . '%';
                } else {
                    $cls = 'greenorb-trend--positive';
                    $lbl = 'New';
                }
            } else {
                $cls = '';
                $lbl = '—';
            }

            $dur     = $avg_dur_map[ $post_key ] ?? null;
            $dur_fmt = $dur !== null ? self::format_duration_plain( (int) round( $dur ) ) : '—';
            $bar_pct = $max_views > 0 ? round( (int) $row->total_views / $max_views * 100 ) : 0;

            $items[] = array(
                'rank'        => $pg['offset'] + $i + 1,
                'title'       => $post->post_title,
                'front_url'   => get_permalink( $post ) ?: '',
                'detail_url'  => GreenOrbStatistics_Breadcrumbs::stamp(
                    add_query_arg( array(
                        'page'    => 'greenorb-post-detail',
                        'post_id' => (int) $row->post_id,
                        'range'   => $r['range'], 'from' => $r['from'], 'to' => $r['to'],
                    ), admin_url( 'admin.php' ) ),
                    GreenOrbStatistics_Breadcrumbs::append( $crumbs, 'greenorb-taxonomy-detail', $heading, $base_url )
                ),
                'visits_url'  => add_query_arg( array(
                    'page'     => 'greenorb-visits',
                    'taxonomy' => $taxonomy,
                    'term_id'  => $term_id,
                    'range'    => $r['range'], 'from' => $r['from'], 'to' => $r['to'],
                ), admin_url( 'admin.php' ) ),
                'total_views' => (int) $row->total_views,
                'visitors'    => $uv_map[ $post_key ] ?? 0,
                'trend_class' => $cls,
                'trend_label' => $lbl,
                'avg_duration'=> $dur_fmt,
                'bar_pct'     => $bar_pct,
            );
        }

        // ── Term-level aggregates ──────────────────────────────────────
        $term_views    = array_sum( array_column(
            array_map( fn( $r ) => array( 'v' => (int) $r->total_views ), $all_rows ), 'v'
        ) );
        $term_link     = get_term_link( $term_id, $taxonomy );
        $front_url     = is_wp_error( $term_link ) ? '' : $term_link;

        GreenOrbStatistics_View::page( 'reports/taxonomy-detail', array(
            'breadcrumbs'   => $crumbs,
            'range'         => $r['range'],
            'from'          => $r['from'],
            'to'            => $r['to'],
            'range_label'   => $r['range_label'],
            'base_url'      => $base_url,
            'back_url'      => $back_url,
            'taxonomy'      => $taxonomy,
            'term_id'       => $term_id,
            'term_name'     => $term->name,
            'term_desc'     => $term->description,
            'front_url'     => $front_url,
            'heading'       => $heading,
            'list_label'    => $list_label,
            'tax_icon'      => $tax_icon,
            'items'         => $items,
            'max_views'     => $max_views,
            'total'         => $pg['total'],
            'total_pages'   => $pg['total_pages'],
            'current_pg'    => $pg['current_pg'],
            'term_views'    => $term_views,
            'tracked_posts' => count( $all_rows ),
            'export_from'   => $r['from'],
            'export_to'     => $r['to'],
        ) );
    }

}

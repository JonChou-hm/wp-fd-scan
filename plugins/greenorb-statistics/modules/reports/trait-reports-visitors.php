<?php
/**
 * GreenOrbStatistics_Reports_Visitors — UTM detail, visits log, visitors list & visitor detail.
 * Extracted from modules/reports/module.php for maintainability; composed into
 * GreenOrbStatistics_Reports_Module via `use`. Public API unchanged.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

trait GreenOrbStatistics_Reports_Visitors {
    // Read-only admin report view-state (sort / paginate / filter / range) comes from
    // the query string; these screens are capability-gated and change nothing, so no
    // nonce is required. State-changing actions use POST and are nonce-verified
    // separately (and still trip NonceVerification.Missing).
    // phpcs:disable WordPress.Security.NonceVerification.Recommended

    // ── UTM Campaign Detail page ─────────────────────────────────────────────

    /**
     * Detail page for a single utm_source + utm_medium + utm_campaign combination.
     * Shows a daily traffic chart and paginated visitor list for that UTM combo.
     * Linked from the Campaign Attribution table on the Reports dashboard.
     */
    public static function render_utm_detail(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) {
            wp_die( esc_html__( 'You do not have permission to view this page.', 'greenorb-statistics' ) );
        }
        GreenOrbStatistics_Chart_Helper::enqueue_chartjs();

        $utm_source   = isset( $_GET['utm_source'] )   ? sanitize_text_field( wp_unslash( $_GET['utm_source'] ) )   : '';
        $utm_medium   = isset( $_GET['utm_medium'] )   ? sanitize_text_field( wp_unslash( $_GET['utm_medium'] ) )   : '';
        $utm_campaign = isset( $_GET['utm_campaign'] ) ? sanitize_text_field( wp_unslash( $_GET['utm_campaign'] ) ) : '';

        $rp          = GreenOrbStatistics_View::get_range_from_request();
        $range       = $rp['range'];
        $custom_from = $rp['from'];
        $custom_to   = $rp['to'];
        list( $from, $to, $range_label ) = self::resolve_range( $range, $custom_from, $custom_to );

        $is_single_day = ( $from === $to );

        // Pagination
        $vl_per_page = 25;
        $vl_paged    = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $vl_offset   = ( $vl_paged - 1 ) * $vl_per_page;

        // Sorting (applied in SQL, spans every page of the visit list)
        $vl_allowed_orderby = array( 'visited_at', 'visitor_hash', 'duration_seconds', 'device_type', 'browser', 'country_code', 'referrer_host' );
        $vl_orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'visited_at'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( ! in_array( $vl_orderby, $vl_allowed_orderby, true ) ) $vl_orderby = 'visited_at';
        $vl_order = ( isset( $_GET['order'] ) && strtoupper( sanitize_text_field( wp_unslash( $_GET['order'] ) ) ) === 'ASC' ) ? 'ASC' : 'DESC';

        // Chart data — hourly with a previous-day overlay for a single day
        // (matching Reports/Visitors), daily with a previous-period overlay otherwise.
        $post_ann = class_exists( 'GreenOrbStatistics_Annotations' ) ? GreenOrbStatistics_Annotations::get_for_range( $from, $to ) : array();
        if ( $is_single_day ) {
            $utm_prev_day   = gmdate( 'Y-m-d', (int) strtotime( $from . ' -1 day' ) );
            $utm_prev_label = ( $from === current_time( 'Y-m-d' ) )
                ? 'Yesterday'
                : gmdate( 'M j', (int) strtotime( $utm_prev_day ) );
            $chart_rows   = GreenOrbStatistics_Database::get_utm_hourly_chart( $from, $utm_source, $utm_medium, $utm_campaign );
            $chart_config = GreenOrbStatistics_Chart_Helper::line_chart_hourly(
                $chart_rows,
                GreenOrbStatistics_Database::get_utm_hourly_chart( $utm_prev_day, $utm_source, $utm_medium, $utm_campaign ),
                $utm_prev_label
            );
        } else {
            $chart_rows    = GreenOrbStatistics_Database::get_utm_daily_chart( $from, $to, $utm_source, $utm_medium, $utm_campaign );
            $utm_days_diff = max( 1, (int) round( ( strtotime( $to ) - strtotime( $from ) ) / 86400 ) );
            $utm_prev_to   = gmdate( 'Y-m-d', strtotime( $from . ' -1 day' ) );
            $utm_prev_from = gmdate( 'Y-m-d', strtotime( $utm_prev_to . ' -' . $utm_days_diff . ' days' ) );
            $chart_config  = GreenOrbStatistics_Chart_Helper::line_chart_dual( $from, $to, $chart_rows, GreenOrbStatistics_Database::get_utm_daily_chart( $utm_prev_from, $utm_prev_to, $utm_source, $utm_medium, $utm_campaign ), $utm_prev_from, 'Prev. period', $post_ann );
        }

        // Visitor list
        $vl_total  = GreenOrbStatistics_Database::count_utm_visitor_list( $from, $to, $utm_source, $utm_medium, $utm_campaign );
        $vl_visits = GreenOrbStatistics_Database::get_utm_visitor_list( $from, $to, $utm_source, $utm_medium, $utm_campaign, $vl_per_page, $vl_offset, $vl_orderby, $vl_order );
        $vl_pages  = max( 1, (int) ceil( $vl_total / $vl_per_page ) );

        // Build breadcrumbs
        $utm_crumbs    = GreenOrbStatistics_Breadcrumbs::get_incoming();
        $utm_label     = $utm_source ?: ( $utm_medium ?: ( $utm_campaign ?: 'Unknown' ) );
        $base_url      = add_query_arg( array(
            'page'         => 'greenorb-utm-detail',
            'utm_source'   => $utm_source,
            'utm_medium'   => $utm_medium,
            'utm_campaign' => $utm_campaign,
        ), admin_url( 'admin.php' ) );
        $utm_out_trail = GreenOrbStatistics_Breadcrumbs::append( $utm_crumbs, 'greenorb-utm-detail', $utm_label, $base_url );

        $back_url = admin_url( 'admin.php?page=greenorb-reports&range=' . urlencode( $range ) . '&from=' . $from . '&to=' . $to );

        // Human-readable label for the page heading
        $parts = array_filter( array(
            $utm_source   !== '' ? $utm_source   : null,
            $utm_medium   !== '' ? $utm_medium   : null,
            $utm_campaign !== '' ? $utm_campaign : null,
        ) );
        $heading_label = $parts ? implode( ' / ', $parts ) : 'Direct (no UTM)';

        // Chart heading
        $today = current_time( 'Y-m-d' );
        if ( $is_single_day ) {
            $chart_heading = 'Visits by Hour — ' . ( $from === $today ? 'Today' : $from );
        } else {
            $chart_heading = 'Daily Visits — ' . $range_label;
        }

        // Pre-process visit rows (same pattern as render_post_detail)
        $vl_device_icons = array( 'mobile' => '📱', 'tablet' => '⬜', 'desktop' => '🖥️' );
        $vl_ref_icons    = array( 'search' => '🔍', 'social' => '📣', 'ai' => '🤖', 'other' => '🔗' );

        $vl_session_counts = array();
        foreach ( $vl_visits as $vl_v ) {
            $sid = $vl_v->session_id ?? '';
            if ( $sid !== '' ) {
                $vl_session_counts[ $sid ] = ( $vl_session_counts[ $sid ] ?? 0 ) + 1;
            }
        }
        $vl_multi_sessions = array_flip( array_keys( array_filter( $vl_session_counts, fn( $c ) => $c > 1 ) ) );

        $processed_visits = array();
        foreach ( $vl_visits as $vl_v ) {
            $sid           = $vl_v->session_id ?? '';
            $is_session    = $sid !== '' && isset( $vl_multi_sessions[ $sid ] );
            if ( $is_session ) {
                $hue            = (int) round( hexdec( substr( $sid, 0, 2 ) ) / 255 * 359 );
                $session_border = 'border-left:3px solid hsl(' . $hue . ',65%,55%); padding-left:9px;';
                $session_title  = 'Part of a multi-page session';
            } else {
                $session_border = 'border-left:3px solid transparent; padding-left:9px;';
                $session_title  = '';
            }
            $vl_device = strtolower( $vl_v->device_type ?? 'unknown' );
            if ( $vl_v->country_code ?? '' ) {
                $location_html = self::flag_emoji( $vl_v->country_code ) . ' ' . esc_html( GreenOrbStatistics_Geo_Detector::get_country_name( $vl_v->country_code ) );
                if ( $vl_v->city_name ?? '' ) {
                    $location_html .= '<br><span class="greenorb-city-sub">' . esc_html( $vl_v->city_name );
                    if ( ( $vl_v->region_name ?? '' ) && $vl_v->region_name !== $vl_v->city_name ) {
                        $location_html .= ', ' . esc_html( $vl_v->region_name );
                    }
                    $location_html .= '</span>';
                }
            } else {
                $location_html = '<span class="greenorb-muted-em">—</span>';
            }
            $referrer_html = ( $vl_v->referrer_host ?? '' )
                ? self::referrer_link( (string) $vl_v->referrer_host, ( $vl_ref_icons[ $vl_v->referrer_type ] ?? '🔗' ) . ' ' . esc_html( $vl_v->referrer_host ) )
                : '<span class="greenorb-muted-em">direct</span>';

            $processed_visits[] = array(
                'visited_at_date' => greenorb_statistics_local_time( 'M j, Y', strtotime( $vl_v->visited_at ) ),
                'visited_at_time' => greenorb_statistics_local_time( 'H:i:s',  strtotime( $vl_v->visited_at ) ),
                'visitor_chip'    => self::visitor_chip_html(
                    $vl_v->visitor_hash ?? '',
                    (int) ( $vl_v->view_count ?? 0 ),
                    // Carry the UTM-detail trail through to the visitor page.
                    GreenOrbStatistics_Breadcrumbs::stamp(
                        admin_url( 'admin.php?page=greenorb-visitor-detail&hash=' . rawurlencode( $vl_v->visitor_hash ?? '' ) . '&back_range=' . rawurlencode( $range ) ),
                        $utm_out_trail
                    )
                ),
                'duration'        => self::format_duration( $vl_v->duration_seconds ),
                'device_icon'     => $vl_device_icons[ $vl_device ] ?? '?',
                'device_label'    => ucfirst( $vl_device ),
                'browser'         => ucfirst( $vl_v->browser ?? 'unknown' ),
                'location_html'   => $location_html,
                'referrer_html'   => $referrer_html,
                'session_border'  => $session_border,
                'session_title'   => $session_title,
            );
        }

        $vl_base_url = add_query_arg( array(
            'page'         => 'greenorb-utm-detail',
            'utm_source'   => $utm_source,
            'utm_medium'   => $utm_medium,
            'utm_campaign' => $utm_campaign,
            'range'        => $range,
            'from'         => $from,
            'to'           => $to,
            'orderby'      => $vl_orderby,
            'order'        => $vl_order,
        ), admin_url( 'admin.php' ) );

        $extra_param = array_filter( array(
            'utm_source'   => $utm_source,
            'utm_medium'   => $utm_medium,
            'utm_campaign' => $utm_campaign,
        ) );

        GreenOrbStatistics_View::page( 'reports/utm-detail', array(
            'breadcrumbs'      => $utm_crumbs,
            'breadcrumb_title' => '🎯 ' . $heading_label,
            'heading_label'    => $heading_label,
            'utm_source'       => $utm_source,
            'utm_medium'       => $utm_medium,
            'utm_campaign'     => $utm_campaign,
            'range'            => $range,
            'from'             => $from,
            'to'               => $to,
            'range_label'      => $range_label,
            'base_url'         => $base_url,
            'extra_param'      => $extra_param,
            'back_url'         => $back_url,
            'chart_heading'    => $chart_heading,
            'chart_config'     => $chart_config,
            'chart_is_empty'   => empty( $chart_rows ),
            'is_single_day'    => $is_single_day,
            'vl_total'         => $vl_total,
            'vl_visits'        => $processed_visits,
            'vl_pages'         => $vl_pages,
            'vl_paged'         => $vl_paged,
            'vl_base_url'      => $vl_base_url,
            'vl_per_page'      => $vl_per_page,
            'vl_orderby'       => $vl_orderby,
            'vl_order'         => $vl_order,
        ) );
    }


    // ── Visits Log page ──────────────────────────────────────────────────────

    /**
     * Paginated table of individual visit rows with duration, device, geo, and
     * referrer columns. Reachable from the post-detail page or directly via
     * admin.php?page=greenorb-visits
     */
    public static function render_visits_log(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) {
            wp_die( esc_html__( 'You do not have permission to view this page.', 'greenorb-statistics' ) );
        }
        GreenOrbStatistics_Chart_Helper::enqueue_chartjs();

        // ── Parameters ────────────────────────────────────────────────────
        $post_id             = isset( $_GET['post_id'] )       ? absint( $_GET['post_id'] ) : 0;
        $post_type_filter    = isset( $_GET['post_type'] )     ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
        $title_search        = isset( $_GET['title_search'] )  ? sanitize_text_field( wp_unslash( $_GET['title_search'] ) ) : '';
        $referrer_host       = isset( $_GET['referrer_host'] ) ? sanitize_text_field( wp_unslash( $_GET['referrer_host'] ) ) : '';
        $country_filter      = isset( $_GET['country'] )       ? strtoupper( sanitize_key( wp_unslash( $_GET['country'] ) ) ) : '';
        $city_filter         = isset( $_GET['city'] )          ? sanitize_text_field( wp_unslash( $_GET['city'] ) ) : '';
        $event_type_filter   = isset( $_GET['event_type'] )    ? sanitize_key( wp_unslash( $_GET['event_type'] ) ) : '';
        $event_target_filter = isset( $_GET['event_target'] )  ? esc_url_raw( wp_unslash( $_GET['event_target'] ) ) : '';
        $taxonomy_filter     = isset( $_GET['taxonomy'] )        ? sanitize_key( wp_unslash( $_GET['taxonomy'] ) ) : '';
        $term_id_filter      = isset( $_GET['term_id'] )         ? absint( $_GET['term_id'] ) : 0;
        $outbound_host       = isset( $_GET['outbound_host'] )   ? sanitize_text_field( wp_unslash( $_GET['outbound_host'] ) ) : '';
        $rp           = GreenOrbStatistics_View::get_range_from_request();

        $range        = $rp['range'];

        $custom_from  = $rp['from'];

        $custom_to    = $rp['to'];

        list( $from, $to, $range_label ) = self::resolve_range( $range, $custom_from, $custom_to );

        $per_page    = 50;
        $current_pg  = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
        $offset      = ( $current_pg - 1 ) * $per_page;

        // ── Sorting ──────────────────────────────────────────────────────
        $allowed_orderby = array( 'visited_at', 'visitor_hash', 'duration_seconds', 'device_type', 'browser', 'country_code', 'referrer_host' );
        $orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'visited_at';
        if ( ! in_array( $orderby, $allowed_orderby, true ) ) $orderby = 'visited_at';
        $order = isset( $_GET['order'] ) && strtoupper( sanitize_text_field( wp_unslash( $_GET['order'] ) ) ) === 'ASC' ? 'ASC' : 'DESC';

        $total_rows      = GreenOrbStatistics_Database::count_individual_visits( $from, $to, $post_id, $post_type_filter, $title_search, $referrer_host, $country_filter, $event_type_filter, $event_target_filter, '', $term_id_filter, $taxonomy_filter, $outbound_host, $city_filter );
        $total_unique_uv = GreenOrbStatistics_Database::count_unique_visitors( $from, $to, $post_id, $post_type_filter, $title_search, $referrer_host, $country_filter, $event_type_filter, $event_target_filter, '', $term_id_filter, $taxonomy_filter, $outbound_host );
        $total_pages = max( 1, (int) ceil( $total_rows / $per_page ) );
        $visits      = GreenOrbStatistics_Database::get_individual_visits( $from, $to, $post_id, $per_page, $offset, $orderby, $order, $post_type_filter, $title_search, $referrer_host, $country_filter, $event_type_filter, $event_target_filter, '', $term_id_filter, $taxonomy_filter, $outbound_host, $city_filter );

        $post        = $post_id ? get_post( $post_id ) : null;

        // Build a human-readable type label for the heading when filtering by post type
        $pt_label = '';
        if ( $post_type_filter !== '' ) {
            $pt_obj   = get_post_type_object( $post_type_filter );
            $pt_label = $pt_obj ? $pt_obj->label : ucfirst( str_replace( '_', ' ', $post_type_filter ) );
        }

        // Base URL for pagination (preserves all current params including range)
        $base_url    = admin_url( 'admin.php?page=greenorb-visits' )
                     . ( $post_id              ? '&post_id='       . $post_id                              : '' )
                     . ( $post_type_filter     ? '&post_type='     . rawurlencode( $post_type_filter )      : '' )
                     . ( $title_search         ? '&title_search='  . rawurlencode( $title_search )         : '' )
                     . ( $referrer_host        ? '&referrer_host=' . rawurlencode( $referrer_host )        : '' )
                     . ( $country_filter       ? '&country='       . rawurlencode( $country_filter )       : '' )
                     . ( $city_filter          ? '&city='          . rawurlencode( $city_filter )          : '' )
                     . ( $event_type_filter    ? '&event_type='    . rawurlencode( $event_type_filter )    : '' )
                     . ( $event_target_filter  ? '&event_target='  . rawurlencode( $event_target_filter )  : '' )
                     . ( $taxonomy_filter      ? '&taxonomy='       . rawurlencode( $taxonomy_filter )      : '' )
                     . ( $term_id_filter       ? '&term_id='        . $term_id_filter                       : '' )
                     . ( $outbound_host        ? '&outbound_host='  . rawurlencode( $outbound_host )        : '' )
                     . '&range=' . $range
                     . ( $range === 'custom'   ? '&from=' . $from . '&to=' . $to                           : '' )
                     . '&orderby=' . $orderby . '&order=' . $order;

        // Base URL for the date picker range buttons (no range/dates — those are appended by the buttons)
        $dp_base_url = admin_url( 'admin.php?page=greenorb-visits' )
                     . ( $post_id              ? '&post_id='        . $post_id                              : '' )
                     . ( $post_type_filter     ? '&post_type='      . rawurlencode( $post_type_filter )     : '' )
                     . ( $title_search         ? '&title_search='   . rawurlencode( $title_search )         : '' )
                     . ( $referrer_host        ? '&referrer_host='  . rawurlencode( $referrer_host )        : '' )
                     . ( $country_filter       ? '&country='        . rawurlencode( $country_filter )       : '' )
                     . ( $city_filter          ? '&city='           . rawurlencode( $city_filter )          : '' )
                     . ( $event_type_filter    ? '&event_type='     . rawurlencode( $event_type_filter )    : '' )
                     . ( $event_target_filter  ? '&event_target='   . rawurlencode( $event_target_filter )  : '' )
                     . ( $taxonomy_filter      ? '&taxonomy='       . rawurlencode( $taxonomy_filter )      : '' )
                     . ( $term_id_filter       ? '&term_id='        . $term_id_filter                       : '' )
                     . ( $outbound_host        ? '&outbound_host='  . rawurlencode( $outbound_host )        : '' );

        // Extra params for the custom date range form hidden inputs
        $dp_extra_params = array_filter( array(
            'post_id'       => $post_id         ? (string) $post_id : '',
            'post_type'     => $post_type_filter,
            'title_search'  => $title_search,
            'referrer_host' => $referrer_host,
            'country'       => $country_filter,
            'city'          => $city_filter,
            'event_type'    => $event_type_filter,
            'event_target'  => $event_target_filter,
            'taxonomy'      => $taxonomy_filter,
            'term_id'       => $term_id_filter ? (string) $term_id_filter : '',
            'outbound_host' => $outbound_host,
        ) );

        $is_overview_filter = $referrer_host || $country_filter || $city_filter || $event_target_filter || $outbound_host;
        $back_url    = $is_overview_filter
            ? admin_url( 'admin.php?page=greenorb-overview&from=' . $from . '&to=' . $to )
            : ( $post_id
                ? admin_url( 'admin.php?page=greenorb-post-detail&post_id=' . $post_id . '&from=' . $from . '&to=' . $to )
                : admin_url( 'admin.php?page=greenorb-reports' ) );

        $back_label  = $is_overview_filter ? 'Overview' : ( $post_id ? esc_html( $post->post_title ) : 'Reports' );

        // Heading: "Visits Log", "Visits Log — My Post Title", or "Visits Log — All Posts"
        // When filtering by referrer, country, or media event, show that context in the heading.
        $log_heading = 'Visits Log';
        if ( $outbound_host ) {
            $log_heading .= ' — 🔗 ' . $outbound_host;
        } elseif ( $event_target_filter ) {
            if ( $event_type_filter === 'play' ) {
                $media_label = self::play_label( $event_target_filter );
                $type_icon   = '▶️';
            } elseif ( $event_type_filter === 'affiliate' ) {
                $aff_path    = wp_parse_url( $event_target_filter, PHP_URL_PATH );
                $media_label = $aff_path ? ( basename( $aff_path ) ?: $event_target_filter ) : $event_target_filter;
                $type_icon   = '💰';
            } else {
                $media_label = basename( (string) @wp_parse_url( $event_target_filter, PHP_URL_PATH ) );
                if ( ! $media_label ) $media_label = $event_target_filter;
                $type_icon   = '📥';
            }
            $log_heading .= ' — ' . $type_icon . ' ' . $media_label;
        } elseif ( $term_id_filter && $taxonomy_filter ) {
            $term_obj = get_term( $term_id_filter, $taxonomy_filter );
            if ( $term_obj && ! is_wp_error( $term_obj ) ) {
                $tax_icon     = $taxonomy_filter === 'category' ? '🗂' : '🏷';
                $log_heading .= ' — ' . $tax_icon . ' ' . $term_obj->name;
            }
        } elseif ( $referrer_host ) {
            $log_heading .= ' — From ' . $referrer_host;
        } elseif ( $city_filter && $country_filter ) {
            $log_heading .= ' — 🏙 ' . $city_filter . ' (' . $country_filter . ')';
        } elseif ( $city_filter ) {
            $log_heading .= ' — 🏙 ' . $city_filter;
        } elseif ( $country_filter ) {
            $log_heading .= ' — Country: ' . $country_filter;
        } elseif ( $post ) {
            $log_heading .= ' — ' . $post->post_title;
        } elseif ( $pt_label ) {
            $log_heading .= ' — All ' . $pt_label;
        }

        $vl_sort_base = admin_url( 'admin.php?page=greenorb-visits' )
                      . ( $post_id             ? '&post_id='       . $post_id                             : '' )
                      . ( $title_search        ? '&title_search='  . rawurlencode( $title_search )        : '' )
                      . ( $referrer_host       ? '&referrer_host=' . rawurlencode( $referrer_host )       : '' )
                      . ( $country_filter      ? '&country='       . rawurlencode( $country_filter )      : '' )
                      . ( $city_filter         ? '&city='          . rawurlencode( $city_filter )         : '' )
                      . ( $event_type_filter   ? '&event_type='    . rawurlencode( $event_type_filter )   : '' )
                      . ( $event_target_filter ? '&event_target='  . rawurlencode( $event_target_filter ) : '' )
                      . ( $taxonomy_filter     ? '&taxonomy='      . rawurlencode( $taxonomy_filter )     : '' )
                      . ( $term_id_filter      ? '&term_id='       . $term_id_filter                      : '' )
                      . ( $outbound_host       ? '&outbound_host=' . rawurlencode( $outbound_host )       : '' )
                      . '&range=' . $range
                      . ( $range === 'custom'  ? '&from=' . $from . '&to=' . $to                         : '' );

        // Build session-stripe set: session IDs with 2+ rows on this page
        $vl_session_counts = array();
        foreach ( $visits as $vl_v ) {
            $vl_sid = $vl_v->session_id ?? '';
            if ( $vl_sid !== '' ) {
                $vl_session_counts[ $vl_sid ] = ( $vl_session_counts[ $vl_sid ] ?? 0 ) + 1;
            }
        }
        $vl_multi_sessions = array_flip(
            array_keys( array_filter( $vl_session_counts, fn( $c ) => $c > 1 ) )
        );

        $ref_icons    = array( 'search' => '🔍', 'social' => '📣', 'ai' => '🤖', 'other' => '🔗' );
        $device_icons = array( 'mobile' => '📱', 'tablet' => '⬜', 'desktop' => '🖥️' );

        $processed_visits = array();
        foreach ( $visits as $v ) {
            $v_pt = isset( $v->page_type ) ? $v->page_type : 'single';
            if ( $v_pt === 'single' ) {
                $v_post   = get_post( (int) $v->post_id );
                $v_title  = $v_post ? wp_trim_words( $v_post->post_title, 8, '…' ) : 'ID ' . (int) $v->post_id;
                $v_exists = (bool) $v_post;
            } else {
                $v_post   = null;
                $v_title  = GreenOrbStatistics_PageType::get_label( $v_pt );
                $v_exists = true;
            }

            $v_sid = $v->session_id ?? '';
            if ( $v_sid !== '' && isset( $vl_multi_sessions[ $v_sid ] ) ) {
                $v_hue    = (int) round( hexdec( substr( $v_sid, 0, 2 ) ) / 255 * 359 );
                $v_color  = 'hsl(' . $v_hue . ', 65%, 55%)';
                $v_border = 'border-left:3px solid ' . $v_color . '; padding-left:9px;';
                $v_stitle = 'Part of a multi-page session';
            } else {
                $v_border = 'border-left:3px solid transparent; padding-left:9px;';
                $v_stitle = '';
            }

            $device = strtolower( $v->device_type ?? 'unknown' );

            if ( $v->country_code ) {
                $loc_html  = self::flag_emoji( $v->country_code ) . ' ';
                $loc_html .= esc_html( GreenOrbStatistics_Geo_Detector::get_country_name( $v->country_code ?? '' ) );
                if ( $v->city_name ) {
                    $loc_html .= '<br><span class="greenorb-city-sub">' . esc_html( $v->city_name );
                    if ( $v->region_name && $v->region_name !== $v->city_name ) {
                        $loc_html .= ', ' . esc_html( $v->region_name );
                    }
                    $loc_html .= '</span>';
                }
            } else {
                $loc_html = '<span class="greenorb-muted-em">—</span>';
            }

            if ( $v->referrer_host ) {
                $ref_html = self::referrer_link( (string) $v->referrer_host, ( $ref_icons[ $v->referrer_type ] ?? '🔗' ) . ' ' . esc_html( $v->referrer_host ) );
            } else {
                $ref_html = '<span class="greenorb-muted-em">direct</span>';
            }

            $processed_visits[] = array(
                'visited_at_date'  => greenorb_statistics_local_time( 'M j, Y', strtotime( $v->visited_at ) ),
                'visited_at_time'  => greenorb_statistics_local_time( 'H:i:s', strtotime( $v->visited_at ) ),
                'visitor_chip'     => self::visitor_chip_html(
                    $v->visitor_hash ?? '',
                    (int) ( $v->view_count ?? 0 ),
                    // Carry the Visits Log trail through to the visitor page.
                    GreenOrbStatistics_Breadcrumbs::stamp(
                        admin_url( 'admin.php?page=greenorb-visitor-detail&hash=' . rawurlencode( $v->visitor_hash ?? '' ) . '&back_range=' . rawurlencode( $range ) ),
                        GreenOrbStatistics_Breadcrumbs::append( GreenOrbStatistics_Breadcrumbs::get_incoming(), 'greenorb-visits', 'Visits Log', '' )
                    )
                ),
                'duration'         => self::format_duration( $v->duration_seconds ),
                'device_icon'      => $device_icons[ $device ] ?? '?',
                'device_label'     => ucfirst( $device ),
                'browser'          => ucfirst( $v->browser ?? 'unknown' ),
                'location_html'    => $loc_html,
                'referrer_html'    => $ref_html,
                'show_post'        => ! $post_id,
                'post_title'       => $v_title,
                'post_detail_url'  => admin_url( 'admin.php?page=greenorb-visits&post_id=' . $v->post_id . '&from=' . $from . '&to=' . $to ),
                'post_exists'      => $v_exists,
                'session_border'   => $v_border,
                'session_title'    => $v_stitle,
            );
        }

        // ── Chart: hourly for single day, daily otherwise; always matches the active filter ──
        $vl_is_single_day = ( $from === $to );

        // Previous period for the comparison overlay (same number of days, immediately before)
        $vl_days_diff  = max( 1, (int) round( ( strtotime( $to ) - strtotime( $from ) ) / 86400 ) );
        $vl_prev_to    = gmdate( 'Y-m-d', strtotime( $from . ' -1 day' ) );
        $vl_prev_from  = gmdate( 'Y-m-d', strtotime( $vl_prev_to . ' -' . $vl_days_diff . ' days' ) );
        $vl_prev_label = 'Prev. period';

        if ( $post_id > 0 ) {
            if ( $vl_is_single_day ) {
                $vl_daily_rows  = GreenOrbStatistics_Database::get_post_hourly_chart( $post_id, $to );
                $vl_daily_chart = GreenOrbStatistics_Chart_Helper::line_chart_hourly( $vl_daily_rows );
            } else {
                $vl_daily_rows  = GreenOrbStatistics_Database::get_post_daily_chart( $post_id, $from, $to );
                $vl_comp_rows   = GreenOrbStatistics_Database::get_post_daily_chart( $post_id, $vl_prev_from, $vl_prev_to );
                $vl_daily_chart = GreenOrbStatistics_Chart_Helper::line_chart_dual( $from, $to, $vl_daily_rows, $vl_comp_rows, $vl_prev_from, $vl_prev_label );
            }
        } elseif ( $post_type_filter !== '' ) {
            if ( $vl_is_single_day ) {
                $vl_daily_rows  = GreenOrbStatistics_Database::get_post_type_hourly_trend( $post_type_filter, $to );
                $vl_daily_chart = GreenOrbStatistics_Chart_Helper::line_chart_hourly( $vl_daily_rows );
            } else {
                $vl_daily_rows  = GreenOrbStatistics_Database::get_post_type_daily_trend( $post_type_filter, $from, $to );
                $vl_comp_rows   = GreenOrbStatistics_Database::get_post_type_daily_trend( $post_type_filter, $vl_prev_from, $vl_prev_to );
                $vl_daily_chart = GreenOrbStatistics_Chart_Helper::line_chart_dual( $from, $to, $vl_daily_rows, $vl_comp_rows, $vl_prev_from, $vl_prev_label );
            }
        } elseif ( $term_id_filter > 0 && $taxonomy_filter !== '' ) {
            if ( $vl_is_single_day ) {
                $vl_daily_rows  = GreenOrbStatistics_Database::get_term_hourly_trend( $term_id_filter, $taxonomy_filter, $to );
                $vl_daily_chart = GreenOrbStatistics_Chart_Helper::line_chart_hourly( $vl_daily_rows );
            } else {
                $vl_daily_rows  = GreenOrbStatistics_Database::get_term_daily_trend( $term_id_filter, $taxonomy_filter, $from, $to );
                $vl_comp_rows   = GreenOrbStatistics_Database::get_term_daily_trend( $term_id_filter, $taxonomy_filter, $vl_prev_from, $vl_prev_to );
                $vl_daily_chart = GreenOrbStatistics_Chart_Helper::line_chart_dual( $from, $to, $vl_daily_rows, $vl_comp_rows, $vl_prev_from, $vl_prev_label );
            }
        } elseif ( $outbound_host !== '' ) {
            if ( $vl_is_single_day ) {
                $vl_daily_rows  = GreenOrbStatistics_Database::get_outbound_host_hourly_trend( $outbound_host, $to );
                $vl_daily_chart = GreenOrbStatistics_Chart_Helper::line_chart_hourly( $vl_daily_rows );
            } else {
                $vl_daily_rows  = GreenOrbStatistics_Database::get_outbound_host_daily_trend( $outbound_host, $from, $to );
                $vl_comp_rows   = GreenOrbStatistics_Database::get_outbound_host_daily_trend( $outbound_host, $vl_prev_from, $vl_prev_to );
                $vl_daily_chart = GreenOrbStatistics_Chart_Helper::line_chart_dual( $from, $to, $vl_daily_rows, $vl_comp_rows, $vl_prev_from, $vl_prev_label );
            }
        } elseif ( $country_filter !== '' ) {
            if ( $vl_is_single_day ) {
                $vl_daily_rows  = GreenOrbStatistics_Database::get_country_hourly_trend( $country_filter, $from );
                $vl_daily_chart = GreenOrbStatistics_Chart_Helper::line_chart_hourly( $vl_daily_rows );
            } else {
                $vl_daily_rows  = GreenOrbStatistics_Database::get_country_daily_trend( $country_filter, $from, $to );
                $vl_comp_rows   = GreenOrbStatistics_Database::get_country_daily_trend( $country_filter, $vl_prev_from, $vl_prev_to );
                $vl_daily_chart = GreenOrbStatistics_Chart_Helper::line_chart_dual( $from, $to, $vl_daily_rows, $vl_comp_rows, $vl_prev_from, $vl_prev_label );
            }
        } elseif ( $referrer_host !== '' ) {
            if ( $vl_is_single_day ) {
                $vl_daily_rows  = GreenOrbStatistics_Database::get_referrer_host_hourly_trend( $referrer_host, $from );
                $vl_daily_chart = GreenOrbStatistics_Chart_Helper::line_chart_hourly( $vl_daily_rows );
            } else {
                $vl_daily_rows  = GreenOrbStatistics_Database::get_referrer_host_daily_trend( $referrer_host, $from, $to );
                $vl_comp_rows   = GreenOrbStatistics_Database::get_referrer_host_daily_trend( $referrer_host, $vl_prev_from, $vl_prev_to );
                $vl_daily_chart = GreenOrbStatistics_Chart_Helper::line_chart_dual( $from, $to, $vl_daily_rows, $vl_comp_rows, $vl_prev_from, $vl_prev_label );
            }
        } elseif ( $event_type_filter !== '' && $event_target_filter !== '' ) {
            if ( $vl_is_single_day ) {
                $vl_daily_rows  = GreenOrbStatistics_Database::get_event_hourly_trend( $event_type_filter, $event_target_filter, $from );
                $vl_daily_chart = GreenOrbStatistics_Chart_Helper::line_chart_hourly( $vl_daily_rows );
            } else {
                $vl_daily_rows  = GreenOrbStatistics_Database::get_event_daily_trend( $event_type_filter, $event_target_filter, $from, $to );
                $vl_comp_rows   = GreenOrbStatistics_Database::get_event_daily_trend( $event_type_filter, $event_target_filter, $vl_prev_from, $vl_prev_to );
                $vl_event_label = $event_type_filter === 'play' ? 'Plays' : 'Downloads';
                $vl_daily_chart = GreenOrbStatistics_Chart_Helper::line_chart_dual( $from, $to, $vl_daily_rows, $vl_comp_rows, $vl_prev_from, $vl_prev_label );
                // Relabel first two datasets to match the event type
                if ( ! empty( $vl_daily_chart['data']['datasets'] ) ) {
                    $vl_daily_chart['data']['datasets'][0]['label'] = $vl_event_label;
                    $vl_daily_chart['data']['datasets'][1]['label'] = 'Unique Visitors';
                    if ( isset( $vl_daily_chart['data']['datasets'][2] ) ) $vl_daily_chart['data']['datasets'][2]['label'] = $vl_event_label . ' (Prev. period)';
                    if ( isset( $vl_daily_chart['data']['datasets'][3] ) ) $vl_daily_chart['data']['datasets'][3]['label'] = 'Unique Visitors (Prev. period)';
                }
            }
        } elseif ( $title_search !== '' ) {
            // Title search is a text filter with no meaningful daily aggregation — hide the chart.
            $vl_daily_rows  = array();
            $vl_daily_chart = array();
        } elseif ( $vl_is_single_day ) {
            $vl_daily_rows  = GreenOrbStatistics_Database::get_hourly_chart_data( $to );
            $vl_daily_chart = GreenOrbStatistics_Chart_Helper::line_chart_hourly( $vl_daily_rows );
        } else {
            $vl_daily_rows  = GreenOrbStatistics_Database::get_daily_chart_data( $from, $to );
            $vl_comp_rows   = GreenOrbStatistics_Database::get_daily_chart_data( $vl_prev_from, $vl_prev_to );
            $vl_daily_chart = GreenOrbStatistics_Chart_Helper::line_chart_dual( $from, $to, $vl_daily_rows, $vl_comp_rows, $vl_prev_from, $vl_prev_label );
        }

        GreenOrbStatistics_View::page( 'reports/visits-log', array(
            'breadcrumbs'         => GreenOrbStatistics_Breadcrumbs::get_incoming(),
            'breadcrumb_title'    => 'Visits Log',
            'log_heading'         => $log_heading,
            'back_url'            => $back_url,
            'back_label'          => $back_label,
            'journeys_url'        => admin_url( 'admin.php?page=greenorb-journeys&from=' . $from . '&to=' . $to ),
            'visitors_url'        => admin_url( 'admin.php?page=greenorb-visitors&from=' . $from . '&to=' . $to ),
            'total_rows'          => $total_rows,
            'unique_visitors'     => $total_unique_uv,
            'from'                => $from,
            'to'                  => $to,
            'post_id'             => $post_id,
            'post_type_filter'    => $post_type_filter,
            'title_search'        => $title_search,
            'referrer_host'       => $referrer_host,
            'country_filter'      => $country_filter,
            'event_type_filter'   => $event_type_filter,
            'event_target_filter' => $event_target_filter,
            'orderby'             => $orderby,
            'order'               => $order,
            'base_url'            => $base_url,
            'sort_base'           => $vl_sort_base,
            'current_pg'          => $current_pg,
            'total_pages'         => $total_pages,
            'show_title_search'   => ! $post_id && ! $referrer_host && ! $country_filter && ! $event_target_filter,
            'show_clear'          => (bool) ( $title_search || $referrer_host || $country_filter || $event_target_filter ),
            'clear_filter_url'    => admin_url( 'admin.php?page=greenorb-visits&range=' . $range . ( $range === 'custom' ? '&from=' . $from . '&to=' . $to : '' ) ),
            'visits'              => $processed_visits,
            'range'               => $range,
            'range_label'         => $range_label,
            'dp_base_url'         => $dp_base_url,
            'dp_extra_params'     => $dp_extra_params,
            'daily_chart'         => $vl_daily_chart,
            'daily_empty'         => empty( $vl_daily_rows ),
            'is_single_day'       => $vl_is_single_day,
        ) );
    }

    /**
     * Format a duration in seconds into a human-readable string.
     *
     * Examples:
     *   null     → "—"           (no data recorded)
     *   0–4s     → "< 5s"        (likely a bounce / quick close)
     *   5–59s    → "45s"
     *   60–3599s → "2m 34s"
     *   3600s    → "1h 0m"       (capped at 1 hour server-side)
     */
    /**
     * Human-readable label for a play event target URL.
     *
     * YouTube watch URLs          → cached oEmbed title (e.g. "Lo-fi Hip Hop Mix"),
     *                               or "YouTube: VIDEO_ID" while the title is pending.
     * SoundCloud API track URLs   → cached oEmbed title (e.g. "My Song — Artist"),
     *                               or "SoundCloud: TRACK_ID" while pending.
     * Audio / video files         → bare filename  (e.g. "track.mp3")
     * Anything else               → raw URL (capped at 80 chars for readability)
     */
    public static function play_label( string $target ): string {
        // ── YouTube ───────────────────────────────────────────────────────
        if ( preg_match(
            '#^https?://(?:www\.)?youtube\.com/watch\?v=([a-zA-Z0-9_-]{11})#',
            $target,
            $m
        ) ) {
            if ( class_exists( 'GreenOrbStatistics_Events_Module' ) ) {
                $title = GreenOrbStatistics_Events_Module::get_youtube_title( $target );
                if ( $title !== null ) {
                    return $title;
                }
            }
            return 'YouTube: ' . $m[1];
        }

        // ── SoundCloud ─────────────────────────────────────────────────────
        // event_target is the value extracted from the embed iframe's ?url=
        // parameter.  Two formats exist in the wild:
        //   https://api.soundcloud.com/tracks/2071534116  (numeric ID)
        //   https://soundcloud.com/artist/track-name      (canonical URL)
        if ( preg_match(
            '#^https?://(?:api\.|(?:www\.)?)?soundcloud\.com/#',
            $target
        ) ) {
            if ( class_exists( 'GreenOrbStatistics_Events_Module' ) ) {
                $title = GreenOrbStatistics_Events_Module::get_sc_title( $target );
                if ( $title !== null ) {
                    return $title;
                }
            }
            // Pending title: show a readable slug from the URL.
            $path  = wp_parse_url( $target, PHP_URL_PATH );
            $label = $path ? trim( $path, '/' ) : 'SoundCloud track';
            return 'SoundCloud: ' . $label;
        }

        // ── Generic fallback: filename or truncated URL ────────────────────
        $path = wp_parse_url( $target, PHP_URL_PATH );
        $name = rawurldecode( $path ? basename( $path ) : $target );
        if ( $name !== '' ) {
            return $name;
        }
        return strlen( $target ) > 80 ? substr( $target, 0, 77 ) . '…' : $target;
    }

    /**
     * Human-readable label for a tracked-click event.
     *
     * event_target holds whatever the tracker derived client-side: the
     * data-greenorb-track value, the element's visible text, its aria-label or
     * title, or its href as a last resort.  That is already capped at 120 chars
     * when recorded, which is still far too long for a timeline chip sitting
     * inline beside a page title — so cap it again, harder, for display.  The
     * untruncated value stays in the chip's tooltip.
     */
    public static function click_label( string $target ): string {
        $label = trim( (string) preg_replace( '/\s+/', ' ', $target ) );
        if ( $label === '' ) {
            return 'element';
        }
        return mb_strlen( $label ) > 40 ? mb_substr( $label, 0, 39 ) . '…' : $label;
    }

    /**
     * The href recorded alongside a tracked click, if the element had one.
     *
     * Clicks are tracked on any element, not just links, so this is often
     * empty.  Lives in event_meta as {"sel":"…","href":"…"}; only callers that
     * select that column will find it.
     */
    public static function click_href( object $event ): string {
        if ( empty( $event->event_meta ) ) {
            return '';
        }
        $meta = json_decode( (string) $event->event_meta, true );
        if ( ! is_array( $meta ) || empty( $meta['href'] ) || ! is_string( $meta['href'] ) ) {
            return '';
        }
        return $meta['href'];
    }

    public static function format_duration( ?int $seconds ): string {
        if ( $seconds === null ) {
            return '<span class="greenorb-muted-em" title="No duration recorded">—</span>';
        }
        if ( $seconds < 5 ) {
            return '<span class="greenorb-bounce-warn" title="Very short visit — possible bounce">&lt; 5s</span>';
        }
        if ( $seconds < 60 ) {
            return esc_html( $seconds . 's' );
        }
        $mins = (int) floor( $seconds / 60 );
        $secs = $seconds % 60;
        if ( $mins >= 60 ) {
            $hrs  = (int) floor( $mins / 60 );
            $mins = $mins % 60;
            return esc_html( $hrs . 'h ' . $mins . 'm' );
        }
        return esc_html( $mins . 'm ' . $secs . 's' );
    }

    /**
     * Convert an ISO 3166-1 alpha-2 country code to a flag emoji.
     * Works by offsetting each letter into the Regional Indicator Symbol block.
     *
     * @param  string $code  Two-letter country code e.g. 'GB', 'US'
     * @return string        Flag emoji e.g. '🇬🇧' or empty string for unknown codes
     */
    public static function flag_emoji( string $code ): string {
        $code = strtoupper( trim( $code ) );
        if ( ! preg_match( '/^[A-Z]{2}$/', $code ) ) return '';
        // Regional Indicator Symbol Letters run U+1F1E6 (A) to U+1F1FF (Z). In
        // UTF-8 every one is F0 9F 87 followed by A6–BF, so the bytes are built
        // directly rather than through mb_chr(), which needs mbstring.
        return "\xF0\x9F\x87" . chr( 0xA6 + ord( $code[0] ) - ord( 'A' ) )
             . "\xF0\x9F\x87" . chr( 0xA6 + ord( $code[1] ) - ord( 'A' ) );
    }


    /**
     * Derive a consistent pastel background + dark text colour from a visitor hash.
     *
     * Uses the first byte of the hex hash (0–255) to pick a hue (0–359°).
     * Saturation and lightness are fixed so every colour is a soft pastel that
     * reads clearly against a white table row.
     *
     * @param  string $hash  Full 64-char visitor hash
     * @return array{bg:string, text:string}  CSS colour strings
     */
    private static function visitor_chip_color( string $hash ): array {
        // Real visitor hashes are hex, but guard against non-hex values (e.g.
        // synthetic test hashes) so hexdec() doesn't emit a PHP 8 deprecation.
        $head = substr( $hash, 0, 2 );
        $hue  = ctype_xdigit( $head )
            ? (int) round( hexdec( $head ) / 255 * 359 )
            : (int) ( crc32( $hash ) % 360 );
        return array(
            'bg'   => 'hsl(' . $hue . ', 60%, 90%)',
            'text' => 'hsl(' . $hue . ', 50%, 25%)',
        );
    }

    /**
     * Render a colour-coded, clickable visitor chip.
     *
     * Shows the first 8 hex characters of the hash styled as a pastel pill,
     * followed by a ×N total-visit count badge when $view_count > 0.
     * The colour is deterministic — the same visitor always gets the same hue —
     * making it easy to spot repeat rows at a glance.
     * Clicking links to the full visitor profile page (greenorb-visitor-detail).
     *
     * @param  string $hash        Full visitor_hash value from the DB
     * @param  int    $view_count  Total all-time visits for this visitor (0 = unknown)
     * @param  string $url         Destination URL. Callers should pass a
     *                             GreenOrbStatistics_Breadcrumbs::stamp()ed visitor-detail
     *                             URL so the breadcrumb trail survives the click;
     *                             the bare fallback URL starts a fresh trail.
     * @return string              Safe HTML string (ready to echo)
     */
    /**
     * The three-state input-signal chip, shared by the visitor profile's session
     * headers and the Sessions list so both screens speak one vocabulary.
     *
     * Media plays deliberately do NOT count as "Real input": playback can start
     * programmatically (autoplay params, widget-API play(), headless autoplay
     * flags), so it is a weaker signal than an input-device event, not proof.
     * The "no signal" wording is never "bot" — sessions recorded before v2.28
     * predate input tracking and land in that state regardless of behaviour.
     *
     * @param  bool $has_input Any real input-device event in the session.
     * @param  bool $has_play  Any embedded-media play in the session.
     * @param  bool $compact   Render the denser variant used in table cells.
     * @return string          Safe HTML string (ready to echo).
     */
    public static function input_signal_chip( bool $has_input, bool $has_play, bool $compact = false ): string {
        $sm = $compact ? ' greenorb-session-chip--sm' : '';

        if ( $has_input ) {
            return '<span class="greenorb-session-chip greenorb-session-chip--input' . $sm . '" title="A real input-device event (mouse move, key press, scroll wheel or touch) was recorded during this session — a strong signal a person was present.">🖱️ Real input</span>';
        }
        if ( $has_play ) {
            return '<span class="greenorb-session-chip greenorb-session-chip--media' . $sm . '" title="No input device was seen, but embedded media played during this session. On touch devices a tap inside a YouTube/SoundCloud player is invisible to the page, so this is often a real listener — but playback can also be started by scripts, so it is a weaker signal than real input.">▶️ Media played</span>';
        }
        return '<span class="greenorb-session-chip greenorb-session-chip--noinput' . $sm . '" title="No mouse, keyboard, wheel or touch activity was recorded during this session — typical of automated browsers. (Older sessions, recorded before input tracking was added, also show this.)">⌨️ No input signal</span>';
    }

    public static function visitor_chip_html( string $hash, int $view_count = 0, string $url = '' ): string {
        if ( ! $hash || $hash === 'migrated' ) {
            return '<span class="greenorb-muted-em">—</span>';
        }
        $short  = substr( $hash, 0, 8 );
        $colors = self::visitor_chip_color( $hash );
        if ( $url === '' ) {
            $url = admin_url( 'admin.php?page=greenorb-visitor-detail&hash=' . rawurlencode( $hash ) );
        }

        $count_badge = $view_count > 0
            ? '<span class="greenorb-view-count-badge">×' . $view_count . '</span>'
            : '';

        $title = $view_count > 0
            ? 'View profile — ' . $view_count . ' total visit' . ( $view_count !== 1 ? 's' : '' )
            : 'View profile for visitor ' . $short . '…';

        return sprintf(
            '<a href="%s"'
            . ' title="%s"'
            . ' class="greenorb-visitor-chip"'
            . ' style="--greenorb-chip-bg:%s; --greenorb-chip-color:%s;">'
            . '%s%s</a>',
            esc_url( $url ),
            esc_attr( $title ),
            esc_attr( $colors['bg'] ),
            esc_attr( $colors['text'] ),
            esc_html( $short ),
            $count_badge
        );
    }


    // ── Visitors list page ───────────────────────────────────────────────────

    /**
     * Page: GreenOrb Statistics → Visitors
     *
     * Lists unique visitors for a selected date range, most recently active first.
     * Each row links to the visitor detail page.
     */
    public static function render_visitors_list(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) {
            wp_die( esc_html__( 'You do not have permission to view this page.', 'greenorb-statistics' ) );
        }

        GreenOrbStatistics_Chart_Helper::enqueue_chartjs();

        // ── Parameters ────────────────────────────────────────────────────
        $rp           = GreenOrbStatistics_View::get_range_from_request();

        $range        = $rp['range'];

        $custom_from  = $rp['from'];

        $custom_to    = $rp['to'];
        list( $from, $to, $range_label ) = self::resolve_range( $range, $custom_from, $custom_to );

        $per_page   = 50;
        $current_pg = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
        $offset     = ( $current_pg - 1 ) * $per_page;

        // ── Sorting ──────────────────────────────────────────────────────
        $orderby      = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'last_in_period';
        $order        = isset( $_GET['order'] ) && strtoupper( sanitize_text_field( wp_unslash( $_GET['order'] ) ) ) === 'ASC' ? 'ASC' : 'DESC';
        $visitor_type = isset( $_GET['visitor_type'] ) ? sanitize_key( wp_unslash( $_GET['visitor_type'] ) ) : '';
        if ( ! in_array( $visitor_type, array( 'new', 'returning', '' ), true ) ) $visitor_type = '';

        // ── Referrer host filter (passed in from the Referrers page Details link) ──
        $ref_host = isset( $_GET['ref_host'] ) ? sanitize_text_field( wp_unslash( $_GET['ref_host'] ) ) : '';

        // New vs Returning summary (always unfiltered)
        $nvr = GreenOrbStatistics_Database::get_new_vs_returning( $from, $to );

        $total      = GreenOrbStatistics_Database::count_visitors_list( $from, $to, $visitor_type, $ref_host );
        $total_pgs  = max( 1, (int) ceil( $total / $per_page ) );
        $visitors   = GreenOrbStatistics_Database::get_visitors_list( $from, $to, $per_page, $offset, $orderby, $order, $visitor_type, $ref_host );

        $ref_suffix  = $ref_host ? '&ref_host=' . urlencode( $ref_host ) : '';
        $base_url    = admin_url( 'admin.php?page=greenorb-visitors&range=' . urlencode( $range ) . '&from=' . $from . '&to=' . $to . '&orderby=' . $orderby . '&order=' . $order . ( $visitor_type ? '&visitor_type=' . $visitor_type : '' ) . $ref_suffix );
        $current_url = admin_url( 'admin.php?page=greenorb-visitors' );
        $vl_crumbs     = GreenOrbStatistics_Breadcrumbs::get_incoming();
        $vl_out_trail  = GreenOrbStatistics_Breadcrumbs::append( $vl_crumbs, 'greenorb-visitors', 'Visitors', $current_url );

        // ── Chart — data and label vary with range and visitor filter ────
        // Hourly whenever the period is a single DAY — the Today preset or any
        // one-day custom range — since a daily chart would be a single point.
        $is_single_day = ( $from === $to );
        $greenorb_cmp = GreenOrbStatistics_View::get_compare_from_request();
        list( $comp_from, $comp_to, $comp_label ) = GreenOrbStatistics_Chart_Helper::resolve_comparison(
            $greenorb_cmp['mode'], $from, $to, $greenorb_cmp['from'], $greenorb_cmp['to']
        );
        // Hourly comparison = the day before the VIEWED day; only call it
        // "Yesterday" when the viewed day really is today.
        $prev_day       = gmdate( 'Y-m-d', (int) strtotime( $from . ' -1 day' ) );
        $prev_day_label = ( $from === current_time( 'Y-m-d' ) )
            ? 'Yesterday'
            : gmdate( 'M j', (int) strtotime( $prev_day ) );

        if ( $is_single_day && $visitor_type === '' ) {
            // Single day, all visitors: dual-line hourly + previous-day overlay
            $chart_rows  = GreenOrbStatistics_Database::get_hourly_chart_data( $from, $ref_host );
            $comp_rows   = GreenOrbStatistics_Database::get_hourly_chart_data( $prev_day, $ref_host );
            $line_config = GreenOrbStatistics_Chart_Helper::line_chart_hourly( $chart_rows, $comp_rows, $prev_day_label );
            $chart_label = 'Views &amp; Unique Visitors by Hour';
            $comp_label  = $prev_day_label;

        } elseif ( $is_single_day ) {
            // Single day, new or returning: single-line hourly + previous-day overlay
            $chart_rows  = GreenOrbStatistics_Database::get_hourly_visitors_chart( $from, $visitor_type, $ref_host );
            $comp_rows   = GreenOrbStatistics_Database::get_hourly_visitors_chart( $prev_day, $visitor_type, $ref_host );
            $is_new      = ( $visitor_type === 'new' );
            $color       = $is_new ? GreenOrbStatistics_Chart_Helper::COLOR_PRIMARY   : GreenOrbStatistics_Chart_Helper::COLOR_ACCENT;
            $color_a     = $is_new ? GreenOrbStatistics_Chart_Helper::COLOR_PRIMARY_A : GreenOrbStatistics_Chart_Helper::COLOR_ACCENT_A;
            $v_label     = $is_new ? 'New Visitors' : 'Returning Visitors';
            $chart_label = $is_new ? 'New Visitors by Hour' : 'Returning Visitors by Hour';
            $comp_label  = $prev_day_label;

            // Build hourly labels and data for both current and comparison
            $indexed      = array();
            $comp_indexed = array();
            foreach ( $chart_rows as $row ) {
                $indexed[ (int) $row->hour_of_day ] = (int) $row->unique_visitors;
            }
            foreach ( $comp_rows as $row ) {
                $comp_indexed[ (int) $row->hour_of_day ] = (int) $row->unique_visitors;
            }
            $h_labels = $h_data = $h_comp_data = array();
            for ( $h = 0; $h < 24; $h++ ) {
                if ( $h === 0 )       $h_labels[] = '12am';
                elseif ( $h < 12 )    $h_labels[] = $h . 'am';
                elseif ( $h === 12 )  $h_labels[] = '12pm';
                else                  $h_labels[] = ( $h - 12 ) . 'pm';
                $h_data[]      = $indexed[ $h ]      ?? 0;
                $h_comp_data[] = $comp_indexed[ $h ] ?? 0;
            }
            $line_config = array(
                'type' => 'line',
                'data' => array(
                    'labels'   => $h_labels,
                    'datasets' => array(
                        array(
                            'label'           => $v_label,
                            'data'            => $h_data,
                            'borderColor'     => $color,
                            'backgroundColor' => $color_a,
                            'borderWidth'     => 2,
                            'pointRadius'     => 3,
                            'fill'            => true,
                            'tension'         => 0.3,
                        ),
                        array(
                            'label'           => $v_label . ' (' . $prev_day_label . ')',
                            'data'            => $h_comp_data,
                            'borderColor'     => $is_new ? 'rgba(34,113,177,0.45)' : 'rgba(198,77,47,0.45)',
                            'backgroundColor' => 'rgba(0,0,0,0)',
                            'borderWidth'     => 2,
                            'borderDash'      => array( 5, 5 ),
                            'pointRadius'     => 2,
                            'fill'            => false,
                            'tension'         => 0.3,
                        ),
                    ),
                ),
                'options' => GreenOrbStatistics_Chart_Helper::line_options(),
            );

        } elseif ( $visitor_type === '' ) {
            // Date range, all visitors: dual line + previous period overlay
            $chart_rows  = GreenOrbStatistics_Database::get_daily_chart_data( $from, $to, $ref_host );
            $comp_rows   = $comp_from ? GreenOrbStatistics_Database::get_daily_chart_data( $comp_from, $comp_to, $ref_host ) : array();
            $line_config = GreenOrbStatistics_Chart_Helper::line_chart_dual( $from, $to, $chart_rows, $comp_rows, $comp_from, $comp_label );
            $chart_label = 'Views &amp; Unique Visitors Over Time';

        } elseif ( $visitor_type === 'new' ) {
            $chart_rows  = GreenOrbStatistics_Database::get_daily_visitors_chart( $from, $to, 'new', $ref_host );
            $comp_rows   = $comp_from ? GreenOrbStatistics_Database::get_daily_visitors_chart( $comp_from, $comp_to, 'new', $ref_host ) : array();
            $line_config = GreenOrbStatistics_Chart_Helper::line_chart(
                $from, $to, $chart_rows, 'New Visitors',
                GreenOrbStatistics_Chart_Helper::COLOR_PRIMARY,
                GreenOrbStatistics_Chart_Helper::COLOR_PRIMARY_A,
                $comp_rows, $comp_from, $comp_label
            );
            $chart_label = 'New Visitors Over Time';

        } else {
            $chart_rows  = GreenOrbStatistics_Database::get_daily_visitors_chart( $from, $to, 'returning', $ref_host );
            $comp_rows   = $comp_from ? GreenOrbStatistics_Database::get_daily_visitors_chart( $comp_from, $comp_to, 'returning', $ref_host ) : array();
            $line_config = GreenOrbStatistics_Chart_Helper::line_chart(
                $from, $to, $chart_rows, 'Returning Visitors',
                GreenOrbStatistics_Chart_Helper::COLOR_ACCENT,
                GreenOrbStatistics_Chart_Helper::COLOR_ACCENT_A,
                $comp_rows, $comp_from, $comp_label
            );
            $chart_label = 'Returning Visitors Over Time';
        }

        // NVR stats
        $nvr_new  = (int) $nvr->new_visitors;
        $nvr_ret  = (int) $nvr->returning_visitors;
        $nvr_total_count = $nvr_new + $nvr_ret;
        $nvr_new_pct = $nvr_total_count > 0 ? round( $nvr_new / $nvr_total_count * 100 ) : 0;
        $nvr_ret_pct = $nvr_total_count > 0 ? 100 - $nvr_new_pct : 0;

        // Filter URLs — preserve ref_host through pagination, sorting, and type filter changes
        $filter_base = admin_url( 'admin.php?page=greenorb-visitors&range=' . urlencode( $range ) . '&from=' . $from . '&to=' . $to . '&orderby=' . $orderby . '&order=' . $order . $ref_suffix );
        $sort_base   = admin_url( 'admin.php?page=greenorb-visitors&range=' . urlencode( $range ) . '&from=' . $from . '&to=' . $to . ( $visitor_type ? '&visitor_type=' . $visitor_type : '' ) . $ref_suffix );

        $device_icons = array( 'mobile' => '📱', 'tablet' => '⬜', 'desktop' => '🖥️' );
        $processed_visitors = array();
        foreach ( $visitors as $i => $vis ) {
            $device = strtolower( $vis->device_type ?? 'unknown' );
            if ( $vis->country_code ) {
                $country_html  = self::flag_emoji( $vis->country_code ) . ' ';
                $country_html .= esc_html( GreenOrbStatistics_Geo_Detector::get_country_name( $vis->country_code ?? '' ) );
                if ( $vis->city_name ) {
                    $country_html .= '<br><span class="greenorb-city-sub">' . esc_html( $vis->city_name );
                    if ( $vis->region_name && $vis->region_name !== $vis->city_name ) {
                        $country_html .= ', ' . esc_html( $vis->region_name );
                    }
                    $country_html .= '</span>';
                }
            } else {
                $country_html = '<span class="greenorb-muted-em">—</span>';
            }
            $vl_detail_url = GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-visitor-detail&hash=' . urlencode( $vis->visitor_hash ) . '&from=' . $from . '&to=' . $to . '&back_range=' . urlencode( $range ) ), $vl_out_trail );
            $processed_visitors[] = array(
                'row_num'         => $offset + $i + 1,
                'is_new'          => ! empty( $vis->is_new ) && (int) $vis->is_new === 1,
                'is_uuid'         => (bool) $vis->is_uuid,
                'suspected_bot'   => (int) ( $vis->suspected_bot ?? 0 ) === GreenOrbStatistics_Bot_Scanner::STATE_FLAGGED,
                'bot_reason'      => GreenOrbStatistics_Bot_Scanner::reason_label( $vis->bot_reason ?? null, 'long' ),
                'detail_url'      => $vl_detail_url,
                // Shared coloured visitor chip (identity only — the Pages column carries the count).
                'visitor_chip'    => self::visitor_chip_html( $vis->visitor_hash, 0, $vl_detail_url ),
                'total_dur'       => $vis->total_duration !== null ? (int) $vis->total_duration : null,
                'last_active_date' => greenorb_statistics_local_time( 'M j, Y', strtotime( $vis->last_in_period ) ),
                'last_active_time' => greenorb_statistics_local_time( 'H:i', strtotime( $vis->last_in_period ) ),
                'first_visit_date' => greenorb_statistics_local_time( 'M j, Y', strtotime( $vis->first_in_period ) ),
                'visit_count'     => (int) $vis->visit_count,
                'session_count'   => isset( $vis->session_count ) ? (int) $vis->session_count : null,
                'total_views'     => (int) $vis->total_views,
                'device_icon'     => $device_icons[ $device ] ?? '?',
                'device_label'    => ucfirst( $device ),
                'browser'         => ucfirst( $vis->browser ?? '' ),
                'country_html'    => $country_html,
            );
        }

        $registry = array(
            'stat_cards'     => array( 'label' => 'Summary Cards',    'can_hide' => false, 'default_order' => 1 ),
            'visitors_chart' => array( 'label' => 'Visitors Chart',   'can_hide' => true,  'default_order' => 2 ),
            'nvr_filter'     => array( 'label' => 'New vs Returning', 'can_hide' => true,  'default_order' => 3 ),
            'visitors_table' => array( 'label' => 'Visitors Table',   'can_hide' => false, 'default_order' => 4 ),
        );
        $user_layout = GreenOrbStatistics_Layout_Helper::get_user_layout( 'visitors', $registry );
        GreenOrbStatistics_Layout_Helper::enqueue( 'visitors' );

        GreenOrbStatistics_View::page( 'reports/visitors-list', array(
            'breadcrumbs'     => $vl_crumbs,
            'breadcrumb_title' => 'Visitors',
            'range'           => $range,
            'from'            => $from,
            'to'              => $to,
            'range_label'     => $range_label,
            'current_url'     => $current_url,
            'base_url'        => $base_url,
            'sort_base'       => $sort_base,
            'total'           => $total,
            'total_pgs'       => $total_pgs,
            'current_pg'      => $current_pg,
            'visitor_type'    => $visitor_type,
            'orderby'         => $orderby,
            'order'           => $order,
            'filter_base'     => $filter_base,
            'nvr_new'         => $nvr_new,
            'nvr_ret'         => $nvr_ret,
            'nvr_total_count' => $nvr_total_count,
            'nvr_new_pct'     => $nvr_new_pct,
            'nvr_ret_pct'     => $nvr_ret_pct,
            'visitors'        => $processed_visitors,
            'line_config'     => $line_config,
            'chart_label'     => $chart_label,
            'comp_label'      => $comp_label,
            'ref_host'        => $ref_host,
            'journeys_url'    => admin_url( 'admin.php?page=greenorb-journeys&from=' . $from . '&to=' . $to ),
            'visits_url'      => admin_url( 'admin.php?page=greenorb-visits&from=' . $from . '&to=' . $to ),
            'layout_order'        => $user_layout['order'],
            'layout_hidden'       => $user_layout['hidden'],
            'layout_registry'     => $registry,
            'layout_widths'       => $user_layout['widths'],
            'layout_visible_rows' => $user_layout['visible_rows'],
        ) );
    }


    // ── Visitor detail page ──────────────────────────────────────────────────

    /**
     * Page: GreenOrb Statistics → Visitor Detail  (hidden; linked from Visitors list)
     *
     * Shows a timeline of every page this visitor viewed, with date groupings,
     * durations, and a summary card at the top.
     */
    public static function render_visitor_detail(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) {
            wp_die( esc_html__( 'You do not have permission to view this page.', 'greenorb-statistics' ) );
        }

        // ── Parameters ────────────────────────────────────────────────────
        $hash        = isset( $_GET['hash'] )       ? sanitize_text_field( wp_unslash( $_GET['hash'] ) ) : '';
        $rp           = GreenOrbStatistics_View::get_range_from_request();

        $range        = $rp['range'];

        $custom_from  = $rp['from'];

        $custom_to    = $rp['to'];
        $back_range  = isset( $_GET['back_range'] ) ? sanitize_key( wp_unslash( $_GET['back_range'] ) )                : '30days';

        if ( ! $hash ) {
            GreenOrbStatistics_View::page( 'reports/visitor-detail', array(
                'breadcrumbs'      => array(),
                'breadcrumb_title' => 'Visitor Detail',
                'error'            => 'No visitor specified.',
            ) );
            return;
        }

        list( $from, $to, $range_label ) = self::resolve_range( $range, $custom_from, $custom_to );

        $data    = GreenOrbStatistics_Database::get_visitor_detail( $hash, $from, $to );
        $visitor = $data['visitor'];
        $visits  = $data['visits'];

        // Chip deep-links: the 8-char ID chips shown around the plugin (and in
        // AI answers) are hash prefixes. If the exact lookup found nothing and
        // the value looks like a prefix, resolve it — but only when unique.
        if ( ! $visitor && empty( $visits ) && strlen( $hash ) < 32 && preg_match( '/^[0-9a-f-]{6,}$/i', $hash ) ) {
            $vd_matches = GreenOrbStatistics_Database::find_visitor_hashes_by_prefix( strtolower( $hash ), 2 );
            if ( count( $vd_matches ) === 1 ) {
                $hash    = $vd_matches[0];
                $data    = GreenOrbStatistics_Database::get_visitor_detail( $hash, $from, $to );
                $visitor = $data['visitor'];
                $visits  = $data['visits'];
            }
        }

        if ( ! $visitor && empty( $visits ) ) {
            GreenOrbStatistics_View::page( 'reports/visitor-detail', array(
                'breadcrumbs'      => GreenOrbStatistics_Breadcrumbs::get_incoming(),
                'breadcrumb_title' => 'Visitor Detail',
                'error'            => 'Visitor not found.',
            ) );
            return;
        }

        // Default the view to the visitor's whole activity span. This page is
        // about one person's entire story, so arriving via a visitor chip
        // shouldn't inherit whatever global date range was last used elsewhere
        // (which frequently predates the visitor and leaves the screen blank —
        // e.g. their visits are today but the saved range is yesterday). Only
        // when the visitor did NOT explicitly pick a range on this page, and
        // only when that range fails to cover [first_seen … today], widen it to
        // first_seen → today and re-fetch. An explicit date-picker choice
        // (range / days / from in the query string) is always respected.
        $vd_explicit_range = isset( $_GET['range'] ) || isset( $_GET['days'] ) || isset( $_GET['from'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only range default; no state change.
        if ( ! $vd_explicit_range && $visitor && ! empty( $visitor->first_seen ) ) {
            $vd_first_day = substr( (string) $visitor->first_seen, 0, 10 );
            $vd_today     = current_time( 'Y-m-d' );
            if ( $vd_first_day < $from || $to < $vd_today ) {
                $range       = 'custom';
                $custom_from = $vd_first_day;
                $custom_to   = $vd_today;
                list( $from, $to, $range_label ) = self::resolve_range( $range, $custom_from, $custom_to );
                $data    = GreenOrbStatistics_Database::get_visitor_detail( $hash, $from, $to );
                $visitor = $data['visitor'];
                $visits  = $data['visits'];
            }
        }

        // Base URL for the date picker (preserves hash + back_range across range changes)
        $vd_base_url  = admin_url( 'admin.php?page=greenorb-visitor-detail&hash=' . rawurlencode( $hash ) . '&back_range=' . rawurlencode( $back_range ) );
        $back_url     = admin_url( 'admin.php?page=greenorb-visitors&range=' . urlencode( $back_range ) );
        $vd_crumbs    = GreenOrbStatistics_Breadcrumbs::get_incoming();
        $is_uuid     = $visitor && (bool) $visitor->is_uuid;
        $visitor_id  = $visitor ? (int) $visitor->id : null;
        $hash_short  = substr( $hash, 0, 8 ) . '…';
        $vd_colors   = self::visitor_chip_color( $hash );
        // Label the trail crumb exactly like the page title, so when it is
        // carried onto a drill-down it reads e.g. "Visitor #117446".
        $vd_crumb_label = 'Visitor ' . $hash_short;
        $vd_out_trail = GreenOrbStatistics_Breadcrumbs::append( $vd_crumbs, 'greenorb-visitor-detail', $vd_crumb_label, $vd_base_url );

        // ── Aggregate stats ────────────────────────────────────────────────
        $total_visits   = count( $visits );
        $total_duration = 0;
        $dur_count      = 0;
        foreach ( $visits as $v ) {
            if ( $v->duration_seconds !== null ) {
                $total_duration += (int) $v->duration_seconds;
                $dur_count++;
            }
        }
        $avg_duration = $dur_count > 0 ? (int) round( $total_duration / $dur_count ) : null;

        // Collect unique posts visited
        $unique_posts = array_unique( array_column( (array) $visits, 'post_id' ) );

        // ── Group visits by date for the timeline ──────────────────────────
        $by_date = array(); // [ 'Y-m-d' => [ visit, visit, … ] ]
        foreach ( $visits as $v ) {
            $day = substr( $v->visited_at, 0, 10 );
            $by_date[ $day ][] = $v;
        }

        // Pre-fetch events
        $visit_ids       = array_map( fn( $v ) => (int) $v->id, $visits );
        $events_by_visit = ( class_exists( 'GreenOrbStatistics_Events' ) && ! empty( $visit_ids ) )
            ? GreenOrbStatistics_Events::get_events_for_visits( $visit_ids )
            : array();

        // Summary card values
        $first_raw = $visitor ? $visitor->first_seen : ( $visits ? end( $visits )->visited_at : '' );
        $last_raw  = $visits ? $visits[0]->visited_at : '';
        $first_seen = $first_raw ? greenorb_statistics_local_time( 'M j, Y', strtotime( $first_raw ) ) : '';
        $last_active = $last_raw ? greenorb_statistics_local_time( 'M j, Y', strtotime( $last_raw ) ) : '';

        // Metadata panel
        $meta_html = '';
        if ( ! empty( $visits ) ) {
            $latest = $visits[0];
            $device_icons = array( 'mobile' => '📱', 'tablet' => '⬜', 'desktop' => '🖥️' );
            $dv = strtolower( $latest->device_type ?? '' );
            if ( $latest->country_code ) {
                $meta_html .= '<span class="greenorb-vd-meta-item">' . self::flag_emoji( $latest->country_code ) . ' ' . esc_html( GreenOrbStatistics_Geo_Detector::get_country_name( $latest->country_code ?? '' ) );
                if ( $latest->city_name ) $meta_html .= ' &bull; ' . esc_html( $latest->city_name );
                if ( $latest->region_name && $latest->region_name !== $latest->city_name ) $meta_html .= ', ' . esc_html( $latest->region_name );
                $meta_html .= '</span>';
            }
            $meta_html .= '<span class="greenorb-vd-meta-item">' . ( $device_icons[ $dv ] ?? '?' ) . ' ' . esc_html( ucfirst( $dv ) ) . '</span>';
            $meta_html .= '<span class="greenorb-vd-meta-item">🌐 ' . esc_html( ucfirst( $latest->browser ?? 'unknown' ) ) . '</span>';
            $meta_html .= '<span class="greenorb-vd-meta-item greenorb-vd-meta-item--tracking">' . ( $is_uuid ? '🍪 Cookie-tracked (consent given)' : '🔒 Hash-tracked (no cookie)' ) . '</span>';
            if ( $visitor && (int) ( $visitor->suspected_bot ?? 0 ) === GreenOrbStatistics_Bot_Scanner::STATE_FLAGGED ) {
                $bot_why = GreenOrbStatistics_Bot_Scanner::reason_label( $visitor->bot_reason ?? null, 'long' )
                    . ' Flag-only — nothing is excluded from your statistics. Clears automatically if the visitor starts interacting.';
                $meta_html .= '<span class="greenorb-vd-meta-item greenorb-vd-meta-item--bot" title="' . esc_attr( $bot_why ) . '">🤖 Suspected automation</span>';
            }
        }

        // ── Icons lookup tables ──────────────────────────────────────────────
        $ref_icons    = array( 'search' => '🔍', 'social' => '📣', 'ai' => '🤖', 'other' => '🔗' );
        $device_icons = array( 'mobile' => '📱', 'tablet' => '⬜', 'desktop' => '🖥️' );

        // ── Pre-compute per-session metadata ─────────────────────────────────
        // Group every visit by session_id (visits array is DESC — newest first).
        $sessions_by_id = array();
        foreach ( $visits as $v ) {
            $sid = $v->session_id ?? '';
            if ( $sid !== '' ) {
                $sessions_by_id[ $sid ][] = $v;
            }
        }
        // Build session_meta keyed by session_id, numbered chronologically.
        $session_meta   = array();
        $session_order  = array();
        $seen_sids      = array();
        foreach ( array_reverse( $visits ) as $v ) {   // oldest → newest
            $sid = $v->session_id ?? '';
            if ( $sid !== '' && ! in_array( $sid, $seen_sids, true ) ) {
                $session_order[] = $sid;
                $seen_sids[]     = $sid;
            }
        }
        $total_sessions = count( $session_order );
        foreach ( $session_order as $num => $sid ) {
            $sv      = $sessions_by_id[ $sid ];  // DESC order
            $entry_v = end( $sv );               // oldest = entry page
            $exit_v  = reset( $sv );             // newest = exit page

            // Entry/exit are identified by visit row ID — badges are placed on
            // the visit items themselves, not duplicated in the session header.
            $entry_visit_id = (int) $entry_v->id;
            $exit_visit_id  = (int) $exit_v->id;

            // Session total duration
            $sess_dur = 0;
            foreach ( $sv as $sv_v ) {
                if ( $sv_v->duration_seconds !== null ) {
                    $sess_dur += (int) $sv_v->duration_seconds;
                }
            }

            // Source chip (uses entry visit's referrer)
            if ( $entry_v->referrer_host ) {
                $sess_ref_chip = self::referrer_link( $entry_v->referrer_host,
                    '<span class="greenorb-session-chip">'
                    . ( $ref_icons[ $entry_v->referrer_type ] ?? '🔗' )
                    . ' ' . esc_html( $entry_v->referrer_host )
                    . '</span>' );
            } else {
                $sess_ref_chip = '<span class="greenorb-session-chip greenorb-session-chip--direct">direct</span>';
            }

            // Device chip
            $sess_dv       = strtolower( $entry_v->device_type ?? '' );
            $sess_dev_chip = '<span class="greenorb-session-chip">'
                           . ( $device_icons[ $sess_dv ] ?? '?' )
                           . ' ' . esc_html( ucfirst( $sess_dv ) )
                           . '</span>';

            // Input-signal chip — did any visit in this session record a real
            // input-device event (mouse move, key press, wheel, pointer, touch)?
            // Deliberately excludes bare scroll, which scripts can fire. This is
            // the owner's quickest person-vs-automation read for a session:
            // engaged time can be gamed; an input-device event cannot be faked
            // without simulating one. Rows recorded before v2.28.0 predate the
            // flag, so its absence is worded as "no signal", never "bot".
            //
            // Middle state: no input-device event, but a media play WAS recorded.
            // Clicks inside a cross-origin YouTube/SoundCloud iframe are invisible
            // to the parent page, so a touch-device visitor who taps straight on
            // an embedded player registers no input at all. Plays stay out of the
            // "Real input" state on purpose — playback can start programmatically
            // (autoplay params, widget-API play(), headless autoplay flags), so a
            // play is a weaker signal than an input-device event, not proof.
            $sess_has_input = false;
            $sess_has_play  = false;
            foreach ( $sv as $sv_v ) {
                if ( (int) ( $sv_v->human_input ?? 0 ) === 1 ) {
                    $sess_has_input = true;
                }
                if ( (int) ( $sv_v->has_play ?? 0 ) === 1 ) {
                    $sess_has_play = true;
                }
            }
            $sess_input_chip = self::input_signal_chip( $sess_has_input, $sess_has_play );

            $session_meta[ $sid ] = array(
                'num'            => $num + 1,
                'total'          => $total_sessions,
                'entry_visit_id' => $entry_visit_id,
                'exit_visit_id'  => $exit_visit_id,
                'page_count'     => count( $sv ),
                'duration'       => $sess_dur > 0 ? self::format_duration( $sess_dur ) : null,
                'ref_chip'       => $sess_ref_chip,
                'dev_chip'       => $sess_dev_chip,
                'input_chip'     => $sess_input_chip,
            );
        }

        // ── Pre-process all visits into a flat lookup ─────────────────────────
        $processed_by_id = array();
        foreach ( $visits as $v ) {
            $v_session_id = $v->session_id ?? '';
            $sm           = $v_session_id !== '' ? ( $session_meta[ $v_session_id ] ?? null ) : null;
            $is_entry     = $sm && (int) $v->id === $sm['entry_visit_id'];
            $is_exit      = $sm && (int) $v->id === $sm['exit_visit_id'];

            $v_pt = isset( $v->page_type ) ? $v->page_type : 'single';
            if ( $v_pt === 'single' ) {
                $post     = get_post( (int) $v->post_id );
                $tl_title = $post ? $post->post_title : 'Post ID ' . (int) $v->post_id . ' (deleted)';
                $tl_url   = $post ? get_permalink( $post ) : null;
                $tl_stats = $post ? GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-post-detail&post_id=' . $post->ID ), $vd_out_trail ) : null;
            } else {
                $tl_title = GreenOrbStatistics_PageType::get_label( $v_pt );
                $tl_url   = GreenOrbStatistics_PageType::get_archive_url( $v_pt );
                $tl_stats = GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-post-detail&page_type=' . urlencode( $v_pt ) ), $vd_out_trail );
            }

            $dv          = strtolower( $v->device_type ?? '' );
            $device_chip = '<span class="greenorb-tl-chip">' . ( $device_icons[ $dv ] ?? '?' ) . ' ' . esc_html( ucfirst( $dv ) ) . '</span>';
            $ref_chip    = '';
            if ( $v->referrer_host ) {
                $ref_chip = self::referrer_link( $v->referrer_host,
                    '<span class="greenorb-tl-chip" title="Referred from ' . esc_attr( $v->referrer_host ) . '">'
                    . ( $ref_icons[ $v->referrer_type ] ?? '🔗' ) . ' ' . esc_html( $v->referrer_host ) . '</span>' );
            }

            $event_chips   = array();
            $v_events      = $events_by_visit[ (int) $v->id ] ?? array();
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
                $event_chips[] = '<span class="greenorb-tl-chip greenorb-tl-chip--teal" title="Downloaded: ' . esc_attr( $ed->event_target ) . '">⬇️ ' . esc_html( $ed_name ) . '</span>';
            }
            foreach ( $ev_outbound as $eo ) {
                $eo_host = wp_parse_url( $eo->event_target, PHP_URL_HOST ) ?: $eo->event_target;
                $event_chips[] = '<a class="greenorb-ext-link" href="' . esc_url( $eo->event_target ) . '" target="_blank" rel="noopener noreferrer"><span class="greenorb-tl-chip greenorb-tl-chip--purple" title="Clicked outbound: ' . esc_attr( $eo->event_target ) . '">🔗 ' . esc_html( $eo_host ) . '</span></a>';
            }
            foreach ( $ev_affiliates as $ea ) {
                $ea_path = wp_parse_url( $ea->event_target, PHP_URL_PATH ) ?: $ea->event_target;
                $event_chips[] = '<span class="greenorb-tl-chip greenorb-tl-chip--amber" title="Clicked affiliate: ' . esc_attr( $ea->event_target ) . '">💰 ' . esc_html( $ea_path ) . '</span>';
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

            $processed_by_id[ (int) $v->id ] = array(
                'time'          => greenorb_statistics_local_time( 'H:i', strtotime( $v->visited_at ) ),
                'tl_title'      => $tl_title,
                'tl_url'        => $tl_url ?: null,
                'tl_stats'      => $tl_stats ?: null,
                'duration'      => $v->duration_seconds !== null ? self::format_duration( (int) $v->duration_seconds ) : null,
                'referrer_chip' => $ref_chip,
                'device_chip'   => $device_chip,
                'event_chips'   => $event_chips,
                'has_events'    => ! empty( $event_chips ),
                'is_entry'      => $is_entry,
                'is_exit'       => $is_exit,
            );
        }

        // ── Assemble session-first structure (newest session first) ───────────
        $sessions = array();
        foreach ( array_reverse( $session_order ) as $sid ) {
            $sm          = $session_meta[ $sid ];
            $sv_desc     = $sessions_by_id[ $sid ];   // DESC order (newest first)
            $entry_v     = end( $sv_desc );            // oldest visit = session entry page
            $sess_visits = array();
            foreach ( array_reverse( $sv_desc ) as $v ) {
                $pv = $processed_by_id[ (int) $v->id ] ?? null;
                if ( $pv ) {
                    $sess_visits[] = $pv;
                }
            }
            $sessions[] = array(
                'num'        => $sm['num'],
                'total'      => $sm['total'],
                'date'       => greenorb_statistics_local_time( 'l, F j, Y', strtotime( $entry_v->visited_at ) ),
                'start_time' => greenorb_statistics_local_time( 'g:ia', strtotime( $entry_v->visited_at ) ),
                'page_count' => $sm['page_count'],
                'duration'   => $sm['duration'],
                'ref_chip'   => $sm['ref_chip'],
                'dev_chip'   => $sm['dev_chip'],
                'input_chip' => $sm['input_chip'],
                'visits'     => $sess_visits,
            );
        }

        GreenOrbStatistics_View::page( 'reports/visitor-detail', array(
            'breadcrumbs'      => $vd_crumbs,
            'breadcrumb_title' => 'Visitor ' . $hash_short,
            'hash'           => $hash,
            'hash_short'     => $hash_short,
            'chip_bg'        => $vd_colors['bg'],
            'chip_color'     => $vd_colors['text'],
            'visitor_id'     => $visitor_id,
            'is_uuid'        => $is_uuid,
            'back_url'       => $back_url,
            'journeys_url'   => GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array( 'page' => 'greenorb-journeys', 'range' => $range, 'from' => $from, 'to' => $to ), admin_url( 'admin.php' ) ), $vd_out_trail ),
            'visits_url'     => GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array( 'page' => 'greenorb-visits', 'range' => $range, 'from' => $from, 'to' => $to ), admin_url( 'admin.php' ) ), $vd_out_trail ),
            'range'          => $range,
            'from'           => $from,
            'to'             => $to,
            'range_label'    => $range_label,
            'vd_base_url'    => $vd_base_url,
            'first_seen'     => $first_seen,
            'last_active'    => $last_active,
            'total_sessions' => $total_sessions,
            'total_visits'   => $total_visits,
            'all_time_views' => $visitor ? (int) $visitor->view_count : null,
            'unique_pages'   => count( $unique_posts ),
            'total_duration' => self::format_duration( $total_duration > 0 ? $total_duration : null ),
            'avg_duration'   => self::format_duration( $avg_duration ),
            'meta_html'      => $meta_html,
            'bot_flagged'    => $visitor && (int) ( $visitor->suspected_bot ?? 0 ) === GreenOrbStatistics_Bot_Scanner::STATE_FLAGGED
                                && current_user_can( GreenOrbStatistics_Capabilities::MANAGE ),
            'bot_reason'     => GreenOrbStatistics_Bot_Scanner::reason_label( $visitor->bot_reason ?? null, 'long' ),
            'visitor_hash'   => $hash,
            'sessions'       => $sessions,
        ) );
    }


}

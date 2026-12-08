<?php
/**
 * GreenOrbStatistics_Reports_Content — Dashboard, per-post detail & all-posts pages.
 * Extracted from modules/reports/module.php for maintainability; composed into
 * GreenOrbStatistics_Reports_Module via `use`. Public API unchanged.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

trait GreenOrbStatistics_Reports_Content {
    // These admin report screens read sort / paginate / filter / date-range state
    // from the query string. They are capability-gated and change nothing, so a
    // nonce is not required for that read-only view state. State-changing actions
    // use POST and are nonce-verified separately (and still trip NonceVerification.Missing).
    // phpcs:disable WordPress.Security.NonceVerification.Recommended

    // ── Main dashboard ───────────────────────────────────────────────────────

    public static function render_dashboard(): void {
        GreenOrbStatistics_Chart_Helper::enqueue_chartjs();
        wp_enqueue_script(
            'greenorb-statistics-overview-customizer',
            GREENORB_STATISTICS_URL . 'assets/js/admin-overview-customizer.js',
            array( 'jquery', 'jquery-ui-sortable' ),
            GREENORB_STATISTICS_VERSION,
            true
        );
        wp_localize_script( 'greenorb-statistics-overview-customizer', 'greenorbStatisticsLayout', array(
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'greenorb_statistics_layout' ),
        ) );

        // ── Date range ───────────────────────────────────────────────────
        $rp           = GreenOrbStatistics_View::get_range_from_request();

        $range        = $rp['range'];

        $custom_from  = $rp['from'];

        $custom_to    = $rp['to'];

        list( $from, $to, $range_label ) = self::resolve_range( $range, $custom_from, $custom_to );

        // ── Comparison range — honours the "Compare:" dropdown (default prev. period) ──
        $greenorb_cmp = GreenOrbStatistics_View::get_compare_from_request();
        list( $comp_from, $comp_to, $comp_label ) = GreenOrbStatistics_Chart_Helper::resolve_comparison(
            $greenorb_cmp['mode'], $from, $to, $greenorb_cmp['from'], $greenorb_cmp['to']
        );

        // ── Fetch data ───────────────────────────────────────────────────
        // Hourly whenever the period is a single DAY — the Today preset or any
        // one-day custom range — since a daily chart would be a single point.
        $is_single_day = ( $from === $to );
        // Hourly comparison = the day before the VIEWED day; only call it
        // "Yesterday" when the viewed day really is today.
        $prev_day       = gmdate( 'Y-m-d', (int) strtotime( $from . ' -1 day' ) );
        $prev_day_label = ( $from === current_time( 'Y-m-d' ) )
            ? 'Yesterday'
            : gmdate( 'M j', (int) strtotime( $prev_day ) );
        $totals      = GreenOrbStatistics_Database::get_site_totals( $from, $to );
        $chart_rows  = $is_single_day
            ? GreenOrbStatistics_Database::get_hourly_chart_data( $from )
            : GreenOrbStatistics_Database::get_daily_chart_data( $from, $to );
        // Fetch top singular items and group by post type, plus archives.
        $top_all     = GreenOrbStatistics_Database::get_top_posts( 100, $from, $to, true );
        $top_by_type = array(); // keyed by group label
        foreach ( $top_all as $row ) {
            $pt = isset( $row->page_type ) ? $row->page_type : 'single';
            if ( $pt === 'single' && $row->post_id > 0 ) {
                $wp_pt = get_post_type( (int) $row->post_id );
                if ( ! $wp_pt ) continue;
                $pt_obj = get_post_type_object( $wp_pt );
                $group  = $pt_obj ? $pt_obj->labels->name : ucfirst( $wp_pt );
            } else {
                // Non-singular: categories, tags, search, home, custom tax, post-type archives
                if ( $pt === 'home' || $pt === 'search' ) {
                    $group = 'Archives';
                } elseif ( strpos( $pt, 'archive_category_' ) === 0 ) {
                    $group = 'Categories';
                } elseif ( strpos( $pt, 'archive_tag_' ) === 0 ) {
                    $group = 'Tags';
                } elseif ( preg_match( '/^archive_tax_(\w+)_/', $pt, $tax_m ) ) {
                    $tax_obj = get_taxonomy( $tax_m[1] );
                    $group   = $tax_obj ? $tax_obj->labels->name : ucfirst( $tax_m[1] );
                } elseif ( preg_match( '/^archive_posttype_(\w+)$/', $pt, $apt_m ) ) {
                    $apt_obj = get_post_type_object( $apt_m[1] );
                    $group   = $apt_obj ? $apt_obj->labels->name . ' Archive' : ucfirst( $apt_m[1] ) . ' Archive';
                } else {
                    $group = 'Archives';
                }
            }
            if ( ! isset( $top_by_type[ $group ] ) ) {
                $top_by_type[ $group ] = array();
            }
            if ( count( $top_by_type[ $group ] ) < 10 ) {
                $top_by_type[ $group ][] = $row;
            }
        }
        // Ensure "Posts" appears first, then "Pages", then alphabetical for the rest
        $preferred_order = array( 'Posts', 'Pages' );
        $sorted_groups   = array();
        foreach ( $preferred_order as $pref ) {
            if ( isset( $top_by_type[ $pref ] ) ) {
                $sorted_groups[ $pref ] = $top_by_type[ $pref ];
                unset( $top_by_type[ $pref ] );
            }
        }
        ksort( $top_by_type );
        $top_by_type = array_merge( $sorted_groups, $top_by_type );
        // Keep $top_posts reference for the first group label
        $first_key = ! empty( $top_by_type ) ? array_key_first( $top_by_type ) : null;
        $top_posts = $top_by_type['Posts'] ?? ( $first_key !== null ? $top_by_type[ $first_key ] : array() );
        $hourly      = GreenOrbStatistics_Database::get_hourly_breakdown( $from, $to );
        $dow         = GreenOrbStatistics_Database::get_dow_distribution( $from, $to );
        $nvr         = GreenOrbStatistics_Database::get_new_vs_returning( $from, $to );

        // Phase 2: campaign attribution (combined source+medium+campaign table) + on-site search terms
        $utm_combinations = GreenOrbStatistics_Database::get_utm_combinations( $from, $to, 20 );
        $utm_total_visits = GreenOrbStatistics_Database::count_utm_visits( $from, $to );
        $top_search_terms = GreenOrbStatistics_Database::get_top_search_terms( $from, $to, 10 );

        // Phase 3: downloads + outbound destinations
        // Phase 4: media plays
        // Phase 5: scroll depth
        $has_events         = class_exists( 'GreenOrbStatistics_Events' );
        $top_downloads      = $has_events
            ? GreenOrbStatistics_Events::get_top_targets( GreenOrbStatistics_Events::TYPE_DOWNLOAD, $from, $to, 10 )
            : array();
        $top_outbound_hosts = GreenOrbStatistics_Database::get_top_outbound_hosts( $from, $to, 10 );
        $top_affiliates     = $has_events
            ? GreenOrbStatistics_Events::get_top_targets( GreenOrbStatistics_Events::TYPE_AFFILIATE, $from, $to, 10 )
            : array();
        $top_plays          = $has_events
            ? GreenOrbStatistics_Events::get_top_targets( GreenOrbStatistics_Events::TYPE_PLAY, $from, $to, 10 )
            : array();
        $top_clicks         = $has_events
            ? GreenOrbStatistics_Events::get_top_targets( GreenOrbStatistics_Events::TYPE_CLICK, $from, $to, 15 )
            : array();
        $clicks_enabled     = class_exists( 'GreenOrbStatistics_Events_Module' )
            && ! empty( GreenOrbStatistics_Events_Module::get_click_selectors() );
        $scroll_dist        = $has_events
            ? GreenOrbStatistics_Events::get_scroll_distribution_sitewide( $from, $to )
            : array( 25 => 0, 50 => 0, 75 => 0, 100 => 0 );

        // Previous period date range — computed early so taxonomy trend queries can use it.
        $days_diff   = max( 1, (int) round( ( strtotime( $to ) - strtotime( $from ) ) / 86400 ) );
        $prev_to     = gmdate( 'Y-m-d', strtotime( $from . ' -1 day' ) );
        $prev_from   = gmdate( 'Y-m-d', strtotime( $prev_to . ' -' . $days_diff . ' days' ) );

        // Taxonomy breakdowns — built-in and CPT custom taxonomies.
        // Built-in ones always shown in their own named panels.
        $top_categories      = GreenOrbStatistics_Database::get_views_by_taxonomy( 'category', $from, $to, 10 );
        $top_tags            = GreenOrbStatistics_Database::get_views_by_taxonomy( 'post_tag', $from, $to, 10 );
        $prev_categories     = GreenOrbStatistics_Database::get_views_by_taxonomy( 'category', $prev_from, $prev_to, 10 );
        $prev_tags           = GreenOrbStatistics_Database::get_views_by_taxonomy( 'post_tag', $prev_from, $prev_to, 10 );
        $cat_avg_duration    = GreenOrbStatistics_Database::get_avg_duration_by_taxonomy( 'category', $from, $to );
        $tag_avg_duration    = GreenOrbStatistics_Database::get_avg_duration_by_taxonomy( 'post_tag', $from, $to );

        // Build prev-period view maps keyed by term_id for trend arrows.
        $prev_cat_views_map  = array();
        foreach ( $prev_categories as $prow ) {
            $prev_cat_views_map[ (int) $prow->term_id ] = (int) $prow->total_views;
        }
        $prev_tag_views_map  = array();
        foreach ( $prev_tags as $prow ) {
            $prev_tag_views_map[ (int) $prow->term_id ] = (int) $prow->total_views;
        }

        // Dynamically query every public non-built-in taxonomy and collect
        // any that have data in the selected period.
        $cpt_taxonomy_panels = array(); // [ ['object' => WP_Taxonomy, 'rows' => array] ]
        $custom_taxonomies = get_taxonomies( array( 'public' => true, '_builtin' => false ), 'objects' );
        foreach ( $custom_taxonomies as $tax ) {
            $rows = GreenOrbStatistics_Database::get_views_by_taxonomy( $tax->name, $from, $to, 20 );
            if ( ! empty( $rows ) ) {
                $cpt_taxonomy_panels[] = array(
                    'object' => $tax,
                    'rows'   => $rows,
                );
            }
        }

        // ── Top authors for Reports panel ───────────────────────────────────
        // Only when the Author Analytics feature is switched on AND the site has
        // more than one author — keeps the dashboard consistent with the nav,
        // which hides the Authors page when the module is off.
        $show_authors_panel   = GreenOrbStatistics_Module_Loader::is_enabled( 'GreenOrbStatistics_Authors_Module' )
                                && GreenOrbStatistics_Database::get_distinct_author_count() > 1;
        $top_authors          = array();
        if ( $show_authors_panel ) {
            $author_rows      = GreenOrbStatistics_Database::get_views_by_author( $from, $to, 10 );
            $author_uv_map    = GreenOrbStatistics_Database::get_unique_visitors_by_author( $from, $to );
            $author_dur_map   = GreenOrbStatistics_Database::get_avg_duration_by_author( $from, $to );
            $prev_author_rows = GreenOrbStatistics_Database::get_views_by_author( $prev_from, $prev_to, 10 );
            $prev_author_map  = array();
            foreach ( $prev_author_rows as $par ) {
                $prev_author_map[ (int) $par->author_id ] = (int) $par->total_views;
            }
            $au_max_views = 0;
            foreach ( $author_rows as $ar ) {
                $au_max_views = max( $au_max_views, (int) $ar->total_views );
            }
            foreach ( $author_rows as $i => $ar ) {
                $aid   = (int) $ar->author_id;
                $user  = get_userdata( $aid );
                if ( ! $user ) continue;
                $total = (int) $ar->total_views;
                $prev  = $prev_author_map[ $aid ] ?? null;
                if ( $prev !== null ) {
                    if ( $prev > 0 ) {
                        $au_pct         = round( ( $total - $prev ) / $prev * 100 );
                        $au_trend_class = $au_pct >= 0 ? 'greenorb-trend--positive' : 'greenorb-trend--negative';
                        $au_trend_label = ( $au_pct >= 0 ? '↑' : '↓' ) . abs( $au_pct ) . '%';
                    } else {
                        $au_trend_class = 'greenorb-trend--positive';
                        $au_trend_label = 'New';
                    }
                } else {
                    $au_trend_class = '';
                    $au_trend_label = '—';
                }
                $dur_sec = $author_dur_map[ $aid ] ?? null;
                $top_authors[] = array(
                    'rank'         => $i + 1,
                    'author_id'    => $aid,
                    'display_name' => $user->display_name,
                    'avatar'       => get_avatar( $aid, 28, '', '', array( 'class' => 'greenorb-au-avatar-img' ) ),
                    'total_views'  => $total,
                    'visitors'     => $author_uv_map[ $aid ] ?? 0,
                    'avg_duration' => $dur_sec !== null ? self::format_duration_plain( (int) round( $dur_sec ) ) : '—',
                    'trend_class'  => $au_trend_class,
                    'trend_label'  => $au_trend_label,
                    'bar_pct'      => $au_max_views > 0 ? round( $total / $au_max_views * 100 ) : 0,
                    'detail_url'   => '', // stamped below after $rpt_out_trail is built
                );
            }
        }

        // Session engagement metrics (bounce rate, views/session, avg session duration)
        $session_metrics      = GreenOrbStatistics_Database::get_session_metrics( $from, $to );
        $journey              = GreenOrbStatistics_Database::get_journey_summary( $from, $to );

        // Extended session analytics (new panels)
        $session_depth        = GreenOrbStatistics_Database::get_session_depth_distribution( $from, $to );
        $session_duration     = GreenOrbStatistics_Database::get_session_duration_bands( $from, $to );
        $entry_bounce_rows    = GreenOrbStatistics_Database::get_entry_page_bounce_rates( $from, $to, 20 );
        $loyalty_segments     = GreenOrbStatistics_Database::get_visitor_loyalty_segments( $from, $to );
        $session_conversion   = GreenOrbStatistics_Database::get_session_conversion_stats( $from, $to );
        $active_session_count = GreenOrbStatistics_Database::get_active_session_count();

        // Previous period metrics
        $prev_totals          = GreenOrbStatistics_Database::get_site_totals( $prev_from, $prev_to );
        $prev_session_metrics = GreenOrbStatistics_Database::get_session_metrics( $prev_from, $prev_to );
        $prev_journey         = GreenOrbStatistics_Database::get_journey_summary( $prev_from, $prev_to );

        // Previous-period top posts map — used for trend arrows in top-content table
        $prev_top_all    = GreenOrbStatistics_Database::get_top_posts( 100, $prev_from, $prev_to, true );
        $prev_views_map  = array();
        foreach ( $prev_top_all as $prow ) {
            $prev_views_map[ $prow->post_id . '|' . ( $prow->page_type ?? 'single' ) ] = (int) $prow->total_views;
        }

        // Average time on page per post — keyed by "post_id|page_type"
        $avg_duration_map      = GreenOrbStatistics_Database::get_avg_duration_by_post_keys( $from, $to );
        // Unique visitors per post — keyed by "post_id|page_type"
        $unique_visitors_map   = GreenOrbStatistics_Database::get_unique_visitors_by_post_keys( $from, $to );

        // Fetch comparison chart data — always previous period.
        // Single day: compare against the previous day's hourly data.
        // For all other ranges: compare against the resolved previous period daily data.
        $comp_chart_rows = $is_single_day
            ? GreenOrbStatistics_Database::get_hourly_chart_data( $prev_day )
            : ( $comp_from !== '' ? GreenOrbStatistics_Database::get_daily_chart_data( $comp_from, $comp_to ) : array() );

        // Fetch annotations for the selected date range (for chart markers)
        // and all annotations (for the management panel)
        $annotations     = class_exists( 'GreenOrbStatistics_Annotations' ) ? GreenOrbStatistics_Annotations::get_for_range( $from, $to ) : array();
        $all_annotations = class_exists( 'GreenOrbStatistics_Annotations' ) ? GreenOrbStatistics_Annotations::get_all() : array();

        // Build chart configs — hourly line chart for single days, daily otherwise.
        // Both include dashed comparison overlay automatically.
        $line_config   = $is_single_day
            ? GreenOrbStatistics_Chart_Helper::line_chart_hourly( $chart_rows, $comp_chart_rows, $prev_day_label )
            : GreenOrbStatistics_Chart_Helper::line_chart_dual( $from, $to, $chart_rows, $comp_chart_rows, $comp_from, $comp_label, $annotations );
        $hourly_config = GreenOrbStatistics_Chart_Helper::hourly_bar_chart( $hourly );

        // Day-of-week distribution chart (Mon–Sun). MySQL DAYOFWEEK: 1=Sun … 7=Sat.
        $dow_slots = array_fill( 1, 7, 0 );
        foreach ( $dow as $r ) {
            $dow_slots[ (int) $r->day_of_week ] = (int) $r->view_count;
        }
        $dow_ordered_keys = array( 2, 3, 4, 5, 6, 7, 1 );
        $dow_data = array();
        foreach ( $dow_ordered_keys as $k ) {
            $dow_data[] = $dow_slots[ $k ];
        }
        $dow_dist_chart = array(
            'type' => 'bar',
            'data' => array(
                'labels'   => array( 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun' ),
                'datasets' => array( array(
                    'label'           => 'Views',
                    'data'            => $dow_data,
                    'backgroundColor' => 'rgba(29,121,23,0.75)',
                    'borderRadius'    => 4,
                ) ),
            ),
            'options' => array(
                'responsive'          => true,
                'maintainAspectRatio' => false,
                'plugins'             => array( 'legend' => array( 'display' => false ) ),
                'scales'              => array(
                    'x' => array( 'grid' => array( 'display' => false ) ),
                    'y' => array( 'beginAtZero' => true, 'ticks' => array( 'precision' => 0 ) ),
                ),
            ),
        );

        $current_url   = admin_url( 'admin.php?page=greenorb-reports' );

        // ── Pre-process for template ─────────────────────────────────────────
        $ref_pct      = $totals->total_views > 0 ? round( $totals->referrer_views / $totals->total_views * 100 ) : 0;
        $prev_ref_pct = $prev_totals->total_views > 0 ? round( $prev_totals->referrer_views / $prev_totals->total_views * 100 ) : 0;
        $mob_pct      = $totals->total_views > 0 ? round( $totals->mobile_views / $totals->total_views * 100 ) : 0;
        $prev_mob_pct = $prev_totals->total_views > 0 ? round( $prev_totals->mobile_views / $prev_totals->total_views * 100 ) : 0;
        $nvr_total    = (int) $nvr->new_visitors + (int) $nvr->returning_visitors;
        $new_pct      = $nvr_total > 0 ? round( $nvr->new_visitors / $nvr_total * 100 ) : 0;

        $group_keys  = array_keys( $top_by_type );
        $first_group = $group_keys[0] ?? null;

        // Peak hour
        $peak_row    = array_reduce( $hourly, function( $carry, $row ) {
            return ( $carry === null || $row->view_count > $carry->view_count ) ? $row : $carry;
        } );
        $peak_hour   = $peak_row ? sprintf( '%02d:00', (int) $peak_row->hour_of_day ) : null;
        $peak_count  = $peak_row ? (int) $peak_row->view_count : 0;

        // Categories
        $processed_categories = array();
        foreach ( $top_categories as $i => $row ) {
            $term_id  = (int) $row->term_id;
            $term_url = get_term_link( $term_id, 'category' );
            $prev_cat_views = $prev_cat_views_map[ $term_id ] ?? null;
            if ( $prev_cat_views !== null ) {
                if ( $prev_cat_views > 0 ) {
                    $cat_trend_pct   = round( ( (int) $row->total_views - $prev_cat_views ) / $prev_cat_views * 100 );
                    $cat_trend_class = $cat_trend_pct >= 0 ? 'greenorb-trend--positive' : 'greenorb-trend--negative';
                    $cat_trend_label = ( $cat_trend_pct >= 0 ? '↑' : '↓' ) . abs( $cat_trend_pct ) . '%';
                } else {
                    $cat_trend_class = 'greenorb-trend--positive';
                    $cat_trend_label = 'New';
                }
            } else {
                $cat_trend_class = '';
                $cat_trend_label = '—';
            }
            $processed_categories[] = array(
                'rank'            => $i + 1,
                'term_id'         => $term_id,
                'taxonomy'        => 'category',
                'name'            => $row->name,
                'url'             => ! is_wp_error( $term_url ) ? $term_url : null,
                'total_views'     => (int) $row->total_views,
                'unique_visitors' => (int) $row->unique_visitors,
                'trend_class'     => $cat_trend_class,
                'trend_label'     => $cat_trend_label,
                'avg_duration'    => $cat_avg_duration[ $term_id ] ?? null,
                'detail_url'      => '', // stamped below once $rpt_out_trail is available
            );
        }

        // Tags
        $processed_tags = array();
        foreach ( $top_tags as $i => $row ) {
            $term_id  = (int) $row->term_id;
            $term_url = get_term_link( $term_id, 'post_tag' );
            $prev_tag_views = $prev_tag_views_map[ $term_id ] ?? null;
            if ( $prev_tag_views !== null ) {
                if ( $prev_tag_views > 0 ) {
                    $tag_trend_pct   = round( ( (int) $row->total_views - $prev_tag_views ) / $prev_tag_views * 100 );
                    $tag_trend_class = $tag_trend_pct >= 0 ? 'greenorb-trend--positive' : 'greenorb-trend--negative';
                    $tag_trend_label = ( $tag_trend_pct >= 0 ? '↑' : '↓' ) . abs( $tag_trend_pct ) . '%';
                } else {
                    $tag_trend_class = 'greenorb-trend--positive';
                    $tag_trend_label = 'New';
                }
            } else {
                $tag_trend_class = '';
                $tag_trend_label = '—';
            }
            $processed_tags[] = array(
                'rank'            => $i + 1,
                'term_id'         => $term_id,
                'taxonomy'        => 'post_tag',
                'name'            => $row->name,
                'url'             => ! is_wp_error( $term_url ) ? $term_url : null,
                'total_views'     => (int) $row->total_views,
                'unique_visitors' => (int) $row->unique_visitors,
                'trend_class'     => $tag_trend_class,
                'trend_label'     => $tag_trend_label,
                'avg_duration'    => $tag_avg_duration[ $term_id ] ?? null,
                'detail_url'      => '', // stamped below once $rpt_out_trail is available
            );
        }

        // CPT taxonomy panels
        $processed_cpt_panels = array();
        foreach ( $cpt_taxonomy_panels as $tax_panel ) {
            $tax_obj   = $tax_panel['object'];
            $tax_label = isset( $tax_obj->labels->name ) ? $tax_obj->labels->name : $tax_obj->name;
            $tax_sing  = isset( $tax_obj->labels->singular_name ) ? $tax_obj->labels->singular_name : $tax_label;
            $tax_rows  = array();
            foreach ( $tax_panel['rows'] as $i => $row ) {
                $term_url = get_term_link( (int) $row->term_id, $tax_obj->name );
                $tax_rows[] = array(
                    'rank'            => $i + 1,
                    'name'            => $row->name,
                    'url'             => ! is_wp_error( $term_url ) ? $term_url : null,
                    'total_views'     => (int) $row->total_views,
                    'unique_visitors' => (int) $row->unique_visitors,
                );
            }
            $processed_cpt_panels[] = array(
                'label'          => $tax_label,
                'singular_label' => $tax_sing,
                'rows'           => $tax_rows,
            );
        }

        // Plays — link each track to the page it is played from most often.
        $play_pages = ( $has_events && ! empty( $top_plays ) )
            ? GreenOrbStatistics_Events::get_source_pages( wp_list_pluck( $top_plays, 'event_target' ), $from, $to )
            : array();
        $processed_plays = array();
        foreach ( $top_plays as $i => $row ) {
            $processed_plays[] = array(
                'rank'      => $i + 1,
                'name'      => self::play_label( $row->event_target ),
                'target'    => $row->event_target,
                'page_url'  => $play_pages[ $row->event_target ] ?? '',
                'count'     => (int) $row->count,
                'listeners' => (int) ( $row->unique_visitors ?? 0 ),
            );
        }

        // Downloads
        $processed_downloads = array();
        foreach ( $top_downloads as $i => $row ) {
            $dl_path = wp_parse_url( $row->event_target, PHP_URL_PATH );
            $processed_downloads[] = array(
                'rank'   => $i + 1,
                'name'   => $dl_path ? ( basename( $dl_path ) ?: $row->event_target ) : $row->event_target,
                'target' => $row->event_target,
                'count'  => (int) $row->count,
            );
        }

        // Affiliates
        $processed_affiliates = array();
        foreach ( $top_affiliates as $i => $row ) {
            $aff_path = wp_parse_url( $row->event_target, PHP_URL_PATH );
            $processed_affiliates[] = array(
                'rank'     => $i + 1,
                'label'    => $aff_path ?: $row->event_target,
                'target'   => $row->event_target,
                'count'    => (int) $row->count,
                'visitors' => (int) $row->unique_visitors,
            );
        }

        // Annotations list
        $processed_annotations = array();
        foreach ( $all_annotations as $ann ) {
            $processed_annotations[] = array(
                'id'         => (int) $ann->id,
                'date_label' => greenorb_statistics_local_time( 'M j, Y', strtotime( $ann->annotation_date ) ),
                'color'      => $ann->color,
                'label'      => $ann->label,
            );
        }

        // Scroll depth
        $scroll_any  = array_sum( $scroll_dist ) > 0;
        $scroll_base = max( 1, (int) ( $scroll_dist[25] ?? 0 ) );

        // JS-embedded values
        $ajax_url_json   = wp_json_encode( admin_url( 'admin-ajax.php' ) );
        $ann_nonce_json  = wp_json_encode( wp_create_nonce( 'greenorb_statistics_annotations' ) );
        $can_manage      = current_user_can( GreenOrbStatistics_Capabilities::MANAGE );
        $rpt_crumbs      = GreenOrbStatistics_Breadcrumbs::get_incoming();
        $rpt_out_trail   = GreenOrbStatistics_Breadcrumbs::append( $rpt_crumbs, 'greenorb-reports', 'Reports', $current_url );

        // Process outbound hosts into a stamped array (needs $rpt_out_trail)
        $processed_outbound = array();
        foreach ( $top_outbound_hosts as $i => $row ) {
            $processed_outbound[] = array(
                'rank'       => $i + 1,
                'host'       => (string) $row->host,
                'count'      => (int) $row->count,
                'visitors'   => (int) ( $row->unique_visitors ?? 0 ),
                'detail_url' => GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array(
                    'page'          => 'greenorb-visits',
                    'outbound_host' => $row->host,
                    'range'         => $range,
                    'from'          => $from,
                    'to'            => $to,
                ), admin_url( 'admin.php' ) ), $rpt_out_trail ),
            );
        }

        // Stamp detail URLs on affiliates (needs $rpt_out_trail)
        foreach ( $processed_affiliates as &$aff_row ) {
            $aff_row['detail_url'] = GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array(
                'page'         => 'greenorb-visits',
                'event_type'   => 'affiliate',
                'event_target' => $aff_row['target'],
                'range'        => $range,
                'from'         => $from,
                'to'           => $to,
            ), admin_url( 'admin.php' ) ), $rpt_out_trail );
        }
        unset( $aff_row );

        // Stamp detail URLs on UTM combinations (needs $rpt_out_trail)
        $processed_utm = array();
        foreach ( $utm_combinations as $combo ) {
            $processed_utm[] = array(
                'utm_source'       => (string) $combo->utm_source,
                'utm_medium'       => (string) $combo->utm_medium,
                'utm_campaign'     => (string) $combo->utm_campaign,
                'visit_count'      => (int) $combo->visit_count,
                'unique_visitors'  => (int) $combo->unique_visitors,
                'detail_url'       => GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array(
                    'page'         => 'greenorb-utm-detail',
                    'utm_source'   => $combo->utm_source,
                    'utm_medium'   => $combo->utm_medium,
                    'utm_campaign' => $combo->utm_campaign,
                    'range'        => $range,
                    'from'         => $from,
                    'to'           => $to,
                ), admin_url( 'admin.php' ) ), $rpt_out_trail ),
            );
        }

        // Stamp detail URLs on categories and tags (needs $rpt_out_trail)
        foreach ( $processed_categories as &$cat_row ) {
            $cat_row['detail_url'] = GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array(
                'page'     => 'greenorb-visits',
                'taxonomy' => 'category',
                'term_id'  => $cat_row['term_id'],
                'range'    => $range,
                'from'     => $from,
                'to'       => $to,
            ), admin_url( 'admin.php' ) ), $rpt_out_trail );
        }
        unset( $cat_row );

        foreach ( $processed_tags as &$tag_row ) {
            $tag_row['detail_url'] = GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array(
                'page'     => 'greenorb-visits',
                'taxonomy' => 'post_tag',
                'term_id'  => $tag_row['term_id'],
                'range'    => $range,
                'from'     => $from,
                'to'       => $to,
            ), admin_url( 'admin.php' ) ), $rpt_out_trail );
        }
        unset( $tag_row );

        // Stamp detail URLs on top authors (needs $rpt_out_trail)
        foreach ( $top_authors as &$au_row ) {
            $au_row['detail_url'] = GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array(
                'page'      => 'greenorb-authors',
                'range'     => $range,
                'from'      => $from,
                'to'        => $to,
                'author_id' => $au_row['author_id'],
            ), admin_url( 'admin.php' ) ), $rpt_out_trail );
        }
        unset( $au_row );

        // Stamp detail URLs on plays (needs $rpt_out_trail, so done after trail is built)
        // Each track's "View" opens the single-track Media Plays report.
        foreach ( $processed_plays as &$play_row ) {
            $play_row['detail_url'] = GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array(
                'page'         => 'greenorb-media-plays',
                'event_target' => $play_row['target'],
                'range'        => $range,
                'from'         => $from,
                'to'           => $to,
            ), admin_url( 'admin.php' ) ), $rpt_out_trail );
        }
        unset( $play_row );

        // Stamp detail URLs on downloads (needs $rpt_out_trail, so done after trail is built).
        // Each file's "View" opens the single-file Media Downloads report.
        foreach ( $processed_downloads as &$dl_row ) {
            $dl_row['detail_url'] = GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array(
                'page'         => 'greenorb-media-downloads',
                'event_target' => $dl_row['target'],
                'range'        => $range,
                'from'         => $from,
                'to'           => $to,
            ), admin_url( 'admin.php' ) ), $rpt_out_trail );
        }
        unset( $dl_row );

        $user_layout = self::get_user_layout();

        GreenOrbStatistics_View::page( 'reports/dashboard', array(
            'breadcrumbs'            => $rpt_crumbs,
            'breadcrumb_title'       => 'Reports',
            'crumb_trail'            => $rpt_out_trail,
            'range'                  => $range,
            'from'                   => $from,
            'to'                     => $to,
            'range_label'            => $range_label,
            'comp_label'             => $comp_label,
            'current_url'            => $current_url,
            'is_single_day'          => $is_single_day,
            'total_views'            => (int) $totals->total_views,
            'prev_total_views'       => (int) $prev_totals->total_views,
            'unique_visitors'        => (int) $totals->unique_visitors,
            'prev_unique_visitors'   => (int) $prev_totals->unique_visitors,
            'ref_pct'                => $ref_pct,
            'prev_ref_pct'           => $prev_ref_pct,
            'referrer_views'         => (int) $totals->referrer_views,
            'prev_referrer_views'    => (int) $prev_totals->referrer_views,
            'mob_pct'                => $mob_pct,
            'prev_mob_pct'           => $prev_mob_pct,
            'new_pct'                => $new_pct,
            'nvr_total'              => $nvr_total,
            'nvr_new'                => (int) $nvr->new_visitors,
            'nvr_ret'                => (int) $nvr->returning_visitors,
            'has_sessions'             => $session_metrics->total_sessions > 0,
            'total_sessions'           => (int) $session_metrics->total_sessions,
            'prev_total_sessions'      => (int) $prev_session_metrics->total_sessions,
            'bounce_rate'              => (int) $session_metrics->bounce_rate,
            'prev_bounce_rate'         => (int) $prev_session_metrics->bounce_rate,
            'views_per_session'        => (float) $session_metrics->avg_views_per_session,
            'prev_views_per_session'   => (float) $prev_session_metrics->avg_views_per_session,
            'avg_session_duration'     => (int) $session_metrics->avg_duration_seconds,
            'prev_avg_session_duration'=> (int) $prev_session_metrics->avg_duration_seconds,
            'session_depth'            => $session_depth,
            'session_duration_bands'   => $session_duration,
            'entry_bounce_rows'        => $entry_bounce_rows,
            'loyalty_segments'         => $loyalty_segments,
            'session_conversion'       => $session_conversion,
            'active_session_count'     => $active_session_count,
            'direct_views'             => (int) $totals->direct_views,
            'prev_direct_views'        => (int) $prev_totals->direct_views,
            'prev_views_map'           => $prev_views_map,
            'avg_duration_map'         => $avg_duration_map,
            'unique_visitors_map'      => $unique_visitors_map,
            'line_config'            => $line_config,
            'hourly_config'          => $hourly_config,
            'dow_dist_chart'         => $dow_dist_chart,

            'hourly_is_empty'        => empty( $hourly ),
            'ajax_url_json'          => $ajax_url_json,
            'ann_nonce_json'         => $ann_nonce_json,
            'can_manage'             => $can_manage,
            'annotations'            => $processed_annotations,
            'first_group'            => $first_group,
            'group_keys'             => $group_keys,
            'top_by_type'            => $top_by_type,
            'peak_hour'              => $peak_hour,
            'peak_count'             => $peak_count,
            'show_authors_panel'     => $show_authors_panel,
            'top_authors'            => $top_authors,
            'categories'             => $processed_categories,
            'tags'                   => $processed_tags,
            'cpt_panels'             => $processed_cpt_panels,
            'has_utm'                => ! empty( $processed_utm ),
            'utm_total_visits'       => $utm_total_visits,
            'utm_combinations'       => $processed_utm,
            'search_terms'           => $top_search_terms,
            'plays'                  => $processed_plays,
            'downloads'              => $processed_downloads,
            // The play/download data is collected by the core events tracker, so the
            // panels show regardless; only the "see the full Media report" links are
            // hidden when the optional Media Report module is switched off.
            'show_media_report'      => GreenOrbStatistics_Module_Loader::is_enabled( 'GreenOrbStatistics_Media_Report_Module' ),
            'outbound_hosts'         => $processed_outbound,
            'affiliates'             => $processed_affiliates,
            'clicks'                 => $top_clicks,
            'clicks_enabled'         => $clicks_enabled,
            'scroll_any'             => $scroll_any,
            'scroll_dist'            => $scroll_dist,
            'scroll_base'            => $scroll_base,
            'layout_order'           => $user_layout['order'],
            'layout_hidden'          => $user_layout['hidden'],
            'layout_registry'        => self::get_panel_registry(),
            'layout_widths'          => $user_layout['widths'],
            'layout_visible_rows'    => $user_layout['visible_rows'],
        ) );
    }


    // ── Per-post detail page ─────────────────────────────────────────────────

    /**
     * Render a top-10 table for a content group (Posts, Pages, Products, Categories, etc.).
     */
    /**
     * Format seconds as plain text (no HTML) — safe to wrap with esc_html().
     * e.g. 0 → '—', 45 → '45s', 90 → '1m 30s', 3600 → '60m'
     */
    public static function format_duration_plain( int $seconds ): string {
        if ( $seconds <= 0 ) return '—';
        if ( $seconds < 60 ) return $seconds . 's';
        $mins = (int) floor( $seconds / 60 );
        $secs = $seconds % 60;
        return $mins . 'm' . ( $secs > 0 ? ' ' . $secs . 's' : '' );
    }

    /**
     * @param array $prev_views_map   Optional map of "post_id|page_type" => prev_period_views for trend arrows.
     * @param array $avg_duration_map Optional map of "post_id|page_type" => avg_duration_seconds.
     */
    public static function render_top_table(
        array $items,
        string $from,
        string $to,
        string $group_label,
        array $crumb_trail = [],
        array $prev_views_map = [],
        array $avg_duration_map = [],
        string $range = 'custom',
        array $unique_visitors_map = []
    ): void {
        // Determine a sensible column header for the "title" column
        $col_label = $group_label;
        // Strip trailing 's' for singular if it looks like a plural
        if ( substr( $col_label, -1 ) === 's' && strlen( $col_label ) > 3 ) {
            $col_label = substr( $col_label, 0, -1 );
        }
        $has_trends    = ! empty( $prev_views_map );
        $has_duration  = ! empty( $avg_duration_map );
        $has_visitors  = ! empty( $unique_visitors_map );

        ?>
        <table class="widefat striped greenorb-table">
            <thead><tr>
                <th class="greenorb-col-36">#</th>
                <th><?php echo esc_html( $col_label ); ?></th>
                <th class="greenorb-th-center greenorb-col-80">Views</th>
                <?php if ( $has_visitors ) : ?>
                <th class="greenorb-th-center greenorb-col-80">Visitors</th>
                <?php endif; ?>
                <?php if ( $has_trends ) : ?>
                <th class="greenorb-col-70">Trend</th>
                <?php endif; ?>
                <?php if ( $has_duration ) : ?>
                <th class="greenorb-th-center greenorb-col-80">Avg. time</th>
                <?php endif; ?>
                <th class="greenorb-col-70">Details</th>
            </tr></thead>
            <tbody>
            <?php foreach ( $items as $i => $row ) :
                $pt = isset( $row->page_type ) ? $row->page_type : 'single';
                if ( $pt === 'single' && $row->post_id > 0 ) {
                    $post = get_post( (int) $row->post_id );
                    if ( ! $post ) continue;
                    $title      = $post->post_title;
                    $front_url  = get_permalink( $post );
                    $detail_url = GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array( 'page' => 'greenorb-post-detail', 'post_id' => $row->post_id, 'range' => $range, 'from' => $from, 'to' => $to ), admin_url( 'admin.php' ) ), $crumb_trail );
                } else {
                    $title      = GreenOrbStatistics_PageType::get_label( $pt );
                    $front_url  = GreenOrbStatistics_PageType::get_archive_url( $pt );
                    $detail_url = GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array( 'page' => 'greenorb-post-detail', 'page_type' => $pt, 'range' => $range, 'from' => $from, 'to' => $to ), admin_url( 'admin.php' ) ), $crumb_trail );
                }
                $post_key    = $row->post_id . '|' . $pt;
                $prev_views  = $prev_views_map[ $post_key ] ?? null;
                $avg_dur_sec = $avg_duration_map[ $post_key ] ?? null;
                // Trend
                $trend_class = '';
                $trend_label = '';
                if ( $has_trends && $prev_views !== null ) {
                    if ( $prev_views > 0 ) {
                        $pct         = round( ( (int) $row->total_views - $prev_views ) / $prev_views * 100 );
                        $trend_class = $pct >= 0 ? 'greenorb-trend--positive' : 'greenorb-trend--negative';
                        $trend_label = ( $pct >= 0 ? '↑' : '↓' ) . abs( $pct ) . '%';
                    } else {
                        $trend_class = 'greenorb-trend--positive';
                        $trend_label = 'New';
                    }
                }
            ?>
            <tr>
                <td><?php echo esc_html( $i + 1 ); ?></td>
                <td>
                    <?php if ( $front_url ) : ?>
                        <a class="greenorb-ext-link" href="<?php echo esc_url( $front_url ); ?>" target="_blank">
                            <?php echo esc_html( $title ); ?>
                        </a>
                    <?php else : ?>
                        <?php echo esc_html( $title ); ?>
                    <?php endif; ?>
                </td>
                <td class="greenorb-td-center"><?php echo number_format( (int) $row->total_views ); ?></td>
                <?php if ( $has_visitors ) : ?>
                <td class="greenorb-td-center"><?php echo number_format( $unique_visitors_map[ $post_key ] ?? 0 ); ?></td>
                <?php endif; ?>
                <?php if ( $has_trends ) : ?>
                <td class="greenorb-td-trend <?php echo esc_attr( $trend_class ); ?>"><?php echo esc_html( $trend_label ?: '—' ); ?></td>
                <?php endif; ?>
                <?php if ( $has_duration ) : ?>
                <td class="greenorb-td-center greenorb-td-muted"><?php echo esc_html( $avg_dur_sec !== null ? self::format_duration_plain( (int) $avg_dur_sec ) : '—' ); ?></td>
                <?php endif; ?>
                <td><a href="<?php echo esc_url( $detail_url ); ?>" class="button button-small">View</a></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php
        // ── "View all" footer link for groups that are pure singular WP post types ──
        $all_singular    = true;
        $detected_wp_type = null;
        foreach ( $items as $row ) {
            $pt = isset( $row->page_type ) ? $row->page_type : 'single';
            if ( $pt !== 'single' || empty( $row->post_id ) ) {
                $all_singular = false;
                break;
            }
            $wp_pt = get_post_type( (int) $row->post_id );
            if ( ! $wp_pt ) {
                $all_singular = false;
                break;
            }
            if ( $detected_wp_type === null ) {
                $detected_wp_type = $wp_pt;
            } elseif ( $wp_pt !== $detected_wp_type ) {
                $all_singular = false;
                break;
            }
        }
        if ( $all_singular && $detected_wp_type ) {
            $pt_obj_link  = get_post_type_object( $detected_wp_type );
            $type_plural  = $pt_obj_link ? strtolower( $pt_obj_link->labels->name ) : $detected_wp_type . 's';
            $all_url      = GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array(
                'page'      => 'greenorb-all-posts',
                'post_type' => $detected_wp_type,
                'range'     => $range,
                'from'      => $from,
                'to'        => $to,
            ), admin_url( 'admin.php' ) ), $crumb_trail );
            ?>
            <p class="greenorb-panel-btn-row">
                <a href="<?php echo esc_url( $all_url ); ?>" class="button button-secondary">View all <?php echo esc_html( $type_plural ); ?> →</a>
            </p>
            <?php
        }
    }


    // ── All posts by traffic (full paginated list) ───────────────────────────

    public static function render_all_posts(): void {
        GreenOrbStatistics_Chart_Helper::enqueue_chartjs();

        $wp_type     = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : 'post';
        $rp           = GreenOrbStatistics_View::get_range_from_request();

        $range        = $rp['range'];

        $custom_from  = $rp['from'];

        $custom_to    = $rp['to'];
        $paged       = isset( $_GET['paged'] )     ? max( 1, (int) $_GET['paged'] ) : 1;

        list( $from, $to, $range_label ) = self::resolve_range( $range, $custom_from, $custom_to );

        $pt_obj     = get_post_type_object( $wp_type );
        $type_label = $pt_obj ? $pt_obj->labels->name : ucfirst( $wp_type ) . 's';

        // Fetch all singular items, then filter by the requested WP post type
        $all_rows = GreenOrbStatistics_Database::get_top_posts( 9999, $from, $to, false );
        $filtered = array();
        foreach ( $all_rows as $row ) {
            $pt = isset( $row->page_type ) ? $row->page_type : 'single';
            if ( $pt !== 'single' || empty( $row->post_id ) ) continue;
            $post = get_post( (int) $row->post_id );
            if ( ! $post || $post->post_type !== $wp_type ) continue;
            $filtered[] = $row;
        }

        // ── Enrichment data — visitors, avg time, trend arrows ──────────────
        // Computed for the FULL filtered set (not just the current page) so the
        // sort below can order every row by any of these columns.
        $ap_avg_duration_map    = GreenOrbStatistics_Database::get_avg_duration_by_post_keys( $from, $to );
        $ap_unique_visitors_map = GreenOrbStatistics_Database::get_unique_visitors_by_post_keys( $from, $to );

        $ap_days_diff  = max( 1, (int) round( ( strtotime( $to ) - strtotime( $from ) ) / 86400 ) );
        $ap_prev_to    = gmdate( 'Y-m-d', strtotime( $from . ' -1 day' ) );
        $ap_prev_from  = gmdate( 'Y-m-d', strtotime( $ap_prev_to . ' -' . $ap_days_diff . ' days' ) );
        $ap_prev_all   = GreenOrbStatistics_Database::get_top_posts( 9999, $ap_prev_from, $ap_prev_to, false );
        $ap_prev_map   = array();
        foreach ( $ap_prev_all as $prow ) {
            $ap_prev_map[ $prow->post_id . '|single' ] = (int) $prow->total_views;
        }

        // ── Sorting ─────────────────────────────────────────────────────────
        // Sort the entire filtered set HERE, before slicing into pages, so the
        // chosen column orders all rows — not just the 50 on the current page.
        $allowed_orderby = array( 'title', 'views', 'visitors', 'trend', 'avg_time' );
        $orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'views';
        if ( ! in_array( $orderby, $allowed_orderby, true ) ) $orderby = 'views';
        $order = ( isset( $_GET['order'] ) && strtoupper( sanitize_text_field( wp_unslash( $_GET['order'] ) ) ) === 'ASC' ) ? 'ASC' : 'DESC';

        // Attach comparable sort values to every row (full set, not just a page).
        foreach ( $filtered as $f_row ) {
            $f_key                = $f_row->post_id . '|single';
            $f_row->sort_views    = (int) $f_row->total_views;
            $f_row->sort_visitors = (int) ( $ap_unique_visitors_map[ $f_key ] ?? 0 );
            $f_row->sort_avg      = isset( $ap_avg_duration_map[ $f_key ] ) ? (int) $ap_avg_duration_map[ $f_key ] : -1;
            $f_row->sort_title    = strtolower( html_entity_decode( get_the_title( (int) $f_row->post_id ) ) );
            $f_prev               = $ap_prev_map[ $f_key ] ?? null;
            if ( $f_prev === null ) {
                $f_row->sort_trend = -99999;   // no prior-period data — sorts last (DESC)
            } elseif ( $f_prev > 0 ) {
                $f_row->sort_trend = (int) round( ( $f_row->sort_views - $f_prev ) / $f_prev * 100 );
            } else {
                $f_row->sort_trend = 100000;   // brand-new this period — sorts first (DESC)
            }
        }

        $sort_props = array( 'views' => 'sort_views', 'visitors' => 'sort_visitors', 'trend' => 'sort_trend', 'avg_time' => 'sort_avg' );
        usort( $filtered, function ( $a, $b ) use ( $orderby, $order, $sort_props ) {
            if ( $orderby === 'title' ) {
                $cmp = strcmp( $a->sort_title, $b->sort_title );
            } else {
                $prop = $sort_props[ $orderby ];
                $cmp  = $a->$prop <=> $b->$prop;
            }
            if ( $cmp === 0 ) $cmp = (int) $a->post_id <=> (int) $b->post_id; // deterministic tiebreak
            return $order === 'ASC' ? $cmp : -$cmp;
        } );

        $per_page    = 50;
        $total       = count( $filtered );
        $total_pages = max( 1, (int) ceil( $total / $per_page ) );
        $paged       = min( $paged, $total_pages );
        $offset      = ( $paged - 1 ) * $per_page;
        $page_items  = array_slice( $filtered, $offset, $per_page );

        $back_url = add_query_arg( array(
            'page'  => 'greenorb-reports',
            'range' => $range,
            'from'  => $from,
            'to'    => $to,
        ), admin_url( 'admin.php' ) );

        // base_url carries the active sort so pagination and the date picker
        // preserve it; the column-header links override orderby/order per click.
        $base_url = add_query_arg( array(
            'page'      => 'greenorb-all-posts',
            'post_type' => $wp_type,
            'range'     => $range,
            'from'      => $from,
            'to'        => $to,
            'orderby'   => $orderby,
            'order'     => $order,
        ), admin_url( 'admin.php' ) );

        $ap_crumbs    = GreenOrbStatistics_Breadcrumbs::get_incoming();
        $ap_out_trail = GreenOrbStatistics_Breadcrumbs::append( $ap_crumbs, 'greenorb-all-posts', $type_label . ' by Traffic', $base_url );

        $items = array();
        foreach ( $page_items as $i => $row ) {
            $post = get_post( (int) $row->post_id );
            if ( ! $post ) continue;
            $post_key    = $row->post_id . '|single';
            $prev_views  = $ap_prev_map[ $post_key ] ?? null;
            if ( $prev_views !== null ) {
                if ( $prev_views > 0 ) {
                    $ap_trend_pct   = round( ( (int) $row->total_views - $prev_views ) / $prev_views * 100 );
                    $ap_trend_class = $ap_trend_pct >= 0 ? 'greenorb-trend--positive' : 'greenorb-trend--negative';
                    $ap_trend_label = ( $ap_trend_pct >= 0 ? '↑' : '↓' ) . abs( $ap_trend_pct ) . '%';
                } else {
                    $ap_trend_class = 'greenorb-trend--positive';
                    $ap_trend_label = 'New';
                }
            } else {
                $ap_trend_class = '';
                $ap_trend_label = '—';
            }
            $items[] = array(
                'rank'        => $offset + $i + 1,
                'title'       => $post->post_title,
                'front_url'   => get_permalink( $post ) ?: '',
                'detail_url'  => GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array( 'page' => 'greenorb-post-detail', 'post_id' => (int) $row->post_id, 'range' => $range, 'from' => $from, 'to' => $to ), admin_url( 'admin.php' ) ), $ap_out_trail ),
                'total_views' => (int) $row->total_views,
                'visitors'    => $ap_unique_visitors_map[ $post_key ] ?? 0,
                'trend_class' => $ap_trend_class,
                'trend_label' => $ap_trend_label,
                'trend_val'   => ( $prev_views !== null && $prev_views > 0 ) ? (int) $ap_trend_pct : null,
                'avg_duration'=> $ap_avg_duration_map[ $post_key ] ?? null,
            );
        }

        $total_period_views = array_sum( array_map( fn( $r ) => (int) $r->total_views, $filtered ) );
        $top_item_title     = ! empty( $items ) ? $items[0]['title'] : '—';
        $top_item_views     = ! empty( $items ) ? $items[0]['total_views'] : 0;

        // Chart data filtered to the post IDs in $filtered (matches the table exactly)
        $ap_chart_post_ids = array_map( fn( $r ) => (int) $r->post_id, $filtered );
        $ap_is_single_day  = ( $from === $to );
        if ( $ap_is_single_day ) {
            $ap_chart_rows    = GreenOrbStatistics_Database::get_hourly_chart_data_for_posts( $from, $ap_chart_post_ids );
            $ap_chart_config  = GreenOrbStatistics_Chart_Helper::line_chart_hourly( $ap_chart_rows );
            $ap_chart_heading = 'Views by Hour — ' . ( $from === current_time( 'Y-m-d' ) ? 'Today' : $from );
        } else {
            $ap_chart_rows    = GreenOrbStatistics_Database::get_daily_chart_data_for_posts( $from, $to, $ap_chart_post_ids );
            $ap_comp_rows     = GreenOrbStatistics_Database::get_daily_chart_data_for_posts( $ap_prev_from, $ap_prev_to, $ap_chart_post_ids );
            $ap_chart_config  = GreenOrbStatistics_Chart_Helper::line_chart_dual( $from, $to, $ap_chart_rows, $ap_comp_rows, $ap_prev_from, 'Prev. period', [] );
            $ap_chart_heading = 'Daily Views — ' . $range_label;
        }
        $ap_chart_empty = empty( $ap_chart_rows );

        $registry = array(
            'summary_strip' => array( 'label' => 'Summary',     'can_hide' => false, 'default_order' => 1 ),
            'traffic_chart' => array( 'label' => 'Traffic Chart', 'can_hide' => true,  'default_order' => 2 ),
            'posts_table'   => array( 'label' => 'Posts Table', 'can_hide' => false, 'default_order' => 3 ),
        );
        $user_layout = GreenOrbStatistics_Layout_Helper::get_user_layout( 'all_posts', $registry );
        GreenOrbStatistics_Layout_Helper::enqueue( 'all_posts' );

        GreenOrbStatistics_View::page( 'reports/all-posts', array(
            'breadcrumbs'      => $ap_crumbs,
            'breadcrumb_title' => $type_label . ' by Traffic',
            'type_label'    => $type_label,
            'singular_name' => $pt_obj ? $pt_obj->labels->singular_name : $wp_type,
            'range_label'   => $range_label,
            'range'         => $range,
            'from'          => $from,
            'to'            => $to,
            'back_url'      => $back_url,
            'base_url'      => $base_url,
            'total'         => $total,
            'total_pages'   => $total_pages,
            'paged'         => $paged,
            'offset'        => $offset,
            'per_page'      => $per_page,
            'orderby'       => $orderby,
            'order'         => $order,
            'items'         => $items,
            'total_period_views'  => $total_period_views,
            'top_item_title'      => $top_item_title,
            'top_item_views'      => $top_item_views,
            'chart_config'        => $ap_chart_config,
            'chart_heading'       => $ap_chart_heading,
            'chart_empty'         => $ap_chart_empty,
            'is_single_day'       => $ap_is_single_day,
            'layout_order'           => $user_layout['order'],
            'layout_hidden'          => $user_layout['hidden'],
            'layout_registry'        => $registry,
            'layout_widths'          => $user_layout['widths'],
            'layout_visible_rows'    => $user_layout['visible_rows'],
        ) );
    }


    // ── Content hub (landing page grouping all "what people read/click" reports) ──

    /**
     * The Content hub: a card landing page that surfaces every content report
     * (posts/pages/CPTs by traffic, taxonomies, authors, on-site search, and
     * outbound/affiliate clicks). Cards whose report has no data in the current
     * range are omitted, so a link never leads to an empty page.
     */
    public static function render_content_hub(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) {
            wp_die( esc_html__( 'You do not have permission to view this page.', 'greenorb-statistics' ) );
        }

        $rp    = GreenOrbStatistics_View::get_range_from_request();
        $range = $rp['range'];
        list( $from, $to, $range_label ) = self::resolve_range( $range, $rp['from'], $rp['to'] );

        $crumbs   = GreenOrbStatistics_Breadcrumbs::get_incoming();
        $base_url = admin_url( 'admin.php?page=greenorb-content' );
        // Trail stamped onto each card link so the sub-report breadcrumbs read
        // Overview › Content › <report> and can step back here with the same range.
        $child_trail = GreenOrbStatistics_Breadcrumbs::append(
            $crumbs,
            'greenorb-content',
            'Content',
            admin_url( 'admin.php?page=greenorb-content&range=' . urlencode( $range ) . '&from=' . $from . '&to=' . $to )
        );
        $range_args = array( 'range' => $range, 'from' => $from, 'to' => $to );

        $link = static function ( array $args ) use ( $range_args, $child_trail ) {
            return GreenOrbStatistics_Breadcrumbs::stamp(
                add_query_arg( $args + $range_args, admin_url( 'admin.php' ) ),
                $child_trail
            );
        };

        $has_events = class_exists( 'GreenOrbStatistics_Events' );
        $groups     = array();

        // ── By content type: posts, pages and any other public post type ──────
        $type_cards   = array();
        $all_singular = GreenOrbStatistics_Database::get_top_posts( 9999, $from, $to, false );
        $by_type      = array();
        foreach ( $all_singular as $row ) {
            $pt = isset( $row->page_type ) ? $row->page_type : 'single';
            if ( $pt !== 'single' || empty( $row->post_id ) ) {
                continue;
            }
            $wp_pt = get_post_type( (int) $row->post_id );
            if ( ! $wp_pt ) {
                continue;
            }
            if ( ! isset( $by_type[ $wp_pt ] ) ) {
                $by_type[ $wp_pt ] = array( 'count' => 0, 'views' => 0 );
            }
            $by_type[ $wp_pt ]['count']++;
            $by_type[ $wp_pt ]['views'] += (int) $row->total_views;
        }
        // Order: Posts, Pages, then remaining types by view volume desc.
        uksort( $by_type, static function ( $a, $b ) use ( $by_type ) {
            $rank = array( 'post' => 0, 'page' => 1 );
            $ra   = $rank[ $a ] ?? 2;
            $rb   = $rank[ $b ] ?? 2;
            if ( $ra !== $rb ) {
                return $ra <=> $rb;
            }
            return $by_type[ $b ]['views'] <=> $by_type[ $a ]['views'];
        } );
        $type_icons = array( 'post' => '📝', 'page' => '📄', 'product' => '🛍' );
        foreach ( $by_type as $wp_pt => $agg ) {
            $pt_obj = get_post_type_object( $wp_pt );
            $plural = $pt_obj ? $pt_obj->labels->name : ucfirst( $wp_pt );
            $type_cards[] = array(
                'label'     => ( $type_icons[ $wp_pt ] ?? '📄' ) . ' All ' . $plural . ' by Traffic',
                'display'   => number_format( $agg['count'] ),
                'sub_label' => strtolower( $plural ) . ' · ' . number_format( $agg['views'] ) . ' views',
                'link'      => $link( array( 'page' => 'greenorb-all-posts', 'post_type' => $wp_pt ) ),
            );
        }
        if ( $type_cards ) {
            $groups[] = array( 'label' => 'By content type', 'cards' => $type_cards );
        }

        // ── Taxonomies & authors ──────────────────────────────────────────────
        $tax_cards = array();
        $cats = GreenOrbStatistics_Database::get_views_by_taxonomy( 'category', $from, $to, 999 );
        if ( ! empty( $cats ) ) {
            $tax_cards[] = array(
                'label'     => '🗂 Categories',
                'display'   => number_format( count( $cats ) ),
                'sub_label' => 'categories · ' . number_format( array_sum( array_map( static fn( $r ) => (int) $r->total_views, $cats ) ) ) . ' views',
                'link'      => $link( array( 'page' => 'greenorb-categories' ) ),
            );
        }
        $tags = GreenOrbStatistics_Database::get_views_by_taxonomy( 'post_tag', $from, $to, 999 );
        if ( ! empty( $tags ) ) {
            $tax_cards[] = array(
                'label'     => '🏷 Tags',
                'display'   => number_format( count( $tags ) ),
                'sub_label' => 'tags · ' . number_format( array_sum( array_map( static fn( $r ) => (int) $r->total_views, $tags ) ) ) . ' views',
                'link'      => $link( array( 'page' => 'greenorb-tags' ) ),
            );
        }
        $authors = GreenOrbStatistics_Database::get_views_by_author( $from, $to, 999 );
        if ( ! empty( $authors ) ) {
            $tax_cards[] = array(
                'label'     => '✍ Authors',
                'display'   => number_format( count( $authors ) ),
                'sub_label' => 'authors · ' . number_format( array_sum( array_map( static fn( $r ) => (int) $r->total_views, $authors ) ) ) . ' views',
                'link'      => $link( array( 'page' => 'greenorb-authors' ) ),
            );
        }
        if ( $tax_cards ) {
            $groups[] = array( 'label' => 'Taxonomies & authors', 'cards' => $tax_cards );
        }

        // ── On-site search & outbound / affiliate clicks ──────────────────────
        $click_cards = array();
        $search = GreenOrbStatistics_Database::get_top_search_terms( $from, $to, 999 );
        if ( ! empty( $search ) ) {
            $click_cards[] = array(
                'label'     => '🔍 Search Terms',
                'display'   => number_format( count( $search ) ),
                'sub_label' => 'terms · ' . number_format( array_sum( array_map( static fn( $r ) => (int) $r->views, $search ) ) ) . ' searches',
                'link'      => $link( array( 'page' => 'greenorb-search-terms' ) ),
            );
        }
        $outbound = GreenOrbStatistics_Database::get_top_outbound_hosts( $from, $to, 999 );
        if ( ! empty( $outbound ) ) {
            $click_cards[] = array(
                'label'     => '🔗 Outbound Links',
                'display'   => number_format( count( $outbound ) ),
                'sub_label' => 'destinations · ' . number_format( array_sum( array_map( static fn( $r ) => (int) $r->count, $outbound ) ) ) . ' clicks',
                'link'      => $link( array( 'page' => 'greenorb-outbound' ) ),
            );
        }
        $affiliates = $has_events
            ? GreenOrbStatistics_Events::get_top_targets( GreenOrbStatistics_Events::TYPE_AFFILIATE, $from, $to, 999 )
            : array();
        if ( ! empty( $affiliates ) ) {
            $click_cards[] = array(
                'label'     => '💰 Affiliate Links',
                'display'   => number_format( count( $affiliates ) ),
                'sub_label' => 'links · ' . number_format( array_sum( array_map( static fn( $r ) => (int) $r->count, $affiliates ) ) ) . ' clicks',
                'link'      => $link( array( 'page' => 'greenorb-affiliates' ) ),
            );
        }
        if ( $click_cards ) {
            $groups[] = array( 'label' => 'Search & outbound clicks', 'cards' => $click_cards );
        }

        GreenOrbStatistics_View::page( 'reports/content-hub', array(
            'breadcrumbs' => $crumbs,
            'range'       => $range,
            'from'        => $from,
            'to'          => $to,
            'range_label' => $range_label,
            'base_url'    => $base_url,
            'groups'      => $groups,
        ) );
    }


    // ── Per-post detail page ─────────────────────────────────────────────────

    public static function render_post_detail(): void {
        GreenOrbStatistics_Chart_Helper::enqueue_chartjs();

        $post_id   = isset( $_GET['post_id'] )   ? absint( $_GET['post_id'] ) : 0;
        $page_type = isset( $_GET['page_type'] ) ? sanitize_text_field( wp_unslash( $_GET['page_type'] ) ) : 'single';

        // ── Date range ────────────────────────────────────────────────────────
        $rp           = GreenOrbStatistics_View::get_range_from_request();

        $range        = $rp['range'];

        $custom_from  = $rp['from'];

        $custom_to    = $rp['to'];
        list( $from, $to, $range_label ) = self::resolve_range( $range, $custom_from, $custom_to );

        // A single-day selection (today OR any custom single date) gets an hourly chart.
        $is_single_day = ( $from === $to );

        // Embedded visits log — pagination
        $vl_per_page = 25;
        $vl_paged    = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
        $vl_offset   = ( $vl_paged - 1 ) * $vl_per_page;

        // Embedded visits log — sorting (applied in SQL, spans every page)
        $vl_allowed_orderby = array( 'visited_at', 'visitor_hash', 'duration_seconds', 'device_type', 'browser', 'country_code', 'referrer_host' );
        $vl_orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'visited_at';
        if ( ! in_array( $vl_orderby, $vl_allowed_orderby, true ) ) $vl_orderby = 'visited_at';
        $vl_order = ( isset( $_GET['order'] ) && strtoupper( sanitize_text_field( wp_unslash( $_GET['order'] ) ) ) === 'ASC' ) ? 'ASC' : 'DESC';

        if ( $page_type === 'single' ) {
            if ( ! $post_id ) {
                echo '<div class="wrap"><p>Invalid post ID.</p></div>';
                return;
            }
            $post = get_post( $post_id );
            if ( ! $post ) {
                echo '<div class="wrap"><p>Post not found.</p></div>';
                return;
            }
            $detail_title = $post->post_title;
            $front_url    = get_permalink( $post );
            $edit_url     = get_edit_post_link( $post->ID );
        } else {
            $detail_title = GreenOrbStatistics_PageType::get_label( $page_type );
            $front_url    = GreenOrbStatistics_PageType::get_archive_url( $page_type );
            $edit_url     = null;
        }

        // ── Data queries ──────────────────────────────────────────────────────
        if ( $page_type !== 'single' ) {
            $all_views   = GreenOrbStatistics_Database::get_total_views_for_archive( $page_type );
            $range_views = GreenOrbStatistics_Database::get_views_for_range_archive( $page_type, $from, $to );
            if ( $is_single_day ) {
                $hourly_rows = GreenOrbStatistics_Database::get_archive_hourly_chart( $page_type, $from );
                $chart_rows  = array(); // not used in hourly mode
            } else {
                $chart_rows  = GreenOrbStatistics_Database::get_archive_daily_chart( $page_type, $from, $to );
                $hourly_rows = array();
            }
        } else {
            $all_views   = GreenOrbStatistics_Database::get_total_views( $post_id );
            $range_views = GreenOrbStatistics_Database::get_views_for_range( $post_id, $from, $to );
            if ( $is_single_day ) {
                $hourly_rows = GreenOrbStatistics_Database::get_post_hourly_chart( $post_id, $from );
                $chart_rows  = array();
            } else {
                $chart_rows  = GreenOrbStatistics_Database::get_post_daily_chart( $post_id, $from, $to );
                $hourly_rows = array();
            }
        }

        $post_ann = class_exists( 'GreenOrbStatistics_Annotations' ) ? GreenOrbStatistics_Annotations::get_for_range( $from, $to ) : array();

        // Previous period for comparison overlay
        $pd_days_diff = max( 1, (int) round( ( strtotime( $to ) - strtotime( $from ) ) / 86400 ) );
        $pd_prev_to   = gmdate( 'Y-m-d', strtotime( $from . ' -1 day' ) );
        $pd_prev_from = gmdate( 'Y-m-d', strtotime( $pd_prev_to . ' -' . $pd_days_diff . ' days' ) );

        // Embedded visits log data — single posts filter by post_id; archives filter by page_type.
        if ( $post_id > 0 ) {
            $vl_total  = GreenOrbStatistics_Database::count_individual_visits( $from, $to, $post_id );
            $vl_visits = GreenOrbStatistics_Database::get_individual_visits( $from, $to, $post_id, $vl_per_page, $vl_offset, $vl_orderby, $vl_order );
        } elseif ( $page_type !== 'single' ) {
            $vl_total  = GreenOrbStatistics_Database::count_individual_visits( $from, $to, 0, '', '', '', '', '', '', $page_type );
            $vl_visits = GreenOrbStatistics_Database::get_individual_visits( $from, $to, 0, $vl_per_page, $vl_offset, $vl_orderby, $vl_order, '', '', '', '', '', '', $page_type );
        } else {
            $vl_total  = 0;
            $vl_visits = array();
        }
        $vl_pages = max( 1, (int) ceil( $vl_total / $vl_per_page ) );

        // Build chart config: hourly line chart for single-day, daily dual line chart otherwise.
        if ( $is_single_day ) {
            $chart_config = GreenOrbStatistics_Chart_Helper::line_chart_hourly( $hourly_rows );
        } else {
            if ( $page_type !== 'single' ) {
                $pd_comp_rows = GreenOrbStatistics_Database::get_archive_daily_chart( $page_type, $pd_prev_from, $pd_prev_to );
            } else {
                $pd_comp_rows = GreenOrbStatistics_Database::get_post_daily_chart( $post_id, $pd_prev_from, $pd_prev_to );
            }
            $chart_config = GreenOrbStatistics_Chart_Helper::line_chart_dual( $from, $to, $chart_rows, $pd_comp_rows, $pd_prev_from, 'Prev. period', $post_ann );
        }

        // Per-post/archive engagement data
        $has_events = class_exists( 'GreenOrbStatistics_Events' );
        if ( $has_events && $post_id > 0 ) {
            $post_scroll_dist = GreenOrbStatistics_Events::get_scroll_distribution( $post_id, $from, $to );
            $post_downloads   = GreenOrbStatistics_Events::get_top_targets_for_post( GreenOrbStatistics_Events::TYPE_DOWNLOAD, $post_id, $from, $to, 10 );
            $post_plays       = GreenOrbStatistics_Events::get_top_targets_for_post( GreenOrbStatistics_Events::TYPE_PLAY, $post_id, $from, $to, 10 );
        } elseif ( $has_events && $page_type !== 'single' ) {
            $post_scroll_dist = GreenOrbStatistics_Events::get_scroll_distribution_for_archive( $page_type, $from, $to );
            $post_downloads   = array();
            $post_plays       = array();
        } else {
            $post_scroll_dist = array( 25 => 0, 50 => 0, 75 => 0, 100 => 0 );
            $post_downloads   = array();
            $post_plays       = array();
        }
        $post_dl_count    = array_sum( array_column( $post_downloads, 'count' ) );
        $post_play_count  = array_sum( array_column( $post_plays,     'count' ) );

        // Base URL for the date picker — must carry post_id or page_type so range
        // buttons and custom form submissions return to the same post/page.
        if ( $page_type === 'single' ) {
            $base_url    = admin_url( 'admin.php?page=greenorb-post-detail&post_id=' . $post_id );
            $extra_param = array( 'post_id' => $post_id );
        } else {
            $base_url    = admin_url( 'admin.php?page=greenorb-post-detail&page_type=' . urlencode( $page_type ) );
            $extra_param = array( 'page_type' => $page_type );
        }

        $back_url        = admin_url( 'admin.php?page=greenorb-reports&range=' . urlencode( $range ) . '&from=' . $from . '&to=' . $to );
        $pd_crumbs       = GreenOrbStatistics_Breadcrumbs::get_incoming();
        // Store the post-detail URL WITH range params in the trail so that clicking
        // back from a deeper page returns to the same date period.
        $pd_crumb_url    = add_query_arg(
            array( 'range' => $range, 'from' => $from, 'to' => $to ),
            $base_url
        );
        $pd_out_trail    = GreenOrbStatistics_Breadcrumbs::append( $pd_crumbs, 'greenorb-post-detail', $detail_title, $pd_crumb_url );
        if ( $post_id > 0 ) {
            $visits_url = GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-visits&post_id=' . $post_id . '&range=' . urlencode( $range ) . '&from=' . $from . '&to=' . $to ), $pd_out_trail );
        } else {
            $visits_url = GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-visits&range=' . urlencode( $range ) . '&from=' . $from . '&to=' . $to ), $pd_out_trail );
        }

        // Chart panel heading
        if ( $is_single_day ) {
            $today = current_time( 'Y-m-d' );
            if ( $from === $today ) {
                $chart_heading = 'Views by Hour — Today';
            } else {
                $chart_heading = 'Views by Hour — ' . $from;
            }
        } else {
            $chart_heading = 'Daily Views — ' . $range_label;
        }
        $chart_is_empty = $is_single_day ? empty( $hourly_rows ) : empty( $chart_rows );

        // Pre-process plays
        $processed_plays = array();
        foreach ( $post_plays as $i => $row ) {
            $processed_plays[] = array(
                'rank'   => $i + 1,
                'name'   => self::play_label( $row->event_target ),
                'target' => $row->event_target,
                'count'  => (int) $row->count,
            );
        }

        // Pre-process downloads
        $processed_downloads = array();
        foreach ( $post_downloads as $i => $row ) {
            $pth  = wp_parse_url( $row->event_target, PHP_URL_PATH );
            $processed_downloads[] = array(
                'rank'   => $i + 1,
                'name'   => $pth ? basename( $pth ) : $row->event_target,
                'target' => $row->event_target,
                'count'  => (int) $row->count,
            );
        }

        // Pre-process embedded visits log rows
        $vl_base_url = add_query_arg(
            array_filter( array(
                'range'      => $range,
                'from'       => $from,
                'to'         => $to,
                'orderby'    => $vl_orderby,
                'order'      => $vl_order,
            ) ),
            $base_url
        );
        // Re-attach the breadcrumb trail so it survives pagination clicks. Must go
        // through stamp() (rawurlencode), not add_query_arg() — the latter does not
        // URL-encode and would leak the trail JSON's &/{}/" into the query string.
        $vl_base_url = GreenOrbStatistics_Breadcrumbs::stamp( $vl_base_url, GreenOrbStatistics_Breadcrumbs::get_incoming() );
        $vl_session_counts = array();
        foreach ( $vl_visits as $vl_v ) {
            $vl_sid = $vl_v->session_id ?? '';
            if ( $vl_sid !== '' ) {
                $vl_session_counts[ $vl_sid ] = ( $vl_session_counts[ $vl_sid ] ?? 0 ) + 1;
            }
        }
        $vl_multi_sessions = array_flip(
            array_keys( array_filter( $vl_session_counts, fn( $c ) => $c > 1 ) )
        );
        $vl_device_icons = array( 'mobile' => '📱', 'tablet' => '⬜', 'desktop' => '🖥️' );
        $vl_ref_icons    = array( 'search' => '🔍', 'social' => '📣', 'ai' => '🤖', 'other' => '🔗' );

        $processed_vl_visits = array();
        foreach ( $vl_visits as $vl_v ) {
            $vl_sid        = $vl_v->session_id ?? '';
            $vl_is_session = $vl_sid !== '' && isset( $vl_multi_sessions[ $vl_sid ] );
            if ( $vl_is_session ) {
                $vl_hue    = (int) round( hexdec( substr( $vl_sid, 0, 2 ) ) / 255 * 359 );
                $vl_color  = 'hsl(' . $vl_hue . ', 65%, 55%)';
                $session_border = 'border-left:3px solid ' . $vl_color . '; padding-left:9px;';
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

            if ( $vl_v->referrer_host ?? '' ) {
                $referrer_html = self::referrer_link( (string) $vl_v->referrer_host, ( $vl_ref_icons[ $vl_v->referrer_type ] ?? '🔗' ) . ' ' . esc_html( $vl_v->referrer_host ) );
            } else {
                $referrer_html = '<span class="greenorb-muted-em">direct</span>';
            }

            $processed_vl_visits[] = array(
                'visited_at_date' => greenorb_statistics_local_time( 'M j, Y', strtotime( $vl_v->visited_at ) ),
                'visited_at_time' => greenorb_statistics_local_time( 'H:i:s',  strtotime( $vl_v->visited_at ) ),
                'visitor_chip'    => self::visitor_chip_html(
                    $vl_v->visitor_hash ?? '',
                    (int) ( $vl_v->view_count ?? 0 ),
                    // Stamp the post-detail trail so the visitor page shows
                    // Overview › Reports › <post> › Visitor, not a bare crumb.
                    GreenOrbStatistics_Breadcrumbs::stamp(
                        admin_url( 'admin.php?page=greenorb-visitor-detail&hash=' . rawurlencode( $vl_v->visitor_hash ?? '' ) . '&back_range=' . rawurlencode( $range ) ),
                        $pd_out_trail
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

        GreenOrbStatistics_View::page( 'reports/post-detail', array(
            'breadcrumbs'      => $pd_crumbs,
            'breadcrumb_title' => $detail_title,
            'detail_title'    => $detail_title,
            'front_url'       => $front_url,
            'edit_url'        => $edit_url,
            'back_url'        => $back_url,
            'visits_url'      => $visits_url,
            'range'           => $range,
            'from'            => $from,
            'to'              => $to,
            'range_label'     => $range_label,
            'base_url'        => $base_url,
            'extra_param'     => $extra_param,
            'chart_heading'   => $chart_heading,
            'chart_config'    => $chart_config,
            'is_single_day'   => $is_single_day,
            'chart_is_empty'  => $chart_is_empty,
            'all_views'       => $all_views,
            'range_views'     => $range_views,
            'has_events'      => $post_dl_count > 0 || $post_play_count > 0,
            'post_dl_count'   => $post_dl_count,
            'post_play_count' => $post_play_count,
            'scroll_dist'     => $post_scroll_dist,
            'scroll_pd_base'  => max( 1, (int) ( $post_scroll_dist[25] ?? 0 ) ),
            'post_plays'      => $processed_plays,
            'post_downloads'  => $processed_downloads,
            'has_post_id'     => $post_id > 0 || $page_type !== 'single',
            'vl_visits'       => $processed_vl_visits,
            'vl_total'        => $vl_total,
            'vl_pages'        => $vl_pages,
            'vl_paged'        => $vl_paged,
            'vl_base_url'     => $vl_base_url,
            'vl_per_page'     => $vl_per_page,
            'vl_orderby'      => $vl_orderby,
            'vl_order'        => $vl_order,
        ) );
    }


}

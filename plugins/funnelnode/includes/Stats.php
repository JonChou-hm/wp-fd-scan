<?php

declare (strict_types = 1);
namespace FunnelNode;

defined( 'ABSPATH' ) || exit;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
final class Stats {
    private const WINDOW_DAYS = 30;

    private const DATA_TYPES = ['choice', 'input', 'form'];

    public function can_manage_funnels() : bool {
        return current_user_can( Plugin::capability() );
    }

    public function register() : void {
        add_action( 'rest_api_init', [$this, 'register_routes'] );
    }

    public function register_routes() : void {
        register_rest_route( Api::NAMESPACE, '/funnel/(?P<id>\\d+)/view', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'track_view'],
            'permission_callback' => '__return_true',
        ]] );
        register_rest_route( Api::NAMESPACE, '/funnels/(?P<id>\\d+)/stats', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'get_stats'],
            'permission_callback' => [$this, 'can_manage_funnels'],
        ]] );
    }

    public function track_view( WP_REST_Request $request ) : WP_REST_Response|WP_Error {
        $funnel_id = absint( $request['id'] );
        $post = get_post( $funnel_id );
        if ( !$post instanceof \WP_Post || FunnelCpt::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
            return new WP_Error('funnelnode_not_found', __( 'Funnel not found.', 'funnelnode' ), [
                'status' => 404,
            ]);
        }
        if ( $this->is_rate_limited() ) {
            return new WP_Error('funnelnode_rate_limited', __( 'Too many requests.', 'funnelnode' ), [
                'status' => 429,
            ]);
        }
        global $wpdb;
        $table = Migrations::table( Migrations::TABLE_VIEWS );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (funnel_id, day, views) VALUES (%d, %s, 1)\n             ON DUPLICATE KEY UPDATE views = views + 1", $funnel_id, gmdate( 'Y-m-d' ) ) );
        return new WP_REST_Response([
            'ok' => true,
        ], 200);
    }

    private function is_rate_limited() : bool {
        $ip = sanitize_text_field( wp_unslash( (string) ($_SERVER['REMOTE_ADDR'] ?? '') ) );
        $key = 'funnelnode_view_rl_' . md5( $ip );
        $n = (int) get_transient( $key );
        if ( $n >= 120 ) {
            return true;
        }
        set_transient( $key, $n + 1, MINUTE_IN_SECONDS );
        return false;
    }

    public function get_stats( WP_REST_Request $request ) : WP_REST_Response|WP_Error {
        $funnel_id = absint( $request['id'] );
        $post = get_post( $funnel_id );
        if ( !$post instanceof \WP_Post || FunnelCpt::POST_TYPE !== $post->post_type ) {
            return new WP_Error('funnelnode_not_found', __( 'Funnel not found.', 'funnelnode' ), [
                'status' => 404,
            ]);
        }
        global $wpdb;
        $submissions = Migrations::table( Migrations::TABLE_SUBMISSIONS );
        $views_table = Migrations::table( Migrations::TABLE_VIEWS );
        $param_from = (string) $request->get_param( 'from' );
        $param_to = (string) $request->get_param( 'to' );
        $re = '/^\\d{4}-\\d{2}-\\d{2}$/';
        $win_end = ( preg_match( $re, $param_to ) ? $param_to : gmdate( 'Y-m-d' ) );
        $win_start = ( preg_match( $re, $param_from ) ? $param_from : gmdate( 'Y-m-d', strtotime( $win_end . ' -' . (self::WINDOW_DAYS - 1) . ' days' ) ) );
        if ( $win_start > $win_end ) {
            [$win_start, $win_end] = [$win_end, $win_start];
        }
        $days = (int) ((strtotime( $win_end ) - strtotime( $win_start )) / DAY_IN_SECONDS) + 1;
        if ( $days > 731 ) {
            $days = 731;
            $win_start = gmdate( 'Y-m-d', strtotime( $win_end . ' -730 days' ) );
        }
        $prev_start = gmdate( 'Y-m-d', strtotime( $win_start . " -{$days} days" ) );
        $prev_end = gmdate( 'Y-m-d', strtotime( $win_start . ' -1 day' ) );
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $view_rows = ( $wpdb->get_results( $wpdb->prepare(
            "SELECT day, views FROM {$views_table} WHERE funnel_id = %d AND day >= %s AND day <= %s",
            $funnel_id,
            $prev_start,
            $win_end
        ), ARRAY_A ) ?: [] );
        $sub_rows = ( $wpdb->get_results( $wpdb->prepare(
            "SELECT id, step_data, completed, completion_time, created_at, current_step, last_seen_step\n             FROM {$submissions}\n             WHERE funnel_id = %d AND created_at >= %s AND created_at <= %s",
            $funnel_id,
            $prev_start . ' 00:00:00',
            $win_end . ' 23:59:59'
        ), ARRAY_A ) ?: [] );
        // phpcs:enable
        $views_by_day = [];
        foreach ( $view_rows as $r ) {
            $views_by_day[(string) $r['day']] = (int) $r['views'];
        }
        $series_days = [];
        for ($i = 0; $i < $days; $i++) {
            $series_days[] = gmdate( 'Y-m-d', strtotime( $win_start . " +{$i} days" ) );
        }
        $leads_by_day = array_fill_keys( $series_days, 0 );
        $completed_by_day = array_fill_keys( $series_days, 0 );
        $cur = [
            'views'     => 0,
            'leads'     => 0,
            'completed' => 0,
            'durations' => [],
        ];
        $prev = [
            'views'     => 0,
            'leads'     => 0,
            'completed' => 0,
            'durations' => [],
        ];
        foreach ( $views_by_day as $day => $n ) {
            if ( $day >= $win_start && $day <= $win_end ) {
                $cur['views'] += $n;
            } elseif ( $day >= $prev_start && $day <= $prev_end ) {
                $prev['views'] += $n;
            }
        }
        $window_rows = [];
        $buckets = [
            'cur'  => $cur,
            'prev' => $prev,
        ];
        foreach ( $sub_rows as $r ) {
            $day = substr( (string) $r['created_at'], 0, 10 );
            $bucket = ( $day >= $win_start && $day <= $win_end ? 'cur' : (( $day >= $prev_start && $day <= $prev_end ? 'prev' : null )) );
            if ( null === $bucket ) {
                continue;
            }
            $buckets[$bucket]['leads']++;
            if ( (int) $r['completed'] ) {
                $buckets[$bucket]['completed']++;
                if ( null !== $r['completion_time'] ) {
                    $buckets[$bucket]['durations'][] = (int) $r['completion_time'];
                }
            }
            if ( 'cur' === $bucket ) {
                $window_rows[] = $r;
                if ( isset( $leads_by_day[$day] ) ) {
                    $leads_by_day[$day]++;
                    if ( (int) $r['completed'] ) {
                        $completed_by_day[$day]++;
                    }
                }
            }
        }
        $cur = $buckets['cur'];
        $prev = $buckets['prev'];
        $rate = static fn( array $b ): float => ( $b['views'] > 0 ? round( $b['completed'] / $b['views'] * 100, 1 ) : 0.0 );
        $avg = static fn( array $b ): int => ( $b['durations'] ? (int) round( array_sum( $b['durations'] ) / count( $b['durations'] ) ) : 0 );
        $stats = [
            'window_days' => $days,
            'from'        => $win_start,
            'to'          => $win_end,
            'kpis'        => [
                'views'    => [
                    'value' => $cur['views'],
                    'prev'  => $prev['views'],
                ],
                'leads'    => [
                    'value' => $cur['leads'],
                    'prev'  => $prev['leads'],
                ],
                'rate'     => [
                    'value' => $rate( $cur ),
                    'prev'  => $rate( $prev ),
                ],
                'duration' => [
                    'value' => $avg( $cur ),
                    'prev'  => $avg( $prev ),
                ],
            ],
            'series'      => [
                'days'      => $series_days,
                'views'     => array_map( static fn( string $d ): int => $views_by_day[$d] ?? 0, $series_days ),
                'leads'     => array_values( $leads_by_day ),
                'completed' => array_values( $completed_by_day ),
            ],
        ];
        return new WP_REST_Response($stats, 200);
    }

}

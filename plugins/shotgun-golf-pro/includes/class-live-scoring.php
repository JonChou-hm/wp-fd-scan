<?php

/**
 * Live Hole-by-Hole Mobile Scoring & Clubhouse TV Leaderboard Engine
 *
 * Implements real-time digital scoring for tournament foursomes, offline localStorage
 * synchronization, USGA retrogression tie-breaking, TV broadcast leaderboards,
 * and automatic podium awards certification.
 *
 * @package Shotgun_Pro_Golf
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class WP_Charity_Golf_Live_Scoring {
    public static function init() : void {
        add_action( 'rest_api_init', [__CLASS__, 'register_rest_routes'] );
        add_filter( 'query_vars', [__CLASS__, 'register_query_vars'] );
        add_shortcode( 'shotgun_pro_live_leaderboard', [__CLASS__, 'render_leaderboard_shortcode'] );
        add_shortcode( 'golf_live_leaderboard', [__CLASS__, 'render_leaderboard_shortcode'] );
        // Auto-generate score token on registration save if missing
        add_action(
            'save_post_golf_registration',
            [__CLASS__, 'ensure_registration_score_token'],
            15,
            2
        );
    }

    /**
     * Register query variables for public scorecard and TV leaderboard routing
     */
    public static function register_query_vars( array $vars ) : array {
        $vars[] = 'sgp_scorecard';
        $vars[] = 'sgp_leaderboard';
        $vars[] = 'tv';
        return $vars;
    }

    /**
     * Register REST API routes under the 'golf/v1' namespace
     */
    public static function register_rest_routes() : void {
        // 1. Mobile Scorecard data (GET)
        register_rest_route( 'golf/v1', '/scorecard', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'handle_get_scorecard'],
            'permission_callback' => '__return_true',
            'args'                => [
                'token' => [
                    'required'          => true,
                    'type'              => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ] );
        // 2. Score entry & batch offline sync (POST)
        register_rest_route( 'golf/v1', '/score', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_post_score'],
            'permission_callback' => '__return_true',
        ] );
        // 3. Public Leaderboard endpoint with ETag / 304 caching (GET)
        register_rest_route( 'golf/v1', '/leaderboard', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'handle_get_leaderboard'],
            'permission_callback' => '__return_true',
            'args'                => [
                'event_id' => [
                    'required'          => true,
                    'type'              => 'integer',
                    'sanitize_callback' => 'absint',
                ],
            ],
        ] );
        // 4. Director controls: Open / Close / Certify scoring (POST)
        register_rest_route( 'golf/v1', '/scoring-status', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_post_scoring_status'],
            'permission_callback' => [__CLASS__, 'check_director_permissions'],
        ] );
        // 5. Director score override / correction (POST)
        register_rest_route( 'golf/v1', '/score-override', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_post_score_override'],
            'permission_callback' => [__CLASS__, 'check_director_permissions'],
        ] );
    }

    /* ------------------------------------------------------------------------
     * Token Handling & Registration Resolvers
     * ------------------------------------------------------------------------ */
    /**
     * Get or generate a dedicated scoring-only token for a registration
     */
    public static function get_score_token( int $reg_id, bool $create_if_missing = true ) : string {
        $token = get_post_meta( $reg_id, '_golf_score_token', true );
        if ( empty( $token ) && $create_if_missing ) {
            try {
                $token = bin2hex( random_bytes( 16 ) );
            } catch ( \Exception $e ) {
                $token = wp_generate_password( 32, false, false );
            }
            update_post_meta( $reg_id, '_golf_score_token', $token );
        }
        return ( $token ?: '' );
    }

    /**
     * Hook callback on registration save
     */
    public static function ensure_registration_score_token( int $post_id, WP_Post $post ) : void {
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }
        if ( $post->post_type !== 'golf_registration' ) {
            return;
        }
        self::get_score_token( $post_id, true );
    }

    /**
     * Find a golf_registration post by its unique scoring token
     */
    public static function get_registration_by_score_token( string $token ) : ?WP_Post {
        $token = sanitize_text_field( trim( $token ) );
        if ( empty( $token ) || strlen( $token ) < 16 ) {
            return null;
        }
        $query = new WP_Query([
            'post_type'      => 'golf_registration',
            'post_status'    => 'publish',
            'posts_per_page' => 1,
            'meta_query'     => [[
                'key'     => '_golf_score_token',
                'value'   => $token,
                'compare' => '=',
            ]],
        ]);
        if ( $query->have_posts() ) {
            return $query->posts[0];
        }
        return null;
    }

    /**
     * Build the public Mobile Scorecard URL
     */
    public static function get_scorecard_url( int $reg_id ) : string {
        $token = self::get_score_token( $reg_id );
        if ( empty( $token ) ) {
            return '';
        }
        return add_query_arg( [
            'sgp_scorecard' => '1',
            'token'         => $token,
        ], home_url( '/' ) );
    }

    /**
     * Build the Clubhouse TV Leaderboard URL
     */
    public static function get_leaderboard_tv_url( int $event_id ) : string {
        return add_query_arg( [
            'sgp_leaderboard' => $event_id,
            'tv'              => '1',
        ], home_url( '/' ) );
    }

    /* ------------------------------------------------------------------------
     * Course Holes & Event Scoring Status
     * ------------------------------------------------------------------------ */
    /**
     * Generate standard 18-hole course defaults (Par 72)
     */
    public static function get_default_course_holes() : array {
        // Realistic distribution: Four Par 3s, ten Par 4s, four Par 5s = Par 72
        $pars = [
            4,
            4,
            3,
            5,
            4,
            4,
            3,
            4,
            5,
            4,
            4,
            3,
            5,
            4,
            4,
            4,
            3,
            5
        ];
        $yards = [
            390,
            410,
            165,
            520,
            380,
            420,
            175,
            405,
            535,
            415,
            375,
            180,
            510,
            395,
            430,
            400,
            160,
            545
        ];
        $holes = [];
        for ($i = 1; $i <= 18; $i++) {
            $holes[] = [
                'hole'  => $i,
                'par'   => $pars[$i - 1],
                'hcp'   => $i,
                'yards' => $yards[$i - 1],
            ];
        }
        return $holes;
    }

    /**
     * Retrieve 18-hole course specs for an event
     */
    public static function get_course_holes( int $event_id ) : array {
        $raw = get_post_meta( $event_id, '_golf_course_holes', true );
        if ( is_array( $raw ) && count( $raw ) === 18 ) {
            $cleaned = [];
            foreach ( $raw as $idx => $h ) {
                $num = $idx + 1;
                $cleaned[] = [
                    'hole'  => $num,
                    'par'   => max( 3, min( 6, (int) ($h['par'] ?? 4) ) ),
                    'hcp'   => max( 1, min( 18, (int) ($h['hcp'] ?? $num) ) ),
                    'yards' => max( 50, min( 750, (int) ($h['yards'] ?? 380) ) ),
                ];
            }
            return $cleaned;
        }
        return self::get_default_course_holes();
    }

    /**
     * Calculate total course par
     */
    public static function get_course_total_par( int $event_id ) : int {
        $holes = self::get_course_holes( $event_id );
        $total = 0;
        foreach ( $holes as $h ) {
            $total += (int) $h['par'];
        }
        return ( $total ?: 72 );
    }

    /**
     * Format a score relative to par as human-readable string ('-3', 'E', '+2', '-')
     */
    public static function format_score_to_par( int $to_par, int $thru = 1 ) : string {
        if ( $thru === 0 ) {
            return '-';
        }
        if ( $to_par < 0 ) {
            return (string) $to_par;
        }
        if ( $to_par === 0 ) {
            return 'E';
        }
        return '+' . $to_par;
    }

    /**
     * Get live scoring status ('closed', 'live', 'certified')
     */
    public static function get_scoring_status( int $event_id ) : string {
        $status = get_post_meta( $event_id, '_golf_scoring_status', true );
        return ( in_array( $status, ['closed', 'live', 'certified'], true ) ? $status : 'closed' );
    }

    /**
     * Update live scoring status
     */
    public static function set_scoring_status( int $event_id, string $status, int $user_id = 0 ) : bool {
        if ( !in_array( $status, ['closed', 'live', 'certified'], true ) ) {
            return false;
        }
        update_post_meta( $event_id, '_golf_scoring_status', $status );
        if ( $status === 'certified' ) {
            update_post_meta( $event_id, '_golf_scoring_certified_at', current_time( 'timestamp' ) );
            update_post_meta( $event_id, '_golf_scoring_certified_by', ( $user_id ?: get_current_user_id() ) );
            self::certify_and_populate_podium( $event_id );
        }
        self::clear_leaderboard_cache( $event_id );
        return true;
    }

    /* ------------------------------------------------------------------------
     * Hole Scores Persistence & Totals Recalculation
     * ------------------------------------------------------------------------ */
    /**
     * Upsert hole scores for a registration with conflict resolution and totals recalculation
     *
     * @param int    $reg_id         Registration Post ID
     * @param array  $incoming_holes Array of hole updates [{hole, gross, putts, timestamp, device_id}]
     * @param string $default_dev    Device identifier
     * @return array Updated scoring summary
     */
    public static function save_hole_scores( int $reg_id, array $incoming_holes, string $default_dev = '' ) : array {
        $event_id = (int) get_post_meta( $reg_id, '_golf_event_id', true );
        $course_holes = self::get_course_holes( $event_id );
        $par_map = [];
        foreach ( $course_holes as $h ) {
            $par_map[(int) $h['hole']] = (int) $h['par'];
        }
        $existing = get_post_meta( $reg_id, '_golf_hole_scores', true );
        if ( !is_array( $existing ) ) {
            $existing = [];
        }
        $now = current_time( 'timestamp' );
        foreach ( $incoming_holes as $key => $item ) {
            if ( !is_array( $item ) ) {
                continue;
            }
            $h_num = ( isset( $item['hole'] ) ? (int) $item['hole'] : (( is_numeric( $key ) ? (int) $key : 0 )) );
            if ( $h_num < 1 || $h_num > 18 ) {
                continue;
            }
            $gross = ( isset( $item['gross'] ) ? (int) $item['gross'] : (( isset( $item['g'] ) ? (int) $item['g'] : 0 )) );
            $putts = ( isset( $item['putts'] ) ? max( 0, min( 9, (int) $item['putts'] ) ) : (( isset( $item['p'] ) ? max( 0, min( 9, (int) $item['p'] ) ) : 0 )) );
            $ts = ( !empty( $item['timestamp'] ) ? (int) $item['timestamp'] : (( !empty( $item['ts'] ) ? (int) $item['ts'] : $now )) );
            $dev = ( !empty( $item['device_id'] ) ? sanitize_text_field( $item['device_id'] ) : (( !empty( $item['dev'] ) ? sanitize_text_field( $item['dev'] ) : $default_dev )) );
            // Clamping gross score: 0 means cleared/unplayed; 1-15 is valid hole score
            if ( $gross < 0 || $gross > 15 ) {
                continue;
            }
            // Conflict resolution: only overwrite hole if incoming timestamp is >= existing timestamp
            if ( isset( $existing[$h_num] ) && is_array( $existing[$h_num] ) ) {
                $cur_ts = (int) ($existing[$h_num]['ts'] ?? 0);
                if ( $ts < $cur_ts ) {
                    continue;
                    // Skip stale update from an offline device
                }
            }
            if ( $gross === 0 ) {
                unset($existing[$h_num]);
            } else {
                $existing[$h_num] = [
                    'g'   => $gross,
                    'p'   => $putts,
                    'ts'  => $ts,
                    'dev' => $dev,
                ];
            }
        }
        // Recalculate totals
        $thru = 0;
        $total_gross = 0;
        $total_putts = 0;
        $to_par = 0;
        for ($h = 1; $h <= 18; $h++) {
            if ( isset( $existing[$h] ) && !empty( $existing[$h]['g'] ) ) {
                $g = (int) $existing[$h]['g'];
                $p = (int) ($existing[$h]['p'] ?? 0);
                $par = $par_map[$h] ?? 4;
                $thru++;
                $total_gross += $g;
                $total_putts += $p;
                $to_par += $g - $par;
            }
        }
        // Persist metadata
        update_post_meta( $reg_id, '_golf_hole_scores', $existing );
        update_post_meta( $reg_id, '_golf_score_total', $total_gross );
        update_post_meta( $reg_id, '_golf_score_thru', $thru );
        update_post_meta( $reg_id, '_golf_score_to_par', $to_par );
        update_post_meta( $reg_id, '_golf_total_putts', $total_putts );
        // Bust cache
        if ( $event_id ) {
            self::clear_leaderboard_cache( $event_id );
        }
        return [
            'registration_id' => $reg_id,
            'thru'            => $thru,
            'total'           => $total_gross,
            'to_par'          => $to_par,
            'putts'           => $total_putts,
            'hole_scores'     => $existing,
        ];
    }

    /* ------------------------------------------------------------------------
     * Leaderboard Engine & USGA Retrogression Tie-Breaking
     * ------------------------------------------------------------------------ */
    /**
     * Compute and cache the live tournament leaderboard
     */
    public static function get_leaderboard( int $event_id, bool $bust_cache = false ) : array {
        $cache_key = "sgp_leaderboard_{$event_id}";
        if ( !$bust_cache ) {
            $cached = get_transient( $cache_key );
            if ( is_array( $cached ) ) {
                return $cached;
            }
        }
        $event = get_post( $event_id );
        if ( !$event || $event->post_type !== 'golf_event' ) {
            return [
                'event_id'    => $event_id,
                'status'      => 'closed',
                'teams'       => [],
                'total_teams' => 0,
            ];
        }
        $course_holes = self::get_course_holes( $event_id );
        $total_par = self::get_course_total_par( $event_id );
        $status = self::get_scoring_status( $event_id );
        // Fetch all active foursome registrations
        $registrations = get_posts( [
            'post_type'      => 'golf_registration',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'meta_query'     => [[
                'key'     => '_golf_event_id',
                'value'   => $event_id,
                'compare' => '=',
            ]],
        ] );
        $teams = [];
        foreach ( $registrations as $reg ) {
            // Ignore waitlist and refunded registrations
            $is_waitlist = get_post_meta( $reg->ID, '_golf_is_waitlist', true );
            $pay_status = get_post_meta( $reg->ID, '_golf_payment_status', true );
            if ( !empty( $is_waitlist ) || $pay_status === 'refunded' ) {
                continue;
            }
            $roster = get_post_meta( $reg->ID, '_golf_roster_data', true );
            $company = get_post_meta( $reg->ID, '_golf_purchaser_company', true );
            $contact = get_post_meta( $reg->ID, '_golf_purchaser_name', true );
            $start_h = get_post_meta( $reg->ID, '_golf_starting_hole', true );
            $scores = get_post_meta( $reg->ID, '_golf_hole_scores', true );
            $thru = (int) get_post_meta( $reg->ID, '_golf_score_thru', true );
            $total = (int) get_post_meta( $reg->ID, '_golf_score_total', true );
            $to_par = (int) get_post_meta( $reg->ID, '_golf_score_to_par', true );
            $putts = (int) get_post_meta( $reg->ID, '_golf_total_putts', true );
            if ( !is_array( $scores ) ) {
                $scores = [];
            }
            // Derive team display name
            $team_name = '';
            if ( !empty( $roster['team_name'] ) ) {
                $team_name = $roster['team_name'];
            } elseif ( !empty( $company ) ) {
                $team_name = $company;
            } elseif ( !empty( $contact ) ) {
                $team_name = $contact . "'s Foursome";
            } else {
                $team_name = $reg->post_title;
            }
            // Players array
            $players = [];
            if ( !empty( $roster['players'] ) && is_array( $roster['players'] ) ) {
                foreach ( $roster['players'] as $p ) {
                    if ( !empty( $p['name'] ) ) {
                        $players[] = sanitize_text_field( $p['name'] );
                    }
                }
            }
            // Retrogression metrics for tie-breaking
            // Back 9: holes 10..18
            // Last 6: holes 13..18
            // Last 3: holes 16..18
            // Hole 18: hole 18
            $back9 = 0;
            $last6 = 0;
            $last3 = 0;
            $h18 = 0;
            for ($h = 10; $h <= 18; $h++) {
                if ( isset( $scores[$h]['g'] ) ) {
                    $g = (int) $scores[$h]['g'];
                    $back9 += $g;
                    if ( $h >= 13 ) {
                        $last6 += $g;
                    }
                    if ( $h >= 16 ) {
                        $last3 += $g;
                    }
                    if ( $h === 18 ) {
                        $h18 = $g;
                    }
                }
            }
            $teams[] = [
                'registration_id' => $reg->ID,
                'team_name'       => $team_name,
                'players'         => $players,
                'starting_hole'   => ( $start_h ?: '1A' ),
                'thru'            => $thru,
                'total'           => $total,
                'to_par'          => $to_par,
                'putts'           => $putts,
                'back9'           => $back9,
                'last6'           => $last6,
                'last3'           => $last3,
                'h18'             => $h18,
                'scores'          => $scores,
            ];
        }
        // Sort teams using USGA scramble tie-breaking rules:
        // 1. Teams that have started (thru > 0) ahead of unstarted teams (thru == 0)
        // 2. Score to par ascending (lowest to par first: -12 beats -10 beats +2)
        // 3. When scores to par are tied, apply USGA retrogression:
        //    a. Lowest gross on Back 9 (holes 10-18)
        //    b. Lowest gross on Last 6 (holes 13-18)
        //    c. Lowest gross on Last 3 (holes 16-18)
        //    d. Lowest gross on Hole 18
        //    e. Lowest total putts
        usort( $teams, function ( $a, $b ) use($status) {
            // Check if teams have started
            $a_started = $a['thru'] > 0;
            $b_started = $b['thru'] > 0;
            if ( $a_started !== $b_started ) {
                return ( $a_started ? -1 : 1 );
            }
            // If scoring certified, completed teams (thru 18) beat incomplete teams
            if ( $status === 'certified' ) {
                $a_done = $a['thru'] >= 18;
                $b_done = $b['thru'] >= 18;
                if ( $a_done !== $b_done ) {
                    return ( $a_done ? -1 : 1 );
                }
            }
            // Primary: to_par ascending
            if ( $a['to_par'] !== $b['to_par'] ) {
                return ( $a['to_par'] < $b['to_par'] ? -1 : 1 );
            }
            // Tie-breaker: Back 9
            if ( $a['back9'] !== $b['back9'] && ($a['thru'] >= 18 && $b['thru'] >= 18) ) {
                return ( $a['back9'] < $b['back9'] ? -1 : 1 );
            }
            // Tie-breaker: Last 6
            if ( $a['last6'] !== $b['last6'] && ($a['thru'] >= 18 && $b['thru'] >= 18) ) {
                return ( $a['last6'] < $b['last6'] ? -1 : 1 );
            }
            // Tie-breaker: Last 3
            if ( $a['last3'] !== $b['last3'] && ($a['thru'] >= 18 && $b['thru'] >= 18) ) {
                return ( $a['last3'] < $b['last3'] ? -1 : 1 );
            }
            // Tie-breaker: Hole 18
            if ( $a['h18'] !== $b['h18'] && ($a['thru'] >= 18 && $b['thru'] >= 18) ) {
                return ( $a['h18'] < $b['h18'] ? -1 : 1 );
            }
            // Tie-breaker: Putts
            if ( $a['putts'] !== $b['putts'] ) {
                return ( $a['putts'] < $b['putts'] ? -1 : 1 );
            }
            return 0;
        } );
        // Compute rank labels (e.g. 1, 2, T3, T3, 5...)
        $ranked_teams = [];
        $count = count( $teams );
        for ($i = 0; $i < $count; $i++) {
            $t = $teams[$i];
            if ( $t['thru'] === 0 ) {
                $t['rank'] = '-';
                $t['rank_num'] = 999;
            } else {
                // Check ties with previous and next
                $prev_tied = $i > 0 && $teams[$i - 1]['thru'] > 0 && $teams[$i - 1]['to_par'] === $t['to_par'] && $teams[$i - 1]['back9'] === $t['back9'];
                $next_tied = $i < $count - 1 && $teams[$i + 1]['thru'] > 0 && $teams[$i + 1]['to_par'] === $t['to_par'] && $teams[$i + 1]['back9'] === $t['back9'];
                if ( $prev_tied || $next_tied ) {
                    // Find first item in tie group
                    $tie_idx = $i;
                    while ( $tie_idx > 0 && $teams[$tie_idx - 1]['thru'] > 0 && $teams[$tie_idx - 1]['to_par'] === $t['to_par'] && $teams[$tie_idx - 1]['back9'] === $t['back9'] ) {
                        $tie_idx--;
                    }
                    $t['rank'] = 'T' . ($tie_idx + 1);
                    $t['rank_num'] = $tie_idx + 1;
                } else {
                    $t['rank'] = (string) ($i + 1);
                    $t['rank_num'] = $i + 1;
                }
            }
            // Human readable to-par string
            $t['to_par_display'] = self::format_score_to_par( (int) $t['to_par'], (int) $t['thru'] );
            $ranked_teams[] = $t;
        }
        $payload = [
            'event_id'     => $event_id,
            'event_title'  => $event->post_title,
            'course_name'  => ( get_post_meta( $event_id, '_golf_course_name', true ) ?: 'Championship Course' ),
            'course_holes' => $course_holes,
            'total_par'    => $total_par,
            'status'       => $status,
            'certified_at' => get_post_meta( $event_id, '_golf_scoring_certified_at', true ),
            'teams'        => $ranked_teams,
            'total_teams'  => count( $ranked_teams ),
            'generated_at' => current_time( 'mysql' ),
        ];
        // Cache for 300 seconds (5 minutes)
        set_transient( $cache_key, $payload, 300 );
        return $payload;
    }

    /**
     * Clear leaderboard transient cache
     */
    public static function clear_leaderboard_cache( int $event_id ) : void {
        delete_transient( "sgp_leaderboard_{$event_id}" );
    }

    /**
     * Certify tournament results and populate podium awards shortcode
     */
    public static function certify_and_populate_podium( int $event_id ) : array {
        $leaderboard = self::get_leaderboard( $event_id, true );
        $teams = $leaderboard['teams'] ?? [];
        // Existing awards (keep longest drive, closest pin, etc.)
        $awards = get_post_meta( $event_id, '_golf_awards_data', true );
        if ( !is_array( $awards ) ) {
            $awards = [];
        }
        $t1 = $teams[0] ?? null;
        $t2 = $teams[1] ?? null;
        $t3 = $teams[2] ?? null;
        if ( $t1 && $t1['thru'] > 0 ) {
            $awards['champ_team'] = $t1['team_name'];
            $awards['champ_score'] = sprintf( '%d (%s)', $t1['total'], $t1['to_par_display'] );
        }
        if ( $t2 && $t2['thru'] > 0 ) {
            $awards['second_team'] = $t2['team_name'];
            $awards['second_score'] = sprintf( '%d (%s)', $t2['total'], $t2['to_par_display'] );
        }
        if ( $t3 && $t3['thru'] > 0 ) {
            $awards['third_team'] = $t3['team_name'];
            $awards['third_score'] = sprintf( '%d (%s)', $t3['total'], $t3['to_par_display'] );
        }
        update_post_meta( $event_id, '_golf_awards_data', $awards );
        return $awards;
    }

    /* ------------------------------------------------------------------------
     * REST API Handlers
     * ------------------------------------------------------------------------ */
    /**
     * GET /golf/v1/scorecard?token=...
     */
    public static function handle_get_scorecard( WP_REST_Request $request ) : WP_REST_Response {
        if ( !Shotgun_Pro_Gate::can_use_live_scoring() ) {
            return new WP_REST_Response([
                'success'     => false,
                'code'        => 'pro_feature_locked',
                'message'     => __( 'Live Hole-by-Hole Mobile Scoring is available on Shotgun Golf Pro plans.', 'shotgun-golf-pro' ),
                'upgrade_url' => Shotgun_Pro_Gate::get_upgrade_url(),
            ], 403);
        }
        return new WP_REST_Response([
            'success' => false,
            'message' => __( 'Live scoring requires Shotgun Golf Pro.', 'shotgun-golf-pro' ),
        ], 403);
    }

    /**
     * POST /golf/v1/score
     *
     * Handles single and batched score updates with 60 req/min rate limiting
     */
    public static function handle_post_score( WP_REST_Request $request ) : WP_REST_Response {
        if ( !Shotgun_Pro_Gate::can_use_live_scoring() ) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __( 'Live scoring is a Pro feature.', 'shotgun-golf-pro' ),
            ], 403);
        }
        return new WP_REST_Response([
            'success' => false,
            'message' => __( 'Live scoring requires Shotgun Golf Pro.', 'shotgun-golf-pro' ),
        ], 403);
    }

    /**
     * GET /golf/v1/leaderboard?event_id=...
     *
     * Returns full ranked field with ETag and 304 Not Modified support
     */
    public static function handle_get_leaderboard( WP_REST_Request $request ) : WP_REST_Response {
        $event_id = absint( $request->get_param( 'event_id' ) );
        if ( !$event_id ) {
            $event_id = WP_Charity_Golf_CPT::get_active_event_id();
        }
        if ( !$event_id ) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __( 'Event not found.', 'shotgun-golf-pro' ),
            ], 404);
        }
        $leaderboard = self::get_leaderboard( $event_id );
        $etag = '"' . md5( wp_json_encode( $leaderboard ) ) . '"';
        $client_etag = ( isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) : '' );
        if ( !empty( $client_etag ) && trim( $client_etag, '"' ) === trim( $etag, '"' ) ) {
            $response = new WP_REST_Response(null, 304);
            $response->header( 'ETag', $etag );
            $response->header( 'Cache-Control', 'public, max-age=15' );
            return $response;
        }
        $response = new WP_REST_Response([
            'success'     => true,
            'leaderboard' => $leaderboard,
        ], 200);
        $response->header( 'ETag', $etag );
        $response->header( 'Cache-Control', 'public, max-age=15' );
        return $response;
    }

    /**
     * POST /golf/v1/scoring-status
     *
     * Committee action: Open, Close, or Certify scoring
     */
    public static function handle_post_scoring_status( WP_REST_Request $request ) : WP_REST_Response {
        $params = ( $request->get_json_params() ?: $request->get_body_params() );
        $event_id = absint( $params['event_id'] ?? 0 );
        $status = sanitize_key( $params['status'] ?? '' );
        if ( !$event_id || !in_array( $status, ['closed', 'live', 'certified'], true ) ) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __( 'Invalid event ID or status.', 'shotgun-golf-pro' ),
            ], 400);
        }
        $ok = self::set_scoring_status( $event_id, $status, get_current_user_id() );
        return new WP_REST_Response([
            'success'        => $ok,
            'event_id'       => $event_id,
            'scoring_status' => $status,
        ], 200);
    }

    /**
     * POST /golf/v1/score-override
     *
     * Committee action: Direct correction of any team's scores
     */
    public static function handle_post_score_override( WP_REST_Request $request ) : WP_REST_Response {
        $params = ( $request->get_json_params() ?: $request->get_body_params() );
        $event_id = absint( $params['event_id'] ?? 0 );
        $reg_id = absint( $params['registration_id'] ?? 0 );
        $scores = $params['scores'] ?? [];
        if ( !$reg_id || !is_array( $scores ) ) {
            return new WP_REST_Response([
                'success' => false,
                'message' => __( 'Invalid registration ID or scores payload.', 'shotgun-golf-pro' ),
            ], 400);
        }
        $updated = self::save_hole_scores( $reg_id, $scores, 'director-override' );
        return new WP_REST_Response([
            'success' => true,
            'summary' => $updated,
        ], 200);
    }

    /**
     * Permission callback for director / kiosk operations
     */
    public static function check_director_permissions( WP_REST_Request $request ) : bool {
        if ( current_user_can( 'manage_options' ) ) {
            return true;
        }
        if ( class_exists( 'WP_Charity_Golf_Admin' ) && WP_Charity_Golf_Admin::is_staff_authorized() ) {
            return true;
        }
        // Check PIN passed in header or request body
        $pin = $request->get_header( 'x-golf-kiosk-pin' );
        if ( empty( $pin ) ) {
            $params = ( $request->get_json_params() ?: $request->get_body_params() );
            $pin = $params['kiosk_pin'] ?? '';
        }
        if ( !empty( $pin ) ) {
            $expected = ( class_exists( 'WP_Charity_Golf_Admin' ) ? WP_Charity_Golf_Admin::get_staff_pin() : '1234' );
            if ( hash_equals( (string) $expected, (string) $pin ) ) {
                return true;
            }
        }
        return false;
    }

    /* ------------------------------------------------------------------------
     * Shortcode: [shotgun_pro_live_leaderboard]
     * ------------------------------------------------------------------------ */
    /**
     * Render the Live Leaderboard HTML shortcode
     */
    public static function render_leaderboard_shortcode( array $atts = [] ) : string {
        $atts = shortcode_atts( [
            'id'      => 0,
            'refresh' => 20,
            'limit'   => 0,
            'theme'   => 'dark',
        ], $atts, 'shotgun_pro_live_leaderboard' );
        $event_id = absint( $atts['id'] );
        if ( !$event_id && class_exists( 'WP_Charity_Golf_CPT' ) ) {
            $event_id = WP_Charity_Golf_CPT::get_active_event_id();
        }
        if ( !$event_id ) {
            return '<div class="sgp-leaderboard-empty">' . esc_html__( 'No active tournament found.', 'shotgun-golf-pro' ) . '</div>';
        }
        $data = self::get_leaderboard( $event_id );
        $teams = $data['teams'] ?? [];
        if ( !empty( $atts['limit'] ) && count( $teams ) > (int) $atts['limit'] ) {
            $teams = array_slice( $teams, 0, (int) $atts['limit'] );
        }
        $status = $data['status'] ?? 'closed';
        $status_label = ( $status === 'live' ? __( 'LIVE', 'shotgun-golf-pro' ) : (( $status === 'certified' ? __( 'FINAL (CERTIFIED)', 'shotgun-golf-pro' ) : __( 'SCORING CLOSED', 'shotgun-golf-pro' ) )) );
        $status_class = ( $status === 'live' ? 'sgp-badge-live' : (( $status === 'certified' ? 'sgp-badge-certified' : 'sgp-badge-closed' )) );
        ob_start();
        ?>
        <div class="sgp-leaderboard-wrap" data-event-id="<?php 
        echo esc_attr( $event_id );
        ?>" data-refresh="<?php 
        echo esc_attr( $atts['refresh'] );
        ?>">
            <div class="sgp-leaderboard-header">
                <div>
                    <h2 class="sgp-leaderboard-title"><?php 
        echo esc_html( $data['event_title'] );
        ?></h2>
                    <span class="sgp-leaderboard-subtitle"><?php 
        echo esc_html( $data['course_name'] );
        ?> &bull; <?php 
        /* translators: %d: total course par */
        printf( esc_html__( 'Par %d', 'shotgun-golf-pro' ), (int) $data['total_par'] );
        ?></span>
                </div>
                <div class="sgp-leaderboard-status">
                    <span class="sgp-status-badge <?php 
        echo esc_attr( $status_class );
        ?>">
                        <span class="sgp-status-dot"></span>
                        <?php 
        echo esc_html( $status_label );
        ?>
                    </span>
                </div>
            </div>

            <div class="sgp-table-responsive">
                <table class="sgp-leaderboard-table">
                    <thead>
                        <tr>
                            <th class="sgp-col-pos"><?php 
        esc_html_e( 'Pos', 'shotgun-golf-pro' );
        ?></th>
                            <th class="sgp-col-team"><?php 
        esc_html_e( 'Team / Foursome', 'shotgun-golf-pro' );
        ?></th>
                            <th class="sgp-col-hole"><?php 
        esc_html_e( 'Tee', 'shotgun-golf-pro' );
        ?></th>
                            <th class="sgp-col-thru"><?php 
        esc_html_e( 'Thru', 'shotgun-golf-pro' );
        ?></th>
                            <th class="sgp-col-par"><?php 
        esc_html_e( 'To Par', 'shotgun-golf-pro' );
        ?></th>
                            <th class="sgp-col-total"><?php 
        esc_html_e( 'Total', 'shotgun-golf-pro' );
        ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
        if ( empty( $teams ) ) {
            ?>
                            <tr>
                                <td colspan="6" class="sgp-empty-row"><?php 
            esc_html_e( 'No teams registered yet.', 'shotgun-golf-pro' );
            ?></td>
                            </tr>
                        <?php 
        } else {
            ?>
                            <?php 
            foreach ( $teams as $t ) {
                ?>
                                <tr class="<?php 
                echo esc_attr( ( $t['rank_num'] <= 3 && $t['thru'] > 0 ? 'sgp-podium-row sgp-rank-' . $t['rank_num'] : '' ) );
                ?>">
                                    <td class="sgp-col-pos">
                                        <span class="sgp-pos-badge"><?php 
                echo esc_html( $t['rank'] );
                ?></span>
                                    </td>
                                    <td class="sgp-col-team">
                                        <strong><?php 
                echo esc_html( $t['team_name'] );
                ?></strong>
                                        <?php 
                if ( !empty( $t['players'] ) ) {
                    ?>
                                            <div class="sgp-players-sub"><?php 
                    echo esc_html( implode( ', ', $t['players'] ) );
                    ?></div>
                                        <?php 
                }
                ?>
                                    </td>
                                    <td class="sgp-col-hole"><?php 
                echo esc_html( $t['starting_hole'] );
                ?></td>
                                    <td class="sgp-col-thru"><?php 
                echo ( $t['thru'] >= 18 ? 'F' : (( $t['thru'] > 0 ? (int) $t['thru'] : '-' )) );
                ?></td>
                                    <td class="sgp-col-par <?php 
                echo ( $t['to_par'] < 0 ? 'sgp-under-par' : (( $t['to_par'] > 0 ? 'sgp-over-par' : 'sgp-even-par' )) );
                ?>">
                                        <?php 
                echo esc_html( $t['to_par_display'] );
                ?>
                                    </td>
                                    <td class="sgp-col-total"><?php 
                echo ( $t['total'] > 0 ? (int) $t['total'] : '-' );
                ?></td>
                                </tr>
                            <?php 
            }
            ?>
                        <?php 
        }
        ?>
                    </tbody>
                </table>
            </div>
            <div class="sgp-leaderboard-footer">
                <small><?php 
        /* translators: %s: formatted update time */
        printf( esc_html__( 'Last updated %s &bull; Auto-refreshes live', 'shotgun-golf-pro' ), esc_html( date_i18n( get_option( 'time_format' ), current_time( 'timestamp' ) ) ) );
        ?></small>
            </div>
        </div>
        <?php 
        return ob_get_clean();
    }

}

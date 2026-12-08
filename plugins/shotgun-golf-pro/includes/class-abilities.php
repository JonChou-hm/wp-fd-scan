<?php
/**
 * WordPress 7.0 Abilities API & AI Connector Integration
 *
 * Exposes core tournament operations as declarative abilities under the
 * WordPress 7.0 Abilities API and provides REST discovery at
 * /wp-json/shotgun-golf-pro/v1/abilities for AI Connectors, MCP adapters,
 * and autonomous assistants.
 *
 * @package Shotgun_Pro
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_Charity_Golf_Abilities {

    public static function init(): void {
        // WordPress 7.0 Abilities API Hooks
        add_action('wp_abilities_api_categories_init', [__CLASS__, 'register_categories']);
        add_action('wp_abilities_api_init', [__CLASS__, 'register_abilities']);

        // Universal REST Manifest & Execution Endpoints
        add_action('rest_api_init', [__CLASS__, 'register_rest_routes']);
    }

    /**
     * Register Abilities Category
     */
    public static function register_categories(): void {
        if (function_exists('wp_register_ability_category')) {
            wp_register_ability_category('golf-tournament', [
                'label'       => __('Golf Tournament Operations', 'shotgun-golf-pro'),
                'description' => __('Autonomous capabilities for managing golf outings, capacity, rosters, and morning check-ins.', 'shotgun-golf-pro'),
            ]);
        }
    }

    /**
     * Register Plugin Abilities
     */
    public static function register_abilities(): void {
        if (!function_exists('wp_register_ability')) {
            return;
        }

        // Ability 1: Get Tournament Stats
        wp_register_ability('shotgun-golf-pro/get-tournament-stats', [
            'label'               => __('Get Tournament Stats', 'shotgun-golf-pro'),
            'description'         => __('Returns real-time capacity, revenue, player quota, and check-in counts for a tournament.', 'shotgun-golf-pro'),
            'category'            => 'golf-tournament',
            'input_schema'        => [
                'type'       => 'object',
                'default'    => [],
                'properties' => [
                    'event_id' => [
                        'type'        => 'integer',
                        'description' => __('Optional tournament post ID. Defaults to the active tournament.', 'shotgun-golf-pro'),
                    ],
                ],
            ],
            'output_schema'       => [
                'type'       => 'object',
                'properties' => [
                    'event_id'        => ['type' => 'integer'],
                    'event_title'     => ['type' => 'string'],
                    'player_cap'      => ['type' => 'integer'],
                    'total_players'   => ['type' => 'integer'],
                    'available_slots' => ['type' => 'integer'],
                    'total_foursomes' => ['type' => 'integer'],
                    'total_revenue'   => ['type' => 'number'],
                    'total_sponsors'  => ['type' => 'integer'],
                    'checked_in'      => ['type' => 'integer'],
                    'is_sold_out'     => ['type' => 'boolean'],
                ],
            ],
            'execute_callback'    => [__CLASS__, 'execute_get_tournament_stats'],
            'permission_callback' => [__CLASS__, 'check_manage_permissions'],
        ]);

        // Ability 2: Check-In Golfer or Team
        wp_register_ability('shotgun-golf-pro/checkin-golfer', [
            'label'               => __('Check-In Golfer / Team', 'shotgun-golf-pro'),
            'description'         => __('Marks a registered foursome or golfer as checked in for tournament morning operations.', 'shotgun-golf-pro'),
            'category'            => 'golf-tournament',
            'input_schema'        => [
                'type'       => 'object',
                'properties' => [
                    'reg_id'  => [
                        'type'        => 'integer',
                        'description' => __('Registration post ID to mark as checked in.', 'shotgun-golf-pro'),
                    ],
                    'qr_code' => [
                        'type'        => 'string',
                        'description' => __('Optional QR payload string (e.g. SHOTGUN:REG:123:abc).', 'shotgun-golf-pro'),
                    ],
                ],
            ],
            'output_schema'       => [
                'type'       => 'object',
                'properties' => [
                    'success'       => ['type' => 'boolean'],
                    'message'       => ['type' => 'string'],
                    'reg_id'        => ['type' => 'integer'],
                    'team_name'     => ['type' => 'string'],
                    'purchaser'     => ['type' => 'string'],
                    'starting_hole' => ['type' => 'string'],
                    'checked_in'    => ['type' => 'boolean'],
                ],
            ],
            'execute_callback'    => [__CLASS__, 'execute_checkin_golfer'],
            'permission_callback' => [__CLASS__, 'check_manage_permissions'],
        ]);

        // Ability 3: Get Tournament Roster
        wp_register_ability('shotgun-golf-pro/get-roster', [
            'label'               => __('Get Tournament Roster', 'shotgun-golf-pro'),
            'description'         => __('Fetches team rosters, player handicaps, and starting hole assignments for a tournament outing.', 'shotgun-golf-pro'),
            'category'            => 'golf-tournament',
            'input_schema'        => [
                'type'       => 'object',
                'default'    => [],
                'properties' => [
                    'event_id' => [
                        'type'        => 'integer',
                        'description' => __('Optional tournament post ID. Defaults to active tournament.', 'shotgun-golf-pro'),
                    ],
                    'filter'   => [
                        'type'        => 'string',
                        'enum'        => ['all', 'checked_in', 'pending'],
                        'default'     => 'all',
                        'description' => __('Filter teams by morning check-in state.', 'shotgun-golf-pro'),
                    ],
                ],
            ],
            'output_schema'       => [
                'type'       => 'object',
                'properties' => [
                    'event_id' => ['type' => 'integer'],
                    'total'    => ['type' => 'integer'],
                    'roster'   => ['type' => 'array'],
                ],
            ],
            'execute_callback'    => [__CLASS__, 'execute_get_roster'],
            'permission_callback' => [__CLASS__, 'check_manage_permissions'],
        ]);

        // Ability 4: Seed Demo Outing
        wp_register_ability('shotgun-golf-pro/seed-demo', [
            'label'               => __('Seed Demo Outing', 'shotgun-golf-pro'),
            'description'         => __('Populates an authentic 144-player charity golf outing with tiered packages, sponsors, and rosters.', 'shotgun-golf-pro'),
            'category'            => 'golf-tournament',
            'input_schema'        => [
                'type'       => 'object',
                'default'    => [],
                'properties' => [],
            ],
            'output_schema'       => [
                'type'       => 'object',
                'properties' => [
                    'success'  => ['type' => 'boolean'],
                    'event_id' => ['type' => 'integer'],
                    'teams'    => ['type' => 'integer'],
                    'players'  => ['type' => 'integer'],
                    'revenue'  => ['type' => 'number'],
                ],
            ],
            'execute_callback'    => [__CLASS__, 'execute_seed_demo'],
            'permission_callback' => [__CLASS__, 'check_manage_permissions'],
        ]);

        // Ability 5: Reset Demo Outing
        wp_register_ability('shotgun-golf-pro/reset-demo', [
            'label'               => __('Reset Demo Outing', 'shotgun-golf-pro'),
            'description'         => __('Resets tournament registrations, sponsors, and scores back to the Seed v1 baseline.', 'shotgun-golf-pro'),
            'category'            => 'golf-tournament',
            'input_schema'        => [
                'type'       => 'object',
                'default'    => [],
                'properties' => [],
            ],
            'output_schema'       => [
                'type'       => 'object',
                'properties' => [
                    'success'  => ['type' => 'boolean'],
                    'event_id' => ['type' => 'integer'],
                ],
            ],
            'execute_callback'    => [__CLASS__, 'execute_reset_demo'],
            'permission_callback' => [__CLASS__, 'check_manage_permissions'],
        ]);
    }

    /**
     * Ability Execution: Get Tournament Stats
     *
     * @param mixed $input Optional ability input array or null.
     * @return array|WP_Error
     */
    public static function execute_get_tournament_stats($input = []) {
        $input    = is_array($input) ? $input : [];
        $event_id = !empty($input['event_id']) ? absint($input['event_id']) : WP_Charity_Golf_CPT::get_active_event_id();
        if (!$event_id) {
            return new WP_Error(
                'no_active_event',
                __('No active tournament found.', 'shotgun-golf-pro'),
                ['status' => 404]
            );
        }

        $stats = WP_Charity_Golf_CPT::get_event_stats($event_id);
        $title = get_the_title($event_id) ?: __('Annual Charity Golf Tournament', 'shotgun-golf-pro');

        return array_merge([
            'event_id'    => $event_id,
            'event_title' => $title,
        ], $stats);
    }

    /**
     * Ability Execution: Check-In Golfer / Team
     *
     * @param mixed $input Optional ability input array or null.
     */
    public static function execute_checkin_golfer($input = []): array {
        $input  = is_array($input) ? $input : [];
        $reg_id = !empty($input['reg_id']) ? absint($input['reg_id']) : 0;
        $qr     = sanitize_text_field($input['qr_code'] ?? '');

        if (!$reg_id && !empty($qr)) {
            if (preg_match('/SHOTGUN:REG:(\d+):([a-zA-Z0-9]+)/i', $qr, $matches)) {
                $reg_id = absint($matches[1]);
                $token_prefix = $matches[2];
                $saved_token = get_post_meta($reg_id, '_golf_edit_token', true);
                if (!empty($saved_token) && strpos($saved_token, $token_prefix) !== 0) {
                    return [
                        'success' => false,
                        'message' => __('Invalid QR token verification.', 'shotgun-golf-pro'),
                    ];
                }
            } elseif (is_numeric($qr)) {
                $reg_id = absint($qr);
            }
        }

        if (!$reg_id || get_post_type($reg_id) !== 'golf_registration') {
            return [
                'success' => false,
                'message' => __('Registration record not found.', 'shotgun-golf-pro'),
            ];
        }

        update_post_meta($reg_id, '_golf_checked_in', 1);
        $event_id = (int) get_post_meta($reg_id, '_golf_event_id', true) ?: WP_Charity_Golf_CPT::get_active_event_id();
        WP_Charity_Golf_CPT::invalidate_event_stats_cache($event_id);

        $roster    = get_post_meta($reg_id, '_golf_roster_data', true) ?: [];
        $purchaser = get_post_meta($reg_id, '_golf_purchaser_name', true);
        $company   = get_post_meta($reg_id, '_golf_purchaser_company', true);
        $team_name = !empty($roster['team_name']) ? $roster['team_name'] : ($company ?: ($purchaser . ' Team'));
        $hole      = get_post_meta($reg_id, '_golf_starting_hole', true) ?: 'TBD';

        return [
            'success'       => true,
            /* translators: 1: team or purchaser name, 2: starting hole assignment */
            'message'       => sprintf(__('Checked in: %1$s (Hole %2$s)', 'shotgun-golf-pro'), $team_name, $hole),
            'reg_id'        => $reg_id,
            'team_name'     => $team_name,
            'purchaser'     => $purchaser,
            'starting_hole' => $hole,
            'checked_in'    => true,
        ];
    }

    /**
     * Ability Execution: Get Tournament Roster
     *
     * @param mixed $input Optional ability input array or null.
     */
    public static function execute_get_roster($input = []): array {
        $input    = is_array($input) ? $input : [];
        $event_id = !empty($input['event_id']) ? absint($input['event_id']) : WP_Charity_Golf_CPT::get_active_event_id();
        $filter   = sanitize_text_field($input['filter'] ?? 'all');

        $query_args = [
            'post_type'      => 'golf_registration',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
            'meta_query'     => [
                [
                    'key'     => '_golf_event_id',
                    'value'   => $event_id,
                    'compare' => '=',
                ],
                [
                    'key'     => '_golf_payment_status',
                    'value'   => 'paid',
                    'compare' => '=',
                ],
            ],
        ];

        if ($filter === 'checked_in') {
            $query_args['meta_query'][] = [
                'key'     => '_golf_checked_in',
                'value'   => '1',
                'compare' => '=',
            ];
        } elseif ($filter === 'pending') {
            $query_args['meta_query'][] = [
                'relation' => 'OR',
                [
                    'key'     => '_golf_checked_in',
                    'value'   => '0',
                    'compare' => '=',
                ],
                [
                    'key'     => '_golf_checked_in',
                    'compare' => 'NOT EXISTS',
                ],
            ];
        }

        $registrations = get_posts($query_args);
        $roster_list   = [];

        foreach ($registrations as $reg) {
            $reg_id    = $reg->ID;
            $roster    = get_post_meta($reg_id, '_golf_roster_data', true) ?: [];
            $purchaser = get_post_meta($reg_id, '_golf_purchaser_name', true);
            $company   = get_post_meta($reg_id, '_golf_purchaser_company', true);
            $team_name = !empty($roster['team_name']) ? $roster['team_name'] : ($company ?: ($purchaser . ' Team'));
            $hole      = get_post_meta($reg_id, '_golf_starting_hole', true) ?: 'TBD';
            $checked   = (bool) get_post_meta($reg_id, '_golf_checked_in', true);
            $pkg_id    = strtoupper(get_post_meta($reg_id, '_golf_package_id', true));

            $roster_list[] = [
                'reg_id'        => $reg_id,
                'team_name'     => $team_name,
                'purchaser'     => $purchaser,
                'company'       => $company,
                'package'       => $pkg_id,
                'starting_hole' => $hole,
                'checked_in'    => $checked,
                'players'       => !empty($roster['players']) && is_array($roster['players']) ? $roster['players'] : [],
            ];
        }

        return [
            'event_id' => $event_id,
            'total'    => count($roster_list),
            'roster'   => $roster_list,
        ];
    }

    /**
     * Ability Execution: Seed Demo Outing
     *
     * @param mixed $input Optional ability input array or null.
     */
    public static function execute_seed_demo($input = []): array {
        if (!class_exists('WP_Charity_Golf_Seeder')) {
            return ['success' => false, 'message' => __('Seeder engine not loaded.', 'shotgun-golf-pro')];
        }
        $results = WP_Charity_Golf_Seeder::seed_presenter_demo();
        return array_merge(['success' => true], $results);
    }

    /**
     * Ability Execution: Reset Demo Outing
     *
     * @param mixed $input Optional ability input array or null.
     */
    public static function execute_reset_demo($input = []): array {
        if (!class_exists('WP_Charity_Golf_Seeder')) {
            return ['success' => false, 'message' => __('Seeder engine not loaded.', 'shotgun-golf-pro')];
        }
        $results = WP_Charity_Golf_Seeder::reset_presenter_demo();
        return array_merge(['success' => true], $results);
    }

    /**
     * Ability Execution: Get Plugin Settings
     *
     * @param mixed $input Optional ability input array or null.
     */
    public static function execute_get_settings($input = []): array {
        $settings = get_option('shotgun_pro_golf_settings', []);
        return ['success' => true, 'settings' => $settings];
    }

    /**
     * Ability Execution: Update Plugin Settings
     *
     * @param mixed $input Optional ability input array or null.
     */
    public static function execute_update_settings($input = []): array {
        $input    = is_array($input) ? $input : [];
        $existing = get_option('shotgun_pro_golf_settings', []);
        $merged   = array_merge($existing, $input['settings'] ?? $input);
        if (class_exists('WP_Charity_Golf_Admin')) {
            $sanitized = WP_Charity_Golf_Admin::sanitize_settings($merged);
            update_option('shotgun_pro_golf_settings', $sanitized);
            return ['success' => true, 'settings' => $sanitized];
        }
        update_option('shotgun_pro_golf_settings', $merged);
        return ['success' => true, 'settings' => $merged];
    }

    /**
     * Permission: Read Tournament Stats (Financial revenue data requires management role)
     */
    public static function check_read_permissions(): bool {
        return WP_Charity_Golf_Admin::is_staff_authorized() || current_user_can('edit_posts');
    }

    /**
     * Permission: Manage Operations & Rosters (Requires admin manage_options or authorized kiosk staff)
     */
    public static function check_manage_permissions(): bool {
        return WP_Charity_Golf_Admin::is_staff_authorized() || current_user_can('manage_options');
    }

    /**
     * Register Universal REST Routes for Ability Manifest & Execution
     */
    public static function register_rest_routes(): void {
        register_rest_route('shotgun-golf-pro/v1', '/abilities', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'rest_get_manifest'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route('shotgun-golf-pro/v1', '/abilities/execute', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'rest_execute_ability'],
            'permission_callback' => [__CLASS__, 'rest_execute_permission'],
        ]);
    }

    /**
     * REST Manifest Endpoint
     */
    public static function rest_get_manifest(): WP_REST_Response {
        return new WP_REST_Response([
            'namespace' => 'shotgun-golf-pro',
            'version'   => SHOTGUN_PRO_GOLF_VERSION,
            'category'  => [
                'slug'        => 'golf-tournament',
                'label'       => 'Golf Tournament Operations',
                'description' => 'Autonomous capabilities for managing golf outings, capacity, rosters, and morning check-ins.',
            ],
            'abilities' => [
                'shotgun-golf-pro/get-tournament-stats' => [
                    'label'       => 'Get Tournament Stats',
                    'description' => 'Returns real-time capacity, revenue, player quota, and check-in counts for a tournament.',
                ],
                'shotgun-golf-pro/checkin-golfer' => [
                    'label'       => 'Check-In Golfer / Team',
                    'description' => 'Marks a registered foursome or golfer as checked in for tournament morning operations.',
                ],
                'shotgun-golf-pro/get-roster' => [
                    'label'       => 'Get Tournament Roster',
                    'description' => 'Fetches team rosters, player handicaps, and starting hole assignments for a tournament outing.',
                ],
                'shotgun-golf-pro/seed-demo' => [
                    'label'       => 'Seed Demo Outing',
                    'description' => 'Populates an authentic 144-player charity golf outing with tiered packages, sponsors, and rosters.',
                ],
                'shotgun-golf-pro/reset-demo' => [
                    'label'       => 'Reset Demo Outing',
                    'description' => 'Resets tournament registrations, sponsors, and scores back to the Seed v1 baseline.',
                ],
                'shotgun-golf-pro/get-settings' => [
                    'label'       => 'Get Plugin Settings',
                    'description' => 'Retrieves Shotgun Golf Pro configuration and payment gateway status.',
                ],
                'shotgun-golf-pro/update-settings' => [
                    'label'       => 'Update Plugin Settings',
                    'description' => 'Updates Shotgun Golf Pro configuration settings.',
                ],
            ],
        ], 200);
    }

    /**
     * REST Permission Check for Ability Execution
     */
    public static function rest_execute_permission(WP_REST_Request $request): bool {
        return self::check_manage_permissions();
    }

    /**
     * REST Execution Endpoint
     */
    public static function rest_execute_ability(WP_REST_Request $request): WP_REST_Response {
        $ability = sanitize_text_field($request->get_param('ability') ?? '');
        $input   = $request->get_param('input') ?: [];

        if ($ability === 'shotgun-golf-pro/get-tournament-stats') {
            $result = self::execute_get_tournament_stats($input);
            if (is_wp_error($result)) {
                return new WP_REST_Response([
                    'error'   => $result->get_error_code(),
                    'message' => $result->get_error_message(),
                ], 404);
            }
            return new WP_REST_Response($result, 200);
        }

        if ($ability === 'shotgun-golf-pro/checkin-golfer') {
            $result = self::execute_checkin_golfer($input);
            return new WP_REST_Response($result, !empty($result['success']) ? 200 : 400);
        }

        if ($ability === 'shotgun-golf-pro/get-roster') {
            $result = self::execute_get_roster($input);
            return new WP_REST_Response($result, 200);
        }

        if ($ability === 'shotgun-golf-pro/seed-demo') {
            $result = self::execute_seed_demo($input);
            return new WP_REST_Response($result, 200);
        }

        if ($ability === 'shotgun-golf-pro/reset-demo') {
            $result = self::execute_reset_demo($input);
            return new WP_REST_Response($result, 200);
        }

        if ($ability === 'shotgun-golf-pro/get-settings') {
            $result = self::execute_get_settings($input);
            return new WP_REST_Response($result, 200);
        }

        if ($ability === 'shotgun-golf-pro/update-settings') {
            $result = self::execute_update_settings($input);
            return new WP_REST_Response($result, 200);
        }

        return new WP_REST_Response([
            'error'   => 'unknown_ability',
            /* translators: %s: ability identifier name */
            'message' => sprintf(__('Ability "%s" is not registered.', 'shotgun-golf-pro'), $ability),
        ], 404);
    }
}

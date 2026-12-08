<?php
/**
 * Custom Post Types & Data Models
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_Charity_Golf_CPT {

    public static function init(): void {
        self::register_post_types();
        self::register_meta_fields();
        add_action('add_meta_boxes', [__CLASS__, 'register_meta_boxes']);
        add_action('save_post_golf_event', [__CLASS__, 'save_event_meta']);
        add_action('save_post_golf_sponsor', [__CLASS__, 'save_sponsor_meta']);
        add_action('save_post_golf_registration', [__CLASS__, 'save_registration_meta']);

        // Stats cache lifecycle invalidation hooks
        add_action('save_post_golf_registration', [__CLASS__, 'on_registration_save'], 20, 2);
        add_filter('post_row_actions', [__CLASS__, 'filter_registration_row_actions'], 10, 2);
        add_action('save_post_golf_event', [__CLASS__, 'on_event_save'], 20, 2);
        add_action('delete_post', [__CLASS__, 'on_post_delete'], 10, 2);
    }

    public static function register_post_types(): void {
        // 1. Golf Events CPT
        register_post_type('golf_event', [
            'labels' => [
                'name'               => __('Tournaments', 'shotgun-golf-pro'),
                'singular_name'      => __('Tournament', 'shotgun-golf-pro'),
                'menu_name'          => __('Tournaments', 'shotgun-golf-pro'),
                'all_items'          => __('All Tournaments', 'shotgun-golf-pro'),
                'add_new_item'       => __('Add New Tournament', 'shotgun-golf-pro'),
                'edit_item'          => __('Edit Tournament', 'shotgun-golf-pro'),
                'new_item'           => __('New Tournament', 'shotgun-golf-pro'),
                'view_item'          => __('View Tournament', 'shotgun-golf-pro'),
                'search_items'       => __('Search Tournaments', 'shotgun-golf-pro'),
            ],
            'public'              => true,
            'has_archive'         => true,
            'show_ui'             => true,
            'show_in_menu'        => 'shotgun-golf-pro',
            'supports'            => ['title', 'editor', 'thumbnail'],
            'rewrite'             => ['slug' => 'golf-tournament'],
            'show_in_rest'        => true,
            'menu_icon'           => 'dashicons-awards',
        ]);

        // 2. Golf Registrations CPT
        register_post_type('golf_registration', [
            'labels' => [
                'name'               => __('Registrations', 'shotgun-golf-pro'),
                'singular_name'      => __('Registration', 'shotgun-golf-pro'),
                'menu_name'          => __('Registrations', 'shotgun-golf-pro'),
                'all_items'          => __('Registrations', 'shotgun-golf-pro'),
                'add_new_item'       => __('Add Registration', 'shotgun-golf-pro'),
                'edit_item'          => __('Edit Registration', 'shotgun-golf-pro'),
                'search_items'       => __('Search Registrations', 'shotgun-golf-pro'),
            ],
            'public'              => false,
            'show_ui'             => true,
            'show_in_menu'        => 'shotgun-golf-pro',
            'supports'            => ['title'],
            'show_in_rest'        => true,
            'menu_icon'           => 'dashicons-groups',
        ]);

        // 3. Golf Sponsors CPT
        register_post_type('golf_sponsor', [
            'labels' => [
                'name'               => __('Sponsors', 'shotgun-golf-pro'),
                'singular_name'      => __('Sponsor', 'shotgun-golf-pro'),
                'add_new_item'       => __('Add Sponsor', 'shotgun-golf-pro'),
                'edit_item'          => __('Edit Sponsor', 'shotgun-golf-pro'),
                'search_items'       => __('Search Sponsors', 'shotgun-golf-pro'),
            ],
            'public'              => false,
            'show_ui'             => true,
            'show_in_menu'        => 'shotgun-golf-pro',
            'supports'            => ['title', 'thumbnail'],
            'show_in_rest'        => true,
            'menu_icon'           => 'dashicons-star-filled',
        ]);
    }

    /**
     * Register Post Meta Fields for WordPress 7.0 Real-Time Collaboration (RTC) & REST API
     */
    public static function register_meta_fields(): void {
        // 1. Tournament Event Metadata
        $event_meta = [
            '_golf_event_status' => [
                'type'              => 'string',
                'description'       => __('Tournament status (upcoming, in_progress, completed)', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => true,
                'default'           => 'upcoming',
            ],
            '_golf_event_date' => [
                'type'              => 'string',
                'description'       => __('Tournament date (YYYY-MM-DD)', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => true,
            ],
            '_golf_event_time' => [
                'type'              => 'string',
                'description'       => __('Tournament start time (HH:MM)', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => true,
                'default'           => '09:00',
            ],
            '_golf_roster_deadline' => [
                'type'              => 'string',
                'description'       => __('Registration & roster deadline (YYYY-MM-DDTHH:MM)', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => true,
            ],
            '_golf_close_reg_at_deadline' => [
                'type'              => 'boolean',
                'description'       => __('Automatically close new online registrations when the roster deadline passes', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'rest_sanitize_boolean',
                'show_in_rest'      => true,
                'default'           => true,
            ],
            '_golf_org_logo_url' => [
                'type'              => 'string',
                'description'       => __('Organization or tournament crest/logo URL displayed on hero, modal, kiosk, and emails', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'esc_url_raw',
                'show_in_rest'      => true,
            ],
            '_golf_hero_bg_url' => [
                'type'              => 'string',
                'description'       => __('Custom hero background course photo URL', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'esc_url_raw',
                'show_in_rest'      => true,
            ],
            '_golf_hero_overlay_opacity' => [
                'type'              => 'integer',
                'description'       => __('Hero contrast overlay opacity percentage (40 to 85)', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'absint',
                'show_in_rest'      => true,
                'default'           => 75,
            ],
            '_golf_enable_title_cobrand' => [
                'type'              => 'boolean',
                'description'       => __('Display co-branded Presented by Title Sponsor header lockup', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'rest_sanitize_boolean',
                'show_in_rest'      => true,
                'default'           => false,
            ],
            '_golf_title_sponsor_name_override' => [
                'type'              => 'string',
                'description'       => __('Optional manual Title Sponsor name override for co-branding lockup', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => true,
            ],
            '_golf_title_sponsor_logo_override' => [
                'type'              => 'string',
                'description'       => __('Optional manual Title Sponsor logo URL override for co-branding lockup', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'esc_url_raw',
                'show_in_rest'      => true,
            ],
            '_golf_player_cap' => [
                'type'              => 'integer',
                'description'       => __('Maximum player capacity for the tournament', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'absint',
                'show_in_rest'      => true,
                'default'           => 144,
            ],
            '_golf_course_name' => [
                'type'              => 'string',
                'description'       => __('Golf course name', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => true,
            ],
            '_golf_course_address' => [
                'type'              => 'string',
                'description'       => __('Golf course street address', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => true,
            ],
            '_golf_course_phone' => [
                'type'              => 'string',
                'description'       => __('Golf course phone number', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => true,
            ],
            '_golf_map_embed_url' => [
                'type'              => 'string',
                'description'       => __('Google Map embed URL', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'esc_url_raw',
                'show_in_rest'      => true,
            ],
            '_golf_givelify_url' => [
                'type'              => 'string',
                'description'       => __('Direct donation URL (e.g. Givelify)', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'esc_url_raw',
                'show_in_rest'      => true,
            ],
            '_golf_custom_packages' => [
                'type'              => 'object',
                'description'       => __('Custom sponsorship packages configuration', 'shotgun-golf-pro'),
                'single'            => true,
                'show_in_rest'      => [
                    'schema' => [
                        'type'                 => 'object',
                        'additionalProperties' => true,
                    ],
                ],
            ],
            '_golf_custom_addons' => [
                'type'              => 'array',
                'description'       => __('Custom tournament add-ons, contests, and perks configuration', 'shotgun-golf-pro'),
                'single'            => true,
                'show_in_rest'      => [
                    'schema' => [
                        'type'  => 'array',
                        'items' => [
                            'type'                 => 'object',
                            'additionalProperties' => true,
                        ],
                    ],
                ],
            ],
            '_golf_event_schedule' => [
                'type'              => 'array',
                'description'       => __('Tournament agenda schedule', 'shotgun-golf-pro'),
                'single'            => true,
                'show_in_rest'      => [
                    'schema' => [
                        'type'  => 'array',
                        'items' => [
                            'type'                 => 'object',
                            'additionalProperties' => true,
                        ],
                    ],
                ],
            ],
            '_golf_awards_data' => [
                'type'              => 'object',
                'description'       => __('Tournament awards and podium scores', 'shotgun-golf-pro'),
                'single'            => true,
                'show_in_rest'      => [
                    'schema' => [
                        'type'                 => 'object',
                        'additionalProperties' => true,
                    ],
                ],
            ],
            '_golf_primary_color' => [
                'type'              => 'string',
                'description'       => __('Primary brand theme color (hex)', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_hex_color',
                'show_in_rest'      => true,
                'default'           => '#123e25',
            ],
            '_golf_accent_color' => [
                'type'              => 'string',
                'description'       => __('Accent / Championship Gold brand color (hex)', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_hex_color',
                'show_in_rest'      => true,
                'default'           => '#c99738',
            ],
            '_golf_enable_mulligan_upsell' => [
                'type'              => 'boolean',
                'description'       => __('Enable Mulligan & Raffle Super Ticket upsell in checkout', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'rest_sanitize_boolean',
                'show_in_rest'      => true,
                'default'           => true,
            ],
            '_golf_upsell_title' => [
                'type'              => 'string',
                'description'       => __('Upsell package display title', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => true,
                'default'           => 'Mulligan & Raffle Super Pack',
            ],
            '_golf_upsell_price' => [
                'type'              => 'number',
                'description'       => __('Price of the Super Ticket upsell bundle', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => function( $val ) { return floatval( $val ); },
                'show_in_rest'      => true,
                'default'           => 40.0,
            ],
            '_golf_upsell_mulligans' => [
                'type'              => 'integer',
                'description'       => __('Mulligans included in the Super Ticket bundle', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'absint',
                'show_in_rest'      => true,
                'default'           => 2,
            ],
            '_golf_upsell_raffles' => [
                'type'              => 'integer',
                'description'       => __('Raffle tickets included in the Super Ticket bundle', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'absint',
                'show_in_rest'      => true,
                'default'           => 5,
            ],
            '_golf_require_waiver' => [
                'type'              => 'boolean',
                'description'       => __('Require liability waiver & cart safety agreement at checkout', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'rest_sanitize_boolean',
                'show_in_rest'      => true,
                'default'           => true,
            ],
            '_golf_waiver_text' => [
                'type'              => 'string',
                'description'       => __('Liability waiver and photo release agreement text', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_textarea_field',
                'show_in_rest'      => true,
            ],
            '_golf_notification_emails' => [
                'type'              => 'string',
                'description'       => __('Comma-separated committee notification recipient emails override', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_textarea_field',
                'show_in_rest'      => true,
            ],
            '_golf_apparel_mode' => [
                'type'              => 'string',
                'description'       => __('Tournament apparel mode: included, addon, or none', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_key',
                'show_in_rest'      => true,
                'default'           => 'included',
            ],
            '_golf_apparel_title' => [
                'type'              => 'string',
                'description'       => __('Tournament apparel display item name', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => true,
                'default'           => 'Official Tournament Polo',
            ],
            '_golf_apparel_price' => [
                'type'              => 'number',
                'description'       => __('Price of add-on apparel item in dollars', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => function( $val ) { return floatval( $val ); },
                'show_in_rest'      => true,
                'default'           => 35.0,
            ],
            '_golf_collect_dietary' => [
                'type'              => 'string',
                'description'       => __('Collect banquet catering dietary restrictions and allergies (1 or 0)', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => function( $val ) {
                    return rest_sanitize_boolean( $val ) ? '1' : '0';
                },
                'show_in_rest'      => true,
                'default'           => '1',
            ],
            '_golf_course_holes' => [
                'type'              => 'array',
                'description'       => __('18-hole course specifications (par, handicap, yardage)', 'shotgun-golf-pro'),
                'single'            => true,
                'show_in_rest'      => [
                    'schema' => [
                        'type'  => 'array',
                        'items' => [
                            'type'                 => 'object',
                            'additionalProperties' => true,
                        ],
                    ],
                ],
            ],
            '_golf_scoring_status' => [
                'type'              => 'string',
                'description'       => __('Live tournament scoring status (closed, live, certified)', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_key',
                'show_in_rest'      => true,
                'default'           => 'closed',
            ],
            '_golf_scoring_format' => [
                'type'              => 'string',
                'description'       => __('Tournament scoring format (scramble)', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_key',
                'show_in_rest'      => true,
                'default'           => 'scramble',
            ],
            '_golf_scoring_certified_at' => [
                'type'              => 'integer',
                'description'       => __('Timestamp when final leaderboard was certified', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'absint',
                'show_in_rest'      => true,
            ],
            '_golf_scoring_certified_by' => [
                'type'              => 'integer',
                'description'       => __('User ID who certified tournament results', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'absint',
                'show_in_rest'      => true,
            ],
        ];

        foreach ($event_meta as $meta_key => $args) {
            register_post_meta('golf_event', $meta_key, $args);
        }

        // 2. Sponsor Metadata
        $sponsor_meta = [
            '_golf_event_id' => [
                'type'              => 'integer',
                'description'       => __('Assigned tournament ID', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'absint',
                'show_in_rest'      => true,
            ],
            '_golf_sponsor_tier' => [
                'type'              => 'string',
                'description'       => __('Sponsorship tier package slug', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => true,
            ],
            '_golf_sponsor_website' => [
                'type'              => 'string',
                'description'       => __('Sponsor corporate website URL', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'esc_url_raw',
                'show_in_rest'      => true,
            ],
            '_golf_sponsor_priority' => [
                'type'              => 'integer',
                'description'       => __('Display order priority within tier', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'absint',
                'show_in_rest'      => true,
                'default'           => 10,
            ],
            '_golf_registration_id' => [
                'type'              => 'integer',
                'description'       => __('Linked registration post ID', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'absint',
                'show_in_rest'      => true,
            ],
        ];

        foreach ($sponsor_meta as $meta_key => $args) {
            register_post_meta('golf_sponsor', $meta_key, $args);
        }

        // 3. Registration & Roster Metadata
        $registration_meta = [
            '_golf_event_id' => [
                'type'              => 'integer',
                'description'       => __('Tournament post ID', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'absint',
                'show_in_rest'      => true,
            ],
            '_golf_package_id' => [
                'type'              => 'string',
                'description'       => __('Registered package tier slug', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => true,
            ],
            '_golf_is_sponsor' => [
                'type'              => 'boolean',
                'description'       => __('Whether registration represents a sponsorship', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'rest_sanitize_boolean',
                'show_in_rest'      => true,
                'default'           => false,
            ],
            '_golf_amount_paid' => [
                'type'              => 'number',
                'description'       => __('Total amount paid in dollars', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => function( $val ) {
                    return floatval( $val );
                },
                'show_in_rest'      => true,
                'default'           => 0.0,
            ],
            '_golf_payment_status' => [
                'type'              => 'string',
                'description'       => __('Payment status (paid, pending, refunded)', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => true,
                'default'           => 'pending',
            ],
            '_golf_stripe_intent_id' => [
                'type'              => 'string',
                'description'       => __('Stripe PaymentIntent identifier', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => true,
            ],
            '_golf_purchaser_name' => [
                'type'              => 'string',
                'description'       => __('Full name of primary contact / purchaser', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => true,
            ],
            '_golf_purchaser_email' => [
                'type'              => 'string',
                'description'       => __('Email address of purchaser', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_email',
                'show_in_rest'      => true,
            ],
            '_golf_purchaser_phone' => [
                'type'              => 'string',
                'description'       => __('Phone number of purchaser', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => true,
            ],
            '_golf_purchaser_company' => [
                'type'              => 'string',
                'description'       => __('Company or organization name', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => true,
            ],
            '_golf_mulligans' => [
                'type'              => 'integer',
                'description'       => __('Total mulligans purchased', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'absint',
                'show_in_rest'      => true,
                'default'           => 0,
            ],
            '_golf_mulligans_count' => [
                'type'              => 'integer',
                'description'       => __('Legacy mulligans count', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'absint',
                'show_in_rest'      => true,
                'default'           => 0,
            ],
            '_golf_raffle_tickets' => [
                'type'              => 'integer',
                'description'       => __('Total raffle tickets purchased', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'absint',
                'show_in_rest'      => true,
                'default'           => 0,
            ],
            '_golf_raffle_count' => [
                'type'              => 'integer',
                'description'       => __('Legacy raffle count', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'absint',
                'show_in_rest'      => true,
                'default'           => 0,
            ],
            '_golf_apparel_purchased' => [
                'type'              => 'integer',
                'description'       => __('Total add-on apparel items purchased', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'absint',
                'show_in_rest'      => true,
                'default'           => 0,
            ],
            '_golf_apparel_total' => [
                'type'              => 'number',
                'description'       => __('Total dollar amount paid for add-on apparel', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => function( $val ) { return floatval( $val ); },
                'show_in_rest'      => true,
                'default'           => 0.0,
            ],
            '_golf_addons_purchased' => [
                'type'              => 'array',
                'description'       => __('Itemized list of custom add-ons purchased during registration', 'shotgun-golf-pro'),
                'single'            => true,
                'show_in_rest'      => [
                    'schema' => [
                        'type'  => 'array',
                        'items' => [
                            'type'                 => 'object',
                            'additionalProperties' => true,
                        ],
                    ],
                ],
            ],
            '_golf_starting_hole' => [
                'type'              => 'string',
                'description'       => __('Assigned starting hole (e.g. 1A, 18B)', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => true,
            ],
            '_golf_checked_in' => [
                'type'              => 'boolean',
                'description'       => __('Morning tournament check-in status', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'rest_sanitize_boolean',
                'show_in_rest'      => true,
                'default'           => false,
            ],
            '_golf_edit_token' => [
                'type'              => 'string',
                'description'       => __('Captain magic link security token', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => false, // Keep sensitive security token hidden from public REST API
            ],
            '_golf_roster_data' => [
                'type'              => 'object',
                'description'       => __('Team name and player roster array', 'shotgun-golf-pro'),
                'single'            => true,
                'show_in_rest'      => [
                    'schema' => [
                        'type'                 => 'object',
                        'additionalProperties' => true,
                    ],
                ],
            ],
            '_golf_is_waitlist' => [
                'type'              => 'boolean',
                'description'       => __('Whether registration is on the standby waitlist', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'rest_sanitize_boolean',
                'show_in_rest'      => true,
                'default'           => false,
            ],
            '_golf_waitlist_status' => [
                'type'              => 'string',
                'description'       => __('Waitlist status (standby, invited, converted, cancelled)', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => true,
                'default'           => 'standby',
            ],
            '_golf_waitlist_token' => [
                'type'              => 'string',
                'description'       => __('Tokenized checkout invitation token', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => false,
            ],
            '_golf_waitlist_notes' => [
                'type'              => 'string',
                'description'       => __('Notes or special requests from waitlist applicant', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_textarea_field',
                'show_in_rest'      => true,
            ],
            '_golf_waitlist_invited_at' => [
                'type'              => 'integer',
                'description'       => __('Timestamp when checkout invitation was sent', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'absint',
                'show_in_rest'      => true,
            ],
            '_golf_foursome_group_id' => [
                'type'              => 'string',
                'description'       => __('House foursome grouping ID for paired solo golfers', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => true,
            ],
            '_golf_foursome_group_name' => [
                'type'              => 'string',
                'description'       => __('House foursome team name (e.g. House Team #1)', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => true,
            ],
            '_golf_cart_assignment' => [
                'type'              => 'string',
                'description'       => __('Cart staging assignment (Cart A, Cart B)', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => true,
            ],
            '_golf_score_token' => [
                'type'              => 'string',
                'description'       => __('Dedicated mobile scorecard token', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'sanitize_text_field',
                'show_in_rest'      => false,
            ],
            '_golf_hole_scores' => [
                'type'              => 'object',
                'description'       => __('Hole-by-hole scores map', 'shotgun-golf-pro'),
                'single'            => true,
                'show_in_rest'      => false,
            ],
            '_golf_score_total' => [
                'type'              => 'integer',
                'description'       => __('Total cumulative gross score', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'absint',
                'show_in_rest'      => true,
                'default'           => 0,
            ],
            '_golf_score_thru' => [
                'type'              => 'integer',
                'description'       => __('Number of holes completed (0-18)', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'absint',
                'show_in_rest'      => true,
                'default'           => 0,
            ],
            '_golf_score_to_par' => [
                'type'              => 'integer',
                'description'       => __('Current cumulative score relative to par', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => function( $val ) { return intval( $val ); },
                'show_in_rest'      => true,
                'default'           => 0,
            ],
            '_golf_total_putts' => [
                'type'              => 'integer',
                'description'       => __('Total cumulative putts recorded', 'shotgun-golf-pro'),
                'single'            => true,
                'sanitize_callback' => 'absint',
                'show_in_rest'      => true,
                'default'           => 0,
            ],
        ];

        foreach ($registration_meta as $meta_key => $args) {
            register_post_meta('golf_registration', $meta_key, $args);
        }
    }

    /**
     * Get default packages/tiers definition
     */
    public static function get_default_packages(): array {
        return [
            'title' => [
                'id'             => 'title',
                'name'           => 'Title Sponsorship',
                'price'          => 3000.00,
                'foursomes'      => 4,
                'players'        => 16,
                'mulligans'      => 32,
                'raffle_tickets' => 16,
                'badge'          => 'Premier',
                'description'    => '4 Foursomes, Name and Logo on all Tournament Banners and Website, 8 Mulligans per foursome, 4 Raffle Tickets per foursome.',
                'features'       => [
                    '4 Foursomes Included (16 Players)',
                    'Name & Logo on all Tournament Banners',
                    'Prominent Website Hero Placement',
                    '32 Mulligans Included (8 Per Team)',
                    '16 Raffle Tickets Included (4 Per Team)',
                    'Reserved VIP Cart Staging',
                ],
                'is_sponsor'     => true,
                'max_qty'        => 2,
            ],
            'gold' => [
                'id'             => 'gold',
                'name'           => 'Gold Sponsorship',
                'price'          => 750.00,
                'foursomes'      => 1,
                'players'        => 4,
                'mulligans'      => 8,
                'raffle_tickets' => 4,
                'badge'          => 'Gold Partner',
                'description'    => '1 Foursome, 1 Hole Sign with Company Logo on Banner & Website, 8 Mulligans, 4 Raffle Tickets.',
                'features'       => [
                    '1 Foursome Included (4 Players)',
                    '1 Dedicated Hole Sign with Company Logo',
                    'Logo on Tournament Banner & Website',
                    '8 Mulligans Included',
                    '4 Raffle Tickets Included',
                ],
                'is_sponsor'     => true,
                'max_qty'        => 0,
            ],
            'silver' => [
                'id'             => 'silver',
                'name'           => 'Silver Sponsorship',
                'price'          => 600.00,
                'foursomes'      => 1,
                'players'        => 4,
                'mulligans'      => 4,
                'raffle_tickets' => 2,
                'badge'          => 'Silver Partner',
                'description'    => '1 Foursome, 1 Hole Sign with Company Logo on Banner & Website, 4 Mulligans, 2 Raffle Tickets.',
                'features'       => [
                    '1 Foursome Included (4 Players)',
                    '1 Dedicated Hole Sign with Company Logo',
                    'Logo on Tournament Banner & Website',
                    '4 Mulligans Included',
                    '2 Raffle Tickets Included',
                ],
                'is_sponsor'     => true,
                'max_qty'        => 0,
            ],
            'bronze' => [
                'id'             => 'bronze',
                'name'           => 'Bronze Sponsorship',
                'price'          => 500.00,
                'foursomes'      => 1,
                'players'        => 4,
                'mulligans'      => 0,
                'raffle_tickets' => 0,
                'badge'          => 'Bronze Partner',
                'description'    => '1 Foursome, 1 Hole Sign with Company Logo on Banner & Website.',
                'features'       => [
                    '1 Foursome Included (4 Players)',
                    '1 Dedicated Hole Sign with Company Logo',
                    'Logo on Tournament Banner & Website',
                ],
                'is_sponsor'     => true,
                'max_qty'        => 0,
            ],
            'foursome' => [
                'id'             => 'foursome',
                'name'           => 'Team Foursome',
                'price'          => 450.00,
                'foursomes'      => 1,
                'players'        => 4,
                'mulligans'      => 0,
                'raffle_tickets' => 0,
                'badge'          => 'Team',
                'description'    => 'Registration for a complete 4-player team with cart, green fees, gift bags, and post-event luncheon.',
                'features'       => [
                    'Entry for 4 Golfers',
                    '2 Shared Carts',
                    'Tournament Gift Bags & Apparel',
                    'Post-Tournament Awards Luncheon',
                ],
                'is_sponsor'     => false,
                'max_qty'        => 0,
            ],
            'individual' => [
                'id'             => 'individual',
                'name'           => 'Individual Golfer',
                'price'          => 125.00,
                'foursomes'      => 0,
                'players'        => 1,
                'mulligans'      => 0,
                'raffle_tickets' => 0,
                'badge'          => 'Single',
                'description'    => 'Registration for 1 golfer. Will be paired with an enthusiastic team on tournament morning.',
                'features'       => [
                    'Entry for 1 Golfer',
                    'Cart & Green Fees Included',
                    'Tournament Gift Bag & Apparel',
                    'Post-Tournament Awards Luncheon',
                ],
                'is_sponsor'     => false,
                'max_qty'        => 0,
            ],
        ];
    }

    /**
     * Get active packages for an event (customized in backend, or default fallback)
     */
    public static function get_event_packages(int $event_id = 0): array {
        if (!$event_id) {
            $event_id = self::get_active_event_id();
        }
        if ($event_id) {
            $custom = get_post_meta($event_id, '_golf_custom_packages', true);
            if (!empty($custom) && is_array($custom)) {
                return $custom;
            }
        }
        return self::get_default_packages();
    }

    /**
     * Get factory default tournament add-ons & perks
     */
    public static function get_default_addons(): array {
        return [
            [
                'id'             => 'extra_mulligans',
                'title'          => __('Extra Mulligans', 'shotgun-golf-pro'),
                'description'    => __('$10 each (Limit 2 per golfer). Perfect for do-overs off the tee!', 'shotgun-golf-pro'),
                'price'          => 10.00,
                'type'           => 'counter',
                'max_qty'        => 16,
                'tracks'         => 'mulligans',
                'units_credited' => 1,
                'enabled'        => true,
            ],
            [
                'id'             => 'extra_raffles',
                'title'          => __('50/50 Raffle Ticket Pack', 'shotgun-golf-pro'),
                'description'    => __('$20 per pack of 5 entries. Half the pot goes to foundation scholarships!', 'shotgun-golf-pro'),
                'price'          => 20.00,
                'type'           => 'counter',
                'max_qty'        => 20,
                'tracks'         => 'raffles',
                'units_credited' => 5,
                'enabled'        => true,
            ],
        ];
    }

    /**
     * Get active add-ons for an event (customized in backend, or default fallback)
     */
    public static function get_event_addons(int $event_id = 0): array {
        if (!$event_id) {
            $event_id = self::get_active_event_id();
        }
        if ($event_id) {
            $custom = get_post_meta($event_id, '_golf_custom_addons', true);
            if (is_array($custom) && !empty($custom)) {
                return array_values($custom);
            }
        }
        return self::get_default_addons();
    }

    /**
     * Calculate total cost, ledger credits, and itemized breakdown for submitted add-ons
     */
    public static function calculate_addons_summary(int $event_id, array $params): array {
        $addons_config = self::get_event_addons($event_id);
        $submitted_map = [];

        if (!empty($params['custom_addons']) && is_array($params['custom_addons'])) {
            foreach ($params['custom_addons'] as $k => $v) {
                $submitted_map[sanitize_key($k)] = max(0, absint($v));
            }
        } else {
            // Backward compatibility for legacy top-level fields
            if (isset($params['extra_mulligans'])) {
                $submitted_map['extra_mulligans'] = max(0, absint($params['extra_mulligans']));
            }
            if (isset($params['extra_raffles'])) {
                $submitted_map['extra_raffles'] = max(0, absint($params['extra_raffles']));
            }
        }

        $total_cost      = 0.00;
        $extra_mulligans = 0;
        $extra_raffles   = 0;
        $purchased_items = [];

        foreach ($addons_config as $addon) {
            if (isset($addon['enabled']) && !$addon['enabled']) {
                continue;
            }
            $addon_id = sanitize_key($addon['id'] ?? '');
            if (!$addon_id || empty($submitted_map[$addon_id])) {
                continue;
            }

            $max_qty = !empty($addon['max_qty']) ? absint($addon['max_qty']) : 50;
            $type    = ($addon['type'] ?? 'counter') === 'checkbox' ? 'checkbox' : 'counter';
            $qty     = $type === 'checkbox' ? 1 : min($max_qty, absint($submitted_map[$addon_id]));
            if ($qty <= 0) {
                continue;
            }

            $price    = max(0.00, floatval($addon['price'] ?? 0));
            $subtotal = round($qty * $price, 2);
            $tracks   = $addon['tracks'] ?? 'custom';
            $units    = max(1, absint($addon['units_credited'] ?? 1));

            $total_cost += $subtotal;

            if ($tracks === 'mulligans') {
                $extra_mulligans += ($qty * $units);
            } elseif ($tracks === 'raffles') {
                $extra_raffles += ($qty * $units);
            }

            $purchased_items[] = [
                'id'       => $addon_id,
                'title'    => sanitize_text_field($addon['title'] ?? $addon_id),
                'qty'      => $qty,
                'price'    => $price,
                'subtotal' => $subtotal,
                'tracks'   => $tracks,
                'units'    => $qty * $units,
            ];
        }

        return [
            'total_cost'      => round($total_cost, 2),
            'extra_mulligans' => $extra_mulligans,
            'extra_raffles'   => $extra_raffles,
            'items'           => $purchased_items,
        ];
    }

    /**
     * Get brand color palette for an event (Primary & Accent/Gold)
     */
    public static function get_event_colors(int $event_id = 0): array {
        if (!$event_id) {
            $event_id = self::get_active_event_id();
        }
        $primary = $event_id ? get_post_meta($event_id, '_golf_primary_color', true) : '';
        $accent  = $event_id ? get_post_meta($event_id, '_golf_accent_color', true) : '';

        return [
            'primary' => !empty($primary) ? sanitize_hex_color($primary) : '#123e25',
            'accent'  => !empty($accent) ? sanitize_hex_color($accent) : '#c99738',
        ];
    }

    /**
     * Get the Organization or Tournament Logo URL for an event.
     * Checks event-level _golf_org_logo_url first, then global shotgun_pro_golf_settings['email_logo_url'].
     */
    public static function get_organization_logo(int $event_id = 0): string {
        $logo_url = '';
        if (!$event_id) {
            $event_id = self::get_active_event_id();
        }
        if ($event_id) {
            $event_logo = get_post_meta($event_id, '_golf_org_logo_url', true);
            if (!empty($event_logo)) {
                $logo_url = (string) $event_logo;
            }
        }
        if ($logo_url === '') {
            $settings = get_option('shotgun_pro_golf_settings', []);
            if (!empty($settings['email_logo_url'])) {
                $logo_url = (string) $settings['email_logo_url'];
            }
        }
        if ($logo_url === '') {
            return '';
        }
        if (defined('SHOTGUN_PRO_GOLF_URL') && defined('SHOTGUN_PRO_VERSION') && str_contains($logo_url, 'assets/images/demo-')) {
            $logo_url = add_query_arg('ver', SHOTGUN_PRO_VERSION, $logo_url);
        }
        return esc_url($logo_url);
    }

    /**
     * Get the Host Organization Legal / Display Name.
     */
    public static function get_organization_name(int $event_id = 0): string {
        $settings = get_option('shotgun_pro_golf_settings', []);
        if (!empty($settings['tax_org_name'])) {
            return sanitize_text_field($settings['tax_org_name']);
        }
        return sanitize_text_field(get_bloginfo('name'));
    }

    /**
     * Get custom hero background course photo & contrast overlay opacity (40-85%).
     */
    public static function get_hero_background_config(int $event_id = 0): array {
        if (!$event_id) {
            $event_id = self::get_active_event_id();
        }
        $bg_url  = $event_id ? (string) get_post_meta($event_id, '_golf_hero_bg_url', true) : '';
        $opacity = $event_id ? get_post_meta($event_id, '_golf_hero_overlay_opacity', true) : '';
        $opacity_int = ($opacity !== '' && $opacity !== false) ? (int) $opacity : 75;
        $opacity_int = max(40, min(85, $opacity_int));

        return [
            'bg_url'  => $bg_url ? esc_url($bg_url) : '',
            'opacity' => $opacity_int,
        ];
    }

    /**
     * Resolve active Title Sponsor co-branding data if enabled (Pro Tier).
     *
     * Checks manual Title Sponsor overrides first, then queries the top-priority
     * published 'title' tier golf_sponsor post for the event.
     */
    public static function get_title_sponsor_cobrand(int $event_id = 0): ?array {
        if (class_exists('Shotgun_Pro_Gate') && !Shotgun_Pro_Gate::is_premium_active()) {
            return null;
        }
        if (!$event_id) {
            $event_id = self::get_active_event_id();
        }
        if (!$event_id) {
            return null;
        }

        $enabled = get_post_meta($event_id, '_golf_enable_title_cobrand', true);
        if (empty($enabled)) {
            return null;
        }

        $override_name = trim((string) get_post_meta($event_id, '_golf_title_sponsor_name_override', true));
        $override_logo = trim((string) get_post_meta($event_id, '_golf_title_sponsor_logo_override', true));

        $sponsor_name = $override_name;
        $sponsor_logo = $override_logo ? esc_url($override_logo) : '';
        $sponsor_url  = '';

        if ($sponsor_name === '' || $sponsor_logo === '') {
            // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
            $title_sponsors = get_posts([
                'post_type'      => 'golf_sponsor',
                'post_status'    => 'publish',
                'posts_per_page' => 1,
                'meta_query'     => [
                    'relation' => 'AND',
                    [
                        'key'     => '_golf_event_id',
                        'value'   => $event_id,
                        'compare' => '=',
                    ],
                    [
                        'key'     => '_golf_sponsor_tier',
                        'value'   => 'title',
                        'compare' => '=',
                    ],
                ],
                'meta_key'       => '_golf_sponsor_priority',
                'orderby'        => 'meta_value_num',
                'order'          => 'ASC',
            ]);
            // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query, WordPress.DB.SlowDBQuery.slow_db_query_meta_key

            if (!empty($title_sponsors)) {
                $s = $title_sponsors[0];
                if ($sponsor_name === '') {
                    $sponsor_name = sanitize_text_field($s->post_title);
                }
                if ($sponsor_logo === '') {
                    $thumb = get_the_post_thumbnail_url($s->ID, 'medium_large');
                    if (!empty($thumb)) {
                        $sponsor_logo = esc_url($thumb);
                    } else {
                        $meta_logo = get_post_meta($s->ID, '_golf_sponsor_logo_url', true);
                        if (!empty($meta_logo)) {
                            $sponsor_logo = esc_url($meta_logo);
                        }
                    }
                }
                $sponsor_url = esc_url((string) get_post_meta($s->ID, '_golf_sponsor_website', true));
            }
        }

        if ($sponsor_name === '' && $sponsor_logo === '') {
            return null;
        }

        return [
            'name'     => $sponsor_name,
            'logo_url' => $sponsor_logo,
            'website'  => $sponsor_url,
        ];
    }

    /**
     * Render the unified Organization × "Presented by [Title Sponsor]" header lockup.
     *
     * Falls back cleanly to the standalone organization logo when co-branding is off
     * or no Title Sponsor is configured.
     */
    public static function render_cobrand_lockup(int $event_id = 0, string $context = 'hero'): string {
        $org_logo = self::get_organization_logo($event_id);
        $org_name = self::get_organization_name($event_id);
        $cobrand  = self::get_title_sponsor_cobrand($event_id);

        if (empty($org_logo) && empty($cobrand)) {
            return '';
        }

        $sizes = [
            'hero'   => ['org_h' => '84px', 'org_w' => 'min(360px, 88vw)', 'sp_h' => '52px', 'sp_w' => '200px', 'margin' => '0 auto 16px'],
            'kiosk'  => ['org_h' => '44px', 'org_w' => '180px', 'sp_h' => '34px', 'sp_w' => '150px', 'margin' => '0'],
            'lock'   => ['org_h' => '64px', 'org_w' => '260px', 'sp_h' => '44px', 'sp_w' => '180px', 'margin' => '0 auto 14px'],
            'portal' => ['org_h' => '68px', 'org_w' => '280px', 'sp_h' => '46px', 'sp_w' => '190px', 'margin' => '0 auto 14px'],
            'tv'     => ['org_h' => '56px', 'org_w' => '220px', 'sp_h' => '42px', 'sp_w' => '170px', 'margin' => '0'],
        ];
        $sz = $sizes[$context] ?? $sizes['hero'];

        ob_start();
        if (!empty($cobrand)) :
            $sp_name = $cobrand['name'];
            $sp_logo = $cobrand['logo_url'];
            $sp_web  = $cobrand['website'];
            ?>
            <div class="sgp-cobrand-lockup sgp-cobrand-<?php echo esc_attr($context); ?>" style="margin:<?php echo esc_attr($sz['margin']); ?>; display:inline-flex; align-items:center; justify-content:center; flex-wrap:wrap; gap:14px;">
                <?php if (!empty($org_logo)) : ?>
                    <img src="<?php echo esc_url($org_logo); ?>" alt="<?php echo esc_attr($org_name); ?>" class="sgp-cobrand-org-img" style="max-height:<?php echo esc_attr($sz['org_h']); ?>; max-width:<?php echo esc_attr($sz['org_w']); ?>; width:auto; height:auto; display:block; object-fit:contain; filter:drop-shadow(0 4px 12px rgba(0,0,0,0.35));">
                <?php else : ?>
                    <span class="sgp-cobrand-org-text" style="font-weight:800; font-size:15px; letter-spacing:0.04em; text-transform:uppercase;"><?php echo esc_html($org_name); ?></span>
                <?php endif; ?>

                <span class="sgp-cobrand-divider" aria-hidden="true" style="color:#c99738; font-weight:800; font-size:18px; line-height:1; opacity:0.9;">&times;</span>

                <div class="sgp-cobrand-sponsor-wrap" style="display:flex; flex-direction:column; align-items:center; text-align:center; gap:4px;">
                    <span class="sgp-cobrand-presented-by" style="font-size:10px; font-weight:800; letter-spacing:0.14em; text-transform:uppercase; color:#c99738; line-height:1;"><?php esc_html_e('Presented by', 'shotgun-golf-pro'); ?></span>
                    <?php if (!empty($sp_logo)) : ?>
                        <?php if (!empty($sp_web)) : ?>
                            <a href="<?php echo esc_url($sp_web); ?>" target="_blank" rel="noopener noreferrer" style="display:inline-block; line-height:0;">
                                <img src="<?php echo esc_url($sp_logo); ?>" alt="<?php echo esc_attr($sp_name); ?>" class="sgp-cobrand-sponsor-img" style="max-height:<?php echo esc_attr($sz['sp_h']); ?>; max-width:<?php echo esc_attr($sz['sp_w']); ?>; width:auto; height:auto; display:block; object-fit:contain; filter:drop-shadow(0 2px 8px rgba(0,0,0,0.3));">
                            </a>
                        <?php else : ?>
                            <img src="<?php echo esc_url($sp_logo); ?>" alt="<?php echo esc_attr($sp_name); ?>" class="sgp-cobrand-sponsor-img" style="max-height:<?php echo esc_attr($sz['sp_h']); ?>; max-width:<?php echo esc_attr($sz['sp_w']); ?>; width:auto; height:auto; display:block; object-fit:contain; filter:drop-shadow(0 2px 8px rgba(0,0,0,0.3));">
                        <?php endif; ?>
                    <?php elseif (!empty($sp_name)) : ?>
                        <span class="sgp-cobrand-sponsor-name" style="font-size:16px; font-weight:800; letter-spacing:0.02em; color:#ffffff;"><?php echo esc_html($sp_name); ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <?php
        elseif (!empty($org_logo)) :
            ?>
            <div class="golf-hero-org-logo" style="margin:<?php echo esc_attr($sz['margin']); ?>; display:flex; justify-content:center; width:100%;">
                <img src="<?php echo esc_url($org_logo); ?>" alt="<?php echo esc_attr($org_name); ?>" style="max-height:<?php echo esc_attr($sz['org_h']); ?>; max-width:<?php echo esc_attr($sz['org_w']); ?>; width:auto; height:auto; display:block; object-fit:contain; filter:drop-shadow(0 4px 12px rgba(0,0,0,0.35));">
            </div>
            <?php
        endif;

        return ob_get_clean();
    }

    /**
     * Get Mulligan & Super Ticket upsell configuration
     */
    public static function get_event_upsell_config(int $event_id = 0): array {
        if (!$event_id) {
            $event_id = self::get_active_event_id();
        }
        $enabled = $event_id ? get_post_meta($event_id, '_golf_enable_mulligan_upsell', true) : '';
        $title   = $event_id ? get_post_meta($event_id, '_golf_upsell_title', true) : '';
        $price   = $event_id ? get_post_meta($event_id, '_golf_upsell_price', true) : '';
        $mulls   = $event_id ? get_post_meta($event_id, '_golf_upsell_mulligans', true) : '';
        $raffles = $event_id ? get_post_meta($event_id, '_golf_upsell_raffles', true) : '';

        return [
            'enabled'   => ($enabled === '' || !empty($enabled)),
            'title'     => !empty($title) ? $title : __('Mulligan & Raffle Super Pack', 'shotgun-golf-pro'),
            'price'     => is_numeric($price) ? floatval($price) : 40.0,
            'mulligans' => is_numeric($mulls) ? absint($mulls) : 2,
            'raffles'   => is_numeric($raffles) ? absint($raffles) : 5,
        ];
    }

    /**
     * Get Liability Waiver configuration
     */
    public static function get_event_waiver_config(int $event_id = 0): array {
        if (!$event_id) {
            $event_id = self::get_active_event_id();
        }
        $required = $event_id ? get_post_meta($event_id, '_golf_require_waiver', true) : '';
        $text     = $event_id ? get_post_meta($event_id, '_golf_waiver_text', true) : '';

        return [
            'required' => ($required === '' || !empty($required)),
            'text'     => !empty($text) ? $text : __('I agree to the tournament safety rules, golf cart operation guidelines, and photo release for foundation promotional use.', 'shotgun-golf-pro'),
        ];
    }

    /**
     * Get Tournament Apparel / Polo configuration
     */
    public static function get_event_apparel_config(int $event_id = 0): array {
        if (!$event_id) {
            $event_id = self::get_active_event_id();
        }
        $mode  = $event_id ? get_post_meta($event_id, '_golf_apparel_mode', true) : '';
        $title = $event_id ? get_post_meta($event_id, '_golf_apparel_title', true) : '';
        $price = $event_id ? get_post_meta($event_id, '_golf_apparel_price', true) : '';

        $clean_mode = in_array($mode, ['included', 'addon', 'none'], true) ? $mode : 'included';

        return [
            'mode'  => $clean_mode,
            'title' => !empty($title) ? $title : __('Official Tournament Polo', 'shotgun-golf-pro'),
            'price' => is_numeric($price) ? floatval($price) : 35.0,
        ];
    }

    /**
     * Get Banquet Catering & Dietary collection configuration
     */
    public static function get_event_dietary_config(int $event_id = 0): array {
        if (!$event_id) {
            $event_id = self::get_active_event_id();
        }
        $val = $event_id ? get_post_meta($event_id, '_golf_collect_dietary', true) : '';

        // Default to enabled (true) if unset (''); disable if '0' or 0 or false
        $enabled = ($val === '' || $val === '1' || $val === 1 || $val === true);

        return [
            'enabled' => $enabled,
        ];
    }

    /**
     * Get currently active or latest tournament event
     */
    public static function get_active_event_id(): int {
        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        $events = get_posts([
            'post_type'      => 'golf_event',
            'post_status'    => 'publish',
            'posts_per_page' => 1,
            'meta_key'       => '_golf_event_status',
            'meta_value'     => 'upcoming',
            'orderby'        => 'date',
            'order'          => 'DESC',
            'fields'         => 'ids',
        ]);
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value

        if (!empty($events)) {
            return (int) $events[0];
        }

        // Fallback to latest published event
        $latest = get_posts([
            'post_type'      => 'golf_event',
            'post_status'    => 'publish',
            'posts_per_page' => 1,
            'orderby'        => 'date',
            'order'          => 'DESC',
            'fields'         => 'ids',
        ]);

        return !empty($latest) ? (int) $latest[0] : 0;
    }

    /**
     * Get the public frontend tournament page ID
     */
    public static function get_public_page_id(): int {
        global $wpdb;
        $settings = get_option('shotgun_pro_golf_settings', []);
        if (!empty($settings['public_page_id']) && get_post_status($settings['public_page_id']) === 'publish') {
            return (int) $settings['public_page_id'];
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $found_id = $wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE '%[golf_tournament_page%' LIMIT 1");
        if ($found_id) {
            return (int) $found_id;
        }

        $page = get_page_by_path('annual-golf-tournament');
        if ($page && $page->post_status === 'publish') {
            return (int) $page->ID;
        }

        return 0;
    }

    /**
     * Get the frontend Operations Kiosk page ID
     */
    public static function get_kiosk_page_id(): int {
        global $wpdb;
        $settings = get_option('shotgun_pro_golf_settings', []);
        if (!empty($settings['kiosk_page_id']) && get_post_status($settings['kiosk_page_id']) === 'publish') {
            return (int) $settings['kiosk_page_id'];
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $found_id = $wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND (post_content LIKE '%[golf_tournament_dashboard%' OR post_content LIKE '%[golf_kiosk%') LIMIT 1");
        if ($found_id) {
            return (int) $found_id;
        }

        $page = get_page_by_path('golf-dashboard');
        if ($page && $page->post_status === 'publish') {
            return (int) $page->ID;
        }

        return 0;
    }

    /**
     * Get the public frontend URL for the tournament page
     */
    public static function get_public_tournament_url(int $event_id = 0): string {
        $page_id = self::get_public_page_id();
        if ($page_id) {
            return get_permalink($page_id);
        }

        if ($event_id) {
            return get_permalink($event_id);
        }

        return home_url('/annual-golf-tournament/');
    }

    /**
     * Get frontend Operations Kiosk URL
     */
    public static function get_frontend_dashboard_url(bool $force_standalone = false): string {
        $page_id = self::get_kiosk_page_id();
        $url     = $page_id ? get_permalink($page_id) : home_url('/golf-dashboard/');

        $settings = get_option('shotgun_pro_golf_settings', []);
        $kiosk_mode = $settings['kiosk_display_mode'] ?? 'standard';

        if ($force_standalone || $kiosk_mode === 'standalone') {
            return add_query_arg('standalone', '1', $url);
        }

        return $url;
    }

    /**
     * Default tournament agenda
     */
    public static function get_default_schedule(): array {
        return [
            [
                'time'  => '9:00 AM',
                'title' => 'Golfer Check-In & Practice Range Open',
                'desc'  => 'Pick up tournament apparel, gift bags, and purchased mulligan packages. Putting green and driving range complimentary.',
            ],
            [
                'time'  => '9:45 AM',
                'title' => 'Tournament Briefing & Rules',
                'desc'  => 'Opening remarks and safety orientation at the clubhouse putting green.',
            ],
            [
                'time'  => '10:00 AM',
                'title' => 'Shotgun Start',
                'desc'  => 'Four-person scramble format across all 18 championship holes.',
            ],
            [
                'time'  => '3:00 PM',
                'title' => 'Awards Luncheon & Raffle Drawing',
                'desc'  => 'Catered banquet, presentation of champion trophies, contest awards, and raffle giveaways.',
            ],
        ];
    }

    /**
     * Get tournament agenda schedule for an event
     */
    public static function get_event_schedule(int $event_id): array {
        $raw = get_post_meta($event_id, '_golf_event_schedule', true);
        if (!empty($raw) && is_array($raw)) {
            return $raw;
        }
        return self::get_default_schedule();
    }

    /**
     * Calculate registered player count for an event (with transient caching)
     */
    public static function get_event_stats(int $event_id, bool $skip_cache = false): array {
        $cache_key = 'shotgun_event_stats_v2_' . $event_id;
        if (!$skip_cache) {
            $cached = get_transient($cache_key);
            if (false !== $cached && is_array($cached)) {
                return $cached;
            }
        }

        $registrations = get_posts([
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
        ]);

        $total_players   = 0;
        $total_foursomes = 0;
        $total_revenue   = 0.0;
        $total_sponsors  = 0;
        $checked_in      = 0;
        $package_counts  = [];

        $packages = self::get_event_packages($event_id);

        foreach ($registrations as $reg) {
            $reg_id   = $reg->ID;
            $roster   = get_post_meta($reg_id, '_golf_roster_data', true);
            $pkg_id   = get_post_meta($reg_id, '_golf_package_id', true);
            $amount   = (float) get_post_meta($reg_id, '_golf_amount_paid', true);
            $is_spon  = (bool) get_post_meta($reg_id, '_golf_is_sponsor', true);
            $is_check = (bool) get_post_meta($reg_id, '_golf_checked_in', true);

            // Skip any waitlist registrations from counting towards player cap
            if ((bool) get_post_meta($reg_id, '_golf_is_waitlist', true)) {
                continue;
            }

            if (!empty($pkg_id)) {
                $package_counts[$pkg_id] = ($package_counts[$pkg_id] ?? 0) + 1;
            }

            $total_revenue += $amount;
            if ($is_spon) {
                $total_sponsors++;
            }
            if ($is_check) {
                $checked_in++;
            }

            // Accurate slot allocation: Account for explicit slot meta, named players, or package quota
            $explicit_slots = get_post_meta($reg_id, '_golf_player_slots', true);
            if ($explicit_slots !== '' && is_numeric($explicit_slots)) {
                $slots = (int) $explicit_slots;
            } else {
                $named_count = (is_array($roster) && !empty($roster['players'])) ? count($roster['players']) : 0;
                $pkg_slots   = isset($packages[$pkg_id]['players']) ? (int) $packages[$pkg_id]['players'] : 0;
                // If named players are assigned and package is a multi-team sponsor (e.g. 16 slots),
                // this registration represents a single 4-player team within the multi-foursome sponsorship
                if ($named_count > 0 && $pkg_slots > 4 && $named_count <= 4) {
                    $slots = $named_count;
                } else {
                    $slots = max($named_count, $pkg_slots);
                }
            }

            $total_players += $slots;
            $foursomes_for_pkg = isset($packages[$pkg_id]['foursomes']) ? (int) $packages[$pkg_id]['foursomes'] : 0;
            if ($foursomes_for_pkg > 1 && $slots <= 4) {
                $total_foursomes += 1;
            } else {
                $total_foursomes += max($foursomes_for_pkg, (int) ceil($slots / 4));
            }
        }

        $cap = (int) get_post_meta($event_id, '_golf_player_cap', true);
        if ($cap <= 0) {
            $cap = 144;
        }

        $stats = [
            'player_cap'      => $cap,
            'total_players'   => $total_players,
            'available_slots' => max(0, $cap - $total_players),
            'total_foursomes' => $total_foursomes,
            'total_revenue'   => $total_revenue,
            'total_sponsors'  => $total_sponsors,
            'checked_in'      => $checked_in,
            'is_sold_out'     => ($total_players >= $cap),
            'package_counts'  => $package_counts,
            'waitlist_count'  => count(self::get_waitlist_registrations($event_id)),
            'unpaired_count'  => count(self::get_unpaired_registrations($event_id)),
        ];

        set_transient($cache_key, $stats, 15 * MINUTE_IN_SECONDS);
        return $stats;
    }

    /**
     * Get all waitlist registrations for an event
     */
    public static function get_waitlist_registrations(int $event_id): array {
        return get_posts([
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
                    'key'     => '_golf_is_waitlist',
                    'value'   => 1,
                    'compare' => '=',
                ],
            ],
            'orderby'        => 'date',
            'order'          => 'ASC',
        ]);
    }

    /**
     * Get all unpaired / solo / incomplete registrations for an event
     */
    public static function get_unpaired_registrations(int $event_id): array {
        $all = get_posts([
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
                    'value'   => ['paid', 'completed', 'succeeded', 'pending_check'],
                    'compare' => 'IN',
                ],
            ],
            'orderby'        => 'date',
            'order'          => 'ASC',
        ]);

        $unpaired = [];
        $packages = self::get_event_packages($event_id);

        foreach ($all as $reg) {
            $is_waitlist = (bool) get_post_meta($reg->ID, '_golf_is_waitlist', true);
            if ($is_waitlist) {
                continue;
            }

            $group_id    = get_post_meta($reg->ID, '_golf_foursome_group_id', true);
            $pkg_id      = get_post_meta($reg->ID, '_golf_package_id', true);
            $roster      = get_post_meta($reg->ID, '_golf_roster_data', true);
            $players     = !empty($roster['players']) && is_array($roster['players']) ? $roster['players'] : [];
            $player_count = count($players);

            $pkg_players   = isset($packages[$pkg_id]['players']) ? (int) $packages[$pkg_id]['players'] : 0;
            $pkg_foursomes = isset($packages[$pkg_id]['foursomes']) ? (int) $packages[$pkg_id]['foursomes'] : 0;

            // Candidate for pairing if grouped or fewer than 4 players (individual / twosome)
            if (!empty($group_id)) {
                $unpaired[] = $reg;
            } elseif ($pkg_foursomes <= 1 && ($player_count < 4 || $pkg_id === 'individual' || $pkg_players < 4)) {
                $unpaired[] = $reg;
            }
        }

        return $unpaired;
    }

    /**
     * Get sanitized list of organizer & committee recipient emails for alerts
     */
    public static function get_organizer_notification_emails(int $event_id = 0): array {
        $emails_raw = '';
        if ($event_id > 0) {
            $emails_raw = get_post_meta($event_id, '_golf_notification_emails', true);
        }
        if (empty($emails_raw)) {
            $settings   = get_option('shotgun_pro_golf_settings', []);
            $emails_raw = $settings['notification_emails'] ?? '';
        }

        if (empty($emails_raw)) {
            $fallback = get_option('admin_email');
            return is_email($fallback) ? [$fallback] : [];
        }

        $parts = preg_split('/[\r\n,]+/', $emails_raw);
        $valid = [];
        foreach ($parts as $p) {
            $clean = sanitize_email(trim($p));
            if (!empty($clean) && is_email($clean) && !in_array($clean, $valid, true)) {
                $valid[] = $clean;
            }
        }

        if (empty($valid)) {
            $fallback = get_option('admin_email');
            return is_email($fallback) ? [$fallback] : [];
        }

        return $valid;
    }

    /**
     * Get the registration and roster freeze deadline for an event.
     * Defaults automatically to 72 hours prior to the tournament start date & time.
     */
    public static function get_roster_deadline(int $event_id = 0): array {
        if (!$event_id) {
            $event_id = self::get_active_event_id();
        }

        $custom = $event_id ? get_post_meta($event_id, '_golf_roster_deadline', true) : '';
        if (!empty($custom)) {
            $ts = strtotime($custom);
            if ($ts && $ts > 0) {
                $now = current_time('timestamp');
                return [
                    'timestamp'       => $ts,
                    'raw'             => $custom,
                    'formatted'       => wp_date('l, F j, Y \a\t g:i A', $ts),
                    'is_custom'       => true,
                    'is_passed'       => ($now >= $ts),
                    'hours_remaining' => max(0, round(($ts - $now) / HOUR_IN_SECONDS)),
                ];
            }
        }

        // Default to 72 hours prior to tournament start date & time
        $event_date = $event_id ? (get_post_meta($event_id, '_golf_event_date', true) ?: gmdate('Y-m-d', strtotime('+30 days'))) : gmdate('Y-m-d', strtotime('+30 days'));
        $event_time = $event_id ? (get_post_meta($event_id, '_golf_event_time', true) ?: '09:00') : '09:00';
        $event_ts   = strtotime($event_date . ' ' . $event_time);
        $default_ts = $event_ts ? ($event_ts - (72 * HOUR_IN_SECONDS)) : (current_time('timestamp') + (7 * DAY_IN_SECONDS));
        $now        = current_time('timestamp');

        return [
            'timestamp'       => $default_ts,
            'raw'             => wp_date('Y-m-d\TH:i', $default_ts),
            'formatted'       => wp_date('l, F j, Y \a\t g:i A', $default_ts),
            'is_custom'       => false,
            'is_passed'       => ($now >= $default_ts),
            'hours_remaining' => max(0, round(($default_ts - $now) / HOUR_IN_SECONDS)),
        ];
    }

    /**
     * Check whether online registration is closed for an event due to status or cutoff deadline.
     */
    public static function is_registration_closed(int $event_id = 0): array {
        if (!$event_id) {
            $event_id = self::get_active_event_id();
        }
        if (!$event_id) {
            return ['closed' => false, 'reason' => ''];
        }

        $status = get_post_meta($event_id, '_golf_event_status', true) ?: 'upcoming';
        if ($status === 'completed') {
            return [
                'closed' => true,
                'reason' => __('This tournament has concluded. Online registration is closed.', 'shotgun-golf-pro'),
            ];
        }
        if ($status === 'closed') {
            return [
                'closed' => true,
                'reason' => __('Online registration for this tournament is currently closed.', 'shotgun-golf-pro'),
            ];
        }

        $close_at_deadline = get_post_meta($event_id, '_golf_close_reg_at_deadline', true);
        $enforce_deadline  = ($close_at_deadline === '' || $close_at_deadline === '1' || $close_at_deadline === 1 || $close_at_deadline === true);
        if ($enforce_deadline) {
            $deadline = self::get_roster_deadline($event_id);
            if (!empty($deadline['is_passed'])) {
                return [
                    'closed' => true,
                    'reason' => sprintf(
                        /* translators: %s: formatted registration deadline date/time */
                        __('Online registration closed on %s.', 'shotgun-golf-pro'),
                        $deadline['formatted']
                    ),
                ];
            }
        }

        return ['closed' => false, 'reason' => ''];
    }

    /**
     * Get all active team registrations with incomplete player rosters.
     */
    public static function get_incomplete_rosters(int $event_id = 0): array {
        if (!$event_id) {
            $event_id = self::get_active_event_id();
        }

        $all_regs = get_posts([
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
            ],
            'orderby'        => 'date',
            'order'          => 'ASC',
        ]);

        $packages = self::get_event_packages($event_id);
        $incomplete = [];

        foreach ($all_regs as $reg) {
            $reg_id = $reg->ID;
            // Ignore waitlist entries
            if ((bool) get_post_meta($reg_id, '_golf_is_waitlist', true)) {
                continue;
            }

            $pkg_id = get_post_meta($reg_id, '_golf_package_id', true);
            $package = $packages[$pkg_id] ?? null;
            $max_players = !empty($package['players']) ? (int) $package['players'] : (int) get_post_meta($reg_id, '_golf_player_slots', true);

            // If non-playing sponsorship without player spots, skip
            if ($max_players <= 0) {
                continue;
            }

            $roster_data = get_post_meta($reg_id, '_golf_roster_data', true) ?: [];
            $players     = $roster_data['players'] ?? [];

            // Count filled players (must have a valid non-placeholder name)
            $filled_count = 0;
            if (is_array($players)) {
                foreach ($players as $p) {
                    $name = trim($p['name'] ?? '');
                    if (!empty($name) && strcasecmp($name, 'Golfer TBD') !== 0 && strcasecmp($name, 'TBD') !== 0 && strcasecmp($name, 'Player TBD') !== 0) {
                        $filled_count++;
                    }
                }
            }

            if ($filled_count < $max_players) {
                $purchaser_name  = get_post_meta($reg_id, '_golf_purchaser_name', true) ?: __('Team Captain', 'shotgun-golf-pro');
                $purchaser_email = get_post_meta($reg_id, '_golf_purchaser_email', true);
                $company         = get_post_meta($reg_id, '_golf_purchaser_company', true);
                $team_name       = !empty($roster_data['team_name']) ? $roster_data['team_name'] : ($company ?: ($purchaser_name . ' Team'));
                $magic_link      = WP_Charity_Golf_Foursome_Portal::get_magic_link($reg_id);
                $last_reminded   = get_post_meta($reg_id, '_golf_last_roster_reminder_sent', true);

                $incomplete[] = [
                    'reg_id'          => $reg_id,
                    'package_id'      => $pkg_id,
                    'package_name'    => $package['name'] ?? ucfirst($pkg_id),
                    'team_name'       => $team_name,
                    'purchaser_name'  => $purchaser_name,
                    'purchaser_email' => $purchaser_email,
                    'purchaser_phone' => get_post_meta($reg_id, '_golf_purchaser_phone', true),
                    'max_players'     => $max_players,
                    'filled_players'  => $filled_count,
                    'missing_count'   => ($max_players - $filled_count),
                    'magic_link'      => $magic_link,
                    'last_reminded'   => $last_reminded,
                ];
            }
        }

        return $incomplete;
    }

    /**
     * Invalidate transient cached stats for an event
     */
    public static function invalidate_event_stats_cache(int $event_id = 0): void {
        if ($event_id > 0) {
            delete_transient('shotgun_event_stats_' . $event_id);
            delete_transient('shotgun_event_stats_v2_' . $event_id);
        }
        $active_id = self::get_active_event_id();
        if ($active_id && $active_id !== $event_id) {
            delete_transient('shotgun_event_stats_' . $active_id);
            delete_transient('shotgun_event_stats_v2_' . $active_id);
        }
    }

    /**
     * Invalidate cache on registration save
     */
    /**
     * Add 1-Click PDF Receipt Download Row Action in WP-Admin Registrations Table
     *
     * @param array   $actions An array of row action links.
     * @param WP_Post $post    The post object.
     * @return array Modified row actions.
     */
    public static function filter_registration_row_actions(array $actions, WP_Post $post): array {
        if ($post->post_type === 'golf_registration') {
            if (class_exists('WP_Charity_Golf_PDF_Receipt') && Shotgun_Pro_Gate::can_use_pdf_receipts()) {
                $download_url = WP_Charity_Golf_PDF_Receipt::get_pdf_download_url($post->ID);
                $actions['pdf_receipt'] = sprintf(
                    '<a href="%s" target="_blank" title="%s">%s</a>',
                    esc_url($download_url),
                    esc_attr__('Download IRS-compliant 501(c)(3) tax receipt PDF', 'shotgun-golf-pro'),
                    esc_html__('PDF Receipt', 'shotgun-golf-pro')
                );
            }
        }
        return $actions;
    }

    public static function on_registration_save(int $post_id, ?WP_Post $post = null): void {
        $event_id = (int) get_post_meta($post_id, '_golf_event_id', true) ?: self::get_active_event_id();
        self::invalidate_event_stats_cache($event_id);
    }

    /**
     * Invalidate cache on event save
     */
    public static function on_event_save(int $post_id, ?WP_Post $post = null): void {
        self::invalidate_event_stats_cache($post_id);
    }

    /**
     * Invalidate cache on post deletion
     */
    public static function on_post_delete(int $post_id, ?WP_Post $post = null): void {
        $type = $post ? $post->post_type : get_post_type($post_id);
        if ($type === 'golf_registration') {
            $event_id = (int) get_post_meta($post_id, '_golf_event_id', true) ?: self::get_active_event_id();
            self::invalidate_event_stats_cache($event_id);
        } elseif ($type === 'golf_event') {
            self::invalidate_event_stats_cache($post_id);
        }
    }

    /**
     * Register Meta Boxes
     */
    public static function register_meta_boxes(): void {
        add_meta_box('golf_event_details', __('Tournament Configuration', 'shotgun-golf-pro'), [__CLASS__, 'render_event_meta_box'], 'golf_event', 'normal', 'high');
        add_meta_box('golf_event_course_holes', __('Course 18-Hole Par & Yardage Matrix', 'shotgun-golf-pro'), [__CLASS__, 'render_course_holes_meta_box'], 'golf_event', 'normal', 'high');
        add_meta_box('golf_sponsor_details', __('Sponsor Details', 'shotgun-golf-pro'), [__CLASS__, 'render_sponsor_meta_box'], 'golf_sponsor', 'normal', 'high');
        add_meta_box('golf_registration_details', __('Registration & Roster Details', 'shotgun-golf-pro'), [__CLASS__, 'render_registration_meta_box'], 'golf_registration', 'normal', 'high');
    }

    public static function render_event_meta_box(WP_Post $post): void {
        wp_nonce_field('golf_event_meta_nonce', 'golf_event_nonce');
        $date       = get_post_meta($post->ID, '_golf_event_date', true) ?: '2026-09-28';
        $time       = get_post_meta($post->ID, '_golf_event_time', true) ?: '09:00';
        $course     = get_post_meta($post->ID, '_golf_course_name', true) ?: 'Chapel Hills Golf Course';
        $address    = get_post_meta($post->ID, '_golf_course_address', true) ?: '3300 Golf Ridge Blvd, Douglasville, GA 30135';
        $phone      = get_post_meta($post->ID, '_golf_course_phone', true) ?: '(770) 949-0030';
        $map_url    = get_post_meta($post->ID, '_golf_map_embed_url', true) ?: 'https://maps.google.com/maps?q=Chapel+Hills+Golf+Course+Douglasville+GA&t=&z=13&ie=UTF8&iwloc=&output=embed';
        $cap        = get_post_meta($post->ID, '_golf_player_cap', true) ?: '144';
        $status     = get_post_meta($post->ID, '_golf_event_status', true) ?: 'upcoming';
        $givelify   = get_post_meta($post->ID, '_golf_givelify_url', true) ?: '';
        $roster_deadline    = get_post_meta($post->ID, '_golf_roster_deadline', true) ?: '';
        $close_at_dl_raw    = get_post_meta($post->ID, '_golf_close_reg_at_deadline', true);
        $close_at_deadline  = ($close_at_dl_raw === '' || !empty($close_at_dl_raw));
        ?>
        <table class="form-table">
            <tr>
                <th><label for="golf_event_status"><?php esc_html_e('Status', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <select name="golf_event_status" id="golf_event_status">
                        <option value="upcoming" <?php selected($status, 'upcoming'); ?>><?php esc_html_e('Upcoming (Registration Open)', 'shotgun-golf-pro'); ?></option>
                        <option value="closed" <?php selected($status, 'closed'); ?>><?php esc_html_e('Registration Closed (Waitlist/Event Day)', 'shotgun-golf-pro'); ?></option>
                        <option value="completed" <?php selected($status, 'completed'); ?>><?php esc_html_e('Completed (Show Awards & Champions)', 'shotgun-golf-pro'); ?></option>
                    </select>
                </td>
            </tr>
            <tr>
                <th><label for="golf_event_date"><?php esc_html_e('Tournament Date & Time', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <input type="date" name="golf_event_date" id="golf_event_date" value="<?php echo esc_attr($date); ?>">
                    <input type="time" name="golf_event_time" id="golf_event_time" value="<?php echo esc_attr($time); ?>">
                </td>
            </tr>
            <tr>
                <th><label for="golf_roster_deadline"><?php esc_html_e('Registration &amp; Roster Deadline', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <input type="datetime-local" name="golf_roster_deadline" id="golf_roster_deadline" value="<?php echo esc_attr($roster_deadline); ?>" class="regular-text">
                    <p class="description">
                        <?php esc_html_e('Optional custom cut-off deadline for player registration and roster modifications. If left blank, automatically defaults to 72 hours before tournament start.', 'shotgun-golf-pro'); ?>
                    </p>
                    <label style="display:inline-flex; align-items:center; gap:6px; margin-top:8px; font-weight:600; color:#123e25;">
                        <input type="checkbox" name="golf_close_reg_at_deadline" value="1" <?php checked($close_at_deadline, true); ?>>
                        <?php esc_html_e('Automatically close new online registrations when this deadline passes', 'shotgun-golf-pro'); ?>
                    </label>
                </td>
            </tr>
            <tr>
                <th><label for="golf_player_cap"><?php esc_html_e('Maximum Golfer Capacity', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <input type="number" name="golf_player_cap" id="golf_player_cap" value="<?php echo esc_attr($cap); ?>" min="1" max="288">
                    <p class="description"><?php esc_html_e('Standard shotgun start allows up to 144 golfers (36 foursomes across 18 holes).', 'shotgun-golf-pro'); ?></p>
                </td>
            </tr>
            <tr>
                <th><label for="golf_course_name"><?php esc_html_e('Golf Course / Venue', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <input type="text" name="golf_course_name" id="golf_course_name" value="<?php echo esc_attr($course); ?>" class="regular-text">
                </td>
            </tr>
            <tr>
                <th><label for="golf_course_address"><?php esc_html_e('Course Address', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <input type="text" name="golf_course_address" id="golf_course_address" value="<?php echo esc_attr($address); ?>" class="large-text">
                </td>
            </tr>
            <tr>
                <th><label for="golf_course_phone"><?php esc_html_e('Clubhouse Phone', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <input type="text" name="golf_course_phone" id="golf_course_phone" value="<?php echo esc_attr($phone); ?>" class="regular-text">
                </td>
            </tr>
            <tr>
                <th><label for="golf_map_embed_url"><?php esc_html_e('Google Map Embed URL', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <input type="url" name="golf_map_embed_url" id="golf_map_embed_url" value="<?php echo esc_attr($map_url); ?>" class="large-text">
                </td>
            </tr>
            <tr>
                <th><label for="golf_givelify_url"><?php esc_html_e('Direct Givelify URL (Optional)', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <input type="url" name="golf_givelify_url" id="golf_givelify_url" value="<?php echo esc_attr($givelify); ?>" class="large-text" placeholder="https://www.givelify.com/...">
                    <p class="description"><?php esc_html_e('Optional external link for donors wishing to give directly on Givelify without playing or sponsoring.', 'shotgun-golf-pro'); ?></p>
                </td>
            </tr>
            <tr>
                <th colspan="2" style="background:#f1f5f9; padding:12px 10px; border-top:1px solid #cbd5e1; border-bottom:1px solid #cbd5e1;">
                    <strong style="color:#0f172a; font-size:14px;"><?php esc_html_e('Appearance, Logo &amp; Brand Colors', 'shotgun-golf-pro'); ?></strong>
                </th>
            </tr>
            <?php 
            $colors       = self::get_event_colors($post->ID);
            $org_logo_url = get_post_meta($post->ID, '_golf_org_logo_url', true);
            ?>
            <tr>
                <th><label for="golf_org_logo_url"><?php esc_html_e('Organization / Tournament Logo', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <div class="sgp-logo-uploader-wrap" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                        <input type="url" name="golf_org_logo_url" id="golf_org_logo_url" value="<?php echo esc_url($org_logo_url); ?>" class="regular-text sgp-logo-url-input" placeholder="https://example.org/wp-content/uploads/logo.png">
                        <button type="button" class="button button-secondary sgp-btn-upload-logo" onclick="if(window.sgpOpenLogoUploader) window.sgpOpenLogoUploader(this);">
                            <span class="dashicons dashicons-format-image" style="margin-top:3px;"></span> <?php esc_html_e('Upload / Select Logo', 'shotgun-golf-pro'); ?>
                        </button>
                        <button type="button" class="button sgp-btn-clear-logo" onclick="if(window.sgpClearLogoUploader) window.sgpClearLogoUploader(this);" style="<?php echo empty($org_logo_url) ? 'display:none;' : ''; ?>">
                            <?php esc_html_e('Remove', 'shotgun-golf-pro'); ?>
                        </button>
                        <div class="sgp-logo-preview-box" style="<?php echo empty($org_logo_url) ? 'display:none;' : 'display:inline-flex;'; ?> align-items:center; justify-content:center; background:#0f172a; padding:8px 14px; border-radius:6px; border:1px solid #cbd5e1;">
                            <img src="<?php echo esc_url($org_logo_url); ?>" alt="" style="max-height:52px; max-width:220px; width:auto; height:auto; display:block;">
                        </div>
                    </div>
                    <p class="description">
                        <?php esc_html_e('Displayed prominently on the Tournament Hero, Checkout Modal, Volunteer Kiosk, Captain Portal, and Official Emails. Leaves fallback to Global Organization Logo in Settings if blank.', 'shotgun-golf-pro'); ?><br>
                        <strong><?php esc_html_e('Recommended:', 'shotgun-golf-pro'); ?></strong> <?php esc_html_e('400 × 100 px (horizontal lockup) or 300 × 300 px (square crest). Transparent PNG or SVG works best on dark hero banners. You can crop PNG/JPG images directly after selecting.', 'shotgun-golf-pro'); ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th><label for="golf_primary_color"><?php esc_html_e('Primary Brand Color', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <input type="color" name="golf_primary_color" id="golf_primary_color" value="<?php echo esc_attr($colors['primary']); ?>" style="vertical-align:middle; width:48px; height:36px; padding:0; border:1px solid #cbd5e1; border-radius:4px; cursor:pointer;">
                    <code style="margin-left:8px;"><?php echo esc_html($colors['primary']); ?></code>
                    <p class="description"><?php esc_html_e('Primary tournament header, main action buttons, and active kiosk indicators (Default: Masters Pine #123e25).', 'shotgun-golf-pro'); ?></p>
                </td>
            </tr>
            <tr>
                <th><label for="golf_accent_color"><?php esc_html_e('Championship Accent Color', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <input type="color" name="golf_accent_color" id="golf_accent_color" value="<?php echo esc_attr($colors['accent']); ?>" style="vertical-align:middle; width:48px; height:36px; padding:0; border:1px solid #cbd5e1; border-radius:4px; cursor:pointer;">
                    <code style="margin-left:8px;"><?php echo esc_html($colors['accent']); ?></code>
                    <p class="description"><?php esc_html_e('Accent badges, starting hole badges, and countdown timer accents (Default: Championship Gold #c99738).', 'shotgun-golf-pro'); ?></p>
                </td>
            </tr>
            <?php
            $hero_bg      = self::get_hero_background_config($post->ID);
            $hero_bg_url  = $hero_bg['bg_url'];
            $hero_opacity = $hero_bg['opacity'];
            $cobrand_on   = !empty(get_post_meta($post->ID, '_golf_enable_title_cobrand', true));
            $cobrand_name = (string) get_post_meta($post->ID, '_golf_title_sponsor_name_override', true);
            $cobrand_logo = (string) get_post_meta($post->ID, '_golf_title_sponsor_logo_override', true);
            ?>
            <tr>
                <th><label for="golf_hero_bg_url"><?php esc_html_e('Hero Background Course Image', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <div class="sgp-logo-uploader-wrap" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                        <input type="url" name="golf_hero_bg_url" id="golf_hero_bg_url" value="<?php echo esc_url($hero_bg_url); ?>" class="regular-text sgp-logo-url-input" placeholder="https://example.org/wp-content/uploads/course-18th-hole.jpg">
                        <button type="button" class="button button-secondary sgp-btn-upload-logo" onclick="if(window.sgpOpenLogoUploader) window.sgpOpenLogoUploader(this);">
                            <span class="dashicons dashicons-format-image" style="margin-top:3px;"></span> <?php esc_html_e('Upload / Select Photo', 'shotgun-golf-pro'); ?>
                        </button>
                        <button type="button" class="button sgp-btn-clear-logo" onclick="if(window.sgpClearLogoUploader) window.sgpClearLogoUploader(this);" style="<?php echo empty($hero_bg_url) ? 'display:none;' : ''; ?>">
                            <?php esc_html_e('Remove', 'shotgun-golf-pro'); ?>
                        </button>
                        <div class="sgp-logo-preview-box" style="<?php echo empty($hero_bg_url) ? 'display:none;' : 'display:inline-flex;'; ?> align-items:center; justify-content:center; background:#0f172a; padding:4px; border-radius:6px; border:1px solid #cbd5e1;">
                            <img src="<?php echo esc_url($hero_bg_url); ?>" alt="" style="max-height:52px; max-width:160px; width:auto; height:auto; display:block; object-fit:cover; border-radius:4px;">
                        </div>
                    </div>
                    <p class="description">
                        <?php esc_html_e('Optional aerial or 18th-hole photo for the Tournament Hero banner. Falls back to the default Masters Pine background when blank.', 'shotgun-golf-pro'); ?><br>
                        <strong><?php esc_html_e('Recommended:', 'shotgun-golf-pro'); ?></strong> <?php esc_html_e('1920 × 800 px landscape JPG or WebP.', 'shotgun-golf-pro'); ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th><label for="golf_hero_overlay_opacity"><?php esc_html_e('Hero Contrast Overlay Opacity', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <div style="display:flex; align-items:center; gap:12px;">
                        <input type="range" name="golf_hero_overlay_opacity" id="golf_hero_overlay_opacity" min="40" max="85" step="5" value="<?php echo esc_attr($hero_opacity); ?>" oninput="document.getElementById('golf_hero_opacity_val').textContent = this.value + '%';" style="width:220px;">
                        <strong id="golf_hero_opacity_val" style="min-width:44px; font-family:monospace;"><?php echo esc_html($hero_opacity); ?>%</strong>
                    </div>
                    <p class="description"><?php esc_html_e('Controls the dark Masters Pine / Slate gradient scrim over the hero photo (40%–85%) to keep white &amp; gold typography WCAG AA readable.', 'shotgun-golf-pro'); ?></p>
                </td>
            </tr>
            <tr>
                <th><label for="golf_enable_title_cobrand"><?php esc_html_e('Title Sponsor Co-Branding Lockup', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <?php if (class_exists('Shotgun_Pro_Gate') && !Shotgun_Pro_Gate::is_premium_active()) : ?>
                        <label style="opacity:0.65;">
                            <input type="checkbox" disabled>
                            <strong><?php esc_html_e('Display "Presented by [Title Sponsor]" co-branded header lockup', 'shotgun-golf-pro'); ?></strong>
                            <span style="display:inline-block; background:#c99738; color:#0d2818; font-size:10px; font-weight:800; padding:2px 6px; border-radius:3px; margin-left:6px;">PRO</span>
                        </label>
                        <p class="description"><a href="<?php echo esc_url(Shotgun_Pro_Gate::get_upgrade_url()); ?>" style="font-weight:700; color:#123e25;"><?php esc_html_e('Upgrade to Shotgun Golf Pro to unlock Title Sponsor Co-Branding across Hero, Kiosk, TV Leaderboard & FastPass →', 'shotgun-golf-pro'); ?></a></p>
                    <?php else : ?>
                        <label>
                            <input type="checkbox" name="golf_enable_title_cobrand" id="golf_enable_title_cobrand" value="1" <?php checked($cobrand_on, true); ?>>
                            <strong><?php esc_html_e('Display Title Sponsor Co-Branding Lockup ("Presented by...")', 'shotgun-golf-pro'); ?></strong>
                        </label>
                        <p class="description"><?php esc_html_e('Automatically pairs your Organization Logo with your active Title Tier Sponsor across the Tournament Hero, Kiosk Header, TV Leaderboard, Captain FastPass, and Confirmation Emails.', 'shotgun-golf-pro'); ?></p>
                        <div style="margin-top:10px; display:flex; flex-direction:column; gap:8px; max-width:540px;">
                            <input type="text" name="golf_title_sponsor_name_override" value="<?php echo esc_attr($cobrand_name); ?>" class="regular-text" placeholder="<?php esc_attr_e('Optional Manual Title Sponsor Name Override', 'shotgun-golf-pro'); ?>">
                            <div class="sgp-logo-uploader-wrap" style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                                <input type="url" name="golf_title_sponsor_logo_override" value="<?php echo esc_url($cobrand_logo); ?>" class="regular-text sgp-logo-url-input" placeholder="<?php esc_attr_e('Optional Manual Title Sponsor Logo URL Override', 'shotgun-golf-pro'); ?>">
                                <button type="button" class="button button-secondary sgp-btn-upload-logo" onclick="if(window.sgpOpenLogoUploader) window.sgpOpenLogoUploader(this);">
                                    <?php esc_html_e('Select Logo', 'shotgun-golf-pro'); ?>
                                </button>
                                <button type="button" class="button sgp-btn-clear-logo" onclick="if(window.sgpClearLogoUploader) window.sgpClearLogoUploader(this);" style="<?php echo empty($cobrand_logo) ? 'display:none;' : ''; ?>">
                                    <?php esc_html_e('Remove', 'shotgun-golf-pro'); ?>
                                </button>
                            </div>
                        </div>
                    <?php endif; ?>
                </td>
            </tr>

            <tr>
                <th colspan="2" style="background:#f1f5f9; padding:12px 10px; border-top:1px solid #cbd5e1; border-bottom:1px solid #cbd5e1;">
                    <strong style="color:#0f172a; font-size:14px;"><?php esc_html_e('Mulligan & Raffle Super Pack Upsell', 'shotgun-golf-pro'); ?></strong>
                </th>
            </tr>
            <?php 
            $upsell = self::get_event_upsell_config($post->ID);
            ?>
            <tr>
                <th><label for="golf_enable_mulligan_upsell"><?php esc_html_e('Enable Super Ticket Upsell', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <label>
                        <input type="checkbox" name="golf_enable_mulligan_upsell" id="golf_enable_mulligan_upsell" value="1" <?php checked($upsell['enabled'], true); ?>>
                        <strong><?php esc_html_e('Display Super Ticket add-on bundle directly in checkout modal', 'shotgun-golf-pro'); ?></strong>
                    </label>
                    <p class="description"><?php esc_html_e('High-converting bundle proven to increase average fundraising donation per golfer.', 'shotgun-golf-pro'); ?></p>
                </td>
            </tr>
            <tr>
                <th><label for="golf_upsell_title"><?php esc_html_e('Super Ticket Title', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <input type="text" name="golf_upsell_title" id="golf_upsell_title" value="<?php echo esc_attr($upsell['title']); ?>" class="regular-text">
                </td>
            </tr>
            <tr>
                <th><label for="golf_upsell_price"><?php esc_html_e('Bundle Price ($)', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <input type="number" step="0.01" name="golf_upsell_price" id="golf_upsell_price" value="<?php echo esc_attr(number_format($upsell['price'], 2, '.', '')); ?>" style="width:100px;">
                    <span class="description"><?php esc_html_e('e.g. 40.00', 'shotgun-golf-pro'); ?></span>
                </td>
            </tr>
            <tr>
                <th><label><?php esc_html_e('Included Items', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <label style="margin-right:15px;">
                        <input type="number" name="golf_upsell_mulligans" value="<?php echo esc_attr($upsell['mulligans']); ?>" min="0" max="20" style="width:65px;">
                        <?php esc_html_e('Mulligans Included', 'shotgun-golf-pro'); ?>
                    </label>
                    <label>
                        <input type="number" name="golf_upsell_raffles" value="<?php echo esc_attr($upsell['raffles']); ?>" min="0" max="50" style="width:65px;">
                        <?php esc_html_e('Raffle Tickets Included', 'shotgun-golf-pro'); ?>
                    </label>
                </td>
            </tr>
            <?php
            $event_addons = self::get_event_addons($post->ID);
            ?>
            <tr>
                <th><label><?php esc_html_e('Custom Add-Ons & Contests', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:6px; padding:10px 14px; margin-bottom:8px;">
                        <?php foreach ($event_addons as $ea) : ?>
                            <?php if (!isset($ea['enabled']) || !empty($ea['enabled'])) : ?>
                                <span style="display:inline-block; background:#ffffff; border:1px solid #cbd5e1; border-radius:4px; padding:4px 10px; margin:2px 6px 2px 0; font-size:12px;">
                                    <strong><?php echo esc_html($ea['title'] ?? ''); ?></strong>
                                    <span style="color:#123e25; font-weight:700;">($<?php echo esc_html(number_format(floatval($ea['price'] ?? 0), 2)); ?>)</span>
                                </span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=golf-packages&event_id=' . $post->ID . '#golfAddonsSection')); ?>" class="button button-secondary">
                        <span class="dashicons dashicons-plus-alt2" style="margin-top:4px;"></span> <?php esc_html_e('Edit Add-Ons, Contests & Perks in Pricing Builder', 'shotgun-golf-pro'); ?>
                    </a>
                    <p class="description"><?php esc_html_e('Edit Mulligan/Raffle pricing or add custom offerings like Putting Contests, T-Shirts, and Banquet Guest Tickets.', 'shotgun-golf-pro'); ?></p>
                </td>
            </tr>

            <tr>
                <th colspan="2" style="background:#f1f5f9; padding:12px 10px; border-top:1px solid #cbd5e1; border-bottom:1px solid #cbd5e1;">
                    <strong style="color:#0f172a; font-size:14px;"><?php esc_html_e('Liability Waiver & Course Rules Agreement', 'shotgun-golf-pro'); ?></strong>
                </th>
            </tr>
            <?php 
            $waiver = self::get_event_waiver_config($post->ID);
            ?>
            <tr>
                <th><label for="golf_require_waiver"><?php esc_html_e('Require Waiver Checkbox', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <label>
                        <input type="checkbox" name="golf_require_waiver" id="golf_require_waiver" value="1" <?php checked($waiver['required'], true); ?>>
                        <strong><?php esc_html_e('Mandatory agreement before payment can be processed', 'shotgun-golf-pro'); ?></strong>
                    </label>
                    <p class="description"><?php esc_html_e('Protects tournament committee and host golf course from liability & cart damage claims.', 'shotgun-golf-pro'); ?></p>
                </td>
            </tr>
            <tr>
                <th><label for="golf_waiver_text"><?php esc_html_e('Waiver & Release Terms', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <textarea name="golf_waiver_text" id="golf_waiver_text" rows="3" class="large-text"><?php echo esc_textarea($waiver['text']); ?></textarea>
                </td>
            </tr>

            <tr>
                <th colspan="2" style="background:#f1f5f9; padding:12px 10px; border-top:1px solid #cbd5e1; border-bottom:1px solid #cbd5e1;">
                    <strong style="color:#0f172a; font-size:14px;"><?php esc_html_e('Tournament Apparel & Banquet Catering Preferences', 'shotgun-golf-pro'); ?></strong>
                </th>
            </tr>
            <?php 
            $apparel = self::get_event_apparel_config($post->ID);
            $dietary = self::get_event_dietary_config($post->ID);
            ?>
            <tr>
                <th><label><?php esc_html_e('Apparel / Shirt Options', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <fieldset>
                        <legend class="screen-reader-text"><span><?php esc_html_e('Tournament Apparel Mode', 'shotgun-golf-pro'); ?></span></legend>
                        <label style="display:block; margin-bottom:8px;">
                            <input type="radio" name="golf_apparel_mode" value="included" <?php checked($apparel['mode'], 'included'); ?>>
                            <strong><?php esc_html_e('Included in Entry Fee', 'shotgun-golf-pro'); ?></strong>
                            <span class="description" style="display:block; margin-left:24px;"><?php esc_html_e('Complimentary polo provided to every registered golfer; sizing selector shown in checkout & Captain Portal.', 'shotgun-golf-pro'); ?></span>
                        </label>
                        <label style="display:block; margin-bottom:8px;">
                            <input type="radio" name="golf_apparel_mode" value="addon" <?php checked($apparel['mode'], 'addon'); ?>>
                            <strong><?php esc_html_e('Optional Add-On Purchase', 'shotgun-golf-pro'); ?></strong>
                            <span class="description" style="display:block; margin-left:24px;"><?php esc_html_e('Golfers can choose to purchase an official polo during registration or leave unchecked.', 'shotgun-golf-pro'); ?></span>
                        </label>
                        <label style="display:block; margin-bottom:8px;">
                            <input type="radio" name="golf_apparel_mode" value="none" <?php checked($apparel['mode'], 'none'); ?>>
                            <strong><?php esc_html_e('No Apparel Offered', 'shotgun-golf-pro'); ?></strong>
                            <span class="description" style="display:block; margin-left:24px;"><?php esc_html_e('Hide polo shirt sizing selectors completely to shorten registration cards and mobile screens.', 'shotgun-golf-pro'); ?></span>
                        </label>
                    </fieldset>
                </td>
            </tr>
            <tr>
                <th><label for="golf_apparel_title"><?php esc_html_e('Apparel Item Title', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <input type="text" name="golf_apparel_title" id="golf_apparel_title" value="<?php echo esc_attr($apparel['title']); ?>" class="regular-text">
                    <p class="description"><?php esc_html_e('e.g. Official Tournament Polo or Masters Commemorative Windbreaker', 'shotgun-golf-pro'); ?></p>
                </td>
            </tr>
            <tr>
                <th><label for="golf_apparel_price"><?php esc_html_e('Add-On Apparel Price ($)', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <input type="number" step="0.01" name="golf_apparel_price" id="golf_apparel_price" value="<?php echo esc_attr(number_format($apparel['price'], 2, '.', '')); ?>" style="width:100px;">
                    <span class="description"><?php esc_html_e('Price per shirt when Optional Add-On mode is selected (e.g. 35.00).', 'shotgun-golf-pro'); ?></span>
                </td>
            </tr>
            <tr>
                <th><label for="golf_collect_dietary"><?php esc_html_e('Banquet Catering & Dietary Needs', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <label>
                        <input type="checkbox" name="golf_collect_dietary" id="golf_collect_dietary" value="1" <?php checked($dietary['enabled'], true); ?>>
                        <strong><?php esc_html_e('Collect player dietary restrictions & allergy notes (Standard, Vegetarian, Vegan, Gluten-Free, Allergies)', 'shotgun-golf-pro'); ?></strong>
                    </label>
                    <p class="description"><?php esc_html_e('Uncheck if your tournament does not include a luncheon or dinner banquet to streamline mobile registration.', 'shotgun-golf-pro'); ?></p>
                </td>
            </tr>

            <tr>
                <th colspan="2" style="background:#f1f5f9; padding:12px 10px; border-top:1px solid #cbd5e1; border-bottom:1px solid #cbd5e1;">
                    <strong style="color:#0f172a; font-size:14px;"><?php esc_html_e('Organizer & Committee Email Notifications', 'shotgun-golf-pro'); ?></strong>
                </th>
            </tr>
            <tr>
                <th><label for="golf_notification_emails"><?php esc_html_e('Committee Notification Emails', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <textarea name="golf_notification_emails" id="golf_notification_emails" rows="2" class="large-text" placeholder="director@charity.org, committee@charity.org, sponsors@charity.org"><?php echo esc_textarea(get_post_meta($post->ID, '_golf_notification_emails', true)); ?></textarea>
                    <p class="description"><?php esc_html_e('Optional event override: enter comma-separated emails to receive instant alert notices when players or corporate sponsors register for this event. Leave blank to use global settings.', 'shotgun-golf-pro'); ?></p>
                </td>
            </tr>
        </table>
        <?php
    }

    public static function render_course_holes_meta_box(WP_Post $post): void {
        $holes = class_exists('WP_Charity_Golf_Live_Scoring')
            ? WP_Charity_Golf_Live_Scoring::get_course_holes($post->ID)
            : [];
        if (empty($holes) || count($holes) !== 18) {
            $holes = class_exists('WP_Charity_Golf_Live_Scoring')
                ? WP_Charity_Golf_Live_Scoring::get_default_course_holes()
                : [];
        }
        $front9 = array_slice($holes, 0, 9);
        $back9  = array_slice($holes, 9, 9);
        ?>
        <div class="sgp-course-holes-wrap" style="padding:10px 0;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px; flex-wrap:wrap; gap:10px;">
                <p class="description" style="margin:0; font-size:13px;">
                    <?php esc_html_e('Define the official 18-hole scorecard for this tournament course. Used in live mobile scoring, tie-breaker retrogression, and Clubhouse TV leaderboard.', 'shotgun-golf-pro'); ?>
                </p>
                <button type="button" class="button button-secondary" id="btnResetPar72" style="font-weight:600;">
                    <?php esc_html_e('Reset to Standard Par 72 Preset', 'shotgun-golf-pro'); ?>
                </button>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:20px;">
                <!-- Front 9 -->
                <div style="background:#f8fafc; border:1px solid #cbd5e1; border-radius:8px; padding:12px;">
                    <h4 style="margin:0 0 10px; color:#123e25; font-size:14px; font-weight:700;"><?php esc_html_e('Front Nine (Holes 1 – 9)', 'shotgun-golf-pro'); ?></h4>
                    <table class="widefat striped" style="border:none;">
                        <thead>
                            <tr>
                                <th style="width:50px;"><?php esc_html_e('Hole', 'shotgun-golf-pro'); ?></th>
                                <th><?php esc_html_e('Par', 'shotgun-golf-pro'); ?></th>
                                <th><?php esc_html_e('Handicap (HCP)', 'shotgun-golf-pro'); ?></th>
                                <th><?php esc_html_e('Yardage', 'shotgun-golf-pro'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($front9 as $h): ?>
                                <tr>
                                    <td><strong>#<?php echo esc_html($h['hole']); ?></strong></td>
                                    <td>
                                        <select name="golf_course_holes[<?php echo esc_attr($h['hole']); ?>][par]" class="sgp-hole-par" data-nine="front" style="width:70px;">
                                            <option value="3" <?php selected($h['par'], 3); ?>>3</option>
                                            <option value="4" <?php selected($h['par'], 4); ?>>4</option>
                                            <option value="5" <?php selected($h['par'], 5); ?>>5</option>
                                            <option value="6" <?php selected($h['par'], 6); ?>>6</option>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="number" min="1" max="18" name="golf_course_holes[<?php echo esc_attr($h['hole']); ?>][hcp]" value="<?php echo esc_attr($h['hcp']); ?>" style="width:65px;">
                                    </td>
                                    <td>
                                        <input type="number" min="50" max="750" name="golf_course_holes[<?php echo esc_attr($h['hole']); ?>][yards]" value="<?php echo esc_attr($h['yards']); ?>" class="sgp-hole-yards" data-nine="front" style="width:80px;"> yds
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr style="background:#e2e8f0; font-weight:bold;">
                                <td><?php esc_html_e('OUT', 'shotgun-golf-pro'); ?></td>
                                <td id="sgpFrontPar">Par --</td>
                                <td>--</td>
                                <td id="sgpFrontYards">-- yds</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <!-- Back 9 -->
                <div style="background:#f8fafc; border:1px solid #cbd5e1; border-radius:8px; padding:12px;">
                    <h4 style="margin:0 0 10px; color:#123e25; font-size:14px; font-weight:700;"><?php esc_html_e('Back Nine (Holes 10 – 18)', 'shotgun-golf-pro'); ?></h4>
                    <table class="widefat striped" style="border:none;">
                        <thead>
                            <tr>
                                <th style="width:50px;"><?php esc_html_e('Hole', 'shotgun-golf-pro'); ?></th>
                                <th><?php esc_html_e('Par', 'shotgun-golf-pro'); ?></th>
                                <th><?php esc_html_e('Handicap (HCP)', 'shotgun-golf-pro'); ?></th>
                                <th><?php esc_html_e('Yardage', 'shotgun-golf-pro'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($back9 as $h): ?>
                                <tr>
                                    <td><strong>#<?php echo esc_html($h['hole']); ?></strong></td>
                                    <td>
                                        <select name="golf_course_holes[<?php echo esc_attr($h['hole']); ?>][par]" class="sgp-hole-par" data-nine="back" style="width:70px;">
                                            <option value="3" <?php selected($h['par'], 3); ?>>3</option>
                                            <option value="4" <?php selected($h['par'], 4); ?>>4</option>
                                            <option value="5" <?php selected($h['par'], 5); ?>>5</option>
                                            <option value="6" <?php selected($h['par'], 6); ?>>6</option>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="number" min="1" max="18" name="golf_course_holes[<?php echo esc_attr($h['hole']); ?>][hcp]" value="<?php echo esc_attr($h['hcp']); ?>" style="width:65px;">
                                    </td>
                                    <td>
                                        <input type="number" min="50" max="750" name="golf_course_holes[<?php echo esc_attr($h['hole']); ?>][yards]" value="<?php echo esc_attr($h['yards']); ?>" class="sgp-hole-yards" data-nine="back" style="width:80px;"> yds
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr style="background:#e2e8f0; font-weight:bold;">
                                <td><?php esc_html_e('IN', 'shotgun-golf-pro'); ?></td>
                                <td id="sgpBackPar">Par --</td>
                                <td>--</td>
                                <td id="sgpBackYards">-- yds</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <!-- Total Card Summary -->
            <div style="margin-top:14px; background:#123e25; color:#ffffff; padding:12px 18px; border-radius:8px; display:flex; justify-content:space-between; align-items:center;">
                <span style="font-size:15px; font-weight:700;">
                    <?php esc_html_e('Official Course Total:', 'shotgun-golf-pro'); ?> 
                    <span id="sgpTotalParSummary" style="color:#c99738; margin-left:8px;">Par 72</span> &bull; 
                    <span id="sgpTotalYardsSummary" style="color:#ffffff; margin-left:4px;">-- Yards</span>
                </span>
                <span style="font-size:13px; opacity:0.85;">
                    <?php esc_html_e('USGA Retrogression tie-breaker enabled', 'shotgun-golf-pro'); ?>
                </span>
            </div>
        </div>
        <?php
    }

    public static function render_sponsor_meta_box(WP_Post $post): void {
        wp_nonce_field('golf_sponsor_meta_nonce', 'golf_sponsor_nonce');
        $event_id = get_post_meta($post->ID, '_golf_event_id', true);
        $tier     = get_post_meta($post->ID, '_golf_sponsor_tier', true) ?: 'gold';
        $website  = get_post_meta($post->ID, '_golf_sponsor_website', true) ?: '';
        $order    = get_post_meta($post->ID, '_golf_sponsor_priority', true) ?: '10';

        $events = get_posts(['post_type' => 'golf_event', 'posts_per_page' => -1]);
        ?>
        <table class="form-table">
            <tr>
                <th><label for="golf_event_id"><?php esc_html_e('Assigned Tournament', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <select name="golf_event_id" id="golf_event_id">
                        <?php foreach ($events as $ev): ?>
                            <option value="<?php echo esc_attr($ev->ID); ?>" <?php selected($event_id, $ev->ID); ?>><?php echo esc_html($ev->post_title); ?></option>
                        <?php endforeach; ?>
                    </select>
                </td>
            </tr>
            <tr>
                <th><label for="golf_sponsor_tier"><?php esc_html_e('Sponsorship Tier', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <select name="golf_sponsor_tier" id="golf_sponsor_tier">
                        <option value="title" <?php selected($tier, 'title'); ?>><?php esc_html_e('Title Sponsor ($3,000)', 'shotgun-golf-pro'); ?></option>
                        <option value="gold" <?php selected($tier, 'gold'); ?>><?php esc_html_e('Gold Sponsor ($750)', 'shotgun-golf-pro'); ?></option>
                        <option value="silver" <?php selected($tier, 'silver'); ?>><?php esc_html_e('Silver Sponsor ($600)', 'shotgun-golf-pro'); ?></option>
                        <option value="bronze" <?php selected($tier, 'bronze'); ?>><?php esc_html_e('Bronze Sponsor ($500)', 'shotgun-golf-pro'); ?></option>
                        <?php if (in_array($tier, ['diamond', 'crimson', 'cream'], true)): ?>
                            <option value="diamond" <?php selected($tier, 'diamond'); ?>><?php esc_html_e('Diamond Sponsor ($750) [Legacy]', 'shotgun-golf-pro'); ?></option>
                            <option value="crimson" <?php selected($tier, 'crimson'); ?>><?php esc_html_e('Crimson Sponsor ($600) [Legacy]', 'shotgun-golf-pro'); ?></option>
                            <option value="cream" <?php selected($tier, 'cream'); ?>><?php esc_html_e('Cream Sponsor ($500) [Legacy]', 'shotgun-golf-pro'); ?></option>
                        <?php endif; ?>
                    </select>
                </td>
            </tr>
            <tr>
                <th><label for="golf_sponsor_website"><?php esc_html_e('Company Website URL', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <input type="url" name="golf_sponsor_website" id="golf_sponsor_website" value="<?php echo esc_attr($website); ?>" class="large-text">
                </td>
            </tr>
            <tr>
                <th><label for="golf_sponsor_priority"><?php esc_html_e('Display Priority', 'shotgun-golf-pro'); ?></label></th>
                <td>
                    <input type="number" name="golf_sponsor_priority" id="golf_sponsor_priority" value="<?php echo esc_attr($order); ?>">
                    <p class="description"><?php esc_html_e('Lower numbers display first within the tier.', 'shotgun-golf-pro'); ?></p>
                </td>
            </tr>
        </table>
        <?php
    }

    public static function render_registration_meta_box(WP_Post $post): void {
        wp_nonce_field('golf_registration_meta_nonce', 'golf_registration_nonce');
        $package      = get_post_meta($post->ID, '_golf_package_id', true);
        $amount       = get_post_meta($post->ID, '_golf_amount_paid', true) ?: get_post_meta($post->ID, '_golf_total_amount', true);
        $status       = get_post_meta($post->ID, '_golf_payment_status', true) ?: 'pending_check';
        $stripe_id    = get_post_meta($post->ID, '_golf_stripe_intent_id', true);
        $purchaser    = get_post_meta($post->ID, '_golf_purchaser_name', true);
        $email        = get_post_meta($post->ID, '_golf_purchaser_email', true);
        $phone        = get_post_meta($post->ID, '_golf_purchaser_phone', true);
        $company      = get_post_meta($post->ID, '_golf_purchaser_company', true);
        $roster       = get_post_meta($post->ID, '_golf_roster_data', true);
        $mulligans    = self::get_registration_mulligans($post->ID);
        $raffles      = self::get_registration_raffles($post->ID);
        $starting_hole= get_post_meta($post->ID, '_golf_starting_hole', true);
        $checked_in   = (bool) get_post_meta($post->ID, '_golf_checked_in', true);
        $pay_method   = get_post_meta($post->ID, '_golf_payment_method', true) ?: 'check';
        $check_number = get_post_meta($post->ID, '_golf_check_number', true);
        $received_at  = get_post_meta($post->ID, '_golf_payment_received_at', true);
        $receipt_at   = get_post_meta($post->ID, '_golf_receipt_sent_at', true);
        $receipt_to   = get_post_meta($post->ID, '_golf_receipt_sent_to', true);
        $is_paid      = in_array($status, ['paid', 'completed', 'succeeded'], true);
        ?>
        <div style="padding:14px; background:#f9fafb; border:1px solid #e5e7eb; border-radius:6px; margin-bottom:18px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px; padding-bottom:10px; border-bottom:1px solid #e5e7eb;">
                <div>
                    <strong style="font-size:15px; color:#111827;"><?php esc_html_e('Package / Tier:', 'shotgun-golf-pro'); ?></strong> 
                    <span class="badge" style="background:#1e3a8a; color:#fff; padding:3px 8px; border-radius:4px; font-weight:700;"><?php echo esc_html(strtoupper($package)); ?></span>
                    &nbsp;&bull;&nbsp;
                    <strong style="font-size:15px; color:#111827;"><?php esc_html_e('Amount:', 'shotgun-golf-pro'); ?></strong> 
                    <span style="font-size:16px; font-weight:800; color:#047857;">$<?php echo esc_html(number_format((float)$amount, 2)); ?></span>
                </div>
                <div>
                    <span class="badge" style="background:<?php echo $is_paid ? '#166534' : '#92400e'; ?>; color:#fff; padding:4px 10px; border-radius:12px; font-weight:700; font-size:12px;">
                        <?php echo $is_paid ? '✓ ' . esc_html__('PAID IN FULL', 'shotgun-golf-pro') : '⏳ ' . esc_html__('PAYMENT DUE', 'shotgun-golf-pro'); ?>
                    </span>
                </div>
            </div>

            <p style="margin:6px 0;"><strong><?php esc_html_e('Purchaser:', 'shotgun-golf-pro'); ?></strong> <?php echo esc_html($purchaser); ?> (<?php echo esc_html($email); ?> - <?php echo esc_html($phone); ?>) <?php if ($company): ?>| <strong><?php esc_html_e('Company:', 'shotgun-golf-pro'); ?></strong> <?php echo esc_html($company); ?><?php endif; ?></p>
            <p style="margin:6px 0;"><strong><?php esc_html_e('Payment Method:', 'shotgun-golf-pro'); ?></strong> <code><?php echo esc_html(strtoupper($pay_method)); ?></code> <?php if ($stripe_id): ?>| <strong><?php esc_html_e('Stripe Ref:', 'shotgun-golf-pro'); ?></strong> <code><?php echo esc_html($stripe_id); ?></code><?php endif; ?></p>

            <!-- Editable Payment & Check Clearance Section -->
            <div style="background:#ffffff; border:1px solid #d1d5db; border-radius:6px; padding:12px 14px; margin:12px 0;">
                <h4 style="margin:0 0 8px; font-size:13px; color:#374151; text-transform:uppercase; letter-spacing:0.5px;"><?php esc_html_e('Payment Reconciliation & Tax Substantiation', 'shotgun-golf-pro'); ?></h4>
                <div style="display:flex; flex-wrap:wrap; gap:16px; align-items:center;">
                    <div>
                        <label for="golf_payment_status"><strong><?php esc_html_e('Payment Status:', 'shotgun-golf-pro'); ?></strong></label><br>
                        <select name="golf_payment_status" id="golf_payment_status" style="margin-top:2px;">
                            <option value="paid" <?php selected($is_paid, true); ?>><?php esc_html_e('Paid / Cleared in Full', 'shotgun-golf-pro'); ?></option>
                            <option value="pending_check" <?php selected($status === 'pending_check', true); ?>><?php esc_html_e('Pending Check Payment', 'shotgun-golf-pro'); ?></option>
                            <option value="pending" <?php selected($status === 'pending', true); ?>><?php esc_html_e('Pending Online Settlement', 'shotgun-golf-pro'); ?></option>
                            <option value="cancelled" <?php selected($status === 'cancelled', true); ?>><?php esc_html_e('Cancelled / Refunded', 'shotgun-golf-pro'); ?></option>
                        </select>
                    </div>

                    <div>
                        <label for="golf_check_number"><strong><?php esc_html_e('Check # / Reference:', 'shotgun-golf-pro'); ?></strong></label><br>
                        <input type="text" name="golf_check_number" id="golf_check_number" value="<?php echo esc_attr($check_number); ?>" placeholder="<?php esc_attr_e('e.g. Check #1042', 'shotgun-golf-pro'); ?>" style="margin-top:2px; width:160px;">
                    </div>

                    <div>
                        <label><strong><?php esc_html_e('Tax Receipt Dispatch:', 'shotgun-golf-pro'); ?></strong></label><br>
                        <button type="button" class="button btn-resend-tax-receipt" data-id="<?php echo esc_attr($post->ID); ?>" style="margin-top:2px;">
                            ✉ <?php esc_html_e('Send / Resend 501(c)(3) Receipt Email', 'shotgun-golf-pro'); ?>
                        </button>
                    </div>

                    <div>
                        <label><strong><?php esc_html_e('PDF Receipt:', 'shotgun-golf-pro'); ?></strong></label><br>
                        <?php if (class_exists('WP_Charity_Golf_PDF_Receipt') && Shotgun_Pro_Gate::can_use_pdf_receipts()) : ?>
                            <a href="<?php echo esc_url(WP_Charity_Golf_PDF_Receipt::get_pdf_download_url($post->ID)); ?>" target="_blank" class="button" style="margin-top:2px;">
                                <span class="dashicons dashicons-pdf" style="margin-top:4px; color:#b91c1c;"></span> <?php esc_html_e('Download PDF Tax Receipt', 'shotgun-golf-pro'); ?>
                            </a>
                        <?php else : ?>
                            <a href="<?php echo esc_url(Shotgun_Pro_Gate::get_upgrade_url()); ?>" class="button" style="margin-top:2px;">
                                <span class="dashicons dashicons-lock" style="margin-top:4px; color:#c99738;"></span> <?php esc_html_e('Upgrade to Pro for PDF Tax Receipts', 'shotgun-golf-pro'); ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

                <div style="margin-top:10px; font-size:12px; color:#4b5563;">
                    <label>
                        <input type="checkbox" name="golf_dispatch_receipt_now" value="1"> 
                        <strong><?php esc_html_e('Dispatch / Re-email official 501(c)(3) tax receipt & roster link upon saving this post', 'shotgun-golf-pro'); ?></strong>
                    </label>
                    <div id="receiptSentNotice" style="margin-top:4px; color:#047857;">
                        <?php if ($receipt_at): ?>
                            ✓ <?php
                            /* translators: 1: recipient email address, 2: formatted date/time */
                            printf(esc_html__('Official tax receipt sent to %1$s on %2$s', 'shotgun-golf-pro'), esc_html($receipt_to ?: $email), esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($receipt_at))));
                            ?>
                        <?php else: ?>
                            <em><?php esc_html_e('Tax receipt email has not yet been dispatched for this registration.', 'shotgun-golf-pro'); ?></em>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <p style="margin: 10px 0;">
                <label><strong><?php esc_html_e('Mulligans:', 'shotgun-golf-pro'); ?></strong></label>
                <input type="number" name="golf_mulligans" value="<?php echo esc_attr($mulligans); ?>" min="0" style="width:70px;">
                &nbsp;&nbsp;
                <label><strong><?php esc_html_e('Raffle Tickets:', 'shotgun-golf-pro'); ?></strong></label>
                <input type="number" name="golf_raffle_tickets" value="<?php echo esc_attr($raffles); ?>" min="0" style="width:70px;">
            </p>
            <?php
            $purchased_addons = get_post_meta($post->ID, '_golf_addons_purchased', true);
            if (!empty($purchased_addons) && is_array($purchased_addons)) :
                ?>
                <div style="background:#ffffff; border:1px solid #e2e8f0; border-radius:6px; padding:10px 12px; margin:10px 0;">
                    <strong style="font-size:12px; color:#334155; text-transform:uppercase; letter-spacing:0.5px; display:block; margin-bottom:6px;"><?php esc_html_e('Purchased Perks & Custom Add-Ons:', 'shotgun-golf-pro'); ?></strong>
                    <?php foreach ($purchased_addons as $pa) : ?>
                        <span style="display:inline-block; background:#f1f5f9; color:#0f172a; padding:3px 10px; border-radius:4px; margin:2px 6px 2px 0; font-size:12px; font-weight:600;">
                            <?php echo esc_html((int) ($pa['qty'] ?? 1) . 'x ' . ($pa['title'] ?? '')); ?>
                            <span style="color:#123e25;">($<?php echo esc_html(number_format(floatval($pa['subtotal'] ?? 0), 2)); ?>)</span>
                        </span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <p>
                <label><strong><?php esc_html_e('Starting Hole Assignment:', 'shotgun-golf-pro'); ?></strong></label>
                <input type="text" name="golf_starting_hole" value="<?php echo esc_attr($starting_hole); ?>" placeholder="e.g. 1A, 4B" style="width:80px;">
                &nbsp;&nbsp;
                <input type="hidden" name="golf_checked_in_submitted" value="1">
                <label><input type="checkbox" name="golf_checked_in" value="1" <?php checked($checked_in, true); ?>> <strong><?php esc_html_e('Checked In Tournament Morning', 'shotgun-golf-pro'); ?></strong></label>
            </p>
            <?php 
            $magic_link = WP_Charity_Golf_Foursome_Portal::get_magic_link($post->ID);
            ?>
            <p style="margin-top:10px; padding-top:10px; border-top:1px dashed #ddd;">
                <strong><?php esc_html_e('Captain Self-Service Magic Link:', 'shotgun-golf-pro'); ?></strong>
                <a href="<?php echo esc_url($magic_link); ?>" target="_blank" style="text-decoration:none;"><code><?php echo esc_html($magic_link); ?></code></a>
            </p>
        </div>

        <h4><?php esc_html_e('Registered Golfers', 'shotgun-golf-pro'); ?></h4>
        <table class="widefat striped">
            <thead>
                <tr>
                    <th>#</th>
                    <th><?php esc_html_e('Golfer Name', 'shotgun-golf-pro'); ?></th>
                    <th><?php esc_html_e('Email', 'shotgun-golf-pro'); ?></th>
                    <th><?php esc_html_e('Handicap / Avg Score', 'shotgun-golf-pro'); ?></th>
                    <th><?php esc_html_e('Polo Shirt Size', 'shotgun-golf-pro'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($roster['players']) && is_array($roster['players'])): ?>
                    <?php foreach ($roster['players'] as $idx => $player): ?>
                        <tr>
                            <td><?php echo (int) ($idx + 1); ?></td>
                            <td><?php echo esc_html($player['name'] ?? 'TBD'); ?></td>
                            <td><?php echo esc_html($player['email'] ?? '—'); ?></td>
                            <td><?php echo esc_html($player['handicap'] ?? '—'); ?></td>
                            <td><?php echo esc_html($player['shirt'] ?? '—'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5"><em><?php esc_html_e('Roster names pending submission by sponsor/captain.', 'shotgun-golf-pro'); ?></em></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
        <?php
    }

    public static function save_event_meta(int $post_id): void {
        if (!isset($_POST['golf_event_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['golf_event_nonce'])), 'golf_event_meta_nonce')) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        $fields = [
            'golf_event_status'    => '_golf_event_status',
            'golf_event_date'      => '_golf_event_date',
            'golf_event_time'      => '_golf_event_time',
            'golf_roster_deadline' => '_golf_roster_deadline',
            'golf_player_cap'      => '_golf_player_cap',
            'golf_course_name'     => '_golf_course_name',
            'golf_course_address'  => '_golf_course_address',
            'golf_course_phone'    => '_golf_course_phone',
            'golf_map_embed_url'   => '_golf_map_embed_url',
            'golf_givelify_url'    => '_golf_givelify_url',
            'golf_upsell_title'    => '_golf_upsell_title',
        ];

        foreach ($fields as $post_key => $meta_key) {
            if (isset($_POST[$post_key])) {
                update_post_meta($post_id, $meta_key, sanitize_text_field(wp_unslash($_POST[$post_key])));
            }
        }

        update_post_meta($post_id, '_golf_close_reg_at_deadline', !empty($_POST['golf_close_reg_at_deadline']) ? 1 : 0);

        if (isset($_POST['golf_org_logo_url'])) {
            update_post_meta($post_id, '_golf_org_logo_url', esc_url_raw(wp_unslash($_POST['golf_org_logo_url'])));
        }
        if (isset($_POST['golf_hero_bg_url'])) {
            update_post_meta($post_id, '_golf_hero_bg_url', esc_url_raw(wp_unslash($_POST['golf_hero_bg_url'])));
        }
        if (isset($_POST['golf_hero_overlay_opacity'])) {
            $opacity = max(40, min(85, absint(wp_unslash($_POST['golf_hero_overlay_opacity']))));
            update_post_meta($post_id, '_golf_hero_overlay_opacity', $opacity);
        }
        update_post_meta($post_id, '_golf_enable_title_cobrand', !empty($_POST['golf_enable_title_cobrand']) ? 1 : 0);
        if (isset($_POST['golf_title_sponsor_name_override'])) {
            update_post_meta($post_id, '_golf_title_sponsor_name_override', sanitize_text_field(wp_unslash($_POST['golf_title_sponsor_name_override'])));
        }
        if (isset($_POST['golf_title_sponsor_logo_override'])) {
            update_post_meta($post_id, '_golf_title_sponsor_logo_override', esc_url_raw(wp_unslash($_POST['golf_title_sponsor_logo_override'])));
        }

        // Colors
        if (!empty($_POST['golf_primary_color'])) {
            update_post_meta($post_id, '_golf_primary_color', sanitize_hex_color(wp_unslash($_POST['golf_primary_color'])));
        }
        if (!empty($_POST['golf_accent_color'])) {
            update_post_meta($post_id, '_golf_accent_color', sanitize_hex_color(wp_unslash($_POST['golf_accent_color'])));
        }

        // Super Ticket Upsell
        update_post_meta($post_id, '_golf_enable_mulligan_upsell', !empty($_POST['golf_enable_mulligan_upsell']) ? 1 : 0);
        if (isset($_POST['golf_upsell_price'])) {
            update_post_meta($post_id, '_golf_upsell_price', floatval(wp_unslash($_POST['golf_upsell_price'])));
        }
        if (isset($_POST['golf_upsell_mulligans'])) {
            update_post_meta($post_id, '_golf_upsell_mulligans', absint(wp_unslash($_POST['golf_upsell_mulligans'])));
        }
        if (isset($_POST['golf_upsell_raffles'])) {
            update_post_meta($post_id, '_golf_upsell_raffles', absint(wp_unslash($_POST['golf_upsell_raffles'])));
        }

        // Liability Waiver
        update_post_meta($post_id, '_golf_require_waiver', !empty($_POST['golf_require_waiver']) ? 1 : 0);
        if (isset($_POST['golf_waiver_text'])) {
            update_post_meta($post_id, '_golf_waiver_text', sanitize_textarea_field(wp_unslash($_POST['golf_waiver_text'])));
        }

        // Committee Notification Emails Override
        if (isset($_POST['golf_notification_emails'])) {
            update_post_meta($post_id, '_golf_notification_emails', sanitize_textarea_field(wp_unslash($_POST['golf_notification_emails'])));
        }

        // Apparel & Dietary Preferences
        if (isset($_POST['golf_apparel_mode'])) {
            $app_mode = sanitize_key(wp_unslash($_POST['golf_apparel_mode']));
            if (in_array($app_mode, ['included', 'addon', 'none'], true)) {
                update_post_meta($post_id, '_golf_apparel_mode', $app_mode);
            }
        }
        if (isset($_POST['golf_apparel_title'])) {
            update_post_meta($post_id, '_golf_apparel_title', sanitize_text_field(wp_unslash($_POST['golf_apparel_title'])));
        }
        if (isset($_POST['golf_apparel_price'])) {
            update_post_meta($post_id, '_golf_apparel_price', floatval(wp_unslash($_POST['golf_apparel_price'])));
        }
        update_post_meta($post_id, '_golf_collect_dietary', !empty($_POST['golf_collect_dietary']) ? '1' : '0');

        // 18-Hole Course Par & Yardage Matrix
        if (isset($_POST['golf_course_holes']) && is_array($_POST['golf_course_holes'])) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Elements sanitized individually in for loop below.
            $raw_holes = (array) wp_unslash($_POST['golf_course_holes']);
            $clean_holes = [];
            for ($h = 1; $h <= 18; $h++) {
                $raw = $raw_holes[$h] ?? [];
                $clean_holes[] = [
                    'hole'  => $h,
                    'par'   => max(3, min(6, absint($raw['par'] ?? 4))),
                    'hcp'   => max(1, min(18, absint($raw['hcp'] ?? $h))),
                    'yards' => max(50, min(750, absint($raw['yards'] ?? 380))),
                ];
            }
            update_post_meta($post_id, '_golf_course_holes', $clean_holes);
            if (class_exists('WP_Charity_Golf_Live_Scoring')) {
                WP_Charity_Golf_Live_Scoring::clear_leaderboard_cache($post_id);
            }
        }
    }

    public static function save_sponsor_meta(int $post_id): void {
        if (!isset($_POST['golf_sponsor_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['golf_sponsor_nonce'])), 'golf_sponsor_meta_nonce')) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        if (isset($_POST['golf_event_id'])) {
            update_post_meta($post_id, '_golf_event_id', absint(wp_unslash($_POST['golf_event_id'])));
        }
        if (isset($_POST['golf_sponsor_tier'])) {
            update_post_meta($post_id, '_golf_sponsor_tier', sanitize_text_field(wp_unslash($_POST['golf_sponsor_tier'])));
        }
        if (isset($_POST['golf_sponsor_website'])) {
            update_post_meta($post_id, '_golf_sponsor_website', esc_url_raw(wp_unslash($_POST['golf_sponsor_website'])));
        }
        if (isset($_POST['golf_sponsor_priority'])) {
            update_post_meta($post_id, '_golf_sponsor_priority', intval(wp_unslash($_POST['golf_sponsor_priority'])));
        }
    }

    public static function save_registration_meta(int $post_id): void {
        if (!isset($_POST['golf_registration_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['golf_registration_nonce'])), 'golf_registration_meta_nonce')) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        if (isset($_POST['golf_starting_hole'])) {
            update_post_meta($post_id, '_golf_starting_hole', sanitize_text_field(wp_unslash($_POST['golf_starting_hole'])));
        }
        if (isset($_POST['golf_checked_in_submitted'])) {
            $checked_in = !empty($_POST['golf_checked_in']) ? 1 : 0;
            update_post_meta($post_id, '_golf_checked_in', $checked_in);
        }
        if (isset($_POST['golf_mulligans'])) {
            $mulligans_val = max(0, intval(wp_unslash($_POST['golf_mulligans'])));
            update_post_meta($post_id, '_golf_mulligans', $mulligans_val);
            update_post_meta($post_id, '_golf_mulligans_count', $mulligans_val);
        }
        if (isset($_POST['golf_raffle_tickets'])) {
            $raffle_val = max(0, intval(wp_unslash($_POST['golf_raffle_tickets'])));
            update_post_meta($post_id, '_golf_raffle_tickets', $raffle_val);
            update_post_meta($post_id, '_golf_raffle_count', $raffle_val);
        }

        // Payment status & check receipt dispatch
        if (isset($_POST['golf_payment_status'])) {
            $old_status = get_post_meta($post_id, '_golf_payment_status', true);
            $new_status = sanitize_text_field(wp_unslash($_POST['golf_payment_status']));
            update_post_meta($post_id, '_golf_payment_status', $new_status);

            $check_num = isset($_POST['golf_check_number']) ? sanitize_text_field(wp_unslash($_POST['golf_check_number'])) : '';
            if (!empty($check_num)) {
                update_post_meta($post_id, '_golf_check_number', $check_num);
            }

            if (in_array($new_status, ['paid', 'completed', 'succeeded'], true)) {
                if (empty(get_post_meta($post_id, '_golf_payment_received_at', true))) {
                    update_post_meta($post_id, '_golf_payment_received_at', current_time('mysql'));
                }

                $should_send = !empty($_POST['golf_dispatch_receipt_now']) || ($old_status === 'pending_check' && $new_status === 'paid');
                if ($should_send && class_exists('WP_Charity_Golf_API')) {
                    WP_Charity_Golf_API::send_offline_payment_cleared_receipt($post_id, $check_num, '', true);
                }
            } else {
                delete_post_meta($post_id, '_golf_payment_received_at');
            }

            $event_id = (int) get_post_meta($post_id, '_golf_event_id', true) ?: self::get_active_event_id();
            self::invalidate_event_stats_cache($event_id);
        }
    }

    /**
     * Get registration mulligan count with legacy key fallback
     */
    public static function get_registration_mulligans(int $reg_id): int {
        $mulligans = get_post_meta($reg_id, '_golf_mulligans', true);
        if ($mulligans === '' || $mulligans === false) {
            $mulligans = get_post_meta($reg_id, '_golf_mulligans_count', true);
        }
        return (int) $mulligans;
    }

    /**
     * Get registration raffle ticket count with legacy key fallback
     */
    public static function get_registration_raffles(int $reg_id): int {
        $raffles = get_post_meta($reg_id, '_golf_raffle_tickets', true);
        if ($raffles === '' || $raffles === false) {
            $raffles = get_post_meta($reg_id, '_golf_raffle_count', true);
        }
        return (int) $raffles;
    }

    /**
     * 501(c)(3) Charitable Tax Substantiation Calculator
     *
     * Computes quid pro quo deduction amounts under IRS § 170(f)(8) & § 6115.
     *
     * @param float $amount_paid Total contribution amount received.
     * @param int   $golfer_count Number of player spots covered by registration.
     * @return array Substantiation metadata and breakdown.
     */
    public static function get_tax_substantiation(float $amount_paid, int $golfer_count): array {
        $settings     = get_option('shotgun_pro_golf_settings', []);
        $org_name     = !empty($settings['tax_org_name']) ? $settings['tax_org_name'] : get_bloginfo('name');
        $ein          = !empty($settings['tax_ein']) ? $settings['tax_ein'] : '';
        $fmv_per_golf = isset($settings['tax_fmv_per_golfer']) ? (float)$settings['tax_fmv_per_golfer'] : 100.00;
        $total_fmv    = $golfer_count * $fmv_per_golf;
        $deductible   = max(0.00, $amount_paid - $total_fmv);

        $default_disclosure = __('In accordance with Internal Revenue Code Section 170(f)(8) and Section 6115, no goods or services were provided in exchange for this contribution other than the recreational greens privileges and tournament luncheon described herein. Retain this official receipt for federal income tax purposes.', 'shotgun-golf-pro');
        $disclosure = !empty($settings['tax_disclosure_notes']) ? $settings['tax_disclosure_notes'] : $default_disclosure;

        $fmv_breakdown = [];
        if ($golfer_count > 0 && $total_fmv > 0) {
            $fmv_breakdown[] = [
                'item'      => sprintf(
                    /* translators: %d: number of golfers */
                    __('%d × Golfer Green Fee, Golf Cart & Tournament Luncheon', 'shotgun-golf-pro'),
                    $golfer_count
                ),
                'qty'       => $golfer_count,
                'unit_fmv'  => $fmv_per_golf,
                'total_fmv' => $total_fmv,
            ];
        }

        return [
            'org_name'          => $org_name,
            'ein'               => $ein,
            'fmv_per_golfer'    => $fmv_per_golf,
            'total_fmv'         => $total_fmv,
            'deductible_amount' => $deductible,
            'golfer_count'      => $golfer_count,
            'amount_paid'       => $amount_paid,
            'disclosure'        => $disclosure,
            'fmv_breakdown'     => $fmv_breakdown,
            'is_quid_pro_quo'   => ($total_fmv > 0),
        ];
    }
}


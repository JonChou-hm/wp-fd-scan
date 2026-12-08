<?php
/**
 * Block Editor (Gutenberg) PHP-Only Blocks & Patterns
 *
 * Provides native PHP-only block types and editor patterns for modern
 * Block Themes (Twenty Twenty-Four/Five), Site Editing (FSE), and WordPress 7.0.
 *
 * @package Shotgun_Pro
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_Charity_Golf_Blocks {

    public static function init(): void {
        add_filter('block_categories_all', [__CLASS__, 'register_block_category'], 10, 2);
        if (did_action('init')) {
            self::register_blocks();
            self::register_patterns();
        } else {
            add_action('init', [__CLASS__, 'register_blocks']);
            add_action('init', [__CLASS__, 'register_patterns']);
        }
    }

    /**
     * Register Block Category in Gutenberg Inserter
     */
    public static function register_block_category(array $categories, $block_editor_context = null): array {
        return array_merge([
            [
                'slug'  => 'shotgun-golf-pro',
                'title' => __('Shotgun Golf Pro', 'shotgun-golf-pro'),
                'icon'  => 'awards',
            ],
        ], $categories);
    }

    /**
     * Register WordPress 7.0 PHP-Only Block Types
     */
    public static function register_blocks(): void {
        if (!function_exists('register_block_type')) {
            return;
        }

        // 1. Full Tournament Portal
        register_block_type('shotgun-golf-pro/tournament', [
            'api_version'     => 3,
            'title'           => __('Shotgun Golf Pro: Complete Tournament', 'shotgun-golf-pro'),
            'description'     => __('Turnkey tournament showcase with countdown hero, sponsorship packages, sponsor wall, venue schedule, and checkout modal.', 'shotgun-golf-pro'),
            'category'        => 'shotgun-golf-pro',
            'icon'            => 'awards',
            'keywords'        => ['golf', 'tournament', 'charity', 'shotgun'],
            'attributes'      => [
                'eventId' => [
                    'type'    => 'integer',
                    'default' => 0,
                ],
            ],
            'render_callback' => [__CLASS__, 'render_tournament_block'],
        ]);

        // 2. Sponsorship Packages Grid
        register_block_type('shotgun-golf-pro/packages', [
            'api_version'     => 3,
            'title'           => __('Shotgun Golf Pro: Packages Grid', 'shotgun-golf-pro'),
            'description'     => __('Tiered sponsorship package cards with bundled foursomes and individual golfer tickets.', 'shotgun-golf-pro'),
            'category'        => 'shotgun-golf-pro',
            'icon'            => 'grid-view',
            'keywords'        => ['packages', 'sponsors', 'tickets', 'foursome'],
            'attributes'      => [
                'eventId' => [
                    'type'    => 'integer',
                    'default' => 0,
                ],
            ],
            'render_callback' => [__CLASS__, 'render_packages_block'],
        ]);

        // 3. Corporate Sponsor Logo Wall
        register_block_type('shotgun-golf-pro/sponsors', [
            'api_version'     => 3,
            'title'           => __('Shotgun Golf Pro: Sponsor Wall', 'shotgun-golf-pro'),
            'description'     => __('Corporate partner showcase displaying sponsor logos categorized by tier.', 'shotgun-golf-pro'),
            'category'        => 'shotgun-golf-pro',
            'icon'            => 'images-alt2',
            'keywords'        => ['sponsors', 'partners', 'logos', 'donor'],
            'attributes'      => [
                'eventId' => [
                    'type'    => 'integer',
                    'default' => 0,
                ],
            ],
            'render_callback' => [__CLASS__, 'render_sponsors_block'],
        ]);

        // 4. Agenda & Schedule
        register_block_type('shotgun-golf-pro/agenda', [
            'api_version'     => 3,
            'title'           => __('Shotgun Golf Pro: Agenda & Venue', 'shotgun-golf-pro'),
            'description'     => __('Tournament day schedule timeline, course details, and Google Map embed.', 'shotgun-golf-pro'),
            'category'        => 'shotgun-golf-pro',
            'icon'            => 'calendar-alt',
            'keywords'        => ['agenda', 'schedule', 'timeline', 'course'],
            'attributes'      => [
                'eventId' => [
                    'type'    => 'integer',
                    'default' => 0,
                ],
            ],
            'render_callback' => [__CLASS__, 'render_agenda_block'],
        ]);

        // 5. Champions Podium & Leaderboard
        register_block_type('shotgun-golf-pro/leaderboard', [
            'api_version'     => 3,
            'title'           => __('Shotgun Golf Pro: Champions Leaderboard', 'shotgun-golf-pro'),
            'description'     => __('Tournament podium cards for 1st, 2nd, and 3rd place teams plus contest winners.', 'shotgun-golf-pro'),
            'category'        => 'shotgun-golf-pro',
            'icon'            => 'star-filled',
            'keywords'        => ['leaderboard', 'podium', 'champions', 'scores'],
            'attributes'      => [
                'eventId' => [
                    'type'    => 'integer',
                    'default' => 0,
                ],
            ],
            'render_callback' => [__CLASS__, 'render_leaderboard_block'],
        ]);

        // 6. Volunteer Operations Kiosk
        register_block_type('shotgun-golf-pro/kiosk', [
            'api_version'     => 3,
            'title'           => __('Shotgun Golf Pro: Check-In Kiosk', 'shotgun-golf-pro'),
            'description'     => __('Volunteer tablet check-in terminal with PIN gate, QR FastPass scanner, and hole assignment desk.', 'shotgun-golf-pro'),
            'category'        => 'shotgun-golf-pro',
            'icon'            => 'tablet',
            'keywords'        => ['kiosk', 'checkin', 'roster', 'pin'],
            'attributes'      => [
                'eventId' => [
                    'type'    => 'integer',
                    'default' => 0,
                ],
            ],
            'render_callback' => [__CLASS__, 'render_kiosk_block'],
        ]);

        // 7. Manage My Foursome Portal
        register_block_type('shotgun-golf-pro/manage-foursome', [
            'api_version'     => 3,
            'title'           => __('Shotgun Golf Pro: Captain Portal', 'shotgun-golf-pro'),
            'description'     => __('Self-service roster management portal for team captains and corporate sponsors.', 'shotgun-golf-pro'),
            'category'        => 'shotgun-golf-pro',
            'icon'            => 'groups',
            'keywords'        => ['foursome', 'captain', 'roster', 'portal'],
            'attributes'      => [],
            'render_callback' => [__CLASS__, 'render_manage_foursome_block'],
        ]);
    }

    /**
     * Render Callbacks
     */
    public static function render_tournament_block(array $attributes = []): string {
        $atts = [];
        if (!empty($attributes['eventId'])) {
            $atts['id'] = absint($attributes['eventId']);
        }
        return WP_Charity_Golf_Shortcodes::render_full_page($atts);
    }

    public static function render_packages_block(array $attributes = []): string {
        $atts = [];
        if (!empty($attributes['eventId'])) {
            $atts['id'] = absint($attributes['eventId']);
        }
        return WP_Charity_Golf_Shortcodes::render_packages_grid($atts);
    }

    public static function render_sponsors_block(array $attributes = []): string {
        $atts = [];
        if (!empty($attributes['eventId'])) {
            $atts['id'] = absint($attributes['eventId']);
        }
        return WP_Charity_Golf_Shortcodes::render_sponsors($atts);
    }

    public static function render_agenda_block(array $attributes = []): string {
        $atts = [];
        if (!empty($attributes['eventId'])) {
            $atts['id'] = absint($attributes['eventId']);
        }
        return WP_Charity_Golf_Shortcodes::render_agenda_location($atts);
    }

    public static function render_leaderboard_block(array $attributes = []): string {
        $atts = [];
        if (!empty($attributes['eventId'])) {
            $atts['id'] = absint($attributes['eventId']);
        }
        return WP_Charity_Golf_Shortcodes::render_awards_leaderboard($atts);
    }

    public static function render_kiosk_block(array $attributes = []): string {
        $atts = [];
        if (!empty($attributes['eventId'])) {
            $atts['id'] = absint($attributes['eventId']);
        }
        return WP_Charity_Golf_Shortcodes::render_frontend_dashboard($atts);
    }

    public static function render_manage_foursome_block(): string {
        return WP_Charity_Golf_Foursome_Portal::render_shortcode();
    }

    /**
     * Register Block Patterns and Categories
     */
    public static function register_patterns(): void {
        if (!function_exists('register_block_pattern_category') || !function_exists('register_block_pattern')) {
            return;
        }

        // 1. Register Custom Pattern Category
        register_block_pattern_category('shotgun-golf-pro', [
            'label' => __('Shotgun Golf Pro', 'shotgun-golf-pro'),
        ]);

        $categories = ['shotgun-golf-pro'];

        // 2. Pattern: Full Turnkey Tournament Page
        $full_tournament_args = [
            'title'       => __('Shotgun Golf Pro: Complete Tournament Page', 'shotgun-golf-pro'),
            'description' => __('Complete tournament showcase including hero countdown, sponsorship tiers, sponsor wall, venue schedule, and registration modal.', 'shotgun-golf-pro'),
            'categories'  => $categories,
            'content'     => "<!-- wp:shotgun-golf-pro/tournament /-->",
        ];
        register_block_pattern('shotgun-golf-pro/full-tournament', $full_tournament_args);

        // 3. Pattern: Sponsorship Packages Grid
        $packages_grid_args = [
            'title'       => __('Shotgun Golf Pro: Sponsorship Packages Grid', 'shotgun-golf-pro'),
            'description' => __('Interactive cards displaying Title, Gold, Silver, Bronze sponsors, Foursomes, and Individual player tickets.', 'shotgun-golf-pro'),
            'categories'  => $categories,
            'content'     => "<!-- wp:group {\"layout\":{\"type\":\"constrained\"}} -->\n<div class=\"wp-block-group\">\n<!-- wp:heading {\"textAlign\":\"center\",\"level\":2} -->\n<h2 class=\"wp-block-heading has-text-align-center\">Tournament Sponsorships &amp; Registration</h2>\n<!-- /wp:heading -->\n<!-- wp:paragraph {\"align\":\"center\"} -->\n<p class=\"has-text-align-center\">Select your tier or player package below to secure your spot.</p>\n<!-- /wp:paragraph -->\n<!-- wp:shotgun-golf-pro/packages /-->\n</div>\n<!-- /wp:group -->",
        ];
        register_block_pattern('shotgun-golf-pro/packages-grid', $packages_grid_args);

        // 4. Pattern: Corporate Sponsor Logo Wall
        $sponsor_wall_args = [
            'title'       => __('Shotgun Golf Pro: Sponsor Logo Showcase', 'shotgun-golf-pro'),
            'description' => __('Categorized badge grid showcasing corporate partners and local businesses supporting the tournament.', 'shotgun-golf-pro'),
            'categories'  => $categories,
            'content'     => "<!-- wp:group {\"layout\":{\"type\":\"constrained\"}} -->\n<div class=\"wp-block-group\">\n<!-- wp:heading {\"textAlign\":\"center\",\"level\":2} -->\n<h2 class=\"wp-block-heading has-text-align-center\">Proud Community Partners</h2>\n<!-- /wp:heading -->\n<!-- wp:shotgun-golf-pro/sponsors /-->\n</div>\n<!-- /wp:group -->",
        ];
        register_block_pattern('shotgun-golf-pro/sponsor-wall', $sponsor_wall_args);

        // 5. Pattern: Committee Operations Kiosk
        $kiosk_args = [
            'title'       => __('Shotgun Golf Pro: Volunteer Operations Kiosk', 'shotgun-golf-pro'),
            'description' => __('Volunteer check-in terminal with PIN lockscreen, live roster search, shotgun hole assignments, and scoring desk.', 'shotgun-golf-pro'),
            'categories'  => $categories,
            'content'     => "<!-- wp:shotgun-golf-pro/kiosk /-->",
        ];
        register_block_pattern('shotgun-golf-pro/kiosk-terminal', $kiosk_args);

        // 6. Pattern: Champions Podium & Leaderboard
        $awards_args = [
            'title'       => __('Shotgun Golf Pro: Champions Podium & Leaderboard', 'shotgun-golf-pro'),
            'description' => __('1st, 2nd, and 3rd place podium cards plus contest winners (Longest Drive, Closest to Pin).', 'shotgun-golf-pro'),
            'categories'  => $categories,
            'content'     => "<!-- wp:group {\"layout\":{\"type\":\"constrained\"}} -->\n<div class=\"wp-block-group\">\n<!-- wp:heading {\"textAlign\":\"center\",\"level\":2} -->\n<h2 class=\"wp-block-heading has-text-align-center\">Official Tournament Results</h2>\n<!-- /wp:heading -->\n<!-- wp:shotgun-golf-pro/leaderboard /-->\n</div>\n<!-- /wp:group -->",
        ];
        register_block_pattern('shotgun-golf-pro/awards-podium', $awards_args);
    }
}

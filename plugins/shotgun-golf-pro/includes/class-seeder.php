<?php
/**
 * Demo Data Seeder & Event Reset Engine
 *
 * Provides 1-click seeding of an authentic 144-player field, 32 foursomes,
 * 10 corporate sponsors, and shotgun hole assignments for marketplace evaluations & demos,
 * plus a 1-click reset tool to wipe demo registrations before going live.
 *
 * @package Shotgun_Pro
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_Charity_Golf_Seeder {

    public const DEMO_CAPTAIN_TOKEN = 'demo-captain-token-riverside';

    public static function init(): void {
        add_action('admin_post_shotgun_seed_demo', [__CLASS__, 'handle_seed_action']);
        add_action('admin_post_shotgun_clear_demo', [__CLASS__, 'handle_clear_action']);

        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::add_command('shotgun seed', [__CLASS__, 'cli_seed']);
            WP_CLI::add_command('shotgun reset', [__CLASS__, 'cli_reset']);
        }
    }

    /**
     * Handle Admin POST request for seeding demo data
     */
    public static function handle_seed_action(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized access', 'shotgun-golf-pro'));
        }

        check_admin_referer('shotgun_seed_demo_nonce');

        $event_id = !empty($_POST['event_id']) ? absint(wp_unslash($_POST['event_id'])) : WP_Charity_Golf_CPT::get_active_event_id();
        if (!$event_id) {
            $event_id = self::ensure_demo_event();
        }

        // Safety guard: prevent accidental destruction of real paid registrations without explicit confirmation
        $existing_paid = get_posts([
            'post_type'      => 'golf_registration',
            'post_status'    => 'publish',
            'posts_per_page' => 1,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
            'meta_query'     => [
                ['key' => '_golf_event_id', 'value' => $event_id],
                ['key' => '_golf_payment_status', 'value' => 'paid'],
            ],
        ]);

        if (!empty($existing_paid) && empty($_POST['confirm_overwrite'])) {
            wp_safe_redirect(add_query_arg(['page' => 'shotgun-golf-pro', 'error' => 'seed_has_existing_registrations'], admin_url('admin.php')));
            exit;
        }

        $results = self::seed_presenter_demo();

        wp_safe_redirect(add_query_arg([
            'page'     => 'shotgun-golf-pro',
            'seeded'   => 1,
            'teams'    => $results['teams'],
            'players'  => $results['players'],
            'revenue'  => $results['revenue'],
            'sponsors' => $results['sponsors'] ?? 0,
        ], admin_url('admin.php')));
        exit;
    }

    /**
     * Handle Admin POST request for wiping demo data
     */
    public static function handle_clear_action(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized access', 'shotgun-golf-pro'));
        }

        check_admin_referer('shotgun_clear_demo_nonce');

        $event_id = !empty($_POST['event_id']) ? absint(wp_unslash($_POST['event_id'])) : WP_Charity_Golf_CPT::get_active_event_id();
        if (!$event_id) {
            wp_safe_redirect(add_query_arg(['error' => 'no_event'], admin_url('admin.php?page=shotgun-golf-pro')));
            exit;
        }

        $deleted = self::clear_event_data($event_id);

        wp_safe_redirect(add_query_arg([
            'page'             => 'shotgun-golf-pro',
            'cleared'          => 1,
            'count'            => $deleted['deleted_registrations'],
            'sponsors_cleared' => $deleted['deleted_sponsors'] ?? 0,
        ], admin_url('admin.php')));
        exit;
    }

    /**
     * Ensure the primary Riverside Scholars Classic demo event exists with full configuration
     */
    public static function ensure_demo_event(): int {
        $existing = get_posts([
            'post_type'      => 'golf_event',
            'post_status'    => 'any',
            'posts_per_page' => 1,
            'title'          => 'Riverside Scholars Classic — Demo Tournament',
            'fields'         => 'ids',
        ]);

        if (!empty($existing)) {
            $event_id = (int) $existing[0];
            wp_update_post([
                'ID'          => $event_id,
                'post_status' => 'publish',
            ]);
        } else {
            $event_id = wp_insert_post([
                'post_title'  => 'Riverside Scholars Classic — Demo Tournament',
                'post_type'   => 'golf_event',
                'post_status' => 'publish',
            ]);
        }

        if (!$event_id || is_wp_error($event_id)) {
            return 0;
        }

        // Configure event metadata
        update_post_meta($event_id, '_golf_event_status', 'upcoming');
        update_post_meta($event_id, '_golf_event_date', '2027-04-10');
        update_post_meta($event_id, '_golf_event_time', '09:00');
        update_post_meta($event_id, '_golf_course_name', 'Fairway Pines Golf Club');
        update_post_meta($event_id, '_golf_course_address', '1800 Championship Dr, Douglasville, GA 30135');
        update_post_meta($event_id, '_golf_course_phone', '(770) 555-0199');
        update_post_meta($event_id, '_golf_map_embed_url', 'https://maps.google.com/maps?q=Chapel+Hills+Golf+Course+Douglasville+GA&t=&z=13&ie=UTF8&iwloc=&output=embed');
        update_post_meta($event_id, '_golf_player_cap', 144);
        update_post_meta($event_id, '_golf_primary_color', '#123e25');
        update_post_meta($event_id, '_golf_accent_color', '#c99738');
        update_post_meta($event_id, '_golf_org_logo_url', SHOTGUN_PRO_GOLF_URL . 'assets/images/demo-foundation-crest.svg');
        update_post_meta($event_id, '_golf_enable_mulligan_upsell', true);
        update_post_meta($event_id, '_golf_upsell_title', 'Mulligan & Raffle Super Pack');
        update_post_meta($event_id, '_golf_upsell_price', 50.00);
        update_post_meta($event_id, '_golf_upsell_mulligans', 4);
        update_post_meta($event_id, '_golf_upsell_raffles', 5);
        update_post_meta($event_id, '_golf_require_waiver', true);
        update_post_meta($event_id, '_golf_waiver_text', 'I agree to the tournament safety rules, golf cart operation guidelines, and photo release for foundation promotional use.');
        update_post_meta($event_id, '_golf_apparel_mode', 'included');
        update_post_meta($event_id, '_golf_apparel_title', 'Official Tournament Polo');
        update_post_meta($event_id, '_golf_apparel_price', 35.00);
        update_post_meta($event_id, '_golf_collect_dietary', '1');

        // Configure Track A curated 6-tier pricing packages with explicit FMVs
        $packages = [
            'title' => [
                'id'             => 'title',
                'name'           => 'Title Sponsorship',
                'price'          => 2500.00,
                'foursomes'      => 1,
                'players'        => 4,
                'mulligans'      => 8,
                'raffle_tickets' => 4,
                'badge'          => 'Premier',
                'description'    => '1 Foursome, Title Banner & Website Placement, 8 Mulligans, 4 Raffle Tickets, and Opening Remarks.',
                'features'       => [
                    '1 Foursome Included (4 Players)',
                    'Title Banner & Website Hero Logo',
                    '8 Mulligans & 4 Raffle Tickets',
                    'VIP Cart Staging & Opening Remarks',
                ],
                'is_sponsor'     => true,
                'max_qty'        => 2,
            ],
            'gold' => [
                'id'             => 'gold',
                'name'           => 'Gold Sponsorship',
                'price'          => 1000.00,
                'foursomes'      => 1,
                'players'        => 4,
                'mulligans'      => 4,
                'raffle_tickets' => 2,
                'badge'          => 'Gold Partner',
                'description'    => '1 Foursome, Dedicated Hole Sign, Banner & Website Recognition, 4 Mulligans, 2 Raffle Tickets.',
                'features'       => [
                    '1 Foursome Included (4 Players)',
                    'Dedicated Hole Sign with Company Logo',
                    'Banner & Website Directory Listing',
                    '4 Mulligans & 2 Raffle Tickets',
                ],
                'is_sponsor'     => true,
                'max_qty'        => 8,
            ],
            'hole' => [
                'id'             => 'hole',
                'name'           => 'Hole Sponsorship',
                'price'          => 250.00,
                'foursomes'      => 0,
                'players'        => 0,
                'mulligans'      => 0,
                'raffle_tickets' => 0,
                'badge'          => 'Tee Sponsor',
                'description'    => 'Dedicated 18x24 full-color Tee Box Signage and Foundation Website Directory Listing.',
                'features'       => [
                    '18x24 Full-Color Tee Box Sign',
                    'Website Directory Recognition',
                    '100% Tax Deductible Contribution',
                ],
                'is_sponsor'     => true,
                'max_qty'        => 18,
            ],
            'foursome' => [
                'id'             => 'foursome',
                'name'           => 'Team Foursome',
                'price'          => 500.00,
                'foursomes'      => 1,
                'players'        => 4,
                'mulligans'      => 0,
                'raffle_tickets' => 0,
                'badge'          => 'Team',
                'description'    => 'Complete 4-player team entry with green fees, shared carts, range balls, and awards luncheon.',
                'features'       => [
                    '4 Player Green Fees & Shared Carts',
                    'Tournament Gift Bags & Range Balls',
                    'Awards Luncheon & Banquet Entry',
                ],
                'is_sponsor'     => false,
                'max_qty'        => 0,
            ],
            'individual' => [
                'id'             => 'individual',
                'name'           => 'Individual Golfer',
                'price'          => 150.00,
                'foursomes'      => 0,
                'players'        => 1,
                'mulligans'      => 0,
                'raffle_tickets' => 0,
                'badge'          => 'Single',
                'description'    => 'Single golfer ticket paired with a friendly team on tournament morning.',
                'features'       => [
                    '1 Player Entry & Shared Cart',
                    'Gift Bag & Practice Range Access',
                    'Awards Luncheon Included',
                ],
                'is_sponsor'     => false,
                'max_qty'        => 0,
            ],
            'super_ticket' => [
                'id'             => 'super_ticket',
                'name'           => 'Super Ticket Bundle',
                'price'          => 50.00,
                'foursomes'      => 0,
                'players'        => 0,
                'mulligans'      => 4,
                'raffle_tickets' => 5,
                'badge'          => 'Player Pack',
                'description'    => '4 Mulligans & 5 Foundation Grand Raffle Tickets for tournament contests.',
                'features'       => [
                    '4 Mulligans for Play',
                    '5 Grand Prize Raffle Entries',
                    'Contest Hole Eligibility',
                ],
                'is_sponsor'     => false,
                'max_qty'        => 0,
            ],
        ];

        update_post_meta($event_id, '_golf_custom_packages', $packages);

        $demo_addons = [
            [
                'id'             => 'extra_mulligans',
                'title'          => 'Extra Mulligans',
                'description'    => '$10 each (Limit 2 per golfer). Perfect for do-overs off the tee!',
                'price'          => 10.00,
                'type'           => 'counter',
                'max_qty'        => 16,
                'tracks'         => 'mulligans',
                'units_credited' => 1,
                'enabled'        => true,
            ],
            [
                'id'             => 'extra_raffles',
                'title'          => '50/50 Raffle Ticket Pack',
                'description'    => '$20 per pack of 5 entries. Half the pot goes to foundation scholarships!',
                'price'          => 20.00,
                'type'           => 'counter',
                'max_qty'        => 20,
                'tracks'         => 'raffles',
                'units_credited' => 5,
                'enabled'        => true,
            ],
            [
                'id'             => 'putting_contest',
                'title'          => 'Putting Contest Entry',
                'description'    => '$25 entry fee per golfer. Sink a 50-foot putt to win $1,000!',
                'price'          => 25.00,
                'type'           => 'counter',
                'max_qty'        => 8,
                'tracks'         => 'custom',
                'units_credited' => 1,
                'enabled'        => true,
            ],
            [
                'id'             => 'banquet_dinner_guest',
                'title'          => 'Additional Banquet Dinner Guest Ticket',
                'description'    => 'Bring a spouse or guest to the post-round awards banquet & dinner.',
                'price'          => 45.00,
                'type'           => 'counter',
                'max_qty'        => 10,
                'tracks'         => 'custom',
                'units_credited' => 1,
                'enabled'        => true,
            ],
        ];
        update_post_meta($event_id, '_golf_custom_addons', $demo_addons);

        return $event_id;
    }

    /**
     * Ensure secondary fixture event exists for instant sold-out / capacity demo testing
     */
    public static function ensure_mini_event(): int {
        $existing = get_posts([
            'post_type'      => 'golf_event',
            'post_status'    => 'any',
            'posts_per_page' => 1,
            'title'          => 'Riverside Mini Shootout (Capacity Edge Case)',
            'fields'         => 'ids',
        ]);

        if (!empty($existing)) {
            $mini_id = (int) $existing[0];
            wp_update_post([
                'ID'          => $mini_id,
                'post_status' => 'publish',
            ]);
        } else {
            $mini_id = wp_insert_post([
                'post_title'  => 'Riverside Scholars Shootout (Capacity Edge Case)',
                'post_type'   => 'golf_event',
                'post_status' => 'publish',
            ]);
        }

        if (!$mini_id || is_wp_error($mini_id)) {
            return 0;
        }

        update_post_meta($mini_id, '_golf_event_status', 'upcoming');
        update_post_meta($mini_id, '_golf_event_date', '2027-04-11');
        update_post_meta($mini_id, '_golf_event_time', '14:00');
        update_post_meta($mini_id, '_golf_course_name', 'Fairway Pines Par-3 Course');
        update_post_meta($mini_id, '_golf_course_address', '1800 Championship Dr, Douglasville, GA 30135');
        update_post_meta($mini_id, '_golf_player_cap', 2);
        update_post_meta($mini_id, '_golf_primary_color', '#123e25');
        update_post_meta($mini_id, '_golf_accent_color', '#c99738');

        // Clear existing registrations on the mini event
        self::clear_event_data($mini_id);

        // Seed 1 player so exactly 1 slot remains
        $post_id = wp_insert_post([
            'post_title'  => 'Alexander Wright (Single Golfer)',
            'post_type'   => 'golf_registration',
            'post_status' => 'publish',
            'post_date'   => gmdate('Y-m-d H:i:s', strtotime('-1 day')),
        ]);

        if ($post_id && !is_wp_error($post_id)) {
            update_post_meta($post_id, '_golf_event_id', $mini_id);
            update_post_meta($post_id, '_golf_package_id', 'individual');
            update_post_meta($post_id, '_golf_player_slots', 1);
            update_post_meta($post_id, '_golf_is_sponsor', 0);
            update_post_meta($post_id, '_golf_amount_paid', 150.00);
            update_post_meta($post_id, '_golf_payment_status', 'paid');
            update_post_meta($post_id, '_golf_stripe_intent_id', 'pi_demo_mini_' . wp_generate_password(12, false));
            update_post_meta($post_id, '_golf_purchaser_name', 'Alexander Wright');
            update_post_meta($post_id, '_golf_purchaser_email', 'awright@example.com');
            update_post_meta($post_id, '_golf_purchaser_phone', '(404) 555-0142');
            update_post_meta($post_id, '_golf_edit_token', bin2hex(random_bytes(16)));
            update_post_meta($post_id, '_golf_roster_data', [
                'team_name' => 'Alexander Wright',
                'players'   => [
                    [
                        'name'     => 'Alexander Wright',
                        'email'    => 'awright@example.com',
                        'handicap' => '8',
                        'shirt'    => "Men's L",
                    ],
                ],
            ]);
        }

        WP_Charity_Golf_CPT::invalidate_event_stats_cache($mini_id);

        return $mini_id;
    }

    /**
     * Configure global plugin settings for the demo environment
     */
    public static function configure_demo_settings(): void {
        $settings = get_option('shotgun_pro_golf_settings', []);

        $settings['tax_org_name']         = 'Riverside Scholars Foundation';
        $settings['email_logo_url']       = SHOTGUN_PRO_GOLF_URL . 'assets/images/demo-foundation-crest.svg';
        $settings['tax_ein']              = '00-0000000';
        $settings['tax_fmv_per_golfer']   = 50.00;
        $settings['tax_disclosure_notes'] = 'In accordance with IRS Section 170(f)(8), no goods or services were provided in exchange for this contribution other than those specified above. Retain this receipt for your income tax records.';
        $settings['currency']             = 'USD';
        $settings['test_mode']            = 1;
        $settings['enable_check_payments']= 1;
        $settings['check_payable_to']     = 'Riverside Scholars Foundation';
        $settings['check_mailing_address']= "100 Riverside Plaza\nSuite 500\nAtlanta, GA 30303";
        $settings['staff_pin']            = '7492';
        $settings['freemius_opt_out']     = 1;

        update_option('shotgun_pro_golf_settings', $settings);
    }

    /**
     * Master Presenter Demo Seeder: configures settings, creates both fixtures, and seeds full 128-player field
     */
    public static function seed_presenter_demo(): array {
        self::configure_demo_settings();
        $event_id = self::ensure_demo_event();
        $mini_id  = self::ensure_mini_event();

        $results = self::seed_event($event_id);
        $results['event_id'] = $event_id;
        $results['mini_id']  = $mini_id;

        return $results;
    }

    /**
     * 1-Click Fast Reset: wipes demo registrations and reseeds baseline in <5 seconds
     */
    public static function reset_presenter_demo(): array {
        return self::seed_presenter_demo();
    }

    /**
     * Seed realistic 128-player field, 32 foursomes, and corporate sponsors
     * Leaves holes 17A-18B (16 spots) open for live kiosk & registration testing.
     */
    public static function seed_event(int $event_id): array {
        self::clear_event_data($event_id);

        $course_holes = class_exists('WP_Charity_Golf_Live_Scoring') ? WP_Charity_Golf_Live_Scoring::get_course_holes($event_id) : [];
        update_post_meta($event_id, '_golf_course_holes', $course_holes);
        update_post_meta($event_id, '_golf_scoring_status', 'live');
        update_post_meta($event_id, '_golf_scoring_format', 'scramble');

        $first_names = ['Marcus', 'David', 'James', 'Robert', 'Michael', 'William', 'Charles', 'Anthony', 'Brian', 'Christopher', 'Daniel', 'Eric', 'Frank', 'George', 'Harold', 'Jason', 'Kevin', 'Lawrence', 'Matthew', 'Nathan', 'Patrick', 'Richard', 'Steven', 'Thomas', 'Vincent', 'Walter', 'Andre', 'Brandon', 'Cedric', 'Derrick', 'Darnell', 'Jamal', 'Terrence', 'Reginald', 'Corey', 'Travis'];
        $last_names  = ['Johnson', 'Williams', 'Smith', 'Jackson', 'Brown', 'Davis', 'Miller', 'Wilson', 'Moore', 'Taylor', 'Anderson', 'Thomas', 'Harris', 'Martin', 'Robinson', 'Clark', 'Lewis', 'Lee', 'Walker', 'Hall', 'Allen', 'Young', 'King', 'Wright', 'Scott', 'Torrence', 'Hubbard', 'Freeman', 'Richardson', 'Henderson', 'Washington', 'Campbell', 'Franklin', 'Barnes'];
        $sizes       = ["Men's M", "Men's L", "Men's XL", "Men's XXL", "Women's M", "Women's L"];

        $sponsor_page_url = home_url('/sponsors/');

        $teams_data = [
            // Title Sponsor: Medical & Surgical ($2,500, 1 Foursome, Hole 1A)
            ['company' => 'Pinnacle Health & Surgical Systems', 'pkg' => 'title', 'paid' => 2500.00, 'holes' => ['1A'], 'sponsor' => 1, 'contact' => 'Dr. Robert Pinnacle', 'email' => 'r.pinnacle@pinnaclehealth.demo', 'foursomes' => 1, 'website' => $sponsor_page_url, 'payment_status' => 'paid'],
            // Gold Sponsors: Finance, Energy, Apparel, Aviation, Hospitality ($1,000 each = Holes 2A-4B)
            ['company' => 'Sovereign Capital Partners', 'pkg' => 'gold', 'paid' => 1000.00, 'holes' => ['2A'], 'sponsor' => 1, 'contact' => 'Derrick Henderson', 'email' => 'dhenderson@sovereigncap.demo', 'foursomes' => 1, 'website' => $sponsor_page_url, 'payment_status' => 'paid'],
            ['company' => 'Nexus Energy Solutions', 'pkg' => 'gold', 'paid' => 1000.00, 'holes' => ['2B'], 'sponsor' => 1, 'contact' => 'Angela Mitchell', 'email' => 'amitchell@nexusenergy.demo', 'foursomes' => 1, 'website' => $sponsor_page_url, 'payment_status' => 'paid'],
            ['company' => 'Summit Performance Apparel', 'pkg' => 'gold', 'paid' => 1000.00, 'holes' => ['3A'], 'sponsor' => 1, 'contact' => 'Marcus Sterling', 'email' => 'sales@summitapparel.demo', 'foursomes' => 1, 'website' => $sponsor_page_url, 'payment_status' => 'paid', 'logo_empty' => true],
            ['company' => 'Metro City Aviators Hockey Club', 'pkg' => 'gold', 'paid' => 1000.00, 'holes' => ['3B'], 'sponsor' => 1, 'contact' => 'Dexter Fowler', 'email' => 'foundation@aviatorshockey.demo', 'foursomes' => 1, 'website' => $sponsor_page_url, 'payment_status' => 'paid'],
            ['company' => 'Stratosphere Aviation Group', 'pkg' => 'gold', 'paid' => 1000.00, 'holes' => ['4A'], 'sponsor' => 1, 'contact' => 'Corey Jenkins', 'email' => 'cjenkins@stratosphereair.demo', 'foursomes' => 1, 'website' => $sponsor_page_url, 'payment_status' => 'paid'],
            ['company' => 'Heritage Hospitality Group', 'pkg' => 'gold', 'paid' => 1000.00, 'holes' => ['4B'], 'sponsor' => 1, 'contact' => 'Darren Truett', 'email' => 'dtruett@heritagehospitality.demo', 'foursomes' => 1, 'website' => $sponsor_page_url, 'payment_status' => 'paid'],
            // Pending Invoiced Sponsor: Automotive ($1,000, Hole 5A - Invoiced/Pending Check)
            ['company' => 'Silverstone Luxury Motors', 'pkg' => 'gold', 'paid' => 1000.00, 'holes' => ['5A'], 'sponsor' => 1, 'contact' => 'Kevin Miles', 'email' => 'kmiles@silverstonemotors.demo', 'foursomes' => 1, 'website' => $sponsor_page_url, 'payment_status' => 'pending'],
            // Team Foursomes ($500 each)
            ['company' => 'Quantum Dynamics Tech', 'pkg' => 'foursome', 'paid' => 500.00, 'holes' => ['5B'], 'sponsor' => 0, 'contact' => 'Terrence Allen', 'email' => 'tallen@quantumdynamics.demo', 'foursomes' => 1, 'payment_status' => 'paid'],
            ['company' => 'Highland Architecture & Development', 'pkg' => 'foursome', 'paid' => 500.00, 'holes' => ['6A'], 'sponsor' => 0, 'contact' => 'Harold Freeman', 'email' => 'hfreeman@highlandarch.demo', 'foursomes' => 1, 'payment_status' => 'paid'],
            ['company' => 'Sterling & Sterling Corporate Law', 'pkg' => 'foursome', 'paid' => 500.00, 'holes' => ['6B'], 'sponsor' => 0, 'contact' => 'Jamal Franklin', 'email' => 'jfranklin@sterlinglaw.demo', 'foursomes' => 1, 'payment_status' => 'paid'],
            ['company' => 'First Keystone Commercial Bank', 'pkg' => 'foursome', 'paid' => 500.00, 'holes' => ['7A'], 'sponsor' => 0, 'contact' => 'Brian Piedmont', 'email' => 'bpiedmont@firstkeystone.demo', 'foursomes' => 1, 'payment_status' => 'paid'],
            // Offline Check Registrations (Pending Payment)
            ['company' => 'Crestline Orthopedic Specialists', 'pkg' => 'foursome', 'paid' => 500.00, 'holes' => ['7B'], 'sponsor' => 0, 'contact' => 'Dr. Vincent Clark', 'email' => 'vclark@crestlineortho.demo', 'foursomes' => 1, 'payment_status' => 'pending'],
            ['company' => 'Apex Construction Partners', 'pkg' => 'foursome', 'paid' => 500.00, 'holes' => ['8A'], 'sponsor' => 0, 'contact' => 'Travis Scott', 'email' => 'tscott@apexconstruction.demo', 'foursomes' => 1, 'payment_status' => 'pending'],
            // Additional Foursomes (Paid)
            ['company' => 'Vanguard Wealth Strategies', 'pkg' => 'foursome', 'paid' => 500.00, 'holes' => ['8B'], 'sponsor' => 0, 'contact' => 'Reginald Taylor', 'email' => 'rtaylor@vanguardwealth.demo', 'foursomes' => 1, 'payment_status' => 'paid'],
            ['company' => 'Fairway Senior Golf Syndicate', 'pkg' => 'foursome', 'paid' => 500.00, 'holes' => ['9A'], 'sponsor' => 0, 'contact' => 'Walter Davis', 'email' => 'wdavis@fairwaysenior.demo', 'foursomes' => 1, 'payment_status' => 'paid'],
            ['company' => 'Metro Educators Foundation', 'pkg' => 'foursome', 'paid' => 500.00, 'holes' => ['9B'], 'sponsor' => 0, 'contact' => 'Principal Cedric King', 'email' => 'cking@metroedu.demo', 'foursomes' => 1, 'payment_status' => 'paid'],
            ['company' => 'Delta Lambda Nu Alumni Association', 'pkg' => 'foursome', 'paid' => 500.00, 'holes' => ['10A'], 'sponsor' => 0, 'contact' => 'Derrick Wilson', 'email' => 'dwilson@dlnalumni.demo', 'foursomes' => 1, 'payment_status' => 'paid'],
            ['company' => 'Physicians Diagnostic Alliance', 'pkg' => 'foursome', 'paid' => 500.00, 'holes' => ['10B'], 'sponsor' => 0, 'contact' => 'Dr. Andre Harris', 'email' => 'aharris@physiciansdiag.demo', 'foursomes' => 1, 'payment_status' => 'paid'],
            ['company' => 'Ironstone Logistics & Freight', 'pkg' => 'foursome', 'paid' => 500.00, 'holes' => ['11A'], 'sponsor' => 0, 'contact' => 'Brandon Miller', 'email' => 'bmiller@ironstonelogistics.demo', 'foursomes' => 1, 'payment_status' => 'paid'],
            ['company' => 'Trident Marine & Nautical', 'pkg' => 'foursome', 'paid' => 500.00, 'holes' => ['11B'], 'sponsor' => 0, 'contact' => 'Jason Robinson', 'email' => 'jrobinson@tridentmarine.demo', 'foursomes' => 1, 'payment_status' => 'paid'],
            ['company' => 'Central Electric Power Cooperative', 'pkg' => 'foursome', 'paid' => 500.00, 'holes' => ['12A'], 'sponsor' => 0, 'contact' => 'Frank Walker', 'email' => 'fwalker@centralelectric.demo', 'foursomes' => 1, 'payment_status' => 'paid'],
            ['company' => 'Blue Ridge BioPharma', 'pkg' => 'foursome', 'paid' => 500.00, 'holes' => ['12B'], 'sponsor' => 0, 'contact' => 'Christopher Lee', 'email' => 'clee@blueridgebio.demo', 'foursomes' => 1, 'payment_status' => 'paid'],
            ['company' => 'Civic Leadership Council', 'pkg' => 'foursome', 'paid' => 500.00, 'holes' => ['13A'], 'sponsor' => 0, 'contact' => 'Matthew Wright', 'email' => 'mwright@civicleaders.demo', 'foursomes' => 1, 'payment_status' => 'paid'],
            ['company' => 'Kensington Trial Attorneys', 'pkg' => 'foursome', 'paid' => 500.00, 'holes' => ['13B'], 'sponsor' => 0, 'contact' => 'Nathan Torrence', 'email' => 'ntorrence@kensingtonlaw.demo', 'foursomes' => 1, 'payment_status' => 'paid'],
            // Incomplete Foursome Storyline (Deterministic Token, Open 4th Golfer)
            [
                'company'        => 'Mitchell Family & Friends',
                'pkg'            => 'foursome',
                'paid'           => 500.00,
                'holes'          => ['14A'],
                'sponsor'        => 0,
                'contact'        => 'David Mitchell',
                'email'          => 'dmitchell@riversidescholars.demo',
                'foursomes'      => 1,
                'payment_status' => 'paid',
                'edit_token'     => self::DEMO_CAPTAIN_TOKEN,
                'incomplete'     => true,
            ],
            ['company' => 'Argus Defense Systems', 'pkg' => 'foursome', 'paid' => 500.00, 'holes' => ['14B'], 'sponsor' => 0, 'contact' => 'George Hall', 'email' => 'ghall@argusdefense.demo', 'foursomes' => 1, 'payment_status' => 'paid'],
            ['company' => 'Beacon Point Environmental', 'pkg' => 'foursome', 'paid' => 500.00, 'holes' => ['15A'], 'sponsor' => 0, 'contact' => 'Patrick Anderson', 'email' => 'panderson@beaconpoint.demo', 'foursomes' => 1, 'payment_status' => 'paid'],
            ['company' => 'Metro Protective Services Guild', 'pkg' => 'foursome', 'paid' => 500.00, 'holes' => ['15B'], 'sponsor' => 0, 'contact' => 'Captain Charles Brown', 'email' => 'cbrown@protectiveguild.demo', 'foursomes' => 1, 'payment_status' => 'paid'],
            ['company' => 'Founders Civic Rotary Club', 'pkg' => 'foursome', 'paid' => 500.00, 'holes' => ['16A'], 'sponsor' => 0, 'contact' => 'Lawrence Allen', 'email' => 'lallen@foundersrotary.demo', 'foursomes' => 1, 'payment_status' => 'paid'],
            ['company' => 'Piedmont Regional Banking Alliance', 'pkg' => 'foursome', 'paid' => 500.00, 'holes' => ['16B'], 'sponsor' => 0, 'contact' => 'Richard Barnes', 'email' => 'rbarnes@piedmontbank.demo', 'foursomes' => 1, 'payment_status' => 'paid'],
            // Abandoned Registration
            ['company' => 'Carter & Associates Consulting', 'pkg' => 'foursome', 'paid' => 500.00, 'holes' => ['16B'], 'sponsor' => 0, 'contact' => 'Marcus Carter', 'email' => 'mcarter@carterconsulting.demo', 'foursomes' => 1, 'payment_status' => 'abandoned'],
            // Note: Holes 17A, 17B, 18A, and 18B (16 player slots) remain open for testing
        ];

        $total_reg_count  = 0;
        $total_players    = 0;
        $total_gross      = 0.00;
        $name_idx         = 0;
        $sponsor_priority = 1;
        $created_sponsors = [];

        foreach ($teams_data as $group) {
            // 1. Create golf_sponsor CPT post for corporate sponsors
            if (!empty($group['sponsor']) && !isset($created_sponsors[$group['company']])) {
                $spon_id = wp_insert_post([
                    'post_title'   => $group['company'],
                    'post_type'    => 'golf_sponsor',
                    'post_status'  => 'publish',
                    'post_date'    => gmdate('Y-m-d H:i:s', strtotime('-' . wp_rand(10, 30) . ' days')),
                ]);

                if ($spon_id && !is_wp_error($spon_id)) {
                    update_post_meta($spon_id, '_golf_event_id', $event_id);
                    update_post_meta($spon_id, '_golf_sponsor_tier', $group['pkg']);
                    update_post_meta($spon_id, '_golf_sponsor_website', $group['website'] ?? '');
                    update_post_meta($spon_id, '_golf_sponsor_priority', $sponsor_priority++);
                    if (!empty($group['logo_empty'])) {
                        update_post_meta($spon_id, '_golf_sponsor_logo_url', '');
                    }
                    $created_sponsors[$group['company']] = $spon_id;
                }
            }

            $foursome_count = $group['foursomes'];
            $paid_per_entry = $group['paid'] / $foursome_count;
            $payment_status = $group['payment_status'] ?? 'paid';

            for ($f = 0; $f < $foursome_count; $f++) {
                $starting_hole = $group['holes'][$f] ?? '1A';
                $team_title = ($foursome_count > 1) ? $group['company'] . ' Team #' . ($f + 1) : $group['company'];

                // Build players
                $players = [];
                if (!empty($group['incomplete'])) {
                    // Storyline 3: The Forgotten 4th Golfer (3 named, 1 open slot)
                    $players = [
                        ['name' => 'David Mitchell', 'email' => 'dmitchell@riversidescholars.demo', 'handicap' => '12', 'shirt' => "Men's L"],
                        ['name' => 'Sarah Mitchell', 'email' => 'smitchell@riversidescholars.demo', 'handicap' => '18', 'shirt' => "Women's M"],
                        ['name' => 'Brian Walker', 'email' => 'bwalker@riversidescholars.demo', 'handicap' => '14', 'shirt' => "Men's XL"],
                        ['name' => '', 'email' => '', 'handicap' => '', 'shirt' => ''],
                    ];
                } else {
                    for ($p = 1; $p <= 4; $p++) {
                        $fn = $first_names[($name_idx + $p) % count($first_names)];
                        $ln = $last_names[($name_idx * 3 + $p) % count($last_names)];
                        $players[] = [
                            'name'     => ($p === 1 && $f === 0) ? $group['contact'] : "$fn $ln",
                            'email'    => ($p === 1 && $f === 0) ? $group['email'] : strtolower($fn . '.' . $ln . '@example.com'),
                            'handicap' => (string) wp_rand(2, 24),
                            'shirt'    => $sizes[wp_rand(0, count($sizes) - 1)],
                        ];
                    }
                    $name_idx += 4;
                }

                // Realistic morning check-in: ~70% checked in for earlier holes
                $checked_in = ($payment_status === 'paid' && $total_reg_count < 22) ? 1 : (wp_rand(0, 10) > 4 ? 1 : 0);

                $post_id = wp_insert_post([
                    'post_title'   => $team_title . ' (' . $group['contact'] . ')',
                    'post_type'    => 'golf_registration',
                    'post_status'  => 'publish',
                    'post_date'    => gmdate('Y-m-d H:i:s', strtotime('-' . wp_rand(2, 30) . ' days')),
                ]);

                if ($post_id && !is_wp_error($post_id)) {
                    update_post_meta($post_id, '_golf_event_id', $event_id);
                    update_post_meta($post_id, '_golf_package_id', $group['pkg']);
                    update_post_meta($post_id, '_golf_player_slots', 4);
                    update_post_meta($post_id, '_golf_is_sponsor', $group['sponsor']);
                    update_post_meta($post_id, '_golf_amount_paid', $paid_per_entry);
                    update_post_meta($post_id, '_golf_payment_status', $payment_status);
                    update_post_meta($post_id, '_golf_stripe_intent_id', $payment_status === 'paid' ? 'pi_demo_' . wp_generate_password(16, false) : '');
                    update_post_meta($post_id, '_golf_purchaser_name', $group['contact']);
                    update_post_meta($post_id, '_golf_purchaser_email', $group['email']);
                    update_post_meta($post_id, '_golf_purchaser_phone', '(404) ' . wp_rand(200, 899) . '-' . wp_rand(1000, 9999));
                    update_post_meta($post_id, '_golf_purchaser_company', $group['company']);
                    update_post_meta($post_id, '_golf_mulligans', 4);
                    update_post_meta($post_id, '_golf_mulligans_count', 4);
                    update_post_meta($post_id, '_golf_raffle_tickets', 2);
                    update_post_meta($post_id, '_golf_raffle_count', 2);
                    update_post_meta($post_id, '_golf_edit_token', !empty($group['edit_token']) ? $group['edit_token'] : bin2hex(random_bytes(16)));
                    update_post_meta($post_id, '_golf_score_token', bin2hex(random_bytes(16)));
                    update_post_meta($post_id, '_golf_starting_hole', $starting_hole);
                    update_post_meta($post_id, '_golf_checked_in', $checked_in);
                    update_post_meta($post_id, '_golf_roster_data', [
                        'team_name' => $team_title,
                        'players'   => $players,
                    ]);

                    // Seed realistic hole-by-hole scores
                    $thru_target = 0;
                    if ($payment_status === 'paid') {
                        if ($total_reg_count < 6) {
                            $thru_target = 18;
                        } elseif ($total_reg_count < 18) {
                            $thru_target = wp_rand(11, 17);
                        } elseif ($total_reg_count < 26) {
                            $thru_target = wp_rand(4, 10);
                        }
                    }

                    if ($thru_target > 0 && class_exists('WP_Charity_Golf_Live_Scoring') && !empty($course_holes)) {
                        $seeded_holes = [];
                        $now = time();
                        for ($h = 1; $h <= $thru_target; $h++) {
                            $par = $course_holes[$h - 1]['par'] ?? 4;
                            $skill_bias = ($total_reg_count < 4) ? -1 : ($total_reg_count < 14 ? 0 : 1);
                            $delta = ($skill_bias < 0) ? (wp_rand(0, 10) > 4 ? -1 : 0) : (wp_rand(0, 10) > 7 ? 1 : 0);
                            $gross = max(2, $par + $delta);
                            $putts = ($gross <= $par) ? 1 : 2;
                            $seeded_holes[] = [
                                'hole'      => $h,
                                'gross'     => $gross,
                                'putts'     => $putts,
                                'timestamp' => $now - (($thru_target - $h) * 480),
                                'device_id' => 'seeder-bot',
                            ];
                        }
                        WP_Charity_Golf_Live_Scoring::save_hole_scores($post_id, $seeded_holes, 'seeder-bot');
                    }

                    // Link registration to sponsor post
                    if (!empty($group['sponsor']) && isset($created_sponsors[$group['company']])) {
                        update_post_meta($created_sponsors[$group['company']], '_golf_registration_id', $post_id);
                    }

                    $total_reg_count++;
                    $total_players += 4;
                    if ($payment_status === 'paid') {
                        $total_gross += $paid_per_entry;
                    }
                }
            }
        }

        // Add 2 dedicated Hole Sponsors ($250 each = 0 golfer slots, 100% tax deductible)
        $hole_sponsors = [
            ['company' => 'Oakwood Family Dentistry', 'contact' => 'Dr. Karen Oakwood', 'email' => 'contact@oakwooddentistry.demo', 'website' => $sponsor_page_url],
            ['company' => 'Peachtree Precision Machine', 'contact' => 'Thomas Vance', 'email' => 'tvance@peachtreeprecision.demo', 'website' => $sponsor_page_url],
        ];

        foreach ($hole_sponsors as $hs) {
            $spon_id = wp_insert_post([
                'post_title'   => $hs['company'],
                'post_type'    => 'golf_sponsor',
                'post_status'  => 'publish',
                'post_date'    => gmdate('Y-m-d H:i:s', strtotime('-15 days')),
            ]);

            if ($spon_id && !is_wp_error($spon_id)) {
                update_post_meta($spon_id, '_golf_event_id', $event_id);
                update_post_meta($spon_id, '_golf_sponsor_tier', 'hole');
                update_post_meta($spon_id, '_golf_sponsor_website', $hs['website']);
                update_post_meta($spon_id, '_golf_sponsor_priority', $sponsor_priority++);

                $reg_id = wp_insert_post([
                    'post_title'   => $hs['company'] . ' (Tee Sponsor)',
                    'post_type'    => 'golf_registration',
                    'post_status'  => 'publish',
                    'post_date'    => gmdate('Y-m-d H:i:s', strtotime('-15 days')),
                ]);

                if ($reg_id && !is_wp_error($reg_id)) {
                    update_post_meta($reg_id, '_golf_event_id', $event_id);
                    update_post_meta($reg_id, '_golf_package_id', 'hole');
                    update_post_meta($reg_id, '_golf_player_slots', 0);
                    update_post_meta($reg_id, '_golf_is_sponsor', 1);
                    update_post_meta($reg_id, '_golf_amount_paid', 250.00);
                    update_post_meta($reg_id, '_golf_payment_status', 'paid');
                    update_post_meta($reg_id, '_golf_stripe_intent_id', 'pi_demo_hole_' . wp_generate_password(12, false));
                    update_post_meta($reg_id, '_golf_purchaser_name', $hs['contact']);
                    update_post_meta($reg_id, '_golf_purchaser_email', $hs['email']);
                    update_post_meta($reg_id, '_golf_purchaser_company', $hs['company']);
                    update_post_meta($reg_id, '_golf_edit_token', bin2hex(random_bytes(16)));
                    update_post_meta($spon_id, '_golf_registration_id', $reg_id);

                    $total_reg_count++;
                    $total_gross += 250.00;
                    $created_sponsors[$hs['company']] = $spon_id;
                }
            }
        }

        // Set realistic awards & leaderboard data
        update_post_meta($event_id, '_golf_awards_data', [
            'champ_team'    => 'Pinnacle Health & Surgical Systems',
            'champ_score'   => '54 (-18)',
            'second_team'   => 'Nexus Energy Solutions',
            'second_score'  => '56 (-16)',
            'third_team'    => 'Metro City Aviators Hockey Club',
            'third_score'   => '58 (-14)',
            'longest_drive' => 'David Williams (Hole #9 - 315 yds)',
            'closest_pin'   => 'Robert Smith (Hole #14 - 2ft 4in)',
            'scorecard_url' => '',
        ]);

        WP_Charity_Golf_CPT::invalidate_event_stats_cache($event_id);

        return [
            'teams'    => $total_reg_count,
            'players'  => $total_players,
            'revenue'  => $total_gross,
            'sponsors' => count($created_sponsors),
        ];
    }

    /**
     * Clear all registrations, sponsors, and scoring data for an event
     */
    public static function clear_event_data(int $event_id): array {
        $registrations = get_posts([
            'post_type'      => 'golf_registration',
            'post_status'    => 'any',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
            'meta_query'     => [
                [
                    'key'     => '_golf_event_id',
                    'value'   => $event_id,
                    'compare' => '=',
                ],
            ],
        ]);

        $deleted_count = 0;
        foreach ($registrations as $reg_id) {
            if (wp_delete_post($reg_id, true)) {
                $deleted_count++;
            }
        }

        // Clear associated golf_sponsor posts
        $sponsors = get_posts([
            'post_type'      => 'golf_sponsor',
            'post_status'    => 'any',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
            'meta_query'     => [
                [
                    'key'     => '_golf_event_id',
                    'value'   => $event_id,
                    'compare' => '=',
                ],
            ],
        ]);

        $deleted_sponsors = 0;
        foreach ($sponsors as $spon_id) {
            if (wp_delete_post($spon_id, true)) {
                $deleted_sponsors++;
            }
        }

        // Clear awards leaderboard
        delete_post_meta($event_id, '_golf_awards_data');
        delete_post_meta($event_id, '_golf_course_holes');
        delete_post_meta($event_id, '_golf_scoring_status');
        delete_post_meta($event_id, '_golf_scoring_certified_at');
        delete_post_meta($event_id, '_golf_scoring_certified_by');

        if (class_exists('WP_Charity_Golf_Live_Scoring')) {
            WP_Charity_Golf_Live_Scoring::clear_leaderboard_cache($event_id);
        }

        WP_Charity_Golf_CPT::invalidate_event_stats_cache($event_id);

        return [
            'deleted_registrations' => $deleted_count,
            'deleted_sponsors'      => $deleted_sponsors,
        ];
    }

    /**
     * WP-CLI Command: wp shotgun seed
     */
    public static function cli_seed(): void {
        $results = self::seed_presenter_demo();
        WP_CLI::success(sprintf(
            'Seeded Presenter Demo: %d teams, %d players, %d sponsors ($%s revenue). Event ID: %d, Mini ID: %d',
            $results['teams'],
            $results['players'],
            $results['sponsors'],
            number_format($results['revenue'], 2),
            $results['event_id'],
            $results['mini_id']
        ));
    }

    /**
     * WP-CLI Command: wp shotgun reset
     */
    public static function cli_reset(): void {
        $results = self::reset_presenter_demo();
        WP_CLI::success(sprintf('Reset Presenter Demo to Seed v1 baseline (Event ID: %d).', $results['event_id']));
    }
}

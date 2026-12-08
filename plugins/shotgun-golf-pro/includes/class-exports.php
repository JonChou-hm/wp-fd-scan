<?php

/**
 * CSV Export Engine for Pro Shop, Signage Vendors, and Financial Auditing
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class WP_Charity_Golf_Exports {
    public static function init() : void {
        add_action( 'admin_init', [__CLASS__, 'handle_export_request'] );
    }

    /**
     * Generate secure, nonce-protected export URL
     */
    public static function get_export_url( string $type, int $event_id ) : string {
        return wp_nonce_url( admin_url( 'admin.php?page=golf-reports-exports&export=' . urlencode( $type ) . '&event_id=' . absint( $event_id ) ), 'golf_export_manifest', 'nonce' );
    }

    /**
     * Sanitize array values to prevent CSV formula injection (CWE-1236)
     */
    public static function sanitize_csv_row( array $row ) : array {
        return array_map( function ( $val ) {
            if ( $val === null ) {
                return '';
            }
            $str = (string) $val;
            // Mitigate CSV Formula Injection by prepending single quote if starting with formula operators
            if ( $str !== '' && in_array( $str[0], [
                '=',
                '+',
                '-',
                '@',
                "\t",
                "\r"
            ], true ) ) {
                return "'" . $str;
            }
            return $str;
        }, $row );
    }

    public static function handle_export_request() : void {
        if ( !isset( $_GET['page'] ) || $_GET['page'] !== 'golf-reports-exports' || empty( $_GET['export'] ) ) {
            return;
        }
        if ( !current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized access', 'shotgun-golf-pro' ) );
        }
        check_admin_referer( 'golf_export_manifest', 'nonce' );
        $type = sanitize_key( $_GET['export'] );
        $event_id = absint( $_GET['event_id'] ?? WP_Charity_Golf_CPT::get_active_event_id() );
        // Basic Attendee CSV is available in Free Starter & Pro
        if ( $type === 'attendees' ) {
            self::export_attendees_csv( $event_id );
            return;
        }
        // Advanced Clubhouse Manifests are gated behind Pro
        if ( !Shotgun_Pro_Gate::can_use_advanced_manifests() ) {
            wp_die( wp_kses_post( Shotgun_Pro_Gate::render_upgrade_card( __( 'Clubhouse Manifest Exports Require Shotgun Golf Pro', 'shotgun-golf-pro' ), __( 'Pro Shop cart manifests, sponsor signage printing lists, and 501(c)(3) financial tax audits are exclusively available in Shotgun Golf Pro.', 'shotgun-golf-pro' ), __( 'PRO FEATURE', 'shotgun-golf-pro' ) ) ), esc_html__( 'Pro License Required', 'shotgun-golf-pro' ), [
                'back_link' => true,
            ] );
        }
    }

    /**
     * Export 0: Standard Attendee Roster (Available in Free & Pro)
     */
    public static function export_attendees_csv( int $event_id ) : void {
        $event_title = ( get_the_title( $event_id ) ?: 'Tournament' );
        $filename = 'Attendee-Roster-' . sanitize_title( $event_title ) . '-' . gmdate( 'Y-m-d' ) . '.csv';
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Pragma: no-cache' );
        header( 'Expires: 0' );
        $out = fopen( 'php://output', 'w' );
        fputcsv( $out, [
            'Registration ID',
            'Registration Date',
            'Purchaser Name',
            'Purchaser Email',
            'Purchaser Phone',
            'Company / Team',
            'Package Tier',
            'Golfer Name',
            'Golfer Email',
            'Handicap',
            'Shirt Size',
            'Dietary Preference',
            'Special Requests / Notes',
            'Super Ticket Upsell',
            'Liability Waiver Agreed',
            'Check-In Status',
            'Payment Status',
            'Payment Method'
        ] );
        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        $registrations = get_posts( [
            'post_type'      => 'golf_registration',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'meta_query'     => [[
                'key'   => '_golf_event_id',
                'value' => $event_id,
            ]],
            'orderby'        => 'date',
            'order'          => 'DESC',
        ] );
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        foreach ( $registrations as $reg ) {
            $reg_id = $reg->ID;
            $is_waitlist = (bool) get_post_meta( $reg_id, '_golf_is_waitlist', true );
            if ( $is_waitlist ) {
                continue;
            }
            $date = get_the_date( 'Y-m-d H:i', $reg_id );
            $purchaser = get_post_meta( $reg_id, '_golf_purchaser_name', true );
            $email = get_post_meta( $reg_id, '_golf_purchaser_email', true );
            $phone = get_post_meta( $reg_id, '_golf_purchaser_phone', true );
            $company = get_post_meta( $reg_id, '_golf_purchaser_company', true );
            $pkg_key = strtoupper( get_post_meta( $reg_id, '_golf_package_id', true ) );
            $checked = ( get_post_meta( $reg_id, '_golf_checked_in', true ) ? 'Checked In' : 'Not Checked In' );
            $pay_stat = strtoupper( get_post_meta( $reg_id, '_golf_payment_status', true ) );
            $pay_meth = strtoupper( ( get_post_meta( $reg_id, '_golf_payment_method', true ) ?: 'STRIPE' ) );
            $upsell = ( get_post_meta( $reg_id, '_golf_upsell_purchased', true ) ? 'YES' : 'NO' );
            $waiver = ( get_post_meta( $reg_id, '_golf_waiver_agreed', true ) ? 'YES' : 'NO' );
            $roster = get_post_meta( $reg_id, '_golf_roster_data', true );
            $players = $roster['players'] ?? [];
            if ( empty( $players ) ) {
                $players = [[
                    'name'     => $purchaser,
                    'email'    => $email,
                    'handicap' => '',
                    'shirt'    => '',
                    'dietary'  => 'standard',
                    'notes'    => '',
                ]];
            }
            foreach ( $players as $p ) {
                fputcsv( $out, self::sanitize_csv_row( [
                    $reg_id,
                    $date,
                    $purchaser,
                    $email,
                    $phone,
                    $company,
                    $pkg_key,
                    $p['name'] ?? '',
                    $p['email'] ?? '',
                    $p['handicap'] ?? '',
                    $p['shirt'] ?? '',
                    $p['dietary'] ?? 'standard',
                    $p['notes'] ?? '',
                    $upsell,
                    $waiver,
                    $checked,
                    $pay_stat,
                    $pay_meth
                ] ) );
            }
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Direct output stream closure during CSV export.
        fclose( $out );
        exit;
    }

    /**
     * Export 1: Pro Shop Cart & Bag Drop Manifest
     */
    private static function export_pro_shop_manifest( int $event_id ) : void {
        $event_title = ( get_the_title( $event_id ) ?: 'Tournament' );
        $filename = 'Pro-Shop-Cart-Manifest-' . sanitize_title( $event_title ) . '-' . gmdate( 'Y-m-d' ) . '.csv';
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Pragma: no-cache' );
        header( 'Expires: 0' );
        $out = fopen( 'php://output', 'w' );
        // Header Row
        fputcsv( $out, [
            'Team / Foursome Name',
            'Starting Hole',
            'Player #',
            'Golfer Name',
            'Golfer Email',
            'Handicap / Avg Score',
            'Polo Shirt Size',
            'Dietary Preference',
            'Special Notes / Requests',
            'Sponsorship Tier',
            'Super Ticket',
            'Mulligans Allotted',
            'Raffle Tickets Allotted',
            'Check-In Status'
        ] );
        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        $registrations = get_posts( [
            'post_type'      => 'golf_registration',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'meta_query'     => [[
                'key'   => '_golf_event_id',
                'value' => $event_id,
            ], [
                'key'     => '_golf_payment_status',
                'value'   => [
                    'paid',
                    'completed',
                    'succeeded',
                    'pending_check'
                ],
                'compare' => 'IN',
            ]],
            'orderby'        => 'meta_value',
            'meta_key'       => '_golf_starting_hole',
            'order'          => 'ASC',
        ] );
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        $diet_counts = [
            'standard'    => 0,
            'vegetarian'  => 0,
            'vegan'       => 0,
            'gluten_free' => 0,
            'other'       => 0,
        ];
        $total_golfers = 0;
        foreach ( $registrations as $reg ) {
            $reg_id = $reg->ID;
            $is_waitlist = (bool) get_post_meta( $reg_id, '_golf_is_waitlist', true );
            if ( $is_waitlist ) {
                continue;
            }
            $company = get_post_meta( $reg_id, '_golf_purchaser_company', true );
            $purchaser = get_post_meta( $reg_id, '_golf_purchaser_name', true );
            $roster = get_post_meta( $reg_id, '_golf_roster_data', true );
            $group_name = get_post_meta( $reg_id, '_golf_foursome_group_name', true );
            $cart_assign = get_post_meta( $reg_id, '_golf_cart_assignment', true );
            if ( !empty( $group_name ) ) {
                $team_name = $group_name . (( $cart_assign ? " ({$cart_assign})" : '' ));
            } else {
                $team_name = ( !empty( $roster['team_name'] ) ? $roster['team_name'] : (( $company ?: $purchaser . ' Team' )) );
            }
            $hole = ( get_post_meta( $reg_id, '_golf_starting_hole', true ) ?: 'TBD' );
            $tier = strtoupper( get_post_meta( $reg_id, '_golf_package_id', true ) );
            $mulligans = WP_Charity_Golf_CPT::get_registration_mulligans( $reg_id );
            $raffles = (int) get_post_meta( $reg_id, '_golf_raffle_count', true );
            $checked = ( get_post_meta( $reg_id, '_golf_checked_in', true ) ? 'YES' : 'NO' );
            $upsell = ( get_post_meta( $reg_id, '_golf_upsell_purchased', true ) ? 'YES' : 'NO' );
            $roster = get_post_meta( $reg_id, '_golf_roster_data', true );
            if ( !empty( $roster['players'] ) && is_array( $roster['players'] ) ) {
                foreach ( $roster['players'] as $idx => $player ) {
                    $d_pref = ( !empty( $player['dietary'] ) ? $player['dietary'] : 'standard' );
                    if ( isset( $diet_counts[$d_pref] ) ) {
                        $diet_counts[$d_pref]++;
                    } else {
                        $diet_counts['other']++;
                    }
                    $total_golfers++;
                    fputcsv( $out, self::sanitize_csv_row( [
                        $team_name,
                        $hole,
                        $idx + 1,
                        $player['name'] ?? 'TBD',
                        $player['email'] ?? '',
                        $player['handicap'] ?? '',
                        $player['shirt'] ?? '',
                        $d_pref,
                        $player['notes'] ?? '',
                        $tier,
                        $upsell,
                        $mulligans,
                        $raffles,
                        $checked
                    ] ) );
                }
            } else {
                $diet_counts['standard'] += 4;
                $total_golfers += 4;
                fputcsv( $out, self::sanitize_csv_row( [
                    $team_name,
                    $hole,
                    '1-4 (TBD)',
                    'Names Pending Submission',
                    '',
                    '',
                    '',
                    'standard',
                    '',
                    $tier,
                    $upsell,
                    $mulligans,
                    $raffles,
                    $checked
                ] ) );
            }
        }
        // Banquet Catering & Dietary Requirements Summary Table
        fputcsv( $out, [] );
        fputcsv( $out, self::sanitize_csv_row( ['=== BANQUET CATERING & DIETARY REQUIREMENTS SUMMARY ==='] ) );
        fputcsv( $out, self::sanitize_csv_row( ['Dietary Category', 'Total Count'] ) );
        fputcsv( $out, self::sanitize_csv_row( ['Standard / No Restrictions', $diet_counts['standard']] ) );
        fputcsv( $out, self::sanitize_csv_row( ['Vegetarian', $diet_counts['vegetarian']] ) );
        fputcsv( $out, self::sanitize_csv_row( ['Vegan', $diet_counts['vegan']] ) );
        fputcsv( $out, self::sanitize_csv_row( ['Gluten-Free', $diet_counts['gluten_free']] ) );
        fputcsv( $out, self::sanitize_csv_row( ['Allergies / Special Requests', $diet_counts['other']] ) );
        fputcsv( $out, self::sanitize_csv_row( ['Total Players Accounted For', $total_golfers] ) );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Direct output stream closure during CSV export.
        fclose( $out );
        exit;
    }

    /**
     * Export 2: Tee Signage & Banner Manifest
     */
    private static function export_signage_manifest( int $event_id ) : void {
        $event_title = ( get_the_title( $event_id ) ?: 'Tournament' );
        $filename = 'Tee-Signage-List-' . sanitize_title( $event_title ) . '-' . gmdate( 'Y-m-d' ) . '.csv';
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Pragma: no-cache' );
        header( 'Expires: 0' );
        $out = fopen( 'php://output', 'w' );
        fputcsv( $out, [
            'Sponsor Tier',
            'Company / Sponsor Name',
            'Sign Wording / Dedication',
            'Website URL',
            'High-Res Logo URL',
            'Display Priority'
        ] );
        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        $sponsors = get_posts( [
            'post_type'      => 'golf_sponsor',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'meta_query'     => [[
                'key'   => '_golf_event_id',
                'value' => $event_id,
            ]],
            'orderby'        => 'meta_value_num',
            'meta_key'       => '_golf_sponsor_priority',
            'order'          => 'ASC',
        ] );
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        foreach ( $sponsors as $spon ) {
            $spon_id = $spon->ID;
            $tier = strtoupper( get_post_meta( $spon_id, '_golf_sponsor_tier', true ) );
            $website = get_post_meta( $spon_id, '_golf_sponsor_website', true );
            $priority = ( get_post_meta( $spon_id, '_golf_sponsor_priority', true ) ?: '10' );
            $logo_url = ( get_the_post_thumbnail_url( $spon_id, 'full' ) ?: '' );
            fputcsv( $out, self::sanitize_csv_row( [
                $tier,
                $spon->post_title,
                $spon->post_title . ' — Proud Sponsor',
                $website,
                $logo_url,
                $priority
            ] ) );
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Direct output stream closure during CSV export.
        fclose( $out );
        exit;
    }

    /**
     * Export 3: Financial & Reconciliation Audit
     */
    private static function export_financial_audit( int $event_id ) : void {
        $event_title = ( get_the_title( $event_id ) ?: 'Tournament' );
        $filename = 'Financial-Audit-' . sanitize_title( $event_title ) . '-' . gmdate( 'Y-m-d' ) . '.csv';
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Pragma: no-cache' );
        header( 'Expires: 0' );
        $out = fopen( 'php://output', 'w' );
        $packages = WP_Charity_Golf_CPT::get_event_packages( $event_id );
        fputcsv( $out, [
            'Registration ID',
            'Transaction Date',
            'Purchaser Name',
            'Purchaser Email',
            'Phone',
            'Company / Sponsor',
            'Package Tier',
            'Net Package Amount ($)',
            'Fee Offset Paid ($)',
            'Fee Offset Covered?',
            'Gross Amount Paid ($)',
            'Goods & Services FMV ($)',
            'Tax-Deductible Contribution ($)',
            'Payment Method',
            'Payment Status',
            '501(c)(3) Organization',
            'EIN / Tax ID',
            'Mulligans Included/Purchased',
            'Raffle Tickets Included/Purchased',
            'Transaction / Intent ID'
        ] );
        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        $registrations = get_posts( [
            'post_type'      => 'golf_registration',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'meta_query'     => [[
                'key'   => '_golf_event_id',
                'value' => $event_id,
            ]],
            'orderby'        => 'date',
            'order'          => 'DESC',
        ] );
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        foreach ( $registrations as $reg ) {
            $reg_id = $reg->ID;
            $date = get_the_date( 'Y-m-d H:i:s', $reg_id );
            $purchaser = get_post_meta( $reg_id, '_golf_purchaser_name', true );
            $email = get_post_meta( $reg_id, '_golf_purchaser_email', true );
            $phone = get_post_meta( $reg_id, '_golf_purchaser_phone', true );
            $company = get_post_meta( $reg_id, '_golf_purchaser_company', true );
            $pkg_key = strtolower( get_post_meta( $reg_id, '_golf_package_id', true ) );
            $pkg = strtoupper( $pkg_key );
            $amount = (float) get_post_meta( $reg_id, '_golf_amount_paid', true );
            $fee_covered = !empty( get_post_meta( $reg_id, '_golf_fee_covered', true ) );
            $fee_amount = (float) get_post_meta( $reg_id, '_golf_fee_amount', true );
            $net_amount = (float) get_post_meta( $reg_id, '_golf_net_amount', true );
            if ( $net_amount <= 0 ) {
                $net_amount = $amount - $fee_amount;
            }
            $pay_method = strtoupper( ( get_post_meta( $reg_id, '_golf_payment_method', true ) ?: 'STRIPE' ) );
            $mulligans = WP_Charity_Golf_CPT::get_registration_mulligans( $reg_id );
            $raffles = WP_Charity_Golf_CPT::get_registration_raffles( $reg_id );
            $stripe_id = ( get_post_meta( $reg_id, '_golf_stripe_intent_id', true ) ?: get_post_meta( $reg_id, '_golf_transaction_id', true ) );
            $status = strtoupper( get_post_meta( $reg_id, '_golf_payment_status', true ) );
            $slot_count = ( isset( $packages[$pkg_key]['players'] ) ? (int) $packages[$pkg_key]['players'] : 4 );
            $tax = WP_Charity_Golf_CPT::get_tax_substantiation( $amount, $slot_count );
            fputcsv( $out, self::sanitize_csv_row( [
                $reg_id,
                $date,
                $purchaser,
                $email,
                $phone,
                $company,
                $pkg,
                number_format(
                    $net_amount,
                    2,
                    '.',
                    ''
                ),
                number_format(
                    $fee_amount,
                    2,
                    '.',
                    ''
                ),
                ( $fee_covered ? 'YES' : 'NO' ),
                number_format(
                    $amount,
                    2,
                    '.',
                    ''
                ),
                number_format(
                    $tax['total_fmv'],
                    2,
                    '.',
                    ''
                ),
                number_format(
                    $tax['deductible_amount'],
                    2,
                    '.',
                    ''
                ),
                $pay_method,
                $status,
                $tax['org_name'],
                $tax['ein'],
                $mulligans,
                $raffles,
                $stripe_id
            ] ) );
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Direct output stream closure during CSV export.
        fclose( $out );
        exit;
    }

    /**
     * Export 4: Cart Scorecard Manifest & Mobile Scoring Links
     */
    private static function export_cart_scorecards( int $event_id ) : void {
        $event_title = ( get_the_title( $event_id ) ?: 'Tournament' );
        $filename = 'Cart-Scorecards-' . sanitize_title( $event_title ) . '-' . gmdate( 'Y-m-d' ) . '.csv';
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Pragma: no-cache' );
        header( 'Expires: 0' );
        $out = fopen( 'php://output', 'w' );
        fputcsv( $out, [
            'Registration ID',
            'Team / Foursome Name',
            'Starting Hole',
            'Cart Assignment',
            'Captain / Purchaser',
            'Captain Phone',
            'Captain Email',
            'Player 1',
            'Player 2',
            'Player 3',
            'Player 4',
            'Score Token',
            'Mobile Scorecard Direct URL'
        ] );
        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        $registrations = get_posts( [
            'post_type'      => 'golf_registration',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'meta_query'     => [[
                'key'   => '_golf_event_id',
                'value' => $event_id,
            ]],
            'orderby'        => 'meta_value',
            'meta_key'       => '_golf_starting_hole',
            'order'          => 'ASC',
        ] );
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        foreach ( $registrations as $reg ) {
            $reg_id = $reg->ID;
            $hole = ( get_post_meta( $reg_id, '_golf_starting_hole', true ) ?: 'TBD' );
            $cart = ( get_post_meta( $reg_id, '_golf_cart_assignment', true ) ?: 'TBD' );
            $purchaser = get_post_meta( $reg_id, '_golf_purchaser_name', true );
            $company = get_post_meta( $reg_id, '_golf_purchaser_company', true );
            $phone = get_post_meta( $reg_id, '_golf_purchaser_phone', true );
            $email = get_post_meta( $reg_id, '_golf_purchaser_email', true );
            $roster = get_post_meta( $reg_id, '_golf_roster_data', true );
            $players = $roster['players'] ?? [];
            $team_name = ( !empty( $roster['team_name'] ) ? $roster['team_name'] : (( $company ?: (( $purchaser ? $purchaser . "'s Team" : 'Team #' . $reg_id )) )) );
            $token = ( class_exists( 'WP_Charity_Golf_Live_Scoring' ) ? WP_Charity_Golf_Live_Scoring::get_score_token( $reg_id ) : '' );
            $score_url = ( class_exists( 'WP_Charity_Golf_Live_Scoring' ) ? WP_Charity_Golf_Live_Scoring::get_scorecard_url( $reg_id ) : '' );
            $p1 = $players[0]['name'] ?? (( $purchaser ?: 'TBD' ));
            $p2 = $players[1]['name'] ?? 'TBD';
            $p3 = $players[2]['name'] ?? 'TBD';
            $p4 = $players[3]['name'] ?? 'TBD';
            fputcsv( $out, self::sanitize_csv_row( [
                $reg_id,
                $team_name,
                $hole,
                $cart,
                $purchaser,
                $phone,
                $email,
                $p1,
                $p2,
                $p3,
                $p4,
                $token,
                $score_url
            ] ) );
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Direct output stream closure during CSV export.
        fclose( $out );
        exit;
    }

}

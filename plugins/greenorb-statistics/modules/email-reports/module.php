<?php
/**
 * GreenOrbStatistics — Email Reports Module
 *
 * Sends scheduled HTML email reports summarising site traffic.
 *
 * Supported frequencies:
 *   daily     — yesterday's stats, sent every morning
 *   weekly    — last 7 days, sent on a chosen day of the week
 *   biweekly  — last 14 days, sent every two weeks
 *   monthly   — last 30 days, sent on a chosen day of the month
 *
 * Implementation notes:
 *   A single daily WP-Cron hook fires each morning and decides whether to
 *   send based on the configured frequency and the last-sent timestamp.
 *   This avoids complex rescheduling when the user changes frequency and
 *   is resilient to WP-Cron occasionally firing late.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// phpcs:disable WordPress.DateTime.RestrictedFunctions.date_date -- date() here is intentional site-local calendar arithmetic: report periods are derived from current_time()/strtotime() and must align with the site-local day-buckets used for stored visit data; gmdate() (UTC) would shift the periods by a day near midnight.

class GreenOrbStatistics_EmailReports_Module implements GreenOrbStatistics_Module {
    // Read-only admin report view-state (sort / paginate / filter / range) comes from
    // the query string; these screens are capability-gated and change nothing, so no
    // nonce is required. State-changing actions use POST and are nonce-verified
    // separately (and still trip NonceVerification.Missing).
    // phpcs:disable WordPress.Security.NonceVerification.Recommended


    const CRON_HOOK = 'greenorb_statistics_email_report_check';

    // ── Lifecycle ────────────────────────────────────────────────────────

    public static function activate(): void {
        if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
            // Stagger: daily summary=01:00, prune=02:00, geo=03:00, email=08:00
            wp_schedule_event( strtotime( 'tomorrow 08:00:00' ), 'daily', self::CRON_HOOK );
        }
    }

    public static function deactivate(): void {
        wp_clear_scheduled_hook( self::CRON_HOOK );
    }

    public static function init(): void {
        add_action( self::CRON_HOOK, array( __CLASS__, 'check_and_send' ) );
        add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 65 );
        add_action( 'admin_post_greenorb_statistics_save_email_settings', array( __CLASS__, 'handle_save_settings' ) );
        add_action( 'admin_post_greenorb_statistics_send_test_email',     array( __CLASS__, 'handle_send_test' ) );
    }


    // ── Cron callback ────────────────────────────────────────────────────

    /**
     * Fires daily. Checks whether a report is due today and sends it.
     */
    public static function check_and_send(): void {
        if ( ! get_option( 'greenorb_statistics_email_enabled', false ) ) return;

        $frequency = get_option( 'greenorb_statistics_email_frequency', 'weekly' );
        $today     = current_time( 'Y-m-d' );
        $last_sent = get_option( 'greenorb_statistics_email_last_sent', '' );

        // Never send more than once per calendar day
        if ( $last_sent && substr( $last_sent, 0, 10 ) === $today ) return;

        $should_send = false;

        switch ( $frequency ) {
            case 'daily':
                $should_send = true;
                break;

            case 'weekly':
                // 0 = Sunday … 6 = Saturday  (matches PHP date('w'))
                $send_day    = (int) get_option( 'greenorb_statistics_email_weekly_day', 1 ); // Monday
                $should_send = ( (int) current_time( 'w' ) === $send_day );
                break;

            case 'biweekly':
                // Send every other Monday (or chosen day) — check if 14+ days since last
                $send_day    = (int) get_option( 'greenorb_statistics_email_weekly_day', 1 );
                $right_day   = ( (int) current_time( 'w' ) === $send_day );
                $days_since  = $last_sent
                    ? (int) floor( ( strtotime( $today ) - strtotime( substr( $last_sent, 0, 10 ) ) ) / DAY_IN_SECONDS )
                    : 999;
                $should_send = $right_day && ( $days_since >= 13 );
                break;

            case 'monthly':
                $send_dom    = (int) get_option( 'greenorb_statistics_email_monthly_day', 1 ); // day-of-month
                $should_send = ( (int) current_time( 'j' ) === $send_dom );
                break;
        }

        if ( $should_send ) {
            self::send( $frequency, false );
        }
    }


    // ── Send ─────────────────────────────────────────────────────────────

    /**
     * Build and dispatch the report email.
     *
     * @param string $frequency  'daily' | 'weekly' | 'biweekly' | 'monthly'
     * @param bool   $is_test    When true, sends immediately and does not update last_sent
     */
    public static function send( string $frequency, bool $is_test = false ): bool {
        $recipients = self::get_recipients();
        if ( empty( $recipients ) ) return false;

        list( $from, $to, $period_label ) = self::get_period( $frequency );

        $data    = self::get_report_data( $from, $to, $frequency );
        $html    = self::build_html( $data, $period_label, $from, $to, $is_test );
        // The report lands in the client's inbox whether or not they ever open
        // wp-admin, so this is the single most visible piece of branding there is.
        $subject = sprintf(
            '[%s] %s — %s Report: %s',
            get_bloginfo( 'name' ),
            greenorb_statistics_brand_name(),
            ucfirst( $frequency === 'biweekly' ? 'bi-weekly' : $frequency ),
            $period_label
        );

        $headers = array(
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . get_bloginfo( 'name' ) . ' <' . get_option( 'admin_email' ) . '>',
        );

        $sent = wp_mail( $recipients, $subject, $html, $headers );

        if ( $sent && ! $is_test ) {
            update_option( 'greenorb_statistics_email_last_sent', current_time( 'mysql' ) );
        }

        return $sent;
    }


    // ── Data helpers ─────────────────────────────────────────────────────

    /**
     * Return [from, to, label] for a given frequency, always ending yesterday.
     */
    private static function get_period( string $frequency ): array {
        $yesterday = date( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' -1 day' ) );

        switch ( $frequency ) {
            case 'daily':
                return array( $yesterday, $yesterday, date( 'M j, Y', strtotime( $yesterday ) ) );

            case 'weekly':
                $from = date( 'Y-m-d', strtotime( $yesterday . ' -6 days' ) );
                return array( $from, $yesterday, date( 'M j', strtotime( $from ) ) . '–' . date( 'M j, Y', strtotime( $yesterday ) ) );

            case 'biweekly':
                $from = date( 'Y-m-d', strtotime( $yesterday . ' -13 days' ) );
                return array( $from, $yesterday, date( 'M j', strtotime( $from ) ) . '–' . date( 'M j, Y', strtotime( $yesterday ) ) );

            case 'monthly':
            default:
                $from = date( 'Y-m-d', strtotime( $yesterday . ' -29 days' ) );
                return array( $from, $yesterday, date( 'M j', strtotime( $from ) ) . '–' . date( 'M j, Y', strtotime( $yesterday ) ) );
        }
    }

    /**
     * Fetch all stats needed for the report.
     * Also fetches the prior period of the same length for comparison.
     */
    private static function get_report_data( string $from, string $to, string $frequency ): array {
        $totals    = GreenOrbStatistics_Database::get_site_totals( $from, $to );
        $top_posts = GreenOrbStatistics_Database::get_top_posts( 5, $from, $to, true );
        $referrers = GreenOrbStatistics_Database::get_referrer_breakdown( $from, $to, 5 );
        $devices   = GreenOrbStatistics_Database::get_device_breakdown( $from, $to );

        // Prior period of equal length for % change comparisons
        $days      = max( 1, (int) ceil( ( strtotime( $to ) - strtotime( $from ) ) / DAY_IN_SECONDS ) + 1 );
        $prev_to   = date( 'Y-m-d', strtotime( $from . ' -1 day' ) );
        $prev_from = date( 'Y-m-d', strtotime( $prev_to . ' -' . ( $days - 1 ) . ' days' ) );
        $prev      = GreenOrbStatistics_Database::get_site_totals( $prev_from, $prev_to );

        // Enrich top posts with titles
        $posts_with_titles = array();
        foreach ( $top_posts as $row ) {
            $em_pt = isset( $row->page_type ) ? $row->page_type : 'single';
            if ( $em_pt === 'single' ) {
                $post = get_post( (int) $row->post_id );
                if ( ! $post || $post->post_status !== 'publish' ) continue;
                $posts_with_titles[] = array(
                    'title' => $post->post_title,
                    'url'   => get_permalink( $post->ID ),
                    'views' => (int) $row->total_views,
                );
            } else {
                $posts_with_titles[] = array(
                    'title' => GreenOrbStatistics_PageType::get_label( $em_pt ),
                    'url'   => GreenOrbStatistics_PageType::get_archive_url( $em_pt ),
                    'views' => (int) $row->total_views,
                );
            }
        }

        // WooCommerce sales block — gathered only when the section is on and Woo is
        // active/enabled; inherits the same period as everything else.
        $woo = null;
        if ( get_option( 'greenorb_statistics_email_show_woo', true )
             && GreenOrbStatistics_Module_Loader::woo_analytics_available()
             && get_option( 'greenorb_statistics_woo_enabled', true ) ) {
            $woo = array(
                'stats'    => GreenOrbStatistics_Database::woo_get_overview_stats( $from, $to ),
                'prev'     => GreenOrbStatistics_Database::woo_get_overview_stats( $prev_from, $prev_to ),
                'sources'  => GreenOrbStatistics_Database::woo_get_top_referrers_by_revenue( $from, $to, 5 ),
                'currency' => function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '',
            );
        }

        return array(
            'totals'     => $totals,
            'prev'       => $prev,
            'top_posts'  => $posts_with_titles,
            'referrers'  => $referrers,
            'devices'    => $devices,
            // Filtered-traffic receipt: hits rejected as automated traffic in
            // the same period as the headline numbers (bot reasons only —
            // privacy/housekeeping exclusions are not "defended" traffic).
            'filtered_bots' => GreenOrbStatistics_Database::get_bot_filtered_count( $from, $to ),
            'from'       => $from,
            'to'         => $to,
            'prev_from'  => $prev_from,
            'prev_to'    => $prev_to,
            // Content-option flags + woo block
            'intro'          => get_option( 'greenorb_statistics_email_intro', '' ),
            'show_changes'   => (bool) get_option( 'greenorb_statistics_email_show_changes',   true ),
            'show_top_posts' => (bool) get_option( 'greenorb_statistics_email_show_top_posts', true ),
            'show_referrers' => (bool) get_option( 'greenorb_statistics_email_show_referrers', true ),
            'show_devices'   => (bool) get_option( 'greenorb_statistics_email_show_devices',   true ),
            'woo'            => $woo,
        );
    }

    /**
     * Parse and validate recipient email addresses from the setting.
     * Accepts comma-separated or one-per-line.
     * Returns a plain array of valid email strings.
     */
    private static function get_recipients(): array {
        $raw   = get_option( 'greenorb_statistics_email_recipients', '' );
        $parts = preg_split( '/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY ) ?: array();
        $valid = array();
        foreach ( $parts as $email ) {
            $email = sanitize_email( trim( $email ) );
            if ( is_email( $email ) ) {
                $valid[] = $email;
            }
        }
        return $valid;
    }

    /**
     * Format a percentage change for display.
     * Returns e.g. '↑ 12%' (green) or '↓ 5%' (red) or '—'.
     */
    private static function pct_change( int $current, int $previous ): string {
        if ( $previous === 0 ) return $current > 0 ? '<span style="color:#1d7917">new</span>' : '—';
        $pct = round( ( $current - $previous ) / $previous * 100 );
        if ( $pct > 0 )  return '<span style="color:#1d7917">↑ ' . $pct . '%</span>';
        if ( $pct < 0 )  return '<span style="color:#d63638">↓ ' . abs( $pct ) . '%</span>';
        return '<span style="color:#646970">—</span>';
    }


    // ── HTML email builder ───────────────────────────────────────────────

    private static function build_html( array $d, string $period_label, string $from, string $to, bool $is_test ): string {
        $site_name    = get_bloginfo( 'name' );
        $reports_url  = admin_url( 'admin.php?page=greenorb-reports' );
        $settings_url = admin_url( 'admin.php?page=greenorb-email-reports' );

        $totals = $d['totals'];
        $prev   = $d['prev'];

        $views     = (int) $totals->total_views;
        $visitors  = (int) $totals->unique_visitors;
        $referrals = (int) $totals->referrer_views;
        $mobile    = (int) $totals->mobile_views;

        $show_changes  = ! empty( $d['show_changes'] );
        $views_chg     = $show_changes ? self::pct_change( $views,     (int) $prev->total_views )     : '';
        $visitors_chg  = $show_changes ? self::pct_change( $visitors,  (int) $prev->unique_visitors ) : '';
        $referrals_chg = $show_changes ? self::pct_change( $referrals, (int) $prev->referrer_views )  : '';

        // Device split
        $total_device = 0;
        $device_map   = array();
        foreach ( $d['devices'] as $dev ) {
            $device_map[ $dev->device_type ] = (int) $dev->view_count;
            $total_device += (int) $dev->view_count;
        }
        $desktop_pct = $total_device > 0 ? (int) round( ( $device_map['desktop'] ?? 0 ) / $total_device * 100 ) : 0;
        $mobile_pct  = $total_device > 0 ? (int) round( ( $device_map['mobile']  ?? 0 ) / $total_device * 100 ) : 0;
        // Tablet is the remainder rather than its own division, so the three always
        // total exactly 100 and rounding never leaves a gap. That is only valid when
        // there IS data: with none, desktop and mobile are both floored to 0 above and
        // the remainder becomes a confident "Tablet 100%" on a week with no visitors
        // at all. The detector returns only desktop/mobile/tablet, so nothing else can
        // land in the remainder.
        $tablet_pct  = $total_device > 0 ? 100 - $desktop_pct - $mobile_pct : 0;

        ob_start();
        ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo esc_html( greenorb_statistics_brand_name() ); ?> Report</title>
</head>
<body style="margin:0; padding:0; background-color:#f0f2f5; font-family:-apple-system,'Helvetica Neue',Arial,sans-serif; color:#1d2327;">

<?php if ( $is_test ) : ?>
<table width="100%" cellpadding="0" cellspacing="0">
  <tr><td align="center" style="padding:12px; background:#996800; color:#fff; font-size:13px; font-weight:600;">
    ⚠️ TEST EMAIL — This is a preview. No data has been recorded as sent.
  </td></tr>
</table>
<?php endif; ?>

<!-- Outer wrapper -->
<table width="100%" cellpadding="0" cellspacing="0" style="background-color:#f0f2f5; padding:24px 0;">
<tr><td align="center">

<!-- Container -->
<table width="600" cellpadding="0" cellspacing="0" style="max-width:600px; width:100%; background:#ffffff; border-radius:6px; overflow:hidden; box-shadow:0 1px 4px rgba(0,0,0,0.1);">

  <!-- Header -->
  <tr>
    <td style="background:#2271b1; padding:28px 32px;">
      <table width="100%" cellpadding="0" cellspacing="0">
        <tr>
          <td>
            <?php
            // A logo replaces the name here rather than sitting beside it: this
            // is the masthead of a report an agency forwards to its client, and
            // two brands in one banner reads as a mistake. Width is capped in
            // the style attribute because Outlook ignores CSS max-width on
            // images and would otherwise print the file at full size.
            $greenorb_em_logo = greenorb_statistics_brand_logo();
            if ( $greenorb_em_logo !== '' ) :
            ?>
            <div style="margin-bottom:4px;"><img src="<?php echo esc_url( $greenorb_em_logo ); ?>" alt="<?php echo esc_attr( greenorb_statistics_brand_name() ); ?>" width="160" style="max-width:160px; height:auto; display:block; border:0;" /></div>
            <?php else : ?>
            <div style="font-size:20px; font-weight:700; color:#ffffff; margin-bottom:4px;">📊 <?php echo esc_html( greenorb_statistics_brand_name() ); ?></div>
            <?php endif; ?>
            <div style="font-size:13px; color:#d0e8ff;"><?php echo esc_html( $period_label ); ?></div>
          </td>
          <td align="right" style="vertical-align:top;">
            <div style="font-size:12px; color:#a8c8f0; text-align:right;"><?php echo esc_html( $site_name ); ?></div>
          </td>
        </tr>
      </table>
    </td>
  </tr>

  <?php if ( ! empty( $d['intro'] ) ) : ?>
  <!-- Intro -->
  <tr>
    <td style="padding:18px 32px 0; font-size:13px; color:#50575e; line-height:1.5;">
      <?php echo esc_html( $d['intro'] ); ?>
    </td>
  </tr>
  <?php endif; ?>

  <!-- Stat cards -->
  <tr>
    <td style="padding:24px 32px 0;">
      <table width="100%" cellpadding="0" cellspacing="8">
        <tr>
          <?php
          $cards = array(
              array( 'Total Views',      number_format( $views ),     $views_chg,     '#2271b1' ),
              array( 'Unique Visitors',  number_format( $visitors ),  $visitors_chg,  '#1d7917' ),
              array( 'Referral Views',   number_format( $referrals ), $referrals_chg, '#8c7000' ),
              array( 'Mobile Views',     number_format( $mobile ),    '',              '#6b3fa0' ),
          );
          foreach ( $cards as $card ) : ?>
          <td width="25%" style="text-align:center; vertical-align:top;">
            <table width="100%" cellpadding="0" cellspacing="0" style="background:#f8f9fa; border:1px solid #e2e4e7; border-radius:4px; padding:12px 8px;">
              <tr><td style="font-size:22px; font-weight:700; color:<?php echo esc_attr( $card[3] ); ?>; text-align:center; line-height:1;">
                <?php echo esc_html( $card[1] ); ?>
              </td></tr>
              <tr><td style="font-size:11px; color:#646970; text-align:center; padding-top:4px;">
                <?php echo esc_html( $card[0] ); ?>
              </td></tr>
              <?php if ( $card[2] ) : ?>
              <tr><td style="font-size:11px; text-align:center; padding-top:3px;">
                <?php echo wp_kses_post( $card[2] ); ?>
                <span style="color:#aaa; font-size:10px;"> vs prior period</span>
              </td></tr>
              <?php endif; ?>
            </table>
          </td>
          <?php endforeach; ?>
        </tr>
      </table>
    </td>
  </tr>

  <?php if ( ! empty( $d['filtered_bots'] ) ) : ?>
  <!-- Filtered-traffic receipt -->
  <tr>
    <td style="padding:10px 40px 0;">
      <div style="font-size:12px; color:#646970; background:#f0f6fb; border-left:3px solid #2271b1; border-radius:3px; padding:8px 12px; line-height:1.5;">
        🛡 Plus <strong><?php echo esc_html( number_format( (int) $d['filtered_bots'] ) ); ?></strong> hits filtered as automated traffic — caught by bot detection and not counted above.
      </div>
    </td>
  </tr>
  <?php endif; ?>

  <!-- WooCommerce sales -->
  <?php if ( ! empty( $d['woo'] ) ) :
      $w   = $d['woo'];
      $ws  = $w['stats'];
      $wp  = $w['prev'];
      $cur = $w['currency'];
      $rev_chg = $show_changes ? self::pct_change( (int) round( (float) $ws->total_revenue ), (int) round( (float) $wp->total_revenue ) ) : '';
      $ord_chg = $show_changes ? self::pct_change( (int) $ws->order_count, (int) $wp->order_count ) : '';
      $woo_cards = array(
          array( 'Revenue',    $cur . number_format( (float) $ws->total_revenue, 2 ),   $rev_chg, '#1d7917' ),
          array( 'Orders',     number_format( (int) $ws->order_count ),                 $ord_chg, '#2271b1' ),
          array( 'Avg Order',  $cur . number_format( (float) $ws->avg_order_value, 2 ), '',       '#8c7000' ),
          array( 'Conversion', number_format( (float) $ws->conversion_rate, 2 ) . '%',  '',       '#6b3fa0' ),
      );
  ?>
  <tr>
    <td style="padding:24px 32px 0;">
      <div style="font-size:14px; font-weight:700; color:#1d2327; margin-bottom:10px; padding-bottom:8px; border-bottom:2px solid #1d7917;">
        🛒 WooCommerce Sales
      </div>
      <table width="100%" cellpadding="0" cellspacing="8">
        <tr>
          <?php foreach ( $woo_cards as $card ) : ?>
          <td width="25%" style="text-align:center; vertical-align:top;">
            <table width="100%" cellpadding="0" cellspacing="0" style="background:#f8f9fa; border:1px solid #e2e4e7; border-radius:4px; padding:12px 8px;">
              <tr><td style="font-size:17px; font-weight:700; color:<?php echo esc_attr( $card[3] ); ?>; text-align:center; line-height:1.1;">
                <?php echo esc_html( $card[1] ); ?>
              </td></tr>
              <tr><td style="font-size:11px; color:#646970; text-align:center; padding-top:4px;">
                <?php echo esc_html( $card[0] ); ?>
              </td></tr>
              <?php if ( $card[2] ) : ?>
              <tr><td style="font-size:11px; text-align:center; padding-top:3px;"><?php echo wp_kses_post( $card[2] ); ?></td></tr>
              <?php endif; ?>
            </table>
          </td>
          <?php endforeach; ?>
        </tr>
      </table>
      <?php if ( (int) $ws->order_count > 0 && ! empty( $w['sources'] ) ) : ?>
      <div style="font-size:12px; font-weight:700; color:#646970; margin:14px 0 6px;">Revenue by source</div>
      <table width="100%" cellpadding="0" cellspacing="0">
        <?php foreach ( $w['sources'] as $src ) : ?>
        <tr>
          <td style="padding:6px 0; border-bottom:1px solid #f0f0f0; font-size:12px; color:#1d2327;">
            <?php echo esc_html( $src->referrer_host !== '' ? $src->referrer_host : 'Direct / none' ); ?>
          </td>
          <td style="padding:6px 0; border-bottom:1px solid #f0f0f0; font-size:12px; font-weight:700; text-align:right; color:#1d2327;">
            <?php echo esc_html( $cur . number_format( (float) $src->revenue, 2 ) ); ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </table>
      <?php else : ?>
      <p style="font-size:12px; color:#999; margin:8px 0 0;">No sales in this period.</p>
      <?php endif; ?>
    </td>
  </tr>
  <?php endif; ?>

  <!-- Top Posts -->
  <?php if ( ! empty( $d['show_top_posts'] ) && ! empty( $d['top_posts'] ) ) : ?>
  <tr>
    <td style="padding:24px 32px 0;">
      <div style="font-size:14px; font-weight:700; color:#1d2327; margin-bottom:10px; padding-bottom:8px; border-bottom:2px solid #2271b1;">
        Top Posts
      </div>
      <table width="100%" cellpadding="0" cellspacing="0">
        <?php
        $max_post_views = max( 1, $d['top_posts'][0]['views'] );
        foreach ( $d['top_posts'] as $i => $post ) :
            $bar_pct = round( $post['views'] / $max_post_views * 100 );
        ?>
        <tr>
          <td style="padding:7px 0; border-bottom:1px solid #f0f0f0; vertical-align:middle;" width="28">
            <span style="display:inline-block; width:22px; height:22px; border-radius:50%; background:#e8f0fb; color:#2271b1; font-size:11px; font-weight:700; text-align:center; line-height:22px;">
              <?php echo esc_html( $i + 1 ); ?>
            </span>
          </td>
          <td style="padding:7px 8px; border-bottom:1px solid #f0f0f0; vertical-align:middle;">
            <a href="<?php echo esc_url( $post['url'] ); ?>" style="color:#2271b1; text-decoration:none; font-size:13px; font-weight:500;">
              <?php echo esc_html( $post['title'] ); ?>
            </a>
            <div style="margin-top:4px; height:5px; background:#e5e5e5; border-radius:3px; overflow:hidden;">
              <div style="height:5px; background:#2271b1; width:<?php echo esc_attr( $bar_pct ); ?>%; border-radius:3px;"></div>
            </div>
          </td>
          <td style="padding:7px 0; border-bottom:1px solid #f0f0f0; vertical-align:middle; text-align:right; white-space:nowrap;" width="70">
            <span style="font-size:13px; font-weight:700; color:#1d2327;"><?php echo number_format( $post['views'] ); ?></span>
            <span style="font-size:10px; color:#999;"> views</span>
          </td>
        </tr>
        <?php endforeach; ?>
      </table>
    </td>
  </tr>
  <?php endif; ?>

  <!-- Referrers + Devices (two columns) -->
  <?php if ( ! empty( $d['show_referrers'] ) || ! empty( $d['show_devices'] ) ) : ?>
  <tr>
    <td style="padding:20px 32px 0;">
      <table width="100%" cellpadding="0" cellspacing="0">
        <tr valign="top">

          <!-- Referrers -->
          <?php if ( ! empty( $d['show_referrers'] ) ) : ?>
          <td width="<?php echo ! empty( $d['show_devices'] ) ? '55%' : '100%'; ?>" style="padding-right:<?php echo ! empty( $d['show_devices'] ) ? '16px' : '0'; ?>;">
            <div style="font-size:14px; font-weight:700; color:#1d2327; margin-bottom:10px; padding-bottom:8px; border-bottom:2px solid #1d7917;">
              Top Referrers
            </div>
            <?php if ( ! empty( $d['referrers'] ) ) : ?>
            <table width="100%" cellpadding="0" cellspacing="0">
              <?php foreach ( $d['referrers'] as $ref ) : ?>
              <tr>
                <td style="padding:6px 0; border-bottom:1px solid #f0f0f0; font-size:12px; color:#1d2327;">
                  <span style="display:inline-block; width:8px; height:8px; border-radius:50%; background:#<?php
                    echo $ref->referrer_type === 'search' ? '2271b1' : ( $ref->referrer_type === 'social' ? '8c7000' : ( $ref->referrer_type === 'ai' ? '7c3aed' : '6b3fa0' ) );
                  ?>; margin-right:6px;"></span>
                  <?php echo esc_html( $ref->referrer_host ); ?>
                </td>
                <td style="padding:6px 0; border-bottom:1px solid #f0f0f0; font-size:12px; font-weight:700; text-align:right; color:#1d2327;">
                  <?php echo number_format( (int) $ref->view_count ); ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </table>
            <?php else : ?>
            <p style="font-size:12px; color:#999; margin:0;">No referral data for this period.</p>
            <?php endif; ?>
          </td>
          <?php endif; ?>

          <!-- Device split -->
          <?php if ( ! empty( $d['show_devices'] ) ) : ?>
          <td width="<?php echo ! empty( $d['show_referrers'] ) ? '45%' : '100%'; ?>">
            <div style="font-size:14px; font-weight:700; color:#1d2327; margin-bottom:10px; padding-bottom:8px; border-bottom:2px solid #8c7000;">
              Devices
            </div>
            <?php
            $dev_rows = array(
                array( 'Desktop', $desktop_pct, '#2271b1' ),
                array( 'Mobile',  $mobile_pct,  '#d63638' ),
                array( 'Tablet',  $tablet_pct,  '#8c7000' ),
            );
            foreach ( $dev_rows as $dev ) : ?>
            <div style="margin-bottom:8px;">
              <table width="100%" cellpadding="0" cellspacing="0">
                <tr>
                  <td style="font-size:12px; color:#1d2327;"><?php echo esc_html( $dev[0] ); ?></td>
                  <td style="font-size:12px; font-weight:700; text-align:right; color:#1d2327;"><?php echo esc_html( number_format_i18n( $dev[1] ) ); ?>%</td>
                </tr>
              </table>
              <div style="height:6px; background:#e5e5e5; border-radius:3px; margin-top:3px; overflow:hidden;">
                <div style="height:6px; background:<?php echo esc_attr( $dev[2] ); ?>; width:<?php echo (int) $dev[1]; ?>%; border-radius:3px;"></div>
              </div>
            </div>
            <?php endforeach; ?>
          </td>
          <?php endif; ?>

        </tr>
      </table>
    </td>
  </tr>
  <?php endif; ?>

  <!-- CTA button -->
  <tr>
    <td style="padding:24px 32px;">
      <table cellpadding="0" cellspacing="0">
        <tr>
          <td style="background:#2271b1; border-radius:4px; padding:10px 20px;">
            <a href="<?php echo esc_url( $reports_url ); ?>" style="color:#ffffff; text-decoration:none; font-size:13px; font-weight:600;">
              View Full Reports →
            </a>
          </td>
        </tr>
      </table>
    </td>
  </tr>

  <!-- Footer -->
  <tr>
    <td style="padding:16px 32px; background:#f8f9fa; border-top:1px solid #e2e4e7;">
      <table width="100%" cellpadding="0" cellspacing="0">
        <tr>
          <td style="font-size:11px; color:#aaa;">
            This report covers <?php echo esc_html( $from ); ?> to <?php echo esc_html( $to ); ?>.
            Sent by <?php echo esc_html( greenorb_statistics_brand_name() ); ?> on <?php echo esc_html( $site_name ); ?>.
          </td>
          <td align="right" style="font-size:11px; color:#aaa; white-space:nowrap;">
            <a href="<?php echo esc_url( $settings_url ); ?>" style="color:#aaa;">Manage email settings</a>
          </td>
        </tr>
      </table>
    </td>
  </tr>

</table>
<!-- /Container -->

</td></tr>
</table>
<!-- /Outer wrapper -->

</body>
</html>
        <?php
        return (string) ob_get_clean();
    }


    // ── Admin: settings page ─────────────────────────────────────────────

    public static function register_menu(): void {
        add_submenu_page(
            'greenorb-statistics',
            greenorb_statistics_brand_name() . ' — Email Reports',
            '📧 Email Reports',
            GreenOrbStatistics_Capabilities::MANAGE,
            'greenorb-email-reports',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render_settings_page' ), 'email-reports:settings' )
        );
    }

    public static function render_settings_page(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'greenorb-statistics' ) );
        }

        // Flash messages
        if ( isset( $_GET['saved'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>✅ Email report settings saved.</p></div>';
        }
        if ( isset( $_GET['test_sent'] ) ) {
            $addr = sanitize_email( wp_unslash( $_GET['test_sent'] ) );
            echo '<div class="notice notice-success is-dismissible"><p>✅ Test report sent to ' . esc_html( $addr ) . '.</p></div>';
        }
        if ( isset( $_GET['test_failed'] ) ) {
            echo '<div class="notice notice-error is-dismissible"><p>❌ Test email failed to send. Check that your WordPress installation can send email (wp_mail is working).</p></div>';
        }
        if ( isset( $_GET['no_recipients'] ) ) {
            echo '<div class="notice notice-error is-dismissible"><p>❌ No valid recipient email addresses found. Please add at least one recipient before sending a test.</p></div>';
        }
        if ( isset( $_GET['spike_test_sent'] ) ) {
            $addr = sanitize_email( wp_unslash( $_GET['spike_test_sent'] ) );
            echo '<div class="notice notice-success is-dismissible"><p>✅ Test spike alert sent to ' . esc_html( $addr ) . '.</p></div>';
        }
        if ( isset( $_GET['spike_test_failed'] ) ) {
            echo '<div class="notice notice-error is-dismissible"><p>❌ Test spike alert could not be sent — no valid recipients configured.</p></div>';
        }

        $next_cron_ts = wp_next_scheduled( self::CRON_HOOK );

        GreenOrbStatistics_View::page( 'email-reports/settings', array(
            'breadcrumbs'      => GreenOrbStatistics_Breadcrumbs::get_incoming(),
            'breadcrumb_title' => 'Email Reports',
            'enabled'      => (bool) get_option( 'greenorb_statistics_email_enabled', false ),
            'recipients'   => get_option( 'greenorb_statistics_email_recipients', get_option( 'admin_email' ) ),
            'frequency'    => get_option( 'greenorb_statistics_email_frequency', 'weekly' ),
            'weekly_day'   => (int) get_option( 'greenorb_statistics_email_weekly_day', 1 ),
            'monthly_day'  => (int) get_option( 'greenorb_statistics_email_monthly_day', 1 ),
            'last_sent'    => get_option( 'greenorb_statistics_email_last_sent', '' ),
            'next_cron'    => $next_cron_ts ? get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $next_cron_ts ), 'Y-m-d H:i' ) : 'Not scheduled',
            'days_of_week' => array( 0 => 'Sunday', 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday' ),
            // Content options
            'intro'          => get_option( 'greenorb_statistics_email_intro', '' ),
            'show_changes'   => (bool) get_option( 'greenorb_statistics_email_show_changes',   true ),
            'show_top_posts' => (bool) get_option( 'greenorb_statistics_email_show_top_posts', true ),
            'show_referrers' => (bool) get_option( 'greenorb_statistics_email_show_referrers', true ),
            'show_devices'   => (bool) get_option( 'greenorb_statistics_email_show_devices',   true ),
            'show_woo'       => (bool) get_option( 'greenorb_statistics_email_show_woo',       true ),
            'woo_active'     => ( GreenOrbStatistics_Module_Loader::woo_analytics_available() && (bool) get_option( 'greenorb_statistics_woo_enabled', true ) ),
        ) );
    }


    // ── Admin POST handlers ───────────────────────────────────────────────

    public static function handle_save_settings(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) wp_die( 'Unauthorised', 403 );
        check_admin_referer( 'greenorb_statistics_email_settings' );

        update_option( 'greenorb_statistics_email_enabled',
            isset( $_POST['greenorb_statistics_email_enabled'] ) ? 1 : 0 );

        update_option( 'greenorb_statistics_email_recipients',
            sanitize_textarea_field( wp_unslash( $_POST['greenorb_statistics_email_recipients'] ?? '' ) ) );

        $valid_freqs = array( 'daily', 'weekly', 'biweekly', 'monthly' );
        $freq = isset( $_POST['greenorb_statistics_email_frequency'] )
            ? sanitize_key( wp_unslash( $_POST['greenorb_statistics_email_frequency'] ) ) : 'weekly';
        update_option( 'greenorb_statistics_email_frequency',
            in_array( $freq, $valid_freqs, true ) ? $freq : 'weekly' );

        update_option( 'greenorb_statistics_email_weekly_day',
            min( 6, max( 0, absint( wp_unslash( $_POST['greenorb_statistics_email_weekly_day'] ?? 1 ) ) ) ) );

        update_option( 'greenorb_statistics_email_monthly_day',
            min( 28, max( 1, absint( wp_unslash( $_POST['greenorb_statistics_email_monthly_day'] ?? 1 ) ) ) ) );

        // Content options
        update_option( 'greenorb_statistics_email_intro',
            sanitize_text_field( wp_unslash( $_POST['greenorb_statistics_email_intro'] ?? '' ) ) );
        update_option( 'greenorb_statistics_email_show_changes',   isset( $_POST['greenorb_statistics_email_show_changes'] )   ? 1 : 0 );
        update_option( 'greenorb_statistics_email_show_top_posts', isset( $_POST['greenorb_statistics_email_show_top_posts'] ) ? 1 : 0 );
        update_option( 'greenorb_statistics_email_show_referrers', isset( $_POST['greenorb_statistics_email_show_referrers'] ) ? 1 : 0 );
        update_option( 'greenorb_statistics_email_show_devices',   isset( $_POST['greenorb_statistics_email_show_devices'] )   ? 1 : 0 );
        update_option( 'greenorb_statistics_email_show_woo',       isset( $_POST['greenorb_statistics_email_show_woo'] )       ? 1 : 0 );

        wp_safe_redirect( add_query_arg( array( 'page' => 'greenorb-email-reports', 'saved' => '1' ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public static function handle_send_test(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) wp_die( 'Unauthorised', 403 );
        check_admin_referer( 'greenorb_statistics_send_test_email' );

        $recipients = self::get_recipients();
        if ( empty( $recipients ) ) {
            wp_safe_redirect( add_query_arg( array( 'page' => 'greenorb-email-reports', 'no_recipients' => '1' ), admin_url( 'admin.php' ) ) );
            exit;
        }

        $frequency = get_option( 'greenorb_statistics_email_frequency', 'weekly' );
        $sent      = self::send( $frequency, true );

        if ( $sent ) {
            wp_safe_redirect( add_query_arg( array( 'page' => 'greenorb-email-reports', 'test_sent' => rawurlencode( $recipients[0] ) ), admin_url( 'admin.php' ) ) );
        } else {
            wp_safe_redirect( add_query_arg( array( 'page' => 'greenorb-email-reports', 'test_failed' => '1' ), admin_url( 'admin.php' ) ) );
        }
        exit;
    }
}

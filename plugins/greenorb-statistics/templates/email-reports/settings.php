<?php
/**
 * Template: Email Reports Settings Page
 *
 * Expected $data keys:
 *   enabled       (bool)    Whether email reports are enabled
 *   recipients    (string)  Recipient email addresses (raw option value)
 *   frequency     (string)  'daily'|'weekly'|'biweekly'|'monthly'
 *   weekly_day    (int)     0–6, day of week for weekly/biweekly sends
 *   monthly_day   (int)     1–28, day of month for monthly sends
 *   last_sent     (string)  MySQL datetime of last send, or ''
 *   next_cron     (string)  Human-readable next scheduled check
 *   days_of_week  (array)   Map of int => day name (0 => 'Sunday' …)
 *
 * Override: copy to {theme}/greenorb-statistics/email-reports/settings.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.

$enabled     = $data['enabled'];
$frequency   = $data['frequency'];
$weekly_day  = $data['weekly_day'];
$monthly_day = $data['monthly_day'];
?>
<div class="wrap greenorb-wrap">
    <h1>📧 Email Reports</h1>
    <p class="description greenorb-email-intro">
        Send scheduled HTML email summaries of your site's traffic directly to your inbox.
        Reports include views, unique visitors, top posts, referrers, and device breakdown.
    </p>

    <div class="greenorb-email-status-box">
        <table width="100%" cellpadding="0" cellspacing="0">
            <tr>
                <td class="greenorb-email-status-label">Status</td>
                <td class="greenorb-email-status-value" style="--greenorb-email-status-color:<?php echo $enabled ? '#1d7917' : '#d63638'; ?>;">
                    <?php echo $enabled ? '✅ Enabled' : '⏸ Disabled'; ?>
                </td>
            </tr>
            <tr><td colspan="2" class="greenorb-email-status-gap"></td></tr>
            <tr>
                <td class="greenorb-email-status-label">Last sent</td>
                <td class="greenorb-email-status-data">
                    <?php echo $data['last_sent'] ? esc_html( get_date_from_gmt( $data['last_sent'], 'M j, Y g:i a' ) ) : 'Never'; ?>
                </td>
            </tr>
            <tr><td colspan="2" class="greenorb-email-status-gap"></td></tr>
            <tr>
                <td class="greenorb-email-status-label">Next scheduled check</td>
                <td class="greenorb-email-status-data"><?php echo esc_html( $data['next_cron'] ); ?></td>
            </tr>
        </table>
    </div>

    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
          class="greenorb-email-settings-form">
        <?php wp_nonce_field( 'greenorb_statistics_email_settings' ); ?>
        <input type="hidden" name="action" value="greenorb_statistics_save_email_settings">

        <table class="form-table greenorb-email-form-table">
            <tr>
                <th scope="row" class="greenorb-email-th">Enable reports</th>
                <td>
                    <label>
                        <input type="checkbox" name="greenorb_statistics_email_enabled" value="1" <?php checked( $enabled ); ?>>
                        Send scheduled email reports
                    </label>
                </td>
            </tr>
            <tr>
                <th scope="row" class="greenorb-email-th--narrow">Recipients</th>
                <td>
                    <textarea name="greenorb_statistics_email_recipients" rows="3" class="greenorb-email-recipients"><?php echo esc_textarea( $data['recipients'] ); ?></textarea>
                    <p class="description">One email address per line, or comma-separated. All listed addresses will receive every report.</p>
                </td>
            </tr>
            <tr>
                <th scope="row" class="greenorb-email-th--narrow">Frequency</th>
                <td>
                    <?php
                    $freqs = array(
                        'daily'    => 'Daily — yesterday\'s stats, every morning',
                        'weekly'   => 'Weekly — last 7 days',
                        'biweekly' => 'Bi-weekly — last 14 days, every other week',
                        'monthly'  => 'Monthly — last 30 days',
                    );
                    foreach ( $freqs as $val => $label ) : ?>
                    <label class="greenorb-email-freq-label">
                        <input type="radio" name="greenorb_statistics_email_frequency" value="<?php echo esc_attr( $val ); ?>"
                               <?php checked( $frequency, $val ); ?>>
                        <?php echo esc_html( $label ); ?>
                    </label>
                    <?php endforeach; ?>
                </td>
            </tr>
            <tr id="greenorb-weekly-row" <?php echo in_array( $frequency, array( 'weekly', 'biweekly' ), true ) ? '' : 'class="greenorb-hidden"'; ?>>
                <th scope="row" class="greenorb-email-th--narrow">Send on day</th>
                <td>
                    <select name="greenorb_statistics_email_weekly_day">
                        <?php foreach ( $data['days_of_week'] as $num => $name ) : ?>
                        <option value="<?php echo esc_attr( $num ); ?>" <?php selected( $weekly_day, $num ); ?>><?php echo esc_html( $name ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description">Day of the week to send the weekly or bi-weekly report.</p>
                </td>
            </tr>
            <tr id="greenorb-monthly-row" <?php echo $frequency === 'monthly' ? '' : 'class="greenorb-hidden"'; ?>>
                <th scope="row" class="greenorb-email-th--narrow">Send on day</th>
                <td>
                    <select name="greenorb_statistics_email_monthly_day">
                        <?php for ( $d = 1; $d <= 28; $d++ ) : ?>
                        <option value="<?php echo esc_attr( $d ); ?>" <?php selected( $monthly_day, $d ); ?>><?php echo esc_html( $d ); ?></option>
                        <?php endfor; ?>
                    </select>
                    <p class="description">Day of the month to send the monthly report (1–28, to avoid end-of-month variation).</p>
                </td>
            </tr>

            <tr><th colspan="2" style="padding-top:20px;"><span style="font-size:14px;font-weight:600;">Content</span></th></tr>
            <tr>
                <th scope="row" class="greenorb-email-th--narrow">Intro line</th>
                <td>
                    <input type="text" name="greenorb_statistics_email_intro" class="regular-text" value="<?php echo esc_attr( $data['intro'] ); ?>" placeholder="Optional sentence shown under the header">
                    <p class="description">A short line shown at the top of every report (e.g. your site name or a note).</p>
                </td>
            </tr>
            <tr>
                <th scope="row" class="greenorb-email-th--narrow">Comparisons</th>
                <td>
                    <label><input type="checkbox" name="greenorb_statistics_email_show_changes" value="1" <?php checked( $data['show_changes'] ); ?>> Show ▲/▼ change vs the previous period</label>
                </td>
            </tr>
            <tr>
                <th scope="row" class="greenorb-email-th--narrow">Sections</th>
                <td>
                    <label style="display:block;margin-bottom:5px;"><input type="checkbox" name="greenorb_statistics_email_show_top_posts" value="1" <?php checked( $data['show_top_posts'] ); ?>> Top pages</label>
                    <label style="display:block;margin-bottom:5px;"><input type="checkbox" name="greenorb_statistics_email_show_referrers" value="1" <?php checked( $data['show_referrers'] ); ?>> Traffic sources</label>
                    <label style="display:block;margin-bottom:5px;"><input type="checkbox" name="greenorb_statistics_email_show_devices" value="1" <?php checked( $data['show_devices'] ); ?>> Devices</label>
                    <?php if ( $data['woo_active'] ) : ?>
                    <label style="display:block;"><input type="checkbox" name="greenorb_statistics_email_show_woo" value="1" <?php checked( $data['show_woo'] ); ?>> WooCommerce sales (revenue, orders &amp; top sources)</label>
                    <?php else : ?>
                    <?php if ( $data['show_woo'] ) : ?><input type="hidden" name="greenorb_statistics_email_show_woo" value="1"><?php endif; ?>
                    <label style="display:block;color:#999;"><input type="checkbox" disabled <?php checked( $data['show_woo'] ); ?>> WooCommerce sales <em>(activate WooCommerce to enable)</em></label>
                    <?php endif; ?>
                    <p class="description">The summary totals are always included; these toggle the optional blocks. WooCommerce sales sits at the top, above these.</p>
                </td>
            </tr>
        </table>

        <p class="greenorb-email-form-actions">
            <input type="submit" class="button button-primary" value="💾 Save Settings">
        </p>
    </form>

    <h2>Send Test Report</h2>
    <p class="description greenorb-email-test-desc">
        Sends a report immediately using your current settings, regardless of the schedule.
        The report will cover the same period as your configured frequency would use.
        This does not count as the actual scheduled send.
    </p>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="greenorb-email-test-form">
        <?php wp_nonce_field( 'greenorb_statistics_send_test_email' ); ?>
        <input type="hidden" name="action" value="greenorb_statistics_send_test_email">
        <input type="submit" class="button button-secondary" value="📤 Send Test Report Now">
    </form>

    <?php do_action( 'greenorb_statistics_email_settings_extra' ); ?>

</div>

<?php
GreenOrbStatistics_Inline_Script::add( <<<'JS'
var radios     = document.querySelectorAll( '[name="greenorb_statistics_email_frequency"]' );
var weeklyRow  = document.getElementById( 'greenorb-weekly-row' );
var monthlyRow = document.getElementById( 'greenorb-monthly-row' );
function update() {
    var checked = document.querySelector( '[name="greenorb_statistics_email_frequency"]:checked' );
    if ( ! checked || ! weeklyRow || ! monthlyRow ) return;
    var val = checked.value;
    weeklyRow.classList.toggle( 'greenorb-hidden',  ! ( val === 'weekly' || val === 'biweekly' ) );
    monthlyRow.classList.toggle( 'greenorb-hidden', val !== 'monthly' );
}
radios.forEach( function( r ) { r.addEventListener( 'change', update ); } );
update();
JS );
?>

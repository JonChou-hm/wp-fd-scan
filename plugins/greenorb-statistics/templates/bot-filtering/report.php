<?php
/**
 * Template: Bot Filtering report
 *
 * Expected $data keys:
 *   range, from, to, range_label, base_url
 *   breakdown     (array)   get_exclusion_breakdown(): total_bot_filtered,
 *                           total_excluded, bot_reasons[], privacy_reasons[]
 *   trend_chart   (array)   Chart.js config; trend_empty (bool)
 *   flagged_rows  (array)   [ chip, is_uuid, reason, reason_long, views, sessions,
 *                           country, first_seen, last_seen, detail_url ]
 *   flagged_count (int)     Total currently-flagged visitors
 *   dc_count      (int)     Visitors flagged for a data-centre network (0 unless can_manage)
 *   wave_count    (int)     Visitors flagged as part of a bot wave (0 unless can_manage)
 *   last_scan     (int)     Unix ts of last behavioural scan, or 0
 *   sensitivity   (string)  Human label; sensitivity_off (bool)
 *   bot_list      (array)   Bot_List_Updater::get_status() — count, date, …
 *   can_manage    (bool)    settings_url (string), visitors_url (string)
 *
 * Override: copy to {theme}/greenorb-statistics/bot-filtering/report.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.

$bf         = $data['breakdown'];
$bf_privacy = 0;
foreach ( $bf['privacy_reasons'] as $pr ) { $bf_privacy += (int) $pr['count']; }
$bf_bot_max = 0;
foreach ( $bf['bot_reasons'] as $br ) { $bf_bot_max = max( $bf_bot_max, (int) $br['count'] ); }
?>
<div class="wrap greenorb-wrap">
    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'] ?? array(), 'Bot Filtering' ); ?>
        <div>
            <h1>🛡 Bot Filtering</h1>
            <p class="greenorb-subtitle">Automated traffic filtered out before counting — <?php echo esc_html( $data['range_label'] ); ?></p>
        </div>
    </div>

    <?php GreenOrbStatistics_Reports_Module::render_date_picker( $data['range'], $data['from'], $data['to'], $data['base_url'] ); ?>

    <?php if ( $data['sensitivity_off'] ) : ?>
    <div class="notice notice-warning inline greenorb-bf-notice">
        <p>🛡 Bot filtering is currently switched <strong>off</strong> — all traffic is being counted, including bots.
        <?php if ( $data['can_manage'] ) : ?><a href="<?php echo esc_url( $data['settings_url'] ); ?>">Turn it on →</a><?php endif; ?></p>
    </div>
    <?php endif; ?>

    <!-- Summary cards -->
    <div class="greenorb-cards">
        <div class="greenorb-card">
            <div class="greenorb-card-label">🛡 Bot hits filtered</div>
            <div class="greenorb-card-value"><?php echo number_format( (int) $bf['total_bot_filtered'] ); ?></div>
            <div class="greenorb-card-sub">rejected before counting</div>
        </div>
        <div class="greenorb-card">
            <div class="greenorb-card-label">🤖 Visitors flagged</div>
            <div class="greenorb-card-value"><?php echo number_format( (int) $data['flagged_count'] ); ?></div>
            <div class="greenorb-card-sub">by the behaviour scan<?php
                if ( $data['last_scan'] > 0 ) {
                    echo ' &middot; last ran ' . esc_html( human_time_diff( (int) $data['last_scan'] ) ) . ' ago';
                } ?></div>
        </div>
        <div class="greenorb-card">
            <div class="greenorb-card-label">🔒 Your own exclusions</div>
            <div class="greenorb-card-value"><?php echo number_format( $bf_privacy ); ?></div>
            <div class="greenorb-card-sub">privacy &amp; settings (not bots)</div>
        </div>
        <div class="greenorb-card">
            <div class="greenorb-card-label">⚙️ Sensitivity</div>
            <div class="greenorb-card-value greenorb-card-value--sm"><?php echo esc_html( $data['sensitivity'] ); ?></div>
            <div class="greenorb-card-sub"><?php
                $bl_count = isset( $data['bot_list']['count'] ) ? (int) $data['bot_list']['count'] : 0;
                echo $bl_count > 0 ? esc_html( number_format( $bl_count ) . ' signatures' ) : '&nbsp;';
                if ( $data['can_manage'] ) { echo ' &middot; <a href="' . esc_url( $data['settings_url'] ) . '">configure</a>'; }
            ?></div>
        </div>
    </div>

    <!-- Trend -->
    <div class="greenorb-panel greenorb-panel--mb">
        <div class="greenorb-panel-header">
            <h2 class="greenorb-panel-h2">📈 Filtered traffic over time</h2>
        </div>
        <?php if ( $data['trend_empty'] ) : ?>
        <p class="greenorb-empty">No bot traffic was filtered in this period.</p>
        <?php else : ?>
        <?php GreenOrbStatistics_Chart_Helper::render_canvas( 'greenorb-bf-trend', $data['trend_chart'], '260px' ); ?>
        <?php endif; ?>
    </div>

    <!-- Reason breakdown -->
    <div class="greenorb-panel greenorb-panel--mb">
        <div class="greenorb-panel-header">
            <h2 class="greenorb-panel-h2">🤖 Why traffic was filtered</h2>
            <p class="greenorb-panel-desc">Every rejection reason for this period. The top group is automated traffic (bots); the second group is traffic you chose not to count — these are <em>not</em> counted as bots.</p>
        </div>

        <?php if ( empty( $bf['bot_reasons'] ) ) : ?>
        <p class="greenorb-empty">No bot traffic filtered in this period.</p>
        <?php else : ?>
        <table class="widefat greenorb-table greenorb-bf-table">
            <thead><tr><th>Bot rejection reason</th><th class="greenorb-num">Hits</th><th class="greenorb-bar-col"></th></tr></thead>
            <tbody>
                <?php foreach ( $bf['bot_reasons'] as $br ) :
                    $pct = $bf_bot_max > 0 ? round( (int) $br['count'] / $bf_bot_max * 100 ) : 0; ?>
                <tr>
                    <td><?php echo esc_html( $br['label'] ); ?></td>
                    <td class="greenorb-num"><?php echo number_format( (int) $br['count'] ); ?></td>
                    <td class="greenorb-bar-col"><span class="greenorb-bar-track"><span class="greenorb-bar-fill" style="--greenorb-bar-w:<?php echo (int) $pct; ?>%;"></span></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>

        <?php if ( ! empty( $bf['privacy_reasons'] ) ) : ?>
        <h3 class="greenorb-bf-subhead">🔒 Your own exclusions (not bots)</h3>
        <table class="widefat greenorb-table greenorb-bf-table">
            <thead><tr><th>Reason</th><th class="greenorb-num">Hits</th></tr></thead>
            <tbody>
                <?php foreach ( $bf['privacy_reasons'] as $pr ) : ?>
                <tr>
                    <td><?php echo esc_html( $pr['label'] ); ?></td>
                    <td class="greenorb-num"><?php echo number_format( (int) $pr['count'] ); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

    <!-- Flagged visitors -->
    <div class="greenorb-panel greenorb-panel--mb">
        <div class="greenorb-panel-header">
            <h2 class="greenorb-panel-h2">🤖 Flagged visitors</h2>
            <p class="greenorb-panel-desc">Visitors flagged as likely automation: either the daily behaviour scan caught them (one page, no interaction, no input signal, spread over repeat sessions, burned through in a single sitting, or arriving in a wave of look-alike visitors), or they came from a data-centre network. These are <strong>still counted</strong> in your stats — flagging is a signal, not a filter. Open a profile to confirm or clear the flag.</p>
        </div>
        <?php if ( (int) $data['dc_count'] > 0 ) : ?>
        <form class="greenorb-bf-dc-delete" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
              onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( sprintf( 'Delete all %d visitors flagged for a data-centre network? Their visits are removed and the affected daily totals recalculated. This cannot be undone.', (int) $data['dc_count'] ) ) ); ?>);">
            <?php wp_nonce_field( 'greenorb_statistics_dc_delete' ); ?>
            <input type="hidden" name="action" value="greenorb_statistics_dc_delete">
            <button type="submit" class="button greenorb-vd-bot-delete">🗑 Delete all <?php echo number_format( (int) $data['dc_count'] ); ?> data-centre visitors</button>
            <span class="description">Check the list first: a real person on a VPN can be flagged too. Open their profile and press <em>Not a bot</em> to keep them.</span>
        </form>
        <?php endif; ?>
        <?php if ( (int) ( $data['wave_count'] ?? 0 ) > 0 ) : ?>
        <form class="greenorb-bf-dc-delete" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
              onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( sprintf( 'Delete all %d visitors flagged as part of a bot wave? Their visits are removed and the affected daily totals recalculated. This cannot be undone.', (int) $data['wave_count'] ) ) ); ?>);">
            <?php wp_nonce_field( 'greenorb_statistics_wave_delete' ); ?>
            <input type="hidden" name="action" value="greenorb_statistics_wave_delete">
            <button type="submit" class="button greenorb-vd-bot-delete">🗑 Delete all <?php echo number_format( (int) $data['wave_count'] ); ?> bot-wave visitors</button>
            <span class="description">Each one viewed a single page and did nothing else. If one looks like a real person, open their profile and press <em>Not a bot</em> to keep them.</span>
        </form>
        <?php endif; ?>
        <?php if ( empty( $data['flagged_rows'] ) ) : ?>
        <p class="greenorb-empty">No visitors are currently flagged. 🎉</p>
        <?php else : ?>
        <table class="widefat greenorb-table">
            <thead><tr><th>Visitor</th><th>Why</th><th class="greenorb-num">Sessions</th><th class="greenorb-num">Views</th><th>Country</th><th>First seen</th><th>Last seen</th></tr></thead>
            <tbody>
                <?php foreach ( $data['flagged_rows'] as $fr ) : ?>
                <tr>
                    <td><a class="greenorb-visitor-chip" href="<?php echo esc_url( $fr['detail_url'] ); ?>"><?php echo esc_html( $fr['chip'] ); ?><?php echo $fr['is_uuid'] ? '' : '…'; ?></a></td>
                    <td><span title="<?php echo esc_attr( $fr['reason_long'] ); ?>"><?php echo esc_html( $fr['reason'] ); ?></span></td>
                    <td class="greenorb-num"><?php echo number_format( $fr['sessions'] ); ?></td>
                    <td class="greenorb-num"><?php echo number_format( $fr['views'] ); ?></td>
                    <td><?php echo $fr['country'] !== '' ? esc_html( $fr['country'] ) : '—'; ?></td>
                    <td><?php echo esc_html( $fr['first_seen'] ); ?></td>
                    <td><?php echo esc_html( $fr['last_seen'] ); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <p class="greenorb-bf-foot"><a href="<?php echo esc_url( $data['visitors_url'] ); ?>">See all visitors →</a></p>
        <?php endif; ?>
    </div>

</div>

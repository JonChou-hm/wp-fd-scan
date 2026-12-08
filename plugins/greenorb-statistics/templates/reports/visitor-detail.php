<?php
/**
 * Template: Visitor Detail
 *
 * Expected $data keys:
 *   hash, hash_short, visitor_id, is_uuid
 *   back_url, journeys_url, visits_url
 *   range, from, to, range_label, vd_base_url
 *   first_seen (string), last_active (string)
 *   total_sessions (int)
 *   total_visits (int), all_time_views (int|null)
 *   unique_pages (int)
 *   total_duration (string)  formatted
 *   avg_duration   (string)  formatted
 *   meta_html (string|null)  safe HTML — spans with class greenorb-vd-meta-item
 *   bot_flagged (bool)  visitor is flagged AND the viewer can act on it
 *   bot_reason  (string)  why the behaviour scan flagged them (plain sentence)
 *   sessions (array)  pre-processed session groups (newest first):
 *     num, date, start_time, page_count, duration, ref_chip, dev_chip, input_chip
 *     visits (array):
 *       time, tl_title, tl_url, tl_stats, duration, referrer_chip,
 *       device_chip, event_chips (array of safe HTML strings)
 *       is_entry (bool), is_exit (bool), has_events (bool)
 *
 * Override: copy to {theme}/greenorb-statistics/reports/visitor-detail.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.
?>
<div class="wrap greenorb-wrap">
    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'], $data['breadcrumb_title'] ); ?>
        <?php if ( empty( $data['error'] ) ) : ?>
        <div>
            <h1 class="greenorb-vd-h1">
                <span class="greenorb-vd-h1-icon"><?php echo $data['is_uuid'] ? '🍪' : '🔒'; ?></span>
                Visitor
                <span class="greenorb-visitor-chip" style="--greenorb-chip-bg:<?php echo esc_attr( $data['chip_bg'] ); ?>; --greenorb-chip-color:<?php echo esc_attr( $data['chip_color'] ); ?>;"><?php echo esc_html( $data['hash_short'] ); ?></span>
            </h1>
        </div>
        <?php endif; ?>
    </div>

    <?php if ( ! empty( $data['error'] ) ) : ?>
        <p class="greenorb-empty"><?php echo esc_html( $data['error'] ); ?></p>
    </div>
    <?php return; endif; ?>

    <div class="greenorb-cards">
        <div class="greenorb-card">
            <div class="greenorb-card-label">First seen</div>
            <div class="greenorb-card-value greenorb-card-value--date"><?php echo esc_html( $data['first_seen'] ?: '—' ); ?></div>
        </div>
        <div class="greenorb-card">
            <div class="greenorb-card-label">Last active</div>
            <div class="greenorb-card-value greenorb-card-value--date"><?php echo esc_html( $data['last_active'] ?: '—' ); ?></div>
        </div>
        <?php if ( $data['total_sessions'] > 0 ) : ?>
        <div class="greenorb-card">
            <div class="greenorb-card-label">Sessions</div>
            <div class="greenorb-card-value"><?php echo (int) $data['total_sessions']; ?></div>
            <div class="greenorb-card-sub"><?php echo esc_html( $data['range_label'] ); ?></div>
        </div>
        <?php endif; ?>
        <div class="greenorb-card">
            <div class="greenorb-card-label">Pages viewed</div>
            <div class="greenorb-card-value"><?php echo number_format( $data['total_visits'] ); ?></div>
            <?php if ( $data['all_time_views'] !== null ) : ?>
            <div class="greenorb-card-sub">All time: <?php echo number_format( $data['all_time_views'] ); ?></div>
            <?php else : ?>
            <div class="greenorb-card-sub"><?php echo esc_html( $data['range_label'] ); ?></div>
            <?php endif; ?>
        </div>
        <div class="greenorb-card">
            <div class="greenorb-card-label">Unique pages</div>
            <div class="greenorb-card-value"><?php echo (int) $data['unique_pages']; ?></div>
        </div>
        <div class="greenorb-card">
            <div class="greenorb-card-label">Total engaged time</div>
            <div class="greenorb-card-value greenorb-card-value--dur"><?php echo $data['total_duration']; // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
        </div>
        <div class="greenorb-card">
            <div class="greenorb-card-label">Avg per page</div>
            <div class="greenorb-card-value greenorb-card-value--dur"><?php echo $data['avg_duration']; // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
        </div>
    </div>

    <?php GreenOrbStatistics_Reports_Module::render_date_picker( $data['range'], $data['from'], $data['to'], $data['vd_base_url'] ); ?>

    <?php if ( $data['meta_html'] ) : ?>
    <div class="greenorb-panel greenorb-vd-meta">
        <?php echo $data['meta_html']; // phpcs:ignore ?>
    </div>
    <?php endif; ?>

    <?php if ( ! empty( $data['bot_flagged'] ) ) : ?>
    <?php // Owner verdict on a 🤖-flagged visitor: confirm human (exempt from
          // future scans) or erase their data (with optional identity block).
          // Both handlers live in GreenOrbStatistics_Bot_Scanner. ?>
    <div class="greenorb-panel greenorb-vd-bot-actions">
        <span class="greenorb-vd-bot-actions-label">
            This visitor is flagged as suspected automation.
            <span class="greenorb-vd-bot-why"><?php echo esc_html( $data['bot_reason'] ); ?></span>
            Your call:
        </span>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <?php wp_nonce_field( 'greenorb_statistics_bot_action' ); ?>
            <input type="hidden" name="action" value="greenorb_statistics_bot_human">
            <input type="hidden" name="visitor" value="<?php echo esc_attr( $data['visitor_hash'] ); ?>">
            <button type="submit" class="button">✅ Not a bot</button>
        </form>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
              onsubmit="return confirm('Delete all recorded data for this visitor? Their visits, sessions and engaged time will be removed and the affected daily totals recalculated. This cannot be undone.');">
            <?php wp_nonce_field( 'greenorb_statistics_bot_action' ); ?>
            <input type="hidden" name="action" value="greenorb_statistics_bot_delete">
            <input type="hidden" name="visitor" value="<?php echo esc_attr( $data['visitor_hash'] ); ?>">
            <label class="greenorb-vd-bot-block-label">
                <input type="checkbox" name="block_future" value="1" checked>
                and stop tracking this visitor
            </label>
            <button type="submit" class="button greenorb-vd-bot-delete">🗑 Delete this visitor's data</button>
        </form>
    </div>
    <?php endif; ?>

    <?php if ( empty( $data['sessions'] ) ) : ?>
        <p class="greenorb-empty">No visits in the selected period.</p>
    <?php else : ?>

    <p class="greenorb-vd-legend">
        <strong>Input signal</strong> — a quick person-vs-automation read on each session:
        <span class="greenorb-session-chip greenorb-session-chip--input">🖱️ Real input</span> a genuine mouse, key, wheel or touch event was seen &middot;
        <span class="greenorb-session-chip greenorb-session-chip--media">▶️ Media played</span> no input, but an embedded player played (often a mobile listener) &middot;
        <span class="greenorb-session-chip greenorb-session-chip--noinput">⌨️ No input signal</span> none seen — typical of bots, and of older sessions recorded before input tracking was added
    </p>

    <div class="greenorb-vd-sessions">
    <?php foreach ( $data['sessions'] as $sess ) : ?>

    <div class="greenorb-vd-session">
        <div class="greenorb-vd-session-head">
            <div class="greenorb-vd-session-num">Session <?php echo (int) $sess['num']; ?> of <?php echo (int) $sess['total']; ?></div>
            <div class="greenorb-vd-session-date"><?php echo esc_html( $sess['date'] ); ?></div>
            <div class="greenorb-vd-session-info">
                <?php if ( $sess['duration'] ) : ?>
                <span>Total time: <?php echo $sess['duration']; // phpcs:ignore ?></span>
                <span class="greenorb-vd-session-sep">&middot;</span>
                <?php endif; ?>
                <span><?php echo (int) $sess['page_count']; ?> page<?php echo $sess['page_count'] !== 1 ? 's' : ''; ?></span>
                <span class="greenorb-vd-session-sep">&middot;</span>
                <?php echo $sess['ref_chip']; // phpcs:ignore ?>
                <?php echo $sess['dev_chip']; // phpcs:ignore ?>
                <?php echo $sess['input_chip'] ?? ''; // phpcs:ignore ?>
            </div>
        </div>

        <table class="widefat greenorb-table greenorb-vd-session-table">
            <thead>
                <tr>
                    <th class="greenorb-vd-col-dot">Entry</th>
                    <th class="greenorb-vd-col-dot">Exit</th>
                    <th>Page</th>
                    <th class="greenorb-vd-col-time">Time on page</th>
                    <th class="greenorb-vd-col-stats">Post stats</th>
                </tr>
            </thead>
            <tbody>
            <?php $greenorb_row_i = 0; foreach ( $sess['visits'] as $v ) :
                $greenorb_stripe = ( $greenorb_row_i % 2 === 0 ) ? 'greenorb-row-a' : 'greenorb-row-b';
            ?>
            <tr class="<?php echo esc_attr( $greenorb_stripe ); ?>">
                <td class="greenorb-vd-col-dot"><?php if ( $v['is_entry'] ) : ?><span class="greenorb-tl-badge greenorb-tl-badge--entry">Entry</span><?php endif; ?></td>
                <td class="greenorb-vd-col-dot"><?php if ( $v['is_exit'] )  : ?><span class="greenorb-tl-badge greenorb-tl-badge--exit">Exit</span><?php endif; ?></td>
                <td>
                    <?php if ( $v['tl_url'] ) : ?>
                        <a class="greenorb-ext-link" href="<?php echo esc_url( $v['tl_url'] ); ?>" target="_blank"><?php echo esc_html( $v['tl_title'] ); ?></a>
                    <?php else : ?>
                        <span class="greenorb-tl-title-unknown"><?php echo esc_html( $v['tl_title'] ); ?></span>
                    <?php endif; ?>
                </td>
                <td class="greenorb-vd-col-time"><?php echo $v['duration'] ? $v['duration'] : '—'; // phpcs:ignore ?></td>
                <td class="greenorb-vd-col-stats">
                    <?php if ( $v['tl_stats'] ) : ?>
                    <a href="<?php echo esc_url( $v['tl_stats'] ); ?>" class="greenorb-tl-stats-link" title="View post stats">📊 <span class="greenorb-tl-stats-label">Post stats</span></a>
                    <?php endif; ?>
                </td>
            </tr>
            <?php if ( $v['has_events'] ) : ?>
            <tr class="greenorb-vd-events-row <?php echo esc_attr( $greenorb_stripe ); ?>">
                <td colspan="5">
                    <span class="greenorb-tl-events-label">Events</span>
                    <?php foreach ( $v['event_chips'] as $chip ) : ?>
                    <?php echo $chip; // phpcs:ignore ?>
                    <?php endforeach; ?>
                </td>
            </tr>
            <?php endif; ?>
            <?php $greenorb_row_i++; endforeach; ?>
            </tbody>
        </table>
    </div><!-- /.greenorb-vd-session -->
        <?php endforeach; ?>
    </div>

    <?php endif; ?>

</div>

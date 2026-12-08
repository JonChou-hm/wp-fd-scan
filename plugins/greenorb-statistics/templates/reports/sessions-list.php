<?php
/**
 * Template: Sessions List
 *
 * Expected $data keys:
 *   range, from, to, range_label, current_url, base_url, sort_base, filter_base
 *   total (int), total_pgs (int), current_pg (int)
 *   orderby (string), order (string)
 *   device_filter (string), bounce_filter (string)
 *   metrics (object)  total_sessions, bounce_rate, avg_views_per_session, avg_duration_seconds
 *   sessions (array)  pre-processed rows
 *   layout_order, layout_hidden, layout_registry, layout_widths, layout_visible_rows
 *
 * Override: copy to {theme}/greenorb-statistics/reports/sessions-list.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.

$sort_columns = array(
    'started_at'       => array( 'label' => 'Started',                                                           'default_order' => 'DESC' ),
    'duration_seconds' => array( 'label' => '⏱ Duration',                                                        'default_order' => 'DESC', 'center' => true ),
    'page_count'       => array( 'label' => 'Pages<br><span class="greenorb-sort-sub">in session</span>',             'default_order' => 'DESC', 'center' => true ),
    'is_bounce'        => array( 'label' => 'Bounce',                                                            'default_order' => 'DESC', 'center' => true ),
    'device_type'      => array( 'label' => 'Device',                                                            'default_order' => 'ASC' ),
    'country_code'     => array( 'label' => 'Location',                                                          'default_order' => 'ASC' ),
);
?>
<div class="wrap greenorb-wrap">
    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'] ?? [], 'Sessions' ); ?>
        <div>
            <h1>⏱ Sessions</h1>
            <p class="greenorb-subtitle">
                <strong><?php echo number_format( $data['total'] ); ?></strong>
                session<?php echo $data['total'] !== 1 ? 's' : ''; ?>
                — <strong><?php echo esc_html( $data['range_label'] ); ?></strong>
            </p>
        </div>
        <button type="button" id="greenorb-customize-btn" class="greenorb-customize-btn" aria-expanded="false" aria-controls="greenorb-layout-drawer">
            ⚙ Customize Layout
        </button>
    </div>

    <?php GreenOrbStatistics_Layout_Helper::render_drawer( $data['layout_order'], $data['layout_registry'], $data['layout_hidden'], $data['layout_widths'] ); ?>

    <?php GreenOrbStatistics_Reports_Module::render_date_picker( $data['range'], $data['from'], $data['to'], $data['current_url'] ); ?>

    <?php /* ── Filter pills ── */ ?>
    <div class="greenorb-filter-bar">
        <?php
        $fb        = $data['filter_base'];
        $df        = $data['device_filter'];
        $bf        = $data['bounce_filter'];
        $bf_suffix = $bf !== '' ? '&bounce=' . $bf : '';
        $df_suffix = $df ? '&device=' . $df : '';
        ?>
        <span class="greenorb-filter-group-label">Device:</span>
        <a href="<?php echo esc_url( $fb . $bf_suffix ); ?>"
           class="greenorb-filter-pill<?php echo $df === '' ? ' greenorb-filter-pill--active' : ''; ?>">All</a>
        <a href="<?php echo esc_url( $fb . '&device=desktop' . $bf_suffix ); ?>"
           class="greenorb-filter-pill<?php echo $df === 'desktop' ? ' greenorb-filter-pill--active' : ''; ?>">🖥️ Desktop</a>
        <a href="<?php echo esc_url( $fb . '&device=mobile' . $bf_suffix ); ?>"
           class="greenorb-filter-pill<?php echo $df === 'mobile' ? ' greenorb-filter-pill--active' : ''; ?>">📱 Mobile</a>
        <a href="<?php echo esc_url( $fb . '&device=tablet' . $bf_suffix ); ?>"
           class="greenorb-filter-pill<?php echo $df === 'tablet' ? ' greenorb-filter-pill--active' : ''; ?>">⬜ Tablet</a>

        <span class="greenorb-filter-group-label greenorb-filter-group-label--spaced">Engagement:</span>
        <a href="<?php echo esc_url( $fb . $df_suffix ); ?>"
           class="greenorb-filter-pill<?php echo $bf === '' ? ' greenorb-filter-pill--active' : ''; ?>">All</a>
        <a href="<?php echo esc_url( $fb . $df_suffix . '&bounce=0' ); ?>"
           title="Viewed 2+ pages, OR spent meaningful time on a page, OR scrolled well down a page while spending at least a little time on it"
           class="greenorb-filter-pill<?php echo $bf === '0' ? ' greenorb-filter-pill--active' : ''; ?>">Engaged</a>
        <a href="<?php echo esc_url( $fb . $df_suffix . '&bounce=1' ); ?>"
           title="Single page with little time and no meaningful scroll"
           class="greenorb-filter-pill<?php echo $bf === '1' ? ' greenorb-filter-pill--active' : ''; ?>">Bounced</a>
    </div>

    <?php
    foreach ( $data['layout_visible_rows'] as $greenorb_row ) :
        if ( $greenorb_row['type'] !== 'full' ) : ?>
        <div class="greenorb-panel-row greenorb-panel-row--<?php echo esc_attr( $greenorb_row['type'] ); ?>">
        <?php endif;
        foreach ( $greenorb_row['panels'] as $panel_id ) :
            switch ( $panel_id ) :

            /* ── STAT CARDS ── */
            case 'stat_cards':
                $m = $data['metrics'];
                // The cards follow the active filter pills — say so on the card
                // so "223 sessions · bounced only" can't be misread as the period
                // total. Bounce Rate stays period-wide (within the device filter):
                // "100% of bounced sessions bounced" would be useless.
                $scope = '';
                if ( $data['bounce_filter'] === '1' ) {
                    $scope .= ' · bounced only';
                } elseif ( $data['bounce_filter'] === '0' ) {
                    $scope .= ' · engaged only';
                }
                if ( $data['device_filter'] !== '' ) {
                    $scope .= ' · ' . ucfirst( $data['device_filter'] );
                }
                ?>
            <div class="greenorb-cards">
                <?php
                GreenOrbStatistics_View::component( 'stat-card', array(
                    'label'     => '📊 Total Sessions',
                    'display'   => number_format( $m->total_sessions ),
                    'trend'     => '',
                    'sub_label' => esc_html( $data['range_label'] . $scope ),
                    'link'      => '',
                ) );
                GreenOrbStatistics_View::component( 'stat-card', array(
                    'label'     => '🔄 Bounce Rate',
                    'display'   => $m->bounce_rate . '%',
                    'trend'     => '',
                    'sub_label' => $data['bounce_filter'] !== '' ? 'across all sessions this period' : 'lower is better',
                    'link'      => '',
                ) );
                GreenOrbStatistics_View::component( 'stat-card', array(
                    'label'     => '📄 Avg Pages / Session',
                    'display'   => number_format( $m->avg_views_per_session, 2 ),
                    'trend'     => '',
                    'sub_label' => $scope !== '' ? esc_html( 'these sessions' . $scope ) : 'higher is better',
                    'link'      => '',
                ) );
                GreenOrbStatistics_View::component( 'stat-card', array(
                    'label'     => '⏱ Avg. time',
                    'display'   => GreenOrbStatistics_Reports_Module::format_duration_plain( $m->avg_duration_seconds ),
                    'trend'     => '',
                    'sub_label' => $scope !== '' ? esc_html( 'these sessions' . $scope ) : 'higher is better',
                    'link'      => '',
                ) );
                ?>
            </div>
            <?php break;

            /* ── SESSIONS TABLE ── */
            case 'sessions_table': ?>
            <?php if ( empty( $data['sessions'] ) ) : ?>
                <p class="greenorb-empty greenorb-empty--mt">No sessions found for this period<?php echo $data['device_filter'] || $data['bounce_filter'] !== '' ? ' with the current filters' : ''; ?>.</p>
            <?php else : ?>

            <table class="widefat striped greenorb-table greenorb-sessions-table">
                <thead>
                    <tr>
                        <th class="greenorb-th-visitor-num">Visitor</th>
                        <?php foreach ( $sort_columns as $col_key => $col ) :
                            $is_active  = ( $data['orderby'] === $col_key );
                            $next_order = $is_active ? ( $data['order'] === 'ASC' ? 'DESC' : 'ASC' ) : $col['default_order'];
                            $sort_url   = $data['sort_base'] . '&orderby=' . $col_key . '&order=' . $next_order;
                            $th_class   = 'greenorb-sortable';
                            if ( $is_active ) $th_class .= ' greenorb-sorted greenorb-sorted-' . strtolower( $data['order'] );
                            if ( ! empty( $col['center'] ) ) $th_class .= ' greenorb-th-center';
                        ?>
                        <th class="<?php echo esc_attr( $th_class ); ?>">
                            <a href="<?php echo esc_url( $sort_url ); ?>"><?php echo $col['label']; // phpcs:ignore ?><span class="greenorb-sort-indicator"></span></a>
                        </th>
                        <?php endforeach; ?>
                        <th>Entry page</th>
                        <th>Source</th>
                        <th>Session Details</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ( $data['sessions'] as $sess ) : ?>
                <tr>
                    <td class="greenorb-td-visitor-num">
                        <?php echo $sess['visitor_chip']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in visitor_chip_html() ?>
                    </td>

                    <td class="greenorb-td-top">
                        <strong class="greenorb-vis-date"><?php echo esc_html( $sess['started_date'] ); ?></strong><br>
                        <span class="greenorb-vis-time"><?php echo esc_html( $sess['started_time'] ); ?></span>
                    </td>

                    <td class="greenorb-td-center">
                        <?php echo wp_kses_post( $sess['duration_fmt'] ); ?>
                    </td>

                    <td class="greenorb-td-center-bold">
                        <?php echo (int) $sess['page_count']; ?>
                        <?php if ( ! empty( $sess['same_page'] ) ) : ?>
                            <br><span class="greenorb-muted-em" title="All views were of the same page (reloads) — repeat views of one page don't count as engagement.">same page</span>
                        <?php endif; ?>
                    </td>

                    <td class="greenorb-td-center">
                        <?php if ( $sess['is_engaged'] ) : ?>
                            <span class="greenorb-badge greenorb-badge-engaged" title="Viewed 2+ different pages, OR spent meaningful time, OR scrolled well down a page.">Engaged</span>
                        <?php elseif ( ! empty( $sess['same_page'] ) ) : ?>
                            <span class="greenorb-badge greenorb-badge-bounce" title="Repeat views of a single page (reloads) with little time and no meaningful scroll — still a bounce.">Bounce</span>
                        <?php else : ?>
                            <span class="greenorb-badge greenorb-badge-bounce" title="Single page with little time and no meaningful scroll.">Bounce</span>
                        <?php endif; ?>
                        <?php if ( ! empty( $sess['input_chip'] ) ) : ?>
                        <div class="greenorb-td-input-signal"><?php echo $sess['input_chip']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by input_signal_chip() ?></div>
                        <?php endif; ?>
                    </td>

                    <td class="greenorb-td-top-nowrap">
                        <?php echo $sess['device_icon']; // phpcs:ignore ?> <?php echo esc_html( $sess['device_label'] ); ?>
                        <br><span class="greenorb-vis-browser"><?php echo esc_html( $sess['browser'] ); ?></span>
                    </td>

                    <td class="greenorb-td-top">
                        <?php echo wp_kses_post( $sess['country_html'] ); ?>
                    </td>

                    <td class="greenorb-td-top greenorb-td-entry">
                        <?php if ( $sess['entry_label'] ) : ?>
                        <span class="greenorb-entry-path" title="<?php echo esc_attr( $sess['entry_label'] ); ?>"><?php echo esc_html( $sess['entry_label'] ); ?></span>
                        <?php else : ?>
                        <span class="greenorb-muted-em">—</span>
                        <?php endif; ?>
                    </td>

                    <td class="greenorb-td-top">
                        <?php echo wp_kses_post( $sess['source_html'] ); ?>
                    </td>

                    <td class="greenorb-td-top">
                        <a href="<?php echo esc_url( $sess['detail_url'] ); ?>" class="button button-small">View →</a>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <?php GreenOrbStatistics_Reports_Module::render_pagination( $data['current_pg'], $data['total_pgs'], $data['total'], $data['base_url'] ); ?>

            <p class="greenorb-vis-legend">
                <strong>Engaged</strong> — viewed 2+ different pages, OR spent meaningful time on a page, OR scrolled well down a page.
                <strong>Bounce</strong> — a single page (or reloads of one page) with little time and no meaningful scroll.<br>
                Beneath each badge, the <strong>input signal</strong> says whether a person was actually present:
                <span class="greenorb-session-chip greenorb-session-chip--input greenorb-session-chip--sm">🖱️ Real input</span> a genuine mouse, key, wheel or touch event —
                <span class="greenorb-session-chip greenorb-session-chip--media greenorb-session-chip--sm">▶️ Media played</span> no input, but embedded media played (often a listener on a touch device) —
                <span class="greenorb-session-chip greenorb-session-chip--noinput greenorb-session-chip--sm">⌨️ No input signal</span> neither, which is typical of automation
                (older sessions, recorded before input tracking was added, also show this).<br>
                ⏱ A <strong>—</strong> duration means no activity signal was received — the visitor left before the first
                heartbeat, or it's automated traffic that doesn't run the tracker. Typical of bot-like visits.
            </p>

            <?php endif; ?>
            <?php break;

        endswitch;
        endforeach;
        if ( $greenorb_row['type'] !== 'full' ) : ?>
        </div>
        <?php endif;
    endforeach; ?>

</div>

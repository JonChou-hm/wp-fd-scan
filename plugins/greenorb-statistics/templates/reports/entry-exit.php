<?php
/**
 * Template: Entry & Exit Pages
 *
 * Expected $data keys:
 *   range, from, to, range_label, current_url, back_url, no_data (bool)
 *   entry_pages (array)  pre-processed: rank, title, link, url, count, pct
 *   exit_pages  (array)  pre-processed: rank, title, link, url, count, bar_pct, exit_rate, total_views
 *   top_entry_title (string), top_entry_count (int)
 *   top_exit_title (string), top_exit_rate (float)
 *   total_entry_sessions (int)
 *   layout_order (array), layout_hidden (array), layout_registry (array)
 *
 * Override: copy to {theme}/greenorb-statistics/reports/entry-exit.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.
?>
<div class="wrap greenorb-wrap">
    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'] ?? [], 'Entry & Exit' ); ?>
        <div>
            <h1>🚪 Entry &amp; Exit Pages</h1>
            <p class="greenorb-subtitle">Showing data for <strong><?php echo esc_html( $data['range_label'] ); ?></strong></p>
        </div>
        <?php if ( ! $data['no_data'] ) : ?>
        <button type="button" id="greenorb-customize-btn" class="greenorb-customize-btn" aria-expanded="false" aria-controls="greenorb-layout-drawer">
            ⚙ Customize Layout
        </button>
        <?php endif; ?>
    </div>

    <?php if ( ! $data['no_data'] ) : ?>
    <?php GreenOrbStatistics_Layout_Helper::render_drawer( $data['layout_order'], $data['layout_registry'], $data['layout_hidden'], $data['layout_widths'] ); ?>
    <?php endif; ?>

    <?php GreenOrbStatistics_Reports_Module::render_date_picker( $data['range'], $data['from'], $data['to'], $data['current_url'] ); ?>

    <?php if ( $data['no_data'] ) : ?>
    <div class="greenorb-panel">
        <p class="greenorb-empty">No session data yet. Entry and exit pages are tracked from new visits — data will appear here as visitors arrive.</p>
    </div>
    <?php else : ?>

    <?php
    foreach ( $data['layout_visible_rows'] as $greenorb_row ) :
        if ( $greenorb_row['type'] !== 'full' ) : ?>
        <div class="greenorb-panel-row greenorb-panel-row--<?php echo esc_attr( $greenorb_row['type'] ); ?>">
        <?php endif;
        foreach ( $greenorb_row['panels'] as $panel_id ) :
            switch ( $panel_id ) :

            /* ── STAT CARDS ── */
            case 'stat_cards': ?>
            <div class="greenorb-cards">
                <div class="greenorb-card">
                    <div class="greenorb-card-label">🟢 Top Entry Page</div>
                    <div class="greenorb-card-value greenorb-card-value--title"><?php echo esc_html( $data['top_entry_title'] ); ?></div>
                    <div class="greenorb-card-sub"><?php echo number_format( $data['top_entry_count'] ); ?> sessions started</div>
                </div>
                <div class="greenorb-card">
                    <div class="greenorb-card-label">🔴 Highest Exit Rate</div>
                    <div class="greenorb-card-value greenorb-card-value--title"><?php echo esc_html( $data['top_exit_title'] ); ?></div>
                    <div class="greenorb-card-sub"><?php echo number_format( $data['top_exit_rate'], 1 ); ?>% of visits exit here</div>
                </div>
                <div class="greenorb-card">
                    <div class="greenorb-card-label">📊 Total Sessions</div>
                    <div class="greenorb-card-value"><?php echo number_format( $data['total_entry_sessions'] ); ?></div>
                    <div class="greenorb-card-sub"><?php echo esc_html( $data['range_label'] ); ?></div>
                </div>
                <div class="greenorb-card">
                    <div class="greenorb-card-label">🔄 Bounce Rate</div>
                    <div class="greenorb-card-value"><?php echo esc_html( $data['bounce_rate'] ); ?>%</div>
                    <div class="greenorb-card-sub">single-page sessions</div>
                </div>
            </div>
            <?php break;

            /* ── ENTRY & EXIT TABLES ── */
            case 'entry_exit_tables': ?>
            <div class="greenorb-ee-grid">

                <div class="greenorb-panel">
                    <div class="greenorb-panel-header">
                        <h2 class="greenorb-ee-panel-h2">🟢 Top Entry Pages</h2>
                        <p class="greenorb-ee-panel-desc">Where visitors start their sessions — your discovery pages.</p>
                    </div>
                    <?php if ( empty( $data['entry_pages'] ) ) : ?>
                    <p class="greenorb-empty">No entry page data for this period.</p>
                    <?php else : ?>
                    <table class="widefat striped greenorb-table greenorb-cs-sortable greenorb-ee-table">
                        <thead>
                            <tr>
                                <th data-sort="none">#</th>
                                <th data-sort="text">Page</th>
                                <th data-sort="number">Sessions</th>
                                <th data-sort="percent" title="Share of all entry-attributable sessions that began on this page">% of Entries</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ( $data['entry_pages'] as $row ) : ?>
                        <tr>
                            <td class="greenorb-ee-rank"><?php echo esc_html( $row['rank'] ); ?></td>
                            <td>
                                <?php if ( $row['link'] ) : ?>
                                <a href="<?php echo esc_url( $row['link'] ); ?>"><?php echo esc_html( $row['title'] ); ?></a>
                                <?php elseif ( $row['url'] ) : ?>
                                <a class="greenorb-ext-link" href="<?php echo esc_url( $row['url'] ); ?>" target="_blank"><?php echo esc_html( $row['title'] ); ?></a>
                                <?php else : ?>
                                <?php echo esc_html( $row['title'] ); ?>
                                <?php endif; ?>
                                <div class="greenorb-ee-bar-track--entry">
                                    <div class="greenorb-ee-bar-fill--entry" style="--greenorb-ee-bar-w:<?php echo esc_attr( $row['pct'] ); ?>%;"></div>
                                </div>
                            </td>
                            <td class="greenorb-td-center-bold"><?php echo number_format( $row['count'] ); ?></td>
                            <td class="greenorb-td-center-muted"><?php echo esc_html( $row['pct'] ); ?>%</td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </div>

                <div class="greenorb-panel">
                    <div class="greenorb-panel-header">
                        <h2 class="greenorb-ee-panel-h2">🔴 Top Exit Pages</h2>
                        <p class="greenorb-ee-panel-desc">Where visitors leave — pages to investigate for improvements.</p>
                    </div>
                    <?php if ( empty( $data['exit_pages'] ) ) : ?>
                    <p class="greenorb-empty">No exit page data for this period.</p>
                    <?php else : ?>
                    <table class="widefat striped greenorb-table greenorb-cs-sortable greenorb-ee-table">
                        <thead>
                            <tr>
                                <th data-sort="none">#</th>
                                <th data-sort="text">Page</th>
                                <th data-sort="number">Exits</th>
                                <th data-sort="percent" title="Percentage of all visits to this page that ended the session">Exit Rate</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ( $data['exit_pages'] as $row ) : ?>
                        <tr>
                            <td class="greenorb-ee-rank"><?php echo esc_html( $row['rank'] ); ?></td>
                            <td>
                                <?php if ( $row['link'] ) : ?>
                                <a href="<?php echo esc_url( $row['link'] ); ?>"><?php echo esc_html( $row['title'] ); ?></a>
                                <?php elseif ( $row['url'] ) : ?>
                                <a class="greenorb-ext-link" href="<?php echo esc_url( $row['url'] ); ?>" target="_blank"><?php echo esc_html( $row['title'] ); ?></a>
                                <?php else : ?>
                                <?php echo esc_html( $row['title'] ); ?>
                                <?php endif; ?>
                                <div class="greenorb-ee-bar-track--exit">
                                    <div class="greenorb-ee-bar-fill--exit" style="--greenorb-ee-bar-w:<?php echo esc_attr( $row['bar_pct'] ); ?>%;"></div>
                                </div>
                            </td>
                            <td class="greenorb-td-center-bold"><?php echo number_format( $row['count'] ); ?></td>
                            <td class="greenorb-td-center-muted"><?php echo number_format( $row['exit_rate'], 1 ); ?>%</td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </div>

            </div>
            <?php break;

            /* ── EXPLAINER ── */
            case 'explainer': ?>
            <div class="greenorb-panel greenorb-ee-explainer">
                <p class="greenorb-ee-explainer-text">
                    <strong>How to read this:</strong>
                    Entry pages show where sessions begin — high entry counts mean strong SEO or direct traffic to that page.
                    Exit pages show where sessions end — a high exit rate on a content page may indicate visitors found what they needed, or that the page needs a stronger call to action or internal link.
                    Single-page sessions (bounce) count as both entry and exit for the same page.
                </p>
            </div>
            <?php break;

        endswitch;
        endforeach;
        if ( $greenorb_row['type'] !== 'full' ) : ?>
        </div>
        <?php endif;
    endforeach; ?>

    <?php endif; ?>
</div>

<?php
/**
 * Template: Broken Pages Report
 *
 * Expected $data keys:
 *   range        (string)  Active range key
 *   from         (string)  Period start date (Y-m-d)
 *   to           (string)  Period end date (Y-m-d)
 *   range_label  (string)  Human-readable range label
 *   comp_label   (string)  Comparison period label, or ''
 *   totals       (object)  hits, unique_visitors
 *   top_urls     (array)   rows: requested_url, hits, unique_visitors
 *   referrers    (array)   rows: referrer_host, referrer_type, hits
 *   chart_id     (string)  Canvas element ID
 *   chart_cfg    (array)   Chart.js config array
 *   current_url  (string)  Base admin URL for date picker
 *   layout_order    (array)   Panel IDs in current user order
 *   layout_hidden   (array)   Panel IDs currently hidden
 *   layout_registry (array)   Full panel registry
 *
 * Override: copy to {theme}/greenorb-statistics/broken-pages/report.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.
?>
<div class="wrap greenorb-wrap">
    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'] ?? [], 'Broken Pages' ); ?>
        <div>
            <h1>🔴 Broken Pages</h1>
            <p class="greenorb-subtitle">
                Showing 404 errors for <strong><?php echo esc_html( $data['range_label'] ); ?></strong><?php
                if ( $data['comp_label'] ) {
                    echo ' <span class="greenorb-comp-vs">vs <strong>' . esc_html( $data['comp_label'] ) . '</strong></span>';
                } ?>
            </p>
        </div>
        <button type="button" id="greenorb-customize-btn" class="greenorb-customize-btn" aria-expanded="false" aria-controls="greenorb-layout-drawer">
            ⚙ Customize Layout
        </button>
    </div>

    <?php GreenOrbStatistics_Layout_Helper::render_drawer( $data['layout_order'], $data['layout_registry'], $data['layout_hidden'], $data['layout_widths'] ); ?>

    <?php GreenOrbStatistics_Reports_Module::render_date_picker( $data['range'], $data['from'], $data['to'], $data['current_url'] ); ?>

    <?php if ( (int) $data['totals']->hits === 0 ) : ?>
        <div class="greenorb-panel">
            <p class="greenorb-empty greenorb-empty--padded">
                ✅ No 404 errors recorded in this period.<br>
                <small class="greenorb-empty-note">404 tracking fires automatically from WordPress 404 template pages. Make sure your theme extends the standard WordPress template hierarchy.</small>
            </p>
        </div>
    <?php endif; ?>

    <?php
    $has_hits = (int) $data['totals']->hits > 0;
    foreach ( $data['layout_visible_rows'] as $greenorb_row ) :
        if ( $greenorb_row['type'] !== 'full' ) : ?>
        <div class="greenorb-panel-row greenorb-panel-row--<?php echo esc_attr( $greenorb_row['type'] ); ?>">
        <?php endif;
        foreach ( $greenorb_row['panels'] as $panel_id ) :
            // Panels other than stat_cards only show when there are hits
            if ( ! $has_hits && $panel_id !== 'stat_cards' ) continue;
            switch ( $panel_id ) :

            case 'stat_cards': ?>
    <div class="greenorb-cards greenorb-cards--mb">
        <div class="greenorb-card">
            <div class="greenorb-card-label">🔴 Total 404 Hits</div>
            <div class="greenorb-card-value"><?php echo number_format( (int) $data['totals']->hits ); ?></div>
        </div>
        <div class="greenorb-card">
            <div class="greenorb-card-label">👤 Affected Visitors</div>
            <div class="greenorb-card-value"><?php echo number_format( (int) $data['totals']->unique_visitors ); ?></div>
        </div>
        <div class="greenorb-card">
            <div class="greenorb-card-label">🔗 Unique Broken URLs</div>
            <div class="greenorb-card-value"><?php echo number_format( count( $data['top_urls'] ) ); ?></div>
        </div>
    </div>
            <?php break;

            case 'error_chart': ?>
    <div class="greenorb-panel">
        <div class="greenorb-panel-header">
            <h2>404 Errors Over Time</h2>
            <div class="greenorb-chart-header-controls">
                <label class="greenorb-comp-toggle-label">
                    <input type="checkbox" id="greenorb-404-comp-toggle" checked class="greenorb-comp-toggle-input">
                    Show prev. period
                </label>
            </div>
        </div>
        <?php GreenOrbStatistics_Chart_Helper::render_canvas( $data['chart_id'], $data['chart_cfg'], '240px' ); ?>
    </div>
    <?php GreenOrbStatistics_Inline_Script::comparison_toggle( 'greenorb-404-comp-toggle', $data['chart_id'] ); ?>
            <?php break;

            case 'top_urls': ?>
    <div class="greenorb-panel greenorb-panel--mb">
        <div class="greenorb-panel-header">
            <h2>Top Broken URLs</h2>
            <p class="greenorb-panel-sub-desc">Pages returning 404 errors — fix these first to recover lost visitors and link equity.</p>
        </div>
        <?php if ( empty( $data['top_urls'] ) ) : ?>
            <p class="greenorb-empty">No URL data available. URL tracking requires the <code>requested_url</code> column — run a plugin upgrade if you just updated.</p>
        <?php else : ?>
            <?php if ( count( $data['top_urls'] ) >= 3 ) : ?>
            <div class="greenorb-bp-fix-banner">
                <strong>⚡ Fix these first:</strong>
                <?php foreach ( array_slice( $data['top_urls'], 0, 3 ) as $i => $row ) : ?>
                <span class="greenorb-bp-fix-item">
                    <?php echo esc_html( $row->requested_url ); ?> (<?php echo number_format( (int) $row->hits ); ?> hits)
                </span>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <table class="widefat striped greenorb-table">
                <thead>
                    <tr>
                        <th>URL Path</th>
                        <th class="greenorb-th-center greenorb-th-nowrap">Hits</th>
                        <th class="greenorb-th-center greenorb-th-nowrap">Impact</th>
                        <th class="greenorb-th-center greenorb-th-nowrap">Visitors</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( array_slice( $data['top_urls'], 0, 50 ) as $row ) :
                        $path     = esc_html( $row->requested_url );
                        $full_url = esc_url( home_url( $row->requested_url ) );
                        $hits_int = (int) $row->hits;
                        if ( $hits_int >= 100 ) {
                            $severity_badge = '<span class="greenorb-severity-badge greenorb-severity-badge--high">🔴 High</span>';
                        } elseif ( $hits_int >= 10 ) {
                            $severity_badge = '<span class="greenorb-severity-badge greenorb-severity-badge--medium">🟠 Medium</span>';
                        } else {
                            $severity_badge = '<span class="greenorb-severity-badge greenorb-severity-badge--low">🟡 Low</span>';
                        }
                    ?>
                    <tr>
                        <td>
                            <a class="greenorb-ext-link" href="<?php echo esc_url( $full_url ); ?>" target="_blank" title="Open (will 404)"><?php echo esc_html( $path ); ?></a>
                        </td>
                        <td class="greenorb-td-center"><?php echo number_format( $hits_int ); ?></td>
                        <td class="greenorb-td-center"><?php echo wp_kses_post( $severity_badge ); ?></td>
                        <td class="greenorb-td-center"><?php echo number_format( (int) $row->unique_visitors ); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php if ( count( $data['top_urls'] ) > 50 ) : ?>
                <p class="greenorb-table-footer-meta">
                    Showing top 50 of <?php echo number_format( count( $data['top_urls'] ) ); ?> broken URLs.
                </p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
            <?php break;

            case 'referrers': ?>
    <div class="greenorb-panel greenorb-panel--mb">
        <div class="greenorb-panel-header">
            <h2>Where Is 404 Traffic Coming From?</h2>
            <p class="greenorb-panel-sub-desc">External sites linking to your broken pages — contact them to update or redirect.</p>
        </div>
        <?php if ( empty( $data['referrers'] ) ) : ?>
            <p class="greenorb-empty">No external referrer data for 404 hits in this period. Most 404 traffic is direct or from internal links.</p>
        <?php else : ?>
            <?php
            $type_label = array(
                'search' => '🔍 Search',
                'social' => '📱 Social',
                'ai'     => '🤖 AI',
                'other'  => '🔗 Other',
            );
            ?>
            <table class="widefat striped greenorb-table">
                <thead>
                    <tr>
                        <th>Referrer</th>
                        <th>Type</th>
                        <th class="greenorb-th-center">Hits</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $data['referrers'] as $ref ) :
                        $label = $type_label[ $ref->referrer_type ] ?? '🔗 Other';
                    ?>
                    <tr>
                        <td><?php echo esc_html( $ref->referrer_host ); ?></td>
                        <td><?php echo esc_html( $label ); ?></td>
                        <td class="greenorb-td-center"><?php echo number_format( (int) $ref->hits ); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
            <?php break;

            case 'fix_guide': ?>
    <div class="greenorb-panel greenorb-panel--mb">
        <div class="greenorb-panel-header">
            <h2>💡 How to Fix Broken Pages</h2>
        </div>
        <ul class="greenorb-info-list greenorb-info-list--indented">
            <li>Use a redirect plugin (e.g. <strong>Redirection</strong>) to 301 broken URLs to their new location.</li>
            <li>Search your content for internal links pointing to these paths.</li>
            <li>If content was deleted, restore it or create a redirect to a relevant page.</li>
            <li>For external referrers linking to broken pages, reach out to update the link.</li>
            <li>Use Google Search Console to find and disavow any spammy 404 referrers.</li>
        </ul>
    </div>
            <?php break;

        endswitch;
        endforeach;
        if ( $greenorb_row['type'] !== 'full' ) : ?>
        </div>
        <?php endif;
    endforeach; ?>

</div><!-- .wrap -->

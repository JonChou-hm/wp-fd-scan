<?php
/**
 * Template: Journey Detail
 *
 * Expected $data keys:
 *   breadcrumbs, breadcrumb_title
 *   range, from, to, range_label
 *   back_url
 *   steps_meta        (array)   [ ['label', 'full_title', 'url'], ... ]
 *   total_sessions    (int)     sessions that began with this route (prefix match)
 *   exact_sessions    (int)     sessions whose full path was exactly this route
 *   unique_visitors   (int)
 *   avg_route_dur     (int)     seconds
 *   ratio             (float)
 *   funnel            (array)   per-step rows: step, label, full_title, url,
 *                               reached, continued, dropoff, dropoff_pct,
 *                               avg_dur, bar_pct
 *   devices           (array)   device_type => count
 *   referrer_rows     (array)   [ ['host','type','label','count'], ... ]
 *   country_rows      (array)   [ ['code','flag','name','count'], ... ]
 *   sample_rows       (array)   [ ['started_fmt','pages','device_icon',
 *                                  'device_label','country_html',
 *                                  'visitor_short','detail_url'], ... ]
 *
 * Override: copy to {theme}/greenorb-statistics/reports/journey-detail.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.

$max_device   = ! empty( $data['devices'] ) ? max( $data['devices'] ) : 1;
$total_devs   = array_sum( $data['devices'] );
$device_icons = array( 'mobile' => '📱', 'tablet' => '⬜', 'desktop' => '🖥️' );
?>
<div class="wrap greenorb-wrap">

    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'], $data['breadcrumb_title'] ); ?>
        <div>
            <h1>🗺 Journey Detail</h1>
            <p class="greenorb-subtitle">
                Sessions that began with this route &mdash;
                <strong><?php echo esc_html( $data['range_label'] ); ?></strong>
            </p>
        </div>
        <a href="<?php echo esc_url( $data['back_url'] ); ?>" class="button">&larr; Back to Journeys</a>
    </div>

    <?php /* ── Route chain ──────────────────────────────────────────── */ ?>
    <div class="greenorb-panel greenorb-jd-route-panel">
        <div class="greenorb-jd-route">
            <?php foreach ( $data['steps_meta'] as $si => $step ) :
                if ( $si > 0 ) echo ' <span class="greenorb-route-arrow">&#8594;</span> '; ?>
                <?php if ( $step['url'] ) : ?>
                <a class="greenorb-ext-link" href="<?php echo esc_url( $step['url'] ); ?>"
                   target="_blank"
                   rel="noopener noreferrer"
                   title="<?php echo esc_attr( $step['full_title'] ); ?>"><?php echo esc_html( $step['label'] ); ?></a>
                <?php else : ?>
                <span title="<?php echo esc_attr( $step['full_title'] ); ?>"><?php echo esc_html( $step['label'] ); ?></span>
                <?php endif;
            endforeach; ?>
        </div>
    </div>

    <?php /* ── Stat cards ──────────────────────────────────────────── */ ?>
    <div class="greenorb-cards">
        <div class="greenorb-card">
            <div class="greenorb-card-label">Sessions on path</div>
            <div class="greenorb-card-value"><?php echo number_format( $data['total_sessions'] ); ?></div>
            <div class="greenorb-card-sub">began with this route</div>
        </div>
        <div class="greenorb-card">
            <div class="greenorb-card-label">Unique visitors</div>
            <div class="greenorb-card-value"><?php echo number_format( $data['unique_visitors'] ); ?></div>
        </div>
        <div class="greenorb-card">
            <div class="greenorb-card-label">Avg route duration</div>
            <div class="greenorb-card-value greenorb-card-value--sm"><?php echo wp_kses_post( GreenOrbStatistics_Reports_Module::format_duration( $data['avg_route_dur'] > 0 ? $data['avg_route_dur'] : null ) ); ?></div>
        </div>
        <div class="greenorb-card">
            <div class="greenorb-card-label">Ratio</div>
            <div class="greenorb-card-value"><?php echo number_format( $data['ratio'], 1 ); ?></div>
            <div class="greenorb-card-sub">sessions per visitor</div>
        </div>
    </div>

    <?php /* ── Exact-path reconciliation note ───────────────────────── */ ?>
    <?php if ( isset( $data['exact_sessions'] ) && $data['exact_sessions'] < $data['total_sessions'] ) : ?>
    <p class="greenorb-jd-exact-note greenorb-muted">
        &#8505;&#65039; <strong><?php echo number_format( $data['total_sessions'] ); ?></strong> sessions <em>began</em> with this route.
        Of those, <strong><?php echo number_format( $data['exact_sessions'] ); ?></strong> followed it
        <em>exactly</em> (the count shown on the Journeys list), while the other
        <strong><?php echo number_format( $data['total_sessions'] - $data['exact_sessions'] ); ?></strong>
        continued on to further pages. The funnel below counts every session that began with the route.
        The <strong>Ratio</strong> card above is based on this began-with count too, so it can differ
        from the Ratio shown for this route on the Journeys list (which uses the exact-path count).
    </p>
    <?php endif; ?>

    <?php /* ── Funnel ─────────────────────────────────────────────── */ ?>
    <div class="greenorb-panel">
        <div class="greenorb-panel-header">
            <h2>Funnel</h2>
            <p class="greenorb-panel-desc">Sessions reaching each step of the route, and how many continued.</p>
        </div>
        <table class="widefat greenorb-table greenorb-jd-funnel">
            <thead>
                <tr>
                    <th class="greenorb-col-30">#</th>
                    <th>Page</th>
                    <th class="greenorb-th-center greenorb-col-90">Reached</th>
                    <th>Share</th>
                    <th class="greenorb-th-center greenorb-col-90">Drop-off</th>
                    <th class="greenorb-th-center greenorb-col-90">Avg time</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $data['funnel'] as $f ) : ?>
                <tr>
                    <td class="greenorb-td-center"><?php echo (int) $f['step']; ?></td>
                    <td>
                        <?php if ( $f['url'] ) : ?>
                        <a class="greenorb-ext-link" href="<?php echo esc_url( $f['url'] ); ?>"
                           target="_blank"
                           rel="noopener noreferrer"
                           title="<?php echo esc_attr( $f['full_title'] ); ?>"><?php echo esc_html( $f['label'] ); ?></a>
                        <?php else : ?>
                        <span title="<?php echo esc_attr( $f['full_title'] ); ?>"><?php echo esc_html( $f['label'] ); ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="greenorb-td-center-bold"><?php echo number_format( $f['reached'] ); ?></td>
                    <td>
                        <div class="greenorb-jd-bar-track">
                            <div class="greenorb-jd-bar-fill" style="width:<?php echo esc_attr( $f['bar_pct'] ); ?>%"></div>
                        </div>
                    </td>
                    <td class="greenorb-td-center">
                        <?php if ( $f['dropoff'] > 0 ) : ?>
                            <span class="greenorb-jd-dropoff">−<?php echo number_format( $f['dropoff'] ); ?> (<?php echo esc_html( $f['dropoff_pct'] ); ?>%)</span>
                        <?php else : ?>
                            <span class="greenorb-muted-em">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="greenorb-td-center"><?php echo wp_kses_post( GreenOrbStatistics_Reports_Module::format_duration( $f['avg_dur'] > 0 ? $f['avg_dur'] : null ) ); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php /* ── Breakdowns row: traffic source / devices / countries ── */ ?>
    <div class="greenorb-panel-row greenorb-panel-row--third">

        <div class="greenorb-panel">
            <div class="greenorb-panel-header">
                <h2>Top traffic sources</h2>
                <p class="greenorb-panel-desc">Where visitors arrived from before starting this route.</p>
            </div>
            <?php if ( empty( $data['referrer_rows'] ) ) : ?>
                <p class="greenorb-no-data">No source data.</p>
            <?php else : ?>
                <table class="greenorb-table widefat striped">
                    <thead>
                        <tr><th>Source</th><th class="greenorb-num">Sessions</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ( $data['referrer_rows'] as $r ) : ?>
                        <tr>
                            <td>
                                <?php if ( $r['type'] === 'direct' ) : ?>
                                    <span class="greenorb-muted-em"><?php echo esc_html( $r['label'] ); ?></span>
                                <?php else : ?>
                                    <span class="greenorb-badge greenorb-badge--ref-<?php echo esc_attr( $r['type'] ); ?>"><?php echo esc_html( ucfirst( $r['type'] ) ); ?></span>
                                    <?php echo esc_html( $r['label'] ); ?>
                                <?php endif; ?>
                            </td>
                            <td class="greenorb-num"><?php echo number_format( $r['count'] ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <div class="greenorb-panel">
            <div class="greenorb-panel-header">
                <h2>Devices</h2>
                <p class="greenorb-panel-desc">Device split for sessions that took this route.</p>
            </div>
            <?php if ( empty( $data['devices'] ) ) : ?>
                <p class="greenorb-no-data">No device data.</p>
            <?php else : ?>
                <table class="greenorb-table widefat striped">
                    <thead><tr><th>Device</th><th class="greenorb-num">Sessions</th><th class="greenorb-num">Share</th></tr></thead>
                    <tbody>
                    <?php foreach ( $data['devices'] as $dev => $count ) :
                        $pct = $total_devs > 0 ? round( $count / $total_devs * 100, 1 ) : 0;
                    ?>
                        <tr>
                            <td><?php echo esc_html( ( $device_icons[ $dev ] ?? '?' ) . ' ' . ucfirst( $dev ) ); ?></td>
                            <td class="greenorb-num"><?php echo number_format( $count ); ?></td>
                            <td class="greenorb-num"><?php echo esc_html( $pct ); ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <div class="greenorb-panel">
            <div class="greenorb-panel-header">
                <h2>Top countries</h2>
                <p class="greenorb-panel-desc">Geographies of visitors on this route.</p>
            </div>
            <?php if ( empty( $data['country_rows'] ) ) : ?>
                <p class="greenorb-no-data">No country data.</p>
            <?php else : ?>
                <table class="greenorb-table widefat striped">
                    <thead><tr><th>Country</th><th class="greenorb-num">Sessions</th></tr></thead>
                    <tbody>
                    <?php foreach ( $data['country_rows'] as $c ) : ?>
                        <tr>
                            <td><span class="greenorb-flag-md"><?php echo esc_html( $c['flag'] ); ?></span> <?php echo esc_html( $c['name'] ); ?></td>
                            <td class="greenorb-num"><?php echo number_format( $c['count'] ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

    </div>

    <?php /* ── Sample sessions ────────────────────────────────────── */ ?>
    <div class="greenorb-panel">
        <div class="greenorb-panel-header">
            <h2>Recent sessions on this route</h2>
            <p class="greenorb-panel-desc">Up to 10 most recent matching sessions &mdash; click View to inspect one in detail.</p>
        </div>
        <?php if ( empty( $data['sample_rows'] ) ) : ?>
            <p class="greenorb-no-data">No sample sessions available.</p>
        <?php else : ?>
            <table class="greenorb-table widefat striped">
                <thead>
                    <tr>
                        <th>Started</th>
                        <th class="greenorb-num">Pages</th>
                        <th>Device</th>
                        <th>Location</th>
                        <th>Visitor</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ( $data['sample_rows'] as $s ) : ?>
                    <tr>
                        <td><?php echo esc_html( $s['started_fmt'] ); ?></td>
                        <td class="greenorb-num"><?php echo (int) $s['pages']; ?></td>
                        <td><?php echo esc_html( $s['device_icon'] . ' ' . $s['device_label'] ); ?></td>
                        <td><?php echo $s['country_html']; // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
                        <td><?php if ( $s['visitor_short'] ) : ?><code><?php echo esc_html( $s['visitor_short'] ); ?></code><?php endif; ?></td>
                        <td><a href="<?php echo esc_url( $s['detail_url'] ); ?>" class="button button-small">View &rarr;</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

</div>

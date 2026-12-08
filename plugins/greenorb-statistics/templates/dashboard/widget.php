<?php
/**
 * Template: Dashboard Widget
 *
 * Expected $data keys:
 *   cards        (array)  [ ['label', 'val', 'color', 'trend', 'display'?], … ]
 *                         'display' (optional) overrides the number_format( val )
 *                         output — used for the pre-formatted currency revenue card.
 *   online       (int)    Visitors active right now (last 5 minutes)
 *   spark_svg    (string) Inline SVG sparkline of the last 30 days of views
 *   today_v      (int)    Today's view count
 *   today_uv     (int)    Today's unique visitor count
 *   reports_url  (string) URL to the full reports page
 *   posts        (array)  [ ['title', 'url', 'views', 'pct'], … ]
 *
 * Override: copy to {theme}/greenorb-statistics/dashboard/widget.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.
?>
<div class="greenorb-dw">

    <p class="greenorb-dw-live">
        <span class="greenorb-live-dot"></span>
        <strong><?php echo number_format( (int) ( $data['online'] ?? 0 ) ); ?></strong>
        <?php echo (int) ( $data['online'] ?? 0 ) === 1 ? 'visitor' : 'visitors'; ?> online now
    </p>

    <div class="greenorb-dw-cards">
        <?php foreach ( $data['cards'] as $c ) : ?>
        <div class="greenorb-dw-card">
            <div class="greenorb-dw-card-val" style="--greenorb-dw-card-color:<?php echo esc_attr( $c['color'] ); ?>;">
                <?php echo isset( $c['display'] ) ? esc_html( $c['display'] ) : number_format( $c['val'] ); ?>
            </div>
            <div class="greenorb-dw-card-label"><?php echo esc_html( $c['label'] ); ?> — last 7 days</div>
            <div class="greenorb-dw-card-trend"><?php echo $c['trend']; // phpcs:ignore WordPress.Security.EscapeOutput ?> vs prev. week</div>
        </div>
        <?php endforeach; ?>
    </div>

    <?php if ( ! empty( $data['spark_svg'] ) ) : ?>
    <div class="greenorb-dw-spark">
        <div class="greenorb-dw-spark-label">Views — last 30 days</div>
        <?php echo $data['spark_svg']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe inline SVG built server-side ?>
    </div>
    <?php endif; ?>

    <p class="greenorb-dw-today">
        Today so far:
        <strong><?php echo number_format( $data['today_v'] ); ?> view<?php echo $data['today_v'] === 1 ? '' : 's'; ?></strong>
        &middot;
        <strong><?php echo number_format( $data['today_uv'] ); ?> visitor<?php echo $data['today_uv'] === 1 ? '' : 's'; ?></strong>
    </p>

    <?php if ( ! empty( $data['filtered_bots'] ) ) : ?>
    <p class="greenorb-dw-filtered" title="Hits rejected by bot detection before counting, over the last 7 days. Privacy-based exclusions such as Do Not Track are not included.">
        🛡 <strong><?php echo number_format( (int) $data['filtered_bots'] ); ?></strong> bot hit<?php echo (int) $data['filtered_bots'] === 1 ? '' : 's'; ?> filtered this week
        <?php if ( ! empty( $data['filtered_url'] ) ) : ?>
        &middot; <a href="<?php echo esc_url( $data['filtered_url'] ); ?>">details</a>
        <?php endif; ?>
    </p>
    <?php endif; ?>

    <?php if ( ! empty( $data['posts'] ) ) : ?>
    <div class="greenorb-dw-section-title">Top Posts — Last 7 Days</div>
    <?php foreach ( $data['posts'] as $i => $row ) : ?>
    <div class="greenorb-dw-post-row">
        <div class="greenorb-dw-post-num"><?php echo esc_html( $i + 1 ); ?></div>
        <div class="greenorb-dw-post-info">
            <?php if ( $row['url'] ) : ?>
            <a class="greenorb-dw-post-title greenorb-ext-link" href="<?php echo esc_url( $row['url'] ); ?>" target="_blank">
                <?php echo esc_html( $row['title'] ); ?>
            </a>
            <?php else : ?>
            <span class="greenorb-dw-post-title greenorb-ext-link"><?php echo esc_html( $row['title'] ); ?></span>
            <?php endif; ?>
            <div class="greenorb-dw-bar-track">
                <div class="greenorb-dw-bar-fill" style="--greenorb-dw-bar-w:<?php echo esc_attr( $row['pct'] ); ?>%;"></div>
            </div>
        </div>
        <div class="greenorb-dw-post-views"><?php echo number_format( $row['views'] ); ?></div>
    </div>
    <?php endforeach; ?>
    <?php else : ?>
    <p class="greenorb-dw-no-posts">No post view data for the last 7 days.</p>
    <?php endif; ?>

    <div class="greenorb-dw-footer">
        <a href="<?php echo esc_url( $data['reports_url'] ); ?>">View Full Reports →</a>
    </div>

</div>

<?php
/**
 * Template: Post Stats Metabox
 *
 * Expected $data keys:
 *   total       (int)     All-time view count
 *   week        (int)     Views this week
 *   month       (int)     Views last 30 days
 *   spark_svg   (string)  Pre-built inline SVG sparkline
 *   detail_url  (string)  URL to the post detail page
 *
 * Override: copy to {theme}/greenorb-statistics/dashboard/metabox.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
?>
<div class="greenorb-mb">

    <div class="greenorb-mb-stats">
        <div class="greenorb-mb-stat">
            <div class="greenorb-mb-stat-val"><?php echo number_format( $data['total'] ); ?></div>
            <div class="greenorb-mb-stat-label">All time</div>
        </div>
        <div class="greenorb-mb-stat-divider"></div>
        <div class="greenorb-mb-stat">
            <div class="greenorb-mb-stat-val"><?php echo number_format( $data['week'] ); ?></div>
            <div class="greenorb-mb-stat-label">This week</div>
        </div>
        <div class="greenorb-mb-stat-divider"></div>
        <div class="greenorb-mb-stat">
            <div class="greenorb-mb-stat-val"><?php echo number_format( $data['month'] ); ?></div>
            <div class="greenorb-mb-stat-label">Last 30 days</div>
        </div>
    </div>

    <?php if ( $data['total'] > 0 ) : ?>
    <div class="greenorb-mb-spark-wrap">
        <div class="greenorb-mb-spark-label">Daily views — last 28 days</div>
        <?php echo $data['spark_svg']; // phpcs:ignore WordPress.Security.EscapeOutput ?>
    </div>
    <?php endif; ?>

    <div class="greenorb-mb-footer">
        <a href="<?php echo esc_url( $data['detail_url'] ); ?>">View detailed stats →</a>
    </div>

</div>

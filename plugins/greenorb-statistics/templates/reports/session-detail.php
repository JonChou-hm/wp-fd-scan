<?php
/**
 * Template: Session Detail
 *
 * Expected $data keys:
 *   session_id   (string)
 *   back_url     (string)
 *   started_at   (int)       Unix timestamp
 *   page_count   (int)
 *   total_dur    (int)       seconds (0 = unknown)
 *   engaged_sec  (int)
 *   has_any_engaged (bool)
 *   visitor_hash (string)
 *   visitor_url  (string)
 *   meta_html    (string)    Device, location, referrer strip
 *   steps        (array)  pre-processed rows:
 *                  icon, title, page_url, detail, step_time, gap,
 *                  is_entry, is_exit, dur, event_chips
 *
 * Override: copy to {theme}/greenorb-statistics/reports/session-detail.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.
?>
<div class="wrap greenorb-wrap">
    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'], $data['breadcrumb_title'] ); ?>
        <div>
            <h1 class="greenorb-sd-h1">
                🗺 Session Journey
                <code class="greenorb-sd-session-code"><?php echo esc_html( substr( $data['session_id'], 0, 8 ) . '…' ); ?></code>
            </h1>
        </div>
    </div>

    <div class="greenorb-cards">
        <div class="greenorb-card">
            <div class="greenorb-card-label">Started</div>
            <div class="greenorb-card-value greenorb-card-value--sm"><?php echo esc_html( greenorb_statistics_local_time( 'M j, Y g:i a', $data['started_at'] ) ); ?></div>
        </div>
        <div class="greenorb-card">
            <div class="greenorb-card-label">Pages viewed</div>
            <div class="greenorb-card-value"><?php echo (int) $data['page_count']; ?></div>
        </div>
        <div class="greenorb-card">
            <div class="greenorb-card-label">Session span</div>
            <div class="greenorb-card-value"><?php echo wp_kses_post( GreenOrbStatistics_Reports_Module::format_duration( $data['total_dur'] > 0 ? $data['total_dur'] : null ) ); ?></div>
        </div>
        <div class="greenorb-card">
            <div class="greenorb-card-label">Engaged time</div>
            <div class="greenorb-card-value"><?php echo wp_kses_post( GreenOrbStatistics_Reports_Module::format_duration( $data['has_any_engaged'] ? ( $data['engaged_sec'] > 0 ? $data['engaged_sec'] : 0 ) : null ) ); ?></div>
        </div>
        <?php if ( $data['visitor_hash'] ) : ?>
        <div class="greenorb-card">
            <div class="greenorb-card-label">Visitor</div>
            <div class="greenorb-card-value greenorb-card-value--xs">
                <?php echo GreenOrbStatistics_Reports_Module::visitor_chip_html( $data['visitor_hash'], 0, $data['visitor_url'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in visitor_chip_html() ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <?php if ( ! empty( $data['meta_html'] ) ) : ?>
    <div class="greenorb-panel greenorb-sd-meta-panel">
        <?php echo $data['meta_html']; // phpcs:ignore ?>
    </div>
    <?php endif; ?>

    <div class="greenorb-panel">
        <div class="greenorb-panel-header">
            <h2 class="greenorb-pd-flow-h2">Page Flow</h2>
        </div>
        <div class="greenorb-sd-flow">
        <?php foreach ( $data['steps'] as $i => $step ) : ?>

            <?php if ( $i > 0 && $step['gap'] !== null ) : ?>
            <div class="greenorb-sd-gap">
                <span class="greenorb-sd-gap-line"></span>
                <?php echo wp_kses_post( GreenOrbStatistics_Reports_Module::format_duration( $step['gap'] > 0 ? $step['gap'] : null ) ); ?> gap
            </div>
            <?php endif; ?>

            <div class="greenorb-sd-step<?php echo ( $step['is_entry'] || $step['is_exit'] ) ? ' greenorb-sd-step--highlight' : ''; ?>">
                <div class="greenorb-sd-step-icon">
                    <?php echo $step['icon']; // phpcs:ignore ?>
                </div>
                <div class="greenorb-sd-step-body">
                    <div class="greenorb-sd-step-title">
                        <?php if ( $step['detail'] ) : ?>
                        <a href="<?php echo esc_url( $step['detail'] ); ?>"><?php echo esc_html( $step['title'] ); ?></a>
                        <?php elseif ( $step['page_url'] ) : ?>
                        <a class="greenorb-ext-link" href="<?php echo esc_url( $step['page_url'] ); ?>" target="_blank"><?php echo esc_html( $step['title'] ); ?></a>
                        <?php else : ?>
                        <?php echo esc_html( $step['title'] ); ?>
                        <?php endif; ?>
                        <?php if ( $step['is_entry'] ) echo '<span class="greenorb-sd-badge--entry">entry</span>'; ?>
                        <?php if ( $step['is_exit']  ) echo '<span class="greenorb-sd-badge--exit">exit</span>'; ?>
                    </div>
                    <div class="greenorb-sd-step-meta">
                        <?php echo esc_html( greenorb_statistics_local_time( 'g:i:s a', $step['step_time'] ) ); ?>
                        <?php if ( $step['dur'] !== null ) : ?>
                        &nbsp;&middot;&nbsp; <?php echo wp_kses_post( GreenOrbStatistics_Reports_Module::format_duration( $step['dur'] ) ); ?> on page
                        <?php endif; ?>
                        <?php if ( $step['page_url'] ) : ?>
                        &nbsp;&middot;&nbsp; <a href="<?php echo esc_url( $step['page_url'] ); ?>" target="_blank" class="greenorb-sd-view-link greenorb-ext-link">view page</a>
                        <?php endif; ?>
                    </div>
                    <?php if ( ! empty( $step['event_chips'] ) ) : ?>
                    <div class="greenorb-sd-chips">
                        <?php foreach ( $step['event_chips'] as $chip ) : ?>
                        <?php echo $chip; // phpcs:ignore ?>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

        <?php endforeach; ?>
        </div>
    </div>

</div>

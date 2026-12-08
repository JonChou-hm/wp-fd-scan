<?php
/**
 * Monitor section — queue status and manual actions.
 *
 * @var array  $metrics   Status data from Dispatcher::current_state().
 * @var string $menu_slug Plugin menu slug for URL building.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<div class="laa-section laa-section--monitor" id="laa-monitor">
    <div class="laa-section-header">
        <span class="dashicons dashicons-chart-area"></span>
        <h2><?php esc_html_e( 'Monitor', 'limy-agent-analytics' ); ?></h2>
        <p class="laa-section-desc"><?php esc_html_e( 'Queue status and manual actions.', 'limy-agent-analytics' ); ?></p>
    </div>
    <div class="laa-section-body">

        <div class="laa-metrics-grid">
            <div class="laa-metric-card">
                <span class="laa-metric-label"><?php esc_html_e( 'Queued', 'limy-agent-analytics' ); ?></span>
                <span class="laa-metric-value" id="laa-metric-queue">
                    <?php echo esc_html( number_format( $metrics['queue_size'] ) ); ?>
                </span>
            </div>
            <div class="laa-metric-card">
                <span class="laa-metric-label"><?php esc_html_e( 'Last Sent', 'limy-agent-analytics' ); ?></span>
                <span class="laa-metric-value" id="laa-metric-sent">
                    <?php echo esc_html( $metrics['last_send'] ); ?>
                </span>
            </div>
            <?php if ( ! empty( $metrics['oldest_entry_age'] ) ) : ?>
            <div class="laa-metric-card">
                <span class="laa-metric-label"><?php esc_html_e( 'Oldest Event', 'limy-agent-analytics' ); ?></span>
                <span class="laa-metric-value"><?php echo esc_html( $metrics['oldest_entry_age'] ); ?></span>
            </div>
            <?php endif; ?>
            <div class="laa-metric-card">
                <span class="laa-metric-label"><?php esc_html_e( 'Circuit', 'limy-agent-analytics' ); ?></span>
                <span class="laa-metric-value">
                    <?php if ( $metrics['circuit_breaker'] === 'open' ) : ?>
                        <span class="laa-dot laa-dot--red"></span>
                        <?php esc_html_e( 'OPEN', 'limy-agent-analytics' ); ?>
                        &mdash; <?php echo esc_html( $metrics['circuit_breaker_reason'] ); ?>
                    <?php else : ?>
                        <span class="laa-dot laa-dot--green"></span>
                        <?php esc_html_e( 'OK', 'limy-agent-analytics' ); ?>
                    <?php endif; ?>
                </span>
            </div>
        </div>

        <?php if ( ! empty( $metrics['last_error'] ) ) : ?>
        <div class="laa-error-banner">
            <strong><?php esc_html_e( 'Last error:', 'limy-agent-analytics' ); ?></strong>
            <?php echo esc_html( $metrics['last_error'] ); ?>
            <br><small><?php echo esc_html( $metrics['last_error_time'] ); ?></small>
        </div>
        <?php endif; ?>

        <h3><?php esc_html_e( 'Actions', 'limy-agent-analytics' ); ?></h3>
        <div class="laa-actions">
            <button type="button" class="button" id="laa-btn-test">
                <?php esc_html_e( 'Test Connection', 'limy-agent-analytics' ); ?>
            </button>
            <button type="button" class="button" id="laa-btn-dispatch">
                <?php esc_html_e( 'Dispatch Now', 'limy-agent-analytics' ); ?>
            </button>
            <button type="button" class="button button-link-delete" id="laa-btn-wipe">
                <?php esc_html_e( 'Wipe Queue', 'limy-agent-analytics' ); ?>
            </button>
        </div>

        <div id="laa-feedback" class="laa-feedback" style="display:none;"></div>

        <h3><?php esc_html_e( 'Schedule', 'limy-agent-analytics' ); ?></h3>
        <?php
        $next_run = wp_next_scheduled( 'limy_analytics_dispatch_events' );
        if ( $next_run ) {
            echo '<p>' . esc_html( sprintf(
                __( 'Next dispatch: %1$s (in %2$s)', 'limy-agent-analytics' ),
                wp_date( 'Y-m-d H:i:s', $next_run ),
                human_time_diff( time(), $next_run )
            ) ) . '</p>';
        } else {
            echo '<p class="notice notice-warning">'
                . esc_html__( 'No dispatch scheduled. Click Re-schedule to fix.', 'limy-agent-analytics' )
                . '</p>';
        }

        if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
            echo '<p class="notice notice-info">'
                . esc_html__( 'WP-Cron is disabled. Set up a system cron for reliable dispatching.', 'limy-agent-analytics' )
                . '</p>';
        }
        ?>

        <?php if ( ! $next_run ) : ?>
        <p>
            <?php
            $resched_url = admin_url(
                'options-general.php?page=' . $menu_slug
                . '&action=reschedule_cron&_wpnonce=' . wp_create_nonce( 'reschedule_cron' )
            ) . '#laa-monitor';
            ?>
            <button type="button" class="button" id="laa-btn-reschedule"
                    data-href="<?php echo esc_url( $resched_url ); ?>">
                <?php esc_html_e( 'Re-schedule', 'limy-agent-analytics' ); ?>
            </button>
        </p>
        <?php endif; ?>

        <?php
        $action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
        if (
            $action === 'reschedule_cron'
            && isset( $_GET['_wpnonce'] )
            && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'reschedule_cron' )
        ) {
            wp_clear_scheduled_hook( 'limy_analytics_dispatch_events' );
            $ok = wp_schedule_event( time() + 60, 'limy_analytics_per_minute', 'limy_analytics_dispatch_events' );
            if ( $ok !== false ) {
                echo '<div class="notice notice-success"><p>'
                    . esc_html__( 'Dispatch re-scheduled.', 'limy-agent-analytics' )
                    . '</p></div>';
            }
        }
        ?>

    </div>
</div>

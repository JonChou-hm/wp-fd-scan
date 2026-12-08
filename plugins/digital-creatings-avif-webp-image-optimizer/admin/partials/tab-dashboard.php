<?php
defined( 'ABSPATH' ) || exit;
/** @var Dcawio_Admin $admin */
/** @var array<string, mixed> $q_stats */
/** @var array<string, mixed> $queue_data */
/** @var array{count: int, size: int} $stats */
/** @var array<string, mixed> $cache_live */
/** @var array<string, bool> $caps */
/** @var string|false $im_v */
?>
<?php $admin->render_dashboard_server_status( $caps, $im_v ); ?>

<section class="dcawio-quickstart" aria-labelledby="dcawio-quickstart-title">
    <h2 id="dcawio-quickstart-title" class="dcawio-quickstart__title"><?php esc_html_e( 'Quick start', 'digital-creatings-avif-webp-image-optimizer' ); ?></h2>
    <ol class="dcawio-quickstart__steps">
        <li>
            <strong><?php esc_html_e( 'Configure', 'digital-creatings-avif-webp-image-optimizer' ); ?></strong>
            <?php esc_html_e( 'Open the Settings tab — choose format, quality, and queue performance for your server.', 'digital-creatings-avif-webp-image-optimizer' ); ?>
        </li>
        <li>
            <strong><?php esc_html_e( 'Queue library', 'digital-creatings-avif-webp-image-optimizer' ); ?></strong>
            <?php esc_html_e( 'Click Queue All Files below. Progress shows site-wide coverage (0–100%). Large sites auto-pause at the pending limit and resume when the queue drains.', 'digital-creatings-avif-webp-image-optimizer' ); ?>
        </li>
        <li>
            <strong><?php esc_html_e( 'Process', 'digital-creatings-avif-webp-image-optimizer' ); ?></strong>
            <?php esc_html_e( 'Use Process Queue Now or wait for cron. On a 2-core VPS, batch size 4–8 and time limit 30–45s is a safe starting point.', 'digital-creatings-avif-webp-image-optimizer' ); ?>
        </li>
        <li>
            <strong><?php esc_html_e( 'Verify', 'digital-creatings-avif-webp-image-optimizer' ); ?></strong>
            <?php esc_html_e( 'Watch Pending drop and cached files grow. Shift+click Queue All Files to restart a scan from the beginning.', 'digital-creatings-avif-webp-image-optimizer' ); ?>
        </li>
    </ol>
</section>

<div class="dcawio-card dcawio-card--queue" id="dcawio-queue-card">
    <header class="dcawio-card__header">
        <div class="dcawio-section-title-row">
            <h2><?php esc_html_e( 'Conversion queue', 'digital-creatings-avif-webp-image-optimizer' ); ?></h2>
            <span class="dcawio-live-badge" id="dcawio-queue-live-badge">
                <span class="dcawio-live-dot" aria-hidden="true"></span>
                <?php esc_html_e( 'Live', 'digital-creatings-avif-webp-image-optimizer' ); ?>
            </span>
            <span class="dcawio-live-updated" id="dcawio-live-updated-queue"></span>
        </div>
        <?php $admin->render_panel_intro( __( 'Discovered images are converted in small batches so PHP and CPU stay within limits. Pending is live work; completed/failed are recent log entries only (not lifetime totals).', 'digital-creatings-avif-webp-image-optimizer' ) ); ?>
    </header>

    <div class="dcawio-stats-grid dcawio-stats-grid--queue">
        <div class="dcawio-stat dcawio-stat--highlight">
            <span class="dcawio-stat__value" id="dcawio-queue-pending"><?php echo esc_html( number_format_i18n( (int) $q_stats['pending'] ) ); ?></span>
            <span class="dcawio-stat__label"><?php esc_html_e( 'Pending', 'digital-creatings-avif-webp-image-optimizer' ); ?></span>
        </div>
        <div class="dcawio-stat">
            <span class="dcawio-stat__value" id="dcawio-queue-processing"><?php echo esc_html( number_format_i18n( (int) $q_stats['processing'] ) ); ?></span>
            <span class="dcawio-stat__label"><?php esc_html_e( 'Processing', 'digital-creatings-avif-webp-image-optimizer' ); ?></span>
        </div>
        <div class="dcawio-stat">
            <span class="dcawio-stat__value" id="dcawio-queue-failed"><?php echo esc_html( number_format_i18n( (int) $q_stats['failed'] ) ); ?></span>
            <span class="dcawio-stat__label"><?php esc_html_e( 'Failed (log)', 'digital-creatings-avif-webp-image-optimizer' ); ?></span>
        </div>
        <div class="dcawio-stat">
            <span class="dcawio-stat__value" id="dcawio-queue-done"><?php echo esc_html( number_format_i18n( (int) $q_stats['done'] ) ); ?></span>
            <span class="dcawio-stat__label"><?php esc_html_e( 'Completed (log)', 'digital-creatings-avif-webp-image-optimizer' ); ?></span>
        </div>
    </div>

    <div class="dcawio-action-group">
        <p class="dcawio-action-group__label"><?php esc_html_e( 'Actions', 'digital-creatings-avif-webp-image-optimizer' ); ?></p>
        <div class="dcawio-queue-actions">
            <button type="button" id="dcawio-process-queue" class="button button-primary"><?php esc_html_e( 'Process Queue Now', 'digital-creatings-avif-webp-image-optimizer' ); ?></button>
            <button type="button" id="dcawio-queue-all" class="button button-secondary"><?php esc_html_e( 'Queue All Files', 'digital-creatings-avif-webp-image-optimizer' ); ?></button>
        </div>
        <p class="dcawio-action-group__label dcawio-action-group__label--secondary"><?php esc_html_e( 'Maintenance', 'digital-creatings-avif-webp-image-optimizer' ); ?></p>
        <div class="dcawio-queue-actions dcawio-queue-actions--secondary">
            <button type="button" id="dcawio-stop-clear-queue" class="button button-secondary"><?php esc_html_e( 'Stop & Clear Queue', 'digital-creatings-avif-webp-image-optimizer' ); ?></button>
            <button type="button" id="dcawio-clear-queue-pending" class="button button-secondary"><?php esc_html_e( 'Clear Pending', 'digital-creatings-avif-webp-image-optimizer' ); ?></button>
            <button type="button" id="dcawio-retry-queue-failed" class="button button-secondary"><?php esc_html_e( 'Retry Failed', 'digital-creatings-avif-webp-image-optimizer' ); ?></button>
            <button type="button" id="dcawio-clear-queue-failed" class="button button-secondary"><?php esc_html_e( 'Clear Failed', 'digital-creatings-avif-webp-image-optimizer' ); ?></button>
            <span id="dcawio-queue-msg" class="dcawio-flush-msg" style="display:none;" role="status"></span>
        </div>
    </div>

    <div id="dcawio-bulk-status" class="dcawio-bulk-status dcawio-bulk-status--idle" aria-live="polite" hidden>
        <p class="dcawio-pipeline-headline" id="dcawio-pipeline-headline"></p>
        <div class="dcawio-pipeline" id="dcawio-pipeline" hidden>
            <div class="dcawio-pipeline__step">
                <div class="dcawio-pipeline__header">
                    <span class="dcawio-pipeline__title"><?php esc_html_e( 'Media library conversion', 'digital-creatings-avif-webp-image-optimizer' ); ?></span>
                    <span class="dcawio-pipeline__pct" id="dcawio-overall-percent-label">0%</span>
                </div>
                <div class="dcawio-pipeline__track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="dcawio-overall-progress" aria-label="<?php esc_attr_e( 'Media conversion progress', 'digital-creatings-avif-webp-image-optimizer' ); ?>">
                    <div class="dcawio-pipeline__bar dcawio-pipeline__bar--scan" id="dcawio-overall-progress-bar" style="width:0%"></div>
                </div>
                <p class="dcawio-pipeline__hint" id="dcawio-overall-progress-meta"><?php esc_html_e( 'Converted 0 of 0 media items (0%).', 'digital-creatings-avif-webp-image-optimizer' ); ?></p>
                <p class="dcawio-pipeline__eta" id="dcawio-pipeline-elapsed" hidden></p>
                <p class="dcawio-pipeline__eta" id="dcawio-pipeline-eta" hidden></p>
            </div>
        </div>
        <p class="dcawio-bulk-status__text" id="dcawio-bulk-status-text"><?php esc_html_e( 'Ready. Click Queue All Files to scan uploads for images that still need optimisation.', 'digital-creatings-avif-webp-image-optimizer' ); ?></p>
        <p class="dcawio-bulk-status__meta" id="dcawio-bulk-status-meta"></p>
    </div>

    <p class="dcawio-queue-cron">
        <?php esc_html_e( 'Next cron:', 'digital-creatings-avif-webp-image-optimizer' ); ?>
        <strong id="dcawio-queue-cron-next"><?php echo esc_html( (string) $queue_data['cron_next_label'] ); ?></strong>
        <span class="dcawio-queue-last-run">
            <?php esc_html_e( 'Last run:', 'digital-creatings-avif-webp-image-optimizer' ); ?>
            <strong id="dcawio-queue-last-run"><?php echo esc_html( (string) $queue_data['last_run_label'] ); ?></strong>
        </span>
    </p>

    <div class="dcawio-queue-list-header">
        <h3 class="dcawio-live-list-title"><?php esc_html_e( 'Queue jobs', 'digital-creatings-avif-webp-image-optimizer' ); ?></h3>
        <p class="description" id="dcawio-queue-list-meta"></p>
        <div class="dcawio-queue-filters" id="dcawio-queue-filters" role="toolbar" aria-label="<?php esc_attr_e( 'Filter queue', 'digital-creatings-avif-webp-image-optimizer' ); ?>">
            <button type="button" class="button dcawio-filter-btn is-active" data-filter="active"><?php esc_html_e( 'Active', 'digital-creatings-avif-webp-image-optimizer' ); ?></button>
            <button type="button" class="button dcawio-filter-btn" data-filter="pending"><?php esc_html_e( 'Pending', 'digital-creatings-avif-webp-image-optimizer' ); ?></button>
            <button type="button" class="button dcawio-filter-btn" data-filter="processing"><?php esc_html_e( 'Processing', 'digital-creatings-avif-webp-image-optimizer' ); ?></button>
            <button type="button" class="button dcawio-filter-btn" data-filter="failed"><?php esc_html_e( 'Failed', 'digital-creatings-avif-webp-image-optimizer' ); ?></button>
            <button type="button" class="button dcawio-filter-btn" data-filter="done"><?php esc_html_e( 'Done', 'digital-creatings-avif-webp-image-optimizer' ); ?></button>
            <button type="button" class="button dcawio-filter-btn" data-filter="all"><?php esc_html_e( 'All', 'digital-creatings-avif-webp-image-optimizer' ); ?></button>
        </div>
    </div>

    <div class="dcawio-queue-table-wrap">
        <table class="widefat striped dcawio-queue-table" id="dcawio-queue-table">
            <thead>
                <tr>
                    <th class="dcawio-col-thumb"><?php esc_html_e( 'Preview', 'digital-creatings-avif-webp-image-optimizer' ); ?></th>
                    <th><?php esc_html_e( 'Image', 'digital-creatings-avif-webp-image-optimizer' ); ?></th>
                    <th><?php esc_html_e( 'Format', 'digital-creatings-avif-webp-image-optimizer' ); ?></th>
                    <th><?php esc_html_e( 'Device', 'digital-creatings-avif-webp-image-optimizer' ); ?></th>
                    <th><?php esc_html_e( 'Status', 'digital-creatings-avif-webp-image-optimizer' ); ?></th>
                    <th><?php esc_html_e( 'Tries', 'digital-creatings-avif-webp-image-optimizer' ); ?></th>
                    <th><?php esc_html_e( 'Updated', 'digital-creatings-avif-webp-image-optimizer' ); ?></th>
                </tr>
            </thead>
            <tbody id="dcawio-queue-tbody">
                <?php $admin->render_queue_rows( $queue_data['jobs'] ); ?>
            </tbody>
        </table>
    </div>
</div>

<div class="dcawio-card dcawio-card--stats" id="dcawio-cache-card">
    <header class="dcawio-card__header">
        <div class="dcawio-section-title-row">
            <h2><?php esc_html_e( 'Optimised cache', 'digital-creatings-avif-webp-image-optimizer' ); ?></h2>
            <span class="dcawio-live-badge" id="dcawio-cache-live-badge">
                <span class="dcawio-live-dot" aria-hidden="true"></span>
                <?php esc_html_e( 'Live', 'digital-creatings-avif-webp-image-optimizer' ); ?>
            </span>
            <span class="dcawio-live-updated" id="dcawio-live-updated-cache"></span>
        </div>
        <?php $admin->render_panel_intro( __( 'Converted AVIF/WebP files stored on disk. Visitors are served these paths after the queue finishes each variant.', 'digital-creatings-avif-webp-image-optimizer' ) ); ?>
    </header>

    <div class="dcawio-stats-grid">
        <div class="dcawio-stat">
            <span class="dcawio-stat__value" id="dcawio-cache-count"><?php echo esc_html( number_format_i18n( $stats['count'] ) ); ?></span>
            <span class="dcawio-stat__label"><?php esc_html_e( 'Files', 'digital-creatings-avif-webp-image-optimizer' ); ?></span>
        </div>
        <div class="dcawio-stat">
            <span class="dcawio-stat__value" id="dcawio-original-size"><?php echo esc_html( $cache_live['original_size_label'] ?? '0 B' ); ?></span>
            <span class="dcawio-stat__label"><?php esc_html_e( 'Original size', 'digital-creatings-avif-webp-image-optimizer' ); ?></span>
        </div>
        <div class="dcawio-stat">
            <span class="dcawio-stat__value" id="dcawio-cache-size"><?php echo esc_html( $cache_live['optimized_compare_size_label'] ?? '0 B' ); ?></span>
            <span class="dcawio-stat__label"><?php esc_html_e( 'Optimised size', 'digital-creatings-avif-webp-image-optimizer' ); ?></span>
        </div>
        <div class="dcawio-stat dcawio-stat--highlight-success">
            <span class="dcawio-stat__value" id="dcawio-savings-value">
                <?php echo esc_html( $cache_live['savings_label'] ?? '0 B' ); ?>
                <span class="dcawio-savings-pct-badge" id="dcawio-savings-pct"><?php echo esc_html( ( $cache_live['savings_pct'] ?? 0 ) . '%' ); ?></span>
            </span>
            <span class="dcawio-stat__label"><?php esc_html_e( 'Total savings', 'digital-creatings-avif-webp-image-optimizer' ); ?></span>
        </div>
    </div>
    <p class="dcawio-cache-path">
        <code><?php echo esc_html( DCAWIO_CACHE_DIR ); ?></code>
        <span class="dcawio-cache-disk-usage">
            <?php esc_html_e( 'Total disk usage:', 'digital-creatings-avif-webp-image-optimizer' ); ?>
            <strong id="dcawio-cache-disk-size"><?php echo esc_html( $cache_live['size_label'] ?? '0 B' ); ?></strong>
        </span>
    </p>

    <div class="dcawio-cache-actions">
        <button type="button" id="dcawio-flush-cache" class="button button-secondary"><?php esc_html_e( 'Flush cache & queue', 'digital-creatings-avif-webp-image-optimizer' ); ?></button>
        <span id="dcawio-flush-msg" class="dcawio-flush-msg" style="display:none;" role="status"></span>
    </div>

    <div class="dcawio-live-list-wrap">
        <h3 class="dcawio-live-list-title"><?php esc_html_e( 'Recently cached', 'digital-creatings-avif-webp-image-optimizer' ); ?></h3>
        <div class="dcawio-live-table-wrap">
            <table class="widefat striped dcawio-live-table" id="dcawio-cache-files-table">
                <thead>
                    <tr>
                        <th class="dcawio-col-thumb"><?php esc_html_e( 'Preview', 'digital-creatings-avif-webp-image-optimizer' ); ?></th>
                        <th><?php esc_html_e( 'File', 'digital-creatings-avif-webp-image-optimizer' ); ?></th>
                        <th><?php esc_html_e( 'Format', 'digital-creatings-avif-webp-image-optimizer' ); ?></th>
                        <th><?php esc_html_e( 'Device', 'digital-creatings-avif-webp-image-optimizer' ); ?></th>
                        <th><?php esc_html_e( 'Size', 'digital-creatings-avif-webp-image-optimizer' ); ?></th>
                        <th><?php esc_html_e( 'Cached', 'digital-creatings-avif-webp-image-optimizer' ); ?></th>
                    </tr>
                </thead>
                <tbody id="dcawio-cache-files-tbody">
                    <?php $admin->render_cache_file_rows( $cache_live['files'] ?? [] ); ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

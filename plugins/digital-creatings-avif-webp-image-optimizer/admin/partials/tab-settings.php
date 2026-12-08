<?php
defined( 'ABSPATH' ) || exit;
/** @var Dcawio_Admin $admin */
?>
<div class="dcawio-card dcawio-card--settings">
    <header class="dcawio-card__header">
        <h2><?php esc_html_e( 'Settings', 'digital-creatings-avif-webp-image-optimizer' ); ?></h2>
        <?php $admin->render_panel_intro( __( 'Saving updates the cache version and re-queues images as pages are visited. Tune quality first, then queue performance for your CPU.', 'digital-creatings-avif-webp-image-optimizer' ) ); ?>
    </header>

    <form method="post" action="options.php" id="dcawio-settings-form" class="dcawio-settings-form">
        <?php settings_fields( Dcawio_Admin::OPTION_GROUP ); ?>

        <div class="dcawio-settings-stack">

            <section class="dcawio-settings-panel">
                <h3 class="dcawio-settings-panel__title"><?php esc_html_e( 'Output format', 'digital-creatings-avif-webp-image-optimizer' ); ?></h3>
                <p class="dcawio-settings-panel__desc"><?php esc_html_e( 'Auto generates AVIF and WebP when supported; browsers pick the best format.', 'digital-creatings-avif-webp-image-optimizer' ); ?></p>
                <?php $admin->render_settings_section( 'dcawio_format', null, null, 'wide' ); ?>
            </section>

            <div class="dcawio-settings-device-grid">
                <section class="dcawio-settings-panel">
                    <h3 class="dcawio-settings-panel__title"><?php esc_html_e( 'Desktop', 'digital-creatings-avif-webp-image-optimizer' ); ?></h3>
                    <p class="dcawio-settings-panel__desc"><?php esc_html_e( 'Viewports wider than the mobile breakpoint.', 'digital-creatings-avif-webp-image-optimizer' ); ?></p>
                    <div class="dcawio-field-list">
                        <?php $admin->render_quality_row( 'desktop' ); ?>
                        <?php $admin->render_settings_section( 'dcawio_desktop', [ 'desktop_max_width' ], null, 'stacked' ); ?>
                    </div>
                </section>

                <section class="dcawio-settings-panel">
                    <h3 class="dcawio-settings-panel__title"><?php esc_html_e( 'Mobile', 'digital-creatings-avif-webp-image-optimizer' ); ?></h3>
                    <p class="dcawio-settings-panel__desc"><?php esc_html_e( 'Phones and narrow screens at or below the breakpoint.', 'digital-creatings-avif-webp-image-optimizer' ); ?></p>
                    <div class="dcawio-field-list">
                        <?php $admin->render_quality_row( 'mobile' ); ?>
                        <?php $admin->render_settings_section( 'dcawio_mobile', [ 'mobile_max_width', 'mobile_breakpoint' ], null, 'stacked' ); ?>
                    </div>
                </section>
            </div>

            <section class="dcawio-settings-panel">
                <h3 class="dcawio-settings-panel__title"><?php esc_html_e( 'Delivery & exclusions', 'digital-creatings-avif-webp-image-optimizer' ); ?></h3>
                <p class="dcawio-settings-panel__desc"><?php esc_html_e( 'How optimised images are injected on the front end.', 'digital-creatings-avif-webp-image-optimizer' ); ?></p>
                <?php $admin->render_settings_section( 'dcawio_delivery', [ 'process_backgrounds', 'lazy_load', 'cache_gravatars' ], null, 'checkbox' ); ?>
                <?php $admin->render_settings_section( 'dcawio_delivery', [ 'excluded_paths', 'cloudflare_mode' ], null, 'wide' ); ?>
            </section>

            <section class="dcawio-settings-panel">
                <h3 class="dcawio-settings-panel__title"><?php esc_html_e( 'Background queue', 'digital-creatings-avif-webp-image-optimizer' ); ?></h3>
                <p class="dcawio-settings-panel__desc"><?php esc_html_e( 'How many conversion jobs run per request and how long each cron/manual run may last.', 'digital-creatings-avif-webp-image-optimizer' ); ?></p>
                <?php $admin->render_settings_section( 'dcawio_queue', [ 'queue_enabled' ], null, 'checkbox' ); ?>
                <div class="dcawio-settings-metrics">
                    <?php $admin->render_settings_section( 'dcawio_queue', [ 'queue_batch_size', 'queue_time_limit', 'queue_interval' ], [ 'queue_enabled', 'queue_shutdown_process' ], 'stacked' ); ?>
                </div>
                <?php $admin->render_settings_section( 'dcawio_queue', [ 'queue_shutdown_process' ], null, 'checkbox' ); ?>
            </section>

            <div class="dcawio-callout dcawio-callout--info">
                <strong><?php esc_html_e( '2-core VPS tip', 'digital-creatings-avif-webp-image-optimizer' ); ?></strong>
                <p><?php esc_html_e( 'Batch size 4–8, time limit 30–45s, cron every 1 minute. Increase time limit before batch size.', 'digital-creatings-avif-webp-image-optimizer' ); ?></p>
            </div>
        </div>

        <footer class="dcawio-form-footer">
            <?php submit_button( __( 'Save settings', 'digital-creatings-avif-webp-image-optimizer' ), 'primary large', 'submit', false ); ?>
            <p class="dcawio-save-note"><?php esc_html_e( 'Saving bumps the cache version — existing optimised files are replaced as pages are visited again.', 'digital-creatings-avif-webp-image-optimizer' ); ?></p>
        </footer>
    </form>
</div>

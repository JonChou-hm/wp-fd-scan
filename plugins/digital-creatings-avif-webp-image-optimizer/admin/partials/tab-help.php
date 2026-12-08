<?php
defined( 'ABSPATH' ) || exit;
/** @var Dcawio_Admin $admin */
/** @var array<string, bool> $caps */
/** @var string|false $im_v */
?>
<div class="dcawio-card dcawio-card--caps">
    <header class="dcawio-card__header">
        <h2><?php esc_html_e( 'Server capabilities', 'digital-creatings-avif-webp-image-optimizer' ); ?></h2>
        <?php $admin->render_panel_intro( __( 'Green checks mean the server can produce that format. Fix missing AVIF using the guide below if you want maximum compression.', 'digital-creatings-avif-webp-image-optimizer' ) ); ?>
    </header>
    <div class="dcawio-caps-grid">
        <?php $admin->cap_row( 'PHP ' . PHP_VERSION, true, '' ); ?>
        <?php $admin->cap_row( 'GD Extension', $caps['gd_loaded'], '' ); ?>
        <?php $admin->cap_row( 'GD → WebP', $caps['gd_webp'], $caps['gd_webp'] ? '' : __( 'Recompile PHP with WebP support', 'digital-creatings-avif-webp-image-optimizer' ) ); ?>
        <?php $admin->cap_row( 'GD → AVIF', $caps['gd_avif'], $caps['gd_avif'] ? '' : __( 'PHP 8.1+ and GD with libavif', 'digital-creatings-avif-webp-image-optimizer' ) ); ?>
        <?php $admin->cap_row( 'Imagick (ext)', $caps['im_ext'], $caps['im_ext'] ? '' : __( 'Install php-imagick', 'digital-creatings-avif-webp-image-optimizer' ) ); ?>
        <?php $admin->cap_row( 'Imagick AVIF', $caps['im_ext_avif'], $caps['im_ext_avif'] ? '' : ( $caps['im_ext'] ? __( 'ImageMagick needs libheif/libavif', 'digital-creatings-avif-webp-image-optimizer' ) : __( 'Install php-imagick first', 'digital-creatings-avif-webp-image-optimizer' ) ) ); ?>
        <?php $admin->cap_row( 'ImageMagick CLI', (bool) $im_v, $im_v ?: __( 'Package missing or exec() disabled', 'digital-creatings-avif-webp-image-optimizer' ) ); ?>
        <?php $admin->cap_row( 'CLI AVIF', $caps['im_cli_avif'], $caps['im_cli_avif'] ? '' : ( $im_v ? __( 'ImageMagick without AVIF (libheif)', 'digital-creatings-avif-webp-image-optimizer' ) : __( 'Install imagemagick first', 'digital-creatings-avif-webp-image-optimizer' ) ) ); ?>
        <?php $admin->cap_row( 'exec() enabled', $caps['exec_enabled'], $caps['exec_enabled'] ? '' : __( 'Listed in disable_functions', 'digital-creatings-avif-webp-image-optimizer' ) ); ?>
    </div>
</div>

<div class="dcawio-card dcawio-card--instructions">
    <header class="dcawio-card__header">
        <h2><?php esc_html_e( 'Documentation', 'digital-creatings-avif-webp-image-optimizer' ); ?></h2>
    </header>

    <div class="dcawio-docs">
        <details class="dcawio-doc" open>
            <summary><?php esc_html_e( 'How optimisation works', 'digital-creatings-avif-webp-image-optimizer' ); ?></summary>
            <div class="dcawio-doc__body">
                <p><?php esc_html_e( 'Page views discover images that need AVIF/WebP variants. Work is stored in the conversion queue and processed in timed batches (cron, manual run, or optional page-load processing). Finished files live under wp-content/uploads/dcaw-cache/ and are served to visitors.', 'digital-creatings-avif-webp-image-optimizer' ); ?></p>
            </div>
        </details>

        <details class="dcawio-doc">
            <summary><?php esc_html_e( 'Queue All Files (bulk scan)', 'digital-creatings-avif-webp-image-optimizer' ); ?></summary>
            <div class="dcawio-doc__body">
                <p><?php esc_html_e( 'Scans the media library first, then upload folders if the library is empty. Already-optimised paths are skipped. The progress bar shows site-wide file coverage (0–100%). When pending hits the queue limit, the scan pauses and resumes automatically as jobs complete—no need to click again.', 'digital-creatings-avif-webp-image-optimizer' ); ?></p>
                <p><?php esc_html_e( 'Shift+click Queue All Files on the Dashboard tab to restart from the beginning.', 'digital-creatings-avif-webp-image-optimizer' ); ?></p>
            </div>
        </details>

        <details class="dcawio-doc">
            <summary><?php esc_html_e( 'Cloudflare', 'digital-creatings-avif-webp-image-optimizer' ); ?></summary>
            <div class="dcawio-doc__body">
                <p><?php esc_html_e( 'Keep Cloudflare Mode on Auto when proxied. The origin converts images, serves from dcaw-cache, and sends bypass headers until a page’s images are ready. After major changes, purge Cloudflare cache once (Caching → Purge Everything).', 'digital-creatings-avif-webp-image-optimizer' ); ?></p>
            </div>
        </details>

        <details class="dcawio-doc">
            <summary><?php esc_html_e( 'Gravatars', 'digital-creatings-avif-webp-image-optimizer' ); ?></summary>
            <div class="dcawio-doc__body">
                <p><?php esc_html_e( 'When enabled, avatars are fetched once, converted locally, and served from your domain—reducing third-party requests.', 'digital-creatings-avif-webp-image-optimizer' ); ?></p>
            </div>
        </details>

        <details class="dcawio-doc">
            <summary><?php esc_html_e( 'Cache file layout', 'digital-creatings-avif-webp-image-optimizer' ); ?></summary>
            <div class="dcawio-doc__body">
                <p class="dcawio-cache-structure">
                    <?php esc_html_e( 'Paths mirror uploads, for example:', 'digital-creatings-avif-webp-image-optimizer' ); ?>
                    <code>uploads/dcaw-cache/wp-content/uploads/2024/01/photo-640x400-desktop.avif</code>
                    <?php esc_html_e( 'Flush cache after changing quality or format settings.', 'digital-creatings-avif-webp-image-optimizer' ); ?>
                </p>
            </div>
        </details>

        <?php if ( ! $caps['avif_any'] ) : ?>
        <details class="dcawio-doc dcawio-doc--warn" open>
            <summary><?php esc_html_e( 'Enable AVIF on the server', 'digital-creatings-avif-webp-image-optimizer' ); ?></summary>
            <div class="dcawio-doc__body">
                <p><?php esc_html_e( 'AVIF is not available yet. WebP still runs automatically. To enable AVIF:', 'digital-creatings-avif-webp-image-optimizer' ); ?></p>
                <ol class="dcawio-doc-steps">
                    <li><?php esc_html_e( 'Install php-imagick and imagemagick (with libheif on VPS: apt install php-imagick imagemagick libheif-dev)', 'digital-creatings-avif-webp-image-optimizer' ); ?></li>
                    <li><?php esc_html_e( 'Verify: convert -list format | grep -i avif', 'digital-creatings-avif-webp-image-optimizer' ); ?></li>
                    <li><?php esc_html_e( 'Allow AVIF in ImageMagick policy.xml if denied', 'digital-creatings-avif-webp-image-optimizer' ); ?></li>
                    <li><?php esc_html_e( 'Restart PHP-FPM and reload this page', 'digital-creatings-avif-webp-image-optimizer' ); ?></li>
                </ol>
                <p class="dcawio-avif-note"><?php esc_html_e( 'Until then, WebP remains ~30% smaller than JPEG with broad browser support.', 'digital-creatings-avif-webp-image-optimizer' ); ?></p>
                <p>
                    <?php
                    printf(
                        /* translators: %s: support email mailto link */
                        wp_kses_post( __( 'Need hands-on server configuration? Email %s and we can help enable AVIF on your host or VPS.', 'digital-creatings-avif-webp-image-optimizer' ) ),
                        '<a href="' . esc_url( 'mailto:' . Dcawio_Admin::SUPPORT_EMAIL ) . '">' . esc_html( Dcawio_Admin::SUPPORT_EMAIL ) . '</a>'
                    );
                    ?>
                </p>
            </div>
        </details>
        <?php endif; ?>
    </div>
</div>

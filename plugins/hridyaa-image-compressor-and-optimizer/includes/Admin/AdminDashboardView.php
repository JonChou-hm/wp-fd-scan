<?php
/**
 * Admin Dashboard & Savings Overview View for Hridyaa Image Compressor and Optimizer.
 *
 * Renders commercial overview metrics, hero welcome banner, format breakdown,
 * quick actions, system status, and Pro positioning.
 *
 * @package NextGen\Admin
 */

namespace NextGen\Admin;

use NextGen\Storage\MetadataManager;
use NextGen\Support\SystemDetector;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AdminDashboardView {

    /**
     * Render the Overview & Savings Dashboard HTML.
     *
     * @param SystemDetector|null $detector Optional system detector instance.
     * @return void
     */
    public static function render(?SystemDetector $detector = null): void {
        if ($detector === null) {
            $detector = new SystemDetector();
        }

        $stats = StatsManager::getStats();
        $metaStats = MetadataManager::getStats();
        $caps = $detector->getCapabilities();
        $failedCount = count(FailedQueueManager::getFailedItems());

        $totalOriginals = (int) ($stats['total_originals_processed'] ?? 0);
        $totalSavedBytes = (int) ($stats['total_bytes_saved'] ?? 0);
        $pctSaved = (float) ($stats['percentage_saved'] ?? 0.0);

        $savedFormatted = self::formatBytes($totalSavedBytes);
        $webpCount = (int) ($stats['total_webp_generated'] ?? 0);
        $origBytes = (int) ($stats['total_original_bytes'] ?? 0);
        $webpBytes = (int) ($stats['total_webp_bytes'] ?? 0);
        $webpSaved = self::formatBytes(max(0, $origBytes - $webpBytes));
        $avifCount = (int) ($stats['total_avif_generated'] ?? 0);
        $avifBytes = (int) ($stats['total_avif_bytes'] ?? 0);
        $avifSaved = self::formatBytes(max(0, $origBytes - $avifBytes));

        $totalLibraryImages = (int) ($metaStats['total_images'] ?? 0);
        $conversionRatio = $totalLibraryImages > 0 ? round(($totalOriginals / $totalLibraryImages) * 100, 1) : 0;
        ?>
        <div class="wrap nextgen-admin-wrap nextgen-io-wrap">
            <?php AdminHeaderView::render(__('Dashboard & Savings Overview', 'hridyaa-image-compressor-and-optimizer'), __('Monitor media library compression performance, storage savings, and image engine health.', 'hridyaa-image-compressor-and-optimizer')); ?>

            <?php if ($failedCount > 0): ?>
                <div class="nextgen-banner nextgen-banner-warning">
                    <div class="nextgen-banner-content">
                        <span class="dashicons dashicons-warning nextgen-banner-icon"></span>
                        <div>
                            <strong><?php echo esc_html(sprintf(_n('%d image failed optimization.', '%d images failed optimization.', $failedCount, 'hridyaa-image-compressor-and-optimizer'), $failedCount)); ?></strong>
                            <span><?php esc_html_e('Review the error log or retry all failed items from the Reports screen.', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                        </div>
                    </div>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=nextgen-reports')); ?>" class="nextgen-btn nextgen-btn-secondary nextgen-btn-sm">
                        <?php esc_html_e('View Failed Queue', 'hridyaa-image-compressor-and-optimizer'); ?>
                    </a>
                </div>
            <?php endif; ?>

            <!-- 1. Hero / Welcome Card -->
            <div class="nextgen-hero-card">
                <div class="nextgen-hero-content">
                    <div class="nextgen-hero-text">
                        <h2 class="nextgen-hero-title">
                            <span class="nextgen-hero-emoji">🚀</span>
                            <?php esc_html_e('Welcome to Hridyaa Image Compressor and Optimizer', 'hridyaa-image-compressor-and-optimizer'); ?>
                        </h2>
                        <p class="nextgen-hero-desc">
                            <?php esc_html_e('Optimize your media library images, slash file sizes with automated WebP conversion, and deliver lightning-fast WordPress pages to your site visitors.', 'hridyaa-image-compressor-and-optimizer'); ?>
                        </p>
                        <div class="nextgen-hero-actions">
                            <a href="<?php echo esc_url(admin_url('admin.php?page=nextgen-settings')); ?>" class="nextgen-btn nextgen-btn-primary nextgen-btn-lg">
                                <span class="dashicons dashicons-controls-play"></span>
                                <?php esc_html_e('Run Bulk Optimization', 'hridyaa-image-compressor-and-optimizer'); ?>
                            </a>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=nextgen-settings')); ?>" class="nextgen-btn nextgen-btn-secondary nextgen-btn-lg">
                                <span class="dashicons dashicons-admin-settings"></span>
                                <?php esc_html_e('View Settings', 'hridyaa-image-compressor-and-optimizer'); ?>
                            </a>
                        </div>
                    </div>
                    <?php
                    $isProInstalled = \NextGen\Core\Features::isProInstalled();
                    $isProActive = $isProInstalled && \NextGen\Core\Features::isProActive();
                    $heroCardClass = '';
                    if ($isProActive) {
                        $heroCardClass = 'nextgen-hero-pro-active-card';
                    } elseif ($isProInstalled) {
                        $heroCardClass = 'nextgen-hero-pro-unlicensed-card';
                    }
                    ?>
                    <div class="nextgen-hero-pro-highlight <?php echo esc_attr($heroCardClass); ?>">
                        <?php if ($isProActive): ?>
                            <div class="nextgen-pro-pill nextgen-pro-pill-active">
                                <span class="dashicons dashicons-yes-alt"></span>
                                <?php esc_html_e('PRO ACTIVE', 'hridyaa-image-compressor-and-optimizer'); ?>
                            </div>
                            <h3 class="nextgen-hero-pro-heading nextgen-hero-pro-active-heading"><?php esc_html_e('AVIF Optimization Unlocked', 'hridyaa-image-compressor-and-optimizer'); ?></h3>
                            <p class="nextgen-pro-benefit-lead"><?php esc_html_e('Your site is equipped with next-generation AVIF image compression.', 'hridyaa-image-compressor-and-optimizer'); ?></p>
                            
                            <div class="nextgen-pro-active-status-box">
                                <div class="nextgen-status-row">
                                    <span class="nextgen-status-label"><?php esc_html_e('Optimization Mode:', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                    <span class="nextgen-status-val"><strong><?php esc_html_e('AVIF + WebP Fallback', 'hridyaa-image-compressor-and-optimizer'); ?></strong></span>
                                </div>
                                <div class="nextgen-status-row">
                                    <span class="nextgen-status-label"><?php esc_html_e('Compatibility:', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                    <span class="nextgen-status-val"><?php esc_html_e('Universal (AVIF → WebP → <img>)', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                </div>
                                <div class="nextgen-status-row">
                                    <span class="nextgen-status-label"><?php esc_html_e('Image Engine:', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                    <span class="nextgen-status-val">
                                        <?php
                                        $engineName = 'Active Engine';
                                        if (!empty($caps['primary_avif_engine']) && $caps['primary_avif_engine'] === 'gd') {
                                            $engineName = 'GD Engine (AVIF Ready)';
                                        } elseif (!empty($caps['primary_avif_engine']) && $caps['primary_avif_engine'] === 'imagick') {
                                            $engineName = 'ImageMagick (AVIF Ready)';
                                        } elseif (!empty($caps['avif_supported'])) {
                                            $engineName = 'Active Engine (AVIF Ready)';
                                        }
                                        echo esc_html($engineName);
                                        ?>
                                    </span>
                                </div>
                            </div>

                            <div class="nextgen-hero-actions-pro">
                                <a href="<?php echo esc_url(admin_url('admin.php?page=nextgen-settings#nextgen-format-section')); ?>" class="nextgen-btn nextgen-btn-primary nextgen-btn-sm nextgen-btn-block">
                                    <span class="dashicons dashicons-admin-settings"></span>
                                    <?php esc_html_e('Configure AVIF Settings', 'hridyaa-image-compressor-and-optimizer'); ?>
                                </a>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=nextgen-settings#nextgen-pro-license')); ?>" class="nextgen-btn nextgen-btn-secondary nextgen-btn-sm nextgen-btn-block">
                                    <span class="dashicons dashicons-admin-network"></span>
                                    <?php esc_html_e('Manage Pro License', 'hridyaa-image-compressor-and-optimizer'); ?>
                                </a>
                            </div>
                        <?php elseif ($isProInstalled): ?>
                            <div class="nextgen-pro-pill nextgen-pro-pill-warning">
                                <span class="dashicons dashicons-admin-plugins"></span>
                                <?php esc_html_e('PRO DETECTED', 'hridyaa-image-compressor-and-optimizer'); ?>
                            </div>
                            <h3 class="nextgen-hero-pro-heading nextgen-hero-pro-unlicensed-heading"><?php esc_html_e('Activate Your Pro License', 'hridyaa-image-compressor-and-optimizer'); ?></h3>
                            <p class="nextgen-pro-benefit-lead"><?php esc_html_e('Hridyaa Image Compressor and Optimizer Pro is installed on your site, but your Pro license has not been activated yet.', 'hridyaa-image-compressor-and-optimizer'); ?></p>
                            
                            <div class="nextgen-pro-unlicensed-status-box">
                                <div class="nextgen-status-row">
                                    <span class="nextgen-status-label"><?php esc_html_e('Pro Status:', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                    <span class="nextgen-status-val"><strong class="nextgen-text-amber"><?php esc_html_e('Pending License Activation', 'hridyaa-image-compressor-and-optimizer'); ?></strong></span>
                                </div>
                                <div class="nextgen-status-row">
                                    <span class="nextgen-status-label"><?php esc_html_e('Unlocks:', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                    <span class="nextgen-status-val"><?php esc_html_e('Next-Gen AVIF Image Compression', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                </div>
                            </div>

                            <div class="nextgen-hero-actions-pro">
                                <a href="<?php echo esc_url(admin_url('admin.php?page=nextgen-settings#nextgen-pro-license')); ?>" class="nextgen-btn nextgen-btn-primary nextgen-btn-sm nextgen-btn-block">
                                    <span class="dashicons dashicons-admin-network"></span>
                                    <?php esc_html_e('Activate Pro License →', 'hridyaa-image-compressor-and-optimizer'); ?>
                                </a>
                            </div>
                        <?php else: ?>
                            <div class="nextgen-pro-pill"><?php esc_html_e('HRIDYAA PRO', 'hridyaa-image-compressor-and-optimizer'); ?></div>
                            <h3 class="nextgen-hero-pro-heading"><?php esc_html_e('Make Your Images Even Smaller', 'hridyaa-image-compressor-and-optimizer'); ?></h3>
                            <p class="nextgen-pro-benefit-lead"><?php esc_html_e('Go beyond WebP with next-generation AVIF compression.', 'hridyaa-image-compressor-and-optimizer'); ?></p>
                            <ul class="nextgen-hero-pro-list">
                                <li><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e('Up to 35–40% smaller files than WebP*', 'hridyaa-image-compressor-and-optimizer'); ?></li>
                                <li><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e('Faster page loads & improved Core Web Vitals', 'hridyaa-image-compressor-and-optimizer'); ?></li>
                                <li><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e('Smart delivery — serves an efficient image format automatically', 'hridyaa-image-compressor-and-optimizer'); ?></li>
                            </ul>
                            <div class="nextgen-pro-explainer-box">
                                <strong><?php esc_html_e('What is AVIF?', 'hridyaa-image-compressor-and-optimizer'); ?></strong> <?php esc_html_e('AVIF is a modern image format that keeps images looking great while making them smaller than WebP in many cases.', 'hridyaa-image-compressor-and-optimizer'); ?>
                            </div>

                            <a href="<?php echo esc_url(AdminHeaderView::PRO_URL); ?>" target="_blank" rel="noopener noreferrer" class="nextgen-btn nextgen-btn-pro nextgen-btn-sm nextgen-btn-block nextgen-mt-10">
                                <span class="dashicons dashicons-star-filled"></span>
                                <?php esc_html_e('Upgrade to Pro ★', 'hridyaa-image-compressor-and-optimizer'); ?>
                            </a>
                            <p class="nextgen-pro-disclaimer">
                                <?php esc_html_e('*Potential savings compared to WebP at equivalent visual quality. Actual savings vary by image type, dimensions, quality preset, and original format.', 'hridyaa-image-compressor-and-optimizer'); ?>
                            </p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- 2. Key Metrics 4-Card Grid -->
            <div class="nextgen-stats-grid">
                <!-- Card 1: Optimized Images -->
                <div class="nextgen-metric-card">
                    <div class="nextgen-metric-header">
                        <span class="nextgen-metric-title"><?php esc_html_e('Optimized Images', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                        <span class="nextgen-metric-icon-wrap nextgen-icon-blue"><span class="dashicons dashicons-images-alt2"></span></span>
                    </div>
                    <div class="nextgen-metric-value"><?php echo esc_html(number_format_i18n($totalOriginals)); ?></div>
                    <div class="nextgen-metric-desc">
                        <?php
                        if ($totalOriginals > 0) {
                            echo esc_html(sprintf(__('%s of %s library attachments', 'hridyaa-image-compressor-and-optimizer'), number_format_i18n($totalOriginals), number_format_i18n($totalLibraryImages)));
                        } else {
                            esc_html_e('No images optimized yet', 'hridyaa-image-compressor-and-optimizer');
                        }
                        ?>
                    </div>
                </div>

                <!-- Card 2: Total Storage Saved -->
                <div class="nextgen-metric-card">
                    <div class="nextgen-metric-header">
                        <span class="nextgen-metric-title"><?php esc_html_e('Total Storage Saved', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                        <span class="nextgen-metric-icon-wrap nextgen-icon-green"><span class="dashicons dashicons-database"></span></span>
                    </div>
                    <div class="nextgen-metric-value nextgen-text-green"><?php echo esc_html($savedFormatted); ?></div>
                    <div class="nextgen-metric-desc">
                        <?php
                        if ($totalSavedBytes > 0) {
                            esc_html_e('Disk space saved on your server', 'hridyaa-image-compressor-and-optimizer');
                        } else {
                            esc_html_e('No disk space saved yet', 'hridyaa-image-compressor-and-optimizer');
                        }
                        ?>
                    </div>
                </div>

                <!-- Card 3: Average Reduction -->
                <div class="nextgen-metric-card">
                    <div class="nextgen-metric-header">
                        <span class="nextgen-metric-title"><?php esc_html_e('Average Reduction', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                        <span class="nextgen-metric-icon-wrap nextgen-icon-indigo"><span class="dashicons dashicons-performance"></span></span>
                    </div>
                    <div class="nextgen-metric-value nextgen-text-indigo"><?php echo esc_html($pctSaved); ?>%</div>
                    <div class="nextgen-metric-desc">
                        <?php
                        if ($pctSaved > 0) {
                            esc_html_e('Average file size reduction per image', 'hridyaa-image-compressor-and-optimizer');
                        } else {
                            esc_html_e('Average compression reduction', 'hridyaa-image-compressor-and-optimizer');
                        }
                        ?>
                    </div>
                </div>

                <!-- Card 4: Library Coverage -->
                <div class="nextgen-metric-card">
                    <div class="nextgen-metric-header">
                        <span class="nextgen-metric-title"><?php esc_html_e('Library Coverage', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                        <span class="nextgen-metric-icon-wrap nextgen-icon-amber"><span class="dashicons dashicons-chart-pie"></span></span>
                    </div>
                    <div class="nextgen-metric-value nextgen-text-amber"><?php echo esc_html($conversionRatio); ?>%</div>
                    <div class="nextgen-metric-desc">
                        <?php
                        if ($totalLibraryImages > 0) {
                            echo esc_html(sprintf(__('%s%% of media library converted', 'hridyaa-image-compressor-and-optimizer'), $conversionRatio));
                        } else {
                            esc_html_e('No media attachments found', 'hridyaa-image-compressor-and-optimizer');
                        }
                        ?>
                    </div>
                </div>
            </div>

            <!-- 3. Main Layout Grid (2 Column) -->
            <div class="nextgen-grid-main-sidebar">
                <div class="nextgen-col-main">
                    <!-- Format Compression Breakdown & Free vs Pro Comparison -->
                    <div class="nextgen-card">
                        <div class="nextgen-card-header">
                            <div class="nextgen-card-header-icon"><span class="dashicons dashicons-category"></span></div>
                            <div>
                                <h2 class="nextgen-card-title"><?php esc_html_e('Image Compression & Format Breakdown', 'hridyaa-image-compressor-and-optimizer'); ?></h2>
                                <p class="nextgen-card-desc"><?php esc_html_e('Current derivative files, storage savings, and Free vs Pro compression tiers.', 'hridyaa-image-compressor-and-optimizer'); ?></p>
                            </div>
                        </div>

                        <table class="nextgen-table">
                            <thead>
                                <tr>
                                    <th><?php esc_html_e('Format Tier', 'hridyaa-image-compressor-and-optimizer'); ?></th>
                                    <th><?php esc_html_e('Derivatives Generated', 'hridyaa-image-compressor-and-optimizer'); ?></th>
                                    <th><?php esc_html_e('Storage Saved', 'hridyaa-image-compressor-and-optimizer'); ?></th>
                                    <th><?php esc_html_e('Status', 'hridyaa-image-compressor-and-optimizer'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>
                                        <strong><?php esc_html_e('WebP Format', 'hridyaa-image-compressor-and-optimizer'); ?></strong>
                                        <span class="nextgen-subtext"><?php esc_html_e('Standard modern image format supported by 96%+ of web browsers', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                    </td>
                                    <td><?php echo esc_html($webpCount > 0 ? sprintf(__('%s files', 'hridyaa-image-compressor-and-optimizer'), number_format_i18n($webpCount)) : '—'); ?></td>
                                    <td><strong><?php echo esc_html($webpCount > 0 ? $webpSaved : '—'); ?></strong></td>
                                    <td><span class="nextgen-badge nextgen-badge-success"><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e('ACTIVE (FREE)', 'hridyaa-image-compressor-and-optimizer'); ?></span></td>
                                </tr>
                                <tr>
                                    <td>
                                        <strong><?php esc_html_e('AVIF Format', 'hridyaa-image-compressor-and-optimizer'); ?></strong>
                                        <span class="nextgen-subtext"><?php esc_html_e('Next-gen format — up to 35–40% smaller files than WebP at comparable visual quality*', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                    </td>
                                    <td><?php echo esc_html($avifCount > 0 ? sprintf(__('%s files', 'hridyaa-image-compressor-and-optimizer'), number_format_i18n($avifCount)) : '—'); ?></td>
                                    <td><?php echo esc_html($avifCount > 0 ? $avifSaved : '—'); ?></td>
                                    <td>
                                        <?php if ($isProActive || $avifCount > 0): ?>
                                            <span class="nextgen-badge nextgen-badge-success"><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e('ACTIVE (PRO)', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                        <?php elseif ($isProInstalled): ?>
                                            <a href="<?php echo esc_url(admin_url('admin.php?page=nextgen-settings#nextgen-pro-license')); ?>" class="nextgen-badge nextgen-badge-warning">
                                                <span class="dashicons dashicons-admin-network"></span> <?php esc_html_e('ACTIVATE LICENSE', 'hridyaa-image-compressor-and-optimizer'); ?>
                                            </a>
                                        <?php else: ?>
                                            <a href="<?php echo esc_url(AdminHeaderView::PRO_URL); ?>" target="_blank" rel="noopener noreferrer" class="nextgen-badge nextgen-badge-pro">
                                                <span class="dashicons dashicons-lock"></span> <?php esc_html_e('PRO UPGRADE ★', 'hridyaa-image-compressor-and-optimizer'); ?>
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            </tbody>
                        </table>

                        <?php if (!\NextGen\Core\Features::isProActive()): ?>
                        <!-- Compact Free vs Pro Comparison Table -->
                        <div style="margin-top: 24px;">
                            <h3 style="font-size: 14px; font-weight: 700; color: #0f172a; margin: 0 0 10px; display: flex; align-items: center; gap: 6px;">
                                <span class="dashicons dashicons-awards" style="color: #d97706;"></span>
                                <?php esc_html_e('Free vs Pro Edition Comparison', 'hridyaa-image-compressor-and-optimizer'); ?>
                            </h3>

                            <table class="nextgen-compare-table">
                                <thead>
                                    <tr>
                                        <th class="col-feature"><?php esc_html_e('Feature / Benefit', 'hridyaa-image-compressor-and-optimizer'); ?></th>
                                        <th class="col-free"><?php esc_html_e('Free Edition', 'hridyaa-image-compressor-and-optimizer'); ?></th>
                                        <th class="col-pro"><?php esc_html_e('Pro Edition', 'hridyaa-image-compressor-and-optimizer'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td>
                                            <strong><?php esc_html_e('WebP Image Compression', 'hridyaa-image-compressor-and-optimizer'); ?></strong>
                                            <span class="nextgen-subtext"><?php esc_html_e('Reduces image sizes by 50%–70% vs original JPEGs and PNGs', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                        </td>
                                        <td class="col-free"><span class="nextgen-compare-tag-free">✓ <?php esc_html_e('Included', 'hridyaa-image-compressor-and-optimizer'); ?></span></td>
                                        <td class="col-pro"><span class="nextgen-compare-tag-pro">✓ <?php esc_html_e('Included', 'hridyaa-image-compressor-and-optimizer'); ?></span></td>
                                    </tr>
                                    <tr>
                                        <td>
                                            <strong><?php esc_html_e('Next-Gen AVIF Compression', 'hridyaa-image-compressor-and-optimizer'); ?></strong>
                                            <span class="nextgen-subtext"><?php esc_html_e('Advanced AVIF codec for up to 35–40% smaller files than WebP*', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                        </td>
                                        <td class="col-free"><span style="color: #94a3b8; font-size: 13px;">—</span></td>
                                        <td class="col-pro"><span class="nextgen-compare-tag-pro">★ <?php esc_html_e('Up to 40% Smaller*', 'hridyaa-image-compressor-and-optimizer'); ?></span></td>
                                    </tr>
                                    <tr>
                                        <td>
                                            <strong><?php esc_html_e('Smart Format Delivery', 'hridyaa-image-compressor-and-optimizer'); ?></strong>
                                            <span class="nextgen-subtext"><?php esc_html_e('Automatically serves an efficient image format supported by the visitor\'s browser', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                        </td>
                                        <td class="col-free"><?php esc_html_e('WebP + Fallback', 'hridyaa-image-compressor-and-optimizer'); ?></td>
                                        <td class="col-pro"><span class="nextgen-compare-tag-pro">✓ <?php esc_html_e('AVIF + WebP + Fallback', 'hridyaa-image-compressor-and-optimizer'); ?></span></td>
                                    </tr>
                                    <tr>
                                        <td>
                                            <strong><?php esc_html_e('Media Library Bulk Optimizer', 'hridyaa-image-compressor-and-optimizer'); ?></strong>
                                            <span class="nextgen-subtext"><?php esc_html_e('One-click batch conversion & WP-Cron background worker', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                        </td>
                                        <td class="col-free"><span class="nextgen-compare-tag-free">✓ <?php esc_html_e('Unlimited Images', 'hridyaa-image-compressor-and-optimizer'); ?></span></td>
                                        <td class="col-pro"><span class="nextgen-compare-tag-pro">✓ <?php esc_html_e('Unlimited Images', 'hridyaa-image-compressor-and-optimizer'); ?></span></td>
                                    </tr>
                                    <tr>
                                        <td>
                                            <strong><?php esc_html_e('Quality Visualizer Split-View', 'hridyaa-image-compressor-and-optimizer'); ?></strong>
                                            <span class="nextgen-subtext"><?php esc_html_e('Interactive before-and-after image quality comparison tool', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                        </td>
                                        <td class="col-free"><?php esc_html_e('WebP vs Original', 'hridyaa-image-compressor-and-optimizer'); ?></td>
                                        <td class="col-pro"><span class="nextgen-compare-tag-pro">✓ <?php esc_html_e('AVIF & WebP Visualizer', 'hridyaa-image-compressor-and-optimizer'); ?></span></td>
                                    </tr>
                                    <tr>
                                        <td>
                                            <strong><?php esc_html_e('Updates & Support', 'hridyaa-image-compressor-and-optimizer'); ?></strong>
                                            <span class="nextgen-subtext"><?php esc_html_e('Plugin updates, technical assistance, and customer support', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                        </td>
                                        <td class="col-free"><?php esc_html_e('Community Support', 'hridyaa-image-compressor-and-optimizer'); ?></td>
                                        <td class="col-pro"><span class="nextgen-compare-tag-pro">✓ <?php esc_html_e('Priority Support & Updates', 'hridyaa-image-compressor-and-optimizer'); ?></span></td>
                                    </tr>
                                </tbody>
                            </table>

                            <div class="nextgen-compare-summary">
                                <div class="nextgen-summary-box-free">
                                    <strong><?php esc_html_e('Free Edition:', 'hridyaa-image-compressor-and-optimizer'); ?></strong>
                                    <?php esc_html_e('Optimizes your WordPress site with WebP compression, significantly reducing image file sizes and improving page load speeds for all visitors.', 'hridyaa-image-compressor-and-optimizer'); ?>
                                </div>
                                <div class="nextgen-summary-box-pro">
                                    <strong><?php esc_html_e('Hridyaa Image Compressor Pro:', 'hridyaa-image-compressor-and-optimizer'); ?></strong>
                                    <?php esc_html_e('Adds cutting-edge AVIF compression to make images even lighter, saving more server bandwidth and helping improve page-load performance.', 'hridyaa-image-compressor-and-optimizer'); ?>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Quick Actions Grid Card -->
                    <div class="nextgen-card">
                        <div class="nextgen-card-header">
                            <div class="nextgen-card-header-icon"><span class="dashicons dashicons-admin-generic"></span></div>
                            <div>
                                <h2 class="nextgen-card-title"><?php esc_html_e('Quick Actions', 'hridyaa-image-compressor-and-optimizer'); ?></h2>
                                <p class="nextgen-card-desc"><?php esc_html_e('Common shortcuts for image optimization, configuration, and diagnostics.', 'hridyaa-image-compressor-and-optimizer'); ?></p>
                            </div>
                        </div>

                        <div class="nextgen-actions-grid">
                            <a href="<?php echo esc_url(admin_url('admin.php?page=nextgen-settings')); ?>" class="nextgen-action-tile">
                                <span class="dashicons dashicons-controls-play nextgen-tile-icon"></span>
                                <strong><?php esc_html_e('Run Bulk Optimization', 'hridyaa-image-compressor-and-optimizer'); ?></strong>
                                <span><?php esc_html_e('Optimize existing media library files', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                            </a>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=nextgen-settings')); ?>" class="nextgen-action-tile">
                                <span class="dashicons dashicons-admin-settings nextgen-tile-icon"></span>
                                <strong><?php esc_html_e('Configure Quality Settings', 'hridyaa-image-compressor-and-optimizer'); ?></strong>
                                <span><?php esc_html_e('Adjust compression presets and delivery', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                            </a>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=nextgen-visualizer')); ?>" class="nextgen-action-tile">
                                <span class="dashicons dashicons-visibility nextgen-tile-icon"></span>
                                <strong><?php esc_html_e('Quality Visualizer', 'hridyaa-image-compressor-and-optimizer'); ?></strong>
                                <span><?php esc_html_e('Compare original vs optimized in split-view', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                            </a>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=nextgen-diagnostics')); ?>" class="nextgen-action-tile">
                                <span class="dashicons dashicons-dashboard nextgen-tile-icon"></span>
                                <strong><?php esc_html_e('System Diagnostics', 'hridyaa-image-compressor-and-optimizer'); ?></strong>
                                <span><?php esc_html_e('Check PHP, GD, Imagick, and WebP support', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                            </a>
                        </div>
                    </div>
                </div>

                <div class="nextgen-col-sidebar">
                    <!-- System Status Card -->
                    <div class="nextgen-card">
                        <h3 class="nextgen-sidebar-heading">
                            <span class="dashicons dashicons-dashboard"></span>
                            <?php esc_html_e('System Status', 'hridyaa-image-compressor-and-optimizer'); ?>
                        </h3>
                        <div class="nextgen-status-list">
                            <div class="nextgen-status-item">
                                <span><?php esc_html_e('PHP Version', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                <strong>PHP <?php echo esc_html(PHP_VERSION); ?></strong>
                            </div>
                            <div class="nextgen-status-item">
                                <span><?php esc_html_e('GD WebP Engine', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                <span>
                                    <?php if (!empty($caps['gd']['webp_encode'])): ?>
                                        <span class="nextgen-badge nextgen-badge-success"><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e('Supported', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                    <?php else: ?>
                                        <span class="nextgen-badge nextgen-badge-danger"><span class="dashicons dashicons-dismiss"></span> <?php esc_html_e('Unsupported', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div class="nextgen-status-item">
                                <span><?php esc_html_e('ImageMagick Engine', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                <span>
                                    <?php if (!empty($caps['imagick']['installed'])): ?>
                                        <span class="nextgen-badge nextgen-badge-success"><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e('Supported', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                    <?php else: ?>
                                        <span class="nextgen-badge nextgen-badge-neutral"><span class="dashicons dashicons-minus"></span> <?php esc_html_e('Not Loaded', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div class="nextgen-status-item">
                                <span><?php esc_html_e('Memory Limit', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                <strong><?php echo esc_html(ini_get('memory_limit') ?: 'N/A'); ?></strong>
                            </div>
                            <div class="nextgen-status-item">
                                <span><?php esc_html_e('Upload Max Size', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                <strong><?php echo esc_html(ini_get('upload_max_filesize') ?: 'N/A'); ?></strong>
                            </div>
                        </div>
                        <div style="margin-top: 18px;">
                            <a href="<?php echo esc_url(admin_url('admin.php?page=nextgen-diagnostics')); ?>" class="nextgen-btn nextgen-btn-secondary nextgen-btn-block">
                                <span class="dashicons dashicons-dashboard"></span>
                                <?php esc_html_e('Run Diagnostics Audit', 'hridyaa-image-compressor-and-optimizer'); ?>
                            </a>
                        </div>
                    </div>

                    <?php if ($isProInstalled && !$isProActive): ?>
                    <!-- Pro Activation Guide Card -->
                    <div class="nextgen-card nextgen-card-pro-activation">
                        <div class="nextgen-pro-badge nextgen-badge-warning-pill"><?php esc_html_e('HRIDYAA PRO', 'hridyaa-image-compressor-and-optimizer'); ?></div>
                        <h3 class="nextgen-pro-title"><?php esc_html_e('Activate Your Pro License', 'hridyaa-image-compressor-and-optimizer'); ?></h3>
                        <p class="nextgen-pro-benefit-lead"><?php esc_html_e('Hridyaa Pro is installed. Activate your Pro license to enable AVIF optimization.', 'hridyaa-image-compressor-and-optimizer'); ?></p>
                        <ul class="nextgen-pro-features">
                            <li><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e('Next-Gen AVIF: Up to 35–40% smaller files than WebP.', 'hridyaa-image-compressor-and-optimizer'); ?></li>
                            <li><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e('Smart Delivery: Automatically serves efficient image formats.', 'hridyaa-image-compressor-and-optimizer'); ?></li>
                            <li><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e('Priority Support: Direct developer updates and assistance.', 'hridyaa-image-compressor-and-optimizer'); ?></li>
                        </ul>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=nextgen-settings#nextgen-pro-license')); ?>" class="nextgen-btn nextgen-btn-primary nextgen-btn-block nextgen-btn-lg">
                            <span class="dashicons dashicons-admin-network"></span>
                            <?php esc_html_e('Activate Pro License', 'hridyaa-image-compressor-and-optimizer'); ?>
                        </a>
                    </div>
                    <?php elseif (!$isProActive): ?>
                    <!-- Pro Upsell Card -->
                    <div class="nextgen-card nextgen-card-pro-upsell">
                        <div class="nextgen-pro-badge"><?php esc_html_e('HRIDYAA PRO', 'hridyaa-image-compressor-and-optimizer'); ?></div>
                        <h3 class="nextgen-pro-title"><?php esc_html_e('Make Your Site Even Faster', 'hridyaa-image-compressor-and-optimizer'); ?></h3>
                        <p class="nextgen-pro-benefit-lead"><?php esc_html_e('Reduce image file sizes by up to 35–40% beyond WebP with AVIF compression.', 'hridyaa-image-compressor-and-optimizer'); ?></p>
                        <ul class="nextgen-pro-features">
                            <li><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e('Smaller Image Files: AVIF delivers substantially smaller files than WebP at comparable visual quality.', 'hridyaa-image-compressor-and-optimizer'); ?></li>
                            <li><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e('Faster Page Loads: Lighter images help improve mobile and desktop speed.', 'hridyaa-image-compressor-and-optimizer'); ?></li>
                            <li><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e('Smart Delivery: Automatically serves an efficient image format supported by each browser.', 'hridyaa-image-compressor-and-optimizer'); ?></li>
                            <li><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e('Priority Support: Direct developer updates and assistance.', 'hridyaa-image-compressor-and-optimizer'); ?></li>
                        </ul>
                        <div class="nextgen-pro-explainer-box">
                            <strong><?php esc_html_e('Why AVIF?', 'hridyaa-image-compressor-and-optimizer'); ?></strong> <?php esc_html_e('AVIF is a modern image format designed to deliver excellent image quality at significantly smaller file sizes than WebP and JPEG.', 'hridyaa-image-compressor-and-optimizer'); ?>
                        </div>
                        <a href="<?php echo esc_url(AdminHeaderView::PRO_URL); ?>" target="_blank" rel="noopener noreferrer" class="nextgen-btn nextgen-btn-pro nextgen-btn-block nextgen-btn-lg">
                            <span class="dashicons dashicons-star-filled"></span>
                            <?php esc_html_e('Upgrade to Pro Now ★', 'hridyaa-image-compressor-and-optimizer'); ?>
                        </a>
                        <p class="nextgen-pro-disclaimer nextgen-text-center">
                            <?php esc_html_e('*Potential savings compared to WebP at equivalent visual quality. Actual savings vary by image type, dimensions, quality preset, and original format.', 'hridyaa-image-compressor-and-optimizer'); ?>
                        </p>
                        <div class="nextgen-text-center nextgen-mt-10">
                            <a href="<?php echo esc_url(AdminHeaderView::PRO_URL); ?>" target="_blank" rel="noopener noreferrer" class="nextgen-pro-learn-more">
                                <?php esc_html_e('Learn more about Pro features & pricing →', 'hridyaa-image-compressor-and-optimizer'); ?>
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
    }

    private static function formatBytes(int $bytes): string {
        if ($bytes <= 0) {
            return '0 B';
        }
        if (function_exists('size_format')) {
            return size_format($bytes, 2);
        }
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = (int) floor(log($bytes, 1024));
        $i = min($i, count($units) - 1);
        return round($bytes / pow(1024, $i), 1) . ' ' . $units[$i];
    }
}

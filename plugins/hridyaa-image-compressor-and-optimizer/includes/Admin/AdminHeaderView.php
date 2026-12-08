<?php
/**
 * Admin Shared Header Component for Hridyaa Image Compressor and Optimizer.
 *
 * @package NextGen\Admin
 */

namespace NextGen\Admin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AdminHeaderView {

    public const PRO_URL = 'https://ankitrawat.com/products/hridyaa-image-compressor-and-optimizer/';

    /**
     * Render the top-level product header.
     *
     * @param string $activeTitle Page title for the current screen.
     * @param string $subtitle Optional subtitle / description.
     * @return void
     */
    public static function render(string $activeTitle = '', string $subtitle = ''): void {
        $version = defined('NEXTGEN_VERSION') ? NEXTGEN_VERSION : '1.2.4';
        $helpUrl = admin_url('admin.php?page=nextgen-help');

        $isProInstalled = \NextGen\Core\Features::isProInstalled();
        $isProActive = $isProInstalled && \NextGen\Core\Features::isProActive();
        ?>
        <div class="nextgen-header-wrap">
            <div class="nextgen-header-main">
                <div class="nextgen-brand">
                    <div class="nextgen-logo-icon">
                        <span class="dashicons dashicons-format-image"></span>
                    </div>
                    <div class="nextgen-brand-meta">
                        <div class="nextgen-brand-title-row">
                            <span class="nextgen-brand-title"><?php esc_html_e('Hridyaa Image Compressor and Optimizer', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                            <span class="nextgen-version-pill">v<?php echo esc_html($version); ?></span>
                            <?php if ($isProActive): ?>
                                <span class="nextgen-edition-badge nextgen-edition-pro" title="<?php esc_attr_e('Pro Active', 'hridyaa-image-compressor-and-optimizer'); ?>">
                                    <?php esc_html_e('Pro Edition', 'hridyaa-image-compressor-and-optimizer'); ?>
                                    <span class="nextgen-pro-active-text"><?php esc_html_e('(Pro Active)', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                                </span>
                            <?php elseif ($isProInstalled): ?>
                                <span class="nextgen-edition-badge nextgen-edition-unlicensed">
                                    <?php esc_html_e('Pro (Unlicensed)', 'hridyaa-image-compressor-and-optimizer'); ?>
                                </span>
                            <?php else: ?>
                                <span class="nextgen-edition-badge nextgen-edition-free">
                                    <?php esc_html_e('Free Edition', 'hridyaa-image-compressor-and-optimizer'); ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($subtitle)): ?>
                            <p class="nextgen-header-subtitle"><?php echo esc_html($subtitle); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="nextgen-header-actions">
                    <a href="<?php echo esc_url($helpUrl); ?>" class="nextgen-btn nextgen-btn-secondary">
                        <span class="dashicons dashicons-editor-help"></span>
                        <?php esc_html_e('Help & Support', 'hridyaa-image-compressor-and-optimizer'); ?>
                    </a>
                    <?php if ($isProActive): ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=nextgen-settings#nextgen-pro-license')); ?>" class="nextgen-btn nextgen-btn-secondary">
                            <span class="dashicons dashicons-admin-settings"></span>
                            <?php esc_html_e('Manage License', 'hridyaa-image-compressor-and-optimizer'); ?>
                        </a>
                    <?php elseif ($isProInstalled): ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=nextgen-settings#nextgen-pro-license')); ?>" class="nextgen-btn nextgen-btn-pro">
                            <span class="dashicons dashicons-admin-network"></span>
                            <?php esc_html_e('Activate Pro License', 'hridyaa-image-compressor-and-optimizer'); ?>
                        </a>
                    <?php else: ?>
                        <a href="<?php echo esc_url(self::PRO_URL); ?>" target="_blank" rel="noopener noreferrer" class="nextgen-btn nextgen-btn-pro">
                            <span class="dashicons dashicons-star-filled"></span>
                            <?php esc_html_e('Upgrade to Pro', 'hridyaa-image-compressor-and-optimizer'); ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php if (!empty($activeTitle)): ?>
                <div class="nextgen-page-title-bar">
                    <h1 class="nextgen-page-heading"><?php echo esc_html($activeTitle); ?></h1>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
}

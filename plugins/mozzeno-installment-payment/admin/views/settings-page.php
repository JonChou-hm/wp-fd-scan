<?php
/**
 * Admin Settings Page
 *
 * @package Mozzeno_WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="wrap mozzeno-settings-wrap">
    <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
    
    <?php settings_errors(); ?>
    
    <h2 class="nav-tab-wrapper">
        <a href="?page=mozzeno-settings&tab=general" class="nav-tab <?php echo $active_tab === 'general' ? 'nav-tab-active' : ''; ?>">
            <?php esc_html_e('General Settings', 'mozzeno-installment-payment'); ?>
        </a>
        <a href="?page=mozzeno-settings&tab=advanced" class="nav-tab <?php echo $active_tab === 'advanced' ? 'nav-tab-active' : ''; ?>">
            <?php esc_html_e('Advanced Configuration', 'mozzeno-installment-payment'); ?>
        </a>
        <a href="?page=mozzeno-settings&tab=reports" class="nav-tab <?php echo $active_tab === 'reports' ? 'nav-tab-active' : ''; ?>">
            <?php esc_html_e('Reports', 'mozzeno-installment-payment'); ?>
        </a>
    </h2>
    
    <div class="mozzeno-tab-content">
        <?php
        if ($active_tab === 'general') {
            include MOZZENO_PLUGIN_DIR . 'admin/views/settings-general.php';
        } elseif ($active_tab === 'reports') {
            include MOZZENO_PLUGIN_DIR . 'admin/views/settings-reports.php';
        } else {
            include MOZZENO_PLUGIN_DIR . 'admin/views/settings-advanced.php';
        }
        ?>
    </div>
</div>

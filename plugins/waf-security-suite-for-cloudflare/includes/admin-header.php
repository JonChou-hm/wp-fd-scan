<?php
/**
 * Admin Header Template
 * Displays the plugin header with logo and navigation tabs
 * 
 * @package WAF Security Suite for Cloudflare
 */

if (!defined('ABSPATH')) exit; // Prevent direct access

global $wafcf_fs;

// Define available pages/tabs
$pages = array(
    'rules' => array(
        'title' => __('WAF Rules', 'waf-security-suite-for-cloudflare'),
        'slug' => 'waf-security-suite-for-cf',
    ),
);

// Add "Add Allowed Bots" page for free users directly after WAF Rules
if ($wafcf_fs->is_not_paying()) {
    $pages['add-allowed-bots'] = array(
        'title' => __('Add Allowed Bots', 'waf-security-suite-for-cloudflare'),
        'slug' => 'waf-security-suite-for-cf-bots',
    );
}

$pages['dns-manager'] = array(
    'title' => __('DNS Manager', 'waf-security-suite-for-cloudflare'),
    'slug' => 'waf-security-suite-for-cf-dns',
);

$pages['ip-rules'] = array(
    'title' => __('IP Rules', 'waf-security-suite-for-cloudflare'),
    'slug' => 'waf-security-suite-for-cf-ip',
);

// Detect current page
$current_page = 'rules';
if (isset($_GET['page'])) {
    if ($_GET['page'] === 'waf-security-suite-for-cf-ip') {
        $current_page = 'ip-rules';
    } elseif ($_GET['page'] === 'waf-security-suite-for-cf-dns') {
        $current_page = 'dns-manager';
    } elseif ($_GET['page'] === 'waf-security-suite-for-cf-bots') {
        $current_page = 'add-allowed-bots';
    }
}

// Build navigation tabs
$submenu_html = '';

// Build page tabs
foreach ($pages as $key => $page) {
    $activeClass = ($current_page === $key) ? ' is-active' : '';
    $href = admin_url('admin.php?page=' . $page['slug']);
    $submenu_html .= '<a class="wafcf-tab' . esc_attr($activeClass) . '" href="' . esc_url($href) . '">' . esc_html($page['title']) . '</a>';
}

// Plugin Info tab
$submenu_html .= '<a class="wafcf-tab external" href="https://5starplugins.com/cloud-maestro-cloudflare-waf-rules/" target="_blank">' . esc_html__('Plugin Info', 'waf-security-suite-for-cloudflare') . '</a>';

?>
<div class="wafcf-admin-page">
    <div class="wafcf-admin-toolbar">
        <div class="wafcf-admin-toolbar-inner">
            <div class="wafcf-nav-wrap">
                <div class="wafcf-nav-main">
                    <!-- Logo -->
                    <a href="https://5starplugins.com/cloud-maestro-cloudflare-waf-rules/" target="_blank" class="wafcf-logo">
                        <img src="<?php echo esc_url(plugin_dir_url(dirname(dirname(__FILE__)) . '/waf-security-suite-for-cloudflare.php') . 'assets/images/logo.svg'); ?>" alt="<?php esc_attr_e('Cloud Maestro Logo', 'waf-security-suite-for-cloudflare'); ?>" title="<?php esc_attr_e('Cloud Maestro for Cloudflare', 'waf-security-suite-for-cloudflare'); ?>">
                    </a>

                    <!-- Title -->
                    <h2><?php esc_html_e('Cloud Maestro', 'waf-security-suite-for-cloudflare'); ?></h2>
                </div>

                <button type="button" class="wafcf-nav-toggle" aria-expanded="false" aria-controls="wafcf-admin-nav" aria-label="<?php esc_attr_e('Toggle navigation menu', 'waf-security-suite-for-cloudflare'); ?>">
                    <span class="wafcf-nav-toggle-icon" aria-hidden="true"></span>
                    <span class="screen-reader-text"><?php esc_html_e('Toggle navigation menu', 'waf-security-suite-for-cloudflare'); ?></span>
                </button>

                <!-- Navigation Tabs -->
                <nav id="wafcf-admin-nav" class="wafcf-nav-tabs" aria-label="<?php esc_attr_e('Plugin navigation', 'waf-security-suite-for-cloudflare'); ?>">
                    <?php echo wp_kses_post($submenu_html); ?>
                </nav>
            </div>
            
            <!-- Right side promo -->
            <div class="wafcf-nav-promo-wrap">
                <a href="https://5starplugins.com/" target="_blank" class="wafcf-nav-row-logo">
                    <img src="<?php echo esc_url(plugin_dir_url(dirname(dirname(__FILE__)) . '/waf-security-suite-for-cloudflare.php') . 'assets/images/5StarPlugins.svg'); ?>" alt="<?php esc_attr_e('5 Star Plugins Logo', 'waf-security-suite-for-cloudflare'); ?>" title="<?php esc_attr_e('5 Star Plugins', 'waf-security-suite-for-cloudflare'); ?>">
                </a>
            </div>
        </div>
    </div>

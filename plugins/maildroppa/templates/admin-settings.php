<?php
/**
 * @var string                                 $settingsTab
 * @var array<string,array{0:string,1:string}> $settingsTabs
 */
if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included admin-template variables are scoped to the render method.
?>
<div class="wrap maildroppa-admin-wrap maildroppa-settings-page">
    <h1 class="wp-heading-inline"><?php echo esc_html__('Settings', 'maildroppa'); ?></h1>
    <hr class="wp-header-end" />
    <?php
    $maildroppaTabs = $settingsTabs;
    $maildroppaActiveTab = $settingsTab;
    include MAILDROPPA_PLUGIN_DIR . 'templates/partials/admin-tabs.php';
    include MAILDROPPA_PLUGIN_DIR . 'templates/settings/' . $settingsTab . '.php';
    ?>
</div>

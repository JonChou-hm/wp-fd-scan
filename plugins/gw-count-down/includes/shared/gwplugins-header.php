<?php
/**
 * Admin header - GW Plugins
 * Version:2025-08-05
 */
defined('ABSPATH') || exit;

$plugin_main = dirname(plugin_dir_path(__FILE__), 2) . '/gw-count-down.php';
$plugin_data = get_file_data(
    $plugin_main,
    [
        'Name'    => 'Plugin Name',
        'Version' => 'Version',
    ],
    false
);
$plugin_name = $plugin_data['Name'] ?? '';
$version     = $plugin_data['Version'] ?? '';
$plugin_url  = plugin_dir_url(__FILE__);
$logo_url    = $plugin_url . 'logo.png';

// Check for updates
$update_text = '';
$plugin_basename = plugin_basename($plugin_main);
$update_plugins = get_site_transient('update_plugins');
if (isset($update_plugins->response[$plugin_basename])) {
    $new_version = $update_plugins->response[$plugin_basename]->new_version;
    if (version_compare($new_version, $version, '>')) {
        $update_text = sprintf(
            ' <a href="%s" style="color:#d63638; font-weight:600; text-decoration:none;">(%s %s)</a>',
            esc_url(admin_url('update-core.php')),
            esc_html__('Update available:', 'gw-count-down'),
            esc_html($new_version)
        );
    }
}
?>
<div style="display:flex; align-items:center; gap:20px; margin-bottom:20px; margin-top:30px;">
    <img src="<?php echo esc_url($logo_url); ?>" alt="GW Plugins Logo" style="width:120px; height:auto;">
    <div style="flex:1;">
        <h2 style="margin:0 0 5px; font-size:20px;"><?php echo esc_html($plugin_name); ?></h2>
        <p style="font-size:14px; color:#555; margin:0;">
            <strong><?php echo esc_html__('Version', 'gw-count-down'); ?></strong>
            <?php echo esc_html($version); echo wp_kses_post($update_text); ?>
        </p>
    </div>
</div>
<div style="height:10px; background:#3668A9; box-shadow:0 2px 4px rgba(0,0,0,0.2); border-radius:3px; margin-bottom:30px;"></div>
<?php
// No closing PHP tag

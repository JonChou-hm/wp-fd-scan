<?php
/**
 * Admin settings
 *
 * @package    GW_Count_Down
 * @subpackage admin
 * @since      1.0.0
 */

defined('ABSPATH') || exit;

// Register the settings menu under Tools.
function gwcountdown_settings_menu() {
    add_submenu_page(
        'tools.php',
        __('GW Count Down Settings', 'gw-count-down'),
        __('GW Count Down', 'gw-count-down'),
        'manage_options',
        'gw-count-down-settings',
        'gwcountdown_render_settings_page'
    );
}

// Register plugin settings.
function gwcountdown_admin_init() {
    register_setting(
        'gwcountdown_settings_group',
        'gwcountdown_style_settings',
        'gwcountdown_sanitize_style_settings'
    );
}

wp_enqueue_style(
    'gwcountdown-style',
    GWCOUNTDOWN_URL . 'includes/css/gwcountdown-style.css',
    [],
    filemtime(GWCOUNTDOWN_DIR . 'includes/css/gwcountdown-style.css')
);


// Render settings page.
function gwcountdown_render_settings_page() {
    $defaults = gwcountdown_get_default_style_settings();

    $settings = get_option('gwcountdown_style_settings', []);
    if (!is_array($settings)) {
        $settings = [];
    }
    $settings = array_merge($defaults, $settings);

    wp_enqueue_style(
        'gwcountdown-style',
        GWCOUNTDOWN_URL . 'includes/css/gwcountdown-style.css',
        [],
        filemtime(GWCOUNTDOWN_DIR . 'includes/css/gwcountdown-style.css')
    );
        ?>
        <?php
	include_once plugin_dir_path(__DIR__) . 'includes/shared/gwplugins-header.php';
	?>
	<div class="wrap">	
	<h1><?php esc_html_e('Settings', 'gw-count-down'); ?></h1>
<?php
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This is a read-only check after safe settings form submission.
if (isset($_GET['settings-updated']) && 'true' === sanitize_text_field(wp_unslash($_GET['settings-updated']))) {
	echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Settings saved.', 'gw-count-down') . '</p></div>';
}
?>
	<form method="post" action="options.php">
		<?php settings_fields('gwcountdown_settings_group'); ?>
		<table class="form-table">
                                <tr><th><?php esc_html_e('Font Family', 'gw-count-down'); ?></th><td>
					<select name="gwcountdown_style_settings[font]">
						<?php
						$fonts = [
							'Arial, sans-serif', 'Verdana, sans-serif', 'Tahoma, sans-serif',
							'Trebuchet MS, sans-serif', 'Gill Sans, sans-serif', 'Helvetica, sans-serif',
							'Times New Roman, serif', 'Georgia, serif', 'Palatino, serif',
							'Garamond, serif', 'Bookman, serif', 'Courier New, monospace',
							'Lucida Console, monospace', 'Monaco, monospace', 'Comic Sans MS, cursive',
							'Brush Script MT, cursive', 'Impact, sans-serif', 'Optima, sans-serif',
							'Candara, sans-serif', 'Segoe UI, sans-serif', 'Franklin Gothic Medium, sans-serif',
							'Century Gothic, sans-serif', 'Futura, sans-serif', 'Calibri, sans-serif',
							'Cambria, serif', 'Constantia, serif', 'Didot, serif',
							'Rockwell, serif', 'Consolas, monospace', 'Courier, monospace',
						];
						foreach ($fonts as $font) {
							printf('<option value="%1$s"%2$s>%1$s</option>',
								esc_attr($font),
								selected($settings['font'], $font, false)
							);
						}
						?>
					</select>
				</td></tr>
                                <tr><th><?php esc_html_e('Font Size', 'gw-count-down'); ?></th>
                                        <td><input type="number" name="gwcountdown_style_settings[size]" value="<?php echo esc_attr((int) $settings['size']); ?>" min="8" max="120"> <?php esc_html_e('px (8-120)', 'gw-count-down'); ?></td>
				</tr>
                                <tr><th><?php esc_html_e('Font Weight', 'gw-count-down'); ?></th>
					<td><select name="gwcountdown_style_settings[weight]">
                                                <option value="normal" <?php selected($settings['weight'], 'normal'); ?>><?php esc_html_e('Normal', 'gw-count-down'); ?></option>
                                                <option value="bold" <?php selected($settings['weight'], 'bold'); ?>><?php esc_html_e('Bold', 'gw-count-down'); ?></option>
					</select></td>
				</tr>
                                <tr><th><?php esc_html_e('Text Align', 'gw-count-down'); ?></th>
					<td><select name="gwcountdown_style_settings[align]">
                                                <option value="left" <?php selected($settings['align'], 'left'); ?>><?php esc_html_e('Left', 'gw-count-down'); ?></option>
                                                <option value="center" <?php selected($settings['align'], 'center'); ?>><?php esc_html_e('Center', 'gw-count-down'); ?></option>
                                                <option value="right" <?php selected($settings['align'], 'right'); ?>><?php esc_html_e('Right', 'gw-count-down'); ?></option>
					</select><p><?php esc_html_e('Not supported in style preset "Grid".', 'gw-count-down'); ?></p></td>
				</tr>
                                <tr><th><?php esc_html_e('Text Color', 'gw-count-down'); ?></th>
					<td><input type="color" name="gwcountdown_style_settings[color]" value="<?php echo esc_attr($settings['color']); ?>"></td>
				</tr>
                                <tr><th><?php esc_html_e('Background Color', 'gw-count-down'); ?></th>
                                        <td><input type="color" name="gwcountdown_style_settings[bgcolor]" value="<?php echo esc_attr($settings['bgcolor']); ?>"></td>
                                </tr>
                                <tr><th><?php esc_html_e('Style Preset', 'gw-count-down'); ?></th>
                                        <td>
                                            <select name="gwcountdown_style_settings[preset]">
                                                <option value="minimal" <?php selected($settings['preset'], 'minimal'); ?>><?php esc_html_e('Minimal', 'gw-count-down'); ?></option>
                                                <option value="boxed" <?php selected($settings['preset'], 'boxed'); ?>><?php esc_html_e('Boxed', 'gw-count-down'); ?></option>
                                                <option value="grid" <?php selected($settings['preset'], 'grid'); ?>><?php esc_html_e('Grid', 'gw-count-down'); ?></option>
                                            </select>
                                        </td>
                                </tr>
                                <tr><th><?php esc_html_e('Label Format', 'gw-count-down'); ?></th>
					<td><select name="gwcountdown_style_settings[labels]">
                                                <option value="full" <?php selected($settings['labels'], 'full'); ?>><?php esc_html_e('Full (e.g. DAYS)', 'gw-count-down'); ?></option>
                                                <option value="short" <?php selected($settings['labels'], 'short'); ?>><?php esc_html_e('Short (e.g. D)', 'gw-count-down'); ?></option>
					</select></td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>

<hr>

<h2><?php esc_html_e('Preview', 'gw-count-down'); ?></h2>
<p><?php esc_html_e('Below is a static preview of how your countdown will look like:', 'gw-count-down'); ?></p>

<?php
$classes = 'gwcountdown-wrapper gwcountdown-style-' . esc_attr($settings['preset']);
$preview_style = sprintf(
    'font-family:%s; font-size:%spx; font-weight:%s; text-align:%s; color:%s; --gwcountdown-bg:%s;',
    esc_attr($settings['font']),
    esc_attr((int) $settings['size']),
    esc_attr($settings['weight']),
    esc_attr($settings['align']),
    esc_attr($settings['color']),
    esc_attr($settings['bgcolor'])
);

echo '<div class="' . esc_attr($classes) . '" style="' . esc_attr($preview_style) . '">';

if ($settings['preset'] === 'grid') {
    $labels = $settings['labels'] === 'short'
        ? ['10' => 'D', '3' => 'H', '22' => 'M', '45' => 'S']
        : ['10' => 'DAYS', '3' => 'HOURS', '22' => 'MINUTES', '45' => 'SECONDS'];

    foreach ($labels as $number => $label) {
        echo '<div class="gwcountdown-item">';
        echo '<div class="gwcountdown-number">' . esc_html($number) . '</div>';
        echo '<div class="gwcountdown-label">' . esc_html($label) . '</div>';
        echo '</div>';
    }
} else {
    // Minimal or boxed: legacy format
    if ($settings['labels'] === 'short') {
        echo '<span>10' . esc_html('D') . '</span>';
        echo '<span>3' . esc_html('H') . '</span>';
        echo '<span>22' . esc_html('M') . '</span>';
        echo '<span>45' . esc_html('S') . '</span>';
    } else {
        echo '<span>10 ' . esc_html('DAYS') . '</span>';
        echo '<span>3 ' . esc_html('HOURS') . '</span>';
        echo '<span>22 ' . esc_html('MINUTES') . '</span>';
        echo '<span>45 ' . esc_html('SECONDS') . '</span>';
    }
}

echo '</div>';
?>

		
<h2><?php esc_html_e('Example', 'gw-count-down'); ?></h2>
<p><?php esc_html_e('Copy and paste this into any page or post content:', 'gw-count-down'); ?></p>
		
	<?php
	$time_format     = get_option('time_format', 'H:i');
	$uses_am_pm      = preg_match('/a/i', $time_format);
	$format_example  = date_i18n($time_format, mktime(23, 59, 59, 12, 31, 2025));
	$example_shortcode = $uses_am_pm
		? '[gwcountdown date="2025-12-31 11:59 PM" message="Happy New Year!"]'
		: '[gwcountdown date="2025-12-31 23:59" message="Happy New Year!"]';
	$format_type     = $uses_am_pm ? '12-hour format' : '24-hour format';
	?>

<code><?php echo esc_html($example_shortcode); ?></code>
<p><strong>
	<?php 
	// translators: 1: Example time format, 2: Format type (12-hour or 24-hour)
	printf( esc_html__('Your WordPress time format is: %1$s (%2$s)', 'gw-count-down'), esc_html($format_example), esc_html($format_type) ); 
	?>
</strong></p>
<p><?php esc_html_e('The date attribute accepts both 24‑hour times (e.g. 2025-12-31 23:59) and 12‑hour times with AM/PM (e.g. 2025-12-31 11:59 PM). The countdown follows your WordPress timezone settings (found under Settings → General), so be sure to match that format.', 'gw-count-down'); ?></p>

<h2><?php esc_html_e('Shortcode Attributes', 'gw-count-down'); ?></h2>
<dl style="margin-top: 20px;">
    <div style="display: flex; align-items: start; margin-bottom: 16px;">
        <dt style="font-weight: bold; padding-top: 2px; padding-right: 15px;">date</dt>
        <dd style="margin: 0;">
            <?php esc_html_e('The target end date and time for the countdown (YYYY-MM-DD HH:MM or 2025-12-31 11:59 PM) depending on your settings.', 'gw-count-down'); ?>
        </dd>
    </div>
    <div style="display: flex; align-items: start; margin-bottom: 16px;">
        <dt style="font-weight: bold; padding-top: 2px; padding-right: 15px;">message</dt>
        <dd style="margin: 0;">
            <?php esc_html_e('A message that will be displayed when the countdown reaches zero. Leaving message empty will hide on expire.', 'gw-count-down'); ?>
        </dd>
    </div>
    <div style="display: flex; align-items: start; margin-bottom: 16px;">
        <dt style="font-weight: bold; padding-top: 2px; padding-right: 15px;">hide_on_expire</dt>
        <dd style="margin: 0;">
            <?php esc_html_e('Removes the timer when it reaches zero ("true"/"false"). Default value is "false". Style preset "minimal" is preferred in hiding mode.', 'gw-count-down'); ?>
        </dd>
    </div>
</dl>
			 
<p><?php esc_html_e('NOTE! Only straight quotes are allowed (" ").', 'gw-count-down'); ?></p>

    <?php include_once plugin_dir_path(__DIR__) . 'includes/shared/gwplugins-footer.php'; ?>
</div>
<?php
}
// No closing PHP tag
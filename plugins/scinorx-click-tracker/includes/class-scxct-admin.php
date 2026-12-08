<?php
/**
 * Admin dashboard and settings.
 *
 * @package ClickTrackerByScinorx
 */

if (!defined('ABSPATH')) {
    exit;
}

class SCXCT_Admin
{
    public function __construct()
    {
        add_action('admin_menu', array($this, 'register_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
        add_action('admin_post_scxct_export_clicks', array($this, 'export_clicks_csv'));
    }

    public function register_menu()
    {
        add_menu_page(
            __('Click Tracker', 'scinorx-click-tracker'),
            __('Click Tracker', 'scinorx-click-tracker'),
            'manage_options',
            'scxct-dashboard',
            array($this, 'render_dashboard_page'),
            'dashicons-chart-bar',
            27
        );

        add_submenu_page('scxct-dashboard', __('Dashboard', 'scinorx-click-tracker'), __('Dashboard', 'scinorx-click-tracker'), 'manage_options', 'scxct-dashboard', array($this, 'render_dashboard_page'));
        add_submenu_page('scxct-dashboard', __('Settings', 'scinorx-click-tracker'), __('Settings', 'scinorx-click-tracker'), 'manage_options', 'scxct-settings', array($this, 'render_settings_page'));
    }

    public function register_settings()
    {
        register_setting('scxct_settings_group', 'scxct_settings', array($this, 'sanitize_settings'));
    }

    public function sanitize_settings($input)
    {
        $input = is_array($input) ? $input : array();

        $track_class = isset($input['track_class']) ? sanitize_html_class(wp_unslash($input['track_class'])) : 'scxct-track-click';

        if ('' === $track_class) {
            $track_class = 'scxct-track-click';
        }

        return array(
            'track_all_links' => empty($input['track_all_links']) ? '0' : '1',
            'track_tel'       => empty($input['track_tel']) ? '0' : '1',
            'track_mailto'    => empty($input['track_mailto']) ? '0' : '1',
            'track_class'     => $track_class,
            'delete_on_uninstall' => empty($input['delete_on_uninstall']) ? '0' : '1',
        );
    }

    public function enqueue_assets($hook)
    {
        if (false === strpos($hook, 'scxct-')) {
            return;
        }

        wp_enqueue_style('scxct-admin', SCXCT_PLUGIN_URL . 'assets/css/admin.css', array(), SCXCT_VERSION);
    }

    public function render_dashboard_page()
    {
        global $wpdb;

        $scxct_table_name = esc_sql(SCXCT_Helpers::clicks_table_name());
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is generated internally from the WordPress database prefix.
        $total_clicks = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$scxct_table_name}");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is generated internally from the WordPress database prefix.
        $phone_clicks = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$scxct_table_name} WHERE click_type = %s", 'phone'));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is generated internally from the WordPress database prefix.
        $email_clicks = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$scxct_table_name} WHERE click_type = %s", 'email'));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is generated internally from the WordPress database prefix.
        $cta_clicks   = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$scxct_table_name} WHERE click_type = %s", 'cta'));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is generated internally from the WordPress database prefix.
        $today_clicks = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$scxct_table_name} WHERE created_at >= %s", gmdate('Y-m-d 00:00:00')));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is generated internally from the WordPress database prefix.
        $clicks       = $wpdb->get_results("SELECT * FROM {$scxct_table_name} ORDER BY created_at DESC LIMIT 100");
        ?>
        <div class="wrap scxct-admin-wrap">
            <h1><?php esc_html_e('Scinorx Click Tracker', 'scinorx-click-tracker'); ?></h1>
            <p class="scxct-muted"><?php esc_html_e('Track phone, email, and call-to-action clicks from your WordPress website.', 'scinorx-click-tracker'); ?></p>

            <div class="scxct-stat-grid">
                <div class="scxct-stat"><span><?php echo esc_html($total_clicks); ?></span><?php esc_html_e('Total Clicks', 'scinorx-click-tracker'); ?></div>
                <div class="scxct-stat"><span><?php echo esc_html($today_clicks); ?></span><?php esc_html_e('Today', 'scinorx-click-tracker'); ?></div>
                <div class="scxct-stat"><span><?php echo esc_html($phone_clicks); ?></span><?php esc_html_e('Phone Clicks', 'scinorx-click-tracker'); ?></div>
                <div class="scxct-stat"><span><?php echo esc_html($email_clicks); ?></span><?php esc_html_e('Email Clicks', 'scinorx-click-tracker'); ?></div>
                <div class="scxct-stat"><span><?php echo esc_html($cta_clicks); ?></span><?php esc_html_e('CTA Clicks', 'scinorx-click-tracker'); ?></div>
            </div>

            <div class="scxct-panel">
                <h2><?php esc_html_e('Automatic tracking', 'scinorx-click-tracker'); ?></h2>
                <p><?php esc_html_e('Click Tracker automatically reads link text, title, or aria-label values and creates a tracking tag for each click.', 'scinorx-click-tracker'); ?></p>
                <p><?php esc_html_e('Example: a button labeled “Call Now” is stored with a tag like phone-call-now.', 'scinorx-click-tracker'); ?></p>
            </div>

            <p>
                <a class="button button-secondary" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=scxct_export_clicks'), 'scxct_export_clicks')); ?>"><?php esc_html_e('Export CSV', 'scinorx-click-tracker'); ?></a>
            </p>

            <table class="widefat striped scxct-clicks-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Type', 'scinorx-click-tracker'); ?></th>
                        <th><?php esc_html_e('Tag', 'scinorx-click-tracker'); ?></th>
                        <th><?php esc_html_e('Label', 'scinorx-click-tracker'); ?></th>
                        <th><?php esc_html_e('Target', 'scinorx-click-tracker'); ?></th>
                        <th><?php esc_html_e('Source Page', 'scinorx-click-tracker'); ?></th>
                        <th><?php esc_html_e('Date', 'scinorx-click-tracker'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($clicks)) : ?>
                        <tr><td colspan="6"><?php esc_html_e('No clicks tracked yet.', 'scinorx-click-tracker'); ?></td></tr>
                    <?php else : ?>
                        <?php foreach ($clicks as $click) : ?>
                            <tr>
                                <td><?php echo esc_html(ucfirst($click->click_type)); ?></td>
                                <td><code><?php echo esc_html($click->tracking_tag); ?></code></td>
                                <td><?php echo esc_html($click->label); ?></td>
                                <td><a href="<?php echo esc_url($click->target_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html(wp_trim_words($click->target_url, 8, '...')); ?></a></td>
                                <td>
                                    <?php if (!empty($click->source_url)) : ?>
                                        <a href="<?php echo esc_url($click->source_url); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('View page', 'scinorx-click-tracker'); ?></a>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html(mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $click->created_at)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public function render_settings_page()
    {
        $settings = SCXCT_Helpers::get_settings();
        ?>
        <div class="wrap scxct-admin-wrap">
            <h1><?php esc_html_e('Click Tracker Settings', 'scinorx-click-tracker'); ?></h1>
            <form method="post" action="options.php" class="scxct-settings-form">
                <?php settings_fields('scxct_settings_group'); ?>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><?php esc_html_e('Automatic tracking', 'scinorx-click-tracker'); ?></th>
                        <td>
                            <label><input type="checkbox" name="scxct_settings[track_all_links]" value="1" <?php checked($settings['track_all_links'] ?? '1', '1'); ?>> <?php esc_html_e('Track all website links automatically', 'scinorx-click-tracker'); ?></label>
                            <p class="description"><?php esc_html_e('Recommended. The plugin reads each link title, aria-label, or visible text and creates a tracking tag automatically.', 'scinorx-click-tracker'); ?></p>
                            <label><input type="checkbox" name="scxct_settings[track_tel]" value="1" <?php checked($settings['track_tel'] ?? '1', '1'); ?>> <?php esc_html_e('Track phone links automatically', 'scinorx-click-tracker'); ?></label><br>
                            <label><input type="checkbox" name="scxct_settings[track_mailto]" value="1" <?php checked($settings['track_mailto'] ?? '1', '1'); ?>> <?php esc_html_e('Track email links automatically', 'scinorx-click-tracker'); ?></label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="scxct_track_class"><?php esc_html_e('Tracking CSS class', 'scinorx-click-tracker'); ?></label></th>
                        <td>
                            <input id="scxct_track_class" class="regular-text" type="text" name="scxct_settings[track_class]" value="<?php echo esc_attr($settings['track_class'] ?? 'scxct-track-click'); ?>">
                            <p class="description"><?php esc_html_e('Optional. Use this class for links you specifically want to track when site-wide tracking is turned off.', 'scinorx-click-tracker'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Privacy note', 'scinorx-click-tracker'); ?></th>
                        <td><p class="description"><?php esc_html_e('This plugin stores click event details in your WordPress database. It does not store visitor IP addresses or send click data to Scinorx.', 'scinorx-click-tracker'); ?></p></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Uninstall behavior', 'scinorx-click-tracker'); ?></th>
                        <td>
                            <label><input type="checkbox" name="scxct_settings[delete_on_uninstall]" value="1" <?php checked($settings['delete_on_uninstall'] ?? '0', '1'); ?>> <?php esc_html_e('Delete plugin settings and tracked clicks when the plugin is uninstalled', 'scinorx-click-tracker'); ?></label>
                        </td>
                    </tr>
                </table>

                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }

    public function export_clicks_csv()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to export clicks.', 'scinorx-click-tracker'));
        }

        check_admin_referer('scxct_export_clicks');

        global $wpdb;
        $scxct_table_name = esc_sql(SCXCT_Helpers::clicks_table_name());
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is generated internally from the WordPress database prefix.
        $clicks = $wpdb->get_results("SELECT * FROM {$scxct_table_name} ORDER BY created_at DESC", ARRAY_A);

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=scinorx-clicks-' . gmdate('Y-m-d') . '.csv');

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- CSV is streamed directly to the browser download response.
        $output = fopen('php://output', 'w');
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv -- CSV is streamed directly to the browser download response.
        fputcsv($output, array('ID', 'Type', 'Tracking Tag', 'Label', 'Target URL', 'Source URL', 'Created At'));

        foreach ($clicks as $click) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv -- CSV is streamed directly to the browser download response.
            fputcsv(
                $output,
                array(
                    $click['id'],
                    $click['click_type'],
                    $click['tracking_tag'],
                    $click['label'],
                    $click['target_url'],
                    $click['source_url'],
                    $click['created_at'],
                )
            );
        }

        exit;
    }
}

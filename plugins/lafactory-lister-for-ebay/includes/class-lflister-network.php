<?php
/**
 * Multisite Network Admin page.
 *
 * No-op on single-site installs. On multisite, registers a network-admin
 * menu that lists all subsites with the plugin install status and
 * per-site activation toggle. Action handlers use cap manage_network_plugins.
 */

defined('ABSPATH') || exit;

class LFLISTER_Network
{
    public static function init(): void
    {
        if (!is_multisite()) return;
        add_action('network_admin_menu', [__CLASS__, 'register_menu']);
        add_action('admin_init', [__CLASS__, 'maybe_handle_action']);
    }

    public static function register_menu(): void
    {
        add_menu_page(
            __('LaFactory Lister Network', 'lafactory-lister-for-ebay'),
            __('LaFactory Lister', 'lafactory-lister-for-ebay'),
            'manage_network_plugins',
            'lflister-network',
            [__CLASS__, 'render_page'],
            'dashicons-cart',
            81
        );
    }

    public static function maybe_handle_action(): void
    {
        if (!is_network_admin()) return;
        if (empty($_GET['lflister_action']) || empty($_GET['site_id'])) return;
        if (!current_user_can('manage_network_plugins')) return;
        check_admin_referer('lflister_network_' . (int)$_GET['site_id'], '_wpnonce');

        $site_id = (int)$_GET['site_id'];
        $action  = sanitize_key(wp_unslash($_GET['lflister_action']));
        // LFLISTER_BASENAME, not a literal: the main file is named after the plugin slug, so a hard-coded file name can point to a file that does not exist.
        $base    = LFLISTER_BASENAME;

        switch_to_blog($site_id);
        $active = is_plugin_active($base);
        if ($action === 'activate' && !$active) {
            // Not silent: the activation hooks run, as on the Plugins screen.
            // Silent, LFLISTER_DB::activate() never applied the fresh-install
            // defaults (sync interval, production mode) and the install was
            // then stamped complete, so no later activation could.
            activate_plugin($base, '', false, false);
        } elseif ($action === 'deactivate' && $active) {
            deactivate_plugins([$base], false, false);
        }
        restore_current_blog();

        // The confirmation is parked for this user and shown once, on the next view.
        set_transient('lflister_network_done_' . get_current_user_id(), 1, MINUTE_IN_SECONDS);
        wp_safe_redirect(add_query_arg(['page' => 'lflister-network'], network_admin_url('admin.php')));
        exit;
    }

    public static function render_page(): void
    {
        if (!current_user_can('manage_network_plugins')) {
            wp_die(esc_html__('Insufficient permissions.', 'lafactory-lister-for-ebay'));
        }
        if (!function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        // LFLISTER_BASENAME, not a literal: the main file is named after the plugin slug, so a hard-coded file name can point to a file that does not exist.
        $base  = LFLISTER_BASENAME;
        $sites = function_exists('get_sites') ? get_sites(['number' => 200]) : [];
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('LaFactory Lister - Network status', 'lafactory-lister-for-ebay'); ?></h1>
            <p class="description">
                <?php esc_html_e('Activate or deactivate the LaFactory Lister plugin per subsite. Network activation is also available from the regular Plugins screen.', 'lafactory-lister-for-ebay'); ?>
            </p>
            <?php if (get_transient('lflister_network_done_' . get_current_user_id())) : delete_transient('lflister_network_done_' . get_current_user_id()); ?>
                <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Network action completed.', 'lafactory-lister-for-ebay'); ?></p></div>
            <?php endif; ?>
            <table class="wp-list-table widefat fixed striped">
                <thead><tr>
                    <th><?php esc_html_e('Site', 'lafactory-lister-for-ebay'); ?></th>
                    <th><?php esc_html_e('URL', 'lafactory-lister-for-ebay'); ?></th>
                    <th><?php esc_html_e('Plugin status', 'lafactory-lister-for-ebay'); ?></th>
                    <th><?php esc_html_e('Actions', 'lafactory-lister-for-ebay'); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($sites as $s) :
                    $sid = (int)$s->blog_id;
                    switch_to_blog($sid);
                    $active = is_plugin_active($base);
                    $name   = get_bloginfo('name');
                    $url    = get_home_url();
                    restore_current_blog();
                    $nonce_action = 'lflister_network_' . $sid;
                    $activate_url   = wp_nonce_url(add_query_arg(['page' => 'lflister-network', 'site_id' => $sid, 'lflister_action' => 'activate'], network_admin_url('admin.php')), $nonce_action);
                    $deactivate_url = wp_nonce_url(add_query_arg(['page' => 'lflister-network', 'site_id' => $sid, 'lflister_action' => 'deactivate'], network_admin_url('admin.php')), $nonce_action);
                ?>
                    <tr>
                        <td><strong><?php echo esc_html($name); ?></strong> <small style="color:#888;">#<?php echo (int)$sid; ?></small></td>
                        <td><a href="<?php echo esc_url($url); ?>" target="_blank"><?php echo esc_html($url); ?></a></td>
                        <td>
                            <?php if ($active): ?>
                                <span style="color:#0a8a3a;font-weight:600;">&#9679; <?php esc_html_e('Active', 'lafactory-lister-for-ebay'); ?></span>
                            <?php else: ?>
                                <span style="color:#888;">&#9675; <?php esc_html_e('Inactive', 'lafactory-lister-for-ebay'); ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($active): ?>
                                <a class="button" href="<?php echo esc_url($deactivate_url); ?>"><?php esc_html_e('Deactivate', 'lafactory-lister-for-ebay'); ?></a>
                            <?php else: ?>
                                <a class="button button-primary" href="<?php echo esc_url($activate_url); ?>"><?php esc_html_e('Activate', 'lafactory-lister-for-ebay'); ?></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
}

<?php
if (!defined('ABSPATH')) {
    exit;
}

$__hook_id = $plugin_slug . '_page_' . $submenu_key;

if (empty($GLOBALS[$plugin_slug . '_hook_registered'][$__hook_id])) {
    $GLOBALS[$plugin_slug . '_hook_registered'][$__hook_id] = true;

    add_action($__hook_id, function() use ($plugin_slug) {

        $option_key        = $plugin_slug . '_menu_type';
        $live_option_key   = $plugin_slug . '_live_mode';

        $menu_positions = [
            'main'    => __( 'Own main menu (default)', 'smartparallax' ),
            'options' => __( 'Under "Settings"', 'smartparallax' ),
            'tools'   => __( 'Under "Tools"', 'smartparallax' ),
        ];

        $current      = get_option($option_key, 'main');
        $live_enabled = (bool) get_option($live_option_key, false);

        $saved = false;
        $old   = $current;
        $new   = $current;

        if (
            isset($_POST['sp_menu_type']) &&
            check_admin_referer('sp_save_menu_type', 'sp_nonce')
        ) {
            $new_value = sanitize_key($_POST['sp_menu_type']);
            if (isset($menu_positions[$new_value])) {
                update_option($option_key, $new_value);
                $new = $new_value;
            }

            $new_live = isset($_POST['sp_live_mode']) && $_POST['sp_live_mode'] === '1';
            update_option($live_option_key, $new_live);
            $live_enabled = $new_live;

            $saved = true;
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Plugin – Settings', 'smartparallax' ); ?></h1>

            <?php if ($saved && $old === $new): ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php esc_html_e( 'Settings saved.', 'smartparallax' ); ?></p>
                </div>
            <?php endif; ?>

            <form method="post">
                <?php wp_nonce_field('sp_save_menu_type', 'sp_nonce'); ?>

                <table class="form-table" style="max-width:600px;">
                    <tr>
                        <th scope="row">
                            <label for="sp_menu_type">
                                <?php esc_html_e( 'Menu position', 'smartparallax' ); ?>
                            </label>
                        </th>
                        <td>
                            <select name="sp_menu_type" id="sp_menu_type">
                                <?php foreach ($menu_positions as $key => $label): ?>
                                    <option value="<?php echo esc_attr($key); ?>" <?php selected($current, $key); ?>>
                                        <?php echo esc_html($label); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description">
                                <?php esc_html_e( 'Choose where the plugin should appear in the admin menu.', 'smartparallax' ); ?>
                            </p>
                        </td>
                    </tr>
                </table>

                <hr style="margin:30px 0;">

                <table class="form-table" style="max-width:600px;">
                    <tr>
                        <th scope="row">
                            <label for="sp_live_mode"><?php esc_html_e( 'Live Mode', 'smartparallax' ); ?></label>
                        </th>
                        <td>
                            <label>
                                <input type="checkbox" name="sp_live_mode" id="sp_live_mode" value="1" <?php checked($live_enabled, true); ?>>
                                <?php esc_html_e( 'Enable (allows logged-in editors to assign parallax classes directly in the frontend)', 'smartparallax' ); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e( 'Click any element on your site, enter classes line by line, and see the parallax effect immediately. Save when satisfied – works with any theme or page builder.', 'smartparallax' ); ?>
                            </p>
                        </td>
                    </tr>
                </table>

                <?php submit_button( esc_html__( 'Save settings', 'smartparallax' ) ); ?>
            </form>

            <hr style="margin:30px 0;">

            <p>
                <?php esc_html_e( 'After changing the menu position the admin menu will be rebuilt.', 'smartparallax' ); ?>
            </p>
        </div>
        <?php

        if ($saved && $old !== $new) {

            if ($new === 'main') {
                $target = admin_url('admin.php?page=' . $plugin_slug . '_settings');
            } elseif ($new === 'options') {
                $target = admin_url('options-general.php?page=' . $plugin_slug . '_page&tab=settings');
            } else {
                $target = admin_url('tools.php?page=' . $plugin_slug . '_page&tab=settings');
            }

            $handle = $plugin_slug . '-menu-relocate';
            wp_register_script($handle, false, [], false, true);
            wp_add_inline_script(
                $handle,
                "setTimeout(function(){ window.location.href = " . wp_json_encode($target) . "; }, 300);"
            );
            wp_enqueue_script($handle);
        }
    });
}

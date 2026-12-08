<?php

if (!defined('ABSPATH')) {
    exit;
}

define('CLATREE_ADMIN_PAGE', 'clatree-connector');

function clatree_account_url($action = '') {
    $args = ['site' => home_url()];

    if ($action !== '') {
        $args['action'] = $action;
    }

    return add_query_arg($args, clatree_dashboard_base_url() . '/connect');
}

add_filter('plugin_action_links_' . plugin_basename(CLATREE_PLUGIN_FILE), 'clatree_plugin_action_links');
function clatree_plugin_action_links($links) {
    $ours = [
        '<a href="' . esc_url(admin_url('admin.php?page=' . CLATREE_ADMIN_PAGE)) . '">'
            . esc_html__('Settings', 'clatree-connector') . '</a>',
        '<a href="' . esc_url(clatree_account_url()) . '" target="_blank" rel="noopener noreferrer">'
            . esc_html__('My account', 'clatree-connector') . '</a>',
    ];

    return array_merge($ours, $links);
}

function clatree_screen_arg($name) {
    return isset($_GET[$name]) ? sanitize_text_field(wp_unslash($_GET[$name])) : '';
}

function clatree_store_admin_notice($type, $message) {
    set_transient('clatree_notice_' . get_current_user_id(), [
        'type'    => $type,
        'message' => $message,
    ], MINUTE_IN_SECONDS);
}

function clatree_take_admin_notice() {
    $key = 'clatree_notice_' . get_current_user_id();
    $notice = get_transient($key);

    if (!is_array($notice) || !isset($notice['type'], $notice['message'])) {
        return null;
    }

    delete_transient($key);

    return $notice;
}

function clatree_settings_url($tab = '') {
    $url = admin_url('admin.php?page=' . CLATREE_ADMIN_PAGE);

    return $tab === '' ? $url : add_query_arg('tab', $tab, $url);
}

add_action('admin_menu', 'clatree_register_admin_page');
function clatree_register_admin_page() {
    add_menu_page(
        __('Clatree', 'clatree-connector'),
        __('Clatree', 'clatree-connector'),
        'manage_options',
        CLATREE_ADMIN_PAGE,
        'clatree_render_settings_page',
        clatree_menu_icon(),
        58
    );
}

function clatree_menu_icon() {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M9.3 18.5v-5.2c-1-1.5-2.4-2.6-4.1-3.2.2-.5.3-1 .3-1.6 1.6.6 3 1.6 4 3V9.9C8.4 8.6 7.2 7.6 5.7 7c-1.6-.6-2.6-2-2.4-3.4 1.5-.3 3.2.5 4.3 1.9.6.8 1 1.7 1.2 2.6.3-1.4 1-2.7 2-3.7C12 3.2 13.7 2.6 15.2 3c.1 1.5-.9 2.9-2.5 3.5-1.2.5-2.2 1.2-3 2.2v1.9c1-1.4 2.4-2.5 4-3.1 0 .6.1 1.1.3 1.6-1.7.6-3.1 1.7-4.1 3.2v5.2H9.3z"/></svg>';

    return 'data:image/svg+xml;base64,' . base64_encode($svg);
}

add_action('admin_init', 'clatree_redirect_legacy_settings_url');
function clatree_redirect_legacy_settings_url() {
    if (clatree_screen_arg('page') !== CLATREE_ADMIN_PAGE) {
        return;
    }

    if (!isset($GLOBALS['pagenow']) || $GLOBALS['pagenow'] !== 'tools.php') {
        return;
    }

    wp_safe_redirect(admin_url('admin.php?page=' . CLATREE_ADMIN_PAGE));
    exit;
}

add_action('admin_init', 'clatree_refresh_connection_on_settings_page');
function clatree_refresh_connection_on_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }

    if (clatree_screen_arg('page') !== CLATREE_ADMIN_PAGE) {
        return;
    }

    if (clatree_is_connected()) {
        clatree_refresh_connection_status();
    }
}

add_action('admin_init', 'clatree_maybe_redirect_after_activation');
function clatree_maybe_redirect_after_activation() {
    if (!get_option(CLATREE_OPT_ACTIVATION_REDIRECT)) {
        return;
    }

    delete_option(CLATREE_OPT_ACTIVATION_REDIRECT);

    if (!current_user_can('manage_options')
        || (function_exists('wp_doing_ajax') && wp_doing_ajax())
        || is_network_admin()
        || clatree_screen_arg('activate-multi') !== '') {
        return;
    }

    wp_safe_redirect(admin_url('admin.php?page=' . CLATREE_ADMIN_PAGE));
    exit;
}

add_action('admin_enqueue_scripts', 'clatree_enqueue_admin_assets');
function clatree_enqueue_admin_assets($hook_suffix) {
    if ($hook_suffix !== 'toplevel_page_' . CLATREE_ADMIN_PAGE) {
        return;
    }

    $base = plugin_dir_url(CLATREE_PLUGIN_FILE);

    wp_enqueue_style(
        'clatree-admin',
        $base . 'assets/admin.css',
        [],
        CLATREE_CONNECTOR_VERSION
    );

    wp_enqueue_script(
        'clatree-admin',
        $base . 'assets/admin.js',
        [],
        CLATREE_CONNECTOR_VERSION,
        true
    );

    wp_localize_script('clatree-admin', 'clatreeAdmin', [
        'show'   => __('Show', 'clatree-connector'),
        'hide'   => __('Hide', 'clatree-connector'),
        'copied' => __('Copied', 'clatree-connector'),
    ]);
}

add_action('admin_post_clatree_save_license_key', 'clatree_handle_save_license_key');
function clatree_handle_save_license_key() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have permission to change this setting.', 'clatree-connector'));
    }

    check_admin_referer('clatree_save_license_key');

    $key = isset($_POST['license_key']) ? sanitize_text_field(wp_unslash($_POST['license_key'])) : '';
    $result = clatree_save_license_key($key);

    if (is_wp_error($result)) {
        clatree_store_admin_notice('error', $result->get_error_message());
    } else {
        clatree_store_admin_notice('success', __('Connected to Clatree.', 'clatree-connector'));
    }

    wp_safe_redirect(clatree_settings_url());
    exit;
}

add_action('admin_post_clatree_disconnect', 'clatree_handle_disconnect');
function clatree_handle_disconnect() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have permission to change this setting.', 'clatree-connector'));
    }

    check_admin_referer('clatree_disconnect');

    clatree_report_event('connector_disconnected', [], 'info');
    clatree_clear_local_license();

    clatree_store_admin_notice('success', __('Disconnected. Paste a License Key below to reconnect.', 'clatree-connector'));

    wp_safe_redirect(clatree_settings_url());
    exit;
}

add_action('admin_post_clatree_clear_logs', 'clatree_handle_clear_logs');
function clatree_handle_clear_logs() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have permission to change this setting.', 'clatree-connector'));
    }

    check_admin_referer('clatree_clear_logs');

    delete_option(CLATREE_OPT_EVENT_LOG);

    clatree_store_admin_notice('success', __('Activity cleared.', 'clatree-connector'));

    wp_safe_redirect(clatree_settings_url('logs'));
    exit;
}

function clatree_render_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $tab = clatree_screen_arg('tab') === 'logs' ? 'logs' : 'connection';
    ?>
    <div class="wrap clatree-wrap">
        <div class="clatree-header">
            <img class="clatree-logo"
                 src="<?php echo esc_url(plugin_dir_url(CLATREE_PLUGIN_FILE) . 'assets/clatree-logo.png'); ?>"
                 alt="<?php esc_attr_e('Clatree', 'clatree-connector'); ?>"
                 width="220" height="72">
            <p class="clatree-tagline">
                <?php esc_html_e('Know the moment your checkout breaks.', 'clatree-connector'); ?>
            </p>
        </div>

        <h1 class="screen-reader-text"><?php esc_html_e('Clatree Connector', 'clatree-connector'); ?></h1>

        <?php clatree_render_admin_notices(); ?>

        <nav class="clatree-tabs nav-tab-wrapper">
            <a href="<?php echo esc_url(clatree_settings_url()); ?>"
               class="nav-tab <?php echo $tab === 'connection' ? 'nav-tab-active' : ''; ?>">
                <?php esc_html_e('Connection', 'clatree-connector'); ?>
            </a>
            <a href="<?php echo esc_url(clatree_settings_url('logs')); ?>"
               class="nav-tab <?php echo $tab === 'logs' ? 'nav-tab-active' : ''; ?>">
                <?php esc_html_e('Activity', 'clatree-connector'); ?>
            </a>
        </nav>

        <div class="clatree-panel">
            <?php
            if ($tab === 'logs') {
                clatree_render_logs_tab();
            } else {
                clatree_render_connection_tab();
            }
            ?>
        </div>

        <p class="clatree-footer">
            <?php
            printf(
                /* translators: %s: a link to clatree.com */
                esc_html__('Thank you for using Clatree. %s', 'clatree-connector'),
                '<a href="https://clatree.com/" target="_blank" rel="noopener noreferrer">clatree.com</a>'
            );
            ?>
        </p>
    </div>
    <?php
}

function clatree_render_connection_tab() {
    $connected = clatree_is_connected();

    if (!$connected) {
        clatree_render_getting_started();
    } else {
        clatree_render_connected_summary();
    }

    clatree_render_license_form($connected);

    if ($connected) {
        clatree_render_monitoring_addresses();
    }

    clatree_render_privacy_note();
}

function clatree_render_admin_notices() {
    $flash = clatree_take_admin_notice();

    if ($flash !== null) {
        printf(
            '<div class="notice notice-%s"><p>%s</p></div>',
            $flash['type'] === 'error' ? 'error' : 'success',
            esc_html($flash['message'])
        );
    }

    $notice = get_option(CLATREE_OPT_CONNECTION_NOTICE, '');

    if ($notice === 'revoked') {
        echo '<div class="notice notice-warning"><p>'
            . esc_html__('The previous License Key is no longer active in Clatree and has been removed from this site. Add the domain in Clatree and paste its new key to reconnect.', 'clatree-connector')
            . '</p></div>';
    } elseif ($notice === 'site_mismatch') {
        echo '<div class="notice notice-warning"><p>'
            . esc_html__('The License Key this site is using is not valid for this store. Paste this store\'s own License Key below. You will find it in Clatree under My Websites, then your store, then Clatree Connector.', 'clatree-connector')
            . '</p></div>';
    }
}

function clatree_render_getting_started() {
    ?>
    <div class="clatree-start">
        <h2><?php esc_html_e('Connect this store', 'clatree-connector'); ?></h2>
        <p>
            <?php esc_html_e('Enter your License Key from Clatree below. You will find it in your account, under My Websites, then your store, then Clatree Connector. If you do not have an account yet, you can start for free at clatree.com.', 'clatree-connector'); ?>
        </p>

        <p class="clatree-actions">
            <a class="button button-primary button-hero"
               href="<?php echo esc_url(clatree_account_url('register')); ?>"
               target="_blank" rel="noopener noreferrer">
                <?php esc_html_e('Create an account', 'clatree-connector'); ?>
            </a>
            <a class="button button-hero"
               href="<?php echo esc_url(clatree_account_url()); ?>"
               target="_blank" rel="noopener noreferrer">
                <?php esc_html_e('I already have an account', 'clatree-connector'); ?>
            </a>
        </p>
    </div>
    <?php
}

function clatree_render_connected_summary() {
    $log = get_option(CLATREE_OPT_EVENT_LOG, []);
    $last = isset($log[0]) ? $log[0] : null;
    ?>
    <div class="clatree-status">
        <h2><?php esc_html_e('Connection', 'clatree-connector'); ?></h2>
        <p class="clatree-state clatree-state-on">
            <span class="clatree-dot" aria-hidden="true"></span>
            <?php esc_html_e('Connected', 'clatree-connector'); ?>
        </p>
        <?php if ($last !== null && isset($last['type'], $last['timestamp'])) : ?>
            <p class="description">
                <?php
                printf(
                    /* translators: 1: name of the event, 2: date and time it was sent */
                    esc_html__('Last activity sent to Clatree: %1$s at %2$s.', 'clatree-connector'),
                    esc_html($last['type']),
                    esc_html($last['timestamp'])
                );
                ?>
            </p>
        <?php endif; ?>
        <p>
            <a href="<?php echo esc_url(clatree_account_url()); ?>" target="_blank" rel="noopener noreferrer">
                <?php esc_html_e('Open this store in Clatree', 'clatree-connector'); ?>
            </a>
        </p>
    </div>
    <?php
}

function clatree_render_license_form($connected) {
    ?>
    <div class="clatree-license">
        <h2><?php esc_html_e('License Key', 'clatree-connector'); ?></h2>
        <?php if ($connected) : ?>
            <p class="description">
                <?php esc_html_e('Copy this from your store\'s page in Clatree, paste it here, and save.', 'clatree-connector'); ?>
            </p>
        <?php endif; ?>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php wp_nonce_field('clatree_save_license_key'); ?>
            <input type="hidden" name="action" value="clatree_save_license_key">

            <label class="screen-reader-text" for="clatree_license_key">
                <?php esc_html_e('License Key', 'clatree-connector'); ?>
            </label>

            <div class="clatree-key-row">
                <input type="password" id="clatree_license_key" name="license_key" class="regular-text"
                       value="<?php echo esc_attr(clatree_get_license_key()); ?>"
                       placeholder="<?php esc_attr_e('Paste your License Key', 'clatree-connector'); ?>"
                       autocomplete="off" spellcheck="false">
                <button type="button" class="button" id="clatree-toggle-key"
                        aria-controls="clatree_license_key" aria-pressed="false">
                    <?php esc_html_e('Show', 'clatree-connector'); ?>
                </button>
            </div>

            <?php submit_button($connected
                ? __('Update License Key', 'clatree-connector')
                : __('Connect', 'clatree-connector')); ?>
        </form>

        <?php if ($connected) : ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                  class="clatree-disconnect"
                  onsubmit="return confirm('<?php echo esc_js(__('Disconnect from Clatree? Monitoring stops immediately and only resumes once a License Key is pasted in again.', 'clatree-connector')); ?>');">
                <?php wp_nonce_field('clatree_disconnect'); ?>
                <input type="hidden" name="action" value="clatree_disconnect">
                <?php submit_button(__('Disconnect', 'clatree-connector'), 'delete', 'submit', false); ?>
            </form>
        <?php endif; ?>
    </div>
    <?php
}

function clatree_render_monitoring_addresses() {
    $addresses = get_option(CLATREE_OPT_MONITORING_IPS, []);
    ?>
    <div class="clatree-addresses">
        <h2><?php esc_html_e('Firewall and security plugins', 'clatree-connector'); ?></h2>
        <p class="description">
            <?php esc_html_e('Add these addresses to the allowed list in your security plugin, in your firewall (WAF), and in any external service such as Cloudflare.', 'clatree-connector'); ?>
        </p>
        <?php if (is_array($addresses) && $addresses !== []) : ?>
            <p class="clatree-ips">
                <?php foreach ($addresses as $address) : ?>
                    <code><?php echo esc_html($address); ?></code>
                <?php endforeach; ?>
            </p>
        <?php else : ?>
            <p class="description">
                <?php esc_html_e('Clatree will list them here after the next check-in, within the hour.', 'clatree-connector'); ?>
            </p>
        <?php endif; ?>
    </div>
    <?php
}

function clatree_render_privacy_note() {
    ?>
    <div class="clatree-privacy">
        <p class="description">
            <a href="https://clatree.com/legal/privacy/" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Privacy policy', 'clatree-connector'); ?></a>
            &middot;
            <a href="https://clatree.com/legal/terms/" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Terms of service', 'clatree-connector'); ?></a>
        </p>
    </div>
    <?php
}

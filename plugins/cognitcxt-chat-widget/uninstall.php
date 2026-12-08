<?php
// Only run when WordPress itself triggers uninstall
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// get_sites() and switch_to_blog() exist only on multisite; single site cleans the current blog.
// shortcut: all sites are loaded at once; page them if a network grows to thousands of sites.
$cognitcxt_multisite = is_multisite();
$cognitcxt_sites = $cognitcxt_multisite
    ? get_sites(array('fields' => 'ids', 'number' => 0))
    : array(get_current_blog_id());

foreach ($cognitcxt_sites as $cognitcxt_site_id) {
    if ($cognitcxt_multisite) {
        switch_to_blog($cognitcxt_site_id);
    }

    // Remove all plugin options
    $cognitcxt_options = array(
        'cognitcxt_license_key',
        'cognitcxt_license_status',
        'cognitcxt_license_merchant',
        'cognitcxt_license_validated_at',
        'cognitcxt_merchant_id',
        'cognitcxt_api_key',
        'cognitcxt_api_secret',
        'cognitcxt_api_url',
        'cognitcxt_chat_url',
        'cognitcxt_show_on_all_pages',
        'cognitcxt_selected_pages',
        'cognitcxt_return_policy_page',
        'cognitcxt_demo_mode',
        'cognitcxt_demo_user_id',
        'cognitcxt_activated_licenses',
        'cognitcxt_wp_app_user',
    );

    foreach ($cognitcxt_options as $cognitcxt_option) {
        delete_option($cognitcxt_option);
    }

    // Revoke the WordPress Application Password created by the plugin
    if (class_exists('WP_Application_Passwords')) {
        $cognitcxt_users = get_users(array('fields' => 'ID'));
        foreach ($cognitcxt_users as $cognitcxt_user_id) {
            $cognitcxt_passwords = WP_Application_Passwords::get_user_application_passwords($cognitcxt_user_id);
            foreach ($cognitcxt_passwords as $cognitcxt_app_pass) {
                if ($cognitcxt_app_pass['name'] === 'Cognitcxt AI') {
                    WP_Application_Passwords::delete_application_password($cognitcxt_user_id, $cognitcxt_app_pass['uuid']);
                }
            }
            delete_option('cognitcxt_app_password_' . $cognitcxt_user_id);
        }
    }

    if ($cognitcxt_multisite) {
        restore_current_blog();
    }
}

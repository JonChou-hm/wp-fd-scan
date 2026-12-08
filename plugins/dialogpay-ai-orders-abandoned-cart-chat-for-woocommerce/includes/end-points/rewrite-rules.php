<?php 
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Schedule a one-time rewrite rules flush after plugin activation.
 * We set a transient flag here; the actual flush happens on the next 'init'
 * so that the rewrite rules registered by Dialogpay_API are already in place.
 */
function dialogpay_schedule_rewrite_flush() {
    set_transient('dialogpay_flush_rewrite_rules', true, 60);
}

// Hook to the main plugin file constant
if (defined('DIALOGPAY_PLUGIN_FILE')) {
    register_activation_hook(
        DIALOGPAY_PLUGIN_FILE,
        'dialogpay_schedule_rewrite_flush'
    );
}

/**
 * Flush rewrite rules once on the next init after activation.
 */
function dialogpay_maybe_flush_rewrite_rules() {
    if (get_transient('dialogpay_flush_rewrite_rules')) {
        flush_rewrite_rules();
        delete_transient('dialogpay_flush_rewrite_rules');
    }
}
add_action('init', 'dialogpay_maybe_flush_rewrite_rules', 99);

<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
function digages_dp_notice_enqueue_admin_scripts($hook) {
    // if ($hook !== 'index.php') {
    //     return;
    // }

    wp_enqueue_style('digages-notice-css_dp', plugin_dir_url(__FILE__) . 'css/notice.css', array(), time(), 'all');
    wp_enqueue_script('digages-admin-script_dp', plugin_dir_url(__FILE__) . 'js/digages-admin.js', ['jquery'], time(), true);
    wp_localize_script('digages-admin-script_dp', 'digagesAdmin', [
        'ajaxurl'  => admin_url('admin-ajax.php'),
        'security' => wp_create_nonce('digages-dismiss-notice')
    ]);
}
add_action('admin_enqueue_scripts', 'digages_dp_notice_enqueue_admin_scripts');
?>
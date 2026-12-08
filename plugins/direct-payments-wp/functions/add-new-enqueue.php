<?php
add_action('admin_enqueue_scripts', 'digages_customforms_enqueue_admin_styles');
function digages_customforms_enqueue_admin_styles() {
    // Only load on our custom admin page
    if (isset($_GET['page']) && $_GET['page'] === 'digages-custom-forms') {
        wp_enqueue_style(
            'digages-customforms-admin-style',
            plugin_dir_url(__FILE__) . '../assets/css/add-new-admin-style.css',
            [],
            time()
        );
    }
}

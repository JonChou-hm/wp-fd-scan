<?php
if (!defined('ABSPATH')) {
    exit;
}

class PROJMAFO_Main_Plugin
{


    public function __construct()
    {
        $this->loadDependencies();

        add_action('admin_enqueue_scripts', [$this, 'projmafo_admin_scripts']);
    }

    public function loadDependencies()
    {
        require_once PROJMAFO_PLUGIN_DIR . 'inc/admin-menu.php';
        require_once PROJMAFO_PLUGIN_DIR . 'inc/ajax-handler.php';
        require_once PROJMAFO_PLUGIN_DIR . 'inc/repo-to-cpt.php';
        require_once PROJMAFO_PLUGIN_DIR . 'inc/repo-data.php';
        require_once PROJMAFO_PLUGIN_DIR . 'inc/content-filter.php';
        require_once PROJMAFO_PLUGIN_DIR . 'inc/cpt-template-handler.php';
    }

    public function projmafo_admin_scripts()
    {
        wp_enqueue_script('projmafo-admin-ajax-script', PROJMAFO_PLUGIN_URL . 'admin/js/admin.js', ['jquery'], PROJMAFO_PLUGIN_VERSION, true);
        wp_localize_script('projmafo-admin-ajax-script', 'projmafo_fetch_repo', [
            'admin_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('projmafo_nonce')
        ]);
    }
}
new PROJMAFO_Main_Plugin();

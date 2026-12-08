<?php
declare(strict_types=1);

namespace SlopeWidgets\Admin;

if (!defined('ABSPATH')) {
    exit;
}

class WelcomePage
{
    public function __construct() {
        add_action('admin_menu', [$this, 'addWelcomePage']);
    }

    /**
     * Register the welcome page in the admin menu
     */
    public function addWelcomePage()
    {
        add_submenu_page(
            'admin.php',
            'Slope Welcome',
            'Slope Welcome',
            'read',
            'slope_welcome',
            [$this, 'render_welcome_page']
        );
    }

    public function render_welcome_page()
    {
        slope_include_file(SLOPE_WIDGETS_PATH . 'includes/pages/welcome/index.php');
    }
}

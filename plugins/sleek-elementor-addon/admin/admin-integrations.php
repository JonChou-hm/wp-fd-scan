<?php

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

function sleek_ea_integrations_settings_page() {
    ?>
    <div>
        <?php sleek_ea_settings_header(); ?> <!-- Add the header -->
        <h1 class="sleek-admin-wrapper-font"><?php esc_html_e('Integrations', 'sleek-elementor-addon'); ?></h1>
        <?php sleek_ea_admin_tabs('sleek-ea-integrations'); ?>
        <p class="sleek-admin-wrapper-font">Coming Soon...</p>
    </div>
    <?php
}

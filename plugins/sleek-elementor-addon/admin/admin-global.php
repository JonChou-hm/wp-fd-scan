<?php

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

function sleek_ea_global_settings_page() {
    ?>
    <div>
        <?php sleek_ea_settings_header(); ?> <!-- Add the header -->
        <h1 class="sleek-admin-wrapper-font"><?php esc_html_e('Global Features', 'sleek-elementor-addon'); ?></h1>
        <?php sleek_ea_admin_tabs('sleek-ea-global'); ?>
        <p class="sleek-admin-wrapper-font">Coming Soon...</p>
    </div>
    <?php
}

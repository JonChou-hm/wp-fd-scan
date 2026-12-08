<?php

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

function sleek_ea_general_settings_page() {
    ?>
    <div>
        <?php sleek_ea_settings_header(); ?>
        <h1 class="sleek-admin-wrapper-font"><?php esc_html_e('General Settings', 'sleek-elementor-addon'); ?></h1>
        <?php sleek_ea_admin_tabs('sleek-ea-settings'); ?>
    </div>

        <div id="sleek-tab-content">
            <div id="tab-general" class="sleek-tab-content active">
                <!-- Social Media Cards -->
                <div class="sleek-cards">
                    <div class="sleek-card sleek-admin-wrapper-font">
                        <span class="sleek-icon fb-icon"></span>
                        <h3>Join Our Facebook Group</h3>
                        <p>Be a part of our community on Facebook.</p>
                        <a href="#" class="sleek-button">Join Group</a>
                    </div>
                    <div class="sleek-card sleek-admin-wrapper-font">
                        <span class="sleek-icon yt-icon"></span>
                        <h3>Subscribe to Our YouTube Channel</h3>
                        <p>Watch video tutorials regularly.</p>
                        <a href="#" class="sleek-button">Subscribe</a>
                    </div>
                    <div class="sleek-card sleek-admin-wrapper-font">
                        <span class="sleek-icon email-icon"></span>
                        <h3>Subscribe to Our Newsletter</h3>
                        <p>Stay updated with new features.</p>
                        <input type="email" placeholder="Enter your email">
                        <a href="#" class="sleek-button">Submit</a>
                    </div>
                </div>
            </div>
        </div>
    <?php
}

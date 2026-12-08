<?php
if (! defined('ABSPATH')) exit; // Exit if accessed directly

?>
<div class="wrap">
    <h1><?php esc_html_e("User Profile Shortcode Display", "user-profile-shortcode-display"); ?></h1>
    <div class="notice userprsh--notice">
        <div>
            <h3><?php esc_html_e("User Profile Shortcode Display", "user-profile-shortcode-display"); ?></h3>
            <p>Here's a link to the demo and documentation for the plugin. This will help you learn more about its features and how to use it.</p>
            <div class="e-notice__actions">
                <a href="https://wp-plugins.galaxyweblinks.com/wp-plugins/user-profile-shortcode-display/demo" class="e-button--cta" target="_blank"><span>Demo</span></a>
                <a href="https://wp-plugins.galaxyweblinks.com/wp-plugins/user-profile-shortcode-display/doc" class="e-button--cta cta-secondary" target="_blank"><span>Documentation</span></a>
            </div>
            <p class="e-note">For any feedback or queries regarding this plugin, please contact our <a href="https://wp-plugins.galaxyweblinks.com/contact/" target="_blank">Support team</a>.</p>
        </div>
    </div>
    <h3>Features</h3>
    <ol>
        <li>This plugin is used to show the user info of the current user and another using shortcodes.</li>
        <li>You can customize the default template using your plugin by adding shortcodes.</li>
    </ol>
    <h3>Example</h3>
    <ol>
        <li>Display the current logged-in user info in the page by using below shortcodes.</li>
        <li>If you want to get another user info then simply add the parameter "id". Example - [shortcode_name id="1"]</li>
    </ol>

    <h3>Here is the shortcodes to get user info</h3>
    <ol>
        <li>[userprsh_id]</li>
        <li>[userprsh_login]</li>
        <li>[userprsh_email]</li>
        <li>[userprsh_firstname]</li>
        <li>[userprsh_lastname]</li>
        <li>[userprsh_nicename]</li>
        <li>[userprsh_display]</li>
        <li>[userprsh_display_name]</li>
        <li>[userprsh_registered]</li>
        <li>[userprsh_avatar]</li>
        <li>[userprsh_avatar_url]</li>
        <li>[userprsh_url]</li>
        <li>[userprsh_website]</li>
        <li>[userprsh_description]</li>
        <li>[userprsh_bio]</li>
        <li>[userprsh_meta key="your_meta_key"]</li>
        <li>[userprsh_meta id="1" key="your_meta_key"]</li>
    </ol>
</div>
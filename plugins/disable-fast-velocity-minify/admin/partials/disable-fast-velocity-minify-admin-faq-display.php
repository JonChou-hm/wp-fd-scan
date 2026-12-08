<?php

/**
 * Provide a admin area view for the plugin
 *
 * This file is used to markup the admin-facing aspects of the plugin.
 *
 * @link       https://www.linkedin.com/in/devendrasinghbhandari/
 * @since      1.0.0
 *
 * @package    Disable_Fast_Velocity_Minify
 * @subpackage Disable_Fast_Velocity_Minify/admin/partials
 */
?>

<!-- This file should primarily consist of HTML with a little bit of PHP. -->

<div class="wrap dfvm">
    <h1 class="dfvm-admin-page-title">Disable Fast Velocity Minify</h1>
    <div class="nav-tab-wrapper">
        <?php
        foreach ( $tabs as $tab_slug => $tab_title ) {
            $class = ( $tab_slug == $current_tab ) ? ' nav-tab-active' : '';
            $url = admin_url( 'options-general.php?page=dfvm&tab=' . $tab_slug );
            echo "<a class='nav-tab" . $class . "' href='" . $url . "'>" . $tab_title . "</a>";
        }
        ?>
    </div>
    <div id="poststuff">
        <div class="postbox">
            <div class="inside">
                <h2 class="dfvm-faq-heading">Post Type Settings</h2>
                <p>This setting allows you to exclude any post type from FVM processing so it will not compress/merge js and css etc.</p>
                <h2 class="dfvm-faq-heading">Single Post Settings</h2>
                <p>This setting allows you to exclude any single post/page from FVM processing so it will not compress/merge js and css etc.</p>
                <h2 class="dfvm-faq-heading">Taxonomy Settings</h2>
                <p>This setting allows you to exclude any archive from FVM processing so it will not compress/merge js and css etc.</p>
            </div>
        </div>
    </div>
</div>
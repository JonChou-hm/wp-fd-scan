<?php

function disable_theme_pages() {
    global $submenu, $pagenow, $user_ID;

    if (!is_main_site()) {
        check_admin_referer(-1);
        
        // Redirect if user is trying to access theme-related pages
        if ($pagenow == 'themes.php' || $pagenow == 'customize.php' || (isset($_GET['page']) && strpos(sanitize_text_field(wp_unslash($_GET['page'])), 'theme') !== false)) {
            wp_redirect(admin_url());
            exit;
        }

        // Remove theme selection pages from admin menu
		/*
        remove_submenu_page('themes.php', 'themes.php'); // For appearance main page
        remove_submenu_page('themes.php', 'theme-editor.php'); // For theme editor
        remove_submenu_page('themes.php', 'customize.php'); // For customizer
		*/

        //unset($submenu['themes.php']); // Optionally, remove all theme related submenus
		remove_menu_page('themes.php');
    }
}

//add_action('admin_init', 'disable_theme_pages', 102); // Use a priority higher than default to make sure this runs after menus are set up

function remove_edit_site_from_admin_bar($wp_admin_bar) {
    if (!is_admin()) {  // Ensure we are on the front end
        $wp_admin_bar->remove_node('edit-site');
		$wp_admin_bar->remove_node('customize');
    }
}

add_action('admin_bar_menu', 'remove_edit_site_from_admin_bar', 100);

// function network_menu() {
//     add_menu_page( 
//         "Sitelets", 
//         "Sitelets", 
//         'capability', 
//         'sitelets', 
//         'function_callback'
//     );  
// }

// add_action('network_admin_menu', 'network_menu');
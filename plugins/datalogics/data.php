<?php
if ( ! defined( 'ABSPATH' ) ) exit; 
if ( in_array( 'woocommerce/woocommerce.php', apply_filters( 'active_plugins', get_option( 'active_plugins' ) ) ) ) {


    function datalogics_add_plugin_settings_link($actions, $plugin_file)
	{
		// Add settings link only for a specific plugin
        //var_dump($plugin_file);
		if ('datalogics/datalogics.php' === $plugin_file) {
			$settings_link = '<a href="' . esc_url(admin_url('admin.php?page=datalogics-settings')) . '">' . esc_html(__('Settings','datalogics')) . '</a>';
			array_push($actions, $settings_link);
		}
		return $actions;
	}
	add_filter('plugin_action_links', 'datalogics_add_plugin_settings_link', 10, 2);
       
    add_action('admin_menu', 'datalogics_woo_plugin_add_menu_entries');

    function datalogics_woo_plugin_add_menu_entries()
    {
        // adding the main manu entry
        if (DATALOGICS_COMPANY == 'POSTIL') {
            $menu_title = __('Israel Post Domestic', 'datalogics');
        } else {
            $menu_title = __('DataLogics', 'datalogics');
        }

        add_menu_page(
            __('Settings', 'datalogics'), // Page title
            $menu_title,                  // Menu title
            'edit_posts',                 // Capability
            'datalogics-settings',        // Menu slug
            'datalogics_settings',        // Callback function
            '',   // Icon (optional, replace with your preference)
            56                            // Position (optional, adjust as needed)
        );
    
        // Add "account" submenu
        add_submenu_page(
            'datalogics-settings',        // Parent slug
            __('Account', 'datalogics'),  // Page title
            __('Account', 'datalogics'),  // Menu title
            'edit_posts',             // Capability
            'datalogics-account',         // Menu slug
            'datalogics_account_page'     // Callback function
        );    


        if (class_exists('WooCommerce')) {
            // Add submenu item under WooCommerce
            add_submenu_page(
                'woocommerce', // Parent menu slug
                $menu_title , // Page title
                $menu_title , // Menu title
                'edit_posts', // Capability required to view this menu
                'datalogics-settings', // Menu slug (unique)
                'datalogics_settings', // Function to display content for this page,
                1000
            );            
            
        }

        add_action('admin_head', 'datalogics_plugin_menu_icon');

    }

    function datalogics_plugin_menu_icon() {
        add_action('admin_enqueue_scripts', 'datalogics_enqueue_admin_styles');
    }

    function datalogics_enqueue_admin_styles() {
        $plugin_url = plugin_dir_url(__FILE__); // Get the URL of the plugin folder
    
        // Define the path to the SVG icon
        if (DATALOGICS_COMPANY == 'POSTIL') {
            $icon_url = $plugin_url . 'images/postil-icon.svg'; // Path to your SVG file
        } else {
            $icon_url = $plugin_url . 'images/datalogics-icon.svg'; // Path to your SVG file
        }
    
        // Register a dummy style handle to attach inline CSS
        wp_register_style('datalogics-admin-styles', false);
        wp_enqueue_style('datalogics-admin-styles');
    
        // Build the inline CSS
        $custom_css = "
            #toplevel_page_datalogics-settings .wp-menu-image:before {
                content: url('" . esc_url($icon_url) . "');
                font-size: 20px;
                background: url(" . esc_url($icon_url) . ");
                font-size: 19px;
                width: 60px;
                content: '';
                background-size: 100% auto;
                background-repeat: no-repeat;
                background-position: center;
            }
        ";
    
        // Conditional CSS for empty DATALOGICS_COMPANY
        if (DATALOGICS_COMPANY == '') {
            $custom_css .= "
                #toplevel_page_datalogics-settings .wp-menu-image:before {
                    width: 20px;
                }
            ";
        }
    
        // Conditional CSS for POSTIL
        if (DATALOGICS_COMPANY == 'POSTIL') {
            $custom_css .= "
                #toplevel_page_datalogics-settings div.wp-menu-name {
                    padding-left: 60px;
                }
                .rtl #toplevel_page_datalogics-settings div.wp-menu-name {
                    padding-left: 8px;
                    padding-right: 60px;
                }
            ";
        }
    
        // Submenu CSS
        $custom_css .= "
            body .wp-submenu a[href='admin.php?page=datalogics-settings']:before {
                content: url('" . esc_url($icon_url) . "');
                font-size: 20px;
                background: url(" . esc_url($icon_url) . ");
                font-size: 19px;
                content: '';
                background-size: auto 100%;
                background-repeat: no-repeat;
                background-position: center;
                height: 9px;
                width: 15px;
                display: inline-block;
            }
        ";
    
        // Conditional submenu CSS for POSTIL
        if (DATALOGICS_COMPANY == 'POSTIL') {
            $custom_css .= "
                body .wp-submenu a[href='admin.php?page=datalogics-settings']:before {
                    display: block;
                    width: 60px;
                    height: 20px;
                    background-size: 100% auto;
                }
            ";
        }
    
        // Add inline CSS
        wp_add_inline_style('datalogics-admin-styles', $custom_css);
    }


    function datalogics_settings()
    {
        include 'settings.php';
    }


    function datalogics_account_page() {
        include 'account.php';
    }

    function datalogics_action_links($links)
    {

        $links = array_merge(array(
            '<a href="' . esc_url(admin_url('/admin.php?page=datalogics-settings')) . '">' . esc_html(__('Settings','datalogics')) . '</a>'
        ), $links);

        return $links;

    }




    add_filter('woocommerce_account_menu_items', 'datalogics_shipment_track_log_history_link', 40);
    function datalogics_shipment_track_log_history_link($menu_links) {
        
        if (get_option('datalogics_myaccount_tracking', 0)=='0') {
            return $menu_links;
        }
        
        $menu_links = array_slice($menu_links, 0, 5, true)
            + array('d-shipment-tracking' => __('Track your shipment', 'datalogics'))
            + array_slice($menu_links, 5, NULL, true);

        return $menu_links;
    }


    add_action('init', 'datalogics_shipment_track_add_endpoint');
    function datalogics_shipment_track_add_endpoint() {
        add_rewrite_endpoint('d-shipment-tracking', EP_ROOT | EP_PAGES);
    }

    add_action('woocommerce_account_d-shipment-tracking_endpoint', 'datalogics_shipment_tracking_my_account_endpoint_content');
    function datalogics_shipment_tracking_my_account_endpoint_content() {
        if (function_exists('datalogics_shipping_tracker')) {
            echo datalogics_shipping_tracker();
        } else {
            echo '<p>Tracking system unavailable.</p>';
        }
    }

        
    add_action('init', function () {
        add_rewrite_rule('^d-shipment-tracking/?$', 'index.php?d_shipment_tracking=1', 'top');
        add_rewrite_tag('%d_shipment_tracking%', '1');
    });

    add_action('template_include', function ($template) {
        if (get_query_var('d_shipment_tracking')) {
            return get_page_template();
        }
        return $template;
    });

    add_filter('the_content', function ($content) {

        $is_public  = get_query_var('d_shipment_tracking');
        $is_account = get_query_var('d-shipment-tracking');

        if ($is_public || $is_account) {
            remove_filter('the_content', __FUNCTION__);

            ob_start();

            $tracking = sanitize_text_field($_GET['tracking'] ?? '');
            $order_id = intval($_GET['order'] ?? 0);

            if (function_exists('datalogics_shipping_tracker')) {
                echo datalogics_shipping_tracker();
            } else {
                echo '<p>No tracking data available.</p>';
            }

            return ob_get_clean();
        }

        return $content;
    });



    // 4. Flush rewrite rules when plugin updates
    register_activation_hook(__FILE__, 'datalogics_flush_rewrite_rules');
    function datalogics_flush_rewrite_rules() {
        datalogics_shipment_track_add_endpoint();
        flush_rewrite_rules();
    }

    register_deactivation_hook(__FILE__, 'datalogics_remove_rewrite_rules');
    function datalogics_remove_rewrite_rules() {
        flush_rewrite_rules();
    }


    add_action('init',  'datalogics_load_textdomain_panel');
    function datalogics_load_textdomain_panel()
    {
        load_plugin_textdomain('datalogics', false, basename(dirname(__FILE__)) . '/languages');
    }


 
}





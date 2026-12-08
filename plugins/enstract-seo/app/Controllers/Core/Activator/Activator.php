<?php

use GuzzleHttp\Client;

class EnstractActivator {
    
    function __construct() {
        $this->client = new Client;
        // $this->api_route = 'http://api.enstract.local:8000/';
        $this->api_route = 'https://enstract.bluearray.co.uk/';
    }

    public function activate() {
        global $wpdb;
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        // Any queries we need to make for db here!!!

        // Create a Taxonomy
        $this->createTaxonomy();
        $this->triggerPluginInstallEmail();
    }

    public function createTaxonomy() {
        // Add new taxonomy, make it hierarchical
        $labels = array(
            'name'              => _x( 'Entities', 'Entities', 'textdomain' ),
            'singular_name'     => _x( 'Entity', 'Entity', 'textdomain' ),
            'search_items'      => __( 'Search Entities', 'textdomain' ),
            'all_items'         => __( 'All Entities', 'textdomain' ),
            'edit_item'         => __( 'Edit Entity', 'textdomain' ),
            'update_item'       => __( 'Update Entity', 'textdomain' ),
            'view_item'         => __( 'View Entity', 'text_domain' ),
            'add_new_item'      => __( 'Add New Entity', 'textdomain' ),
            'new_item_name'     => __( 'New Entity Name', 'textdomain' ),
            'menu_name'         => __( 'Entities', 'textdomain' ),
        );
     
        $args = array(
            'labels'                     => $labels,
            'hierarchical'               => true,
            'public'                     => true,
            'show_ui'                    => false,
            'show_admin_column'          => true,
            'show_in_nav_menus'          => false,
            'show_tagcloud'              => true,
            'show_in_menu'  => true,
            'meta_box_cb' => false,
            'rewrite' => array( 'slug' => 'entities', 'with_front' => true),
        );
 
        register_taxonomy( 'entities', array( 'post' ), $args );
    }

    public function triggerPluginInstallEmail() {
      try {
            $response = $this->client->post($this->api_route . 'api/emails/plugin-installed', [
                'form_params' => [
                    'email' => get_option('admin_email'),
                    'site_url' => get_option('siteurl'),
                    // 'referrer' => $referrer,
                ],
                'headers' => [
                    'Accept' => 'application/json',
                ]
           ]);

        } catch (Exception $e) {
            return $e;
        }
    }
}
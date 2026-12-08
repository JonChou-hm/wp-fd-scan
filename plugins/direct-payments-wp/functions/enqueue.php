<?php 
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
  
 //Javascript enqueue script 
// Function to enqueue custom JavaScript for the admin
function digages_enqueue_admin_scripts() { 
    
    // Enqueue jQuery UI sortable
    wp_enqueue_script('jquery-ui-sortable');

    wp_enqueue_script('digages-form-builder', plugins_url('../assets/js/drag-drop.js', __FILE__), ['jquery', 'jquery-ui-sortable'], time(), true);
    wp_localize_script('digages-form-builder', 'digages_form_builder', [
        'nonce' => wp_create_nonce('form-builder-save'),
    ]);
 
}

// Hook into the admin_enqueue_scripts action for admin scripts
add_action('admin_enqueue_scripts', 'digages_enqueue_admin_scripts');

?>
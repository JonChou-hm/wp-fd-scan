<?php
  if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
  }
  

function stsm_admin_style() {
  // CSS
  wp_enqueue_style('stsm-a-font-awesome', plugins_url( '../admin/assets/css/all.min.css', __FILE__ ), array(), '6.5.1');
  wp_enqueue_style( 'stsm-admin-style', plugins_url( '../admin/assets/css/admin-style.css', __FILE__ ), array(), '1.0.0' );

  // JS
  wp_enqueue_script( 'stsm-admin-script', plugins_url( '../admin/assets/js/admin-script.js', __FILE__ ), array( 'jquery' ), '1.0.0', true );
}
add_action( 'admin_enqueue_scripts', 'stsm_admin_style' );

?>
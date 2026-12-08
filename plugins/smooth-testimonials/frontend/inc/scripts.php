<?php  
  if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
  }

function stsm_frontend_scripts() {
  // CSS
  wp_enqueue_style( 'stsm-swiper', STSM_DIR_URL . 'frontend/assets/css/swiper-bundle.min.css', array(), '1.0.0' );
  wp_enqueue_style( 'stsm-style', STSM_DIR_URL . 'frontend/assets/css/style.css', array(), '1.0.0' );

  // JS
  wp_enqueue_script( 'stsm-swiper', STSM_DIR_URL . 'frontend/assets/js/swiper-bundle.min.js', array(), '1.0.0', true );
  wp_enqueue_script( 'stsm-scripts', STSM_DIR_URL . 'frontend/assets/js/scripts.js', array(), '1.0.0', true );
}
add_action( 'wp_enqueue_scripts', 'stsm_frontend_scripts' );


?>
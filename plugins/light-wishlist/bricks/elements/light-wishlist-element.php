<?php 
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

class Light_Wishlist_Button extends \Bricks\Element {
  // Element properties
  public $category     = 'general'; // Use predefined element category 'general'
  public $name         = 'light-wishlist-button'; // Make sure to prefix your elements
  public $icon         = 'ti-bolt-alt'; // Themify icon font class
  public $css_selector = '.light-wishlist-button'; // Default CSS selector
  //public $scripts      = ['prefixElementTest']; // Script(s) run when element is rendered on frontend or updated in builder

  // Return localised element label
  public function get_label() {
    return esc_html__( 'Light Wishlist Button', 'light-wishlist' );
  }

  // Set builder control groups
  public function set_control_groups() {
  }
 
  // Set builder controls
  public function set_controls() {
    
  }

  // Enqueue element styles and scripts
  public function enqueue_scripts() {
    //wp_enqueue_script( 'prefix-test-script' );
  }

  // Render element HTML
  public function render() {
    echo do_shortcode('[light-wishlist-add-item]');
  }
}
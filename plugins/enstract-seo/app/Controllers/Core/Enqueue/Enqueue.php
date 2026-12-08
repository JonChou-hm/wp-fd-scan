<?php

class Enqueue {
  function __construct () {
    // global
      function enstract_global_scripts() {
        wp_enqueue_style( 'enstract-global-style', ENSTRACT_PLUGIN_URL . '/assets/css/global-admin.css' );
      }

      add_action( 'admin_enqueue_scripts', 'enstract_global_scripts');

     // Plugin page
      if (isset($_GET['page']) && $_GET['page'] == 'enstract') {
        function enstract_scripts() {
            wp_enqueue_style( 'enstract-style', ENSTRACT_PLUGIN_URL . '/assets/css/enstract-admin.css' );
            wp_enqueue_script('enstract_bundle_js', ENSTRACT_PLUGIN_URL . '/dist/js/admin.bundle.js' );
            wp_enqueue_style('enstract-font-awesome', ENSTRACT_PLUGIN_URL . '/assets/css/all.min.css');
            wp_enqueue_style('enstract-vue-select', ENSTRACT_PLUGIN_URL . '/assets/css/vue-select.css');
            wp_enqueue_style('enstract-fonts', ENSTRACT_PLUGIN_URL . '/assets/css/google-fonts.css');

            wp_localize_script('enstract_bundle_js', 'wpApiSettings', array(
              'root' => esc_url_raw( rest_url() ),
              'nonce' => wp_create_nonce('wp-rest'),
              'referer' => get_bloginfo('url'),
              'site_url' => get_option('site_url'),
              'assets_url' => plugins_url() . '/' . explode('/', trim(plugin_basename(__FILE__)))[0] . '/assets/img/',
            ));
          }
          add_action( 'admin_enqueue_scripts', 'enstract_scripts');
      }

      // Edit post page
      if(isset($_GET['post']) && $_GET['action'] == 'edit') {

          function enstract_sidebar() {

            wp_enqueue_style( 'enstract-sidebar', ENSTRACT_PLUGIN_URL . '/assets/css/enstract-admin.css' );
            wp_enqueue_script('enstract_sidebar_js', ENSTRACT_PLUGIN_URL . '/assets/js/enstract.js');
            wp_enqueue_style('enstract-sidebar-font-awesome', ENSTRACT_PLUGIN_URL . '/assets/css/font-awesome.css');
            wp_enqueue_script('enstract_page_bundle_js', ENSTRACT_PLUGIN_URL . '/dist/js/enstract.bundle.js' );

            wp_localize_script('enstract_sidebar_js', 'rest_options', array(
              'root' => esc_url_raw( rest_url() ),
              'nonce' => wp_create_nonce('wp-rest'),
              'referer' => get_bloginfo('url'),
            ));
          }

          add_action( 'admin_enqueue_scripts', 'enstract_sidebar');
      }
    }
}
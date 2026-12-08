<?php

/**

 * Plugin Name: CS-Easy Share

 * Plugin URI: https://optimizeseotips.com/cs-easy-share-wordpress-plugin-sharing-en/

 * Spanish Plugin URI: https://optimizeseotips.com/complemento-compartir-wordpress-cs-easy-share-es/ 

 * Description: Customize the display of social media share buttons on your WordPress site.

 * Version: 1.0.2

 * Author: sluis

 * Author URI: https://optimizeseotips.com/

 * License: GPL2

 * License URI: https://www.gnu.org/licenses/gpl-2.0.html

 * Requires at least: 5.0

 * Tested up to: 6.8

 * Requires PHP: 7.4

 * Tested up to PHP: 8.2

 * Languages: English, Spanish

 * Domain Path: /languages/

 * Contributors: sLuis

 * Text Domain: cs-easy-share

 */



if ( ! defined( 'ABSPATH' ) ) {exit;}

function cses_admin_styles($hook) {

    if ($hook !== 'toplevel_page_cses-option') {

        return;

    }

    wp_enqueue_style(

        'cs-admin-styles',

        esc_url( plugins_url('assets/css/cs-admin.css', __FILE__) ), 

        array(),

        filemtime( plugin_dir_path( __FILE__ ) . 'assets/css/cs-admin.css'), 

        'all'

    );

}

add_action('admin_enqueue_scripts', 'cses_admin_styles');



function cses_admin_scripts($hook) {

    if ($hook !== 'toplevel_page_cses-option') {

        return;

    }

    wp_enqueue_script('jquery');

    wp_enqueue_script(

        'cses-admin-js', 

        plugin_dir_url(__FILE__) . 'assets/js/cs-admin.js', 

        array('jquery'), 

        filemtime(plugin_dir_path(__FILE__) . 'assets/js/cs-admin.js'),  

        true 

    );

}

add_action('admin_enqueue_scripts', 'cses_admin_scripts');



function cses_admin_menu() {

    add_menu_page(

        __('CS-Easy Share Setup', 'cs-easy-share'), 

        __('CS-Easy Share', 'cs-easy-share'),    

        'manage_options',                           

        'cses-option',                             

        'cses_options_page',                        

        'dashicons-share',                          

        80                                           

    );

}

add_action('admin_menu', 'cses_admin_menu');



function cses_options_page() {

    ?>

    <div class="cs-container">

        <h1><?php echo esc_html(get_admin_page_title()); ?></h1>

        <?php settings_errors('cses_messages'); ?>

        <form method="post" action="options.php">

            <?php

            wp_nonce_field('cses_nonce_action', 'cses_nonce');

            settings_fields('cses_options_group');

            do_settings_sections('cses_');

            ?>            

    <div class="cs-row">

        <div class="cs-col cs-col-5">

    <h2><?php esc_html_e('A Simple Plugin', 'cs-easy-share'); ?></h2>

    <p class="cs-caz"><strong><?php esc_html_e('CS-Easy Share', 'cs-easy-share'); ?></strong><?php esc_html_e(', a simple and lightweight plugin for WordPress, designed to add customizable social media buttons to your website. This plugin allows your visitors to easily share your content, and it includes options to configure the buttons. You can choose where to place them on your site. If your theme doesn’t include it, you can activate or deactivate the latest version of FontAwesome 6.7.0', 'cs-easy-share'); ?></p>

</div>

 <div class="cs-col cs-col-2 cs-center-image"></div>

<div class="cs-col cs-col-5"> 

    <h2><?php esc_html_e('Easy Integration', 'cs-easy-share'); ?></h2>

    <p class="cs-caz">

        <?php esc_html_e('Easy integration with your site, no technical knowledge required, lightweight and optimized to avoid affecting site performance. Responsive design that adapts to mobile devices and small screens. From the Widgets administration panel, access the', 'cs-easy-share'); ?> 

        <strong><?php esc_html_e('"CS-Follow Us on Social Media"', 'cs-easy-share'); ?></strong> 

        <?php esc_html_e('where you will find a configuration form to add your social profiles or pages.', 'cs-easy-share'); ?></p>

</div>

       </div>

            <div class="cs-row">

                <div class="cs-col cs-col-9">

 <div class="cs-tabs-container">

     <h3 class="cs-h3"><?php esc_html_e('Social Button Settings', 'cs-easy-share'); ?></h3>

   <input type="radio" id="tab1" name="tabs" checked>

<label for="tab1"><?php esc_html_e('ACTIVATE SOCIAL BUTTONS', 'cs-easy-share'); ?></label>

<input type="radio" id="tab2" name="tabs">

<label for="tab2"><?php esc_html_e('WHERE TO DISPLAY THE BUTTONS?', 'cs-easy-share'); ?></label>

<input type="radio" id="tab3" name="tabs">

<label for="tab3"><?php esc_html_e('SOCIAL NETWORKS TO DISPLAY', 'cs-easy-share'); ?></label>

    <!-- Contenido de las pestañas -->

    <div class="cs-tab-content" id="content1">

          <h3 class="cs-h3"><?php esc_html_e('Customize social buttons', 'cs-easy-share'); ?></h3>      

    <div class="cs-row">

        <div class="cs-col cs-col-3">

            <h3 class="cs-bt"><?php esc_html_e('Activate button box', 'cs-easy-share'); ?></h3>

      <label class="content-input"><input type="checkbox" name="cses_enable_box" value="1" <?php checked(esc_attr(get_option('cses_enable_box', 1)), 1); ?> /> <i></i></label>

                 <div class="cs-note"><?php esc_html_e('Enable the button box for the most popular social networks.', 'cs-easy-share'); ?></div>

        </div>

        <div class="cs-col cs-col-3">

            <h3 class="cs-bt"><?php esc_html_e('FontAwesome 6.7.0', 'cs-easy-share'); ?></h3>

                           <label class="content-input"><input type="checkbox" name="cses_enable_fontawesome" value="1" <?php checked(get_option('cses_enable_fontawesome', 1), 1); ?> /> <i></i></label>

             <div class="cs-note"><?php esc_html_e("Enable or disable the loading of FontAwesome 6.7.0 icons if you don't have it installed.", 'cs-easy-share'); ?>

</div>

        </div>

        <div class="cs-col cs-col-3">

            <h3 class="cs-bt"><?php esc_html_e('The position of the buttons', 'cs-easy-share'); ?></h3>

                                <p class="content-input">

                                <select name="cses_display_position">

                                    <option value="both" <?php selected(get_option('cses_display_position', 'both'), 'both'); ?>><?php esc_html_e('Up and Down', 'cs-easy-share'); ?></option>

                                    <option value="top" <?php selected(get_option('cses_display_position', 'both'), 'top'); ?>><?php esc_html_e('Only Up', 'cs-easy-share'); ?></option>

                                    <option value="bottom" <?php selected(get_option('cses_display_position', 'both'), 'bottom'); ?>><?php esc_html_e('Only Down', 'cs-easy-share'); ?></option>

                                    </select></p>

            <div class="cs-note"><?php esc_html_e('They can go above or below the posts, or in both positions.', 'cs-easy-share'); ?>

        </div></div>

        <div class="cs-col cs-col-3">

            <h3 class="cs-bt"><?php esc_html_e('Show names', 'cs-easy-share'); ?></h3>

         <label class="content-input">

        <input type="checkbox" name="cses_display_icon_names" value="1" <?php checked(get_option('cses_display_icon_names', 0), 1); ?> /> <i></i></label> 

     <div class="cs-note"><?php esc_html_e('Enable to show names on social buttons.', 'cs-easy-share'); ?>

        </div></div>

          </div>    

                    <div class="cs-row cs-center">

            <div class="cs-col cs-col-12">



                <h3 class="cs-bt"><?php esc_html_e('Title of the social buttons header', 'cs-easy-share'); ?></h3>

            <input type="text" name="cses_question_text" value="<?php echo esc_attr(get_option('cses_question_text', '')); ?>" placeholder="<?php esc_html_e('Share and Help It Grow', 'cs-easy-share'); ?>" />  </div>

               </div> 

    </div>

    <div class="cs-tab-content" id="content2">

        <h3 class="cs-h3"><?php esc_html_e('Where to display the buttons?', 'cs-easy-share'); ?></h3>

   <div class="cs-row">

    <div class="cs-col cs-col-3">

        <h3 class="cs-bt"> <?php esc_html_e('View in posts', 'cs-easy-share'); ?></h3>

        <label class="content-input">

     <input type="checkbox" name="cses_display_location[]" value="single" id="single" <?php echo (in_array('single', (array)get_option('cses_display_location')) ? 'checked' : ''); ?> /> <i></i></label>

        <div class="cs-note"><?php esc_html_e('Display the social buttons on post or article pages', 'cs-easy-share'); ?>

        </div>

    </div> 

    <div class="cs-col cs-col-3">

        <h3 class="cs-bt"> <?php esc_html_e('View in Pages', 'cs-easy-share'); ?></h3>

        <label class="content-input">

            <input type="checkbox" name="cses_display_location[]" value="page" id="page" <?php echo (in_array('page', (array)get_option('cses_display_location')) ? 'checked' : ''); ?> /> <i></i></label>

        <div class="cs-note"><?php esc_html_e('Display the social buttons only on pages', 'cs-easy-share'); ?>

        </div>

    </div> 

    <div class="cs-col cs-col-3">

        <h3 class="cs-bt"> <?php esc_html_e('View on the Homepage', 'cs-easy-share'); ?></h3>

        <label class="content-input"><input type="checkbox" name="cses_display_location[]" value="home" id="home" <?php echo (in_array('home', (array)get_option('cses_display_location')) ? 'checked' : ''); ?> /> <i></i></label>

        <div class="cs-note"><?php esc_html_e('Display the social buttons on the homepage', 'cs-easy-share'); ?>

        </div>

    </div> 

    <div class="cs-col cs-col-3">

        <h3 class="cs-bt"> <?php esc_html_e('View on all', 'cs-easy-share'); ?></h3>

        <label class="content-input"><input type="checkbox" name="cses_display_location[]" value="all" id="all" <?php echo (in_array('all', (array)get_option('cses_display_location')) ? 'checked' : ''); ?> /> <i></i></label>

        <div class="cs-note"><?php esc_html_e('Display the social buttons on all pages, including the homepage and posts', 'cs-easy-share'); ?>

        </div>

    </div>

</div>

    </div>

    <div class="cs-tab-content" id="content3">

<h3 class="cs-h3"><?php esc_html_e('Social networks to show', 'cs-easy-share'); ?></h3>

    <div class="cs-row">

        <div class="cs-col cs-col-2">

            <h3 class="cs-bt"> <?php esc_html_e('X', 'cs-easy-share'); ?></h3>

     <label class="content-input"><input type="checkbox" name="cses_display_buttons[]" value="x" <?php echo (in_array('x', (array)get_option('cses_display_buttons')) ? 'checked' : ''); ?> /> <i></i></label>

        <div class="cs-note"><?php esc_html_e('Add X (Twitter)', 'cs-easy-share'); ?>

        </div>

           <h3 class="cs-bt"> <?php esc_html_e('Mastodon', 'cs-easy-share'); ?></h3>

             <label class="content-input"> <input type="checkbox" name="cses_display_buttons[]" value="mastodon" <?php echo (in_array('mastodon', (array)get_option('cses_display_buttons')) ? 'checked' : ''); ?> /> <i></i></label>

        <div class="cs-note"><?php esc_html_e('Add Mastodon', 'cs-easy-share'); ?>

        </div> 

        </div> 

        <div class="cs-col cs-col-2">

            <h3 class="cs-bt"> <?php esc_html_e('Facebook', 'cs-easy-share'); ?></h3>

            <label class="content-input"><input type="checkbox" name="cses_display_buttons[]" value="facebook" <?php echo (in_array('facebook', (array)get_option('cses_display_buttons')) ? 'checked' : ''); ?> /> <i></i></label>

        <div class="cs-note"><?php esc_html_e('Add Facebook', 'cs-easy-share'); ?>

        </div>  

        </div> 

        <div class="cs-col cs-col-2">

            <h3 class="cs-bt"> <?php esc_html_e('LinkedIn', 'cs-easy-share'); ?></h3>

             <label class="content-input"> <input type="checkbox" name="cses_display_buttons[]" value="linkedin" <?php echo (in_array('linkedin', (array)get_option('cses_display_buttons')) ? 'checked' : ''); ?> /> <i></i></label>

        <div class="cs-note"><?php esc_html_e('Add LinkedIn', 'cs-easy-share'); ?>

        </div>

        </div> 

        <div class="cs-col cs-col-2">

            <h3 class="cs-bt"> <?php esc_html_e('WhatsApp', 'cs-easy-share'); ?></h3>

            <label class="content-input"><input type="checkbox" name="cses_display_buttons[]" value="whatsapp" <?php echo (in_array('whatsapp', (array)get_option('cses_display_buttons')) ? 'checked' : ''); ?> /> <i></i></label>

        <div class="cs-note"><?php esc_html_e('Add WhatsApp', 'cs-easy-share'); ?>

        </div>

        </div>

        <div class="cs-col cs-col-2">

    <h3 class="cs-bt"> <?php esc_html_e('Reddit', 'cs-easy-share'); ?></h3>

    <label class="content-input"><input type="checkbox" name="cses_display_buttons[]" value="reddit" <?php echo (in_array('reddit', (array)get_option('cses_display_buttons')) ? 'checked' : ''); ?> /> <i></i></label>

    <div class="cs-note"><?php esc_html_e('Add Reddit', 'cs-easy-share'); ?></div>

</div>

        <div class="cs-col cs-col-2">

            <h3 class="cs-bt"><?php esc_html_e('Menéame', 'cs-easy-share'); ?></h3>

    <label class="content-input"><input type="checkbox" name="cses_display_buttons[]" value="meneame" <?php echo (in_array('meneame', (array)get_option('cses_display_buttons')) ? 'checked' : ''); ?> /> <i></i></label>

    <div class="cs-note"><?php esc_html_e('Add Menéame', 'cs-easy-share'); ?>

            </div>

            

              <h3 class="cs-bt"> <?php esc_html_e('Mail', 'cs-easy-share'); ?></h3>

            <label class="content-input"><input type="checkbox" name="cses_display_buttons[]" value="mail" <?php echo (in_array('mail', (array)get_option('cses_display_buttons')) ? 'checked' : ''); ?> /> <i></i></label>

        <div class="cs-note"><?php esc_html_e('Add Mail', 'cs-easy-share'); ?>

         </div> 

        </div>

    </div>

    </div>

</div>

                    <?php submit_button(); ?>

                </div>

                <div class="cs-col cs-col-3">  

                    <h3 class="cs-h3"><?php esc_html_e('COSEO', 'cs-easy-share'); ?></h3>

                  <div class="cs-col cs-center-img"></div> 

                    <p class="cs-caz"><strong><?php esc_html_e('COSEO', 'cs-easy-share'); ?></strong> <?php esc_html_e("It is the ideal place to learn how to improve your website's ranking on search engines. We offer valuable tips, guides, strategies, and effective methods to optimize your SEO. With our help, you can increase your business or project's online visibility.", 'cs-easy-share'); ?></p>

                    <p>

 <?php 

$locale = determine_locale(); 

$url = esc_url( 'https://optimizeseotips.com/cs-easy-share-wordpress-plugin-sharing-en/'); 

if (strpos($locale, 'es') === 0) {

    $url = esc_url( 'https://optimizeseotips.com/complemento-compartir-wordpress-cs-easy-share-es/');

}

?>

<a class="cs-button" href="<?php echo esc_url($url); ?>" target="_blank">

    <?php esc_html_e('Here you can find all the information on how to use this plugin.', 'cs-easy-share'); ?>

</a>

</p>

                </div>

            </div>

        </form>

    </div>

    <?php

}



require_once plugin_dir_path( __FILE__ ) . 'includes/cs-settings.php';

require_once plugin_dir_path( __FILE__ ) . 'includes/cs-frontend.php';

require_once plugin_dir_path( __FILE__ ) . 'includes/cs-widget.php';

?>
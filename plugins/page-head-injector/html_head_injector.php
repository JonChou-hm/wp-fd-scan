<?php
/*
Plugin name: HTML HEAD INJECTOR
Plugin URI: nimasalehi.com/ns-html-head-injector
Description: A simple plugin to add CSS, JS, META, ... to HEAD of HTML.
Author: Nima Salehi
Author URI: www.nimasalehi.com
Version: 0.1
*/

// Call ns-html-head-tags function to load plugin menu in dashboard
add_action( 'admin_menu', 'nimasalehi_html_head_injector' );

// Create WordPress admin menu
if( !function_exists("nimasalehi_html_head_injector") )
{
function nimasalehi_html_head_injector(){

  $page_title = 'HTML HEAD INJECTOR';
  $menu_title = 'HTML HEAD INJECTOR';
  $capability = 'manage_options';
  $menu_slug  = 'nimasalehi_html_head_injector';
  $function   = 'nimasalehi_html_head_injector_form';
  $icon_url   = 'dashicons-media-code';
  $position   = 4;

  add_menu_page( $page_title,
                 $menu_title,
                 $capability,
                 $menu_slug,
                 $function,
                 $icon_url,
                 $position );

  // Call nimasalehi_html_head_injector_update function to update database
  add_action( 'admin_init', 'nimasalehi_html_head_injector_update' );

}
}

// Create function to register plugin settings in the database
if( !function_exists("nimasalehi_html_head_injector_update") )
{
function nimasalehi_html_head_injector_update() {
  register_setting( 'nimasalehi_html_head_injector_settings', 'nimasalehi_html_head_injector' );
}
}

// Create WordPress plugin page
if( !function_exists("nimasalehi_html_head_injector_form") )
{
function nimasalehi_html_head_injector_form(){
?>

  <h1>Add HTML HEAD ELEMENT HERE. PLEASE!</h1>
  <form method="post" action="options.php">
    <?php settings_fields( 'nimasalehi_html_head_injector_settings' ); ?>
    <?php do_settings_sections( 'nimasalehi_html_head_injector_settings' ); ?>
    <table class="form-table">
      <tr valign="top">
      <th scope="row">HTML HEAD ELEMENTS:</th>
      </tr>
      <tr><td><textarea rows="15" cols="100"  name="nimasalehi_html_head_injector" >
        <?php echo esc_attr( get_option('nimasalehi_html_head_injector') ); ?>
      </textarea></td></tr>
    </table>
  <?php submit_button(); ?>

  </form>
  <p>
  Description: A simple plugin to add CSS, JS, META, ... to HEAD of HTML.<br>
  Author: Nima Salehi |
  Author URI: www.nimasalehi.com
  </p>
<?php
}
}

add_action('wp_head','nimasalehi_html_head_injector_hook_css');
function nimasalehi_html_head_injector_hook_css()
{
  echo (get_option('nimasalehi_html_head_injector'));
}

<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

require_once __DIR__."/includes/shortcodes.inc.php";

add_filter( 'mce_external_languages', 'fu_ebay_add_tinymce_lang', 10, 1 );

function fu_ebay_add_tinymce_lang( $arr )
{
    $arr[] = WP_PLUGIN_DIR . '/' . basename(__DIR__) . '/shortcode-lang-file.php';
    return $arr;
}


//////////////////////////////////////////////////////////////////////////
//
// Setup ShortCode MCE ToolBar Buttons
//
//////////////////////////////////////////////////////////////////////////
class fuEbayShortcodeMCEToolbar extends fuShortcodeMCEToolbar
{
  /**
   * mce_external_plugins
   * Adds our tinymce plugin
   * @param  array $plugin_array
   * @return array
   */
  function mce_external_plugins( $plugin_array ) {
    $plugin_array['fast_ebay_listings'] = plugins_url('mce/mce-button-core.js?v='.FUBABY_EBAY_PLUGIN_VER, __FILE__ );
    return $plugin_array;
  }

  /**
   * mce_buttons
   * Adds our tinymce button
   * @param  array $buttons
   * @return array
   */
  function mce_buttons( $buttons ) {
    array_push( $buttons, 'fast_ebay_listings' );
    return $buttons;
  }

  /**
   * admin_enqueue_scripts
   * Used to enqueue custom styles and extra JS params
   * @return void
   */
  function admin_enqueue_scripts()
  {
    wp_register_script( 'fu_ebay_shortcode_script', '', array(), FUBABY_EBAY_PLUGIN_VER, false);
    wp_enqueue_script('fu_ebay_shortcode_script');
    wp_localize_script('fu_ebay_shortcode_script', 'fuEbayScriptShortcode', array(
      'pluginsUrl' => plugins_url('', __FILE__) . '/../',
      'ebayDefCategory' => get_option("fubaby_ebayDefCategory"),
      'ebayDefSeller' => get_option("fubaby_ebayDefSeller"),
      'ebayDefCustomID' => get_option("fubaby_ebayDefCustomID"),
      'ebayDefColumns' => get_option("fubaby_ebayDefColumns"),
      'ebayDefRows' => get_option("fubaby_ebayDefRows"),
      'ebayPicWidthItem' => get_option("fubaby_ebayPicWidthItem"),
      'ebayPicWidthList' => get_option("fubaby_ebayPicWidthList"),
      'ebayDefNumSlides' => get_option("fubaby_ebayDefNumSlides"),
      'ebayPriceCurrency' => fuEbayGlobal::CurrencyCodes[ get_option('fubaby_ebayGlobalID') ],
    ));
  }  
}//end class

new fuEbayShortcodeMCEToolbar();

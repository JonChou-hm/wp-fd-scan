<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

require_once __DIR__."/apicall_browse_getitem.php";

//////////////////////////////////////////////////////////////////////////
//
// Handle a single item search.
//
//////////////////////////////////////////////////////////////////////////
class fuEbayShortcodeItem extends fuShortcodeBase
{
	/**
	 * __construct 
	 * class constructor will set the needed filter and action hooks
	 * 
	 * @param array $args 
	 */
	function __construct($args = array()){
	  $this->shortcode_tag = 'ebay_item';
    $this->mce_plugin_url = plugins_url('mce/mce-button-item.js?v='.FUBABY_EBAY_PLUGIN_VER, __FILE__);
	  parent::__construct();
	}

	/**
	 * shortcode_handler
	 * @param  array  $atts shortcode attributes
	 * @param  string $content shortcode content
	 * @return string
	 */
	function shortcode_handler($atts , $content = null){
		// Attributes
    extract(shortcode_atts(array(
        'item' => '',
        'variation' => '',
        'picwidth' => -1,
        'customid' => '',
        'arrangement' => -1
    ), $atts));
  
    $apicall = new fuEbayBrowseGetItemApiCall($item);
    $apicall->variation = $variation;
    $apicall->picWidth = intval($picwidth);
    $apicall->setCustomId($customid);
    if ($arrangement != -1) $apicall->arrangement = (int)$arrangement;
    return $apicall->call();
	}
}//end class

new fuEbayShortcodeItem();

//////////////////////////////////////////////////////////////////////////
//
// Handle a single item search.
// Now deprecated, instances will be swapped for single item
//
//////////////////////////////////////////////////////////////////////////
class fuEbayShortcodeImage extends fuShortcodeBase
{
  /**
   * __construct
   * class constructor will set the needed filter and action hooks
   *
   * @param array $args
   */
  function __construct($args = array()){
    $this->shortcode_tag = 'ebay_image';
    $this->mce_plugin_url = plugins_url('mce/mce-button-item.js?v='.FUBABY_EBAY_PLUGIN_VER, __FILE__);
    parent::__construct();
  }

  /**
   * shortcode_handler
   * @param  array  $atts shortcode attributes
   * @param  string $content shortcode content
   * @return string
   */
  function shortcode_handler($atts , $content = null){
    // Attributes
    extract(shortcode_atts(array(
        'item' => '',
        'variation' => '',
        'picwidth' => -1,
        'customid' => ''
    ), $atts));
  
    $apicall = new fuEbayBrowseGetItemApiCall($item);
    $apicall->variation = $variation;
    $apicall->picWidth = intval($picwidth);
    $apicall->setCustomId($customid);
    return $apicall->call();
  }
}//end class

new fuEbayShortcodeImage();
<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

require_once __DIR__."/shortcodes.php";
require_once __DIR__."/apicall_browse_search.php";


//////////////////////////////////////////////////////////////////////////
//
// Handle a search of items
//
//////////////////////////////////////////////////////////////////////////
class fuEbayShortcodeSearch extends fuShortcodeBase
{
	/**
	 * __construct 
	 * class constructor will set the needed filter and action hooks
	 * 
	 * @param array $args 
	 */
	function __construct($args = array()){
	  $this->shortcode_tag = 'ebay_search';
	  $this->mce_plugin_url = plugins_url('mce/mce-button-search.js?v='.FUBABY_EBAY_PLUGIN_VER, __FILE__);
	  parent::__construct();
	}

	/**
	 * shortcode_handler
	 * @param  array  $atts shortcode attributes
	 * @param  string $content shortcode content
	 * @return string
	 */
	function shortcode_handler($atts , $content = null){
		// Attributes (must be lower case)
    extract(shortcode_atts(array(
        'category' => '',
        'query' => '',
        'searchindesc' => false,
        'searchlocation' => '',
        'pickuppostcode' => '',
        'pickupradius' => 0,
        'seller' => '',
        'sellertype' => '',
        'buyingoptions' => '',
        'conditionoptions' => '',
        'columns' => -1,
        'rows' => -1,
        'picwidth' => -1,
        'minprice' => -1,
        'maxprice' => -1,
        'minbids' => -1,
        'maxbids' => -1,
        'aspectname' => "",
        'aspectvalue' => "",
        'sort' => '',
        'customid' => '',
        'slideshow' => '',
        'slides' => -1,
        'arrangement' => -1
 ), $atts));
  
    $apicall = new fuEbayBrowseSearchApiCall($content);
    $apicall->picWidth = intval($picwidth);
    $apicall->presentation->setTableSize($columns, $rows);
    $apicall->presentation->setSlideShow($slideshow, $slides);
    
    $apicall->setQuery($query, $searchindesc);
    $apicall->setSearchLocation($searchlocation);
    $apicall->setPickupOptions($pickuppostcode, $pickupradius);
    $apicall->setCustomId($customid);
    $apicall->setCategories($category);
    $apicall->setSellers($seller);
    $apicall->setSellerType($sellertype);
    $apicall->setBuyingOptions($buyingoptions);
    $apicall->setConditionOptions($conditionoptions);
    $apicall->setAspect($aspectname, $aspectvalue);
    $apicall->minPrice = $minprice;
    $apicall->maxPrice = $maxprice;
    $apicall->minBids = $minbids;
    $apicall->maxBids = $maxbids;
    $apicall->setSortOrder($sort);
    if ($arrangement != -1) $apicall->arrangement = (int)$arrangement;    
    return $apicall->call();
	}

}//end class

new fuEbayShortcodeSearch();
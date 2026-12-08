<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

//////////////////////////////////////////////////////////////////////////
//
// Class to query the eBay Browse Get Item
//
//////////////////////////////////////////////////////////////////////////

require_once __DIR__."/apicall.php";

class fuEbayBrowseGetItemApiCall extends fuEbayApiCall
{  
  public $item;
  public $variation = "";
  
  function __construct($item) 
  {
    parent::__construct();
    $this->item = $item;
    $this->arrangement = (int)get_option('fubaby_ebayDefArrangementItem', fuEbayArrangement::ImageLeft);
  }

  /**
   * Validate all params, load any defaults for those missing
   * 
   * @param &$message Pass back validation messages.
   * @return bool
   */
  protected function validateArgs(&$message) : bool
  {
    if (!parent::validateArgs($message)) return false;

    if ($this->picWidth <= 0) 
      $this->picWidth = get_option('fubaby_ebayPicWidthItem');	
    
    $this->item = intval($this->item);
    if ($this->item == 0)
    {
      $message = __("Item ID must be an integer.", "fast-ebay-listings");
      return false;
    }
    
    return true;
  } 

  protected function constructRequest()
  {
    $this->geoTargetGlobalId();

    $queryParams = array("id" => $this->item);
    if (!empty($this->variation) && $this->variation) $queryParams["variation"] = $this->variation;
    $this->requestUri = $this->getEndpoint() . "item?" . http_build_query($queryParams);
    parent::constructRequest();
  }

  protected function createListingGrid($resp)
  {
    $displayFields = is_countable($this->displayFields) && count($this->displayFields) > 0 ? $this->displayFields : get_option('fubaby_ebayDefDisplayFieldsItem', fuEbayGlobal::DisplayFieldsItemDefault);
    array_push($displayFields, fuDisplayFields::CompanyLogo);

    if ($resp != null && $this->resultCount > 0) 
    {
      $this->resultCount = 1;
      $presentation = new fuEbayPresentation($this->globalId);
      $ebayItem = $this->initListing($resp->data[0]);

      $this->result .= "<div class=\"fu_ebay_results_container\">";

      // Ad disclosure text at top of each item.
      $ebayAdDisclosurePlacement = get_option('fubaby_ebayAdDisclosurePlacement', fuAdDisclosurePlacement::None);
      if ($ebayAdDisclosurePlacement == fuAdDisclosurePlacement::Top)
        $this->result .= $presentation->GetAdDisclosureText("fu_ebay_results_addisclosure");

      // Get the listing HTML
      $this->result .= $ebayItem->GetListingAsHtml($this->picWidth, $displayFields);

      // Ad disclosure text at top of each item.
      if ($ebayAdDisclosurePlacement == fuAdDisclosurePlacement::Bottom)
        $this->result .= $presentation->GetAdDisclosureText("fu_ebay_results_addisclosure");

      $this->result .= "</div>"; // fu_ebay_results_container
    }
    else 
    {
      $this->result .= "<p>" . wp_kses_post(get_option('fubaby_ebayEmptySearchMsg', fuEbayDefaultText::EmptySearch())) . "</p>";
    }
  }

  protected function initListing($item)
  {
    $listingItem = new fuEbayListing();
    $listingItem->GlobalId = $this->globalId;
    $listingItem->setCurrency($item->Currency);
    $listingItem->Arrangement = $this->arrangement;
    $listingItem->PicAspect = fuPictureAspect::Freeform;
    $listingItem->parseFromFelObj($item);
  
    return $listingItem;
  }
  
  protected function createDeferredLoadingStub()
  {
    parent::createDeferredLoadingStub();

    $this->deferLoading->setup("fu_ebay_", "fu_ebay_load_getitem", esc_html__("Loading...", "fast-ebay-listings"));

    $this->deferLoading->addData([
      'fu_ebay_picwidth' => $this->picWidth,
      'fu_ebay_arrangement' => $this->arrangement,
      'fu_ebay_item' => $this->item,
      'fu_ebay_variation' => $this->variation,
    ]);

    $this->result = $this->deferLoading->createStub();    
  }
   
}

// Main AJAX entry function
function fu_ebay_load_getitem() 
{
  // Deliberately no nonce check: Read only query of data from front end and will break when page caching plugins are used.
  try
  {
    if (!isset($_POST['fu_ebay_item'])) throw new Exception(__("Item ID must be an integer.", "fast-ebay-listings"));
    $apicall = new fuEbayBrowseGetItemApiCall(sanitize_text_field(wp_unslash($_POST['fu_ebay_item'])));

    if (isset($_POST['fu_ebay_variation'])) 
      $apicall->variation = sanitize_text_field(wp_unslash($_POST['fu_ebay_variation']));
    
    if (isset($_POST['fu_ebay_picwidth'])) 
      $apicall->picWidth = intval($_POST['fu_ebay_picwidth']);
    
    if (isset($_POST['fu_ebay_customId'])) 
      $apicall->setCustomId(sanitize_text_field(wp_unslash($_POST['fu_ebay_customId'])));
    
    if (isset($_POST['fu_ebay_arrangement'])) 
      $apicall->arrangement = intval($_POST['fu_ebay_arrangement']);

    $html = $apicall->call(true);
    echo wp_kses($html, fu_inc_kses_extended_ruleset());
  } 
  catch(Error $e)
  {
    echo wp_kses_post($e->getMessage());
  }
  catch(Exception $e)
  {
    echo wp_kses_post($e->getMessage());
  }
  die();
}

add_action( 'wp_ajax_fu_ebay_load_getitem', 'fu_ebay_load_getitem' );
add_action( 'wp_ajax_nopriv_fu_ebay_load_getitem', 'fu_ebay_load_getitem' );
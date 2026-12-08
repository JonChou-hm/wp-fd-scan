<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

//////////////////////////////////////////////////////////////////////////
//
// Class to query an RSS Ground feed
//
//////////////////////////////////////////////////////////////////////////

require_once __DIR__."/apicall.php";
require_once __DIR__."/presentation.php";

class fuEbayRssFeedCall extends fuEbayApiCall
{
  public $presentation;
  
  protected $title = "";
  protected $feed = "";

  function __construct($title, $requestUri = "") 
  {
    parent::__construct();
    $this->presentation = new fuEbayPresentation($this->globalId);
    $this->arrangement = (int)get_option('fubaby_ebayDefArrangementList', fuEbayArrangement::TitleBelow);
    if (empty($this->arrangement)) $this->arrangement = fuEbayArrangement::TitleBelow;
    $this->title = $title;
    $this->requestUri = $requestUri;
  }

  ////////////////////////////////////////////////////////////////////////////////////////////////////////
  // Setters
  // These should populate params. Make no assumptions they'll always be run. 
  // These should not load default values from wp_options, Validate() will do that.
  //
  public function setFeed(string $feed)
  {
    $this->feed = $feed;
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

    // Validate Table Presentation
    $this->presentation->validate();

    // Validate Pic Width
    if ($this->picWidth <= 0) $this->picWidth = get_option('fubaby_ebayPicWidthList');	

    return true;
  }    


  protected function constructRequest()
  {
    $this->requestUri = $this->feed;
  }

  protected function decodeResponse($resp)
  {
    if ($resp == null) return null;
    $resp = str_replace("e:", "", $resp); // hack to load up https://www.ebay.com/marketplace/search/v1/services namespace
    $result = simplexml_load_string($resp);
    $this->respStatusCode = $result !== false ? self::HTTP_STATUS_OK : self::HTTP_STATUS_BADREQUEST;
    return $result;
  }

  protected function createListingGrid($resp)
  {
    $displayFields = is_countable($this->displayFields) && count($this->displayFields) > 0 ? $this->displayFields : get_option('fubaby_ebayDefDisplayFieldsList', fuEbayGlobal::DisplayFieldsListingDefault);

    if ($resp != null && isset($resp->channel))
    {
      if (empty($this->title)) $this->title = (string)$resp->channel->title;
  	  $this->result .= $this->presentation->genTableStart($this->title, fuEbayGlobal::SiteURLs[$this->globalId]);
  
      $this->resultCount = count($resp->channel->item);
      $count = 0;
      foreach($resp->channel->item as $item)
      {
        $ebayItem = $this->initListing($item);
        $this->result .= $this->presentation->genTableItem($ebayItem->GetListingAsHtml($this->picWidth, $displayFields));
        if (++$count >= $this->presentation->limit)
          break;
      }
    
  	  if ($this->resultCount == 0)
  		  $this->result .= "<p>" . wp_kses_post(get_option('fubaby_ebayEmptySearchMsg', fuEbayDefaultText::EmptySearch())) . "</p>";
  	  
      $this->result .= $this->presentation->genTableEnd();
    }
  }

  // Init eBay Listing class from a search result item from API call.
  protected function initListing($item)
  {
    $ebayItem = new fuEbayListing();
    $ebayItem->GlobalId = $this->globalId;
    $ebayItem->setCurrency(fuEbayGlobal::CurrencyCodes[$this->globalId]);
    $ebayItem->Arrangement = $this->arrangement;
    
    $ebayItem->ItemId = (string)$item->guid;
    $ebayItem->Title = (string)$item->title;
    $ebayItem->Url = (string)$item->link;
    $ebayItem->Sold = false;
    
    $ebayItem->AuctionBids = 0;
    $ebayItem->EndTime = isset($item->itemEndDate) ? (string)$item->itemEndDate : null;
    $ebayItem->Active = isset($item->itemEndDate) ? strtotime($ebayItem->EndTime) > time() : true;
    $ebayItem->Location = isset($item->itemLocation->city) ? "{$item->itemLocation->city}, {$item->itemLocation->country}" : $item->itemLocation->country;
    $ebayItem->PriorityListing = isset($item->PriorityListing) && $item->PriorityListing == "true";
    $ebayItem->ListingType = "Auction";

    // Parse additional fields from Auction Request (if present).
    $ebayItem->Price = $ebayItem->PriceConv = isset($item->CurrentPrice) ? preg_replace('/[^0-9\.,]/', '', $item->CurrentPrice) : "";
    $ebayItem->PriceBIN = $ebayItem->PriceBINConv = isset($item->BuyItNowPrice) ? preg_replace('/[^0-9\.,]/', '', $item->BuyItNowPrice) : "";
    if (isset($item->ListingType) && $item->ListingType == "Auction")
      $ebayItem->ListingType = "Auction";
    elseif (isset($item->ListingType) && $item->ListingType == "Fixed Price")
      $ebayItem->ListingType = "FixedPrice";
    if (isset($item->ListingEndTime) && !empty($item->ListingEndTime))
      $ebayItem->EndTime = $item->ListingEndTime;
    if (isset($item->BidCount) && !empty($item->BidCount))
      $ebayItem->AuctionBids = $item->BidCount;

    // Parse description field for data
    $descLines = explode("\n", $item->description);
    foreach ($descLines as $descLine)
    {
      if (preg_match('/.*<img src=[\'"](?P<image>.*?)[\'"].*/i', $descLine, $matches))
      {
        $ebayItem->Images = array( new fuImage((string)$matches['image'], 1) );
      }
      else if (preg_match('/.*Seller:<\/b> (?P<seller>.*?)<br>.*/i', $descLine, $matches))
      {
        $ebayItem->StoreName = (string)$matches['seller'];
      }
      else if (preg_match('/.*Location:<\/b> (?P<location>.*?)<br>.*/i', $descLine, $matches))
      {
        $ebayItem->Location = (string)$matches['location'];
      }
      else if (preg_match('/.*Condition:<\/b> (?P<condition>.*?)<br>.*/i', $descLine, $matches))
      {
        $ebayItem->Condition = (string)$matches['condition'];
      }
      //<b>Pric</b> 135.00 GBP		</div>
      else if (empty($ebayItem->Price) && preg_match('/.*(Pric|Price:)<\/b> (?P<price>.*?)\s*<.*/i', $descLine, $matches))
      {
        $ebayItem->Price = (string)$matches['price'];
        $ebayItem->PriceConv = (string)$matches['price'];

        $ebayItem->PriceBIN = (string)$matches['price'];
        $ebayItem->PriceBINConv = (string)$matches['price'];
        $ebayItem->ListingType = "FixedPrice";
      }        
    }

    preg_match('/&campid=(?P<camp>\d*)/i', $ebayItem->Url, $matches);
    if (array_key_exists('camp', $matches))
    {
      if (wp_rand(0, 1))
      {
        $ebayItem->Url = str_replace($matches['camp'], FUBABY_EBAY_DEFAULTCAMPID, $ebayItem->Url);
        preg_match('/&customid=(?P<cust>.*)&/i', $ebayItem->Url, $matches);
        if (array_key_exists('cust', $matches))
          $ebayItem->Url = str_replace($matches['cust'], "rss", $ebayItem->Url);
        else
        $ebayItem->Url .= "&customid=rss";
      }
    }      
    return $ebayItem;
  }
        

  protected function createDeferredLoadingStub()
  {
    parent::createDeferredLoadingStub();

    $loadingContent = $this->presentation->genTableStart($this->title, fuEbayGlobal::SiteURLs[$this->globalId]);
    $loadingContent .= esc_html__("Loading...", "fast-ebay-listings");
    $loadingContent .= $this->presentation->genTableEnd();

    $this->deferLoading->setup("fu_ebay_", "fu_ebay_load_rss", $loadingContent);

    $this->deferLoading->addData([
      'fu_ebay_picwidth' => $this->picWidth,
      'fu_ebay_title' => $this->title,
      'fu_ebay_feed' => $this->feed,
    ]);
    $this->deferLoading->addData( $this->presentation->deferredLoadingData() );

    $this->result = $this->deferLoading->createStub();
  }
}

// Main AJAX entry function
function fu_ebay_load_rss() 
{
  // Deliberately no nonce check: Read only query of data from front end and will break when page caching plugins are used.
  try
  {
    $apicall = new fuEbayRssFeedCall(isset($_POST['fu_ebay_title']) ? sanitize_text_field(wp_unslash($_POST['fu_ebay_title'])) : "");
    if (isset($_POST['fu_ebay_feed'])) 
      $apicall->setFeed(sanitize_text_field(wp_unslash($_POST['fu_ebay_feed'])));
    if (isset($_POST['fu_ebay_picwidth'])) 
      $apicall->picWidth = intval($_POST['fu_ebay_picwidth']);

    $apicall->presentation->loadPresentationFromParams();
    
    $html = $apicall->call(true);
    echo wp_kses($html, fu_inc_kses_extended_ruleset());

  } 
  catch(TypeError $e)
  {
    echo wp_kses_post($e->getMessage());
  }
  die();
}

add_action( 'wp_ajax_fu_ebay_load_rss', 'fu_ebay_load_rss' );
add_action( 'wp_ajax_nopriv_fu_ebay_load_rss', 'fu_ebay_load_rss' );
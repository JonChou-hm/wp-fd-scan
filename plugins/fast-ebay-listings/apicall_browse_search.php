<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

//////////////////////////////////////////////////////////////////////////
//
// Class to query the eBay Browse API Search function
//
//////////////////////////////////////////////////////////////////////////

require_once __DIR__."/apicall.php";
require_once __DIR__."/presentation.php";

class fuEbayBrowseSearchApiCall extends fuEbayApiCall
{
  const EBAY_LIMIT_MAX = 200;
  const EBAY_CATEGORIES_MAX = 1;

  public $presentation;
  public $isWidget = false;

  protected $title = "";
  protected $categoryIds = null;
  protected $aspectName = "";
  protected $aspectValue = "";
  protected $query = "";
  protected $buyingOptions = "";
  protected $conditionOptions = "";
  protected $sellerType = "";
  protected $sellers = null;
  protected $sortOrder = "";
  protected $searchInDesc = false;
  protected $searchLocation = fuItemLocation::Internationally;
  protected $pickupPostcode = "";
  protected $pickupRadius = 0;

  public $minPrice = -1;
  public $maxPrice = -1;
  public $minBids = -1;
  public $maxBids = -1;

  function __construct(string $title, bool $widget = false) 
  {
    parent::__construct();
    $this->presentation = new fuEbayPresentation($this->globalId);
    $this->isWidget = $widget;
    $arrangementOptionName = $this->isWidget ? 'fubaby_ebayDefArrangementWidget' : 'fubaby_ebayDefArrangementList';
    $this->arrangement = (int)get_option($arrangementOptionName, fuEbayArrangement::TitleBelow);
    $this->title = $title;
  }
  
  ////////////////////////////////////////////////////////////////////////////////////////////////////////
  // Setters
  // These should populate params. Make no assumptions they'll always be run. 
  // These should not load default values from wp_options, Validate() will do that.
  //
  public function setQuery(string $query, bool $searchInDesc = false)
  {
    $this->query = $query;
    $this->searchInDesc = $searchInDesc;
  }
  
  public function setSearchLocation(string $searchLocation)
  {
    switch ($searchLocation)
    {
      // Valid constants
      case fuItemLocation::Nationwide: 
      case fuItemLocation::Internationally: 
      case fuEbayItemLocation::Asia:
      case fuEbayItemLocation::EU: 
      case fuEbayItemLocation::NorthAmerica: 
      case fuEbayItemLocation::UKIre: 
        $this->searchLocation = $searchLocation;
        break;

      // Fallback
      default: 
        $this->searchLocation = fuItemLocation::Internationally;
    }
  }

  public function setPickupOptions(string $postcode, string $radius)
  {
    $this->pickupPostcode = $postcode;
    $this->pickupRadius = intval($radius);
  }

  // Of the form (and defaults to): <blank> - AUCTION|FIXED_PRICE|BEST_OFFER
  // See https://developer.ebay.com/api-docs/buy/static/ref-buy-browse-filters.html#buyingOptions
  public function setBuyingOptions(string $buyingOptions)
  {
    $this->buyingOptions = $buyingOptions;
  }

  // Of the form (and defaults to): <blank> - NEW|REFURB|USED
  public function setConditionOptions(string $conditionOptions)
  {
    $this->conditionOptions = $conditionOptions;
  }  
  
  // Of the form (and defaults to): <blank> - either. 
  // Can be BUSINESS or INDIVIDUAL, but not both.
  // See https://developer.ebay.com/api-docs/buy/static/ref-buy-browse-filters.html#sellerAccountTypes
  public function setSellerType(string $sellerType)
  {
    switch ($sellerType)
    {
      case fuEbaySellerType::Business: $this->sellerType = fuEbaySellerType::Business; break;
      case fuEbaySellerType::Individual: $this->sellerType = fuEbaySellerType::Individual; break;
      case fuEbaySellerType::Any: $this->sellerType = fuEbaySellerType::Any; break;
      default: $this->sellerType = "";
    }
  }

  // Comma separated list of eBay seller usernames.
  // Can take special values 'all' or 'author'.
  // Empty is assumed to be no filtering on seller/fallback to defaults
  public function setSellers(string $seller)
  {
    switch (strtolower($seller))
    {
      case "all":
        $this->sellers = array();
        break;
      case "author":
        $seller = get_the_author_meta('ebayuserid');
        // fall through
      default:  
        if (!empty($seller)) $this->sellers = explode(',', $seller);
        break;
      }
  }
  
  public function setSortOrder(string $sortOrder)
  {
    if (empty($sortOrder))
      return;
    
    if (array_key_exists($sortOrder, fuEbaySortOrder::$Labels))
      $this->sortOrder = $sortOrder;  
  }
  
  
  public function setCategories(string $category)
  {
    preg_match('/(?P<id1>\d+)(?P<name> ".*")*[,\s]*(?P<id2>[\d\s]+)*[,\s]*(?P<id3>[\d\s]+)*/', $category, $matches);
    if (isset($matches['id1']))
      $this->categoryIds = array(intval($matches['id1']));
  }
  
  public function setAspect(string $name, string $value)
  {
    $this->aspectName = urlencode($name);
    $this->aspectValue = urlencode($value);
  }

  ////////////////////////////////////////////////////////////////////////////////////////////////////////
  // Core logic
  //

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
    if ($this->picWidth <= 0) 
      $this->picWidth = get_option($this->isWidget ? 'fubaby_ebayPicWidthWidget' : 'fubaby_ebayPicWidthList', 225);	

    // Validate Limits set by Browse Item_Summary/Search API call
    if ($this->presentation->limit > fuEbayBrowseSearchApiCall::EBAY_LIMIT_MAX) 
      $this->presentation->limit = fuEbayBrowseSearchApiCall::EBAY_LIMIT_MAX;

    // Validate sorting
    if (empty($this->sortOrder)) 
      $this->sortOrder = get_option('fubaby_ebayDefSort', fuEbaySortOrder::BestMatch);

    // Validate categories
    if (is_null($this->categoryIds))
      $this->setCategories(get_option('fubaby_ebayDefCategory'));
    if (is_null($this->categoryIds))
      $this->categoryIds = array();

    if (is_countable($this->categoryIds) && count($this->categoryIds) > fuEbayBrowseSearchApiCall::EBAY_CATEGORIES_MAX)
    {
      $message = sprintf(
        /* translators: %d: max number of categories */
        __("Too many category IDs, max = %d", "fast-ebay-listings"), 
        fuEbayBrowseSearchApiCall::EBAY_CATEGORIES_MAX);
      return false;
    }
 
    // Validate query or category - one is required.
    if (empty($this->query) && is_countable($this->categoryIds) && count($this->categoryIds) == 0)
    {
      $message = __("Search query and/or category ID must be specified", "fast-ebay-listings");
      return false;
    }

    // Validate min/max prices
    $this->minPrice = floatval($this->minPrice);
    if ($this->minPrice < 0) $this->minPrice = 0;
    $this->maxPrice = floatval($this->maxPrice);
    if ($this->maxPrice < 0) $this->maxPrice = 0;
    if ($this->minPrice > 0 && $this->maxPrice > 0 && $this->minPrice > $this->maxPrice)
    {
      $message = __("Minimum price must be less than maximum price.", "fast-ebay-listings");
      return false;
    }

    // Validate min/max bids
    $this->minBids = intval($this->minBids);
    if ($this->minBids < 0) $this->minBids = 0;
    $this->maxBids = intval($this->maxBids);
    if ($this->maxBids < 0) $this->maxBids = 0;
    if ($this->minBids > 0 && $this->maxBids > 0 && $this->minBids > $this->maxBids)
    {
      $message = __("Minimum bids must be less than maximum bids.", "fast-ebay-listings");
      return false;
    }

    // Validate seller - if still null by this point, fallback to default seller.
    if (is_null($this->sellers))
    {
      $seller = get_option('fubaby_ebayDefSeller');
      $this->sellers = !empty($seller) ? explode(',', $seller) : array();
    }

    // Validate seller type, either Business or Individual, can't be both.
    if (empty($this->sellerType))
      $this->sellerType = get_option('fubaby_ebayDefSellerType', ''); // blank, use settings default.
    if ($this->sellerType != fuEbaySellerType::Business && $this->sellerType != fuEbaySellerType::Individual)
      $this->sellerType = ""; // not valid to set both, thus blank filter to set to any seller type.

    // Validate Buying Options, interection of given options with valid ones.
    $validBuyingOptions = array_intersect(
      explode("|", $this->buyingOptions),
      [fuEbayBuyingOptions::FixedPrice, fuEbayBuyingOptions::Auction, fuEbayBuyingOptions::BestOffer, fuEbayBuyingOptions::ClassifiedAd]);
    sort($validBuyingOptions);
    $this->buyingOptions = implode("|", $validBuyingOptions);

    // Validate Condition Options, interection of given options with valid ones.
    $validConditionOptions = array_intersect(
      explode("|", $this->conditionOptions),
      [fuEbayConditionOptions::New, fuEbayConditionOptions::Refurb, fuEbayConditionOptions::Used]);
    sort($validConditionOptions);
    $this->conditionOptions = implode("|", $validConditionOptions);

    // Validate Search Location
    if (!in_array($this->searchLocation, fuEbayItemLocation::MarketplaceCompat[get_option('fubaby_ebayGlobalID')]))
    {
      $message = sprintf(
        /* translators: %1$s: search location; %2$s: eBay Marketplace*/
        __('Search Location \'%1$s\' not compatible with eBay marketplace %2$s.', "fast-ebay-listings"),
        fuEbayItemLocation::$Labels[$this->searchLocation], get_option('fubaby_ebayGlobalID'));
      return false;
    }

    return true;
  }    


  protected function constructRequest()
  {
    $querySellers = is_countable($this->sellers) && count($this->sellers) > 0;

    // Don't geo-target on a retry or on queries by seller, get no results if items aren't available locally.
    if (!$this->retryFetch && 
      (!$querySellers || get_option('fubaby_ebayGeoTargetResults', fuGeoTargetting::Never) != fuGeoTargetting::NoSeller))
      $this->geoTargetGlobalId();

    // Round limit up to nearest 12 (to a max of 200). More likely to hit cache on future variations
    $querylimit = ceil($this->presentation->limit / 12) * 12;
    $querylimit = $querylimit > fuEbayBrowseSearchApiCall::EBAY_LIMIT_MAX ? fuEbayBrowseSearchApiCall::EBAY_LIMIT_MAX : $querylimit;

    $queryParams = array();

    // There must be either a query or a category. 
    if (!empty($this->query))
    {
      $queryParams["q"] = $this->query;
      $queryParams["searchInDesc"] = $this->searchInDesc;
    }

    if (is_countable($this->categoryIds) && count($this->categoryIds) > 0)
      $queryParams["categoryIds"] = implode(',', $this->categoryIds);

    // Other request params
    if (!empty($this->searchLocation))
      $queryParams["searchLocation"] = $this->searchLocation;

    if (!empty($this->pickupPostcode) && $this->pickupRadius > 0)
    {
      $queryParams["pickupPostcode"] = $this->pickupPostcode;
      $queryParams["pickupRadius"] = $this->pickupRadius;
    }

    if (!empty($this->buyingOptions))
      $queryParams["buyingOptions"] = $this->buyingOptions;
    if (!empty($this->conditionOptions))
      $queryParams["conditionOptions"] = $this->conditionOptions;
    if (!empty($this->sellerType))
      $queryParams["sellerAccountTypes"] = $this->sellerType;
    $queryParams["limit"] = $querylimit;

    if ($this->sortOrder == fuEbaySortOrder::Random)  // Random is not a real eBay sort order, use BestMatch and randoise results we get
      $queryParams["sort"] = fuEbaySortOrder::BestMatch;
    else
      $queryParams["sort"] = $this->sortOrder;
    
    if ($querySellers)
      $queryParams["sellers"] = implode("|", $this->sellers);

    if ($this->minPrice > 0)
      $queryParams["minPrice"] = $this->minPrice;
    if ($this->maxPrice > 0)
      $queryParams["maxPrice"] = $this->maxPrice;
    // Price filters will be based on default globalId, not geotargeted globalId. 
    if ($this->minPrice > 0 || $this->maxPrice > 0)
      $queryParams["priceCurrency"] = fuEbayGlobal::CurrencyCodes[ get_option('fubaby_ebayGlobalID') ];

    if ($this->minBids > 0)
      $queryParams["minBids"] = $this->minBids;
    if ($this->maxBids > 0)
      $queryParams["maxBids"] = $this->maxBids;

    $this->requestUri = $this->getEndpoint() . "search?" . http_build_query($queryParams);

    parent::constructRequest();
  }

  protected function countResults($result)
  {
    if (isset($result->data))
    {
      // Count results that we can show, either active, or inactive if configured to show them. 
      $this->resultCount = 0;
      foreach($result->data as $item)
      {
        $ebayItem = $this->initListing($item);
        if (get_option('fubaby_ebayShowEndedItems', '0') == '1' || $ebayItem->Active)
          ++$this->resultCount;
      }

      // If results are from cache and contain too few, retry request to eBay for more
      if ($this->resultFromCache && $this->resultCount < $this->presentation->limit && count($result->data) >= $this->presentation->limit)
      {
        $this->traceLog(sprintf(
          /* translators: %d: results, %d active */
          __("Insufficient active results in cache: %1\$d results, %2\$d active.", "fast-ebay-listings"),
          count($result->data),
          $this->resultCount));

        $this->retryFetch = true;
        $this->disableApiCache = true;
      }
      // If geotargeting and no results, fallback to default country 
      else if (!empty($this->globalIdFallback) && $this->globalIdFallback != $this->globalId && $this->resultCount == 0)
      {
        $this->traceLog(sprintf(
          /* translators: %s: geotargeted country, %s default country */
          __("No results from geotargeted %1\$s query, falling back to default: %2\$s.", "fast-ebay-listings"),
          $this->globalId,
          $this->globalIdFallback));

        $this->globalId = $this->globalIdFallback;
        $this->retryFetch = true;
      }      
    }
  }

  protected function createListingGrid($resp)
  {
    $displayFieldsOptionName = $this->isWidget ? 'fubaby_ebayDefDisplayFieldsWidget' : 'fubaby_ebayDefDisplayFieldsList';
    $displayFields = is_countable($this->displayFields) && count($this->displayFields) > 0 ? $this->displayFields : get_option($displayFieldsOptionName, fuEbayGlobal::DisplayFieldsListingDefault);

    if ($resp != null)
    {
  	  $this->result .= $this->presentation->genTableStart($this->title, fuEbayGlobal::SiteURLs[$this->globalId]);
  
  	  if (isset($resp->data))
  	  {
        $count = 0;

        // Shuffle results if we random sort order
        if ($this->sortOrder == fuEbaySortOrder::Random)
          shuffle($resp->data);

  		  foreach($resp->data as $item)
  		  {
          $ebayItem = $this->initListing($item);
          if (get_option('fubaby_ebayShowEndedItems', '0') != '1' && !$ebayItem->Active)
            continue;

          if ($this->presentation->slideShow == fuSlideShowStyle::CategoryGroups)
            $this->result .= $this->presentation->genTableItemIntoGroups($ebayItem->GetListingAsHtml($this->picWidth, $displayFields), $ebayItem->Categories);
          else
            $this->result .= $this->presentation->genTableItem($ebayItem->GetListingAsHtml($this->picWidth, $displayFields));

          if (++$count >= $this->presentation->limit)
            break;
  		  }
  	  }

  	  if ($this->resultCount == 0)
  		  $this->result .= "<p>" . wp_kses_post(get_option('fubaby_ebayEmptySearchMsg', fuEbayDefaultText::EmptySearch())) . "</p>";
  	  
   	  $this->result .= $this->presentation->genTableEnd();
    }      
  }

  // Init eBay Listing class from a search result item from API call.
  protected function initListing($item)
  {
    $listingItem = new fuEbayListing();
    $listingItem->GlobalId = $this->globalId;
    $listingItem->setCurrency($item->Currency);
    $listingItem->Arrangement = $this->arrangement;      
    $listingItem->parseFromFelObj($item);

    return $listingItem;
  }
        

  protected function createDeferredLoadingStub()
  {
    parent::createDeferredLoadingStub();

    $loadingContent = $this->presentation->genTableStart($this->title, fuEbayGlobal::SiteURLs[$this->globalId]);
    $loadingContent .= esc_html__("Loading...", "fast-ebay-listings");
    $loadingContent .= $this->presentation->genTableEnd();

    $this->deferLoading->setup("fu_ebay_", "fu_ebay_load_search", $loadingContent);

    $this->deferLoading->addData([
      'fu_ebay_widget' => $this->isWidget ? 1 : 0,
      'fu_ebay_picwidth' => $this->picWidth,
      'fu_ebay_arrangement' => $this->arrangement,
      'fu_ebay_title' => $this->title,
      'fu_ebay_query' => $this->query,
      'fu_ebay_searchInDesc' => $this->searchInDesc ? 1 : 0,
      'fu_ebay_searchLocation' => $this->searchLocation,
      'fu_ebay_pickupPostcode' => $this->pickupPostcode,
      'fu_ebay_pickupRadius' => $this->pickupRadius,
      'fu_ebay_sort' => $this->sortOrder,
      'fu_ebay_categoryIds' => implode(',', $this->categoryIds),
      'fu_ebay_sellers' => implode(',', $this->sellers),
      'fu_ebay_sellerType' => $this->sellerType,
      'fu_ebay_buyingOptions' => $this->buyingOptions,
      'fu_ebay_conditionOptions' => $this->conditionOptions,
      'fu_ebay_minPrice' => $this->minPrice,
      'fu_ebay_maxPrice' => $this->maxPrice,
      'fu_ebay_minBids' => $this->minBids,
      'fu_ebay_maxBids' => $this->maxBids,
    ]);
    $this->deferLoading->addData( $this->presentation->deferredLoadingData() );

    $this->result = $this->deferLoading->createStub();
  }
}

// Main AJAX entry function
function fu_ebay_load_search() 
{
  // Deliberately no nonce check: Read only query of data from front end and will break when page caching plugins are used.
  try
  {
    $apicall = new fuEbayBrowseSearchApiCall(isset($_POST['fu_ebay_title']) ? sanitize_text_field(wp_unslash($_POST['fu_ebay_title'])) : "");
    
    if (isset($_POST['fu_ebay_widget']) && boolval($_POST['fu_ebay_widget']))
      $apicall->isWidget = true;

    if (isset($_POST['fu_ebay_picwidth'])) 
      $apicall->picWidth = intval($_POST['fu_ebay_picwidth']);

    if (isset($_POST['fu_ebay_arrangement']))
      $apicall->arrangement = intval($_POST['fu_ebay_arrangement']);

    if (isset($_POST['fu_ebay_query']))
    {
      $apicall->setQuery(sanitize_text_field(wp_unslash($_POST['fu_ebay_query'])), 
                        isset($_POST['fu_ebay_searchInDesc']) && boolval($_POST['fu_ebay_searchInDesc']));
    }
    
    if (isset($_POST['fu_ebay_searchLocation'])) 
      $apicall->setSearchLocation(fu_inc_sanitize_text_in_dict_keys(wp_unslash($_POST['fu_ebay_searchLocation']), fuEbayItemLocation::$Labels, ""));

    if (isset($_POST['fu_ebay_pickupPostcode']) && isset($_POST['fu_ebay_pickupRadius'])) 
      $apicall->setPickupOptions(sanitize_text_field(wp_unslash($_POST['fu_ebay_pickupPostcode'])), intval($_POST['fu_ebay_pickupRadius']));
      
    if (isset($_POST['fu_ebay_sort'])) 
      $apicall->setSortOrder(fu_inc_sanitize_text_in_dict_keys(wp_unslash($_POST['fu_ebay_sort']), fuEbaySortOrder::$Labels, ""));

    if (isset($_POST['fu_ebay_categoryIds'])) 
      $apicall->setCategories(sanitize_text_field(wp_unslash($_POST['fu_ebay_categoryIds'])));

    if (isset($_POST['fu_ebay_sellers'])) 
      $apicall->setSellers(sanitize_text_field(wp_unslash($_POST['fu_ebay_sellers'])));

    if (isset($_POST['fu_ebay_sellerType'])) 
      $apicall->setSellerType(fu_inc_sanitize_text_in_dict_keys(wp_unslash($_POST['fu_ebay_sellerType']), fuEbaySellerType::$Labels, ""));

    if (isset($_POST['fu_ebay_buyingOptions'])) 
      $apicall->setBuyingOptions(fu_inc_sanitize_delimitedtext_in_dict_keys("|", wp_unslash($_POST['fu_ebay_buyingOptions']), array_keys(fuEbayBuyingOptions::$Labels), ""));

    if (isset($_POST['fu_ebay_conditionOptions'])) 
      $apicall->setConditionOptions(fu_inc_sanitize_delimitedtext_in_dict_keys("|", wp_unslash($_POST['fu_ebay_conditionOptions']), array_keys(fuEbayConditionOptions::$Labels), ""));

    if (isset($_POST['fu_ebay_minPrice'])) 
      $apicall->minPrice = floatval($_POST['fu_ebay_minPrice']);
    if (isset($_POST['fu_ebay_maxPrice'])) 
      $apicall->maxPrice = floatval($_POST['fu_ebay_maxPrice']);

    if (isset($_POST['fu_ebay_minBids'])) 
      $apicall->minBids = intval($_POST['fu_ebay_minBids']);
    if (isset($_POST['fu_ebay_maxBids'])) 
      $apicall->maxBids = intval($_POST['fu_ebay_maxBids']);

    if (isset($_POST['fu_ebay_customId'])) 
      $apicall->setCustomId(sanitize_text_field(wp_unslash($_POST['fu_ebay_customId'])));

    $apicall->presentation->loadPresentationFromParams();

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

add_action( 'wp_ajax_fu_ebay_load_search', 'fu_ebay_load_search' );
add_action( 'wp_ajax_nopriv_fu_ebay_load_search', 'fu_ebay_load_search' );
<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

require_once "includes/constants.inc.php";

define("FUBABY_EBAY_PLUGIN_TITLE", "Fast eBay Listings");
define("FUBABY_EBAY_PLUGIN_VER", "2.13.2");
define("FUBABY_EBAY_PLUGIN_WEBSITE", "https://www.fubaby.com/wordpress-plugins/fast-ebay-listings/");
define("FUBABY_EBAY_DEFAULTCAMPID", "5336840255");
define("FUBABY_EBAY_META_KEY_PREFIX", "ebay-");
define("FUBABY_EBAY_CALLCACHEEXPIRY", 360); // minutes (6 hrs)
define("FUBABY_EBAY_CALLCACHEEXPIRYCATEGORIES", 2880); // minutes (2 days)
define("FUBABY_EBAY_CALLCACHEEXPIRYFEEDBACK", 1440); // minutes (1 day)
define("FUBABY_EBAY_CALLCACHEEXPIRYDYNSEARCH", 2880); // minutes (2 days)
define("FUBABY_EBAY_COUNTRYQUERYPARAM", "ebay_country");
define("FUBABY_EBAY_BINLOGOIMG", "/images/bin_15x54.gif");
define("FUBABY_EBAY_BINBOLOGOIMG", "/images/logoBinBo_70x20.gif");
define("FUBABY_EBAY_MAXCOLUMNS", 8);

class fuEbayDefaultText
{
  static public function EmptySearch() { return __('No items found', "fast-ebay-listings"); }
  static public function PriorityListing() { return  __('Great Deal!', "fast-ebay-listings"); }
  static public function EbayLink() { return"&rarr; " . __('View on eBay', "fast-ebay-listings"); }
  static public function LoadMore() { return __('Load more', "fast-ebay-listings"); }
  static public function GotoTop() { return __('Go to Top', "fast-ebay-listings"); }
  static public function AdDisclosure1() { return __('Clicking a link to eBay may result in a referral commission being paid if a purchase is made.', "fast-ebay-listings"); }
  static public function AdDisclosure2() { return __('Clicking a link to eBay [or other affiliations] may result in a referral commission being paid if a purchase is made.', "fast-ebay-listings"); }
}


class fuEbayGlobal
{
   const Descriptions = array(
    'EBAY-AT' => "Austria",
    'EBAY-AU' => "Australia",
    'EBAY-BE' => "Belgium",
    'EBAY-CA' => "Canada",
    'EBAY-CH' => "Switzerland ",
    'EBAY-DE' => "Germany",
    'EBAY-ES' => "Spain",
    'EBAY-FR' => "France",
    'EBAY-GB' => "Great Britain",
    'EBAY-HK' => "Hong Kong",
    'EBAY-IE' => "Ireland",
    'EBAY-IN' => "India",
    'EBAY-IT' => "Italy",
    'EBAY-MY' => "Malaysia",
    'EBAY-NL' => "Netherlands",
    'EBAY-PH' => "Philippines ",
    'EBAY-PL' => "Poland",
    'EBAY-SG' => "Singapore",
    'EBAY-TH' => "Thailand",
    'EBAY-TW' => "Taiwan",
    'EBAY-VN' => "Vietnam",
    'EBAY-US' => "United States",
  );

  const SiteURLs = array(
    'EBAY-AT' => 'https://www.ebay.at/',
    'EBAY-AU' => 'https://www.ebay.com.au/',
    'EBAY-BE' => 'https://www.ebay.be/',
    'EBAY-CA' => 'https://www.ebay.ca/',
    'EBAY-CH' => 'https://www.ebay.ch/',
    'EBAY-DE' => 'https://www.ebay.de/',
    'EBAY-ES' => 'https://www.ebay.es/',
    'EBAY-FR' => 'https://www.ebay.fr/',
    'EBAY-GB' => 'https://www.ebay.co.uk/',
    'EBAY-HK' => 'https://www.ebay.com.hk/',
    'EBAY-IE' => 'https://www.ebay.ie/',
    'EBAY-IN' => 'https://www.ebay.in/',
    'EBAY-IT' => 'https://www.ebay.it/',
    'EBAY-MY' => 'https://www.ebay.com.my/',
    'EBAY-NL' => 'https://www.ebay.nl/',
    'EBAY-PH' => 'https://www.ebay.ph/',
    'EBAY-PL' => 'https://www.ebay.pl/',
    'EBAY-SG' => 'https://www.ebay.com.sg/',
    'EBAY-TH' => 'https://info.ebay.co.th/',
    'EBAY-TW' => 'https://www.ebay.com.tw/',
    'EBAY-VN' => 'https://www.ebay.vn/',
    'EBAY-US' => 'https://www.ebay.com/',
  );

  const Logos = array(
    'EBAY-AT' => "/DE/Right_Now_108x45.gif",
    'EBAY-AU' => "/US/Right_Now_108x45.gif",
    'EBAY-BE' => "/FR/Right_Now_108x45.gif",
    'EBAY-CA' => "/US/Right_Now_108x45.gif",
    'EBAY-CH' => "/DE/Right_Now_108x45.gif",
    'EBAY-DE' => "/DE/Right_Now_108x45.gif",
    'EBAY-CA' => "/US/Right_Now_108x45.gif",
    'EBAY-ES' => "/ES/eBay_ahora_mismo_en-_vert.png",
    'EBAY-FR' => "/FR/Right_Now_108x45.gif",
    'EBAY-GB' => "/US/Right_Now_108x45.gif",
    'EBAY-HK' => "/US/Right_Now_108x45.gif",
    'EBAY-IE' => "/US/Right_Now_108x45.gif",
    'EBAY-IN' => "/US/Right_Now_108x45.gif",
    'EBAY-IT' => "/IT/Right_Now_108x45.gif",
    'EBAY-MY' => "/US/Right_Now_108x45.gif",
    'EBAY-NL' => "/NL/Right_Now_108x45.gif",
    'EBAY-PH' => "/SU/Right_Now_108x45.gif",
    'EBAY-PL' => "/US/Right_Now_108x45.gif",
    'EBAY-SG' => "/US/Right_Now_108x45.gif",
    'EBAY-TH' => '/US/Right_Now_108x45.gif',
    'EBAY-TW' => '/US/Right_Now_108x45.gif',
    'EBAY-VN' => '/US/Right_Now_108x45.gif',
    'EBAY-US' => "/US/Right_Now_108x45.gif",
  );

  const CurrencyCodes = array(
    'EBAY-AT' => "EUR",
    'EBAY-AU' => "AUD",
    'EBAY-BE' => "EUR",
    'EBAY-CA' => "CAD",
    'EBAY-CH' => "CHF ",
    'EBAY-DE' => "EUR",
    'EBAY-ES' => "EUR",
    'EBAY-FR' => "EUR",
    'EBAY-GB' => "GBP",
    'EBAY-HK' => "HKD",
    'EBAY-IE' => "EUR",
    'EBAY-IN' => "INR",
    'EBAY-IT' => "EUR",
    'EBAY-MY' => "MYR",
    'EBAY-NL' => "EUR",
    'EBAY-PH' => "PHP ",
    'EBAY-PL' => "EUR",
    'EBAY-SG' => "SGB",
    'EBAY-TH' => 'THB',
    'EBAY-TW' => 'TWD',
    'EBAY-VN' => 'VND',
    'EBAY-US' => "USD",
  );

  const Taxonomy = array(
    'EBAY-AT' => true,
    'EBAY-AU' => true,
    'EBAY-BE' => true,
    'EBAY-CA' => true,
    'EBAY-CH' => true,
    'EBAY-DE' => true,
    'EBAY-ES' => true,
    'EBAY-FR' => true,
    'EBAY-GB' => true,
    'EBAY-HK' => true,
    'EBAY-IE' => true,
    'EBAY-IN' => true,
    'EBAY-IT' => true,
    'EBAY-MY' => true,
    'EBAY-NL' => true,
    'EBAY-PH' => true,
    'EBAY-PL' => true,
    'EBAY-SG' => true,
    'EBAY-TH' => false,
    'EBAY-TW' => false,
    'EBAY-VN' => false,
    'EBAY-US' => true,
  );

  const SiteIds = array(
    'EBAY-AT'=> 16,
    'EBAY-AU' => 15,
    'EBAY-BE' => 23,
    'EBAY-CA' => 2,
    'EBAY-CH' => 193,
    'EBAY-DE' => 77,
    'EBAY-ES' => 186,
    'EBAY-FR' => 71,
    'EBAY-GB' => 3,
    'EBAY-HK' => 201,
    'EBAY-IE' => 205,
    'EBAY-IN' => 203,
    'EBAY-IT' => 101,
    'EBAY-MY' => 207,
    'EBAY-NL' => 146,
    'EBAY-PH' => 211,
    'EBAY-PL' => 212,
    'EBAY-SG' => 216,
    'EBAY-TH' => 0, // not valid
    'EBAY-TW' => 0, // not valid
    'EBAY-VN' => 0, // not valid
    'EBAY-US' => 0
  );

  const RotationIds = array(
    'EBAY-AT' => "5221-53469-19255-0",
    'EBAY-AU' => "705-53470-19255-0",
    'EBAY-BE' => "1553-53471-19255-0",
    'EBAY-CA' => "706-53473-19255-0",
    'EBAY-CH' => "5222-53480-19255-0",
    'EBAY-DE' => "707-53477-19255-0",
    'EBAY-ES' => "1185-53479-19255-0",
    'EBAY-FR' => "709-53476-19255-0",
    'EBAY-GB' => "710-53481-19255-0",
    'EBAY-HK' => "",
    'EBAY-IE' => "5282-53468-19255-0",
    'EBAY-IN' => "",
    'EBAY-IT' => "724-53478-19255-0",
    'EBAY-MY' => "",
    'EBAY-NL' => "1346-53482-19255-0",
    'EBAY-PH' => "",
    'EBAY-PL' => "4908-226936-19255-0",
    'EBAY-SG' => "",
    'EBAY-TH' => "",
    'EBAY-TW' => "",
    'EBAY-VN' => "",
    'EBAY-US' => "711-53200-19255-0"
  );

  // Default display fields for eBay
  const DisplayFieldsListingDefault = [
    fuDisplayFields::Title, 
    fuDisplayFields::Image, 
    fuDisplayFields::Price, 
    fuDisplayFields::Bids, 
    fuDisplayFields::EndTime, 
    fuDisplayFields::Store, 
    fuDisplayFields::Location, 
    fuDisplayFields::VisitLink
  ];
  const DisplayFieldsItemDefault = [
    fuDisplayFields::Title, 
    fuDisplayFields::Image, 
    fuDisplayFields::Price, 
    fuDisplayFields::Bids, 
    fuDisplayFields::EndTime, 
    fuDisplayFields::Store, 
    fuDisplayFields::Feedback, 
    fuDisplayFields::Location, 
    fuDisplayFields::VisitLink
  ];
}

class fuEbayItemLocation extends fuItemLocation
{
  const Asia = "ASIA";
  const EU = "EUROPEAN_UNION";
  const NorthAmerica = "NORTH_AMERICA";
  const UKIre = "UK_AND_IRELAND";
  
  const MarketplaceCompat = array(
    'EBAY-AT' => [fuItemLocation::Nationwide, fuItemLocation::Internationally, fuEbayItemLocation::EU],
    'EBAY-AU' => [fuItemLocation::Nationwide, fuItemLocation::Internationally],
    'EBAY-BE' => [fuItemLocation::Nationwide, fuItemLocation::Internationally, fuEbayItemLocation::EU],
    'EBAY-CA' => [fuItemLocation::Nationwide, fuItemLocation::Internationally, fuEbayItemLocation::NorthAmerica],
    'EBAY-CH' => [fuItemLocation::Nationwide, fuItemLocation::Internationally, fuEbayItemLocation::EU],
    'EBAY-DE' => [fuItemLocation::Nationwide, fuItemLocation::Internationally, fuEbayItemLocation::EU],
    'EBAY-ES' => [fuItemLocation::Nationwide, fuItemLocation::Internationally, fuEbayItemLocation::EU],
    'EBAY-FR' => [fuItemLocation::Nationwide, fuItemLocation::Internationally, fuEbayItemLocation::EU],
    'EBAY-GB' => [fuItemLocation::Nationwide, fuItemLocation::Internationally, fuEbayItemLocation::EU],
    'EBAY-HK' => [fuItemLocation::Nationwide, fuItemLocation::Internationally, fuEbayItemLocation::Asia],
    'EBAY-IE' => [fuItemLocation::Nationwide, fuItemLocation::Internationally, fuEbayItemLocation::EU, fuEbayItemLocation::UKIre],
    'EBAY-IN' => [fuItemLocation::Nationwide, fuItemLocation::Internationally],
    'EBAY-IT' => [fuItemLocation::Nationwide, fuItemLocation::Internationally, fuEbayItemLocation::EU],
    'EBAY-MY' => [fuItemLocation::Nationwide, fuItemLocation::Internationally],
    'EBAY-NL' => [fuItemLocation::Nationwide, fuItemLocation::Internationally, fuEbayItemLocation::EU],
    'EBAY-PH' => [fuItemLocation::Nationwide, fuItemLocation::Internationally],
    'EBAY-PL' => [fuItemLocation::Nationwide, fuItemLocation::Internationally, fuEbayItemLocation::EU],
    'EBAY-SG' => [fuItemLocation::Nationwide, fuItemLocation::Internationally, fuEbayItemLocation::Asia],
    'EBAY-TH' => [fuItemLocation::Nationwide, fuItemLocation::Internationally],
    'EBAY-TW' => [fuItemLocation::Nationwide, fuItemLocation::Internationally],
    'EBAY-VN' => [fuItemLocation::Nationwide, fuItemLocation::Internationally],
    'EBAY-US' => [fuItemLocation::Nationwide, fuItemLocation::Internationally, fuEbayItemLocation::NorthAmerica],
  );

  public static $Labels;
}
 

/////////////////////////////////////////////////////////////////////////


class fuEbaySortOrder 
{
  const BestMatch = "BestMatch";
  const CurrentPriceHighest = "CurrentPriceHighest";
  const DistanceNearest = "DistanceNearest";
  const EndTimeSoonest = "EndTimeSoonest";
  const PricePlusShippingHighest = "PricePlusShippingHighest";
  const PricePlusShippingLowest = "PricePlusShippingLowest";
  const StartTimeNewest = "StartTimeNewest";
  const Random = "Random";

  public static $Labels;
  static public function init() 
  {
    self::$Labels = array(
      self::BestMatch => __("Best Match", "fast-ebay-listings"),
      self::CurrentPriceHighest => __("Highest Price First", "fast-ebay-listings"),
      self::DistanceNearest => __("Nearest First", "fast-ebay-listings"),
      self::EndTimeSoonest => __("Ending Soonest", "fast-ebay-listings"),
      self::PricePlusShippingHighest => __("Highest Price + P&P First", "fast-ebay-listings"),
      self::PricePlusShippingLowest => __("Lowest Price + P&P First", "fast-ebay-listings"),
      self::StartTimeNewest => __("Newest First", "fast-ebay-listings"),
      self::Random => __("Randomized", "fast-ebay-listings"),
    );
  }
}

class fuEbayArrangement
{
  const TitleBelow = 0;
  const TitleTop = 1;
  const ImageLeft = 2;
}

class fuEbayBuyingOptions
{
  const FixedPrice = "FIXED_PRICE";
  const Auction = "AUCTION";
  const BestOffer = "BEST_OFFER";
  const ClassifiedAd = "CLASSIFIED_AD";
  
  public static $Labels;
  static public function init() 
  {
    self::$Labels = array(
      self::FixedPrice => __("Fixed Price", "fast-ebay-listings"),
      self::Auction => __("Auction", "fast-ebay-listings"),
      self::BestOffer => __("Best Offer", "fast-ebay-listings")
    );
  }
}

class fuEbayConditionOptions
{
  const New = "NEW";
  const Refurb = "REFURB";
  const Used = "USED";
  
  public static $Labels;
  static public function init() 
  {
    self::$Labels = array(
      self::New => __("New", "fast-ebay-listings"),
      self::Refurb => __("Refurbished", "fast-ebay-listings"),
      self::Used => __("Used", "fast-ebay-listings")
    );
  }
}

class fuEbaySellerType
{
  const Any = "BUSINESS|INDIVIDUAL";
  const Business = "BUSINESS";
  const Individual = "INDIVIDUAL";
  
  public static $Labels;
  static public function init() 
  {
    self::$Labels = array(
      self::Any => __("Any", "fast-ebay-listings"),
      self::Business => __("Business", "fast-ebay-listings"),
      self::Individual => __("Individual", "fast-ebay-listings")
    );
  }
}

class fuEbayFeedbackRatingDetails
{
  public static $Labels;
  static public function init() 
  {
    self::$Labels = array(
      "ItemAsDescribed" => __("Item as described", "fast-ebay-listings"),
      "Communication" => __("Communication", "fast-ebay-listings"),
      "ShippingTime" => __("Despatch time", "fast-ebay-listings"),
      "ShippingAndHandlingCharges" => __("Postage", "fast-ebay-listings")
    );
  }
}


////////////////////////////////////////////////////////////////////////////////////////////////////////
// Init constants and textdomain has been loaded
function fu_ebay_init_constants()
{
  //////////////////////////////////////////////////////////////////////////
  // Localise included constants.
  fuColourStyle::$Labels = array(
    fuColourStyle::Default => __("Site default", "fast-ebay-listings"),
    fuColourStyle::White => __("Black text on white background", "fast-ebay-listings"),
    fuColourStyle::Black => __("White text on black background", "fast-ebay-listings"),
  );

  fuSlideShowStyle::$Labels = array(
    fuSlideShowStyle::None => __("None", "fast-ebay-listings"),
    fuSlideShowStyle::Manual => __("Manual", "fast-ebay-listings"),
    fuSlideShowStyle::Auto => __("Automatic Slideshow", "fast-ebay-listings"),
    fuSlideShowStyle::LoadMore => __("'Load More' button", "fast-ebay-listings"),
    //fuSlideShowStyle::InfiniteScroll => __("Infinite Scroll", "fast-ebay-listings"),
    fuSlideShowStyle::CategoryGroups => __("List Grouped by Category", "fast-ebay-listings"),
  );

  fuPictureAspect::$Labels = array(
    fuPictureAspect::Freeform => __("Freeform", "fast-ebay-listings"),
    fuPictureAspect::Square => __("Square", "fast-ebay-listings"),
    fuPictureAspect::FourThree => __("4:3", "fast-ebay-listings"),
  );

  fuPictureAspect::$Labels = array(
    fuPictureAspect::Freeform => __("Freeform", "fast-ebay-listings"),
    fuPictureAspect::Square => __("Square", "fast-ebay-listings"),
    fuPictureAspect::FourThree => __("4:3", "fast-ebay-listings"),
  );

  fuSubStates::$Labels = array(
    fuSubStates::Unsubscribed => __("Unsubscribed", "fast-ebay-listings"),
    fuSubStates::Expired => __("Expired", "fast-ebay-listings"),
    fuSubStates::GracePeriod => __("Grace Period", "fast-ebay-listings"),
    fuSubStates::Subscriber => __("Subscriber", "fast-ebay-listings"),
  );

  fuAdDisclosurePlacement::$Labels = array(
    fuAdDisclosurePlacement::None => __("No ad disclosure [Subscribers Only]", "fast-ebay-listings"),
    fuAdDisclosurePlacement::PageTop => __("Top of each page", "fast-ebay-listings"),
    fuAdDisclosurePlacement::Top => __("Top of each block/shortcode/widget", "fast-ebay-listings"),
    // Deprecated options below.  EPN network agreement no longer allows ad disclosure placement at the bottom of blocks or pages.
    //fuAdDisclosurePlacement::Bottom => __("Below each block/shortcode/widget", "fast-ebay-listings"),
    //fuAdDisclosurePlacement::PageBottom => __("Bottom of each page", "fast-ebay-listings"),
  );

  fuDeferedLoading::$Labels = array(
    fuDeferedLoading::Always => __("Always", "fast-ebay-listings"),
    fuDeferedLoading::NotCached => __("When not cached", "fast-ebay-listings"),
    fuDeferedLoading::Never => __("Never", "fast-ebay-listings"),
  );

  fuGeoTargetting::$Labels = array(
    fuGeoTargetting::Never => __("Never", "fast-ebay-listings"),
    fuGeoTargetting::NoSeller => __("When no seller filters", "fast-ebay-listings"),
    fuGeoTargetting::Always => __("Always", "fast-ebay-listings"),
  );
  
  fuEbayItemLocation::$Labels = array(
    fuItemLocation::Nationwide => __("Nationwide", "fast-ebay-listings"),
    fuItemLocation::Internationally => __("Internationally", "fast-ebay-listings"),
    fuEbayItemLocation::Asia => __("Asia", "fast-ebay-listings"),
    fuEbayItemLocation::EU => __("European Union", "fast-ebay-listings"),
    fuEbayItemLocation::NorthAmerica => __("North America", "fast-ebay-listings"),
    fuEbayItemLocation::UKIre => __("UK & Ireland", "fast-ebay-listings"),
  );
  
  fuDisplayFields::$Labels = array(
    fuDisplayFields::Title => __("Title", "fast-ebay-listings"),
    fuDisplayFields::ShortDesc => __("Short Description", "fast-ebay-listings"),
    fuDisplayFields::Image => __("Image", "fast-ebay-listings"),
    fuDisplayFields::Price => __("Price", "fast-ebay-listings"),
    fuDisplayFields::Bids => __("Bids", "fast-ebay-listings"),
    fuDisplayFields::EndTime => __("End Time", "fast-ebay-listings"),
    fuDisplayFields::Feedback => __("Feedback", "fast-ebay-listings"),
    fuDisplayFields::Location => __("Location", "fast-ebay-listings"),
    fuDisplayFields::Seller => __("Seller", "fast-ebay-listings"),
    fuDisplayFields::Store => __("Store", "fast-ebay-listings"),
    fuDisplayFields::Condition => __("Condition", "fast-ebay-listings"),
    //fuDisplayFields::VisitLink => __("Link to eBay", "fast-ebay-listings"),
  ); 

  fuEbaySortOrder::init();
  fuEbayBuyingOptions::init();
  fuEbayConditionOptions::init();
  fuEbaySellerType::init();
  fuEbayFeedbackRatingDetails::init();
}
add_action('init', 'fu_ebay_init_constants');
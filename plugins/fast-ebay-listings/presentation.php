<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

require_once __DIR__."/includes/presentation.inc.php";

//////////////////////////////////////////////////////////////////////////
//
// Handle presentation of apicall results
//
//////////////////////////////////////////////////////////////////////////

////////////////////////////////////////////////////////////////////////////////////////////////////////
// fuEbayPresentation class
// Manage the presentation of many eBay items in a table and slideshow.
//
class fuEbayPresentation extends fuPresentation
{
  protected string $globalId = "";

  public function __construct(string $globalId)
  {
    parent::__construct("fubaby_ebay", "fu_ebay_");
    $this->globalId = $globalId;

    $this->loadMoreText = get_option('fubaby_ebayLoadMoreButtonText', fuEbayDefaultText::LoadMore());
    $this->gotoTopText = fuEbayDefaultText::GotoTop();
  }


  ////////////////////////////////////////////////////////////////////////////////////////////////////////
  // Overrides for logic tied to specific plugin config.

  // Overide to return a mandatory 'Right Now on eBay' logo to display in Table title bar. 
  protected function getLogo(string $searchUrl) : string
  {
    $result = fuEbayUtils::GetRightNowLogoHtml($this->globalId, $searchUrl);
    $result .= "&nbsp;";
    return $result;
  }

  public function GetFELLinkHtml() : string
  {
    if (get_option('fubaby_ebayDisplayFELLink', '0') != '1')
      return "";

    $result = "<div class=\"{$this->cssPrefix}fel_link\">";
    $result .= __("Powered by ", "fast-ebay-listings");
    $result .= "<a href=\"" . esc_url(FUBABY_EBAY_PLUGIN_WEBSITE) . "\" target=\"_blank\">";
    $result .= "WordPress eBay Plugin - " . FUBABY_EBAY_PLUGIN_TITLE;
    $result .= "</a></div>";
    return $result;
  }  
    
  public function GetAdDisclosureText($cssClass = 'fu_ebay_results_addisclosure'): string
  {
    $adDisclosureText = get_option('fubaby_ebayAdDisclosureText', '');
    if (!empty($adDisclosureText))
    {
      return "<div class=\"" . esc_attr($cssClass) . "\" style=\"display:block !important;opacity:1 !important\">" . esc_html($adDisclosureText) . "</div>";
    }
    return "";
  }
}

 
////////////////////////////////////////////////////////////////////////////////////////////////////////
// fuEbayUtils
// Static class of helper methods
//
class fuEbayUtils extends fuUtils
{
  // Must point to eBay per guidelines. See: https://developer.ebay.com/promote/logos#2
  public static function GetRightNowLogoHtml(string $globalid, string $url = "http://www.ebay.com"): string
  {
    // Build up eBay URL with EPN attributes.
    $logoUrl = plugins_url(basename(__DIR__) .  fuEbayGlobal::Logos[$globalid]);

    if (strstr($url, "campid=") === false)
    {
      $campaignId = trim(get_option('fubaby_ebayCampaignID'));
      $referenceId = trim(get_option('fubaby_ebayDefCustomID'));
      if (empty($campaignId) || preg_match_all("/[0-9]/", $campaignId) != 10)
      {
        $campaignId = FUBABY_EBAY_DEFAULTCAMPID;
        $referenceId = "fel_rightnow";
      }

      $queryParams = array(
        "mkcid" => "1", // EPN
        "mkrid" => fuEbayGlobal::RotationIds[$globalid],
        "siteid" => fuEbayGlobal::SiteIds[$globalid],
        "campid" => $campaignId,
        "customid" => $referenceId,
        "toolid" => "10049",  // Browse API Tool ID
        "mkevt" => "1", // Click
      );
      $url .= "?" . http_build_query($queryParams);
    }

    $target = get_option('fubaby_ebayNewWindow', 1) == 1 ? "target=\"_blank\"" : "";
    $result = "<a href=\"" . esc_url($url) . "\" class=\"fu_ebay\" style=\"display:inline !important;\" rel=\"nofollow\" {$target}>";
    $result .= "<img src=\"" . esc_url($logoUrl) . "\" style=\"border:0;display:inline-block !important;\" width=\"108\" height=\"45\" alt=\"" . esc_attr__("Right Now on eBay", "fast-ebay-listings") . "\"/>";
    $result .= "</a>";
    return $result;
  }
  
  public static function GetBINLogoHtml(): string
  {
    switch (substr(get_locale(), 0, 2))
    {
      case 'nl': case 'fr': case 'de': case 'it': case 'es':
        return "<div class=\"fu_ebay_buyingformat\">" . esc_html__("Buy it Now", "fast-ebay-listings") . "</div>";
      default:
        $logoUrl = plugins_url(basename(__DIR__) .  FUBABY_EBAY_BINLOGOIMG);
        return " <img src=\"" . esc_url($logoUrl) . "\" class=\"fu_ebay_binlogo\" width=\"54\" height=\"15\" alt=\"" . esc_attr__("Buy it Now", "fast-ebay-listings") . "\"/>";   
    }
  }
  
  public static function GetBINBestOfferLogoHtml(): string
  {
    $logoUrl = plugins_url(basename(__DIR__) .  FUBABY_EBAY_BINBOLOGOIMG);
    return " <img src=\"" . esc_url($logoUrl) . "\" class=\"fu_ebay_binlogo\" width=\"70\" height=\"20\" alt=\"" . esc_attr__("Buy it Now or Best Offer", "fast-ebay-listings") . "\"/>";   
  }
}

function fu_ebay_addisclosuretext($content) 
{
  if( is_single())
  {
    $presentation = new fuEbayPresentation("EBAY_US");
    switch (get_option('fubaby_ebayAdDisclosurePlacement', fuAdDisclosurePlacement::None))
    {
      case fuAdDisclosurePlacement::PageTop:
        $content = $presentation->GetAdDisclosureText('fu_ebay_content_addisclosure') . $content;
        break;
      case fuAdDisclosurePlacement::PageBottom:
        $content = $content . $presentation->GetAdDisclosureText('fu_ebay_content_addisclosure');
        break;
    }
  }
  return $content;
}
add_filter( 'the_content', 'fu_ebay_addisclosuretext', 99 );

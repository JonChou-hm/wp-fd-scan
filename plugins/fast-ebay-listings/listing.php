<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

//////////////////////////////////////////////////////////////////////////
//
// Class to store a single ebay listing
//
//////////////////////////////////////////////////////////////////////////

require_once __DIR__."/utilities.php";
require_once __DIR__."/includes/listing.inc.php";



class fuEbayListing extends fuListing
{  
  public function __construct()
  {
    parent::__construct("fubaby_ebay", "fu_ebay_");

    // Set properties from current text domain
    $this->extLinkClass = "fu_ebay";
    $this->linkText = get_option('fubaby_ebayLinkText', fuEbayDefaultText::EbayLink());
    $this->linksInNewWindow = get_option('fubaby_ebayNewWindow', 1) == 1;

    // translators: %s: duration of time left */
    $this->endsInText = __("Ends in %s", "fast-ebay-listings");
    // translators: %s: date sale ended */
    $this->endedText = __("Ended %s", "fast-ebay-listings");  
  }  

  protected function GetListingContent(int $picWidth, array $displayFields)
  { 
    $results = "";

    // Display of the 'Right now on eBay' logo is mandatory as per eBay T&Cs
    if ( in_array(fuDisplayFields::CompanyLogo, $displayFields) )
    {
      $blockElement = "div";
      if ( ($this->Arrangement & fuEbayArrangement::ImageLeft) == 0 || $this->Arrangement == fuEbayArrangement::ImageLeft)
        $blockElement = "h6";
      $results .= "<{$blockElement} class=\"fu_ebay_listing_rightnowonebay\" style=\"display: block !important;\">" . fuEbayUtils::GetRightNowLogoHtml($this->GlobalId, $this->Url) ."</{$blockElement}>\n";
    }
    
    // Not top title
    if ( in_array(fuDisplayFields::Title, $displayFields) && ($this->Arrangement & fuEbayArrangement::TitleTop) == 0 )		
      $results .= "<h6 class=\"fu_ebay_title\">" . fuEbayUtils::GetExtLink($this->Url, "{$this->linkText}: {$this->Title}", $this->linksInNewWindow, esc_html($this->Title), $this->extLinkClass) ."</h6>\n";

    // Condition
    if ( in_array(fuDisplayFields::Condition, $displayFields) && $this->Condition != null)
      $results .= "<div class=\"fu_ebay_condition\">" . esc_html(__("Condition", "fast-ebay-listings") . ": " . $this->Condition) . "</div>\n";
          
    // Price
    if ( in_array(fuDisplayFields::Price, $displayFields) )
    {
      $priceStatus = "fu_ebay_priceactive";
      if ( !$this->Active ) 
      {
        $priceStatus = $this->Sold ? "fu_ebay_pricesold" : "fu_ebay_priceunsold";
      }			
      
      $pricePriority = "";
      $priorityText = get_option('fubaby_ebayPriorityListingText', fuEbayDefaultText::PriorityListing());
      if ( $this->PriorityListing && !empty($priorityText) )
      {
        $pricePriority = "<span class=\"fu_ebay_prioritylistingtext\">".esc_html($priorityText)."</span> ";
      }

      $results .= "<div class=\"{$priceStatus}\">";
      $results .=  $pricePriority . $this->GetPrice($this->Currency, $this->PriceConv);
      $results .= "</div>\n";

      if ( $this->Sold )
        $results .= "&nbsp;<div class=\"fu_ebay_soldtext\">" . esc_html__("Sold", "fast-ebay-listings") . "</div>\n";

      // Fixed Sale/Shop BIN images.
      if ( $this->ListingType == "FixedPrice" || $this->ListingType == "StoreInventory" )
      {
        $results .= $this->BINBestOffer ? fuEbayUtils::GetBINBestOfferLogoHtml() : fuEbayUtils::GetBINLogoHtml();
      }
      
      // Fixed Sale/Shop BIN images.
      if ( $this->ListingType == "Classified" )
      {
        $results .= "&nbsp;<div class=\"fu_ebay_classifiedtext\">" . esc_html__("Classified&nbsp;Ad", "fast-ebay-listings") . "</div>\n";
      }
      
      // Bids
      if ( in_array(fuDisplayFields::Bids, $displayFields) )
      {
        if ( $this->ListingType == "Auction" || $this->ListingType == "AuctionWithBIN" )
          $results .= "&nbsp;<div class=\"fu_ebay_bids\">(" . esc_html($this->AuctionBids . " " . _n("bid", "bids", (int)$this->AuctionBids, "fast-ebay-listings")) . ")</div>\n";
      }
      
      // Auctions with an additional BIN price.
      if ( $this->ListingType == "AuctionWithBIN" )
      {
        $results .= "\n<div class=\"fu_ebay_pricebin\">";
        $results .=  $this->GetPrice($this->Currency, $this->PriceBINConv);
        $results .= "</div>\n";
        $results .= $this->BINBestOffer ? fuEbayUtils::GetBINBestOfferLogoHtml() : fuEbayUtils::GetBINLogoHtml();
      }
    }

    // Auction End Time.
    if ( in_array(fuDisplayFields::EndTime, $displayFields) && $this->EndTime != null)
      $results .= "<div class=\"fu_ebay_endtime\">" . esc_html($this->GetEndTime()) . "</div>\n";

    // StoreName
    if ( in_array(fuDisplayFields::Store, $displayFields) && !empty($this->StoreName) )
     $results .= "<div class=\"fu_ebay_storename\">" . esc_html__("Shop", "fast-ebay-listings") . ": " . esc_html($this->StoreName) . "</div>\n";    

    // SellerName
    if ( in_array(fuDisplayFields::Seller, $displayFields) && !empty($this->SellerName) )
      $results .= "<div class=\"fu_ebay_storename\">" . esc_html__("Seller", "fast-ebay-listings") . ": " . esc_html($this->SellerName) . "</div>\n";    
  
    // Seller feedback.
    if ( in_array(fuDisplayFields::Feedback, $displayFields) && $this->Feedback != null )
      $results .= "<div class=\"fu_ebay_feedback\">" . esc_html__("Seller Feedback", "fast-ebay-listings") . ": " . intval($this->Feedback) . " (" . $this->FeedbackPercent . "%)</div>\n";    
    
    // Location
    if ( in_array(fuDisplayFields::Location, $displayFields) && !empty($this->Location) )
      $results .= "<div class=\"fu_ebay_location\">" . esc_html__("Location", "fast-ebay-listings") . ": " . esc_html($this->Location) . "</div>\n";

    return $results;
  }
}

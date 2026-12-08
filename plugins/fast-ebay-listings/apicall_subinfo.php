<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

//////////////////////////////////////////////////////////////////////////
//
// Class to query sub info
//
//////////////////////////////////////////////////////////////////////////

require_once __DIR__."/apicall.php";

class fuEbaySubInfoApiCall extends fuEbayApiCall
{ 
  protected $adminNotice = "";
  protected $isSubscriber = false;


  function __construct() 
  {
    parent::__construct();
  }

  public function getAdminNotice() : string { return $this->adminNotice; }

  public function isSubscriber() : bool { return $this->isSubscriber; }

  protected function isUserAgentABot(): bool { return false; }


  protected function constructRequest()
  {
    $this->requestUri = $this->getEndpoint() . "subinfo?id=1";
    parent::constructRequest();
    $this->callCacheExpiry = 1440; // 1 day
  }

  // Override fetch, don't bother querying subinfo if subkey is empty
  protected function fetch()
  {
    $subkey = get_option('fubaby_ebaySubscriptionKey');
    if (!empty($subkey))
    {
      return parent::fetch();
    }
    $this->respStatusCode = self::HTTP_STATUS_OK;
    return null;
  }

  protected function createListingGrid($resp)
  {
    $subInfo = !is_null($resp) && isset($resp->sub) ? $resp->sub : null;

    $this->result .= "<p>";
    $this->result .= sprintf(
      /* translators: %s: status */
      esc_html__("Subscription Status: %s", "fast-ebay-listings"),
      fuSubStates::$Labels[ $subInfo != null ? $subInfo->state : fuSubStates::Unsubscribed ]);

    if ($subInfo == null || $subInfo->state == fuSubStates::Unsubscribed)
    {
      $subscriptionKey = get_option('fubaby_ebaySubscriptionKey');
      if (!empty($subscriptionKey))
        $this->result .= " - <span style=\"color: red;\">" . esc_html__("Subscription Key / Domain not recognized", "fast-ebay-listings") . "</span>";

      $this->result .= "<br/><a href=\"" . esc_url(FUBABY_EBAY_PLUGIN_WEBSITE) . "fast-ebay-listings-premium-subscription/\" target=\"_blank\">";
      $this->result .= esc_html__("Click here for more information on premium subscription benefits and pricing.", "fast-ebay-listings");
      $this->result .= "</a>";
      $this->result .= "</p>";
    }
    else
    {
      $expiry = date_i18n("F j, Y", strtotime($subInfo->expiry));
      if ($subInfo->daysLeft >= 0)
      {
        $this->result .= " - ";
        $this->result .= sprintf(
          /* translators: %s: expiry date */
          esc_html__("expires: %s", "fast-ebay-listings"),
          $expiry);
      }
      else
      {
        $this->result .= " - <span style=\"color: red;\">";
        $this->result .= sprintf(
          /* translators: %s: expired date */
          esc_html__("expired: %s", "fast-ebay-listings"),
          $expiry);
        $this->result .= "</span>";

        $this->adminNotice .= FUBABY_EBAY_PLUGIN_TITLE . " - ";
        $this->adminNotice .= sprintf(
          /* translators: %s: expired date */
          __(" Your subscription expired on: %s", "fast-ebay-listings"),
          $expiry) . ". ";
          $this->adminNotice .= __("Please renew to continue earning from 100% of eBay links on your site.", "fast-ebay-listings");
      }
      $this->result .= "</p>";

      // Display all domains associated.
      if (isset($subInfo->allDomains))
      {
        $this->result .= "<p><strong>" . esc_html__("All domains linked to subscription", "fast-ebay-listings") . "</strong></p>";
        $this->result .= "<ol>";
        foreach ($subInfo->allDomains as $domain)
        {
          $this->result .= "<li>" . esc_html($domain) . "</li>";
        }
        $this->result .= "</ol>";
      }

      if ($subInfo != null)
        $this->isSubscriber = $subInfo->state == fuSubStates::Subscriber || $subInfo->state == fuSubStates::GracePeriod;
    } 
  }

  protected function createDeferredLoadingStub()
  {
    fuUtils::ErrorLog(FUBABY_EBAY_PLUGIN_TITLE . ": fuEbaySubInfoApiCall.createDeferredLoadingStub() Unsupported function");
  }
}

////////////////////////////////////////////////////////////////////////////////////////////////////////
// Global Subscriber Info object  
$g_fuSubInfoApiCall = null;


////////////////////////////////////////////////////////////////////////////////////////////////////////
// Show a notice to anyone with an expired licence.

function fu_ebay_display_sub_expiry_notice() 
{
  global $g_fuSubInfoApiCall;
  $adminNotice = $g_fuSubInfoApiCall->getAdminNotice();

  // Check if expired and if notice has been dismissed...
  if ( !empty($adminNotice) && !get_option('fu_ebayDismissedSubExpiry', FALSE ) ) 
  { 
    // Added the class "notice-fu-subexpired" so jQuery pick it up and pass via AJAX,
    // and added "data-notice" attribute in order to track multiple / different notices
    // multiple dismissible notice states
    echo '<div class="notice notice-error notice-fu-admin is-dismissible" ';
    echo 'data-notice="SubExpiry" data-nonce="'.esc_js(wp_create_nonce("fu_ebay_admin_notice")).'">';
    echo '<p>' . esc_html($adminNotice) . '</p>';
    echo '</div>';
  }
}
add_action( 'admin_notices', 'fu_ebay_display_sub_expiry_notice' );

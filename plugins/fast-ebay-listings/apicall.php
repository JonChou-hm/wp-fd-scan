<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

//////////////////////////////////////////////////////////////////////////
//
// Class to query the eBay API
//  Base class for all ebay api calls.
//
//////////////////////////////////////////////////////////////////////////

require_once __DIR__."/constants.php";
require_once __DIR__."/utilities.php";
require_once __DIR__."/includes/apicall.inc.php";

  
abstract class fuEbayApiCall extends fuApiCall
{
  // eBay specific properties
  protected string $customId = '';

  function __construct() 
  {    
    parent::__construct(FUBABY_EBAY_PLUGIN_TITLE,'fubaby_ebay');

    $this->globalId = get_option('fubaby_ebayGlobalID');
  }

  /**
   * @param string $customId - the EPN reference ID. 
   */
  public function setCustomId(string $customId)
  {
    $this->customId = $customId;
  }

  /**
   * @return string hash string of the apicall, a key used for caching.
   */
  protected function getCallHash(): string
  {
    return "fuEbay_" . md5($this->requestUri);
  }

  /** 
   * Geo-target eBay results to visitor's country. Requires CloudFlare GeoTargeting.
   */
  protected function geoTargetGlobalId()
  {
    // Must have CloudFlare or test query params to proceed and must have have GeoTargetting enabling. 
    if (!isset($_SERVER["HTTP_CF_IPCOUNTRY"]) && !isset($_REQUEST[FUBABY_EBAY_COUNTRYQUERYPARAM]))
      return;

    if (get_option('fubaby_ebayGeoTargetResults', fuGeoTargetting::Never) == fuGeoTargetting::Never)
      return;

    if (isset($_SERVER["HTTP_CF_IPCOUNTRY"]))
      $clientGlobalId = "EBAY-" . strtoupper(sanitize_text_field(wp_unslash($_SERVER["HTTP_CF_IPCOUNTRY"])));

    // manual override of eBay country
    if (isset($_REQUEST[FUBABY_EBAY_COUNTRYQUERYPARAM]) && !empty($_REQUEST[FUBABY_EBAY_COUNTRYQUERYPARAM]))
      $clientGlobalId = "EBAY-" . strtoupper(sanitize_text_field(wp_unslash($_REQUEST[FUBABY_EBAY_COUNTRYQUERYPARAM])));

    if (!empty(fu_inc_sanitize_text_in_dict_keys($clientGlobalId, fuEbayGlobal::Descriptions, "")))
    {
      $this->globalIdFallback = $this->globalId;
      $this->globalId = $clientGlobalId;
    }
  }

  /**
   * Build up the request string
   */
  protected function constructRequest()
  { 
    parent::constructRequest();
    
    $this->requestUri .= "&ver=" . FUBABY_EBAY_PLUGIN_VER;

    $campaignId = trim(get_option('fubaby_ebayCampaignID', ''));
    if (!empty($campaignId) && preg_match_all("/[0-9]/", $campaignId) == 10)
      $this->requestUri .= "&affiliateCampaignId={$campaignId}";

    $referenceId = trim( !empty($this->customId) ? $this->customId : get_option('fubaby_ebayDefCustomID', '') );
    if (!empty($referenceId))
      $this->requestUri .= "&affiliateReferenceId=".urlencode($referenceId)."";
  }

  /**
   * Build up the deferred loading stub html/js. 
   */
  protected function createDeferredLoadingStub()
  {
    parent::createDeferredLoadingStub();

    $this->deferLoading->addData([
      'ebay_country' => substr($this->globalId, -2),
      'fu_ebay_customId' => $this->customId,
    ]);
  }
}
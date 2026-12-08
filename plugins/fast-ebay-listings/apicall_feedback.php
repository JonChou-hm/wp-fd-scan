<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

//////////////////////////////////////////////////////////////////////////
//
// Class to query an eBay seller's feedback
//
//////////////////////////////////////////////////////////////////////////

require_once __DIR__."/apicall.php";
require_once __DIR__."/presentation.php";

class fuEbayFeedbackApiCall extends fuEbayApiCall
{  
  public $presentation;

  protected $seller = null;
  public $showAccountInfo = 1;
  public $showFeedbackRatings = 1;
  public $showFeedbackComments = 1;
  public $showFeedbackCommentUserDate = 0;
  
  function __construct($seller) 
  {
    parent::__construct();
    $this->presentation = new fuEbayPresentation($this->globalId);
    $this->setSeller($seller);
    $this->callCacheExpiry = FUBABY_EBAY_CALLCACHEEXPIRYFEEDBACK;
  }

  ////////////////////////////////////////////////////////////////////////////////////////////////////////
  // Setters
  // These should populate params. Make no assumptions they'll always be run. 
  // These should not load default values from wp_options, Validate() will do that.
  //
  public function setSeller(string $seller)
  {
    switch (strtolower($seller))
    {
      case "all":
        $this->seller = "";
        break;
      case "author":
        $seller = get_the_author_meta('ebayuserid');
        // fall through
      default:  
        $this->seller = !empty($seller) ? explode(',', $seller)[0] : "";
        break;
  
    }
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
 
    // Validate seller, if none set by now, use first seller from defaults.
    if (empty($this->seller))
    {
      $seller = get_option('fubaby_ebayDefSeller');
      $this->seller = !empty($seller) ? explode(',', $seller)[0] : "";
    }

    if (empty($this->seller))
    {
      $message = __("Seller ID must not be empty.", "fast-ebay-listings");
      return false;
    }

    return true;
  } 

  protected function constructRequest()
  {
    $queryParams = array(
      "id" => $this->seller,
      "accountinfo" => $this->showAccountInfo,
      "ratings" => $this->showFeedbackRatings,
      "comments" => $this->showFeedbackComments,
      "commentuserdate" => $this->showFeedbackCommentUserDate,
      "limit" => $this->presentation->limit,
    );
    $this->requestUri = $this->getEndpoint() . "feedback?" . http_build_query($queryParams);
    parent::constructRequest();
  }

  protected function countResults($result)
  {
    if (isset($result->data))
      $this->resultCount = 1;
  }

  protected function createListingGrid($resp)
  {
    if ($resp != null && isset($resp->data)) 
    {
      $hasStore = $resp->data->hasStore;
      $url = $hasStore ? $resp->data->storeUrl : fuEbayGlobal::SiteURLs[$this->globalId]."usr/{$resp->data->userId}";
      if (isset($resp->epnQueryParams)) $url .= "?" . $resp->epnQueryParams;

      // Header row
      $title = __('Feedback', "fast-ebay-listings");
      if ($this->showAccountInfo)
      {
        $title = $hasStore ? $resp->data->storeName : $resp->data->userId;
        $title .= " ({$resp->data->fbScore})";
      }
      $this->result .= $this->presentation->genTableStart($title, $url);

      //---------------------------------------------------------
      // Seller feedback summary
      if ($this->showAccountInfo)
      {
        $this->result .= "<div class=\"fu_ebay_feedback_row\"><div class=\"fu_ebay_results_cell fu_ebay_results_cell_padding\" >\r\n";

        $this->result .= "<div class=\"fu_ebay_feedback_summary\">";
        $this->result .= sprintf(
          /* Translators: %f: feedback percentage */
          __("Positive Feedback: %.1f%% (last 12 months)", "fast-ebay-listings"), 
          $resp->data->fbPcYr);
        $this->result .= "</div>\r\n";

        // Seller eBay membership period
        $registrationDate = strtotime($resp->data->registrationDate);
        $this->result .= "<div class=\"fu_ebay_feedback_summary\">";
        $this->result .= sprintf(
          /* Translators: %1$s: date, %2$s: Country */
          __('Member since: %1$s in %2$s', "fast-ebay-listings"), 
          date_i18n("F j, Y", $registrationDate),
          $resp->data->country);
        $this->result .= "</div>\r\n";

        if ($hasStore)
        {
          $this->result .= "<div class=\"fu_ebay_feedback_summary\">";
          $this->result .= fuUtils::GetExtLink(
            $url,
            __("Visit Shop", "fast-ebay-listings") . " " . $resp->data->storeName,
            get_option('fubaby_ebayNewWindow', 1) == 1,
            "&rarr; " . __("Visit Shop", "fast-ebay-listings"),
            "fu_ebay");    
          $this->result .= "</div>\r\n";
        }

        $this->result .= "</div></div>\r\n";
      }

      //---------------------------------------------------------
      // Feedback Rating
      if ($this->showFeedbackRatings)
      {
        if ($this->showAccountInfo)
        {
          // Only add sub heading, if no top header with store/username
          $this->addSubHeader(__('Feedback Ratings', "fast-ebay-listings"));
        }

        $this->result .= "<div class=\"fu_ebay_feedback_row\"><div class=\"fu_ebay_results_cell fu_ebay_results_cell_padding\" >\r\n";
        $this->result .= "<div class=\"fu_ebay_feedback_rating_container\">\r\n";
      
        // Feedback ratings (average rating details)
        $this->result .= "<div class=\"fu_ebay_feedback_rating_table\">\r\n";
        foreach ($resp->data->fbAvgRatingYr->AverageRatingDetails as $detail)
        {
          $this->result .= "<div class=\"fu_ebay_feedback_detail\">";
          $this->result .= $this->getFeedbackStars($detail->Rating) . " ";
          $this->result .= $detail->RatingCount . " ";
          $this->result .= fuEbayFeedbackRatingDetails::$Labels[$detail->RatingDetail];
          $this->result .= "</div>\r\n";

        }
        $this->result .= "</div>\r\n";  // fu_ebay_feedback_rating_table
        
        // Feedback ratings
        $this->result .= "<div class=\"fu_ebay_feedback_rating_table\">\r\n";

        $this->result .= "<div class=\"fu_ebay_feedback_detail\">" . $this->getRatingIcon("Positive");
        $this->result .= sprintf(
          /* Translators: %d: Feedback count */
          __(' %d Positive', "fast-ebay-listings"),
          $resp->data->fbPosYr);
        $this->result .= "</div>\r\n";

        $this->result .= "<div class=\"fu_ebay_feedback_detail\">" . $this->getRatingIcon("Neutral");
        $this->result .= sprintf(
          /* Translators: %d: Feedback count */
          __(' %d Neutral', "fast-ebay-listings"), 
          $resp->data->fbNeuYr);
        $this->result .= "</div>\r\n";

        $this->result .= "<div class=\"fu_ebay_feedback_detail\">" . $this->getRatingIcon("Negative");
        $this->result .= sprintf(
          /* Translators: %d: Feedback count */
          __(' %d Negative', "fast-ebay-listings"), 
          $resp->data->fbNegYr);
        $this->result .= "</div>\r\n";
          
        $this->result .= "</div>\r\n";  // fu_ebay_feedback_rating_table
        $this->result .= "</div>\r\n";  // fu_ebay_feedback_rating_container;

        $this->result .= "</div>\r\n"; // fu_ebay_results_cell
        $this->result .= "</div>\r\n"; // fu_ebay_results_row
      }

      //---------------------------------------------------------
      // Feedback Details
      if ($this->showFeedbackComments)
      {
        if ($this->showAccountInfo)
        {
          // Only add sub heading, if no top header with store/username
          $this->addSubHeader(__('Feedback', "fast-ebay-listings"));
        }

        $count = 0;
        foreach ($resp->data->fbDetail as $detail)
        {
          $feedbackItem = "";
          $feedbackItem .= "<div class=\"fu_ebay_results_row\"><div class=\"fu_ebay_results_cell fu_ebay_results_cell_padding\" >\r\n";
          $feedbackItem .= "<div class=\"fu_ebay_feedback_detailleft\">" . $this->getRatingIcon($detail->commentType) . "</div>";
          $feedbackItem .= "<div class=\"fu_ebay_feedback_detailright\">";
          
          // Commenting user and date
          if ($this->showFeedbackCommentUserDate)
          {
            $commentDate = strtotime($detail->commentTime);
            $feedbackItem .= "<span class=\"fu_ebay_feedback_detail_user\">" . $detail->commentingUser . " : " . date_i18n("M j, Y", $commentDate) ."</span><br/>";
          }

          // Comment text
          $feedbackItem .= "<span class=\"fu_ebay_feedback_detail_comment\">" . $detail->commentText ."</span>";

          // Item title and link
          if (isset($detail->itemTitle))
          {
            $itemUrl = fuEbayGlobal::SiteURLs[$this->globalId]."itm/{$detail->itemId}";
            if (isset($resp->epnQueryParams)) $itemUrl .= "?" . $resp->epnQueryParams;

            $feedbackItem .= "<br/><span class=\"fu_ebay_feedback_item\">&rarr; "; 
            $feedbackItem .= fuUtils::GetExtLink($itemUrl, __("View Item on eBay", "fast-ebay-listings"), 
              get_option('fubaby_ebayNewWindow', 1) == 1, $detail->itemTitle, "fu_ebay");
            $feedbackItem .= "</span>";
          }
          $feedbackItem .= "</div></div></div>\r\n";

          $this->result .= $this->presentation->genTableItem($feedbackItem);
          if (++$count >= $this->presentation->limit)
            break;

        }
      }

      $this->result .= $this->presentation->genTableEnd();
    }
    else 
    {
      $this->result .= "<p>" . __('Seller not found', "fast-ebay-listings") . "</p>";
    }
  }

  private function addSubHeader(string $title)
  {
    $this->result .= "<div class=\"fu_ebay_feedback_row\"><div class=\"fu_ebay_results_cell fu_ebay_results_cell_padding fu_ebay_results_cell_paddingtop\" >\r\n";
    $this->result .= "<span class=\"fu_ebay_feedback_header\">$title</span>";
    $this->result .= "</div></div>\r\n";

  }

  private function getRatingIcon($rating)
  {
    if ($rating == "Positive")
      return '<svg class="fu_ebay_feedback_icon" viewBox="0 0 23 23" height="24" width="24" aria-label="Positive feedback rating" role="img"><path fill="#05823F" d="M11.017 0C4.935 0 0 4.929 0 11.017c0 6.082 4.935 11.016 11.017 11.016s11.016-4.934 11.016-11.016C22.033 4.929 17.099 0 11.017 0zm7.131 11.665c0 .714-.579 1.296-1.299 1.296h-3.885v3.888c0 .712-.586 1.296-1.299 1.296h-1.299a1.297 1.297 0 0 1-1.293-1.296v-3.888H5.182a1.296 1.296 0 0 1-1.293-1.296v-1.299c0-.713.579-1.296 1.293-1.296h3.891V5.182c0-.713.579-1.295 1.293-1.295h1.299c.713 0 1.299.582 1.299 1.295V9.07h3.884c.719 0 1.299.583 1.299 1.296v1.299h.001z"></path></svg>';
    if ($rating == "Neutral")
      return '<svg class="fu_ebay_feedback_icon" viewBox="0 0 23 23" height="24" width="24" aria-label="Neutral feedback rating" role="img"><path fill="#6A6A6A" d="M11.016 0C4.933 0 0 4.93 0 11.015 0 17.1 4.932 22.031 11.016 22.031S22.032 17.1 22.032 11.015 17.101 0 11.016 0zm4.131 13.769c0 .76-.617 1.376-1.377 1.376H8.262c-.76 0-1.377-.616-1.377-1.376V8.26c0-.76.616-1.377 1.377-1.377h5.508c.76 0 1.377.617 1.377 1.377v5.509z"></path></svg>';
    if ($rating == "Negative")
      return '<svg class="fu_ebay_feedback_icon" viewBox="0 0 22 22" height="24" width="24" aria-label="Negative feedback rating" role="img"><path fill="#E0103A" d="M10.969 0C4.911 0 0 4.911 0 10.969s4.911 10.969 10.969 10.969 10.969-4.91 10.969-10.969C21.938 4.912 17.027 0 10.969 0zm4.113 12.339H6.854a1.37 1.37 0 1 1 0-2.74h8.227a1.37 1.37 0 1 1 0 2.74h.001z"></path></svg>';
    return "?";
  }

  private function getFeedbackStars($rating)
  {
    return '<span class="fu_ebay_feedback_stars"><span style="width: ' . ($rating * 16) . 'px"></span></span>';
  }
  
  // Deferred loading functions
  protected function createDeferredLoadingStub()
  {
    parent::createDeferredLoadingStub();

    $loadingContent = $this->presentation->genTableStart($this->seller, fuEbayGlobal::SiteURLs[$this->globalId]);
    $loadingContent .= esc_html__("Loading...", "fast-ebay-listings");
    $loadingContent .= $this->presentation->genTableEnd();

    $this->deferLoading->setup("fu_ebay_", "fu_ebay_load_feedback", $loadingContent);

    $this->deferLoading->addData([
      'fu_ebay_seller' => $this->seller,
      'fu_ebay_accinfo' => $this->showAccountInfo ? 1 : 0,
      'fu_ebay_ratings' => $this->showFeedbackRatings ? 1 : 0,
      'fu_ebay_comments' => $this->showFeedbackComments ? 1 : 0,
      'fu_ebay_commentuserdate' => $this->showFeedbackCommentUserDate ? 1 : 0,
    ]);
    $this->deferLoading->addData( $this->presentation->deferredLoadingData() );

    $this->result = $this->deferLoading->createStub();
  }
}

// Main AJAX entry function
function fu_ebay_load_feedback() 
{
  // Deliberately no nonce check: Read only query of data from front end and will break when page caching plugins are used.
  try
  {
    if (!isset($_POST['fu_ebay_seller'])) throw new Exception(__("Seller ID must not be empty.", "fast-ebay-listings"));
    $apicall = new fuEbayFeedbackApiCall(sanitize_text_field(wp_unslash($_POST['fu_ebay_seller'])));
    $apicall->showAccountInfo = isset($_POST['fu_ebay_accinfo']) && boolval($_POST['fu_ebay_accinfo']);
    $apicall->showFeedbackRatings = isset($_POST['fu_ebay_ratings']) && boolval($_POST['fu_ebay_ratings']);
    $apicall->showFeedbackComments = isset($_POST['fu_ebay_comments']) && boolval($_POST['fu_ebay_comments']);
    $apicall->showFeedbackCommentUserDate = isset($_POST['fu_ebay_commentuserdate']) && boolval($_POST['fu_ebay_commentuserdate']);
    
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

add_action( 'wp_ajax_fu_ebay_load_feedback', 'fu_ebay_load_feedback' );
add_action( 'wp_ajax_nopriv_fu_ebay_load_feedback', 'fu_ebay_load_feedback' );
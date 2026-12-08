<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

require_once __DIR__."/includes/admin.inc.php";

require_once __DIR__."/constants.php";
require_once __DIR__."/admin_options.php";
require_once __DIR__."/apicall_subinfo.php";
require_once __DIR__."/listing.php";


////////////////////////////////////////////////////////////////////////////////////////////////////////
// Admin page user interface

add_action('admin_menu', 'fu_ebay_menu');

function fu_ebay_menu() 
{
  add_options_page(
    FUBABY_EBAY_PLUGIN_TITLE . " " . __("Options", "fast-ebay-listings"), 
    FUBABY_EBAY_PLUGIN_TITLE, 
    'manage_options', 
    "fast-ebay-listings", //__FILE__, 
    'fu_ebay_options');
	add_action( 'admin_init', 'fu_ebay_admin_init' );
}

///////////////////////////////////////////////////////////////////////////////////////

function fu_ebay_admin_init()
{
  global $g_fuSubInfoApiCall;

  // General Setting Section
  // First, we register a section. This is necessary since all future options must belong to one.
  add_settings_section(
      'fu_ebay_settings_section_general',         // ID used to identify this section and with which to register options
      __("General Options", "fast-ebay-listings"),                  // Title to be displayed on the administration page
      function () {},
      'fu_ebay_options_general'   // Page on which to add this section of options
      );
   
  add_settings_field(
    'fubaby_ebayGlobalID',
    __('eBay Marketplace', "fast-ebay-listings"),
    function ($args) { fu_inc_addformselect_dict($args, fuEbayGlobal::Descriptions); },
    'fu_ebay_options_general',
    'fu_ebay_settings_section_general',
    array(
        'id' => 'fubaby_ebayGlobalID',
        'label' => __('eBay site to query items from', "fast-ebay-listings")
    )
    );
          
  add_settings_field(
      'fubaby_ebaySubscriptionKey',
      FUBABY_EBAY_PLUGIN_TITLE . " " . __("Premium Subscription Key", "fast-ebay-listings"),
      'fu_inc_definput_callback',
      'fu_ebay_options_general',
      'fu_ebay_settings_section_general',
      array(
          'id' => 'fubaby_ebaySubscriptionKey',
          'label' => $g_fuSubInfoApiCall->getResult(),
          'width' => '50%'
      )
      );
  
  // Defaults Section
  add_settings_section(
      'fu_ebay_settings_section_defaults',
      __("Default Options", "fast-ebay-listings"),
      function ()
      {
        echo "<p>";
        esc_html_e("Enter default search criteria and options to be used site-wide and avoid repeatedly entering these choices on every Fast eBay Listings Block, Shortcode or Widget.", "fast-ebay-listings");
        echo "</p>";
      },
      'fu_ebay_options_defaults'
      );
  
  add_settings_field(
      'fubaby_ebayDefCategory',
      __('Default Category ID', "fast-ebay-listings"),
      'fu_inc_category_callback',
      'fu_ebay_options_defaults',
      'fu_ebay_settings_section_defaults',
      array(
          'id' => 'fubaby_ebayDefCategory',
          'label' => __('Used for search results when no category is specified.', "fast-ebay-listings"),
          'pattern' => '[0-9]* .*',
          'width' => '50%',
          'class' => 'fu_ebay_category_input'
      )
      );
  add_settings_field(
      'fubaby_ebayDefSeller',
      __('Default Seller eBay usernames(s)', "fast-ebay-listings"),
      'fu_inc_definput_callback',
      'fu_ebay_options_defaults',
      'fu_ebay_settings_section_defaults',
      array(
          'id' => 'fubaby_ebayDefSeller',
          'label' => 
            __("Used for search results when no seller eBay username is specified (comma separated list).", "fast-ebay-listings") . "<br/>" .
            sprintf(
            /* translators: 1: special keyword 2: special keyword */ 
            __("Special key values:<br/><ul>
<li>'%1\$s' - (or left blank) to default to all sellers.</li>
<li>'%2\$s' - Use eBay username set on post author's profile.</li></ul>", 
              "fast-ebay-listings"), "all", "author") . "<br/>" .
              __("Tip: eBay store owners should enter their eBay username here to avoid repeating it in every Block or Shortcode.", "fast-ebay-listings") 
              )
      );
  add_settings_field(
      'fubaby_ebayDefSellerType',
      __('Default Seller Type', "fast-ebay-listings"),
      function ($args) { fu_inc_addformselect_dict($args, fuEbaySellerType::$Labels); },
      'fu_ebay_options_defaults',
      'fu_ebay_settings_section_defaults',
      array(
          'id' => 'fubaby_ebayDefSellerType',
          'label' => __('Default seller account type to filter results by.', "fast-ebay-listings")
      )
      );
  add_settings_field(
    'fubaby_ebayDefSearchLocation',
    __('Default Search Location', "fast-ebay-listings"),
    function ($args) { fu_inc_addformselect_dict($args, fuEbayItemLocation::$Labels); },
    'fu_ebay_options_defaults',
    'fu_ebay_settings_section_defaults',
    array(
        'id' => 'fubaby_ebayDefSearchLocation',
        'label' => __('Default location to search for results within.', "fast-ebay-listings")
    )
    );                 
  add_settings_field(
    'fubaby_ebayDefSlideshowStyle',
    __('Default Slideshow/Pagination Style', "fast-ebay-listings"),
    function ($args) { fu_inc_addformselect_dict($args, fuSlideShowStyle::$Labels); },
    'fu_ebay_options_defaults',
    'fu_ebay_settings_section_defaults',
    array(
        'id' => 'fubaby_ebayDefSlideshowStyle',
        'label' => __('Default slideshow/pagination style: when Blocks, Shortcodes and Widgets are set to default.', "fast-ebay-listings")
    )
    );
  add_settings_field(
    'fubaby_ebayDefNumSlides',
    __('Default Number of Slides/Pages', "fast-ebay-listings"),
    'fu_inc_intinput_callback',
    'fu_ebay_options_defaults',
    'fu_ebay_settings_section_defaults',
    array(
        'id' => 'fubaby_ebayDefNumSlides',
        'label' => __('Default number of slideshow slides/pages.', "fast-ebay-listings")
    )
    );
  add_settings_field(
    'fubaby_ebayDefColumns',
    __('Default Results Columns', "fast-ebay-listings"),
    'fu_inc_intinput_callback',
    'fu_ebay_options_defaults',
    'fu_ebay_settings_section_defaults',
    array(
        'id' => 'fubaby_ebayDefColumns',
        'label' => __('Default number of columns to split search results into, per slide/page.', "fast-ebay-listings")
    )
    );  
  add_settings_field(
    'fubaby_ebayDefRows',
    __('Default Results Rows', "fast-ebay-listings"),
    'fu_inc_intinput_callback',
    'fu_ebay_options_defaults',
    'fu_ebay_settings_section_defaults',
    array(
        'id' => 'fubaby_ebayDefRows',
        'label' => __('Default number of rows to split search results into, per slide/page.', "fast-ebay-listings")
    )
    );       
  add_settings_field(
    'fubaby_ebayDefSort',
    __('Default Results Sorting', "fast-ebay-listings"),
    function ($args) { fu_inc_addformselect_dict($args, fuEbaySortOrder::$Labels); },
    'fu_ebay_options_defaults',
    'fu_ebay_settings_section_defaults',
    array(
        'id' => 'fubaby_ebayDefSort',
        'label' => __('Default sort order of search results.', "fast-ebay-listings")
    )
    );
      
  ////////////////////////////////////////////////////////////////
  // Cosmetic & Behaviour Section
  add_settings_section(
    'fu_ebay_settings_section_behaviour',
    __("Behavior Options", "fast-ebay-listings"),
    function () {},
    'fu_ebay_options_behaviour'
    );

  add_settings_field(
    'fubaby_ebayLinkText',
    __('eBay link text', "fast-ebay-listings"),
    'fu_inc_definput_callback',
    'fu_ebay_options_behaviour',
    'fu_ebay_settings_section_behaviour',
    array(
        'id' => 'fubaby_ebayLinkText',
        'label' => __("Anchor text for links to eBay. Must contain the word 'eBay' to avoid EPN accusations of misleading links.", "fast-ebay-listings"),
        'width' => '50%'
    )
    );
          
  add_settings_field(
    'fubaby_ebayEmptySearchMsg',
    __('Empty search results message', "fast-ebay-listings"),
    'fu_inc_definput_callback',
    'fu_ebay_options_behaviour',
    'fu_ebay_settings_section_behaviour',
    array(
        'id' => 'fubaby_ebayEmptySearchMsg',
        'label' => __('Displayed when an eBay search returns no results.', "fast-ebay-listings"),
        'width' => '50%'
    )
    );
  add_settings_field(
      'fubaby_ebayPriorityListingText',
      __('Priority listing text', "fast-ebay-listings"),
      'fu_inc_definput_callback',
      'fu_ebay_options_behaviour',
      'fu_ebay_settings_section_behaviour',
      array(
          'id' => 'fubaby_ebayPriorityListingText',
          'label' => __('Displayed to highlight priority listings, which earn more commission from EPN', "fast-ebay-listings"),
          'width' => '50%'
      )
      );
  add_settings_field(
    'fubaby_ebayLoadMoreButtonText',
    __('\'Load More\' button text', "fast-ebay-listings"),
    'fu_inc_definput_callback',
    'fu_ebay_options_behaviour',
    'fu_ebay_settings_section_behaviour',
    array(
        'id' => 'fubaby_ebayLoadMoreButtonText',
        'label' => __('Text shown on the \'Load More\' button for continuous scrolling slideshow styles', "fast-ebay-listings"),
        'width' => '50%'
    )
    );

  add_settings_field(
      'fubaby_ebaySlideshowTimer',
      __('Slideshow Timer', "fast-ebay-listings"),
      'fu_inc_intinput_callback',
      'fu_ebay_options_behaviour',
      'fu_ebay_settings_section_behaviour',
      array(
          'id' => 'fubaby_ebaySlideshowTimer',
          'label' => __('Time in seconds for automatic slideshows to step to next slide.', "fast-ebay-listings"),
          'min' => 1,
      )
      ); 
  add_settings_field(
      'fubaby_ebayNewWindow',
      __('Open in new window', "fast-ebay-listings"),
      'fu_inc_checkbox_callback',
      'fu_ebay_options_behaviour',
      'fu_ebay_settings_section_behaviour',
      array(
          'id' => 'fubaby_ebayNewWindow',
          'label' => __('If ticked, eBay links will open in a new browser tab/window.', "fast-ebay-listings"),
      )
      ); 
  add_settings_field(
      'fubaby_ebayDeferredLoading',
      __('Deferred loading of listings', "fast-ebay-listings"),
      function ($args) { fu_inc_addformselect_dict($args, fuDeferedLoading::$Labels); },
      'fu_ebay_options_behaviour',
      'fu_ebay_settings_section_behaviour',
      array(
          'id' => 'fubaby_ebayDeferredLoading',
          'label' => __("Defer loading of eBay listings to improve page load times.", "fast-ebay-listings") . "<br/>" .
                    __("Set to \"Always\" if you use a caching plugin to ensure up-to-date eBay listings are shown.", "fast-ebay-listings")
      )
      );
  add_settings_field(
      'fubaby_ebayShowEndedItems',
      __('Show items that have ended', "fast-ebay-listings"),
      'fu_inc_checkbox_callback',
      'fu_ebay_options_behaviour',
      'fu_ebay_settings_section_behaviour',
      array(
          'id' => 'fubaby_ebayShowEndedItems',
          'label' => __("Show eBay items that have ended since results were cached.", "fast-ebay-listings"),
      )
      );     
  add_settings_field(
      'fubaby_ebayGeoTargetResults',
      __("GeoTarget eBay results to visitor's country", "fast-ebay-listings"),
      function ($args) { fu_inc_addformselect_dict($args, fuGeoTargetting::$Labels); },
      'fu_ebay_options_behaviour',
      'fu_ebay_settings_section_behaviour',
      array(
          'id' => 'fubaby_ebayGeoTargetResults',
          'label' => __("Present visitors with eBay results and links for their local eBay marketplace.", "fast-ebay-listings") . "<br/>" .
            __("Relies upon CloudFlare Geolocation functionality to determine visitor's country. ", "fast-ebay-listings") . 
            "<a href=\"https://support.cloudflare.com/hc/en-us/articles/200168236-Configuring-Cloudflare-IP-Geolocation\" target=\"_blank\">" . __("Click to learn how to enable for your website.", "fast-ebay-listings") . "</a><br/>" .    
            (isset($_SERVER["HTTP_CF_IPCOUNTRY"]) ? 
              "<span style=\"background:#FFF;font-weight:bold;\">" . __("CloudFlare Geolocation enabled, your location is: ", "fast-ebay-listings") . sanitize_text_field(wp_unslash($_SERVER["HTTP_CF_IPCOUNTRY"])) :
              "<span style=\"color:#F00;background:#FFF;font-weight:bold;\">" .__("CloudFlare Geolocation not currently enabled.", "fast-ebay-listings")) .
            "</span>",
        )
      ); 
  add_settings_field(
      'fubaby_ebayDisplayFELLink',
      __("Display a link to plugin author's website", "fast-ebay-listings"),
      'fu_inc_checkbox_callback',
      'fu_ebay_options_behaviour',
      'fu_ebay_settings_section_behaviour',
      array(
          'id' => 'fubaby_ebayDisplayFELLink',
          'label' => __("Tick to display a \"Powered by Fast eBay Listings\" link to plugin author's website.", "fast-ebay-listings"),
      )
      ); 
  


  // Cosmetic Section 
  add_settings_section(
    'fu_ebay_settings_section_cosmetic',
    __("Cosmetic Settings", "fast-ebay-listings"),
    function () {},
    'fu_ebay_options_behaviour'
    );  

  add_settings_field(
    'fubaby_ebayColourStyle',
    __('Color Scheme', "fast-ebay-listings"),
    'fu_ebay_colourstyle_callback',
    'fu_ebay_options_behaviour',
    'fu_ebay_settings_section_cosmetic',
    array(
        'id' => 'fubaby_ebayColourStyle',
        'label' => __('Color scheme of all eBay results.', "fast-ebay-listings")
    )
    );

  add_settings_field(
    'fubaby_ebayPicAspect',
    __('eBay Picture Aspect Ratio', "fast-ebay-listings"),
    function ($args) { fu_inc_addformselect_dict($args, fuPictureAspect::$Labels); },
    'fu_ebay_options_behaviour',
    'fu_ebay_settings_section_cosmetic',
    array(
        'id' => 'fubaby_ebayPicAspect',
        'label' => __("Picture aspect ratio for all eBay images.", "fast-ebay-listings")
    )
    );

  add_settings_field(
    'fubaby_ebayTitleMaxLines',
    __('Max eBay Listing Title Lines', "fast-ebay-listings"),
    'fu_inc_intinput_callback',
    'fu_ebay_options_behaviour',
    'fu_ebay_settings_section_cosmetic',
    array(
        'id' => 'fubaby_ebayTitleMaxLines',
        'label' => __('If set, limit eBay listing titles to maximum number of lines.', "fast-ebay-listings")
    )
    );      

  add_settings_field(
    'fubaby_ebayShortDescMaxLines',
    __('Max eBay Listing Short Description Lines', "fast-ebay-listings"),
    'fu_inc_intinput_callback',
    'fu_ebay_options_behaviour',
    'fu_ebay_settings_section_cosmetic',
    array(
        'id' => 'fubaby_ebayShortDescMaxLines',
        'label' => __('If set, limit eBay listing short descriptions to maximum number of lines.', "fast-ebay-listings")
    )
    );      

  // Cosmetic & Behaviour - List Section 
  add_settings_section(
    'fu_ebay_settings_section_cosmetic_list',
    __("Search Listings Display Settings", "fast-ebay-listings"),
    function ()
    {
      echo "<p>";
      esc_html_e("Tailor the display of eBay items from the Search and RSS Feed Blocks and Shortcodes", "fast-ebay-listings");
      echo "</p>";
    },
    'fu_ebay_options_behaviour'
    );

  add_settings_field(
      'fubaby_ebayDefArrangementList',
      __('eBay Search Listings Arrangement', "fast-ebay-listings"),
      'fu_ebay_arrangement_callback',
      'fu_ebay_options_behaviour',
      'fu_ebay_settings_section_cosmetic_list',
      array(
          'id' => 'fubaby_ebayDefArrangementList'
      )
      );

  add_settings_field(
      'fubaby_ebayDefDisplayFieldsList',
      __('eBay Search Listing Fields to Display', "fast-ebay-listings"),
      'fu_ebay_displayfields_callback',
      'fu_ebay_options_behaviour',
      'fu_ebay_settings_section_cosmetic_list',
      array(
          'id' => 'fubaby_ebayDefDisplayFieldsList',
          'label' => __('Default eBay Fields to Display for search listings Blocks & Shortcodes', "fast-ebay-listings")
      )
      );

  add_settings_field(
      'fubaby_ebayPicWidthList',
      __('Default eBay Search Listings Picture Width', "fast-ebay-listings"),
      'fu_inc_intinput_callback',
      'fu_ebay_options_behaviour',
      'fu_ebay_settings_section_cosmetic_list',
      array(
          'id' => 'fubaby_ebayPicWidthList',
          'label' => __('Default width of thumbnails for search listings Blocks & Shortcodes.', "fast-ebay-listings")
      )
      );  

  // Cosmetic & Behaviour - Widget Section 
  add_settings_section(
    'fu_ebay_settings_section_cosmetic_widget',
    __("Widget Listings Display Settings", "fast-ebay-listings"),
    function ()
    {
      echo "<p>";
      esc_html_e("Tailor the display of eBay items from search widgets", "fast-ebay-listings");
      echo "</p>";
    },
    'fu_ebay_options_behaviour'
    );

  add_settings_field(
    'fubaby_ebayDefArrangementWidget',
    __('eBay Widget Arrangement', "fast-ebay-listings"),
    'fu_ebay_arrangement_callback',
    'fu_ebay_options_behaviour',
    'fu_ebay_settings_section_cosmetic_widget',
    array(
        'id' => 'fubaby_ebayDefArrangementWidget'
    )
    );


  add_settings_field(
    'fubaby_ebayDefDisplayFieldsWidget',
    __('eBay Widget Fields to Display', "fast-ebay-listings"),
    'fu_ebay_displayfields_callback',
    'fu_ebay_options_behaviour',
    'fu_ebay_settings_section_cosmetic_widget',
    array(
        'id' => 'fubaby_ebayDefDisplayFieldsWidget',
        'label' => __('Default eBay Fields to Display for widgets', "fast-ebay-listings")
    )
    );
        
  add_settings_field(
    'fubaby_ebayPicWidthWidget',
    __('Default eBay Widget Picture Width', "fast-ebay-listings"),
    'fu_inc_intinput_callback',
    'fu_ebay_options_behaviour',
    'fu_ebay_settings_section_cosmetic_widget',
    array(
        'id' => 'fubaby_ebayPicWidthWidget',
        'label' => __('Default width of thumbnails for widgets.', "fast-ebay-listings")
    )
    );  

  // Cosmetic & Behaviour - Item Section 
  add_settings_section(
    'fu_ebay_settings_section_cosmetic_item',
    __("Single Item Display Settings", "fast-ebay-listings"),
    function ()
    {
      echo "<p>";
      esc_html_e("Tailor the display of eBay items from the Single Item Block and Shortcode", "fast-ebay-listings");
      echo "</p>";
    },
    'fu_ebay_options_behaviour'
    );

  add_settings_field(
    'fubaby_ebayDefArrangementItem',
    __('eBay Single Item Arrangement', "fast-ebay-listings"),
    'fu_ebay_arrangement_callback',
    'fu_ebay_options_behaviour',
    'fu_ebay_settings_section_cosmetic_item',
    array(
        'id' => 'fubaby_ebayDefArrangementItem'
    )
    );  

  add_settings_field(
    'fubaby_ebayDefDisplayFieldsItem',
    __('eBay Single Item Fields to Display', "fast-ebay-listings"),
    'fu_ebay_displayfields_callback',
    'fu_ebay_options_behaviour',
    'fu_ebay_settings_section_cosmetic_item',
    array(
        'id' => 'fubaby_ebayDefDisplayFieldsItem',
        'label' => __('Default eBay Fields to Display for single item Blocks & Shortcodes', "fast-ebay-listings")
    )
    );
        
  add_settings_field(
      'fubaby_ebayPicWidthItem',
      __('Default eBay Item Picture Width', "fast-ebay-listings"),
      'fu_inc_intinput_callback',
      'fu_ebay_options_behaviour',
      'fu_ebay_settings_section_cosmetic_item',
      array(
          'id' => 'fubaby_ebayPicWidthItem',
          'label' => __('Default width of thumbnails for single item Blocks & Shortcodes.', "fast-ebay-listings")
      )
      );   

  ////////////////////////////////////////////////////////////////
  // EPN Section
  add_settings_section(
      'fu_ebay_settings_section_epn',
      __("eBay Partner Network Options", "fast-ebay-listings"),
      function ()
      {
        echo "<p>";
        echo wp_kses_post(__("If you are signed up for the <a href=\"https://partnernetwork.ebay.com/\" target=\"_blank\">eBay Partner Network</a> (EPN) and wish to monetize your eBay links fill in your details here.", "fast-ebay-listings"));
        echo "</p>";
        echo "<p><em>";
        esc_html_e("Unsubscribed plugin users will have 50% of eBay links assigned to the plugin developer to help maintain and support the plugin's development.", "fast-ebay-listings");
        echo "</em></p>";
      },
      'fu_ebay_options_epn'
      );
  
  add_settings_field(
      'fubaby_ebayCampaignID',
      __('Affiliate Campaign ID', "fast-ebay-listings"),
      'fu_inc_definput_callback',
      'fu_ebay_options_epn',
      'fu_ebay_settings_section_epn',
      array(
          'id' => 'fubaby_ebayCampaignID',
          'label' => __('10 digit EPN campaign ID.', "fast-ebay-listings"),
          'pattern' => '[0-9]{10}'
      )
    );

  add_settings_field(
      'fubaby_ebayDefCustomID',
      __('Default Affiliate Custom ID', "fast-ebay-listings"),
      'fu_inc_definput_callback',
      'fu_ebay_options_epn',
      'fu_ebay_settings_section_epn',
      array(
          'id' => 'fubaby_ebayDefCustomID',
          'label' => __('Default custom tracking ID to aid reporting in EPN.', "fast-ebay-listings")
      )
    );         

  // SmartLinks section
  add_settings_section(
    'fu_ebay_settings_section_epn_smartlinks',
    __("SmartLinks Settings", "fast-ebay-listings"),
    function ()
    {
      echo "<p>";
      esc_html_e("SmartLinks is a tool to turn all other eBay links on your site into promotable affiliate links. When enabled, it will automatically convert all of your eBay links and connect them to your Campaign ID.", "fast-ebay-listings");
      echo "</p>";
      echo "<p>";
      esc_html_e("SmartLinks will not update any existing affiliate eBay links, it will only update un-affiliated eBay links you may have on your site.", "fast-ebay-listings");
      echo "</p>";
      echo "<p>";
      esc_html_e("EPN links must not mislead or trick an end user into clicking on a link. Thus SmartLinks will only update links that contain the text 'eBay' within them.", "fast-ebay-listings");
      echo "</p>";
    },
    'fu_ebay_options_epn'
    );

  add_settings_field(
    'fubaby_ebayEnableSmartLinks',
    __('Enable SmartLinks', "fast-ebay-listings"),
    'fu_inc_checkbox_callback',
    'fu_ebay_options_epn',
    'fu_ebay_settings_section_epn_smartlinks',
    array(
        'id' => 'fubaby_ebayEnableSmartLinks',
        'label' => __('If enabled, SmartLinks will make all eBay links on your site EPN affiliate links', "fast-ebay-listings"),
    )
    ); 

  add_settings_field(
    'fubaby_ebaySmartLinksCustomID',
    __('Smart Links Affiliate Custom ID', "fast-ebay-listings"),
    'fu_inc_definput_callback',
    'fu_ebay_options_epn',
    'fu_ebay_settings_section_epn_smartlinks',
    array(
        'id' => 'fubaby_ebaySmartLinksCustomID',
        'label' => __('SmartLinks custom tracking ID to aid reporting in EPN.', "fast-ebay-listings")
    )
  );  

  // Ad Disclosure section
  add_settings_section(
    'fu_ebay_settings_section_epn_addisclosure',
    __("Ad / Affiliate Link Disclosure Settings", "fast-ebay-listings"),
    function ()
    {
      echo "<p>";
      esc_html_e("The eBay Partner Network (EPN) requires websites to notify visitors of their affiliation with eBay and that clicks on promoted items may earn a commission. Adherence is required globally and requirements are based on the FTC guidelines which align with many other countries.", "fast-ebay-listings");
      echo "</p>";
      echo "<p>";
      esc_html_e("The ad disclosure notice must be clear to “reasonable” consumers, easily identifiable and made frequently and must be “unavoidable”. Failure to comply can lead to suspension from the EPN.", "fast-ebay-listings");
      echo "</p>";      
      echo "<p><em>";
      esc_html_e("Display of an ad disclosure notice is mandatory for unsubscribed plugin users.", "fast-ebay-listings");
      echo "</em></p>";
      echo "<p><a href=\"https://www.fubaby.com/wordpress-plugins/fast-ebay-listings/fast-ebay-listings-epn-affiliate-disclosure-guidance/\" target=\"_blank\">";
      esc_html_e("Further info and guidance can be found on our help page here.", "fast-ebay-listings");
      echo "</a> or read the ";
      echo "<a href=\"https://partnernetwork.ebay.com/resources/affiliate-disclosure-faq\" target=\"_blank\">";
      esc_html_e("EPN affiliate disclosure FAQ here.", "fast-ebay-listings");
      echo "</a></p>";
      echo "<p>";
      esc_html_e("Use these settings to customize the ad disclosure notice presented and its placement. ", "fast-ebay-listings");
      echo "</p>";
    
    },
    'fu_ebay_options_epn'
    );

  add_settings_field(
    'fubaby_ebayAdDisclosurePlacement',
    __('Ad Disclosure Placement', "fast-ebay-listings"),
    function ($args) { fu_inc_addformselect_dict($args, fuAdDisclosurePlacement::$Labels); },
    'fu_ebay_options_epn',
    'fu_ebay_settings_section_epn_addisclosure',
    array(
        'id' => 'fubaby_ebayAdDisclosurePlacement',
        'label' => __('Choose where to place your ad disclosure notice.', "fast-ebay-listings")
    )
  );

  add_settings_field(
    'fubaby_ebayAdDisclosureText',
    __('Ad Disclosure Text', "fast-ebay-listings"),
    'fu_inc_definput_callback',
    'fu_ebay_options_epn',
    'fu_ebay_settings_section_epn_addisclosure',
    array(
        'id' => 'fubaby_ebayAdDisclosureText',
        'label' => fu_ebay_subonly_suffix(__('Customize your ad disclosure notice text.', "fast-ebay-listings")),
        'width' => '100%',
        'readonly' => $g_fuSubInfoApiCall->getRespSuccess() && !$g_fuSubInfoApiCall->isSubscriber(),
    )
  );    

  // register our settings
  fu_ebay_register_settings();
}

////////////////////////////////////////////////////////////////////////////////////////////////////////
// Main options page HTML generation
//

DEFINE("FU_EBAY_VALIDADMINTABS", ["general", "defaults", "behaviour", "epn"]);
function fu_ebay_options(string $titleSuffix = "")
{
  if (!current_user_can('manage_options'))  {
    wp_die( esc_html__("You do not have sufficient permissions to access this page.", "fast-ebay-listings") );
  }  

  $logoCompatAppUrl = plugins_url(basename(__DIR__) . "/images/compatibleapplication.gif");  
  $bannerUrl = plugins_url(basename(__DIR__) . "/images/banner-772x250.jpg");  
  if (!empty($titleSuffix)) $titleSuffix = " - {$titleSuffix}";

  //Get the active tab from the $_GET param
  $default_tab = "general";
  $tab = isset($_GET['tab']) ? fu_inc_sanitize_text_in_array(wp_unslash($_GET['tab']), FU_EBAY_VALIDADMINTABS, $default_tab) : $default_tab;
  
  ?>
<div class="wrap">
  <h1>Fubaby <?php echo esc_html(FUBABY_EBAY_PLUGIN_TITLE . $titleSuffix); ?></h1>
  <div style="float:right">
  <img src="<?php echo esc_url($logoCompatAppUrl); ?>" width="108" height="64" border="0" style="padding: 10px; background: #fff;" />
  </div>
  <img src="<?php echo esc_url($bannerUrl); ?>" width="772" height="250" border="0">

  <div class="fu_ebay_admin_row">
  <div class="fu_ebay_admin_col1">

      <nav class="nav-tab-wrapper">
        <?php 
        fu_ebay_admin_tab_html($tab, "general", __("General", "fast-ebay-listings"));
        fu_ebay_admin_tab_html($tab, "defaults", __("Default eBay Query Options", "fast-ebay-listings"));
        fu_ebay_admin_tab_html($tab, "behaviour", __("Cosmetic & Behavior", "fast-ebay-listings"));
        fu_ebay_admin_tab_html($tab, "epn", __("eBay Partner Network", "fast-ebay-listings"));
        ?>
      </nav>

      <!-- Create the form that will be used to render our options -->  
      <form method="post" action="options.php" id="fu_ebay_admin_form">  
        <?php settings_fields( "fu_ebay_settings_{$tab}" ); ?>  
        <div class="tab-content">
        <?php do_settings_sections( "fu_ebay_options_{$tab}" ); ?>
        </div>           
        <?php submit_button(); ?>  
      </form>  
    </div>
    <div class="fu_ebay_admin_col2">
      <div class="fu_ebay_admin_box">
        <h2><?php esc_html_e("Need help?", "fast-ebay-listings"); ?></h2>
        <p><?php esc_html_e("Check out some of the following resources for help and assistance", "fast-ebay-listings"); ?></p>
        <ul>
        <li><a href="https://wordpress.org/plugins/fast-ebay-listings/#faq" target="_blank"><?php esc_html_e("Frequently Asked Questions", "fast-ebay-listings"); ?></a></li>
        <li><a href="https://wordpress.org/support/plugin/fast-ebay-listings/" target="_blank"><?php esc_html_e("Support forum", "fast-ebay-listings"); ?></a></li>
        <li><a href="<?php echo esc_url(FUBABY_EBAY_PLUGIN_WEBSITE); ?>" target="_blank"><?php esc_html_e("Documentation and support", "fast-ebay-listings"); ?></a></li>
        <li><a href="https://www.fubaby.com/contact-me/" target="_blank"><?php esc_html_e("Contact author directly", "fast-ebay-listings"); ?></a></li>
        <li><a href="https://www.fubaby.com/contact-me/" target="_blank"><?php esc_html_e("Signup to mailing list for news & updates", "fast-ebay-listings"); ?></a></li>
        </ul>
      </div>
      <div class="fu_ebay_admin_box">
        <h2><?php esc_html_e("Liking this plugin?", "fast-ebay-listings"); ?></h2>
        <p><?php esc_html_e("If you like this plugin, why not leave a review. Your feedback will be much appreciated", "fast-ebay-listings"); ?></p>
        <a href="https://wordpress.org/support/plugin/fast-ebay-listings/reviews/" target="_blank"><?php esc_html_e("Reviews on WordPress.org", "fast-ebay-listings"); ?></a>
        <p><span class="fu_ebay_feedback_stars"><span style="width: 80px"></span></span></p>
        <p><?php esc_html_e("If there is something you don't like about this plugin, get in touch and I'll try my best to make things better!", "fast-ebay-listings"); ?></p>
        <a href="https://www.fubaby.com/contact-me/" target="_blank"><?php esc_html_e("Contact author directly", "fast-ebay-listings"); ?></a>
      </div>
      <div class="fu_ebay_admin_box">
        <h2><?php esc_html_e("Useful Links", "fast-ebay-listings"); ?></h2>
        <ul>
        <li><a href="https://ebay.us/1MpA6E" target="_blank">eBay.com</a></li>
        <li><a href="https://partnernetwork.ebay.com/" target="_blank">eBay Partner Network (EPN)</a></li>
        <li><a href="https://partnernetwork.ebay.com/resources/affiliate-disclosure-faq" target="_blank">EPN affiliate disclosure FAQ</a></li>
        </ul>
      </div>   
    </div>
  </div>

  <p><?php
    printf(
      /* translators: %s: name of plugin */
      esc_html__("%s is a member of the eBay Developer Program and is a certified eBay Compatible Application. It is not associated with eBay in any way.", "fast-ebay-listings"),
      "Fubaby " . esc_html(FUBABY_EBAY_PLUGIN_TITLE));
      ?>
  </p>
</div>
<?php
}

function fu_ebay_admin_tab_html(string $currentTab, string $tabName, string $tabTitle)
{
  $class = $currentTab == $tabName ? "nav-tab-active" : "";
  echo "<a href=\"?page=fast-ebay-listings&tab=".esc_attr($tabName)."\" class=\"nav-tab ".esc_attr($class)."\">".esc_html($tabTitle)."</a>";
}

////////////////////////////////////////////////////////////////////////////////////////////////////////
//  Callbacks
//

function fu_ebay_colourstyle_callback($args)
{
  global $fu_ebay_admin_kses_allowedhtml_mocklistings;

  // create a mock up listing.
  $ebayItem = new fuEbayListing;
  $ebayItem->Title = "Title Title Title Title";
  $ebayItem->Arrangement = 0;
  $ebayItem->ItemId = "";
  $ebayItem->Url = "#";
  $ebayItem->EndTime = "Tomorrow";
  $ebayItem->PriceConv = 100.00;
  $ebayItem->Images = array( new fuImage(plugins_url(basename(__DIR__) . "/images/mango.jpg"), 80) );
  $ebayItem->Active = true;
  $ebayItem->Auction = true;
  $ebayItem->setCurrency("USD");
  $ebayItem->StoreName = "ACME Co.";

  $html = "";
  $html .= fu_inc_addformlabel($args);
  
  // First loop to display mock up listing per arrangement option.
  $html .= "<div class=\"fu_ebay_results\"><div class=\"fu_ebay_results_row\">";
  foreach (fuColourStyle::$Labels as $key => $value)
  {
    $html .= "<div class=\"fu_ebay_results_cellcommon fu_ebay_results_cell3\">";
    $html .= "<div style=\"padding: 10px 20px 10px 0px;\">";
    $listingHtml = $ebayItem->GetListingAsHtml(80, 
      fuEbayGlobal::DisplayFieldsListingDefault,
      $key);
    // JS call on listing links to select correct radio button.
    $inputId = "{$args['id']}_{$value}";
    $listingHtml = str_replace("href=\"#\"", "href=\"#\" onclick=\"" . esc_attr("javascript:document.getElementById(\"{$inputId}\").checked = true;return false;") . "\"", $listingHtml);
    $html .= $listingHtml;
    $html .= "</div></div>";
  }
  // Second loop of radio form controls per arrangement option.
  $html .= "</div><div class=\"fu_ebay_results_row\" style=\"padding: 20px\">";
  foreach (fuColourStyle::$Labels as $key => $value)
  {
    $inputId = "{$args['id']}_{$value}";
    $html .= "<div class=\"fu_ebay_results_cellcommon fu_ebay_results_cell3\" >";
    $html .= "<input type=\"radio\" id=\"".esc_attr($inputId)."\" name=\"".esc_attr($args['id'])."\" value=\"".esc_attr($key)."\"";
    $html .= checked($key, get_option($args['id']), false);
    $html .= "><label for=\"".esc_attr($inputId)."\">".esc_html($value)."</label></div>";
  }
  $html .= "</div></div>";

  echo wp_kses($html, array_merge(fu_inc_kses_admin_ruleset(), array(
    'a' => array(
      'href'     => true,
      'rel'      => true,
      'rev'      => true,
      'name'     => true,
      'target'   => true,
      'onclick'  => true, 
    )
  )));
}

function fu_ebay_arrangement_callback($args)
{
  global $fu_ebay_admin_kses_allowedhtml_mocklistings;

  $options = array(
    __("Picture centered, title below", "fast-ebay-listings") => 0,
    __("Title above, picture centered", "fast-ebay-listings") => fuEbayArrangement::TitleTop,
    __("Picture left, title right", "fast-ebay-listings") => fuEbayArrangement::ImageLeft,
    __("Title above, picture left", "fast-ebay-listings") => fuEbayArrangement::TitleTop | fuEbayArrangement::ImageLeft,
  );

  $thumbs = array(
    'fubaby_ebayDefArrangementItem' => 'apples.jpg',
    'fubaby_ebayDefArrangementList' => 'bananas.jpg',
    'fubaby_ebayDefArrangementWidget' => 'oranges.jpg',
  );
  
  // create a mock up listing.
  $ebayItem = new fuEbayListing;
  $ebayItem->Title = "Title Title Title Title";
  $ebayItem->ItemId = "";
  $ebayItem->Url = "#";
  $ebayItem->EndTime = "Tomorrow";
  $ebayItem->PriceConv = 100.00;
  $ebayItem->Images = array( new fuImage(plugins_url(basename(__DIR__) . "/images/" . $thumbs[$args['id']]), 80) );
  $ebayItem->Active = true;
  $ebayItem->Auction = true;
  $ebayItem->setCurrency("USD");
  $ebayItem->StoreName = "ACME Co.";

  $html = "";
  $html .= fu_inc_addformlabel($args);
  
  // First loop to display mock up listing per arrangement option.
  $html .= "<div class=\"fu_ebay_results\"><div class=\"fu_ebay_results_row\">";
  foreach ($options as $key => $value)
  {
    $ebayItem->Arrangement = $value;
    $html .= "<div class=\"fu_ebay_results_cellcommon fu_ebay_results_cell4\">";
    $html .= "<div style=\"padding: 10px 20px 10px 0px;\">";
    $listingHtml = $ebayItem->GetListingAsHtml(80, fuEbayGlobal::DisplayFieldsListingDefault);
    // JS call on listing links to select correct radio button.
    $inputId = "{$args['id']}_{$value}";
    $listingHtml = str_replace("href=\"#\"", "href=\"#\" onclick=\"" . esc_attr("javascript:document.getElementById(\"{$inputId}\").checked = true;return false;") . "\"", $listingHtml);
    $html .= $listingHtml;
    $html .= "</div></div>";
  }
  // Second loop of radio form controls per arrangement option.
  $html .= "</div><div class=\"fu_ebay_results_row\" style=\"padding: 20px\">";
  foreach ($options as $key => $value)
  {
    $inputId = "{$args['id']}_{$value}";
    $html .= "<div class=\"fu_ebay_results_cellcommon fu_ebay_results_cell4\" >";
    $html .= "<input type=\"radio\" id=\"".esc_attr($inputId)."\" name=\"".esc_attr($args['id'])."\" value=\"".esc_attr($value)."\"";
    $html .= checked($value, get_option($args['id']), false);
    $html .= "><label for=\"".esc_attr($inputId)."\">".esc_html($key)."</label></div>";
  }
  $html .= "</div></div>";

  echo wp_kses($html, array_merge(fu_inc_kses_admin_ruleset(), array(
    'a' => array(
      'href'     => true,
      'rel'      => true,
      'rev'      => true,
      'name'     => true,
      'target'   => true,
      'onclick'  => true, 
    )
  )));
}

function fu_ebay_displayfields_callback($args)
{
  $option = (array)get_option($args['id'], fuEbayGlobal::DisplayFieldsListingDefault);
  
  // Note the ID and the name attribute of the element should match that of the ID in the call to add_settings_field
  $html = "<ul class=\"fu_ebay_admin_checkbox\">";
  foreach (fuDisplayFields::$Labels as $field => $desc)
  {
    $html .= '<li><input type="checkbox" id="'.esc_attr($args['id'].'_'.$field).'" name="'.esc_attr($args['id']).'[]"'. checked(in_array($field, $option), 1, false) . ' value="'.esc_attr($field).'" />';
    $html .= '<label for="'.esc_attr($args['id'].'_'.$field).'">'.esc_html($desc).'</label></li>';
  }
  $html .= "<ul>";

  echo wp_kses($html, fu_inc_kses_admin_ruleset()); 
}

////////////////////////////////////////////////////////////////////////////////////////////////////////
// Validation/sanitization 
function fubaby_ebayLinkText_sanitize($data)
{
    $old_option = get_option('fubaby_ebayLinkText');
    if (strstr($data, 'eBay') === false) 
    {
        add_settings_error('fubaby_ebayLinkText', 'fubaby_ebayLinkText', 
          __("eBay link text must contain the term 'eBay', to avoid EPN accusations of misleading links", 'fast-ebay-listings'), 
          'error');
        $data = $old_option;
    }

    return $data;
}

////////////////////////////////////////////////////////////////////////////////////////////////////////
// Handle per user eBay seller id.

add_action( 'show_user_profile', 'fu_ebay_show_profile_fields' );
add_action( 'edit_user_profile', 'fu_ebay_show_profile_fields' );

function fu_ebay_show_profile_fields( $user )
{
  ?>
	<h3><?php esc_html_e('eBay Information', 'fast-ebay-listings'); ?></h3>
	<table class="form-table">
		<tr>
			<th><label for="ebayuserid"><?php esc_html_e("eBay User", "fast-ebay-listings"); ?></label></th>
			<td>
				<input type="text" name="ebayuserid" id="ebayuserid" value="<?php echo esc_attr( get_the_author_meta( 'ebayuserid', $user->ID ) ); ?>" class="regular-text" /><br />
				<span class="description"><?php esc_html_e("Enter your eBay username. Used for eBay searches by post 'author' as the seller.", "fast-ebay-listings"); ?></span>
			</td>
		</tr>
	</table>
<?php 
}


add_action( 'personal_options_update', 'fu_ebay_save_profile_fields' );
add_action( 'edit_user_profile_update', 'fu_ebay_save_profile_fields' );

function fu_ebay_save_profile_fields( $user_id )
{
  if ( !current_user_can( 'edit_user', $user_id ) || !isset($_POST['ebayuserid']) )
    return false;
  update_user_meta( $user_id, 'ebayuserid', sanitize_text_field(wp_unslash($_POST['ebayuserid'])) );
}


?>
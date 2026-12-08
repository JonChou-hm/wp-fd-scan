<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

//////////////////////////////////////////////////////////////////////////
//
// Class with general utility funcs
//
//////////////////////////////////////////////////////////////////////////


////////////////////////////////////////////////////////////////////////////////////////////////////////

require_once __DIR__."/constants.php";
require_once __DIR__."/includes/utilities.inc.php";


////////////////////////////////////////////////////////////////////////////////////////////////////////
// Add CSS styles to header.

function fu_ebay_addstyles() 
{
  // load up styles file to add inline
  $styleContents = "";
  $mainStyleFile = WP_PLUGIN_DIR . '/' . basename(__DIR__) . '/styles.css';
  $incStyleFile = WP_PLUGIN_DIR . '/' . basename(__DIR__) . '/includes/styles.inc.css';

  $styleContents .= fuUtils::GetLocalFileContents($mainStyleFile);
  $styleContents .= fuUtils::GetLocalFileContents($incStyleFile);

  // append any programatically derived styles
  $maxTitleLines = (int)get_option('fubaby_ebayTitleMaxLines', 0);
  if ($maxTitleLines > 0)
  $styleContents .= "\n.fu_ebay_title a {overflow:hidden;text-overflow:ellipsis;display:-webkit-box;-webkit-line-clamp:$maxTitleLines;line-clamp:$maxTitleLines; -webkit-box-orient:vertical;}";

  $maxDescLines = (int)get_option('fubaby_ebayShortDescMaxLines', 0);
  if ($maxDescLines > 0)
  $styleContents .= "\n.fu_ebay_desc {overflow:hidden;text-overflow:ellipsis;display:-webkit-box;-webkit-line-clamp:$maxDescLines;line-clamp:$maxDescLines; -webkit-box-orient:vertical;}";

  wp_register_style('fu_ebay_style', '', array(), FUBABY_EBAY_PLUGIN_VER);
  wp_enqueue_style( 'fu_ebay_style', '', array(), FUBABY_EBAY_PLUGIN_VER);
  wp_add_inline_style('fu_ebay_style', $styleContents);
}
add_action('wp_print_styles', 'fu_ebay_addstyles');

function fu_ebay_addadminstyles() 
{
  wp_enqueue_style('fu_ebay_style', plugins_url('styles.css', __FILE__ ), array(), FUBABY_EBAY_PLUGIN_VER);
  wp_enqueue_style('fu_inc_style', plugins_url('includes/styles.inc.css', __FILE__ ), array(), FUBABY_EBAY_PLUGIN_VER);
  wp_enqueue_style('fu_ebay_adminstyle', plugins_url('admin_styles.css', __FILE__ ), array(), FUBABY_EBAY_PLUGIN_VER);
  wp_enqueue_style('fu_ebay_catstyle', plugins_url('/cats/cat_styles.css', __FILE__ ), array(), FUBABY_EBAY_PLUGIN_VER);
}
add_action('admin_head', 'fu_ebay_addadminstyles');

////////////////////////////////////////////////////////////////////////////////////////////////////////
// Add JS scripts to header.

function fu_ebay_addscripts() 
{
  $smartLinksEnabled = get_option('fubaby_ebayEnableSmartLinks', 1) == 1;

  $scriptFile = WP_PLUGIN_DIR . '/' . basename(__DIR__) . '/includes/script.inc.js';
  $smartlinksFile = WP_PLUGIN_DIR . '/' . basename(__DIR__) . '/smartlinks.js';
  if ( file_exists($scriptFile) ) 
  {
    // Ensure jquery is enqueued as a dependency
    if (!wp_script_is('jquery', 'done'))
      wp_enqueue_script( 'jquery' );  

    // Add in some constants from plugin config
    $scriptContents = "/*FEL v" . FUBABY_EBAY_PLUGIN_VER . "*/" . PHP_EOL;
    $scriptContents .= fuUtils::GetBotUserAgentsJS();

    if ($smartLinksEnabled)
      $scriptContents .= fu_ebay_getsmartlinksscript();

    // Slideshow Timer
    $slideshowTimer = intval(get_option('fubaby_ebaySlideshowTimer', FU_DEFSLIDESHOWTIMER)) * 1000;
    if ($slideshowTimer <= 0) $slideshowTimer = FU_DEFSLIDESHOWTIMER * 1000;
    $scriptContents .= "if (typeof window.fu_slideshowtimer === \"undefined\") window.fu_slideshowtimer={$slideshowTimer};" . PHP_EOL;
    $scriptContents .= fuUtils::GetLocalFileContents($scriptFile);
    if ( $smartLinksEnabled ) 
      $scriptContents .= PHP_EOL . fuUtils::GetLocalFileContents($smartlinksFile);

    wp_register_script('fu_ebay_script', '', array('wp-i18n'), FUBABY_EBAY_PLUGIN_VER, false);
    wp_enqueue_script('fu_ebay_script');	
    wp_add_inline_script('fu_ebay_script', $scriptContents, 'after');
  }
}
add_action('wp_enqueue_scripts', 'fu_ebay_addscripts');

function fu_ebay_addadminscripts() 
{
  if (!boolval(get_option('fubaby_ebayDisableCatChooser', 0)) && fuEbayGlobal::Taxonomy[get_option('fubaby_ebayGlobalID')])
  {
    wp_register_script('fu_ebay_cat_script', plugins_url( '/cats/cat_script.js', __FILE__ ),  array('jquery', 'wp-i18n'), FUBABY_EBAY_PLUGIN_VER, false);
    wp_enqueue_script('fu_ebay_cat_script');
    wp_set_script_translations('fu_ebay_cat_script', 'fast-ebay-listings');
  }

  wp_register_script('fu_ebay_admin_script', plugins_url( '/admin_script.js', __FILE__ ),  array('jquery', 'wp-i18n'), FUBABY_EBAY_PLUGIN_VER, false);
  wp_enqueue_script('fu_ebay_admin_script');
  wp_set_script_translations('fu_ebay_admin_script', 'fast-ebay-listings');

  // Needed to preview slideshows etc in Block editor
  wp_register_script('fu_ebay_script', plugins_url( '/includes/script.inc.js', __FILE__ ),  array('jquery', 'wp-i18n'), FUBABY_EBAY_PLUGIN_VER . time(), false);
  wp_enqueue_script('fu_ebay_script');
  wp_set_script_translations('fu_ebay_script', 'fast-ebay-listings');
  $slideshowTimer = intval(get_option('fubaby_ebaySlideshowTimer', FU_DEFSLIDESHOWTIMER)) * 1000;
  if ($slideshowTimer <= 0) $slideshowTimer = FU_DEFSLIDESHOWTIMER * 1000;
  wp_add_inline_script('fu_ebay_script', "if (typeof window.fu_slideshowtimer === \"undefined\") window.fu_slideshowtimer={$slideshowTimer};" . PHP_EOL);

  // values from config needed within Block editor JS.
  wp_register_script('fu_ebay_block_script', '', array(), FUBABY_EBAY_PLUGIN_VER, false);    
  wp_enqueue_script('fu_ebay_block_script');

  $globalId = get_option('fubaby_ebayGlobalID');
  wp_localize_script('fu_ebay_block_script', 'fuScriptBlock', array(
		'adminAjaxUrl' => admin_url('admin-ajax.php'),
		'pluginsUrl' => plugins_url('', __FILE__) . '/',
    'ebayDefCategory' => get_option("fubaby_ebayDefCategory"),
    'ebayDefSeller' => get_option("fubaby_ebayDefSeller"),
    'ebayDefCustomID' => get_option("fubaby_ebayDefCustomID"),
    'ebayDefColumns' => get_option("fubaby_ebayDefColumns"),
    'ebayDefRows' => get_option("fubaby_ebayDefRows"),
    'ebayPicWidthItem' => get_option("fubaby_ebayPicWidthItem"),
    'ebayPicWidthList' => get_option("fubaby_ebayPicWidthList"),
    'ebayDefNumSlides' => get_option("fubaby_ebayDefNumSlides"),
    'ebayPriceCurrency' => fuEbayGlobal::CurrencyCodes[ $globalId ],
    'ebayDistanceUnits' => $globalId == "EBAY-US" || $globalId == "EBAY-GB" ?  "miles" : "km",
	));
}
add_action('admin_enqueue_scripts', 'fu_ebay_addadminscripts');


////////////////////////////////////////////////////////////////////////////////////////////////////////
// SmartLinks script setup
function fu_ebay_getsmartlinksscript() 
{ 
  $globalId = get_option('fubaby_ebayGlobalID');
  $campaignId = trim(get_option('fubaby_ebayCampaignID'));
  $referenceId = trim(get_option('fubaby_ebaySmartLinksCustomID'));
  $newWindow = get_option('fubaby_ebayNewWindow', 1);
  if (empty($campaignId) || preg_match_all("/[0-9]/", $campaignId) != 10)
  {
    // Only use default campaign when ad disclosure messaage is set.
    $ebayAdDisclosurePlacement = get_option('fubaby_ebayAdDisclosurePlacement', fuAdDisclosurePlacement::None);
    if ($ebayAdDisclosurePlacement != fuAdDisclosurePlacement::PageTop)
      return "";

    $campaignId = FUBABY_EBAY_DEFAULTCAMPID;
    $referenceId = "fel_smartlinks";
  }
  $scriptContents = "const fu_ebay_campid='$campaignId',fu_ebay_smartlinks_customid='$referenceId';fu_ebay_smartlinks_newwin='$newWindow';\n";
  return $scriptContents;
}


////////////////////////////////////////////////////////////////////////////////////////////////////////
// Logic run following plugin upgrade or install

/**
 * This function runs when WordPress completes its upgrade process
 * It iterates through each plugin updated to see if ours is included
 * @param $upgrader_object Array
 * @param $options Array
 */
function fu_ebay_upgrade_completed( $upgrader_object, $options ) 
{
  // The path to our plugin's main file
  $our_plugin = plugin_basename( __FILE__ );

  // If an update has taken place and the updated type is plugins and the plugins element exists
  if( $options['action'] == 'update' && $options['type'] == 'plugin' && isset( $options['plugins'] ) ) 
  {
    // Iterate through the plugins being updated and check if ours is there
    foreach( $options['plugins'] as $plugin ) 
    {
      if( $plugin == $our_plugin ) 
      {
        // Set a transient to record that our plugin has just been updated
        set_transient( 'fu_ebay_updated', 1 );
      }
    }
  }
}
add_action( 'upgrader_process_complete', 'fu_ebay_upgrade_completed', 10, 2 );

/**
 * Show a notice to anyone who has just updated this plugin
 * This notice shouldn't display to anyone who has just installed the plugin for the first time
 */
function fu_ebay_display_update_notice() 
{
  // Check the transient to see if we've just updated the plugin
  if( get_transient( 'fu_ebay_updated' ) ) 
  {
    //echo '<div class="notice notice-success">' . __( 'Thanks for updating', "fast-ebay-listings" ) . '</div>';
    delete_transient( 'fu_ebay_updated' );
  }
}
add_action( 'admin_notices', 'fu_ebay_display_update_notice' );

/**
 * Show a notice to anyone who has just installed the plugin for the first time
 * This notice shouldn't display to anyone who has just updated this plugin
 */
function fu_ebay_display_install_notice() 
{
  // Check the transient to see if we've just activated the plugin
  if( get_transient( 'fu_ebay_activated' ) ) 
  {
    echo '<div class="notice notice-success"><p>' . 
          esc_html__('Thank you for installing Fast eBay Listings.', "fast-ebay-listings" ) .
          ' <a href="' . esc_url(admin_url( 'options-general.php?page=fast-ebay-listings' )) . '">' .
          esc_html__('Visit the setting page', "fast-ebay-listings" ) .
          '</a> ' .
          esc_html__('to get started and find help.', "fast-ebay-listings" ) . 
          '</p></div>';
    // Delete the transient so we don't keep displaying the activation message
    delete_transient( 'fu_ebay_activated' );
  }
}
add_action( 'admin_notices', 'fu_ebay_display_install_notice' );

/**
 * Run this on activation
 * Set a transient so that we know we've just activated the plugin
 */
function fu_ebay_activate() 
{
  set_transient( 'fu_ebay_activated', 1 );
}
register_activation_hook( __FILE__, 'fu_ebay_activate' );

////////////////////////////////////////////////////////////////////////////////////////////////////////
// Other admin notices.


////////////////////////////////////////////////////////////////////////////////////////////////////////
// Store state of dismissed expired licence notices.

function fu_ebay_handle_admin_notice_dismissal() 
{
  if (!check_ajax_referer('fu_ebay_admin_notice', 'nonce', false)) 
  {
    fuUtils::ErrorLog(FUBABY_EBAY_PLUGIN_TITLE . ": Nonce check failed");
    die;
  }

  if (!isset($_POST['type']))
    die;

  // Pick up the notice "type" - passed via jQuery (the "data-notice" attribute on the notice)
  $type = sanitize_text_field(wp_unslash($_POST['type']));
  if ($type == "SubExpiry")
    update_option( 'fu_ebayDismissed' . $type, TRUE );
  if ($type == "AdDisclosure")
    set_transient( 'fu_ebayDismissed' . $type, 1, 7 * DAY_IN_SECONDS );
}
add_action( 'wp_ajax_dismissed_notice_handler', 'fu_ebay_handle_admin_notice_dismissal' );

/**
 * Warn users in need of EPN ad disclosure notice.
 */
function fu_ebay_display_addisclosure_warnings() 
{
  $campaignId = trim(get_option('fubaby_ebayCampaignID', ''));
  $ebayAdDisclosurePlacement = get_option('fubaby_ebayAdDisclosurePlacement', fuAdDisclosurePlacement::None);
  $ebayAdDisclosureText = get_option('fubaby_ebayAdDisclosureText', "");

  if ( get_transient( 'fu_ebayDismissedAdDisclosure' ) === false &&
    !empty($campaignId) && 
    ($ebayAdDisclosurePlacement == fuAdDisclosurePlacement::None || empty($ebayAdDisclosureText)) )
  {
    echo '<div class="notice notice-warning notice-fu-admin is-dismissible" ';
    echo 'data-notice="AdDisclosure" data-nonce="'.esc_js(wp_create_nonce("fu_ebay_admin_notice")).'"><p>' . 
    esc_html__('eBay links are being monetized via the eBay Partner Network (EPN) but no ad disclosure notice is set up.', "fast-ebay-listings" ) .
    ' <a href="' . esc_url(admin_url( 'options-general.php?page=fast-ebay-listings&tab=epn' )) . '">' .
    esc_html__('Visit the EPN setting page', "fast-ebay-listings" ) .
    '</a> ' .
    esc_html__('to ensure your site is compliant with the EPN Network Agreement.', "fast-ebay-listings" ) . 
    '</p></div>';
  }
}
add_action( 'admin_notices', 'fu_ebay_display_addisclosure_warnings' );

////////////////////////////////////////////////////////////////////////////////////////////////////////
// Handle DB updates during upgrades.

// Enable Bids and VisitLink display field by default
function fu_ebay_enable_displayfields_for_2_9_0($option, $optionDefault)
{
  $displayFields = get_option($option, $optionDefault);
  if ( !in_array(fuDisplayFields::Bids, $displayFields) )
    $displayFields[] = fuDisplayFields::Bids;
  update_option($option, $displayFields);
}

function fu_ebay_init_db_upgrades()
{
  // Perform any DB/Config updates
  $priorVersion = get_option('fubaby_ebayPluginVer', '2.8.13');
  if (version_compare($priorVersion, '2.9.0') < 0)
  {
    // Enable Bids and VisitLink display field by default
    fu_ebay_enable_displayfields_for_2_9_0('fubaby_ebayDefDisplayFieldsItem', fuEbayGlobal::DisplayFieldsItemDefault);
    fu_ebay_enable_displayfields_for_2_9_0('fubaby_ebayDefDisplayFieldsList', fuEbayGlobal::DisplayFieldsListingDefault);
    fu_ebay_enable_displayfields_for_2_9_0('fubaby_ebayDefDisplayFieldsWidget', fuEbayGlobal::DisplayFieldsListingDefault);
  }

  // Update deprecated ebayAdDisclosurePlacement options.
  // ad disclosure placement at the page bottom is no longer allowed by EPN network agreement.  Move to page top.
  if ( version_compare($priorVersion, '2.10.0') < 0 )
  {
    $ebayAdDisclosurePlacement = get_option('fubaby_ebayAdDisclosurePlacement', fuAdDisclosurePlacement::None);
    if ($ebayAdDisclosurePlacement == fuAdDisclosurePlacement::PageBottom)
      update_option('fubaby_ebayAdDisclosurePlacement', fuAdDisclosurePlacement::PageTop);
  }
  
  // Update deprecated ebayAdDisclosurePlacement options.
  // ad disclosure placement at the block bottom is no longer allowed by EPN network agreement.  Move to block top.
  if ( version_compare($priorVersion, '2.14.1') < 0 )
  {
    $ebayAdDisclosurePlacement = get_option('fubaby_ebayAdDisclosurePlacement', fuAdDisclosurePlacement::None);
    if ($ebayAdDisclosurePlacement == fuAdDisclosurePlacement::Bottom)
      update_option('fubaby_ebayAdDisclosurePlacement', fuAdDisclosurePlacement::Top);
  }


  // Update version num
  update_option('fubaby_ebayPluginVer', FUBABY_EBAY_PLUGIN_VER);
}
add_action('init', 'fu_ebay_init_db_upgrades');

// Check subscription status.
// Migrate EPN ad disclosure notice settings
function fu_ebay_init_epn_disclosure()
{
  global $g_fuSubInfoApiCall;
  if (is_null($g_fuSubInfoApiCall))
  {
    $g_fuSubInfoApiCall = new fuEbaySubInfoApiCall();
    $g_fuSubInfoApiCall->call(true);
  }
  
  // Override ad disclosure placement and notice for non-subscribers.
  if ( $g_fuSubInfoApiCall->getRespSuccess() && !$g_fuSubInfoApiCall->isSubscriber() )
  {
    // Necessary to comply with latest EPN network agreement ad disclosure guidelines
    $ebayAdDisclosureText = get_option('fubaby_ebayAdDisclosureText', '');
    switch ( get_option('fubaby_ebayAdDisclosurePlacement', fuAdDisclosurePlacement::None) )
    {
    case fuAdDisclosurePlacement::Top:
    case fuAdDisclosurePlacement::Bottom:
      if ($ebayAdDisclosureText != fuEbayDefaultText::AdDisclosure1())
        update_option('fubaby_ebayAdDisclosureText', fuEbayDefaultText::AdDisclosure1());
      break;

    case fuAdDisclosurePlacement::PageTop:
      if ($ebayAdDisclosureText != fuEbayDefaultText::AdDisclosure2())
        update_option('fubaby_ebayAdDisclosureText', fuEbayDefaultText::AdDisclosure2());
      break;

    case fuAdDisclosurePlacement::None:
    case fuAdDisclosurePlacement::PageBottom:
    default:
      update_option('fubaby_ebayAdDisclosurePlacement', fuAdDisclosurePlacement::Top);
      if ($ebayAdDisclosureText != fuEbayDefaultText::AdDisclosure1())
        update_option('fubaby_ebayAdDisclosureText', fuEbayDefaultText::AdDisclosure1());
      break;
    }
  }
}
add_action('init', 'fu_ebay_init_epn_disclosure');


////////////////////////////////////////////////////////////////////////////////////////////////////////
// Other utility methods

function fu_ebay_subonly_suffix(string $label)
{
  return $label . ' ' . __('[Subscribers Only]', "fast-ebay-listings");
}

<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

require_once __DIR__."/../constants.php";
require_once __DIR__."/../apicall_categories.php";


////////////////////////////////////////////////////////////////////////////////////////////////////////
// Add category choose UI to footer.
function fu_ebay_admincatchooser() 
{
  echo '<div id="fu_ebay_cat_popup_overlay">
  <div id="fu_ebay_cat_popup_content">
  <h2>' . esc_html(FUBABY_EBAY_PLUGIN_TITLE) . esc_html__(" - eBay Category Chooser", "fast-ebay-listings") . '</h2>
  <button id="fu_ebay_cat_popup_cancel" class="fu_ebay_cat_popup_button">X</button>';

  for ($i=1; $i<=FU_CATEGORYMAXDEPTH; ++$i)
  {
    echo '<div class="fu_ebay_cat_popup_catlist_container">';
    echo '<select class="fu_ebay_cat_popup_catlist" id="fu_ebay_cat_list_l'.esc_attr($i).'" name="cat_list_l'.esc_attr($i).'" cat_depth="'.esc_attr($i).'" size="12"></select>';
    echo '<div class="fu_ebay_cat_popup_catlist_loading" id="fu_ebay_cat_list_loading_l'.esc_attr($i).'">' . esc_html__("Loading...", "fast-ebay-listings") . '</div>';
    echo '</div>';
  }

  echo '
  <div id="fu_ebay_cat_popup_chosenrow">
    <button id="fu_ebay_cat_popup_clearchosen" class="fu_ebay_cat_popup_button">' . esc_html__("Clear selection/Use default", "fast-ebay-listings") . '</button>
    <input type="text" id="fu_ebay_cat_popup_chosen" name="fu_ebay_cat_popup_chosen" readonly>
    <input type="hidden" id="fu_ebay_cat_popup_chosencatid" name="fu_ebay_cat_popup_chosencatid">
    <button id="fu_ebay_cat_popup_close" class="fu_ebay_cat_popup_button">' . esc_html__("Use category", "fast-ebay-listings") . '</button>
  </div>
  </div></div>
  <script>
  var fu_ebay_adminurl = "' . esc_js(admin_url('admin-ajax.php')) . '";
  var fu_ebay_catnonce = "' . esc_js(wp_create_nonce("fu_cat_chooser")) . '";
  </script>
  ';
}
add_action('admin_footer', 'fu_ebay_admincatchooser');

// AJAX entry function for category chooser
function fu_ebay_load_categories() 
{
  if (!check_ajax_referer('fu_cat_chooser', 'nonce', false)) 
  {
    die('Nonce check failed');
  }

  $jsonResp = null;
  if (isset($_POST['fu_ebay_catid']))
  {
    $apicall = new fuEbayCategoriesApiCall(intval($_POST['fu_ebay_catid']));
    $apicall->getChildren = isset($_POST['fu_ebay_getChildren']) ? intval($_POST['fu_ebay_getChildren']) : 0;
    $apicall->getSiblings = isset($_POST['fu_ebay_getSiblings']) ? intval($_POST['fu_ebay_getSiblings']) : 0;
    $apicall->getParents = isset($_POST['fu_ebay_getParents']) ? intval($_POST['fu_ebay_getParents']) : 0;
    $jsonResp = $apicall->call(true);
  }

  if (!is_null($jsonResp))
    wp_send_json($jsonResp);
  else
    wp_send_json(
      sprintf(
        /* translators: %d: category ID */
        __("%d - Category ID query failed! Possibly invalid or out of date.", "fast-ebay-listings"),
        isset($_POST['fu_ebay_catid']) ? intval($_POST['fu_ebay_catid']) : null));
}

add_action( 'wp_ajax_fu_ebay_load_categories', 'fu_ebay_load_categories' );
add_action( 'wp_ajax_nopriv_fu_ebay_load_categories', 'fu_ebay_load_categories' );
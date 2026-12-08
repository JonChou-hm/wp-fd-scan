<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

require_once __DIR__."/apicall_browse_search.php";
require_once __DIR__."/widget_search.php";
 
 ////////////////////////////////////////////////////////////////////////////////////////////////////////
// Dynamic eBay search widget
// Attempts to search eBay for items relating to current wordpress page displayed.
// Will use post title, term title or blog title.
class fuEbayWidgetSearchDynamic extends fuEbayWidgetSearch 
{
	// constructor
	function __construct($name = '') 
	{
    if (empty($name)) $name = __('Fast eBay Dynamic Search', 'fast-ebay-listings');
    parent::__construct($name);
    $this->descriptionText =  __('This widget presents an eBay search similar to the Fixed Search Width widget, however, the search query is dynamically driven by the current page displayed.', 'fast-ebay-listings');
	}
  
  protected function jqueryMetaKeyUpdate_e($value)
  {
    $js = "jQuery('#" . esc_js($this->get_field_id( 'querymetakey' )) . "').val('" . ($value) . "').trigger('change');";
    $js .= "return false;";
    echo esc_js($js);
  }

  protected function formQueryFields($instance)
  {
    $query = ! empty( $instance['query'] ) ? $instance['query'] : '';
    $querymetakey = ! empty( $instance['querymetakey'] ) ? $instance['querymetakey'] : FUBABY_EBAY_META_KEY_PREFIX . 'query';
    
    

    ?>
    <p>
      <fieldset style="border: 1px solid; padding: 5px 10px;">
      <legand><?php esc_html_e('Search Query', 'fast-ebay-listings'); ?></legand> 
      <p>
      <label for="<?php echo esc_attr( $this->get_field_id( 'querymetakey' ) ); ?>"><?php esc_html_e('1st Choice: Search Query from Metadata Key', 'fast-ebay-listings'); ?></label> 
      <input class="widefat" <?php $this->formIdNameAttrs('querymetakey'); ?> type="text" value="<?php echo esc_attr($querymetakey); ?>">
      <div>
        <?php esc_html_e('Set to: ', 'fast-ebay-listings'); ?>
        <a href="#" onclick="<?php $this->jqueryMetaKeyUpdate_e(FUBABY_EBAY_META_KEY_PREFIX . "query"); ?>"><?php esc_html_e('Default', 'fast-ebay-listings'); ?></a> | 
        <a href="#" onclick="<?php $this->jqueryMetaKeyUpdate_e("_yoast_wpseo_focuskw"); ?>"><?php esc_html_e('Yoast Focus Keyword', 'fast-ebay-listings'); ?></a>
      </div>
      </p>
      <p>
      <label><?php esc_html_e('2nd Choice: Post Title for Search Query', 'fast-ebay-listings'); ?></label> 
      <div style="display: flex; flex-direction: row;">
      <input style="margin: 5px;" type="checkbox" <?php $this->formIdNameAttrs('queryposttitle'); ?>
      <?php if (isset($instance['queryposttitle'])) checked($instance['queryposttitle'], 'on'); ?>>
      <label style="width: 25%; margin-right: 5px;" for="<?php echo esc_attr( $this->get_field_id('queryposttitle') ); ?>"><?php esc_html_e('Enabled', 'fast-ebay-listings'); ?></label>
      </div>
      </p>
      <p>
      <label for="<?php echo esc_attr( $this->get_field_id( 'query' ) ); ?>"><?php esc_html_e('3rd Choice: Fallback Search Query', 'fast-ebay-listings'); ?></label> 
      <input class="widefat" <?php $this->formIdNameAttrs('query'); ?> type="text" value="<?php echo esc_attr($query); ?>">
      </p>
    </fieldset>
    </p>
    <?php
  }

	// widget update
	public function update($new_instance, $old_instance) 
	{
    $instance = parent::update($new_instance, $old_instance);

    // Fields
    $instance['querymetakey'] = wp_strip_all_tags($new_instance['querymetakey']);
    $instance['queryposttitle'] = isset($new_instance['queryposttitle']) ? $new_instance['queryposttitle'] : '';
    return $instance;
	}

	// widget display
	function widget($args, $instance) 
	{
    // Dynamic derive query from current page meta fields, title, term or blog title
    $usedFallback = false;
    $query = $this->determineSearchQuery($instance, $usedFallback);
     
    extract( $args );
    // these are the widget options
    $title = apply_filters('widget_title', $instance['title']);
    $content = ! empty( $instance['content'] ) ? $instance['content'] : $query;
    $category = ! empty( $instance['category'] ) ? $instance['category'] : '';
    $seller = ! empty( $instance['seller'] ) ? $instance['seller'] : '';
    $sellertype = ! empty( $instance['sellertype'] ) ? $instance['sellertype'] : '';
    $searchlocation = ! empty( $instance['searchlocation'] ) ? $instance['searchlocation'] : '';
    $buyingoptions = ! empty( $instance['buyingoptions'] ) ? $instance['buyingoptions'] : '';
    $columns = ! empty( $instance['columns'] ) ? $instance['columns'] : 1;
    $rows = ! empty( $instance['rows'] ) ? $instance['rows'] : 1;
    $minprice = ! empty( $instance['minprice'] ) ? $instance['minprice'] : '';
    $maxprice = ! empty( $instance['maxprice'] ) ? $instance['maxprice'] : '';
    $minbids = ! empty( $instance['minbids'] ) ? $instance['minbids'] : '';
    $maxbids = ! empty( $instance['maxbids'] ) ? $instance['maxbids'] : '';
    $customid = ! empty( $instance['customid'] ) ? $instance['customid'] : '';
    $picwidth = ! empty( $instance['picwidth'] ) ? $instance['picwidth'] : get_option("fubaby_ebayPicWidthWidget");
    $slideshow = ! empty( $instance['slideshow'] ) ? $instance['slideshow'] : 'None';
    $slides = ! empty( $instance['slides'] ) ? $instance['slides'] : 3;
    
    echo $before_widget;
    // Display the widget
    ob_start();    

    // Check if title is set
    if ( $title )
      echo $before_title . esc_html($title) . $after_title;
        
    $apicall = new fuEbayBrowseSearchApiCall($content);
    $apicall->isWidget = true;
    $apicall->setCachingOptions(FUBABY_EBAY_CALLCACHEEXPIRYDYNSEARCH); // Longer cache expiry to mitigate greater variations. 
    $apicall->picWidth = intval($picwidth);
    $apicall->setQuery($query);
    $apicall->setCustomId($customid);
    $apicall->setCategories($category);
    $apicall->setSellers($seller);
    $apicall->setSellerType($sellertype);
    $apicall->setSearchLocation($searchlocation);
    $apicall->setBuyingOptions($buyingoptions);
    $apicall->presentation->setTableSize($columns, $rows);
    $apicall->presentation->setSlideShow($slideshow, $slides);
    $apicall->minPrice = $minprice;
    $apicall->maxPrice = $maxprice;
    $apicall->minBids = $minbids;
    $apicall->maxBids = $maxbids;
    $apicall->arrangement = (int)get_option('fubaby_ebayDefArrangementWidget', fuEbayArrangement::TitleBelow);    
    $html = $apicall->call(true); // No deferred loading, need to ascertain if any results and if we need to use fallback query.

    // If no results and we have a default fallback search query we've not already used, make a second apicall.
    if (!$usedFallback && $apicall->getResultCount() == 0 && !empty($instance['query']))
    {
      echo wp_kses_post("<!-- Query: '$query' returned zero results, falling back to default query. -->");

      $apicall = new fuEbayBrowseSearchApiCall($content);
      $apicall->isWidget = true;
      $apicall->setCachingOptions(FUBABY_EBAY_CALLCACHEEXPIRYDYNSEARCH); // Longer cache expiry to mitigate greater variations. 
      $apicall->picWidth = intval($picwidth);
      $apicall->setQuery($instance['query']);
      $apicall->setCustomId($customid);
      $apicall->setCategories($category);
      $apicall->setSellers($seller);
      $apicall->setSellerType($sellertype);
      $apicall->setSearchLocation($searchlocation);
      $apicall->setBuyingOptions($buyingoptions);
      $apicall->presentation->setTableSize($columns, $rows);
      $apicall->presentation->setSlideShow($slideshow, $slides);
      $apicall->minPrice = $minprice;
      $apicall->maxPrice = $maxprice;
      $apicall->minBids = $minbids;
      $apicall->maxBids = $maxbids;
      $apicall->arrangement = (int)get_option('fubaby_ebayDefArrangementWidget', fuEbayArrangement::TitleBelow);    
      $html = $apicall->call();
    }

    global $allowedposttags;  // WP global
    echo wp_kses($html, array_merge($allowedposttags, array(
      'span' => array(
        'class' => true,
        'id' => true,
        'onclick' => true,
      ),
      'script' => array(
        'type' => true
      )
    )));

    echo $after_widget;
    echo ob_get_clean();
	}

  // Dynamic derive query from current page meta fields, title, term or blog title
  public function determineSearchQuery(array &$instance, bool &$usedFallback) : string 
	{
    $query = "";
    if (is_singular())
    {
      // 1st choice: search query from given metadata key, user given or default.
      $querymetakey = isset($instance['querymetakey']) ? $instance['querymetakey'] : FUBABY_EBAY_META_KEY_PREFIX . "query";
      $queryposttitle = isset($instance['queryposttitle']) ? boolval($instance['queryposttitle']) : true; // default to enabled
      $query = get_post_meta(get_the_ID(), $querymetakey, true);

      // 2nd choice: use page/post title
      if ($queryposttitle && empty($query))
        $query = get_the_title();

      // use any other metadata values to fine tune the query.
      $metaValue = get_post_meta(get_the_ID(), FUBABY_EBAY_META_KEY_PREFIX . "category", true);
      if (!empty($metaValue))
        $instance['category'] = $metaValue;
      $metaValue = get_post_meta(get_the_ID(), FUBABY_EBAY_META_KEY_PREFIX . "seller", true);
      if (!empty($metaValue))
        $instance['seller'] = $metaValue;
      $metaValue = get_post_meta(get_the_ID(), FUBABY_EBAY_META_KEY_PREFIX . "minprice", true);
      if (!empty($metaValue))
        $instance['minprice'] = $metaValue;
      $metaValue = get_post_meta(get_the_ID(), FUBABY_EBAY_META_KEY_PREFIX . "maxprice", true);
      if (!empty($metaValue))
        $instance['maxprice'] = $metaValue;
      $metaValue = get_post_meta(get_the_ID(), FUBABY_EBAY_META_KEY_PREFIX . "minbids", true);
      if (!empty($metaValue))
        $instance['minbids'] = $metaValue;
      $metaValue = get_post_meta(get_the_ID(), FUBABY_EBAY_META_KEY_PREFIX . "maxbids", true);
      if (!empty($metaValue))
        $instance['maxbids'] = $metaValue;
    }

    //if (empty($query))
    //  $query = single_term_title('', false);

    // 3rd choice: use default query.
    if (empty($query) && isset($instance['query']))
    {
      $query = $instance['query'];
      $usedFallback = true;
    }
    
    return $query;
  }
}
 
// register widget
function fuEbayWidgetSearchDynamicRegisterFunc() { return register_widget("fuEbayWidgetSearchDynamic"); }
add_action('widgets_init', 'fuEbayWidgetSearchDynamicRegisterFunc');
 
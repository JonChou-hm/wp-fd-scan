<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

require_once __DIR__."/apicall_browse_search.php";

////////////////////////////////////////////////////////////////////////////////////////////////////////
// Basic eBay search widget
class fuEbayWidgetSearch extends WP_Widget 
{
  protected $descriptionText = "";

	// constructor
	function __construct($name = '') 
	{
    if (empty($name)) $name = __('Fast eBay Fixed Search', 'fast-ebay-listings');
    parent::__construct(false, $name);
    add_action( "admin_print_scripts-widgets.php", array( __CLASS__, 'registerValidationScript' ) );
	}

  static function registerValidationScript() {
    wp_register_script( 'fu_ebay_widget_script', plugins_url( '/widget_validation.js', __FILE__ ),  array( 'jquery', 'wp-i18n'), FUBABY_EBAY_PLUGIN_VER, false);
    wp_enqueue_script( 'fu_ebay_widget_script');
  }  

  protected function formIdNameAttrs($field)
  {
    echo "id=\"" . esc_attr( $this->get_field_id($field) ) . "\" name=\"" . esc_attr( $this->get_field_name($field) ) ."\"";
  }

  protected function formQueryFields($instance)
  {
    $query = ! empty( $instance['query'] ) ? $instance['query'] : '';

    ?>
    <p>
    <label for="<?php echo esc_attr( $this->get_field_id( 'query' ) ); ?>"><?php esc_html_e('Search Query', 'fast-ebay-listings'); ?></label> 
    <input class="widefat" <?php $this->formIdNameAttrs('query'); ?> type="text" value="<?php echo esc_attr($query); ?>">
    </p>
    <?php
  }

	/**
   * Echo the widget form
   */
	public function form($instance) : string
	{	
    $title = ! empty( $instance['title'] ) ? $instance['title'] : '';
    $content = ! empty( $instance['content'] ) ? $instance['content'] : '';
    $category = ! empty( $instance['category'] ) ? $instance['category'] : '';
    $seller = ! empty( $instance['seller'] ) ? $instance['seller'] : '';
    $sellertype = ! empty( $instance['sellertype'] ) ? $instance['sellertype'] : '';
    $searchlocation = ! empty( $instance['searchlocation'] ) ? $instance['searchlocation'] : '';
    $columns = ! empty( $instance['columns'] ) ? $instance['columns'] : 1;
    $rows = ! empty( $instance['rows'] ) ? $instance['rows'] : 1;
    $minprice = ! empty( $instance['minprice'] ) ? $instance['minprice'] : '';
    $maxprice = ! empty( $instance['maxprice'] ) ? $instance['maxprice'] : '';
    $minbids = ! empty( $instance['minbids'] ) ? $instance['minbids'] : '';
    $maxbids = ! empty( $instance['maxbids'] ) ? $instance['maxbids'] : '';
    $sort  = ! empty( $instance['sort'] ) ? $instance['sort'] : '';
    $customid = ! empty( $instance['customid'] ) ? $instance['customid'] : '';
    $picwidth = ! empty( $instance['picwidth'] ) ? $instance['picwidth'] : '';
    $slideshow = ! empty( $instance['slideshow'] ) ? $instance['slideshow'] : 'None';    
    $slides = ! empty( $instance['slides'] ) ? $instance['slides'] : 3;
    ?>
  		<p><?php echo esc_html($this->descriptionText); ?></p>
  		<p>
  		<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_attr_e( 'Widget Title', 'fast-ebay-listings' ); ?></label> 
  		<input class="widefat" <?php $this->formIdNameAttrs('title'); ?> type="text" value="<?php echo esc_attr( $title ); ?>">
  		</p>
  		<p>
  		<label for="<?php echo esc_attr( $this->get_field_id( 'content' ) ); ?>"><?php esc_attr_e( 'Results Title', 'fast-ebay-listings' ); ?></label> 
  		<input class="widefat" <?php $this->formIdNameAttrs('content'); ?> type="text" value="<?php echo esc_attr( $content ); ?>">
  		</p>
      <?php 
      // Echo the query form fields that maybe overidden in child classes. 
      $this->formQueryFields($instance); 
      ?>
      <p>
  		<label for="<?php echo esc_attr( $this->get_field_id( 'category' ) ); ?>"><?php esc_attr_e( 'Category ID', 'fast-ebay-listings' ); ?></label> 
  		<input class="widefat fu_ebay_category_input" <?php $this->formIdNameAttrs('category'); ?> type="text" value="<?php echo esc_attr($category); ?>" placeholder="<?php echo esc_attr(get_option("fubaby_ebayDefCategory")); ?>">
  		</p>
  		<p>
  		<label for="<?php echo esc_attr( $this->get_field_id( 'seller' ) ); ?>"><?php esc_attr_e( 'Seller', 'fast-ebay-listings' ); ?></label> 
  		<input class="widefat" <?php $this->formIdNameAttrs('seller'); ?> type="text" value="<?php echo esc_attr($seller); ?>" placeholder="<?php echo esc_attr(get_option("fubaby_ebayDefSeller")); ?>">
  		</p>
  		<p>
  		<label for="<?php echo esc_attr( $this->get_field_id( 'sellertype' ) ); ?>"><?php esc_attr_e( 'Seller Type', 'fast-ebay-listings' ); ?></label> 
      <select class="widefat" <?php $this->formIdNameAttrs('sellertype'); ?> >
      <?php foreach (fuEbaySellerType::$Labels as $value => $desc) printf('<option value="%1$s" %2$s>%3$s</option>', esc_attr($value), $sellertype == $value ? 'selected' : '', esc_html($desc)); ?>    
      </select>
  		</p>
  		<p>
  		<label for="<?php echo esc_attr( $this->get_field_id( 'searchlocation' ) ); ?>"><?php esc_attr_e( 'Search Location', 'fast-ebay-listings' ); ?></label> 
      <select class="widefat" <?php $this->formIdNameAttrs('searchlocation'); ?> >
      <?php printf('<option value="%1$s" %2$s>%3$s</option>', '', $searchlocation == '' ? 'selected' : '', esc_html_e( 'Use settings default', 'fast-ebay-listings' )); ?>
      <?php foreach (fuEbayItemLocation::$Labels as $value => $desc) printf('<option value="%1$s" %2$s>%3$s</option>', esc_attr($value), $searchlocation == $value ? 'selected' : '', esc_html($desc)); ?>
      </select>
  		</p>
  		<p>
  		<label for="<?php echo esc_attr( $this->get_field_id( 'buyingoptions' ) ); ?>"><?php esc_attr_e( 'Buying Options', 'fast-ebay-listings' ); ?></label>
      <div style="display: flex; flex-direction: row;">
      <?php foreach (fuEbayBuyingOptions::$Labels as $value => $desc) : ?>
      <input style="margin: 5px;" type="checkbox" <?php $this->formIdNameAttrs('buyingoptions_' . $value); ?> 
      <?php if (isset($instance['buyingoptions_'.$value])) checked($instance['buyingoptions_'.$value], 'on'); ?>>
      <label style="width: 25%; margin-right: 5px;" for="<?php echo esc_attr( $this->get_field_id( 'buyingoptions_' . $value ) ); ?>"><?php echo esc_html($desc) ?></label>
      <?php endforeach; ?>
      </div>
 		  </p>
  		<p>
  		<label for="<?php echo esc_attr( $this->get_field_id( 'minprice' ) ); ?>"><?php esc_attr_e( 'Min / Max Price', 'fast-ebay-listings' ); ?></label><br/> 
      <div style="display: flex; flex-direction: row;">
  		<input style="width: 40%; margin-right: 5px;" <?php $this->formIdNameAttrs('minprice'); ?> type="number" min="0" value="<?php echo esc_attr($minprice); ?>">
  		<input style="width: 40%; margin-right: 5px;" <?php $this->formIdNameAttrs('maxprice'); ?> type="number" min="0" value="<?php echo esc_attr($maxprice); ?>">
      </div>
  		</p>
  		<p>
  		<label for="<?php echo esc_attr( $this->get_field_id( 'minbids' ) ); ?>"><?php esc_attr_e( 'Min / Max Auction Bids', 'fast-ebay-listings' ); ?></label><br/> 
      <div style="display: flex; flex-direction: row;">
  		<input style="width: 40%; margin-right: 5px;" <?php $this->formIdNameAttrs('minbids'); ?> type="number" min="0" value="<?php echo esc_attr($minbids); ?>">
  		<input style="width: 40%; margin-right: 5px;" <?php $this->formIdNameAttrs('maxbids'); ?> type="number" min="0" value="<?php echo esc_attr($maxbids); ?>">
      </div>
  		</p>
  		<p>
  		<label for="<?php echo esc_attr( $this->get_field_id( 'sort' ) ); ?>"><?php esc_attr_e( 'Sorting', 'fast-ebay-listings' ); ?></label> 
      <select class="widefat" <?php $this->formIdNameAttrs('sort'); ?>>
      <?php foreach (fuEbaySortOrder::$Labels as $value => $desc) printf('<option value="%1$s" %2$s>%3$s</option>', esc_attr($value), $sort == $value ? 'selected' : '', esc_html($desc)); ?>    
      </select>
  		</p>
  		<p>
  		<label for="<?php echo esc_attr( $this->get_field_id( 'picwidth' ) ); ?>"><?php esc_attr_e( 'Picture Width', 'fast-ebay-listings' ); ?></label> 
  		<input class="widefat" <?php $this->formIdNameAttrs('picwidth'); ?> type="number" min="0" max="4096" value="<?php echo esc_attr($picwidth); ?>" placeholder="<?php echo esc_attr(get_option("fubaby_ebayPicWidthWidget")); ?>">
  		</p>
  		<p>
  		<label for="<?php echo esc_attr( $this->get_field_id( 'slideshow' ) ); ?>"><?php esc_attr_e( 'Slideshow/Pagination Style and Num Slides/Pages', 'fast-ebay-listings' ); ?></label><br/>
      <div style="display: flex; flex-direction: row;">
      <select style="width: 40%; margin-right: 5px;"  <?php $this->formIdNameAttrs('slideshow'); ?> id="<?php echo esc_attr( $this->get_field_id( 'slideshow' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'slideshow' ) ); ?>" >
      <?php foreach (fuSlideShowStyle::$Labels as $value => $desc) printf('<option value="%1$s" %2$s>%3$s</option>', esc_attr($value), $slideshow == $value ? 'selected' : '', esc_html($desc)); ?>    
      </select>
  		<input style="width: 40%; margin-right: 5px;" <?php $this->formIdNameAttrs('slides'); ?> type="number" min="1" value="<?php echo esc_attr($slides); ?>" placeholder="<?php echo esc_attr(get_option("fubaby_ebayDefNumSlides")); ?>">
      </div>
      </p>
      <p>
  		<label for="<?php echo esc_attr( $this->get_field_id( 'columns' ) ); ?>"><?php esc_attr_e( 'Results Columns and Rows, per Slide/Page', 'fast-ebay-listings' ); ?></label><br/> 
      <div style="display: flex; flex-direction: row;">
  		<input style="width: 40%; margin-right: 5px;" <?php $this->formIdNameAttrs('columns'); ?> type="number" min="1" max="8" value="<?php echo esc_attr($columns); ?>" placeholder="<?php echo esc_attr(get_option("fubaby_ebayDefColumns")); ?>">
  		<input style="width: 40%; margin-right: 5px;" <?php $this->formIdNameAttrs('rows'); ?> type="number" min="1" value="<?php echo esc_attr($rows); ?>" placeholder="<?php echo esc_attr(get_option("fubaby_ebayDefRows")); ?>">
      </div>
  		</p>
  		<p>
  		<label for="<?php echo esc_attr( $this->get_field_id( 'customid' ) ); ?>"><?php esc_attr_e( 'Custom ID', 'fast-ebay-listings' ); ?></label> 
  		<input class="widefat" <?php $this->formIdNameAttrs('customid'); ?> type="text" value="<?php echo esc_attr($customid); ?>" placeholder="<?php echo esc_attr(get_option("fubaby_ebayDefCustomID")); ?>">
  		</p>
      <?php 

      return "";
	}



	// widget update
	public function update($new_instance, $old_instance) 
	{
    $instance = $old_instance;
    // Fields
    $instance['title'] = wp_strip_all_tags($new_instance['title']);
    $instance['content'] = wp_strip_all_tags($new_instance['content']);
    $instance['query'] = wp_strip_all_tags($new_instance['query']);
    $instance['category'] = wp_strip_all_tags($new_instance['category']);
    $instance['seller'] = wp_strip_all_tags($new_instance['seller']);
    $instance['sellertype'] = wp_strip_all_tags($new_instance['sellertype']);
    $instance['searchlocation'] = wp_strip_all_tags($new_instance['searchlocation']);
    foreach (fuEbayBuyingOptions::$Labels as $value => $desc)
    {
      $instance['buyingoptions_'.$value] = isset($new_instance['buyingoptions_'.$value]) ? $new_instance['buyingoptions_'.$value] : '';
    }
    $instance['columns'] = intval($new_instance['columns']);
    $instance['rows'] = intval($new_instance['rows']);
    $instance['minprice'] = intval($new_instance['minprice']);
    $instance['maxprice'] = intval($new_instance['maxprice']);
    $instance['minbids'] = intval($new_instance['minbids']);
    $instance['maxbids'] = intval($new_instance['maxbids']);
    $instance['sort'] = wp_strip_all_tags($new_instance['sort']);    
    $instance['customid'] = wp_strip_all_tags($new_instance['customid']);
    $instance['picwidth'] = wp_strip_all_tags($new_instance['picwidth']);
    $instance['slideshow'] = wp_strip_all_tags($new_instance['slideshow']);
    $instance['slides'] = intval($new_instance['slides']);
    return $instance;
	}

	// widget display
	public function widget($args, $instance) 
	{    
    extract( $args );
    // these are the widget options
    $title = apply_filters('widget_title', $instance['title']);
    $content = ! empty( $instance['content'] ) ? $instance['content'] : '';
    $query = ! empty( $instance['query'] ) ? $instance['query'] : '';
    $category = ! empty( $instance['category'] ) ? $instance['category'] : '';
    $seller = ! empty( $instance['seller'] ) ? $instance['seller'] : '';
    $sellertype = ! empty( $instance['sellertype'] ) ? $instance['sellertype'] : '';
    $searchlocation = ! empty( $instance['searchlocation'] ) ? $instance['searchlocation'] : '';
    $buyingoptionsArr = array();
    foreach (fuEbayBuyingOptions::$Labels as $value => $desc)
    {
      if (isset($instance['buyingoptions_'.$value]) && $instance['buyingoptions_'.$value] == 'on') $buyingoptionsArr[] = $value;
    }
    $buyingoptions = implode("|", $buyingoptionsArr);
    $columns = ! empty( $instance['columns'] ) ? $instance['columns'] : 1;
    $rows = ! empty( $instance['rows'] ) ? $instance['rows'] : 1;
    $minprice = ! empty( $instance['minprice'] ) ? $instance['minprice'] : '';
    $maxprice = ! empty( $instance['maxprice'] ) ? $instance['maxprice'] : '';
    $minbids = ! empty( $instance['minbids'] ) ? $instance['minbids'] : '';
    $maxbids = ! empty( $instance['maxbids'] ) ? $instance['maxbids'] : '';
    $sort  = ! empty( $instance['sort'] ) ? $instance['sort'] : '';
    $customid = ! empty( $instance['customid'] ) ? $instance['customid'] : '';
    $picwidth = ! empty( $instance['picwidth'] ) ? $instance['picwidth'] : get_option("fubaby_ebayPicWidthWidget");
    $slideshow = ! empty( $instance['slideshow'] ) ? $instance['slideshow'] : 'None';
    $slides = ! empty( $instance['slides'] ) ? $instance['slides'] : 3;
    
    echo $before_widget;
    // Display the widget
    ob_start();    

    // Check if title is set
    if ( $title ) {
      echo $before_title . esc_html($title) . $after_title;
    }
    
    $apicall = new fuEbayBrowseSearchApiCall($content);
    $apicall->isWidget = true;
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
    $apicall->setSortOrder($sort);
    $apicall->arrangement = (int)get_option('fubaby_ebayDefArrangementWidget', fuEbayArrangement::TitleBelow);

    $html = $apicall->call();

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
}

// register widget
function fuEbayWidgetSearchRegisterFunc() { return register_widget("fuEbayWidgetSearch"); }
add_action('widgets_init', 'fuEbayWidgetSearchRegisterFunc');

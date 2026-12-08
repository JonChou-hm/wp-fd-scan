<?php

class DPC_Module_Basic_Sitemaps {
	
	var $dpc				= null;
	var $isSubmodule		= true;
	var $moduleDirectory 	= 'basic/';
	var $moduleTitle 		= '';
	var $optionsHook		= 'dpc-basic-sitemaps';
	var $settingsFile		= false;
	var $settings 			= array();
	var $rewritePatterns	= array();

	function __construct(&$dpc){
		$this->dpc 			= $dpc;
		$this->moduleTitle	= esc_html__('Sitemaps', 'delucks-seo');
		$this->settingsFile = dirname(__FILE__) . '/settings.xml';
		$this->settings 	= $this->dpc->getModuleSettings('basic_sitemaps');
		// Early exit if module is disabled
		if ( ! $this->dpc->moduleIsActive( 'basic_sitemaps' ) ) {
			return;
		}
		// Hook into 'init' with a priority less than 10 to disable default sitemaps early
		add_action('init', array($this, 'disable_default_sitemaps'), 5);

		add_action('init', array($this, 'rewriteRules'), 100);
		add_filter('query_vars', array($this, 'add_dpc_custom_sitemap_query_var'));
		add_action('template_redirect', array($this, 'handle_dpc_custom_sitemap_request'));
		
		add_action('init', array($this, 'check_and_update_index_now_file'));

        // Enqueue scripts
        add_action('admin_enqueue_scripts', array($this, 'enqueue_instant_indexing_scripts'));

        // AJAX action
        add_action('wp_ajax_instant_indexing_submit', array($this, 'handle_instant_indexing_ajax'));

        // Add custom bulk action and row action
        add_filter('bulk_actions-edit-post', array($this, 'custom_bulk_action_instant_indexing'));
        add_filter('bulk_actions-edit-page', array($this, 'custom_bulk_action_instant_indexing'));
        add_filter('post_row_actions', array($this, 'add_instant_indexing_action'), 10, 2);
        add_filter('page_row_actions', array($this, 'add_instant_indexing_action'), 10, 2);
	}

	// Method to disable default WordPress sitemaps
	public function disable_default_sitemaps(){
		add_filter('wp_sitemaps_enabled', '__return_false');
	}

	function getLang($objectID = 0){
		$lang = $this->dpc->oFunctions->getPostLang($objectID, false);
		$lang = substr($lang, 0, (strpos($lang, '_') ? strpos($lang, '_') : 2));
		return $lang;
	}

	function rewriteRules(){
		flush_rewrite_rules();

		// Add custom rewrite rule for sitemap.xml
		// add_rewrite_rule('^sitemap\.xml$', 'index.php?dpc_custom_sitemap=1', 'top');
		
		$patterns = array();
		
		if(
			(isset($this) && isset($this->settings['default']) && isset($this) && isset($this->settings['default']['status']) && $this->settings['default']['status'] == 'on') ||
		    (isset($this) && isset($this->settings['custom']) && isset($this) && isset($this->settings['custom']['status']) && $this->settings['custom']['status'] == 'on' && isset($this) && isset($this->settings['custom']['url']) && strlen($this->settings['custom']['url']))
			){
			add_rewrite_rule('^sitemap\.xml$', 'index.php?dpc_custom_sitemap=1', 'top');
			// $patterns[preg_quote('sitemap.xml')] = 'index.php?feed=sitemap';
			// add_feed('sitemap', array($this, 'load_template_sitemap'), 10, 1);

			foreach($this->getSitemapPostTypes() as $name){
				$patterns[preg_quote('sitemap-posttype-'.$name.'.xml')] = 'index.php?feed=sitemap-posttype-'.$name;
				$patterns[preg_quote('sitemap-posttype-'.$name) . '\-([0-9]+)?\.xml'] = 'index.php?feed=sitemap-posttype-'.$name.'&s=$matches[1]';
				add_feed('sitemap-posttype-'.$name, array($this, 'load_template_sitemap'), 10, 1);
			}
		}

		if(isset($this) && isset($this->settings['images']) && isset($this) && isset($this->settings['images']['status']) && $this->settings['images']['status'] == 'on'){
			$patterns[preg_quote('image-sitemap.xml')] = 'index.php?feed=sitemap-image';
			$patterns[preg_quote('image-sitemap') . '\-([0-9]+)?\.xml'] = 'index.php?feed=sitemap-image&s=$matches[1]';
			add_feed('sitemap-image', array($this, 'load_template_sitemap'), 10, 1);
		}

		if(isset($this) && isset($this->settings['videos']) && isset($this) && isset($this->settings['videos']['status']) && $this->settings['videos']['status'] == 'on'){
			$patterns[preg_quote('video-sitemap.xml')] = 'index.php?feed=sitemap-video';
			$patterns[preg_quote('video-sitemap') . '\-([0-9]+)?\.xml'] = 'index.php?feed=sitemap-video&s=$matches[1]';
			add_feed('sitemap-video', array($this, 'load_template_sitemap'), 10, 1);
		}

		if(isset($this) && isset($this->settings['googlenews']) && isset($this) && isset($this->settings['googlenews']['status']) && $this->settings['googlenews']['status'] == 'on'){
			$patterns[preg_quote('news-sitemap.xml')] = 'index.php?feed=sitemap-news';
			$patterns[preg_quote('news-sitemap') . '\-([0-9]+)?\.xml'] = 'index.php?feed=sitemap-news&s=$matches[1]';
			add_feed('sitemap-news', array($this, 'load_template_sitemap'), 10, 1);
		}

		foreach($patterns as $pattern => $rule){
			add_rewrite_rule($pattern, $rule, 'top');
		}
	}

	function handle_dpc_custom_sitemap_request() {
		if (get_query_var('dpc_custom_sitemap')) {
			// Load the feed-sitemap.php template
			load_template(dirname(__FILE__) . '/inc/feed-sitemap.php');
			exit;
		}
	}

	function add_dpc_custom_sitemap_query_var($vars) {
		$vars[] = 'dpc_custom_sitemap';
		return $vars;
	}

	function adminSettingsHead(){
		wp_enqueue_style('dpc-basic-sitemaps-settings', plugins_url( 'assets/css/settings.css', __FILE__ ));
		wp_enqueue_script('dpc-basic-sitemaps-settings', plugins_url('assets/js/settings.js', __FILE__));
	}

	function adminSettings(){
		$this->dpc->parseSettingsByXml($this->settingsFile, 'general');
	}

	function adminHead(){ }

	function executeBackendActions(){
		// Sitemap notifications disabled since v2.5.5
	}

	function executeFrontendActions(){
		add_filter('robots_txt', 	array($this, 'filterRobots'));

		if( // if any sitemap is active, disable wordpress default sitemap
		    (isset($this) && isset($this->settings['default']) && isset($this) && isset($this->settings['default']['status']) && $this->settings['default']['status']) ||
		    (isset($this) && isset($this->settings['images']) && isset($this) && isset($this->settings['images']['status']) && $this->settings['images']['status']) ||
		    (isset($this) && isset($this->settings['videos']) && isset($this) && isset($this->settings['videos']['status']) && $this->settings['videos']['status']) ||
		    (isset($this) && isset($this->settings['googlenews']) && isset($this) && isset($this->settings['googlenews']['status']) && $this->settings['googlenews']['status'])
		){
	        add_filter( 'wp_sitemaps_enabled', '__return_false' );
	        add_action( 'init', array($this, 'disableWordpressSitemaps'), 5);
		}
	}

	function disableWordpressSitemaps(){
	    remove_action( 'init', 'wp_sitemaps_get_server' );
	}

	function filterRobots($output){
		$index = $this->getSitemapIndex();
		
		if (isset($this) && isset($this->settings['default']['status']) && $this->settings['default']['status'] == 'on') {
			$output .= "\nSitemap: " . esc_url(get_home_url()) . "/sitemap.xml";
			$output .= "\nAllow: */sitemap.xml";
			$output .= "\nAllow: */sitemap-*.xml";
		}

		if (isset($this) && isset($this->settings['images']['status']) && $this->settings['images']['status'] == 'on') {
			if (isset($index['images'])) {
				foreach ($index['images'] as $item){
					$output .= "\nSitemap: " . esc_url($item['url']);
				}
			}
			$output .= "\nAllow: */image-sitemap.xml";
			$output .= "\nAllow: */image-sitemap-*.xml";
		}

		if (isset($this) && isset($this->settings['videos']['status']) && $this->settings['videos']['status'] == 'on') {
			if (isset($index['videos'])) {
				foreach ($index['videos'] as $item){
					$output .= "\nSitemap: " . esc_url($item['url']);
				}
			}
			$output .= "\nAllow: */video-sitemap.xml";
			$output .= "\nAllow: */video-sitemap-*.xml";
		}

		if (isset($this) && isset($this->settings['googlenews']['status']) && $this->settings['googlenews']['status'] == 'on') {
			if (isset($index['news'])) {
				foreach ($index['news'] as $item){
					$output .= "\nSitemap: " . esc_url($item['url']);
				}
			}
			$output .= "\nAllow: */news-sitemap.xml";
			$output .= "\nAllow: */news-sitemap-*.xml";
		}

		return $output;
	}

	function load_template_sitemap()
	{
		global $wp_query, $wp_rewrite;
		$feed = get_query_var( 'feed' );
		switch($feed){
			case 'sitemap':
				load_template( dirname(__FILE__) . '/inc/feed-sitemap.php' );
				break;
			case 'sitemap-image':
				load_template( dirname(__FILE__) . '/inc/feed-sitemap-image.php' );
				break;
			case 'sitemap-video':
				load_template( dirname(__FILE__) . '/inc/feed-sitemap-video.php' );
				break;
			case 'sitemap-news':
				load_template( dirname(__FILE__) . '/inc/feed-sitemap-news.php' );
				break;
			default:
				if(is_object($wp_query) && isset($wp_query->query['feed']) && strpos($wp_query->query['feed'], 'sitemap-posttype-') == 0) {
					load_template( dirname(__FILE__) . '/inc/feed-sitemap-posttype.php' );
				}
		}
	}

	function getSitemapIndex(){
		global $wpdb;
		$indexs		 = array();

		$splictCount = $this->getSplitCount();
		$items		 = array();
		if (isset($this) && isset($this->settings['default']['status']) && $this->settings['default']['status'] == 'on'){
			foreach ($this->getSitemapPostTypes() as $name){
				$item  = array ();
				$count = wp_count_posts ( $name );
				$count = isset ( $count->publish ) ? $count->publish : 0;

				if ($splictCount == -1 || $count <= $splictCount){
					$date 			 = $wpdb->get_var($wpdb->prepare("SELECT post_modified_gmt FROM $wpdb->posts WHERE post_type = %s AND post_status = 'publish'  ORDER BY $wpdb->posts.post_modified_gmt DESC LIMIT 1", array(
						// $wpdb->posts,
						$name,
					)));
					$item['url'] 	 = untrailingslashit(get_home_url()). '/sitemap-posttype-'.$name.'.xml';
					$item['lastmod'] = mysql2date('Y-m-d\TH:i:s+00:00', $date, false); //mysql2date('Y-m-d\TH:i:s+00:00', $this->get_lastmodified( 'gmt', $name), false);
					$item['type']	 = $name;
					$items[] 		 = $item;
				}else{
					$paged = $count / $splictCount + ($count % $splictCount > 0 ? 1 : 0);
					for($i = 1; $i <= $paged; $i++){
						$offset 		 = ($i -1) * $splictCount;
						$date 			 = $wpdb->get_var($wpdb->prepare("SELECT post_modified_gmt FROM $wpdb->posts WHERE post_type = %s AND post_status = 'publish'  ORDER BY $wpdb->posts.post_modified_gmt DESC LIMIT %d, 1", array(
							// $wpdb->posts,
							$name,
							$offset

						)));
						$item['url'] 	 = untrailingslashit(get_home_url()). '/sitemap-posttype-'.$name.'-' . $i. '.xml';
						$item['lastmod'] = mysql2date('Y-m-d\TH:i:s+00:00', $date, false);
						$item['type']	 = $name;
						$items[] 		 = $item;
					}
				}
			}
			$indexs['default'] = $items;
		}

		//--- custom
		if (isset($this) && isset($this->settings['custom']['status']) && $this->settings['custom']['status'] == 'on' && isset($this) && isset($this->settings['custom']['url']) && strlen($this->settings['custom']['url'])) {
		    $lastmod = gmdate('Y-m-d H:i:s', time()); //'2012-11-28 10:53:17';
		    $datetime = new DateTime($lastmod);

	        $item  = array ();
            $date 			 = time();
            $item['url'] 	 = untrailingslashit($this->settings['custom']['url']);
            $item['lastmod'] = $datetime->format('Y-m-d\TH:i:sP'); //mysql2date('Y-m-d\TH:i:s+00:00', $this->get_lastmodified( 'gmt', $name), false);
            $item['type']	 = 'custom';
            $indexs['default'][] = $item;
		}

		//--- images
		$splictCount 	= $this->getSplitCount();
		$item 			= array();
		$items		 	= array();
		if (isset($this) && isset($this->settings['images']['status']) && $this->settings['images']['status'] == 'on'){
			$count = $wpdb->get_var("SELECT COUNT(ID) FROM $wpdb->posts WHERE post_type = 'attachment' AND post_mime_type LIKE 'image%' AND post_status = 'inherit'");
			$count = intval($count);
			if ($splictCount == -1 || $count <= $splictCount){
				$item['url'] 	 = untrailingslashit(get_home_url()). '/image-sitemap.xml';
				$item['type']	 = 'image';
				$items[] 		 = $item;
			}else{
				$paged = $count / $splictCount + ($count % $splictCount > 0 ? 1 : 0);
				for($i = 1; $i <= $paged; $i++){
					$offset 		 = ($i -1) * $splictCount;
					$item['url'] 	 = untrailingslashit(get_home_url()). '/image-sitemap-' . $i. '.xml';
					$item['type']	 = 'image';
					$items[] 		 = $item;
				}
			}
			$indexs['images'] = $items;
		}
		// -- videos
		$splictCount 	= $this->getSplitCount();
		$item 			= array();
		$items			= array();
		if (isset($this) && isset($this->settings['videos']['status']) && $this->settings['videos']['status'] == 'on'){
			$count = $wpdb->get_var("SELECT COUNT(ID) FROM $wpdb->posts WHERE post_type = 'attachment' AND post_mime_type LIKE 'video%' AND post_status = 'inherit'");
			$count = intval($count);
			if ($splictCount == -1 || $count <= $splictCount){
				$item['url'] 	 = untrailingslashit(get_home_url()). '/video-sitemap.xml';
				$item['type']	 = 'video';
				$items[] 		 = $item;
			}else{
				$paged = $count / $splictCount + ($count % $splictCount > 0 ? 1 : 0);
				for($i = 1; $i <= $paged; $i++){
					$offset 		 = ($i -1) * $splictCount;
					$item['url'] 	 = untrailingslashit(get_home_url()). '/video-sitemap-' . $i. '.xml';
					$item['type']	 = 'video';
					$items[] 		 = $item;
				}
			}
			$indexs['videos'] = $items;
		}

		// -- news
		$splictCount 	= $this->getSplitCount();
		$item 			= array();
		$items			= array();
		if (isset($this) && isset($this->settings['googlenews']['status']) && $this->settings['googlenews']['status'] == 'on'){
			$count = $this->getNewsCount(); //10000;//$wpdb->get_var("SELECT COUNT(ID) FROM $wpdb->posts WHERE post_type = 'attachment' AND post_mime_type LIKE 'video%' AND post_status = 'inherit'");
			$count = intval($count);
			if ($splictCount == -1 || $count <= $splictCount){
				$item['url'] 	 = untrailingslashit(get_home_url()). '/news-sitemap.xml';
				$item['type']	 = 'googlenews';
				$items[] 		 = $item;
			}else{
				$paged = $count / $splictCount + ($count % $splictCount > 0 ? 1 : 0);
				for($i = 1; $i <= $paged; $i++){
					$offset 		 = ($i -1) * $splictCount;
					$item['url'] 	 = untrailingslashit(get_home_url()). '/news-sitemap-' . $i. '.xml';
					$item['type']	 = 'googlenews';
					$items[] 		 = $item;
				}
			}
			$indexs['news'] = $items;
		}

		return $indexs;
	}

	function getSitemapPostTypes(){
		$postTypes = get_post_types(array('public' => true), 'names');

		foreach($postTypes as $key=>$val){
			$status = $this->settings['default']['cpt'][$val]['status'] ?? null;
			if ($status !== 'on') {
				unset($postTypes[$key]);
			}
		}
		return $postTypes;
	}

	function getPosts($posttype){
		$s 			= intval(get_query_var( 's' ));
		$args 		= array(
				'post_type' 	=> $posttype,
				'post_status' 	=> 'publish',
				'orderby'		=> 'modified',
				'posts_per_page'=> $this->getSplitCount(),
				'paged'			=> $s,
				'suppress_filters' => true
		);
		$query 		= new WP_Query($args);
		return $query;
	}

	function getImages(){
		$s 					= intval(get_query_var( 's' ));
		$query_images_args 	= array('post_type' => 'attachment', 'post_mime_type' =>'image', 'post_status' => 'inherit', 'posts_per_page' => $this->getSplitCount(), 'paged' => $s, 'suppress_filters' => true);
		$query_images_args	= apply_filters('deLucks_getImages_args' , $query_images_args);
		$query_images 	   	= new WP_Query($query_images_args);
		return $query_images;
	}

	function getVideosCount() {
		global $wpdb;
		return (int) $wpdb->get_var(
			"SELECT COUNT(ID) FROM $wpdb->posts 
			 WHERE post_type = 'attachment' 
			 AND post_mime_type LIKE 'video%' 
			 AND post_status = 'inherit'"
		);
	}
	
	function getVideos($limit = -1, $offset = 0) {
		$args = array(
			'post_type' => 'attachment',
			'post_mime_type' => 'video',
			'post_status' => 'inherit',
			'posts_per_page' => $limit,
			'offset' => $offset,
			'suppress_filters' => true
		);
		$args = apply_filters('deLucks_getVideos_args', $args);
		return new WP_Query($args);
	}

	function getNews($limit = -1, $offset = 0) {
		$cats = array();
		if (isset($this) && isset($this->settings['googlenews']['category'])) {
			foreach ($this->settings['googlenews']['category'] as $catName => $item) {
				$cats[] = $catName;
			}
		}
		
		$args = array(
			'post_type' => 'post',
			'post_status' => 'publish',
			'orderby' => 'modified',
			'category_name' => implode(',', $cats),
			'posts_per_page' => $limit,
			'offset' => $offset,
			'suppress_filters' => true
		);
		
		// Remove the filter addition/removal
		$query = new WP_Query($args);
		
		return $query;
	}	

	function filter_posts_where($where = ''){
		return $where . " AND post_modified >= '" . gmdate('Y-m-d H:i:s', strtotime('-48 hours')) . "' ";
	}
	
	function getNewsCount() {
		global $wpdb;
		$cats = array();
		if (isset($this) && isset($this->settings['googlenews']['category'])){
			foreach ($this->settings['googlenews']['category'] as $catName => $item){
				$cat = get_category_by_slug($catName);
				if(is_object($cat)){
					$cats[] = $cat->term_id;
				}
			}
		}
		
		if (count($cats) > 0){
			$sql = $wpdb->prepare("SELECT COUNT(DISTINCT {$wpdb->posts}.ID) FROM {$wpdb->posts}
					INNER JOIN {$wpdb->term_relationships} ON ({$wpdb->posts}.ID = {$wpdb->term_relationships}.object_id)
					WHERE ( {$wpdb->term_relationships}.term_taxonomy_id IN (".implode(',', $cats).") )
					AND {$wpdb->posts}.post_type = 'post' 
					AND {$wpdb->posts}.post_status = 'publish'");
			return $wpdb->get_var($sql);
		}
		
		return 0;
	}

	function getNewsData(){
		global $post;

		$data 		= array();
		$access		= array();
		$genre 		= array();
		$keywords 	= array();
		$images 	= array();
		$cats 		= get_the_category($post->ID);

		foreach ($cats as $cat){
			if (isset($this) && isset($this->settings['googlenews']['category'][$cat->slug]['status'])
				&& isset($this) && isset($this->settings['googlenews']['category'][$cat->slug]['access'])){
				$val = $this->settings['googlenews']['category'][$cat->slug]['access'];
				$access = array_merge($access, array( $val => 1));
			}

			if (isset($this) && isset($this->settings['googlenews']['category'][$cat->slug]['genre'])){
				$val = $this->settings['googlenews']['category'][$cat->slug]['genre'];
				foreach($val as $itemval){
					if (!in_array($itemval, $genre)){
						$genre[] = $itemval;
					}
				}
			}

			$keywords[] = $cat->name;
		}

		if (isset($this) && isset($this->settings['googlenews']['image_type'])){
			switch ($this->settings['googlenews']['image_type']){
				case 'post': //thumbnail
					$thumbnail 	= get_the_post_thumbnail($post->ID);
					if (preg_match('|\ssrc="(.*?)"|i', $thumbnail, $matches)){
						$images[] = $matches[1];
					}
					break;
				case 'content':
					if ($count = preg_match_all('|<img.*?src="(.*?)"|i', $post->post_content, $matches)){
						for($i = 0; $i < $count; $i++){
							$images[] = $matches[1][$i];
						}
					}
					break;
			}
		}

		$data['access'] 	= $access;
		$data['genre']  	= $genre;
		$data['keywords']  	= $keywords;
		$data['images'] 	= $images;
		return $data;
	}

	function getSplitCount(){
		return 1000;
	}

	function onSaveActionBefore(){}

	function initXMLText(){
	    esc_html__('Sitemaps', 'delucks-seo');
	    esc_html__('Sitemaps are construction plans of your site and make it easier for search engines to index it. Submit them in the Google Search Console and other webmaster tools.', 'delucks-seo');
	    esc_html__('There are 4 types of sitemaps: The standard sitemap for all regular content on your website. In the standard sitemap all regular contents listed – ie blog posts, pages, etc.', 'delucks-seo');
	    esc_html__('Activate the sitemaps with all the recommended settings and submit the sitemaps to Google and Bing so that the search engines can detect all content and prioritize it correctly.', 'delucks-seo');
	    esc_html__('Activated', 'delucks-seo');
	    esc_html__('Deactivated', 'delucks-seo');
	    esc_html__('You can apply your website for Google News at the end of the following link, if it fulfils the there mentioned requirements', 'delucks-seo');
	    esc_html__('Please note that your permalinks must meet the required structure for Google News: Every post needs a three-digit number in the URL. We recommend to use a combination of category and date for the permalink Custom Structure, with all the important keywords to appear as early as possible (category post name before date): /% category% /% postname% _% year% -% monthnum % -% day%', 'delucks-seo');
	    esc_html__('Standard sitemap', 'delucks-seo');
	    esc_html__('Priority', 'delucks-seo');
	    esc_html__('Frequency', 'delucks-seo');
	    esc_html__('daily', 'delucks-seo');
	    esc_html__('weekly', 'delucks-seo');
	    esc_html__('monthly', 'delucks-seo');
	    esc_html__('yearly', 'delucks-seo');
	    esc_html__('Image sitemap', 'delucks-seo');
	    esc_html__('Video sitemap', 'delucks-seo');
	    esc_html__('Google news sitemap', 'delucks-seo');
	    esc_html__('Publication name', 'delucks-seo');
		esc_html__('Join Google News', 'delucks-seo');
		esc_html__('Restrict access to', 'delucks-seo');
		esc_html__('public', 'delucks-seo');
		esc_html__('registered', 'delucks-seo');
		esc_html__('subscription', 'delucks-seo');
		esc_html__('Genre', 'delucks-seo');
		esc_html__('Satire', 'delucks-seo');
		esc_html__('Blog', 'delucks-seo');
		esc_html__('Opinion', 'delucks-seo');
		esc_html__('User generated', 'delucks-seo');
		esc_html__('Use as preview image', 'delucks-seo');
		esc_html__('Post image', 'delucks-seo');
		esc_html__('embedded images', 'delucks-seo');
		esc_html__('Add to Sitemap', 'delucks-seo');
		esc_html__('Prio.', 'delucks-seo');
		esc_html__('Freq.', 'delucks-seo');
		esc_html__('Do index', 'delucks-seo');
		esc_html__('Index Now', 'delucks-seo');
		esc_html__('API Key', 'delucks-seo');
		esc_html__('Generate the IndexNow API Key', 'delucks-seo');
	}
	
	
	/**
     * Enqueue custom JavaScript for IndexNow handling AJAX requests.
     */
    public function enqueue_instant_indexing_scripts() {
        wp_enqueue_script('instant-indexing-ajax', plugins_url('assets/js/instant-indexing.js', __FILE__), array('jquery'), null, true);
        wp_localize_script('instant-indexing-ajax', 'InstantIndexingAjax', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('instant_indexing_nonce')
        ));
    }

    /**
     * Function to send URLs to IndexNow.
     */
    public function send_url_to_indexnow($url) {
        if (empty($url)) {
            return false;
        }

        $host = parse_url(home_url(), PHP_URL_HOST);
        $api_key = isset($this) && isset($this->settings['indexNow']['apiKey']) ? $this->settings['indexNow']['apiKey'] : '';
        $key_location = home_url('/indexNow.txt');

        $data = [
            'host' => $host,
            'key' => $api_key,
            'keyLocation' => $key_location,
            'urlList' => [$url],
        ];

        $json_data = json_encode($data);

        $response = wp_remote_post('https://api.indexnow.org/indexnow', [
            'body' => $json_data,
            'headers' => [
                'Content-Type' => 'application/json; charset=utf-8',
            ],
        ]);

		$logs = [];

        if (is_wp_error($response)) {
			$logs[] = 'Error: ' . $response->get_error_message();
            return implode("\n", $logs);
        }

        $status_code = wp_remote_retrieve_response_code($response);
		$body = wp_remote_retrieve_body($response);

        if ($status_code != 200) {
			$logs[] = "IndexNow API responded with status code: $status_code";
            $logs[] = "Response Body: $body";
        } else {
			$logs[] = "Success: $body";
		}

        return implode("\n", $logs);
    }

    /**
     * Handle the AJAX request to submit a URL to IndexNow.
     */
    public function handle_instant_indexing_ajax() {
        // Verify nonce for security.
        check_ajax_referer('instant_indexing_nonce', 'nonce');

        // Get the post ID.
        $post_id = intval($_POST['post_id']);
        if (!$post_id) {
            wp_send_json_error('Invalid post ID');
        }

        // Get the post URL.
        $post_url = get_permalink($post_id);

        // Call the send_url_to_indexnow to send the URL to IndexNow.
        $response = $this->send_url_to_indexnow($post_url);

        if ($response) {
            wp_send_json_success($response);
        } else {
            wp_send_json_error('Failed to submit URL to IndexNow');
        }
    }

    /**
     * Add custom bulk action instant indexing.
     */
    public function custom_bulk_action_instant_indexing($bulk_actions) {
        $bulk_actions['instant_indexing_submit'] = __('Instant Indexing: Submit Page', 'delucks-seo');
        return $bulk_actions;
    }

    /**
     * Add the Instant Indexing action to post and page rows.
     */
    public function add_instant_indexing_action($actions, $post) {
        if ($post->post_type === 'post' || $post->post_type === 'page') {
            $actions['instant_indexing_submit'] = '<a href="#" class="instant-indexing-action" data-post-id="' . esc_attr($post->ID) . '">Instant Indexing: Submit Page</a>';
        }
        return $actions;
    }

    /**
     * Check and update the IndexNow API file.
     */
    public function check_and_update_index_now_file() {
        if (isset($this) && isset($this->settings['indexNow']) && isset($this) && isset($this->settings['indexNow']['status']) && $this->settings['indexNow']['status'] == 'on') {
            $index_now_api_file = ABSPATH . 'indexNow.txt';
            $current_api_key = isset($this) && isset($this->settings['indexNow']['apiKey']) ? $this->settings['indexNow']['apiKey'] : '';

            if (file_exists($index_now_api_file)) {
                $fileContents = file_get_contents($index_now_api_file);
                if ($fileContents !== $current_api_key) {
                    // The file contents do not match the current API key, so update the file.
                    file_put_contents($index_now_api_file, $current_api_key);
                    chmod($index_now_api_file, 0644);
                    update_option('delucks_indexNow_api_file_created', true);
                }
            } else {
                // File does not exist, so create it.
                file_put_contents($index_now_api_file, $current_api_key);
                chmod($index_now_api_file, 0644);
                update_option('delucks_indexNow_api_file_created', true);
            }
        }
    }
}
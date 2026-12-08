<?php
/**
 * @package geo2wikipedia
 * @version 1.3
 */
/*
Plugin Name: Phototools: geo2wikipedia
Plugin URI: https://gerhardhoogterp.nl/plugins/
Description: Add wikipedia extracts to your page as a widgid, above or under your content or using shortcode's wherever you like.
Author: Gerhard Hoogterp
Version: 1.3
Author URI: https://gerhardhoogterp.nl/
*/

if (!defined('WPINC')) {
	die;
}

class geo2wikipedia_class {

	const FS_TEXTDOMAIN          = 'geo2wikipedia';
	const FS_PLUGINID            = 'geo2wikipedia';
	const WIKIPEDIA_SVG_icon     = '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1700 1700"><path d="m560.95 1412.7h74.09l247.37-479.88 203.5 479.88h71.33l422.78-972.73c23.7-54.57 69.9-87.34 119-94.76v-57.933h-341.86v57.953c45.36 10.09 93.51 27.09 114.92 74.961l-310.44 716.06c-56.12-119.35-113.66-249.77-168.58-379.92 56.685-120.43 102.98-232.29 172.52-342.22 40.656-64.68 106.63-66.2 140.63-69.38v-57.45h-363.4v57.45c45.34.045 139.69 4.078 97.62 92.49l-105.39 221.59-111.63-246.49c-17.379-38.38 16.38-63.95 71.49-66.997l-.405-57.993h-408.98v57.45c48.728 1.601 117.43 1.34 142.79 42.655 78.09 143.45 130.3 292.46 201.49 438.72l-184.22 344.49-309.64-711.78c-34.892-80.21 47.945-106.05 101.76-112.75l-.605-58.794h-436.06v57.45c60.21 19.908 137.88 109.48 159.56 154.81 162.89 340.7 244.91 569.12 400.39 913.18z"/></svg>';

	public $posttypelist          = array(
		'posts'
	);

	public function __construct() {
		$geo2wikipedia_options = get_option('geo2wikipedia_options');

		register_activation_hook(__FILE__, array(
			$this,
			'activate'
		));
		register_deactivation_hook(__FILE__, array(
			$this,
			'deactivate'
		));

		add_action('init', array(
			$this,
			'myTextDomain'
		));
		add_action('admin_init', array(
			$this,
			'hook_geo2wikipedia_post_column'
		));
		add_action('admin_init', array(
			$this,
			'register_settingspage'
		));

		add_action('admin_enqueue_scripts', array(
			$this,
			'add_headers'
		));
		add_action('admin_menu', array(
			$this,
			'add_phototools_menuitem'
		));
		add_shortcode('wiki', array(
			$this,
			'wiki_data_shortcode'
		));

                add_action('widgets_init', function() { return register_widget("geo2wikipedia_Widget");} );
                
		add_action('admin_menu', array(
			$this,
			'create_wikipedia_key_box'
		));
		add_action('save_post', array(
			$this,
			'save_wikipedia_key'
		) , 10, 2);

		if ($geo2wikipedia_options['addToContent'] !== 'none'):
			add_filter('the_content', array(
				$this,
				'insertWikipediaInfo'
			));
		endif;

		add_action('restrict_manage_posts', array(
			$this,
			'admin_posts_filter_restrict_manage_posts'
		));
		add_filter('parse_query', array(
			$this,
			'posts_filter'
		));
	}

	/* ****************************************************************************
	 * Basic methodes needed for most plugins
	 ***************************************************************************** */

	public function myTextDomain() {
                load_plugin_textdomain(self::FS_TEXTDOMAIN, false, basename( dirname( __FILE__ ) ) . '/languages/' ); 
	}

	function PluginLinks($links, $file) {
		if (strpos($file, self::FS_PLUGINID . '.php') !== false) {
			$links[] = '<a href="' . admin_url() . 'admin.php?page=phototools">' . __('General info', self::FS_TEXTDOMAIN) . '</a>';
			$links[] = '<a href="' . admin_url() . 'admin.php?page=' . self::FS_PLUGINID . '">' . __('Settings', self::FS_TEXTDOMAIN) . '</a>';

		}
		return $links;
	}

	public function activate() {

		$phototools = get_option('phototools_list');
		$phototools[self::FS_PLUGINID]            = plugin_basename(__FILE__);;
		update_option('phototools_list', $phototools);

		list($lang, $var)                        = explode('_', get_locale());

		$geo2wikipedia_options = get_option('geo2wikipedia_options');
		if (empty($geo2wikipedia_options)):
			$geo2wikipedia_options['maxResults']                       = 15;
			$geo2wikipedia_options['maxRadius']                       = 10000;
			$geo2wikipedia_options['addToContent']                       = 'none';
			$geo2wikipedia_options['language']                       = $lang;
			$geo2wikipedia_options['theme']                       = 'flick';
			update_option('geo2wikipedia_options', $geo2wikipedia_options);
		endif;
	}

	public function deactivate() {
		$phototools = get_option('phototools_list');
		$self       = self::FS_PLUGINID;
		unset($phototools[$self]);
		if (!empty($phototools)):
			update_option('phototools_list', $phototools);
		else:
			delete_option('phototools_list');
		endif;
	}

	function add_phototools_menuitem() {
		if (empty($GLOBALS['admin_page_hooks']['phototools'])):
			add_menu_page(__('Phototools', self::FS_TEXTDOMAIN) , __('Phototools', self::FS_TEXTDOMAIN) , 'manage_options', 'phototools', array(
				$this,
				'phototools_info'
			) , 'dashicons-camera', 25);
		endif;
		$this->create_submenu_item();

	}

	public function phototools_info() {
?>
                        <div class="wrap">
                                <div class="icon32" id="icon-options-general"></div>
                                <h1><?php _e('Phototools', self::FS_TEXTDOMAIN); ?></h1>
                                
                                <p>
                                <?php _e('Phototools is a collection of plugins which add functionality for those
                                who use WordPress to run a photoblog or gallery site or something alike.', self::FS_TEXTDOMAIN);
?>
                                </p>
                                <p><?php _e('The following plugins in this series are installed:', self::FS_TEXTDOMAIN); ?></p>
                                <?php
		$phototools = get_option('phototools_list');
		foreach ($phototools as $id         => $shortPath):
			$plugin     = get_plugin_data(WP_PLUGIN_DIR . '/' . $shortPath, true);
?>
                                        <div class="card">
                                        <h3><a href="<?php echo $plugin['PluginURI']; ?>" target="_blank" rel="”noopenener noreferrer"><?php echo $plugin['Name'] . ' ' . $plugin['Version']; ?></a></h3>
                                        <p><?php echo $plugin['Description']; ?></p>
                                        </div>
                                        <?php
		endforeach;
?>
                                

                        </div>
                <?php
	}
	/* ****************************************************************************
	 *  Filter postlist
	 ***************************************************************************** */

	function admin_posts_filter_restrict_manage_posts() {
                global $pagenow;
		$type    = 'post';
		if (isset($_GET['post_type'])) {
			$type    = $_GET['post_type'];
		}
		//only add filter to post type you want
		if ('post' == $type && $pagenow== 'edit.php') {
			//change this to the list of values you want to show
			$values  = array(
				"0"         => __("Wikipedia?",self::FS_TEXTDOMAIN),
				"-1"         => __("No Wikipedia",self::FS_TEXTDOMAIN),
				"1"         => __("Wikpedia",self::FS_TEXTDOMAIN)
			);
			$current = $_GET['wikipedia_filter'];
?>
        <label for="wikipedia_filter_id">
        <select  name="wikipedia_filter" id="wikipedia_filter_id">
			<?php
			foreach ($values as $value => $text):
				echo sprintf('<option value="%s" %s>%s</option>', $value, ($value == $current) ? ' selected' : '', $text);
			endforeach;
?>
        </select>
</label>

        <?php
		}
	}

	function posts_filter($query) {
		global $pagenow;
		$type = 'post';
		if (isset($_GET['post_type'])) {
			$type = $_GET['post_type'];
		}
		if ('post' == $type && is_admin() && $pagenow == 'edit.php' && isset($_GET['wikipedia_filter']) && $_GET['wikipedia_filter'] != '') {
			switch ($_GET['wikipedia_filter']):
			case 1:
				$query->query_vars['meta_key']      = 'wikiData';
				$query->query_vars['meta_compare']      = 'EXISTS';
			break;
			case -1:
				$query->query_vars['meta_key'] = 'wikiData';
				$query->query_vars['meta_compare'] = 'NOT EXISTS';
			break;
			endswitch;
		}
	}

	/* ****************************************************************************
	 *  Settings screen
	 ***************************************************************************** */
	function create_submenu_item() {
		add_submenu_page('phototools', __('Wikipedia info', self::FS_TEXTDOMAIN) , __('Geo2wikipedia', self::FS_TEXTDOMAIN) , 'manage_options', 'geo2wikipedia', array(
			$this,
			'view_settings'
		));

	}

	public function view_settings() {
?>
            <style>.full_width input[type=text] {
                    width: 30%;
            }</style>
            <div class="wrap">
                    <div class="icon32" id="icon-options-general"></div>
                    <h1><?php _e('geo2wikipedia', self::FS_TEXTDOMAIN); ?></h1>

                    <form method="POST" action="options.php">
                            <?php
		settings_fields('geo2wikipedia_group');
		do_settings_sections('geo2wikipedia');
		submit_button();
?>
                    </form>
            </div>
            <?php
	}

	public function validate_options($options) {
		return $options;
	}

	public function register_settingspage() {

		register_setting('geo2wikipedia_group', 'geo2wikipedia_options', array(
			$this,
			'validate_options'
		));

		add_settings_section('geo2wikipedia_general_settings', __('General features', self::FS_TEXTDOMAIN) , '', 'geo2wikipedia');

		add_settings_field('language', __('language id', self::FS_TEXTDOMAIN) , array(
			$this,
			'geo2wiki_language'
		) , 'geo2wikipedia', 'geo2wikipedia_general_settings', ['label_for' => 'language']);

		add_settings_field('maxResults', __('Max. results:', self::FS_TEXTDOMAIN) , array(
			$this,
			'geo2wiki_maxResult'
		) , 'geo2wikipedia', 'geo2wikipedia_general_settings', ['label_for' => 'maxResult']);

		add_settings_field('maxRadius', __('Max. search radius:', self::FS_TEXTDOMAIN) , array(
			$this,
			'geo2wiki_maxRadius'
		) , 'geo2wikipedia', 'geo2wikipedia_general_settings', ['label_for' => 'maxRadius']);

		add_settings_field('addToContent', __('Add the wikipedia info to the content:', self::FS_TEXTDOMAIN) , array(
			$this,
			'geo2wiki_addToContent'
		) , 'geo2wikipedia', 'geo2wikipedia_general_settings', ['label_for' => 'addToContent']);

		add_settings_field('theme', __('jQuery-ui theme', self::FS_TEXTDOMAIN) , array(
			$this,
			'geo2wiki_theme'
		) , 'geo2wikipedia', 'geo2wikipedia_general_settings', ['label_for' => 'theme']);

	}

	function option($option, $value) {
		echo printf('<option value="%s"%s>%s</option>', $option, ($option == $value ? ' selected' : '') , $option);
	}

	function geo2wiki_language() {
		$geo2wikipedia_options = get_option('geo2wikipedia_options');
		print '<input type="text" id="language" name="geo2wikipedia_options[language]" value="' . $geo2wikipedia_options['language'] . '" maxlength="2">';
	}

	function geo2wiki_theme() {
		$geo2wikipedia_options = get_option('geo2wikipedia_options');
		print '<input type="text" id="theme" name="geo2wikipedia_options[theme]" value="' . $geo2wikipedia_options['theme'] . '">';
	}

	function geo2wiki_maxResult() {
		$geo2wikipedia_options = get_option('geo2wikipedia_options');
		print '<input type="number" min=0 max=50 id="maxResults" name="geo2wikipedia_options[maxResults]" value="' . $geo2wikipedia_options['maxResults'] . '"> (1-50)';
	}

	function geo2wiki_maxRadius() {
		$geo2wikipedia_options = get_option('geo2wikipedia_options');
		print '<select name="geo2wikipedia_options[maxRadius]" id=""maxRadius>';
		$this->option(1000, $geo2wikipedia_options['maxRadius']);
		$this->option(10000, $geo2wikipedia_options['maxRadius']);
		$this->option(100000, $geo2wikipedia_options['maxRadius']);
		print '</select>';
		print "Is used for the geo search.";
	}

	function geo2wiki_addToContent() {
		$geo2wikipedia_options = get_option('geo2wikipedia_options');
		print '<select name="geo2wikipedia_options[addToContent]" id="addToContent">';
		$this->option('none', $geo2wikipedia_options['addToContent']);
		$this->option('top', $geo2wikipedia_options['addToContent']);
		$this->option('bottom', $geo2wikipedia_options['addToContent']);
		print '</select>';

	}

	/* ****************************************************************************
	 *  Add the javascript
	 ***************************************************************************** */

	function add_headers() {
		$geo2wikipedia_options = get_option('geo2wikipedia_options');
		$theme                 = $geo2wikipedia_options['theme'] ? $geo2wikipedia_options['theme'] : 'flick';

		wp_register_style('geoTabsStyleSheets', 'https://ajax.googleapis.com/ajax/libs/jqueryui/1.8.13/themes/' . $theme . '/jquery-ui.css');
		wp_enqueue_style('geoTabsStyleSheets');

		wp_register_script("geo2wikipedia_js", plugins_url('/javascript/geo2wikipedia.js', __FILE__) , array(
			'jquery',
			'jquery-ui-autocomplete',
			'jquery-ui-tabs'
		));
		wp_enqueue_script('geo2wikipedia_js');
	}

	/* ****************************************************************************
	 *  Add a widget to the edit page
	 ***************************************************************************** */

	function create_wikipedia_key_box() {
		add_meta_box('my-meta-box', __('wikipedia page', self::FS_TEXTDOMAIN) , array(
			$this,
			'wikipedia_box'
		) , 'post', 'side', 'default');
	}

	function wikipedia_box($post, $box) {
		$nonce                 = wp_create_nonce("geo2wikipedia_nonce");
		$thumbnail_id          = get_post_thumbnail_id($post->ID);

		$geo2wikipedia_options = get_option('geo2wikipedia_options');
		$maxResults            = $geo2wikipedia_options['maxResults'];
		$maxRadius             = $geo2wikipedia_options['maxRadius'];
		$lang                  = $geo2wikipedia_options['language'];

		$lat                   = get_metadata('post', $thumbnail_id, 'geo_latitude', true);
		$long                  = get_metadata('post', $thumbnail_id, 'geo_longitude', true);

		$url                   = 'https://' . $lang . '.wikipedia.org/w/api.php?action=query&origin=*&format=json&list=geosearch&gsradius=' . $maxRadius . '&redirects=1&gslimit=' . $maxResults . '&gscoord=' . $lat . '|' . $long;
		$extract               = 'https://' . $lang . '.wikipedia.org/w/api.php?format=json&origin=*&action=query&prop=extracts&exintro=&explaintext=&titles=';

		$wikiData              = get_post_meta($post->ID, 'wikiData', true);
?>
                <label for="wikiTitle"><?php _e("Pagetitle", self::FS_TEXTDOMAIN); ?></label><br>
                <input 
                        autocomplete=off
                        name="wikiTitle" 
                        id="wikiTitle"
                        list="wikiSearchList"
                        style="width: 100%;"
                        value="<?php echo $wikiData['title']; ?>"
                        data-url='<?php echo $extract ?>'
                        >
                <datalist id="wikiSearchList" list="wikiSearchList"></datalist>
                        
                <div id="tabs" style="min-height: 180px">
                    <ul>
                    <li><a href="#usageTab">Usage</a></li> 
                    <?php if ($lat && $long): ?>
                        <li><a href="#geoTab">Geo</a></li>
                    <?php
		endif; ?>
                        <li><a href="#previewTab">Preview</a></li>
                    </ul>

                    
                    
                    <div id="usageTab">
                        <?php echo __('Start typing in the above field to search on wikipedia', self::FS_TEXTDOMAIN);
?>
                    </div>
                    
                    
                    
                    <?php if ($lat && $long): ?>
                        <div id="geoTab">
                        
                        <script>
                                handleWikipedia('<?php echo $url ?>');
                        </script>
                        <select id="wikiDataList" size="4" style="position: absolute;top: 50px;left: 0;width: 100%;min-height: 100%;right: 0;bottom: 0;overflow: auto;" onchange="updateKeyField(this.options[this.selectedIndex],'<?php echo $extract; ?>');">
                                <option value="0"><?php _e("Geosearch results...", self::FS_TEXTDOMAIN); ?></option>
                            </select>                        
                        </div>
                    <?php
		endif; ?>

                    
                    
                    <div id="previewTab">
                        <textarea name="wikiExtract" 
                            style="position: absolute;top: 50px;left: 0;width: 100%;right: 0;bottom: 0;overflow: auto;" readonly id="wikiExtract"><?php echo $wikiData['extract'] ?></textarea>
                    </div>
                    
                </div>    
                
                
                <input type="hidden" name="my_wikipedia_box_nonce" value="<?php echo wp_create_nonce(plugin_basename(__FILE__)); ?>" />
        <?php

	}

	function save_wikipedia_key($post_id, $post) {

		if (!wp_verify_nonce($_POST['my_wikipedia_box_nonce'], plugin_basename(__FILE__))) return $post_id;

		if (!current_user_can('edit_post', $post_id)) return $post_id;

		$old_wikiData = get_post_meta($post_id, 'wikiData', true);
		$new_wikiData['title']              = stripslashes($_POST['wikiTitle']);
		$new_wikiData['extract']              = stripslashes($_POST['wikiExtract']);

		if ($new_wikiData['title'] && !$old_wikiData):
			add_post_meta($post_id, 'wikiData', $new_wikiData, true);
		elseif ($new_wikiData['title'] == '' && $old_wikiData['title']):
			delete_post_meta($post_id, 'wikiData', $old_wikiData);
		elseif ($new_wikiData['title'] != $old_wikiData['title']):
			update_post_meta($post_id, 'wikiData', $new_wikiData);

		endif;
	}

	/* ****************************************************************************
	 *  Insert the wiki info into the content
	 ***************************************************************************** */

	function insertWikipediaInfo($content) {
		$geo2wikipedia_options = get_option('geo2wikipedia_options');
		$lang                  = $geo2wikipedia_options['language'];
		if (is_single()) {
			$wikiData              = get_post_meta($GLOBALS['post']->ID, 'wikiData', true);
			if ($wikiData['extract']):
				$quote                 = '<blockquote><h3><a href="https://' . $lang . '.wikipedia.org/wiki/' . str_replace(' ', '_', $wikiData['title']) . '" target="_blank" rel="”noopenener noreferrer" style="font-size:1.2em;">Wikipedia: ' . $wikiData['title'] . '</a></h3>' . '<p>' . $wikiData['extract'] . '</p></blockquote>';

				switch ($geo2wikipedia_options['addToContent']):
				case 'top':
					$content               = $quote . $content;
				break;
				case 'bottom':
					$content = $content . $quote;
				break;
				default:;
				endswitch;
			endif;
		}
		return $content;
	}

	/* ****************************************************************************
	 *  The wiki shortcode
	 ***************************************************************************** */

	function wiki_data_shortcode($atts) {
		$res = '';
		// Attributes
		extract(shortcode_atts(array(
			'part'                       => 'extract'
		) , $atts));

		$geo2wikipedia_options = get_option('geo2wikipedia_options');
		$lang                  = $geo2wikipedia_options['language'];

		$wikiData              = get_post_meta($GLOBALS['post']->ID, 'wikiData', true);
		if ($wikiData['title']):
			$url                   = 'https://' . $lang . '.wikipedia.org/wiki/' . str_replace(' ', '_', $wikiData['title']);
			switch (strtolower($part)) {
				case 'title':
					$res                   = $wikiData['title'];
				break;
				case 'extract':
					$res = $wikiData['extract'];
				break;
				case 'url':
					$res = $url;
				break;
				case 'link':
					$res = '<a href="https://' . $lang . '.wikipedia.org/wiki/' . str_replace(' ', '_', $wikiData['title']) . '" target="_blank" rel="”noopenener noreferrer" style="font-size:1.2em;">Wikipedia: ' . $wikiData['title'] . '</a>';
				break;
			}
		endif;
		return $res;
	}

	/* ****************************************************************************
	 *  Add a marker column to the postlist screen
	 ***************************************************************************** */

	private function array_insert_after($key, &$array, $new_key, $new_value) {
		if (array_key_exists($key, $array)) {
			$new = array();
			foreach ($array as $k   => $value) {
				$new[$k]     = $value;
				if ($k === $key) {
					$new[$new_key]     = $new_value;
				}
			}
			return $new;
		}
		else {
			return false;
		}
	}

	function wikiIcon_column() {
		echo '<style>
                        
                    .fixed .column-wiki { width: 5.5em; }
                    .fixed .column-wiki .column-geo2wiki { width: 1.5em; }
                    
                    </style>';
	}

	function hook_geo2wikipedia_post_column() {

		add_action('admin_print_styles-edit.php', array(
			$this,
			'wikiIcon_column'
		));
		
		add_filter('manage_posts_columns', array(
			$this,
			'my_columns'
		));
		add_action('manage_posts_custom_column', array(
			$this,
			'my_show_columns'
		));
		
	}

	function my_columns($columns) {

		$columns = $this->array_insert_after('tags', $columns, 'wiki', '<div style="width:1.5em">' . self::WIKIPEDIA_SVG_icon . '</div>');
		return $columns;
	}

	function my_show_columns($name) {
		global $post;
		switch ($name) {
			case 'wiki':
				$wikiData = get_post_meta($post->ID, 'wikiData', true);
				echo '<div class="column-geo2wiki" title="page: ' . $wikiData['title'] . '">';
				echo $wikiData['title'] ? self::WIKIPEDIA_SVG_icon : '';
				echo '</div>';
		}
	}

}

/* ****************************************************************************
 *  Create a widget for the front-end
 ***************************************************************************** */

class geo2wikipedia_Widget extends WP_Widget {

	const FS_TEXTDOMAIN   = 'geo2wikipedia';

	public function __construct() {
		parent::__construct(false, $name           = __('geo2wikipedia info', self::FS_TEXTDOMAIN) , array(
			'description'                => __('show wikipedia info in a widget.', self::FS_TEXTDOMAIN)
		));

	}

	// widget form creation
	function form($instance) {
		$geo2wp_options = get_option('geo2wp_options');

		// Check values
		if ($instance) {
			$title          = esc_attr($instance['title']);
		}
		else {
			$title          = __('Wikipedia', self::FS_TEXTDOMAIN);
		}
?>

            <p>
                <label for="<?php echo $this->get_field_id('title'); ?>"><?php _e('Widget Title', self::FS_TEXTDOMAIN); ?></label>
                <input class="widefat" id="<?php echo $this->get_field_id('title'); ?>" name="<?php echo $this->get_field_name('title'); ?>" type="text" value="<?php echo $title; ?>" />
            </p>
            <?php
	}

	// widget update
	function update($new_instance, $old_instance) {
		$instance = $old_instance;
		// Fields
		$instance['title']          = strip_tags($new_instance['title']);
		return $instance;
	}

	// widget display
	function widget($args, $instance) {
		extract($args);
		$geo2wikipedia_options = get_option('geo2wikipedia_options');
		$lang                  = $geo2wikipedia_options['language'];

		$post                  = get_queried_object();
		// these are the widget options
		$title                 = apply_filters('widget_title', $instance['title']);

		$wikiData              = get_post_meta($post->ID, 'wikiData', true);

		if (!empty($wikiData)):
			echo $before_widget;

			// Display the widget
			echo '<div class="widget-text wp_widget_plugin_box geo2wikipedia">';

			// Check if title is set
			if ($title) {
				echo $before_title . $title . $after_title;
			}

			print "<strong>" . $wikiData['title'] . "</strong><br>";
			print "<p>" . $wikiData['extract'] . "<br/>";
			print '<a href="https://' . $lang . '.wikipedia.org/wiki/' . str_replace(' ', '_', $wikiData['title']) . '" target="_blank" rel="”noopenener noreferrer" style="float: right;clear: left;font-size:1.2em;">' . __('To wikipedia', self::FS_TEXTDOMAIN) . '</a></p>';

			echo '</div>';
			echo $after_widget;
		endif;

	}

}

$geo2wikipedia = new geo2wikipedia_class();
?>

<?php
/*
Plugin Name: Event Listings Provided By AttendStar
Version: 1.1.1
Plugin URI: http://wordpress.org/extend/plugins/event-listing-provided-by-attendstar
Author: AttendStar
Author URI: http://www.attendstar.com
Description: Event Listings Provided By AttendStar will list your events on in your wordpress site and allow users to search events.
*/

if( ! class_exists('wp_as_event_listing')):
class wp_as_event_listing
{
	var $date_format;
	var $wpel_title;

	function __construct()
	{
		global $wpdb;
		$this->date_format 				= 'j M, Y h:i A';
		$this->wpel_title 				= '';

		define( "WPEL_TABLE"				, $wpdb->prefix . "aseventlister_events"			);

		if ( basename(dirname(__FILE__)) == 'plugins' ){
			define( "WPEL_DIR"			, ABSPATH 			. 'wp-content/plugins/'		);
			define( "WPEL_URL"			, get_option("siteurl")	. '/wp-content/plugins/'	);
		} else {
			define( "WPEL_DIR"			, ABSPATH 			. 'wp-content/plugins/'.basename(dirname(__FILE__)) . '/');
			define( "WPEL_URL"			, get_option("siteurl")	. '/wp-content/plugins/'.basename(dirname(__FILE__)) . '/');
		}
		define( "WPEL_FILE"				, __FILE__							);
		define( "WPEL_ADMIN_PER_PAGE"			, 20								);
		define( "WPEL_VER"				, "1.1.1" 							);
		define( "WPEL_TEMPLATE"				, WPEL_DIR.'/template/wpel_template.php'		);
		define( "WPEL_TEMPLATE_SINGLE"		, WPEL_DIR.'/template/wpel_template_single.php'	);

		add_action( 'admin_init'			, array( &$this, 'editor_admin_init'		), 11);
		add_action( 'admin_head'			, array( &$this, 'editor_admin_head'		), 11);
		add_action( 'admin_head'			, array( &$this, 'wpel_main_head'			));
		add_action( 'admin_menu'			, array( &$this, 'wpel_options_page'		));
		add_action( 'wp_print_styles'			, array( &$this, 'wpel_style'				));
		add_action( 'wp_print_scripts'		, array( &$this, 'wpel_script'			));
		add_action( 'template_redirect'		, array( &$this, 'wpel_template'			));
		add_action( 'widgets_init'			, create_function('', 'return register_widget("wpel_widget_upcoming");'));
		add_action( 'widgets_init'			, create_function('', 'return register_widget("wpel_widget_toptags");'));
		add_action( 'widgets_init'			, create_function('', 'return register_widget("wpel_widget_addevent");'));

		add_filter( 'plugin_action_links'		, array( &$this, 'wpel_plugin_actions'		), 10, 2 );
		add_shortcode( 'EVENTSLISTAS'			, array( &$this, 'wpel_addevent_shortcode'			));

		register_activation_hook( WPEL_FILE		, array( &$this, 'wpel_activate'			)); 
		register_deactivation_hook ( WPEL_FILE	, array( &$this, 'wpel_deactivate'			));

		if( ! $wpel_ver = get_option ("wpel_ver") )
			update_option ("wpel_ver", WPEL_VER);
	}

	/*
	 * // activate
	 */
	function wpel_activate()
	{
		global $wpdb;
		if($wpdb->get_var("SHOW TABLES LIKE '". WPEL_TABLE ."'") != WPEL_TABLE) {
			require_once(ABSPATH . 'wp-admin/upgrade-functions.php');

			// enabled => -1 -> [pendinfg] ; 0 -> disabled ; 1 -> enabled ;
			dbDelta( 
				"CREATE TABLE `". WPEL_TABLE . "` ( 
				`id` int(11) NOT NULL auto_increment,
				`title` varchar(255) NOT NULL default '',
				`link` varchar(255) NOT NULL default '',
				`city` varchar(255) NOT NULL default '',
				`state` varchar(255) NOT NULL default '',
				`descr` text,
				`tags` varchar(255) NOT NULL default '',
				`start_date` datetime NOT NULL default '0000-00-00 00:00:00',
				`end_date` datetime NOT NULL default '0000-00-00 00:00:00',
				`allday` int(11) DEFAULT 0 NOT NULL,
				`author` int(11) DEFAULT 0 NOT NULL,
				`date_added` datetime NOT NULL default '0000-00-00 00:00:00',
				`enabled` int(11) NOT NULL default '1',
				PRIMARY KEY `id` (`id`), 
				KEY `k_link` (`link`),
				KEY `k_title` (`title`),
				KEY `k_tags` (`tags`),
				KEY `k_state` ( `state`),
				KEY `k_city` ( `city` ),
				KEY `k_loc` ( `state`, `city` ),
				KEY `k_start_date` (`start_date`),
				KEY `k_end_date` (`end_date`),
				FULLTEXT KEY `k_descr` (`descr`)
				) ENGINE=MyISAM DEFAULT CHARSET=latin1;"
			);
		}
		
		$wpel_options['page_title']		= 'Event Listings';
		$wpel_options['slug']			= 'events';
		$wpel_options['perpage']		= '30';

		update_option('wpel_options', $wpel_options);

		if( ! $wpel_ver = get_option ("wpel_ver") )
			update_option ("wpel_ver", WPEL_VER);

		$ret = $this->upgrade_100_110($wpel_options['page_title'], $wpel_options['slug']);
		if ( is_wp_error($ret) )
			return new WP_Error('wpel-create-page', "Could not create pages: ".$ret->get_error_message());
	}

	function upgrade_100_110()
	{
		global $wpdb;

		require_once(ABSPATH . 'wp-admin/upgrade-functions.php');
		maybe_add_column( WPEL_TABLE,'has_page',"ALTER TABLE `". WPEL_TABLE . "` ADD `has_page` int(11) NOT NULL DEFAULT 0");
		maybe_add_column( WPEL_TABLE,'user_name',"ALTER TABLE `". WPEL_TABLE . "` ADD `user_name` varchar(255) DEFAULT ''");
		maybe_add_column( WPEL_TABLE,'user_email',"ALTER TABLE `". WPEL_TABLE . "` ADD `user_email` varchar(255) DEFAULT ''");
		add_clean_index(WPEL_TABLE,'has_page');

		$wpel_options = get_option('wpel_options');
		$wpel_page_id = $wpel_options['wpel_page_id'];

		if( empty( $wpel_page_id ) )
		{
			$id = $this->wpel_create_page('Event Listing', 'events', true );
			if ( is_wp_error($id) )
				return new WP_Error('wpel-create-page', $id->get_error_message());

			$wpel_options = get_option('wpel_options');
			$wpel_options['wpel_page_id']		= $id;
			update_option('wpel_options', $wpel_options);
		}

		return true;
	}

	/*
	 * // deactivate
	 */
	function wpel_deactivate()
	{
		global $wpdb;
		$wpel_options = get_option('wpel_options');
		wp_delete_post($wpel_options['wpel_page_id'] , true);

		$events = $wpdb->get_results("SELECT `has_page` FROM `".WPEL_TABLE."` WHERE `has_page` > 0", ARRAY_A);
		foreach( $events as $event )
			wp_delete_post($event['has_page'] , true);

		//$wpdb->query("DROP TABLE `". WPEL_TABLE ."`");
		delete_option('wpel_options');
	}

	function wpel_create_page($title='Event Listing', $slug='events', $is_parent=false)
	{
		if( $is_parent == false )
		{
			$wpel_options = get_option('wpel_options');
			$parent_id = $wpel_options['wpel_page_id'];
		}
		else
			$parent_id = '0';

		$page = array(
			'menu_order' 	=> '90',
			'post_type' 	=> 'page',
			'post_title' 	=> $title,
			'post_name' 	=> $slug,
			'post_content' 	=> '<p>This page is a part of <strong>Event Listing Plugin from Attendstar.com</stong>.<br/>Please do not edit this page, You could edit the title, and slug from Event listing Plugin.</p>',
			'comment_status' 	=> 'closed', 
			'ping_status' 	=> 'closed', 
			'pinged' 		=> '', 
			'post_author' 	=> '1', 
			'post_category'	=> '0', 
			'post_date' 	=> gmdate("Y-m-d H:i:s"), 
			'post_date_gmt' 	=> gmdate("Y-m-d H:i:s"), 
			'post_excerpt' 	=> '', 
			'post_parent' 	=> $parent_id, 
			'post_password' 	=> '', 
			'post_status' 	=> 'publish', 
			'tags_input' 	=> '', 
			'to_ping' 		=> ''
		);

		$id = wp_insert_post( $page ); 
		if( ! $id ) 
			return new WP_Error('wpel-create-page', "Could not create page with title: ".$page['post_title']);
		else
			return $id;
	}

	/*
	 * // adding CSS file to the front end.
	 */
	function wpel_style()
	{
		$my_style_url1 	= WPEL_URL . 'css/common.css';
		$my_style_file1 	= WPEL_DIR . 'css/common.css';
		if ( file_exists($my_style_file1) ) {
			wp_register_style( 'wpel_style1', $my_style_url1);
			wp_enqueue_style ( 'wpel_style1' );
		}
	}

	/*
	 * // adding js file to the front end.
	 */
	function wpel_script()
	{
		$my_script_url1 	= WPEL_URL . 'js/common.js';
		$my_script_file1 	= WPEL_DIR . 'js/common.js';

		if ( file_exists($my_script_file1) ) 
		{
			wp_register_script( 'wpel_script1', $my_script_url1, array( 'jquery' ) );
			wp_enqueue_script ( 'wpel_script1' );
		}
	}

	/*
	 * // Adding editor to the add event page
	 */
	function editor_admin_init() 
	{
		if($_GET['page'] == 'wpel_addevent')
		{
			wp_enqueue_script('word-count');
			wp_enqueue_script('post');
			wp_enqueue_script('editor');
			wp_enqueue_script('media-upload');
		}
	}

	function editor_admin_head() 
	{
		if($_GET['page'] == 'wpel_addevent')
		{
			wp_tiny_mce();
		}
	}

	function wpel_plugin_actions($links, $file)
	{
		if( strpos( $file, basename(WPEL_FILE)) !== false )
		{
			$link = '<a href="'.get_option('siteurl').'/wp-admin/admin.php?page=wpelmain">'.__('Settings', 'wpel_lang').'</a>';
			array_unshift( $links, $link );
		}
		return $links;
	}

	function wpel_footer() {
		$plugin_data = get_plugin_data( WPEL_FILE );
		printf('%1$s | Provided by %3$s | Version %2$s <br />', $plugin_data['Title'], $plugin_data['Version'], $plugin_data['Author']); 
	}

	function wpel_page_footer() {
		echo '<br/><div id="page_footer" style="text-align:center"><em>';
		$this->wpel_footer(); 
		echo '</em><br/>';
		echo '<div><a href="http://www.attendstar.com/contact/" title="'.__('Feature Request and Support','wpel_lang').'" target="_blank">'.__('Feature Request and Support','wpel_lang').'</a></div></div>';
	}

	function wpel_options_page()
	{
		add_menu_page( 'Event Listings', 		'Event Listings', 		8, 	'wpelmain', 				   array( &$this, 'wpel_main' ) );
		add_submenu_page( 'wpelmain', 'Settings - Event Listings Plugin'	, 	'Settings'		, 8, 'wpelmain',  	array( &$this, 'wpel_main' ) );
		add_submenu_page( 'wpelmain', 'Add Event - Event Listings Plugin'		, 'Add Events'	, 8, 'wpel_addevent',	array( &$this, 'wpel_addevent' ) );
		add_submenu_page( 'wpelmain', 'Approve Event - Event Listings Plugin'	, 'Approve Events', 8, 'wpel_approveevent',array( &$this, 'wpel_approveevent' ) );
		add_submenu_page( 'wpelmain', 'Manage Events - Event Listings Plugin'	, 'Manage Events'	, 8, 'wpel_event',  	array( &$this, 'wpel_event' ) );
	}

	/*
	 * // javascript to admin  pages.
	 */
	function wpel_main_head()
	{
		if($_GET['page'] == 'wpel_event')
		{
		?>
		<script type="text/javascript">//<![CDATA[
		if(typeof jQuery == "function") {
			jQuery(document).ready(function($) {
				$("#wpel_manage_event thead tr:last th:first input:checkbox").click(function() {
					var checkedStatus = this.checked;
					$("#wpel_manage_event tbody tr td:first-child input:checkbox").each(function() {
						this.checked = checkedStatus;
					});
				});
			});
		}

		function chkbulkfrm()
		{
			if(jQuery("#bulkselect :selected").val() == 'multidelete')
			{
				ret = confirm("Are you sure you want to delete Events\nThere is no undo, click 'cancel' to stop.");
				if(ret) 
					return true;
				else
					return false;
			}
		}

		function doDelete(obj)
		{
			ret = confirm("Are you sure you want to delete events\nThere is no undo, click 'cancel' to stop.");
			if(ret) 
				return true;
			else
				return false;
		}

		//]]>
		</script>
		<?php
		}

		if($_GET['page'] == 'wpel_addevent')
		{
		?>
		<script type="text/javascript">//<![CDATA[

		if(typeof jQuery == "function") {
			jQuery(document).ready(function($) {
				$("#wpel_page").click(function() {
					if( this.checked != false ) {
						$("#wpel_link").val('');
						$("#wpel_link").attr('disabled', 'disabled');
					} else {
						$("#wpel_link").removeAttr('disabled');
					}
				});
			});
		}

		function chkfrm()
		{
			var d = document.wpel_add_edit;
			if(d.wpel_title.value == '' )
			{
				alert("Please enter a title");
				d.wpel_title.focus();
				return false;
			}
			else if(d.wpel_city.value == '')
			{
				alert("Please enter a City");
				d.wpel_city.focus();
				return false;
			}
			else if(d.wpel_state.value == '')
			{
				alert("Please enter a State");
				d.wpel_state.focus();
				return false;
			}
			else if(d.wpel_tags.value == '')
			{
				alert("Please enter Tags");
				d.wpel_tags.focus();
				return false;
			}
			else if(d.start-day.value == '' || d.start-day.value == '0' || d.start-day.value == '00')
			{
				alert("Please enter event Start date");
				d.start-date.focus();
				return false;
			}
			else if(d.start-year.value == '' || d.start-year.value == '0' || d.start-year.value == '00')
			{
				alert("Please enter event Start Year");
				d.start-year.focus();
				return false;
			}
			else if(d.end-day.value == '' || d.end-day.value == '0' || d.end-day.value == '00')
			{
				alert("Please enter event End date");
				d.end-date.focus();
				return false;
			}
			else if(d.end-year.value == '' || d.end-year.value == '0' || d.end-year.value == '00')
			{
				alert("Please enter event End Year");
				d.end-year.focus();
				return false;
			}
			else
				return true;
		}

		function update_endtime(myid, matchid, isselect) 
		{
			var me = document.getElementById(myid);
			var you = document.getElementById(matchid);
		
			if(isselect)
				you.selectedIndex = me.selectedIndex;
			else
				you.value = me.value;
		}
	
		function doallday(obj) {
			var visibility = obj.checked ? "hidden" : "visible";
		
			var starttime = document.getElementById("start-time-cont");
			var endtime = document.getElementById("end-time-cont");
		
			if(starttime && typeof(starttime) != 'undefined') {
				starttime.style.visibility = visibility;
			}
			if(endtime && typeof(endtime) != 'undefined') {
				endtime.style.visibility = visibility;
			}
		}
		//]]>
	</script>
		<?php
		}
	}

	/*
	 * // main function to intercept the template for wpel.
	 */
	function wpel_template() 
	{
		global $wpdb, $wp_query, $post;

		$wpel_options = get_option('wpel_options');

		if( $wp_query->is_page) 
		{
			if( (int)$wpel_options['wpel_page_id'] == (int)$post->ID ) 
			{
				header("HTTP/1.1 200 OK");
				$this->print_wpel_template();
				exit(0);
			}

			$event = $wpdb->get_row("SELECT * FROM `".WPEL_TABLE."` WHERE `has_page` = ".(int)$post->ID." LIMIT 1");
			if( $event && (int)$event->has_page > 0 )
			{
				header("HTTP/1.1 200 OK");
				$this->print_wpel_template_single($event);
				exit(0);
			}
	 	}
	}

	/*
	 * // create links array base on a comma delimited string of tags.
	 */
	function create_tag_links($tags)
	{
		
		$wpel_options = get_option('wpel_options');

		$tags = explode(",", $tags);
		$tag_array = array();
		foreach( $tags as $tag )
		{
			$tag = ucfirst( trim( $tag ) );
			$tag_array[] = '<a href="'.get_option('siteurl') .'/'. $wpel_options['slug'] .'/?st='.$tag.'" rel="tag" title="'.$tag.'">'.$tag.'</a>';
		}

		return $tag_array;
	}

	/*
	 * // print the page of wpel.
	 */
	function print_wpel_template()
	{
		global $wpdb, $wp_rewrite, $wp_query;

		$wpel_options = get_option('wpel_options');
		define( "WPEL_PER_PAGE", $wpel_options['perpage'] );

		$search_where = '';
		$this->wpel_title = $wpel_options['page_title'];

		if( isset( $_REQUEST['st'] ) && trim( $_REQUEST['st'] ) != '' )
		{
			$st = trim( strip_tags( $_REQUEST['st'] ) );

			$this->wpel_title = sprintf( __('Search results for %s','wpel_lang'), $st);
			$search_where = " AND 
					( `title` LIKE '%". like_escape( $st ) ."%' OR
					`city` LIKE '%". like_escape( $st ) ."%' OR
					`state` LIKE '%". like_escape( $st ) ."%' OR
					`tags` LIKE '%". like_escape( $st ) ."%' OR
					`descr` LIKE '%". like_escape( $st ) ."%' ) ";		
		}
		$out = '';

		$events_count = $wpdb->get_var("SELECT count(*) FROM `".WPEL_TABLE."` WHERE `enabled` = 1 AND `end_date` > CURDATE() ".$search_where."");

		if($events_count > 0) 
		{
			$wp_query->query_vars['paged'] > 1 ? $current = $wp_query->query_vars['paged'] : $current = 1;

			$pagination = array(
				'base'	=> @add_query_arg('paged','%#%'),
				'format'	=> '',
				'total'	=> ceil( $events_count/ WPEL_PER_PAGE ),
				'current'	=> $current,
				'show_all'	=> true,
				'type'	=> 'plain',
				);

			if( $wp_rewrite->using_permalinks() )
				$pagination['base'] = user_trailingslashit ( trailingslashit ( remove_query_arg('orderby', get_pagenum_link(1) ) ) . 'page/%#%/', 'paged' );

			$page_links = paginate_links( $pagination );

			if($current > 1)
		 		$limit = " LIMIT ". (($current-1) * WPEL_PER_PAGE) .", ". WPEL_PER_PAGE."";
			else
		 		$limit = " LIMIT ".WPEL_PER_PAGE;

			$events 	= $wpdb->get_results( "SELECT * FROM `".WPEL_TABLE."` WHERE `enabled` = 1  and `end_date` > CURDATE() {$search_where} ORDER BY `start_date` {$limit}" );
		}
		else
			$events = array();

		add_filter('wp_title', array( &$this, 'wpel_template_title' ), 100);

		require_once WPEL_TEMPLATE;
	}

	function print_wpel_template_single($event)
	{
		$this->wpel_title = $event->title;
		add_filter('wp_title', array( &$this, 'wpel_template_title' ), 100);
		require_once WPEL_TEMPLATE_SINGLE;
	}

	/*
	 * // title of the wpel page.
	 */
	function wpel_template_title()
	{
		return "  ".$this->wpel_title ."  ";
	}

	function wpel_excerpt($content, $more_link)
	{
		$wpel_options = get_option('wpel_options');
		$output = '';
		
		if( strpos($text, '<!--more-->') !== false ) 
		{
			$text = explode('<!--more-->', $text, 2);
			$output = force_balance_tags( $text[0] );
			$morelink = 1;
		} 
		else if( $wpel_options['excerpt'] > 0 )
		{
			$text = explode(' ', $content);
			if(count($text) > $wpel_options['excerpt']) 
			{
				$content = strip_tags( $content, '<b><strong><em><h1><br><u><i><p>' );
				$text = explode(' ', $content);
				for ($i=0; $i<$wpel_options['excerpt']; $i++)
					$output .= $text[$i] . ' ';

				$output = force_balance_tags( $output );
				$morelink = 1;
			} 
			else 
			{
				$output = $content;
				$morelink = 0;
			}
		}
		else 
		{
			$output = $content;
			$morelink = 0;
		}

		if( $morelink == 1 )
		{
			$more_link_text = __( '(more...)' );
			$output .= apply_filters( 'the_content_more_link', ' <a href="' . $more_link . "\" class=\"more-link\">$more_link_text</a>", $more_link_text );
		}

		return $output;
	}


	/*
	 * // side widget print list of upcoming events.
	 */
	function print_wpel_event_list($count)
	{
		global $wpdb;
		$wpel_options = get_option('wpel_options');

		$count = ( $count < 0 ? 1: $count > 20? 20 : intval($count) );
		$events = $wpdb->get_results("SELECT * FROM `".WPEL_TABLE."` WHERE `enabled` = 1  and `end_date` > CURDATE() ORDER BY `start_date` LIMIT ".$count);
		$out = '';
		if($events)
		{
			foreach($events as $event)
			{
				$out .= "\n".'<li id="wp-events-'. $event->id .'"><a href="' . $event->link . '" rel="external" target="_blank" title="' . stripslashes($event->title);
				$out .= '">'. stripslashes($event->title) . '</a><br/>'."\n".'<small>' . date("l, F j, Y", strtotime($event->start_date)).'</small></li>'."\n";
			}
			$out .= "\n".'<li id="wp-events-all"><a href="' . get_option('siteurl') .'/'. $wpel_options['slug'] . '/" title="See all upcoming events">See all upcoming events...</a></li>'."\n";
		}
		else
			$out .= '<li id="event-no-result">'.__('No Events Found.').'</div>'."\n";

		return $out;
	}

	/*
	 * // the settings page.
	 */
	function wpel_main()
	{
		global $wpdb;

		if (!current_user_can('manage_options')) wp_die(__('Sorry, but you have no permissions to change settings.'));


		$wpel_options = get_option('wpel_options');
		if(isset($_REQUEST['call']) && $_REQUEST['call'] == 'save')
		{
			check_admin_referer('settings-wpel');

			$error = array();

			$wpel_options['page_title']	= (isset($_POST['wpel_page_title'])?  trim(strip_tags((string)$_POST['wpel_page_title']))	: '' );
			if( ! $wpel_options['page_title'] )
				$error[] = __("Page Title is required.", 'wpel_lang');

			$wpel_options['slug']		= (isset($_POST['wpel_slug'])?  trim(strip_tags((string)$_POST['wpel_slug']))	: '' );
			if( ! $wpel_options['slug'] )
				$error[] = __("Slug is required.", 'wpel_lang');

			if( $wpel_options['slug'] && strpos($wpel_options['slug'], "/" ) )
				$error[] = __("Please enter the slug only, without the ending /. Please do not add the whole URL, just the slug.", 'wpel_lang');

			$wpel_options['perpage']	= (isset($_POST['wpel_per_page'])?  trim(strip_tags((int)$_POST['wpel_per_page']))	: '30' );
			if( ! $wpel_options['perpage'] )
				$error[] = __("Per page number is required.", 'wpel_lang');

			$wpel_options['excerpt']	= (isset($_POST['wpel_excerpt'])?  	trim(strip_tags((int)$_POST['wpel_excerpt']))	: '0' );

			if( empty( $error ) )
			{
				update_option('wpel_options', $wpel_options);

				$wpel_page_id = $wpel_options['wpel_page_id'];

				if( ! empty( $wpel_page_id ) )
				{
					$post_s = array();
					$post_s['ID'] = $wpel_page_id;
					$post_s['post_title'] = $wpel_options['page_title'];
					$post_s['post_name'] = $wpel_options['slug'];
					wp_update_post( $post_s );
				}
				$result1 = __('Settings have been updated.','wpel_lang');
			}
		}

		if( version_compare( WPEL_VER, get_option ("wpel_ver") ) == 1 )
		{
			$ret = $this->upgrade_100_110($wpel_options['page_title'], $wpel_options['slug']);
			if ( is_wp_error($ret) )
				$error[] = sprintf( __("Could not create page. %s", 'wpel_lang'), $ret->get_error_message() );
			else
			{
				if( !$result1 ) $result1 = __('Event Listing Plugin by Attendstar.com has been upgraded.','wpel_lang');
				update_option ("wpel_ver", WPEL_VER);
			}
		}
	?>
	<div class="wrap">
		<h2><?php _e('Settings', 'wpel_lang'); ?></h2>
<?php

if(!empty($error))
{
?>
<div class="error fade"><p><b><?php _e('Error: ', 'wpel_lang')?></b><?php echo implode("<br/>", $error);?></p></div>
<?php
}

if($result1)
{
?>
<div id="message" class="updated fade"><p><?php echo $result1; ?></p></div>
<?php
}
?>
	<div id="editfrm">
   <form action="" method="post" name="wpel_settings" id="wpel_settings" onsubmit="return chkfrm()">
	<?php wp_nonce_field('settings-wpel'); ?>
    <input type="hidden" name="call" value="save"/>
	<table border="0" cellpadding="2" cellspacing="2" class="form-table widefat">
		<thead>
		<tr><th scope="row" colspan="2"><strong><?php _e('Settings:', 'wpel_lang'); ?></th></tr>
		</thead>
		<tbody>
		<tr valign="top">
		<th scope="row" width="25%"><label for="wpel_page_title"><?php _e('Page Title', 'wpel_lang');?></label> *</th>
		<td width="75%"><input type="text" name="wpel_page_title" id="wpel_page_title" value="<?php echo $wpel_options['page_title'];?>" class="regular-text"/><br/>
		<span class="description"><?php _e('Page title of the Events Page (Helps in SEO)','wpel_lang');?></span>
		</td></tr>
		<tr valign="top">
		<th scope="row" width="25%"><label for="wpel_slug"><?php _e('Event Page Slug', 'wpel_lang');?></label> *</th>
		<td width="75%"><input type="text" name="wpel_slug" id="wpel_slug" value="<?php echo $wpel_options['slug'];?>" class="regular-text"/><br/>
		<span class="description"><?php _e('The URL of the page where events should be shown. e.g.: <em>http://domain.com/<strong>events</strong></em><br/>Ensure this URL is unique and there is no Post/ Page with this URL. Please enter only the slug and not the whole URL. i.e. <em>event</em>','wpel_lang'); ?></span>
		</td></tr>
		<tr valign="top">
		<th scope="row" width="25%"><label for="wpel_per_page"><?php _e('Events per Page', 'wpel_lang');?></label> *</th>
		<td width="75%"><input type="text" name="wpel_per_page" id="wpel_per_page" value="<?php echo $wpel_options['perpage'];?>" class="regular-text"/>
		</td></tr>
		<tr valign="top">
		<th scope="row" width="25%"><label for="wpel_excerpt"><?php _e('Excerpt length', 'wpel_lang');?></label> *</th>
		<td width="75%"><input type="text" name="wpel_excerpt" id="wpel_excerpt" value="<?php echo $wpel_options['excerpt'];?>" class="regular-text"/>
		<br/><span="description"><?php _e('Length of the excerpt in number of words, to be shown on the events page, in case an event page is created for any event. Enter &#39;<em>0</em>&#39; to show full content.','wpel_lang');?></span>
		</td></tr>
		</tbody>
	</table>
	<p class="submit">
		<input name="submit" value="<?php _e('Save', 'wpel_lang'); ?>" type="submit" class="button-primary"/>
	</p>
	</form>
	</div>
	<br/><br/>
	<?php
		$this->wpel_page_footer();
	}

	/*
	 * // list of pending events in the db.
	 */
	function wpel_approveevent()
	{
		$type = 'wpel_approveevent';
		$this->wpel_list_events($type);
	}

	/*
	 * // list of approved and disabled events in the db.
	 */
	function wpel_event()
	{
		$type = 'wpel_event';
		$this->wpel_list_events($type);
	}

	/*
	 * // list of events in the db.
	 */
	function wpel_list_events( $type='wpel_event' )
	{
		global $wpdb;

		if (!current_user_can('manage_options')) wp_die(__('Sorry, but you have no permissions to change settings.'));

		$type		= ( $type == 'wpel_event'?'wpel_event': 'wpel_approveevent');

		$wpel_options = get_option('wpel_options');

		if(isset($_REQUEST['call']) && $_REQUEST['call'] == 'delete')
		{
			check_admin_referer('list-wpel');
			$event = $wpdb->get_row("SELECT `has_page` FROM `".WPEL_TABLE."` WHERE `id` = '".$wpdb->escape((int)$_REQUEST['wpel_id']) ."'", ARRAY_A);
			if( $event['has_page'] > 0 )
				wp_delete_post($event['has_page'] , true);

			$wpdb->query( "DELETE FROM `". WPEL_TABLE ."` WHERE `id` = '".$wpdb->escape((int)$_REQUEST['wpel_id']) ."' " );
			$result1 		= __('Event has been deleted', 'wpel_lang');
			$this->update_top_tags();
		}

		if(isset($_REQUEST['bulk']) && $_REQUEST['bulk'] == 'multidelete')
		{
			check_admin_referer('list-wpel');
			$deleteIds 		= '';
			$count 		= 0;
			$check_select 	= $_REQUEST['check_select'];
			if(!empty($check_select))
			{
				foreach($check_select as $id => $val)
				{
					if($val == 'on')
						$deleteIds .= $deleteIds? ', '. $id: $id;
				}

				$events = $wpdb->get_results("SELECT `has_page` FROM `".WPEL_TABLE."` WHERE `id` IN (".$deleteIds.") AND `has_page` > 0", ARRAY_A);
				foreach( $events as $event )
					wp_delete_post($event['has_page'] , true);

				$wpdb->query("DELETE FROM `". WPEL_TABLE ."` WHERE `id` IN (".$deleteIds.")");
				$result1 	= __('Event(s) have been deleted', 'wpel_lang');
				$this->update_top_tags();
			}
			else
				$err .= __('<li>No Events selected</li>', 'wpel_lang');
		}

		if( $type == 'wpel_event' )
			$where = " WHERE ( `enabled` = 1 or `enabled` = 0 )";
		else
			$where = " WHERE `enabled` = -1 ";

		/* ########## the 'order' part ########## */
		$order	= '';
		$sort 	= '';
		$order_val 	= array('title', 'state', 'start_date', 'enabled');

		if(isset($_GET['o']) && $_GET['o'] != '')
		{
			if(in_array($_GET['o'], $order_val))
			{
				if(isset($_GET['s']) && $_GET['s'] != '')
					$sort = ($_GET['s'] == 'desc')? 'DESC':'';

				$order = " ORDER BY `".$_GET['o']."` ".$sort."";
				if($_GET['o'] != 'state') $order .= ", `state`, `city`";
			}
			else
			{
				// if any other value is passed, unset it immediately.//
				unset($_GET['o']);
				if(isset($_GET['s'])) unset($_GET['s']);
			}
		}
		if(!$order) 
		{
			$order = " ORDER BY `start_date`, `state`, `city`";
			$_GET['o'] = 'start_date';
		}
		unset($order_val);

		/* ########### the paging part ######### */
		$tcount 	= $wpdb->get_var( "SELECT count(*) as count FROM `". WPEL_TABLE ."` {$where}" );

		if($tcount > 0)
		{
			if(isset($_GET['p']) && $_GET['p'] != '')
			{ 
				$page = (int)$_GET['p'];
				$page = is_integer($page)?$page:1;
				if($page > 1)
			 		$limit = " LIMIT ". (($page-1) * WPEL_ADMIN_PER_PAGE) .", ". WPEL_ADMIN_PER_PAGE."";
				else
			 		$limit = " LIMIT ".WPEL_ADMIN_PER_PAGE;
			}
			else
			{
				$page = 1;
		 		$limit = " LIMIT ".WPEL_ADMIN_PER_PAGE;
			}
			/* ======= the paging part ======= */

			$results = $wpdb->get_results( "SELECT * FROM `". WPEL_TABLE ."` {$where} {$order} $limit" );

			/* ################### the paging contd... ################### */

			$pages = $tcount/ WPEL_ADMIN_PER_PAGE;
			if($pages < 1)$pages = 1;
			else if( (int)$pages != $pages ) $pages = (int)$pages +1;

			if($page > 4)
			{
				$ll = $page - 4;
		 		$ul = $page + 4;
				$ul = min($ul, $pages);
			}
			else
			{
				$ll = 1;
				$ul = 7;
				$ul = min($ul, $pages);
			}

			$pager = '';

			$ss == '';

			if(isset($_GET['o']) && $_GET['o'] != '')
			{
				$ss = '&amp;o='.$_GET['o'];
				$ss .= ( ($_GET['s']=='asc' || $_GET['s']=='')? '': '&amp;s=desc');
			}

			if($page == 1)
				$pager .= 'First';
			else
				$pager .= '<a href="'.get_option('siteurl').'/wp-admin/admin.php?page='.$type.$ss.'" title="Page '.$i.'">First</a>';

			for($i=$ll; $i < $ul; $i++)
			{
				if($i==1 || $i == $pages)
					{}
				else if($page==$i)
					$pager .= ' ['.$i.'] ';
				else
					$pager .= '<a href="'.get_option('siteurl').'/wp-admin/admin.php?page='.$type.$ss.'&amp;p='.$i.'" title="Page '.$i.'">'.$i.'</a>';
				$pager .= ' | ';
			}

			if($page == $pages)
				$pager .= ' Last';
			else
				$pager .= '<a href="'.get_option('siteurl').'/wp-admin/admin.php?page='.$type.$ss.'&amp;p='.$pages.'" title="Page '.$pages.'">Last</a>';

			if($pages == 1) $pager = '-';
			unset($ll, $ul, $ss);
		}
	?>
	<div class="wrap">
		<h2><?php 
			if( $type == 'wpel_event' )
				_e('Manage Events', 'wp_wpel');
			else
				_e('Manage Pending Events', 'wp_wpel');
		?></h2>
<?php

if(!empty($error))
{
?>
<div class="error fade"><p><b><?php _e('Error: ', 'wpel_lang')?></b><?php echo implode("<br/>", $error);?></p></div>
<?php
}

if($result1)
{
?>
<div id="message" class="updated fade"><p><?php echo $result1; ?></p></div>
<?php
}
?>	<form name="wp_wpel_list" id="wp_wpel_list" method="post" action="" onsubmit="return chkbulkfrm()">
	<?php wp_nonce_field('list-wpel'); ?>
<!-- ================== -->
       <div class="tablenav">
		<div class="alignleft actions" style="margin-right:10px">      
			<select name="bulk" id="bulkselect" style="vertical-align:middle;max-width:150px"/>
			<option value="noaction" ><?php _e('Bulk Actions', 'wpel_lang'); ?></option>
			<option value="multidelete"><?php _e('Delete Event', 'wpel_lang'); ?></option>
			</select>
			<input type="submit" value="<?php _e('Apply', 'wpel_lang'); ?>" class="button-secondary action" />  
			<input type="button" value="<?php _e('Add Event', 'wpel_lang'); ?>" onclick="javascript:location.href='<?php echo get_option('siteurl').'/wp-admin/admin.php?page=wpel_addevent';?>'" class="button-secondary action" />
		  </div>
		<div class="tablenav-pages">
			<?php 
			echo '<span class="displaying-num">';
			echo str_replace(array("%1$s", "%2$s"), array($page, $pages), __("Page %1$s of %2$s.", 'wpel_lang'));
			echo '</span><strong>'. $pager .'</strong>'; ?>
		 </div>
		</div>
<!-- ================== -->
			    <table class="form-table widefat" id="wpel_manage_event">
			<thead>
		    	<tr>
					<th scope="col" style="white-space: nowrap; width:20px; padding-left:0;padding-right:0; margin-left:0;">
					<input type="checkbox" style="padding-left:0" /></th>   
					<th style="white-space: nowrap;width:30px; padding-left:0;padding-right:0; margin-left:0;"><?php _e('ID', 'wpel_lang')?></th>
					<th align="center" style="white-space: nowrap;">
<?php
$imgasc = '<img src="'.WPEL_URL . 'img/s_asc.png" alt=""/>';
$imgdesc = '<img src="'.WPEL_URL . 'img/s_desc.png" alt=""/>';
$imgedit = '<img src="'.WPEL_URL . 'img/edit.gif" alt="'. __('Edit', 'wpel_lang').'"/>';
$imgdele = '<img src="'.WPEL_URL . 'img/delete.gif" alt="'. __('Delete', 'wpel_lang').'"/>';

$t = $img = '';
if( $_GET['o']=='title')
{
		if($_GET['s']=='asc' || $_GET['s']=='') {
			$t = '&amp;s=desc';
			$img = $imgdesc;
		} else if($_GET['s']=='desc') {
			$t = '';
			$img = $imgasc;
		}
}
?>					<a href="<?php echo get_option('siteurl').'/wp-admin/admin.php?page='.$type.'&amp;o=title'.$t;?>"><?php _e('Title', 'wpel_lang')?><?php echo $img ?></a>
					</th>
					<th style="white-space: nowrap;">
<?php
$t = $img = '';
if( $_GET['o']=='state')
{
		if($_GET['s']=='asc' || $_GET['s']=='') {
			$t = '&amp;s=desc';
			$img = $imgdesc;
		} else if($_GET['s']=='desc') {
			$t = '';
			$img = $imgasc;
		}
}
?>					<a href="<?php echo get_option('siteurl').'/wp-admin/admin.php?page='.$type.'&amp;o=state'.$t;?>"><?php _e('Location', 'wpel_lang')?><?php echo $img ?></a>
					</th>
					<th style="white-space: nowrap;">
<?php
$t = $img = '';
if( $_GET['o']=='start_date')
{
		if($_GET['s']=='asc' || $_GET['s']=='') {
			$t = '&amp;s=desc';
			$img = $imgdesc;
		} else if($_GET['s']=='desc') {
			$t = '';
			$img = $imgasc;
		}
}
?>					<a href="<?php echo get_option('siteurl').'/wp-admin/admin.php?page='.$type.'&amp;o=start_date'.$t;?>"><?php _e('Start Date', 'wpel_lang')?><?php echo $img ?></a>
					</th>
					<th style="white-space: nowrap;width:30px">
<?php
$t = $img = '';
if( $_GET['o']=='enabled')
{
		if($_GET['s']=='asc' || $_GET['s']=='') {
			$t = '&amp;s=desc';
			$img = $imgdesc;
		} else if($_GET['s']=='desc') {
			$t = '';
			$img = $imgasc;
		}
}
?>					<a href="<?php echo get_option('siteurl').'/wp-admin/admin.php?page='.$type.'&amp;o=enabled'.$t;?>"><?php _e('Enabled', 'wpel_lang')?><?php echo $img ?></a>
					</th>
					<th style="white-space: nowrap; width:20px;"><?php _e('Edit', 'wpel_lang')?></th>
					<th style="white-space: nowrap; width:20px;"><?php _e('Delete', 'wpel_lang')?></th>
				</tr>
			</thead>
			<tbody>
			<?php
		 
			if( $results ){
				$i = 1;
				foreach( $results as $result ){
					$i++;
					$j = '';
					if($i%2 != 0 )
						$j = ' class="alternate"';
			 ?>
		    	<tr valign="top" id="tr-<?php echo $result->id; ?>" <?php echo $j; ?>>
					<td scope="col"  style="white-space: nowrap;"><input type="checkbox" name="check_select[<?php echo $result->id?>]" value="on"/> </td> 
					<td scope="col"><?php echo $result->id;?></td>
					<td><a href="<?php echo wp_nonce_url(get_option('siteurl').'/wp-admin/admin.php?page=wpel_addevent&amp;call=edit&amp;wpel_id='.$result->id, 'update-wpel');?>" title="<?php _e('Edit', 'wpel_lang')?>"><?php echo stripslashes($result->title)?></a></td>
					<td><?php echo $result->state ."<br/><small>".$result->city."</small>";?></td>
					<td><?php 
						if( $result->allday == 0 )
							echo date($this->date_format, strtotime($result->start_date))." - ". date($this->date_format, strtotime($result->end_date));
						else
							echo date("j M, Y", strtotime($result->start_date))." - [".__('All Day Event','wpel_lang')."]";
						?></td>
					<td><?php 
						if ($result->enabled == '1')
							_e("Yes", 'wpel_lang');
						else
							echo '<font color="red">'.__("No", 'wpel_lang').'</font>'; 
					?></td>
					<td><a href="<?php echo wp_nonce_url(get_option('siteurl').'/wp-admin/admin.php?page=wpel_addevent&amp;call=edit&amp;wpel_id='.$result->id, 'update-wpel');?>" title="<?php _e('Edit', 'wpel_lang')?>"><?php echo $imgedit;?></a></td>
					<td><a href="<?php echo wp_nonce_url(get_option('siteurl').'/wp-admin/admin.php?page='.$type.'&amp;call=delete&amp;wpel_id='.$result->id, 'list-wpel');?>" onclick="javascript:return doDelete('<?php echo $result->id?>')" title="<?php _e('Delete', 'wpel_lang')?>"><?php echo $imgdele;?></a></td>
			</tr>
		<?php
				}
			}
			else
			{
				?>
			    	<tr>
					<td>&nbsp;</td>
					<td>-</td>
					<td>-</td>
					<td>-</td>
					<td>-</td>
					<td>-</td>
					<td>-</td>
					<td>-</td>
			</tr>
				<?php
			}

			if($pager) {
		?>
			<tr><td colspan="8"><?php echo $pager ?></td></tr>
		<?php } ?>
			</tbody>
			</table>

			</form>
		</div><br/>
	<?php
		$this->wpel_page_footer();
	}

	/*
	 * // logic: we update in settings a list of top tags used as soon as any event is added/ edited/ deleted.
	 * // this enabled us to use this setting in the sidebar widget , instead of calculating on every page load, this rocks.
	 */
	function update_top_tags()
	{
		global $wpdb;
		$events = $wpdb->get_results( "SELECT `tags` FROM `".WPEL_TABLE."` WHERE `enabled` = 1  and `end_date` > CURDATE() ORDER BY `start_date` LIMIT 100" , ARRAY_A);

		$tag_str = '';
		$final_tag = array();
		foreach( $events as $event )
		{
			$tag_str .= ', '. $event['tags'];
		}
		$tag_str = explode (',', $tag_str);

		$tag_str = array_map( 'trim', $tag_str);
		$tag_str = array_count_values ($tag_str);

		foreach ($tag_str as $word => $count)
		{
		   if ( strlen ($word) >= 3 /* && $count > 2 && strlen ($word) < 15 */ )
		   {
		      $final_tag[$word] = $count;
		   }
		   unset ($count, $tag_str[$word]);
		}
		arsort( $final_tag );

		$final_tag = array_keys( array_slice( $final_tag, 0, 50 ) );
		$final_tag = implode( ",", $final_tag );

		$wpel_options = get_option('wpel_options');
		$wpel_options['toptags'] = $final_tag;
		update_option('wpel_options', $wpel_options);
	}

	/*
	 * // states in USA.
	 */
	function get_state_drop_down( $select_name='wpel_state', $selected='', $echo_out=true)
	{
		$state 	= array();
		$state[]	= "Alabama";
		$state[]	= "Alaska";
		$state[]	= "Arizona";
		$state[]	= "Arkansas";
		$state[]	= "California";
		$state[]	= "Colorado";
		$state[]	= "Connecticut";
		$state[]	= "Delaware";
		$state[]	= "District Of Columbia";
		$state[]	= "Florida";
		$state[]	= "Georgia";
		$state[]	= "Hawaii";
		$state[]	= "Idaho";
		$state[]	= "Illinois";
		$state[]	= "Indiana";
		$state[]	= "Iowa";
		$state[]	= "Kansas";
		$state[]	= "Kentucky";
		$state[]	= "Louisiana";
		$state[]	= "Maine";
		$state[]	= "Maryland";
		$state[]	= "Massachusetts";
		$state[]	= "Michigan";
		$state[]	= "Minnesota";
		$state[]	= "Mississippi";
		$state[]	= "Missouri";
		$state[]	= "Montana";
		$state[]	= "Nebraska";
		$state[]	= "Nevada";
		$state[]	= "New Hampshire";
		$state[]	= "New Jersey";
		$state[]	= "New Mexico";
		$state[]	= "New York";
		$state[]	= "North Carolina";
		$state[]	= "North Dakota";
		$state[]	= "Ohio";
		$state[]	= "Oklahoma";
		$state[]	= "Oregon";
		$state[]	= "Pennsylvania";
		$state[]	= "Rhode Island";
		$state[]	= "South Carolina";
		$state[]	= "South Dakota";
		$state[]	= "Tennessee";
		$state[]	= "Texas";
		$state[]	= "Utah";
		$state[]	= "Vermont";
		$state[]	= "Virginia";
		$state[]	= "Washington";
		$state[]	= "West Virginia";
		$state[]	= "Wisconsin";
		$state[]	= "Wyoming";

		$ret = '<select name="'.$select_name.'"> 
				<option value="" '. ( $selected == ''? 'selected="selected"':'' ).'>Select a State</option> 
			';
		foreach( $state  as $s )
			$ret .= '
				<option value="'.$s.'" '. selected($s, $selected, false).'>'.$s.'</option> ';
		$ret .= '</select>';

		if( $echo_out != false )
			echo $ret;
		else
			return $ret;
	}

	/*
	 * // creating the date part of the form in add / edit events..
	 */
	function get_time_drop_down($wpel_array, $type='start')
	{
		if( $type != 'start' ) $type = 'end';

		if ( $_POST[$type.'-month'] ) 
		{
			$yr 	= intval($_POST[$type.'-year']);
			$mt 	= intval($_POST[$type.'-month']); 
			$dt 	= intval($_POST[$type.'-day']);
			$h 	= intval($_POST[$type.'-hour']); $h = ($h < 10? '0'.$h: $h );
			$i 	= intval($_POST[$type.'-minute']);  $i = ($i < 10? '0'.$i: $i );
			$t 	= ($_POST[$type.'-ampm'] == 'AM'?'AM':'PM');
		}
		else if( ! empty($wpel_array[$type.'_date']) && strtotime($wpel_array[$type.'_date']) )
		{
			$yr 	= date("Y", strtotime($wpel_array[$type.'_date'] ) );
			$mt 	= date("n", strtotime($wpel_array[$type.'_date'] ) );
			$dt 	= date("j", strtotime($wpel_array[$type.'_date'] ) );
			$h 	= date("H", strtotime($wpel_array[$type.'_date'] ) );
			$i 	= date("i", strtotime($wpel_array[$type.'_date'] ) );
			$t 	= 'AM';
		}
		else 
		{
			$yr = date("Y"); $mt = date("m"); $dt = date("d"); $h = date("H"); $i = date("i");
			$t = date("A");
		}

		if(  $h > 12 )
		{
			$h -= 12;
			$t = 'PM';
		}

		$mon = array("Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"); 
		?>
		<input type="text" name="<?php echo $type ?>-day" id="<?php echo $type ?>-day" size="2" maxlength="2" value="<?php echo $dt; ?>" <?php if( $type == 'start'){ ?> onblur="update_endtime('start-day', 'end-day', false);" <?php } ?> />
		<select name="<?php echo $type ?>-month" id="<?php echo $type ?>-month" <?php if( $type == 'start'){ ?> onchange="update_endtime('start-month', 'end-month', true);" <?php }?>>
		<?php
		foreach( $mon as $id => $val )
		{
			$j = $id+1;
			echo '
			<option value="'.$j.'" '.selected( $j , intval( $mt ), false) .'>'. $mon[$id].'</option>';
		}
		?>
		</select>, 
		<input type="text" name="<?php echo $type ?>-year" id="<?php echo $type ?>-year" size="4" maxlength="4" value="<?php echo $yr; ?>" <?php if( $type == 'start'){ ?> onblur="update_endtime('start-year', 'end-year', false);" <?php } ?> />

		<span id="<?php echo $type ?>-time-cont"<?php echo $wpel_array['allday']==1 ? " style='visibility:hidden;'" : ""; ?>>
			@ <input type="text" name="<?php echo $type ?>-hour" id="<?php echo $type ?>-hour" size="2" maxlength="2" value="<?php echo $h; ?>" <?php if( $type == 'start'){ ?> onblur="update_endtime('start-hour', 'end-hour', false);" <?php } ?>/>
			: <input type="text" name="<?php echo $type ?>-minute" id="<?php echo $type ?>-minute" size="2" maxlength="2" value="<?php echo $i; ?>" <?php if( $type == 'start'){ ?> onblur="update_endtime('start-minute', 'end-minute', false);" <?php } ?> />
			<select name="<?php echo $type ?>-ampm" id="<?php echo $type ?>-ampm" <?php if( $type == 'start'){ ?> onchange="update_endtime('start-ampm', 'end-ampm', true);" <?php } ?>>
				<option value="AM" <?php selected( 'AM', $t) ;?> >AM</option>
				<option value="PM" <?php selected( 'PM', $t) ;?> >PM</option>
			</select>
		</span><br/>
		<?php
		if( $type == 'start')
		{
		?>	<label for="wpel_allday">An All-Day event: </label>
			<input type="checkbox" name="wpel_allday" id="wpel_allday" value="1" onclick="doallday(this)" <?php echo checked($wpel_array['allday'], 1);?>/>
		<?php
		}  
	}

	/*
	 * // the add/ edit event template/ form.
	 */
	function wpel_addevent()
	{
		global $wpdb;

		if (!current_user_can('manage_options')) wp_die(__('Sorry, but you have no permissions to change settings.'));

		$wpel_options = get_option('wpel_options');

		$form = 'add';
		if (isset($_GET['wpel_id']) && trim($_GET['wpel_id']) != '')
		{
			$id	= (int) trim( strip_tags( $_GET['wpel_id'] ) );
			$wpel_array = $wpdb->get_row("SELECT * FROM `".WPEL_TABLE."` WHERE `id` = ".$id."", ARRAY_A);
			// if it has post, over ride all.//
			if( $wpel_array && isset( $_POST['wpel_title'] ) )
			{
				$form = 'edit';
				foreach( $wpel_array as $key => $val )
				{
					if( isset( $_POST['wpel_'.$key] ) )
					{
						$wpel_array[$key] = trim( addslashes( $_POST['wpel_'.$key] ) );
					}
					$wpel_array['allday']		= (isset($_POST['wpel_allday']) && trim($_POST['wpel_allday']) =='1'? 1: 0  );
					$wpel_array['enabled']		= (isset($_POST['wpel_enabled']) && trim($_POST['wpel_enabled']) =='1'? 1: 0  );
				}
			}
			else if( $wpel_array )
				$form = 'edit';
		}

		if(isset($_REQUEST['call']) && $_REQUEST['call'] == 'save')
		{
			check_admin_referer('update-wpel');

			$error = array();

			if (isset($_POST['wpel_id']) && trim($_POST['wpel_id']) != '')
				$wpel_array['id']	= (int) trim( strip_tags( $_POST['wpel_id'] ) );

			$wpel_array['title']		= (isset($_POST['wpel_title'])?  	esc_attr( stripslashes( trim(strip_tags((string)$_POST['wpel_title'])) ) )	: '' );
			if( ! $wpel_array['title'] )
				$error[] = __("Title is required.", 'wpel_lang');

			$has_page 		= (isset($_POST['wpel_page'])? 	 1 : 0 );
			if( $has_page == 1 )
			{
				$wpel_array['link'] 		= (isset($_POST['wpel_link'])? 	 $wpdb->escape((string)$_POST['wpel_link'])	: '' );
				if( ! $wpel_array['link'] )
					$wpel_array['link'] 	=  sanitize_title($wpel_array['title']);

				if( ! empty( $wpel_array['has_page'] ) && $wpel_array['has_page'] > 0 )
				{
					$post_s = array();
					$post_s['ID'] 		= $wpel_array['has_page'];
					$post_s['post_title'] 	= $wpel_array['title'];
					$post_s['post_name'] 	= $wpel_array['link'];
					$a = wp_update_post( $post_s );
				}
				else
					$wpel_array['has_page'] =  $this->wpel_create_page($wpel_array['title'], $wpel_array['link']);
			}
			else
			{
				$wpel_array['link'] 		= (isset($_POST['wpel_link'])? 	 $wpdb->escape((string)$_POST['wpel_link'])	: '' );
				if( ! $wpel_array['link'] )
					$error[] = __("Link is required.", 'wpel_lang');
				$wpel_array['has_page'] =  0;
			}

			$wpel_array['city'] 		= (isset($_POST['wpel_city'])? 	 $wpdb->escape((string)$_POST['wpel_city'])	: '' );
			if( ! $wpel_array['city'] )
				$error[] = __("City is required.", 'wpel_lang');

			$wpel_array['state']		= (isset($_POST['wpel_state'])? 	 $wpdb->escape((string)$_POST['wpel_state'])	: '' );
			if( ! $wpel_array['state'] )
				$error[] = __("State is required.", 'wpel_lang');

			$wpel_array['descr']		= (isset($_POST['wpel_descr'])?  	trim(format_to_edit( stripslashes( (string)$_POST['wpel_descr']) , true)  )	: '' );
			if( ! $wpel_array['descr'] )
				$error[] = __("Decription is required.", 'wpel_lang');

			$wpel_array['tags']		= (isset($_POST['wpel_tags'])?  	trim( esc_attr( stripslashes( strip_tags((string)$_POST['wpel_tags'])) ) )	: '' );
			if( ! $wpel_array['tags'] )
				$error[] = __("Tags are required.", 'wpel_lang');


			$wpel_array['allday']		= (isset($_POST['wpel_allday']) && trim($_POST['wpel_allday']) =='1'? 1 		: 0  );
			if( $wpel_array['allday'] == 1 ) 
			{
				$start_time = "0:00";
				$end_time = "23:59";
			}
			else 
			{
				$start_hour 	= ( (int) $_POST['start-hour'] == 0 ?	'12':	(int) $_POST['start-hour'] );
				$end_hour 		= ( (int) $_POST['end-hour'] == 0 ?		'12':	(int) $_POST['end-hour'] );

				$start_minute 	= ( (int) $_POST['start-minute'] == 0 ?	'00':	(int) $_POST['start-minute'] );
				$start_minute 	= ( $start_minute < 10?	'0'.$start_minute: $start_minute);

				$end_minute 	= ( (int) $_POST['end-minute'] == 0 ?	'00':	(int) $_POST['end-minute'] );
				$end_minute 	= ( $end_minute < 10?	'0'.$end_minute: $end_minute);

				$start_ampm 	= ( $_POST['start-ampm'] == 'AM' ?		'AM':	'PM' );
				$end_ampm 		= ( $_POST['end-ampm'] == 'AM' ?		'AM':	'PM' );

				$start_time 	= $start_hour 	.":". $start_minute	. " " . $start_ampm;
				$end_time 		= $end_hour		.":". $end_minute		. " " . $end_ampm;
			}

			$wpel_array['start_date']	= (int)$_POST['start-year']."-". $_POST['start-month']."-".(int)$_POST['start-day']." ".$start_time;
			$wpel_array['end_date']		= (int)$_POST['end-year']."-".$_POST['end-month']."-".(int) $_POST['end-day']." ".$end_time;

			if($wpel_array['start_date'] && strtotime($wpel_array['start_date']))
				$wpel_array['start_date']	= date("Y-m-d H:i:s", strtotime($wpel_array['start_date']));
			else
				$error[] = __("Please check Start date.", 'wpel_lang').$wpel_array['start_date'];

			if($wpel_array['end_date'] && strtotime($wpel_array['end_date']))
				$wpel_array['end_date']	= date("Y-m-d H:i:s", strtotime($wpel_array['end_date']));
			else
				$error[] = __("Please check End date.", 'wpel_lang').$wpel_array['end_date'];

			$wpel_array['author']		= (isset($_POST['wpel_author'])? 	$wpdb->escape((int)$_POST['wpel_author'])	: 1 );

			$wpel_array['date_added']	= date("Y-m-d H:i:s");

			$wpel_array['enabled']		= (isset($_POST['wpel_enabled']) && trim($_POST['wpel_enabled']) =='1'? 1 		: 0  );

			if( empty( $error ) )
			{
				if(empty($wpel_array['id']))
				{
					$a = $wpdb->insert(WPEL_TABLE, $wpel_array);
					$result = $wpdb->insert_id;
					$result1 = sprintf(__('Event id %d has been Added. Go back to ', 'wpel_lang'), $result);
					$result1 .= '<a href="'. get_option('siteurl').'/wp-admin/admin.php?page=wpel_event">'.__('Event List', 'wpel_lang').'</a>';
				}
				else
				{
					$a = $wpdb->update(WPEL_TABLE, $wpel_array, array( 'id' => $wpel_array['id'] ));
					$result1 = sprintf(__('Event id %d has been edited. Go back to ', 'wpel_lang'), $wpel_array['id']);
					$result1 .= '<a href="'. get_option('siteurl').'/wp-admin/admin.php?page=wpel_event">'.__('Event List', 'wpel_lang').'</a>';
				}
				$this->update_top_tags();
				unset( $wpel_array );
			}
		}
		$users = get_users_of_blog();
	?>
	<div class="wrap">
		<h2><?php 
			if ($form == 'add' )
				_e('Add Event', 'wp_wpel');
			else
				_e('Edit Event', 'wp_wpel');
			?></h2>
<?php

if(!empty($error))
{
?>
<div class="error fade"><p><b><?php _e('Error: ', 'wpel_lang')?></b><?php echo implode("<br/>", $error);?></p></div>
<?php
}

if($result1)
{
?>
<div id="message" class="updated fade"><p><?php echo $result1; ?></p></div>
<?php
}
?>
	<div id="editfrm">
   <form action="" method="post" name="wpel_add_edit" id="wpel_add_edit" onsubmit="return chkfrm()">
	<?php wp_nonce_field('update-wpel'); ?>
    <input type="hidden" name="call" value="save"/>
    <input type="hidden" name="wpel_id" value="<?php echo $id;?>"/>
	<table border="0" cellpadding="2" cellspacing="2" class="form-table widefat">
		<thead>
		<tr><th scope="row" colspan="2"><strong><?php _e('Event:', 'wpel_lang'); ?></th></tr>
		</thead>
		<tbody>
		<tr valign="top">
		<th scope="row" width="25%"><label for="wpel_title"><?php _e('Title', 'wpel_lang');?></label> *</th>
		<td width="75%"><input type="text" name="wpel_title" id="wpel_title" value="<?php echo $wpel_array['title'];?>" class="regular-text"/>
		</td></tr>
		<tr valign="top">
		<th scope="row" width="100%" colspan="2">
		<strong><?php _e('Each Event can have its own Event page, or it can have a link to an external site','wpel_lang');?></strong>
		</td></tr>
		<tr valign="top">
		<th scope="row" width="25%"><label for="wpel_page"><?php _e('Events Page', 'wpel_lang');?></label></th>
		<td width="75%"><input type="checkbox" name="wpel_page" id="wpel_page" value="1" <?php if( $wpel_array['has_page'] > 0 ) { echo " checked='checked' "; } ;?>" /><br/>
		</td></tr>
		<tr valign="top">
		<th scope="row" width="25%"><label for="wpel_link"><?php _e('Link', 'wpel_lang');?></label></th>
		<td width="75%"><input type="text" name="wpel_link" id="wpel_link" value="<?php echo $wpel_array['link'];?>" class="regular-text"/>
		</td></tr>
		<tr valign="top">
		<th scope="row" width="25%"><label for="wpel_city"><?php _e('City', 'wpel_lang');?></label> *</th>
		<td width="75%"><input type="text" name="wpel_city" id="wpel_city" value="<?php echo $wpel_array['city'];?>" class="regular-text"/>
		</td></tr>
		<tr valign="top">
		<th scope="row" width="25%"><label for="wpel_state"><?php _e('State', 'wpel_lang');?></label> *</th>
		<td width="75%"><?php $this->get_state_drop_down('wpel_state', $wpel_array['state']); ?>
		</td></tr>
		<tr><th scope="col"><label for="wpel_author"><?php _e('Author', 'wpel_lang')?></label></th><td>
			<?php
			if( !empty( $wpel_array['user_email'] ) ):
			?>
				<a href="mailto:<?php echo $wpel_array['user_email']; ?>" rel="email"><?php echo $wpel_array['user_name']; ?></a>
			<?php
			else:
			?>
			<select name="wpel_author" id="wpel_author" class='postform'>
			<?php
			foreach($users as $user)
				echo '<option value="'.$user->ID.'" '.selected($wpel_array['author'], $user->ID, false).'>  '.ucfirst($user->display_name).'  </option>'."\n";
			?></select>
			<?php
			endif;
			?>
		</td></tr>
		<tr valign="top">
		<th scope="row" width="25%"><label for="wpel_descr"><?php _e('Description', 'wpel_lang');?></label> *</th>
		<td width="75%">
		<?php
				the_editor($wpel_array['descr'], "wpel_descr", "wpel_link", false);
		?>
		</td></tr>
		<tr valign="top">
		<th scope="row" width="25%"><label for="wpel_tags"><?php _e('Tags', 'wpel_lang');?></label> *</th>
		<td width="75%"><input type="text" name="wpel_tags" id="wpel_tags" value="<?php echo $wpel_array['tags'];?>" class="regular-text"/>
		<span class="description"><?php _e('tags seperated by commas', 'wpel_lang'); ?></span>
		</td></tr>
		<tr valign="top">
		<th scope="row" width="25%"><label for="wpel_start_date"><?php _e('Start Date & Time', 'wpel_lang');?></label> *</th>
		<td width="75%"><?php $this->get_time_drop_down($wpel_array, 'start'); ?>
		</td></tr>
		<tr valign="top">
		<th scope="row" width="25%"><label for="wpel_end_date"><?php _e('End Date & Time', 'wpel_lang');?></label> *</th>
		<td width="75%"><?php $this->get_time_drop_down($wpel_array, 'end'); ?>
		</td></tr>
		<tr valign="top">
		<th scope="row" width="25%"><label for="wpel_enabled"><?php _e('Enabled', 'wpel_lang');?></label></th>
		<td width="75%">
			<?php if( ! isset( $wpel_array['enabled'] ) ) { $wpel_array['enabled'] = "1";} ?>
			<select name="wpel_enabled" id="wpel_enabled">
				<option value="-1" <?php selected($wpel_array['enabled'], "-1"); ?>><?php _e('Pending.','wpel_lang');?>
				<option value="0" <?php selected($wpel_array['enabled'], "0"); ?>><?php _e('Disabled.','wpel_lang');?>
				<option value="1" <?php selected($wpel_array['enabled'], "1"); ?>><?php _e('Enabled.','wpel_lang');?>
			</select>
		</td></tr>
		</tbody>
	</table>
	<p class="submit">
		<input name="submit" value="<?php _e('Save', 'wpel_lang'); ?>" type="submit" class="button-primary"/>
	</p>
	</form>
	</div>
	<br/><br/>
	<?php
		$this->wpel_page_footer();
	}

	function save_suggested_listing( & $wpel_array )
	{
		global $wpdb;

		$wpel_options = get_option('wpel_options');
		$ret = '';

		$wpel_array['tags'] = '-';
		$wpel_array['allday']	= 0;
		$wpel_array['start_date']	= date("Y-m-d H:i");
		$wpel_array['end_date']		= date("Y-m-d H:i");
		$wpel_array['author']		= 1;
		$wpel_array['date_added']	= date("Y-m-d H:i:s");
		$wpel_array['enabled']		= -1;

		$wpdb->insert(WPEL_TABLE, $wpel_array);
		$ret = $wpdb->insert_id;
		$ret = __('Your suggestion has been submitted for review.', 'wpel_lang');
		return $ret;
	}

	function wpel_addevent_shortcode( $attr )
	{

		$out = '';

		if( isset( $_REQUEST['wpel_addeventform_sc'] ) && trim( strip_tags( $_REQUEST['wpel_addeventform_sc'] ) ) == 'save' ) 
		{
			$wpel_array = array();
			$wpel_array['title']		= (isset($_POST['wpel_addevent_title_sc'])? 	trim( strip_tags( (string)$_POST['wpel_addevent_title_sc'] ) )	: '' );
			$wpel_array['link']		= (isset($_POST['wpel_addevent_link_sc'])? 	trim( strip_tags( (string)$_POST['wpel_addevent_link_sc'] ) )	: '' );
			$wpel_array['city']		= (isset($_POST['wpel_addevent_city_sc'])? 	trim( strip_tags( (string)$_POST['wpel_addevent_city_sc'] ) )	: '' );
			$wpel_array['state']		= (isset($_POST['wpel_addevent_state_sc'])? 	trim( strip_tags( (string)$_POST['wpel_addevent_state_sc'] ) )	: '' );
			$wpel_array['descr']		= (isset($_POST['wpel_addevent_descr_sc'])? 	trim( strip_tags( (string)$_POST['wpel_addevent_descr_sc'] ) ): '' );
			$wpel_array['time']		= (isset($_POST['wpel_addevent_time_sc'])? 	trim( strip_tags( (string)$_POST['wpel_addevent_time_sc'] ) ): '' );
			$wpel_array['user_name']	= (isset($_POST['wpel_addevent_name_sc'])? 	trim( strip_tags( (string)$_POST['wpel_addevent_name_sc'] ) )	: '' );
			$wpel_array['user_email']	= (isset($_POST['wpel_addevent_email_sc'])? 	trim( strip_tags( (string)$_POST['wpel_addevent_email_sc'] ) )	: '' );

			if( empty( $wpel_array['title'] ) )
				$error[] = __("Title is required.", 'wpel_lang');

			$wpel_array['link'] 		= esc_url_raw( $wpel_array['link'] );
			if( empty( $wpel_array['link'] ) )
				$error[] = __("Valid link is required.", 'wpel_lang');

			if( empty( $wpel_array['city'] ) )
				$error[] = __("City is required.", 'wpel_lang');

			if( empty( $wpel_array['state'] ) )
				$error[] = __("State is required.", 'wpel_lang');

			$wpel_array['descr']		= wp_kses_data( $wpel_array['descr'] );
			if( empty( $wpel_array['descr'] ) )
				$error[] = __("Decription is required.", 'wpel_lang');

			$wpel_array['time']		= wp_kses_data( $wpel_array['time'] );
			if( empty( $wpel_array['time'] ) )
				$error[] = __("Date &amp; Time is required.", 'wpel_lang');

			if( empty( $wpel_array['user_name'] ) )
				$error[] = __("Name is required.", 'wpel_lang');

			if( empty( $wpel_array['user_email'] ) || ! is_email( $wpel_array['user_email'] ) )
				$error[] = __("Valid email is required.", 'wpel_lang');

			if( ! empty( $error ) ) 
				$ret = implode("<br/>", $error);
			else
			{
				$wpel_array['descr']		.= "<br/><br/>".$wpel_array['time']."<br/><br/>".__("Submitted by:- ", 'wpel_lang') . $wpel_array['user_name'];
				unset($wpel_array['time']);
				$ret = $this->save_suggested_listing($wpel_array);
				unset( $wpel_array, $wpel_array_name, $wpel_array_email );
			}
		}


		$out = '
			<div id="wpel_shortcode_addevent">
			'.$ret.'
			<form name="wpel_addevent_form_sc" id="wpel_addevent_form_sc" action="" method="post" onsubmit="return wpel_chkfrm()">
			<input type="hidden" name="wpel_addeventform_sc" value="save"/>
			<table border="0" class="wpel_addevent_table_sc" cellpadding="3" cellspacing="2">
			<tbody>
			<tr><td><label for="wpel_addevent_title_sc">'.__('Name of the Event','wpel_lang').' </td>
				<td><input type="text" name="wpel_addevent_title_sc" id="wpel_addevent_title_sc" value="'.$wpel_array['title'].'" class="wpel_wtxt_sc"/></label></td></tr>
			<tr><td><label for="wpel_addevent_link_sc">'.__('Event Link','wpel_lang').' </td>
				<td><input type="text" name="wpel_addevent_link_sc" id="wpel_addevent_link_sc" value="'.$wpel_array['link'].'" class="wpel_wtxt_sc"/></label></td></tr>
			<tr><td><label for="wpel_addevent_city_sc">'.__('Event&#39;s City','wpel_lang').'</td>
				<td><input type="text" name="wpel_addevent_city_sc" id="wpel_addevent_city_sc" value="'.$wpel_array['city'].'" class="wpel_wtxt_sc"/></label></td></tr>
			<tr><td><label for="wpel_addevent_state_sc">'.__('Event&#39;s State','wpel_lang').'</td>
				<td>' . $this->get_state_drop_down('wpel_addevent_state_sc', $wpel_array['state'], false) . '</label></td></tr>
			<tr><td><label for="wpel_addevent_descr_sc">'.__('Event&#39;s Description','wpel_lang').'</td>
				<td><textarea name="wpel_addevent_descr_sc" id="wpel_addevent_descr_sc" cols="40" rows="2" maxlength="1000">'.$wpel_array['descr'].'</textarea></label>
				<br/><span class="description">'.__("You have <em>1000</em> cahracters left", 'wpel_lang').'</span></td></tr>
			<tr><td><label for="wpel_addevent_time_sc">'.__('Event&#39;s Date &amp; Time','wpel_lang').'</td>
				<td><textarea name="wpel_addevent_time_sc" id="wpel_addevent_time_sc" cols="40" rows="2" maxlength="500">'.$wpel_array['time'].'</textarea></label>
				<br/><span class="description">'.__("Start Date &amp; End date. You have <em>500</em> cahracters left.", 'wpel_lang').'</span></td></tr>
			<tr><td><label for="wpel_addevent_name_sc">'.__('Your name','wpel_lang').'</td>
				<td><input type="text" name="wpel_addevent_name_sc" id="wpel_addevent_name_sc" value="'.$wpel_array['user_name'].'" class="wpel_wtxt_sc"/></label></td></tr>
			<tr><td><label for="wpel_addevent_email">'.__('Email ','wpel_lang').'</td>
				<td><input type="text" name="wpel_addevent_email_sc" id="wpel_addevent_email_sc" value="'.$wpel_array['user_email'].'" class="wpel_wtxt_sc"/></label><br/><span class="description">'.__("Valid email required", 'wpel_lang').'</span></td></tr>
			<tr><td colspan="2"><input type="submit" name="wpel_submit_sc" id="wpel_submit_sc" value="Suggest Event"/></label></td></tr>
			<tr><td colspan="2">'.__('Please suggest an event using this form. We reserve the right to edit or reject your suggestion.','wpel_lang').'</td></tr>
			</tbody>
			</table>
			</form>
			</div>
		';
		echo $out;
	}
}
endif;

if( ! class_exists('wpel_widget_upcoming') ):
class wpel_widget_upcoming extends WP_Widget {
	/** constructor */
	function wpel_widget_upcoming() {
		$widget_ops = array( 'classname' => 'wpel_widget_upcoming', 'description' => __( "Shows a list of Upcoming Events on the sidebar!"));
		$control_ops = array( 'width' => 250, 'height' => 300 );
		$this->WP_Widget( 'wpel_widget_upcoming', __( 'WP List Events'), $widget_ops, $control_ops );
	}

	function widget($args, $instance) {
		global $wp_as_event_listing;
		extract( $args );

		$out = '';

		$title = apply_filters('widget_title', $instance['title']);
		$count = trim($instance['count']);

		$out .= $before_widget;
		if ( $title )
			$out .= $before_title . $title . $after_title;

		$out .= "<ul id='wpel_widget_upcoming'>";
		$out .= $wp_as_event_listing->print_wpel_event_list($count);
		$out .= "</ul>";
		$out .= $after_widget;
		echo $out;
	}

	function update($new_instance, $old_instance) {				
		$instance = $old_instance;
		$instance['title'] = trim(strip_tags($new_instance['title']));
		$instance['count'] = trim(strip_tags($new_instance['count']));
		return $instance;
	}

	/** @see WP_Widget::form */
	function form($instance) {				
		$title = esc_attr($instance['title']);
		$count = esc_attr($instance['count']);
		$title = $title? $title:'';
		$count = $count? $count:'5';
		?>
		<p><label for="<?php echo $this->get_field_id('title'); ?>"><?php _e('Title:'); ?> <input class="widefat" id="<?php echo $this->get_field_id('title'); ?>" name="<?php echo $this->get_field_name('title'); ?>" type="text" value="<?php echo $title; ?>" /></label></p>
		<p><label for="<?php echo $this->get_field_id('count'); ?>"><?php _e('Number of Events:'); ?> <input class="widefat" id="<?php echo $this->get_field_id('count'); ?>" name="<?php echo $this->get_field_name('count'); ?>" type="text" value="<?php echo $count; ?>" /></label></p>
	<?php 
	}
}
endif;


if( ! class_exists('wpel_widget_toptags') ):
class wpel_widget_toptags extends WP_Widget {
	/** constructor */
	function wpel_widget_toptags() {
		$widget_ops = array( 'classname' => 'wpel_widget_toptags', 'description' => __( "Shows a list of Top Tags on the sidebar!"));
		$control_ops = array( 'width' => 250, 'height' => 300 );
		$this->WP_Widget( 'wpel_widget_toptags', __( 'WP List Top Tags'), $widget_ops, $control_ops );
	}

	function widget($args, $instance) {
		global $wp_as_event_listing, $post;
		extract( $args );

		$out = '';		

		$wpel_options = get_option('wpel_options');
		$title = apply_filters('widget_title', $instance['title']);
		$count = trim($instance['count']);
		$wpelpage = (int) trim($instance['wpelpage']);

		if( $wpelpage == 1 && (int)$wpel_options['wpel_page_id'] != (int)$post->ID ) 
			return;

		$tag_str = explode (',', $wpel_options['toptags']);
		$tag_str = array_map( 'trim', $tag_str);
		$tag_str = array_slice( $tag_str, 0, $count );
		$tag_str = implode(", ", $tag_str);

		$final_tag = "<li>".implode("</li>\n<li>", $wp_as_event_listing->create_tag_links( $tag_str ) )."</li>";

		$out .= $before_widget;
		if ( $title )
			$out .= $before_title . $title . $after_title;

		$out .= "<ul id='wpel_widget_toptags'>";
		$out .= $final_tag;
		$out .= "</ul>";
		$out .= $after_widget;
		echo $out;
	}

	function update($new_instance, $old_instance) {				
		$instance = $old_instance;
		$instance['title'] = trim(strip_tags($new_instance['title']));
		$instance['count'] = trim(strip_tags($new_instance['count']));
		$instance['count'] = ( $instance['count'] > 50? 50: $instance['count'] );
		$instance['wpelpage'] = ( $new_instance['wpelpage'] == '1' )?1:0;
		return $instance;
	}

	/** @see WP_Widget::form */
	function form($instance) {				
		$title = esc_attr($instance['title']);
		$count = esc_attr($instance['count']);
		$wpelpage = esc_attr($instance['wpelpage']);
		$title = $title? $title:'';
		$count = $count? $count:'10';
		?>
		<p><label for="<?php echo $this->get_field_id('title'); ?>"><?php _e('Title:'); ?> <input class="widefat" id="<?php echo $this->get_field_id('title'); ?>" name="<?php echo $this->get_field_name('title'); ?>" type="text" value="<?php echo $title; ?>" /></label></p>
		<p><label for="<?php echo $this->get_field_id('count'); ?>"><?php _e('Number of Tags:'); ?> <input class="widefat" id="<?php echo $this->get_field_id('count'); ?>" name="<?php echo $this->get_field_name('count'); ?>" type="text" value="<?php echo $count; ?>" /></label></p>
		<p><label for="<?php echo $this->get_field_id('wpelpage'); ?>"><?php _e('Show only on List Event Page:'); ?> <input id="<?php echo $this->get_field_id('wpelpage'); ?>" name="<?php echo $this->get_field_name('wpelpage'); ?>" type="checkbox" value="1" <?php checked ( $wpelpage, '1'); ?>" /></label></p>
	<?php 
	}
}
endif;

if( ! class_exists('wpel_widget_addevent') ):
class wpel_widget_addevent extends WP_Widget {
	/** constructor */
	function wpel_widget_addevent() {
		$widget_ops = array( 'classname' => 'wpel_widget_addevent', 'description' => __( "Let visitors suggest Events!"));
		$control_ops = array( 'width' => 250, 'height' => 300 );
		$this->WP_Widget( 'wpel_widget_addevent', __( 'WP List Add Event' ), $widget_ops, $control_ops );
	}

	function widget($args, $instance) {
		global $wp_as_event_listing, $post;
		extract( $args );

		$out = '';

		if( isset( $_REQUEST['wpel_addeventform'] ) && trim( strip_tags( $_REQUEST['wpel_addeventform'] ) ) == 'save' ) 
		{
			$wpel_array = array();
			$wpel_array['title']		= (isset($_POST['wpel_addevent_title'])? 	trim( strip_tags( (string)$_POST['wpel_addevent_title'] ) )	: '' );
			$wpel_array['link']		= (isset($_POST['wpel_addevent_link'])? 	trim( strip_tags( (string)$_POST['wpel_addevent_link'] ) )	: '' );
			$wpel_array['city']		= (isset($_POST['wpel_addevent_city'])? 	trim( strip_tags( (string)$_POST['wpel_addevent_city'] ) )	: '' );
			$wpel_array['state']		= (isset($_POST['wpel_addevent_state'])? 	trim( strip_tags( (string)$_POST['wpel_addevent_state'] ) )	: '' );
			$wpel_array['descr']		= (isset($_POST['wpel_addevent_descr'])? 	trim( strip_tags( (string)$_POST['wpel_addevent_descr'] ) ): '' );
			$wpel_array['time']		= (isset($_POST['wpel_addevent_time'])? 	trim( strip_tags( (string)$_POST['wpel_addevent_time'] ) ): '' );
			$wpel_array['user_name']	= (isset($_POST['wpel_addevent_name'])? 	trim( strip_tags( (string)$_POST['wpel_addevent_name'] ) )	: '' );
			$wpel_array['user_email']	= (isset($_POST['wpel_addevent_email'])? 	trim( strip_tags( (string)$_POST['wpel_addevent_email'] ) )	: '' );

			if( empty( $wpel_array['title'] ) )
				$error[] = __("Title is required.", 'wpel_lang');

			$wpel_array['link'] 		= esc_url_raw( $wpel_array['link'] );
			if( empty( $wpel_array['link'] ) )
				$error[] = __("Valid link is required.", 'wpel_lang');

			if( empty( $wpel_array['city'] ) )
				$error[] = __("City is required.", 'wpel_lang');

			if( empty( $wpel_array['state'] ) )
				$error[] = __("State is required.", 'wpel_lang');

			$wpel_array['descr']		= wp_kses_data( $wpel_array['descr'] );
			if( empty( $wpel_array['descr'] ) )
				$error[] = __("Decription is required.", 'wpel_lang');

			$wpel_array['time']		= wp_kses_data( $wpel_array['time'] );
			if( empty( $wpel_array['time'] ) )
				$error[] = __("Date and time is required.", 'wpel_lang');

			if( empty( $wpel_array['user_name'] ) )
				$error[] = __("Name is required.", 'wpel_lang');

			if( empty( $wpel_array['user_email'] ) || ! is_email( $wpel_array['user_email'] ) )
				$error[] = __("Valid email is required.", 'wpel_lang');

			if( ! empty( $error ) ) 
				$ret = implode("<br/>", $error);
			else
			{
				$wpel_array['descr']		.= "<br/><br/>".$wpel_array['time']."<br/><br/>".__("Submitted by:- ", 'wpel_lang') . $wpel_array['user_name'];
				unset($wpel_array['time']);
				$ret = $wp_as_event_listing->save_suggested_listing($wpel_array);
				unset( $wpel_array, $wpel_array_name, $wpel_array_email );
			}
		}

		$wpel_options = get_option('wpel_options');
		$title = apply_filters( 'widget_title', $instance['title'] );
		$wpelpage2 = (int) trim($instance['wpelpage2']);

		if( $wpelpage2 == 1 && (int)$wpel_options['wpel_page_id'] != (int)$post->ID ) 
			return;

		$out .= $before_widget;
		if ( $title )
			$out .= $before_title . $title . $after_title;

		if($ret)
			$out .= "<div><strong>".$ret."</strong></div>";

		$out .= '
			<div id="wpel_widget_addevent">
			<form name="wpel_addevent_form" id="wpel_addevent_form" action="" method="post" onsubmit="return wpel_chkfrm()">
			<input type="hidden" name="wpel_addeventform" value="save"/>
			<div><label for="wpel_addevent_title">'.__('Name of the Event','wpel_lang').'</label>
				<br/><input type="text" name="wpel_addevent_title" id="wpel_addevent_title" value="'.$wpel_array['title'].'" class="wpel_wtxt"/></div>
			<div><label for="wpel_addevent_link">'.__('Event Link','wpel_lang').'</label>
				<br/><input type="text" name="wpel_addevent_link" id="wpel_addevent_link" value="'.$wpel_array['link'].'" class="wpel_wtxt"/></div>
			<div><label for="wpel_addevent_city">'.__('Event&#39;s City','wpel_lang').'</label>
				<br/><input type="text" name="wpel_addevent_city" id="wpel_addevent_city" value="'.$wpel_array['city'].'" class="wpel_wtxt"/></div>
			<div><label for="wpel_addevent_state">'.__('Event&#39;s State','wpel_lang').'</label>
				<br/>' . $wp_as_event_listing->get_state_drop_down('wpel_addevent_state', $wpel_array['state'], false) . '</div>
			<div><label for="wpel_addevent_descr">'.__('Event&#39;s Description','wpel_lang').'</label>
				<br/><textarea name="wpel_addevent_descr" id="wpel_addevent_descr" cols="20" rows="2" style="width:80%" maxlength="1000">'.$wpel_array['descr'].'</textarea>
				<br/><span class="description">'.__("You have <em>1000</em> cahracters left", 'wpel_lang').'</span></div>
			<div><label for="wpel_addevent_time">'.__('Event&#39;s Time and date','wpel_lang').'</label>
				<br/><textarea name="wpel_addevent_time" id="wpel_addevent_time" cols="20" rows="2" style="width:80%" maxlength="500">'.$wpel_array['time'].'</textarea>
				<br/><span class="description">'.__("You have <em>500</em> cahracters left", 'wpel_lang').'</span></div>
			<div><label for="wpel_addevent_name">'.__('Your name','wpel_lang').'</label>
				<br/><input type="text" name="wpel_addevent_name" id="wpel_addevent_name" value="'.$wpel_array['user_name'].'" class="wpel_wtxt"/></div>
			<div><label for="wpel_addevent_email">'.__('Email ','wpel_lang').'</label>
				<br/><input type="text" name="wpel_addevent_email" id="wpel_addevent_email" value="'.$wpel_array['user_email'].'" class="wpel_wtxt"/></label><br/><span class="description">'.__("Valid email required", 'wpel_lang').'</span></div>
			<div><input type="submit" name="wpel_submit" id="wpel_submit" value="Suggest Event"/></label></div>
			<div>'.__('Please suggest an event using this form. We reserve the right to edit or reject your suggestion.','wpel_lang').'</div>
			</form>
			</div>
		';

		$out .= $after_widget;
		echo $out;
	}

	function update($new_instance, $old_instance) {				
		$instance = $old_instance;
		$instance['title'] = trim(strip_tags($new_instance['title']));
		$instance['wpelpage2'] = ( $new_instance['wpelpage2'] == '1' )?1:0;
		return $instance;
	}

	/** @see WP_Widget::form */
	function form($instance) {				
		$title = esc_attr($instance['title']);
		$wpelpage2 = esc_attr($instance['wpelpage2']);
		$title = $title? $title:'';
		?>
		<p><label for="<?php echo $this->get_field_id('title'); ?>"><?php _e('Title:'); ?> <input class="widefat" id="<?php echo $this->get_field_id('title'); ?>" name="<?php echo $this->get_field_name('title'); ?>" type="text" value="<?php echo $title; ?>" /></label></p>
		<p><label for="<?php echo $this->get_field_id('wpelpage2'); ?>"><?php _e('Show only on List Event Page:'); ?> <input id="<?php echo $this->get_field_id('wpelpage2'); ?>" name="<?php echo $this->get_field_name('wpelpage2'); ?>" type="checkbox" value="1" <?php checked ( $wpelpage2, '1'); ?>" /></label></p>
	<?php 
	}
}
endif;

global $wp_as_event_listing;
if( ! $wp_as_event_listing ) $wp_as_event_listing = & new wp_as_event_listing();
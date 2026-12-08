<?php

/*
Plugin Name: EverPress
Plugin URI: http://mashe.hawksey.info/everpress-plugin/
Description: EverPress allows Evernote users to automatic post their shared notebooks to WordPress.  
Author: Martin Hawksey
Author URI: http://mashe.hawksey.info
Version: 1.0.3
*/


/*  Copyright 2009  Martin Hawksey  (email : martin.hawksey@gmail.com)
	The code used in EverPress is based on:
		Plugin Name: Shared Items Post
		Plugin URI: http://www.googletutor.com/shared-items-post/
		Description: Scheduled automatic posting of Google Reader Shared Items.
		Version: 1.3.0
		Author:  Craig Fifield, Google Tutor
		Author URI: http://www.googletutor.com/ 

    This program is free software; you can redistribute it and/or modify
    it under the terms of the GNU General Public License as published by
    the Free Software Foundation; either version 2 of the License, or
    (at your option) any later version.

    This program is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
    GNU General Public License for more details.

    You should have received a copy of the GNU General Public License
    along with this program; if not, write to the Free Software
    Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA
*/

require_once(ABSPATH.WPINC.'/class-snoopy.php');
require_once(ABSPATH.WPINC.'/rss.php');
if(! class_exists('SimplePie'))
  require_once(dirname(__FILE__).'/simplepie.php');

if (!class_exists('Everpress')) {
    class Everpress
    { 
        var $plugin_url;
        var $plugin_path;
        var $status = "";

        var $o;

        var $default_options = array(
            'ep_revision' => 12,
            'ep_refresh_period' => 'daily',
            'ep_refresh_time' => '06:00 AM',    
            'ep_post_category' => '',
            'ep_post_tags' => '',
            'ep_post_author' => '',
            'ep_post_comments' => 1,
            'ep_last_refresh' => 0,
			'ep_post_status' => 'draft',
			'ep_post_evernote_logo' => 1,
			'ep_feeds' => array()
        );
        
        function Everpress() {
            $this->plugin_path_url();
            $this->install_plugin();
            $this->actions_filters();
        }


        function plugin_path_url() {
            $this->plugin_url = WP_PLUGIN_URL.'/everpress/';
            $this->plugin_path = dirname(__FILE__).'/';
            define('RSSEVERPOST_URL', $this->plugin_url);
            define('RSSEVERPOST_PATH', $this->plugin_path);
        }

        function install_plugin() {
            $this->o = get_option('everpress-options');
            
            if (!is_array($this->o)) {
                update_option('everpress-options', $this->default_options);
                $this->o = get_option('everpress-options');
            }
            else {
                foreach ($this->default_options as $key => $value)
                    if (!isset($this->o[$key])) $this->o[$key] = $value;
				if ($this->o["ep_revision"] <= 11) {
					$this->o["ep_feeds"][0]['share_url']=$this->o["ep_share_url"];
					$this->o["ep_feeds"][0]['feed_url']=$this->o["ep_feed_url"];
					$this->o["ep_feeds"][0]['last_crawl']=$this->o["ep_last_crawl"];
					$this->o["ep_feeds"][0]["last_refresh_feed"]=$this->o["ep_last_refresh_feed"];
				}
                $this->o["ep_revision"] = $this->default_options["ep_revision"];
                update_option('everpress-options', $this->o);
            }
        }

        function actions_filters() {
            add_action('init', array(&$this, 'init'));
            add_action('admin_menu', array(&$this, 'admin_menu'));
        }
		      
        function init() {
            if ($_POST['ep_action'] == 'runow') {
	            	check_admin_referer('everpress-2');
                $this->generate_post();
				$this->status = "All notebooks refreshed";
            }
            else {
                if ($_POST['ep_action'] == 'reset') {
                		check_admin_referer('everpress-3');
                		
                    $this->o = $this->default_options;
                    update_option("everpress-options", $this->default_options);
					$this->status = "Reset";
                } elseif ($_POST['ep_action'] == 'delete') {
                		check_admin_referer('everpress-4');
					foreach( (array) $_POST['epfeed'] as $post_id_del ) {
						unset($this->o["ep_feeds"][$post_id_del]);
					}
					$this->o["ep_feeds"] = array_values($this->o["ep_feeds"]);
					update_option("everpress-options", $this->o);
					$this->status = "Feed removed";
				} elseif ($_POST['ep_action'] == 'add') {
					check_admin_referer('everpress-0', 'everpress-add');
                	if (isset($_POST['ep_share_url'])){
						$ep_detected_url = $this->get_feed_url($_POST['ep_share_url']);
						if ($this->test_ep_feed($ep_detected_url)){
							$idx=sizeof($this->o["ep_feeds"]);
							$this->o["ep_feeds"][$idx]["share_url"]=$_POST['ep_share_url'];
							$this->o["ep_feeds"][$idx]["feed_url"]=$ep_detected_url;
							$this->o["ep_feeds"][$idx]["last_crawl"]=mktime();
							$this->o["ep_feeds"][$idx]["last_refresh_feed"]=mktime();
							$this->status = "Feed added.";
							update_option("everpress-options", $this->o);
						} else {
							$this->status = "Feed is not valid.";
						}
					}
				
				} elseif ($_POST['ep_action'] == 'save') {
                		check_admin_referer('everpress-1', 'everpress-main');
                		
                    $this->o["ep_post_tags"] = $_POST['ep_post_tags'];
                    $this->o["ep_post_author"] = $_POST['ep_post_author'];
                    $this->o["ep_post_category"] = $_POST['ep_post_category'];
                    $this->o["ep_post_comments"] = isset($_POST['ep_post_comments']) ? 1 : 0;
                    $this->o["ep_refresh_period"] = $_POST['ep_refresh_period'];
                    $this->o["ep_refresh_time"] = $_POST['ep_refresh_time'];
					$this->o["ep_post_status"] = $_POST['ep_post_status'];
					$this->o["ep_post_evernote_logo"] = isset($_POST['ep_post_evernote_logo']) ? 1 : 0;
					$this->status = "Options saved";
                    update_option("everpress-options", $this->o);
                }

                if ($this->check_refresh()) 
                    $this->generate_post();
            }
        }
		
        function get_feed_url($ep_share_url) {
			$lookup_url = "http://ajax.googleapis.com/ajax/services/feed/lookup?v=1.0&q=".urlencode($ep_share_url);
			$page = $this->get_file_contents($lookup_url);
            $data = json_decode($page);
			if ($data->responseStatus == 200){
				return $data->responseData->url;
			}
        }
		
        function get_file_contents($url) {
            $client = new Snoopy();
            $client->agent = MAGPIE_USER_AGENT;
            $client->read_timeout = MAGPIE_FETCH_TIME_OUT;
            $client->use_gzip = MAGPIE_USE_GZIP;
            $client->fetch($url);
            $file = $client->results;
            return $file;
        }
		
		function test_ep_feed($url) {
                if ($url == "") return;
            $rss = new SimplePie();
            $rss->set_feed_url($url);
            $rss->enable_cache(false);
            $rss->init();
			if ($rss->get_type() & SIMPLEPIE_TYPE_ALL){
				return true;
			}
			return $rss_status;
		}
		
		
        function generate_post() {
        	 	if(empty($this->o['ep_feeds']))  return;
         foreach ($this->o['ep_feeds'] as $key => $t) { 
            $rss = new SimplePie();
            $rss->set_feed_url($this->o["ep_feeds"][$key]["feed_url"]);
            $rss->enable_cache(false);
            $rss->init();
			//echo ($this->o["ep_feeds"][$key]["feed_url"]);
			$updated = $rss->get_item()->get_item_tags('', 'pubDate');
			$last_update = strtotime($updated[0]["data"]);
            if ($this->o["ep_feeds"][$key]["last_refresh_feed"] < $last_update) {
                foreach ($rss->get_items() as $item) {
				  	$pubDate = $item->get_item_tags('', 'pubDate');
					$crawl_time = strtotime($pubDate[0]["data"]);
					$item_desc = $item->get_description();
 					if ($newtime==0) {
                	  	$newtime=$crawl_time;
					}
                    if ($this->o["ep_feeds"][$key]["last_crawl"] < $crawl_time) {
												
						if (strripos($item_desc, "...</")>1900){
							$read_more = "...[<a href=\"".$item->get_link()."\">read more</a>]</";
							$last = strrpos($item_desc, '...</');
							$total = strlen($item_desc)-5;
							$stop = $last - $total;
							$item_desc = substr_replace($item_desc, $read_more, $last, $stop);
						}
						
						if ($this->o["ep_post_evernote_logo"] == 1){
							$post_footer = "<div align=\"right\"><a href=\"".$item->get_link()."\"><img src=\"".RSSEVERPOST_URL."evernote.gif\" alt=\"Created with ... Evernote.com\"/></a></div>";
						}
						$new_post = array();
						$new_post['comment_status'] = $this->o["ep_post_comments"] == 1 ? 'open' : 'closed';
						$new_post['post_author'] = $this->o["ep_post_author"];
						$new_post['post_content'] = str_replace("\n"," ",$item_desc).$post_footer;
						$new_post['post_status'] = $this->o["ep_post_status"];
						$new_post['post_title'] = $item->get_title();
						$new_post['post_type'] = 'post';
						$new_post['post_date'] = date("Y-m-d H:i:s", $crawl_time);
						$new_post['post_category'] = array($this->o["ep_post_category"]);
						$new_post['tags_input'] = $this->o["ep_post_tags"];
		
						wp_insert_post($new_post);
					}
					
				}
				$this->o["ep_feeds"][$key]["last_crawl"] =$newtime;
				$this->o["ep_feeds"][$key]["last_refresh_feed"] = $last_update;
            }
		 }
		 $this->o["ep_last_refresh"] = mktime();
		 update_option('everpress-options', $this->o);
        }
        
        function check_refresh() {
            if ($this->o["ep_feed_url"] != "") {
                if ($this->o["ep_last_refresh"] == 0) return true;
                $pdate = $this->o["ep_last_refresh"];
                $timeparts = $this->convert_time($this->o["ep_refresh_time"]);
                switch ($this->o["ep_refresh_period"]) {
                    case "monthly":
                        $next = mktime(0 + $timeparts[0], 0 + $timeparts[1], 0, date("m", $pdate) + 1, date("d", $pdate), date("Y", $pdate));
                        break;
                    case "weekly":
                        $next = mktime(0 + $timeparts[0], 0 + $timeparts[1], 0, date("m", $pdate), date("d", $pdate) + 7, date("Y", $pdate));
                        break;
                    case "daily":
                        $next = mktime(0 + $timeparts[0], 0 + $timeparts[1], 0, date("m", $pdate), date("d", $pdate) + 1, date("Y", $pdate));
                        break;
                }
               //$next = strtotime($pdate) + 60;
                if (mktime() >= $next) return true;
                else return false;
            }
            else return false;
        }
        
        function convert_time($timer) {
            $tp = split(" ", $timer);
            if (count($tp) == 2) {
                if ($tp[1] == "PM") {
                    $tt = split(":", $tp[0]);
                    $tt[0] = $tt[0] + 12;
                    return $tt;
                }
                return split(":", $tp[0]);
            }
            else return split(":", $timer);
        }

        function admin_menu() {
            add_submenu_page('options-general.php','EverPress', 'EverPress', 9, __FILE__, array($this, 'options_panel'));
        }
       
        function options_panel() {
            $options = $this->o;
            $status = $this->status;
            include($this->plugin_path.'everpress-panel.php');
        }
    }
    
    $rssShare = new Everpress();
}

?>
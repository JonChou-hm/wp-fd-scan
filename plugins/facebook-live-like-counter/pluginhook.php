<?php
/*
Plugin Name: Facebook live like counter
Plugin URI: http://fhinvention.com/plugins
Description: An awesome facebook live like couneter and like butto plugin.
Author: Faysal Hossain
Version: 1.0
Author URI: http://fhinvention.com/
*/

if (!defined('ABSPATH')) exit;
/* Adding plugin javascript active file */

function facebook_live_counter_plugin_main_jquery()
	{
	wp_enqueue_script('jquery');
	wp_register_script('plugin-script-main', plugins_url('js/jq.livelike.min.js', __FILE__));
	wp_enqueue_script('plugin-script-main');
	wp_register_script('plugin-script-transit', plugins_url('js/jquery.transit.min.js', __FILE__));
	wp_enqueue_script('plugin-script-transit');
	wp_register_script('plugin-script-active', plugins_url('js/active.js', __FILE__));
	wp_enqueue_script('plugin-script-active');
	}

add_action('wp_footer', 'facebook_live_counter_plugin_main_jquery');
/* Adding Settings API */
require_once dirname(__FILE__) . '/class.settings-api.php';

/* WordPress settings API  */

if (!class_exists('FH_Settings_API_file')):
	class FH_Settings_API_file

		{
		private $settings_api;
		function __construct()
			{
			$this->settings_api = new FH_Settings_API;
			add_action('admin_init', array(
				$this,
				'admin_init'
			));
			add_action('admin_menu', array(
				$this,
				'admin_menu'
			));
			}

		function admin_init()
			{

			// set the settings

			$this->settings_api->set_sections($this->get_settings_sections());
			$this->settings_api->set_fields($this->get_settings_fields());

			// initialize settings

			$this->settings_api->admin_init();
			}

		function admin_menu()
			{
			add_options_page('Facebook live like', 'Facebook live like', 'delete_posts', 'settings_api_test', array(
				$this,
				'plugin_page'
			));
			}

		function get_settings_sections()
			{
			$sections = array(
				array(
					'id' => 'stting_basics',
					'title' => __('URL', 'fhinvention') ,
				) ,
				array(
					'id' => 'setting_about',
					'title' => __('About me', 'fhinvention') ,
					'desc' => __('<p style="font-size:20px;color:#9B024D;">Hi! My name is <a href="http://www.fhinvention.com">Faysal Imran</a>. Thanks for use my plugin. I am a Bangladesh based freelance website developer. I want to be a professional WordPress theme and plugin developer. I love <a href="http://www.wordpress.org">WordPress</a>. I want to work with WordPress always. I also love to meet new peoples. If you want to meet or like to be my friend you can add me on socials. Thanks for read me. <br /> Here is my socials profies:<br /><a href="http://www.facebook.com/imran1520">Facebook</a><br /><a href="https://twitter.com/imran1520">Twitter</a><br /><a href="https://plus.google.com/u/0/+FaysaliMran">Google Plus</a></p>', 'fhinvention')
				) ,
				array(
					'id' => 'setting_plug',
					'title' => __('About this plugin', 'fhinvention') ,
					'desc' => __('<p style="font-size:20px;color:#DF4124;">Thanks for download this plugin. I hope that you are very happy after use this. ORDINARY FACEBOOK LIKE BUTTON.<br />
				<div style="margin:0 auto;disply:block;width:450px">
					<p style="font-size:20px;color:#0C8753;">Here is all of Features:-</p>
				<ul style="font-weight:bold;margin:-left:20px;display:block;list-style:upper-roman;color:#00A8E6">
					<li>Simple integration.</li>
					<li>Easy setup with advanced documentation.</li>
					<li>CSS3 transition support.</li>
					<li>100KB only</li>
					<li>Easy dashbord customize</li>
					<li>Awesome user interface.</li>
				</ul>
				<p style="font-size:20px;color:#E04343;">List of Compatibility:-</p>
				<ul style="font-weight:bold;margin:-left:20px;display:block;list-style:upper-roman;color:#00A8E6">
					<li>Wordpress a-z versions</li>
					<li>Internet Explorer 7+ </li>
					<li>Firefox a-z</li>
					<li>Chrome a-z</li>
					<li>Opera a-z</li>
					<li>Safari a-z</li>
				</ul>
				<p style="font-size:20px;color:#0077B5;">FAQ:-</p>
				<ul style="font-weight:bold;margin:-left:20px;display:block;list-style:upper-roman;color:#00A8E6">
					<li>You can use it free!</li>
					<li>You can use it for e-commerce!</li>
					<li>It has MIT licence</li>
				</ul>
				</div>
				
				
				', 'fhinvention')
				) ,
			);
			return $sections;
			}

		/**
		 * Returns all the settings fields
		 *
		 * @return array settings fields
		 */
		function get_settings_fields()
			{
			$settings_fields = array(
				'stting_basics' => array(
					array(
						'name' => 'facebook_url',
						'label' => __('Facebook Page Link', 'fhinvention') ,
						'desc' => __('Type your Facebook page link ex: fhinvention', 'readytheme') ,
						'default' => 'facebook',
						'type' => 'text'
					) ,
				) ,
			);
			return $settings_fields;
			}

		function plugin_page()
			{
			echo '<div class="wrap">';
			$this->settings_api->show_navigation();
			$this->settings_api->show_forms();
			echo '</div>';
			}

		/**
		 * Get all the pages
		 *
		 * @return array page names with key value pairs
		 */
		function get_pages()
			{
			$pages = get_pages();
			$pages_options = array();
			if ($pages)
				{
				foreach($pages as $page)
					{
					$pages_options[$page->ID] = $page->post_title;
					}
				}

			return $pages_options;
			}
		}

	endif;
	$settings = new FH_Settings_API_file();
/* Get the value of a settings field */
	$option = facebook_url;

	function my_get_option($option, $section, $default = '')
	{
	$options = get_option($section);
	if (isset($options[$option]))
		{
		return $options[$option];
		}

	return $default;
	}

/* Adding Plugin Custom CSS file */

function facebook_live_counter_plugin_styles()
	{
	wp_register_style('plugin-style', plugins_url('css/jq.livelike.css', __FILE__));
	wp_enqueue_style('plugin-style');
	}

add_action('wp_enqueue_scripts', 'facebook_live_counter_plugin_styles', 9);

function facebook_live_counter_custom_css()
	{
?>
		<?php
	if (is_front_page()): ?>
			<style type="text/css">
				.popup{left:620px!important;top:500pxpx!important;}
				.close, .popup{background-color:#BD0926!important;}
				.popup .txt {background: #121C27;}
				.prefix{color: #E80019!important;font-size: 18px!important;}
				.popup .nums p,.popup .comma{color:#DD4224;font-size:28px;line-height:28px}
				.suffix{color: #E80019!important;font-size: 18px!important;}
.popup {
  height: auto!important;
  width: auto;
}
#fixed a{color:#fff!important}
			</style>
			<?php
	else: ?>
				<style type="text/css">
					.popupOverlay {display:none !important;}
				</style>
		<?php
	endif; ?>
	<?php
	}

add_action('wp_head', 'facebook_live_counter_custom_css');

// adding actual codes to the bottom

function facebookpopup_footer()
	{
?>
<?php
	if (is_front_page()): ?>  
  <div id="fixed"><div id="livefb" class="txt">
		<iframe src="https://www.facebook.com/plugins/likebox.php?href=https%3A%2F%2Fwww.facebook.com%2F<?php
		echo my_get_option('facebook_url', 'stting_basics'); ?>&amp;width&amp;height=62&amp;colorscheme=light&amp;show_faces=false&amp;header=false&amp;stream=false&amp;show_border=false&amp;appId=649896475057008" scrolling="no" frameborder="0" style="border:none; overflow:hidden; height:62px;" allowTransparency="true"></iframe><br />
		</div>
	</div>
	<?php
	endif; ?>	
	<?php
	}

add_action('wp_footer', 'facebookpopup_footer');

function facebook_live_like_active_js()
	{
?>
<script type="text/javascript">
jQuery(window).load(function () {
				jQuery("#livefb").LiveLike({
					url: "https://www.facebook.com/<?php
	echo my_get_option('facebook_url', 'stting_basics'); ?>",
					theme: "popup",
					words: {
						prefix: "WOW! DO YOU BELIEVE IT?<BR/>",
						suffix: "PEOPLE LIKED US!",
						update: "60000",
						marginleft: 10,
						marginright: 0,
					},
					animation: {
							letterTransactionSpeed: "500",
							},
					button: {
						enabled: true,
						id: "buttonPopup",
						layout: "button_count",
						action: "like",
						face: false,
						share: false,
						width: "auto",
						height: "auto",
						appId: 649896475057008
					}
				});//LiveLike ends
			});
</script>
<?php
	}

add_action('wp_footer', 'facebook_live_like_active_js');

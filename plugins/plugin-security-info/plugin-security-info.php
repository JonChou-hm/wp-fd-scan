<?php

	/**
	 * The main plugin file
	 *
	 * @package WordPress_Plugins
	 * @subpackage PluginSecurityInfo
	 */

	/*
	Plugin Name: Plugin Security Info
	Version: 7.1.2
	Description: Adds last update date and age info to the plugins page to inform the admin at a glance how old a plugin is.
	Author: Daniel Unterberger
	Author URI: https://unterberger.media/
	Plugin URI: https://unterberger.media/
	Donate Link: https://unterberger.media/contact/
	Text Domain: plugin-security-info
	Domain Path: /languages


	Copyright 2016-2026 Daniel Unterberger (email: wordpress@unterberger.media)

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

	/**
	 * The PluginSecurityInfo class
	 *
	 * @package WordPress_Plugins
	 * @subpackage PluginSecurityInfo
	 * @since 1.0
	 * @author daniel@unterberger.media
	 */
	class Pmd_Plugin_Security_Info {

		private static $instance = null;

		private $localeInfo = null;

		private $options = [];

		/**
		 * Creates or returns an instance of this class.
		 */
		public static function get_instance() {
			if ( null == self::$instance ) {
				self::$instance = new self;
			}

			return self::$instance;
		}

		// set up initial actions
		public function __construct() {
			add_action('admin_init', [ $this, 'pmd_init' ]);
		}

		public function pmd_init() {
			$add_filter_links_network = false;
			$add_filter_links         = false;

			if ( !function_exists("add_action") ) {
				return;
			}

			if ( ( defined('WP_ALLOW_MULTISITE') && constant('WP_ALLOW_MULTISITE') || defined('MULTISITE') && constant('MULTISITE') ) && function_exists('is_network_admin') && is_network_admin() ) {
				if ( 1 ) {
					$add_filter_links_network = true;
				}

				if ( current_user_can('manage_network_plugins') ) {
					$add_filter_links = true;
				}
			} else {
				if ( current_user_can('install_plugins') ) {
					$add_filter_links = true;
				}
			}

			if ( $add_filter_links_network ) {
				add_filter('network_admin_plugin_action_links', [ &$this, 'pmd_age_info_links' ], 10, 2);
			}

			if ( $add_filter_links ) {
				add_filter('plugin_action_links', [ &$this, 'pmd_age_info_links' ], 10, 2);
			}

			add_action('admin_head-plugins.php',        [ $this, 'pmd_column_css_styles' ]);

		}


		public function pmd_age_info_links($links, $file) {
			$info        = $this->pmd_get_info($file );
			$links       = array_merge($links, [ $info ]);

			return $links;
		}

		public function pmd_get_info($plugin_file) {

			$plugin_time = 0;
			foreach ( ["readme.txt","README.txt"] as $file_name ){
				$plugin_readme = WP_PLUGIN_DIR . '/' . dirname($plugin_file) . '/' .  $file_name;
				if (file_exists($plugin_readme) ){
					$plugin_time = filemtime($plugin_readme);
					break;
				}
			}

			$colors = [ 360 => "red", 100 => "orange", 0 => "green" ];

			$text_date_time = date("Y-m-d H:i", $plugin_time);

			// output diff time "age"
			$date_now    = new DateTime("now");
			$date_plugin = new DateTime(date("Y-m-d H:i:s", $plugin_time));

			$interval = $date_now->diff($date_plugin);

			$days = ( $interval->y * 365 + $interval->m * 30 + $interval->d );

			foreach ($colors as $colors_days => $colors_color) {
				if ( $days >= $colors_days ) {
					$text_age_color = $colors_color;
					break;
				}
			}


			$text_date_age = " (" . $days . " days) " . $text_date_time;

			$css_age_width = min((int)( $days / 4 ), 200);

			// output template:
			ob_start();
			?>
            <div class="plugin-security-info">

            <div class="psi-age">
                <div class="icon-box" style="background-color:<?= $text_age_color ?>">
                    &nbsp;
                </div>
				<?= $text_date_age ?>
                <div class="icon-bar" style="width:<?= $css_age_width ?>px;background-color:<?= $text_age_color ?>">
                    &nbsp;
                </div>
            </div>

            </div><?php
			$info = ob_get_clean();

			return $info;
		}

		// column style
		public function pmd_column_css_styles() {
			?>
            <style>

                .plugin-security-info .icon-box {
                    display: inline-block;
                    margin: 0.25em;
                    width: 1em;
                    height: 1em;
                }

                .plugin-security-info .icon-bar {
                    display: block;
                    margin-top: 0.25em;
                    height: 4px;
                }
            </style>
			<?php

		}

// Recursive folder file modification time
		public function pmd_folder_modification_time($dir) {
			$foldermtime = 0;

			$flags = FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_FILEINFO;
			$it    = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, $flags));

			while ($it->valid()) {
				if ( ( $filemtime = $it->current()->getMTime() ) > $foldermtime ) {
					$foldermtime = $filemtime;
				}
				$it->next();
			}

			return $foldermtime ?: false;
		}

	}

// Initiate the plugin.
#$GLOBALS['pmd_plugin_security_info'] = new Pmd_Plugin_Security_Info;
	if ( is_admin() && class_exists('Pmd_Plugin_Security_Info') && ( !defined('DOING_AJAX') || !DOING_AJAX ) ) {
		add_action('plugins_loaded', [ 'Pmd_Plugin_Security_Info', 'get_instance' ]);
	}

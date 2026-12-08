<?php
if (!class_exists('GNA_SendPost_Settings_Menu')) {
	class GNA_SendPost_Settings_Menu extends GNA_SendPost_Admin_Menu {
		var $menu_page_slug = 'gna-sp-settings-menu';

		/* Specify all the tabs of this menu in the following array */
		var $menu_tabs;

		var $menu_tabs_handler = array(
			'tab1' => 'render_tab1', 
			);

		public function __construct() {
			$this->render_menu_page();
		}

		public function set_menu_tabs() {
			$this->menu_tabs = array(
				'tab1' => __('General Settings', 'gna-send-post'),
			);
		}

		public function get_current_tab() {
			$tab_keys = array_keys($this->menu_tabs);
			$tab = isset( $_GET['tab'] ) ? $_GET['tab'] : $tab_keys[0];
			return $tab;
		}

		/*
		 * Renders our tabs of this menu as nav items
		 */
		public function render_menu_tabs() {
			$current_tab = $this->get_current_tab();

			echo '<h2 class="nav-tab-wrapper">';
			foreach ( $this->menu_tabs as $tab_key => $tab_caption ) 
			{
				$active = $current_tab == $tab_key ? 'nav-tab-active' : '';
				echo '<a class="nav-tab ' . $active . '" href="?page=' . $this->menu_page_slug . '&tab=' . $tab_key . '">' . $tab_caption . '</a>';
			}
			echo '</h2>';
		}

		/*
		 * The menu rendering goes here
		 */
		public function render_menu_page() {
			echo '<div class="wrap">';
			echo '<h2>'.__('Settings','gna-send-post').'</h2>';//Interface title
			$this->set_menu_tabs();
			$tab = $this->get_current_tab();
			$this->render_menu_tabs();
			?>
			<div id="poststuff"><div id="post-body">
			<?php 
				//$tab_keys = array_keys($this->menu_tabs);
				call_user_func(array(&$this, $this->menu_tabs_handler[$tab]));
			?>
			</div></div>
			</div><!-- end of wrap -->
			<?php
		}

		public function render_tab1() {
			global $g_sendpost;
			if ( isset($_POST['gna_sp_save_settings']) ) {
				$nonce = $_REQUEST['_wpnonce'];
				if ( !wp_verify_nonce($nonce, 'n_gna-sp-save-settings') ) {
					die("Nonce check failed on save settings!");
				}

				//$g_sendpost->configs->set_value('g_analytics_ua_id', isset($_POST["g_analytics_ua_id"]) ? $_POST["g_analytics_ua_id"] : '');
				$g_sendpost->configs->save_config();
				$this->show_msg_settings_updated();
			}

			?>
			<div class="postbox">
				<h3 class="hndle"><label for="title"><?php _e('GNA Send Post', 'gna-send-post'); ?></label></h3>
				<div class="inside">
					<p><?php _e('Thank you for using our GNA Send Post plugin.', 'gna-send-post'); ?></p>
				</div>
			</div> <!-- end postbox-->

			<div class="postbox">
				<h3 class="hndle"><label for="title"><?php _e('Web Property ID', 'gna-send-post'); ?></label></h3>
				<div class="inside">
					<form method="post" action="<?php echo $_SERVER["REQUEST_URI"]; ?>">
						<?php wp_nonce_field('n_gna-sp-save-settings'); ?>
						<table class="form-table">
							<tr valign="top">
								<th scope="row"><?php _e('UA ID', 'gna-send-post')?>:</th>
								<td>
								</td>
							</tr>
						</table>
						<input type="submit" name="gna_sp_save_settings" value="<?php _e('Save Settings', 'gna-send-post')?>" class="button" />
					</form>
				</div>
			</div> <!-- end postbox-->
			<?php
		}
	} //end class
}

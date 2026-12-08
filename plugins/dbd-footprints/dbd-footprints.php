<?php
/*
Plugin Name: DBD Footprints
Plugin URI: http://www.dontblinkdesign.com/wordpress-dbd-footprints
Description: Add code or other text to the footer of the blog.
Version: 1.1
Author: Don't Blink Design
Author URI: http://www.dontblinkdesign.com/wordpress-dbd-footprints-author
*/

class dbd_footprints
{
	var $wp_option_name = 'dbd_footprint';
	var $footprint;

	function dbd_footprints()
	{
		// Manage form POSTs
		if ($_POST['dbd_footprint_update'])
			$this->update_wpdb($_POST);

		if(!get_option($this->wp_option_name))
		{
			add_option($this->wp_option_name, '');
			$this->footprint = '';
		}
		else
		{
			$this->footprint = stripslashes(get_option($this->wp_option_name));
		}

		$this->add_hooks();
	}

	function update_wpdb($data)
	{
		global $wpdb;

		$str = $data[$this->wp_option_name];

		if (get_option($this->wp_option_name) != $str)
			update_option($this->wp_option_name, $str);
	}

	function add_hooks()
	{
		// Add Admin Menu
		add_action('admin_menu', array(&$this, 'admin_menu'));
		// Adds the footprint
		add_action('get_footer', array(&$this, 'get_footprint'));
	}

	function get_footprint()
	{
		_e($this->footprint);
	}

	// Manage Admin Options
	function admin_menu()
	{
		// Add admin page to the Presentation Tab of the admin section
		add_options_page('DBD Footprints', 'DBD Footprints', 8, basename(__FILE__), array(&$this, 'admin_page'));
	}

	// Admin page
	function admin_page()
	{
		if ($_POST['dbd_footprint_update'])
			_e('<div id="message" class="updated fade"><p>DBD Footprints Options Saved</p></div>');

		//show styles
		_e('
			<style type="text/css">
				.fp_text_area
				{
					width: 700px;
					height: 350px;
				}

				form#dbd_footprint_options label
				{
					font-weight: bold;
				}
			</style>
		');

		//show form
		_e('
			<form id="dbd_footprint_options" method="post">
				<input type="hidden" name="dbd_footprint_update" id="dbd_footprint_update" value="dbd_footprint_update" />
				<div class="wrap">
					<h2>Code/Text Footprint</h2>
					<p>
						<textarea name="dbd_footprint" id="dbd_footprint" cols="40" rows="5" class="code fp_text_area">'.$this->footprint.'</textarea>
					</p>
					<p><input type="submit" value="Save  &raquo;"></p>
				</div>
			</form>
		');
	} // end function admin_page
} // end class

// Instantiate dbd_footprints class
$dbd_fp = new dbd_footprints();

?>

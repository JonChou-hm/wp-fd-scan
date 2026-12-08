<?php
/*
Plugin Name: Get Login
Plugin URI: http://www.ternstyle.us/products/plugins/wordpress/wordpress-get-login-plugin
Description: Adds 'Log In', 'Log Out', 'Register' and 'My Profile' respectively to navigation listed using "wp_list_pages" and when the items are clicked a user is redirected to the respective wp-login.php pages.
Author: Matthew Praetzel
Version: 1.0
Author URI: http://www.ternstyle.us/
*/

////////////////////////////////////////////////////////////////////////////////////////////////////
//
//		File:
//			tern_wp_get_login.php
//		Description:
//			This file initializes the Wordpress Plugin - Automatic YouTube Video Posts
//		Actions:
//			1) Compile navigation with 'Log In', 'Log Out', 'Register' and 'My Profile' respectively
//			2) Redirect users to wp-login.php when items are viewed
//		Date:
//			Added on April 21st 2009
//		Version:
//			1.0
//		Copyright:
//			Copyright (c) 2009 Matthew Praetzel.
//		License:
//			This software is licensed under the terms of the GNU Lesser General Public License v3
//			as published by the Free Software Foundation. You should have received a copy of of
//			the GNU Lesser General Public License along with this software. In the event that you
//			have not, please visit: http://www.gnu.org/licenses/gpl-3.0.txt
//
////////////////////////////////////////////////////////////////////////////////////////////////////

/****************************************Commence Script*******************************************/

//                                *******************************                                 //
//________________________________** INITIALIZE VARIABLES      **_________________________________//
//////////////////////////////////**                           **///////////////////////////////////
//                                **                           **                                 //
//                                *******************************                                 //
$tern_wp_get_login_defaults = array(
	'login'		=>	array(
		'on'	=>	0,
		'name'	=>	'Log In',
		'ant'	=> 'Log Out'
	),
	'register'	=>	array(
		'on'	=>	0,
		'name'	=>	'Register',
		'ant'	=>	'My Profile'
	),
	'redirect'	=>	0
);
$tern_wp_get_login_array = array(
	'login'=>array(
		'dir'		=>	get_bloginfo('wpurl').'/wp-login.php?action=login',
		'redirect'	=>	1,
		'nonce'		=>	false,
		'ant'		=>	array(
			'name'		=>	'Log Out',
			'dir'		=>	get_bloginfo('wpurl').'/wp-login.php?action=logout',
			'redirect'	=>	1,
			'nonce'		=>	'log-out',
		)
	),
	'register'=>array(
		'dir'	=>	get_bloginfo('wpurl').'/wp-login.php?action=register',
		'redirect'	=>	0,
		'nonce'		=>	false,
		'ant'	=>	array(
			'name'		=>	'My Profile',
			'dir'		=>	get_bloginfo('wpurl').'/wp-admin/profile.php',
			'redirect'	=>	0,
			'nonce'		=>	false,
		)
	)
);
$tern_wp_got_login = false;
//                                *******************************                                 //
//________________________________** INCLUDES                  **_________________________________//
//////////////////////////////////**                           **///////////////////////////////////
//                                **                           **                                 //
//                                *******************************                                 //
require_once(dirname(__FILE__).'/class/wordpress.php');
//                                *******************************                                 //
//________________________________** ADD EVENTS                **_________________________________//
//////////////////////////////////**                           **///////////////////////////////////
//                                **                           **                                 //
//                                *******************************                                 //
add_action('admin_menu','tern_wp_get_login_menu');
add_filter('wp_list_pages','tern_wp_get_login_nav');
add_filter('wp_nav_menu','tern_wp_get_login_nav_menu');
//                                *******************************                                 //
//________________________________** MENUS                     **_________________________________//
//////////////////////////////////**                           **///////////////////////////////////
//                                **                           **                                 //
//                                *******************************                                 //
function tern_wp_get_login_menu() {
	if(function_exists('add_menu_page')) {
		add_options_page('Get Login Options','Get Login Options',10,__FILE__,'tern_wp_get_login_options');
	}
}
//                                *******************************                                 //
//________________________________** SETTINGS                  **_________________________________//
//////////////////////////////////**                           **///////////////////////////////////
//                                **                           **                                 //
//                                *******************************                                 //
function tern_wp_get_login_options() {
	global $getWP,$tern_wp_get_login_defaults,$tern_wp_msg;
	$o = $getWP->getOption('tern_wp_get_login',$tern_wp_get_login_defaults);
	if(wp_verify_nonce($_REQUEST['_wpnonce'],'tern_wp_get_login_nonce') and $_REQUEST['action'] == 'update') {
		foreach($o as $k => $v) {
			if(is_array($o[$k])) {
				$o[$k]['on'] = $_POST[$k];
				$o[$k]['name'] = $_POST[$k.'_name'];
				$o[$k]['ant'] = $_POST[$k.'_ant'];
			}
			else {
				$o[$k] = $_POST[$k];
			}
		}
		$o = $getWP->getOption('tern_wp_get_login',$o,true);
		$tern_wp_msg = empty($tern_wp_msg) ? 'You have successfully updated your settings.' : $tern_wp_msg;
	}
?>
<div class="wrap">
	<div id="icon-options-general" class="icon32"><br /></div>
	<h2>Get Login Settings</h2>
	<?php
		if(!empty($tern_wp_msg)) {
			echo '<div id="message" class="updated fade"><p>'.$tern_wp_msg.'</p></div>';
		}
	?>
	<form method="post" action="">
		<table class="form-table">
			<tr valign="top">
				<th scope="row"><label for="login">Display the 'Log In' link?</label></th>
				<td>
					<input type="radio" name="login" value="1" <?php if($o['login']['on']) { echo 'checked'; } ?> /> yes
					<input type="radio" name="login" value="0" <?php if(!$o['login']['on']) { echo 'checked'; } ?> /> no
				</td>
			</tr>
			<tr valign="top">
				<th scope="row"><label for="login_name">Name the 'Log In' link:</label></th>
				<td>
					<input type="text" name="login_name" value="<?=$o['login']['name'];?>" class="regular-text" />
				</td>
			</tr>
			<tr valign="top">
				<th scope="row"><label for="login_ant">Name the 'Log Out' link:</label></th>
				<td>
					<input type="text" name="login_ant" value="<?=$o['login']['ant'];?>" class="regular-text" />
				</td>
			</tr>
			<tr valign="top">
				<th scope="row"><label for="register">Display the 'Register' link?</label></th>
				<td>
					<input type="radio" name="register" value="1" <?php if($o['register']['on']) { echo 'checked'; } ?> /> yes
					<input type="radio" name="register" value="0" <?php if(!$o['register']['on']) { echo 'checked'; } ?> /> no
				</td>
			</tr>
			<tr valign="top">
				<th scope="row"><label for="register_name">Name the 'Register' link:</label></th>
				<td>
					<input type="text" name="register_name" value="<?=$o['register']['name'];?>" class="regular-text" />
				</td>
			</tr>
			<tr valign="top">
				<th scope="row"><label for="register_ant">Name the 'My Profile' link:</label></th>
				<td>
					<input type="text" name="register_ant" value="<?=$o['register']['ant'];?>" class="regular-text" />
				</td>
			</tr>
			<tr valign="top">
				<th scope="row"><label for="redirect">Redirect to web page user was viewing after log in/out?</label></th>
				<td>
					<input type="radio" name="redirect" value="1" <?php if($o['redirect']) { echo 'checked'; } ?> /> yes
					<input type="radio" name="redirect" value="0" <?php if(!$o['redirect']) { echo 'checked'; } ?> /> no
				</td>
			</tr>
		</table>
		<p class="submit"><input type="submit" name="submit" class="button-primary" value="Save Changes" /></p>
		<input type="hidden" name="action" value="update" />
		<input type="hidden" id="_wpnonce" name="_wpnonce" value="<?=wp_create_nonce('tern_wp_get_login_nonce');?>" />
		<input type="hidden" name="_wp_http_referer" value="<?php wp_get_referer(); ?>" />
	</form>
</div>
<?php
}
//                                *******************************                                 //
//________________________________** NAVIGATION                **_________________________________//
//////////////////////////////////**                           **///////////////////////////////////
//                                **                           **                                 //
//                                *******************************                                 //
function tern_wp_get_login_nav($n) {
	global $tern_wp_get_login_array,$tern_wp_got_login;
	if($tern_wp_got_login) { return $n; }
	$o = get_option('tern_wp_get_login');
	$r = get_bloginfo('home').$_SERVER['REQUEST_URI'];
	foreach($tern_wp_get_login_array as $k => $v) {
		if($o[$k]['on']) {
			unset($m);
			$n .= '<li class="page_item"><a href="';
			$w = is_user_logged_in() ? $v['ant'] : $v;
			$x = is_user_logged_in() ? $o[$k]['ant'] : $o[$k]['name'];
			if($o['redirect']) {
				$m = $w['redirect'] ? '&redirect_to='.$r : '';
			}
			$m .= $w['nonce'] ? '&_wpnonce='.wp_create_nonce($w['nonce']) : '';
			$n .= $w['dir'].$m.'" title="'.$x.'">'.$x;
			$n .= '</a></li>';
		}
	}
	$tern_wp_got_login = true;
	return $n;
}
function tern_wp_get_login_nav_menu($n) {
	global $tern_wp_get_login_array,$tern_wp_got_login;
	if($tern_wp_got_login) { return $n; }
	$o = get_option('tern_wp_get_login');
	$r = $_SERVER['REQUEST_URI'];
	$s = '';
	foreach($tern_wp_get_login_array as $k => $v) {
		if($o[$k]['on']) {
			unset($m);
			$s .= '<li class="menu_item"><a href="';
			$w = is_user_logged_in() ? $v['ant'] : $v;
			$x = is_user_logged_in() ? $o[$k]['ant'] : $o[$k]['name'];
			if($o['redirect']) {
				$m = $w['redirect'] ? '&redirect_to='.$r : '';
			}
			$m .= $w['nonce'] ? '&_wpnonce='.wp_create_nonce($w['nonce']) : '';
			$s .= $w['dir'].$m.'" title="'.$x.'">'.$x;
			$s .= '</a></li>';
		}
	}
	$n = str_replace('</ul>',$s.'</ul>',$n);
	$tern_wp_got_login = true;
	return $n;
}
	
/****************************************Terminate Script******************************************/
?>
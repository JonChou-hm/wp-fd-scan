<?php
/*
Plugin Name: chat.io
Description: Add chat.io live chat plugin to your WordPress website to increase online sales and customer satisfaction.
Author: chat.io
Author URI: https://www.chat.io/help/integrations/wordpress?utm_source=wordpress.org&utm_medium=integration&utm_campaign=wordpress_plugin
Version: 1.2.1
Text Domain: chatio
Domain Path: /languages
*/

if (is_admin())
{
	require_once(dirname(__FILE__).'/plugin_files/ChatIoAdmin.class.php');
	ChatIoAdmin::get_instance();
}
else
{
	require_once(dirname(__FILE__).'/plugin_files/ChatIo.class.php');
	ChatIo::get_instance();
}


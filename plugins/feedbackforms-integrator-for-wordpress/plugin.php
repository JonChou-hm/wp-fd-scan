<?php
/*
Plugin Name: FeedbackForms Integrator
Plugin URI: http://www.feedbackforms.com/WordPressPlugin.aspx
Description: This plugin allows for insertion of the FeedbackForms CSS and JavaScript into your WordPress website. <br><br>You will also need a <a href="https://www.feedbackforms.com/?how=wordpress" title="FeedbackForms Account Signup" target="_blank">FeedbackForms</a> account to integrate with this plugin. Please also view the <a href="http://www.feedbackforms.com/WordPressPlugin.aspx" title="link to documentation" target="_blank">documentation</a> on our document support page.</p>
Version: 1.0
Author: David Bierbaum
Author URI: http://www.feedbackforms.com
Disclaimer: Use at your own risk. No warranty expressed or implied is provided.
*/

/*	Copyright 2008-2010  Auctiva Corporation  (email : support-auto@feedbackforms.com)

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
    Foundation, Inc., 59 Temple Place, Suite 330, Boston, MA  02111-1307  USA
*/

$feedbackforms_options = get_option('feedbackforms');

add_action('admin_menu', 'feedbackforms_admin_menu');
function feedbackforms_admin_menu()
{
    add_options_page('FeedbackForms Integrator', 'FeedbackForms Integrator', 'manage_options', 'feedbackforms-integrator-for-wordpress/options.php');
}

add_action('wp_footer', 'feedbackforms_wp_footer');
function feedbackforms_wp_footer()
{
    global $feedbackforms_options;
    
    echo $feedbackforms_options['code'];
}
?>

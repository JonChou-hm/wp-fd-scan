<?php

/**
 * Protect direct access
 */
if ( ! defined( 'ABSPATH' ) ) exit;

require_once plugin_dir_path( __FILE__ ) . 'gs-plugins-common-pages.php';

new GS_Team_Common_Pages([
	
	'parent_slug' 	=> 'edit.php?post_type=gs_team',
	
	'lite_page_title' 	=> __('Lite Plugins by GS Plugins'),
	'pro_page_title' 	=> __('Premium Plugins by GS Plugins'),
	'help_page_title' 	=> __('Support & Documentation by GS Plugins'),

	'lite_page_slug' 	=> 'gs-team-plugins-lite',
	'pro_page_slug' 	=> 'gs-team-plugins-premium',
	'help_page_slug' 	=> 'gs-team-plugins-help',

	'utm_campaign' 	=> 'gs-team-members',

	'links' => [
		'docs_link' 	=> 'https://docs.gsplugins.com/gs-team-members/',
		'demo_link' 	=> 'https://team.gsplugins.com/',
		'rating_link' 	=> 'https://wordpress.org/support/plugin/gs-team-members/reviews/#new-post',
		// 'tutorial_link' => 'https://team.gsplugins.com/',
	]

]);
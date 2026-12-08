<?php
/**
 * Plugin Name:       myNaturevista Business Pages – Pricing Table, FAQ & Restaurant Menu
 * Plugin URI:        https://mynaturevista.com/integrations/wordpress
 * Description:       A pricing table, an FAQ accordion, a restaurant menu, a timeline and a blog feed, edited from one dashboard.
 * Version:           1.0.2
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            myNaturevista
 * Author URI:        https://mynaturevista.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mynaturevista-business-pages
 *
 * @package MyNaturevista
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// myNaturevista is published as several plugins, one per family of widgets,
// that share the same core: the first one loaded defines it (each class is
// guarded), and every one registers its own family below.
require_once __DIR__ . '/includes/class-mynaturevista-api.php';
require_once __DIR__ . '/includes/class-mynaturevista-plugin.php';
require_once __DIR__ . '/includes/class-mynaturevista-admin.php';

MyNaturevista_Plugin::register_listing(
	array(
		'slug'    => 'mynaturevista-business-pages',
		'file'    => __FILE__,
		'version' => '1.0.2',
		'first'   => 'faq',
		'widgets' => array(
			'pricing-table' => 'Pricing Table',
			'faq' => 'FAQ / Accordion',
			'restaurant-menu' => 'Restaurant Menu',
			'timeline' => 'Timeline',
			'blog' => 'Blog',
		),
	)
);

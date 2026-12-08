<?php
/**
 * "Move from another plugin": the heading, the intro and the plugins this one can copy from
 * (key => name, the other plugin's post type, the reader that turns one of its posts into ours,
 * and an optional last step after each copy).
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

return array(
	'title'   => __( 'Move from another classifieds plugin', 'premiumpress-classifieds' ),
	'intro'   => __( 'Ads from these plugins were found on this site. Copy them in with their categories, places, prices, contact details, map position and photos. The other plugin’s data is not changed, and each ad is copied only once, so you can run this again later.', 'premiumpress-classifieds' ),
	'sources' => array(
		'rtcl' => array(
			'name'      => 'Classified Listing',
			'post_type' => 'rtcl_listing',
			'reader'    => array( 'PPClassifieds_Switch_Classifieds', 'rtcl' ),
			'after'     => array( 'PPClassifieds_Switch_Classifieds', 'after' ),
		),
		'wpadverts' => array(
			'name'      => 'WPAdverts',
			'post_type' => 'advert',
			'reader'    => array( 'PPClassifieds_Switch_Classifieds', 'wpadverts' ),
			'after'     => array( 'PPClassifieds_Switch_Classifieds', 'after' ),
		),
		'awpcp' => array(
			'name'      => 'AWP Classifieds',
			'post_type' => 'awpcp_listing',
			'reader'    => array( 'PPClassifieds_Switch_Classifieds', 'awpcp' ),
			'after'     => array( 'PPClassifieds_Switch_Classifieds', 'after' ),
		),
	),
);

<?php
/**
 * This plugin's site types: labels, fields, filters and sorts.
 * Read by PPClassifieds_Profiles::all().
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

return array(
	'classifieds' => array(
		'label'       => __( 'Classified ads', 'premiumpress-classifieds' ),
		'description' => __( 'People post items to sell, rent out, swap or give away, with a price and a location.', 'premiumpress-classifieds' ),
		'singular'    => __( 'Ad', 'premiumpress-classifieds' ),
		'plural'      => __( 'Ads', 'premiumpress-classifieds' ),
		'menu'        => __( 'Classifieds', 'premiumpress-classifieds' ),
		'add_title'   => __( 'Add an ad', 'premiumpress-classifieds' ),
		'noun'        => __( 'classifieds site', 'premiumpress-classifieds' ),
		'a_singular'  => __( 'an ad', 'premiumpress-classifieds' ),
		'sample_note' => __( 'Examples with photos, prices, details and map positions, so you can see how your classifieds site looks before you have real ads.', 'premiumpress-classifieds' ),
		/* translators: %d: number of sample items */
		'sample_wizard' => _n_noop( 'See how everything looks with %d example ad, complete with photo, price, map position and details.', 'See how everything looks with %d example ads, complete with photos, prices, map positions and details.', 'premiumpress-classifieds' ),
		'theme_name'  => __( 'Classifieds theme', 'premiumpress-classifieds' ),
		'theme_url'   => 'https://www.premiumpress.com/wordpress-classifieds-theme/',
		'sections'    => array( 'contact', 'location' ),
		'schema'      => '',
		'reviews'     => false,
		'filters'     => array(
			array(
				'field' => 'ct_type',
				'type'  => 'select',
			),
			array(
				'field' => 'price',
				'type'  => 'range',
			),
			array(
				'field' => 'condition',
				'type'  => 'select',
			),
		),
		'upgrade_lead' => __( 'A more powerful, business-ready version of your classifieds with modern designs, paid ads, a Buy now checkout and advanced member tools.', 'premiumpress-classifieds' ),
		/* translators: %s: theme name */
		'upgrade_cta'  => __( 'Upgrade to the %s and start building a more powerful classifieds site today.', 'premiumpress-classifieds' ),
		// icon, title, description, in this plugin.
		'upgrade_rows' => array(
			array( 'list', __( 'Ads & favourites', 'premiumpress-classifieds' ), __( 'Post ads for sale, rent, swap or free, and let users favourite ads.', 'premiumpress-classifieds' ), true ),
			array( 'map', __( 'Search & maps', 'premiumpress-classifieds' ), __( 'Search by keyword, category, ad type, price, location and distance with maps.', 'premiumpress-classifieds' ), true ),
			array( 'monitor', __( 'Ready-made designs', 'premiumpress-classifieds' ), __( 'Launch faster with professional classifieds homepage designs.', 'premiumpress-classifieds' ), false ),
			array( 'layers', __( 'Paid ad packages', 'premiumpress-classifieds' ), __( 'Create ad packages and accept paid and featured ads.', 'premiumpress-classifieds' ), false ),
			array( 'card', __( 'Buy now & escrow', 'premiumpress-classifieds' ), __( 'Let buyers pay on your site, with escrow, offers and price negotiation.', 'premiumpress-classifieds' ), false ),
			array( 'search', __( 'Advanced search & alerts', 'premiumpress-classifieds' ), __( 'Add Country › City › Area locations, saved searches and email alerts.', 'premiumpress-classifieds' ), false ),
			array( 'chat', __( 'Member messaging', 'premiumpress-classifieds' ), __( 'Let members message each other from their account dashboard.', 'premiumpress-classifieds' ), false ),
			array( 'sparkle', __( 'AI site generator', 'premiumpress-classifieds' ), __( 'Get a head start with an AI-powered site setup for your classifieds.', 'premiumpress-classifieds' ), false ),
		),
		'sorts'       => array(
			'price_asc'  => array(
				'label' => __( 'Price: low to high', 'premiumpress-classifieds' ),
				'meta'  => 'price',
				'order' => 'ASC',
			),
			'price_desc' => array(
				'label' => __( 'Price: high to low', 'premiumpress-classifieds' ),
				'meta'  => 'price',
				'order' => 'DESC',
			),
		),
		'fields'      => array(
			// Stored exactly like the Classifieds theme: a term of ct_listing_type.
			'ct_type'         => array(
				'label'   => __( 'Ad type', 'premiumpress-classifieds' ),
				'type'    => 'select',
				'tax'     => PPClassifieds_Ads::TAX,
				'options' => PPClassifieds_Ads::type_labels(),
			),
			'price'           => array(
				'label' => __( 'Price', 'premiumpress-classifieds' ),
				'type'  => 'number',
				'money' => true,
				'card'  => true,
				'help'  => __( 'Leave empty for a free item or a swap.', 'premiumpress-classifieds' ),
			),
			PPClassifieds_Ads::PERIOD_META => array(
				'label'   => __( 'Rent is charged', 'premiumpress-classifieds' ),
				'type'    => 'select',
				'options' => PPClassifieds_Ads::period_labels(),
				'help'    => __( 'Only for items for rent.', 'premiumpress-classifieds' ),
			),
			'condition'       => array(
				'label'   => __( 'Condition', 'premiumpress-classifieds' ),
				'type'    => 'select',
				'options' => array( 'New', 'Like new', 'Good', 'Fair', 'For parts' ),
				'card'    => true,
			),
		),
	),
);

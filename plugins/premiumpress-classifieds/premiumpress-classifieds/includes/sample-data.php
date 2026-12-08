<?php
/**
 * This plugin's sample content, added by the setup wizard or Settings.
 * Read by PPClassifieds_Sample::items().
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

return array(
	array(
		'title'    => __( 'Mountain bike, 21 gears', 'premiumpress-classifieds' ),
		'image'    => 'bike',
		'content'  => __( 'Aluminium frame, front suspension and new tyres last spring. Ridden on weekends only and serviced every year. Medium frame, suits riders from about 5\'6" to 5\'11". Collection only.', 'premiumpress-classifieds' ),
		'category' => __( 'Bikes', 'premiumpress-classifieds' ),
		'terms'    => array( PPClassifieds_Ads::TAX => 'sale' ),
		'meta'     => array(
			'address'   => '12 Mare Street',
			'city'      => 'London',
			'postcode'  => 'E8 4RP',
			'lat'       => '51.54210',
			'lng'       => '-0.05600',
			'price'     => '180',
			'condition' => 'Good',
		),
	),
	array(
		'title'    => __( 'Oak dining table and four chairs', 'premiumpress-classifieds' ),
		'image'    => 'dining-table',
		'content'  => __( 'Solid oak table (150 x 90 cm) with four matching chairs. A few light marks on the top, otherwise in great shape. We are moving and it will not fit the new flat.', 'premiumpress-classifieds' ),
		'category' => __( 'Furniture', 'premiumpress-classifieds' ),
		'terms'    => array( PPClassifieds_Ads::TAX => 'sale' ),
		'meta'     => array(
			'address'   => '40 Upper Street',
			'city'      => 'London',
			'postcode'  => 'N1 0PN',
			'lat'       => '51.53650',
			'lng'       => '-0.10340',
			'price'     => '240',
			'condition' => 'Good',
		),
	),
	array(
		'title'    => __( 'Children\'s books, a box of 30', 'premiumpress-classifieds' ),
		'image'    => 'childrens-books',
		'content'  => __( 'Picture books and early readers for ages 3 to 7, all clean and complete. Free to anyone who can collect this week.', 'premiumpress-classifieds' ),
		'category' => __( 'Books', 'premiumpress-classifieds' ),
		'terms'    => array( PPClassifieds_Ads::TAX => 'free' ),
		'meta'     => array(
			'address'   => '5 Stoke Newington Church Street',
			'city'      => 'London',
			'postcode'  => 'N16 0NX',
			'lat'       => '51.56220',
			'lng'       => '-0.08080',
			'condition' => 'Good',
		),
	),
	array(
		'title'    => __( 'Camping tent for four, to rent', 'premiumpress-classifieds' ),
		'image'    => 'tent',
		'content'  => __( 'Easy pitch four-person tent with porch, footprint and pegs. Rent it for a weekend or a week; collection and return in Clapham.', 'premiumpress-classifieds' ),
		'category' => __( 'Outdoor', 'premiumpress-classifieds' ),
		'terms'    => array( PPClassifieds_Ads::TAX => 'rent' ),
		'meta'     => array(
			'address'   => '22 Clapham High Street',
			'city'      => 'London',
			'postcode'  => 'SW4 7UR',
			'lat'       => '51.46240',
			'lng'       => '-0.13830',
			'price'     => '25',
			'condition' => 'Like new',
			'ct_price_period' => 'week',
		),
	),
	array(
		'title'    => __( 'Swap: acoustic guitar for a keyboard', 'premiumpress-classifieds' ),
		'image'    => 'guitar',
		'content'  => __( 'Full-size acoustic guitar with gig bag and spare strings. Looking to swap for a 61-key keyboard in working order.', 'premiumpress-classifieds' ),
		'category' => __( 'Music', 'premiumpress-classifieds' ),
		'terms'    => array( PPClassifieds_Ads::TAX => 'swap' ),
		'meta'     => array(
			'address'   => '8 Camden High Street',
			'city'      => 'London',
			'postcode'  => 'NW1 0JH',
			'lat'       => '51.53530',
			'lng'       => '-0.13970',
			'condition' => 'Good',
		),
	),
	array(
		'title'    => __( 'Smartphone, 128 GB, unlocked', 'premiumpress-classifieds' ),
		'image'    => 'smartphone',
		'content'  => __( 'Unlocked and reset, with the original box and charger. Battery health 89%. Screen protector fitted since day one, no scratches.', 'premiumpress-classifieds' ),
		'category' => __( 'Electronics', 'premiumpress-classifieds' ),
		'terms'    => array( PPClassifieds_Ads::TAX => 'sale' ),
		'meta'     => array(
			'address'   => '60 Rye Lane',
			'city'      => 'London',
			'postcode'  => 'SE15 5BY',
			'lat'       => '51.47070',
			'lng'       => '-0.06840',
			'price'     => '210',
			'condition' => 'Like new',
		),
	),
);

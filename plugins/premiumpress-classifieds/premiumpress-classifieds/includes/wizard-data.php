<?php
/**
 * Setup wizard data: the theme's niches (label, one line, categories it adds)
 * and the niches the sample content suits. Pictures: assets/niches/<key>.webp.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

return array(
	'niches'      => array(
		'general' => array(
			'label' => __( 'General classifieds', 'premiumpress-classifieds' ),
			'text'  => __( 'Bikes, furniture, books and more.', 'premiumpress-classifieds' ),
			'cats'  => array( __( 'Bikes', 'premiumpress-classifieds' ), __( 'Furniture', 'premiumpress-classifieds' ), __( 'Books', 'premiumpress-classifieds' ), __( 'Outdoor', 'premiumpress-classifieds' ), __( 'Music', 'premiumpress-classifieds' ), __( 'Electronics', 'premiumpress-classifieds' ) ),
		),
		'ctbabykids' => array(
			'label' => __( 'Baby and kids', 'premiumpress-classifieds' ),
			'text'  => __( 'Baby gear, nursery furniture, pushchairs and more.', 'premiumpress-classifieds' ),
			'cats'  => array( __( 'Baby gear', 'premiumpress-classifieds' ), __( 'Nursery furniture', 'premiumpress-classifieds' ), __( 'Pushchairs', 'premiumpress-classifieds' ), __( 'Car seats', 'premiumpress-classifieds' ), __( 'Clothing bundles', 'premiumpress-classifieds' ), __( 'Toys & books', 'premiumpress-classifieds' ), __( 'Feeding', 'premiumpress-classifieds' ) ),
		),
		'ctboats' => array(
			'label' => __( 'Boats and marine', 'premiumpress-classifieds' ),
			'text'  => __( 'Motorboats, kayaks & canoes, personal watercraft and more.', 'premiumpress-classifieds' ),
			'cats'  => array( __( 'Motorboats', 'premiumpress-classifieds' ), __( 'Kayaks & canoes', 'premiumpress-classifieds' ), __( 'Personal watercraft', 'premiumpress-classifieds' ), __( 'Parts & fittings', 'premiumpress-classifieds' ), __( 'Safety gear', 'premiumpress-classifieds' ), __( 'Engines', 'premiumpress-classifieds' ), __( 'Paddleboards', 'premiumpress-classifieds' ), __( 'Sailing', 'premiumpress-classifieds' ), __( 'Trailers', 'premiumpress-classifieds' ), __( 'Tenders', 'premiumpress-classifieds' ) ),
		),
		'ctbusiness' => array(
			'label' => __( 'Business and office equipment', 'premiumpress-classifieds' ),
			'text'  => __( 'Office furniture, storage, desks and more.', 'premiumpress-classifieds' ),
			'cats'  => array( __( 'Office furniture', 'premiumpress-classifieds' ), __( 'Storage', 'premiumpress-classifieds' ), __( 'Desks', 'premiumpress-classifieds' ), __( 'Shop fittings', 'premiumpress-classifieds' ), __( 'IT equipment', 'premiumpress-classifieds' ) ),
		),
		'ctcollectibles' => array(
			'label' => __( 'Collectibles and antiques', 'premiumpress-classifieds' ),
			'text'  => __( 'Autographs, cameras, cards and more.', 'premiumpress-classifieds' ),
			'cats'  => array( __( 'Autographs', 'premiumpress-classifieds' ), __( 'Cameras', 'premiumpress-classifieds' ), __( 'Cards', 'premiumpress-classifieds' ), __( 'Currency', 'premiumpress-classifieds' ), __( 'Clocks', 'premiumpress-classifieds' ), __( 'Comics', 'premiumpress-classifieds' ), __( 'Retro gaming', 'premiumpress-classifieds' ), __( 'Militaria', 'premiumpress-classifieds' ), __( 'Curios', 'premiumpress-classifieds' ), __( 'Writing', 'premiumpress-classifieds' ) ),
		),
		'ctelectronics' => array(
			'label' => __( 'Electronics and gadgets', 'premiumpress-classifieds' ),
			'text'  => __( 'Computers, phones, peripherals and more.', 'premiumpress-classifieds' ),
			'cats'  => array( __( 'Computers', 'premiumpress-classifieds' ), __( 'Phones', 'premiumpress-classifieds' ), __( 'Peripherals', 'premiumpress-classifieds' ), __( 'Gaming', 'premiumpress-classifieds' ), __( 'Audio', 'premiumpress-classifieds' ), __( 'Drones', 'premiumpress-classifieds' ), __( 'Tablets', 'premiumpress-classifieds' ), __( 'Cameras', 'premiumpress-classifieds' ), __( 'Monitors', 'premiumpress-classifieds' ), __( 'Wearables', 'premiumpress-classifieds' ) ),
		),
		'ctfashion' => array(
			'label' => __( 'Fashion and clothing', 'premiumpress-classifieds' ),
			'text'  => __( 'Menswear, bags, accessories and more.', 'premiumpress-classifieds' ),
			'cats'  => array( __( 'Menswear', 'premiumpress-classifieds' ), __( 'Bags', 'premiumpress-classifieds' ), __( 'Accessories', 'premiumpress-classifieds' ), __( 'Womenswear', 'premiumpress-classifieds' ), __( 'Footwear', 'premiumpress-classifieds' ), __( 'Knitwear', 'premiumpress-classifieds' ), __( 'Outerwear', 'premiumpress-classifieds' ) ),
		),
		'ctfurniture' => array(
			'label' => __( 'Furniture and home goods', 'premiumpress-classifieds' ),
			'text'  => __( 'Seating, dining, lighting and more.', 'premiumpress-classifieds' ),
			'cats'  => array( __( 'Seating', 'premiumpress-classifieds' ), __( 'Dining', 'premiumpress-classifieds' ), __( 'Lighting', 'premiumpress-classifieds' ), __( 'Decor', 'premiumpress-classifieds' ), __( 'Bedroom', 'premiumpress-classifieds' ), __( 'Storage', 'premiumpress-classifieds' ), __( 'Living room', 'premiumpress-classifieds' ) ),
		),
		'ctjobs' => array(
			'label' => __( 'Jobs and gigs', 'premiumpress-classifieds' ),
			'text'  => __( 'Media & production, care, trades and more.', 'premiumpress-classifieds' ),
			'cats'  => array( __( 'Media & production', 'premiumpress-classifieds' ), __( 'Care', 'premiumpress-classifieds' ), __( 'Trades', 'premiumpress-classifieds' ), __( 'Creative', 'premiumpress-classifieds' ), __( 'Driving', 'premiumpress-classifieds' ), __( 'Cleaning', 'premiumpress-classifieds' ), __( 'Tech', 'premiumpress-classifieds' ), __( 'Hospitality', 'premiumpress-classifieds' ), __( 'Outdoors', 'premiumpress-classifieds' ), __( 'Retail', 'premiumpress-classifieds' ) ),
		),
		'ctmusic' => array(
			'label' => __( 'Musical instruments', 'premiumpress-classifieds' ),
			'text'  => __( 'Live sound, guitars, studio and more.', 'premiumpress-classifieds' ),
			'cats'  => array( __( 'Live sound', 'premiumpress-classifieds' ), __( 'Guitars', 'premiumpress-classifieds' ), __( 'Studio', 'premiumpress-classifieds' ), __( 'Amps', 'premiumpress-classifieds' ), __( 'Percussion', 'premiumpress-classifieds' ), __( 'Keys', 'premiumpress-classifieds' ), __( 'Brass', 'premiumpress-classifieds' ), __( 'Strings', 'premiumpress-classifieds' ), __( 'DJ', 'premiumpress-classifieds' ) ),
		),
		'ctpets' => array(
			'label' => __( 'Pets and animals', 'premiumpress-classifieds' ),
			'text'  => __( 'Horses, cats, small pets and more.', 'premiumpress-classifieds' ),
			'cats'  => array( __( 'Horses', 'premiumpress-classifieds' ), __( 'Cats', 'premiumpress-classifieds' ), __( 'Small pets', 'premiumpress-classifieds' ), __( 'Livestock', 'premiumpress-classifieds' ), __( 'Birds', 'premiumpress-classifieds' ), __( 'Poultry', 'premiumpress-classifieds' ), __( 'Dogs', 'premiumpress-classifieds' ) ),
		),
		'ctrooms' => array(
			'label' => __( 'Property and room rentals', 'premiumpress-classifieds' ),
			'text'  => __( 'Room to rent and studio flats.', 'premiumpress-classifieds' ),
			'cats'  => array( __( 'Room to rent', 'premiumpress-classifieds' ), __( 'Studio flats', 'premiumpress-classifieds' ) ),
		),
		'ctsports' => array(
			'label' => __( 'Sports and fitness equipment', 'premiumpress-classifieds' ),
			'text'  => __( 'Gym equipment, outdoors, cycling and more.', 'premiumpress-classifieds' ),
			'cats'  => array( __( 'Gym equipment', 'premiumpress-classifieds' ), __( 'Outdoors', 'premiumpress-classifieds' ), __( 'Cycling', 'premiumpress-classifieds' ), __( 'Watersports', 'premiumpress-classifieds' ), __( 'Cardio', 'premiumpress-classifieds' ), __( 'Camping', 'premiumpress-classifieds' ) ),
		),
		'cttools' => array(
			'label' => __( 'Tools and trade equipment', 'premiumpress-classifieds' ),
			'text'  => __( 'Measuring, workshop, power tools and more.', 'premiumpress-classifieds' ),
			'cats'  => array( __( 'Measuring', 'premiumpress-classifieds' ), __( 'Workshop', 'premiumpress-classifieds' ), __( 'Power tools', 'premiumpress-classifieds' ), __( 'Groundwork', 'premiumpress-classifieds' ), __( 'Storage', 'premiumpress-classifieds' ), __( 'Power', 'premiumpress-classifieds' ), __( 'Hand tools', 'premiumpress-classifieds' ), __( 'Outdoor', 'premiumpress-classifieds' ), __( 'Trade tools', 'premiumpress-classifieds' ) ),
		),
		'ctvehicle' => array(
			'label' => __( 'Vehicles', 'premiumpress-classifieds' ),
			'text'  => __( 'Cars, campervans, motorbikes and more.', 'premiumpress-classifieds' ),
			'cats'  => array( __( 'Cars', 'premiumpress-classifieds' ), __( 'Campervans', 'premiumpress-classifieds' ), __( 'Motorbikes', 'premiumpress-classifieds' ), __( 'Classic cars', 'premiumpress-classifieds' ), __( 'Vans & pickups', 'premiumpress-classifieds' ), __( 'Motorhomes', 'premiumpress-classifieds' ) ),
		),
	),
	'samples_fit' => array( 'general' ),
);

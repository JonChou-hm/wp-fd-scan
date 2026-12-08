<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if( ! function_exists( 'vb_icon_filter_font' ) ) {
function vb_icon_filter_font() {
	$fonts = array(
	 
		'all' 		=>__( 'All', 'visual-builder' ),
		'bootstrap' 		=>__( 'Bootstrap', 'visual-builder' ),
		'flaticon' 			=>__( 'Flaticon', 'visual-builder' ),	
		'fontawesome' 		=>__( 'FontAwesome', 'visual-builder' ),	
		'lucide'			=>__( 'Lucide', 'visual-builder' ),	
		'metrizeicon' 		=>__( 'Metrizeicon', 'visual-builder' )	,
		'phosphor' 			=>__( 'Phosphor', 'visual-builder' )	,
 		'remixicon' 		=>__( 'Remixicon', 'visual-builder' ),
 		'tabler' 			=>__( 'Tabler', 'visual-builder' ),  
		'typcn'				=>__( 'Typcn', 'visual-builder' ), 
		'vbicon'			=>__( 'Vbicon', 'visual-builder' ), 
    );
	return $fonts;
}
}

if ( !function_exists ( "vb_icon_category" )){
function vb_icon_filter_category() { 
	$icon_categories = array(
		'all' => __( 'All', 'visual-builder' ),
		'interface-ui' => __( 'Interface & UI', 'visual-builder' ),
		'arrows-directions' => __( 'Arrows & Directions', 'visual-builder' ),
		'actions' => __( 'Actions', 'visual-builder' ),
		'navigation' => __( 'Navigation', 'visual-builder' ),
		'status-notifications' => __( 'Status & Notifications', 'visual-builder' ),
		'users-accounts' => __( 'Users & Accounts', 'visual-builder' ),
		'communication' => __( 'Communication', 'visual-builder' ),
		'security-privacy' => __( 'Security & Privacy', 'visual-builder' ),
		'shopping-e-commerce' => __( 'Shopping & E-commerce', 'visual-builder' ),
		'payment-finance' => __( 'Payment & Finance', 'visual-builder' ),
		'fashion-clothing' => __( 'Fashion & Clothing', 'visual-builder' ),
		'beauty-cosmetics' => __( 'Beauty & Cosmetics', 'visual-builder' ),
		'mobile-electronics' => __( 'Mobile & Electronics', 'visual-builder' ),
		'computers-gaming' => __( 'Computers & Gaming', 'visual-builder' ),
		'home-furniture' => __( 'Home & Furniture', 'visual-builder' ),
		'appliances' => __( 'Appliances', 'visual-builder' ),
		'automotive' => __( 'Automotive', 'visual-builder' ),
		'food-grocery' => __( 'Food & Grocery', 'visual-builder' ),
		'sports-outdoors' => __( 'Sports & Outdoors', 'visual-builder' ),
		'health-medical' => __( 'Health & Medical', 'visual-builder' ),
		'travel-transport' => __( 'Travel & Transport', 'visual-builder' ),
		'files-documents' => __( 'Files & Documents', 'visual-builder' ),
		'media-photography' => __( 'Media & Photography', 'visual-builder' ),
		'audio-video' => __( 'Audio & Video', 'visual-builder' ),
		'devices-hardware' => __( 'Devices & Hardware', 'visual-builder' ),
		'technology-development' => __( 'Technology & Development', 'visual-builder' ),
		'business-office' => __( 'Business & Office', 'visual-builder' ),
		'charts-data' => __( 'Charts & Data', 'visual-builder' ),
		'time-calendar' => __( 'Time & Calendar', 'visual-builder' ),
		'maps-locations' => __( 'Maps & Locations', 'visual-builder' ),
		'nature-animals' => __( 'Nature & Animals', 'visual-builder' ),
		'weather' => __( 'Weather', 'visual-builder' ),
		'education-science' => __( 'Education & Science', 'visual-builder' ),
		'shapes-symbols' => __( 'Shapes & Symbols', 'visual-builder' ),
	);
	return $icon_categories;
}
}
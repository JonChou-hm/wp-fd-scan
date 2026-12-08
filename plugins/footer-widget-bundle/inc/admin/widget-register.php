<?php
/**
 * @package Footer Widget Bundle
 * USE: Register Footer Widget
 * DESCRIPTION: Register Widget with About Company Information, Recent Post, Latest Post, Opening Hour and Contact Address.
*/
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function fwb_footer_widget_sidebar(){
	register_widget( 'FWB_Company_Profile' );	
	register_widget( 'FWB_Recent_Post' );
	register_widget( 'FWB_Latest_Post' );	
	register_widget( 'FWB_Opening_Hour' );	
	register_widget( 'FWB_Contact_Address' );	
}
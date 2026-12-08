<?php

	

/*
Plugin Name: EZ Current Date
Plugin URI: https://www.benjamindelacruz.com/how-to-use-ez-current-day/
Description: This plugin will show you current month and year also you have the option select only the month or only the year; example [date] => "December 2019" | options [date month ="n"] will show just the current year | [date year="n"] will show you the current month.
Version:1.0
Author:Benjamin De La Cruz
Author URI:https://www.benjamindelacruz.com
License:GPL
*/
defined('ABSPATH') or die("Bye bye");



//****************************************************


    // Lo que quiero que haga el plugin cuando un usuario lo activa
    // 
    // 
    // 
    // 
    // 
    // 

if ( ! function_exists( 'EZCD_showdate' ) ) {
	
	function EZCD_showdate( $atts ){
	
	$args = shortcode_atts(array(
	'month' => 'y',
	'year'=>'y',	
	), $atts);
	
	$m = $args["month"];
	$y = $args["year"];
	
    $month = $m;// puede ser Y o N
	$year = $y;// puede ser Y o N
	
	
 if ($month=="y" && $year=="y"){
	 return date('F Y', time());
 }
	elseif($month=="y" && $year=="n"){
	return date('F', time());
	}elseif($month=="n" && $year=="y"){
	return date('Y', time());
	}
	elseif($month=="n" && $year=="n"){
	return null;
	}
	else{
	
	return date('F Y', time());
}
 
}
	
	
	
}
else{
	
	return null;
}




 
add_shortcode( 'date', 'EZCD_showdate');


//**************************************************
register_activation_hook( __FILE__, 'EZCD_showdate' );
 
register_deactivation_hook( __FILE__, 'EZCD_showdate' );




?>
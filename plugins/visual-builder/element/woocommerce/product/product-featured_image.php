<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
 if(!empty($featured_image)){
 		$option['featured_image']=
		[
			"type"					=> "total_control",
			"options"				=> 'featured_image',
		];
 	}

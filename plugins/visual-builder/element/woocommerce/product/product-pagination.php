<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
if(!empty($pagination)){
 		$option['pagination']=
		[
			"type"					=> "total_control",
			"options"				=> 'pagination',
		];
	}

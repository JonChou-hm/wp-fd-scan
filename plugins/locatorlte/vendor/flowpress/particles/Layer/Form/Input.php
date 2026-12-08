<?php 

namespace Particles\Layer\Form;

if( !class_exists('Particles\Layer\Form\Input') ):
class Input{

	static function isJSON( $string ){
		json_decode($string);
		return (json_last_error() == JSON_ERROR_NONE);
	}

	static function decodeJSON( $string ){
		return json_decode( $string );
	}

}
endif;

 ?>
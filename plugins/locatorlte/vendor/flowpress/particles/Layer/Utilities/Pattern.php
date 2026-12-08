<?php
namespace Particles\Layer\Utilities;

if( !class_exists('Particles\Layer\Utilities\Pattern') ):
class Pattern{


	/**
	* Pattern for extracting Plugin's Directory
	* 
	* @var $pluginDirectory
	*/
	static $pluginDirectory = '/plugins\/(.*)\/app/';

	/**
	* Pattern for extracting Content's Directory
	* 
	* @var $contentDirectory
	*/
	static $contentDirectory = '/pillows\/(.+)\/plugins/';


	static function contentDirectoryPattern( $siteFolder ){
	    var_dump( site_url() );
		return '/' . $siteFolder . '\/(.+)\/plugins/';
	}


}
endif;


<?php

namespace Particles\Layer\Cpt;

require_once( $pluginUrl . $vendorPath . '/Layer/CPT/Cpt.php' );
require_once( $pluginUrl . $vendorPath . '/Layer/Metabox/Metabox.php' );
require_once( $pluginUrl . $vendorPath . '/Layer/Utilities/Pattern.php' );
require_once( $pluginUrl . $vendorPath . '/Layer/Utilities/Utility.php' );


use Particles\Layer\Cpt\Cpt;
use Particles\Layer\Metabox\Metabox;
use Particles\Layer\Utilities\Pattern;
use Particles\Layer\Utilities\Utility;


if( !class_exists('Particles\Layer\Cpt\CptFactory') ):
class CptFactory extends Cpt {

	/**
	* Reference to the CPT in process
	* 
	* @var $cpt
	*/
	protected $cpt;

	/**
	* Directory of Plugin
	* 
	* @var $pluginDirectory
	*/
	protected $pluginDirectory = null;

	/**
	* Directory of content
	* 
	* @var $contentFolder
	*/
	protected $contentFolder = null;

	static function create( $typeName='', $plural='', $singular='', $file='' ){


		if( !empty( $typeName ) ):
			$cpt = new Cpt(  $typeName, $plural, $singular );
	        $cpt->generateLabels()
	        		->setQueryVar( $plural )
	        		->setSlugs( $plural . '/')
	        		->isPublic()
	        		->setIcon()
			        ->addSupport( array() )
			        ->register();
		endif;        

		$factory = new CptFactory;
		$factory->cpt =  $cpt;    
		$factory->directory = $matches[1] ;   
		        
		return $factory;        
	}


	function addTaxonomy( $name='', $plural='', $singular='' ){

		$post = new Cpt( $name, $plural, $singular );
        $post->generateLabels()
        		->setQueryVar( $plural )
        		->setSlugs( $plural . '/' )
        		->isPublic()
		        ->registerAsTaxonomy( $this->cpt->getName() );

		return $this;        
	}

	function addMetabox( $title='', $priority='', $context='', $fields=[], $view='' ){
		$box =  new Metabox(  );
	}


}
endif;



<?php

namespace Particles\Layer;

require_once( $pluginUrl . $vendorPath . '/Base/basetaxonomy.php' );
require_once( $pluginUrl . $vendorPath . '/Base/basecpt.php' );

use Particles\Base\BaseTaxonomy;
use Particles\Base\BaseCPT;

if( !class_exists('Particles\Layer\EasyTaxonomy') ):
class EasyTaxonomy extends BaseTaxonomy{
	protected $parents=[];
	private $parent_types=[];
	private $prefix = prefix;

	function __construct(){
		$partials = explode( '\\', get_called_class() );
		$this->name = strtolower( $partials[(sizeof( $partials )-1)] ) ;
		$parents = $this->getParents();



		if( !$this->isNullorEmpty( $parents ) ){
			$parents = (gettype( $parents ) == "string") ? array($parents) : $parents;
		} else{
			throw new Exception('Parents are not defined in ' . $this->name . ' Taxonomy');
		}
		$this->prepareParents( $parents );
		$this->plural = ( isset( $this->plural ) && $this->plural != '' ) ? strtolower( $this->plural ) :  $this->name . 's';
		$this->singular = ( isset( $this->singular ) && $this->singular != '' ) ? strtolower( $this->singular ) :  $this->name; ;
		$this->generate();
	}

	function isNullorEmpty( $var ){
		if( is_null( $var ) )
			return true;
		if(  empty( $var ) )
			return true;
		return false;
	}

	function prepareParents($parents){
		foreach ($parents as $value ) {
			$this->parent_types[] = $value;
		}
	}

	function generate(){

		$post = new BaseCPT( strtolower( $this->name ), $this->plural, $this->singular );
        $post->generateLabels()
        		->setQueryVar( $this->plural )
        		->setSlugs( $this->plural . '/')
        		->isPublic()
		        ->registerAsTaxonomy( $this->parent_types );
	}
}
endif;





<?php
namespace Particles\Base;

if( !class_exists('Particles\Base\BaseTaxonomy') ):
class BaseTaxonomy{
	protected $parents=array();
	function getParents(){
		return $this->parents;
	}
}
endif;
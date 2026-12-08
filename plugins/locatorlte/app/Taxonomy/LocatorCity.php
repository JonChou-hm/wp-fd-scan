<?php

namespace App\Taxonomy;

require_once( $pluginUrl . $vendorPath . '/Layer/easytaxonomy.php' );

use Particles\Layer\EasyTaxonomy;


class LocatorCity extends EasyTaxonomy{
	protected $parents = 'branch';
	protected $plural = 'Cities';
}



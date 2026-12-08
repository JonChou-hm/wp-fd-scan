<?php 

namespace App\MetaBoxes;

require_once( $pluginUrl . $vendorPath . '/Layer/Metabox/metabox.php' );

use Particles\Layer\Metabox\Metabox;

class LocatorMeta extends Metabox{
	protected $view = 'Metaboxes/locator';

	protected $fields = array( 	'long', 'lat', 'addFields', 
								'pointer', 'code', 'short_address', 
								'short_desc', 'custom_pointer', 'contact' );

	protected $title = 'Locator Fields';
	protected $post_type = 'branch';

	function __construct(){
		parent::__construct( array(), __FILE__ );
	}
}


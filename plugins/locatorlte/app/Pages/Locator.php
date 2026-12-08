<?php 

namespace App\Pages;

require_once( $pluginUrl . $vendorPath . '/Layer/easypage.php' );

use Particles\Layer\EasyPage;


class Locator extends EasyPage{
	protected $view = 'pages/locator';

	public function handler(){
		$file = __FILE__;
		$this->renderView( compact( 'file' ) );
	}
}



<?php
namespace Particles\Layer;

require_once( $pluginUrl . $vendorPath . '/Base/basepage.php' );

use Particles\Base\BasePage;

if( !class_exists('Particles\Layer\EasyPage') ):
class EasyPage extends BasePage{
	private $name;
	private $position=25;

	function __construct(){
		$this->name = explode( '\\',  strtolower( get_called_class() ) );
		$this->name = $this->name[ sizeof( $this->name ) - 1 ];
		add_action('admin_menu',  array( $this, 'setup' ) );

		if( isset( $this->childs ) ){
			add_action('admin_menu',  array( $this, 'subpages' ) );
		}
	}

	function setup(){
		add_menu_page( $this->name, $this->name, 'manage_options', prefix . $this->name,  array( $this, 'view' ), '', $this->position );
	}
}
endif;
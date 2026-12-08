<?php
namespace Particles\Base;

require_once( $pluginUrl . $vendorPath . '/Layer/Utilities/Utility.php' );

use Particles\Layer\Utilities\Utility;

if( !class_exists('Particles\Base\BasePage') ):
class BasePage{

	protected $ext = 'php';
	
	protected $subPages=[];

	function view(){

		if( isset( $this->view ) ){

			$viewPath = ABSPATH . ( Utility::contentDirectory( $file ) ) . '/themes/'. (  Utility::pluginDirectory( $file )  ) .'/app/views/' . $this->view . '.' . $this->ext;
		
			ob_start();			
			include( $viewPath );
			$view = ob_get_contents();
			ob_get_clean();

		} else{
			$view = '<h1>Page Setup Successfully</h1>';
		}

		$this->handler();
	}

	function renderView( $args=array() ){


		extract($args);



		if( isset( $this->view ) ){

			$viewPath = ABSPATH . ( Utility::contentDirectory( $file ) ) . '/plugins/'. ( Utility::pluginDirectory( $file ) ) .'/app/views/' . $this->view . '.' . $this->ext;
		
			ob_start();			
			include( $viewPath );
			$view = ob_get_contents();
			ob_get_clean();


		} else{
			$view = '<h1>Page Setup Successfully</h1>';
		}

		echo $view;
	}

	function handler(){
		echo '<h1>Page Setup Successfully</h1>';
	}

	function getNamespace( $className=array() ){
		array_pop($className);
		$className = array_map('ucfirst', $className);
		return implode('\\', $className) . '\\';
	}

	function subpages(){
		$parent = explode('\\', strtolower( get_called_class() ) );
		$namespace = $this->getNamespace( $parent );
		$parent = $parent[sizeof( $parent ) - 1] ;
		$childs = $this->childs;
		$childs = ( gettype($childs)  == 'string' ) ? array( $childs ) : $childs;
		foreach($childs as $child){
			$name = $child;
			$class = $namespace . $child;
			$child = new $class;
			add_submenu_page( prefix . $parent , $name , $name , 'manage_options', prefix . $name,  array( $child , 'view' ), '', 25 );
		}
		
	}
}
endif;
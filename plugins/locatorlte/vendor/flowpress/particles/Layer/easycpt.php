<?php 
namespace Particles\Layer;

require_once( $pluginUrl . $vendorPath . '/Layer/easydb.php' );
require_once( $pluginUrl . $vendorPath . '/Base/basecpt.php' );

use Particles\Layer\EasyDB;
use Particles\Base\BaseCPT;

if( !class_exists('Particles\Layer\EasyCPT') ):
	
	class EasyCPT extends EasyDB{
		private $typeName='';
		private $prefix = prefix;
		private $singular = '';
		private $support = array();
		protected $icon = 'marker.png';

		function __construct(){
			$partials = explode( '\\', get_called_class() );
			$this->typeName = $partials[(sizeof( $partials )-1)];
			$this->plural = ( isset($this->plural) && !is_null($this->plural) && $this->plural!='' ) ? $this->plural : $this->typeName . 's';
			$this->singular = $this->typeName;
			$this->generate();
		}

		function generate(){
			$post = new BaseCPT( $this->typeName, $this->plural, $this->singular );
	        $post->generateLabels()
	        		->setQueryVar( $this->plural )
	        		->setSlugs( $this->plural . '/')
	        		->isPublic()
	        		->setIcon('images', $this->icon)
			        ->addSupport( $this->support )
			        ->register();
		}

		function All(){
			$type = strtolower( $this->prefix . $this->typeName );
			global $wpdb;
			return $wpdb->get_results( $wpdb->prepare("SELECT * FROM " . $wpdb->prefix . "posts as psts WHERE psts.post_type=%s" , $type ) );
		}

		function create(){
			echo $this->typeName . ' created';
			die();
			// $post_id = wp_insert_post(array (
		 //            'post_type' => $type,
		 //            'post_title' => $your_title,
		 //            'post_content' => $your_content,
		 //            'post_status' => 'publish',
		 //            'comment_status' => 'closed',   // if you prefer
		 //            'ping_status' => 'closed',      // if you prefer
		 //        ));
			// return  $post_id;
		}

	}

endif;







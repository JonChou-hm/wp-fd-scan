<?php 

namespace Particles\Layer\Cpt;

require_once( $pluginUrl . $vendorPath . '/Layer/CPT/CptInterface.php' );

use Particles\Layer\CPT\CPTInterface;

if( !class_exists('Particles\Layer\Cpt\Cpt') ):
class Cpt{
	
	private $args = array();
	private $name;
	private $plural;
	private $singular;
	private $support = array();
	protected $icon = 'marker.png';

	function getName(){
		return $this->name;
	}

	public function __construct($name='', $plural='', $singular=''){
		$this->name = $name;
		$this->plural = $plural;
		$this->singular = $singular;
		return $this;
	}

	function generateLabels() {
		$this->args['labels'] =
	        (!$args) ? array(
	                'name' 					=> 	__( $this->plural ),
	                'singular_name' 		=> 	__( $this->singular ),
	                'add_new_item' 			=> 	__( 'Add New ' . $this->singular ),
	                'edit_item' 			=> 	__( 'Edit ' . $this->singular ),
	                'new_item' 				=> 	__( 'New ' . $this->singular ),
	                'view_item' 			=> 	__( 'View ' . $this->singular ),
	                'view_items' 			=> 	__( 'View ' . $this->plural ),
	                'search_items' 			=> 	__( 'Search ' .$this->plural ),
	                'popular_items' 		=> 	__( 'Popular ' .$this->plural ),
	                'not_found' 			=> 	__( 'No ' . $this->plural . ' Found' ),
	                'all_items' 			=> 	__( 'All ' . $this->plural ),
	                'not_found_in_trash'	=> 	__( 'No ' . $this->plural . ' Found In Trash' ),
	            )
	        : $args;

        return $this;
	}


	public function registerAllTaxonomies($taxonomies, $parent){
        foreach ($taxonomies as $name => $args){
            register_taxonomy( $name, $parent , $args );
        }
    }

	public function registerAsTaxonomy($parent){

        $taxonomies = array();
        $this->name = $this->name;

		$labels = array(
			'name'              => _x( $this->name, 'taxonomy general name', 'textdomain' ),
			'singular_name'     => _x( $this->singular , 'taxonomy singular name', 'textdomain' ),
			'search_items'      => __( 'Search ' . $this->singular, 'textdomain' ),
			'all_items'         => __( 'All ' . $this->plural, 'textdomain' ),
			'parent_item'       => __( 'Parent ' . $this->singular , 'textdomain' ),
			'parent_item_colon' => __( 'Parent : . $this->singular ', 'textdomain' ),
			'edit_item'         => __( 'Edit ' . $this->singular , 'textdomain' ),
			'update_item'       => __( 'Update ' . $this->singular , 'textdomain' ),
			'add_new_item'      => __( 'Add New ' . $this->singular , 'textdomain' ),
			'new_item_name'     => __( 'New ' . $this->singular . ' Name', 'textdomain' ),
			'menu_name'         => __( $this->singular , 'textdomain' ),
		);

		$args = array(
			'hierarchical'      => true,
			'labels'            => $labels,
			'show_ui'           => true,
			'show_admin_column' => true,
			'query_var'         => true,
			'rewrite'           => array( 'slug' => $this->singular ),
		);

		$taxonomies[$this->name] = $args;

		// register_taxonomy( $this->singular , array( 'eawp_download' ), $args );

        $this->registerAllTaxonomies($taxonomies, $parent);
    }

	function setQueryVar( $var ) {
		$this->args['query_var'] = $var;
		return $this;
	}

	function setSlugs( $slug ) {
		$this->args['rewrite'] = true;
		return $this;
	}

	function isPublic() {
		$this->args['public'] = true;
		return $this;
	}

	function setIcon( $folder = 'images', $url='' ) {
		if( !empty( $url ) ):
			$this->args['menu_icon'] = admin_url() . "/$folder/" . $url;
		else:
			$this->args['menu_icon'] = admin_url() . "/$folder/" . $this->icon;
		endif;

        return $this;
	}

	function addSupport( $support ) {
		$this->args['supports'] = $support;
		return $this;
	}

	function register() {
		register_post_type($this->name, $this->args);
		return $this;
	}









}
endif;




 ?>
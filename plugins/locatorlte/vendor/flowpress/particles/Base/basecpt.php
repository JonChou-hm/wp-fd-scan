<?php

/**
 * Created by PhpStorm.
 * User: TALHA
 * Date: 8/26/2017
 * Time: 10:32 AM
 */

namespace Particles\Base;
if( !class_exists('Particles\Base\BaseCPT') ):
class BaseCPT{

	private $args = array();
	private $name;
	private $plural;
	private $singular;

	public function __construct($name, $plural, $singular){
		$this->name = $name;
		$this->plural = $plural;
		$this->singular = $singular;
		return $this;
	}

	public function generateLabels($args=false){
		$this->args['labels'] =
            (!$args) ? array(
	                'name' => $this->plural,
	                'singular_name' => $this->singular,
	                'add_new_item' => 'Add New ' . $this->singular,
	                'edit_item' => 'Edit ' . $this->singular,
	                'new_item' => 'New ' . $this->singular,
	                'view_item' => 'View ' . $this->singular,
                    'view_items' => 'View ' . $this->plural,
	                'search_items' => 'Search ' .$this->plural,
                    'popular_items' => 'Popular ' .$this->plural,
	                'not_found' => 'No ' . $this->plural . ' Found',
                    'all_items' => 'All ' . $this->plural,
	                'not_found_in_trash' => 'No ' . $this->plural . ' Found In Trash',
	            )
            : $args;

            return $this;
	}

	public function is_submenu($page){
    	$this->args['show_ui'] = true;
    	$this->args['show_in_menu'] = $page;
    	return $this;
    }

    public function registerAllTaxonomies($taxonomies, $parent){
        foreach ($taxonomies as $name => $args){
            register_taxonomy( $name, $parent , $args );
        }
    }


    public function registerAsTaxonomy($parent){

        $taxonomies = array();

		$taxonomies[$this->name]['labels']['name']                       = _x( $this->plural , $this->singular, 'textdomain' );
		$taxonomies[$this->name]['labels']['singular_name']              = _x( ''. $this->singular .'', $this->singular , 'textdomain' );
		$taxonomies[$this->name]['labels']['search_items']               = __( 'Search '. $this->plural .'', 'textdomain' );
		$taxonomies[$this->name]['labels']['popular_items']              = __( 'Popular '. $this->plural .'', 'textdomain' );
		$taxonomies[$this->name]['labels']['all_items']                  = __( 'All Writers', 'textdomain' );
		$taxonomies[$this->name]['labels']['parent_item']                = null;
		$taxonomies[$this->name]['labels']['parent_item_colon']          = null;
		$taxonomies[$this->name]['labels']['edit_item']                  = __( 'Edit '. $this->singular .'', 'textdomain' );
		$taxonomies[$this->name]['labels']['update_item']                = __( 'Update '. $this->singular .'', 'textdomain' );
		$taxonomies[$this->name]['labels']['add_new_item']               = __( 'Add New '. $this->singular .'', 'textdomain' );
		$taxonomies[$this->name]['labels']['new_item_name']              = __( 'New '. $this->singular .' Name', 'textdomain' );
		$taxonomies[$this->name]['labels']['separate_items_with_commas'] = __( 'Separate '. $this->plural .' with commas', 'textdomain' );
		$taxonomies[$this->name]['labels']['add_or_remove_items']        = __( 'Add or remove '. $this->plural .'', 'textdomain' );
		$taxonomies[$this->name]['labels']['choose_from_most_used']      = __( 'Choose from the most used '. $this->plural .'', 'textdomain' );
		$taxonomies[$this->name]['labels']['not_found']                  = __( 'No '. $this->plural .' found.', 'textdomain' );
		$taxonomies[$this->name]['labels']['menu_name']                  = __( ''. $this->plural .'', 'textdomain' );

		$labels = array(
			'name'              => _x( $this->singular , 'taxonomy general name', 'textdomain' ),
			'singular_name'     => _x( $this->singular , 'taxonomy singular name', 'textdomain' ),
			'search_items'      => __( 'Search ' . $this->singular , 'textdomain' ),
			'all_items'         => __( 'All ' . $this->singular , 'textdomain' ),
			'parent_item'       => __( 'Parent ' . $this->singular , 'textdomain' ),
			'parent_item_colon' => __( 'Parent : . $this->singular ', 'textdomain' ),
			'edit_item'         => __( 'Edit ' . $this->singular , 'textdomain' ),
			'update_item'       => __( 'Update ' . $this->singular , 'textdomain' ),
			'add_new_item'      => __( 'Add New ' . $this->singular , 'textdomain' ),
			'new_item_name'     => __( 'New   . $this->singular Name', 'textdomain' ),
			'menu_name'         => __( '' . $this->singular , 'textdomain' ),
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

	public function isPublic(){
		$this->args['public'] = true;
		return $this;
	}

	public function setQueryVar($var){
		$this->args['query_var'] = $var;
		return $this;
	}

    public function setIcon( $folder = 'images' , $url ){
        $this->args['menu_icon'] = admin_url() . "/$folder/" . $url;
        return $this;
    }

	public function setSlugs($slug){
		$this->args['rewrite'] = true;
		return $this;
	}

	public function addSupport($support){
		$this->args['supports'] = $support;
		return $this;
	}

    public function addCapabilities($capabilities){
        $this->args['capabilities'] = $capabilities;
        return $this;
    }

	public function register(){
		register_post_type($this->name, $this->args);
		return $this;
	}



}
endif;






























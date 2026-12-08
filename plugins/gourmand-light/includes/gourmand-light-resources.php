<?php

	/**
	 *	Includes Classes and Functions
	 *
	 *  @creaded    october 11, 2017
	 *  @updated    october 11, 2017
	 *
	 *  @package 	Gourmand Light
	 *  @since      Gourmand Light 0.0.1
	 *  @version    0.0.1
	 */
 
	if( !class_exists( 'gourmand_light_resources' ) ){

		class gourmand_light_resources
		{
			static function custom_posts()
			{
		        /**
		         *  Get zeon custom posts configs
		         */

		        $posts = apply_filters( 'gourmand_resources_custom_posts', (array)gourmand_config::get( 'custom-posts' ) );

		        if( empty( $posts ) ){
		            return null;
		        }

		        foreach( $posts as $slug => & $post ){
		            if( isset( $post[ 'noregister' ] ) && $post[ 'noregister' ] ){
		                /* IF NOT REGISTER CUSTOM POST  */
		            }
		            else{

		                /* LABELS FOR ADMIN SIDE */
		                $labels = array(
		                    'name'          	=> $post[ 'plural-title' ],
		                    'singular_name' 	=> $post[ 'singular-title' ],
		                    'add_new'       	=> sprintf( __( 'Add new %s', 'gourmand-light' ), 	$post[ 'singular-title' ] ),
		                    'add_new_item'  	=> sprintf( __( 'Add new %s' , 'gourmand-light' ), 	$post[ 'singular-title' ] ),
		                    'edit_item'     	=> sprintf( __( 'Edit %s', 'gourmand-light' ), 		$post[ 'singular-title' ] ),
		                    'new_item'      	=> sprintf( __( 'New %s', 'gourmand-light' ), 		$post[ 'singular-title' ] ),
		                    'view_item'     	=> sprintf( __( 'View %s', 'gourmand-light' ), 		$post[ 'singular-title' ] ),
		                    'search_items'  	=>  __( 'Search ', 'gourmand-light' ),
		                    'not_found'     	=>  __( 'Nothing found' , 'gourmand-light' ),
		                    'not_found_in_trash' => __( 'Nothing found in Trash' , 'gourmand-light' )
		                );


		                if( isset( $post[ 'fields' ] ) && is_array( $post[ 'fields' ] ) && !empty( $post[ 'fields' ] ) ){
		                    $fields = $post[ 'fields' ];
		                }else{
		                    /* DEAFULT LIST WITH FIELDS */
		                    $fields = array( 'title' , 'editor' , 'excerpt' , 'comments' , 'thumbnail' );
		                }

		                $args = array(
		                    'public'        => true,
		                    'hierarchical'  => false,
		                    'menu_position' => 5,
		                    'supports'      => $fields,
		                    'labels'        => $labels
		                );

		                /* REGISTER CUSTOM POST */
		                register_post_type( $slug , $args );
		            }
		        }
		    }

		    static function custom_taxonomies()
		    {
		    	/**
		         *  Get zeon custom taxonomies configs
		         */

		    	$taxonomies = apply_filters( 'gourmand_resources_custom_taxonomies', (array)gourmand_config::get( 'custom-taxonomies' ) );

		        if( empty( $taxonomies ) || !is_array( $taxonomies ) ){
		            return null;
		        }

		        foreach( $taxonomies as $post_slug => $post_taxonomies ){
		            foreach( $post_taxonomies as $taxonomy_slug => $taxonomy ){

		                $labels = array(
		                    'name'              => $taxonomy[ 'plural-title' ],
		                    'singular_name'     => $taxonomy[ 'singular-title' ],
		                    'menu_name'         => $taxonomy[ 'plural-title' ],
		                    'search_items'      => sprintf( __( 'Search %s' , 'gourmand-light' ), 	$taxonomy[ 'plural-title' ] ),
		                    'all_items'         => sprintf( __( 'All %s' , 'gourmand-light' ), 		$taxonomy[ 'plural-title' ] ),
		                    'parent_item'       => sprintf( __( 'Parent %s' , 'gourmand-light' ), 	$taxonomy[ 'singular-title' ] ),
		                    'parent_item_colon' => sprintf( __( 'Parent %s' , 'gourmand-light' ), 	$taxonomy[ 'singular-title' ] ),
		                    'edit_item'         => sprintf( __( 'Edit %s' , 'gourmand-light' ), 	$taxonomy[ 'singular-title' ] ),
		                    'update_item'       => sprintf( __( 'Update %s' , 'gourmand-light' ), 	$taxonomy[ 'singular-title' ] ),
		                    'add_new_item'      => sprintf( __( 'Add New %s' , 'gourmand-light' ), 	$taxonomy[ 'singular-title' ] ),
		                    'new_item_name'     => sprintf( __( 'New %s name', 'gourmand-light' ), 	$taxonomy[ 'singular-title' ] )
		                );

		                $args = array(
		                	'labels'    => $labels,
	                    	'rewrite'	=> array( 'slug' => $taxonomy_slug )
	                    );

		                if( $taxonomy[ 'hierarchical' ] ){
		                    $args = array(
		                    	'labels'        => $labels,
		                        'hierarchical'  => true,
		                        'rewrite'		=> array(
		                            'slug'          => $taxonomy_slug,
		                            'hierarchical'  => true,
		                        )
		                    );
		                }

		                register_taxonomy( $taxonomy_slug, array( $post_slug ), $args );
		            }
		        }
		    }

		    static function custom_meta_boxes()
		    {
		    	/**
		         *  Get zeon custom meta boxes configs
		         */

		        $boxes = apply_filters( 'gourmand_resources_custom_meta_boxes', (array)gourmand_config::get( 'custom-meta-boxes' ) );

		        if( !empty( $boxes ) ){
		            foreach( $boxes as $post_slug => & $post_boxes ) {
		                foreach( $post_boxes as $box_slug => $box ) {
		                    add_meta_box( $box_slug
		                        , $box[ 'title' ]
		                        , $box[ 'callback' ]
		                        , $post_slug
		                        , $box[ 'context' ]
		                        , $box[ 'priority' ]
		                        , $box[ 'args' ]
		                    );

		                    if( isset( $box[ 'save' ] ) ) {
		                        add_action( 'save_post', $box[ 'save' ], 10, 1 );
		                    }
		                }
		            }
		        }
		    }
		}
	}
?>

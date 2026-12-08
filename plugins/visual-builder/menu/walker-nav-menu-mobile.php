<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}



 
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Walker Nav Menu
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////

if ( ! class_exists( 'vb_Walker_Nav_Menu_Mobile' ) ) {
class vb_Walker_Nav_Menu_Mobile extends Walker {

	protected $active_sections = [];

	public $tree_type = array( 'post_type', 'taxonomy', 'custom' );
	public $db_fields  = array( 'parent' => 'menu_item_parent', 'id' => 'db_id' );

	public function start_lvl( &$output, $depth = 0, $args = array() ) {
		$indent = str_repeat("\t", $depth);

 		if ( ! empty( $this->rendered_parents[ $depth ] ) ) {
			$class_box = 'vb-mobile-box';
			$class = 'vb-mobile-list vb-menu';
			$output .= "\n$indent<div class=\"" . esc_attr($class_box) . "\">\n";
			$output .= "\n$indent<ul class=\"" . esc_attr($class) . "\">\n";
		}
	}

	public function end_lvl( &$output, $depth = 0, $args = array() ) {
		if ( ! empty( $this->rendered_parents[ $depth ] ) ) {
			$indent = str_repeat("\t", $depth);
			$output .= "$indent</ul>\n";
			$output .= "$indent</div>\n";
		}
	}


	public function start_el( &$output, $item, $depth = 0, $args = array(), $id = 0 ) {
		
		
		$fallback= !empty($args->fallback_cb)?$args->fallback_cb:'';
		$type = !empty($item->type) ? $item->type : 'menu';

 	
		$menu_type = 'mobile';
 		ob_start();
		
 		if ( has_filter( 'vb_menu_start_' . $type ) ) {
			echo '';
			$this->rendered_parents[ $depth ] = false;		
		
		} elseif ( has_filter( 'vb_menu_start_menu' ) ) {
			$this->rendered_parents[ $depth ] = true;	
			$menu_start_menu= apply_filters( 'vb_menu_start_menu', $item, $depth, $args, $id, $menu_type );	
			if(!empty($menu_start_menu)){
			echo wp_kses($menu_start_menu ,vb_kses());
			}
		}

		$output .= apply_filters( 'walker_nav_menu_start_el', ob_get_clean(), $item, $depth, $args, $id );
	}

	public function end_el( &$output, $item, $depth = 0, $args = array() ) {
		$fallback= !empty($args->fallback_cb)?$args->fallback_cb:'';
		
		$type = !empty($item->type) ? $item->type : 'menu';


		$menu_type = 'mobile';
		ob_start();

 		if ( has_filter( 'vb_menu_end_' . $type ) ) {
			echo '';
		} elseif ( has_filter( 'vb_menu_end_menu' ) ) {
			$menu_end_menu =apply_filters( 'vb_menu_end_menu', $item, $depth, $args, $menu_type );
			
			if(!empty($menu_end_menu)){
			echo wp_kses($menu_end_menu ,vb_kses());
			}
 		}

		$output .= apply_filters( 'walker_nav_menu_end_el', ob_get_clean(), $item, $depth, $args );
	}
}


}

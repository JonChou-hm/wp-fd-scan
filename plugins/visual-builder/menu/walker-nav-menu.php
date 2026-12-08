<?php

 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Walker Nav Menu
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! class_exists( 'vb_Walker_Nav_Menu' ) ) {
class vb_Walker_Nav_Menu extends Walker {
	protected $active_sections = [];
        public $tree_type = array( 'post_type', 'taxonomy', 'custom' );
		public $db_fields = array( 'parent' => 'menu_item_parent', 'id' => 'db_id' );
		public function start_lvl( &$output, $depth = 0, $args = array() ) {
	
		$fallback = !empty($args->fallback_cb) ? $args->fallback_cb : '';
	
		if ( !empty($fallback['suggestion']) ) {
			return;
		}
	
		$indent = str_repeat("\t", $depth);
	
		$is_section = !empty($this->active_sections[$depth]);
	
		foreach ( $this->active_sections as $d => $val ) {
			if ( $depth > $d ) {
				$is_section = true;
				break;
			}
		}
	
		if ( $is_section ) {
	
			$class = 'vb-menu-section-list vb-menu';
			$output .= "\n$indent<ul class=\"" . esc_attr($class) . "\">\n";
	
		} else {
	
			$class_box = 'vb-drop-box';
			$class = 'vb-drop-list vb-menu';
	
			$output .= "\n$indent<div class=\"" . esc_attr($class_box) . "\">\n";
			$output .= "\n$indent<ul class=\"" . esc_attr($class) . "\">\n";
	
		}
	}
	
	public function end_lvl( &$output, $depth = 0, $args = array() ) {
	
		$fallback = !empty($args->fallback_cb) ? $args->fallback_cb : '';
	
		if ( !empty($fallback['suggestion']) ) {
			return;
		}
	
		$is_section = !empty($this->active_sections[$depth]);
	
		foreach ( $this->active_sections as $d => $val ) {
			if ( $depth > $d ) {
				$is_section = true;
				break;
			}
		}
	
		$indent = str_repeat("\t", $depth);
	
		if ( $is_section ) {
	
			$output .= "$indent</ul>\n";
	
		} else {
	
			$output .= "$indent</ul>\n";
			$output .= "$indent</div>\n";
	
		}
	}
	
	public function start_el( &$output, $item, $depth = 0, $args = array(), $id = 0 ) {
	
		$fallback = !empty($args->fallback_cb) ? $args->fallback_cb : '';
	
		if ( !empty($fallback['suggestion']) && $depth > 0 ) {
			return;
		}
	
		$type = !empty($item->type) ? $item->type : 'menu';
	
		if ( !empty($fallback['mobile']) ) {
	
			$this->active_sections[$depth] = false;
	
		} elseif ( $type === 'section' ) {
	
			$this->active_sections[$depth] = true;
	
		}
	
		foreach ( $this->active_sections as $d => $val ) {
			if ( $depth <= $d && $depth != $d ) {
				unset($this->active_sections[$d]);
			}
		}
	
		$menu_type = 'nav';
	
		if ( !empty($fallback['cat']) ) {
			$menu_type = 'cat';
		}
	
		if ( !empty($fallback['side']) ) {
			$menu_type = 'side';
		}
	
		if ( $depth > 0 || !empty($fallback['drop']) ) {
			$menu_type = 'drop';
		}
	
		foreach ( $this->active_sections as $d => $val ) {
			if ( $depth > $d ) {
				$menu_type = 'menu-section';
				break;
			}
		}
	
		ob_start();
	
		if ( has_filter('vb_menu_start_' . $type) ) {
	
			$menu_start_ = apply_filters('vb_menu_start_' . $type, $item, $depth, $args, $id, $menu_type);
	
			if ( !empty($menu_start_) ) {
				echo wp_kses($menu_start_, vb_kses());
			}
	
		} elseif ( has_filter('vb_menu_start_menu') ) {
	
			$menu_start_menu = apply_filters('vb_menu_start_menu', $item, $depth, $args, $id, $menu_type);
	
			if ( !empty($menu_start_menu) ) {
				echo wp_kses($menu_start_menu, vb_kses());
			}
	
		}
	
		$output .= apply_filters('walker_nav_menu_start_el', ob_get_clean(), $item, $depth, $args, $id);
	
	}
	
	public function end_el( &$output, $item, $depth = 0, $args = array() ) {
	
		$fallback = !empty($args->fallback_cb) ? $args->fallback_cb : '';
	
		if ( !empty($fallback['suggestion']) && $depth > 0 ) {
			return;
		}
	
		$type = !empty($item->type) ? $item->type : 'menu';
	
		$menu_type = 'nav';
	
		if ( !empty($fallback['cat-menu']) ) {
			$menu_type = 'cat';
		}
	
		if ( !empty($fallback['side']) ) {
			$menu_type = 'side';
		}
	
		if ( $depth > 0 ) {
			$menu_type = 'dropdown';
		}
	
		foreach ( $this->active_sections as $d => $val ) {
			if ( $depth > $d ) {
				$menu_type = 'menu-section';
				break;
			}
		}
	
		ob_start();
	
		if ( has_filter('vb_menu_end_' . $type) ) {
	
		} elseif ( has_filter('vb_menu_end_menu') ) {
	
		}
	
		$output .= apply_filters('walker_nav_menu_end_el', ob_get_clean(), $item, $depth, $args);
	
	}
		
		
} 
}
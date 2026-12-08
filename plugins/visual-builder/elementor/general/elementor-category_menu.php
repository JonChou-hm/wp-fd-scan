<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Elementor category_menu
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if ( ! class_exists( 'vb_elementor_category_menu' ) ) {
class vb_elementor_category_menu extends \Elementor\Widget_Base {

	public function get_name() {
		return 'vb_category_menu';
	}

	public function get_title() {
		return __( 'Category Menu', 'visual-builder' );
	}
 
	public function get_icon() {
		return 'vb_elementor_category_menu';
	}

	public function get_categories() {
		return [ 'visual-builder' ];
	}

	protected function register_controls() {
		/*****************************************************************************************************************************************************
 																	 Category Menu General
		*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
		$elementor=[];
		$elementor['general_start']= 
		[
			"label"					=>  __('General','visual-builder'),
			"type"					=> "section_start",
		];	
		
		$elementor['menu']= 
		[ 	
			"label"					=> __('Select Menu','visual-builder'),
			"type"					=> "select",
			"default"				=>  vb_header_default('menu'),
			"options"				=> vb_nav_menus_options(),
		];
	 
  	  
		$elementor['title_text']=
		[
			"label"					=> __('Title Text','visual-builder'),
  			"type"					=> "text",
			"input_width"			=> "100%",
			"placeholder"			=>  vb_translate_default('allcategories'),
		];
	  
		$elementor['html_tag']= 
		[
			"label"					=> __('HTML Tag','visual-builder'),
			"type"					=> "select",
			"preview"				=> true,
			"options"				=> vb_html_tag_options([],'elementor'),
			  
		];
		
		$elementor['number']= 
		[
			"label"					=> __('Count Number To Show','visual-builder'),
			"default"				=> '10',
			"placeholder"			=> '10',
			"type"					=> "number",
			  
		];
	
		$elementor['category_menu_more_text']= 
		[
			"label"					=> __('Custom "More Categories" Text','visual-builder'),
			"type"					=> "text",
			"input_width"			=> "100%",
			"placeholder"			=> vb_translate_default("more_categories"),
			  
		];
	
		$elementor['category_menu_more_close']= 
		[
			"label"					=> __('Custom "Close" Text"','visual-builder'),
			"type"					=> "text",
			"input_width"			=> "100%",
			"placeholder"			=> vb_translate_default("close"),
		];	
		
		
		$elementor['dropdown_position']= 
		[
			"label"					=> __('Dropdown Position','visual-builder'),
			"type"					=> "select",
 	
			"options"				=>  array(
									
											''		=> __('Horizontal','visual-builder'),
											'vertical'			=> __('Vertical','visual-builder'),
										),
		];
		$elementor['general_end']= 
		[
			"label"					=>  __('Box Style','visual-builder'),
			"type"					=> "section_end",
		];	 
		
		vb_element_builder( $this,$elementor);
		$elementor=[];
		
 		
		/*****************************************************************************************************************************************************
 																	Box Style
		*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
		
		$elementor['box_style_start']= 
		[
			"label"					=>  __('Box Style','visual-builder'),
			"tab"					=> \Elementor\Controls_Manager::TAB_LAYOUT,
			"type"					=> "section_start",
		];	

		$elementor["box_shadow"]=
		[
			"label"					=> __('Box Shadow','visual-builder'),
			"type"					=> "popover" ,
 			"options"				=>	vb_shadow_elementor("box_shadow","--vb-box"),
			"preview"				=> true,
		]; 

		$elementor["box_radius"]=
		[
			"label"					=> __('Border Radius','visual-builder'),
			"type"					=> "multi_options" ,
			"css"					=> "--vb-box-rd",
		];
		
		$elementor['box_style_end']= 
		[
			"label"					=>  __('Box Style','visual-builder'),
			"type"					=> "section_end",
		];	 
		vb_element_builder( $this,$elementor);
		$elementor=[];
		/*****************************************************************************************************************************************************
 																	Button Normal Style
		*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
		
		$title_style =  vb_button_normal_style_elementor(__('Title Style','visual-builder'),'title_','--vb-cat-menu-tl');
		 
		unset($title_style['title_style_heading']); 
		unset($title_style['title_space']); 
		unset($title_style['title_align']); 
		unset($title_style['title_between']); 	
		unset($title_style['title_height']); 	
		unset($title_style['title_radius']); 	
		unset($title_style['title_icon_position']); 	 
		vb_element_builder( $this,$title_style);
		
		/*****************************************************************************************************************************************************
 																	Button Normal Style
		*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
		
		
	 
		$cat_box =  vb_button_normal_style_elementor(__('Menu - Box Style','visual-builder'),'cat_box_','--vb-cat-box');
		unset($cat_box['cat_box_style_heading']); 
		unset($cat_box['cat_box_heading']); 
 		unset($cat_box['cat_box_space']); 
		unset($cat_box['cat_box_align']); 	
		unset($cat_box['cat_box_height']); 	
		unset($cat_box['cat_box_color']); 	
		unset($cat_box['cat_box_icon_color']); 	
		unset($cat_box['cat_box_radius']); 	
		unset($cat_box['cat_box_typography']); 	
		unset($cat_box['cat_box_icon_space']); 	
		unset($cat_box['cat_box_icon_size']); 	
  		vb_element_builder( $this,$cat_box);	
		
		
	/*****************************************************************************************************************************************************
 																	Menu Style
		*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
 	 
		$menu_box =  vb_menu_style_elementor(__('Menu - Menu Style','visual-builder'),'cat_','--vb-cat');
   		vb_element_builder( $this,$menu_box);			
	 
	/*****************************************************************************************************************************************************
 																	More Style
		*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
	 
		$more_style =  vb_button_style_elementor(__('More Style','visual-builder'),'more_','--vb-cat-menu-more');
		  
		unset($more_style['more_style_heading']); 
		unset($more_style['more_space']); 
		unset($more_style['more_align']); 
		unset($more_style['more_between']); 	
		unset($more_style['more_height']); 	
		unset($more_style['more_radius']); 	
		  
		unset($more_style['more_icon_position']); 	 
		unset($more_style['more_typography_second']); 	 
		vb_element_builder( $this,$more_style); 
		
	 	vb_element_builder( $this,vb_global_style_elementor());
 	}

	protected function render() {
		$data = $this->get_settings_for_display();
		$args=[
			'key'	=> $this->get_id(),
			'id'	=>'category_menu' 
		] ;
		$config_args=$args; 
		$css_args=$args; 
		$config = [
			'icon_type' => 'icon'
		];
		$config_args['data'] = array_replace($data, $config);
 		
		$css = array(
			'cat_between_border' => vb_elementor_data_between_border($data,'cat_between_border'),
 		); 
 		
		
 		$css_args['data'] = $css;
		
		echo '<aside class="vb-el-'.esc_attr($args['key']).' vb-element-category_menu vb-aw">';
			vb_category_menu_config($config_args);
			vb_elementor_inline_script($this);	
 			vb_elementor_inline_css($css_args);
		echo '</aside>';
	}
}
\Elementor\Plugin::instance()->widgets_manager->register( new \vb_elementor_category_menu() );
}

 
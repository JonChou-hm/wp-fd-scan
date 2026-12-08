<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																Element Builder
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
 if ( !function_exists ( "vb_element_builder" )){ 
function vb_element_builder( $widget, $options ) {
	$options=$options;
	foreach ( $options as $id => $settings ) {
 	vb_elementor_control( $widget,$id,$settings );		
	}
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															  	Elementor Control
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if ( !function_exists ( "vb_elementor_control" )){ 
function vb_elementor_control( $widget,$id='',$settings='' ) {
 	$type = isset($settings['type']) ? $settings['type'] : '';
 	if(!empty($settings['remove_options'])){
 	$settings['options'] = vb_elementor_remove_control(vb_empty($settings,'options'),vb_empty($settings,'remove_options'));
	}
 	$options = isset($settings['options']) ? $settings['options'] : '';
	
   $settings['classes'] ='';
	if(!empty($settings['name_bold'])){
 		$settings['classes'] =' vb-elementor-label-name-bold ';
	}
 
//	if(!empty($settings['icon'])){
 //		$settings['classes'].=' vb-elementor-label-icon '.$settings['icon'].' ';
	//}	
 	if (!empty($type) ){
		switch ( $type) {
			case 'section_start':
 					$widget->start_controls_section( $id,$settings  );
				break;
				case 'section_end':
					$widget->end_controls_section();
 				break;
 				case 'text':
					$settings['type'] = \Elementor\Controls_Manager::TEXT;
				break;
 				case 'number':
 					$settings['type'] = \Elementor\Controls_Manager::NUMBER;
					if(empty($settings['selectors']) && !empty($settings['css'])){
						$settings['selectors'] = ['body {{WRAPPER}} aside[class*="vb-el-"] *' =>  $settings['css'].':{{VALUE}};'];
 					}
 				break;
		 
				case 'color':
				case 'color_rgba':
				case 'gradient_color':

					$settings['type'] = \Elementor\Controls_Manager::COLOR;
					if(empty($settings['selectors']) && !empty($settings['css'])){
						$settings['selectors'] = ['body {{WRAPPER}} aside[class*="vb-el-"] *' => $settings['css'].':{{VALUE}};'];
 					}
					
				 break;
 				break;
				case 'textarea':
					$settings['type'] = \Elementor\Controls_Manager::TEXTAREA;
				break;
		
				case 'code':
					$settings['type'] = \Elementor\Controls_Manager::CODE;
					break;
		 
				case 'select':
 					$settings['type'] = \Elementor\Controls_Manager::SELECT;
					if(!empty($settings['css'])){
						$settings['selectors'] = ['body {{WRAPPER}} aside[class*="vb-el-"] *' =>$settings['css'].':{{VALUE}};'];
 					}					
					
					break;
				case 'slider':
				case 'size':
					$settings['type'] = \Elementor\Controls_Manager::SLIDER;
				 
					if(empty($settings['selectors']) && !empty($settings['css'])){
						$unit= empty($settings['remove_unit'])?'{{UNIT}}':'';
						$settings['selectors'] = ['body {{WRAPPER}} aside[class*="vb-el-"] *' =>$settings['css'].':{{SIZE}}'.$unit.';'];
 					}
				break;
 				case 'switcher':
					$settings['type'] = \Elementor\Controls_Manager::SWITCHER;
					break;			
 				case 'radio':
					$settings['type'] = \Elementor\Controls_Manager::SELECT;
				break;
 			 
				case 'choose':
					$settings['type'] = \Elementor\Controls_Manager::CHOOSE;
 					$settings['options']=vb_elementor_control_choose(vb_empty($settings,'options'));
					if(empty($settings['selectors']) && !empty($settings['css'])){
						$settings['selectors'] = ['body {{WRAPPER}} aside[class*="vb-el-"] *' =>$settings['css'].':{{VALUE}};'];
 					}
				break;			
		
				case 'tabs_start':
					$widget->start_controls_tabs( $id,$settings );
 				break;
				case 'tab_start':
  					  $widget->start_controls_tab($id,$settings);
 				break;
				case 'tab_end':
					$widget->end_controls_tab();
 				break;	
				case 'tabs_end':
  					    $widget->end_controls_tabs();
 				break;				
			 
				case 'url':
					$settings['type'] = \Elementor\Controls_Manager::URL;
					$settings['options']=   ['url', 'is_external', 'nofollow' ];
				break;
				case 'image':
					$settings['type'] = \Elementor\Controls_Manager::MEDIA;
				break;
		
				case 'gallery':
						$settings['type'] = \Elementor\Controls_Manager::GALLERY;
				break;
			 
				case 'icon':
 					$settings['type'] = \Elementor\Controls_Manager::ICONS;
				break;
			case 'vb_icon':
 					$settings['type'] = 'vb_icon';
				break;
				case 'fontfamily':
 					$settings['type'] = \Elementor\Controls_Manager::FONT;
				break;
				case 'editor':
					$settings['type'] = \Elementor\Controls_Manager::WYSIWYG;
 				break;
				case 'multicheck':
					$settings['type'] = \Elementor\Controls_Manager::SELECT2;
					$settings['multiple'] = true;
				break;
				case 'DIMENSIONS':
				case 'multi_options':
				 
 					$settings['type']=\Elementor\Controls_Manager::DIMENSIONS;
					if(empty($settings['selectors']) && !empty($settings['css'])){
						
						if(!empty($settings['block'])){
 							$settings['selectors'] = ['{{WRAPPER}} [class*="vb-el-"]' => 
							$settings['css'].'-bl-st:{{TOP}}{{UNIT}};'.
							$settings['css'].'-bl-en:{{BOTTOM}}{{UNIT}};'.
							$settings['css'].'-in-st:{{LEFT}}{{UNIT}};'.
							$settings['css'].'-in-en:{{RIGHT}}{{UNIT}};'];
						}else{
 							$settings['selectors'] = ['body {{WRAPPER}} [class*="vb-el-"] *' =>$settings['css'].':{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};'];
						}
					}  
 
						
						
  				break;
			 
				case 'popover':
 				case 'border':
				case 'typography':
				case 'shadow':
   					$settings['type'] = \Elementor\Controls_Manager::POPOVER_TOGGLE;
 					 	if(!empty($settings['preview'])){
						$settings['selectors'] = ['' => ''];
						}
  					
					
  					$widget->add_control( $id.'_popover', $settings );
					 
					
					vb_elementor_control_popover( $widget,$id,$settings );
					
 				break;
				 
				case 'toggle_start':
				case 'toggle_end':
				case 'vb_icon':
					$settings['type'] = $type;		
  			  	 break;
				case 'toggle':
 					$settings['selectors'] = ['' => ''];
 					vb_elementor_control_toggle($widget,$id, $settings);
  			  	 break;
 				case 'list':
					$settings['type'] = \Elementor\Controls_Manager::REPEATER;
 					$repeater = new \Elementor\Repeater();
					vb_elementor_control_list($repeater,$settings['options']); 
 					$settings['fields']=  $repeater->get_controls();		
  			  	 break;
 				}
		
		}
 		 
 		
 		 if($type == 'section_start'|| 
		 $type == 'section_end'  ||
		 $type == 'start_controls_tabs' ||
		 $type == 'end_controls_tabs'  ||
		 $type == 'start_controls_tab' ||
		 $type == 'end_controls_tab' || 
		 $type == 'tabs_start' || 
		 $type == 'tabs_end' || 
		 $type == 'tab_start' || 
		 $type == 'tab_end' || 
		 $type == 'popover' ||
		 $type == 'toggle'
		   ) {
 		  
		}else{
			if(vb_empty($settings,'responsive')==true){
   				$widget->add_responsive_control( $id, $settings );
   			}else{
  				$widget->add_control( $id, $settings );
 			}
		}
	 
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Elementor Control Popover
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
 if ( !function_exists ( "vb_elementor_control_toggle" )){ 
function vb_elementor_control_toggle($widget,$id, $settings=array())  {


		$settings['type']='toggle_start';
		vb_elementor_control($widget,$id.'_toggle_start',$settings);

 		if (isset($settings['options'])) {
		foreach ($settings['options'] as $child_id=>$child_settings) { 
			
 			vb_elementor_control($widget,$child_id, $child_settings);
		}
		} 
		$toggle_end_settings['type']='toggle_end';
		vb_elementor_control($widget,$id.'_toggle_end',$toggle_end_settings);
	 

}
 }
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Remove Control
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_elementor_remove_control' ) ) { 
function vb_elementor_remove_control($object_options = [], $remove_options = []) {
    $new_options = $object_options;
    
	
    if (!empty($new_options) && !empty($remove_options)) {
        foreach ($remove_options as $remove_key => $remove_value) {
            if (is_array($remove_value) && isset($new_options[$remove_key])) {
                foreach ($remove_value as $remove_subkey) {
					
                    unset($new_options[$remove_key][$remove_subkey]);
                }
            } elseif (isset($new_options[$remove_value])) {
                unset($new_options[$remove_value]);
            }
        }
    }
    
    return $new_options;
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Elementor Control Popover
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
 if ( !function_exists ( "vb_elementor_control_popover" )){ 
function vb_elementor_control_popover($widget,$id, $settings=array())  {
		

	
		$widget->start_popover(); 
		if (isset($settings['options'])) {
		foreach ($settings['options'] as $child_id=>$child_settings) { 
			
			if(!empty($settings['preview'])){
 				$child_settings['condition'] =  [
					$id.'_popover' => 'yes',
				];
			
			} 
 			vb_elementor_control($widget,$child_id, $child_settings);
		}
		} 
		$widget->end_popover();		
	 

}
 }
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																				Elementor Control Choose
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if ( !function_exists ( "vb_elementor_control_choose" )){ 
function vb_elementor_control_choose( $options ) {
	$new_options = [];

	foreach ( $options as $key => $icon ) {
		$new_options[ $key ] = [
			'title' => ucfirst( $key ),
			'icon'  => $icon,
		];
	}

	return $new_options;
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Elementor Control List
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if ( !function_exists ( "vb_elementor_control_list" )){ 
function vb_elementor_control_list($repeater,$settings=array())  {
	
 
	if (isset($settings)) {
	foreach ($settings as $child_id=>$child_settings) { 
 		vb_elementor_control($repeater,$child_id, $child_settings);
	}
 	}
	
}
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Prefix label Control
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_prefix_label_control' ) ) { 
function vb_prefix_label_control($object_options = [], $prefix_label = '') {
    $old_options = $object_options;
    $new_options = [];
    
    if (!empty($old_options)) {
        foreach ($old_options as $old_key => $old_value) {
            $new_key = str_replace('{{label}}', $prefix_label, $old_key);
            
            if (is_array($old_value) && $new_key !== 'options') {
                $new_value = vb_prefix_label_control($old_value, $prefix_label);
            } elseif (is_string($old_value) && strpos($old_value, '{{LABEL}}') !== false) {
                $new_value = str_replace('{{LABEL}}', $prefix_label, $old_value);
            } else {
                $new_value = $old_value;
            }
            
            $new_options[$new_key] = $new_value;
        }
    }
    
    return $new_options;
}
}

 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Prefix css Control
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_prefix_css_control' ) ) { 
function vb_prefix_css_control($object_options = [], $prefix_css = '') {
    $old_options = $object_options;
    $new_options = [];
    
    if (!empty($old_options)) {
        foreach ($old_options as $old_key => $old_value) {
            $new_key = str_replace('{{CSS}}', $prefix_css, $old_key);
            
            if (is_array($old_value) && $new_key !== 'options') {
                $new_value = vb_prefix_css_control($old_value, $prefix_css);
            } elseif (is_string($old_value) && strpos($old_value, '{{CSS}}') !== false) {
                $new_value = str_replace('{{CSS}}', $prefix_css, $old_value);
            } else {
                $new_value = $old_value;
            }
            
            $new_options[$new_key] = $new_value;
        }
    }
    
    return $new_options;
}
}
 
 

if (   class_exists( '\Elementor\Base_Control' ) ) {
if( ! class_exists( 'vb_toggle_start' ) ) { 
class vb_toggle_start extends \Elementor\Base_Control {

    public function get_type() {
        return 'toggle_start';
    }
      public function content_template() {
        ?>
		<div class="elementor-control-field">
            <label class="elementor-control-title {{ data.icon }}">{{ data.label }}</label>
		</div>
		<div class="vb-toggle-content"></div>
        <?php
    }
}
}

if( ! class_exists( 'vb_toggle_end' ) ) { 
class vb_toggle_end extends \Elementor\Base_Control {

    public function get_type() {
        return 'toggle_end';
    }
     public function content_template() {
        ?>
        <div class="vb-toggle-end"></div>
        <?php
    }
}
}


if( ! class_exists( 'vb_wrap_start' ) ) { 
class vb_wrap_start extends \Elementor\Base_Control {

    public function get_type() {
        return 'start';
    }

    
    public function content_template() {
        ?>
 		<div class="vb-wrap-content"></div>
        <?php
    }
}
}

if( ! class_exists( 'vb_wrap_end' ) ) { 
class vb_wrap_end extends \Elementor\Base_Control {

    public function get_type() {
        return 'end';
    }

    public function content_template() {
        ?>
        <div class="vb-wrap-end"></div>
        <?php
    }
}
} 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															  	Elementor Icon Control
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! class_exists( 'vb_icon_control' ) ) { 
class vb_icon_control extends \Elementor\Base_Data_Control {

	public function get_type() {
		return 'vb_icon';
	} 
	public function content_template() {
	?>
	
	<div class="elementor-control-field" control-type="icon">
    	<label class="elementor-control-title ">{{{ data.label }}}</label>

		<div class="elementor-control-input-wrapper ">
        <a class="vb_control_add vb_icon_add "><?php echo esc_html__('Choose Icon', 'visual-builder'); ?></a>
		<input type="hidden" class="vb-input-icon-icon" data-setting="icon" value="" />
 		<input type="hidden" class="vb-input-icon-weight" data-setting="weight" value="" />

		<div class="vb_control_content">
				<div class="vb_icon">
					<a class="vb_control_remove vb_icon_remove"></a>
					<i class=""></i>
				</div>
			</div>

		</div>

	</div>
	 
		 
	<?php
    }
}
}
 
add_action('elementor/controls/register', function($manager){
    $manager->register(new vb_toggle_start());
    $manager->register(new vb_toggle_end());
    $manager->register(new vb_wrap_start());
    $manager->register(new vb_wrap_end());
    $manager->register(new vb_icon_control());
 	
});
}

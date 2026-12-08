<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Control
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
 
if( ! function_exists( 'vb_control' ) ) {
function vb_control($data='',$id='',  $settings='') {
    $type = isset($settings['type']) ? $settings['type'] : '';
	
	
	 
  $settings['options'] = vb_settings_options(vb_empty($settings,'options'));
 
 	if(!empty($settings['prefix'])){
 		$settings['options'] = vb_prefix_id_control(vb_empty($settings,'options'),vb_empty($settings,'prefix'));
	};
	if(!empty($settings['prefix_name'])){
  	$settings['options'] = vb_prefix_name_control(vb_empty($settings,'options'),vb_empty($settings,'name'));
	}
 	if(!empty($settings['remove_options'])){
 	$settings['options'] = vb_remove_control(vb_empty($settings,'options'),vb_empty($settings,'remove_options'));
	}
 	if(!empty($settings['add_options'])){
 	$settings['options'] = vb_add_control(vb_empty($settings,'options'),vb_empty($settings,'add_options'));
	}
 	if(!empty($settings['change_options'])){
 	$settings['options'] = vb_change_control(vb_empty($settings,'options'),vb_empty($settings,'change_options'));
	}
 
	 
   $class =  vb_control_class($data,$settings);
   $style =  vb_control_style($settings);
  $attr =   vb_control_attr($settings) ;
 
   
    $html = '';
		
    if ($type === 'end' || $type === 'according_end') {
     } else {
        echo '<div class="vb_control ' . esc_attr($class) . '" data-active="show" control-id="' .esc_attr($id) . '" control-type="' .esc_attr($type) . '"  ' . wp_kses($attr .' '. $style,vb_kses()) . '>';

		vb_control_value($data,$settings);
		vb_control_fold($settings,'or_fold');
 	 	vb_control_fold($settings,'or_unfold');
 		vb_control_fold($settings,'and_fold');
 	 	vb_control_fold($settings,'and_unfold');
			
  		vb_control_fold($settings,'child_or_fold');
 		vb_control_fold($settings,'child_or_unfold');
		vb_control_fold($settings,'child_and_fold');
		vb_control_fold($settings,'child_and_unfold');	

        if (isset($settings['name'])) {
             echo '<div class="vb_control_name">';
            echo '<label for="vb_label_' . esc_attr($id) . '">' . wp_kses($settings['name'],vb_kses()) . '</label>';
			
			if (isset($settings['responsive'])) { 
				echo '<div class="vb_control_responsive_wrap" >';
					echo '<span class="vb_control_responsive_item vb_icn_desktop" data-responsive="desktop" ></span>';
					echo '<span class="vb_control_responsive_item vb_icn_tablet" data-responsive="tablet"></span>';
					echo '<span class="vb_control_responsive_item vb_icn_mobile" data-responsive="mobile"></span>';
				echo '</div>';
			}
			
            if (isset($settings['desc'])) {
               echo '<div class="vb_control_description">' . wp_kses($settings['desc'],vb_kses()) . '</div>';
            }

            echo '</div>';
        }

       echo  '<div class="vb_control_setting">';
    }

	vb_control_type($data,$id,  $settings);

    if ($type === 'start' || $type === 'according_start') {
     } else {
        echo '</div>';

 		if($type=='builder' || $type =='multi_control'){
  		     vb_control_content($data,$id, $settings);
         }

     echo  '</div>';
    }

 }
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Settings Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_settings_options' ) ) {
function vb_settings_options($settings_options = '') {
     if (is_array($settings_options)) {
        return $settings_options;
    } else {
        $opt = '';
         if (vb_control_options()) {
            foreach (vb_control_options() as $id => $array) {
                if ($settings_options === $id) {
                    $opt = $array;
                    break;
                }
            }
        }
        return $opt;
    }
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Prefix Id Control
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_prefix_id_control' ) ) { 
function vb_prefix_id_control($object_options = [], $prefix_id = '') {
    $old_options = $object_options;
    $new_options = [];
    
    if (!empty($old_options)) {
        foreach ($old_options as $old_key => $old_value) {
			$prefix_id=!empty($prefix_id)?$prefix_id:'';
            $new_key = str_replace('{{ID}}', $prefix_id, $old_key);
            
            if (is_array($old_value) && $new_key !== 'options') {
                $new_value = vb_prefix_id_control($old_value, $prefix_id);
            } elseif (is_string($old_value) && strpos($old_value, '{{ID}}') !== false) {
                $new_value = str_replace('{{ID}}', $prefix_id, $old_value);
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
 															Prefix Name Control
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_prefix_name_control' ) ) { 
function vb_prefix_name_control($object_options = [], $prefix_name = '') {
    $old_options = $object_options;
    $new_options = [];
    
    if (!empty($old_options)) {
        foreach ($old_options as $old_key => $old_value) {
            $new_key = str_replace('{{NAME}}', $prefix_name, $old_key);
            
            if (is_array($old_value) && $new_key !== 'options') {
                $new_value = vb_prefix_name_control($old_value, $prefix_name);
            } elseif (is_string($old_value) && strpos($old_value, '{{NAME}}') !== false) {
                $new_value = str_replace('{{NAME}}', $prefix_name, $old_value);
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
 															Remove Control
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_remove_control' ) ) { 
function vb_remove_control($object_options = [], $remove_options = []) {
    $new_options = $object_options;
    
	
    if (!empty($new_options) && !empty($remove_options)) {
        foreach ($remove_options as $remove_key => $remove_value) {
            if (is_array($remove_value) && isset($new_options[$remove_key])) {
                foreach ($remove_value as $remove_subkey) {
					
                    unset($new_options[$remove_key][$remove_subkey],$new_options[$remove_key][$remove_subkey . '_tablet'], $new_options[$remove_key][$remove_subkey . '_mobile']);
                }
            } elseif (isset($new_options[$remove_value])) {
                unset($new_options[$remove_value], $new_options[$remove_value . '_tablet'], $new_options[$remove_value . '_mobile']);
            }
        }
    }
    
    return $new_options;
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Settings Add Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_add_control' ) ) {
function vb_add_control($settings_options = array(), $add_options = array()) {
 		$opt = array();
		$count = 1;

		if ( ! empty( $settings_options ) ) {
			foreach ( $settings_options as $old_key => $old_value ) {
				
 				if ( isset( $add_options[ $count ] ) && is_array( $add_options[ $count ] ) ) {
					foreach ( $add_options[ $count ] as $new_key => $new_value ) {
						$opt[ $new_key ] = $new_value;
					}
				}

 				$opt[ $old_key ] = $old_value;
				$count++;
			}
		}

		return $opt;
 }
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Remove Responsive
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_remove_responsive' ) ) { 
function vb_remove_responsive($object_options = []) {
    $new_options = $object_options;
    
    if (!empty($new_options)) {
        foreach ($new_options as $old_key => $old_value) {
            if (isset($new_options[$old_key]['responsive'])) {
                unset($new_options[$old_key]['responsive']);
            }
            unset($new_options[$old_key . '_tablet'], $new_options[$old_key . '_mobile']);
        }
    }
    
    return $new_options;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Change Control
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_mergeDeep' ) ) { 
function vb_mergeDeep(&$target, $source) {
	foreach ($source as $key => $value) {
		if (is_array($value) && isset($target[$key]) && is_array($target[$key])) {
			vb_mergeDeep($target[$key], $value);
		} else {
			$target[$key] = $value;
		}
	}
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Change Control
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_change_control' ) ) { 
function vb_change_control($object_options = [], $add_options = []) {
    $new_options = $object_options;
    
     if (is_array($add_options) && !empty($add_options)) {
        vb_mergeDeep($new_options, $add_options);
    }
    
    return $new_options;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															 Control Value
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_control_value' ) ) {  
function vb_control_value($data, $object_settings_options = []) {
    $settings_options = $object_settings_options;
    $html = '';

    if (!empty($settings_options['value']) && is_array($settings_options['value'])) {
         foreach ($settings_options['value'] as $i => $id) {
            if (isset($id)) {
                echo '<div class="vb_control_value" data-name="' . esc_attr($id) . '" data-value=""></div>';
            }
        }
    }

 }
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
    																				Control Fold
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_fold' ) ) {
 function vb_control_fold($settings = '', $fold = '') {
    if (isset($settings[$fold])) {
        $settings_fold = $settings[$fold];
        echo '<div class="vb_control_' .esc_attr($fold ). '">';

        if (is_array($settings_fold)) {
            foreach ($settings_fold as $fold_key => $fold_value) {
                if (is_array($fold_value)) {
                    foreach ($fold_value as $array_fold_key => $array_fold_value) {
                        echo '<div class="vb_control_' .esc_attr($fold) . '_item" data-name="' .esc_attr($array_fold_value). '" data-value="' .esc_attr($array_fold_key). '"></div>';
                    }
                } else {
                    echo '<div class="vb_control_' .esc_attr($fold). '_item" data-name="' .esc_attr($fold_value). '" data-value="' .esc_attr($fold_key). '"></div>';
                }
            }
        } else {
            echo '<div class="vb_control_' .esc_attr($fold). '_item" data-name="' .esc_attr($settings_fold). '" data-value="isset"></div>';
        }

        echo '</div>';
    }
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
    																				Control Class
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_class' ) ) {
function vb_control_class($data = '', $settings = '') {
    $class = '';
    if (isset($settings['size_picker'])) {
		$class.=' vb_size_picker ';
	}  	
    if (isset($settings['number_set'])) {
		$class.=' vb_control_number_set ';
 	}  
    if (isset($settings['responsive'])) {
        if ($settings['responsive'] === 'desktop') {
            $class .= ' vb_control_desktop ';
        } elseif ($settings['responsive'] === 'tablet') {
            $class .= ' vb_control_tablet ';
        } elseif ($settings['responsive'] === 'mobile') {
            $class .= ' vb_control_mobile ';
        }
    }

    if (isset($settings['separator']) && vb_empty($settings,'separator') === 'before') {
        $class .= ' vb_control_separator_before ';
    }
 
    if (isset($settings['separator']) && vb_empty($settings,'separator') === 'after') {
        $class .= ' vb_control_separator_after ';
    }

    if (isset($settings['or_responsive'])) {
        if ($settings['or_responsive'] === 'desktop') {
            $class .= ' vb_control_or_desktop ';
        } elseif ($settings['or_responsive'] === 'tablet') {
            $class .= ' vb_control_or_tablet ';
        } elseif ($settings['or_responsive'] === 'mobile') {
            $class .= ' vb_control_or_mobile ';
        }
    }
	if(isset($settings['name_bold'])){
		$class.= ' vb_control_name_bold ';
    }
	if (isset($settings['hide_name'])) {
        $class .= ' vb_control_hide_name ';
    }

    if (!empty($settings['full_width']) || (isset($settings['type']) && vb_empty($settings,'type') === 'multi_control')) {
        $class .= ' vb_control_full_width ';
    } elseif (isset($settings['frontend_full_width'])) {
        $class .= ' vb_control_frontend_full_width ';
    }

    if (isset($settings['side_full_width'])) {
        $class .= ' vb_control_side_full_width ';
    }

    if (isset($settings['preview'])) {
        $class .= ' vb_has_preview ';
    }

    if (isset($settings['name_bottom'])) {
        $class .= ' vb_control_name_bottom ';
    }

    if (isset($settings['column'])) {
        $class .= ' vb_control_column ';
    }

    if (isset($settings['column_300'])) {
        $class .= ' vb_control_column_300';
    }

    if (isset($settings['column_400'])) {
        $class .= ' vb_control_column_400';
    }

    if (isset($settings['column_500'])) {
        $class .= ' vb_control_column_500';
    }

    if (isset($settings['column_700'])) {
        $class .= ' vb_control_column_700';
    }

    if (isset($settings['column_900'])) {
        $class .= ' vb_control_column_900';
    }

    if (isset($settings['column_1200'])) {
        $class .= ' vb_control_column_1200';
    }

    if (isset($settings['column_width'])) {
        $class .= ' vb_control_column_width';
    }

    if (isset($settings['column_width_300'])) {
        $class .= ' vb_control_column_width_300';
    }

    if (isset($settings['column_width_400'])) {
        $class .= ' vb_control_column_width_400';
    }

    if (isset($settings['column_width_500'])) {
        $class .= ' vb_control_column_width_500';
    }

    if (isset($settings['column_width_700'])) {
        $class .= ' vb_control_column_width_700';
    }

    if (isset($settings['column_width_900'])) {
        $class .= ' vb_control_column_width_900';
    }

    if (isset($settings['column_width_1200'])) {
        $class .= ' vb_control_column_width_1200';
    }

    if (isset($settings['flex'])) {
        $class .= ' vb_control_flex ';
    }

    if (isset($settings['none_flex']) || isset($settings['width'])) {
        $class .= ' vb_control_none_flex';
    }

    if (isset($settings['type']) && vb_empty($settings,'type') === 'popover' ) {
		if(!empty($data)){
        $class .= ' vb_popover_show_reset ';
		}
    }

    return $class;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
    																				Control Attr
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_attr' ) ) {
function vb_control_attr($settings='') {
	$attr="";
	if (!empty($settings['value_set'])) {
		$attr .= ' control-value-set="'.$settings['value_set'].'" ';
	}
	if (!empty($settings['size_picker'])) {
		$attr.=' control-size-options="'.$settings['size_picker'].'" ';
	}    
	return $attr;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
    																				Control Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_style' ) ) {
function vb_control_style($settings='') {
 		$style='';
	
    if (isset($settings['width'])) {
        $style .= ' width:' . $settings['width'] . ' !important;';
    }

    if (isset($settings['input_width'])) {
        $style .= ' --vb-input-width:' . $settings['input_width'] . ';';
    }

    if (isset($settings['column'])) {
        $style .= ' --vb-control-column:' . $settings['column'] . ';';
    }

    if (isset($settings['column_300'])) {
        $style .= ' --vb-control-column-300:' . $settings['column_300'] . ';';
    }

    if (isset($settings['column_400'])) {
        $style .= ' --vb-control-column-400:' . $settings['column_400'] . ';';
    }

    if (isset($settings['column_500'])) {
        $style .= ' --vb-control-column-500:' . $settings['column_500'] . ';';
    }

    if (isset($settings['column_700'])) {
        $style .= ' --vb-control-column-700:' . $settings['column_700'] . ';';
    }

    if (isset($settings['column_900'])) {
        $style .= ' --vb-control-column-900:' . $settings['column_900'] . ';';
    }

    if (isset($settings['column_1200'])) {
        $style .= ' --vb-control-column-1200:' . $settings['column_1200'] . ';';
    }

    if (isset($settings['column_width'])) {
        $style .= ' --vb-control-column-width:' . $settings['column_width'] . ';';
    }

    if (isset($settings['column_width_300'])) {
        $style .= ' --vb-control-column-width-300:' . $settings['column_width_300'] . ';';
    }

    if (isset($settings['column_width_400'])) {
        $style .= ' --vb-control-column-width-400:' . $settings['column_width_400'] . ';';
    }

    if (isset($settings['column_width_500'])) {
        $style .= ' --vb-control-column-width-500:' . $settings['column_width_500'] . ';';
    }

    if (isset($settings['column_width_700'])) {
        $style .= ' --vb-control-column-width-700:' . $settings['column_width_700'] . ';';
    }

    if (isset($settings['column_width_900'])) {
        $style .= ' --vb-control-column-width-900:' . $settings['column_width_900'] . ';';
    }

    if (isset($settings['column_width_1200'])) {
        $style .= ' --vb-control-column-width-1200:' . $settings['column_width_1200'] . ';';
    }

    if (!empty($style)) {
        $style = 'style="' . $style . '"';
    }
 
	return $style;
}
}

/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
    																				Control Type
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_type' ) ) {
function vb_control_type($data='',$id='', $settings=array()) {
	$type=vb_empty($settings,'type');
 	switch ($type) {
		case 'text':
			   vb_control_text($data,$id, $settings);
			break;
		
		case 'number':
			  vb_control_number($data,$id, $settings);
			break;
 
		case 'color':
		case 'color_rgba':
			  vb_control_color($data,$id, $settings);
			break;
	 
		case 'gradient_color':
			   vb_control_gradient_color($data,$id, $settings);
			break;
		case 'global_color':
			   vb_control_global_color($data,$id, $settings);
		break;
		case 'textarea':
			  vb_control_textarea($data,$id, $settings);
			break;

		case 'code':
			  vb_control_code($data,$id, $settings);
			break;
 
		case 'select':
			   vb_control_select($data,$id, $settings);
			break;
		case 'size':
			   vb_control_size($data,$id, $settings);
		break;
		case 'checkbox':
			  vb_control_checkbox($data,$id, $settings);
			break;
		case 'switcher':
			  vb_control_switcher($data,$id, $settings);
			break;			
 
		case 'radio':
			  vb_control_radio($data,$id, $settings);
			break;
		
		case 'radio_image':
			  vb_control_radio_image($data,$id, $settings);
			break;
		case 'choose':
			  vb_control_choose($data,$id, $settings);
			break;			

		case 'hover':
			  vb_control_hover($data,$id, $settings);
			break;
		case 'url':
			  vb_control_url($data,$id, $settings);
			break;
		case 'image':
			  vb_control_image($data,$id, $settings);
			break;
		case 'video':
			  vb_control_video($data,$id, $settings);
			break;

		
		
		case 'gallery':
			  vb_control_gallery($data,$id, $settings);
			break;
	 
		case 'icon':
		  vb_control_icon($data,$id, $settings);
			break;
		case 'fontfamily':
			 vb_control_fontfamily($data,$id, $settings);
		break;
		case 'editor':
			  vb_control_editor($data,$id, $settings);
			break;
 
		case 'multicheck':
			  vb_control_multicheck($data,$id, $settings);
			break;
 
		case 'multi_options':
				vb_control_multi_options($data,$id, $settings);
			break;
	 
		case 'popover':
			  vb_control_popover($data,$id, $settings);
			break;
 
		case 'tab':
		 vb_control_tab($data,$id, $settings);
			break;
 
		case 'list':
		  vb_control_list($data,$id, $settings);
			break;
	case 'builder':
		  vb_control_builder_add($id, $settings);
			break;
			
	}

}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Control Content
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_control_content' ) ) {
function vb_control_content($data='',$id='', $settings=array()) {
	$type=vb_empty($settings,'type');
	
     switch ($type) {
  
	case 'multi_control':
		vb_control_multi_control($data,$id, $settings);
 	break;
  
        case 'builder':
          vb_control_builder($id, $settings);
         break;
		  
    }
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																					Control Text
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_text' ) ) {
function vb_control_text($data='',$id='', $settings=array()) {
  	echo '<input type="text" name="'.esc_attr($id).'" id="vb_label_'.esc_attr($id).'"  placeholder="'.esc_html(vb_isset($settings,'placeholder')).'"  value="'.esc_html($data).'" >';
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																					Control Text
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_number' ) ) {
function vb_control_number($data='',$id='', $settings=array()) {
 
	$type='number';
	$size_options = vb_control_options(vb_empty($settings,'size_picker'));
	if (!empty($data) && !is_array($data) && ((is_array($size_options) && array_key_exists($data, $size_options)) || strpos($data, 'px') !== false)) {
		$type = 'text';
 		$size_name = !empty($size_options[$data])?$size_options[$data]:$data;
 		echo '<div class="vb_size_picker_input"><span>' . esc_html($size_name) . '</span><i class="vb_size_picker_close vb_icn_close_thin"></i></div>';
	}
 
	 
	 echo '<div class="vb_number_wrap">';
	 echo '<div class="vb_number">';
    echo '<input type="'.esc_attr($type).'" name="'. esc_attr($id).'" id="vb_label_' .esc_attr($id) .'"  placeholder="'.esc_attr(vb_isset($settings,'placeholder')).'" default-placeholder="'.esc_html(vb_isset($settings,'placeholder')).'"   min="'.esc_attr(vb_isset($settings,'min')).'"  max="'.esc_attr(vb_isset($settings,'max')).'" step="'.esc_attr(vb_isset($settings,'step')).'" value="'.esc_html($data).'"   >';
	 echo '</div>';

    if (isset($settings['unit'])) {
      echo '<span>' . esc_html($settings['unit']) . '</span>';
    }
	 echo '</div>';
	echo '<div class="vb_control_content">';
    if (isset($settings['max']) && isset($settings['range'])) {
       echo ' <input type="range" class="vb_form_range" autocomplete="off" min="'.esc_attr(vb_isset($settings,'min')).'"  max="'.esc_attr(vb_isset($settings,'max')).'" step="'.esc_attr(vb_isset($settings,'step')).'" value="'.esc_html($data).'" >';
    }
	 echo '</div>';
 }
 }
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																					Control Color
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 if( ! function_exists( 'vb_control_color' ) ) {
 function vb_control_color($data='',$id='', $settings=array()){
	 
    echo '<input class="vb-coloris vb-color" data-rgba="'.esc_attr(vb_isset($settings,'rgba')).'" type="text" name="'.esc_attr($id).'" id="vb_label_' .esc_attr($id). '"  value="'.esc_html($data).'">';
 
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																					Control Color
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 if( ! function_exists( 'vb_control_global_color' ) ) {
 function vb_control_global_color($data='',$id='', $settings=array()){

		$settings['options']= vb_control_options('global_color'); 
		echo '<select name="' .esc_attr($id). '"  placeholder="" id="vb_label_' .esc_attr($id). '">';
		if (isset($settings['options'])) {
			foreach ($settings['options'] as $select_key => $select_text) {
			echo'<option  value="'.esc_attr($select_key).'"'.selected( $data, $select_key).'>'.esc_html($select_text).'</option>'; 
			}
		}
	   echo '</select>';
	
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																					Gradient color
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 if( ! function_exists( 'vb_control_gradient_color' ) ) {
function vb_control_gradient_color($data=array(),$id='', $settings=array()) {

    $id_first = $id . '[first]';
    $id_orientation = $id . '[orientation]';
	$orientation_array=array(
		'horizontal' => '→', 
		'vertical' => '↓', 
		'diagonal' => '↘', 
		'diagonal-bottom' => '↗', 
		'radial' => '○', 
	);
	echo '<div class="vb_gradient_wrap" >';
	echo '<input class="vb-coloris vb-color" data-rgba="true" type="text" name="' .esc_attr($id_first).'" id="vb_label_' .esc_attr( $id_first) . '"  value="'.esc_html(vb_isset($data,'first')).'"  >';
	echo '<div class="vb_gradient_color" >';
 	if(!empty($data)){
	foreach ($data as $color_key => $color_value) {
    if ($color_key !== 'first' && $color_key !== 'orientation') {
        echo '<div class="vb_color_item">';
        echo '<input class="vb-coloris vb-color" data-rgba="true" type="text" name="' .esc_attr($id.'['.$color_key.']').'" value="'.esc_html(vb_isset($data,$color_key)).'" >';
        echo '<a class="vb_color_remove"></a>';
        echo '</div>';
    }
	} 
	}
    echo '</div>';
    echo '<a class="vb_color_add" color-id="' .esc_attr($id) . '" ></a>';

	if(!isset($settings['remove_orientation'])){
 
   echo '<select name="'.esc_attr($id_orientation). '" id="vb_label_'.esc_attr($id_orientation). '" >';
 	foreach ($orientation_array as  $select_key => $select_text) { 	
		echo'<option  value="'.esc_attr($select_key).'"'.selected( vb_isset($data,'orientation'), $select_key).'>'.esc_html($select_text).'</option>'; 
	} 
    echo  '</select>';
	}
    echo  '</div>';
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																				Control Textarea
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_textarea' ) ) {
function vb_control_textarea($data='',$id='', $settings=array()) {
	
	$rows ='';
	if(!empty($settings['rows'])){
	$rows= 'rows="'.$settings['rows'].'"';
	}
    echo '<textarea name="'.esc_attr($id).'" id="vb_label_'.esc_attr($id).'" placeholder="'.esc_html(vb_isset($settings,'placeholder')).'" ' . wp_kses($rows,vb_kses()) . '>'.esc_textarea($data).'</textarea>';
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																				Control Code
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_code' ) ) {

function vb_control_code($data='',$id='', $settings=array()) {
    echo '<div class="vb_code_textarea" >';
   echo  '<div class="vb_line_number"></div>';
    echo '<textarea name="'.esc_attr($id).'"  placeholder="'.esc_html(vb_isset($settings,'placeholder')).'" id="vb_label_'.esc_attr($id).'" >'.esc_textarea($data).'</textarea>';
    echo '</div>';
}
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																				Control Select
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_select' ) ) {
function vb_control_select($data='',$id='', $settings=array())  {
    echo '<select name="' .esc_attr($id). '"  placeholder="'.esc_html(vb_isset($settings,'placeholder')).'" id="vb_label_' .esc_attr($id). '">';
    if (isset($settings['options'])) {
        foreach ($settings['options'] as $select_key => $select_text) {
		echo'<option  value="'.esc_attr($select_key).'"'.selected( $data, $select_key).'>'.esc_html($select_text).'</option>'; 
        }
    }
   echo '</select>';
}
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																				Control Size
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_size' ) ) {
function vb_control_size($data = '', $id = '', $settings = '') {
	
	if(is_array($data)){
  	 	$data_size = isset($data['size']) ? $data['size'] : '';
    	$data_unit = isset($data['unit']) ? $data['unit'] : '';
	}else{
		 $data_size = $data;
		 $data_unit = '';
	
	}
	$type='number';
	$size_options = vb_control_options(vb_empty($settings,'size_picker'));
	
	if (!empty($data_size) && !is_array($data_size) && ((is_array($size_options) && array_key_exists($data_size, $size_options)) || strpos($data_size, 'px') !== false)) {
		$type = 'text';
 		$size_name = !empty($size_options[$data_size])?$size_options[$data_size]:$data_size;
 		echo '<div class="vb_size_picker_input"><span>' . esc_html($size_name) . '</span><i class="vb_size_picker_close vb_icn_close_thin"></i></div>';
	}
 



    echo '<div class="vb_number_wrap">';
    echo '<div class="vb_number">';

    echo '<input type="'.esc_attr($type).'" name="' .esc_attr($id). '[size]" id="vb_label_' .esc_attr($id). '[size]" default-placeholder="'.esc_attr(vb_isset($settings,'placeholder')).'"  placeholder="'.esc_attr(vb_isset($settings,'placeholder')).'" value="' . esc_html($data_size). '">';

    echo '</div>';

    if (isset($settings['unit'])) {
        echo '<select name="' . esc_attr($id). '[unit]" id="vb_label_' . esc_attr($id) . '[unit]">';
        if (isset($settings['unit'])) {
            foreach ($settings['unit'] as $select_key => $select_name) {
                echo '<option value="' .esc_attr($select_key). '"' . selected( $data_unit, $select_key) . '>' .esc_html( $select_name ). '</option>';
            }
        }
        echo '</select>';
    }

    echo '</div>';
    echo '<div class="vb_control_content">';

    if (isset($settings['unit'])) {
        foreach ($settings['unit'] as $select_key => $select_name) {
            $min = isset($settings['min_' . $select_key]) ? $settings['min_' . $select_key] : (isset($settings['min']) ? $settings['min'] : '');
            $max = isset($settings['max_' . $select_key]) ? $settings['max_' . $select_key] : (isset($settings['max']) ? $settings['max'] : '');
            $step = isset($settings['step_' . $select_key]) ? $settings['step_' . $select_key] : (isset($settings['step']) ? $settings['step'] : '');
            $range = isset($settings['range_' . $select_key]) ? $settings['range_' . $select_key] : (isset($settings['range']) ? $settings['range'] : '');

            if ($range && $max) {
                $show = ($select_key === (isset($data['unit']) ? $data['unit'] : '')) ? 'vb_show_range' : '';
                echo '<input type="range" class="vb_form_range ' . esc_attr($show). '" range="' .esc_attr($select_key). '" autocomplete="off" min="' .esc_attr($min). '" max="' .esc_attr($max). '" step="' .esc_attr($step). '" value="' .  esc_html($data_size) . '">';
            }
        }
    }

    echo '</div>';
}
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																				Control Checkbox
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_checkbox' ) ) {
function vb_control_checkbox($data='',$id='', $settings=array()) {
	if ( 1 == $data ){$checked= 'checked="checked"'; } else{ $checked=''; }
    echo '<div class="vb_checkbox vb_checkbox_primary">';
   echo '<input type="checkbox" id="vb_label_' .esc_attr($id) . '"  '.wp_kses($checked,vb_kses()).' name="' .esc_attr($id) . '"   >';
    echo '<label for="vb_label_' .esc_attr($id). '"></label></div>';
 
}
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																				Control Checkbox
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_switcher' ) ) {
function vb_control_switcher($data='',$id='', $settings=array()) {
 
    $off = isset($settings['name_off']) ? $settings['name_off'] : __('No','visual-builder')  ;
    $on = isset($settings['name_on']) ? $settings['name_on'] :__('Yes','visual-builder') ;
	if ( 1 == $data ){$checked= 'checked="checked"'; } else{ $checked=''; } 

	echo '<label for="vb_label_' . esc_attr($id) . '" class="vb_control_switcher">';
	echo '<input type="checkbox" id="vb_label_' . esc_attr($id). '" name="' .esc_attr($id). '" '.wp_kses($checked,vb_kses()).'  ">';
	echo '<span class="vb_label_switch_off">' . esc_html($off). '</span>';
	echo '<span class="vb_label_switch_on">' .esc_html($on) . '</span>';
    echo'</label>';
 }
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																				Control Radio
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_radio' ) ) {
function vb_control_radio($data='',$id='', $settings=array())  {
   echo '<ul class="vb_multi_control vb_radio_selected">';
    if (isset($settings['options'])) {
        foreach ($settings['options'] as $radio_key => $radio_text) {
			if(empty($data)){
				$data = vb_isset($settings,'default');
			}
			if ( $data == $radio_key){$checked= 'checked="checked"'; } else { $checked='';}
			$classes='';
			
 			if(vb_isset($settings,'none')==esc_html($radio_key)){ 
				$classes='vb_radio_label_none';
			}
          echo '<li>';
           echo '<input type="radio" class="'.esc_attr($classes).'" name="' .esc_attr($id) . '"  id="vb_label_' .esc_attr($id.'_'.$radio_key) . '" value="' .esc_html($radio_key) . '" '.wp_kses($checked,vb_kses()).'  >';
           echo '<label for="vb_label_' .esc_attr($id) . '_' .esc_attr($radio_key) . '">' .esc_html($radio_text) . '</label>';
           echo '</li>';
        }
    }
    echo '</ul>';
}
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																				Control Radio Image
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_radio_image' ) ) {
function vb_control_radio_image($data='',$id='', $settings=array()){
   echo '<ul class="vb_multi_control vb_radio_selected">';
    
    if (isset($settings['options'])) {
        foreach ($settings['options'] as $radio_key => $radio_link) {
            $radio_id = $radio_key;
            $radio_img = $radio_link;
            $radio_name = '';

            if (is_array($radio_link)) {
                $radio_id = $radio_link['id'];
                $radio_img = $radio_link['img'];
                $radio_name = isset($radio_link['name']) ? $radio_link['name'] : '';
            }

            if (!isset($data)) {
                $data = isset($settings['default']) ? $settings['default'] : '';
            }

            $checked = $data === $radio_id ? 'checked="checked"' : '';

            echo '<li>';
                echo '<label>';
                    echo '<input type="radio" name="' . esc_attr($id). '" id="vb_label_' . esc_attr($id). '_' .esc_attr($radio_id). '" value="' . esc_attr($radio_id). '" ' . wp_kses($checked,vb_kses()). '>';
                    echo '<img for="vb_label_' .esc_attr($id). '_' .esc_attr($radio_id) . '" src="' .esc_url($radio_img) . '"/>';

                    if (!empty($radio_name)) {
                        echo '<span>' . esc_html($radio_name) . '</span>';
                    }
                echo '</label>';
            echo '</li>';
        }
    }

    echo '</ul>';
}
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																				Control Radio
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_choose' ) ) {

function vb_control_choose($data='',$id='', $settings=array())  {
   echo '<ul class="vb_multi_control vb_control_choose vb_radio_selected">';
    if (isset($settings['options'])) {
        foreach ($settings['options'] as $radio_key => $radio_icon) {
			if(empty($data)){
				$data = vb_isset($settings,'default');
			}
			if ( $data == $radio_key){$checked= 'checked="checked"'; } else { $checked='';}

          echo '<li>';
				echo '<label>';
				echo '<input type="radio" name="' .esc_attr($id). '"   id="vb_label_' .esc_attr($id). '_' .esc_attr($radio_key). '" value="' .esc_attr($radio_key). '"  '.wp_kses($checked,vb_kses()).' >';
				echo '<i class="vb_icn_'.esc_attr($radio_icon).'" title="'.esc_attr($radio_icon).'"></i>';
				echo '</label>';
           echo '</li>';
        }
    }
    echo '</ul>';
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																				Control Hover
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_hover' ) ) {
function vb_control_hover($data='',$id='', $settings=array()) {
    $count = 1;
    echo '<ul class="vb_multi_control vb_hover_selected">';
    if (isset($settings['options'])) {
        foreach ($settings['options'] as $radio_key => $radio_text) {
            $active = ($count === 1) ? 'active' : '';
            $count++;
            echo '<li  class="vb-input-hover" hover-id="'.esc_attr($radio_key).'" hover-active="'.esc_attr($active).'">';
 				echo '<label for="vb_label_' .esc_attr($id.'_'.$radio_key).'">' .esc_html($radio_text) . '</label>';
            echo '</li>';
        }
    } 
 
    echo '</ul>';
 }
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																				Control URL
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_url' ) ) {
function vb_control_url($data = '', $id = '', $settings = '') {
    echo '<div class="vb_control_url">';
    echo '<div class="vb_control_url_title">';
    
     vb_control_text(isset($data['url']) ? $data['url'] : '', $id . '[url]', $settings);
    
    echo '<a class="vb_url_toggle vb_icn_setting"></a>';
    echo '</div>';
    
    echo '<ul class="vb_control_url_content">';
    
    if (isset($settings['options'])) {
        foreach ($settings['options'] as $child_id => $child_settings) {
            $child_id_id = $id . '[' . $child_id . ']';
            $child_data = isset($data[$child_id]) ? $data[$child_id] : '';

               vb_control($child_data, $child_id_id, $child_settings);
        }
    }

    echo '</ul>';
    echo '</div>';
}
}

  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																				Control Image
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_image' ) ) {
function vb_control_image($data='',$id='', $settings=array()) {
    echo'<a class="vb_control_add  vb_image_add">'.esc_html__('Upload','visual-builder').'</a>';
	
	if(is_array($data)) {
		$image_id=vb_empty($data,'id');
		$image_url=vb_empty($data,'url');
	} else {
		$image_id=$data;
  		if (strpos($image_id,'http')!==false) {
			$image_url = $image_id;
		}
	}
    echo '<input type="hidden" class="vb_input_image_id" name="' .esc_attr($id). '[id]" id="vb_label_' .esc_attr($id) . '_id"    value="'.wp_kses($image_id,vb_kses()).'"  />';
	
 	$has_image = !empty($image_id)?'vb_has_image':'';
	echo '<div  class="vb_control_content" >';
	echo '<div  class="vb_image '.esc_attr($has_image).'" >';
 	if(!empty($image_id)){
		
		$image_medium = wp_get_attachment_image_src($image_id, 'medium');
		$image_full = wp_get_attachment_image_src($image_id, 'full');
	 	if(!empty($image_full['0'])){
			$image_url=$image_full['0'];
 		}
		echo '<input type="hidden" class="vb_input_image_url" name="' .esc_attr($id). '[url]" id="vb_label_' .esc_attr($id). '[url]"  value="'.wp_kses($image_url,vb_kses()).'"  />';
		if(!empty($image_medium[0])){ 
 			$img='img';
			echo wp_kses("<{$img} src='".esc_url($image_medium[0])."' >",vb_kses());
		}else{ 
 			$img='img';
			echo wp_kses("<{$img} src='".esc_url($image_url)."' >",vb_kses());
		}
		
	}
 	
    echo'<a class="vb_control_remove vb_image_remove"></a>';
    echo '</div>';
    echo '</div>';
}
}
 
 
   /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																				Control Video
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_video' ) ) {
function vb_control_video($data='',$id='', $settings=array()) {
    echo'<a class="vb_control_add  vb_video_add">'.esc_html__('Upload Video','visual-builder').'</a>';
	
	if(is_array($data)) {
		$video_id=vb_empty($data,'id');
		$video_url=vb_empty($data,'url');
	} else {
		$video_id=$data;
  		if (strpos($video_id,'http')!==false) {
			$video_url = $video_id;
		}
	}
    echo '<input type="hidden" class="vb_input_video_id" name="' .esc_attr($id). '[id]" id="vb_label_' .esc_attr($id) . '_id"    value="'.wp_kses($video_id,vb_kses()).'"  />';
	
 	$has_video = !empty($video_id)?'vb_has_video':'';
	echo '<div  class="vb_control_content" >';
	echo '<div  class="vb_video '.esc_attr($has_video).'" >';
 	if(!empty($video_id)){
		
		$video_attachment_url = wp_get_attachment_url($video_id);
		if(!empty($video_attachment_url)){
			$video_url = $video_attachment_url;
		}
		echo '<input type="hidden" class="vb_input_video_url" name="' .esc_attr($id). '[url]" id="vb_label_' .esc_attr($id). '[url]"  value="'.wp_kses($video_url,vb_kses()).'"  />';
		
 		echo '<video controls   src="'.esc_url($video_url).'"></video>';
	}
 	
    echo'<a class="vb_control_remove vb_video_remove"></a>';
    echo '</div>';
    echo '</div>';
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			C
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_control_image_set' ) ) {
add_action('wp_ajax_vb_control_image_set', 'vb_control_image_set');
function vb_control_image_set() { 
 
   	if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
	$post_id =!empty($_POST['post_id'])? absint(wp_unslash(filter_input( INPUT_POST, 'post_id',  FILTER_SANITIZE_NUMBER_INT ))): get_the_ID();
  	 if (!current_user_can('edit_post', $post_id) && !current_user_can('manage_options')){
 		 return;
	}
	
	
	$id=!empty($_POST['id'])?wp_unslash(filter_input( INPUT_POST, 'id', FILTER_SANITIZE_FULL_SPECIAL_CHARS )):'';
  	if(!empty($id)){
		$data=[];
 		$image_medium = wp_get_attachment_image_src($id, 'medium');
 		$image_full = wp_get_attachment_image_src($id, 'full');
		if(!empty($image_full[0])){
			$data['full']=$image_full[0];
		}else{
			$data['full']='';
		}
		
		if(!empty($image_medium[0])){
			$data['medium']=$image_medium[0];
		} else{
			$data['medium']=$data['full'];
		}
		
		
		wp_send_json_success($data);
					 
  	}
 	 
	 die('');
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																				Control Gallery
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_gallery' ) ) {
function vb_control_gallery($data='',$id='', $settings=array()) {
   echo '<a class="vb_control_add vb_gallery_add ">'.esc_html__('Add Image','visual-builder').'</a>';
	echo '<div  class="vb_control_content" >';
   echo '<div class="vb_gallery_list">';
   vb_control_gallery_set(true, $data,$id);
   echo '</div>';
   echo '</div>';
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																				Control Gallery
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_gallery_set' ) ) {
add_action('wp_ajax_vb_control_gallery_set', 'vb_control_gallery_set');
function vb_control_gallery_set($none_ajax='',$gallery=array(),$id='') { 
	if(empty($none_ajax)){
 
   	if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
	$post_id =!empty($_POST['post_id'])? absint(wp_unslash(filter_input( INPUT_POST, 'post_id',  FILTER_SANITIZE_NUMBER_INT ))): get_the_ID();
  	 if (!current_user_can('edit_post', $post_id) && !current_user_can('manage_options')){
 		 return;
	}
  
	}
	if(!empty($_POST['id']) && !empty($_POST['gallery'])){
		
 		$id=!empty($_POST['id'])?wp_unslash(filter_input( INPUT_POST, 'id', FILTER_SANITIZE_FULL_SPECIAL_CHARS )):'';
		$name=!empty($_POST['name'])?wp_unslash(filter_input( INPUT_POST, 'name', FILTER_SANITIZE_FULL_SPECIAL_CHARS )):'';
  		$gallery_array = stripslashes(vb_validate_decode_code(filter_input(INPUT_POST, 'gallery', FILTER_UNSAFE_RAW)));
		$gallery=vb_decode($gallery_array,'gl'); 
	} 
	if(!empty($id) && !empty($gallery) ){
		foreach($gallery as $key => $value):
		
		echo '<div class="vb_gallery_item" >';
		
		echo '<input  type="hidden" name="'.esc_attr($id.'['.$key.']').'" 	value="'.wp_kses($value,vb_kses()).'">'; 

		$image_medium = wp_get_attachment_image_src( $value, 'thumbnail');
		if(strpos($value,'http')!==false){
			$image_medium[0] =$value;
 		}
		if(!empty($image_medium[0])){ 
			echo '<a class="vb_gallery_remove vb_control_remove"  ></a>';
 			$img='img';
		 	 echo wp_kses("<{$img} src='{$image_medium[0]}' >",vb_kses());
		}
		echo '</div>';
		endforeach;
	}
	if(empty($none_ajax)){
	 die('');
	}
}
}
  
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																				Control Icon
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_icon' ) ) {
function vb_control_icon($data='',$id='', $settings=array()) {
	echo '<a class="vb_control_add vb_icon_add ">'.esc_html__('Choose Icon','visual-builder').'</a>';
	echo '<input type="hidden" name="' . esc_attr($id) . '" id="vb_label_'.esc_attr($id).'" value="'.esc_attr($data).'" />';
	
	$has_icon = !empty($data)?'vb_has_icon':'';
	echo '<div  class="vb_control_content" >';
	echo '<div class="vb_icon '.esc_attr($has_icon).'" >';
		echo '<a class="vb_control_remove vb_icon_remove"></a>';
		
		echo '<i class="'.esc_attr($data).'"></i>';
		if(!empty($data)){
		vb_icon_fonts();
		}
	echo '</div>';
	echo '</div>';
}
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																				Font Family
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_fontfamily' ) ) {
function vb_control_fontfamily($data='',$id='', $settings=array()) {
  	echo '<input type="text"  class="vb_fontfamily" name="'.esc_attr($id).'" id="vb_label_'.esc_attr($id).'"  placeholder="'.esc_attr(vb_isset($settings,'placeholder')).'"  value="'.esc_html($data).'" >';

}
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																				  Control Editor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_editor' ) ) {
 function vb_control_editor($data='',$id='', $settings=array()) {
	$new_key = wp_rand(0, 9999999999);
	$height= vb_empty($settings,'height');
	$media= vb_empty($settings,'media');
	echo '<div  class="vb_control_editor"  editor-id="'.  esc_attr($new_key ) .'" editor-height="'.  esc_attr($height ) .'" editor-media="'.  esc_attr($media ) .'" >';
 	 echo '<textarea name="'.esc_attr($id).'" id="vb_label_'.esc_attr($new_key).'"  >'.esc_textarea($data).'</textarea>';
	echo '</div>';
	
 
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
    																				MultiCheck
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'control_multicheck' ) ) {
 function vb_control_multicheck($data=array(),$id='', $settings=array())  {
	echo '<div class="vb_dropdown">';
 	echo '<dt>';
		echo '<a>';
 
			echo '<div class="vb_hida"  >'.esc_html__('Select','visual-builder').'</div>';
			echo  '<p class="vb_multiSel">';
 			if(isset($settings['options'])){
				foreach($settings['options'] as $key => $text) {
					$checkbox_id = $id .'['. $key .']';
					 $data_key=isset($data[$key])? $data[$key]:'';
					if ( 1 ==$data_key ){ 
			
					echo '<span checkbox-id="'.esc_attr($key).'">'.esc_html($text).'</span>';

					}
				}
			}  
				 
			echo '</p>';
			echo '</a>';
	echo '</dt>';
	
	echo '<dd>';
		echo '<div class="vb_mutliSelect">';
 			echo '<ul>';
				
				if(isset($settings['options'])){
					foreach($settings['options'] as $key => $text) {
						$checkbox_id = $id .'['. $key .']';
						 $data_key=isset($data[$key])? $data[$key]:'';
						if ( 1 ==$data_key ){$checked= 'checked="checked"'; } else{ $checked=''; }
				
						echo  '<li class="vb_checkbox vb_checkbox_primary" checkbox-id="'.esc_attr($key) .'">';
						echo '<input type="checkbox" name="' . esc_attr($checkbox_id) . '"   id="vb_label_'. esc_attr($checkbox_id) .'"  '.wp_kses($checked,vb_kses()).'  />';
						echo '<label  checkbox-id="' . esc_attr($key) . '"   for="vb_label_'. esc_attr($checkbox_id) .'"   >'. esc_attr($text) .'</label>';
						echo '</li>';
					}
				} 
			
			echo '</ul>';
		echo '</div>';
	
	echo '</dd>';
	
	echo '</div>';
 }
}


 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
    																			Mutli_Options
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_multi_options' ) ) {

function vb_control_multi_options($data=array(),$id='', $settings=array()) {
     echo '<ul class="vb_multi_control">';
    
    if (isset($settings['options'])) {
 		
        foreach ($settings['options'] as $child_id=>$child_settings) {
//			$child_settings['options'] = vb_settings_options(vb_empty($child_settings,'options'));
             $child_id_id = $id . '[' . $child_id  . ']';
             
           	echo '<li class="vb_control '.esc_attr(vb_control_class($data,$child_settings)).'" control-id="' . esc_attr($child_id_id) . '" control-type="' .esc_attr(vb_empty($child_settings,'type')).'"  '.wp_kses(vb_control_attr($data,$child_settings).' '.vb_control_style($child_settings),vb_kses()).' >';
  
			if (isset($settings['placeholder'])) {
				foreach ($settings['placeholder'] as $placeholder_id => $placeholder_settings) {
					if (!isset($child_settings['placeholder'])) {
						if ($child_id === $placeholder_id) {
							$child_settings['placeholder'] = $placeholder_settings;
						}
					}
				}
			}
  			vb_control_value($data,$child_settings);
 			
			vb_control_fold($child_settings,'child_or_fold');
			vb_control_fold($child_settings,'child_or_unfold');
			vb_control_fold($child_settings,'child_and_fold');
			vb_control_fold($child_settings,'child_and_unfold');	
			 
			
                 if (!empty($child_settings['name'])) {
                    echo '<label for="vb_label_' .esc_attr($child_id_id) . '">' .esc_html($child_settings['name']) . '</label>';
                }
            
 			$child_data= isset($data[esc_html($child_id)])?$data[esc_html($child_id)]:'';
			vb_control_type( $child_data,$child_id_id,   $child_settings);
			
			 
            echo '</li>';
        }
    }
    
    echo '</ul>';
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
    																			Control Popover
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_popover' ) ) {
function vb_control_popover($data=array(),$id='', $settings=array())  {
	
	$classes=isset($data)? ' vb_popover_show_reset ':'';
 
	echo '<div class="vb_popover_button">';
		echo '<a class="vb_popover_toggle vb_control_btn vb_icn_options '.esc_attr($classes).' "></a>';
		echo '<a class="vb_popover_reset vb_control_btn vb_icn_prev"></a>';
		echo '<div class="vb_options_data">'.wp_kses(vb_encode(vb_isset($settings,'options'),'op'),vb_kses()).'</div>';
 	echo '</div>';
	
	vb_control_popover_list($data,$id, $settings);
 }
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
    																			Control Popover Content
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_popover_list' ) ) {
function vb_control_popover_list($data=array(),$id='', $settings=array())  {
	
	 echo '<div class="vb_control_content">';
	if(!empty($data)){
		vb_control_popover_content($data,$id,$settings);
	}
	echo '</div>';

}
}
if( ! function_exists( 'vb_control_popover_content' ) ) {
function vb_control_popover_content($data=array(),$id='', $settings=array())  {
	
  	echo '<div class="vb_popover_content" >';
	if (isset($settings['options'])) {
		foreach ($settings['options'] as $child_id=>$child_settings) {
            $child_id_id = $id . '[' . $child_id  . ']';
  			$child_data= isset($data[esc_html($child_id)])?$data[esc_html($child_id)]:'';
 
			vb_control($child_data,$child_id_id, $child_settings);
		}
	}
 	echo '</div>';
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
    																			Tab
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_tab' ) ) {
function vb_control_tab($data=array(),$id='', $settings=array()) {
    echo '<a class="vb_tab_add vb_control_add ">'.esc_html__('Add Item','visual-builder').'</a>';
    echo '<div class="vb_options_data"  >'.wp_kses(vb_encode(vb_isset($settings,'options'),'op'),vb_kses()).'</div>';
		vb_control_tab_list($data,$id, $settings);
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
    																			Tab List
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_tab_list' ) ) {
function vb_control_tab_list($data=array(),$id='', $settings=array()) {
	echo '<div class="vb_control_content">';
 	if (!empty($data)) {
	foreach ($data as $child_id => $child_value) {
        $child_id_id = $id . '[' . $child_id  . ']';
  		$child_data= isset($data[esc_html($child_id)])?$data[esc_html($child_id)]:'';
		vb_control_tab_item($child_data,$child_id_id, $settings);
	}
	}
   	echo '</div>';
	
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
    																			Tab Item
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
 if( ! function_exists( 'vb_control_tab_item' ) ) {
function  vb_control_tab_item($data=array(),$id='', $settings=array()) {
    echo '<li class="vb_tab_item" tab-key="' .esc_attr($id). '">';
		echo '<ul class="vb_tab_content">';
		vb_control_multi_options($data,$id, $settings);
		echo '</ul>';
		echo '<a class="vb_tab_duplicate vb_icn_duplicate" Title="'.esc_attr__('Duplicate','visual-builder').'"></a>';
		echo '<a class="vb_tab_remove vb_icn_remove" Title="'.esc_attr__('Remove','visual-builder').'"></a>';
    echo '</li>';
 }
 }
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
    																			list
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 if( ! function_exists( 'vb_control_list' ) ) {
 function vb_control_list($data=array(),$id='', $settings=array()) {
    echo '<a class="vb_list_add vb_control_add ">'.esc_html__('Add Item','visual-builder').'</a>';
    echo '<div class="vb_options_data"  data-preview="'.wp_kses(vb_empty($settings,'preview_title'),vb_kses()).'">'.wp_kses(vb_encode(vb_isset($settings,'options'),'op'),vb_kses()).'</div>';
	echo '<div  class="vb_control_content" >';
		vb_control_list_list($data,$id, $settings);
    echo '</div>';
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
    																			Item
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
****************************************************************************pr*********************************/
if( ! function_exists( 'vb_control_list_list' ) ) {
 function vb_control_list_list($data=array(),$id='', $settings=array()) {
	echo '<div class="vb_control_content">';
if (!empty($data)) {
	foreach ($data as $child_id => $child_value) {
        $child_id_id = $id . '[' . $child_id  . ']';
  		$child_data= isset($data[esc_html($child_id)])?$data[esc_html($child_id)]:'';
 		vb_control_list_item($child_data,$child_id_id, $settings);
	}
	}
	echo '</div>';

}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
    																			Tab
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_list_item' ) ) {
function  vb_control_list_item($data=array(),$id='', $settings=array())  {
    echo '<li class="vb_list_item" list-key="' .esc_attr($id). '">';

	echo'<div class="vb_list_title">';
		echo'<span></span>';
		echo '<a class="vb_list_duplicate vb_icn_duplicate" Title="'.esc_attr__('Duplicate','visual-builder').'"></a>';
		echo'<a class="vb_list_remove vb_icn_remove" Title="'.esc_attr__('Remove','visual-builder').'"></a>';
		echo'<a class="vb_list_toggle vb_icn_bottom" Title="'.esc_attr__('Toggle','visual-builder').'"></a>';
		
		
	echo '</div>';
 
   	echo '<ul class="vb_list_content">';
		if (isset($settings['options'])) {
		foreach ($settings['options'] as $child_id=>$child_settings) {
            $child_id_id = $id . '[' . $child_id  . ']';
  			$child_data= isset($data[esc_html($child_id)])?$data[esc_html($child_id)]:'';
 
			vb_control($child_data,$child_id_id, $child_settings);
		}
		}

	echo '</ul>';
      echo '</li>';
}
}
}


 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
    																			Tab
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_control_multi_control' ) ) {
function  vb_control_multi_control($data=array(),$id='', $settings=array())  {
 
		if (isset($settings['options'])) {
		foreach ($settings['options'] as $child_id=>$child_settings) {
            $child_id_id = $id . '[' . $child_id  . ']';
  			$child_data= isset($data[esc_html($child_id)])?$data[esc_html($child_id)]:'';
 
			vb_control($child_data,$child_id_id, $child_settings);
		}
		}

 
 
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 														Global Options Array
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_control_options' ) ) {

function vb_control_options($id=false) { 
 	global $vb_control_options;
 	$control=array();
 	if(has_filter('vb_control_options')) {
		$vb_control_options = apply_filters('vb_control_options', $control);
  	}
	if(!empty($id)){
	return vb_empty($vb_control_options,$id);
	}else{
	return $vb_control_options;
	}
 }
 
}
 
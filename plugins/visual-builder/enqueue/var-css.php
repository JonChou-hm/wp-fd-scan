<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Item
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if ( !function_exists ( "vb_item_css" )){
function vb_item_css($element=false,$item_css=false ) {
	$css="";
	if(!empty($item_css)){
		$css= $element .'{'.$item_css.'}';
	}
 	return $css;	
}
} 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	vb Var
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if ( !function_exists ( "vb_var" ) ){
	function vb_var( $name = false, $data = [], $id = false, $important = false ) {
		$css = ""; 
		
		$css_important = !empty($important) ? ' !important' : '';

		if ( is_array($data) && $id !== false && !empty($data[$id]) ) {
			$value = $data[$id];
			
			$css .= $name . ':' . $value . $css_important . ';';

		} elseif ( !is_array($data) && !empty($data) ) {
			$value = $data;
			$css .= $name . ':' . $value . $css_important . ';';
		}

		return $css;	
	}
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Unit
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if ( !function_exists("vb_var_unit") ) {
function vb_var_unit($name = '', $data = [], $id = '', $unit = 'px', $important = '', $line_height = '',$em='') {
	$css = '';

	if (!isset($data[$id])) return $css;

	$value = $data[$id];
	$css_important = $important ? ' !important' : '';

	if ($line_height !== '') {
		if ($unit === 'em') $unit = '';
		if ((int)$value > 10) return $css;
	}
	if (!empty($em)) {
 		if ((int)$value > 10) $unit  ='px';
	}	
	if (strpos($value, 'var')!==false || strpos($value, 'px')!==false) {
		$unit='';;
	}
	$css = $name . ':' . esc_html($value) . $unit . $css_important . ';';
	return $css;
}
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Size
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
 if ( !function_exists ( "vb_var_size" )){
function vb_var_size( $name='',$data=[],$id='',$unit='px' ,$important='',$line_height='',$em='') {
	$css=""; 
 
 	if (!isset($data[$id])) return $css;

 	$value = $data[$id];
	$size = is_array($value) ? vb_isset($value, 'size') : $value;
	$unit = is_array($value) ? vb_empty($value, 'unit', $unit) : $unit;

	if (!is_numeric($size) && strpos($size, 'var')===false  &&  strpos($size, 'px')===false ) return $css;

	if (!empty($line_height)) {
		if ($unit === 'em') $unit = '';
		if ((int)$size > 10) return $css;
	}
	
	if (!empty($em)) {
 		if ((int)$size > 10) $unit  ='px';
	}	

	$css_important = $important ? ' !important' : '';
 	if (strpos($size, 'var')!==false || strpos($size, 'px')!==false) {
		$unit='';
	}
	$css = $name . ':' . $size . $unit . $css_important . ';';
	
	return $css;
 } 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Var 2
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if ( !function_exists ( "vb_var_2" )){
function vb_var_2( $name=false,$data=false,$id=false,$id_2=false  ) {
	$css=""; 
 
 	if(!empty($data[$id][$id_2])){
		
		$css.= $name.':'.esc_html($data[$id][$id_2]).';';
	}
 	return $css;	
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Image
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_image' ) ) {
 function vb_var_image( $data = '', $id = '' ) {
	$css = "";

	if(!empty($data[$id]) && !empty($id)){
		if (is_array($data[$id])) {
			$id_val =!empty( $data[$id]['id'])? $data[$id]['id']:'';
		} else {
			$id_val = $data[$id];
		}
			
	}else{
		if (is_array($data)) {
			$id_val = !empty($data['id'])?$data['id']:'';
		} else {
			$id_val = $data;
		}
	}
		 
	if(!empty($id_val)){
		if (strpos($id_val, 'http') !== false) {
			$image_url = $id_val;
		} else {
 			$image = wp_get_attachment_image_src($id_val, 'full');
			$image_url = !empty($image[0]) ? $image[0] : '';
		}

		if (!empty($image_url)) {
		$css .= "url('" . esc_url($image_url) . "')";
		}
	}
	return $css;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	 removeEmptyValues
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_removeEmptyValues' ) ) {
function vb_removeEmptyValues($obj) {
    $newObj = [];
    foreach ($obj as $key => $value) {
        if (!empty($value)) {
            $newObj[$key] = $value;
        }
    }
    return $newObj;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Gradient
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_gradient' ) ) {
function vb_var_gradient( $data = array(),$id='') {
    $css = '';
    if (!empty($data[$id])) {
        $gradient_color = $data[$id];
		if(is_array($gradient_color)){
        $orientation = vb_empty($gradient_color,'orientation');
        unset($gradient_color['orientation']);

        $gradient_color = vb_removeEmptyValues($gradient_color);

        if (count($gradient_color) > 1) {
            $gradientString = '';
            switch ($orientation) {
                case 'diagonal':
                    $gradientString = 'linear-gradient(-225deg, ';
                    break;
                case 'diagonal-bottom':
                    $gradientString = 'linear-gradient(45deg, ';
                    break;
                case 'vertical':
                    $gradientString = 'linear-gradient(to bottom, ';
                    break;
                case 'radial':
                    $gradientString = 'radial-gradient(circle, ';
                    break;
                default:
                    $gradientString = 'linear-gradient(to right, ';
            }

            $keys = array_keys($gradient_color);
            foreach ($keys as $i => $key) {
                $gradientString .= $gradient_color[$key];
                if ($i !== count($keys) - 1) {
                    $gradientString .= ', ';
                }
            }

            $gradientString .= ')';
            $css .= $gradientString;
         
		 } 
		
		}
    }

    return $css;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Background
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_background' ) ) {
function vb_var_background( $name='',$data='',$id='',$responsive='' ) {
	$css=""; 
	
	if(!empty($id)){
		$background = !empty($data[$id])?$data[$id]:'';
	}else{
		$background = $data;
	}
 
 
  	if(!empty($background)){
 		
		$type= vb_empty($background,'type');
		
   		if(empty($responsive)){ 
			$css.= vb_var($name.'-cr',$background,'color');
  			if(!empty($type)){
				$image='';
				if($type==='gradient'){
					$image=vb_var_gradient($background,'gradient');
 				}elseif($type==='image'){
					$image=vb_var_image($background,'image');
					$css.= vb_var($name.'-rp',$background,'repeat');
					$css.= vb_var($name.'-at',$background,'attachment');			
				}
 				if(!empty($image)){
					$css.= $name.'-img:'.$image.';';
 				} 
				 
 
			}
			$css.= vb_var($name.'-op',$background,'opacity'.$responsive);

 		}
		if(!empty($type)){
			$css.= vb_var($name.'-pos',$background,'position'.$responsive);
			$css.= vb_var($name.'-sz',$background,'size'.$responsive);
 		}
 		 
 	}
 	return $css;	
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Background Mini
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_background_mini' ) ) {
function vb_var_background_mini( $data='',$id='',$responsive='' ) {
	$css=""; 
	
	if(!empty($id)){
		$background = !empty($data[$id])?$data[$id]:'';
	}else{
		$background = $data;
	}
 
 
  	if(!empty($background)){
 		
		$type= vb_empty($background,'type');
		
   		if(empty($responsive)){ 
			$css.= vb_var('background-color',$background,'color','important');
			
  			if(!empty($type)){
				$image='';
				if($type==='gradient'){
					$image=vb_var_gradient($background,'gradient');
 				}elseif($type==='image'){
					$image=vb_var_image($background,'image');
					$css.= vb_var('background-repeat',$background,'repeat','important');
					$css.= vb_var('background-attachment',$background,'attachment','important');			
				}
 				if(!empty($image)){
					$css.= 'background-image:'.$image.' !important;';
 				} 
				 
 
			}
 
 		}
		if(!empty($type)){
			$css.= vb_var('background-position',$background,'position'.$responsive,'important');
			$css.= vb_var('background-size',$background,'size'.$responsive,'important');
 		}
 		 
 	}
 	return $css;	
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																 Background Color
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_color' ) ) {
function vb_var_color( $name='',$data='',$id='' ) {
 
	$css=""; 
	
	$background= vb_empty($data,$id);
	if(is_array($background)){
  		if(!empty($data[$id]['first'])){
		
			$color =$data[$id]['first'];
 			$gradient =vb_var_gradient($data,$id);
			if(!empty($gradient)){
				$color= vb_var_gradient($data,$id);
			}
			if(!empty($color)){
				$css.= $name.':'.$color.';';
			}
		}
  		  
 	}else{
		if(!empty($background)){
			$css.= $name.':'.$background.';';
		}		
	}
 	return $css;	
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																 Background Color
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_background_color' ) ) {
function vb_var_background_color( $name='',$data='',$id='' ) {
 
	$css=""; 
	
	$background= vb_empty($data,$id);
	if(is_array($background)){
  		if(!empty($data[$id]['first'])){
		
			$color =$data[$id]['first'];
 			$gradient =vb_var_gradient($data,$id);
			if(!empty($gradient)){
				$color= vb_var_gradient($data,$id);
 			}
			if(!empty($color)){
				$css.= $name.'-bg:'.$color.';';
			}
 		}
  		  
 	}else{
		if(!empty($background)){
			$css.= $name.'-bg:'.$background.';';
		}		
	}
 	return $css;	
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Text Gradient
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_text_gradient' ) ) {
function vb_var_text_gradient($name = '', $data = array(), $id = '') {
    $css = '';
    if (!empty($data[$id])) {
		
		if(is_array($data[$id])){
			
        $gradient_color = $data[$id];
        $orientation = vb_empty($gradient_color,'orientation');
        unset($gradient_color['orientation']);

        $gradient_color = vb_removeEmptyValues($gradient_color);

        if (count($gradient_color) > 1) {
            $gradientString = '';
            switch ($orientation) {
                case 'diagonal':
                    $gradientString = 'linear-gradient(-225deg, ';
                    break;
                case 'diagonal-bottom':
                    $gradientString = 'linear-gradient(45deg, ';
                    break;
                case 'vertical':
                    $gradientString = 'linear-gradient(to bottom, ';
                    break;
                case 'radial':
                    $gradientString = 'radial-gradient(circle, ';
                    break;
                default:
                    $gradientString = 'linear-gradient(to right, ';
            }

            $keys = array_keys($gradient_color);
            foreach ($keys as $i => $key) {
                $gradientString .= $gradient_color[$key];
                if ($i !== count($keys) - 1) {
                    $gradientString .= ', ';
                }
            }

            $gradientString .= ')';
            if (isset($gradient_color['first'])) {
                $css .= $name."-cr:".$gradient_color['first'].";";
            }
            $css .= $name."-bg-img:".$gradientString.";";
            $css .= $name."-bg-clip:text;";
            $css .= $name."-txt-fl:transparent;";
         } else {
            if (isset($gradient_color['first'])) {
                $css .= $name."-cr:".$gradient_color['first'].";";
                $css .= $name."-bg-img:none;";
                $css .= $name."-bg-clip:none;";
                $css .= $name."-txt-fl:none;";
             }
        }
		}else{
                $css .= $name.'-cr:'.$data[$id].';';
			
		}
    }

    return $css;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																Border Block
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_border_block' ) ) {
function vb_var_border_block($name='',$data='',$id='') {

		$css="";
	if(!empty($data[$id])){
		$border =$data[$id];
 		if(!empty($border['width'])){
			$width =$border['width'];
			$block_start= vb_isset($width,'block_start');
			$block_end= vb_isset($width,'block_end');
			$inline_start= vb_isset($width,'inline_start');
			$inline_end= vb_isset($width,'inline_end');
  
 			if(
			 	is_numeric($block_start) ||
				is_numeric($block_end) || 
			 	is_numeric($inline_start) || 
			 	is_numeric($inline_end)
   			){
				$unit = vb_empty($width,'unit','px');
 				$css.= is_numeric($block_start) ? $name.'-br-bl-st-wt:'.$block_start.$unit.';' : '';
				$css.= is_numeric($block_end) ? $name.'-br-bl-en-wt:'.$block_end.$unit.';' : '';
				$css.= is_numeric($inline_start) ? $name.'-br-in-st-wt:'.$inline_start.$unit.';' : '';
 				$css.= is_numeric($inline_end) ? $name.'-br-in-en-wt:'.$inline_end.$unit.';' : '';
				
			 
				
				 
   				$css.=vb_empty($border,'style') ?  $name.'-br-st:'.$border['style'].';' :'';	
  				$css.=vb_empty($border,'color') ?  $name.'-br-cr:'.$border['color'].';' : '';	
 			 
		 
			} 
		}
	}
	return $css;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Border
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_border' ) ) {
function vb_var_border($name='',$data='',$id='') {

		$css="";
	if(!empty($data[$id])){
		$border =$data[$id];
 		if(!empty($border['width'])){
			$width =$border['width'];
			$top= vb_isset($width,'block_start');
			$bottom= vb_isset($width,'block_end');
			$left= vb_isset($width,'inline_start');
			$right= vb_isset($width,'inline_end');
  
 			if(
			 	is_numeric($top) ||
				is_numeric($bottom) || 
			 	is_numeric($left) || 
			 	is_numeric($right)
   			){
 
 				$unit = vb_empty($width,'unit','px');
				$top =  is_numeric($top) ? $top.$unit.'' : '0px';
				$left =  is_numeric($left) ? $left.$unit.'' : '0px';
				$bottom =  is_numeric($bottom) ? $bottom.$unit.'' : '0px';
				$right =   is_numeric($right) ? $right.$unit.'' : '0px';
				if(is_rtl()){
					$width_css=$top.' '.$left.' '.$bottom.' '.$right;
 				}else{
					$width_css=$top.' '.$right.' '.$bottom.' '.$left;
 				}
				$css.= $name.'-br-wt:'.$width_css.';';
   				$css.=vb_empty($border,'style') ?  $name.'-br-st:'.$border['style'].';' :$name.'-br-st:solid;';
				$color = vb_empty($border,'color');
				$global_color=['var(--vb-global-primary-bg)','var(--vb-global-primary-hv-bg)','var(--vb-global-primary-hv-bg)'];

 				if(is_array($color)){
					
					if(vb_var_gradient($border,'color')){
						$css.= $name.'-br-cr:transparent;';
						$css.=$name.'-br-bg:'.vb_var_gradient($border,'color').';';
  					}elseif(in_array(vb_empty($color,'first'),$global_color)){
						$css.= $name.'-br-cr:transparent;';
						$css.=$name.'-br-bg:'.$color['first'].';';
 					}else{
  						$css.=vb_empty($color,'first') ?  $name.'-br-cr:'.$color['first'].';' : '';
						$css.= $name.'-br-cr:none;';
 					} 
					
 				}else{
  					$css.=$name.'-br-bg:none;';	
   					$css.=vb_empty($border,'color') ?  $name.'-br-cr:'.$border['color'].';' : '';
					
				}
  				
				
				
				
 				
				
					
   			 	 
		 
			} 
		}
	}
	return $css;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Between Border
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_between_border' ) ) {
function vb_var_between_border($name='',$data='',$id='') {

		$css="";
	if(!empty($data[$id])){
		$border =$data[$id];
 		if(isset($border['width'])){
				$width =$border['width']; 
 				if(is_numeric($width)) {
 					$css.= $name.'-br-wt:'.$width.'px;';
					if(!empty($width)){
						$css.= $name.'-gap:2;';
						$css.=$name.'-ofw:hidden;';
						$css.=$name.'-display:inline-block;';
 					}else{
						$css.= $name.'-ofw:visible;';
						$css.=$name.'-display:none;';
						$css.= $name.'-gap:1;';
 					}
				 
   				$css.=vb_empty($border,'style') ?  $name.'-br-st:'.$border['style'].';' :$name.'-br-st:solid;';	
  				$css.=vb_empty($border,'color') ?  $name.'-br-cr:'.$border['color'].';' : '';	
				}
		 
			
		}
	}
	return $css;
}
}
 


/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			border mini
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_border_mini' ) ) {
function vb_var_border_mini($name='',$data='',$id='') {

		$css="";
	if(!empty($data[$id])){
		$border =$data[$id];
 		if(isset($border['width'])){
				$width =$border['width']; 
 				if(is_numeric($width)) {
 					$css.= $name.'-br-wt:'.$width.'px;';
					$css.=vb_empty($border,'style') ?  $name.'-br-st:'.$border['style'].';' :$name.'-br-st:solid;';	
					$css.=vb_var_color($name.'-br-cr',$border,'color');
					
  				}
		 
			
		}
	}
	return $css;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			 box shadow
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_box_shadow' ) ) {
function vb_var_box_shadow($name='', $data='',$id='',$inset='') {
	$css="";
	if(!empty($data[$id])){
		$shadow=$data[$id];
	
		$horizontal= vb_isset($shadow,'horizontal');
		$vertical=vb_isset($shadow,'vertical');
		$blur= vb_isset($shadow,'blur');
		$spread= vb_isset($shadow,'spread'); 
		if(
			is_numeric($horizontal) || 
			is_numeric($vertical) || 
			is_numeric($blur) || 
			is_numeric($spread)
		){
			$unit = 'px';
			$horizontal = is_numeric($horizontal) ?  $horizontal.$unit.' ': '0px ';
			$vertical = is_numeric($vertical) ?  $vertical.$unit.' ' : '0px ';
			$blur = is_numeric($blur)  ?  $blur.$unit.' ' : '0px ';
			$spread = is_numeric($spread) ?  $spread.$unit.' ' : '0px ';		
			$color = vb_empty($shadow,'color');	
			$position =vb_empty($shadow,'position') || !empty($inset) ? 'inset' : '';
			$position_inset =vb_empty($position) ? '-inset' : '';
			$css.= $name.'-sd:'.$horizontal.$vertical.$blur.$spread.' '.$color.' '.$position.';';
		}
	
	}
	return $css;	
		
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	 border radius
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_border_radius' ) ) {
function vb_var_border_radius($name='', $data='',$id='') {
	  
	$css ='';
	if(!empty($data[$id])){

		$redius=$data[$id];
		
		$top_left= vb_isset($redius,'top_left');
		$top_right=vb_isset($redius,'top_right');
		$bottom_right= vb_isset($redius,'bottom_right');
		$bottom_left= vb_isset($redius,'bottom_left'); 
		if(
			is_numeric($top_left) || 
			is_numeric($top_right) || 
			is_numeric($bottom_right) || 
			is_numeric($bottom_left)
		){
	
		 
			$unit = vb_empty($redius,'unit','px');
			$top_left = is_numeric($top_left) ? $top_left.$unit: '0px';
			$top_right = is_numeric($top_right) ? $top_right.$unit : '0px';
			$bottom_right = is_numeric($bottom_right) ? $bottom_right.$unit : '0px';
			$bottom_left = is_numeric($bottom_left) ? $bottom_left.$unit : '0px';	
					
			if(is_rtl()){
				$css.= $name.'-rd:'.$top_right.' '.$top_left.' '.$bottom_left.' '.$bottom_right.';';
			}else{
				$css.= $name.'-rd:'.$top_left.' '.$top_right.' '.$bottom_right.' '.$bottom_left.';';
			}
		}
	}

	return $css;
 }
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		radius block
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_border_radius_block' ) ) {
function vb_var_border_radius_block($name='', $data='', $id='',$filp='') {
	$css = '';

	if( ! empty($data[$id]) ) {
 
		$radius = $data[$id];
		$unit = vb_empty($radius, 'unit', 'px');
		$top='top';
		$bottom='bottom';
		$right='right';
		$left='left';
		
		if(!empty($filp)){
			$top='bottom';
			$bottom='top';	
		}
 		if(is_rtl()){
			$left='right';
			$right='left';	
		}
		 
		$array=array(
				$top.'_'.$left		=>'tl',
				$top.'_'.$right		=>'tr',
				$bottom.'_'.$left	=>'bl',
				$bottom.'_'.$right	=>'br',
		);
		 
		foreach($array  as $key => $corner ) {
				$value = vb_isset($radius, $key);
  				if( is_numeric($value) ) {
					$value .= $unit;
				} elseif( strpos($value, 'var') === false && strpos($value, 'px') === false ) {
					$value = '0px';
				}

				$css .= $name.'-rd-'.$corner.':'.$value.';';
			}
		}

		return $css;
	}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		padding block
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_padding_block' ) ) {
function vb_var_padding_block($name='', $data='',$id='') {
	 
	 
	$css="";
	if(!empty($data[$id])){
		$padding=$data[$id];
		$block_start= vb_isset($padding,'block_start');
		$block_end= vb_isset($padding,'block_end');
		$inline_start=vb_isset($padding,'inline_start');		
		$inline_end= vb_isset($padding,'inline_end');
			
	 if(
			is_numeric($block_start) ||  strpos($block_start, 'var')===false || strpos($block_start, 'px')===false ||
			is_numeric($inline_start) ||  strpos($inline_start, 'var')===false || strpos($inline_start, 'px')===false || 
			is_numeric($block_end) ||  strpos($block_end, 'var')===false || strpos($block_end, 'px')===false ||
			is_numeric($inline_end) ||  strpos($inline_end, 'var')===false || strpos($inline_end, 'px')===false 
				
		){ 
	 
			$unit = vb_empty($padding,'unit','px');
	
			if( strpos($block_start, 'var')!==false || strpos($block_start, 'px')!==false){
  				$css.=  $name.'-bl-st:'.$block_start.';';
			}else{
  				$css.= is_numeric($block_start) ? $name.'-bl-st:'.$block_start.$unit.';' :  $name.'-bl-st:0px;';
			}
			
			if( strpos($block_end, 'var')!==false || strpos($block_end, 'px')!==false){
  				$css.=  $name.'-bl-en:'.$block_end.';';
			}else{
 				$css.= is_numeric($block_end) ? $name.'-bl-en:'.$block_end.$unit.';' :   $name.'-bl-en:0px;';
			}
			
			if( strpos($inline_start, 'var')!==false || strpos($inline_start, 'px')!==false){
  				$css.=   $name.'-in-st:'.$inline_start.';';
			}else{
 				$css.= is_numeric($inline_start) ? $name.'-in-st:'.$inline_start.$unit.';' :   $name.'-in-st:0px;';	
			}
			
			if( strpos($inline_end, 'var')!==false || strpos($inline_end, 'px')!==false){
  				$css.=   $name.'-in-en:'.$inline_end.';';
			}else{
 				$css.= is_numeric($inline_end) ? $name.'-in-en:'.$inline_end.$unit.';' :   $name.'-in-en:0px;';
			}
				 
		 	} 
		}
 
	return $css;
 }
 }
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		 padding
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_padding' ) ) {
 function vb_var_padding($name='', $data='',$id='',$unit='px') {
  	$css="";
	if(!empty($data[$id])){
		$padding=$data[$id];
		$size= vb_isset($padding,'size');
		
		$top= vb_isset($padding,'block_start');
		$bottom= vb_isset($padding,'block_end');
		$left=vb_isset($padding,'inline_start');		
		$right= vb_isset($padding,'inline_end');
 		if(is_numeric($size)){
			
			$unit = vb_empty($padding,'unit','px');
			$size = is_numeric($size) ? $size.$unit.'' : '0px';
 			$css.= $name.':'.$size.';';
			
		}else if (strpos($size, 'var')!==false || strpos($size, 'px')!==false) {
			
 			$css.= $name.':'.$size.';';
			
		}else if(
			is_numeric($top) || strpos($top, 'var')!==false || strpos($top, 'px')!==false ||
			is_numeric($left) ||   strpos($left, 'var')!==false || strpos($left, 'px')!==false ||
			is_numeric($bottom) || strpos($bottom, 'var')!==false || strpos($bottom, 'px')!==false ||
			is_numeric($right) ||  strpos($right, 'var')!==false || strpos($right, 'px')!==false 
				
		){ 
 			$unit = vb_empty($padding,'unit',$unit);
			if( strpos($top, 'var')===false && strpos($top, 'px')===false){
				$top =  is_numeric($top) ? $top.$unit.'' : '0px';
			}
 			
			if( strpos($left, 'var')===false && strpos($left, 'px')===false){
 				$left =  is_numeric($left) ? $left.$unit.'' : '0px';
			}
 			if( strpos($bottom, 'var')===false && strpos($bottom, 'px')===false){
 
 				$bottom =  is_numeric($bottom) ? $bottom.$unit.'' : '0px';
			}
			
			if( strpos($right, 'var')===false && strpos($right, 'px')===false){
 				$right = is_numeric($right) ? $right.$unit.'' : '0px';
			}
			if(is_rtl()){
 				$css.= $name.':'.$top.' '.$left.' '.$bottom.' '.$right.';';
			}else{
				$css.= $name.':'.$top.' '.$right.' '.$bottom.' '.$left.';';
	
			}
		 } 
	}
 
	return $css;
 }
 }
 
 
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		 padding
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_padding_space' ) ) {
 function vb_var_padding_space($name='', $data='',$id='') {
  	$css="";
	if(!empty($data[$id])){
		$padding=$data[$id];
		$top= vb_isset($padding,'block_start');
		$bottom= vb_isset($padding,'block_end');
		$left=vb_isset($padding,'inline_start');		
		$right= vb_isset($padding,'inline_end');
 
		$top =  !empty($top) ? $top.'' : '0px';
		$left =  !empty($left) ? $left.'' : '0px';
		$bottom = !empty($bottom) ? $bottom.'' : '0px';
		$right =   !empty($right) ? $right.'' : '0px';
		$css.= $name.':'.$top.' '.$right.' '.$bottom.' '.$left.';';
		 
	}
 
	return $css;
 }
 }
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			 gap
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_gap' ) ) {
function vb_var_gap($name='', $data='',$id='') {
	 
	$css="";
	if(!empty($data[$id])){
		$gap=$data[$id];
		$column= vb_isset($gap,'column');
		$row=vb_isset($gap,'row');
 			
	 	if(
			is_numeric($column) ||
			is_numeric($row)  
 				
		){ 
	 
			$unit =  'px';
 			$css.= is_numeric($column) ? $name.'-col-gap:'.$column.$unit.';' :$name.'-col-gap:0px;';
 			$css.= is_numeric($row) ? $name.'-row-gap:'.$row.$unit.';' : $name.'-row-gap:0px;';
   				 
 		 	} 
		}
 
	return $css;
 }
 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		 between
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_between' ) ) {
function vb_var_between( $data=false,$responsive=''  ) {
	$css=""; 
	$between= vb_isset($data,'between'.$responsive);
	
  	if(is_numeric($between)){
 		$css.='--vb-gap:'.$between.'px;';
  	}
 	return $css;	
} 
}


/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		 Title Aglin
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_title_align' ) ) {
function vb_var_title_align( $name='',$data=array(),$id=''   ) {
	$css=""; 
	
	/*
	$algin= vb_isset($data,$id);
	
	if($algin=='start'){
		$css.=$name.'-ag-main:none;';
		$css.=$name.'-ag-tabs:""';
		$css.=$name.'-ag-start:none;';
		$css.=$name.'-ag-end:inline-block;';
		$css.=$name.'-ag-wt:auto;';
		$css.=$name.'-ag:start;';
 		
 	}elseif($algin=='center'){
		$css.=$name.'-ag-main:none;';
		$css.=$name.'-ag-tabs:""';
		$css.=$name.'-ag-start:inline-block;';
		$css.=$name.'-ag-end:inline-block;';
		$css.=$name.'-ag-wt:100%;';
		$css.=$name.'-ag:center;';
  	}elseif($algin=='end'){
		$css.=$name.'-ag-main:none;';
		$css.=$name.'-ag-tabs:""';
		$css.=$name.'-ag-start:none;';
		$css.=$name.'-ag-end:inline-block;';
		$css.=$name.'-ag-wt:auto;';
		$css.=$name.'-ag:center;';
	} elseif($algin=='space-between'){
		$css.=$name.'-ag-main:none;';
		$css.=$name.'-ag-tabs:""';
		$css.=$name.'-ag-start:none;';
		$css.=$name.'-ag-end:inline-block;';
		$css.=$name.'-ag-wt:auto;';
		$css.=$name.'-ag:center;';
 	}
	*/ 
 	return $css;	
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		 Title Aglin
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_title_align' ) ) {
function vb_var_title_align( $name='',$data=array(),$id=''   ) {
	$css=""; 
	$algin= vb_isset($data,$id);
    if($algin=='start'){
		$css.=$name.'-start:none;';
		$css.=$name.'-center:none;';
		$css.=$name.'-end:inline-block;';
 	}elseif($algin=='center'){
		$css.=$name.'-start:inline-block;';
		$css.=$name.'-center:none;';
		$css.=$name.'-end:inline-block;';
 	}elseif($algin=='end'){
		$css.=$name.'-start:inline-block;';
		$css.=$name.'-center:none;';
		$css.=$name.'-end:none;';
	} elseif($algin=='space-between'){
		$css.=$name.'-start:none;';
		$css.=$name.'-center:inline-block;';
		$css.=$name.'-end:none;';
 	}
	 
 	return $css;	
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		 Align Between
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_align_between' ) ) {
function vb_var_align_between( $name='',$data=array(),$id=''   ) {
	$css=""; 
	$algin= vb_isset($data,$id);
    if($algin=='start'){
		$css.=$name.'-ag:start;';
		$css.=$name.'-wt:auto;';
  	}elseif($algin=='center'){
		$css.=$name.'-ag:center;';
		$css.=$name.'-wt:auto;';
 	}elseif($algin=='end'){
		$css.=$name.'-ag:end;';
		$css.=$name.'-wt:auto;';
	} elseif($algin=='space-between'){
		$css.=$name.'-ag:space-between;';
		$css.=$name.'-wt:100%;';
 	}
	 
 	return $css;	
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		 Align Between
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_align_display' ) ) {
function vb_var_align_display( $name='',$data=array(),$id='' ) {
	$css=""; 
	$algin= vb_isset($data,$id);
	if($algin==='space-between'){
		$css.=$name.'-display:inline-flex;'; 
	}elseif($algin=='start' || $algin=='center' || $algin=='end'){
		$css.=$name.'-display:contents;'; 
	}
	 
 	return $css;	
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		 Flex Direction
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_flex_direction' ) ) {
function vb_var_flex_direction( $name='',$data=array(),$id='',$responsive ='') {
	$css=""; 
	$direction= vb_isset($data,$id.'_flex_direction'.$responsive );
	$align= vb_isset($data,$id.'_align'.$responsive,'start');
	if($direction=='row'){
		$css.=$name.'-flex-dir:row;';
   		$css.=$name.'-ju-cn:'.$align.';';
 		$css.=$name.'-ag-cn:center;';
 		$css.=$name.'-flex-wt:var(--flex-wt,auto);';
  	}elseif($direction=='column'){ 
		$css.=$name.'-flex-dir:column;';
  		$css.=$name.'-ag-cn:'.$align.';';
 		$css.=$name.'-flex-wt:100%;';
 	} 
	 
 	return $css;	
} 
}

 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		 Flex Direction
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_direction' ) ) {
function vb_var_direction( $name='',$data=array(),$id='',$responsive ='') {
	$css=""; 
	$direction= vb_isset($data,$id.'_direction'.$responsive );
 	if($direction=='row'){
		$css.=$name.'-dir:row;';
   		$css.=$name.'-ju-cn:var('.$name.'-hor)';
 		$css.=$name.'-ag-cn:var('.$name.'-ver)';
		
   	}elseif($direction=='column'){ 
		$css.=$name.'-dir:column;';
   		$css.=$name.'-ju-cn:var('.$name.'-ver)';
 		$css.=$name.'-ag-cn:var('.$name.'-hor)';
		
 	}  elseif($direction=='row-reverse'){ 
		$css.=$name.'-dir:row-reverse;';
   		$css.=$name.'-ju-cn:var('.$name.'-hor)';
 		$css.=$name.'-ag-cn:var('.$name.'-ver)';
		
 	} elseif($direction=='column-reverse'){ 
		$css.=$name.'-dir:column-reverse;';
   		$css.=$name.'-ju-cn:var('.$name.'-ver)';
 		$css.=$name.'-ag-cn:var('.$name.'-hor)';
 	} 
	 
 	return $css;	
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		 Flex Direction
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_direction_align' ) ) {
function vb_var_direction_align( $name='',$name_align='',$name_align_vertical='',$data=array(),$id='',$responsive ='') {
	$css=""; 
	$direction= vb_isset($data,$id.'_direction'.$responsive );
 	if($direction=='row'){
		$css.=$name.'-dir:row;';
   		$css.=$name.'-ju-cn:'.$name_align.';';
 		$css.=$name.'-ag-cn:'.$name_align_vertical.';';
		
   	}elseif($direction=='column'){ 
		$css.=$name.'-dir:column;';
   		$css.=$name.'-ju-cn:'.$name_align_vertical.';';
 		$css.=$name.'-ag-cn:'.$name_align.';';
		
 	}  elseif($direction=='row-reverse'){ 
		$css.=$name.'-dir:row-reverse;';
   		$css.=$name.'-ju-cn:'.$name_align.';';
 		$css.=$name.'-ag-cn:'.$name_align_vertical.';';
		
 	} elseif($direction=='column-reverse'){ 
		$css.=$name.'-dir:column-reverse;';
   		$css.=$name.'-ju-cn:'.$name_align_vertical.';';
 		$css.=$name.'-ag-cn:'.$name_align.';';
 	} 
	 
 	return $css;	
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		 animation
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_animation' ) ) {
function vb_var_animation($name='',$data='',$id='') {
	 
 	$css="";
	if(!empty($data[$id])){
		$animation=$data[$id];
 		switch ($animation) {
			case 'none':
				$css.=$name.'-op:1;'.$name.'-tf:none;';
			break;
			case 'fade':
				$css.=$name.'-op:0;'.$name.'-tf:none;';
			break;
			
			case 'fade-up':
			    $css.=$name.'-op:0;'.$name.'-tf:translate3d(0,-100px,0);';
			break;
			case 'fade-down':
			    $css.=$name.'-op:0;'.$name.'-tf:translate3d(0,100px,0);';
			break;
 
			case 'fade-left':
			    $css.=$name.'-op:0;'.$name.'-tf:translate3d(-100px,0,0);';
			break;
			case 'fade-right':
			    $css.=$name.'-op:0;'.$name.'-tf:translate3d(100px,0,0);';
			break;
			case 'flip-up':
			    $css.=$name.'-op:1;'.$name.'-tf:  rotateX(-100deg);';
			break;
			case 'flip-down':
			    $css.=$name.'-op:1;'.$name.'-tf: rotateX(100deg);';
			break;
			
			case 'flip-left':
			    $css.=$name.'-op:1;'.$name.'-tf: rotateY(-100deg);';
			break;
			case 'flip-right':
			    $css.=$name.'-op:1;'.$name.'-tf:rotateY(100deg);';
			break;
 
			case 'slide-up':
			    $css.=$name.'-op:1;'.$name.'-tf:translate3d(0,-100%,0);';
			break;
		 
			case 'slide-down':
			    $css.=$name.'-op:1;'.$name.'-tf:translate3d(0,100%,0);;';
			break;
			case 'slide-left':
			    $css.=$name.'-op:1;'.$name.'-tf:translate3d(-100%,0,0);';
			break;
			case 'slide-right':
			    $css.=$name.'-op:1;'.$name.'-tf:translate3d(100%,0,0);';
			break;
 
		 
			case 'zoom-in':
			    $css.=$name.'-op:1;'.$name.'-tf: scale(.6);';
			break;
			case 'zoom-in-up':
			    $css.=$name.'-op:1;'.$name.'-tf:translate3d(0,-100px,0) scale(.6);';
			break;
			case 'zoom-in-down':
			    $css.=$name.'-op:1;'.$name.'-tf:translate3d(0,100px,0) scale(.6);';
			break;
			case 'zoom-in-left':
			    $css.=$name.'-op:1;'.$name.'-tf:translate3d(-100px,0,0) scale(.6);';
			break;
			case 'zoom-in-right':
			    $css.=$name.'-op:1;'.$name.'-tf:translate3d(100px,0,0) scale(.6);';
			break;
 
			case 'zoom-out':
			    $css.=$name.'-op:1;'.$name.'-tf:scale(1.2);';
			break;
			case 'zoom-out-up':
			    $css.=$name.'-op:1;'.$name.'-tf:translate3d(0,-100px,0) scale(1.2);';
			break;
			case 'zoom-out-down':
			    $css.=$name.'-op:1;'.$name.'-tf:translate3d(0,100px,0) scale(1.2);';
			break;
			case 'zoom-out-left':
			    $css.=$name.'-op:1;'.$name.'-tf:translate3d(-100px,0,0) scale(1.2);';
			break;
			case 'zoom-out-right':
			    $css.=$name.'-op:1;'.$name.'-tf:translate3d(100px,0,0) scale(1.2);';
			break;
 		} 
  	}
 	return $css;
 }
 }
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		 text stroke
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_text_stroke' ) ) {
  function vb_var_text_stroke($name='',$data='',$id='') {
	$css="";
	if(!empty($data[$id])){
		$stroke =$data[$id];
		$size=vb_isset($stroke,'size');
   		if(
			is_numeric($size) 
 		){
			$unit ='px';
			$size =is_numeric($size) ?  $size.$unit: '0px';
  			$color = vb_isset($stroke,'color');	
 			$css.= $name.'-txt-st:calc(var(--vb-icon-st,0px) + '.$size.') '.$color.';';
 		}
	}
	return $css;	
		
}}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			 text_shadow
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_text_shadow' ) ) {
  function vb_var_text_shadow($name='',$data='',$id='') {
	$css="";
	if(!empty($data[$id])){
		$shadow =$data[$id];
		
		$horizontal= vb_isset($shadow,'horizontal');
		$vertical=vb_isset($shadow,'vertical');
		$blur= vb_isset($shadow,'blur');
 		if(
			is_numeric($horizontal) || 
			is_numeric($vertical) || 
			is_numeric($blur)  
 		){
			$unit =   'px';
			$horizontal =is_numeric($horizontal) ?  $horizontal.$unit: '0px';
			$vertical = is_numeric($vertical) ?  $vertical.$unit : '0px';
			$blur = is_numeric($blur)  ?  $blur.$unit: '0px';
 
  			$color = vb_isset($shadow,'color');	
			
 			$css.= $name.'-txt-sd:'.$horizontal.' '.$vertical.' '.$blur.' '.$color.';';
			
		}
	}
	return $css;	
		
}}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			 style fontfamily
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_style_fontfamily' ) ) {
  function vb_style_fontfamily($style=array(),$data='',$id='',$id_2='') {
	  
 	$data_id = !empty($data[$id])?$data[$id]:'';
 	if(is_array($data_id)){
 		 $font_family = !empty($data[$id][$id_2])?$data[$id][$id_2]:'';
   
	}else{
		$font_family = $data_id;
  
	}
	
 	if(!empty($font_family)){
		$font_family = str_replace(' ', '+', $font_family);
		$style['google-font-'.$font_family]='https://fonts.googleapis.com/css?family='.$font_family.'&display=swap';
	}
   
	return $style;	
		
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			 icon fontfamily
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_icon_fontfamily' ) ) {
function vb_icon_fontfamily($style =array(),$data='',$id='') {
	global $preview;
 
	 if( !empty($preview)){
		 
 	if( !empty($id)){
		$data_id= !empty($data[$id])?$data[$id]:'';
	}else{
		$data_id=$data;
	}
	
	if(!empty($data_id)){
	$icon = vb_icon_return($data_id,true);
 	$fonts =vb_icon_fonts();
 

	foreach ($fonts as $prefix => $name) {
		if (strpos($icon, $prefix.'-') !== false) {
			$style[$prefix] = VISUALBUILDER_DIR . 'assets/css/icon/' . $name . '.css';
 		}
	}
 	}
	}
	 
 	return $style;
 
}
} 



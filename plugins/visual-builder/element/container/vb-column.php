<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Column Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_column_options' ) ) {
add_filter('vb_element_options', 'vb_column_options');
function vb_column_options($global) {
 	
	$global['column'] = 
	[
		'name'					=> 	esc_html__('Column','visual-builder'),
		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/column.png',
		'container'				=>  true,
		'type'					=>  'container',
		
 		'group'				=>__( 'Container', 'visual-builder' ), 
		
   	]; 
  
 	$option=[];
	foreach (vb_repsonsive_array() as $id =>$responsive) {
  	$option['column'.$id]=
	[	
 		"type"					=> "radio_image",
 		"max"					=> '100',
  		"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
		"full_width"			=> 	 true,
		"column_width"		=> 	 '120px',
		"column_400"			=> 	 '3',
		"column_500"			=> 	 '4',
		"column_700"			=> 	 '5',
		"column_900"			=> 	 '8',
		"column_1200"			=> 	'10',
 		
   		"value_set"				=> 	 'width'.$id,
		"responsive" 			=> $responsive,
		"options" 				=>  array(
										array(
											'id'	=>'100',
											'name'	=> __('1/1','visual-builder'),
											'img'	=> VISUALBUILDER_DIR.'framework/assets/image/column/1.jpg'
										),
										array(
											'id'	=>'75',
											'name'	=> __('3/4','visual-builder'),
											'img'	=> VISUALBUILDER_DIR.'framework/assets/image/column/3-4.jpg'
										),
 										array(
											'id'	=>'66.661',
											'name'	=> __('2/3','visual-builder'),
											'img'	=> VISUALBUILDER_DIR.'framework/assets/image/column/2-3.jpg'
										),
 										array(
											'id'	=>'60',
											'name'	=> __('3/5','visual-builder'),
											'img'	=> VISUALBUILDER_DIR.'framework/assets/image/column/3-5.jpg'
										),
 										array(
											'id'	=>'50',
											'name'	=> __('1/2','visual-builder'),
											'img'	=> VISUALBUILDER_DIR.'framework/assets/image/column/1-2.jpg'
										),
 										array(
											'id'	=>'40',
											'name'	=> __('2/5','visual-builder'),
											'img'	=> VISUALBUILDER_DIR.'framework/assets/image/column/2-5.jpg'
										),
 										array(
											'id'	=>'33.331',
											'name'	=> __('1/3','visual-builder'),
											'img'	=> VISUALBUILDER_DIR.'framework/assets/image/column/1-3.jpg'
										),
 										array(
											'id'	=>'25',
											'name'	=> __('1/4','visual-builder'),
											'img'	=> VISUALBUILDER_DIR.'framework/assets/image/column/1-4.jpg'
										),
 										array(
											'id'	=>'20',
											'name'	=> __('1/5','visual-builder'),
											'img'	=> VISUALBUILDER_DIR.'framework/assets/image/column/1-5.jpg'
										),
 										array(
											'id'	=>'16.661',
											'name'	=> __('1/6','visual-builder'),
											'img'	=> VISUALBUILDER_DIR.'framework/assets/image/column/1-6.jpg'
										),
									
																											
   								), 
    ];  
   	$css_preview=$responsive=='tablet'?'--vb-el-tab-col':'--vb-el-col';
   	$css_preview=$responsive=='mobile'?'--vb-el-mob-col':$css_preview;
 	$option['width'.$id]=
	[
 		"name"					=> __('Width','visual-builder'),
		"type"					=> "number",
 		"unit"					=> '%',
		"range"					=> true,
		"max"					=> '100',
 		"css_preview" 			=> $css_preview,
  		"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
		"responsive" 			=> $responsive,
		"default"				=> "100",
     ];  
 	}
 	$option['layout_height'] =
	[
		"name"					=> __( 'Layout Height', 'visual-builder' ),
		"type"					=> "radio",
  		"group" 				=> __( 'Layout', 'visual-builder' ),
		"preview"				=> true,
		"options" 				=>  array(
										""			=> __( 'Full Height', 'visual-builder' ),
										"custom"	=> __( 'Custom Height', 'visual-builder' ),
  								),
	 ];	
			
 	foreach (vb_repsonsive_array() as $id =>$responsive) {
 	$option['min_height'. $id]= 
	[
		"name"					=> __('Min Height','visual-builder'),
		"type"					=> "size",
		"unit"					=> array(''=>'px','%'=>'%'),
		"range"					=> true,
		"max"					=> '1500',
		"range_%"				=> true,
		"max_%"					=> '100',		
		"responsive"			=> $responsive,
 		"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
		"or_fold"				=> "layout_height",
	]; 
	} 
	
	$option['items']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "items", 
  		"group"					=> __('Layout','visual-builder'),
 	];	  
	 	global $element_id;
  
	 $element_id='column';
		 	global $element_id;
 
   	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  		
    
	$global['column']['options']=$option;
     return $global;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Column Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_column_config' ) ) {
add_filter('vb_element_column', 'vb_column_config');
function  vb_column_config( $args=array() ) {
	extract(vb_extract($args)); 
    ?>
  	<div class="vb-container <?php echo esc_attr($container_class);?>">
 	<?php vb_config_list($args);?>
	</div>
 	<?php
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Column Class
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_column_class' ) ) {
add_filter('vb_element_class_column', 'vb_column_class');
function  vb_column_class( $args=array() ) {
	extract(vb_extract($args));
   	$content_height_calss=vb_empty($data,'layout_height')?' vb-column-height-custom':'';	
   	$class = array(
		'vb-column',
  		$content_height_calss,
		vb_element_items_class($data),
	); 
 	return $class;
}
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		column Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_column_css' ) ) {
add_filter('vb_element_css_column', 'vb_column_css');
function vb_column_css( $args=array() ) {
	extract(vb_extract($args));
	$wrapper=$wrapper.' .vb-el-'.$key.'';
	$css='';
	$item_css='';
	$item_css.=vb_var_unit('--vb-col-wt',$data,'width'.$responsive,'%');
	if(vb_empty($data,'layout_height')){
  		$item_css.=vb_var_size('--vb-col-min-ht',$data,'min_height'.$responsive,'px'); 
	}
	$item_css.=vb_var_items($data,$responsive);
	
  	$css.=vb_item_css($wrapper,$item_css); 
   
	return $css; 
} 
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		column JS
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_column' ) ) {
add_action('vb_preview_main_element','vb_preview_column');
function vb_preview_column() {
	?>
	<script type="text/javascript" >
	
		vb_preview_element['column'] =function($object_args){
			var $args =Object.assign({}, $object_args);

			var html ='<div class="vb-container '+$args.container_class+'">';
				 html+=jQuery().vb_config_list($args);
				html+='</div>'
				return html;
		}; 
		
		vb_preview_element_css['column'] =function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper =$args.wrapper;
			var $data =$args.data;
			var $responsive =$args.responsive;
 			$wrapper=$wrapper+' .vb-el-'+$key;

			var $css='';
 			var $item_css=''; 
 			$item_css+=vb_var_unit('--vb-col-wt',$data,'width'+$responsive,'%');
			if(vb_isset($data['layout_height'])){
				$item_css+=vb_var_size('--vb-col-min-ht',$data,'min_height'+$responsive,'px');
			}
  			$item_css+=vb_var_items($data);
			
   			$css+=vb_item_css($wrapper,$item_css);
						
			return vb_isset($css);   
		}; 
		
		vb_preview_element_js['column'] =function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+'');
  			var $data =$args.data;
 		 
			$wrapper.vb_add_class(
 				$data,
				'layout_height',
				'vb-column-height-custom',
				'vb-column-height-custom'
  			);
			
			$wrapper.vb_var_items_js($data);
 	  	};
	      
	</script>
	<?php
}
}
 
 
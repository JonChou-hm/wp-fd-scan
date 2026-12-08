<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Namad Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_namad_options' ) ) {
add_filter('vb_element_options', 'vb_namad_options');
function vb_namad_options($global) {
 	
		//if ( in_array( get_locale(), array( 'fa_IR', 'fa' ) ) ) {
	
	$global['namad'] = 
	[
		'name'					=> 	'نمادهای الکترونیکی',
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/namad.png',
 		'type'					=>  'element',
		'group'					=>__( 'General', 'visual-builder' ), 
   	]; 
 	$option=[];
  	$option['tbox']=
	[
			"name"					=> __('Title Box','visual-builder'),
			"type"					=> "total_control",
 			"options"				=> 'tbox',
 			"default"				=>  array('tbox_text'=>'نماد های الکترونیکی'),
			"remove_options"		=> array(
											'tbox_start',
											'tbox_end',
 										),
  	]; 
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	General
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////   
	$option['general']=
	[
			"name"					=> __('General','visual-builder'),
			"type"					=> "heading",
 
  	]; 
	$ecommerce_symbols = [
		'enamad' => 'اینماد',
		'samandehi' => 'ساماندهی',
		'virtual_union' => 'اتحادیه کسب‌وکارهای مجازی',
 		'zarinpal' => 'زرین‌پال',
		'idpay' => 'آیدی‌پی',
		'nextpay' => 'نکست‌پی',
		'custom' => 'سفارشی',
	];
	
	
 	$list['namad']=[
		"name"					=> 'نماد',
   		"type"					=> "select",
   		"options"				=> $ecommerce_symbols,
  	];
	
	
	
	$dir = VISUALBUILDER_DIR.'assets/image/namad/';
    	$list['enamad_image']=[
		"name"					=> 'نمادهای های اینماد',
   		"type"					=> "radio_image",
   		"default"				=> "enamad-1",
   		"child_or_fold"				=> ['enamad'=>'namad'],
   		"column_width"				=> '100px',
   		"options"				=>array(
									'enamad-1' 	=>	$dir .'enamad-1.png',
									'enamad-2' 	=>	$dir .'enamad-2.png',
									'enamad-3' 	=>	$dir .'enamad-3.png',
									'enamad-4' 	=>	$dir .'enamad-4.png',
									'enamad-5' 	=>	$dir .'enamad-5.png',
									'enamad-6' 	=>	$dir .'enamad-6.png',
									'enamad-7' 	=>	$dir .'enamad-7.png',
									'enamad-8' 	=>	$dir .'enamad-8.png',
									'enamad-9' 	=>	$dir .'enamad-9.png',
									'enamad-10' 	=>	$dir .'enamad-10.png',
									'enamad-11' 	=>	$dir .'enamad-11.png',
									'enamad-12' 	=>	$dir .'enamad-12.png',
									'enamad-13' 	=>	$dir .'enamad-13.png',
									'enamad-14' 	=>	$dir .'enamad-14.png',
									'enamad-15' 	=>	$dir .'enamad-15.png',
									'enamad-16' 	=>	$dir .'enamad-16.png',
									'enamad-17' 	=>	$dir .'enamad-17.png',
									'enamad-18' 	=>	$dir .'enamad-18.png', 
								  ),
  	];
	
 	$list['samandehi_image']=[
		"name"					=> 'نمادهای ساماندهی',
   		"type"					=> "radio_image",
   		"default"				=> "samandehi-1",
   		"child_or_fold"				=> ['samandehi'=>'namad'],
   		"column_width"				=> '100px',
   		"options"				=>array(
									'samandehi-1' 	=>	$dir .'samandehi-1.png',
									'samandehi-2' 	=>	$dir .'samandehi-2.png',
									'samandehi-3' 	=>	$dir .'samandehi-3.png',
									'samandehi-4' 	=>	$dir .'samandehi-4.png',
									'samandehi-5' 	=>	$dir .'samandehi-5.png',
									'samandehi-6' 	=>	$dir .'samandehi-6.png',
									'samandehi-7' 	=>	$dir .'samandehi-7.png',
								  ),
  	];
	
 	$list['virtual_union_image']=[
		"name"					=> 'اتحادیه کسب‌وکارهای مجازی',
   		"type"					=> "radio_image",
   		"default"				=> "virtual_union-1",
   		"child_or_fold"				=> ['virtual_union'=>'namad'],
   		"column_width"				=> '100px',
   		"options"				=>array(
									'virtual_union-1' 	=>	$dir .'virtual_union-1.png',
									'virtual_union-2' 	=>	$dir .'virtual_union-2.png',
									 
								  ),
  	];
		 
 	$list['zarinpal_image']=[
		"name"					=> 'نمادهای زرین‌پال',
   		"type"					=> "radio_image",
   		"default"				=> "zarinpal-1",
   		"child_or_fold"				=> ['zarinpal'=>'namad'],
   		"column_width"				=> '100px',
   		"options"				=>array(
									'zarinpal-1' 	=>	$dir .'zarinpal-1.png',
									'zarinpal-2' 	=>	$dir .'zarinpal-2.png',
									'zarinpal-3' 	=>	$dir .'zarinpal-3.png',
									'zarinpal-4' 	=>	$dir .'zarinpal-4.png',
									'zarinpal-5' 	=>	$dir .'zarinpal-5.png', 
								  ),
  	];
		
 	$list['idpay_image']=[
		"name"					=> 'اتحادیه کسب‌وکارهای مجازی',
   		"type"					=> "radio_image",
   		"default"				=> "idpay-1",
   		"child_or_fold"				=> ['idpay'=>'namad'],
   		"column_width"				=> '100px',
   		"options"				=>array(
									'idpay-1' 	=>	$dir .'idpay-1.png',
									'idpay-2' 	=>	$dir .'idpay-2.png',
									 
								  ),
  	];
 	$list['nextpay_image']=[
		"name"					=> 'اتحادیه کسب‌وکارهای مجازی',
   		"type"					=> "radio_image",
   		"default"				=> "nextpay-1",
   		"child_or_fold"				=> ['nextpay'=>'namad'],
   		"column_width"				=> '100px',
   		"options"				=>array(
									'nextpay-1' 	=>	$dir .'nextpay-1.png',
									'nextpay-2' 	=>	$dir .'nextpay-2.png',
									 
								  ),
  	];
		 
	
	
	$list['image'] = [
		"name" => __('Custom Image', 'visual-builder'),
		"type" => "image",
	];
	
	$list['link'] = [
		"name" => __('Link', 'visual-builder'),
		"type" => "url",
	];
	$list['html'] = [
		"name" => __('Custom HTML', 'visual-builder'),
		"type" => "textarea",
	];
	 
 
	$default=array(
		'l'.wp_rand(100000000, 999999999)	=>  array( 
			"namad"				=>  'enamad',
			"namad_image"		=>  'enamad-1',
 			),
		'l'.wp_rand(100000000, 999999999)	=> array( 
			"namad"				=>  'samandehi',
			'samandehi_image' =>  'samandehi-1',
  			),
 		 
	);	
 	$option['namad_list']=[
		"name"					=> 'لیست نمادها',
   		"type"					=> "list",
   		"preview_title"			=> "namad",
   		"full_width"			=> true,
   		"not_preview"			=> true,
   		"options"				=> $list,
		"default" 				=>$default,
	];
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Layout
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////  
	foreach (vb_repsonsive_array() as $id =>$responsive) {
	$option['grid'.$id]=
	[
		"name"					=> __('Columns','visual-builder'),
		"type"					=> "select",
 		"responsive"			=> $responsive,
 		"group"					=>__('Layout','visual-builder'),
  		"options"				=> 'column_width'

	];	
	if(empty($id)){
		$option['grid']['default']='150px';
 	}
	
	 
   	$option['layout_align'.$id]=
	[
		"name"					=> __('Image Vertical','visual-builder'),
   		"type"					=> "choose",
  		"preview"		 		=> true,
 		"group"					=>__('Layout','visual-builder'),
   		"responsive"			=> $responsive,
		"options"				=>   array(
										''				=> 'none',		
										'start'				=> 'align-item-top',		
										 'center'			=> 'align-item-middle',
										 'end'				=> 'align-item-bottom',
							),
	];		
  
 
	$option['align_content'.$id]= 
	[
		"name"					=> __('Alignment Item','visual-builder'),
		"type"					=> "choose",
		"preview"				=> true,
		"responsive"			=> $responsive,
 		"group"					=>__('Layout','visual-builder'),
 		"options"				=>   'align_content',
 	];
	
	
	$option['between'.$id]=
	[
			"name"					=> __('Space Between','visual-builder'),
			"type"					=> "number",
			"preview"				=> true,
			"unit"					=> 'px',
			"responsive"			=> $responsive,
			"range"				=> true,
 			"group"				=>__('Layout','visual-builder'),
			"max"				=> '100',
			"size_picker"			=> "space_size",
			
 	];	  
	}
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Box Style 
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////  
	$option['box_style']=
	[
		"name"					=>  __('Box Style','visual-builder'),
   		"type"					=> "total_control",
		"preview"				=> 	true,
		"prefix"				=> 	'',
 		"group"					=>  __('Box Style','visual-builder'),
  		"options"				=> "box_normal_style", 
		"default"				=>  '',

 		
	];	

	
   	$option['box_style']["change_options"]['box']['options']=['boxed-content'=>__('Boxed Content','visual-builder')];
	
 		
	$option['item_box_style']=
	[
		"name"					=>  __('Item Style','visual-builder'),
   		"type"					=> "total_control",
		"preview"				=> 	true,
		"prefix"				=> 	'',
 		"group"					=>  __('Box Style','visual-builder'),
  		"options"				=> "item_style", 
		
 		"remove_options"		=>  array( 'between','item_box_second','item_style_second','item_style'=>['add_options']),
 		
	];	      

	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																Title Box
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////  
	$option['tab_group'][__('Title Box Style','visual-builder')]=
	[
		"or_fold"			=> array(
 									array('isset'=>'tbox_text'),
									array('isset'=>'tab'),
									array('isset'=>'view_all')
									),
	];
	$option['tbox_style']=
	[
		"name"					=>  __('Title Box Style','visual-builder'),
		"type"					=> "total_control",
		"preview"				=> 	true,
		"group"					=>  __('Title Box Style','visual-builder'),
		"options"				=> "tbox_style", 
		"remove_options"		=> array('tab_style','view_all_style'),
 	];	 
	 
 	 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  						
    
	$global['namad']['options']=$option;
//		}
     return $global;
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
	
																Namad Config
																			
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////  
if( ! function_exists( 'vb_namad_config' ) ) {
add_filter('vb_element_namad', 'vb_namad_config');
function  vb_namad_config( $args=array() ) {
  
	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
 	$classes = array(
 		'vb-namad',
		'vb-item-wrapper',
     	vb_box_class($data),
     );
	$namad_array = [
		'enamad',
		'samandehi',
		'shaparak' ,
		'virtual_union',
 		'zarinpal',
		'idpay',
		'nextpay',
	];
	 ?>
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">	
 		<?php vb_tbox($data);?>
        <div class="vb-item-content">
			<div class="vb-item-wrap">
            <div class="vb-item-list <?php echo esc_attr(vb_item_list_class($data));?>">
                <?php
                if(!empty($data['namad_list'])){
                foreach($data['namad_list'] as $value){
                ?>
                    <div class="vb-item vb-aw <?php echo esc_attr(vb_item_box_class($data));?>">
                    <div class="vb-post-gallery ">
                    
                        <?php 
						if(vb_empty($value,'html')){
 						
							echo '<div class="vb-txt-text">'; 
								echo $value['html'] ;
							echo '</div>';
						
						}else{

							$image=[];
							
							$namad= vb_empty($value,'namad','enamad');
							if($namad=='custom'){
								$image['image']= vb_empty($value,'image');
								
							}else if(in_array($namad, $namad_array)){
								$image['image']  = VISUALBUILDER_DIR.'assets/image/namad/'.vb_empty($value,$namad.'_image',$namad.'-1').'.png';
								if(vb_empty($value,'image')){
									$image['image'] =vb_empty($value,'image');
								}
								
							} 
							
							$image['image_size']='full';
							$image['link']=vb_empty($value,'link');
 							$image['image_stretch'] =vb_empty($data,'image_stretch','auto');
							vb_element_image($image);
						}
						?>
                         
                    </div>	
                    </div>	
                <?php  
                }
                }?>
            </div>	
            </div>	
		</div>	
	</div>	
<?php
}
}

 
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Namad Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_namad_css' ) ) {
add_filter('vb_element_css_namad', 'vb_namad_css');
function vb_namad_css( $args=array() ) {
	extract(vb_extract($args));

	$wrapper=$wrapper.' .vb-el-'.$key.' *';
	$css='';
	$item_css='';
	$item_css.=vb_tbox_style_css($data,$responsive); 
	$item_css.=vb_module_style_css($data,$responsive); 
	$item_css.=vb_box_style_css($data,$responsive);
  	$css.=vb_item_css($wrapper,$item_css);
	return $css;
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Namad Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_namad_style' ) ) {
add_filter('vb_element_style_namad', 'vb_namad_style');
function  vb_namad_style( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	$item_css='';
	$style=array();
   	return vb_fontfamily_style(array(),$data);
 } 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Namad
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_namad' ) ) {
add_action('vb_preview_main_element','vb_preview_namad');
function  vb_preview_namad() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		vb_preview_element_css['namad'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			
 
			var $css='';
			var $item_css='';
			
			$item_css+=vb_tbox_style_css($data,$responsive); 
			$item_css+=vb_module_style_css($data,$responsive); 
			$item_css+=vb_box_style_css($data,$responsive);
   			$css+=vb_item_css($wrapper,$item_css);
 			return vb_isset($css);
 
		
		};
		
		vb_preview_element_style['namad'] = function($object_args){
			var $args =Object.assign({}, $object_args);
 			var $key =$args.key;
 			var $data =$args.data; 
    		var $style= vb_fontfamily_style({},$data); 
 			return vb_isset($style);
		};
	  
		vb_preview_element_js['namad'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' .vb-namad');
  			var $data =$args.data;
  			$wrapper.vb_box_class_js($data);
  
 	 	 };
	 }); 
	  
	  
	</script>
	<?php
 
}
}
 
 
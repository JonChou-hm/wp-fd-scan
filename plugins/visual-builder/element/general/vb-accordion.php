<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Accordion Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_accordion_options' ) ) {
add_filter('vb_element_options', 'vb_accordion_options');
function vb_accordion_options($global) {
	
	$global['accordion'] = 
	[
		'name'					=> 	esc_html__('Accordion','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/accordion.png',
 		'type'					=>  'element',
		'group'					=>__( 'General', 'visual-builder' ), 
   	]; 
 	$option=[];
	 
   	$accordion['title']=
	[
		"name"					=> __('Title','visual-builder'),
  		"default"				=> __('Lorem ipsum dolor sit amet','visual-builder'),
  		"type"					=> "text",
  		"preview"				=> true,
  		"side_full_width"			=> true,
 	];

 	 
   	$accordion['content']=
	[
		"name"					=> __('Content','visual-builder'),
  		"default"				=> __('Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore','visual-builder'),
  		"type"					=> "editor",
  		"preview"				=> true,
  		"side_full_width"			=> true,
		
 	];
 
    $accordion['active']=
	[
		"name"					=> __('Active','visual-builder'),
   		"type"					=> "switcher",
  		"preview"				=> true,
 		
 	];
 
  
	$default=array(
		'l'.wp_rand(100000000, 999999999)	=>  array( 
 			'title' =>  __('Lorem ipsum dolor sit amet','visual-builder'),
			'content' =>  __('Lorem ipsum dolor sit amet, consectetuer adipiscing elit. Aenean commodo ligula eget dolor. Aenean massa','visual-builder'),
		 
			),
		'l'.wp_rand(100000000, 999999999)	=> array( 
 			'title' =>  __('Lorem ipsum dolor sit amet','visual-builder'),
			'content' =>  __('Lorem ipsum dolor sit amet, consectetuer adipiscing elit. Aenean commodo ligula eget dolor. Aenean massa','visual-builder'),
 			),
		'l'.wp_rand(100000000, 999999999)	=> array( 
 			'title' =>  __('Lorem ipsum dolor sit amet','visual-builder'),
			'content' =>  __('Lorem ipsum dolor sit amet, consectetuer adipiscing elit. Aenean commodo ligula eget dolor. Aenean massa','visual-builder'),
 			), 		 
		 
		 
		);	  
	$option['accordion']=
	[
		"name"					=> __('Accordion','visual-builder'),
   		"type"					=> "list",
   		"full_width"					=> true,
   		"preview_title"					=> 'title',
   		"not_preview"					=> true,
   		"options"					=> $accordion,
		"default" =>$default,
	];		 
	 
 
	$option['html_tag']=
	[
		"name"			=> __('HTML Tag','visual-builder'),
   		"type"			=> "select",
  		"preview"				=> true, 
 		"options"		=> 'html_tag',						
 		  
	];
	
    
  	$option['accordion_between']=
	[
		"name"			=> __('Space Between Accordion','visual-builder'),
 		"type"			=> "number",
 		"unit"			=> "px",
 		"range"			=> true,
 		"preview"			=> true,
 		"max"			=> '100',
 		"size_picker"			=> 'space_size',
	]; 
	 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Title
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 
	$option['accordion_title_style']=
	[
 		"name"					=> __('Accordion Title Style','visual-builder'),		
  		"type"					=> "total_control",
		"preview"				=> 	true,
 		"prefix"				=> 	'accordion_title_',
		"group"					=>  __('Accordion Title Style','visual-builder'),
  		"options"				=> "button_style", 
	 	"remove_options"		=>  array(	
		
										'accordion_title_align',
										'accordion_title_align',
										'accordion_title_space',
										'accordion_title_icon_position',
										'accordion_title_icon_space',
										'accordion_title_between',
										'accordion_title_typography_second',
										 
 									),
  	];	 
	$option['accordion_title_style']['change_options']['accordion_title_text_hover']['options']['hover']=__('Hover & Active','visual-builder');	
	$option['accordion_title_style']['change_options']['accordion_title_style']['change_options']['accordion_title_hover']['options']['hover']=__('Hover & Active','visual-builder');	
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		content
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
	$option['text_heading_style']=
	[
 		"name"					=> __('Content Style','visual-builder'),		
  		"type"					=> "heading",
	 
 		"group"					=> __('Content Style','visual-builder'),		
  
								 
  	];	 
  
 	$option["text_color"]= 
	[
 		"name"					=>  __('Text Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"			=>true,
 		"group"					=>  __('Content Style','visual-builder'),
	]; 
	$option['text_typography']=
	[
		"name"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
 		"group"					=>  __('Content Style','visual-builder'),
  		"options"				=> 'typography',
 
  	];	
	$option["text_style"]=
	[
		"name"					=>  __('Box Style','visual-builder'),
   		"type"					=> "toggle",
		"prefix"				=> 	"text_",
		"icon"					=> 	'vb_icn_style',
 		"group"					=>  __('Content Style','visual-builder'),
		"options"				=> 	'box_normal_mini_style',
  	];   		
 	 
	 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	 
	  
	$global['accordion']['options']=$option;
     return $global;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Accordion Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_accordion_config' ) ) {
add_filter('vb_element_accordion', 'vb_accordion_config');
function  vb_accordion_config( $args=array() ) {
  
	extract(vb_extract($args));

	?>
	<div class="vb-accordion">
	<?php
 	if(!empty($data['accordion'])){
	foreach($data['accordion'] as $keys => $value) {
  
		if(!empty($value['title'])) {
		$active = !empty($value['active']) ? 'vb-accordion-active':'';
					
		?>
					
        <div class="vb-accordion-item   <?php echo esc_attr($active);?> " >
            <?php
            if(!empty($value['title'])){
                $heading = vb_empty($data,'html_tag','h4');
                echo wp_kses('<'.$heading.' class="vb-tl-accordion">'.$value['title']. '</'.$heading.'>',vb_kses()); 
            }
            ?>
                         
            <div class="vb-accordion-content vb-boxed"><div class="vb-txt-accordion vb-txt-text"><?php if(!empty($value['content'])) echo wp_kses($value['content'],vb_kses());?></div></div>
     
        </div>
 	 				
		<?php
		}
					
	}
	}
		  ?>
	</div>

     <?php
}
}
 
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Accordion Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_accordion_css' ) ) {
add_filter('vb_element_css_accordion', 'vb_accordion_css');
 function  vb_accordion_css( $args=array() ) {
	extract(vb_extract($args));
 
	$wrapper=$wrapper.' .vb-el-'.$key.' > .vb-accordion';

	$css='';
	$item_css='';
  	$item_css.=vb_var_unit('--vb-ac-gap',$data,'accordion_between'.$responsive,'px');
  	$item_css.=vb_style_css('--vb-ac-tl',$data,'accordion_title',$responsive,'','px','%','em');	
	$item_css.=vb_style_css('--vb-txt',$data,'text',$responsive );	
  	$css.=vb_item_css($wrapper,$item_css);
 	return $css;
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Accordion Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_accordion_style' ) ) {
add_filter('vb_element_style_accordion', 'vb_accordion_style');
function  vb_accordion_style( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	$item_css='';
  	$style='';
 	$style=vb_style_fontfamily($style,$data,'accordion_title_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'text_typography','font_family');
 	 
  	return $style;
}
} 
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Accordion
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_accordion' ) ) {
add_action('vb_preview_main_element','vb_preview_accordion');
function  vb_preview_accordion() {
	?>
	<script type="text/javascript" > 
 	jQuery(document).ready(function($) {

		vb_preview_element_css['accordion'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' > .vb-accordion';
			var $data =$args.data;
			var $responsive =$args.responsive;
			var $css='';
			var $item_css='';
 			// Accordion Css --------------------------------------------------------------------------------/
			$item_css+=vb_var_unit('--vb-ac-gap',$data,'accordion_between'+$responsive,'px');
 			$item_css+=vb_style_css('--vb-ac-tl',$data,'accordion_title',$responsive,'','px','%','em');	
			$item_css+=vb_style_css('--vb-txt',$data,'text',$responsive );	
			
 			$css+=vb_item_css($wrapper,$item_css);
			return vb_isset($css);
		
		};
		 
		vb_preview_element_style['accordion'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
 			var $data =$args.data;
  			var $style = {};
   			$style=vb_style_fontfamily($style,$data,'accordion_title_typography','font_family');
  			$style=vb_style_fontfamily($style,$data,'text_typography','font_family');
			return vb_isset($style);
 		
		};
		
	  
		vb_preview_element_js['accordion'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' *');
  			var $data =$args.data;
 			var $count=0;
			
			jQuery.each($data.accordion, function ($id, $value) {
				$count++;
				
				var $html_tag = vb_isset($data.html_tag)?$data.html_tag:'h4';
				var $html ='<'+$html_tag+' class="vb-tl-accordion">'+vb_isset($value.title)+'</'+$html_tag+'>';
		 
				$html+='<div class="vb-accordion-content vb-boxed"><div class="vb-txt-accordion vb-txt-text">'+vb_isset($value.content)+'</div></div>';

				var $post = $wrapper.find('> div.vb-accordion-item:nth-child('+$count+')');
				var $accordion=$post.html();
				if($accordion!==$html){
				$post.html('').append($html);
				}
				 
   			 
			});
			 
 	 	 };
	 }); 

	</script>
	<?php
 
}
}
  
<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Tabs Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_tabs_options' ) ) {
add_filter('vb_element_options', 'vb_tabs_options');
function vb_tabs_options($global) {
 	
	
	
	$global['tabs'] = 
	[
		'name'					=> 	esc_html__('Tabs','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/tabs.png',
 		'type'					=>  'element',
		'group'					=>__( 'General', 'visual-builder' ), 
   	]; 
 
 	$option=[];
   	$tabs['title']=[
		"name"					=> __('Title','visual-builder'),
  		"default"				=> __('Item','visual-builder'),
  		"type"					=> "text",
  		"preview"				=> true,
  		"input_width"				=> '100%',
  		"side_full_width"		=> true,
 	]; 
    
    $tabs['content']=[
		"name"					=> __('Content','visual-builder'),
  		"default"				=> __('Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore','visual-builder'),
  		"type"					=> "editor",
  		"preview"				=> true,
  		"side_full_width"		=> true,
		
 	]; 
 
  
	$default=array(
		'l'.wp_rand(100000000, 999999999)	=>  array( 
 			'title' =>  __('Item 1','visual-builder'),
			'content' =>  __('Lorem ipsum dolor sit amet, consectetuer adipiscing elit. Aenean commodo ligula eget dolor. Aenean massa','visual-builder'),
		 
			),
		'l'.wp_rand(100000000, 999999999)	=> array( 
 			'title' =>  __('Item 2','visual-builder'),
			'content' =>  __('Lorem ipsum dolor sit amet, consectetuer adipiscing elit. Aenean commodo ligula eget dolor. Aenean massa','visual-builder'),
 			),
		'l'.wp_rand(100000000, 999999999)	=> array( 
 			'title' =>  __('Item 3','visual-builder'),
			'content' =>  __('Lorem ipsum dolor sit amet, consectetuer adipiscing elit. Aenean commodo ligula eget dolor. Aenean massa','visual-builder'),
 			), 		 
  		);	  
		
	$option['tabs']=[
		"name"					=> __('Tabs','visual-builder'),
   		"type"					=> "list",
   		"full_width"			=> true,
   		"options"				=> $tabs,
		"default" 				=>$default,
		"preview_title" 				=>'title',
		"not_preview" 				=>true,
 		
	];		  
	
      
	 
	 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Title
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
 
 
	$option['tab_title_style']=
	[
 		"name"					=> __('Tab Title Style','visual-builder'),		
  		"type"					=> "total_control",
		"preview"				=> 	true,
 		"prefix"				=> 	'tab_title_',
		"group"					=>  __('Title Style','visual-builder'),
  		"options"				=> "button_style", 
	 	"remove_options"		=>  array(											
										'tab_title_style_heading',
    									'tab_title_space', 
 										'tab_title_icon_color', 
										'tab_title_icon_hover_color', 
 										'tab_title_icon_position', 
										'tab_title_icon_space', 
										'tab_title_icon_size', 
										'tab_title_typography_second', 
										 
									),
  	];	 
	$option['tab_title_style']['change_options']['tab_title_hover']['options']['hover']=__('Active','visual-builder');	
 	 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Content
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
 
  
	$option['text_heading_style']=
	[
 		"name"					=> __('Content Style','visual-builder'),		
  		"type"					=> "heading",
	 
 		"group"					=> __('Content Style','visual-builder'),		
  
								 
  	];	 
 	foreach (vb_repsonsive_array() as $id =>$responsive) {
		$option["text_align{$id}"]=	
		[
			"name"					=> __('Alignment','visual-builder'),
			"type"					=> "choose",
			"preview"				=> true,
			"responsive"			=> $responsive,
		"group"					=>  __('Content Style','visual-builder'),
			"options"				=>   'text_align',
		];
		$option["text_space{$id}"]= 
		[
			"name"					=> __('Outer Spacing','visual-builder'),
			"type"					=> "size",
			"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
			"range"					=>  true,
			"max"					=>  '100',
			"range_em"				=>  true,
			"max_em"				=>  '10',
			"step_em"				=>  '0.1',
			"range_%"				=>  true,
			"max_%"					=>  '200',
			"step_%"				=>  '1',
			"size_picker"			=> "space_size",
			"responsive"			=> $responsive,
			"preview"				=>true,
		"group"					=>  __('Content Style','visual-builder'),
 		];	
	  
		 
	 
 	}
				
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
	 
 		 
 	  													 
									 
 												
    
	$global['tabs']['options']=$option;
     return $global;
} 
 }

 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		tabs Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_tabs_config' ) ) {

add_filter('vb_element_tabs', 'vb_tabs_config');
 function  vb_tabs_config( $args=array() ) {
 	extract(vb_extract($args)); 
	?>
	<div class="vb-tabs-wrap">
     
		<?php
        $count = 0;
        $count_2 = 0;
        if(!empty($data['tabs'])){?>
            
            <div class="vb-tabs-title-wrap">
                <?php
                foreach($data['tabs'] as $keys => $value) {
            
                    $count++;
                    $tab_active = $count==1 ? ' vb-tab-active' : '';
             
                    if(!empty($value['title'])) {
                       ?><a data-key="<?php echo esc_attr($keys);?>" class="vb-tl-tab-title <?php echo esc_attr($tab_active)?>" ><?php echo esc_html($value['title']);?></a><?php 
                    }
                }?>
            </div>

			<div class="vb-tabs-content-wrap  vb-boxed " >
			<?php
				foreach($data['tabs'] as $keys => $value) {
				$count_2++;
				$tab_content_active = $count_2==1 ? 'vb-tab-content-active' : ' ';

 					if(!empty($value['title'])) {
						if(!empty($value['content'])){
						?>
						 <div class="vb-txt-tab-content vb-txt-text <?php echo esc_attr($tab_content_active);?>" data-key="<?php echo esc_attr($keys);?>"><?php echo  wp_kses($value['content'],vb_kses());?></div>
                        <?php
                        }
  					}
					
				}
				?>
			</div> 
				
		<?php 
		} ?>
	</div>
     
	<?php
}
}

 
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Tabs Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_tabs_css' ) ) {
add_filter('vb_element_css_tabs', 'vb_tabs_css');
function vb_tabs_css( $args=array() ) {
	extract(vb_extract($args));
 
	$wrapper=$wrapper.' .vb-el-'.$key.' .vb-tabs-wrap';

	$css='';
	$item_css=''; 
   	$item_css.=vb_style_css('--vb-tab-tl',$data,'tab_title',$responsive );	
	$item_css.=vb_style_css('--vb-txt',$data,'text',$responsive );	
   	$css.=vb_item_css($wrapper,$item_css);
     
	return $css;
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Tabs Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_tabs_style' ) ) {
add_filter('vb_element_style_tabs', 'vb_tabs_style');
function  vb_tabs_style( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	$item_css='';
	 $style='';
  	$style=vb_style_fontfamily($style,$data,'tab_title_typography','font_family');
   	$style=vb_style_fontfamily($style,$data,'text_typography','font_family');
   	return $style;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preiveiw Tabs
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_tabs' ) ) {
add_action('vb_preview_main_element','vb_preview_tabs');
function  vb_preview_tabs() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		vb_preview_element_css['tabs'] = function($object_args){
			var $args =Object.assign({}, $object_args);
 			var $key =$args.key;
 			var $wrapper =$args.wrapper+' .vb-el-'+$key+' .vb-tabs-wrap';
			var $data =$args.data;
			var $responsive =$args.responsive;
  
			var $css='';
			var $item_css='';
 			$item_css+=vb_style_css('--vb-tab-tl',$data,'tab_title',$responsive );	
			$item_css+=vb_style_css('--vb-txt',$data,'text',$responsive );	
   			$css+=vb_item_css($wrapper,$item_css);
 		 
			return vb_isset($css);
		
		};
		 
		vb_preview_element_style['tabs'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
  			$style=vb_style_fontfamily($style,$data,'tab_title_typography','font_family');
  			$style=vb_style_fontfamily($style,$data,'text_typography','font_family');
			return vb_isset($style);
 		};
		
	  
		vb_preview_element_js['tabs'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' > .vb-tabs');
  			var $data =$args.data;
 			var $count=0;
			jQuery.each($data.tabs, function ($id, $value) {
 				$count++;
  				var $title_html = $wrapper.find('.vb-btn-tab-title[data-key='+$id+']').html();
				var $title = vb_isset($value,'title');
				if($title!==$title_html){
					$wrapper.find('.vb-tl-tab-title[data-key="'+$id+'"]').html('').append($title);
				}
 			 
				var $content_html = $wrapper.find('.vb-txt-tab-content[data-key='+$id+']').html();
				var $content = vb_isset($value,'content');
				if($content!==$content_html){
				$wrapper.find('.vb-txt-tab-content[data-key="'+$id+'"]').html('').append($content);
				}
           });
		};
	 }); 

 	</script>
	<?php
}
} 
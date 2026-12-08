<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Cart Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_cart_options' ) ) {
add_filter('vb_element_options_vb_header', 'vb_nav_cart_options');
function vb_nav_cart_options($global) {
 	 
	$global['nav_cart'] = 
	[
		'name'					=> 	esc_html__('Nav Cart','visual-builder'),
		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/header/nav_cart.png',
 		'type'					=>  'element',
 		'group'				=>__( 'Header', 'visual-builder' ), 
   	]; 
	$option=[];
 	include_once VISUALBUILDER_PATH . 'element/header/nav_cart/nav_cart-general.php';
 	include_once VISUALBUILDER_PATH . 'element/header/nav_cart/nav_cart-layout.php';
  	include_once VISUALBUILDER_PATH . 'element/header/nav_cart/nav_cart-style.php';
   	include_once VISUALBUILDER_PATH . 'element/header/nav_cart/nav_cart-products.php';
  	include_once VISUALBUILDER_PATH . 'element/header/nav_cart/nav_cart-subtotal.php';	
  	include_once VISUALBUILDER_PATH . 'element/header/nav_cart/nav_cart-buttons.php';
 
	  					
 	$global['nav_cart']['options']=$option;
     return $global;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Nav Cart Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_cart_config' ) ) {
add_filter('vb_element_nav_cart', 'vb_nav_cart_config');
function  vb_nav_cart_config( $args=array() ) {
	extract(vb_extract($args));
  	$classes = array();
	$classes[]='vb-nav-cart';
    $classes[]=vb_nav_classes($data,'cart');
 
  	$link_class="";
 	$link='';
	$ajax_data=array();
	$ajax_data['key']=$key;
	$ajax_data['responsive']=$responsive;
	$ajax_data['icon_type']=vb_empty($data,'icon_type',vb_header_default('cart_icon_type'));
	$ajax_data['icon']=vb_empty($data,'icon',vb_header_default('cart_icon'));
	$ajax_data['image']=vb_empty($data,'image',vb_header_default('cart_image'));
	
	$ajax_data['label_type']=vb_empty($data,'label_type',vb_header_default('cart_label_type'));
	$ajax_data['label_text']=vb_empty($data,'label_text',vb_header_default('cart_label_text'));
	
	$ajax_data['description_type']=vb_empty($data,'description_type',vb_header_default('cart_description_type'));
	$ajax_data['description_text']=vb_empty($data,'description_text',vb_header_default('cart_description_text'));
  
	$ajax_data['pointer']=vb_empty($data,'pointer',vb_header_default('cart_pointer'));
	$ajax_data['sub_type']=vb_empty($data,'sub_type',vb_header_default('cart_sub_type'));
	$ajax_data['sub_heading_text']=vb_empty($data,'sub_heading_text',vb_header_default('cart_sub_heading_text')); 

	$ajax_data['cart_count']=vb_empty($data,'cart_count',vb_header_default('cart_count'));
	$ajax_data['remove_product']=vb_empty($data,'remove_product',vb_header_default('cart_remove_product'));
	$ajax_data['subtotal']=vb_empty($data,'subtotal',vb_header_default('cart_subtotal'));
	$ajax_data['viewcart']=vb_empty($data,'viewcart',vb_header_default('cart_viewcart'));
	$ajax_data['checkout']=vb_empty($data,'checkout',vb_header_default('cart_checkout'));
	
	$sub_type = vb_empty($data,'sub_type',vb_header_default('cart_sub_type'));
	if($sub_type==='side' ||  $responsive=='mobile'){
		$classes[]='vb-nav-sub-side';
  	} 	
  	?>
    
    <div class="<?php echo  esc_attr(join( ' ', $classes ));?>">

        <li>
        <?php vb_nav_mini_cart(true,$ajax_data);?>
		</li>
        <div class="vb-cart-data"><?php echo wp_kses(vb_encode($ajax_data,'ct'),vb_kses());?></div>

        
	</div>     
 
	<?php  
}
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Mini Cart Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_mini_cart' ) ) {
add_action('wp_ajax_nopriv_vb_nav_mini_cart', 'vb_nav_mini_cart'); 
add_action('wp_ajax_vb_nav_mini_cart', 'vb_nav_mini_cart'); 
 function vb_nav_mini_cart($none_ajax='',$data='') {

 	if(empty($none_ajax)){
   	if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_nonce' ) )
	return;
	}
	
	if(!empty($_POST['cart_data'])){
     	$cart_data = !empty($_POST['cart_data'])?stripslashes(wp_kses(wp_unslash($_POST['cart_data']),vb_kses())):'';
 		$data = vb_decode($cart_data,'ct');	

   	} 
	 
	if ( function_exists ( "is_woocommerce" )) {
		
	$count=vb_empty($data,'cart_count',vb_header_default('cart_count'));
 
	$responsive=vb_nav_icon($data,'responsive');
	$icon=vb_nav_icon($data,'cart');
	$label=vb_nav_label($data,'cart');
	$description=vb_nav_description($data,'cart');
	$pointer=vb_nav_pointer($data,'cart');
	$sub_type=vb_nav_pointer($data,'sub_type');
 	$subtotal=vb_empty($data,'subtotal',vb_header_default('cart_subtotal'));
	$viewcart=vb_empty($data,'viewcart',vb_header_default('cartview_cart'));
	$checkout=vb_empty($data,'checkout',vb_header_default('cart_checkout'));
	$cart_button_width=vb_empty($data,'cart_button_width',vb_header_default('cart_button_width'));
	$key=vb_empty($data,'key');
	

 
	$sub_type = vb_empty($data,'sub_type',vb_header_default('cart_sub_type'));
	if($sub_type==='side' ||  $responsive=='mobile'){
		$sub_menu_class='vb-side-content';
  	} else{
		$sub_menu_class='vb-drop-box';
	}		
	
 	do_action( 'woocommerce_before_mini_cart' );  
 
			 
	?><a><?php
               vb_background_shape($data,'nav_item');
			 	if($count==='show'){
					echo '<div class="vb-count"><span>'.esc_html(vb_number_replace(esc_html(WC()->cart->cart_contents_count))).'</span></div>';
				}
				echo wp_kses($icon,vb_kses());
 				if($label && $description) echo '<span class="vb-twoline">';
 				echo wp_kses($label,vb_kses());
 				echo wp_kses($description,vb_kses());
				if($label && $description) echo '</span>';
 				echo wp_kses($pointer,vb_kses());
			
			?></a> 
            <?php echo wp_kses(vb_side_heading($data,'cart'),vb_kses());?> 
			<ul class="<?php echo esc_attr($sub_menu_class);?>">
            	<div class="vb-cart-wrap vb-aw">
 
					<?php if ( ! WC()->cart->is_empty() ){?>
                    <?php vb_mini_cart_product($data);?>
                    <div class="vb-cart-stats"> 
                    
                        <?php if($subtotal==='show'){?>
                        <div class="vb-cart-total"><strong class="vb-txt-subtotal"><?php echo wp_kses(vb_translate_default( 'subtotal'),vb_kses()).':';?></strong><span class="vb-txt-subtotal-price"><?php echo wp_kses(WC()->cart->get_cart_subtotal(),vb_kses());?></span></div>
                        <?php }?>
                        <?php do_action( 'woocommerce_widget_shopping_cart_before_buttons' );?>
                        
                        <?php if($viewcart=='show' || $checkout=='show'){?>
                        <div class="vb-cart-buttons vb-cart-buttons-<?php echo esc_attr($cart_button_width);?>">
                            <?php 
                            if($viewcart=='show'){
                                 vb_mini_cart_view_cart();
                            }?>
                            <?php 
                            if($checkout=='show'){
                                 vb_mini_cart_checkout();
                            }
                            ?>
                        
                         </div>
                         <?php }?>
                        
                        <?php do_action( 'woocommerce_widget_shopping_cart_after_buttons' );?>
                        
                        
                    </div>
                    <?php }else { ?>
                        <div class="vb-cart-stats"><?php echo wp_kses(vb_translate_default( 'noproducts' ),vb_kses()); ?></div>
                    <?php } ?>
             
				</div>
			</ul>
	  
		<?php
	}
 	if(empty($none_ajax)){
		die('');
	}
	
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		 Nav Cart Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_cart_css' ) ) {
add_filter('vb_element_css_nav_cart', 'vb_nav_cart_css');
function  vb_nav_cart_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
 
	$wrapper=$wrapper.'  aside.vb-el-'.$key.'.vb-element-nav_cart *';
  

	if(empty($responsive)){
		$css.=vb_item_css($wrapper,vb_menu_style_css('--vb-nav',$data,'nav'));	   		
		$sub_css =vb_module_style_css($data);
 	 	$sub_css.=vb_var_between_border('--vb-bw',$data,'between_border');		
		$sub_css.=vb_style_css('--vb-img',$data,'image');
		$sub_css.=vb_style_css('--vb-tl',$data,'title');
		$sub_css.=vb_style_css('--vb-cart-price',$data,'price');
		$sub_css.=vb_style_css('--vb-cart-qty',$data,'quantity');
		$sub_css.=vb_style_css('--vb-remove',$data,'remove');
		$sub_css.=vb_style_css('--vb-total',$data,'subtotal');
		$sub_css.=vb_style_css('--vb-total-price',$data,'subtotal_price');
		
		
		$sub_css.=vb_var_size('--vb-cart-btn-sp',$data,'cart_button_space');
		$sub_css.=vb_var('--vb-cart-btn-dir',$data,'cart_button_direction');
  		$sub_css.=vb_var('--vb-cart-btn-ag',$data,'cart_button_align');
		$sub_css.=vb_var_unit('--vb-cart-btn-gap',$data,'cart_button_between','px');
  		$sub_css.=vb_var_padding('--vb-cart-btn-pd',$data,'cart_button_padding');
 		$sub_css.=vb_var_border_radius('--vb-cart-btn',$data,'cart_button_radius');
 		$sub_css.=vb_var_typography('--vb-cart-btn',$data,'cart_button_typography');			
		
		
		$sub_css.=vb_style_css('--vb-viewcart',$data,'viewcart');
		$sub_css.=vb_style_css('--vb-checkout',$data,'checkout');
		$css.=vb_item_css($wrapper.',body div.vb-sub-'.$key.' *',$sub_css);		
 
	}
	
 	return $css;
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			 Nav Cart Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_cart_style' ) ) {
 add_filter('vb_element_style_nav_cart', 'vb_nav_cart_style');
 function  vb_nav_cart_style( $args=array() ) {
	extract(vb_extract($args));
	$style=array();
 
	$style=vb_fontfamily_style($style,$data);
	$style=vb_style_fontfamily($style,$data,'quantity_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'subtotal_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'cart_button_typography','font_family');
  			
   	return $style;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Preview Nav Cart
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_nav_cart' ) ) {
add_action('vb_preview_main_element','vb_preview_nav_cart');
function vb_preview_nav_cart() {
	?>
	<script type="text/javascript" >
	 
 	jQuery(document).ready(function($) {
		vb_preview_element_css['nav_cart'] =  function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper;
			var $data =$args.data;
			var $responsive =$args.responsive;
  			$wrapper=$wrapper+' aside.vb-el-'+$key+'.vb-element-nav_cart *';
 			var $css='';
 			if($responsive==''){
 				$css+=vb_item_css($wrapper,vb_menu_style_css('--vb-nav',$data,'nav'));	 				 
				$sub_css =vb_module_style_css($data);
	 	 		$sub_css+=vb_var_between_border('--vb-bw',$data,'between_border');		
			
				$sub_css+=vb_style_css('--vb-img',$data,'image');
				$sub_css+=vb_style_css('--vb-tl',$data,'title');
				$sub_css+=vb_style_css('--vb-cart-price',$data,'price');
				$sub_css+=vb_style_css('--vb-cart-qty',$data,'qty');
				$sub_css+=vb_style_css('--vb-remove',$data,'remove');
				$sub_css+=vb_style_css('--vb-total',$data,'subtotal');
				$sub_css+=vb_style_css('--vb-total-price',$data,'subtotal_price');
				
				$sub_css+=vb_var_size('--vb-cart-btn-sp',$data,'cart_button_space');
				$sub_css+=vb_var('--vb-cart-btn-dir',$data,'cart_button_direction');
				$sub_css+=vb_var('--vb-cart-btn-ag',$data,'cart_button_align');
				$sub_css+=vb_var_unit('--vb-cart-btn-gap',$data,'cart_button_between','px');
				$sub_css+=vb_var_padding('--vb-cart-btn-pd',$data,'cart_button_padding');
				$sub_css+=vb_var_border_radius('--vb-cart-btn',$data,'cart_button_radius');
				$sub_css+=vb_var_typography('--vb-cart-btn',$data,'cart_button_typography');			
  				$sub_css+=vb_style_css('--vb-viewcart',$data,'viewcart');
				$sub_css+=vb_style_css('--vb-checkout',$data,'checkout');
 				$css+=vb_item_css($wrapper+' *,body div.vb-sub-'+$key+' *',$sub_css);		
 
   			}
			return vb_isset($css);  
		};
	  
		vb_preview_element_style['nav_cart'] =  function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
  			var $style = {};
		 
			$style=vb_fontfamily_style($style,$data);
			$style=vb_style_fontfamily($style,$data,'quantity_typography','font_family');
			$style=vb_style_fontfamily($style,$data,'subtotal_typography','font_family');
			$style=vb_style_fontfamily($style,$data,'cart_button_typography','font_family');
  			
 			return vb_isset($style);

 		
		};
		vb_preview_element_js['nav_cart'] =  function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' > [class*="vb-nav-"]');
  			var $data =$args.data;
 
			$wrapper.vb_nav_class_js($data,'cart');
 			$wrapper.find('.vb-cart-buttons').vb_add_class($data,'cart_button_width', 'vb-cart-buttons-{{VALUE}}','vb-cart-buttons-full vb-cart-buttons-auto',vb_empty(vb_header_default,'cart_button_width'));

        	};
	});

	</script>
	<?php
}
}
 
 
 
<?php
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Items
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_badge_image_css' ) ) {
function vb_badge_image_css($name='',$data='',$id='') {
	
   	$css='';
	$layout= vb_empty($data,$id);
	/*
	if($layout=='layout_2' || $layout=='layout_5' ||$layout=='layout_8' ){
		if(is_rtl()){
			$css.="{$name}-mg: 0px calc(var(--vb-product-badge-sp,var(--vb-sp-s)) * -1) 0px 0px ;";			
		}else{
			$css.="{$name}-mg:0px 0px 0px calc(var(--vb-product-badge-sp,var(--vb-sp-s)) * -1);";
		}
   	}
	if($layout=='layout_3' || $layout=='layout_6' || $layout=='layout_9'){
		$css.="{$name}-mg:calc(var(--vb-product-badge-sp,var(--vb-sp-s)) * -1) 0px 0px 0px;";

   	}
	*/
	
	if($layout=='layout_2' ){
		$css.="{$name}-rd:10px;";
		
  	} elseif($layout=='layout_3'){
		$css.="{$name}-rd:1000px;";
		
  	}elseif($layout=='layout_4'){
		$css.="{$name}-rd:1000%;";
  
  
  	}elseif($layout=='layout_5'){
		$css.="{$name}-svg: url('".VISUALBUILDER_DIR."assets/image/starburst_20_large.svg');";
 
		
  
 	}  elseif($layout=='layout_6'){
		$css.="{$name}-svg: url('".VISUALBUILDER_DIR."assets/image/starburst_20_small.svg');";

 	


 	}elseif($layout=='layout_7'){
		
 		$css.="{$name}-path:  polygon(50% 0%, 60% 12.68%, 75% 6.70%, 77.32% 22.68%, 93.30% 25%, 87.32% 40%, 100% 50%, 87.32% 60%, 93.30% 75%, 77.32% 77.32%, 75% 93.30%, 60% 87.32%, 50% 100%, 40% 87.32%, 25% 93.30%, 22.68% 77.32%, 6.70% 75%, 12.68% 60%, 0% 50%, 12.68% 40%, 6.70% 25%, 22.68% 22.68%, 25% 6.70%, 40% 12.68%);";
		
 	} elseif($layout=='layout_8'){
		$css.="{$name}-path: polygon(50% 0%, 61.63% 6.61%, 75% 6.70%, 81.76% 18.24%, 93.30% 25%, 93.39% 38.37%, 100% 50%, 93.39% 61.62%, 93.30% 75%, 81.76% 81.76%, 75% 93.30%, 61.63% 93.39%, 50% 100%, 38.38% 93.39%, 25% 93.30%, 18.24% 81.76%, 6.70% 75%, 6.61% 61.63%, 0% 50%, 6.61% 38.38%, 6.70% 25%, 18.24% 18.24%, 25% 6.70%, 38.38% 6.61%);";
		
		
 	} elseif($layout=='layout_9'){
 		$css.="{$name}-svg: url('".VISUALBUILDER_DIR."assets/image/star.svg');";
		 
 	} elseif($layout=='layout_10'){
		$css.="{$name}-rd:63% 37% 54% 46% / 55% 60% 40% 45%;";
 	
 	} elseif($layout=='layout_11'){
		$css.="{$name}-rd: 70% 30% 70% 30% / 60% 40% 60% 40%;";
 	
 	
 	} elseif($layout=='layout_12'){
		$css.="{$name}-rd:70% 30% 55% 45% / 40% 60% 35% 65%;";
 	
 	}  elseif($layout=='layout_13'){
		$css.="{$name}-path:polygon(30% 0%, 70% 0%, 100% 30%, 100% 70%, 70% 100%, 30% 100%, 0% 70%, 0% 30%);";
 	
 	}  elseif($layout=='layout_14'){
		$css.="{$name}-path:polygon(0 0,100% 0,calc(100% - 1em) 100%,100% 100%,0 100%);";
 	
 	}  elseif($layout=='layout_15'){
		$css.="{$name}-path:polygon(0 0,100% 0,calc(100% - 1em) 100%,100% 100%,0 100%);";
		if(is_rtl()){
			$css.="{$name}-mg:0px 0px 0px calc(var(--vb-product-badge-sp,var(--vb-sp-s)) * -1);";
		}else{
			$css.="{$name}-mg: 0px calc(var(--vb-product-badge-sp,var(--vb-sp-s)) * -1) 0px 0px ;";
		}
 	
 	} elseif($layout=='layout_16'){
		$css.="{$name}-path:polygon(0 0,100% 0,calc(100% - 1em) 100%,100% 100%,0 100%);";
if(is_rtl()){
			$css.="{$name}-mg: 0px calc(var(--vb-product-badge-sp,var(--vb-sp-s)) * -1) 0px 0px ;";			
		}else{
			$css.="{$name}-mg:0px 0px 0px calc(var(--vb-product-badge-sp,var(--vb-sp-s)) * -1);";
		}
 	
 	}  elseif($layout=='layout_17'){
		$css.="{$name}-path:polygon(0 0,100% 0,calc(100% - 1em) 50%,100% 100%,0 100%);";
		
	} elseif($layout=='layout_18'){
		$css.="{$name}-path:polygon(0 0,100% 0,calc(100% - 1em) 50%,100% 100%,0 100%);";
		if(is_rtl()){
			$css.="{$name}-mg: 0px calc(var(--vb-product-badge-sp,var(--vb-sp-s)) * -1) 0px 0px ;";			
		}else{
			$css.="{$name}-mg:0px 0px 0px calc(var(--vb-product-badge-sp,var(--vb-sp-s)) * -1);";
		}
 	
	} elseif($layout=='layout_19'){
		$css.="{$name}-path:polygon(0 0, 80% 0, 100% 50%, 80% 100%, 0 100%);";
		
		
	} elseif($layout=='layout_20'){
		$css.="{$name}-path:polygon(0 0, 80% 0, 100% 50%, 80% 100%, 0 100%);";
		if(is_rtl()){
			$css.="{$name}-mg: 0px calc(var(--vb-product-badge-sp,var(--vb-sp-s)) * -1) 0px 0px ;";			
		}else{
			$css.="{$name}-mg:0px 0px 0px calc(var(--vb-product-badge-sp,var(--vb-sp-s)) * -1);";
		}
 	
	} 
 	 
	
  
		
  	return $css;
}
}
 
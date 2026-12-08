<?php
	function Juna_IT_Image_Gallery_GET_Shortcode_ID($atts, $content = null)
	{
		$atts=shortcode_atts(
			array(
				"id"=>"1"
			),$atts
		);
		return Juna_IT_Image_Gallery_Draw_Shortcode($atts['id']);
	}
	add_shortcode('Juna_Image_Gallery', 'Juna_IT_Image_Gallery_GET_Shortcode_ID');
	function Juna_IT_Image_Gallery_Draw_Shortcode($Iid)
	{
		ob_start();	
			$args = shortcode_atts(array('name' => 'Widget Area','id'=>'hopar_1','description'=>'','class'=>'','before_widget'=>'','after_widget'=>'','before_title'=>'','AFTER_TITLE'=>'','widget_id'=>'1','widget_name'=>'Juna_IT_Image_Gallery'), $atts, 'Juna_IT_Image_Gallery' );
			$Juna_IT_Image_Gallery=new Juna_IT_Image_Gallery;
			$instance=array('gallery_title'=>$Iid);
			$Juna_IT_Image_Gallery->widget($args,$instance);	
			$cont[]= ob_get_contents();
		ob_end_clean();	
		return $cont[0];		
	}
?>
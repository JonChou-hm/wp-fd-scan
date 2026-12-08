<?php
if( !defined( 'ABSPATH') ) exit();
function cyt_form_edit_grid_type( $grid_itens, $grid, $grid_type, $grid_settings, $x ){	
//default, dynamic-posts, dynamic-products, videos, lightbox-gallery, creative


if( $grid_type == 'default' ){ 

/* ******* variables the content ******** */

	// image background
	$image =  $grid_itens [$grid]['grid'][$x]['image-bg']; 
	if( empty($image) ){ $image = plugin_dir_url(__FILE__) . '../../images/image-default-blue.png';}
	$image_value =  $grid_itens [$grid]['grid'][$x]['image-bg']; 	

	// title
	$title = $grid_itens [$grid]['grid'][$x]['title'];

	// title color
	$title_color = $grid_itens [$grid]['grid'][$x]['title-color'];
	if( empty($title_color) ){ $title_color = $grid_settings['title_color']; }
			
	// subtitle		
	$subtitle = $grid_itens [$grid]['grid'][$x]['subtitle'];

	// subtitle color
	$subtitle_color = $grid_itens [$grid]['grid'][$x]['subtitle-color'];
	if(empty($subtitle_color)){ $subtitle_color = $grid_settings['subtitle_color']; }
	
	// subtitle secundary color
	$subtitle_secundary_color = $grid_itens [$grid]['grid'][$x]['subtitle-secundary-color'];
	if(empty($subtitle_secundary_color)){ $subtitle_secundary_color = $grid_settings['subtitle_decoration_color']; }
		
	// link
	$link = $grid_itens [$grid]['grid'][$x]['link'];
			
	// link target		
	$link_target = $grid_itens [$grid]['grid'][$x]['link-target'];	
?>
<?php if($x == 1){ // global fields ?>			
			<input type="hidden" name="dynamic_post_type" value="">
			<input type="hidden" name="dynamic_taxonomy" value="">
			<input type="hidden" name="dynamic_taxonomy_id" value="">
			<input type="hidden" name="dynamic_taxonomy_skip" value="">				
			<input type="hidden" name="products_product_cat_id" value="">
			<input type="hidden" name="products_product_cat_skip" value="">	
<?php } ?>			
 <div class="fj-accordion">
    <div id="accordion-<?php echo $x; ?>" class="fj-accordion__header">
    <?php echo 'Position 0'.$x; ?>
    </div>	
    <div class="fj-accordion__content">
		<div class="attachment-preview-image"> 
		<label class="edit-control-label"><?php _e('Image', GRID_TEXT_DOMAIN); ?></label>
			<div class="divpreview"<?php if( $image != '' ){ ?> style="background-image: url('<?php echo $image; ?>');"  <?php } ?>></div>
			<input type="button" class="button image-upload-button" value="Upload" />
			<input type="text" class="widefat image-url" name="image-bg[<?php echo $x; ?>]" value="<?php if(!empty($image_value)){ echo $image_value; } ?>" />
		</div>
		<hr>
		
		<label class="edit-control-label"><?php _e('Title', GRID_TEXT_DOMAIN); ?></label>
		<input id="title-grid-0<?php echo $x; ?>" name="title[<?php echo $x; ?>]" data-id="grid-0<?php echo $x; ?>" type="text" class="text-type" value="<?php echo $title; ?>" />
		
		<label class="edit-control-label"><?php _e('Title color', GRID_TEXT_DOMAIN); ?></label>
		<input id="title-color-0<?php echo $x; ?>" type="text" name="title-color[<?php echo $x; ?>]" class="gridslider-color-field" value="<?php echo $title_color; ?>" />				
		<hr>
		<label class="edit-control-label"><?php _e('Subtitle', GRID_TEXT_DOMAIN); ?></label>
		<input id="subtitle-grid-0<?php echo $x; ?>" name="subtitle[<?php echo $x; ?>]" data-id="grid-0<?php echo $x; ?>" type="text" class="text-type" value="<?php echo $subtitle; ?>" />
		
		<label class="edit-control-label"><?php _e('Subtitle color', GRID_TEXT_DOMAIN); ?></label>
		<input id="subtitle-color-0<?php echo $x; ?>" type="text" class="gridslider-color-field" name="subtitle-color[<?php echo $x; ?>]" value="<?php echo $subtitle_color; ?>" />
		
		<label class="edit-control-label"><?php _e('Subtitle secundary color', GRID_TEXT_DOMAIN); ?></label>
		<input id="subtitle-secundary-color-0<?php echo $x; ?>" type="text" class="gridslider-color-field" name="subtitle-secundary-color[<?php echo $x; ?>]" value="<?php echo $subtitle_secundary_color; ?>" />
		<hr>
		<label class="edit-control-label"><?php _e('Link', GRID_TEXT_DOMAIN); ?></label>
		<input id="subtitle-grid-0<?php echo $x; ?>" name="link[<?php echo $x; ?>]" data-id="grid-0<?php echo $x; ?>" type="text" class="text-type" value="<?php echo $link; ?>" />
		
		<label class="edit-control-label"><?php _e('Open link in', GRID_TEXT_DOMAIN); ?></label>		
		 <select id="link-target-0<?php echo $x; ?>" name="link-target[<?php echo $x; ?>]" >
			<option value="_parent" <?php if (!empty($link_target) && ($link_target === '_parent')) { echo 'selected="selected"'; } ?> /><?php _e('Same window', GRID_TEXT_DOMAIN); ?></option> 
			<option value="_blank" <?php if (!empty($link_target) && ($link_target === '_blank')) { echo 'selected="selected"'; } ?> /><?php _e('New window', GRID_TEXT_DOMAIN); ?></option>
         </select>
		<div style="display: none;">
		<?php //  Unused fields ?>
			<input type="hidden" name="video_type[<?php echo $x; ?>]" value="">
			<input type="hidden" name="video_id[<?php echo $x; ?>]" value="">
			<input type="hidden" name="specific_post[<?php echo $x; ?>]" value="">
			<input type="hidden" name="gd_post_type[<?php echo $x; ?>]" value="">
			<input type="hidden" name="gd_taxonomy[<?php echo $x; ?>]" value="">
			<input type="hidden" name="gd_taxonomy_id[<?php echo $x; ?>]" value="">
			<input type="hidden" name="post_type_skip[<?php echo $x; ?>]" value="">
			<input type="hidden" name="specific_product[<?php echo $x; ?>]" value="">
			<input type="hidden" name="gd_product_cat_id[<?php echo $x; ?>]" value="">
			<input type="hidden" name="product_skip[<?php echo $x; ?>]" value="">			
		</div>	
	</div>
</div>
<?php }	// ************** End Default ***************
elseif( $grid_type == 'dynamic-posts' ){ 
	
	/* ******* variables the content ******** */

	// image background
	$image =  $grid_itens [$grid]['grid'][$x]['image-bg']; 
	if( empty($image) ){ $image = plugin_dir_url(__FILE__) . '../../images/image-default-blue.png';}
	$image_value =  $grid_itens [$grid]['grid'][$x]['image-bg']; 	

	// title
	$title = $grid_itens [$grid]['grid'][$x]['title'];

	// title color
	$title_color = $grid_itens [$grid]['grid'][$x]['title-color'];
	if( empty($title_color) ){ $title_color = $grid_settings['title_color']; }
			
	// subtitle		
	$subtitle = $grid_itens [$grid]['grid'][$x]['subtitle'];

	// subtitle color
	$subtitle_color = $grid_itens [$grid]['grid'][$x]['subtitle-color'];
	if(empty($subtitle_color)){ $subtitle_color = $grid_settings['subtitle_color']; }
	
	// subtitle secundary color
	$subtitle_secundary_color = $grid_itens [$grid]['grid'][$x]['subtitle-secundary-color'];
	if(empty($subtitle_secundary_color)){ $subtitle_secundary_color = $grid_settings['subtitle_decoration_color']; }
		
	// link
	$link = $grid_itens [$grid]['grid'][$x]['link'];
			
	// link target		
	$link_target = $grid_itens [$grid]['grid'][$x]['link-target'];	
?>	
<?php if($x == 1){ // global fields ?>			
			<input type="hidden" name="dynamic_post_type" value="">
			<input type="hidden" name="dynamic_taxonomy" value="">
			<input type="hidden" name="dynamic_taxonomy_id" value="">
			<input type="hidden" name="dynamic_taxonomy_skip" value="">			
			<input type="hidden" name="products_product_cat_id" value="">
			<input type="hidden" name="products_product_cat_skip" value="">	
<div class="fj-accordion">
    <div id="accordion-global" class="fj-accordion__header">
    <?php echo 'Global'; ?>
    </div>	
    <div class="fj-accordion__content">
		<p>
		<?php _e('When selecting a global category, category settings at each position will be ignored.', GRID_TEXT_DOMAIN); ?><br /><br />
		<?php _e('You can also set the title and subtitle color individually at each position.', GRID_TEXT_DOMAIN); ?>
		</p>
		<label class="edit-control-label"><?php _e('Select a category', GRID_TEXT_DOMAIN); ?></label>		
		 <?php                                
            $dynamic_cat = $grid_itens [$grid]['dynamic']['grid_taxonomy_id'];                               
            $args1 = array(
            'show_option_all'    => 'All categories',
            'show_option_none' => __( 'Disabled', GRID_TEXT_DOMAIN ),
            'show_count'       => 1,
            'orderby'          => 'name',
            'echo'             => 0,
            'selected'           => -1,
            'name' => 'dynamic_taxonomy_id', 
            'id' => 'grid_taxonomy_id',
            'taxonomy' => 'category',
            'selected' => $dynamic_cat,
            'value_field'  => 'term_id',    
            );
			echo wp_dropdown_categories( $args1 ); 
		?>
		 
		<label class="edit-control-label"><?php _e('Off Set', GRID_TEXT_DOMAIN); ?></label>
		<?php $dynamic_taxonomy_skip = $grid_itens [$grid]['dynamic']['grid_taxonomy_skip']; ?>
		<input name="dynamic_taxonomy_skip" min="0" max="9999" step="1" type="number" class="dimension" value="<?php echo $dynamic_taxonomy_skip; ?>">	
		 
	</div>
</div>



<?php } ?>
 <div class="fj-accordion">
    <div id="accordion-<?php echo $x; ?>" class="fj-accordion__header">
    <?php echo 'Position 0'.$x; ?>
    </div>	
    <div class="fj-accordion__content">
	
		<input type="hidden" class="widefat image-url" name="image-bg[<?php echo $x; ?>]" value="" />
		<input type="hidden" id="title-grid-0<?php echo $x; ?>" name="title[<?php echo $x; ?>]" class="text-type" value="" />
		
		<label class="edit-control-label"><?php _e('Title color', GRID_TEXT_DOMAIN); ?></label>
		<input id="title-color-0<?php echo $x; ?>" type="text" name="title-color[<?php echo $x; ?>]" class="gridslider-color-field" value="<?php echo $title_color; ?>" />				
		<hr>		
		<input type="hidden" id="subtitle-grid-0<?php echo $x; ?>" name="subtitle[<?php echo $x; ?>]" class="text-type" value="" />
		
		<label class="edit-control-label"><?php _e('Subtitle color', GRID_TEXT_DOMAIN); ?></label>
		<input id="subtitle-color-0<?php echo $x; ?>" type="text" class="gridslider-color-field" name="subtitle-color[<?php echo $x; ?>]" value="<?php echo $subtitle_color; ?>" />
		
		<label class="edit-control-label"><?php _e('Subtitle secundary color', GRID_TEXT_DOMAIN); ?></label>
		<input id="subtitle-secundary-color-0<?php echo $x; ?>" type="text" class="gridslider-color-field" name="subtitle-secundary-color[<?php echo $x; ?>]" value="<?php echo $subtitle_secundary_color; ?>" />
		<hr>
		
		<input type="hidden" id="subtitle-grid-0<?php echo $x; ?>" name="link[<?php echo $x; ?>]" class="text-type" value="" />
		<input type="hidden" name="link-target[<?php echo $x; ?>]" class="text-type" value="" />
		<?php $dynamic_cat = $grid_itens [$grid]['dynamic']['grid_taxonomy_id'];  ?>
		<div class="grids-cat" <?php if($dynamic_cat === '-1'){ echo 'style="display: block;"'; } else { echo 'style="display: none;"'; } ?>>
			<label class="edit-control-label"><?php _e('Select a category', GRID_TEXT_DOMAIN); ?></label>		
			 <?php   				
				$dynamic_cat_2 = $grid_itens [$grid]['grid'][$x]['taxonomy_id'];                               
				$args1 = array(
				'show_option_all'    => 'All categories',
				//'show_option_none' => __( 'None', GRID_TEXT_DOMAIN ),
				'show_count'       => 1,
				'orderby'          => 'name',
				'echo'             => 0,
				'selected'           => -1,
				'name' => "gd_taxonomy_id[$x]", 
				'id' => 'grid_taxonomy_id',
				'taxonomy' => 'category',
				'selected' => $dynamic_cat_2,
				'value_field'  => 'term_id',    
				);
				echo wp_dropdown_categories( $args1 ); 
			?>
			 
			<label class="edit-control-label"><?php _e('Off Set', GRID_TEXT_DOMAIN); ?></label>
			<?php $dynamic_taxonomy_skip = $grid_itens [$grid]['grid'][$x]['post_type_skip']; ?>
			<input name="post_type_skip[<?php echo $x; ?>]" min="0" max="9999" step="1" type="number" class="dimension" value="<?php echo $dynamic_taxonomy_skip; ?>">	
		</div>
		<div style="display: none;">
		<?php //  Unused fields ?>
			<input type="hidden" name="video_type[<?php echo $x; ?>]" value="">
			<input type="hidden" name="video_id[<?php echo $x; ?>]" value="">
			<input type="hidden" name="specific_post[<?php echo $x; ?>]" value="">
			<input type="hidden" name="gd_post_type[<?php echo $x; ?>]" value="post">
			<input type="hidden" name="gd_taxonomy[<?php echo $x; ?>]" value="category">
			<?php /*<input type="hidden" name="gd_taxonomy_id[<?php echo $x; ?>]" value="">*/?>
			<?php /*<input type="hidden" name="post_type_skip[<?php echo $x; ?>]" value="">*/?>
			<input type="hidden" name="specific_product[<?php echo $x; ?>]" value="">
			<input type="hidden" name="gd_product_cat_id[<?php echo $x; ?>]" value="">
			<input type="hidden" name="product_skip[<?php echo $x; ?>]" value="">					
		</div>	
	</div>
</div>
	
<?php }
elseif($grid_type == 'dynamic-products'){ 
	
	/* ******* variables the content ******** */

	// image background
	/*$image =  $grid_itens [$grid]['grid'][$x]['image-bg']; 
	if( empty($image) ){ $image = plugin_dir_url(__FILE__) . '../../images/image-default-blue.png';}
	$image_value =  $grid_itens [$grid]['grid'][$x]['image-bg']; */	

	// title
	/*$title = $grid_itens [$grid]['grid'][$x]['title'];*/

	// title color
	$title_color = $grid_itens [$grid]['grid'][$x]['title-color'];
	if( empty($title_color) ){ $title_color = $grid_settings['title_color']; }
			
	// subtitle		
	/*$subtitle = $grid_itens [$grid]['grid'][$x]['subtitle'];*/

	// subtitle color
	$subtitle_color = $grid_itens [$grid]['grid'][$x]['subtitle-color'];
	if(empty($subtitle_color)){ $subtitle_color = $grid_settings['subtitle_color']; }
	
	// subtitle secundary color
	$subtitle_secundary_color = $grid_itens [$grid]['grid'][$x]['subtitle-secundary-color'];
	if(empty($subtitle_secundary_color)){ $subtitle_secundary_color = $grid_settings['subtitle_decoration_color']; }
		
	// link
	/*$link = $grid_itens [$grid]['grid'][$x]['link'];*/
			
	// link target		
	/*$link_target = $grid_itens [$grid]['grid'][$x]['link-target'];*/	
?>	
<?php if($x == 1){ // global fields ?>			
			<input type="hidden" name="dynamic_post_type" value="">
			<input type="hidden" name="dynamic_taxonomy" value="">
			<input type="hidden" name="dynamic_taxonomy_id" value="">
			<input type="hidden" name="dynamic_taxonomy_skip" value="">			
			<input type="hidden" name="products_product_cat_id" value="">
			<input type="hidden" name="products_product_cat_skip" value="">	
<div class="fj-accordion">
    <div id="accordion-global" class="fj-accordion__header">
    <?php echo 'Global'; ?>
    </div>	
    <div class="fj-accordion__content">
		<p>
		<?php _e('When selecting a global category, category settings at each position will be ignored.', GRID_TEXT_DOMAIN); ?><br /><br />
		<?php _e('You can also set the title and subtitle color individually at each position.', GRID_TEXT_DOMAIN); ?>
		</p>
		<label class="edit-control-label"><?php _e('Select a category', GRID_TEXT_DOMAIN); ?></label>		
		 <?php                                
            $dynamic_cat = $grid_itens [$grid]['products']['grid_product_cat_id'];                               
            $args1 = array(
            'show_option_all'    => 'All categories',
            'show_option_none' => __( 'Disabled', GRID_TEXT_DOMAIN ),
            'show_count'       => 1,
            'orderby'          => 'name',
            'echo'             => 0,
            'selected'           => -1,
            'name' => 'products_product_cat_id', 
            'id' => 'grid_product_cat_id',
            'taxonomy' => 'product_cat',
            'selected' => $dynamic_cat,
            'value_field'  => 'term_id',    
            );
			echo wp_dropdown_categories( $args1 ); 
		?>
		 
		<label class="edit-control-label"><?php _e('Off Set', GRID_TEXT_DOMAIN); ?></label>
		<?php $products_product_cat_skip = $grid_itens [$grid]['products']['grid_product_cat_skip']; ?>
		<input name="products_product_cat_skip" min="0" max="9999" step="1" type="number" class="dimension" value="<?php echo $products_product_cat_skip; ?>">	
		 
	</div>
</div>
<?php } ?>
 <div class="fj-accordion">
    <div id="accordion-<?php echo $x; ?>" class="fj-accordion__header">
    <?php echo 'Position 0'.$x; ?>
    </div>	
    <div class="fj-accordion__content">
	
		<input type="hidden" class="widefat image-url" name="image-bg[<?php echo $x; ?>]" value="" />
		<input type="hidden" id="title-grid-0<?php echo $x; ?>" name="title[<?php echo $x; ?>]" class="text-type" value="" />
		
		<label class="edit-control-label"><?php _e('Title color', GRID_TEXT_DOMAIN); ?></label>
		<input id="title-color-0<?php echo $x; ?>" type="text" name="title-color[<?php echo $x; ?>]" class="gridslider-color-field" value="<?php echo $title_color; ?>" />				
		<hr>		
		<input type="hidden" id="subtitle-grid-0<?php echo $x; ?>" name="subtitle[<?php echo $x; ?>]" class="text-type" value="" />
		
		<label class="edit-control-label"><?php _e('Subtitle color', GRID_TEXT_DOMAIN); ?></label>
		<input id="subtitle-color-0<?php echo $x; ?>" type="text" class="gridslider-color-field" name="subtitle-color[<?php echo $x; ?>]" value="<?php echo $subtitle_color; ?>" />
		
		<label class="edit-control-label"><?php _e('Subtitle secundary color', GRID_TEXT_DOMAIN); ?></label>
		<input id="subtitle-secundary-color-0<?php echo $x; ?>" type="text" class="gridslider-color-field" name="subtitle-secundary-color[<?php echo $x; ?>]" value="<?php echo $subtitle_secundary_color; ?>" />
		<hr>
		
		<input type="hidden" id="subtitle-grid-0<?php echo $x; ?>" name="link[<?php echo $x; ?>]" class="text-type" value="" />
		<input type="hidden" name="link-target[<?php echo $x; ?>]" class="text-type" value="" />
		<?php $dynamic_cat = $grid_itens [$grid]['dynamic']['grid_taxonomy_id'];  ?>
		<div class="grids-cat" <?php if($dynamic_cat === '-1'){ echo 'style="display: block;"'; } else { echo 'style="display: none;"'; } ?>>
			<label class="edit-control-label"><?php _e('Select a category', GRID_TEXT_DOMAIN); ?></label>		
			 <?php   				
				$dynamic_cat_2 = $grid_itens [$grid]['grid'][$x]['product_cat_id'];                               
				$args1 = array(
				'show_option_all'    => 'All categories',
				//'show_option_none' => __( 'None', GRID_TEXT_DOMAIN ),
				'show_count'       => 1,
				'orderby'          => 'name',
				'echo'             => 0,
				'selected'           => -1,
				'name' => "gd_product_cat_id[$x]", 
				'id' => 'grid_product_taxonomy_id',
				'taxonomy' => 'product_cat',
				'selected' => $dynamic_cat_2,
				'value_field'  => 'term_id',    
				);
				echo wp_dropdown_categories( $args1 ); 
			?>
			 
			<label class="edit-control-label"><?php _e('Off Set', GRID_TEXT_DOMAIN); ?></label>
			<?php $product_skip = $grid_itens [$grid]['grid'][$x]['product_skip']; ?>
			<input name="product_skip[<?php echo $x; ?>]" min="0" max="9999" step="1" type="number" class="dimension" value="<?php echo $product_skip; ?>">	
		</div>
		<div style="display: none;">
		<?php //  Unused fields ?>
			<input type="hidden" name="video_type[<?php echo $x; ?>]" value="">
			<input type="hidden" name="video_id[<?php echo $x; ?>]" value="">
			<input type="hidden" name="specific_post[<?php echo $x; ?>]" value="">
			<input type="hidden" name="gd_post_type[<?php echo $x; ?>]" value="product">
			<input type="hidden" name="gd_taxonomy[<?php echo $x; ?>]" value="product_cat">
			<input type="hidden" name="gd_taxonomy_id[<?php echo $x; ?>]" value="">
			<input type="hidden" name="post_type_skip[<?php echo $x; ?>]" value="">
			<input type="hidden" name="specific_product[<?php echo $x; ?>]" value="">
			<?php /*<input type="hidden" name="gd_product_cat_id[<?php echo $x; ?>]" value="">*/ ?>
			<?php /*<input type="hidden" name="product_skip[<?php echo $x; ?>]" value="">*/ ?>					
		</div>	
	</div>
</div>	
	
<?php } elseif($grid_type == 'lightbox-gallery'){
	
	/* ******* variables the content ******** */

	// image background
	$image =  $grid_itens [$grid]['grid'][$x]['image-bg']; 
	if( empty($image) ){ $image = plugin_dir_url(__FILE__) . '../../images/image-default-blue.png';}
	$image_value =  $grid_itens [$grid]['grid'][$x]['image-bg']; 	

	// title
	$title = $grid_itens [$grid]['grid'][$x]['title'];

	// title color
	$title_color = $grid_itens [$grid]['grid'][$x]['title-color'];
	if( empty($title_color) ){ $title_color = $grid_settings['title_color']; }
			
	// subtitle		
	$subtitle = $grid_itens [$grid]['grid'][$x]['subtitle'];

	// subtitle color
	$subtitle_color = $grid_itens [$grid]['grid'][$x]['subtitle-color'];
	if(empty($subtitle_color)){ $subtitle_color = $grid_settings['subtitle_color']; }
	
	// subtitle secundary color
	$subtitle_secundary_color = $grid_itens [$grid]['grid'][$x]['subtitle-secundary-color'];
	if(empty($subtitle_secundary_color)){ $subtitle_secundary_color = $grid_settings['subtitle_decoration_color']; }
		
	// link
	$link = $grid_itens [$grid]['grid'][$x]['link'];
			
	// link target		
	$link_target = $grid_itens [$grid]['grid'][$x]['link-target'];	
?>
<?php if($x == 1){ // global fields ?>			
			<input type="hidden" name="dynamic_post_type" value="">
			<input type="hidden" name="dynamic_taxonomy" value="">
			<input type="hidden" name="dynamic_taxonomy_id" value="">
			<input type="hidden" name="dynamic_taxonomy_skip" value="">				
			<input type="hidden" name="products_product_cat_id" value="">
			<input type="hidden" name="products_product_cat_skip" value="">	
<?php } ?>			
 <div class="fj-accordion">
    <div id="accordion-<?php echo $x; ?>" class="fj-accordion__header">
    <?php echo 'Position 0'.$x; ?>
    </div>	
    <div class="fj-accordion__content">
		<div class="attachment-preview-image"> 
		<label class="edit-control-label"><?php _e('Image', GRID_TEXT_DOMAIN); ?></label>
			<div class="divpreview"<?php if( $image != '' ){ ?> style="background-image: url('<?php echo $image; ?>');"  <?php } ?>></div>
			<input type="button" class="button image-upload-button" value="Upload" />
			<input type="text" class="widefat image-url" name="image-bg[<?php echo $x; ?>]" value="<?php if(!empty($image_value)){ echo $image_value; } ?>" />
		</div>
		<hr>
		
		<label class="edit-control-label"><?php _e('Title', GRID_TEXT_DOMAIN); ?></label>
		<input id="title-grid-0<?php echo $x; ?>" name="title[<?php echo $x; ?>]" data-id="grid-0<?php echo $x; ?>" type="text" class="text-type" value="<?php echo $title; ?>" />
		
		<label class="edit-control-label"><?php _e('Title color', GRID_TEXT_DOMAIN); ?></label>
		<input id="title-color-0<?php echo $x; ?>" type="text" name="title-color[<?php echo $x; ?>]" class="gridslider-color-field" value="<?php echo $title_color; ?>" />				
		<hr>
		<label class="edit-control-label"><?php _e('Subtitle', GRID_TEXT_DOMAIN); ?></label>
		<input id="subtitle-grid-0<?php echo $x; ?>" name="subtitle[<?php echo $x; ?>]" data-id="grid-0<?php echo $x; ?>" type="text" class="text-type" value="<?php echo $subtitle; ?>" />
		
		<label class="edit-control-label"><?php _e('Subtitle color', GRID_TEXT_DOMAIN); ?></label>
		<input id="subtitle-color-0<?php echo $x; ?>" type="text" class="gridslider-color-field" name="subtitle-color[<?php echo $x; ?>]" value="<?php echo $subtitle_color; ?>" />
		
		<label class="edit-control-label"><?php _e('Subtitle secundary color', GRID_TEXT_DOMAIN); ?></label>
		<input id="subtitle-secundary-color-0<?php echo $x; ?>" type="text" class="gridslider-color-field" name="subtitle-secundary-color[<?php echo $x; ?>]" value="<?php echo $subtitle_secundary_color; ?>" />
		<hr>
		<label class="edit-control-label"><?php _e('Link', GRID_TEXT_DOMAIN); ?></label>
		<input id="subtitle-grid-0<?php echo $x; ?>" name="link[<?php echo $x; ?>]" data-id="grid-0<?php echo $x; ?>" type="text" class="text-type" value="<?php echo $link; ?>" />
		
		<label class="edit-control-label"><?php _e('Open link in', GRID_TEXT_DOMAIN); ?></label>		
		 <select id="link-target-0<?php echo $x; ?>" name="link-target[<?php echo $x; ?>]" >
			<option value="_parent" <?php if (!empty($link_target) && ($link_target === '_parent')) { echo 'selected="selected"'; } ?> /><?php _e('Same window', GRID_TEXT_DOMAIN); ?></option> 
			<option value="_blank" <?php if (!empty($link_target) && ($link_target === '_blank')) { echo 'selected="selected"'; } ?> /><?php _e('New window', GRID_TEXT_DOMAIN); ?></option>
         </select>
		<div style="display: none;">
		<?php //  Unused fields ?>
			<input type="hidden" name="video_type[<?php echo $x; ?>]" value="">
			<input type="hidden" name="video_id[<?php echo $x; ?>]" value="">
			<input type="hidden" name="specific_post[<?php echo $x; ?>]" value="">
			<input type="hidden" name="gd_post_type[<?php echo $x; ?>]" value="">
			<input type="hidden" name="gd_taxonomy[<?php echo $x; ?>]" value="">
			<input type="hidden" name="gd_taxonomy_id[<?php echo $x; ?>]" value="">
			<input type="hidden" name="post_type_skip[<?php echo $x; ?>]" value="">
			<input type="hidden" name="specific_product[<?php echo $x; ?>]" value="">
			<input type="hidden" name="gd_product_cat_id[<?php echo $x; ?>]" value="">
			<input type="hidden" name="product_skip[<?php echo $x; ?>]" value="">			
		</div>	
	</div>
</div>
<?php // ************** End Lightbox ***************
	} elseif($grid_type == 'videos'){ 
	
	/* ******* variables the content ******** */

	// image background
	$image =  $grid_itens [$grid]['grid'][$x]['image-bg']; 
	if( empty($image) ){ $image = plugin_dir_url(__FILE__) . '../../images/image-default-blue.png';}
	$image_value =  $grid_itens [$grid]['grid'][$x]['image-bg']; 	
	
	// Video
	$video_type = $grid_itens [$grid]['grid'][$x]['video_type'];
	$video_id = $grid_itens [$grid]['grid'][$x]['video_id'];
	if($video_type == 'youtube'){ $video_help = 'youtube'; } elseif($video_type == ''){ $video_help = 'youtube'; } else { $video_help = 'vimeo'; }
	
	
	// title
	$title = $grid_itens [$grid]['grid'][$x]['title'];

	// title color
	$title_color = $grid_itens [$grid]['grid'][$x]['title-color'];
	if( empty($title_color) ){ $title_color = $grid_settings['title_color']; }
			
	// subtitle		
	$subtitle = $grid_itens [$grid]['grid'][$x]['subtitle'];

	// subtitle color
	$subtitle_color = $grid_itens [$grid]['grid'][$x]['subtitle-color'];
	if(empty($subtitle_color)){ $subtitle_color = $grid_settings['subtitle_color']; }
	
	// subtitle secundary color
	$subtitle_secundary_color = $grid_itens [$grid]['grid'][$x]['subtitle-secundary-color'];
	if(empty($subtitle_secundary_color)){ $subtitle_secundary_color = $grid_settings['subtitle_decoration_color']; }
		
	// link
	$link = $grid_itens [$grid]['grid'][$x]['link'];
			
	// link target		
	$link_target = $grid_itens [$grid]['grid'][$x]['link-target'];	
?>
<?php if($x == 1){ // global fields ?>			
			<input type="hidden" name="dynamic_post_type" value="">
			<input type="hidden" name="dynamic_taxonomy" value="">
			<input type="hidden" name="dynamic_taxonomy_id" value="">
			<input type="hidden" name="dynamic_taxonomy_skip" value="">				
			<input type="hidden" name="products_product_cat_id" value="">
			<input type="hidden" name="products_product_cat_skip" value="">	
<?php } ?>			
 <div class="fj-accordion">
    <div id="accordion-<?php echo $x; ?>" class="fj-accordion__header">
    <?php echo 'Position 0'.$x; ?>
    </div>	
    <div class="fj-accordion__content">
		<label class="edit-control-label"><?php _e('Video type', GRID_TEXT_DOMAIN); ?></label>		
		<select id="video-type-0<?php echo $x; ?>" name="video_type[<?php echo $x; ?>]" class="video-type-select">
			<option value="youtube" <?php if (!empty($video_type) && ($video_type === 'youtube')) { echo 'selected="selected"'; } ?> data-id="yhelp-grid-0<?php echo $x; ?>" /><?php _e('Youtube', GRID_TEXT_DOMAIN); ?></option> 
			<option value="vimeo" <?php if (!empty($video_type) && ($video_type === 'vimeo')) { echo 'selected="selected"'; } ?> data-id="vhelp-grid-0<?php echo $x; ?>" /><?php _e('Vimeo', GRID_TEXT_DOMAIN); ?></option>
        </select>
								
		<label class="edit-control-label"><?php _e('Video ID', GRID_TEXT_DOMAIN); ?></label>
		<input id="video_id-grid-0<?php echo $x; ?>" name="video_id[<?php echo $x; ?>]" data-id="grid-0<?php echo $x; ?>" type="text" class="text-type" value="<?php echo $video_id; ?>" />
			<p id="yhelp-grid-0<?php echo $x; ?>" class="help-video" style="<?php if($video_help == 'youtube'){ echo 'display: block;'; } else { echo 'display: none;'; } ?>"><?php _e('Examples for youtube below:', GRID_TEXT_DOMAIN); ?><br>https://www.youtube.com/watch?v=H7NmtOvriEw<br>Video ID = H7NmtOvriEw</p>
			<p id="vhelp-grid-0<?php echo $x; ?>" class="help-video" style="<?php if($video_help == 'vimeo'){ echo 'display: block;'; } else { echo 'display: none;'; } ?>"><?php _e('Examples for vimeo below:', GRID_TEXT_DOMAIN); ?><br>http://vimeo.com/87085974<br>Video ID = 87085974</p>
		<hr>
		
		<div class="attachment-preview-image"> 
		<label class="edit-control-label"><?php _e('Image', GRID_TEXT_DOMAIN); ?></label>
			<div class="divpreview"<?php if( $image != '' ){ ?> style="background-image: url('<?php echo $image; ?>');"  <?php } ?>></div>
			<input type="button" class="button image-upload-button" value="Upload" />
			<input type="text" class="widefat image-url" name="image-bg[<?php echo $x; ?>]" value="<?php if(!empty($image_value)){ echo $image_value; } ?>" />
		</div>
		<hr>
		
		
		<label class="edit-control-label"><?php _e('Title', GRID_TEXT_DOMAIN); ?></label>
		<input id="title-grid-0<?php echo $x; ?>" name="title[<?php echo $x; ?>]" data-id="grid-0<?php echo $x; ?>" type="text" class="text-type" value="<?php echo $title; ?>" />
		
		<label class="edit-control-label"><?php _e('Title color', GRID_TEXT_DOMAIN); ?></label>
		<input id="title-color-0<?php echo $x; ?>" type="text" name="title-color[<?php echo $x; ?>]" class="gridslider-color-field" value="<?php echo $title_color; ?>" />				
		<hr>
		<label class="edit-control-label"><?php _e('Subtitle', GRID_TEXT_DOMAIN); ?></label>
		<input id="subtitle-grid-0<?php echo $x; ?>" name="subtitle[<?php echo $x; ?>]" data-id="grid-0<?php echo $x; ?>" type="text" class="text-type" value="<?php echo $subtitle; ?>" />
		
		<label class="edit-control-label"><?php _e('Subtitle color', GRID_TEXT_DOMAIN); ?></label>
		<input id="subtitle-color-0<?php echo $x; ?>" type="text" class="gridslider-color-field" name="subtitle-color[<?php echo $x; ?>]" value="<?php echo $subtitle_color; ?>" />
		
		<label class="edit-control-label"><?php _e('Subtitle secundary color', GRID_TEXT_DOMAIN); ?></label>
		<input id="subtitle-secundary-color-0<?php echo $x; ?>" type="text" class="gridslider-color-field" name="subtitle-secundary-color[<?php echo $x; ?>]" value="<?php echo $subtitle_secundary_color; ?>" />
		<hr>
		<label class="edit-control-label"><?php _e('Link', GRID_TEXT_DOMAIN); ?></label>
		<input id="subtitle-grid-0<?php echo $x; ?>" name="link[<?php echo $x; ?>]" data-id="grid-0<?php echo $x; ?>" type="text" class="text-type" value="<?php echo $link; ?>" />
		
		<label class="edit-control-label"><?php _e('Open link in', GRID_TEXT_DOMAIN); ?></label>		
		 <select id="link-target-0<?php echo $x; ?>" name="link-target[<?php echo $x; ?>]" >
			<option value="_parent" <?php if (!empty($link_target) && ($link_target === '_parent')) { echo 'selected="selected"'; } ?> /><?php _e('Same window', GRID_TEXT_DOMAIN); ?></option> 
			<option value="_blank" <?php if (!empty($link_target) && ($link_target === '_blank')) { echo 'selected="selected"'; } ?> /><?php _e('New window', GRID_TEXT_DOMAIN); ?></option>
         </select>
		<div style="display: none;">
		<?php //  Unused fields ?>
			<?php /*<input type="hidden" name="video_type[<?php echo $x; ?>]" value="">
			<input type="hidden" name="video_id[<?php echo $x; ?>]" value="">*/ ?>
			<input type="hidden" name="specific_post[<?php echo $x; ?>]" value="">
			<input type="hidden" name="gd_post_type[<?php echo $x; ?>]" value="">
			<input type="hidden" name="gd_taxonomy[<?php echo $x; ?>]" value="">
			<input type="hidden" name="gd_taxonomy_id[<?php echo $x; ?>]" value="">
			<input type="hidden" name="post_type_skip[<?php echo $x; ?>]" value="">
			<input type="hidden" name="specific_product[<?php echo $x; ?>]" value="">
			<input type="hidden" name="gd_product_cat_id[<?php echo $x; ?>]" value="">
			<input type="hidden" name="product_skip[<?php echo $x; ?>]" value="">			
		</div>	
	</div>
</div>
	
<?php
	
} 

}
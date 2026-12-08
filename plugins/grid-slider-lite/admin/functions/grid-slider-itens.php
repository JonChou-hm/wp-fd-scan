<?php 
if( !defined( 'ABSPATH') ) { exit(); }
function cyt_grid_slider_itens($edit_slider, $screen_page){ 

if(isset($_POST['add_new_grider'])){	
		$var = get_post_meta($edit_slider, 'grid_itens', true);
		
		$grid_layout = sanitize_text_field($_POST['grid_layout']);
		$grid_type = sanitize_text_field($_POST['grid_type']);
		$grid_status = sanitize_text_field($_POST['grid_status']);
		
		if( $grid_layout!= 1 ){
			
			echo '<p style="color: red;">Action not allowed!</p>';
			
		} else {
		
		if($var){
			$key = count($var)-1;			
			$p = $key+1;
			$grid_property_new ['property']['grid_layout'] = $grid_layout;
			$grid_property_new ['property']['grid_type'] = $grid_type; 
			$grid_property_new ['property']['grid_status'] = $grid_status;
			
			// for dynamics grids
			//$grid_property_new ['dynamic']['grid_global'] = 'no';
			$grid_property_new ['dynamic']['grid_post_type'] = 'post';
			$grid_property_new ['dynamic']['grid_taxonomy'] = 'category';
			$grid_property_new ['dynamic']['grid_taxonomy_id'] = '0';
			$grid_property_new ['dynamic']['grid_taxonomy_skip'] = '0';
			
				
			// for products grids
			//$grid_property_new ['products']['grid_global'] = 'no';
			$grid_property_new ['products']['grid_product_cat_id'] = '0';
			$grid_property_new ['products']['grid_product_cat_skip'] = '0';
			
			
			$grids = cyt_itens_grid_count($grid_layout);			
			
			for ($x = 1; $x <= $grids; $x++) {
				
				$grid_property_new ['grid'][$x]['title'] = 'Title Here';
				$grid_property_new ['grid'][$x]['title-color'] = '';
				$grid_property_new ['grid'][$x]['subtitle'] = 'Subtitle';
				$grid_property_new ['grid'][$x]['subtitle-color'] = '';
				$grid_property_new ['grid'][$x]['subtitle-secundary-color'] = '';
				$grid_property_new ['grid'][$x]['link'] = '';
				$grid_property_new ['grid'][$x]['link-target'] = '';
				$grid_property_new ['grid'][$x]['image-bg'] = '';
				// for videos
				$grid_property_new ['grid'][$x]['video_type'] = '';
				$grid_property_new ['grid'][$x]['video_id'] = '';
				// for dynamic
				$grid_property_new ['grid'][$x]['specific_post'] = '';
				$grid_property_new ['grid'][$x]['post_type'] = '';
				$grid_property_new ['grid'][$x]['taxonomy'] = '';
				$grid_property_new ['grid'][$x]['taxonomy_id'] = '';
				$grid_property_new ['grid'][$x]['post_type_skip'] = '';	
				// for products
				$grid_property_new ['grid'][$x]['specific_product'] = '';
				$grid_property_new ['grid'][$x]['product_cat_id'] = '';				
				$grid_property_new ['grid'][$x]['product_skip'] = '';	
			}
			
			$var = get_post_meta($edit_slider, 'grid_itens', true);
						
			$grid_property = cyt_array_insert_after($key, $var, $p, $grid_property_new);			
			
			update_post_meta( $edit_slider, 'grid_itens', $grid_property );
		
		} else {
			$grid_property_new [0]['property']['grid_layout'] = $grid_layout;
			$grid_property_new [0]['property']['grid_type'] = $grid_type; 
			$grid_property_new [0]['property']['grid_status'] = $grid_status; 
			
			// for dynamics grids
			//$grid_property_new [0]['dynamic']['grid_global'] = 'no';
			$grid_property_new [0]['dynamic']['grid_post_type'] = 'post';
			$grid_property_new [0]['dynamic']['grid_taxonomy'] = 'category';
			$grid_property_new [0]['dynamic']['grid_taxonomy_id'] = '0';
			$grid_property_new [0]['dynamic']['grid_taxonomy_skip'] = '0';
			
				
			// for products grids
			//$grid_property_new [0]['products']['grid_global'] = 'no';
			$grid_property_new [0]['products']['grid_product_cat_id'] = '0';
			$grid_property_new [0]['products']['grid_product_cat_skip'] = '0';
				
			
			$grids = cyt_itens_grid_count($grid_layout);
			for ($x = 1; $x <= $grids; $x++) {
				
				$grid_property_new [0]['grid'][$x]['title'] = 'Title Here';
				$grid_property_new [0]['grid'][$x]['title-color'] = '';
				$grid_property_new [0]['grid'][$x]['subtitle'] = 'Subtitle Here';
				$grid_property_new [0]['grid'][$x]['subtitle-color'] = '';
				$grid_property_new [0]['grid'][$x]['subtitle-secundary-color'] = '';
				$grid_property_new [0]['grid'][$x]['link'] = '';
				$grid_property_new [0]['grid'][$x]['link-target'] = '';
				$grid_property_new [0]['grid'][$x]['image-bg'] = '';
				
				// for videos
				$grid_property_new [0]['grid'][$x]['video_type'] = '';
				$grid_property_new [0]['grid'][$x]['video_id'] = '';
				// for dynamic
				$grid_property_new [0]['grid'][$x]['specific_post'] = '';
				$grid_property_new [0]['grid'][$x]['post_type'] = 'post';
				$grid_property_new [0]['grid'][$x]['taxonomy'] = 'category';
				$grid_property_new [0]['grid'][$x]['taxonomy_id'] = '-1';
				$grid_property_new [0]['grid'][$x]['post_type_skip'] = '0';	
				// for products
				$grid_property_new [0]['grid'][$x]['specific_product'] = '';
				$grid_property_new [0]['grid'][$x]['product_cat_id'] = '-1';				
				$grid_property_new [0]['grid'][$x]['product_skip'] = '0';	
				
			}
			
			
			update_post_meta( $edit_slider, 'grid_itens', $grid_property_new );	
		}
		
	}
		
   }
   
   if(isset($_POST['remove_slider_key'])){
	    $remove_id = sanitize_text_field($_POST['remove_slider_key']);
		cyt_remove_slider_grid_key($remove_id, $edit_slider);	
   }
   if(isset($_POST['modify_slider_key'])){
	    $modify_key = sanitize_text_field($_POST['modify_slider_key']);
		$modify_status = sanitize_text_field($_POST['modify_grid_status']);
		cyt_modify_status_slider_grid_key($modify_key, $modify_status, $edit_slider);	
   }
	if(isset($_POST['submit_order'])){
		$var = get_post_meta($edit_slider, 'grid_itens', true);			
		// The variable below is an array and is treated within the loop
		// In the loop I deal with both keys and values
		$new_order_grids = $_POST['order'];	// array
		foreach($new_order_grids as $key => $value){
			
			$key = sanitize_text_field($key); // sanitize key
			$value = sanitize_text_field($value); // sanitize value			
			$new_order[$key]= $var[$value];		
			
		}		
		update_post_meta( $edit_slider, 'grid_itens', $new_order );	
		
	}

?>
<form method="post" action="<?php echo $screen_page."&edit=$edit_slider&aba=2"; ?>" id="grid-form" name="grid-form" class="repeater" enctype="multipart/form-data">
<h2 class="wrap-title"><?php _e('Your Grids', GRID_TEXT_DOMAIN); ?></h2>
		<div id="grid-quick-access">			
			<a class="button" href="#" id="grid-add-slider-grid-button">
						<i class="add dashicons dashicons-plus"></i>
						<span><?php _e('Add New Grider', GRID_TEXT_DOMAIN); ?></span>
			</a>
		</div>
		<div class="clear" style="height: 20px;"></div>
<table id="table-list-slides">
				<thead class="header-table">
					<tr>
						<td><?php _e('Move', GRID_TEXT_DOMAIN); ?></td>
						<td><?php _e('Grid', GRID_TEXT_DOMAIN); ?></td>
						<td class="layout-td"><?php _e('Layout', GRID_TEXT_DOMAIN); ?></td>
						<td><?php _e('Index', GRID_TEXT_DOMAIN); ?></td>
						<td><?php _e('Type', GRID_TEXT_DOMAIN); ?></td>
						<td><?php _e('Status', GRID_TEXT_DOMAIN); ?></td>
						<td><?php _e('Actions', GRID_TEXT_DOMAIN); ?></td>
					</tr>
				</thead>
				<tbody class="object-grid-sortable">
			<?php
				$var = get_post_meta($edit_slider, 'grid_itens', true);
				if($var){
					foreach ( $var as $key => $value ) { 
					
						$grid_layout = $var [$key]['property']['grid_layout']; // get layout number for the grid
						$grid_type = $var [$key]['property']['grid_type']; //  get type for the grid
						$grid_status = $var [$key]['property']['grid_status']; //  get type for the grid					
						if($grid_status != 'activated'){ $filter = 'filter-disabled'; } else { $filter = ''; }
					?>
	
					<tr class="slider-item object-grid" data-id="<?php echo $key; ?>">
						<td><span class="drag-item object-grid-headle-sortable"></span></td>
						<td>
							<span><?php echo $key+1; ?></span>
							<input type="hidden" name="order[]" value="<?php echo $key; ?>">
						</td>
						<td class="preview-td">
									<a href="<?php echo $screen_page.'&edit='.$edit_slider.'&aba=2&grid='.$key; ?>" class="display-link"><span class="grid-preview-image <?php echo $filter; ?>" style="background-image: url('<?php echo $image = plugin_dir_url(__FILE__) . "../../images/layout-$grid_layout.png"; ?>');"></span></a>
						</td>
						<td><span class="text-capitalize"><?php echo $key; ?></span></td>	
						<td><span class="text-capitalize"><?php echo $grid_type; ?></span></td>	
						<td><span class="text-capitalize"><?php echo $grid_status; ?></span></td>	
						<td class="center">
									<div class="inner-slider-actions-sheet-table">
										<span class="slider-actions-table dashicons dashicons-arrow-down-alt2" data-id="<?php echo $key; ?>" ></span>
										<ul class="slider-actions-sheet-table">											
											<li>
												<a href="<?php echo $screen_page.'&edit='.$edit_slider.'&aba=2&grid='.$key; ?>">
													<i class="dashicons dashicons-edit"></i><?php _e('Edit items', GRID_TEXT_DOMAIN); ?></a>								
											</li>
											<li>
												<a class="modify-key" data-id="<?php echo $edit_slider; ?>" data-key="<?php echo $key; ?>" data-status="<?php echo $grid_status; ?>" >
													<i class="dashicons dashicons-yes"></i><?php if($grid_status != 'disabled'){ _e('Disable grid', GRID_TEXT_DOMAIN); } else { _e('Enable grid', GRID_TEXT_DOMAIN); }?></a>
											</li>							
											<li>
												<a class="remove-key" data-id="<?php echo $edit_slider; ?>" data-key="<?php echo $key; ?>" >
													<i class="dashicons dashicons-trash"></i><?php _e('Remove', GRID_TEXT_DOMAIN); ?></a>
											</li>
										</ul>
									</div>
						</td>	
					</tr>
			<?php } 
			
				} else {
					echo '<tr><td colspan="7">';
						_e('No grids found', GRID_TEXT_DOMAIN); 
					echo '</td></tr>';
				}
				 ?>	
				
				</tbody>
				</table>
				<div class="grid-publish">
					<button type="submit" class="button button-primary button-hero" name="submit_order" value="save"><?php _e('Reorder Grids', GRID_TEXT_DOMAIN); ?></button>			
				</div>
				<div class="grid-save-shortcode">
					<p><span><?php _e('Use shortcode:', GRID_TEXT_DOMAIN); ?></span><br><span class="coy-shortcode">
						<input type="text" onfocus="this.select();" readonly="readonly" value="[show-grid-slider id=&quot;<?php echo $edit_slider; ?>&quot;]" class="large-text code">
					</span></p>
					<p><span><?php _e('Use PHP function:', GRID_TEXT_DOMAIN); ?></span><br><span class="coy-shortcode">
						<input type="text" onfocus="this.select();" readonly="readonly" value="echo do_shortcode('[show-grid-slider id=&quot;<?php echo $edit_slider; ?>&quot;]');" class="large-text code">
					</span></p>
				</div>
	</form>
	<div id="form-remove-grid-key" style="display: none;">
		<form id="target-remove" method="post">	
				<?php wp_nonce_field('remove-slider'); ?>					
					<div class="inner">
						<input id="remove-now" type="hidden" name="remove_slider_key" value="">
						<input type="hidden" name="remove_grid_key" value="">						
					</div>
		</form>
	</div>
	<div id="form-modify-grid-key" style="display: none;">
		<form id="target-modify" method="post">	
				<?php wp_nonce_field('modify-slider'); ?>					
					<div class="inner">
						<input id="modify-now" type="hidden" name="modify_slider_key" value="">
						<input id="modify-now-status" type="hidden" name="modify_grid_status" value="">						
					</div>
		</form>
	</div>
<div id="my-custom-forms">
	<div id="close"></div>
	<div id="grid-new-slider">
		<button title="Close this" type="button" class="mfp-close">×</button>
		<div class="content-form">
			<form method="post">	
				<?php wp_nonce_field('add-grid'); ?>
					<h3><?php _e('New Grid Options', GRID_TEXT_DOMAIN); ?></h3>
					<div class="inner">
						<div class="select-layout">
								<div class="select-layout-colum">
									<p><?php _e('Choose a layout', GRID_TEXT_DOMAIN); ?> <span class="dashicons dashicons-editor-help" title="<?php _e('Only layout 1 is available in lite version to know other options click this button.', GRID_TEXT_DOMAIN); ?>"></span></p>
									<?php echo cyt_layouts_grid_metabox(); ?>
								</div>
								<div class="select-layout-colum">
									<div class="layout-image"></div>
									<div class="other-layouts">
									<a href="http://grid-slider.coyotewp.com/" class="button button-primary" target="_blank" title="<?php _e('See all layout options', GRID_TEXT_DOMAIN); ?>"><?php _e('Other layouts', GRID_TEXT_DOMAIN); ?></a>
									</div>								
								</div>								
								<div class="clear"></div>					
						</div>
						<div class="select-type">
								<p><?php _e('Choose a type', GRID_TEXT_DOMAIN); ?></p>
								<select name="grid_type" class="dimension-property">
									<option value="default"><?php _e('Default', GRID_TEXT_DOMAIN); ?></option>
									<option value="dynamic-posts"><?php _e('Dynamic Posts', GRID_TEXT_DOMAIN); ?></option>
									<option value="dynamic-products"><?php _e('Dynamic Products', GRID_TEXT_DOMAIN); ?></option>
									<option value="videos"><?php _e('Videos', GRID_TEXT_DOMAIN); ?></option>
									<option value="lightbox-gallery"><?php _e('Lightbox Gallery', GRID_TEXT_DOMAIN); ?></option>
								</select>		
						</div>
						<div class="select-status">
								<p><?php _e('Choose a status', GRID_TEXT_DOMAIN); ?></p>
								<select name="grid_status" class="dimension-property">
									<option value="activated"><?php _e('Activated', GRID_TEXT_DOMAIN); ?></option>
									<option value="disabled"><?php _e('Disabled', GRID_TEXT_DOMAIN); ?></option>								
								</select>
								
													
						</div>						
						<div class="clear" style="height: 20px;"></div>
						<input type="hidden" name="add_new_grider" value="1">
						<button class="button"><?php _e('Add grid', GRID_TEXT_DOMAIN); ?></button>
					</div>
			</form>
		</div>
	</div>
</div>
<?php
}
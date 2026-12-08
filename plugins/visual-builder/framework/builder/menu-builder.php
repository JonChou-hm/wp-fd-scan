<?php
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Menu Element Options
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_menu_element_options' ) ) {
function vb_menu_element_options($id='') { 
 
 	global $menu_global;
 
	 
  	if(has_filter('vb_menu_options')) {
		 $menu_global = apply_filters('vb_menu_options', $menu_global);
  	}
	if(!empty($id)){
		return vb_empty($menu_global,$id);
	}else{
	return $menu_global;
	}
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Menu Builder
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_menu_builder' ) ) {
add_action( 'init', function () {
    if ( vb_is_gamemart_active() ) {return; }
    add_filter('wp_nav_menu_item_custom_fields','vb_menu_builder',10,4);

});
add_filter('wp_nav_menu_item_custom_fields', 'vb_menu_builder', 10, 4);
function vb_menu_builder($item_id, $item, $depth, $args) {
 		wp_nonce_field( 'vb_menu_builder_nonce', 'vb_menu_builder_nonce' );
		
		$type=!empty($item->type)?$item->type:'';
		if ( array_key_exists($type, vb_menu_element_options())){
			$id=$type;
		}else{
			$id='menu';
		}
		
		$menu_options=vb_menu_element_options($id);
		$menu_classes=vb_empty($menu_options,'classes');
		$menu_type=vb_empty($menu_options,'type');
	 
		$data= get_post_meta($item_id, 'vb_data', true);
		$class=!empty($data)?'vb-menu-has-data':'';
		?>
		<div id="vb-menu-item-<?php echo esc_attr($item_id);?>" class="vb_admin  <?php echo esc_attr($menu_classes);?> description description-wide vb_menu_panel vb_panel"  data-key="<?php echo esc_attr($item_id);?>" data-id="<?php echo esc_attr($id);?>" data-type="<?php echo esc_attr($menu_type);?>" >
	
	
			<div class="vb-builder vb_menu_data"  >
				<div class="vb_builder_wrap">
					<textarea id="edit-menu-item-vb_data-<?php echo esc_attr($item_id); ?>" class="<?php echo esc_attr($class);?>" name="vb_data[<?php echo esc_attr($item_id); ?>]"   /><?php echo esc_textarea(get_post_meta($item_id, 'vb_data', true));?></textarea>
				</div>
			</div>
			
			<div class="vb-depth-error">
			<?php echo esc_html__("The menu does not fit at this depth. Please place it under the Menus",'visual-builder');?>
			</div>
			
		</div>
		<?php
	 
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Menu Builder Save
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_menu_builder_save' ) ) {
add_action('wp_update_nav_menu_item', 'vb_menu_builder_save', 10, 3);
function vb_menu_builder_save($menu_id, $menu_item_db_id, $args) {
	if ( ! isset( $_POST['vb_menu_builder_nonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['vb_menu_builder_nonce'])), 'vb_menu_builder_nonce' ) )
	return;
     if (!current_user_can('manage_options')) return;

   if (isset($_POST['vb_data'][$menu_item_db_id])) {
        $value = vb_validate_decode_code(wp_unslash($_POST['vb_data'][$menu_item_db_id]));
        update_post_meta($menu_item_db_id, 'vb_data', $value);
    } else {
        delete_post_meta($menu_item_db_id, 'vb_data');
    }
}
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Render Menu Metabox
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_render_menu_metabox' ) ) {
function vb_render_menu_metabox( $object, $args ) {
	global $nav_menu_selected_id;
	$my_items = [];
	$menu_options=vb_menu_element_options();
	unset($menu_options['menu']);
	foreach($menu_options as $id => $options){ 
 	$my_items[]=(object) array(
			'ID'				=> 1,
			'db_id'				=> 0,
			'menu_item_parent'  => 0,
			'object_id'			=> 3,
			'post_parent'		=> 0,
			'type'				=> $id,
			'object' 			=> $id,
			'vb_type' 			=> $id,
			'type_label'		=>!empty( $options['name'])? $options['name']:'',
			'type'				=> $id,
			'title'				=> !empty( $options['name'])? $options['name']:'',
			'url'				=>'',
 			'target'			=> '',
			'attr_title'		=> '',
 			'description'		=> '',
 			'classes'		=> [],
			'xfn'				=> '',
		);
	}
 
	$db_fields = false;
	if ( false ) {
		$db_fields = array( 'parent' => 'parent', 'id' => 'post_parent' );
	}
	$walker = new Walker_Nav_Menu_Checklist( $db_fields );
	$removed_args = array(
		'action',
		'customlink-tab',
		'edit-menu-item',
		'menu-item',
		'page-tab',
		'_wpnonce',
	); ?>
	<div id="my-plugin-div">
		<div id="tabs-panel-my-plugin-all" class="tabs-panel tabs-panel-active">
		<ul id="my-plugin-checklist-pop" class="categorychecklist form-no-clear" >
			<?php echo walk_nav_menu_tree( array_map( 'wp_setup_nav_menu_item', $my_items ), 0, (object) array( 'walker' => $walker ) ); ?>
		</ul>

		<p class="button-controls">
			<span class="list-controls">
				<a href="<?php
					echo esc_url(add_query_arg(
						array(
							'my-plugin-all' => 'all',
							'selectall' => 1,
						),
						remove_query_arg( $removed_args )
					));
				?>#my-menu-test-metabox" class="select-all"><?php esc_html_e( 'Select All','visual-builder'); ?></a>
			</span>

			<span class="add-to-menu">
				<input type="submit"<?php wp_nav_menu_disabled_check( $nav_menu_selected_id ); ?> class="button-secondary submit-add-to-menu right" value="<?php esc_attr_e( 'Add to Menu','visual-builder' ); ?>" name="add-my-plugin-menu-item" id="submit-my-plugin-div" />
				<span class="spinner"></span>
			</span>
		</p>
	</div>
	<?php
}
}
if( ! function_exists( 'vb_is_gamemart_active' ) ) {
function vb_is_gamemart_active() {
    $theme = wp_get_theme();
    return ($theme->get_stylesheet() === 'gamemart' || $theme->get_template() === 'gamemart');
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Register Menu Metabox
 
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_register_menu_metabox' ) ) {
function vb_register_menu_metabox() {
	 if ( vb_is_gamemart_active() ) {
        return; 
    }
	$custom_param = array( 0 => 'This param will be passed to digizone_render_menu_metabox' );
 	add_meta_box( 'vb-menu-metabox', esc_html__('Mega Menu','visual-builder'), 'vb_render_menu_metabox', 'nav-menus', 'side', 'default', $custom_param );
	
}

add_action( 'admin_head-nav-menus.php', 'vb_register_menu_metabox' );
}
include_once( ABSPATH . 'wp-admin/includes/plugin.php' ); 

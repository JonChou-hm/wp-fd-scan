<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}

global $wpdb,$wppmfunction,$current_user;
$comment_id = isset($_POST['comment_id']) ? absint(sanitize_text_field(wp_unslash($_POST['comment_id']))) : '' ;
$proj_id  = isset($_POST['proj_id']) ? absint(sanitize_text_field(wp_unslash($_POST['proj_id']))) : '' ;
$project_data = $wppmfunction->get_project($proj_id);
$project_comment = $wppmfunction->get_proj_comment($comment_id);
$wppm_rich_text_editor = get_option('wppm_rich_text_editor');
$wppm_toolbar_actions = get_option('wppm_toolbar_actions');
$settings = get_option("wppm-ap-modal");
if (!(($current_user->ID && $current_user->has_cap('manage_options')) || $wppmfunction->has_proj_comment_permission('edit_proj_comment',$proj_id,$comment_id) || ($current_user->ID && $current_user->has_cap('wppm_admin')))) {exit;}
ob_start();
?>
<form id="frm_edit_proj_thread" method="post" class="wppm-thr wppm-thr-edit">
	<?php
	$wppm_thr_comment = $project_comment;
	$wppm_thr_excerpt = false;
	include WPPM_ABSPATH.'includes/admin/wppm_thread_meta.php';
	?>
	<div class="wppm-thr-editor">
        <textarea id="wppm_edit_proj_thread_editor">
        <?php echo !empty($project_comment['body']) ? wp_kses_post(wpautop($project_comment['body'])) : ''; ?>
        </textarea>
	</div>
	<?php include WPPM_ABSPATH.'includes/admin/wppm_thread_edit_attachments.php'; ?>
  <input type="hidden" name="action" value="wppm_set_edit_proj_thread" />
  <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_edit_proj_thread' ) ); ?>">
  <input type="hidden" id="wppm_proj_id" name="proj_id" value="<?php echo (esc_attr($proj_id)) ?>" />
  <input type="hidden" id="wppm_proj_comment_id" name="proj_comment_id" value="<?php echo (esc_attr($comment_id)) ?>" />
</form>
<script>
jQuery( document ).ready( function( jQuery ) { <?php
      if((!empty($wppm_rich_text_editor)) && ($wppm_rich_text_editor == 1)){ 
        $bold = (isset($wppm_toolbar_actions['bold']) && $wppm_toolbar_actions['bold']==1)? 'bold' :"";
        $italic = (isset($wppm_toolbar_actions['italic']) && $wppm_toolbar_actions['italic']==1)? 'italic' :"";   
        $underline = (isset($wppm_toolbar_actions['underline']) && $wppm_toolbar_actions['underline']==1)?'underline' :"";   
        $blockquote = (isset($wppm_toolbar_actions['blockquote']) && $wppm_toolbar_actions['blockquote']==1)? 'blockquote' :"";   
        $align = (isset($wppm_toolbar_actions['align']) && $wppm_toolbar_actions['align']==1)?  ' alignleft aligncenter alignright ' :"";   
        $bullist = (isset($wppm_toolbar_actions['bullist']) && $wppm_toolbar_actions['bullist']==1)? $bullist = 'bullist' :""; 
        $numlist = (isset($wppm_toolbar_actions['numlist']) && $wppm_toolbar_actions['numlist']==1)? $numlist = 'numlist' :"";     
        $rtl = (isset($wppm_toolbar_actions['rtl']) && $wppm_toolbar_actions['rtl']==1)? $rtl = 'rtl' :"";     
        $link = (isset($wppm_toolbar_actions['link']) && $wppm_toolbar_actions['link']==1)? $link = 'link' :""; 
        $image = (isset($wppm_toolbar_actions['wppm_insert_editor_img']) && $wppm_toolbar_actions['wppm_insert_editor_img']==1)? $image = 'image' :"";     
        $forecolor = (isset($wppm_toolbar_actions['forecolor']) && $wppm_toolbar_actions['forecolor']==1)? $forecolor = 'forecolor' :""; 
        $backcolor = (isset($wppm_toolbar_actions['backcolor']) && $wppm_toolbar_actions['backcolor']==1)? $backcolor = 'backcolor' :""; 
        $strikethrough = (isset($wppm_toolbar_actions['strikethrough']) && $wppm_toolbar_actions['strikethrough']==1)? $strikethrough = 'strikethrough' :""; 
        $toolbar = trim("$bold $italic $underline $blockquote | $align | $bullist $numlist | $rtl | $link $image | $forecolor $backcolor $strikethrough");?>
        tinymce.remove();
        tinymce.init({ 
          selector:'#wppm_edit_proj_thread_editor',
          body_id: 'wppm_edit_proj_thread_editor',
          directionality : '<?php //echo 'rtl'; ?>',
          menubar: false,
          statusbar: false,
          height : '200',
          width  : '100%', 
          plugins: [
              'lists link image directionality'
          ],
          image_advtab: true,
          toolbar: '<?php echo esc_js(  $toolbar  ); ?>',        
          branding: false,
          autoresize_bottom_margin: 20,
          browser_spellcheck : true,
          relative_urls : false,
          remove_script_host : false,
          convert_urls : true,
          content_style: 
          `body {
                color:<?php echo esc_attr( $settings['body-text-color'])?>!important;
            }`,
          setup: function (editor) {
          }
         });
         <?php } ?>
      }); 
<?php
$body = ob_get_clean();

ob_start();
?>
<button type="button" class="btn wppm_popup_close" onclick="wppm_modal_close();"><?php echo esc_html_e('Close','taskbuilder');?></button>
<button type="button" class="btn wppm_popup_action" onclick="wppm_set_edit_proj_thread(<?php echo esc_attr($proj_id) ?>);"><?php echo esc_html_e('Save','taskbuilder');?></button>
<?php
$footer = ob_get_clean();

$output = array(
  'body'   => $body,
  'footer' => $footer
);

echo wp_json_encode($output);
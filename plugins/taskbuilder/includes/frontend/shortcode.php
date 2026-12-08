<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
wp_enqueue_script('jquery');
wp_enqueue_script('jquery-ui-core');
wp_enqueue_script('jquery-ui-sortable');
wp_enqueue_script('jquery-ui-datepicker' );
wp_enqueue_editor();

wp_enqueue_style('wppm-bootstrap-css');
wp_enqueue_style('wppm-jquery-ui');
wp_enqueue_style('wppm-public-css');
wp_enqueue_style('wppm-admin-css');
wp_enqueue_style('wppm-project-list-saas-css');
wp_enqueue_style('wppm-add-project-saas-css');
wp_enqueue_style('wppm-open-project-saas-css');
wp_enqueue_style('wppm-task-list-saas-css');
wp_enqueue_style('wppm-task-kanban-saas-css');
wp_enqueue_style('wppm-task-timeline-saas-css');
wp_enqueue_style('wppm-open-task-saas-css');
wp_enqueue_style('wppm-edit-task-saas-css');
wp_enqueue_style('wppm-change-status-saas-css');
wp_enqueue_style('wppm-bulk-assign-users-saas-css');
wp_enqueue_style('wppm-bulk-delete-project-saas-css');
wp_enqueue_style('wppm-project-tasks-saas-css');
wp_enqueue_style('wppm-modal-css');
wp_enqueue_style('wppm-flatpickr-css');
wp_enqueue_style('wppm-select2-css');
wp_enqueue_style('wppm-gpopover-css');
wp_enqueue_style('wppm-dragula-css');

wp_enqueue_script('wppm-admin');
wp_enqueue_script('wppm-public');
wp_enqueue_script('wppm-modal');
wp_enqueue_script('wppm-flatpickr-js');
wp_enqueue_script('wppm-select2-js');
wp_enqueue_script('wppm-gpopover-js');
wp_enqueue_script('wppm-dragula-js');
wp_enqueue_script('wppm-datatable-js');
wp_enqueue_script('wppm-datatable-css');
$settings = get_option("wppm-ap-modal");
?>
<div class="wppm_bootstrap">
  <div id="wppm_project_container"></div>
  <div id="wppm_alert_success" class="alert alert-success wppm_alert" style="display:none;" role="alert">
    <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/success.svg'); ?>" alt="success"> <span class="wppm_alert_text"></span>
  </div>
   <div id="wppm_alert_error" class="alert alert-danger wppm_alert" style="display:none;" role="alert">
    <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/warning-triangle.svg'); ?>" alt="warning-triangle"> <span class="wppm_alert_text"></span>
  </div>
</div>
<!-- Pop-up snippet start -->
<div id="wppm_popup_background" style="display:none;"></div>
<div id="wppm_popup_container" style="display:none;">
  <div class="wppm_bootstrap">
    <div class="row">
      <div id="wppm_popup" class="col-xs-10 col-xs-offset-1 col-sm-10 col-sm-offset-1 col-md-8 col-md-offset-2 col-lg-6 col-lg-offset-3">
        <div id="wppm_popup_title" class="row" ><h3><?php echo esc_html_e('Modal Title','taskbuilder');?></h3></div>
        <div id="wppm_popup_body" class="row"><?php echo esc_html_e('I am body!','taskbuilder');?></div>
        <div id="wppm_popup_footer" class="row">
          <button type="button" class="btn wppm_popup_close"><?php echo esc_html_e('Close','taskbuilder');?></button>
          <button type="button" class="btn wppm_popup_action"><?php echo esc_html_e('Save Changes','taskbuilder');?></button>
        </div>
      </div>
    </div>
  </div>
</div>
<style>
  #wppm_popup_title{
  background-color: <?php echo esc_attr($settings['header-bg-color'])?>;
  }
  #wppm_popup_title h3{
    color:<?php echo esc_attr( $settings['header-text-color'])?>;
  }
  #wppm_popup_body{
    background-color: <?php echo esc_attr($settings['body-bg-color'])?>!important;
  }
  #wppm_popup_body label{
    color:<?php echo esc_attr( $settings['body-label-color'])?>;
  }
  #wppm_popup_body input{
    color:<?php echo esc_attr( $settings['body-text-color'])?>;
  }
  #wppm_popup_body select{
    color:<?php echo esc_attr( $settings['body-text-color'])?>;
  }
  #wppm_popup_body span {
    color:<?php echo esc_attr( $settings['body-text-color'])?>;
  }
  #wppm_popup_body .select2-results__options {
    color:<?php echo esc_attr( $settings['body-text-color'])?>;
  }
  #wppm_popup_footer{
    background-color: <?php echo esc_attr($settings['footer-bg-color'])?>!important;
  }
  .wppm_popup_action{
    background-color: <?php echo esc_attr($settings['action-btn-bg-color'])?>!important;
    color:<?php echo esc_attr( $settings['action-btn-text-color'])?>!important;
  }
</style>
<!-- Pop-up snippet end -->
<?php
add_action('wp_footer', 'wppm_page_inline_script', 999999999999999999);
do_action('wppm_after_shortcode_loaded');
if(!function_exists('wppm_page_inline_script')) {
  function wppm_page_inline_script() { ?>
    <script type="text/javascript">
      jQuery( document ).ready( function( jQuery ) {
        <?php if(is_user_logged_in()){
                 if((!((isset($_REQUEST['project-id'])) && (!empty(sanitize_text_field(wp_unslash($_REQUEST['auth-code'] ))))))){
                  ?>
                  if (typeof getWppmCookie === 'function' && getWppmCookie('wppm_proj_view') === 'kanban') {
                    wppm_get_project_kanban_view(0);
                  } else {
                    wppm_get_project_list();
                  }
                <?php }
                if((isset($_REQUEST['project-id'])) && (!empty(sanitize_text_field($_REQUEST['auth-code'] )))){ ?>
                      wppm_open_project(<?php echo (intval(wp_unslash($_REQUEST['project-id']))); ?>);
                <?php } 
              } 
              else{ ?>
                wppm_sign_in();
        <?php }?>
      });

      function wppm_get_project_list(page_no){
        jQuery('#wppm_project_container').show();
        jQuery('#wppm_project_container').html(wppm_admin.loading_html);
        var dataform=new FormData(jQuery('#wppm_project_list_frm')[0]);
        jQuery(document).trigger('wppm_project_list_dataform', [dataform]);
        dataform.append("page_no", page_no);
        dataform.append("action", 'wppm_get_project_list');
        dataform.append('page', wppm_admin.page);
        dataform.append("is_frontend", '1');
        jQuery.ajax( {
          url: wppm_admin.ajax_url,
          type: 'POST',
          data: dataform,
          processData: false,
          contentType: false
        }) 
        .done(function( response ) {
          jQuery('#wppm_project_container').html(response);
        });
      }

      function wppm_pl_reset_filter(is_archieved){
        // clear advanced filter UI + cookie BEFORE requesting the list,
        // otherwise this request still sends the stale tb_proj_list_filters
        // cookie and the reset only takes effect on the next click
        jQuery("#tb-created-by").val(null).trigger("change");
        jQuery("#tb-assigned").val(null).trigger("change");
        jQuery("#tb-category").val(null).trigger("change");
        jQuery("#tb-start-date").val("");
        jQuery("#tb-end-date").val("");
        jQuery("#tb-advanced-panel").removeClass("tb-open");
        jQuery("#tb-backdrop").removeClass("active");
        jQuery("#tb-active-filters").html('');
        window.projectFilters = { created_by: [], assigned: [], category: [], start_date: "", end_date: "" };
        document.cookie = "tb_proj_list_filters=; expires=Thu, 01 Jan 1970 00:00:00 UTC; path=/;";

        if (window.wppm_current_proj_view === 'kanban') {
          wppm_get_project_kanban_view(is_archieved, {
            wppm_project_filter: 'all',
            project_search: ''
          });
          return;
        }
        jQuery('#wppm_project_container').html(wppm_admin.loading_html);
        var dataform=new FormData(jQuery('#wppm_project_list_frm')[0]);
        dataform.append("action", 'wppm_get_project_list');
        dataform.append("wppm_project_filter", 'all');
        dataform.append("project_search", '');
        dataform.append("sort_by", 'project_name');
        dataform.append("order", 'ASC');
        dataform.append("is_frontend", '1');
        dataform.append("page", wppm_admin.page);
        dataform.append("is_archieved",is_archieved);
        // send explicit empty filters so the server doesn't fall back to
        // the (possibly not-yet-expired) tb_proj_list_filters cookie
        dataform.append("filters", JSON.stringify({}));
        jQuery(document).trigger('wppm_reset_project_dataform', [dataform]);
        jQuery.ajax( {
          url: wppm_admin.ajax_url,
          type: 'POST',
          data: dataform,
          processData: false,
          contentType: false
        })
        .done(function( response ) {
          jQuery('#wppm_project_container').html(response);
        });
      }

      function wppm_add_new_project(){
        jQuery('#wppm_project_container').show();
        jQuery('#wppm_project_container').html(wppm_admin.loading_html);
        var dataform=new FormData(jQuery('#wppm_add_new_project')[0]);
        jQuery(document).trigger('wppm_add_new_project_dataform', [dataform]);
        dataform.append("action", 'wppm_add_new_project');
        jQuery.ajax( {
          url: wppm_admin.ajax_url,
          type: 'POST',
          data: dataform,
          processData: false,
          contentType: false
        }) 
        .done(function( response ) {
          jQuery('#wppm_project_container').html(response);
        }); 
      }

      function wppm_apply_project_filter(is_archieved){
        wppm_project_filter = jQuery('#wppm_project_filter').find(":selected").val();
        // "Archived": show the archived projects (all of them), same as admin.js.
        if (wppm_project_filter === 'archived') {
          wppm_project_filter = 'all';
          is_archieved = 1;
        }
        if (window.wppm_current_proj_view === 'kanban') {
          wppm_get_project_kanban_view(is_archieved, { wppm_project_filter: wppm_project_filter });
          return;
        }
        jQuery('#wppm_project_container').html(wppm_admin.loading_html);
        var dataform=new FormData(jQuery('#wppm_project_list_frm')[0]);
        jQuery(document).trigger('wppm_apply_project_filter_dataform', [dataform]);
        dataform.append("action", 'wppm_get_project_list');
        dataform.set("wppm_project_filter", wppm_project_filter); // the form's own select still says "archived"
        dataform.append("is_frontend", '1');
        dataform.append("page", wppm_admin.page);
        dataform.append("is_archieved",is_archieved);
        jQuery.ajax( {
          url: wppm_admin.ajax_url,
          type: 'POST',
          data: dataform,
          processData: false,
          contentType: false
        }) 
        .done(function( response ) {
          jQuery('#wppm_project_container').html(response);
        }); 
      }

      function wppm_project_search_filter(is_archieved){
        var project_search = jQuery("#wppm_project_search_filter").val() || '';
        if (window.wppm_current_proj_view === 'kanban') {
          wppm_get_project_kanban_view(is_archieved, { project_search: project_search });
          return;
        }
        jQuery('#wppm_project_container').show();
        jQuery('#wppm_project_container').html(wppm_admin.loading_html);
        var dataform=new FormData(jQuery('#wppm_project_list_frm')[0]);
        jQuery(document).trigger('wppm_project_search_filter_dataform', [dataform]);
        dataform.append("action", 'wppm_get_project_list');
        dataform.append("project_search", project_search);
        dataform.append("is_frontend", '1');
        dataform.append("page", wppm_admin.page);
        dataform.append("is_archieved",is_archieved);
        jQuery.ajax( {
          url: wppm_admin.ajax_url,
          type: 'POST',
          data: dataform,
          processData: false,
          contentType: false
        }) 
        .done(function( response ) {
          jQuery('#wppm_project_container').html(response);
        }); 
    }

    function wppm_sort_up_project_list(sort_by,order){
      jQuery('#wppm_project_container').show();
      jQuery('#wppm_project_container').html(wppm_admin.loading_html);
      var dataform=new FormData(jQuery('#wppm_project_list_frm')[0]);
      jQuery(document).trigger('wppm_sort_up_project_list_dataform', [dataform]);
      dataform.append("action", 'wppm_get_project_list');
      dataform.append("sort_by", sort_by);
      dataform.append("order", order);
      dataform.append("is_frontend", '1');
      dataform.append("page", wppm_admin.page);
      jQuery.ajax( {
        url: wppm_admin.ajax_url,
        type: 'POST',
        data: dataform,
        processData: false,
        contentType: false
      }) 
      .done(function( response ) {
        jQuery('#wppm_project_container').html(response);
      });
    }

    // Project "Tasks" tab: rendered on the page (like the Kanban View), not in a popup.
    function wppm_get_project_tasks(id){
      // Opened from inside the task popup (Task List button) -> close it first.
      if (typeof wppm_modal_close === 'function') { wppm_modal_close(); }
      if (typeof wppm_task_modal_close === 'function') { wppm_task_modal_close(); }
      var dataform=new FormData(jQuery('#wppm_get_project_tasks_frm')[0]);
      jQuery(document).trigger('wppm_get_project_tasks_dataform', [dataform]);
      dataform.append("action", 'wppm_get_project_tasks_list_view');
      dataform.append("id",id);
      dataform.append("is_frontend", '1');
      dataform.append("_ajax_nonce", wppm_admin.nonce);
      jQuery('#wppm_project_container').show().html(wppm_admin.loading_html);
      jQuery.ajax( {
        url: wppm_admin.ajax_url,
        type: 'POST',
        data: dataform,
        processData: false,
        contentType: false
      })
      .done(function( response ) {
        jQuery('#wppm_project_container').html(response);
      });
    }
    </script>
  <?php } 
}  
?>
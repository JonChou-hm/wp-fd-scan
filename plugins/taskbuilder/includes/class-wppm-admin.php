<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}

if ( ! class_exists( 'WPPM_Admin' ) ) :
  
  final class WPPM_Admin {
    
    // constructor
    public function __construct() {
      add_action( 'admin_init', array( $this, 'wppm_activation_redirect' ), 1 );
      add_action( 'admin_init', array( $this, 'wppm_maybe_create_dashboard_page' ) );
      add_action( 'admin_enqueue_scripts', array( $this, 'loadScripts') );
      add_action( 'admin_menu', array($this,'wppm_register_dashboard_menu') );
      // Tasks > Active / Archived: Archived lives as a tab on the Tasks page, not a menu item.
      add_action( 'admin_head', array($this,'wppm_hide_archived_tasks_menu') );
      add_filter( 'submenu_file', array($this,'wppm_tasks_submenu_highlight') );
      add_action( 'admin_notices', array($this,'wppm_update_admin_notice'));  
      add_action('wp_footer', array($this,'wppm_add_notification_container'));
      add_action('admin_footer', array($this,'wppm_add_notification_container'));
      add_action( 'wp_ajax_wppm_add_new_project',array($this,'wppm_add_new_project'));
      add_action( 'wp_ajax_wppm_open_project',array($this,'wppm_open_project'));
      add_action( 'wp_ajax_nopriv_wppm_open_project',array($this,'wppm_open_project'));
      add_action( 'wp_ajax_wppm_get_users',array($this,'wppm_get_users'));
      add_action( 'wp_ajax_wppm_filter_autocomplete',array($this,'wppm_filter_autocomplete'));
      add_action( 'wp_ajax_wppm_get_general_setings',array($this,'wppm_get_general_settings'));
      add_action( 'wp_ajax_wppm_get_page_setings',array($this,'wppm_get_page_settings'));
      add_action( 'wp_ajax_wppm_get_category_settings',array($this,'wppm_get_category_settings'));
      add_action( 'wp_ajax_wppm_get_add_category',array($this,'wppm_get_add_category'));
      add_action( 'wp_ajax_wppm_set_add_category',array($this,'wppm_set_add_category'));
      add_action( 'wp_ajax_wppm_get_edit_category',array($this,'wppm_get_edit_category'));
      add_action( 'wp_ajax_wppm_set_edit_category',array($this,'wppm_set_edit_category'));
      add_action( 'wp_ajax_wppm_delete_category',array($this,'wppm_delete_category'));
      add_action( 'wp_ajax_wppm_get_proj_status_settings',array($this,'wppm_get_proj_status_settings'));
      add_action( 'wp_ajax_wppm_get_add_proj_status',array($this,'wppm_get_add_proj_status'));
      add_action( 'wp_ajax_wppm_set_category_order',array($this,'wppm_set_category_order'));
      add_action( 'wp_ajax_wppm_set_add_status',array($this,'wppm_set_add_status'));
      add_action( 'wp_ajax_wppm_get_edit_proj_status',array($this,'wppm_get_edit_proj_status'));
      add_action( 'wp_ajax_wppm_set_edit_status',array($this,'wppm_set_edit_status'));
      add_action( 'wp_ajax_wppm_delete_status',array($this,'wppm_delete_status'));
      add_action( 'wp_ajax_wppm_set_status_order',array($this,'wppm_set_status_order'));
      add_action( 'wp_ajax_wppm_create_project',array($this,'wppm_create_project'));
      add_action('wp_ajax_wppm_get_project_list',array($this,'wppm_get_project_list'),10,2);
      add_action('wp_ajax_wppm_get_project_list_kanban_view',array($this,'wppm_get_project_list_kanban_view'));
      add_action('wp_ajax_wppm_project_drag_and_drop_card',array($this,'wppm_project_drag_and_drop_card'));
      add_action('wp_ajax_wppm_view_project_tasks',array($this,'wppm_view_project_tasks'));
      add_action('wp_ajax_wppm_add_new_task',array($this,'wppm_add_new_task'));
      add_action('wp_ajax_wppm_get_task_list',array($this,'wppm_get_task_list'),100,3);
      add_action('wp_ajax_wppm_get_priority_settings',array($this,'wppm_get_priority_settings'));
      add_action('wp_ajax_wppm_add_task_priority',array($this,'wppm_add_task_priority'));
      add_action('wp_ajax_wppm_set_add_priority',array($this,'wppm_set_add_priority'));
      add_action('wp_ajax_wppm_get_edit_priority',array($this,'wppm_get_edit_priority'));
      add_action('wp_ajax_wppm_set_edit_priority',array($this,'wppm_set_edit_priority'));
      add_action('wp_ajax_wppm_delete_task_priority',array($this,'wppm_delete_task_priority'));
      add_action('wp_ajax_wppm_set_priority_order',array($this,'wppm_set_priority_order'));
      add_action('wp_ajax_wppm_get_task_status_settings',array($this,'wppm_get_task_status_settings'));
      add_action('wp_ajax_wppm_get_add_task_status',array($this,'wppm_get_add_task_status'));
      add_action('wp_ajax_wppm_set_add_task_status',array($this,'wppm_set_add_task_status'));
      add_action('wp_ajax_wppm_get_edit_task_status',array($this,'wppm_get_edit_task_status'));
      add_action('wp_ajax_wppm_set_edit_task_status',array($this,'wppm_set_edit_task_status'));
      add_action('wp_ajax_wppm_delete_task_status',array($this,'wppm_delete_task_status'));
      add_action('wp_ajax_wppm_set_task_status_order',array($this,'wppm_set_task_status_order'));
      add_action('wp_ajax_wppm_create_task',array($this,'wppm_create_task'));
      add_action('wp_ajax_wppm_get_task_list_card_view',array($this,'wppm_get_task_list_card_view'),100,4);
      add_action('wp_ajax_wppm_drag_and_drop_card',array($this,'wppm_drag_and_drop_card'));
      add_action('wp_ajax_wppm_open_task',array($this,'wppm_open_task'));
      add_action( 'wp_ajax_nopriv_wppm_open_task',array($this,'wppm_open_task'));
      add_action('wp_ajax_wppm_add_new_checklist',array($this,'wppm_add_new_checklist'));
      add_action('wp_ajax_wppm_add_new_checklist_item',array($this,'wppm_add_new_checklist_item'));
      add_action('wp_ajax_wppm_delete_checklist',array($this,'wppm_delete_checklist'),100,4);
      add_action('wp_ajax_wppm_set_checklist_progress',array($this,'wppm_set_checklist_progress'));
      add_action('wp_ajax_wppm_set_project_users',array($this,'wppm_set_project_users'));
      add_action('wp_ajax_wppm_get_task_users',array($this,'wppm_get_task_users'));
      add_action('wp_ajax_wppm_set_task_users',array($this,'wppm_set_task_users'));
      add_action('wp_ajax_wppm_submit_task_comment',array($this,'wppm_submit_task_comment'),100,2);
      add_action('wp_ajax_wppm_upload_file',array($this,'wppm_upload_file'));
      add_action('wp_ajax_wppm_upload_proj_attach_file',array($this,'wppm_upload_file'));
      add_action('wp_ajax_wppm_get_en_general_setting',array($this,'wppm_get_en_general_setting'));
      add_action('wp_ajax_wppm_set_en_general_settings',array($this,'wppm_set_en_general_settings'));
      add_action('wp_ajax_wppm_get_en_task_notifications',array($this,'wppm_get_en_task_notifications'));
      add_action('wp_ajax_wppm_edit_task_status',array($this,'wppm_edit_task_status'));
      add_action('wp_ajax_wppm_set_change_task_status',array($this,'wppm_set_change_task_status'));
      add_action('wp_ajax_wppm_edit_task_creator',array($this,'wppm_edit_task_creator'));
      add_action('wp_ajax_wppm_set_change_raised_by',array($this,'wppm_set_change_raised_by'));
      add_action('wp_ajax_wppm_edit_task_details',array($this,'wppm_edit_task_details'));
      add_action('wp_ajax_wppm_get_task_quick_edit',array($this,'wppm_get_task_quick_edit'));
      add_action('wp_ajax_wppm_set_change_task_details',array($this,'wppm_set_change_task_details'));
      add_action('wp_ajax_wppm_edit_task_thread',array($this,'wppm_edit_task_thread'));
      add_action('wp_ajax_wppm_edit_proj_thread',array($this,'wppm_edit_proj_thread'));
      add_action('wp_ajax_wppm_set_edit_task_thread',array($this,'wppm_set_edit_task_thread'));
      add_action('wp_ajax_wppm_set_edit_proj_thread',array($this,'wppm_set_edit_proj_thread'));
      add_action('wp_ajax_wppm_delete_task_thread',array($this,'wppm_delete_task_thread'));
      add_action('wp_ajax_wppm_delete_proj_thread',array($this,'wppm_delete_proj_thread'));
      add_action('wp_ajax_wppm_set_delete_thread',array($this,'wppm_set_delete_thread'));
      add_action('wp_ajax_wppm_set_delete_proj_thread',array($this,'wppm_set_delete_proj_thread'));
      add_action('wp_ajax_wppm_edit_project_details',array($this,'wppm_edit_project_details'));
      add_action('wp_ajax_wppm_get_project_quick_edit',array($this,'wppm_get_project_quick_edit'));
      add_action('wp_ajax_wppm_set_change_project_details',array($this,'wppm_set_change_project_details'));
      add_action('wp_ajax_wppm_edit_project_status',array($this,'wppm_edit_project_status'));
      add_action('wp_ajax_wppm_set_change_project_status',array($this,'wppm_set_change_project_status'),10,3);
      add_action('wp_ajax_wppm_edit_project_creator',array($this,'wppm_edit_project_creator'));
      add_action('wp_ajax_wppm_set_change_project_raised_by',array($this,'wppm_set_change_project_raised_by'));
      add_action('wp_ajax_wppm_get_delete_project',array($this,'wppm_get_delete_project'));
      add_action('wp_ajax_wppm_set_delete_project',array($this,'wppm_set_delete_project'));
      add_action('wp_ajax_wppm_get_delete_task',array($this,'wppm_get_delete_task'),100,3);
      add_action('wp_ajax_wppm_set_delete_task',array($this,'wppm_set_delete_task'));
      add_action('wp_ajax_wppm_get_edit_email_notification',array($this,'wppm_get_edit_email_notification'));
      add_action('wp_ajax_wppm_get_templates',array($this,'wppm_get_templates'));
      add_action('wp_ajax_wppm_set_edit_email_notification',array($this,'wppm_set_edit_email_notification'));
      add_action('wppm_set_change_project_status',array($this,'wppm_en_change_project_status'),100,3);
      add_action('wppm_set_project_users',array($this,'wppm_en_set_project_users'),100,1);
      add_action('wppm_after_set_change_task_status',array($this,'wppm_after_set_change_task_status'),100,3);
      add_action('wppm_set_task_users',array($this,'wppm_en_set_task_users'),100,1);
      add_action('wppm_after_task_created',array($this,'wppm_en_task_created'),100,1);
      add_action('wppm_after_project_created',array($this,'wppm_set_project_meta'));
      add_action('wppm_after_project_created',array($this,'wppm_en_project_created'),100,1);
      add_action('wppm_after_submit_task_comment',array($this,'wppm_en_submit_task_comment'),10,2);
      add_action('wppm_after_submit_proj_comment',array($this,'wppm_en_submit_proj_comment'),10,2);
      add_action('wp_ajax_wppm_set_general_settings',array($this,'wppm_set_general_settings'));
      add_action('wp_ajax_wppm_get_project_tasks',array($this,'wppm_get_project_tasks'),100,2);
      add_action('wp_ajax_wppm_get_project_tasks_list_view',array($this,'wppm_get_project_tasks_list_view'));
      add_action('wp_ajax_wppm_get_my_tasks',array($this,'wppm_get_my_tasks'));
      add_action('wp_ajax_wppm_remove_thread_attachment',array($this,'wppm_remove_thread_attachment'),10,5);
      add_action('wp_ajax_wppm_remove_proj_thread_attachment',array($this,'wppm_remove_proj_thread_attachment'),10,4);
      add_action('wp_ajax_wppm_remove_checklist_item',array($this,'wppm_remove_checklist_item'),10,4);
      add_action('wp_ajax_wppm_clone_task',array($this,'wppm_clone_task'),10,2);
      add_action('wp_ajax_wppm_set_clone_task',array($this,'wppm_set_clone_task'),10,4);
      add_action('wp_ajax_wppm_get_advanced_settings',array($this,'wppm_get_advanced_settings'));
      add_action('wp_ajax_wppm_set_advanced_settings',array($this,'wppm_set_advanced_settings'));
      add_action('wp_ajax_wppm_get_appearance_settings',array($this,'wppm_get_appearance_settings'));
      add_action('wp_ajax_wppm_get_project_visibility',array($this,'wppm_get_project_visibility'),10,1);
      add_action('wp_ajax_wppm_change_project_visibility',array($this,'wppm_change_project_visibility'),10,2);
      add_action('wp_ajax_wppm_submit_proj_comment',array($this,'wppm_submit_proj_comment'));
      add_action('wp_ajax_wppm_set_change_task_start_date',array($this,'wppm_set_change_task_start_date'));
      add_action('wp_ajax_wppm_set_change_task_end_date',array($this,'wppm_set_change_task_end_date'));
      // Gantt / Calendar views (Tasks page + project tabs) and their drag-to-reschedule save.
      add_action('wp_ajax_wppm_get_tasks_timeline_view',array($this,'wppm_get_tasks_timeline_view'));
      add_action('wp_ajax_wppm_get_project_tasks_timeline_view',array($this,'wppm_get_project_tasks_timeline_view'));
      add_action('wp_ajax_wppm_set_task_schedule',array($this,'wppm_set_task_schedule'));
      // Dashboard "Getting Started" panel (wppm_dashboard_get_started.php): hide it for this user.
      add_action('wp_ajax_wppm_dismiss_get_started',array($this,'wppm_dismiss_get_started'));
      add_action('wp_ajax_wppm_set_change_proj_start_date',array($this,'wppm_set_change_proj_start_date'));
      add_action('wp_ajax_wppm_set_change_proj_end_date',array($this,'wppm_set_change_proj_end_date'));
      add_action('wp_ajax_wppm_get_ap_proj_list',array($this,'wppm_get_ap_proj_list'));
      add_action('wp_ajax_wppm_set_ap_proj_list',array($this,'wppm_set_ap_proj_list'));
      add_action('wp_ajax_wppm_get_ap_task_list',array($this,'wppm_get_ap_task_list'));
      add_action('wp_ajax_wppm_set_ap_task_list',array($this,'wppm_set_ap_task_list'));
      add_action('wp_ajax_wppm_reset_ap_proj_list',array($this,'wppm_reset_ap_proj_list'));
      add_action('wp_ajax_wppm_reset_ap_task_list',array($this,'wppm_reset_ap_task_list'));
      add_action('wp_ajax_wppm_get_ap_individual_proj',array($this,'wppm_get_ap_individual_proj'));
      add_action('wp_ajax_wppm_set_ap_individual_proj',array($this,'wppm_set_ap_individual_proj'));
      add_action('wp_ajax_wppm_reset_ap_individual_proj',array($this,'wppm_reset_ap_individual_proj'));
      add_action('wp_ajax_wppm_get_ap_individual_task',array($this,'wppm_get_ap_individual_task'));
      add_action('wp_ajax_wppm_set_ap_individual_task',array($this,'wppm_set_ap_individual_task'));
      add_action('wp_ajax_wppm_reset_ap_individual_task',array($this,'wppm_reset_ap_individual_task'));
      add_action('wp_ajax_wppm_get_ap_modal_popup',array($this,'wppm_get_ap_modal_popup'));
      add_action('wp_ajax_wppm_set_ap_modal_popup',array($this,'wppm_set_ap_modal_popup'));
      add_action('wp_ajax_wppm_reset_ap_modal_popup',array($this,'wppm_reset_ap_modal_popup'));
      add_action('wp_ajax_wppm_get_ap_grid_view',array($this,'wppm_get_ap_grid_view'));
      add_action('wp_ajax_wppm_set_ap_grid_view',array($this,'wppm_set_ap_grid_view'));
      add_action('wp_ajax_wppm_reset_ap_grid_view',array($this,'wppm_reset_ap_grid_view'));
      add_action('wp_ajax_wppm_get_ap_settings',array($this,'wppm_get_ap_settings'));
      add_action('wp_ajax_wppm_set_ap_settings',array($this,'wppm_set_ap_settings'));
      add_action('wp_ajax_wppm_reset_ap_settings',array($this,'wppm_reset_ap_settings'));
      add_action('wp_ajax_wppm_get_bulk_change_proj_status',array($this,'wppm_get_bulk_change_proj_status'));
      add_action('wp_ajax_wppm_set_bulk_change_project_status',array($this,'wppm_set_bulk_change_project_status'));
      add_action('wp_ajax_wppm_get_bulk_change_proj_cat',array($this,'wppm_get_bulk_change_proj_cat'));
      add_action('wp_ajax_wppm_set_bulk_change_project_category',array($this,'wppm_set_bulk_change_project_category'));
      add_action('wp_ajax_wppm_get_bulk_assign_users',array($this,'wppm_get_bulk_assign_users'));
      add_action('wp_ajax_wppm_set_bulk_project_users',array($this,'wppm_set_bulk_project_users'));
      add_action('wp_ajax_wppm_get_bulk_delete_project',array($this,'wppm_get_bulk_delete_project'));
      add_action('wp_ajax_wppm_set_delete_bulk_projects',array($this,'wppm_set_delete_bulk_projects'));
      add_action('wp_ajax_wppm_get_bulk_change_task_status',array($this,'wppm_get_bulk_change_task_status'));
      add_action('wp_ajax_wppm_set_bulk_change_task_status',array($this,'wppm_set_bulk_change_task_status'));
      add_action('wp_ajax_wppm_get_bulk_change_task_priority',array($this,'wppm_get_bulk_change_task_priority'));
      add_action('wp_ajax_wppm_set_bulk_change_task_priority',array($this,'wppm_set_bulk_change_task_priority'));
      add_action('wp_ajax_wppm_get_bulk_assign_task_users',array($this,'wppm_get_bulk_assign_task_users'));
      add_action('wp_ajax_wppm_set_bulk_task_users',array($this,'wppm_set_bulk_task_users'));
      add_action('wp_ajax_wppm_get_bulk_delete_task',array($this,'wppm_get_bulk_delete_task'));
      add_action('wp_ajax_wppm_set_delete_bulk_tasks',array($this,'wppm_set_delete_bulk_tasks'));
      add_action('wp_ajax_wppm_set_bulk_archive_projects',array($this,'wppm_set_bulk_archive_projects'));
      add_action('wp_ajax_wppm_set_bulk_archive_tasks',array($this,'wppm_set_bulk_archive_tasks'));
      add_action('wp_ajax_wppm_get_coworker_permission_settings',array($this,'wppm_get_coworker_permission_settings'));
      add_action('wp_ajax_wppm_set_coworkers_permission_settings',array($this,'wppm_set_coworkers_permission_settings'));
      add_action('wp_ajax_wppm_get_rich_text_editor_settings',array($this,'wppm_get_rich_text_editor_settings'));
      add_action('wp_ajax_wppm_set_rich_text_editor_settings',array($this,'wppm_set_rich_text_editor_settings'));
      // Search WP pages.
			add_action( 'wp_ajax_wppm_search_wp_pages', array($this, 'wppm_search_wp_pages'));
      add_action( 'wp_ajax_wppm_set_page_settings',array($this,'wppm_set_page_settings'));
      add_action( 'wp_ajax_wppm_get_task_pdf', array($this, 'wppm_get_task_pdf'));
      add_action( 'wp_ajax_wppm_download_pdf', array($this, 'wppm_download_pdf'),100,2);
      add_action('wp_ajax_wppm_get_print_task_settings',array($this,'wppm_get_print_task_settings'));
      add_action('wp_ajax_wppm_set_print_task_settings',array($this,'wppm_set_print_task_settings'));
      add_action('wp_ajax_wppm_update_checklist_order',array($this,'wppm_update_checklist_order'));
      add_action('wp_ajax_wppm_edit_checklist_item',array($this,'wppm_edit_checklist_item'),10,5);
      add_action('wp_ajax_wppm_set_checklist_item_name',array($this,'wppm_set_checklist_item_name'),10,3);
      add_action('wp_ajax_wppm_edit_checklist',array($this,'wppm_edit_checklist'));
      add_action('wp_ajax_wppm_set_checklist_name',array($this,'wppm_set_checklist_name'));
      add_action('wp_ajax_wppm_archive_task',array($this,'wppm_archive_task'));
      add_action('wp_ajax_wppm_get_project_tasks_kanban_view',array($this,'wppm_get_project_tasks_kanban_view'));
      add_action('wp_ajax_wppm_get_notifications',array($this,'wppm_get_notifications_callback'));
      add_action('wp_ajax_wppm_mark_notification_read',array($this,'wppm_mark_notification_as_read'));
      add_action('wp_ajax_wppm_archive_project',array($this,'wppm_archive_project'));
      add_action('wp_ajax_wppm_archieve_project_list',array($this,'wppm_archieve_project_list'),100,1);
      add_action('wp_ajax_wppm_add_new_subtask',array($this,'wppm_add_new_subtask'));
      add_action('wp_ajax_wppm_remove_subtask',array($this,'wppm_remove_subtask'));
      add_action('wp_ajax_wppm_convert_subtask_to_task',array($this,'wppm_convert_subtask_to_task'));
    }
    
    // Load admin scripts
    public function loadScripts(){
      $loading_html = '<div class="wppm_loading_icon" role="status" aria-live="polite"><img src="'.WPPM_PLUGIN_URL.'asset/images/ajax-loading.gif" alt="'.esc_attr__('Loading','taskbuilder').'"></div>';
      wp_enqueue_script(
        'wppm-notification',
        WPPM_PLUGIN_URL . 'asset/js/notification.js',
        array( 'jquery' ),
        WPPM_ASSET_VERSION,
        true
      );

      wp_localize_script(
          'wppm-notification',
          'wppm_notification',
          array(
              'ajax_url' => admin_url( 'admin-ajax.php' ),
              'nonce'   => wp_create_nonce( 'wppm_notification_nonce' ),
              'loading_html'         => $loading_html,
              'is_frontend'          => 0,
          )
      );
      if(isset($_REQUEST['page']) && preg_match('/wppm-/',sanitize_text_field($_REQUEST['page'])) || (isset($_REQUEST['page']) && $_REQUEST['page'] == 'wppm_dashboard')) :
        wp_enqueue_script('jquery');
        wp_enqueue_script('jquery-ui-core');
        wp_enqueue_script( 'jquery-ui-sortable' );
        wp_enqueue_script( 'jquery-ui-datepicker' );
        wp_enqueue_script('wp-color-picker');
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_editor();
        //bootstrap
        wp_enqueue_style('wppm-bootstrap-css', WPPM_PLUGIN_URL.'asset/css/wppm_bootstrap.css?version='.WPPM_ASSET_VERSION );
        //admin scripts
        wp_enqueue_script('wppm-admin', WPPM_PLUGIN_URL.'asset/js/admin.js?version='.WPPM_ASSET_VERSION, array('jquery'), null, true);
        //wp_enqueue_script('wppm-public', WPPM_PLUGIN_URL.'asset/js/public.js?version='.WPPM_ASSET_VERSION, array('jquery'), null, true);
        wp_enqueue_script('wppm-modal', WPPM_PLUGIN_URL.'asset/js/modal.js?version='.WPPM_ASSET_VERSION, array('jquery'), null, true);

        // wp_enqueue_style('wppm-public-css', WPPM_PLUGIN_URL . 'asset/css/public.css?version='.WPPM_ASSET_VERSION );
        wp_enqueue_style('wppm-admin-css', WPPM_PLUGIN_URL . 'asset/css/admin.css?version='.WPPM_ASSET_VERSION );
        wp_enqueue_style('wppm-modal-css', WPPM_PLUGIN_URL . 'asset/css/modal.css?version='.WPPM_ASSET_VERSION );
        wp_enqueue_style('wppm-project-list-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-project-list-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
        wp_enqueue_style('wppm-add-project-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-add-project-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
        wp_enqueue_style('wppm-open-project-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-open-project-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
        wp_enqueue_style('wppm-task-list-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-task-list-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
        wp_enqueue_style('wppm-task-kanban-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-task-kanban-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
        wp_enqueue_style('wppm-task-timeline-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-task-timeline-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-task-kanban-saas-css') );
        wp_enqueue_style('wppm-open-task-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-open-task-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
        wp_enqueue_style('wppm-edit-task-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-edit-task-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
        wp_enqueue_style('wppm-change-status-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-change-status-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
        wp_enqueue_style('wppm-bulk-assign-users-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-bulk-assign-users-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
        wp_enqueue_style('wppm-bulk-delete-project-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-bulk-delete-project-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
        wp_enqueue_style('wppm-project-tasks-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-project-tasks-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
        wp_enqueue_style('wppm-email-notifications-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-email-notifications-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
        wp_enqueue_style('wppm-dashboard-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-dashboard-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
        wp_enqueue_style('wppm-settings-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-settings-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
        wp_enqueue_style('wppm-category-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-category-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-settings-saas-css') );
        wp_enqueue_style('wppm-proj-status-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-proj-status-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-settings-saas-css') );
        wp_enqueue_style('wppm-task-priority-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-task-priority-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-settings-saas-css') );
        wp_enqueue_style('wppm-task-status-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-task-status-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-settings-saas-css') );
        wp_enqueue_style('wppm-header-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-header-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
        wp_enqueue_style('wppm-pro-features-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-pro-features-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
        wp_enqueue_style('wppm-license-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-license-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
        // Dates on phones: let date chips wrap inside their box (loads after the SaaS sheets above).
        wp_enqueue_style('wppm-mobile-dates-css', WPPM_PLUGIN_URL . 'asset/css/wppm-mobile-dates.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css', 'wppm-license-saas-css') );
        // Getting Started panel, "no project" notice in Add New Task, permission help in Settings.
        wp_enqueue_style('wppm-get-started-css', WPPM_PLUGIN_URL . 'asset/css/wppm-get-started.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
        
        // flatpickr
        wp_enqueue_script('wppm-flatpickr-js', WPPM_PLUGIN_URL.'asset/lib/flatpickr/flatpickr.js?version='.WPPM_ASSET_VERSION, ['jquery'], null, true);
        wp_enqueue_style('wppm-flatpickr-css', WPPM_PLUGIN_URL . 'asset/lib/flatpickr/flatpickr.min.css?version='.WPPM_ASSET_VERSION );

        //select2
        wp_enqueue_script('wppm-select2-js', WPPM_PLUGIN_URL.'asset/lib/select2/select2.min.js?version='.WPPM_ASSET_VERSION, ['jquery'], null, true);
        wp_enqueue_style('wppm-select2-css', WPPM_PLUGIN_URL . 'asset/lib/select2/select2.min.css?version='.WPPM_ASSET_VERSION );

        //gpopover
        wp_enqueue_script('wppm-gpopover-js', WPPM_PLUGIN_URL.'asset/lib/gpopover/jquery.gpopover.js?version='.WPPM_ASSET_VERSION, ['jquery'], null, true);
        wp_enqueue_style('wppm-gpopover-css', WPPM_PLUGIN_URL . 'asset/lib/gpopover/jquery.gpopover.css?version='.WPPM_ASSET_VERSION );
        
        //dragula
        wp_enqueue_script('wppm-dragula-js', WPPM_PLUGIN_URL.'asset/lib/dragula/dragula.min.js?version='.WPPM_ASSET_VERSION, ['jquery'], null, true);
        wp_enqueue_style('wppm-dragula-css', WPPM_PLUGIN_URL . 'asset/lib/dragula/dragula.min.css?version='.WPPM_ASSET_VERSION );
        
        //datatable
        wp_enqueue_script('wppm-datatable-js', WPPM_PLUGIN_URL.'asset/lib/DataTables/datatables.min.js?version='.WPPM_ASSET_VERSION, ['jquery'], null, true);
        wp_enqueue_style('wppm-datatable-css', WPPM_PLUGIN_URL.'asset/lib/DataTables/datatables.min.css?version='.WPPM_ASSET_VERSION );
        // selectWoo.
			  wp_enqueue_script( 'selectWoo', WPPM_PLUGIN_URL . 'asset/js/selectWoo/selectWoo.full.min.js', array( 'jquery' ), WPPM_ASSET_VERSION, true );
        wp_enqueue_script('chartjs',WPPM_PLUGIN_URL.'asset/lib/chartjs/chart.js?version='.WPPM_ASSET_VERSION, ['jquery'], null, true);
        //localize script
        $loading_html = '<div class="wppm_loading_icon" role="status" aria-live="polite"><img src="'.WPPM_PLUGIN_URL.'asset/images/ajax-loading.gif" alt="'.esc_attr__('Loading','taskbuilder').'"></div>';
        $wppm_rich_text_editor = get_option('wppm_rich_text_editor');
        $wppm_tinymce_visibility_open_task = get_option('wppm_tinymce_visibility_open_task');
        $wppm_tinymce_visibility_open_project = get_option('wppm_tinymce_visibility_open_project');
        $localize_script_data = apply_filters( 'wppm_admin_localize_script', array(
            'ajax_url'             => esc_url(admin_url( 'admin-ajax.php' )),
            'loading_html'         => $loading_html,
            'add_new_category'     => esc_html__('Add New Category','taskbuilder'), 
            'edit_category'        => esc_html__('Edit Category','taskbuilder'),
            'please_wait'          => esc_html__('Please wait ...','taskbuilder'),
            'confirm'              => esc_html__('Are you sure?','taskbuilder'),
            'edit_checklist_title' => esc_html__('Edit Checklist','taskbuilder'),
            'settings_session_expired' => esc_html__('Your session has changed. Please refresh the page and save again.','taskbuilder'),
            'settings_save_failed' => esc_html__('Settings could not be saved. Please try again.','taskbuilder'),
            'bulk_archive_projects_confirm' => esc_html__('Archive the selected projects?','taskbuilder'),
            'bulk_restore_projects_confirm' => esc_html__('Restore the selected projects to active?','taskbuilder'),
            'bulk_archive_tasks_confirm'    => esc_html__('Archive the selected tasks?','taskbuilder'),
            'bulk_restore_tasks_confirm'    => esc_html__('Restore the selected tasks to active?','taskbuilder'),
            'bulk_assign_task_users_title'  => esc_html__('Assign Users','taskbuilder'),
            'kanban_move_failed'            => esc_html__('The card could not be moved. Please reload the page and try again.','taskbuilder'),
            /* translators: %d: number of items the current user may not change */
            'bulk_archive_skipped'          => esc_html__('%d item(s) were skipped because you do not have permission to change them.','taskbuilder'),
            'add_new_status'       => esc_html__('Add New Status','taskbuilder'),
            'edit_status'          => esc_html__('Edit status','taskbuilder'),
            'add_new_priority'     => esc_html__('Add New Priority','taskbuilder'),
            'templates'            => esc_html__('Templates','taskbuilder'),
            'page'                 => isset($_REQUEST['page']) ? sanitize_text_field($_REQUEST['page']) : '',
            'rich_text_editor'     => !empty($wppm_rich_text_editor) ? (int) $wppm_rich_text_editor : 0,
            'wppm_tinymce_visibility_open_task' => !empty($wppm_tinymce_visibility_open_task) ? (int) $wppm_tinymce_visibility_open_task : 0,
            'wppm_tinymce_visibility_open_project' => !empty($wppm_tinymce_visibility_open_project) ? (int) $wppm_tinymce_visibility_open_project : 0,
        ));
        wp_localize_script( 'wppm-admin', 'wppm_admin', $localize_script_data );

        // My Tasks page only.
        if ( isset($_REQUEST['page']) && sanitize_text_field( wp_unslash( $_REQUEST['page'] ) ) === 'wppm-my-tasks' ) {
          wp_enqueue_style('wppm-my-tasks-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-my-tasks-saas.css', array('wppm-admin-css'), WPPM_ASSET_VERSION );
          wp_enqueue_script('wppm-my-tasks', WPPM_PLUGIN_URL . 'asset/js/wppm-my-tasks.js', array('jquery'), WPPM_ASSET_VERSION, true );
          wp_localize_script( 'wppm-my-tasks', 'wppm_my_tasks', array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'i18n'     => array(
              /* translators: 1: first item number, 2: last item number, 3: total items */
              'range' => __( '%1$s–%2$s of %3$s', 'taskbuilder' ),
              /* translators: %d: number of selected tasks */
              'selected' => __( '%d selected', 'taskbuilder' ),
              /* translators: %d: number of selected tasks */
              'complete_confirm' => __( 'Mark %d task(s) as completed?', 'taskbuilder' ),
              // Shown when the list cannot be loaded (was a silent blank list).
              'load_error_title' => __( "We couldn't load your tasks", 'taskbuilder' ),
              'load_error_text' => __( 'Please check your connection and try again. If it keeps happening, reload the page.', 'taskbuilder' ),
              'retry' => __( 'Try again', 'taskbuilder' ),
            ),
          ) );
        }
      endif;
    }
    
    // Dashboard Menus
    public function wppm_register_dashboard_menu(){
      global $current_user,$wppmfunction;
      add_menu_page( 
        esc_html__( 'Taskbuilder', 'taskbuilder'),
        esc_html__( 'Taskbuilder','taskbuilder'),
        'read',
        'wppm-dashboard',
        array($this,'wppm_dashboard'),
        WPPM_PLUGIN_URL.'asset/images/taskbuilder_logo.svg',
        25
      );
      add_submenu_page(
          'wppm-dashboard',
          esc_html__('Dashboard', 'taskbuilder' ),
          esc_html__('Dashboard', 'taskbuilder' ),
          'read',
          'wppm-dashboard',
          array($this,'wppm_dashboard')
      );
      add_submenu_page(
        'wppm-dashboard',
        esc_html__('Project List', 'taskbuilder' ),
        esc_html__('Projects', 'taskbuilder' ),
        'read',
        'wppm-projects',
        array($this,'wppm_projects')
      );
      //  add_submenu_page(
      //   'wppm-dashboard',
      //   esc_html__('Archived Projects', 'taskbuilder' ),
      //   esc_html__('Archived Projects', 'taskbuilder' ),
      //   'read',
      //   'wppm-archived-projects',
      //   array($this,'wppm_archived_projects')
      // );

      
      // My Tasks: the current user's personal workload (tasks assigned to them).
      add_submenu_page(
        'wppm-dashboard',
        esc_html__('My Tasks', 'taskbuilder' ),
        esc_html__('My Tasks', 'taskbuilder' ),
        'read',
        'wppm-my-tasks',
        array($this,'wppm_my_tasks')
      );

      add_submenu_page(
        'wppm-dashboard',
        esc_html__('Tasks', 'taskbuilder' ),
        esc_html__('Tasks', 'taskbuilder' ),
        'read',
        'wppm-tasks',
        array($this,'wppm_tasks')
      );

      add_submenu_page(
        'wppm-dashboard',
        esc_html__('Archived Tasks', 'taskbuilder' ),
        esc_html__('Archived Tasks', 'taskbuilder' ),
        'read',
        'wppm-archived-tasks',
        array($this,'wppm_archived_tasks')
      );

      if(current_user_can('manage_options')){
        add_submenu_page(
          'wppm-dashboard',
          esc_html__('Email Notifications', 'taskbuilder' ),
          esc_html__('Email Notifications', 'taskbuilder' ),
          'manage_options',
          'wppm-email-notifications',
          array($this,'wppm_email_notifications')
        );
        add_submenu_page(
          'wppm-dashboard',
          esc_html__('Settings', 'taskbuilder' ),
          esc_html__('Settings', 'taskbuilder' ),
          'manage_options',
          'wppm-settings',
          array($this,'settings')
        );
        add_submenu_page(
          'wppm-dashboard',
          esc_html__('License', 'taskbuilder' ),
          esc_html__('License', 'taskbuilder' ),
          'manage_options',
          'wppm-license',
          array($this,'licenses')
        );
  
        add_submenu_page(
          'wppm-dashboard',
          esc_html__('Pro Features', 'taskbuilder' ),
          esc_html__('Pro Features', 'taskbuilder' ),
          'manage_options',
          'wppm-addons',
          array($this,'wppm_addons')
        );
        
      }

      if(current_user_can('wppm_admin') && !current_user_can('manage_options')){
        add_submenu_page(
          'wppm-dashboard',
          esc_html__('Email Notifications', 'taskbuilder' ),
          esc_html__('Email Notifications', 'taskbuilder' ),
          'wppm_admin',
          'wppm-email-notifications',
          array($this,'wppm_email_notifications')
        );
        add_submenu_page(
          'wppm-dashboard',
          esc_html__('Settings', 'taskbuilder' ),
          esc_html__('Settings', 'taskbuilder' ),
          'wppm_admin',
          'wppm-settings',
          array($this,'settings')
        );
        add_submenu_page(
          'wppm-dashboard',
          esc_html__('License', 'taskbuilder' ),
          esc_html__('License', 'taskbuilder' ),
          'manage_options',
          'wppm-license',
          array($this,'licenses')
        );
  
        add_submenu_page(
          'wppm-dashboard',
          esc_html__('Addons', 'taskbuilder' ),
          esc_html__('Addons', 'taskbuilder' ),
          'wppm_admin',
          'wppm-addons',
          array($this,'wppm_addons')
        );
      }

      if ( current_user_can('manage_options') || current_user_can('wppm_admin') ) {
        foreach ( wppm_get_locked_pro_addons_by_placement('menu') as $wppm_addon_key => $wppm_addon ) {
          add_submenu_page(
            'wppm-dashboard',
            $wppm_addon['label'],
            $wppm_addon['label'] . ' <span class="wppm-pro-badge" title="' . esc_attr__('Pro feature', 'taskbuilder') . '">' . wppm_pro_badge_svg() . '</span>',
            'read',
            'wppm-pro-' . $wppm_addon_key,
            function() use ( $wppm_addon ) {
              $addon = $wppm_addon;
              include WPPM_ABSPATH . 'includes/admin/wppm_pro_addon_teaser.php';
            }
          );
        }
      }

      do_action('wppm_add_submenu_page');
    }

    public function wppm_projects(){
      include WPPM_ABSPATH.'includes/admin/projects/projects.php';
    }

    public function wppm_dashboard(){
      include WPPM_ABSPATH.'includes/admin/dashboard.php';
    }

    public function wppm_add_new_project(){
      include WPPM_ABSPATH.'includes/admin/projects/wppm_add_new_project.php';
      die();
    }

    public function wppm_tasks(){
      include WPPM_ABSPATH.'includes/admin/tasks/wppm_tasks.php';
    }

    /**
     * WordPress menus are two levels deep, so "Tasks > Active / Archived" is shown as
     * tabs on the Tasks page. The Archived page stays registered (same URL and
     * behaviour); only its sidebar item is removed. Done on admin_head, i.e. after the
     * page <title> is built from it and before the menu is printed.
     */
    public function wppm_hide_archived_tasks_menu(){
      remove_submenu_page( 'wppm-dashboard', 'wppm-archived-tasks' );
    }

    // Keep "Tasks" highlighted in the sidebar while on the Archived tab.
    public function wppm_tasks_submenu_highlight( $submenu_file ){
      if ( isset( $_GET['page'] ) && sanitize_key( wp_unslash( $_GET['page'] ) ) === 'wppm-archived-tasks' ) {
        return 'wppm-tasks';
      }
      return $submenu_file;
    }

    public function wppm_my_tasks(){
      include WPPM_ABSPATH.'includes/admin/tasks/wppm_my_tasks.php';
    }

    public function wppm_get_my_tasks(){
      include WPPM_ABSPATH.'includes/admin/tasks/wppm_get_my_tasks.php';
      die();
    }

    public function wppm_archived_tasks(){
      include WPPM_ABSPATH.'includes/admin/tasks/wppm_tasks.php';
    }

    // public function wppm_archived_projects(){
    //   include WPPM_ABSPATH.'includes/admin/projects/projects.php';
    // }

    public function wppm_archieve_project_list(){
      $is_archieved = 1;
      include WPPM_ABSPATH.'includes/admin/projects/projects.php';
      die();
    }

    public function wppm_email_notifications(){
      include WPPM_ABSPATH.'includes/admin/email_notifications/wppm_email_notifications.php';
    }

    public function settings(){
      include WPPM_ABSPATH.'includes/admin/settings.php';
    }

    public function licenses(){
      include WPPM_ABSPATH.'includes/admin/licenses.php';
    }
    
    public function wppm_open_project(){
      include WPPM_ABSPATH.'includes/admin/projects/wppm_open_project.php';
      die();
    }

    public function wppm_get_users(){
      include WPPM_ABSPATH.'includes/admin/projects/get_users.php';
      die();
    }

    public function wppm_filter_autocomplete(){
      include WPPM_ABSPATH.'includes/admin/projects/wppm_filter_autocomplete.php';
      die();
    }

    public function wppm_get_general_settings(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_general_settings.php';
      die();
    }
    
    public function wppm_get_category_settings(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_category_settings.php';
      die();
    }

    public function wppm_get_add_category(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_add_category.php';
      die();
    }

    public function wppm_set_add_category(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_add_category.php';
      die();
    }

    public function wppm_get_edit_category(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_edit_category.php';
      die();
    }

    public function wppm_set_edit_category(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_edit_category.php';
      die();
    }

    public function wppm_delete_category(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_delete_category.php';
      die();
    }

    public function wppm_get_proj_status_settings(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_proj_status_settings.php';
      die();
    }

    public function wppm_get_add_proj_status(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_add_proj_status.php';
      die();
    }

    public function wppm_set_category_order(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_category_order.php';
      die();
    }

    public function wppm_set_add_status(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_add_status.php';
      die();
    }

    public function wppm_get_edit_proj_status(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_edit_proj_status.php';
      die();
    }

    public function wppm_set_edit_status(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_edit_status.php';
      die();
    }

    public function wppm_delete_status(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_delete_status.php';
      die();
    }

    public function wppm_set_status_order(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_status_order.php';
      die();
    }

    public function wppm_create_project(){
      include WPPM_ABSPATH.'includes/admin/projects/wppm_create_project.php';
      die();
    }

    public function wppm_en_project_created($project_id){
      include WPPM_ABSPATH.'includes/admin/email_notifications/wppm_en_project_created.php';
    }

    public function wppm_get_project_list(){
      include WPPM_ABSPATH.'includes/admin/projects/projects_list.php';
      die();
    }

    public function wppm_get_project_list_kanban_view(){
      include WPPM_ABSPATH.'includes/admin/projects/wppm_projects_kanban_view.php';
      die();
    }

    public function wppm_project_drag_and_drop_card(){
      include WPPM_ABSPATH.'includes/admin/projects/wppm_project_drag_and_drop_card.php';
      die();
    }

    public function wppm_view_project_tasks(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_view_project_tasks.php';
      die();
    }

    public function wppm_add_new_task(){
      include WPPM_ABSPATH.'includes/admin/tasks/wppm_add_new_task.php';
      die();
    }

    public function wppm_get_task_list(){
      include WPPM_ABSPATH.'includes/admin/tasks/wppm_tasks_list.php';
      die();
    }

    public function wppm_get_priority_settings(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_priority_settings.php';
      die();
    }

    public function wppm_add_task_priority(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_add_task_priority.php';
      die();
    }

    public function wppm_set_add_priority(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_add_priority.php';
      die();
    }

    public function wppm_get_edit_priority(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_edit_priority.php';
      die();
    }

    public function wppm_set_edit_priority(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_edit_priority.php';
      die();
    }

    public function wppm_delete_task_priority(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_delete_task_priority.php';
      die();
    }

    public function wppm_set_priority_order(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_priority_order.php';
      die();
    }

    public function wppm_get_task_status_settings(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_task_status_settings.php';
      die();
    }

    public function wppm_get_add_task_status(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_add_task_status.php';
      die();
    }

    public function wppm_set_add_task_status(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_add_task_status.php';
      die();
    }

    public function wppm_get_edit_task_status(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_edit_task_status.php';
      die();
    }

    public function wppm_set_edit_task_status(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_edit_task_status.php';
      die();
    }

    public function wppm_delete_task_status(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_delete_task_status.php';
      die();
    }

    public function wppm_set_task_status_order(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_task_status_order.php';
      die();
    }

    public function wppm_create_task(){
      include WPPM_ABSPATH.'includes/admin/tasks/wppm_create_task.php';
      die();
    }

    public function wppm_get_task_list_card_view(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_view_project_tasks.php';
      die();
    }

    public function wppm_drag_and_drop_card(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_drag_and_drop_card.php';
      die();
    }

    public function wppm_open_task(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/wppm_open_task.php';
      die();
    }

    public function wppm_add_new_checklist(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/checklist/wppm_add_new_checklist.php';
      die();
    }

    public function wppm_add_new_subtask(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/subtask/wppm_add_new_subtask.php';
      die();
    }

    public function wppm_remove_subtask(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/subtask/wppm_remove_subtask.php';
      die();
    }

    public function wppm_convert_subtask_to_task(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/subtask/wppm_convert_subtask_to_task.php';
      die();
    }

    public function wppm_add_new_checklist_item(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/checklist/wppm_add_new_checklist_item.php';
      die();
    }

    public function wppm_delete_checklist(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/checklist/wppm_delete_checklist.php';
      die();
    }

    public function wppm_set_checklist_progress(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/checklist/wppm_set_checklist_progress.php';
      die();
    }

    public function wppm_set_project_users(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_set_project_users.php';
      die();
    }

    public function wppm_get_task_users(){
      include WPPM_ABSPATH.'includes/admin/tasks/wppm_get_task_users.php';
      die();
    }

    public function wppm_set_task_users(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/wppm_set_task_users.php';
      die();
    }

    public function wppm_submit_task_comment(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/wppm_submit_task_comment.php';
      die();
    }

    public function wppm_upload_file(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/wppm_upload_file.php';
      die();
    }

    public function wppm_get_en_general_setting(){
      include WPPM_ABSPATH.'includes/admin/email_notifications/wppm_get_en_general_setting.php';
      die();
    }

    public function wppm_set_en_general_settings(){
      include WPPM_ABSPATH.'includes/admin/email_notifications/wppm_set_en_general_setting.php';
      die();
    }

    public function wppm_get_en_task_notifications(){
      include WPPM_ABSPATH.'includes/admin/email_notifications/wppm_get_en_task_notifications.php';
      die();
    }

    public function wppm_edit_task_status(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/wppm_edit_task_status.php';
      die();
    }

    public function wppm_set_change_task_status(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/wppm_set_change_task_status.php';
      die();
    }

    public function wppm_edit_task_creator(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/wppm_edit_task_creator.php';
      die();
    }

    public function wppm_set_change_raised_by(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/wppm_set_change_raised_by.php';
      die();
    }

    public function wppm_get_task_quick_edit(){
      include WPPM_ABSPATH.'includes/admin/tasks/wppm_get_task_quick_edit.php';
      die();
    }

    public function wppm_edit_task_details(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/wppm_edit_task_details.php';
      die();
    }

    public function wppm_set_change_task_details(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/wppm_set_change_task_details.php';
      die();
    }

    public function wppm_edit_task_thread(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/wppm_edit_task_thread.php';
      die();
    }

    public function wppm_edit_proj_thread(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_edit_project_thread.php';
      die();
    }

    public function wppm_set_edit_task_thread(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/wppm_set_edit_task_thread.php';
      die();
    }

    public function wppm_set_edit_proj_thread(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_set_edit_proj_thread.php';
      die();
    }

    public function wppm_delete_task_thread(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/wppm_delete_task_thread.php';
      die();
    }

    public function wppm_delete_proj_thread(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_delete_proj_thread.php';
      die();
    }

    public function wppm_set_delete_thread(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/wppm_set_delete_thread.php';
      die();
    }

    public function wppm_set_delete_proj_thread(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_set_delete_proj_thread.php';
      die();
    }

    public function wppm_get_project_quick_edit(){
      include WPPM_ABSPATH.'includes/admin/projects/wppm_get_project_quick_edit.php';
      die();
    }

    public function wppm_edit_project_details(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_edit_project_details.php';
      die();
    }

    public function wppm_set_project_meta($project_id){
      include WPPM_ABSPATH.'includes/admin/projects/wppm_set_project_meta.php';
    }

    public function wppm_set_change_project_details(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_set_change_project_details.php';
      die();
    }

    public function wppm_edit_project_status(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_edit_project_status.php';
      die();
    }

    public function wppm_set_change_project_status(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_set_change_project_status.php';
      die();
    }

    public function wppm_edit_project_creator(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_edit_project_creator.php';
      die();
    }

    public function wppm_set_change_project_raised_by(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_set_change_project_raised_by.php';
      die();
    }

    public function wppm_get_delete_project(){
      include WPPM_ABSPATH.'includes/admin/projects/wppm_get_delete_project.php';
      die();
    }

    public function wppm_set_delete_project(){
      include WPPM_ABSPATH.'includes/admin/projects/wppm_set_delete_project.php';
      die();
    }

    public function wppm_get_delete_task(){
      include WPPM_ABSPATH.'includes/admin/tasks/wppm_get_delete_task.php';
      die();
    }

    public function wppm_set_delete_task(){
      include WPPM_ABSPATH.'includes/admin/tasks/wppm_set_delete_task.php';
      die();
    }

    public function wppm_get_edit_email_notification(){
      include WPPM_ABSPATH.'includes/admin/email_notifications/wppm_get_edit_email_notification.php';
      die();
    }
    
    public function wppm_get_templates(){
      include WPPM_ABSPATH.'includes/admin/email_notifications/wppm_get_templates.php';
      die();
    }

    public function wppm_set_edit_email_notification(){
      include WPPM_ABSPATH.'includes/admin/email_notifications/wppm_set_edit_email_notification.php';
      die();
    }

    public function wppm_en_change_project_status($project_id, $status_id, $prev_status){
      include WPPM_ABSPATH.'includes/admin/email_notifications/wppm_en_change_project_status.php';
    }

    public function wppm_en_set_project_users($project_id){
      include WPPM_ABSPATH.'includes/admin/email_notifications/wppm_en_set_project_users.php';
    }

    public function wppm_after_set_change_task_status($task_id,$status_id,$prev_status ){
      include WPPM_ABSPATH.'includes/admin/email_notifications/wppm_en_set_change_task_status.php';
    }

    public function wppm_en_set_task_users($task_id){
      include WPPM_ABSPATH.'includes/admin/email_notifications/wppm_en_set_task_users.php';
    }

    public function wppm_en_submit_task_comment($task_id,$comment_id){
      include WPPM_ABSPATH.'includes/admin/email_notifications/wppm_en_submit_task_comment.php';
    }

    public function wppm_en_submit_proj_comment($proj_id,$comment_id){
      include WPPM_ABSPATH.'includes/admin/email_notifications/wppm_en_submit_proj_comment.php';
    }

    public function wppm_en_task_created($task_id){
      include WPPM_ABSPATH.'includes/admin/email_notifications/wppm_en_task_created.php';
    }

    public function wppm_set_general_settings(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_general_settings.php';
      die();
    }

    public function wppm_get_project_tasks(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_get_project_tasks.php';
      die();
    }

    public function wppm_get_project_tasks_list_view(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_get_project_tasks_list_view.php';
      die();
    }
    
    public function wppm_remove_thread_attachment(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/wppm_thread_attachment_remove.php';
      die();
    }

    public function wppm_remove_proj_thread_attachment(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_proj_thread_attachment_remove.php';
      die();
    }

    public function wppm_remove_checklist_item(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/checklist/wppm_remove_checklist_item.php';
      die();
    }

    public function wppm_addons(){
      include WPPM_ABSPATH.'includes/admin/addons.php';
    }

    public function wppm_clone_task(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/wppm_clone_task.php';
      die();
    }

    public function wppm_set_clone_task($task_id){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/wppm_set_clone_task.php';
      die();
    }

    public function wppm_get_advanced_settings(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_advanced_settings.php';
      die();
    }

    public function wppm_set_advanced_settings(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_advanced_settings.php';
      die();
    }

    public function wppm_get_appearance_settings(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_appearance_settings.php';
      die();
    }

    public function wppm_get_ap_proj_list(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_ap_proj_list.php';
      die();
    }

    public function wppm_get_ap_individual_proj(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_ap_individual_proj.php';
      die();
    }

    public function wppm_get_ap_individual_task(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_ap_individual_task.php';
      die();
    }
    
    public function wppm_set_ap_proj_list(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_ap_proj_list.php';
      die();
    }

    public function wppm_reset_ap_proj_list(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_reset_ap_proj_list.php';
      die();
    }

    public function wppm_get_project_visibility(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_get_project_visibility.php';
      die();
    }

    public function wppm_change_project_visibility(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_change_project_visibility.php';
      die();
    }

    public function wppm_submit_proj_comment(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_submit_project_comment.php';
      die();
    }

    public function wppm_set_change_task_start_date(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/wppm_set_change_task_start_date.php';
      die();
    }

    public function wppm_set_change_task_end_date(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/wppm_set_change_task_end_date.php';
      die();
    }

    public function wppm_get_tasks_timeline_view(){
      include WPPM_ABSPATH.'includes/admin/tasks/wppm_get_tasks_timeline_view.php';
      die();
    }

    public function wppm_get_project_tasks_timeline_view(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_get_project_tasks_timeline_view.php';
      die();
    }

    public function wppm_set_task_schedule(){
      include WPPM_ABSPATH.'includes/admin/tasks/wppm_set_task_schedule.php';
      die();
    }

    // "Getting Started" panel: hide it for the current user only.
    public function wppm_dismiss_get_started(){
      check_ajax_referer( 'wppm_dismiss_get_started' );
      if ( ! get_current_user_id() ) {
        wp_send_json_error( null, 401 );
      }
      update_user_meta( get_current_user_id(), 'wppm_get_started_dismissed', 1 );
      wp_send_json_success();
    }

    public function wppm_set_change_proj_start_date(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_set_change_proj_start_date.php';
      die();
    }

    public function wppm_set_change_proj_end_date(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_set_change_proj_end_date.php';
      die();
    }

    public function wppm_get_ap_task_list(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_ap_task_list.php';
      die();
    }

    public function wppm_set_ap_task_list(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_ap_task_list.php';
      die();
    }

    public function wppm_reset_ap_task_list(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_reset_ap_task_list.php';
      die();
    }

    public function wppm_set_ap_individual_proj(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_ap_individual_proj.php';
      die();
    }

    public function wppm_set_ap_individual_task(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_ap_individual_task.php';
      die();
    }

    public function wppm_reset_ap_individual_proj(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_reset_ap_individual_proj.php';
      die();
    }

    public function wppm_reset_ap_individual_task(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_reset_ap_individual_task.php';
      die();
    }

    public function wppm_reset_ap_modal_popup(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_reset_ap_modal_popup.php';
      die();
    }

    public function wppm_get_ap_modal_popup(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_ap_modal_popup.php';
      die();
    }

    public function wppm_set_ap_modal_popup(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_ap_modal_popup.php';
      die();
    }

    public function wppm_get_ap_grid_view(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_ap_grid_view.php';
      die();
    }

    public function wppm_set_ap_grid_view(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_ap_grid_view.php';
      die();
    }

    public function wppm_reset_ap_grid_view(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_reset_ap_grid_view.php';
      die();
    }

    public function wppm_get_ap_settings(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_ap_settings.php';
      die();
    }

    public function wppm_set_ap_settings(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_ap_settings.php';
      die();
    }

    public function wppm_reset_ap_settings(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_reset_ap_settings.php';
      die();
    }

    public function wppm_get_bulk_change_proj_status($proj_ids){
      include WPPM_ABSPATH.'includes/admin/projects/wppm_get_bulk_change_proj_status.php';
      die();
    }

    public function wppm_set_bulk_change_project_status(){
      include WPPM_ABSPATH.'includes/admin/projects/wppm_set_bulk_change_proj_status.php';
      die();
    }

    public function wppm_get_bulk_change_proj_cat($proj_ids){
      include WPPM_ABSPATH.'includes/admin/projects/wppm_get_bulk_change_proj_cat.php';
      die();
    }

    public function wppm_set_bulk_change_project_category(){
      include WPPM_ABSPATH.'includes/admin/projects/wppm_set_bulk_change_project_category.php';
      die();
    }

    public function wppm_get_bulk_assign_users($proj_ids){
      include WPPM_ABSPATH.'includes/admin/projects/wppm_get_bulk_assign_users.php';
      die();
    }

    public function wppm_set_bulk_project_users(){
      include WPPM_ABSPATH.'includes/admin/projects/wppm_set_bulk_project_users.php';
      die();
    }

    public function wppm_get_bulk_delete_project($proj_ids){
      include WPPM_ABSPATH.'includes/admin/projects/wppm_get_bulk_delete_project.php';
      die();
    }

    public function wppm_set_delete_bulk_projects(){
      include WPPM_ABSPATH.'includes/admin/projects/wppm_set_delete_bulk_projects.php';
      die();
    }

    public function wppm_get_bulk_change_task_status($task_ids){
      include WPPM_ABSPATH.'includes/admin/tasks/wppm_get_bulk_change_task_status.php';
      die();
    }

    public function wppm_set_bulk_change_task_status(){
      include WPPM_ABSPATH.'includes/admin/tasks/wppm_set_bulk_change_task_status.php';
      die();
    }

    public function wppm_get_bulk_change_task_priority($task_ids){
      include WPPM_ABSPATH.'includes/admin/tasks/wppm_get_bulk_change_task_priority.php';
      die();
    }

    public function wppm_set_bulk_change_task_priority(){
      include WPPM_ABSPATH.'includes/admin/tasks/wppm_set_bulk_change_task_priority.php';
      die();
    }

    public function wppm_get_bulk_assign_task_users(){
      include WPPM_ABSPATH.'includes/admin/tasks/wppm_get_bulk_assign_task_users.php';
      die();
    }

    public function wppm_set_bulk_task_users(){
      include WPPM_ABSPATH.'includes/admin/tasks/wppm_set_bulk_task_users.php';
      die();
    }

    public function wppm_get_bulk_delete_task($task_ids){
      include WPPM_ABSPATH.'includes/admin/tasks/wppm_get_bulk_delete_task.php';
      die();
    }

    public function wppm_set_delete_bulk_tasks(){
      include WPPM_ABSPATH.'includes/admin/tasks/wppm_set_delete_bulk_tasks.php';
      die();
    }

    /**
     * Frontend pages, each created once, the first time an administrator opens wp-admin:
     *   Dashboard  [wppm_dashboard]  /dashboard/  (else /project-dashboard/)
     *   My Tasks   [wppm_my_tasks]   /my-tasks/   (else /taskbuilder-my-tasks/)
     * The preferred slug is used only when free (an existing page there is never touched); an
     * existing page with the shortcode is reused. Saved in Settings > Page Settings.
     */
    /**
     * Right after a single activation, take the user who activated the plugin to the
     * Taskbuilder dashboard. Skipped for bulk/network activation, AJAX and other users.
     */
    public function wppm_activation_redirect(){
      $user_id = get_transient( 'wppm_activation_redirect' );
      if ( false === $user_id ) {
        return;
      }
      if ( wp_doing_ajax() || is_network_admin() || (int) $user_id !== get_current_user_id() ) {
        return;
      }
      delete_transient( 'wppm_activation_redirect' );
      if ( isset( $_GET['activate-multi'] ) || ! apply_filters( 'wppm_activation_redirect', true ) ) {
        return;
      }
      wp_safe_redirect( admin_url( 'admin.php?page=wppm-dashboard' ) );
      exit;
    }

    public function wppm_maybe_create_dashboard_page(){
      if ( ! current_user_can( 'manage_options' ) || wp_doing_ajax() ) {
        return;
      }
      $this->wppm_create_frontend_page( 'dashboard-url-page', 'wppm_dashboard_page_created', 'wppm_dashboard', __( 'Dashboard', 'taskbuilder' ), 'dashboard', 'project-dashboard' );
      $this->wppm_create_frontend_page( 'my-tasks-url-page', 'wppm_my_tasks_page_created', 'wppm_my_tasks', __( 'My Tasks', 'taskbuilder' ), 'my-tasks', 'taskbuilder-my-tasks' );
    }

    private function wppm_create_frontend_page( $setting, $flag, $shortcode, $title, $slug, $alt_slug ){
      if ( get_option( $flag ) ) {
        return;
      }
      update_option( $flag, 1 );
      $settings = get_option( 'wppm-page-settings' );
      $settings = is_array( $settings ) ? $settings : array();
      if ( ! empty( $settings[ $setting ] ) && get_post( $settings[ $setting ] ) ) {
        return;
      }
      global $wpdb;
      $page_id = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status IN ('publish','private','draft') AND post_content LIKE %s ORDER BY ID ASC LIMIT 1",
        '%' . $wpdb->esc_like( '[' . $shortcode ) . '%'
      ) );
      if ( ! $page_id ) {
        $page_id = (int) wp_insert_post( array(
          'post_type'      => 'page',
          'post_status'    => 'publish',
          'post_title'     => $title,
          'post_name'      => get_page_by_path( $slug ) ? $alt_slug : $slug,
          'post_content'   => "<!-- wp:shortcode -->\n[" . $shortcode . "]\n<!-- /wp:shortcode -->",
          'comment_status' => 'closed',
        ) );
      }
      if ( $page_id ) {
        $settings[ $setting ] = $page_id;
        update_option( 'wppm-page-settings', $settings );
      }
    }

    public function wppm_set_bulk_archive_projects(){
      include WPPM_ABSPATH.'includes/admin/projects/wppm_set_bulk_archive_projects.php';
      die();
    }

    public function wppm_set_bulk_archive_tasks(){
      include WPPM_ABSPATH.'includes/admin/tasks/wppm_set_bulk_archive_tasks.php';
      die();
    }

    public function wppm_get_coworker_permission_settings(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_coworker_permission_settings.php';
      die();
    }

    public function wppm_set_coworkers_permission_settings(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_coworkers_permission_settings.php';
      die();
    }
    
    public function wppm_get_rich_text_editor_settings(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_rich_text_editor_settings.php';
      die();
    }

    public function wppm_set_rich_text_editor_settings(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_rich_text_editor_settings.php';
      die();
    }

    public function wppm_get_page_settings(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_page_settings.php';
      die();
    }

    public function wppm_search_wp_pages(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_search_wp_pages.php';
      die();
    }

    public function wppm_set_page_settings(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_page_settings.php';
      die();
    }

    public function wppm_get_task_pdf(){
      include WPPM_ABSPATH.'includes/admin/wppm_get_task_pdf.php';
      die();
    }

    public function wppm_download_pdf(){
      include WPPM_ABSPATH.'includes/admin/wppm_download_pdf.php';
      die();
    }

    public function wppm_get_print_task_settings(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_get_print_task_settings.php';
      die();
    }

    public function wppm_set_print_task_settings(){
      include WPPM_ABSPATH.'includes/admin/settings/wppm_set_print_task_settings.php';
      die();
    }

    public function wppm_update_checklist_order(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/checklist/wppm_update_checklist_order.php';
      die();
    }
    
    public function wppm_edit_checklist_item(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/checklist/wppm_edit_checklist_item.php';
      die();
    }

    public function wppm_set_checklist_item_name(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/checklist/wppm_set_checklist_item_name.php';
      die();
    }

    public function wppm_edit_checklist(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/checklist/wppm_edit_checklist.php';
      die();
    }

    public function wppm_set_checklist_name(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/checklist/wppm_set_checklist_name.php';
      die();
    }
    
    public function wppm_archive_task(){
      include WPPM_ABSPATH.'includes/admin/tasks/open_task/wppm_update_archive_task.php';
      die();
    }

    public function wppm_update_admin_notice(){
      include WPPM_ABSPATH.'includes/admin/wppm_update_admin_notice.php';
    } 

    public function wppm_get_project_tasks_kanban_view(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_get_project_tasks_kanban_view.php';
      die();
    }

    public function wppm_get_notifications_callback(){
      include WPPM_ABSPATH.'includes/admin/email_notifications/wppm_get_notifications.php';
      die();
    }

    public function wppm_add_notification_container(){
      $mention_notification = get_option('wppm_default_global_mention_comment_notification',1);
      if ( ! $mention_notification ) {
          return;
      }
      echo 
      ' <div id="wppm_notification_bell">
            <i class="dashicons dashicons-bell"></i>
            <span class="wppm-badge">0</span>
        </div>
        <div id="wppm-notification-container"></div>';
    }

    public function wppm_mark_notification_as_read(){
      global $wpdb;
      $id = isset($_POST['id']) ? intval(sanitize_text_field($_POST['id'])) : 0;
      $wpdb->update(
          $wpdb->prefix . 'wppm_notifications',
          array('is_read' => 1),
          array('id' => $id, 'user_id' => get_current_user_id())
      );
      wp_send_json_success();
    }
    public function wppm_archive_project(){
      include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_update_archive_project.php';
      die();
    }
  }
endif;

new WPPM_Admin();
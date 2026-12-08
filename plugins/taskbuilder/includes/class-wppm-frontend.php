<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}

if ( ! class_exists( 'WPPM_Frontend' ) ) :
  
    final class WPPM_Frontend {
    
        // constructor
        public function __construct() {
            add_action( 'wp_enqueue_scripts', array( $this, 'loadScripts') );
            add_shortcode( 'wppm_projects', array( $this, 'wppm_projects' ) );
            add_shortcode( 'wppm_tasks', array( $this, 'wppm_tasks' ) );
            add_shortcode( 'wppm_public_projects_tasks', array( $this, 'wppm_public_projects_tasks' ) );
            add_shortcode( 'wppm_dashboard', array( $this, 'wppm_dashboard' ) );
            add_shortcode( 'wppm_my_tasks', array( $this, 'wppm_my_tasks' ) );
            add_action('wp_footer', array($this,'wppm_add_notification_container'));
            add_action('wp_ajax_nopriv_wppm_sign_in',array($this,'wppm_sign_in'));
            add_action('wp_ajax_nopriv_wppm_set_user_login',array($this,'wppm_set_user_login'));  
            add_action('wp_ajax_wppm_get_notifications',array($this,'wppm_get_notifications_callback'));  
        }

        // Load scripts
        public function loadScripts(){
            $loading_html = '<div class="wppm_loading_icon" role="status" aria-live="polite"><img src="'.WPPM_PLUGIN_URL.'asset/images/ajax-loading.gif" alt="'.esc_attr__('Loading','taskbuilder').'"></div>';
            wp_register_script(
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
                    'is_frontend'          => 1,
                )
            );
            wp_enqueue_script( 'wppm-notification' );
            wp_enqueue_style( 'dashicons' );
            //bootstrap
            wp_register_style('wppm-bootstrap-css', WPPM_PLUGIN_URL.'asset/css/wppm_bootstrap.css?version='.WPPM_ASSET_VERSION );
            //admin scripts
            wp_register_script('wppm-admin', WPPM_PLUGIN_URL.'asset/js/admin.js?version='.WPPM_ASSET_VERSION, array('jquery'));
            wp_register_script('wppm-public', WPPM_PLUGIN_URL.'asset/js/public.js?version='.WPPM_ASSET_VERSION, array('jquery'));
            wp_register_script('wppm-modal', WPPM_PLUGIN_URL.'asset/js/modal.js?version='.WPPM_ASSET_VERSION, array('jquery'));
            wp_register_script('wppm-flatpickr-js', WPPM_PLUGIN_URL.'asset/lib/flatpickr/flatpickr.js?version='.WPPM_ASSET_VERSION, array('jquery'));
            wp_register_script('wppm-select2-js', WPPM_PLUGIN_URL.'asset/lib/select2/select2.min.js?version='.WPPM_ASSET_VERSION, array('jquery'));
            wp_register_script('wppm-gpopover-js', WPPM_PLUGIN_URL.'asset/lib/gpopover/jquery.gpopover.js?version='.WPPM_ASSET_VERSION, array('jquery'));
            wp_register_script('wppm-dragula-js', WPPM_PLUGIN_URL.'asset/lib/dragula/dragula.min.js?version='.WPPM_ASSET_VERSION, array('jquery'));
            wp_register_script('wppm-datatable-js', WPPM_PLUGIN_URL.'asset/lib/DataTables/datatables.min.js?version='.WPPM_ASSET_VERSION, array('jquery'));
            wp_register_style('wppm-public-css', WPPM_PLUGIN_URL . 'asset/css/public.css?version='.WPPM_ASSET_VERSION );
            wp_register_style('wppm-admin-css', WPPM_PLUGIN_URL . 'asset/css/admin.css?version='.WPPM_ASSET_VERSION );
            wp_enqueue_style( 'wppm-admin-css' );
            // Dates on phones: let date chips wrap inside their box (rules use !important, so load order does not matter).
            wp_enqueue_style('wppm-mobile-dates-css', WPPM_PLUGIN_URL . 'asset/css/wppm-mobile-dates.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
            // "You need access to a project" notice shown instead of the Add New Task form.
            wp_enqueue_style('wppm-get-started-css', WPPM_PLUGIN_URL . 'asset/css/wppm-get-started.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
            wp_register_style('wppm-project-list-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-project-list-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
            wp_register_style('wppm-add-project-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-add-project-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
            wp_register_style('wppm-open-project-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-open-project-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
            wp_register_style('wppm-task-list-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-task-list-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
            wp_register_style('wppm-task-kanban-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-task-kanban-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
            wp_register_style('wppm-task-timeline-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-task-timeline-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-task-kanban-saas-css') );
            wp_register_style('wppm-open-task-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-open-task-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
            wp_register_style('wppm-edit-task-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-edit-task-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
            wp_register_style('wppm-change-status-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-change-status-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
            wp_register_style('wppm-bulk-assign-users-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-bulk-assign-users-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
            wp_register_style('wppm-bulk-delete-project-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-bulk-delete-project-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
            wp_register_style('wppm-project-tasks-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-project-tasks-saas.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
            wp_register_style('wppm-modal-css', WPPM_PLUGIN_URL . 'asset/css/modal.css?version='.WPPM_ASSET_VERSION );
            wp_register_style('wppm-frontend-dashboard-css', WPPM_PLUGIN_URL . 'asset/css/wppm-frontend-dashboard.css?version='.WPPM_ASSET_VERSION, array('wppm-admin-css') );
            // [wppm_my_tasks]: the wp-admin My Tasks screen's assets
            wp_register_style('wppm-my-tasks-saas-css', WPPM_PLUGIN_URL . 'asset/css/wppm-my-tasks-saas.css', array('wppm-admin-css'), WPPM_ASSET_VERSION );
            wp_register_script('wppm-my-tasks', WPPM_PLUGIN_URL . 'asset/js/wppm-my-tasks.js', array('jquery'), WPPM_ASSET_VERSION, true );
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
            wp_register_style('wppm-flatpickr-css', WPPM_PLUGIN_URL . 'asset/lib/flatpickr/flatpickr.min.css?version='.WPPM_ASSET_VERSION );
            wp_register_style('wppm-select2-css', WPPM_PLUGIN_URL . 'asset/lib/select2/select2.min.css?version='.WPPM_ASSET_VERSION );
            wp_register_style('wppm-gpopover-css', WPPM_PLUGIN_URL . 'asset/lib/gpopover/jquery.gpopover.css?version='.WPPM_ASSET_VERSION );
            wp_register_style('wppm-dragula-css', WPPM_PLUGIN_URL . 'asset/lib/dragula/dragula.min.css?version='.WPPM_ASSET_VERSION );
            wp_register_script('wppm-datatable-js',WPPM_PLUGIN_URL.'asset/lib/DataTables/datatables.min.js?version='.WPPM_ASSET_VERSION, array('jquery'));
            wp_register_style('wppm-datatable-css',WPPM_PLUGIN_URL.'asset/lib/DataTables/datatables.min.css?version='.WPPM_ASSET_VERSION );
            //localize script
            $loading_html = '<div class="wppm_loading_icon" role="status" aria-live="polite"><img src="'.WPPM_PLUGIN_URL.'asset/images/ajax-loading.gif" alt="'.esc_attr__('Loading','taskbuilder').'"></div>';
            $wppm_rich_text_editor = get_option('wppm_rich_text_editor');
            $localize_script_data = apply_filters( 'wppm_public_localize_script', array('ajax_url' => admin_url( 'admin-ajax.php' ),
                'loading_html'         => $loading_html,
                'please_wait'          =>esc_html__('Please wait ...','taskbuilder'),
                'confirm'              =>esc_html__('Are you sure?','taskbuilder'),
                'edit_checklist_title' => esc_html__('Edit Checklist','taskbuilder'),
            'bulk_archive_projects_confirm' => esc_html__('Archive the selected projects?','taskbuilder'),
            'bulk_restore_projects_confirm' => esc_html__('Restore the selected projects to active?','taskbuilder'),
            'bulk_archive_tasks_confirm'    => esc_html__('Archive the selected tasks?','taskbuilder'),
            'bulk_restore_tasks_confirm'    => esc_html__('Restore the selected tasks to active?','taskbuilder'),
            'bulk_assign_task_users_title'  => esc_html__('Assign Users','taskbuilder'),
            'kanban_move_failed'            => esc_html__('The card could not be moved. Please reload the page and try again.','taskbuilder'),
            /* translators: %d: number of items the current user may not change */
            'bulk_archive_skipped'          => esc_html__('%d item(s) were skipped because you do not have permission to change them.','taskbuilder'),
                'auth_code'            => isset($_REQUEST['auth-code'])? sanitize_text_field(wp_unslash($_REQUEST['auth-code'])) :"",
                'rich_text_editor'     => !empty($wppm_rich_text_editor) ? (int) $wppm_rich_text_editor : 0

            ));
            wp_localize_script( 'wppm-public', 'wppm_admin', $localize_script_data );
            do_action('wppm_after_enqueue_script',$localize_script_data);
        }
          /**
         * Main shortcode
         */

        function wppm_projects(){
            ob_start();
            include WPPM_ABSPATH.'includes/frontend/shortcode.php';
            return ob_get_clean();
        }

        function wppm_tasks($attr){
            ob_start();
            include WPPM_ABSPATH.'includes/frontend/wppm_tasks_shortcode.php';
            return ob_get_clean();
        }

        function wppm_sign_in(){
            include WPPM_ABSPATH.'includes/frontend/wppm_sign_in.php';
            die();
        }

        function wppm_set_user_login(){
            include WPPM_ABSPATH.'includes/frontend/wppm_set_user_login.php';
        }

        // [wppm_dashboard]: frontend dashboard (project statistics, my tasks, recent projects, quick links)
        function wppm_dashboard(){
            ob_start();
            include WPPM_ABSPATH.'includes/frontend/wppm_dashboard_shortcode.php';
            return ob_get_clean();
        }

        // [wppm_my_tasks]: frontend My Tasks (same screen as wp-admin > My Tasks)
        function wppm_my_tasks(){
            ob_start();
            include WPPM_ABSPATH.'includes/frontend/wppm_my_tasks_shortcode.php';
            return ob_get_clean();
        }

        function wppm_public_projects_tasks(){
            ob_start();
            include WPPM_ABSPATH.'includes/frontend/wppm_public_projects_tasks.php';
            return ob_get_clean(); 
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
        echo ' <div id="wppm_notification_bell">
                    <span class="dashicons dashicons-bell"></span>
                    <span class="wppm-badge">0</span>
                </div>
                <div id="wppm-notification-container"></div>';
        }

    }
endif;

new WPPM_Frontend();
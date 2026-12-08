<?php
if( ! defined( 'ABSPATH' ) ) {
    exit;
}
/** Cz Loan Management Main Functions File **/

/** Allow redirection, even if my theme starts to send output to the browser **/
add_action('init', 'Cz_loan_mangement_do_output_buffer');
function Cz_loan_mangement_do_output_buffer() {
    ob_start();
    require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'includes/class-cz-loan-management-messages-ajax.php';
    require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'admin/includes/class-cz-loan-admin-ajax.php';
    require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'includes/class-cz-loan-user-ajax.php';
}
/** Close Allow redirection, even if my theme starts to send output to the browser **/

/** Start Function For Add Styles And Scripts In Frontend Pages**/

function Cz_loan_management_add_style_in_frontend() {

   wp_enqueue_script( 'jquery' ); /** Add default js into frontend pages **/
   wp_enqueue_style( 'fronttend-pages-style', plugins_url('cz-loan-management') . '/public/css/class-cz-frontend-main-style.css?time='.time() );
    wp_enqueue_style( 'fronttend-bootstrap-style', plugins_url('cz-loan-management') . '/admin/css/bootstrap.min.css?time='.time() );
    wp_enqueue_script( 'fronttend-main-js', plugins_url('cz-loan-management') . '/public/js/user-frontend-js.js?time='.time() );
    
    wp_enqueue_script( 'fronttend-bootstrap-script', plugins_url('cz-loan-management') . '/public/js/bootstrap.min.js?time='.time() );
    wp_enqueue_script( 'form-validate-jquery-js', plugins_url('cz-loan-management') . '/public/js/jquery.validate.min.js?time='.time() );
}
add_action( 'wp_enqueue_scripts', 'Cz_loan_management_add_style_in_frontend' );
/** Close Function For Add Styles And Scripts In Frontend Pages**/

/** Add Ajax Url In Footer **/
add_action( 'admin_footer', 'CZLM_add_ajax_url_in_footer' );
function CZLM_add_ajax_url_in_footer(){
     echo '<input type="hidden"  id="czlm_loan_ajax_url" naem="czlm_loan_ajax_url" value="'.admin_url( 'admin-ajax.php' ).'">';
}
add_action( 'wp_footer', 'CZLM_add_ajax_url_in_wp_footer' );
function CZLM_add_ajax_url_in_wp_footer(){
     echo '<input type="hidden"  id="czlm_loan_ajax_url" naem="czlm_loan_ajax_url" value="'.admin_url( 'admin-ajax.php' ).'">';
}
/** Added Ajax Url In Footer **/

/** Start Filter the single_template with our custom function For Loans **/
add_filter( 'single_template', 'Cz_add_single_page_for_loan_in_frontend' );

function Cz_add_single_page_for_loan_in_frontend( $single_template ) {

     if ( is_singular( 'loans' ) ) {
          $single_template = dirname( __FILE__ ) . '/../public/pages-templates/class-cz-single-loans.php';
     }

     return $single_template;
}

/** Close Filter the single_template with our custom function For Loans **/

/** Start function if user`s login attempt failed **/
add_action( 'wp_login_failed', 'Cz_loan_management_front_end_login_fail' );
function Cz_loan_management_front_end_login_fail( $username ) {
    // Getting URL of the login page
    $referrer = $_SERVER['HTTP_REFERER'];
    // if there's a valid referrer, and it's not the default log-in screen
    if( !empty( $referrer ) && !strstr( $referrer,'wp-login' ) && !strstr( $referrer,'wp-admin' ) ) {
        $err = 'Please enter Valid Details.';
    wp_redirect( site_url().'/cz-login' ); 
    exit;
    }
}
/** Close function if user`s login attempt failed **/

/** Start Function For Check User to hide topbar **/
add_action('after_setup_theme', 'Cz_loan_management_remove_admin_bar');
function Cz_loan_management_remove_admin_bar() {
    if (!current_user_can('administrator') && !is_admin()) {
     show_admin_bar(false);
    }
}
/** Close Function For Check User to hide topbar **/

/** Show Admin Loan Management Dashboard Page **/
add_action('admin_menu' , 'Cz_loan_management_add_dashboard_page_in_wp_admin_pannel',10,1);
function Cz_loan_management_add_dashboard_page_in_wp_admin_pannel(){
       /** Add Additional JS files for Jcrop and Imagesupoad functions **/
       add_menu_page( 'Loan Management', 'Loan Management',  'manage_options',  'cz-loan-management',  'Cz_loan_management_dashboard_page_init', 'dashicons-chart-pie');
        add_submenu_page('cz-loan-management' , 'Loan Requests', 'Loan Requests', 'manage_options','cz-requests_page_init', 'Cz_loan_management_loan_Requests_page_init' );
        add_submenu_page('cz-loan-management' , 'Edit User', 'Edit User', 'manage_options','cz-loan-management-user-edit', 'Cz_loan_management_user_page_init' );
        add_submenu_page('cz-loan-management' , 'Edit Loan', 'Edit Loan', 'manage_options','cz-loan-management-loan-edit', 'Cz_loan_management_loan_edit_page_init' );
        add_submenu_page('cz-loan-management' , 'View Loan', 'View Loan', 'manage_options','cz-loan-management-loan-view', 'Cz_loan_management_loan_view_page_init' );
        add_submenu_page('cz-loan-management' , 'Chat', 'Chat', 'manage_options','cz-loan-management-admin-chat', 'Cz_loan_management_loan_admin_chat_init' );
        add_submenu_page('cz-loan-management' , 'Notifications', 'Notifications', 'manage_options','cz-loan-management-admin-notifications', 'Cz_loan_management_loan_admin_notifications_init' );
        add_submenu_page('cz-loan-management' , 'View Notification', 'View Notification', 'manage_options','cz-loan-management-view-notification', 'Cz_loan_management_loan_admin_view_notification_init' );
        add_submenu_page('cz-loan-management' , 'Main Details', 'Main Details', 'manage_options','cz-loan-management-add-details', 'Cz_loan_management_loan_admin_add_details_init' );
        add_submenu_page('cz-loan-management' , 'Currency', 'Currency', 'manage_options','cz-loan-management-add-currency', 'Cz_loan_management_loan_admin_currencies_init' );
       /* add_submenu_page('cz-loan-management' , 'Loan Management Setting', 'Loan Management Setting', 'manage_options','cz-loan-management-setting', 'Cz_loan_management_loan_admin_setting' );*/
        add_submenu_page('cz-loan-management' , 'Add New Currency', 'Add New Currency', 'manage_options','cz-loan-management-add-new-currency', 'Cz_loan_management_loan_admin_add_new_currency_init' );
    add_submenu_page('cz-loan-management' , 'Add New Duration', 'Add New Duration', 'manage_options','cz-loan-management-add-new-duration', 'Cz_loan_management_loan_admin_add_new_duration_init' );
    add_submenu_page('cz-loan-management' , 'Download CSV', 'Download CSV', 'manage_options','cz-loan-management-download-csv', 'Cz_loan_management_loan_admin_download_csv_init' );
}
/** Close Show Admin Loan Management Dashboard Page **/

/** Start Hide Some Pages From  **/
add_action( 'admin_init', 'Cz_remove_submenu_pages_for_internal_use' );
function Cz_remove_submenu_pages_for_internal_use() {

    if (isset($_GET['page']) && $_GET['page'] != 'cz-loan-management-user-edit') {
       remove_submenu_page( 'cz-loan-management', 'cz-loan-management-user-edit' ); /** Hide Edit User Profile Page From Submenu **/
    }
    if( isset($_GET['page']) && $_GET['page'] != 'cz-loan-management-loan-edit' ){
       remove_submenu_page( 'cz-loan-management', 'cz-loan-management-loan-edit' ); /** Hide Edit User Profile Page From Submenu **/
    }
    if( isset($_GET['page']) && $_GET['page'] != 'cz-loan-management-loan-view' ){
       remove_submenu_page( 'cz-loan-management', 'cz-loan-management-loan-view' ); /** Hide Edit User Profile Page From Submenu **/
    }
    if( isset($_GET['page']) && $_GET['page'] != 'cz-loan-management-add-new-duration' ){
       remove_submenu_page( 'cz-loan-management', 'cz-loan-management-add-new-duration' ); /** Hide Edit User Profile Page From Submenu **/
    }
    if( isset($_GET['page']) && $_GET['page'] != 'cz-loan-management-download-csv' ){
       remove_submenu_page( 'cz-loan-management', 'cz-loan-management-download-csv' ); /** Hide Edit User Profile Page From Submenu **/
    }
    if( isset($_GET['page']) && $_GET['page'] != 'cz-loan-management-add-new-currency' ){
       remove_submenu_page( 'cz-loan-management', 'cz-loan-management-add-new-currency' ); /** Hide Edit User Profile Page From Submenu **/
    }
    if( isset($_GET['page']) && $_GET['page'] != 'cz-loan-management-view-notification' ){
       remove_submenu_page( 'cz-loan-management', 'cz-loan-management-view-notification' ); /** Hide Edit User Profile Page From Submenu **/
    }
}
/** Close Hide Some Pages From  **/

/** Start Loan Managemnet Dashboard Page Function **/
function Cz_loan_management_dashboard_page_init()
{
    wp_enqueue_style( 'backend-pages-style',    plugins_url( 'cz-loan-management/admin/css/bootstrap.min.css' ), array() ,  date("ymd-Gis") );
    // wp_enqueue_script( 'custom_czlm_load_users', plugins_url( 'cz-loan-management/admin/js/load_user_in_dashboard.js' ), array(), date("ymd-Gis") );
   require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'admin/includes/class-cz-admin-dashboard-page.php';

   $dashboard_area = CZ_Admin_Dashboard_Class::Cz_Admin_Dashboard_function();
   echo $dashboard_area ;
  
}
/** Close Loan Management Dashboard Page Function **/

/** Start Loan Requests Page **/
function Cz_loan_management_loan_Requests_page_init(){
    wp_enqueue_style( 'backend-pages-style',    plugins_url( 'cz-loan-management/admin/css/bootstrap.min.css' ), array() ,  date("ymd-Gis") );
    wp_enqueue_script( 'cz-loan-filter-scripts',    plugins_url( 'cz-loan-management/admin/js/loan-filter-by-status.js' ), array() ,  date("ymd-Gis") );
    require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'admin/includes/class-cz-admin-loan-requests-page.php';
    $requests_page = CZ_Admin_Requests_Class::Cz_Admin_Requests_function();
    echo $requests_page ;
}
/** Close Loan Requests Page **/

/** Start Edit User Page **/
function Cz_loan_management_user_page_init(){
   
       if(!isset( $_GET['thisuser'] ) || $_GET['thisuser'] == '' || $_GET['thisuser'] == NULL ){
            $dashpage      = '?page=cz-loan-management';
            wp_redirect($dashpage);
        }else{
            $userId = sanitize_text_field( base64_decode( $_GET['thisuser'] ) );
            wp_enqueue_style( 'backend-pages-style',    plugins_url( 'cz-loan-management/admin/css/bootstrap.min.css' ), array() ,  date("ymd-Gis") );
            require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'admin/includes/class-cz-admin-edit-user.php';
            $requests_page = CZ_Admin_Edit_User_Class::Cz_Admin_Edit_User_function( $userId );
            echo $requests_page ;   
        }
  
}
/** Close Edit User Page **/

/** Start Edit Loan Page **/
function Cz_loan_management_loan_edit_page_init(){
   
       if(!isset( $_GET['edit_loan'] ) || $_GET['edit_loan'] == '' || $_GET['edit_loan'] == NULL ){
            $loanlistpage      = '?page=cz-requests_page_init';
            wp_redirect($loanlistpage);
        }else{
            $edit_thisLoan = sanitize_text_field( base64_decode( $_GET['edit_loan'] ) );
            wp_enqueue_style( 'backend-pages-style',    plugins_url( 'cz-loan-management/admin/css/bootstrap.min.css' ), array() ,  date("ymd-Gis") );
            require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'admin/includes/class-cz-admin-edit-loan.php';
            $edit_loan = CZ_Admin_Edit_Loan_Class::Cz_Admin_Edit_Loan_function( $edit_thisLoan );
            echo $edit_loan ;   
        }
  
}
/** Close Edit Loan Page **/

/** Start View Loan Page **/
function Cz_loan_management_loan_view_page_init(){
   
   if(!isset( $_GET['view_loan'] ) || $_GET['view_loan'] == '' || $_GET['view_loan'] == NULL ){
        $loanlistpage      = '?page=cz-requests_page_init';
        wp_redirect($loanlistpage);
    }else{
        $view_loan_id = sanitize_text_field( base64_decode( $_GET['view_loan'] ) );
        wp_enqueue_style( 'backend-pages-bootstrap-style',    plugins_url( 'cz-loan-management/admin/css/bootstrap.min.css' ), array() ,  date("ymd-Gis") );
         wp_enqueue_style( 'backend-pages-style',    plugins_url( 'cz-loan-management/admin/css/class-cz-backend-main-style.css' ), array() ,  date("ymd-Gis") );
        wp_enqueue_script( 'icons-script',    plugins_url( 'cz-loan-management/admin/js/icons.js' ), array() ,  date("ymd-Gis") );
        wp_enqueue_script( 'class-cz-admin-custom-script',    plugins_url( 'cz-loan-management/admin/js/class-cz-admin-custom-js.js' ), array() ,  date("ymd-Gis") );
        require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'admin/includes/class-cz-admin-view-loan.php';
        $view_loan = CZ_Admin_View_Loan_Class::Cz_Admin_View_Loan_function( $view_loan_id );
        echo $view_loan ;
    }
  
}
/** Close View Loan Page **/

/** Start Admin Chat Function with Users **/
function Cz_loan_management_loan_admin_chat_init() {
     wp_enqueue_style( 'backend-pages-bootstrap-style', plugins_url( 'cz-loan-management/admin/css/bootstrap.min.css' ), array() ,  date("ymd-Gis") );
      wp_enqueue_style( 'fronttend-pagdes-style', plugins_url('cz-loan-management') . '/public/css/class-cz-frontend-main-style.css?time='.time() );
      wp_enqueue_style( 'backend-pagdes-style', plugins_url('cz-loan-management') . '/admin/css/class-cz-backend-main-style.css?time='.time() );
      wp_enqueue_script( 'class-cz-admin-chat-script',    plugins_url( 'cz-loan-management/public/js/admin-chat.js' ), array() ,  date("ymd-Gis") );
     require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'admin/includes/class-cz-admin-view-chat.php';
     $chat_view = CZ_Admin_Chat_Class::Cz_Admin_Chat_function();
     echo $chat_view ;
}
/** Close Admin Chat Function with Users **/

/** Start Add Details Function For Loan Management **/
function Cz_loan_management_loan_admin_add_details_init(){
    wp_enqueue_style( 'backend-pages-bootstrap-style',    plugins_url( 'cz-loan-management/admin/css/bootstrap.min.css' ), array() ,  date("ymd-Gis") );
    wp_enqueue_style( 'backend-pagdes-style', plugins_url('cz-loan-management') . '/admin/css/class-cz-backend-main-style.css?time='.time() );
    wp_enqueue_script( 'add-and-update-details-js', plugins_url( 'cz-loan-management/admin/js/class-cz-add-and-update-details.js?time='.time() ) );
    wp_enqueue_script( 'class-cz-admin-custom-script',    plugins_url( 'cz-loan-management/admin/js/class-cz-admin-custom-js.js' ), array() ,  date("ymd-Gis") );
    require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'admin/includes/class-cz-admin-view-details.php';
    $details_view = CZ_Admin_Add_Details_Class::Cz_Admin_Add_Details_function();
    echo $details_view ;
}
/** Close Add Details Function For Loan Management **/

/** Start Add New Loan Period Function **/
function Cz_loan_management_loan_admin_add_new_duration_init(){

    wp_enqueue_style( 'backend-pages-bootstrap-style',    plugins_url( 'cz-loan-management/admin/css/bootstrap.min.css' ), array() ,  date("ymd-Gis") );
    wp_enqueue_style( 'backend-pagdes-style', plugins_url('cz-loan-management') . '/admin/css/class-cz-backend-main-style.css?time='.time() );
    wp_enqueue_script( 'form-validate-jquery-js', plugins_url('cz-loan-management') . '/public/js/jquery.validate.min.js?time='.time() );
    wp_enqueue_script( 'add-and-update-details-js', plugins_url( 'cz-loan-management/admin/js/add-and-update-details.js?time='.time() ) );
    require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'admin/includes/class-cz-admin-add-new-period.php';
    $add_period_page_view = CZ_Admin_Add_New_Period_Class::Cz_Admin_Add_New_Period_function();
    echo $add_period_page_view;
}
/** Close Add New Loan Period Function **/

/** Start Function For Admin To Download CSV File Of Loans For Marketing **/
function Cz_loan_management_loan_admin_download_csv_init(){

    global $wpdb;
    $ispublish        = 'publish';
    $selectedPostloan = 'loans';
    $getLoans         = $wpdb->get_results($wpdb->prepare("SELECT DISTINCT * FROM ".$wpdb->prefix."posts as posts WHERE posts.post_type = '".$selectedPostloan."'", $selectedPostloan ), ARRAY_A);
    $dataCSV = array();
    $dataCSV[0] = "Loan Title,Loan Amount,Payable Amount,Loan EMI,EMI (%),Require Date,Currency,Loan Period (in months),Loan Status";
    $i = 1;
    foreach ($getLoans as $oneLoan) {
        $loanAmount = get_post_meta($oneLoan['ID'] , 'loan_amount' , false);
        $fullAmount = get_post_meta($oneLoan['ID'] , 'loan_amount_total' , false);
        $loanEmi    = get_post_meta($oneLoan['ID'] , 'loan_emi_per_month' , false);
        $percentage = get_post_meta($oneLoan['ID'] , 'loan_percentage' , false);
        $loan_date  = get_post_meta($oneLoan['ID'] , 'loan_date' , false);
        $currency   = get_post_meta($oneLoan['ID'] , 'loan_currency' , false);
        $period     = get_post_meta($oneLoan['ID'] , 'loan_period' , false);
        $loanStatus = get_post_meta($oneLoan['ID'] , 'loan_status' , false);
        $dataCSV[$i]   = ucfirst($oneLoan["post_title"]).','.$loanAmount[0].','.$fullAmount[0].','.$loanEmi[0].','.$percentage[0].'%,'.date($loan_date[0]).','.$currency[0].','.$period[0].' months, '.ucfirst( $loanStatus[0] );
        $i++;
    }
    ob_end_clean();
    $dataforCSV = fopen('php://output', 'wb');
    foreach ( $dataCSV as $line ) {
        
        $val = explode(",", $line);
        fputcsv($dataforCSV, $val);
    }
    fclose($dataforCSV);
    $csvName = 'cz-download-loan-list-for-marketing'.date("ymd-Gis").'.csv';
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="'.$csvName.'"');
    exit();
}
/** Close Function For Admin To Download CSV File Of Loans For Marketing **/

/**  Start Function For Admin To Change Currency Status **/
function Cz_loan_management_loan_admin_currencies_init(){
    wp_enqueue_style( 'backend-pages-bootstrap-style',    plugins_url( 'cz-loan-management/admin/css/bootstrap.min.css' ), array() ,  date("ymd-Gis") );
    wp_enqueue_style( 'backend-pagdes-style', plugins_url('cz-loan-management') . '/admin/css/class-cz-backend-main-style.css?time='.time() );
    wp_enqueue_script( 'class-cz-admin-custom-script',    plugins_url( 'cz-loan-management/admin/js/class-cz-admin-custom-js.js' ), array() ,  date("ymd-Gis") );
    require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'admin/includes/class-cz-admin-view-currencies.php';
    $currencies_view = CZ_Admin_View_Currencies_Class::Cz_Admin_View_Currencies_function();
    echo $currencies_view ;
}
function Cz_loan_management_loan_admin_setting(){
    wp_enqueue_style( 'backend-pages-bootstrap-style',    plugins_url( 'cz-loan-management/admin/css/bootstrap.min.css' ), array() ,  date("ymd-Gis") );
    wp_enqueue_style( 'backend-pagdes-style', plugins_url('cz-loan-management') . '/admin/css/class-cz-backend-main-style.css?time='.time() );
    wp_enqueue_script( 'class-cz-admin-custom-script',    plugins_url( 'cz-loan-management/admin/js/class-cz-admin-custom-js.js' ), array() ,  date("ymd-Gis") );
    require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'admin/includes/class-cz-admin-view-setting.php';
    $currencies_view = CZ_Admin_View_Setting_Class::Cz_Admin_View_Setting_function();
    echo $currencies_view ;
}
/** Close Function For Admin To Change Currency Status **/

/** Start Add New Currency From Admin Function **/
function Cz_loan_management_loan_admin_add_new_currency_init(){

    wp_enqueue_style( 'backend-pages-bootstrap-style',    plugins_url( 'cz-loan-management/admin/css/bootstrap.min.css' ), array() ,  date("ymd-Gis") );
    wp_enqueue_style( 'backend-pagdes-style', plugins_url('cz-loan-management') . '/admin/css/class-cz-backend-main-style.css?time='.time() );
    wp_enqueue_script( 'form-validate-jquery-js', plugins_url('cz-loan-management') . '/public/js/jquery.validate.min.js?time='.time() );
    wp_enqueue_script( 'class-cz-admin-custom-script',    plugins_url( 'cz-loan-management/admin/js/class-cz-admin-custom-js.js' ), array() ,  date("ymd-Gis") );
    require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'admin/includes/class-cz-admin-add-new-currency.php';
    $add_currency_page_view = CZ_Admin_Add_New_Currency_Class::Cz_Admin_Add_New_Currency_function();
    echo $add_currency_page_view;
}
/** Close Add New Currency From Admin Function **/

/** Start Notification Page Functon For Admin **/
function Cz_loan_management_loan_admin_notifications_init(){
    wp_enqueue_style( 'backend-pages-bootstrap-style',    plugins_url( 'cz-loan-management/admin/css/bootstrap.min.css' ), array() ,  date("ymd-Gis") );
    wp_enqueue_style( 'backend-pagdes-style', plugins_url('cz-loan-management') . '/admin/css/class-cz-backend-main-style.css?time='.time() );
    //wp_enqueue_script( 'class-cz-admin-custom-script',    plugins_url( 'cz-loan-management/assets/js/class-cz-admin-custom-js.js' ), array() ,  date("ymd-Gis") );
    require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'admin/includes/class-cz-admin-notifications.php';
    $notifications_page = CZ_Admin_Notifications_Class::Cz_Admin_Notifications_function();
    echo $notifications_page;
}

/** Close Notification Page Functon For Admin **/

/** Start Function Admin View Notification **/
function Cz_loan_management_loan_admin_view_notification_init(){
    if(!isset( $_GET['notification-is'] ) || $_GET['notification-is'] == '' || $_GET['notification-is'] == NULL ){
        $notifications_page = '?page=cz-loan-management-admin-notifications';
        wp_redirect($notifications_page);
    }else{
        $view_notification_id = sanitize_text_field( base64_decode( $_GET['notification-is'] ) );
        wp_enqueue_style( 'backend-pages-bootstrap-style',    plugins_url( 'cz-loan-management/admin/css/bootstrap.min.css' ), array() ,  date("ymd-Gis") );
         wp_enqueue_style( 'backend-pages-style',    plugins_url( 'cz-loan-management/admin/css/class-cz-backend-main-style.css' ), array() ,  date("ymd-Gis") );
        require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'admin/includes/class-cz-admin-view-notification.php';
        $view_notification = CZ_Admin_View_Notification_Class::Cz_Admin_View_Notification_function( $view_notification_id );
        echo $view_notification ;
    }
}
/** Close Function Admin View Notification **/

/** Start Function For Main Div Create For Pages **/
function Cz_loan_management_shortcode_wrapper(
        $function,
        $atts = array(),
        $wrapper = array(
            'class'=> 'cz-loan-management',
            'before' => null,
            'after'=> null,
        )
    ){
        
        echo empty( $wrapper['before'] ) ? '<div class="' . esc_attr( $wrapper['class'] ) . '">' : $wrapper['before'];
        call_user_func( $function, $atts );
        echo empty( $wrapper['after'] ) ? '</div>' : $wrapper['after'];
        return ;
}
/** Close Function For Main Div Create For Pages **/

/** Start Function For Register Page **/
if ( ! is_admin() ) {
  add_shortcode( 'cz_loan_management_register' , 'Cz_loan_management_register_function' );
  function Cz_loan_management_register_function($pagedata){
    /** Add Register Template File **/
    if(is_user_logged_in()){
      wp_redirect( site_url().'/cz-profile');
    }else{
        $pagedata = isset($pagedata) ? $pagedata : array(); // Add isset check here
      require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'public/pages-templates/class-cz-shortcode-register.php';
      return Cz_loan_management_shortcode_wrapper( array( 'Cz_loan_management_shortcode_register', 'output' ), $pagedata );
    }
  }
}
/** Close Function For Register Page **/

/** Start Function For Login Page **/
if ( ! is_admin() ) {
  add_shortcode( 'cz_loan_management_login' ,'Cz_loan_management_login_function');
  function Cz_loan_management_login_function($pagedata){
    if ( is_user_logged_in()) { /** Redirect If User Never Logged In **/ 
      wp_redirect(site_url().'/cz-profile');
    }else{
    /** Add Login Template File **/
     $pagedata = isset($pagedata) ? $pagedata : array(); // Add isset check here
      require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'public/pages-templates/class-cz-shortcode-login.php';
      return Cz_loan_management_shortcode_wrapper( array( 'Cz_loan_management_shortcode_login', 'output' ), $pagedata );
      }
  }
}
/** Close Function For Login Page **/

/** Start Customer`s Profile Page Function **/
if ( ! is_admin() ) {
  add_shortcode( 'cz_loan_management_profile' , 'Cz_loan_management_customer_profile_function' );
  function Cz_loan_management_customer_profile_function() {
    /** Add Profile Template File **/
    if (is_user_logged_in()) {
        require_once plugin_dir_path(Cz_loan_management_plugin_file_path()) . 'public/pages-templates/class-cz-shortcode-profile.php';

        $pagedata = isset($pagedata) ? $pagedata : array(); // Add isset check here

        return Cz_loan_management_shortcode_wrapper(array('Cz_loan_management_shortcode_profile', 'output'), $pagedata);
    } else {
        wp_redirect(site_url() . '/cz-login');
    }
}
}
/** Close Customer`s Profile Page Function **/

/** Start Customer`s Profile Page Function **/
if ( ! is_admin() ) {
  add_shortcode( 'cz_loan_management_new_loan' , 'Cz_loan_management_customer_new_loan_function' );
  function Cz_loan_management_customer_new_loan_function(){
      /** Add Profile Template File **/
      wp_enqueue_script( 'czlm-admin-custom-script-loan',    plugins_url( 'cz-loan-management/admin/js/class-cz-admin-custom-js.js' ), array() ,  date("ymd-Gis") );
      $pagedata = isset($pagedata) ? $pagedata : array(); // Add isset check here
      require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'public/pages-templates/class-cz-shortcode-new-loan.php';
      return Cz_loan_management_shortcode_wrapper( array( 'Cz_loan_management_Shortcode_new_loan', 'output' ), $pagedata );
  }
}
/** Close Customer`s Profile Page Function **/

/** Start function to get currencies from database **/
function Cz_loan_management_set_currencies(){

    global $wpdb ;
    $status = 'Y';
    $getAllCurrencies = $wpdb->get_results("SELECT * FROM  `".$wpdb->prefix."cz_loan_management_currencies` WHERE `status` = '".$status."' ORDER BY   `".$wpdb->prefix."cz_loan_management_currencies`.`country_name` ASC");
    $currencies = array();
    foreach ($getAllCurrencies as $oneCurrency) {
        $currencies[$oneCurrency->country_name] = $oneCurrency->currency;
    }
    return  $currencies;
}
/** Close function to get currencies from database **/

/** Start function to get loan periods from database **/
function Cz_loan_management_set_loan_periods(){

    global $wpdb ;
    $status = 'Y';
    $getAllPeriods = $wpdb->get_results("SELECT * FROM  `".$wpdb->prefix."cz_loan_management` WHERE `status` = '".$status."' ORDER BY `loan_period` ASC");
    $loan_periods = array();
    foreach ($getAllPeriods as $onePeriod) {
        $loan_periods[$onePeriod->loan_period] = $onePeriod->loan_period;
    }
    return  $loan_periods;
}
/** Close function to get loan periods from database **/

/** Start Creating A Loan Custom Post Type **/
function CZLM_crate_a_post_type_for_loans() {
// Set UI labels for Custom Post Type
    $labels = array(
        'name'                => _x( 'Loans', 'Post Type General Name', 'cz-loan-management' ),
        'singular_name'       => _x( 'Loan', 'Post Type Singular Name', 'cz-loan-management' ),
        'menu_name'           => __( 'Loans', 'cz-loan-management' ),
        'parent_item_colon'   => __( 'Parent Loan', 'cz-loan-management' ),
        'all_items'           => __( 'All Loans', 'cz-loan-management' ),
        'view_item'           => __( 'View Loan', 'cz-loan-management' ),
        'add_new_item'        => __( 'Add New Loan', 'cz-loan-management' ),
        'add_new'             => __( 'Add New', 'cz-loan-management' ),
        'edit_item'           => __( 'Edit Loan', 'cz-loan-management' ),
        'update_item'         => __( 'Update Loan', 'cz-loan-management' ),
        'search_items'        => __( 'Search Loan', 'cz-loan-management' ),
        'not_found'           => __( 'Not Found', 'cz-loan-management' ),
        'not_found_in_trash'  => __( 'Not found in Trash', 'cz-loan-management' ),
    );
    // Set other options for Custom Post Type
    $args = array(
        'label'               => __( 'loans', 'cz-loan-management' ),
        'description'         => __( 'Loan news and reviews', 'cz-loan-management' ),
        'labels'              => $labels,
        // Features this CPT supports in Post Editor
        'supports'            => array( 'title', 'editor', 'excerpt', 'author', 'revisions',  ),
        // You can associate this CPT with a taxonomy or custom taxonomy. 
        'taxonomies'          => array( 'genres' ),
        /* A hierarchical CPT is like Pages and can have
        * Parent and child items. A non-hierarchical CPT
        * is like Posts.
        */ 
        'hierarchical'        => false,
        'public'              => true,
        'show_ui'             => true,
        'show_in_menu'        => false,
        'show_in_nav_menus'   => false,
        'show_in_admin_bar'   => false,
        'menu_position'       => 5,
        'can_export'          => true,
        'has_archive'         => false,
        'exclude_from_search' => false,
        'publicly_queryable'  => true,
        'capability_type'     => 'post',
    );
    // Registering your Custom Post Type
    register_post_type( 'loans', $args );
}
/* Hook into the 'init' action so that the function
* Containing our post type registration is not 
* unnecessarily executed. 
*/
add_action( 'init', 'CZLM_crate_a_post_type_for_loans', 0 );
/** Close Creating A Loan Custom Post Type **/

/** Start Creating A Notifications Custom Post Type **/
function CZLM_crate_a_post_type_for_notifications() {
// Set UI labels for Custom Post Type
    $labels = array(
        'name'                => _x( 'Notifications', 'Post Type General Name', 'cz-loan-management' ),
        'singular_name'       => _x( 'Notification', 'Post Type Singular Name', 'cz-loan-management' ),
        'menu_name'           => __( 'Notifications', 'cz-loan-management' ),
        'parent_item_colon'   => __( 'Parent Notification', 'cz-loan-management' ),
        'all_items'           => __( 'All Notifications', 'cz-loan-management' ),
        'view_item'           => __( 'View Notification', 'cz-loan-management' ),
        'add_new_item'        => __( 'Add New Notification', 'cz-loan-management' ),
        'add_new'             => __( 'Add New', 'cz-loan-management' ),
        'edit_item'           => __( 'Edit Notification', 'cz-loan-management' ),
        'update_item'         => __( 'Update Notification', 'cz-loan-management' ),
        'search_items'        => __( 'Search Notification', 'cz-loan-management' ),
        'not_found'           => __( 'Not Found', 'cz-loan-management' ),
        'not_found_in_trash'  => __( 'Not found in Trash', 'cz-loan-management' ),
    );
    // Set other options for Custom Post Type
    $args = array(
        'label'               => __( 'loans', 'cz-loan-management' ),
        'description'         => __( 'Notification news and reviews', 'cz-loan-management' ),
        'labels'              => $labels,
        // Features this CPT supports in Post Editor
        'supports'            => array( 'title', 'editor', 'excerpt', 'author', 'revisions',  ),
        // You can associate this CPT with a taxonomy or custom taxonomy. 
        'taxonomies'          => array( 'genres' ),
        /* A hierarchical CPT is like Pages and can have
        * Parent and child items. A non-hierarchical CPT
        * is like Posts.
        */ 
        'hierarchical'        => false,
        'public'              => true,
        'show_ui'             => true,
        'show_in_menu'        => false,
        'show_in_nav_menus'   => false,
        'show_in_admin_bar'   => false,
        'menu_position'       => 5,
        'can_export'          => true,
        'has_archive'         => false,
        'exclude_from_search' => false,
        'publicly_queryable'  => true,
        'capability_type'     => 'post',
    );
    // Registering your Custom Post Type
    register_post_type( 'notifications', $args );
}
/* Hook into the 'init' action so that the function
* Containing our post type registration is not 
* unnecessarily executed. 
*/
add_action( 'init', 'CZLM_crate_a_post_type_for_notifications', 0 );
/** Close Creating A Notifications Custom Post Type **/

/** Start Creating A Messages Custom Post Type **/
function CZLM_crate_a_post_type_for_czlm_messages() {
// Set UI labels for Custom Post Type
    $labels = array(
        'name'                => _x( 'Messages', 'Post Type General Name', 'cz-loan-management' ),
        'singular_name'       => _x( 'Message', 'Post Type Singular Name', 'cz-loan-management' ),
        'menu_name'           => __( 'Messages', 'cz-loan-management' ),
        'parent_item_colon'   => __( 'Parent Message', 'cz-loan-management' ),
        'all_items'           => __( 'All Messages', 'cz-loan-management' ),
        'view_item'           => __( 'View Message', 'cz-loan-management' ),
        'add_new_item'        => __( 'Add New Message', 'cz-loan-management' ),
        'add_new'             => __( 'Add New', 'cz-loan-management' ),
        'edit_item'           => __( 'Edit Message', 'cz-loan-management' ),
        'update_item'         => __( 'Update Message', 'cz-loan-management' ),
        'search_items'        => __( 'Search Message', 'cz-loan-management' ),
        'not_found'           => __( 'Not Found', 'cz-loan-management' ),
        'not_found_in_trash'  => __( 'Not found in Trash', 'cz-loan-management' ),
    );
    // Set other options for Custom Post Type
    $args = array(
        'label'               => __( 'loans', 'cz-loan-management' ),
        'description'         => __( 'Message news and reviews', 'cz-loan-management' ),
        'labels'              => $labels,
        // Features this CPT supports in Post Editor
        'supports'            => array( 'title', 'editor', 'excerpt', 'author', 'revisions',  ),
        // You can associate this CPT with a taxonomy or custom taxonomy. 
        'taxonomies'          => array( 'genres' ),
        /* A hierarchical CPT is like Pages and can have
        * Parent and child items. A non-hierarchical CPT
        * is like Posts.
        */ 
        'hierarchical'        => false,
        'public'              => true,
        'show_ui'             => true,
        'show_in_menu'        => false,
        'show_in_nav_menus'   => false,
        'show_in_admin_bar'   => false,
        'menu_position'       => 5,
        'can_export'          => true,
        'has_archive'         => false,
        'exclude_from_search' => false,
        'publicly_queryable'  => true,
        'capability_type'     => 'post',
    );
    // Registering your Custom Post Type
    register_post_type( 'czlm_messages', $args );
}
/* Hook into the 'init' action so that the function
* Containing our post type registration is not 
* unnecessarily executed. 
*/
add_action( 'init', 'CZLM_crate_a_post_type_for_czlm_messages', 0 );
/** Close Creating A Messages Custom Post Type **/

/** Start Function For Create Automatic Notifications For Users And Admin For Next EMI Date Of A Loan In Next 3 Days Check In Every 24 Housrs **/
// create a scheduled event (if it does not exist already)
// add custom interval
function Cz_loan_management_cron_add_minute( $schedules ) {
    // Adds once every minute to the existing schedules.
    $schedules['everyminute'] = array(
        'interval' => 86400,
        'display' => __( 'Once Every Day' )
    );
    return $schedules;
}
add_filter( 'cron_schedules', 'Cz_loan_management_cron_add_minute' );

function Cz_loan_management_cronstarter_activation() {
       wp_schedule_event( time(), 'everyday', 'cz_loan_management_nofification_cron_job' );  
}

// and make sure it's called whenever WordPress loads
add_action('wp', 'Cz_loan_management_cronstarter_activation');

// hook that function onto our scheduled event:
add_action ('cz_loan_management_nofification_cron_job', 'CZLM_cron_for_emi_notifications'); 

//create your function, that runs on cron

function CZLM_cron_for_emi_notifications() {

    global $wpdb;

    $adminEmail       = get_option( 'admin_email' );
    $siteUser         = get_user_by('email' , $adminEmail);
    $siteUserId       = $siteUser->ID ;
    $selectedPostloan = 'loans';
    $ispublish        = 'publish';
    $currentDate      = date('Y-m-d');



    $results = $wpdb->get_results($wpdb->prepare( "SELECT DISTINCT * FROM ".$wpdb->prefix."posts,".$wpdb->prefix."postmeta WHERE ".$wpdb->prefix."postmeta.meta_key = 'loan_emi_dates' AND ".$wpdb->prefix."postmeta.meta_value >= '".$currentDate."' AND ".$wpdb->prefix."postmeta.meta_value <= DATE_ADD('".$currentDate."', INTERVAL 3 DAY) AND ".$wpdb->prefix."posts.post_type = '".$selectedPostloan."' AND ".$wpdb->prefix."posts.post_status = '".$ispublish."' AND ".$wpdb->prefix."posts.ID = ".$wpdb->prefix."postmeta.post_id", $selectedPostloan ), ARRAY_A);

    foreach ($results as $oneloan) {

        $loanID      = sanitize_text_field( $oneloan['ID'] );
        $loan_link   = get_permalink( $loanID );
        $is_approved = get_post_meta($loanID, 'loan_is_approve' , false);
        if($is_approved[0] == 'yes' AND !empty($is_approved[0]) AND $is_approved[0] != NULL){

            $details    = $oneloan['post_content'];
            $notifyUser = sanitize_text_field( $oneloan['post_author'] );
            $username   = get_post_meta($loanID, 'czlm_fullname' , false);
            $emiDate    = get_post_meta($loanID, 'loan_date' , false);
            $emidates   = get_post_meta($loanID, 'loan_emi_dates' , false);
            $arrayEmis  = explode(",", $emidates[0]);
            // for each day in the month
            for ($i=1; $i<= 3; $i++) {
             $checkDate = date('Y-m-d', strtotime('+'.$i.' days', strtotime($currentDate)));
             if(in_array($checkDate,  $arrayEmis )){
              $emiDateIs = $checkDate;
             }
            }
            $titleUser  = 'To notify you for next EMI date of your loan is '.$emiDateIs;
            $titleAdmin = 'To notify '.$username[0].'for next EMI date of  her loan is '.$emiDateIs;

            $notificationId = wp_insert_post(array( 
                                        'post_title' => $titleUser, 
                                        'post_type'=>'notifications', 
                                        'post_author' => $notifyUser, 
                                        'post_content'=> $details,
                                        'post_status'=> 'publish'
                                     )
                                );
            if(!empty($notificationId)){
                update_post_meta($notificationId , 'notification_link' , $loan_link);
                update_post_meta($notificationId , 'notification_for' , $notifyUser);
            }

            $notifyAdmin = wp_insert_post(array( 
                                        'post_title' => $titleAdmin, 
                                        'post_type'=>'notifications', 
                                        'post_author' => $notifyUser, 
                                        'post_content'=> $details,
                                        'post_status'=> 'publish'
                                     )
                                );
            if(!empty($notifyAdmin)){
                update_post_meta($notifyAdmin , 'notification_link' , $loan_link);
                update_post_meta($notifyAdmin , 'notification_for' , $siteUserId);
            }
        }

     }

}
/** Close Function For Create Automatic Notifications For Users And Admin For Next EMI Date Of A Loan In Next 3 Days Check In Every 24 Housrs **/

// Admin footer modification
  
$myPages = array("cz-loan-management", "cz-requests_page_init", "cz-loan-management-user-edit", "cz-loan-management-loan-edit","cz-loan-management-loan-view","cz-loan-management-admin-chat","cz-loan-management-admin-notifications","cz-loan-management-view-notification","cz-loan-management-add-details","cz-loan-management-add-currency","cz-loan-management-add-new-currency","cz-loan-management-add-new-duration");
if (isset($_GET['page']) && in_array($_GET['page'], $myPages)) {
    function remove_footer_admin() {
        echo '<div class="cz-loan-management-footer-content"><p style="color:green;">Please refresh permalink if something went wrong! </p><span id="footer-thankyou">Developed by <a href="http://www.contriverz.com" target="_blank" style="text-decoration: none;">Team Contriverz</a></span>. If you want to appreciate our work please <a href="http://www.contriverz.com" target="_blank" style="text-decoration: none;">Donate</a></div>';
    }
  add_filter('admin_footer_text', 'remove_footer_admin');
}
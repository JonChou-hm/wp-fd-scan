<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $current_user,$wpdb,$wppmfunction;
$proj_id = isset($_POST['proj_id']) ? intval(sanitize_text_field(wp_unslash($_POST['proj_id']))) : 0 ;
$current_project_id = isset($_POST['project_id']) ? intval(sanitize_text_field(wp_unslash($_POST['project_id']))) : 0 ;
$orderby_prio_sql = (sanitize_sql_orderby( "name" ));
$cu_id = absint($current_user->ID);
$wppm_rich_text_editor = get_option('wppm_rich_text_editor');
$wppm_toolbar_actions = get_option('wppm_toolbar_actions');
$priorities = $wpdb->get_results( $wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_task_priorities ORDER BY %s",$orderby_prio_sql) );
$wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
$wppm_create_tasks_coworkers_permission = get_option('wppm_allow_coworkers_create_task');
if($current_user->has_cap('manage_options') || $wppm_current_user_capability=='wppm_admin'){
    $orderby_proj_sql = (sanitize_sql_orderby( "project_name" ));
    $query = ("SELECT * FROM {$wpdb->prefix}wppm_project ORDER BY $orderby_proj_sql");
    $where = "";
}else{
    $orderby_proj_sql = (sanitize_sql_orderby( "project_name" ));
    $query = ("SELECT Proj.*
              FROM {$wpdb->prefix}wppm_project AS Proj
              Left join {$wpdb->prefix}wppm_project_meta proj_meta ON Proj.id = proj_meta.project_id
              Left join {$wpdb->prefix}wppm_project_users proj_users ON Proj.id = proj_users.proj_id
              ");
    if($wppm_create_tasks_coworkers_permission!=1){          
        $where =  " where ((FIND_IN_SET('$current_user->ID',Proj.users) AND proj_users.role_id=1) OR (Proj.id = proj_meta.project_id AND proj_meta.meta_key='public_project' AND proj_meta.meta_value=1) OR (Proj.created_by='$cu_id')) Group by Proj.id ORDER BY '$orderby_proj_sql'";
    }else{
        $where =  " where ((FIND_IN_SET('$current_user->ID',Proj.users)) OR (Proj.id = proj_meta.project_id AND proj_meta.meta_key='public_project' AND proj_meta.meta_value=1) OR (Proj.created_by='$cu_id')) Group by Proj.id ORDER BY '$orderby_proj_sql'";
    }
}
$query = apply_filters("wppm_projects_list_in_create_task_query",$query);
$where = apply_filters("wppm_projects_list_in_create_task_query_where",$where);
$query.= $where;
$projects = $wpdb->get_results($query);
// No project to add the task to: explain the next step instead of showing a form with an empty project list.
if ( empty( $projects ) && apply_filters( 'wppm_show_add_task_no_project_notice', true ) ) {
    include WPPM_ABSPATH . 'includes/admin/tasks/wppm_add_task_no_project.php';
    return;
}
$start_date="";
$end_date="";
// Opened by clicking a day in the Calendar view: that day is the start and end date.
$wppm_new_task_date = isset($_POST['wppm_task_date']) ? sanitize_text_field(wp_unslash($_POST['wppm_task_date'])) : '';
if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $wppm_new_task_date ) ) {
    $start_date = $wppm_new_task_date;
    $end_date   = $wppm_new_task_date;
}
$wppm_task_list_view = get_option('wppm_default_task_list_view');
$wppm_default_task_date = get_option('wppm_default_task_date');
$wppm_task_fillter = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_task");
$flag = false;
if(!empty($wppm_task_fillter)){
    foreach($wppm_task_fillter as $key_filter=>$val_filter){
        $val_array = (array) $val_filter;
        $tusers =  $val_array['users'];
        $tusers_arr = explode(',',$tusers);
        $tproject_id = $val_array['project'];
        if(!empty($tusers) && in_array($current_user->ID,$tusers_arr)){
            $project_user_role = $wpdb->get_var( $wpdb->prepare( "SELECT role_id FROM {$wpdb->prefix}wppm_project_users WHERE proj_id = %d AND user_id = %d",$tproject_id,$cu_id));
            $tproject_id = absint( $tproject_id );
            $project_users = $wpdb->get_var( $wpdb->prepare( "SELECT users FROM {$wpdb->prefix}wppm_project WHERE id = %d",$tproject_id));
            $project_users_arr = explode(',',(string)$project_users);
            if((!empty($project_user_role)) && ($project_user_role == 1) && in_array($current_user->ID,$project_users_arr)){
                $flag= true;
                break;
            }
        }
    }
}
$cu_id = absint( $cu_id );
$project_creator = $wpdb->get_var( $wpdb->prepare( "SELECT created_by FROM {$wpdb->prefix}wppm_project WHERE created_by = %d",$cu_id ));
// Opened from a Kanban column "+": that column's status is used for the new task.
$wppm_new_task_status = isset($_POST['wppm_task_status']) ? absint(wp_unslash($_POST['wppm_task_status'])) : 0;
$wppm_new_task_status_row = $wppm_new_task_status ? $wpdb->get_row( $wpdb->prepare( "SELECT id, name, bg_color, color FROM {$wpdb->prefix}wppm_task_statuses WHERE id = %d", $wppm_new_task_status ) ) : null;
?>
<form class='wppm_add_new_task wppm_bootstrap wppm-anp-shell wppm-ant-shell' id="wppm_add_new_task" method="post">
    <div class="wppm_headers wppm-anp-header">
        <div class="wppm-anp-header-title">
            <span class="wppm-heading-inline">
                <?php echo esc_html_e('Create Task','taskbuilder');?>
            </span>
            <span class="wppm-anp-header-subtitle"><?php echo esc_html__('Add a task, schedule it and assign members.','taskbuilder'); ?>
                <?php if ( $wppm_new_task_status_row ) { ?>
                    <span class="wppm-ant-status-note"><?php echo esc_html__('Status:','taskbuilder'); ?>
                        <span class="wppm_td_task_status" style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600;background-color:<?php echo esc_attr($wppm_new_task_status_row->bg_color); ?>;color:<?php echo esc_attr($wppm_new_task_status_row->color); ?>;"><?php echo esc_html($wppm_new_task_status_row->name); ?></span>
                    </span>
                <?php } ?>
            </span>
        </div>
        <div class="wppm-ant-header-actions">
            <?php
            // Same header as Create Project: one "Back to Tasks" button (to wherever the form was opened from).
            // $style is still built and filtered for add-ons hooked to wppm_after_add_new_task_button.
            $style = "display:none;";
            if($proj_id==0){
                if($current_user->has_cap('manage_options') || $wppmfunction->has_permission('add_new_task',0) || ($flag==true) || ($project_creator!="")){
                    $style = "display:inline;";
                }
                $style = apply_filters('wppm_add_new_task_btn_style',$style);
            }
            $tstyle = "";
            if(!empty($current_project_id)){
                $task_list_function = "wppm_back_to_project_tasks(".absint($current_project_id).")";
            }elseif($proj_id==0){
                $task_list_function = "wppm_get_task_list()";
                // Add-ons (e.g. Calendar) can hide the button.
                $tstyle = apply_filters('wppm_task_list_btn_style',"display:inline-flex;");
            }else{
                $task_list_function = "wppm_get_project_tasks(".absint($proj_id).")";
            }
            ?>
            <button type="button" class="wppm-add-new-btn secondary wppm-task-list-btn" id="wppm_task_list_btn" title="<?php echo esc_attr__('Back to Tasks','taskbuilder'); ?>" onclick="<?php echo esc_attr($task_list_function); ?>"<?php echo $tstyle ? ' style="'.esc_attr($tstyle).'"' : ''; ?>>
                <span class="wppm-pl-btn-icon"><span class="dashicons dashicons-arrow-left-alt2"></span></span>
                <span><?php echo esc_html_e('Back to Tasks','taskbuilder');?></span>
            </button>
            <?php do_action('wppm_after_add_new_task_button',$style);?>
        </div>
    </div>
    <div class="wppm-anp-layout">
    <div id='wppm_task_frm_field_container' class="wppm-anp-card wppm-anp-main">
        <div class="wppm-anp-card-head">
            <span class="wppm-anp-card-icon dashicons dashicons-clipboard" aria-hidden="true"></span>
            <div>
                <h3 class="wppm-anp-card-title"><?php echo esc_html__('Task details','taskbuilder'); ?></h3>
                <p class="wppm-anp-card-desc"><?php echo esc_html__('Name the task, pick its project and describe the work.','taskbuilder'); ?></p>
            </div>
        </div>
        <?php if ( class_exists( 'WPPM_AI' ) ) { WPPM_AI::quick_add_bar(); } ?>
        <div class="wppm-anp-field">
            <label class="wppm-anp-label" for="wppm_task_name"><span class="dashicons dashicons-admin-page"></span><?php echo esc_html_e('Task Name','taskbuilder');?><span class="wppm-anp-required">*</span></label>
            <input name="name" class="form-control wppm-anp-input wppm-anp-input-lg" id="wppm_task_name" type="text" value="" size="40" aria-required="true" placeholder="<?php echo esc_attr__('e.g. Design the landing page','taskbuilder'); ?>">
        </div>
        <div class="wppm-anp-field wppm_project_autocomplete_container">
            <label class="wppm-anp-label" for="wppm_task_project"><span class="dashicons dashicons-portfolio"></span><?php echo esc_html_e('Project','taskbuilder');?></label>
                <select searchable="search here" onchange="wppm_select_project()" class="form-control" size="40" name="wppm_task_project" id="wppm_task_project">
                    <?php 
                        if($current_project_id != 0){
                            $current_project_name = $wpdb->get_var( $wpdb->prepare( "SELECT project_name FROM {$wpdb->prefix}wppm_project WHERE id = %d",$current_project_id));
                            if($current_project_id && $current_project_name){
                                echo '<option value="'.esc_attr($current_project_id).'" selected="selected">'.esc_html($current_project_name).'</option>';
                            }
                        }
                        else{
                            if(!empty($projects)){
                                foreach($projects as $proj) { 
                                    $project_id = esc_sql($proj->id);
                                    if($current_user->has_cap('manage_options') || $wppmfunction->has_permission('add_new_task',0) || $wppm_current_user_capability=='wppm_admin'){
                                        ?>
                                        <option value="<?php echo esc_attr($proj->id)?>"><?php echo esc_html($proj->project_name);?></option><?php
                                    }
                                    else{
                                        $project_id = absint( $project_id );
                                        $cu_id      = absint( $cu_id );
                                        $project_user_role = $wpdb->get_var( $wpdb->prepare("SELECT role_id FROM {$wpdb->prefix}wppm_project_users WHERE proj_id = %d AND user_id = %d",$project_id, $cu_id));
                                        $project_users = $proj->users;
                                        $project_users_arr = explode(',',(string)$project_users);
                                        $project_creator_id = $wpdb->get_var( $wpdb->prepare( "SELECT created_by FROM {$wpdb->prefix}wppm_project WHERE created_by = %d AND id = %d",$cu_id,$project_id ));
                                        if(((!empty($project_user_role)) && ($project_user_role == 1) && in_array($current_user->ID,$project_users_arr)) || ($project_creator_id!="")){
                                            ?>
                                            <option value="<?php echo esc_attr($proj->id)?>"><?php echo esc_html($proj->project_name);?></option>
                                    <?php } 
                                    } 
                                } 
                            }
                        }?>
                </select>
        </div>
        <div class="wppm-anp-field">
            <div class="wppm-ai-desc-head">
            <label class="wppm-anp-label" for="wppm_task_description"><span class="dashicons dashicons-edit"></span><?php echo esc_html_e('Description','taskbuilder');?></label>
            <?php if ( class_exists( 'WPPM_AI' ) ) { WPPM_AI::description_button( 'wppm_task_description', 'wppm_task_name', 0, '#wppm_task_project' ); } ?>
            </div>
            <textarea id="wppm_task_description" name="wppm_task_description" class="wppm-anp-textarea">
            </textarea>
        </div>
        <div class="wppm-anp-addons">
        <?php do_action('wppm_after_task_fields_in_new_task_form');?>
        </div>
        <?php /* Buttons inside the Task details card, same as Create Project */ ?>
        <div class="wppm-anp-footer wppm_frm_submit">
            <button type="submit" class="wppm-submit-btn" id="wppm-submit-task-btn" onclick="wppm_create_task(event)"><span class="dashicons dashicons-yes"></span><?php echo esc_html_e('Add Task','taskbuilder');?></button>
            <?php if($proj_id==0){ ?>
                <button type="button" class="wppm_reset_btn" id="wppm_submit_task_reset_btn" onclick="wppm_add_new_task()"><?php echo esc_html_e('Reset Form','taskbuilder');?></button>
            <?php } else {?>
                <button type="button" class="wppm_reset_btn" id="wppm_submit_task_reset_btn" onclick="wppm_create_project_task(<?php echo esc_attr($proj_id) ?>)"><?php echo esc_html_e('Reset Form','taskbuilder');?></button>
            <?php } ?>
            <span class="wppm-anp-footer-note"><span class="wppm-anp-required">*</span> <?php echo esc_html__('Required','taskbuilder'); ?></span>
            <input type="hidden" name="action" value="wppm_create_task" />
            <?php if ( $wppm_new_task_status_row ) { ?>
            <input type="hidden" name="wppm_task_status" value="<?php echo (int) $wppm_new_task_status_row->id; ?>" />
            <?php } ?>
        </div>
    </div>
    <aside class="wppm-anp-side">
        <?php if($wppm_default_task_date==1){ ?>
        <div class="wppm-anp-card wppm-anp-side-card">
            <h3 class="wppm-anp-side-title"><span class="dashicons dashicons-calendar-alt"></span><?php echo esc_html__('Schedule','taskbuilder'); ?></h3>
            <div class="wppm-anp-field">
                <label class="wppm-anp-label" for="wppm_task_start_date"><?php echo esc_html_e('Start date','taskbuilder');?></label>
                <div class="wppm-anp-input-icon"><span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>
                    <?php $start_date = apply_filters( 'wppm_add_new_task_start_date',$start_date); ?>
                    <input name="wppm_task_start_date" class="form-control wppm-anp-input" id="wppm_task_start_date" type="text" value="<?php echo esc_attr( $start_date ); ?>" size="40" aria-required="true" autocomplete="off" placeholder="<?php echo esc_attr__('Select date','taskbuilder'); ?>">
                </div>
            </div>
            <div class="wppm-anp-field">
                <label class="wppm-anp-label" for="wppm_task_end_date"><?php echo esc_html_e('End date','taskbuilder');?></label>
                <div class="wppm-anp-input-icon"><span class="dashicons dashicons-flag" aria-hidden="true"></span>
                    <?php $end_date = apply_filters( 'wppm_add_new_task_end_date',$end_date); ?>
                    <input name="wppm_task_end_date" id="wppm_task_end_date" class="form-control wppm-anp-input" type="text" value="<?php echo esc_attr( $end_date ); ?>" size="40" aria-required="true" autocomplete="off" placeholder="<?php echo esc_attr__('Select date','taskbuilder'); ?>">
                </div>
            </div>
        </div>
        <?php } ?>
        <div class="wppm-anp-card wppm-anp-side-card">
            <h3 class="wppm-anp-side-title"><span class="dashicons dashicons-groups"></span><?php echo esc_html__('Priority & members','taskbuilder'); ?></h3>
            <div class="wppm-anp-field">
                <label class="wppm-anp-label" for="wppm_create_task_priority"><?php echo esc_html_e('Priority','taskbuilder');?></label>
                <select id="wppm_create_task_priority" name="wppm_create_task_priority" class="form-control wppm-anp-input">
                    <option value=""></option><?php 
                    if(!empty($priorities)){
                        foreach ($priorities as $priority){
                            echo '<option value="'.esc_attr($priority->id).'">'.esc_html(stripcslashes($priority->name)).'</option>';
                        }
                    }
                    ?>
                </select>
            </div>
            <div class="wppm-anp-field">
                <label class="wppm-anp-label" for="wppm_assign_task_users_input"><?php echo esc_html_e('Task Members','taskbuilder');?></label>
                <div class="wppm-anp-input-icon"><span class="dashicons dashicons-search" aria-hidden="true"></span>
                <input id="wppm_assign_task_users_input" class="form-control wppm-anp-input wppm_assign_task_users ui-autocomplete-input" name="wppm_assign_task_users" type="text" autocomplete="off" placeholder="<?php echo esc_attr__('Search User...','taskbuilder');?>">
                </div>
            </div>
            <div id="wppm_display_task_users" class="wppm-ant-members">
                <ui class="wppm_filter_display_users_container"></ui>
            </div>
        </div>
    </aside>
    </div>
</form>
<script>
jQuery( document ).ready( function( jQuery ) {
    wppm_select_project();
    jQuery("#wppm_task_start_date").flatpickr({
        enableTime: true,
        dateFormat: "Y-m-d H:i",
    });
    jQuery("#wppm_task_end_date").flatpickr({
        enableTime: true,
        dateFormat: "Y-m-d H:i"
        //minDate: startdate
    });<?php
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
        selector:'#wppm_task_description',
        body_id: 'wppm_task_description',
        directionality : '<?php //echo 'rtl'; ?>',
        menubar: false,
        statusbar: false,
        height : '200',
        width  : '100%', 
        plugins: [
            'lists link image directionality paste textcolor'
        ],
        image_advtab: true,
        toolbar: '<?php echo esc_js(  $toolbar  ); ?>', 
        branding: false,
        autoresize_bottom_margin: 20,
        browser_spellcheck : true,
        relative_urls : false,
        remove_script_host : false,
        paste_as_text: true,
        convert_urls : true,
        setup: function (editor) {
        }
        });
    <?php } ?>
    jQuery("input[name='wppm_assign_task_users']").keypress(function(e) {
        //Enter key
        if (e.which == 13) {
            return false;
        }
    });
    jQuery( ".wppm_assign_task_users" ).autocomplete({
        minLength: 0,
        appendTo: jQuery('.wppm_assign_task_users').parent(),
        source: function( request, response ) {
            var term = request.term;
            request = {
                action: 'wppm_filter_autocomplete',
                term : term,
                field : 'task_users_by_project_name',
                proj_id : jQuery('#wppm_task_project').val()
            }
            jQuery.getJSON( wppm_admin.ajax_url, request, function( data, status, xhr ) {
                response(data);
            });
        },
        select: function (event, ui) {
            var html_str = '<li class="wppm_filter_display_element" style="list-style: none">'
                                +'<div class="flex-container">'
                                    +'<div class="wppm_filter_display_text">'
                                        +ui.item.label
                                        +'<input type="hidden" name="user_names[]" value="'+ui.item.user_id+'">'
                                    +'</div>'
                                    +'<div class="wppm_filter_display_remove" onclick="wppm_remove_user(this);"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/cross.svg'); ?>" alt="delete"></div>'
                                +'</div>'
                            +'</li>';
            jQuery('#wppm_display_task_users .wppm_filter_display_users_container').append(html_str);
            jQuery(this).val(''); return false;
        }
    }).focus(function() {
        jQuery(this).autocomplete("search", "");
    });
});

jQuery('#wppm_task_project option:eq(0)').prop('selected',true);
jQuery('#wppm_task_project').select2();
jQuery("#wppm_add_new_task").on("submit", function (e) {
    e.preventDefault();
    location.reload();
});

function wppm_remove_user(e){
  jQuery(e).parent().parent().remove();
}

function wppm_select_project(){
  jQuery('.wppm_filter_display_element').hide();
  <?php do_action('wppm_display_cf_by_project',$proj_id) ?>
}

function wppm_create_task(e){
    if(!jQuery('#wppm_task_name').val()){
        alert("<?php echo esc_js(__('Task title is required','taskbuilder'))?>");
        e.preventDefault();
        return false;
    }
    <?php //do_action('wppm_create_task_js_function'); ?>
    var dataform = new FormData(jQuery('#wppm_add_new_task')[0]);
     //var validationResult = true;
     var validation = {
        isValid: true
    };
    jQuery(document).trigger('wppm_create_task_js_function', [
        dataform,
        validation
    ]);

    if(!validation.isValid){
        e.preventDefault();
        return false;
    }
    var is_tinymce = (typeof tinyMCE != "undefined") && tinyMCE.activeEditor && !tinyMCE.activeEditor.isHidden();
    var description = is_tinymce && tinymce.get('wppm_task_description') ? tinyMCE.get('wppm_task_description').getContent() : jQuery('#wppm_task_description').val().trim();
    dataform.append('wppm_task_description', description);
    jQuery('#wppm_task_container').html(wppm_admin.loading_html);
    jQuery(document).trigger('wppm_create_task_dataform', [dataform]);
    <?php //do_action('wppm_create_task_dataform'); ?>
    jQuery.ajax({
        url: wppm_admin.ajax_url,
        type: 'POST',
        data: dataform,
        processData: false,
        contentType: false
    }) .done(function (response_str) {
   <?php if($current_project_id != 0){ ?>
            wppm_back_to_project_tasks(<?php echo (int)$current_project_id; ?>);
<?php } elseif($wppm_task_list_view == 1){ ?>
            wppm_get_task_list();
<?php } elseif($wppm_task_list_view == 0){ ?>
            wppm_display_grid_view();
<?php } ?>
    });
}
</script>
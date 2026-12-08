<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
global $wpdb,$wppmfunction,$current_user;
$wppm_users_role = get_option('wppm_user_role');
$wppm_project_time = get_option('wppm_project_time');
$wppm_default_project_date = get_option('wppm_default_project_date');
$wppm_public_projects_permission = get_option('wppm_public_projects_permission');
$orderby_sql       = sanitize_sql_orderby("name");
$sql = "SELECT * FROM {$wpdb->prefix}wppm_project_categories ORDER BY {$orderby_sql}";
$categories = $wpdb->get_results($sql);
$wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
$wppm_rich_text_editor = get_option('wppm_rich_text_editor');
$wppm_toolbar_actions = get_option('wppm_toolbar_actions');
$wppm_can_create_project = ( $current_user->ID && $current_user->has_cap('wppm_admin') ) || $current_user->has_cap('manage_options') || ( $current_user->ID && $current_user->has_cap('wppm_manager') );
$wppm_can_create_project = apply_filters( 'wppm_can_create_project', $wppm_can_create_project, $current_user->ID );
if (!$wppm_can_create_project) {
	exit;
}
?>
<form class='wppm_add_new_project wppm_bootstrap wppm-anp-shell' id="wppm_add_new_project" method="post">
    <div class="wppm-anp-header">
        <div class="wppm-anp-header-title">
            <?php /* Same "‹ Project List" back link as the project overview header */ ?>
            <span class="wppm-anp-back" id="wppm_project_list" role="button" tabindex="0" title="<?php echo esc_attr__('Project List','taskbuilder'); ?>" onclick="wppm_get_project_list()" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();wppm_get_project_list();}"><span class="dashicons dashicons-arrow-left-alt2"></span><span><?php echo esc_html_e('Project List','taskbuilder');?></span></span>
            <span class="wppm-heading-inline"><?php echo esc_html_e('Create Project','taskbuilder');?></span>
            <span class="wppm-anp-header-subtitle"><?php echo esc_html_e('Set up a new project and assign your team.','taskbuilder');?></span>
        </div>
    </div>
    <div class="wppm-anp-layout">
    <div id='wppm_frm_field_container' class="wppm-anp-card wppm-anp-main">
        <div class="wppm-anp-card-head">
            <span class="wppm-anp-card-icon dashicons dashicons-portfolio" aria-hidden="true"></span>
            <div>
                <h3 class="wppm-anp-card-title"><?php echo esc_html__('Project details','taskbuilder'); ?></h3>
                <p class="wppm-anp-card-desc"><?php echo esc_html__('Give the project a clear name and describe what it should achieve.','taskbuilder'); ?></p>
            </div>
        </div>
        <div class="wppm-anp-field">
            <label class="wppm-anp-label" for="wppm_project_name"><span class="dashicons dashicons-admin-page"></span><?php echo esc_html_e('Name','taskbuilder'); ?><span class="wppm-anp-required">*</span></label>
            <input name="name" class="form-control wppm-anp-input wppm-anp-input-lg" id="wppm_project_name" type="text" size="40" placeholder="<?php echo esc_attr__('e.g. Website Redesign','taskbuilder'); ?>" aria-required="true">
        </div>
        <div class="wppm-anp-field">
            <div class="wppm-ai-desc-head">
            <label class="wppm-anp-label" for="wppm_proj_description"><span class="dashicons dashicons-edit"></span><?php echo esc_html_e('Description','taskbuilder'); ?></label>
            <?php if ( class_exists( 'WPPM_AI' ) ) { WPPM_AI::description_button( 'wppm_proj_description', 'wppm_project_name', 0, '', 'project', 0 ); } ?>
            </div>
            <textarea id="wppm_proj_description" name="wppm_proj_description" class="wppm-anp-textarea"></textarea>
        </div>
        <div class="wppm-anp-addons">
        <?php do_action('wppm_after_project_fields_in_new_project_form');?>
        </div>
        <div class="wppm-anp-footer">
            <button type="submit" class="wppm-submit-btn" id="wppm-submit-proj-btn" onclick="wppm_create_project(event)"><span class="dashicons dashicons-yes"></span><?php echo esc_html_e('Add Project','taskbuilder'); ?></button>
            <button type="button" class="wppm_reset_btn" id="wppm_submit_proj_reset_btn" onclick="wppm_add_new_project()"><?php echo esc_html_e('Reset Form','taskbuilder') ?></button>
            <span class="wppm-anp-footer-note"><span class="wppm-anp-required">*</span> <?php echo esc_html__('Required','taskbuilder'); ?></span>
            <input type="hidden" name="action" value="wppm_create_project" />
            <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_create_project' ) ); ?>">
        </div>
    </div>
    <aside class="wppm-anp-side">
        <?php if($wppm_default_project_date==1){ ?>
        <div class="wppm-anp-card wppm-anp-side-card">
            <h3 class="wppm-anp-side-title"><span class="dashicons dashicons-calendar-alt"></span><?php echo esc_html__('Schedule','taskbuilder'); ?></h3>
            <div class="wppm-anp-field">
                <label class="wppm-anp-label" for="wppm_start_date"><?php echo esc_html_e('Start date','taskbuilder'); ?></label>
                <div class="wppm-anp-input-icon"><span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>
                <input name="wppm_start_date" class="form-control wppm-anp-input" id="wppm_start_date" type="text" value="" size="40" aria-required="true" autocomplete="off" placeholder="<?php echo esc_attr__('Select date','taskbuilder'); ?>">
                </div>
            </div>
            <div class="wppm-anp-field">
                <label class="wppm-anp-label" for="wppm_end_date"><?php echo esc_html_e('End date','taskbuilder'); ?></label>
                <div class="wppm-anp-input-icon"><span class="dashicons dashicons-flag" aria-hidden="true"></span>
                <input name="wppm_end_date" id="wppm_end_date" class="form-control wppm-anp-input" type="text" value="" size="40" aria-required="true" autocomplete="off" placeholder="<?php echo esc_attr__('Select date','taskbuilder'); ?>">
                </div>
            </div>
        </div>
        <?php } ?>
        <div class="wppm-anp-card wppm-anp-side-card">
            <h3 class="wppm-anp-side-title"><span class="dashicons dashicons-groups"></span><?php echo esc_html__('Team & visibility','taskbuilder'); ?></h3>
            <div class="wppm-anp-field">
                <label class="wppm-anp-label" for="wppm_create_project_category"><?php echo esc_html_e('Category','taskbuilder'); ?></label>
                <select id="wppm_create_project_category" name="wppm_create_project_category" class="form-control wppm-anp-input">
                    <option value=""></option><?php
                    if(!empty($categories)){
                        foreach ($categories as $category){
                            echo '<option value="'.esc_attr($category->id).'">'.esc_html(stripcslashes($category->name)).'</option>';
                        }
                    }
                    ?>
                </select>
            </div>
            <div class="wppm-anp-field">
                <label class="wppm-anp-label" for="wppm_assigned_user_input"><?php echo esc_html_e('Assign User','taskbuilder'); ?></label>
                <div class="wppm-anp-input-icon"><span class="dashicons dashicons-search" aria-hidden="true"></span>
                <input id="wppm_assigned_user_input" class="form-control wppm-anp-input wppm_assign_users ui-autocomplete-input" name="wppm_assigned_user" type="text" autocomplete="off" placeholder="<?php echo esc_attr__('Search User...','taskbuilder');?>">
                </div>
            </div>
            <div id="wppm_display_users" class="wppm-anp-users-list">
                <ui class="wppm_filter_display_users_container"></ui>
            </div>
            <?php if( $wppm_public_projects_permission==1) { ?>
            <div id="wppm_public_projects_permission" class="wppm-anp-field wppm-anp-public">
                <label class="wppm-anp-toggle-row" id="wppm_public_project_label">
                    <input type="checkbox" name="wppm_public_project" class="wppm-anp-toggle-input" />
                    <span class="wppm-anp-toggle-track"><span class="wppm-anp-toggle-thumb"></span></span>
                    <span class="wppm-anp-toggle-text"><?php echo esc_html_e('Make Project Public','taskbuilder'); ?></span>
                </label>
                <p class="wppm-anp-hint"><?php echo esc_html__('Public projects are visible to everyone, not only assigned users.','taskbuilder'); ?></p>
            </div>
            <?php } ?>
        </div>
    </aside>
    </div>
</form>
<script>
jQuery( document ).ready( function( jQuery ) {
    jQuery("#wppm_start_date").flatpickr({
        enableTime: <?php echo ($wppm_project_time == 1) ? 'true' : 'false' ?>,
        dateFormat: "Y-m-d <?php echo ($wppm_project_time == 1) ? 'H:i': '' ?>"
    });
    jQuery("#wppm_end_date").flatpickr({
        enableTime: <?php echo ($wppm_project_time==1) ? 'true' : 'false' ?>,
        dateFormat: "Y-m-d <?php echo ($wppm_project_time==1) ? 'H:i': '' ?>"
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
        selector:'#wppm_proj_description',
        body_id: 'wppm_proj_description',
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
        paste_as_text: true,
        remove_script_host : false,
        convert_urls : true,
        setup: function (editor) {
        }
        });
    <?php } ?>
    jQuery("input[name='wppm_assigned_user']").keypress(function(e) {
        //Enter key
        if (e.which == 13) {
            return false;
        }
    });
    jQuery( ".wppm_assign_users" ).autocomplete({
        minLength: 0, // opens on click (inside a BuddyPress group: the group's members)
        appendTo: jQuery('.wppm_assign_users').parent(),
        source: function( request, response ) {
            var term = request.term;
            request = {
                action: 'wppm_filter_autocomplete',
                term : term,
                field : 'users_name',
            }
            jQuery.getJSON( wppm_admin.ajax_url, request, function( data, status, xhr ) {
                response(data);
            });
        },
        select: function (event, ui) {
            var wppm_anp_user_id = parseInt(ui.item.user_id, 10) || 0;
            var wppm_anp_safe_label = jQuery('<div>').text(ui.item.label).html();
            var html_str = '<div id="wppm_user_container_'+wppm_anp_user_id+'" class="row wppm_user_display_container">'
								+'<div class="flex-container col-sm-3">'
									+'<span class="wppm_filter_display_text">'
										+wppm_anp_safe_label
										+'<input type="hidden" name="user_names[]" value="'+wppm_anp_user_id+'">'
									+'</span>'
								+'</div>'
								+'<div class="col-sm-3 wppm_user_role">'
										+'<select size="sm" class="form-control" id="wppm_select_user_role_'+wppm_anp_user_id+'" name="wppm_select_user_role_'+wppm_anp_user_id+'">'+
										<?php
                                        if(!empty($wppm_users_role)){
                                            foreach($wppm_users_role as $key=>$role){
                                                foreach($role as $k=>$val){
                                                    ?>'<option value="<?php echo esc_attr($key) ?>"><?php echo esc_html($role['label']) ?></option>'+<?php
                                                }
                                            }
                                        }
										?>
										'</select>'
								+'</div>'
								+'<div class="col-sm-3 wppm_delete_user_icon">'
									+'<span onclick="wppm_remove_user_from_project('+wppm_anp_user_id+');"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/trash.svg'); ?>" alt="delete"></span>'
								+'</div>'
							+'</div>';
			jQuery('#wppm_display_users .wppm_filter_display_users_container').append(html_str);
			jQuery(this).val(''); return false;
        }
    }).focus(function() {
        jQuery(this).autocomplete("search", "");
    });
});

function wppm_remove_user(e){
    jQuery(e).parent().parent().remove();
}

function wppm_create_project(e){
    e.preventDefault(); // Always prevent default

    if (!jQuery('#wppm_project_name').val()) {
        alert('Project title is required');
        return false;
    }
    var dataform = new FormData(jQuery('#wppm_add_new_project')[0]);
    var is_tinymce = (typeof tinyMCE != "undefined") && tinyMCE.activeEditor && !tinyMCE.activeEditor.isHidden();
    var description = is_tinymce && tinymce.get('wppm_proj_description') ? tinyMCE.get('wppm_proj_description').getContent() : jQuery('#wppm_proj_description').val().trim();
    dataform.append('wppm_proj_description', description);
    var validation = {
        isValid: true
    };
    jQuery(document).trigger('wppm_create_project_js_function', [
        dataform,
        validation
    ]);
    if(!validation.isValid){
        return false;
    }
    jQuery(document).trigger('wppm_create_project_dataform', [dataform]);
    jQuery('#wppm_project_container').html(wppm_admin.loading_html);
    <?php //echo do_action('wppm_create_project_dataform');?>
    jQuery.ajax({
        url: wppm_admin.ajax_url,
        type: 'POST',
        data: dataform,
        processData: false,
        contentType: false
    })
    .done(function (response_str) {
        // Open the new project's overview ("Your project is ready!"). Hooks on project creation
        // may print extra output before the JSON, so read the id leniently; fall back to the list.
        var match = String(typeof response_str === 'string' ? response_str : JSON.stringify(response_str || {})).match(/"project_id"\s*:\s*(\d+)/);
        var new_project_id = match ? parseInt(match[1], 10) : 0;
        if (new_project_id && typeof wppm_open_project === 'function') {
            wppm_open_project(new_project_id, true);
        } else {
            wppm_get_project_list();
        }
    })
    .fail(function () {
        wppm_get_project_list();
    });
}
</script>

<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}

global $wpdb,$wppmfunction,$current_user;
$task_id  = isset($_POST['task_id']) ? intval(sanitize_text_field(wp_unslash($_POST['task_id']))) : '' ;
$proj_id = isset($_POST['proj_id']) ? intval(sanitize_text_field(wp_unslash($_POST['proj_id']))) : '' ;
$current_project_id = isset($_POST['project_id']) ? intval(sanitize_text_field(wp_unslash($_POST['project_id']))) : '' ;
if (!(($current_user->ID && $current_user->has_cap('manage_options')) || $wppmfunction->has_permission('change_task_details',$task_id))) {exit;}
$task_data = $wppmfunction->get_task($task_id);
$settings = get_option("wppm-ap-modal");
$orderby_proj_sql = (sanitize_sql_orderby( "project_name" ));
$project_data = $wppmfunction->get_project(intval(sanitize_text_field($task_data['project'])));
if($current_user->has_cap('manage_options')){
    $projects = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_project ORDER BY $orderby_proj_sql");
}else{
    $sql = $wpdb->prepare(
            "SELECT Proj.*
            FROM {$wpdb->prefix}wppm_project AS Proj
            LEFT JOIN {$wpdb->prefix}wppm_project_meta AS proj_meta
                ON Proj.id = proj_meta.project_id
            WHERE FIND_IN_SET(%d, Proj.users)
                OR (proj_meta.meta_key = 'public_project' AND proj_meta.meta_value = 1)
            GROUP BY Proj.id",
            $current_user->ID
    );
// 4️⃣ Append ORDER BY (safe because we whitelisted columns)
$sql .= " ORDER BY $orderby_proj_sql";

// 5️⃣ Execute
$projects = $wpdb->get_results($sql);
}
$priority_id = sanitize_text_field($task_data['priority']);
$project_id = sanitize_text_field($task_data['project']);

$priorities = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_task_priorities");
ob_start();
?>
<?php
// Priority chips mirror the (visually hidden) select, so the submitted field is unchanged.
$wppm_etd_has_start = !empty($task_data['start_date']) && strpos((string) $task_data['start_date'], '0000-00-00') !== 0;
$wppm_etd_has_end   = !empty($task_data['end_date']) && strpos((string) $task_data['end_date'], '0000-00-00') !== 0;
?>
<form id="frm_get_edit_task_deatils" method="post" class="wppm-etd">
    <div class="wppm-etd-context">
        <span class="wppm-etd-id">#<?php echo esc_html($task_id); ?></span>
        <?php if(!empty($project_data['project_name'])){ ?>
            <span class="wppm-etd-crumb"><span class="dashicons dashicons-portfolio"></span><?php echo esc_html($project_data['project_name']); ?></span>
        <?php } ?>
    </div>
    <section class="wppm-etd-section wppm-etd-sec-details">
    <h4 class="wppm-etd-section-title"><span class="dashicons dashicons-edit" aria-hidden="true"></span><?php esc_html_e('Details','taskbuilder'); ?></h4>
    <div class="wppm-etd-field wppm-etd-title-field">
        <label class="wppm_edit_task_label" for="wppm_edit_task_label"><?php echo esc_html_e('Task','taskbuilder') ?></label>
        <input type="text" class="wppm_edit_task_label form-control" name="wppm_edit_task_label" id="wppm_edit_task_label" value="<?php echo isset($task_data['task_name']) ? esc_attr($task_data['task_name']) :"" ?>">
    </div>
    <div class="wppm-etd-field">
        <label class="wppm_edit_project_label" for="wppm_task_project"><?php esc_html_e('Project','taskbuilder') ?></label>
        <select searchable="search here" onchange="wppm_select_project()" class="form-control" size="40" name="wppm_task_project" id="wppm_task_project">
        <?php
            if(!empty($projects)){
                foreach($projects as $proj) {
                    ?>
                    <option <?php echo esc_attr($proj->id)==esc_attr($project_id) ?'selected="selected"':''?> value="<?php echo esc_attr($proj->id)?>"><?php echo esc_html($proj->project_name);?></option>
            <?php }
            } ?>
        </select>
    </div>
    </section>
    <section class="wppm-etd-section wppm-etd-sec-schedule">
    <h4 class="wppm-etd-section-title"><span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span><?php esc_html_e('Schedule','taskbuilder'); ?><span class="wppm-etd-duration" id="wppm_etd_duration" aria-live="polite"></span></h4>
    <div class="wppm-etd-grid">
        <div class="wppm-etd-field">
            <label class="wppm_edit_task_start_date" for="wppm_edit_task_start_date"><?php echo esc_html_e('Start Date','taskbuilder') ?></label>
            <div class="wppm-etd-input-icon">
                <span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>
                <input name="wppm_edit_task_start_date" class="form-control" id="wppm_edit_task_start_date" type="text" value="<?php echo isset($task_data['start_date'])? esc_attr($task_data['start_date']):""?>" size="40" aria-required="true" autocomplete="off">
            </div>
        </div>
        <div class="wppm-etd-field">
            <label class="wppm_edit_task_end_date" for="wppm_edit_task_end_date"><?php echo esc_html_e('End Date','taskbuilder') ?></label>
            <div class="wppm-etd-input-icon">
                <span class="dashicons dashicons-flag" aria-hidden="true"></span>
                <input name="wppm_edit_task_end_date" class="form-control" id="wppm_edit_task_end_date" type="text" value="<?php echo isset($task_data['end_date']) ? esc_attr($task_data['end_date']):"" ?>" size="40" aria-required="true" autocomplete="off">
            </div>
        </div>
    </div>
    </section>
    <section class="wppm-etd-section wppm-etd-sec-priority">
    <div class="wppm-etd-field">
        <label class="wppm_edit_task_priority_label" for="wppm_edit_task_priority" id="wppm_edit_task_priority_label"><?php echo esc_html_e('Task Priority','taskbuilder');?></label>
        <div class="wppm-etd-priority" role="radiogroup" aria-labelledby="wppm_edit_task_priority_label">
            <button type="button" class="wppm-etd-chip<?php echo empty($priority_id) ? ' is-active' : ''; ?>" role="radio" aria-checked="<?php echo empty($priority_id) ? 'true' : 'false'; ?>" data-value=""><?php echo esc_html_e('None','taskbuilder'); ?></button>
            <?php if(!empty($priorities)){
                foreach ( $priorities as $priority ) :
                    $wppm_etd_active = ($priority_id == $priority->id); ?>
                    <button type="button" class="wppm-etd-chip<?php echo $wppm_etd_active ? ' is-active' : ''; ?>" role="radio" aria-checked="<?php echo $wppm_etd_active ? 'true' : 'false'; ?>" data-value="<?php echo esc_attr($priority->id); ?>" style="--chip-bg:<?php echo esc_attr($priority->bg_color); ?>;--chip-fg:<?php echo esc_attr($priority->color); ?>;"><span class="wppm-etd-chip-dot"></span><?php echo esc_html($priority->name); ?></button>
            <?php endforeach;
            } ?>
        </div>
        <select class="form-control wppm-etd-sr-only" name="wppm_edit_task_priority" id="wppm_edit_task_priority" tabindex="-1" aria-hidden="true">
            <option></option>
            <?php
            if(!empty($priorities)){
                foreach ( $priorities as $priority ) :
                    $selected = $priority_id == $priority->id ? 'selected="selected"' : '';
                    echo '<option '.esc_attr($selected).' value="'.esc_attr($priority->id).'">'.esc_html($priority->name).'</option>';
                endforeach;
            }
            ?>
        </select>
    </div>
    </section>
    <section class="wppm-etd-section wppm-etd-sec-description">
    <div class="wppm-etd-field">
        <div class="wppm-ai-desc-head">
        <label class="wppm_edit_task_description_label" id="wppm_edit_task_description_label" for="wppm_edit_task_description">
            <?php echo esc_html_e('Description','taskbuilder');?>
        </label>
        <?php if ( class_exists( 'WPPM_AI' ) ) { WPPM_AI::description_button( 'wppm_edit_task_description', 'wppm_edit_task_label', (int) $task_id ); } ?>
        </div>
        <textarea id="wppm_edit_task_description" class="form-control" name="wppm_edit_task_description">
            <?php echo !empty($task_data['description']) ? wp_kses_post(wpautop($task_data['description'])) :""?>
        </textarea>
    </div>
    </section>
    <div class="wppm-etd-addons">
    <?php do_action('wppm_edit_task_details',$task_id,$project_id);?>
    </div>
    <input type="hidden" name="action" value="wppm_set_change_task_details" />
    <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr(wp_create_nonce('wppm_set_change_task_details'))?>">
    <input type="hidden" name="user_id" id="user_id" value="">
    <input type="hidden" name="task_id" value="<?php echo esc_attr($task_id) ?>" />
    <input type="hidden" name="proj_id" value="<?php echo esc_attr($proj_id) ?>" />
    <input type="hidden" name="project_id" value="<?php echo esc_attr($current_project_id) ?>" />
</form>
<style>
.select2-results__options {
    color:<?php echo esc_attr( $settings['body-text-color'])?>!important;
  }
</style>
<script>
jQuery( document ).ready( function( jQuery ) {
    wppm_select_project();
    jQuery("#wppm_edit_task_start_date").flatpickr({
        enableTime: true,
        dateFormat: "Y-m-d H:i",
        defaultDate: <?php echo $wppm_etd_has_start ? wp_json_encode(substr((string) $task_data['start_date'], 0, 16)) : '"today"'; ?>,
        onChange: wppm_etd_update_duration
    });
    jQuery("#wppm_edit_task_end_date").flatpickr({
        enableTime: true,
        dateFormat: "Y-m-d H:i",
        defaultDate: <?php echo $wppm_etd_has_end ? wp_json_encode(substr((string) $task_data['end_date'], 0, 16)) : '"today"'; ?>,
        onChange: wppm_etd_update_duration
    });
    wppm_etd_update_duration();
    // Priority chips drive the hidden priority select (the field that is actually submitted).
    jQuery("#frm_get_edit_task_deatils .wppm-etd-chip").on("click", function(){
        var $chip = jQuery(this);
        $chip.addClass("is-active").attr("aria-checked", "true")
            .siblings(".wppm-etd-chip").removeClass("is-active").attr("aria-checked", "false");
        jQuery("#wppm_edit_task_priority").val(String($chip.attr("data-value"))).trigger("change");
    }).on("keydown", function(e){
        if (e.key !== "ArrowRight" && e.key !== "ArrowLeft") { return; }
        e.preventDefault();
        var $chips = jQuery(this).parent().children(".wppm-etd-chip");
        var i = $chips.index(this) + (e.key === "ArrowRight" ? 1 : -1);
        $chips.eq((i + $chips.length) % $chips.length).trigger("focus").trigger("click");
    });
    tinymce.remove();
    tinymce.init({ 
        selector:'#wppm_edit_task_description',
        body_id: 'wppm_edit_task_description',
        directionality : '<?php //echo 'rtl'; ?>',
        menubar: false,
        statusbar: false,
        height : '200',
        width  : '100%', 
        plugins: [
            'lists link image directionality paste'
        ],
        image_advtab: true,
        toolbar: 'bold italic underline blockquote | alignleft aligncenter alignright | bullist numlist | rtl | link image',
        branding: false,
        autoresize_bottom_margin: 20,
        browser_spellcheck : true,
        relative_urls : false,
        remove_script_host : false,
        convert_urls : true,
        paste_as_text: true,
        content_style: 
        `body {
              color:<?php echo esc_attr( $settings['body-text-color'])?>!important;
            }`,
        setup: function (editor) {
        }
    });
});
// Render the options list inside the dialog: attached to <body> (the default) it sits
// under the popup's z-index and can't be seen or clicked.
jQuery('#wppm_task_project').select2({ dropdownParent: jQuery('#frm_get_edit_task_deatils') });
// Schedule chip: shows the task's length, or warns when the end date is before the start date.
function wppm_etd_update_duration(){
  var $chip = jQuery('#wppm_etd_duration');
  var parse = function(sel){
    var v = jQuery(sel).val();
    if (!v) { return null; }
    var d = new Date(v.replace(' ', 'T'));
    return isNaN(d.getTime()) ? null : d;
  };
  var start = parse('#wppm_edit_task_start_date'), end = parse('#wppm_edit_task_end_date');
  $chip.removeClass('is-error is-ok');
  if (!start || !end) { $chip.text(''); return; }
  var mins = Math.round((end - start) / 60000);
  if (mins < 0) {
    $chip.addClass('is-error').text('<?php echo esc_js(__('End date is before start date','taskbuilder')); ?>');
    return;
  }
  var days = Math.floor(mins / 1440), hours = Math.floor((mins % 1440) / 60), text;
  if (days > 0) {
    text = days + ' ' + (days === 1 ? '<?php echo esc_js(__('day','taskbuilder')); ?>' : '<?php echo esc_js(__('days','taskbuilder')); ?>');
    if (hours > 0) { text += ' ' + hours + '<?php echo esc_js(_x('h','hours abbreviation','taskbuilder')); ?>'; }
  } else if (hours > 0) {
    text = hours + ' ' + (hours === 1 ? '<?php echo esc_js(__('hour','taskbuilder')); ?>' : '<?php echo esc_js(__('hours','taskbuilder')); ?>');
  } else {
    text = '<?php echo esc_js(__('Same time','taskbuilder')); ?>';
  }
  $chip.addClass('is-ok').text(text);
}
function wppm_select_project(){
  jQuery('.wppm_filter_display_element').hide();
  <?php do_action('wppm_display_cf_by_project_in_edit_task_details') ?>
}
jQuery('#wppm_edit_project_label').select2();

</script>
<?php
$body = ob_get_clean();

ob_start();
?>
<button type="button" class="btn <?php echo ($proj_id!="0") ? 'wppm_popup_close': 'wppm_task_popup_close' ?> " onclick="<?php echo ($proj_id!=0) ? "wppm_modal_close()":"wppm_task_modal_close()"?>"><?php echo esc_html_e('Close','taskbuilder');?></button>
<button type="button" class="btn <?php echo ($proj_id!="0") ? 'wppm_popup_action': 'wppm_task_popup_action' ?> " onclick="wppm_set_change_task_details(<?php echo esc_attr($task_id)?>,<?php echo esc_attr($proj_id) ?>,<?php echo esc_attr($current_project_id) ?>);"><?php echo esc_html_e('Save','taskbuilder');?></button>
<?php
$footer = ob_get_clean();

$output = array(
  'body'   => $body,
  'footer' => $footer
);
echo wp_json_encode( $output );
?>

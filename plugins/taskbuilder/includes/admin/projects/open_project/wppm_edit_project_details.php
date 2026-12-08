<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}

global $wpdb,$wppmfunction,$current_user;
$id  = isset($_POST['id']) ? absint(sanitize_text_field(wp_unslash($_POST['id']))) : '' ;
$id = absint($id);
$project = $wpdb->get_results( $wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_project where id = %d", $id) );
$project_data = $wppmfunction->get_project($id);
$wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
if (!(($current_user->ID && $current_user->has_cap('manage_options')) || $wppmfunction->has_project_permission('change_project_details',$id) || ($project_data['created_by']==$current_user->ID && $wppm_current_user_capability=='wppm_manager') || $wppm_current_user_capability=='wppm_admin')) {exit;}
$category_id = sanitize_text_field($project_data['cat_id']);
$categories = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_project_categories ORDER BY load_order ASC");
$wppm_project_time = get_option('wppm_project_time');
$settings = get_option("wppm-ap-modal");
// Keep the saved dates in the pickers (only fall back to today when a date is empty).
$wppm_epd_has_start = !empty($project_data['start_date']) && strpos((string) $project_data['start_date'], '0000-00-00') !== 0;
$wppm_epd_has_end   = !empty($project_data['end_date']) && strpos((string) $project_data['end_date'], '0000-00-00') !== 0;
$wppm_epd_date_len  = ($wppm_project_time == 1) ? 16 : 10;
ob_start();
?>
<form id="frm_get_edit_project_deatils" method="post" class="wppm-etd wppm-epd">
    <div class="wppm-etd-context">
        <span class="wppm-etd-id">#<?php echo esc_html($id); ?></span>
        <span class="wppm-etd-crumb"><span class="dashicons dashicons-portfolio" aria-hidden="true"></span><?php esc_html_e('Project','taskbuilder'); ?></span>
    </div>
    <section class="wppm-etd-section wppm-etd-sec-details">
        <h4 class="wppm-etd-section-title"><span class="dashicons dashicons-edit" aria-hidden="true"></span><?php esc_html_e('Details','taskbuilder'); ?></h4>
        <div class="wppm-etd-field wppm-etd-title-field">
            <label class="wppm_edit_project_label" for="wppm_edit_project_label"><?php echo esc_html_e('Project','taskbuilder') ?></label>
            <input type="text" class="wppm_edit_project_label form-control" name="wppm_edit_project_label" id="wppm_edit_project_label" value="<?php echo esc_attr($project_data['project_name']) ?>">
        </div>
    </section>
    <section class="wppm-etd-section wppm-etd-sec-schedule">
        <h4 class="wppm-etd-section-title"><span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span><?php esc_html_e('Schedule','taskbuilder'); ?><span class="wppm-etd-duration" id="wppm_epd_duration" aria-live="polite"></span></h4>
        <div class="wppm-etd-grid">
            <div class="wppm-etd-field">
                <label class="wppm_edit_project_start_date" for="wppm_edit_project_start_date"><?php echo esc_html_e('Start Date','taskbuilder') ?></label>
                <div class="wppm-etd-input-icon">
                    <span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>
                    <input name="wppm_edit_project_start_date" class="form-control" id="wppm_edit_project_start_date" type="text" value="<?php echo esc_attr($project_data['start_date']) ?>" size="40" aria-required="true" autocomplete="off">
                </div>
            </div>
            <div class="wppm-etd-field">
                <label class="wppm_edit_project_end_date" for="wppm_edit_project_end_date"><?php echo esc_html_e('End Date','taskbuilder') ?></label>
                <div class="wppm-etd-input-icon">
                    <span class="dashicons dashicons-flag" aria-hidden="true"></span>
                    <input name="wppm_edit_project_end_date" class="form-control" id="wppm_edit_project_end_date" type="text" value="<?php echo esc_attr($project_data['end_date']) ?>" size="40" aria-required="true" autocomplete="off">
                </div>
            </div>
        </div>
    </section>
    <section class="wppm-etd-section wppm-epd-sec-category">
        <div class="wppm-etd-field">
            <label class="wppm_edit_project_category_label" for="wppm_edit_project_category" id="wppm_edit_project_category_label"><?php esc_html_e('Project Category','taskbuilder');?></label>
            <?php // Category chips mirror the (visually hidden) select, so the submitted field is unchanged. ?>
            <div class="wppm-etd-priority wppm-epd-category" role="radiogroup" aria-labelledby="wppm_edit_project_category_label">
                <button type="button" class="wppm-etd-chip<?php echo empty($category_id) ? ' is-active' : ''; ?>" role="radio" aria-checked="<?php echo empty($category_id) ? 'true' : 'false'; ?>" data-value=""><?php esc_html_e('None','taskbuilder'); ?></button>
                <?php if(!empty($categories)){
                    foreach ( $categories as $category ) :
                        $wppm_epd_active = ($category_id == $category->id); ?>
                        <button type="button" class="wppm-etd-chip<?php echo $wppm_epd_active ? ' is-active' : ''; ?>" role="radio" aria-checked="<?php echo $wppm_epd_active ? 'true' : 'false'; ?>" data-value="<?php echo esc_attr($category->id); ?>"><span class="dashicons dashicons-category" aria-hidden="true"></span><?php echo esc_html($category->name); ?></button>
                <?php endforeach;
                } ?>
            </div>
            <select class="form-control wppm-etd-sr-only" name="wppm_edit_project_category" id="wppm_edit_project_category" tabindex="-1" aria-hidden="true">
                <option></option>
                <?php
                if(!empty($categories)){
                    foreach ( $categories as $category ) :
                        $selected = $category_id == $category->id ? 'selected="selected"' : '';
                        echo '<option '.esc_attr($selected).' value="'.esc_attr($category->id).'">'.esc_html($category->name).'</option>';
                    endforeach;
                }
                ?>
            </select>
        </div>
    </section>
    <section class="wppm-etd-section wppm-etd-sec-description">
        <div class="wppm-etd-field">
            <div class="wppm-ai-desc-head">
            <label class="wppm_edit_project_description_label" id="wppm_edit_project_description_label" for="wppm_edit_project_description">
                <?php esc_html_e('Description','taskbuilder');?>
            </label>
            <?php if ( class_exists( 'WPPM_AI' ) ) { WPPM_AI::description_button( 'wppm_edit_project_description', 'wppm_edit_project_label', 0, '', 'project', (int) $id ); } ?>
            </div>
            <textarea id="wppm_edit_project_description" class="form-control" name="wppm_edit_project_description">
                <?php echo !empty($project_data['description']) ? wp_kses_post(wpautop($project_data['description'])) : ''; ?>
            </textarea>
        </div>
    </section>
    <div class="wppm-etd-addons">
    <?php do_action('wppm_edit_project_details',$id);?>
    </div>
    <input type="hidden" name="action" value="wppm_set_change_project_details" />
    <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_change_project_details' ) ); ?>">
    <input type="hidden" name="project_id" value="<?php echo (esc_attr($id)) ?>" />
</form>
<script>
jQuery( document ).ready( function( jQuery ) {

    jQuery("#wppm_edit_project_start_date").flatpickr({
        enableTime: <?php echo ($wppm_project_time == 1) ? 'true' : 'false' ?>,
        dateFormat: "Y-m-d<?php echo ($wppm_project_time == 1) ? ' H:i': '' ?>",
        defaultDate: <?php echo $wppm_epd_has_start ? wp_json_encode(substr((string) $project_data['start_date'], 0, $wppm_epd_date_len)) : '"today"'; ?>,
        onChange: wppm_epd_update_duration
    });
    jQuery("#wppm_edit_project_end_date").flatpickr({
        enableTime: <?php echo ($wppm_project_time==1) ? 'true' : 'false' ?>,
        dateFormat: "Y-m-d<?php echo ($wppm_project_time==1) ? ' H:i': '' ?>",
        defaultDate: <?php echo $wppm_epd_has_end ? wp_json_encode(substr((string) $project_data['end_date'], 0, $wppm_epd_date_len)) : '"today"'; ?>,
        onChange: wppm_epd_update_duration
    });
    wppm_epd_update_duration();
    // Category chips drive the hidden category select (the field that is actually submitted).
    jQuery("#frm_get_edit_project_deatils .wppm-epd-category .wppm-etd-chip").on("click", function(){
        var $chip = jQuery(this);
        $chip.addClass("is-active").attr("aria-checked", "true")
            .siblings(".wppm-etd-chip").removeClass("is-active").attr("aria-checked", "false");
        jQuery("#wppm_edit_project_category").val(String($chip.attr("data-value"))).trigger("change");
    }).on("keydown", function(e){
        if (e.key !== "ArrowRight" && e.key !== "ArrowLeft") { return; }
        e.preventDefault();
        var $chips = jQuery(this).parent().children(".wppm-etd-chip");
        var i = $chips.index(this) + (e.key === "ArrowRight" ? 1 : -1);
        $chips.eq((i + $chips.length) % $chips.length).trigger("focus").trigger("click");
    });
    tinymce.remove();
    tinymce.init({
        selector:'#wppm_edit_project_description',
        body_id: 'wppm_edit_project_description',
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
// Schedule chip: shows the project's length, or warns when the end date is before the start date.
function wppm_epd_update_duration(){
  var $chip = jQuery('#wppm_epd_duration');
  var parse = function(sel){
    var v = String(jQuery(sel).val() == null ? "" : jQuery(sel).val()).trim();
    if (!v) { return null; }
    var d = new Date(v.replace(' ', 'T'));
    return isNaN(d.getTime()) ? null : d;
  };
  var start = parse('#wppm_edit_project_start_date'), end = parse('#wppm_edit_project_end_date');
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
    text = '<?php echo esc_js(__('Same day','taskbuilder')); ?>';
  }
  $chip.addClass('is-ok').text(text);
}
</script>
<?php
$body = ob_get_clean();

ob_start();
?>
<button type="button" class="btn wppm_popup_close" onclick="wppm_modal_close();"><?php echo esc_html_e('Close','taskbuilder');?></button>
<button type="button" class="btn wppm_popup_action" onclick="wppm_set_change_project_details(<?php echo esc_attr($id)?>);"><?php echo esc_html_e('Save','taskbuilder');?></button>
<?php
$footer = ob_get_clean();

$output = array(
  'body'   => $body,
  'footer' => $footer
);
echo wp_json_encode($output);
?>

<?php
/**
 * Shared SaaS-style status picker used by the Change Status dialogs
 * (single/bulk, task/project).
 *
 * Expects, from the including file:
 *   $wppm_cs_statuses  array of status rows (id, name, color, bg_color)
 *   $wppm_cs_name      name attribute of the native <select> submitted with the form
 *   $wppm_cs_label     field label
 *   $wppm_cs_current   currently saved status id, or '' when there is none (bulk)
 *   $wppm_cs_note      optional helper line shown under the label
 *   $wppm_cs_search_placeholder, $wppm_cs_empty_text, $wppm_cs_default_color
 *                      optional; let non-status lists (e.g. categories) reuse the picker
 *
 * The native <select> is kept (visually hidden) so the submitted data, field name
 * and any add-on hooks reading it behave exactly as before.
 */
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
$wppm_cs_statuses = !empty($wppm_cs_statuses) ? $wppm_cs_statuses : array();
$wppm_cs_current  = isset($wppm_cs_current) ? (string) $wppm_cs_current : '';
$wppm_cs_note     = isset($wppm_cs_note) ? $wppm_cs_note : '';
$wppm_cs_search_placeholder = isset($wppm_cs_search_placeholder) ? $wppm_cs_search_placeholder : __('Search status...','taskbuilder');
$wppm_cs_empty_text         = isset($wppm_cs_empty_text) ? $wppm_cs_empty_text : __('No matching status','taskbuilder');
$wppm_cs_default_color      = isset($wppm_cs_default_color) ? $wppm_cs_default_color : '#94a3b8';
// Same option the native select shows selected: the saved status, else the first one.
$wppm_cs_selected = $wppm_cs_current;
if ( $wppm_cs_selected === '' && !empty($wppm_cs_statuses) ) {
  $wppm_cs_selected = (string) $wppm_cs_statuses[0]->id;
}
$wppm_cs_uid = 'wppm_cs_' . wp_rand(1000, 999999);
?>
<div class="form-group wppm-cs">
  <div class="wppm-cs-head">
    <label class="wppm-cs-label" id="<?php echo esc_attr($wppm_cs_uid); ?>_label" for="<?php echo esc_attr($wppm_cs_uid); ?>"><?php echo esc_html($wppm_cs_label); ?></label>
    <?php if ( $wppm_cs_note !== '' ) : ?>
      <p class="wppm-cs-note"><?php echo esc_html($wppm_cs_note); ?></p>
    <?php endif; ?>
  </div>
  <?php if ( count($wppm_cs_statuses) > 6 ) : ?>
    <div class="wppm-cs-search">
      <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
      <input type="text" autocomplete="off" placeholder="<?php echo esc_attr($wppm_cs_search_placeholder); ?>" oninput="wppm_cs_filter(this);" />
    </div>
  <?php endif; ?>
  <div class="wppm-cs-list" role="radiogroup" aria-labelledby="<?php echo esc_attr($wppm_cs_uid); ?>_label">
    <?php
    foreach ( $wppm_cs_statuses as $status ) :
      $is_active  = ( (string) $status->id === $wppm_cs_selected );
      $is_current = ( $wppm_cs_current !== '' && (string) $status->id === $wppm_cs_current );
      $dot_color  = !empty($status->bg_color) ? $status->bg_color : $wppm_cs_default_color;
      ?>
      <div class="wppm-cs-option<?php echo $is_active ? ' is-active' : ''; ?>"
        role="radio" tabindex="<?php echo $is_active ? '0' : '-1'; ?>"
        aria-checked="<?php echo $is_active ? 'true' : 'false'; ?>"
        data-value="<?php echo esc_attr($status->id); ?>"
        data-name="<?php echo esc_attr(strtolower($status->name)); ?>"
        style="--cs-color:<?php echo esc_attr($dot_color); ?>;"
        onclick="wppm_cs_select(this);" onkeydown="wppm_cs_keydown(event,this);">
        <span class="wppm-cs-dot" aria-hidden="true"></span>
        <span class="wppm-cs-name"><?php echo esc_html($status->name); ?></span>
        <?php if ( $is_current ) : ?>
          <span class="wppm-cs-current"><?php echo esc_html__('Current','taskbuilder'); ?></span>
        <?php endif; ?>
        <span class="wppm-cs-check" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span>
      </div>
    <?php endforeach; ?>
    <p class="wppm-cs-empty"><?php echo esc_html($wppm_cs_empty_text); ?></p>
  </div>
  <select class="form-control wppm-cs-native" id="<?php echo esc_attr($wppm_cs_uid); ?>" name="<?php echo esc_attr($wppm_cs_name); ?>" tabindex="-1" aria-hidden="true">
    <?php
    foreach ( $wppm_cs_statuses as $status ) :
      echo '<option '.( (string) $status->id === $wppm_cs_selected ? 'selected="selected" ' : '' ).'value="'.esc_attr($status->id).'">'.esc_html($status->name).'</option>';
    endforeach;
    ?>
  </select>
</div>

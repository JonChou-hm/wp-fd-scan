<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

?>
<div id="evqra-tab-visibility" class="evqra-settings-tab">
    <div class="evqra-editor-intro">
        <div class="evqra-editor-intro-icon" aria-hidden="true">
            <span class="dashicons dashicons-visibility"></span>
        </div>
        <div>
            <h3><?php esc_html_e('Visibility & visitor notes', 'eventqora'); ?></h3>
            <p><?php esc_html_e('Choose where this event appears and add any important information for visitors.', 'eventqora'); ?></p>
        </div>
    </div>

    <div class="evqra-field-row">
        <label class="evqra-label">
            <input type="checkbox" name="evqra_hide_on_calendar" value="1" <?php checked($meta('_evqra_hide_on_calendar'), '1'); ?> />
            <?php esc_html_e('Hide on frontend calendar', 'eventqora'); ?>
        </label>
    </div>

    <div class="evqra-field-row">
        <label class="evqra-label">
            <input type="checkbox" name="evqra_hide_on_widget" value="1" <?php checked($meta('_evqra_hide_on_widget'), '1'); ?> />
            <?php esc_html_e('Hide on calendar widget', 'eventqora'); ?>
        </label>
    </div>

    <div class="evqra-field-row">
        <label class="evqra-label" for="evqra_event_note"><?php esc_html_e('Note to Visitors:', 'eventqora'); ?></label>
        <div class="evqra-field">
            <textarea name="evqra_event_note" id="evqra_event_note" rows="3"><?php echo esc_textarea(get_post_meta($post->ID, '_evqra_event_note', true)); ?></textarea>
        </div>
    </div>
</div>

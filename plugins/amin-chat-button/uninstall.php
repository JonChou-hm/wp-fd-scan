<?php
/**
 * Removes the plugin settings when the plugin is deleted.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/**
 * Delete every option the plugin stores for the current site.
 */
function amin_chat_button_delete_options() {
    $options = array(
        'amin_chat_button_plugin_enabled',
        'amin_chat_button_plugin_enabled_together',
        'amin_chat_button_plugin_phone',
        'amin_chat_button_plugin_phone_en',
        'amin_chat_button_plugin_phone_tr',
        'amin_chat_button_plugin_phone_link',
        'amin_chat_button_plugin_phone_link_en',
        'amin_chat_button_plugin_phone_link_tr',
        'amin_chat_button_plugin_text',
        'amin_chat_button_plugin_text_en',
        'amin_chat_button_plugin_text_en_loc',
        'amin_chat_button_plugin_text_tr',
        'amin_chat_button_plugin_text_tr_loc',
        'amin_chat_button_plugin_position',
        'amin_chat_button_tag_select',
        'amin_chat_button_msg_select',
        'amin_chat_button_plugin_target_id',
        'amin_chat_button_plugin_gtag_report',
        'amin_chat_button_plugin_yametrik_id',
        'amin_chat_button_plugin_yametrik_account',
        'amin_chat_button_plugin_prohibited_urls',
        'amin_chat_button_plugin_pulsation',
    );

    foreach ($options as $option) {
        delete_option($option);
    }
}

if (is_multisite()) {
    $amin_chat_button_site_ids = get_sites(array('fields' => 'ids', 'number' => 0));
    foreach ($amin_chat_button_site_ids as $amin_chat_button_site_id) {
        switch_to_blog($amin_chat_button_site_id);
        amin_chat_button_delete_options();
        restore_current_blog();
    }
} else {
    amin_chat_button_delete_options();
}

<?php  
if ( ! defined('ABSPATH') ) {
    exit;
}

// Register settings with sanitization
register_setting(
    'contpo_contact_group',   // Setting group name
    'contpo_contact_name',     // Option name
    'sanitize_text_field'      // Sanitize callback function
);

register_setting(
    'contpo_contact_group', 
    'contpo_contact_phone', 
    'sanitize_text_field'
);

register_setting(
    'contpo_contact_group', 
    'contpo_contact_email', 
    'sanitize_email'
);

register_setting(
    'contpo_contact_group', 
    'contpo_contact_address', 
    'sanitize_text_field'
);

register_setting(
    'contpo_contact_group', 
    'contpo_contact_website', 
    'esc_url_raw'
);

register_setting(
    'contpo_contact_group', 
    'contpo_contact_position', 
    'sanitize_text_field'
);

register_setting(
    'contpo_contact_group', 
    'contpo_button_color', 
    'sanitize_hex_color'
);

register_setting(
    'contpo_contact_group', 
    'contpo_button_text_color', 
    'sanitize_hex_color'
);

register_setting(
    'contpo_contact_group', 
    'contpo_close_button_color', 
    'sanitize_hex_color'
);

register_setting(
    'contpo_contact_group', 
    'contpo_close_button_text_color', 
    'sanitize_hex_color'
);

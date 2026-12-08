<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function imTextP2POptionPage() {

    $options = get_option( 'imtextp2p_options' );

    if ( isset( $_POST['form_submit'] ) ) {



        // Nonce verification FIRST before any $_POST access
        check_admin_referer( 'imtextp2p_save_settings', 'imtextp2p_nonce' );

        /*General and View Options*/
        if ( array_key_exists( 'im_chat_box_title', $_POST ) && ! empty( $_POST['im_chat_box_title'] ) ) {
            $options['im_chat_box_title'] = sanitize_text_field( wp_unslash( $_POST['im_chat_box_title'] ) );
        } else {
            $options['im_chat_box_title'] = 'Text Us!';
        }

        if ( array_key_exists( 'im_chat_box_title_background_color', $_POST ) && ! empty( $_POST['im_chat_box_title_background_color'] ) ) {
            $options['im_chat_box_title_background_color'] = sanitize_text_field( wp_unslash( $_POST['im_chat_box_title_background_color'] ) );
        } else {
            $options['im_chat_box_title_background_color'] = '#3c17f7';
        }

        if ( array_key_exists( 'im_chat_box_title_text_color', $_POST ) && ! empty( $_POST['im_chat_box_title_text_color'] ) ) {
            $options['im_chat_box_title_text_color'] = sanitize_text_field( wp_unslash( $_POST['im_chat_box_title_text_color'] ) );
        } else {
            $options['im_chat_box_title_text_color'] = '#FFFFFF';
        }

        if ( array_key_exists( 'im_chat_box_title_font_size', $_POST ) && ! empty( $_POST['im_chat_box_title_font_size'] ) ) {
            $options['im_chat_box_title_font_size'] = sanitize_text_field( wp_unslash( $_POST['im_chat_box_title_font_size'] ) );
        } else {
            $options['im_chat_box_title_font_size'] = '16';
        }

        // Bubble girl settings
        if ( array_key_exists( 'im_chat_bubble_girl_image_url', $_POST ) && ! empty( $_POST['im_chat_bubble_girl_image_url'] ) ) {
            $options['im_chat_bubble_girl_image_url'] = esc_url_raw( wp_unslash( $_POST['im_chat_bubble_girl_image_url'] ) );
        } else {
            $options['im_chat_bubble_girl_image_url'] = '';
        }

        if ( array_key_exists( 'im_chat_bubble_girl_message', $_POST ) && ! empty( $_POST['im_chat_bubble_girl_message'] ) ) {
            $options['im_chat_bubble_girl_message'] = sanitize_text_field( wp_unslash( $_POST['im_chat_bubble_girl_message'] ) );
        } else {
            $options['im_chat_bubble_girl_message'] = 'Hi there, have a question? Text us here!';
        }

        if ( array_key_exists( 'im_chat_bubble_girl_background_color', $_POST ) && ! empty( $_POST['im_chat_bubble_girl_background_color'] ) ) {
            $options['im_chat_bubble_girl_background_color'] = sanitize_text_field( wp_unslash( $_POST['im_chat_bubble_girl_background_color'] ) );
        } else {
            $options['im_chat_bubble_girl_background_color'] = '#ffffff';
        }

        if ( array_key_exists( 'im_chat_bubble_girl_text_color', $_POST ) && ! empty( $_POST['im_chat_bubble_girl_text_color'] ) ) {
            $options['im_chat_bubble_girl_text_color'] = sanitize_text_field( wp_unslash( $_POST['im_chat_bubble_girl_text_color'] ) );
        } else {
            $options['im_chat_bubble_girl_text_color'] = '#333333';
        }

        if ( array_key_exists( 'im_chat_bubble_girl_text_font_size', $_POST ) && ! empty( $_POST['im_chat_bubble_girl_text_font_size'] ) ) {
            $options['im_chat_bubble_girl_text_font_size'] = sanitize_text_field( wp_unslash( $_POST['im_chat_bubble_girl_text_font_size'] ) );
        } else {
            $options['im_chat_bubble_girl_text_font_size'] = '16';
        }

        // Welcome message settings
        if ( array_key_exists( 'im_chat_welcome_message', $_POST ) && ! empty( $_POST['im_chat_welcome_message'] ) ) {
            $options['im_chat_welcome_message'] = sanitize_text_field( wp_unslash( $_POST['im_chat_welcome_message'] ) );
        } else {
            $options['im_chat_welcome_message'] = 'Enter your information below and our team will text you shortly.';
        }

        if ( array_key_exists( 'im_chat_welcome_message_background_color', $_POST ) && ! empty( $_POST['im_chat_welcome_message_background_color'] ) ) {
            $options['im_chat_welcome_message_background_color'] = sanitize_text_field( wp_unslash( $_POST['im_chat_welcome_message_background_color'] ) );
        } else {
            $options['im_chat_welcome_message_background_color'] = '#e4e9f0';
        }

        if ( array_key_exists( 'im_chat_welcome_message_text_color', $_POST ) && ! empty( $_POST['im_chat_welcome_message_text_color'] ) ) {
            $options['im_chat_welcome_message_text_color'] = sanitize_text_field( wp_unslash( $_POST['im_chat_welcome_message_text_color'] ) );
        } else {
            $options['im_chat_welcome_message_text_color'] = '#333333';
        }

        if ( array_key_exists( 'im_chat_welcome_message_text_font_size', $_POST ) && ! empty( $_POST['im_chat_welcome_message_text_font_size'] ) ) {
            $options['im_chat_welcome_message_text_font_size'] = sanitize_text_field( wp_unslash( $_POST['im_chat_welcome_message_text_font_size'] ) );
        } else {
            $options['im_chat_welcome_message_text_font_size'] = '14';
        }

        // Thank you settings
        if ( array_key_exists( 'im_chat_thankyou_message', $_POST ) && ! empty( $_POST['im_chat_thankyou_message'] ) ) {
            $options['im_chat_thankyou_message'] = sanitize_text_field( wp_unslash( $_POST['im_chat_thankyou_message'] ) );
        } else {
            $options['im_chat_thankyou_message'] = 'Thank you for your submission and our team will text you shortly.';
        }

        if ( array_key_exists( 'im_chat_box_thankyou_message_background_color', $_POST ) && ! empty( $_POST['im_chat_box_thankyou_message_background_color'] ) ) {
            $options['im_chat_box_thankyou_message_background_color'] = sanitize_text_field( wp_unslash( $_POST['im_chat_box_thankyou_message_background_color'] ) );
        } else {
            $options['im_chat_box_thankyou_message_background_color'] = '#ffffff';
        }

        if ( array_key_exists( 'im_chat_box_thankyou_message_text_color', $_POST ) && ! empty( $_POST['im_chat_box_thankyou_message_text_color'] ) ) {
            $options['im_chat_box_thankyou_message_text_color'] = sanitize_text_field( wp_unslash( $_POST['im_chat_box_thankyou_message_text_color'] ) );
        } else {
            $options['im_chat_box_thankyou_message_text_color'] = '#333333';
        }

        if ( array_key_exists( 'im_chat_box_thankyou_message_text_font_size', $_POST ) && ! empty( $_POST['im_chat_box_thankyou_message_text_font_size'] ) ) {
            $options['im_chat_box_thankyou_message_text_font_size'] = sanitize_text_field( wp_unslash( $_POST['im_chat_box_thankyou_message_text_font_size'] ) );
        } else {
            $options['im_chat_box_thankyou_message_text_font_size'] = '14';
        }

        // Window background and form background settings
        if ( array_key_exists( 'im_chat_box_window_background_color', $_POST ) && ! empty( $_POST['im_chat_box_window_background_color'] ) ) {
            $options['im_chat_box_window_background_color'] = sanitize_text_field( wp_unslash( $_POST['im_chat_box_window_background_color'] ) );
        } else {
            $options['im_chat_box_window_background_color'] = '#f5f5f7';
        }

        if ( array_key_exists( 'im_chat_box_form_background_color', $_POST ) && ! empty( $_POST['im_chat_box_form_background_color'] ) ) {
            $options['im_chat_box_form_background_color'] = sanitize_text_field( wp_unslash( $_POST['im_chat_box_form_background_color'] ) );
        } else {
            $options['im_chat_box_form_background_color'] = '#ffffff';
        }

        // Chat box Icon Style
        if ( array_key_exists( 'im_chat_box_icon_background_color', $_POST ) && ! empty( $_POST['im_chat_box_icon_background_color'] ) ) {
            $options['im_chat_box_icon_background_color'] = sanitize_text_field( wp_unslash( $_POST['im_chat_box_icon_background_color'] ) );
        } else {
            $options['im_chat_box_icon_background_color'] = '#2fae07';
        }

        if ( array_key_exists( 'im_chat_box_message_icon_background_color', $_POST ) && ! empty( $_POST['im_chat_box_message_icon_background_color'] ) ) {
            $options['im_chat_box_message_icon_background_color'] = sanitize_text_field( wp_unslash( $_POST['im_chat_box_message_icon_background_color'] ) );
        } else {
            $options['im_chat_box_message_icon_background_color'] = '#ffffff';
        }

        // Button settings
        if ( array_key_exists( 'im_chat_box_button_text', $_POST ) && ! empty( $_POST['im_chat_box_button_text'] ) ) {
            $options['im_chat_box_button_text'] = sanitize_text_field( wp_unslash( $_POST['im_chat_box_button_text'] ) );
        } else {
            $options['im_chat_box_button_text'] = 'Text Me!';
        }

        if ( array_key_exists( 'im_chat_box_button_background_color', $_POST ) && ! empty( $_POST['im_chat_box_button_background_color'] ) ) {
            $options['im_chat_box_button_background_color'] = sanitize_text_field( wp_unslash( $_POST['im_chat_box_button_background_color'] ) );
        } else {
            $options['im_chat_box_button_background_color'] = '#4c76e0';
        }

        if ( array_key_exists( 'im_chat_box_button_text_color', $_POST ) && ! empty( $_POST['im_chat_box_button_text_color'] ) ) {
            $options['im_chat_box_button_text_color'] = sanitize_text_field( wp_unslash( $_POST['im_chat_box_button_text_color'] ) );
        } else {
            $options['im_chat_box_button_text_color'] = '#FFFFFF';
        }

        if ( array_key_exists( 'im_chat_box_button_font_size', $_POST ) && ! empty( $_POST['im_chat_box_button_font_size'] ) ) {
            $options['im_chat_box_button_font_size'] = sanitize_text_field( wp_unslash( $_POST['im_chat_box_button_font_size'] ) );
        } else {
            $options['im_chat_box_button_font_size'] = '14';
        }

        // Label settings
        if ( array_key_exists( 'im_chat_box_form_label_color', $_POST ) && ! empty( $_POST['im_chat_box_form_label_color'] ) ) {
            $options['im_chat_box_form_label_color'] = sanitize_text_field( wp_unslash( $_POST['im_chat_box_form_label_color'] ) );
        } else {
            $options['im_chat_box_form_label_color'] = '#939090';
        }

        if ( array_key_exists( 'im_chat_box_form_label_font_size', $_POST ) && ! empty( $_POST['im_chat_box_form_label_font_size'] ) ) {
            $options['im_chat_box_form_label_font_size'] = sanitize_text_field( wp_unslash( $_POST['im_chat_box_form_label_font_size'] ) );
        } else {
            $options['im_chat_box_form_label_font_size'] = '13';
        }

        // Footer settings
        if ( array_key_exists( 'im_chat_box_footer_background_color', $_POST ) && ! empty( $_POST['im_chat_box_footer_background_color'] ) ) {
            $options['im_chat_box_footer_background_color'] = sanitize_text_field( wp_unslash( $_POST['im_chat_box_footer_background_color'] ) );
        } else {
            $options['im_chat_box_footer_background_color'] = '#FFFFFF';
        }

        if ( array_key_exists( 'im_chat_box_footer_text_color', $_POST ) && ! empty( $_POST['im_chat_box_footer_text_color'] ) ) {
            $options['im_chat_box_footer_text_color'] = sanitize_text_field( wp_unslash( $_POST['im_chat_box_footer_text_color'] ) );
        } else {
            $options['im_chat_box_footer_text_color'] = '#adb6be';
        }

        if ( array_key_exists( 'im_chat_box_footer_text_font_size', $_POST ) && ! empty( $_POST['im_chat_box_footer_text_font_size'] ) ) {
            $options['im_chat_box_footer_text_font_size'] = sanitize_text_field( wp_unslash( $_POST['im_chat_box_footer_text_font_size'] ) );
        } else {
            $options['im_chat_box_footer_text_font_size'] = '12';
        }

        // Form settings - First name
        if ( array_key_exists( 'im_first_name', $_POST ) && ! empty( $_POST['im_first_name'] ) ) {
            $options['im_first_name'] = sanitize_text_field( wp_unslash( $_POST['im_first_name'] ) );
        } else {
            $options['im_first_name'] = 'true';
        }

        if ( array_key_exists( 'im_first_name_required', $_POST ) && ! empty( $_POST['im_first_name_required'] ) ) {
            $options['im_first_name_required'] = sanitize_text_field( wp_unslash( $_POST['im_first_name_required'] ) );
        } else {
            $options['im_first_name_required'] = 'on';
        }

        // Last name
        if ( array_key_exists( 'im_last_name', $_POST ) && ! empty( $_POST['im_last_name'] ) ) {
            $options['im_last_name'] = sanitize_text_field( wp_unslash( $_POST['im_last_name'] ) );
        } else {
            $options['im_last_name'] = '';
        }

        if ( array_key_exists( 'im_last_name_required', $_POST ) && ! empty( $_POST['im_last_name_required'] ) ) {
            $options['im_last_name_required'] = sanitize_text_field( wp_unslash( $_POST['im_last_name_required'] ) );
        } else {
            $options['im_last_name_required'] = '';
        }

        // Phone
        if ( array_key_exists( 'im_phone', $_POST ) && ! empty( $_POST['im_phone'] ) ) {
            $options['im_phone'] = sanitize_text_field( wp_unslash( $_POST['im_phone'] ) );
        } else {
            $options['im_phone'] = 'true';
        }

        if ( array_key_exists( 'im_phone_required', $_POST ) && ! empty( $_POST['im_phone_required'] ) ) {
            $options['im_phone_required'] = sanitize_text_field( wp_unslash( $_POST['im_phone_required'] ) );
        } else {
            $options['im_phone_required'] = 'on';
        }

        // Email
        if ( array_key_exists( 'im_email', $_POST ) && ! empty( $_POST['im_email'] ) ) {
            $options['im_email'] = sanitize_text_field( wp_unslash( $_POST['im_email'] ) );
        } else {
            $options['im_email'] = '';
        }

        if ( array_key_exists( 'im_email_required', $_POST ) && ! empty( $_POST['im_email_required'] ) ) {
            $options['im_email_required'] = sanitize_text_field( wp_unslash( $_POST['im_email_required'] ) );
        } else {
            $options['im_email_required'] = '';
        }

        // Message
        if ( array_key_exists( 'im_message', $_POST ) && ! empty( $_POST['im_message'] ) ) {
            $options['im_message'] = sanitize_text_field( wp_unslash( $_POST['im_message'] ) );
        } else {
            $options['im_message'] = 'true';
        }

        if ( array_key_exists( 'im_message_required', $_POST ) && ! empty( $_POST['im_message_required'] ) ) {
            $options['im_message_required'] = sanitize_text_field( wp_unslash( $_POST['im_message_required'] ) );
        } else {
            $options['im_message_required'] = 'on';
        }

        // Chat popup
        if ( array_key_exists( 'im_chat_popup', $_POST ) && ! empty( $_POST['im_chat_popup'] ) ) {
            $options['im_chat_popup'] = sanitize_text_field( wp_unslash( $_POST['im_chat_popup'] ) );
        } else {
            $options['im_chat_popup'] = 'false';
        }

        // General / API settings
        if ( array_key_exists( 'im_username', $_POST ) && ! empty( $_POST['im_username'] ) ) {
            $options['im_username'] = sanitize_text_field( wp_unslash( $_POST['im_username'] ) );
        } else {
            $options['im_username'] = '';
        }

        if ( array_key_exists( 'im_secretkey', $_POST ) && ! empty( $_POST['im_secretkey'] ) ) {
            $options['im_secretkey'] = sanitize_text_field( wp_unslash( $_POST['im_secretkey'] ) );
        } else {
            $options['im_secretkey'] = '';
        }

        if ( array_key_exists( 'im_api_list_id', $_POST ) && ! empty( $_POST['im_api_list_id'] ) ) {
            $options['im_api_list_id'] = sanitize_text_field( wp_unslash( $_POST['im_api_list_id'] ) );
        } else {
            $options['im_api_list_id'] = '';
        }

        // Google Captcha settings
        if ( array_key_exists( 'im_gcaptcha', $_POST ) && ! empty( $_POST['im_gcaptcha'] ) ) {
            $options['im_gcaptcha'] = sanitize_text_field( wp_unslash( $_POST['im_gcaptcha'] ) );
        } else {
            $options['im_gcaptcha'] = '';
        }

        if ( array_key_exists( 'im_gcaptcha_site_key', $_POST ) && ! empty( $_POST['im_gcaptcha_site_key'] ) ) {
            $options['im_gcaptcha_site_key'] = sanitize_text_field( wp_unslash( $_POST['im_gcaptcha_site_key'] ) );
        } else {
            $options['im_gcaptcha_site_key'] = '';
        }

        if ( array_key_exists( 'im_gcaptcha_secret_key', $_POST ) && ! empty( $_POST['im_gcaptcha_secret_key'] ) ) {
            $options['im_gcaptcha_secret_key'] = sanitize_text_field( wp_unslash( $_POST['im_gcaptcha_secret_key'] ) );
        } else {
            $options['im_gcaptcha_secret_key'] = '';
        }

        if ( array_key_exists( 'im_gcaptcha_version', $_POST ) && ! empty( $_POST['im_gcaptcha_version'] ) ) {
            $options['im_gcaptcha_version'] = sanitize_text_field( wp_unslash( $_POST['im_gcaptcha_version'] ) );
        } else {
            $options['im_gcaptcha_version'] = '';
        }

        if ( array_key_exists( 'im_gcaptcha_theme', $_POST ) && ! empty( $_POST['im_gcaptcha_theme'] ) ) {
            $options['im_gcaptcha_theme'] = sanitize_text_field( wp_unslash( $_POST['im_gcaptcha_theme'] ) );
        } else {
            $options['im_gcaptcha_theme'] = 'light';
        }

        // Logging settings
        $options['im_logging']         = ( isset( $_POST['im_logging'] ) && ! empty( $_POST['im_logging'] ) ) ? 'on' : '';
        $options['im_logging_verbose'] = ( isset( $_POST['im_logging_verbose'] ) && ! empty( $_POST['im_logging_verbose'] ) ) ? 'on' : '';
        $imRetention = isset( $_POST['im_log_retention_days'] ) ? absint( wp_unslash( $_POST['im_log_retention_days'] ) ) : 30;
        $options['im_log_retention_days'] = (string) max( 1, min( 365, $imRetention ? $imRetention : 30 ) );

      //  echo "<pre>";
        //print_r($options);
        //exit();

        update_option( 'imtextp2p_options', $options );

        echo '<div class="updated fade"><p>' . esc_html__( 'Settings Saved', 'textp2p-texting-widget' ) . '</p></div>';
    }
    ?>
    <div class="wrap options-im-textp2p">
        <div class="wrap">
            <div id="icon-themes" class="icon32"></div>
            <h2><?php esc_html_e( 'TextP2P Setting', 'textp2p-texting-widget' ); ?></h2>
            <div class="im-container" id="postbox-container-2">
                <div class="meta-box-sortables ui-sortable">
                    <form id="form_data" name="form" method="post">
                        <input type="hidden" name="form_submit" value="true" />
                        <?php wp_nonce_field( 'imtextp2p_save_settings', 'imtextp2p_nonce' ); ?>
                        <h2 class="nav-tab-wrapper" id="im-admin-tabs">
                            <a class="nav-tab" id="general-tab" href="#top#general"><?php esc_html_e( 'General Settings', 'textp2p-texting-widget' ); ?></a>
                            <a class="nav-tab" id="chat-tab" href="#top#chat"><?php esc_html_e( 'Chat Settings', 'textp2p-texting-widget' ); ?></a>
                            <a class="nav-tab" id="gcaptcha-tab" href="#top#gcaptcha"><?php esc_html_e( 'Captcha Settings', 'textp2p-texting-widget' ); ?></a>
                            <a class="nav-tab" id="logs-tab" href="#top#logs"><?php esc_html_e( 'Logs', 'textp2p-texting-widget' ); ?></a>
                        </h2>
                        <div class="tabwrapper">
                            <div id="general" class="im-tab">
                                <?php include( IM_TEXTP2P_BASE_PATH . '/inc/admin/tabs/im-textp2p-general-settings.php' ); ?>
                            </div>
                            <div id="chat" class="im-tab">
                                <?php include( IM_TEXTP2P_BASE_PATH . '/inc/admin/tabs/im-textp2p-chat-settings.php' ); ?>
                            </div>
                            <div id="gcaptcha" class="im-tab">
                                <?php include( IM_TEXTP2P_BASE_PATH . '/inc/admin/tabs/im-textp2p-gcaptcha-settings.php' ); ?>
                            </div>
                            <div id="logs" class="im-tab">
                                <?php include( IM_TEXTP2P_BASE_PATH . '/inc/admin/tabs/im-textp2p-log-settings.php' ); ?>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
<?php
}
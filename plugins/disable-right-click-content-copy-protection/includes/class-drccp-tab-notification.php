<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Notification Settings tab — sections, fields, and sidebar.
 */
class DRCCP_Tab_Notification {

    public function register() {
        add_settings_section(
            'drccp_notification_section',
            esc_html__( 'Notification Settings', 'disable-right-click-content-copy-protection' ),
            array( $this, 'section_callback' ),
            'drccp-settings-notification'
        );

        add_settings_field(
            'show_notification',
            esc_html__( 'Show Notification Message', 'disable-right-click-content-copy-protection' ),
            array( $this, 'show_notification_callback' ),
            'drccp-settings-notification',
            'drccp_notification_section'
        );

        add_settings_field(
            'notification_style',
            esc_html__( 'Notification Style', 'disable-right-click-content-copy-protection' ),
            array( $this, 'notification_style_callback' ),
            'drccp-settings-notification',
            'drccp_notification_section',
            array( 'class' => 'drccp-notification-dependent' )
        );

        add_settings_field(
            'notification_text',
            esc_html__( 'Notification Message Text', 'disable-right-click-content-copy-protection' ),
            array( $this, 'notification_text_callback' ),
            'drccp-settings-notification',
            'drccp_notification_section',
            array( 'class' => 'drccp-notification-dependent' )
        );

        add_settings_field(
            'notification_text_color',
            esc_html__( 'Message Text Color', 'disable-right-click-content-copy-protection' ),
            array( $this, 'notification_text_color_callback' ),
            'drccp-settings-notification',
            'drccp_notification_section',
            array( 'class' => 'drccp-notification-dependent' )
        );

        add_settings_field(
            'notification_bg_color',
            esc_html__( 'Message Background Color', 'disable-right-click-content-copy-protection' ),
            array( $this, 'notification_bg_color_callback' ),
            'drccp-settings-notification',
            'drccp_notification_section',
            array( 'class' => 'drccp-notification-dependent' )
        );
    }

    public function section_callback() {
        echo '<p>' . esc_html__( 'Configure the notification message shown when users attempt a restricted action.', 'disable-right-click-content-copy-protection' ) . '</p>';
    }

    public function show_notification_callback() {
        $options = get_option( 'drccp_settings' );
        $checked = isset( $options['show_notification'] ) && $options['show_notification'] === '1' ? 'checked' : '';
        ?>
        <label class="disable-right-click-content-copy-protection-switch">
            <input type="checkbox" name="drccp_settings[show_notification]" value="1" <?php echo esc_attr( $checked ); ?>>
            <span class="disable-right-click-content-copy-protection-slider"></span>
        </label>
        <p class="description"><?php esc_html_e( 'Show a notification message when users try to perform restricted actions.', 'disable-right-click-content-copy-protection' ); ?></p>
        <?php
    }

    public function notification_style_callback() {
        $options = get_option( 'drccp_settings' );
        $current = isset( $options['notification_style'] ) ? $options['notification_style'] : 'toast';

        $styles = array(
            'toast'  => array(
                'label' => esc_html__( 'Toast', 'disable-right-click-content-copy-protection' ),
                'desc'  => esc_html__( 'Small pop-up in the top-right corner (default).', 'disable-right-click-content-copy-protection' ),
            ),
            'banner' => array(
                'label' => esc_html__( 'Banner', 'disable-right-click-content-copy-protection' ),
                'desc'  => esc_html__( 'Full-width bar fixed to the top of the page.', 'disable-right-click-content-copy-protection' ),
            ),
            'modal'  => array(
                'label' => esc_html__( 'Modal Popup', 'disable-right-click-content-copy-protection' ),
                'desc'  => esc_html__( 'Centered dialog with a dark overlay behind it.', 'disable-right-click-content-copy-protection' ),
            ),
            'inline' => array(
                'label' => esc_html__( 'Inline', 'disable-right-click-content-copy-protection' ),
                'desc'  => esc_html__( 'Message inserted below the page content area.', 'disable-right-click-content-copy-protection' ),
            ),
        );
        ?>
        <fieldset>
            <?php foreach ( $styles as $value => $info ) : ?>
                <label style="display:block; margin-bottom:6px;">
                    <input type="radio"
                           name="drccp_settings[notification_style]"
                           value="<?php echo esc_attr( $value ); ?>"
                           <?php checked( $current, $value ); ?>>
                    <strong><?php echo esc_html( $info['label'] ); ?></strong>
                    &mdash; <?php echo esc_html( $info['desc'] ); ?>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <?php
    }

    public function notification_text_callback() {
        $options = get_option( 'drccp_settings' );
        $text    = isset( $options['notification_text'] ) ? $options['notification_text'] : 'Content is protected! Right-click and copying are disabled.';
        ?>
        <textarea name="drccp_settings[notification_text]" rows="3" cols="50" class="regular-text"><?php echo esc_textarea( $text ); ?></textarea>
        <p class="description"><?php esc_html_e( 'Enter the message to display when users try to perform restricted actions.', 'disable-right-click-content-copy-protection' ); ?></p>
        <?php
    }

    public function notification_text_color_callback() {
        $options = get_option( 'drccp_settings' );
        $color   = isset( $options['notification_text_color'] ) ? $options['notification_text_color'] : '#ffffff';
        ?>
        <input type="color" name="drccp_settings[notification_text_color]" value="<?php echo esc_attr( $color ); ?>" class="disable-right-click-content-copy-protection-color-picker">
        <p class="description"><?php esc_html_e( 'Choose the text color for the notification message.', 'disable-right-click-content-copy-protection' ); ?></p>
        <?php
    }

    public function notification_bg_color_callback() {
        $options = get_option( 'drccp_settings' );
        $color   = isset( $options['notification_bg_color'] ) ? $options['notification_bg_color'] : '#dc3545';
        ?>
        <input type="color" name="drccp_settings[notification_bg_color]" value="<?php echo esc_attr( $color ); ?>" class="disable-right-click-content-copy-protection-color-picker">
        <p class="description"><?php esc_html_e( 'Choose the background color for the notification message.', 'disable-right-click-content-copy-protection' ); ?></p>
        <?php
    }

    public function render_sidebar() {
        $options           = get_option( 'drccp_settings' );
        $color             = isset( $options['notification_bg_color'] ) ? $options['notification_bg_color'] : '#dc3545';
        $text_color        = isset( $options['notification_text_color'] ) ? $options['notification_text_color'] : '#ffffff';
        $notification_text = isset( $options['notification_text'] ) ? $options['notification_text'] : 'Content is protected! Right-click and copying are disabled.';
        ?>
        <div class="disable-right-click-content-copy-protection-info-box">
            <h3><?php esc_html_e( 'Notification Preview', 'disable-right-click-content-copy-protection' ); ?></h3>
            <div class="drccp-message-preview"
                 style="background-color: <?php echo esc_attr( $color ); ?>; color: <?php echo esc_attr( $text_color ); ?>; padding: 12px 16px; border-radius: 4px; font-size: 14px;">
                <?php echo esc_html( $notification_text ); ?>
            </div>

            <h3 style="margin-top: 20px;"><?php esc_html_e( 'Available Styles', 'disable-right-click-content-copy-protection' ); ?></h3>
            <ul>
                <li><?php esc_html_e( '✓ Toast — small pop-up in the corner', 'disable-right-click-content-copy-protection' ); ?></li>
                <li><?php esc_html_e( '✓ Banner — full-width bar at the top', 'disable-right-click-content-copy-protection' ); ?></li>
                <li><?php esc_html_e( '✓ Modal Popup — centered dialog', 'disable-right-click-content-copy-protection' ); ?></li>
                <li><?php esc_html_e( '✓ Inline — below the page content', 'disable-right-click-content-copy-protection' ); ?></li>
            </ul>
        </div>
        <?php
    }
}

<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * User Exemptions tab — User Exemptions section and IP Whitelist section.
 */
class DRCCP_Tab_Exemptions {

    public function register() {
        // User Exemptions
        add_settings_section(
            'drccp_exemption_section',
            esc_html__( 'User Exemptions', 'disable-right-click-content-copy-protection' ),
            array( $this, 'exemption_section_callback' ),
            'drccp-settings-exemptions'
        );

        add_settings_field(
            'exempt_logged_in',
            esc_html__( 'Exempt All Logged-In Users', 'disable-right-click-content-copy-protection' ),
            array( $this, 'exempt_logged_in_callback' ),
            'drccp-settings-exemptions',
            'drccp_exemption_section'
        );

        add_settings_field(
            'exempt_roles',
            esc_html__( 'Exempt by Role', 'disable-right-click-content-copy-protection' ),
            array( $this, 'exempt_roles_callback' ),
            'drccp-settings-exemptions',
            'drccp_exemption_section'
        );

        // IP Whitelist
        add_settings_section(
            'drccp_ip_whitelist_section',
            esc_html__( 'IP Whitelist', 'disable-right-click-content-copy-protection' ),
            array( $this, 'ip_whitelist_section_callback' ),
            'drccp-settings-exemptions'
        );

        add_settings_field(
            'ip_whitelist',
            esc_html__( 'Whitelisted IP Addresses', 'disable-right-click-content-copy-protection' ),
            array( $this, 'ip_whitelist_callback' ),
            'drccp-settings-exemptions',
            'drccp_ip_whitelist_section'
        );
    }

    public function exemption_section_callback() {
        echo '<p>' . esc_html__( 'Bypass all protection for specific logged-in users or roles. Useful for editors and admins who need full access.', 'disable-right-click-content-copy-protection' ) . '</p>';
    }

    public function exempt_logged_in_callback() {
        $options = get_option( 'drccp_settings' );
        $checked = isset( $options['exempt_logged_in'] ) && $options['exempt_logged_in'] === '1' ? 'checked' : '';
        ?>
        <label class="disable-right-click-content-copy-protection-switch">
            <input type="checkbox" name="drccp_settings[exempt_logged_in]" value="1" <?php echo esc_attr( $checked ); ?>>
            <span class="disable-right-click-content-copy-protection-slider"></span>
        </label>
        <p class="description"><?php esc_html_e( 'When enabled, all logged-in users bypass content protection regardless of their role. The role-based exemptions below are ignored.', 'disable-right-click-content-copy-protection' ); ?></p>
        <?php
    }

    public function exempt_roles_callback() {
        $options      = get_option( 'drccp_settings' );
        $exempt_all   = isset( $options['exempt_logged_in'] ) && $options['exempt_logged_in'] === '1';
        $exempt_roles = isset( $options['exempt_roles'] ) && is_array( $options['exempt_roles'] ) ? $options['exempt_roles'] : array( 'administrator' );
        $all_roles    = wp_roles()->roles;
        ?>
        <fieldset <?php echo $exempt_all ? 'disabled' : ''; ?>>
            <?php foreach ( $all_roles as $role_slug => $role_data ) : ?>
                <label class="disable-right-click-content-copy-protection-checkbox-label">
                    <input type="checkbox"
                           name="drccp_settings[exempt_roles][]"
                           value="<?php echo esc_attr( $role_slug ); ?>"
                           <?php checked( in_array( $role_slug, $exempt_roles, true ) ); ?>>
                    <?php echo esc_html( translate_user_role( $role_data['name'] ) ); ?>
                </label><br>
            <?php endforeach; ?>
        </fieldset>
        <p class="description"><?php esc_html_e( 'Users with any of the selected roles will bypass content protection. Ignored when "Exempt All Logged-In Users" is enabled above.', 'disable-right-click-content-copy-protection' ); ?></p>
        <?php
    }

    public function ip_whitelist_section_callback() {
        $visitor_ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
        echo '<p>' . esc_html__( 'Visitors whose IP address appears in this list will bypass all content protection.', 'disable-right-click-content-copy-protection' ) . '</p>';
        if ( $visitor_ip ) {
            echo '<p>' . wp_kses(
                sprintf(
                    /* translators: %s: current visitor IP address */
                    __( 'Your current IP address is: %s', 'disable-right-click-content-copy-protection' ),
                    '<code>' . esc_html( $visitor_ip ) . '</code>'
                ),
                array( 'code' => array() )
            ) . '</p>';
        }
    }

    public function ip_whitelist_callback() {
        $options   = get_option( 'drccp_settings' );
        $whitelist = isset( $options['ip_whitelist'] ) ? $options['ip_whitelist'] : '';
        ?>
        <textarea
            name="drccp_settings[ip_whitelist]"
            rows="6"
            class="large-text code"
            placeholder="<?php esc_attr_e( 'Enter one IP address per line, e.g. 192.168.1.1', 'disable-right-click-content-copy-protection' ); ?>"
        ><?php echo esc_textarea( $whitelist ); ?></textarea>
        <p class="description">
            <?php esc_html_e( 'Enter one IPv4 or IPv6 address per line. Invalid entries are discarded on save. If your site is behind a CDN or proxy, whitelist the IP shown in your server logs.', 'disable-right-click-content-copy-protection' ); ?>
        </p>
        <?php
    }

    public function render_sidebar() {
        ?>
        <div class="disable-right-click-content-copy-protection-info-box">
            <h3><?php esc_html_e( 'User Exemptions', 'disable-right-click-content-copy-protection' ); ?></h3>
            <ul>
                <li><?php esc_html_e( '✓ Exempt all logged-in users at once', 'disable-right-click-content-copy-protection' ); ?></li>
                <li><?php esc_html_e( '✓ Exempt specific roles (e.g. Editor, Author)', 'disable-right-click-content-copy-protection' ); ?></li>
                <li><?php esc_html_e( '✓ Selecting a role auto-disables the "Exempt All" toggle', 'disable-right-click-content-copy-protection' ); ?></li>
            </ul>
            <h3 style="margin-top: 20px;"><?php esc_html_e( 'IP Whitelist', 'disable-right-click-content-copy-protection' ); ?></h3>
            <ul>
                <li><?php esc_html_e( '✓ Whitelist individual IP addresses', 'disable-right-click-content-copy-protection' ); ?></li>
                <li><?php esc_html_e( '✓ Supports both IPv4 and IPv6', 'disable-right-click-content-copy-protection' ); ?></li>
                <li><?php esc_html_e( '✓ Your current IP is shown for easy entry', 'disable-right-click-content-copy-protection' ); ?></li>
            </ul>
        </div>
        <?php
    }
}

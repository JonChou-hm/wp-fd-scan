<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Copy Watermark tab — section and fields.
 */
class DRCCP_Tab_Watermark {

    public function register() {
        add_settings_section(
            'drccp_watermark_section',
            esc_html__( 'Copy Watermark', 'disable-right-click-content-copy-protection' ),
            array( $this, 'section_callback' ),
            'drccp-settings-watermark'
        );

        add_settings_field(
            'enable_copy_watermark',
            esc_html__( 'Enable Copy Watermark', 'disable-right-click-content-copy-protection' ),
            array( $this, 'enable_copy_watermark_callback' ),
            'drccp-settings-watermark',
            'drccp_watermark_section'
        );

        add_settings_field(
            'copy_watermark_text',
            esc_html__( 'Watermark Text', 'disable-right-click-content-copy-protection' ),
            array( $this, 'copy_watermark_text_callback' ),
            'drccp-settings-watermark',
            'drccp_watermark_section'
        );
    }

    public function section_callback() {
        echo '<p>' . esc_html__( 'Append a credit line to text that visitors copy from your site.', 'disable-right-click-content-copy-protection' ) . '</p>';
        echo '<p>' . wp_kses(
            __( '<strong>Works independently of copy-blocking.</strong> "Hard copy-blocking" (the <em>Disable Copy Content</em> toggle) prevents text from being selected or copied at all. The watermark feature is different — it allows copying but silently appends an attribution notice to whatever is copied, even if copy-blocking is completely turned off.', 'disable-right-click-content-copy-protection' ),
            array( 'strong' => array(), 'em' => array() )
        ) . '</p>';
    }

    public function enable_copy_watermark_callback() {
        $options              = get_option( 'drccp_settings' );
        $checked              = ! empty( $options['enable_copy_watermark'] ) && $options['enable_copy_watermark'] === '1' ? 'checked' : '';
        $copy_blocking_active = ! empty( $options['disable_copy_content'] ) && $options['disable_copy_content'] === '1';
        $watermark_active     = ! empty( $options['enable_copy_watermark'] ) && $options['enable_copy_watermark'] === '1';
        ?>
        <label class="disable-right-click-content-copy-protection-switch">
            <input type="checkbox" name="drccp_settings[enable_copy_watermark]" value="1" <?php echo esc_attr( $checked ); ?>>
            <span class="disable-right-click-content-copy-protection-slider"></span>
        </label>
        <p class="description"><?php esc_html_e( 'When enabled, the watermark text below is silently appended to anything a visitor copies from the page. Content copying must be allowed for the watermark to trigger.', 'disable-right-click-content-copy-protection' ); ?></p>

        <?php if ( $watermark_active && $copy_blocking_active ) : ?>
        <div class="notice notice-warning inline" style="margin: 8px 0 0; padding: 8px 12px;">
            <p style="margin: 0;">
                <?php
                printf(
                    /* translators: 1: link open tag, 2: link close tag */
                    esc_html__( 'The Copy Watermark is active but %1$sDisable Copy Content%2$s is also turned on — visitors cannot copy anything, so the watermark will never be appended. To use the watermark, turn off Disable Copy Content on the Protection Settings tab.', 'disable-right-click-content-copy-protection' ),
                    '<a href="' . esc_url( admin_url( 'options-general.php?page=drccp-settings&tab=protection' ) ) . '">',
                    '</a>'
                );
                ?>
            </p>
        </div>
        <?php endif; ?>
        <?php
    }

    public function copy_watermark_text_callback() {
        $options = get_option( 'drccp_settings' );
        $text    = isset( $options['copy_watermark_text'] ) ? $options['copy_watermark_text'] : "\n\nSource: {site_name} ({site_url})";

        $selected_types = isset( $options['content_types'] ) && is_array( $options['content_types'] ) ? $options['content_types'] : array();
        $whole_site     = in_array( 'whole_site', $selected_types, true );

        if ( empty( $selected_types ) ) {
            $notice_class = 'notice-warning';
            $notice_label = esc_html__( 'No content types selected — configure Content Types on the Protection Settings tab.', 'disable-right-click-content-copy-protection' );
        } elseif ( $whole_site ) {
            $notice_class = 'notice-info';
            $notice_label = esc_html__( 'Watermark will be applied to: the entire site (all content types).', 'disable-right-click-content-copy-protection' );
        } else {
            $post_types = get_post_types( array( 'public' => true ), 'objects' );
            $labels     = array();
            foreach ( $selected_types as $slug ) {
                if ( isset( $post_types[ $slug ] ) ) {
                    $labels[] = esc_html( $post_types[ $slug ]->label );
                }
            }
            if ( $labels ) {
                $notice_class = 'notice-info';
                $notice_label = sprintf(
                    /* translators: %s: comma-separated list of content type labels */
                    esc_html__( 'Watermark will be applied to: %s.', 'disable-right-click-content-copy-protection' ),
                    implode( ', ', $labels )
                );
            } else {
                $notice_class = 'notice-warning';
                $notice_label = esc_html__( 'No recognised content types selected — please review the Content Types setting on the Protection Settings tab.', 'disable-right-click-content-copy-protection' );
            }
        }
        ?>
        <textarea
            name="drccp_settings[copy_watermark_text]"
            rows="4"
            class="large-text"
        ><?php echo esc_textarea( $text ); ?></textarea>
        <p class="description">
            <?php esc_html_e( 'Text appended to copied content. You can use the placeholders {site_name} and {site_url} — they will be replaced automatically.', 'disable-right-click-content-copy-protection' ); ?>
        </p>
        <div class="notice <?php echo esc_attr( $notice_class ); ?> inline" style="margin:8px 0 0; padding:8px 12px;">
            <p style="margin:0;"><?php echo esc_html( $notice_label ); ?></p>
        </div>
        <?php
    }

    public function render_sidebar() {
        ?>
        <div class="disable-right-click-content-copy-protection-info-box">
            <h3><?php esc_html_e( 'Copy Watermark', 'disable-right-click-content-copy-protection' ); ?></h3>
            <ul>
                <li><?php esc_html_e( '✓ Silently appends credit to copied text', 'disable-right-click-content-copy-protection' ); ?></li>
                <li><?php esc_html_e( '✓ Use {site_name} and {site_url} placeholders', 'disable-right-click-content-copy-protection' ); ?></li>
                <li><?php esc_html_e( '✓ Scope follows Content Types on Protection tab', 'disable-right-click-content-copy-protection' ); ?></li>
            </ul>
            <div class="notice notice-info inline" style="margin: 8px 0 0; padding: 8px 12px;">
                <p style="margin: 0; font-size: 13px;"><?php esc_html_e( 'The watermark requires copying to be allowed. If Disable Copy Content is on, visitors cannot copy at all and the watermark will not trigger.', 'disable-right-click-content-copy-protection' ); ?></p>
            </div>
        </div>
        <?php
    }
}

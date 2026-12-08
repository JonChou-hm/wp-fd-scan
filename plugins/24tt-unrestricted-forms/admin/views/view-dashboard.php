<?php
/**
 * Admin View: Dashboard & Community Hub
 *
 * @package    24TT_Unrestricted_Forms
 * @subpackage 24TT_Unrestricted_Forms/admin/views
 * @since      1.1.0
 */

// SECURITY FIRST: Prevent Direct Access
if ( ! defined( 'ABSPATH' ) ) {
    exit( 'Direct script access denied.' );
}
?>

<style>
    /* Smooth hover animations for our community cards */
    .tt24-community-card {
        text-decoration: none; 
        text-align: center; 
        padding: 20px; 
        border: 1px solid #e2e4e7; 
        border-radius: 6px; 
        background: #f9f9f9; 
        display: block; 
        color: #1d2327;
        transition: all 0.2s ease-in-out;
    }
    .tt24-community-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 6px 12px rgba(0,0,0,0.08);
        border-color: #007cba;
        background: #ffffff;
    }
    .tt24-promo-btn {
        transition: background 0.2s ease;
    }
    .tt24-promo-btn:hover {
        background: #e67e00 !important;
    }
</style>

<div class="wrap tt24-dashboard-wrap">
    
    <div style="background: #fff; padding: 30px; margin-top: 20px; border: 1px solid #ccd0d4; border-left: 4px solid #007cba; box-shadow: 0 1px 1px rgba(0,0,0,.04); border-radius: 4px;">
        <h1 style="margin-top: 0; font-size: 24px; font-weight: 600;">
            <?php esc_html_e( 'Welcome to 24TT Unrestricted Forms!', '24tt-unrestricted-forms' ); ?>
        </h1>
        <p style="font-size: 16px; color: #50575e; max-width: 800px; line-height: 1.5;">
            <?php esc_html_e( 'Thank you for choosing the most secure, enterprise-grade form builder for WordPress. We believe your data belongs to you—no paywalls, no external routing, just 100% data ownership.', '24tt-unrestricted-forms' ); ?>
        </p>
        <p style="margin-top: 20px;">
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=tt24-forms-builder' ) ); ?>" class="button button-primary button-large" style="margin-right: 10px;">
                <?php esc_html_e( 'Create Your First Form', '24tt-unrestricted-forms' ); ?>
            </a>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=tt24-forms-all' ) ); ?>" class="button button-secondary button-large">
                <?php esc_html_e( 'View All Forms', '24tt-unrestricted-forms' ); ?>
            </a>
        </p>
    </div>

    <div style="display: flex; flex-wrap: wrap; gap: 20px; margin-top: 20px;">
        
        <div style="flex: 1 1 60%;">
            
            <div style="background: #fff; padding: 25px; border: 1px solid #ccd0d4; box-shadow: 0 1px 1px rgba(0,0,0,.04); border-radius: 4px; margin-bottom: 20px;">
                <h2 style="margin-top: 0; border-bottom: 1px solid #eee; padding-bottom: 10px; font-size: 18px;">
                    <?php esc_html_e( 'Quick Start Guide', '24tt-unrestricted-forms' ); ?>
                </h2>
                <ol style="margin-top: 15px; margin-left: 20px; color: #50575e; line-height: 1.6; font-size: 14px;">
                    <li style="margin-bottom: 12px;">
                        <strong><?php esc_html_e( 'Build Your Form:', '24tt-unrestricted-forms' ); ?></strong> 
                        <?php esc_html_e( 'Navigate to "Add New Form" to drag and drop your fields, set up your admin email notifications and user auto-responders, and click Save.', '24tt-unrestricted-forms' ); ?>
                    </li>
                    <li style="margin-bottom: 12px;">
                        <strong><?php esc_html_e( 'Publish to Your Site:', '24tt-unrestricted-forms' ); ?></strong> 
                        <?php esc_html_e( 'Copy the generated shortcode (e.g., [tt24_form id="1"]) and paste it into any WordPress Post, Page, or Elementor widget where you want the form to appear.', '24tt-unrestricted-forms' ); ?>
                    </li>
                    <li style="margin-bottom: 12px;">
                        <strong><?php esc_html_e( 'Collect & Export Data:', '24tt-unrestricted-forms' ); ?></strong> 
                        <?php esc_html_e( 'Visit the "Form Entries" tab to securely view your user submissions. You can use the advanced filters to seamlessly export your data directly to CSV.', '24tt-unrestricted-forms' ); ?>
                    </li>
                </ol>
            </div>

            <div style="background: #fff; padding: 25px; border: 1px solid #ccd0d4; box-shadow: 0 1px 1px rgba(0,0,0,.04); border-radius: 4px;">
                <h2 style="margin-top: 0; border-bottom: 1px solid #eee; padding-bottom: 10px; font-size: 18px;">
                    <?php esc_html_e( 'Join the 24 Tech Time Community', '24tt-unrestricted-forms' ); ?>
                </h2>
                <p style="color: #50575e;"><?php esc_html_e( 'Connect with other institutions, get instant support, and share your feedback directly with our Lead Developers!', '24tt-unrestricted-forms' ); ?></p>
                
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 15px; margin-top: 25px;">
                    
                    <a href="https://chat.whatsapp.com/GacG7NMvm7wFqmHmbNYfvd" target="_blank" class="tt24-community-card">
                        <span class="dashicons dashicons-whatsapp" style="font-size: 32px; width: 32px; height: 32px; color: #25D366; margin-bottom: 12px;"></span>
                        <h3 style="margin: 0 0 5px 0; font-size: 15px;"><?php esc_html_e( 'WhatsApp Group', '24tt-unrestricted-forms' ); ?></h3>
                        <p style="margin: 0; font-size: 13px; color: #646970;"><?php esc_html_e( 'Live chat & peer support', '24tt-unrestricted-forms' ); ?></p>
                    </a>

                    <a href="https://whatsapp.com/channel/0029Va7h2T9GZNCrMenUPn2H" target="_blank" class="tt24-community-card">
                        <span class="dashicons dashicons-megaphone" style="font-size: 32px; width: 32px; height: 32px; color: #25D366; margin-bottom: 12px;"></span>
                        <h3 style="margin: 0 0 5px 0; font-size: 15px;"><?php esc_html_e( 'WhatsApp Channel', '24tt-unrestricted-forms' ); ?></h3>
                        <p style="margin: 0; font-size: 13px; color: #646970;"><?php esc_html_e( 'Official news & updates', '24tt-unrestricted-forms' ); ?></p>
                    </a>

                    <a href="https://facebook.com/24TechTimeUg" target="_blank" class="tt24-community-card">
                        <span class="dashicons dashicons-facebook" style="font-size: 32px; width: 32px; height: 32px; color: #1877F2; margin-bottom: 12px;"></span>
                        <h3 style="margin: 0 0 5px 0; font-size: 15px;"><?php esc_html_e( 'Facebook Page', '24tt-unrestricted-forms' ); ?></h3>
                        <p style="margin: 0; font-size: 13px; color: #646970;"><?php esc_html_e( 'Follow us on Facebook', '24tt-unrestricted-forms' ); ?></p>
                    </a>

                    <a href="https://x.com/24techtimeltd" target="_blank" class="tt24-community-card">
                        <div style="margin-bottom: 12px; display: flex; justify-content: center;">
                            <svg width="32" height="32" viewBox="0 0 24 24" fill="#000" xmlns="http://www.w3.org/2000/svg">
                                <path d="M18.901 1.153h3.68l-8.04 9.19L24 22.846h-7.406l-5.8-7.584-6.638 7.584H.474l8.6-9.83L0 1.154h7.594l5.243 6.932ZM17.61 20.644h2.039L6.486 3.24H4.298Z"/>
                            </svg>
                        </div>
                        <h3 style="margin: 0 0 5px 0; font-size: 15px;"><?php esc_html_e( 'X', '24tt-unrestricted-forms' ); ?></h3>
                        <p style="margin: 0; font-size: 13px; color: #646970;"><?php esc_html_e( 'Follow our updates', '24tt-unrestricted-forms' ); ?></p>
                    </a>

                </div>

                <div style="margin-top: 15px;">
                    <a href="https://wordpress.24techtime.com/" target="_blank" class="tt24-community-card" style="display: flex; align-items: center; justify-content: center; gap: 15px; text-align: left;">
                        <span class="dashicons dashicons-sos" style="font-size: 36px; width: 36px; height: 36px; color: #d63638;"></span>
                        <div>
                            <h3 style="margin: 0 0 3px 0; font-size: 15px;"><?php esc_html_e( '24TT Dedicated Support Center', '24tt-unrestricted-forms' ); ?></h3>
                            <p style="margin: 0; font-size: 13px; color: #646970;"><?php esc_html_e( 'Read documentation & get help', '24tt-unrestricted-forms' ); ?></p>
                        </div>
                    </a>
                </div>

            </div>
            
            <div style="background: #fff; padding: 25px; border: 1px solid #ccd0d4; box-shadow: 0 1px 1px rgba(0,0,0,.04); border-radius: 4px; margin-top: 20px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 15px;">
                <div style="flex: 1 1 60%;">
                    <h3 style="margin: 0 0 5px 0; font-size: 18px;"><?php esc_html_e( 'Loving 24TT Unrestricted Forms?', '24tt-unrestricted-forms' ); ?></h3>
                    <p style="margin: 0; color: #50575e; line-height: 1.5;">
                        <?php esc_html_e( 'We rely on the community to keep this plugin going. Please consider leaving a', '24tt-unrestricted-forms' ); ?> 
                        <strong><?php esc_html_e( '5-star review', '24tt-unrestricted-forms' ); ?></strong> 
                        <?php esc_html_e( 'to help us reach more institutions and keep the core features 100% free and unrestricted forever!', '24tt-unrestricted-forms' ); ?>
                    </p>
                </div>
                <div>
                    <a href="https://wordpress.org/plugins/24tt-unrestricted-forms/#reviews" target="_blank" class="button button-secondary button-large" style="display: flex; align-items: center; gap: 5px;">
                        <span style="color: #ffb900; display: flex;">
                            <span class="dashicons dashicons-star-filled"></span>
                            <span class="dashicons dashicons-star-filled"></span>
                            <span class="dashicons dashicons-star-filled"></span>
                            <span class="dashicons dashicons-star-filled"></span>
                            <span class="dashicons dashicons-star-filled"></span>
                        </span>
                        <?php esc_html_e( 'Leave a 5-Star Review', '24tt-unrestricted-forms' ); ?>
                    </a>
                </div>
            </div>
        </div>

        <div style="flex: 1 1 35%;">
            <div style="background: #1d2327; color: #fff; border-radius: 6px; overflow: hidden; box-shadow: 0 4px 10px rgba(0,0,0,.15);">
                <div style="background: #ff8c00; padding: 18px; text-align: center;">
                    <h2 style="margin: 0; color: #fff; font-size: 20px; font-weight: 600;"><?php esc_html_e( 'Secure Your Institution', '24tt-unrestricted-forms' ); ?></h2>
                </div>
                <div style="padding: 25px;">
                    <h3 style="margin-top: 0; color: #fff; font-size: 22px; margin-bottom: 10px;"><?php esc_html_e( '24TT Document Verifier', '24tt-unrestricted-forms' ); ?></h3>
                    <p style="color: #c3c4c7; line-height: 1.6; font-size: 14px;">
                        <?php esc_html_e( 'Stop forgery in its tracks. A 100% self-hosted, highly secure verification solution designed to authenticate certificates, ID cards, and official documents.', '24tt-unrestricted-forms' ); ?>
                    </p>
                    
                    <ul style="margin: 25px 0; color: #f0f0f1; list-style: none; padding: 0; font-size: 14px;">
                        <li style="margin-bottom: 12px; display: flex; align-items: center;">
                            <span class="dashicons dashicons-database" style="color: #ff8c00; margin-right: 8px;"></span> 
                            <?php esc_html_e( '100% Self-Hosted & Secure', '24tt-unrestricted-forms' ); ?>
                        </li>
                        <li style="margin-bottom: 12px; display: flex; align-items: center;">
                            <span class="dashicons dashicons-shortcode" style="color: #ff8c00; margin-right: 8px;"></span> 
                            <?php esc_html_e( 'Native WP Verification Shortcode', '24tt-unrestricted-forms' ); ?>
                        </li>
                        <li style="margin-bottom: 12px; display: flex; align-items: center;">
                            <span class="dashicons dashicons-smartphone" style="color: #ff8c00; margin-right: 8px;"></span> 
                            <?php esc_html_e( 'Instant QR Code Verification', '24tt-unrestricted-forms' ); ?>
                        </li>
                        <li style="margin-bottom: 12px; display: flex; align-items: center;">
                            <span class="dashicons dashicons-media-spreadsheet" style="color: #ff8c00; margin-right: 8px;"></span> 
                            <?php esc_html_e( 'Bulk Excel/CSV Document Import', '24tt-unrestricted-forms' ); ?>
                        </li>
                    </ul>

                    <a href="https://wordpress.org/plugins/24tt-document-verifier/" target="_blank" class="tt24-promo-btn" style="display: block; text-align: center; background: #ff8c00; color: #fff; text-decoration: none; padding: 14px; border-radius: 4px; font-weight: 600; font-size: 16px; margin-top: 30px;">
                        <?php esc_html_e( 'View on WordPress.org', '24tt-unrestricted-forms' ); ?>
                    </a>
                </div>
            </div>
        </div>

    </div>
</div>
<?php
/**
 * Admin View: Form Builder Canvas
 *
 * This file renders the HTML layout for the drag-and-drop form builder.
 * UPDATED: Now includes the complete Form Settings UI for version 1.1.0.
 *
 * @package    24TT_Unrestricted_Forms
 * @subpackage 24TT_Unrestricted_Forms/admin/views
 * @since      1.1.0
 * Contributors: 24techtime, johniouspatriot
 */

// SECURITY FIRST: Prevent Direct Access
if ( ! defined( 'ABSPATH' ) ) {
    exit( 'Direct script access denied.' );
}

// 1. Check if we are editing an existing form or creating a new one.
// FIX: Ignored false-positive nonce checks for read-only GET parameters
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$tt24_form_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
$tt24_form_title = ''; 
$tt24_form_settings_json = '[]'; // Default empty JSON array for new forms

// 2. Fetch Existing Data
if ( $tt24_form_id > 0 ) {
    global $wpdb;
    $tt24_table_forms = $wpdb->prefix . 'tt24_forms';
    
    // Securely fetch the form data. 
    // FIX: Silencing false-positive DB warnings
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
    $tt24_form = $wpdb->get_row( $wpdb->prepare( "SELECT title, form_settings FROM {$tt24_table_forms} WHERE id = %d", $tt24_form_id ) );
    // phpcs:enable
    
    if ( $tt24_form ) {
        $tt24_form_title = $tt24_form->title;
        $tt24_form_settings_json = $tt24_form->form_settings;
    } else {
        $tt24_form_title = esc_html__( 'Form Not Found', '24tt-unrestricted-forms' );
        $tt24_form_id = 0; // Reset ID so they don't overwrite a broken record
    }
} else {
    $tt24_form_title = esc_html__( 'New Unrestricted Form', '24tt-unrestricted-forms' );
}
?>

<div class="wrap tt24-builder-wrap">
    
    <div class="tt24-builder-header">
        <h1 class="wp-heading-inline">
            <?php echo esc_html__( 'Form Builder', '24tt-unrestricted-forms' ); ?>
        </h1>
        
        <div class="tt24-title-input-wrapper" style="margin-top: 10px; margin-bottom: 20px;">
            <input type="text" 
                   id="tt24-form-title" 
                   name="tt24_form_title" 
                   value="<?php echo esc_attr( $tt24_form_title ); ?>" 
                   placeholder="<?php esc_attr_e( 'Enter Form Name...', '24tt-unrestricted-forms' ); ?>" 
                   class="regular-text" 
                   style="font-size: 18px; padding: 5px 10px; width: 100%; max-width: 400px;" />
        </div>

        <button type="button" id="tt24-save-form-btn" class="button button-primary button-large">
            <?php esc_html_e( 'Save Form', '24tt-unrestricted-forms' ); ?>
        </button>
        
        <?php wp_nonce_field( 'tt24_save_form_action', 'tt24_save_form_nonce' ); ?>
        
        <input type="hidden" id="tt24-form-id" value="<?php echo esc_attr( $tt24_form_id ); ?>" />
        <input type="hidden" id="tt24-saved-layout" value="<?php echo esc_attr( $tt24_form_settings_json ); ?>" />
    </div>

    <hr class="wp-header-end">

    <div class="tt24-builder-container" style="display: flex; gap: 20px; margin-top: 20px;">
        
        <div class="tt24-builder-canvas-area" style="flex: 0 0 70%; background: #fff; border: 1px solid #ccd0d4; padding: 20px; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
            <h2><?php esc_html_e( 'Form Canvas', '24tt-unrestricted-forms' ); ?></h2>
            <p class="description">
                <?php esc_html_e( 'Click fields on the right to add them, then use the arrows to reorder.', '24tt-unrestricted-forms' ); ?>
            </p>
            
            <div id="tt24-drop-zone" style="min-height: 400px; border: 2px dashed #b4b9be; padding: 20px; background: #f9f9f9;">
                <p id="tt24-empty-canvas-msg" style="text-align: center; color: #646970; margin-top: 150px;">
                    <?php esc_html_e( 'Add fields to start building your unrestricted form.', '24tt-unrestricted-forms' ); ?>
                </p>
            </div>
        </div>

        <div class="tt24-builder-sidebar" style="flex: 0 0 30%; background: #fff; border: 1px solid #ccd0d4; padding: 20px; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
            
            <div class="tt24-sidebar-tabs" style="border-bottom: 1px solid #ddd; padding-bottom: 10px; margin-bottom: 15px;">
                <button type="button" class="button tt24-tab-btn active" data-target="add-fields">
                    <?php esc_html_e( 'Add Fields', '24tt-unrestricted-forms' ); ?>
                </button>
                <button type="button" class="button tt24-tab-btn" data-target="field-options">
                    <?php esc_html_e( 'Field Options', '24tt-unrestricted-forms' ); ?>
                </button>
                <button type="button" class="button tt24-tab-btn" data-target="form-settings">
                    <?php esc_html_e( 'Settings', '24tt-unrestricted-forms' ); ?>
                </button>
            </div>

            <div id="tt24-tab-add-fields" class="tt24-tab-content">
                <h3><?php esc_html_e( 'Standard Fields', '24tt-unrestricted-forms' ); ?></h3>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <button type="button" class="button tt24-draggable-field" data-type="text"><?php esc_html_e( 'Single Line Text', '24tt-unrestricted-forms' ); ?></button>
                    <button type="button" class="button tt24-draggable-field" data-type="email"><?php esc_html_e( 'Email Address', '24tt-unrestricted-forms' ); ?></button>
                    <button type="button" class="button tt24-draggable-field" data-type="textarea"><?php esc_html_e( 'Paragraph Text', '24tt-unrestricted-forms' ); ?></button>
                    <button type="button" class="button tt24-draggable-field" data-type="submit"><?php esc_html_e( 'Submit Button', '24tt-unrestricted-forms' ); ?></button>
                </div>
            </div>

            <div id="tt24-tab-field-options" class="tt24-tab-content" style="display: none;">
                <p><?php esc_html_e( 'Select a field in the canvas to edit its properties.', '24tt-unrestricted-forms' ); ?></p>
            </div>

            <div id="tt24-tab-form-settings" class="tt24-tab-content" style="display: none; max-height: 600px; overflow-y: auto; padding-right: 10px;">
                
                <h3 style="margin-top: 0; border-bottom: 1px solid #eee; padding-bottom: 5px;"><?php esc_html_e( 'General Settings', '24tt-unrestricted-forms' ); ?></h3>

                <p>
                    <label for="tt24-setting-submit-text"><strong><?php esc_html_e( 'Submit Button Text', '24tt-unrestricted-forms' ); ?></strong></label><br>
                    <input type="text" id="tt24-setting-submit-text" class="widefat" value="Submit">
                </p>

                <p>
                    <label for="tt24-setting-success-action"><strong><?php esc_html_e( 'On Success', '24tt-unrestricted-forms' ); ?></strong></label><br>
                    <select id="tt24-setting-success-action" class="widefat">
                        <option value="message"><?php esc_html_e( 'Show Message', '24tt-unrestricted-forms' ); ?></option>
                        <option value="redirect"><?php esc_html_e( 'Redirect to URL', '24tt-unrestricted-forms' ); ?></option>
                    </select>
                </p>

                <p id="tt24-setting-message-wrapper">
                    <label for="tt24-setting-success-message"><strong><?php esc_html_e( 'Success Message', '24tt-unrestricted-forms' ); ?></strong></label><br>
                    <textarea id="tt24-setting-success-message" class="widefat" rows="3"><?php esc_html_e( 'Thank you! Your submission has been received.', '24tt-unrestricted-forms' ); ?></textarea>
                </p>

                <p id="tt24-setting-redirect-wrapper" style="display: none;">
                    <label for="tt24-setting-success-url"><strong><?php esc_html_e( 'Redirect URL', '24tt-unrestricted-forms' ); ?></strong></label><br>
                    <input type="url" id="tt24-setting-success-url" class="widefat" placeholder="https://...">
                </p>


                <h3 style="margin-top: 30px; border-bottom: 1px solid #eee; padding-bottom: 5px;"><?php esc_html_e( 'Admin Notification', '24tt-unrestricted-forms' ); ?></h3>
                <p>
                    <label>
                        <input type="checkbox" id="tt24-setting-admin-email-enable" checked>
                        <strong><?php esc_html_e( 'Send email to admin on submission', '24tt-unrestricted-forms' ); ?></strong>
                    </label>
                </p>
                <div id="tt24-setting-admin-email-group">
                    <p>
                        <label for="tt24-setting-admin-email-to"><?php esc_html_e( 'Send To', '24tt-unrestricted-forms' ); ?></label><br>
                        <input type="text" id="tt24-setting-admin-email-to" class="widefat" value="{admin_email}">
                        <small style="color: #666;"><?php esc_html_e( 'Use {admin_email} or type a specific email address.', '24tt-unrestricted-forms' ); ?></small>
                    </p>
                    <p>
                        <label for="tt24-setting-admin-email-subject"><?php esc_html_e( 'Email Subject', '24tt-unrestricted-forms' ); ?></label><br>
                        <input type="text" id="tt24-setting-admin-email-subject" class="widefat" value="New Form Submission - {form_title}">
                    </p>
                    <p>
                        <label for="tt24-setting-admin-email-msg"><?php esc_html_e( 'Email Message', '24tt-unrestricted-forms' ); ?></label><br>
                        <textarea id="tt24-setting-admin-email-msg" class="widefat" rows="4">You have received a new form submission. Here are the details:&#10;&#10;{all_fields}</textarea>
                    </p>
                </div>


                <h3 style="margin-top: 30px; border-bottom: 1px solid #eee; padding-bottom: 5px;"><?php esc_html_e( 'User Auto-Responder', '24tt-unrestricted-forms' ); ?></h3>
                <p>
                    <label>
                        <input type="checkbox" id="tt24-setting-user-email-enable">
                        <strong><?php esc_html_e( 'Send confirmation email to user', '24tt-unrestricted-forms' ); ?></strong>
                    </label>
                </p>
                <div id="tt24-setting-user-email-group" style="opacity: 0.5; pointer-events: none;">
                    <p>
                        <label for="tt24-setting-user-email-field"><?php esc_html_e( 'Send To (Select an Email Field)', '24tt-unrestricted-forms' ); ?></label><br>
                        <select id="tt24-setting-user-email-field" class="widefat">
                            <option value=""><?php esc_html_e( '-- Select an Email Field --', '24tt-unrestricted-forms' ); ?></option>
                        </select>
                        <small style="color: #666;"><?php esc_html_e( 'Requires an Email field in your form canvas.', '24tt-unrestricted-forms' ); ?></small>
                    </p>
                    <p>
                        <label for="tt24-setting-user-email-subject"><?php esc_html_e( 'Email Subject', '24tt-unrestricted-forms' ); ?></label><br>
                        <input type="text" id="tt24-setting-user-email-subject" class="widefat" value="Thank you for your submission">
                    </p>
                    <p>
                        <label for="tt24-setting-user-email-msg"><?php esc_html_e( 'Email Message', '24tt-unrestricted-forms' ); ?></label><br>
                        <textarea id="tt24-setting-user-email-msg" class="widefat" rows="4">Hi there,&#10;&#10;Thank you for contacting us! We have received your information and will be in touch shortly.&#10;&#10;Best regards,&#10;The Team</textarea>
                    </p>
                </div>

            </div>

        </div>
    </div>
</div>
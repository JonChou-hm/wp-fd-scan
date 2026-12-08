<?php
/**
 * Plugin Name:       Kainoto Webhook for Contact Form 7
 * Description:       After form submission in Contact Form 7, sends data to a specified webhook URL without waiting for a response.
 * Version:           1.0.6
 * Author:            Kainoto
 * Author URI:        https://kainoto.com
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       kainoto-webhook-for-contact-form-7
 * Requires Plugins:  contact-form-7
 */

// Prevent direct access to the file
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Add CF7 tab for webhook settings
 */
add_filter( 'wpcf7_editor_panels', 'kainoto_webhook_cf7_add_panel' );

function kainoto_webhook_cf7_add_panel( $panels ) {
    $panels['webhook-panel'] = [
        'title'    => __( 'Webhook', 'kainoto-webhook-for-contact-form-7' ),
        'callback' => 'kainoto_webhook_cf7_panel'
    ];
    return $panels;
}

/**
 * Show webhook settings panel
 */
function kainoto_webhook_cf7_panel( $contact_form ) {
    $form_id = $contact_form->id();
    $webhook_url = get_post_meta( $form_id, '_kainoto_webhook_url', true );
    ?>
    <h2><?php echo esc_html( __( 'Webhook Settings', 'kainoto-webhook-for-contact-form-7' ) ); ?></h2>
    
    <fieldset>
        <legend><?php echo esc_html( __( 'Webhook URL', 'kainoto-webhook-for-contact-form-7' ) ); ?></legend>
        
        <table class="form-table">
            <tbody>
                <tr>
                    <th scope="row">
                        <label for="kainoto-webhook-url"><?php echo esc_html( __( 'Webhook URL', 'kainoto-webhook-for-contact-form-7' ) ); ?></label>
                    </th>
                    <td>
                        <input 
                            type="url" 
                            id="kainoto-webhook-url" 
                            name="kainoto-webhook-url" 
                            class="large-text" 
                            value="<?php echo esc_attr( $webhook_url ); ?>"
                            placeholder="https://example.com/webhook"
                        />
                        <p class="description">
                            <?php echo esc_html( __( 'Enter URL for webhook. Leave empty to disable webhook.', 'kainoto-webhook-for-contact-form-7' ) ); ?>
                        </p>
                    </td>
                </tr>
            </tbody>
        </table>
        <?php wp_nonce_field( 'kainoto_webhook_save', 'kainoto_webhook_nonce' ); ?>
    </fieldset>
    <?php
}

/**
 * Add inline script for URL validation in admin panel
 */
add_action( 'admin_enqueue_scripts', 'kainoto_webhook_cf7_admin_scripts' );

function kainoto_webhook_cf7_admin_scripts( $hook_suffix ) {
    // Check if we are in CF7 admin panel
    if ( 'toplevel_page_wpcf7' === $hook_suffix ) {
        wp_add_inline_script( 'jquery', "
            jQuery(document).ready(function($) {
                $('#kainoto-webhook-url').on('blur', function() {
                    var url = $(this).val();
                    var \$description = $(this).siblings('.description');
                    
                    if (url && url.trim() !== '') {
                        // Basic URL validation
                        var urlPattern = /^https?:\\/\\/.+/i;
                        if (!urlPattern.test(url)) {
                            \$description.html('<span style=\"color: #dc3232;\"><strong>Warning:</strong> URL must start with http:// or https://</span>');
                            $(this).css('border-color', '#dc3232');
                        } else {
                            \$description.html('Enter URL for webhook. Leave empty to disable webhook.');
                            $(this).css('border-color', '');
                        }
                    } else {
                        \$description.html('Enter URL for webhook. Leave empty to disable webhook.');
                        $(this).css('border-color', '');
                    }
                });
            });
        " );
    }
}

/**
 * Save webhook settings when the form is saved
 */
add_action( 'wpcf7_save_contact_form', 'kainoto_webhook_cf7_save_settings' );

function kainoto_webhook_cf7_save_settings( $contact_form ) {
    $form_id = $contact_form->id();
    
    // Verify nonce for security
    if ( ! isset( $_POST['kainoto_webhook_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kainoto_webhook_nonce'] ) ), 'kainoto_webhook_save' ) ) {
        return;
    }
    
    if ( isset( $_POST['kainoto-webhook-url'] ) ) {
        $webhook_url = sanitize_url( wp_unslash( $_POST['kainoto-webhook-url'] ) );
        
        if ( empty( $webhook_url ) ) {
            delete_post_meta( $form_id, '_kainoto_webhook_url' );
        } else {
            // Additional validation - check if URL is valid
            if ( filter_var( $webhook_url, FILTER_VALIDATE_URL ) && 
                 ( strpos( $webhook_url, 'http://' ) === 0 || strpos( $webhook_url, 'https://' ) === 0 ) ) {
                update_post_meta( $form_id, '_kainoto_webhook_url', $webhook_url );
            } else {
                // If URL is invalid, don't save it and add an admin notice
                add_action( 'admin_notices', function() {
                    echo '<div class="notice notice-error is-dismissible"><p>' . 
                         esc_html__( 'Webhook URL is not valid. Please make sure it starts with http:// or https://.', 'kainoto-webhook-for-contact-form-7' ) . 
                         '</p></div>';
                });
            }
        }
    }
}

/**
 * Log timing information for performance debugging.
 *
 * @param string $event Event name.
 * @param float $current_time Current timestamp.
 * @param float $start_time Initial start timestamp.
 */
function kainoto_webhook_cf7_log_timing( $event, $current_time, $start_time = null ) {
    $elapsed = $start_time ? round( ( $current_time - $start_time ) * 1000, 2 ) : 0;
    // Use GMT date to avoid issues with runtime timezone changes
    $timestamp = gmdate( 'Y-m-d H:i:s', $current_time );

    // Log to WordPress debug log only when debugging is enabled.
    // Avoid logging in production by checking both WP_DEBUG and WP_DEBUG_LOG.
    if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- only run when debugging is enabled
        error_log( sprintf( '[KAINOTO WEBHOOK CF7] %s | %s | +%sms', $timestamp, $event, $elapsed ) );
    }
    
    // Also log to a custom file for easier tracking in uploads directory
    $upload_dir = wp_upload_dir();
    $log_dir = trailingslashit( $upload_dir['basedir'] ) . 'kainoto-webhook-for-contact-form-7';
    
    // Create directory if it doesn't exist
    if ( ! file_exists( $log_dir ) ) {
        wp_mkdir_p( $log_dir );
    }
    
    $log_file = trailingslashit( $log_dir ) . 'timing.log';
    $log_message = sprintf( "[%s] %s | +%sms\n", $timestamp, $event, $elapsed );
    
    // Use WordPress filesystem API or fallback to file_put_contents with error handling
    if ( function_exists( 'WP_Filesystem' ) ) {
        global $wp_filesystem;
        if ( empty( $wp_filesystem ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }
        if ( ! empty( $wp_filesystem ) ) {
            $existing_content = $wp_filesystem->exists( $log_file ) ? $wp_filesystem->get_contents( $log_file ) : '';
            $wp_filesystem->put_contents( $log_file, $existing_content . $log_message, FS_CHMOD_FILE );
        }
    } else {
        // Fallback for when WP_Filesystem is not available
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_put_contents_file_put_contents
        file_put_contents( $log_file, $log_message, FILE_APPEND | LOCK_EX );
    }
}

/**
 * Send CF7 data to specified webhook URL.
 *
 * @param WPCF7_ContactForm $contact_form Form object.
 * @param array $result Form submission results.
 */
function kainoto_webhook_cf7_send_to_webhook( $contact_form, &$result ) {
    // Start timing the webhook process
    $start_time = microtime( true );
    
    // Log entry point
    kainoto_webhook_cf7_log_timing( 'WEBHOOK_START', $start_time );
    
    // Get webhook URL from form settings
    $form_id = $contact_form->id();
    $webhook_url = get_post_meta( $form_id, '_kainoto_webhook_url', true );
    
    kainoto_webhook_cf7_log_timing( 'WEBHOOK_URL_RETRIEVED', microtime( true ), $start_time );
    
    // If webhook URL is not set, do nothing
    if ( empty( $webhook_url ) ) {
        kainoto_webhook_cf7_log_timing( 'WEBHOOK_NO_URL', microtime( true ), $start_time );
        return;
    }

    // Get data that was entered into the form
    $submission = WPCF7_Submission::get_instance();
    if ( ! $submission ) {
        kainoto_webhook_cf7_log_timing( 'WEBHOOK_NO_SUBMISSION', microtime( true ), $start_time );
        return;
    }
    
    $posted_data = $submission->get_posted_data();
    kainoto_webhook_cf7_log_timing( 'WEBHOOK_DATA_RETRIEVED', microtime( true ), $start_time );

    // Schedule webhook to run after page response is sent
    add_action( 'shutdown', function() use ( $webhook_url, $posted_data, $start_time ) {
        $shutdown_time = microtime( true );
        kainoto_webhook_cf7_log_timing( 'WEBHOOK_SHUTDOWN_START', $shutdown_time, $start_time );
        
        // Prepare data for sending in JSON format
        $args = [
            'body'        => wp_json_encode( $posted_data ),
            'headers'     => [
                'Content-Type' => 'application/json; charset=UTF-8',
            ],
            'timeout'     => 2,       // Reduced timeout for faster failure
            'blocking'    => false,   // Non-blocking request
            'data_format' => 'body',
            'sslverify'   => false,   // Skip SSL verification for speed
        ];

        kainoto_webhook_cf7_log_timing( 'WEBHOOK_ARGS_PREPARED', microtime( true ), $start_time );

        // Send data to webhook
        $response = wp_remote_post( $webhook_url, $args );
        
        $end_time = microtime( true );
        kainoto_webhook_cf7_log_timing( 'WEBHOOK_SENT', $end_time, $start_time );
        
        // Log any errors
        if ( is_wp_error( $response ) ) {
            kainoto_webhook_cf7_log_timing( 'WEBHOOK_ERROR: ' . $response->get_error_message(), $end_time, $start_time );
        }
    });
    
    kainoto_webhook_cf7_log_timing( 'WEBHOOK_SCHEDULED', microtime( true ), $start_time );
}

/**
 * Track CF7 form processing start
 */
function kainoto_webhook_cf7_track_start() {
    kainoto_webhook_cf7_log_timing( 'CF7_FORM_PROCESSING_START', microtime( true ) );
}

/**
 * Track CF7 form processing end
 */
function kainoto_webhook_cf7_track_end() {
    kainoto_webhook_cf7_log_timing( 'CF7_FORM_PROCESSING_END', microtime( true ) );
}

// Hook timing functions to track overall CF7 performance
add_action( 'wpcf7_before_send_mail', 'kainoto_webhook_cf7_track_start', 1 );
add_action( 'wpcf7_mail_sent', 'kainoto_webhook_cf7_track_end', 999 );

// Hook our function to CF7 hook 'wpcf7_submit'
// This is triggered after CF7 validates all fields, but we schedule actual sending for shutdown
add_action( 'wpcf7_submit', 'kainoto_webhook_cf7_send_to_webhook', 10, 2 );


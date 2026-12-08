<?php
/**
 * AJAX functionality for Sticky Mobile Buttons
 */

class STMBU_Ajax {
    
    public function init() {
        add_action('wp_ajax_stmbu_upload_icon', array($this, 'ajax_upload_icon'));
    }
    
    // AJAX handler for loading icons
    public function ajax_upload_icon() {
        // Checking nonce and permissions
        if (!check_ajax_referer('stmbu_upload_nonce', 'nonce', false) || !current_user_can('upload_files')) {
            wp_send_json_error(esc_html__('Unauthorized access.', 'sticky-mobile-buttons'));
            return;
        }
        
        // Checking for file availability
        if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
            wp_send_json_error(esc_html__('No file uploaded.', 'sticky-mobile-buttons'));
            return;
        }
        
        // Assignment with ignoring warning (we check the data below)
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $file = $_FILES['file'];
        
        // Checking all required file fields
        $required_keys = array('name', 'type', 'tmp_name', 'error', 'size');
        foreach ($required_keys as $key) {
            if (!isset($file[$key])) {
                wp_send_json_error(esc_html__('Invalid file data.', 'sticky-mobile-buttons'));
                return;
            }
        }
        
        // Checking for boot errors
        if ($file['error'] !== UPLOAD_ERR_OK) {
            wp_send_json_error(esc_html__('File upload error.', 'sticky-mobile-buttons'));
            return;
        }
        
        // Verifying that the file was uploaded via HTTP POST
        if (!is_uploaded_file($file['tmp_name'])) {
            wp_send_json_error(esc_html__('Invalid file upload.', 'sticky-mobile-buttons'));
            return;
        }
        
        // File upload processing
        if (!function_exists('wp_handle_upload')) {
            require_once(ABSPATH . 'wp-admin/includes/file.php');
        }
        
        // Preparing file data with sanitization
        $uploadedfile = array(
            'name' => sanitize_file_name($file['name']),
            'type' => sanitize_text_field($file['type']),
            'tmp_name' => $file['tmp_name'],
            'error' => intval($file['error']),
            'size' => intval($file['size'])
        );
        
        $upload_overrides = array('test_form' => false);
        $movefile = wp_handle_upload($uploadedfile, $upload_overrides);
        
        if ($movefile && !isset($movefile['error'])) {
            // Creating an attachment
            $attachment = array(
                'post_mime_type' => $movefile['type'],
                'post_title' => preg_replace('/\.[^.]+$/', '', basename($movefile['file'])),
                'post_content' => '',
                'post_status' => 'inherit'
            );
            
            $attach_id = wp_insert_attachment($attachment, $movefile['file']);
            
            if (!is_wp_error($attach_id)) {
                require_once(ABSPATH . 'wp-admin/includes/image.php');
                $attach_data = wp_generate_attachment_metadata($attach_id, $movefile['file']);
                wp_update_attachment_metadata($attach_id, $attach_data);
                
                // Image optimization
                $this->optimize_image($movefile['file']);
                
                wp_send_json_success(array(
                    'id' => $attach_id,
                    'url' => wp_get_attachment_url($attach_id)
                ));
            }
        } else {
            // Handling a download error
            $error_message = isset($movefile['error']) ? $movefile['error'] : __('Upload failed.', 'sticky-mobile-buttons');
            wp_send_json_error(esc_html($error_message));
        }
    }
    
    // Image optimization
    private function optimize_image($file_path) {
        if (function_exists('wp_get_image_editor')) {
            $editor = wp_get_image_editor($file_path);
            if (!is_wp_error($editor)) {
                // Resize to 80x80px (2x for Retina)
                $editor->resize(80, 80, true);
                
                // Setting the compression quality
                $editor->set_quality(80);
                
                // Saving an image
                $editor->save($file_path);
            }
        }
    }
}
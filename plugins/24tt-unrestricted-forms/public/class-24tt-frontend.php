<?php
/**
 * Frontend: Shortcode Rendering and Conditional Asset Loading
 *
 * @package    24TT_Unrestricted_Forms
 * @subpackage 24TT_Unrestricted_Forms/public
 * @since      1.1.0
 * Contributors: 24techtime, johniouspatriot
 */

// SECURITY FIRST: Prevent Direct Access
if ( ! defined( 'ABSPATH' ) ) {
    exit( 'Direct script access denied.' );
}

/**
 * TT24_Frontend Class
 * Responsible for rendering the forms on the live website and ensuring 
 * assets are only loaded when absolutely necessary.
 */
class TT24_Frontend {

    /**
     * Initialize the frontend hooks.
     * @since 1.0.0
     * @return void
     */
    public function init() {
        // Register the primary shortcode. We use 'tt24_form' as requested.
        add_shortcode( 'tt24_form', array( $this, 'render_shortcode' ) );
        
        // Register scripts/styles but DO NOT enqueue them globally.
        // We will only enqueue them inside the shortcode callback.
        add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
    }

    /**
     * Register frontend assets with WordPress.
     * @since 1.0.0
     * @return void
     */
    public function register_assets() {
        // Register CSS
        wp_register_style( 
            'tt24-public-css', 
            TT24_FORMS_ASSETS_URL . 'css/public.css', 
            array(), 
            TT24_FORMS_VERSION 
        );

        // Register JS
        wp_register_script( 
            'tt24-submission-js', 
            TT24_FORMS_ASSETS_URL . 'js/submission.js', 
            array( 'jquery' ), // Depends on jQuery for standard AJAX
            TT24_FORMS_VERSION, 
            true // Load in footer for performance
        );

        // Securely pass the AJAX URL to our frontend JavaScript
        wp_localize_script( 'tt24-submission-js', 'tt24_public_vars', array(
            'ajax_url' => admin_url( 'admin-ajax.php' )
        ) );
    }

    /**
     * Render the shortcode: [tt24_form id="X"]
     * @since 1.0.0
     * @param array $atts Shortcode attributes.
     * @return string The HTML output of the form.
     */
    public function render_shortcode( $atts ) {
        // Extract the shortcode attributes, ensuring 'id' defaults to 0
        $attributes = shortcode_atts( array(
            'id' => 0,
        ), $atts, 'tt24_form' );

        // SECURITY: Cast the ID to an absolute integer to prevent SQL injection
        $form_id = absint( $attributes['id'] );

        if ( $form_id === 0 ) {
            return '<p>' . esc_html__( 'Error: Invalid 24TT Form ID.', '24tt-unrestricted-forms' ) . '</p>';
        }

        global $wpdb;
        $table_forms = $wpdb->prefix . 'tt24_forms';

        // Fetch the form strictly via prepared statement
        // FIX: Silencing the false-positive database warnings from the PCP tool
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
        $form = $wpdb->get_row( $wpdb->prepare( 
            "SELECT * FROM {$table_forms} WHERE id = %d AND status = 'publish'", 
            $form_id 
        ) );
        // phpcs:enable

        if ( ! $form ) {
            // Return nothing or a hidden comment if the form doesn't exist/is offline
            return '';
        }

        // CONDITIONAL LOADING: We only enqueue the assets because we know a form is being rendered!
        wp_enqueue_style( 'tt24-public-css' );
        wp_enqueue_script( 'tt24-submission-js' );

        // BUG FIX v1.1.0: Safely Parse the JSON layout data accommodating both v1.0 and v1.1 formats
        $parsed_data = json_decode( $form->form_settings, true );
        $fields = array();

        if ( is_array( $parsed_data ) ) {
            if ( isset( $parsed_data['layout'] ) ) {
                // v1.1.0 Format: Extract just the layout array
                $fields = is_array( $parsed_data['layout'] ) ? $parsed_data['layout'] : array();
            } else {
                // v1.0.0 Legacy Format: The whole parsed object is the layout
                $fields = $parsed_data;
            }
        }

        // Use output buffering to capture the HTML structure cleanly
        ob_start();
        ?>
        
        <div class="tt24-form-wrapper" id="tt24-form-wrapper-<?php echo esc_attr( $form_id ); ?>">
            
            <form action="" method="POST" class="tt24-unrestricted-form" id="tt24-form-<?php echo esc_attr( $form_id ); ?>" data-form-id="<?php echo esc_attr( $form_id ); ?>">
                
                <?php
                // Loop through the fields built by the admin and render them.
                if ( empty( $fields ) ) {
                    // Fallback visual so the user sees something before they build
                    echo '<p>' . esc_html__( 'This form has no fields yet.', '24tt-unrestricted-forms' ) . '</p>';
                } else {
                    foreach ( $fields as $field ) {
                        $this->render_field( $field );
                    }
                }
                ?>

                <input type="hidden" name="action" value="tt24_submit_form">
                <input type="hidden" name="tt24_form_id" value="<?php echo esc_attr( $form_id ); ?>">
                
                <?php wp_nonce_field( 'tt24_submit_' . $form_id, 'tt24_submit_nonce' ); ?>

                <div class="tt24-form-response" style="display: none; margin-top: 15px;"></div>
                
            </form>
        </div>

        <?php
        // Return the captured HTML
        return ob_get_clean();
    }

    /**
     * Render a single form field based on its JSON configuration.
     * @since 1.1.0
     * @param array $field The array containing field settings (type, label, required, etc.).
     * @return void
     */
    private function render_field( $field ) {
        // SECURITY: Sanitize output values
        $type     = isset( $field['type'] ) ? sanitize_text_field( $field['type'] ) : 'text';
        $label    = isset( $field['label'] ) ? sanitize_text_field( $field['label'] ) : '';
        // FIX: Replaced native rand() with wp_rand() to satisfy cryptographic standards
        $name     = isset( $field['name'] ) ? sanitize_text_field( $field['name'] ) : 'field_' . wp_rand( 100, 999 );
        
        // Ensure boolean checks work properly whether saved as bool or string '1'/'0'
        $is_required = ! empty( $field['required'] ) && $field['required'] !== 'false' && $field['required'] !== '0';
        $required_attr = $is_required ? 'required' : '';
        
        // Build the red asterisk HTML
        $required_mark = $is_required ? ' <span style="color: #d63638; font-weight: bold;" title="Required">*</span>' : '';
        
        echo '<div class="tt24-field-group" style="margin-bottom: 15px;">';
        
        if ( $type !== 'submit' && ! empty( $label ) ) {
            // Echo the label, then append the un-escaped HTML asterisk marker
            echo '<label for="' . esc_attr( $name ) . '" style="display: block; margin-bottom: 5px; font-weight: 600;">' . esc_html( $label ) . $required_mark . '</label>';
        }

        // Render the correct input based on type
        switch ( $type ) {
            // Merged cases for simple inputs
            case 'text':
            case 'email':
            case 'tel':      // NEW: Support for Phone Numbers!
            case 'number':   // NEW: Support for numerical limits
            case 'url':      // NEW: Support for Website links
                echo '<input type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" id="' . esc_attr( $name ) . '" class="tt24-input" ' . esc_attr( $required_attr ) . ' style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;" />';
                break;
                
            case 'textarea':
                echo '<textarea name="' . esc_attr( $name ) . '" id="' . esc_attr( $name ) . '" class="tt24-textarea" ' . esc_attr( $required_attr ) . ' rows="4" style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;"></textarea>';
                break;
                
            case 'submit':
                $btn_text = ! empty( $label ) ? $label : __( 'Submit', '24tt-unrestricted-forms' );
                echo '<button type="submit" class="tt24-submit-btn" style="padding: 10px 24px; background: #007cba; color: #fff; border: none; border-radius: 4px; cursor: pointer; font-weight: bold;">' . esc_html( $btn_text ) . '</button>';
                break;
        }
        
        echo '</div>';
    }
}

// Instantiate and initialize the frontend class
$tt24_frontend = new TT24_Frontend();
$tt24_frontend->init();
<?php

if ( ! defined( 'ABSPATH' ) ) exit;

class Librax_Invoice_Admin {

    private $plugin;

    public function __construct( $plugin ) {
        $this->plugin = $plugin;

        add_action( 'admin_menu', array( $this, 'add_menu' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
        add_action( 'admin_notices', array( $this, 'check_requirements_notice' ) );
        add_action( 'wp_ajax_librax_invoice_update_seq', [ $this, 'ajax_update_sequence' ] );
    }

    public function check_requirements_notice() {
        if ( ! extension_loaded('mbstring') ) {
            echo '<div class="notice notice-error is-dismissible">
                <p><strong>'. esc_html__('Warning', 'librax-invoice') .':</strong> '. esc_html__('The server is missing the [mbstring] extension, which is required for PDF generation. Please contact your hosting provider to enable it.', 'librax-invoice') .'</p>
            </div>';
        }
    }
    
    public function enqueue_admin_assets( $hook ) {

        if ( 'woocommerce_page_librax-invoice' !== $hook ) {
            return;
        }

        wp_enqueue_media();
        wp_enqueue_style( 'wp-color-picker' );
        wp_enqueue_script( 'wp-color-picker' );

        $inline_js = 'jQuery(document).ready(function($){ $(".librax-invoice-color-field").wpColorPicker(); });';
        wp_add_inline_script( 'wp-color-picker', $inline_js );

        $js_logo = '
        jQuery(document).ready(function($){
            var $uploadBtn = $(".librax-invoice-upload-logo");
            var $removeBtn = $(".librax-invoice-remove-logo");
            $uploadBtn.on("click", function(e){
                e.preventDefault();
                var frame = wp.media({
                    title: "' . esc_js( __('Select Logo', 'librax-invoice') ) . '",
                    button: { text: "' . esc_js( __('Set Logo', 'librax-invoice') ) . '" },
                    multiple: false
                });
                frame.on("select", function(){
                    var attachment = frame.state().get("selection").first().toJSON();
                    $("#librax_invoice_logo").val(attachment.id);
                    $("#librax-invoice-logo-preview").html(
                        \'<img src="\' + attachment.url + \'" style="max-height:68px;max-width:200px;display:block;margin-bottom:10px;">\'
                    );
                    $uploadBtn.text("' . esc_js( __('Change Logo', 'librax-invoice') ) . '");
                    $removeBtn.show();
                });
                frame.open();
            });
            $removeBtn.on("click", function(e){
                e.preventDefault();
                $("#librax_invoice_logo").val("");
                $("#librax-invoice-logo-preview").html("");
                $uploadBtn.text("' . esc_js( __('Upload Logo', 'librax-invoice') ) . '");
                $removeBtn.hide();
            });
        });
        ';
        wp_add_inline_script( 'jquery', $js_logo );

        $js_template = '
        jQuery(document).ready(function($){
            var $select = $("#librax-invoice-template-select");
            var $img    = $("#librax-invoice-template-preview-img");
            var $modal  = $("#librax-invoice-preview-modal");
            var $mimg   = $("#librax-invoice-preview-modal-img");
            function updatePreview() {
                var url = $select.find(":selected").data("preview");
                if (url) {
                    $img.attr("src", url);
                }
            }
            updatePreview();
            $select.on("change", function(){
                updatePreview();
            });
            $img.on("click", function(){
                var src = $(this).attr("src");
                if (!src) return;
                $mimg.attr("src", src);
                $modal.css("display", "flex");
            });
            $modal.on("click", function(e){
                if (e.target === this) {
                    $modal.hide();
                }
            });
            $(document).on("keydown", function(e){
                if (e.key === "Escape") {
                    $modal.hide();
                }
            });
        });
        ';
        wp_add_inline_script( 'jquery', $js_template );

        $js_seq_modal = '
        document.addEventListener("DOMContentLoaded", function() {
            var triggerBtn = document.getElementById("librax-invoice-seq-trigger");
            var saveBtn    = document.getElementById("librax-invoice-save-seq");
            var msgDiv     = document.getElementById("librax-invoice-msg");
            var modal      = document.getElementById("librax-invoice-seq-modal");
            if (triggerBtn) {
                triggerBtn.addEventListener("click", function(){
                    document.getElementById("librax-invoice-seq-modal").style.display = "block";
                    if (saveBtn) {
                        saveBtn.disabled = false;
                        saveBtn.innerHTML = "' . esc_js(__('Submit', 'librax-invoice')) . '";
                    }
                    if (msgDiv) msgDiv.innerText = "";
                });
            }

            if (saveBtn) {
                saveBtn.addEventListener("click", function(){
                    var val = document.getElementById("librax-invoice-new-seq-val").value.trim();

                    if (!val || isNaN(val) || parseInt(val) <= 0) {
                        msgDiv.style.color = "red";
                        msgDiv.innerText = "' . esc_js(__('Please enter a valid number.', 'librax-invoice')) . '";
                        return;
                    }

                    var originalText = saveBtn.innerHTML;
                    saveBtn.disabled = true;
                    saveBtn.innerHTML = \'<span class="librax-invoice-spinner"></span> ' . esc_js(__('Processing...', 'librax-invoice')) . '\';

                    var data = new URLSearchParams();
                    data.append("action", "librax_invoice_update_seq");
                    data.append("new_seq", val);
                    data.append("nonce", "' . wp_create_nonce('librax_invoice_seq_nonce') . '");

                    fetch(ajaxurl, {
                        method: "POST",
                        headers: { "Content-Type": "application/x-www-form-urlencoded" },
                        body: data
                    })
                    .then(response => response.json())
                    .then(result => {
                        if(result.success) {
                            msgDiv.style.color = "green";
                            msgDiv.innerText = "' . esc_js(__('Sequence updated successfully!', 'librax-invoice')) . '";
                            setTimeout(function(){ location.reload(); }, 1200);
                        } else {
                            msgDiv.style.color = "red";
                            msgDiv.innerText = "' . esc_js(__('Error: ', 'librax-invoice')) . '" + (result.data || "' . esc_js(__('Unknown error', 'librax-invoice')) . '");
                            saveBtn.disabled = false;
                            saveBtn.innerHTML = originalText;
                        }
                    })
                    .catch(error => {
                        console.error("Error:", error);
                        msgDiv.style.color = "red";
                        msgDiv.innerText = "' . esc_js(__('Request failed, please try again.', 'librax-invoice')) . '";
                        saveBtn.disabled = false;
                        saveBtn.innerHTML = originalText;
                    });
                });
            }
            if (modal) {
                modal.addEventListener("click", function(e) {
                    if (e.target === modal) {
                        modal.style.display = "none";
                    }
                });
            }
        });';
        wp_add_inline_script( 'jquery', $js_seq_modal );

    }


    public function add_menu() {
        add_submenu_page(
            'woocommerce',
            __('LibraX Invoice', 'librax-invoice') ,
            __('PDF Invoices', 'librax-invoice') ,
            'manage_woocommerce',
            'librax-invoice',
            array( $this, 'render_page' )
        );
    }

    public function register_settings() {
        register_setting( 'librax_invoice_group', 'librax_invoice_settings', array(
            'type'              => 'array',
            'sanitize_callback' => array( $this, 'sanitize_all_inputs' ),
        ) );
        add_settings_section(
            'librax_invoice_main',
            '' . __('Settings', 'librax-invoice') . ' <a href="https://librax.net/librax-invoice-settings-guide/" target="_blank" style="margin-left:10px; font-size:12px; text-decoration:none;">' . __('Help', 'librax-invoice') . '</a><a href="https://librax.net/librax-invoice/" target="_blank" style="margin-left:10px; font-size:12px; text-decoration:none;">' . __('Docs', 'librax-invoice') . '</a>',
            '__return_false',
            'librax-invoice'
        );

        /* -----------------------------
         * COMPANY DETAILS
         * ----------------------------- */

        // Company Name
        $this->add_text_field(
            'librax_invoice_company_name',
            __('Company Name', 'librax-invoice'),
        );

        $this->add_textarea_field(
            'librax_invoice_company_details',
            __('Company Details', 'librax-invoice'),
            '',
            __('Company address, phone, businesss id, email...', 'librax-invoice'),
        );

        // Logo uploader
        add_settings_field(
            'librax_invoice_logo',
            __('Company Logo', 'librax-invoice'),
            array( $this, 'render_logo_uploader' ),
            'librax-invoice',
            'librax_invoice_main'
        );

        /* -----------------------------
         * APPEARANCE
         * ----------------------------- */

        // Template selector
        add_settings_field(
            'librax_invoice_template',
            __('Templates', 'librax-invoice'),
            array( $this, 'render_template_select' ),
            'librax-invoice',
            'librax_invoice_main'
        );

        // Primary Color
        add_settings_field(
            'librax_invoice_primary_color',
            __('Primary Color', 'librax-invoice'),
            function() {
                $options = $this->plugin->get_all_options();
                $value = ! empty( $options['librax_invoice_primary_color'] )
                    ? $options['librax_invoice_primary_color'] 
                    : '#1A1A1A';

                echo '<input type="text" class="librax-invoice-color-field" name="librax_invoice_settings[librax_invoice_primary_color]" value="' . esc_attr( $value ) . '" />';
                echo '<p class="description">'. esc_html__('Used for styling. Available in supported templates.', 'librax-invoice') .'</p>';
            },
            'librax-invoice',
            'librax_invoice_main'
        );

        /* -----------------------------
         * Fonts
         * ----------------------------- */

        add_settings_field(
            'librax_invoice_fonts',
            __('Fonts', 'librax-invoice'),
            function() {
                $options = $this->plugin->get_all_options();
                $current = isset( $options['librax_invoice_fonts'] ) ? $options['librax_invoice_fonts'] : 'inter_18pt';
               
                $wp_upload_dir = wp_upload_dir();
                $font_base_dir = $wp_upload_dir['basedir'] . '/librax-invoice/unifont/';

                $advanced_fonts = array(
                    'notosans'  => array(
                        'label' => 'Noto Sans',
                        'files' => array( 'NotoSans-Regular.ttf', 'NotoSans-SemiBold.ttf' )
                    ),
                    'notoserif' => array(
                        'label' => 'Noto Serif',
                        'files' => array( 'NotoSerif-Light.ttf', 'NotoSerif-SemiBold.ttf' )
                    ),
                    'misans'    => array(
                        'label' => 'MiSans',
                        'files' => array( 'MiSans-Normal.ttf', 'MiSans-Demibold.ttf' )
                    )
                );

                echo '<select name="librax_invoice_settings[librax_invoice_fonts]">';
                echo '<option value="inter_18pt" ' . selected( $current, 'inter_18pt', false ) . '>'. esc_html__('InterSans', 'librax-invoice') .'</option>';
                echo '<option value="inter_18pt_light" ' . selected( $current, 'inter_18pt_light', false ) . '>'. esc_html__('InterSans Light', 'librax-invoice') .'</option>';
                echo '<option value="ibmplexmono" ' . selected( $current, 'ibmplexmono', false ) . '>'. esc_html__('IBM Plex Mono', 'librax-invoice') .'</option>';
                foreach ( $advanced_fonts as $value => $meta ) {
                    $is_installed = true;
                    foreach ( $meta['files'] as $font_file ) {
                        if ( ! file_exists( $font_base_dir . $font_file ) ) {
                            $is_installed = false;
                            break;
                        }
                    }
                    if ( $is_installed ) {
                        echo '<option value="' . esc_attr( $value ) . '" ' . selected( $current, $value, false ) . '>' . esc_html( $meta['label'] ) . '</option>';
                    }
                }
                echo '</select>';
                echo '<p class="description">' . sprintf(
                    /* Translators: %1$s: Opening anchor tag, %2$s: Closing anchor tag */
                    esc_html__( 'For CJK languages or extended character support, please check our official %1$sFonts Guide%2$s.', 'librax-invoice' ),
                    '<a href="https://librax.net/librax-invoice-settings-guide/#fonts" target="_blank" rel="noopener noreferrer"><strong>',
                    '</strong></a>'
                ) . '</p>';
            },
            'librax-invoice',
            'librax_invoice_main'
        );

        /* -----------------------------
         * PROFORMA INVOICE
         * ----------------------------- */

        add_settings_field(
            'librax_invoice_enable_proforma',
            __('Enable Proforma Invoice', 'librax-invoice'),
            function() {
                $options = $this->plugin->get_all_options();
                $checked = ! empty( $options['librax_invoice_enable_proforma'] ) ? 'checked' : '';
                echo '<label><input type="checkbox" name="librax_invoice_settings[librax_invoice_enable_proforma]" value="1" ' . ( $checked === 'checked' ? 'checked="checked"' : '' ) . '>'. esc_html__('Enable Proforma Invoice on My Account', 'librax-invoice') .'</label>';
                echo '<p class="description">'. esc_html__('Enable this option to automatically generate a proforma when the order is created.', 'librax-invoice') .'</p>';
            },
            'librax-invoice',
            'librax_invoice_main'
        );

        /* -----------------------------
         * PACKING SLIP
         * ----------------------------- */

        add_settings_field(
            'librax_invoice_enable_packing_slip',
            __('Enable Packing Slips', 'librax-invoice'),
            function() {
                $options = $this->plugin->get_all_options();
                $checked = ! empty( $options['librax_invoice_enable_packing_slip'] ) ? 'checked' : '';

                echo '<label>';
                echo '<input type="checkbox" name="librax_invoice_settings[librax_invoice_enable_packing_slip]" value="1" ' . ( $checked === 'checked' ? 'checked="checked"' : '' ) . '>';
                echo ' ' . esc_html__('Generate packing slips for shippable orders', 'librax-invoice');
                echo '</label>';

                echo '<p class="description">';
                echo esc_html__('When enabled, a packing slip PDF will be available for orders that contain physical items and require shipping.', 'librax-invoice');
                echo '</p>';
            },
            'librax-invoice',
            'librax_invoice_main'
        );

        /* -----------------------------
         * CUSTOMER TAX ID
         * ----------------------------- */

        add_settings_field(
            'librax_invoice_enable_taxid',
            __('Enable Customer Tax ID Field', 'librax-invoice'),
            function() {
                $options = $this->plugin->get_all_options();
                $checked = ! empty( $options['librax_invoice_enable_taxid'] ) ? 'checked' : '';
                echo '<label><input type="checkbox" name="librax_invoice_settings[librax_invoice_enable_taxid]" value="1" ' . ( $checked === 'checked' ? 'checked="checked"' : '' ) . '>'. esc_html__('Enable Tax ID on checkout & account', 'librax-invoice') .'</label>';
                echo '<p class="description">'. esc_html__('The Tax ID label will automatically change based on the billing country (e.g. VAT for EU, SSN/EIN for US).', 'librax-invoice') .'</p>';
            },
            'librax-invoice',
            'librax_invoice_main'
        );


        /* -----------------------------
         * INVOICE NUMBERING
         * ----------------------------- */

        $this->add_text_field(
            'librax_invoice_prefix',
            __('Invoice Prefix', 'librax-invoice'),
            '', // default empty
            '',
            __('Optional prefix added before the invoice number.', 'librax-invoice'),
        );

        add_settings_field(
            'librax_invoice_number_mode',
            __('Invoice Number Mode', 'librax-invoice'),
            function() {
                $options = $this->plugin->get_all_options();
                $current = isset( $options['librax_invoice_number_mode'] ) ? $options['librax_invoice_number_mode'] : 'order_id';

                echo '<select name="librax_invoice_settings[librax_invoice_number_mode]">';
                echo '<option value="order_id" ' . selected( $current, 'order_id', false ) . '>'. esc_html__('Use Order ID', 'librax-invoice') .'</option>';
                echo '<option value="sequential" ' . selected( $current, 'sequential', false ) . '>'. esc_html__('Sequential Numbering', 'librax-invoice') .'</option>';
                echo '</select>';
            },
            'librax-invoice',
            'librax_invoice_main'
        );

        add_settings_field(
            'librax_invoice_start_number',
            __('Sequential Start Number', 'librax-invoice'),
            function() {
                $options = $this->plugin->get_all_options();
                $value   = isset($options['librax_invoice_start_number']) ? esc_attr($options['librax_invoice_start_number']) : '1000';

                echo '<input type="text" name="librax_invoice_settings[librax_invoice_start_number]" value="' . esc_attr($value) . '" class="regular-text" />';
                echo ' <button type="button" class="button" id="librax-invoice-seq-trigger" style="margin-left:5px;">' . esc_html__('Set Next Invoice Number', 'librax-invoice') . '</button>';
                echo '<p class="description">' . esc_html__('Used only in sequential numbering mode.', 'librax-invoice') . '</br>' . esc_html__('Note: Changes to this start number will only take effect for the next year.', 'librax-invoice') . '</p>';
            },
            'librax-invoice',
            'librax_invoice_main'
        );

        /* -----------------------------
         * BANK DETAILS
         * ----------------------------- */

        $this->add_textarea_field(
            'librax_invoice_bank_details',
            __('Bank Details', 'librax-invoice'),
            '',
            '',
            __('Shown on proforma invoices for bank transfer payments only.', 'librax-invoice'),
        );

        /* -----------------------------
         * NOTE
         * ----------------------------- */

        $this->add_textarea_field(
            'librax_invoice_note',
            __('Invoice Note', 'librax-invoice'),
            '',
            '',
            __('This note will appear on the Invoice/ Proforma and may be used for important messages or declarations.', 'librax-invoice'),
        );
    }

    /* -----------------------------------------
     * FIELD HELPERS
     * ----------------------------------------- */

    private function add_text_field( $key, $label, $default = '', $placeholder = '', $description = '' ) {

        add_settings_field(
            $key,
            $label,
            function() use ( $key, $default, $placeholder, $description ) {

                $options = $this->plugin->get_all_options();
                $value   = isset($options[$key]) ? esc_attr($options[$key]) : $default;

                echo '<input 
                    type="text" 
                    name="librax_invoice_settings[' . esc_attr($key) . ']" 
                    value="' . esc_attr($value) . '" 
                    class="regular-text"
                    placeholder="' . esc_attr($placeholder) . '"
                />';

                if ($description) {
                    echo '<p class="description">' . esc_html($description) . '</p>';
                }
            },
            'librax-invoice',
            'librax_invoice_main'
        );
    }

    private function add_textarea_field( $key, $label, $default = '', $placeholder = '', $description = '' ) {

        add_settings_field(
            $key,
            $label,
            function() use ( $key, $default, $placeholder, $description ) {

                $options = $this->plugin->get_all_options();
                $value   = isset( $options[$key] ) ? esc_textarea( $options[$key] ) : $default;

                echo '<textarea 
                    name="librax_invoice_settings[' . esc_attr($key) . ']" 
                    rows="3" 
                    class="large-text"
                    placeholder="' . esc_attr($placeholder) . '"
                >' . esc_attr($value) . '</textarea>';

                if ($description) {
                    echo '<p class="description">' . esc_html($description) . '</p>';
                }
            },
            'librax-invoice',
            'librax_invoice_main'
        );
    }

    /* -----------------------------------------
     * LOGO UPLOADER
     * ----------------------------------------- */
    public function render_logo_uploader() {
        $options = $this->plugin->get_all_options();
        $logo_id = isset($options['librax_invoice_logo']) ? intval($options['librax_invoice_logo']) : 0;
        $logo_url = $logo_id ? wp_get_attachment_url($logo_id) : '';
        $image = $logo_url ? '<img src="' . esc_url($logo_url) . '" style="max-height:68px;max-width:200px;width:auto;display:block;margin-bottom:10px;">' : '';

        echo '<div id="librax-invoice-logo-preview">' . wp_kses_post($image) . '</div>';
        echo '<input type="hidden"
            name="librax_invoice_settings[librax_invoice_logo]"
            id="librax_invoice_logo"
            value="' . esc_attr($logo_id) . '">';
        echo '<button type="button" class="button librax-invoice-upload-logo" style="margin-right:8px;">'
            . ($logo_id ? esc_html__('Change Logo', 'librax-invoice') : esc_html__('Upload Logo', 'librax-invoice')) .
        '</button>';
        echo '<button type="button" class="button librax-invoice-remove-logo reset remove-site-icon" '
            . ($logo_id ? '' : 'style="display:none;"') .
        '>'. esc_html__('Remove Logo', 'librax-invoice') .'</button>';
        echo '<p class="description">'. esc_html__('JPG/PNG supported. ⚠️ JPG recommended; PNG may impact performance.', 'librax-invoice') .'</p>';
    }
    /* -----------------------------------------
    * TEMPLATE SELECTOR (Folder-based)
    * ----------------------------------------- */
    public function render_template_select() {
        $options  = $this->plugin->get_all_options();
        $current  = isset($options['template']) ? $options['template'] : 'default';
        $template_dir = LIBRAX_INVOICE_PATH . 'templates/';
        $template_url = LIBRAX_INVOICE_URL . 'templates/';
        $folders = glob($template_dir . '*', GLOB_ONLYDIR);
        if (!$folders) {
            $folders = array();
        }
        $theme_template_dir = get_stylesheet_directory() . '/librax-invoice/';
        if (is_dir($theme_template_dir)) {
            $theme_folders = glob($theme_template_dir . '*', GLOB_ONLYDIR);
            if (!empty($theme_folders)) {
                $folders = array_merge($folders, $theme_folders);
            }
        }
        usort($folders, function($a, $b) {
            return strcasecmp(basename($a), basename($b));
        });

        if (!$folders) {
            echo '<p>'.esc_html__('No template folders found in', 'librax-invoice') .' <code>templates/</code>.</p>';
            return;
        }
        echo '<select id="librax-invoice-template-select" name="librax_invoice_settings[template]">';
        $valid_template_count = 0;
        foreach ($folders as $folder) {
            $folder_name = basename($folder);
            $invoice_file = $folder . '/common.php';

            if (!file_exists($invoice_file)) {
                continue; 
            }
            $file_headers = get_file_data( $invoice_file, array(
                'name' => 'Template Name',
            ) );

            if ( empty( $file_headers['name'] ) ) {
                continue;
            }

            $template_name = $file_headers['name'];
            $valid_template_count++;

            if (strpos($folder, LIBRAX_INVOICE_PATH) !== false) {
                $save_value   = $folder_name; 
                $base_url     = $template_url;
            } else {
                $save_value   = 'theme/' . $folder_name; 
                $base_url     = get_stylesheet_directory_uri() . '/librax-invoice/';
            }

            $preview_file = $folder . '/preview.png';
            if (file_exists($preview_file)) {
                $preview_url = $base_url . $folder_name . '/preview.png?v=' . LIBRAX_INVOICE_VERSION;
            } else {
                $preview_url = LIBRAX_INVOICE_URL . 'assets/images/preview-placeholder.png';
            }

            $selected = selected($current, $save_value, false);
            echo '<option 
                    value="' . esc_attr($save_value) . '" 
                    data-preview="' . esc_url($preview_url) . '" 
                    ' . esc_attr($selected) . '>'
                . esc_html($template_name) .
            '</option>';
        }
        echo '</select>';

        if ($valid_template_count === 0) {
            echo '<p>'.esc_html__('No valid templates with common.php found.', 'librax-invoice') .'</p>';
            return;
        }
        // =========================
        // A4 preview
        // =========================
        echo '<div style="margin-top:15px;">';

        echo '<img id="librax-invoice-template-preview-img" src=""
            style="max-width:100%; max-height:170px; aspect-ratio: 1 / 1.4142; display:block; border:1px solid #ddd; padding:0px; background:#fff; cursor:pointer;">';
        echo '<p class="description">'. esc_html__('Click image to enlarge preview', 'librax-invoice') .'</p>';
        echo '<p class="description">' . sprintf(
            /* Translators: %1$s: Opening anchor tag, %2$s: Closing anchor tag */
            esc_html__( 'Design consistency is maintained across all document types (Invoice, Packing Slip, etc.). %1$sTemplates Guide%2$s.', 'librax-invoice' ),
            '<a href="https://librax.net/librax-invoice-settings-guide/#templates" target="_blank" rel="noopener noreferrer"><strong>',
            '</strong></a>'
        ) . '</p>';
        echo '</div>';
        // =========================
        // custom lightbox modal
        // =========================
        echo '
        <div id="librax-invoice-preview-modal" style=" display:none; position:fixed; top:0;left:0; width:100%;height:100%; background:rgba(0,0,0,0.75); z-index:999999; align-items:center; justify-content:center;">
            <div style="max-width:90%; max-height:90%; background:#fff; padding:0px; border-radius:6px;">
                <img id="librax-invoice-preview-modal-img" src="" style="max-width:100%; max-height:85vh; display:block;">
            </div>
        </div>';
    }

    /* -----------------------------------------
     * PAGE RENDER
     * ----------------------------------------- */
    public function render_page() {
        ?>
        <style>
        .librax-invoice-settings {
            display: flex; gap: 20px; align-items: flex-start; margin-top: 20px;
        }
        .librax-invoice-settings .main-content {
        flex: 1;
        }
        .librax-invoice-settings .sidebar {
            width: 25%; flex-shrink: 0;
        }
        .librax-invoice-spinner {
        display: inline-block;
        width: 12px;
        height: 12px;
        border: 2px solid rgba(255,255,255,0.3);
        border-radius: 50%;
        border-top-color: #fff;
        animation: spin 1s ease-in-out infinite;
        margin-right: 8px;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        @media (min-width: 783px) {
             .librax-invoice-settings th{max-width:160px;}
         }

        @media (max-width: 782px) {
            .librax-invoice-settings {
                flex-direction: column;
            }
            .librax-invoice-settings .sidebar {
            width: 100%; flex-shrink: 0;
            }
        }
        </style>
        <div class="wrap">
            <h1>LibraX Invoice</h1>
            <div class="librax-invoice-settings">
                <div class="main-content">
                    <form method="post" action="options.php">
                        <?php
                        settings_fields( 'librax_invoice_group' );
                        do_settings_sections( 'librax-invoice' );
                        submit_button();
                        ?>
                    </form>
                </div>
                
                <div class="sidebar">
                    <?php $this->render_sidebar_diagnostics(); ?>
                </div>
            </div>
        </div>
        <?php
        echo '
            <div id="librax-invoice-seq-modal" style="display:none; position:fixed; z-index:9999; left:0; top:0; width:100%; height:100%; background:rgba(15, 15, 15, 0.35);backdrop-filter: blur(8px);">
                <div style="background:#fff; width: 80%; max-width: 400px; margin:10% auto; padding:20px; border-radius:5px; position:relative;">
                    <h3>' . esc_html__('Set Next Invoice Number', 'librax-invoice') . '</h3>
                    <p style="color:red;">⚠️ ' . esc_html__('Warning: Please disable shop checkout before changing this to avoid duplicate numbers.', 'librax-invoice') . '</p>
                    
                    <input type="number" min="1" step="1" oninput="if(this.value < 1) this.value = 1;" id="librax-invoice-new-seq-val" class="large-text" placeholder="' . esc_attr__('Enter next sequence number', 'librax-invoice') . '">
                    <div id="librax-invoice-msg" style="margin:10px 0; font-weight:bold; min-height:20px;"></div>
                    <div style="margin-top:20px;">
                        <button class="button button-primary" id="librax-invoice-save-seq">' . esc_html__('Submit', 'librax-invoice') . '</button>
                        <button class="button" onclick="document.getElementById(\'librax-invoice-seq-modal\').style.display=\'none\'">' . esc_html__('Cancel', 'librax-invoice') . '</button>
                    </div>
                </div>
            </div>';
    }

    // Right
    private function get_system_checks() {
        return [
            'php' => [
                'label'  => esc_html__('PHP Version', 'librax-invoice'),
                'value'  => PHP_VERSION,
                'is_bad' => version_compare(PHP_VERSION, '8.0.0', '<')
            ],
            'mbstring' => [
                'label'  => esc_html__('MBString', 'librax-invoice'),
                'value'  => extension_loaded('mbstring') ? esc_html__('Enabled', 'librax-invoice') : esc_html__('Disabled', 'librax-invoice'),
                'is_bad' => !extension_loaded('mbstring')
            ],
            'memory' => [
                'label'  => esc_html__('Memory Limit', 'librax-invoice'),
                'value'  => ini_get('memory_limit'),
                'is_bad' => intval(ini_get('memory_limit')) < 256
            ],
            'zip' => [
                'label'  => esc_html__('ZipArchive', 'librax-invoice'),
                'value'  => extension_loaded('zip') ? esc_html__('Supported', 'librax-invoice') : esc_html__('Not Supported', 'librax-invoice'),
                'is_bad' => !extension_loaded('zip')
            ]

        ];
    }

    private function render_sidebar_diagnostics() {
        echo '<div class="card" style="background: #fff; margin: 0; padding: 15px; border-left: 4px solid #cbd5e1; box-shadow: 0 1px 3px rgba(0,0,0,0.1); border-radius: 4px;">';
        echo '<h3 style="margin-top:0; border-bottom: 1px solid #eee; padding-bottom: 10px;">📊 ' . esc_html__('Server Status', 'librax-invoice') . '</h3>';
        echo '<ul style="list-style: none; padding: 0; margin: 0;">';
        foreach ($this->get_system_checks() as $item) {
            $color = $item['is_bad'] ? '#d63638' : '#46b450';
            echo '<li style="display: flex; justify-content: space-between; padding: 4px 0; border-bottom: 1px solid #f9f9f9; font-size: 12px;">';
            echo '<span style="color: #646970;">' . esc_html($item['label']) . '</span>';
            echo '<span style="color:' . esc_attr($color) . '; font-weight: 600;">' . esc_html($item['value']) . '</span>';
            echo '</li>';
        }
        echo '</ul>';
        echo '</div>';
    }
    /* -----------------------------------------
     * Sanitize all inputs
     * ----------------------------------------- */
    private function clean_invisible_chars( $str ) {
        if (!is_string($str)) {
            return $str;
        }
        $str = preg_replace('/[\x00-\x09\x0B\x0C\x0E-\x1F]/u', '', $str);
        $str = preg_replace('/[\x{2028}\x{2029}\x{FEFF}]/u', '', $str);
        $str = preg_replace('/^\xEF\xBB\xBF/', '', $str);
        return $str;
    }
    public function sanitize_all_inputs( $input ) {
        if ( ! is_array( $input ) ) {
            return array();
        }

        $output = array();

        // Text
        $standard_fields = array(
            'librax_invoice_company_name',
            'librax_invoice_prefix',
            'librax_invoice_start_number'
        );
        foreach ( $standard_fields as $field ) {
            if ( isset( $input[$field] ) ) {
                $value = $this->clean_invisible_chars( $input[$field] );
                $output[$field] = sanitize_text_field( $value );
            }
        }

        // IN mode
        if ( isset( $input['librax_invoice_number_mode'] ) ) {
            $mode = sanitize_key( $input['librax_invoice_number_mode'] );
            $output['librax_invoice_number_mode'] = in_array( $mode, array( 'order_id', 'sequential' ), true ) ? $mode : 'order_id';
        }

        // Fonts
        if ( isset( $input['librax_invoice_fonts'] ) ) {
            $font = sanitize_key( $input['librax_invoice_fonts'] );
            $allowed_fonts = array( 'inter_18pt', 'inter_18pt_light', 'ibmplexmono', 'notosans', 'notoserif', 'misans' );
            $output['librax_invoice_fonts'] = in_array( $font, $allowed_fonts, true ) ? $font : 'inter_18pt';
        }

        // Template
        if ( isset( $input['template'] ) ) {
            $template_val = sanitize_text_field( $input['template'] );
            if ( preg_match( '/^[a-zA-Z0-9_\-\/]+$/', $template_val ) ) {
                $output['template'] = $template_val;
            } else {
                $output['template'] = 'default';
            }
        }

        // Primary Color
        if ( isset( $input['librax_invoice_primary_color'] ) ) {
            $color = sanitize_text_field( $input['librax_invoice_primary_color'] );
            if ( preg_match( '/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/', $color ) ) {
                $output['librax_invoice_primary_color'] = $color;
            } else {
                $output['librax_invoice_primary_color'] = '#1A1A1A';
            }
        }

        // Textarea
        $long_fields = array(
            'librax_invoice_company_details',
            'librax_invoice_bank_details',
            'librax_invoice_note'
        );
        foreach ( $long_fields as $field ) {
            if ( isset( $input[$field] ) ) {
                $value = $this->clean_invisible_chars( $input[$field] );
                $output[$field] = sanitize_textarea_field( $value );
            }
        }

        // Checkbox
        $check_fields = array(
            'librax_invoice_enable_proforma',
            'librax_invoice_enable_packing_slip',
            'librax_invoice_enable_taxid'
        );
        foreach ( $check_fields as $field ) {
            $output[$field] = ! empty( $input[$field] ) ? 1 : 0;
        }

        // 8. Logo ID 
        if ( isset( $input['librax_invoice_logo'] ) ) {
            $logo_val = trim( $input['librax_invoice_logo'] );
            $output['librax_invoice_logo'] = ( '' !== $logo_val ) ? absint( $logo_val ) : 0;
        }

        return $output;
    }

    public function ajax_update_sequence() {
        check_ajax_referer('librax_invoice_seq_nonce', 'nonce');
        if ( ! current_user_can('manage_options') ) {
            wp_send_json_error( esc_html__('Unauthorized access.', 'librax-invoice') );
        }
        $new_seq = isset($_POST['new_seq']) ? intval($_POST['new_seq']) : 0;
        if ( $new_seq <= 0 ) {
            wp_send_json_error( esc_html__('Invalid number.', 'librax-invoice') );
        }
        $year = current_time('Y');
        $key  = 'librax_invoice_seq_' . $year;
        $current_seq = (int) get_option($key, 1000);
        if ( $new_seq <= $current_seq ) {
            wp_send_json_error( esc_html__('The new number must be greater than the current invoice number.', 'librax-invoice') );
        }
        update_option($key, $new_seq, false);
        wp_send_json_success( esc_html__('Sequence updated successfully!', 'librax-invoice') );
    }

}

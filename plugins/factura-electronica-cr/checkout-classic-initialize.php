<?php

if (!defined('ABSPATH')) exit;

define('FVCR_PLUGIN_ROUTE', plugin_dir_path(__FILE__));
require_once FVCR_PLUGIN_ROUTE . 'helpers.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';

//Styles
function fvcr_scripts()
{
    wp_register_style(
        'fvcr_cssselect2',
        plugin_dir_url(__FILE__) . 'assets/select2.css',
        '',
        '1.7',
        'all'
    );
    wp_enqueue_style('fvcr_cssselect2');
    wp_register_script(
        'fvcr_jsselect2',
        plugin_dir_url(__FILE__) . 'assets/select2.js',
        '',
        '1.9',
        'all'
    );
    wp_enqueue_script('fvcr_jsselect2');

    wp_register_style(
        'fvcr_styles',
        plugin_dir_url(__FILE__) . 'assets/styles.css',
        '',
        '1.8',
        'all'
    );
    wp_enqueue_style('fvcr_styles');
    wp_register_script(
        'fvcr_code_js',
        plugin_dir_url(__FILE__) . 'assets/code.js',
        '',
        '2.0.5',
        'all'
    );
    $url_ajax = admin_url('admin-ajax.php');
    $script_params = [
        'urlAjax' => $url_ajax,
        'nonce' => wp_create_nonce('fvcr_get_cabys'),
    ];
    wp_localize_script('fvcr_code_js', 'fvcr_params', $script_params);
    wp_enqueue_script('fvcr_code_js');
}

add_action('admin_enqueue_scripts', 'fvcr_scripts');

function fvcr_public_scripts()
{
    wp_register_style(
        'fvcr_public_styles',
        plugin_dir_url(__FILE__) . 'assets/styles_public.css',
        '',
        '1.2',
        'all'
    );
    wp_enqueue_style('fvcr_public_styles');
}

add_action('wp_enqueue_scripts', 'fvcr_public_scripts');

// Cargar select2 y mask en el checkout clásico (en el head, antes del script inline del formulario)
function fvcr_checkout_frontend_scripts()
{
    if (!function_exists('is_checkout') || !is_checkout()) {
        return;
    }
    wp_enqueue_script(
        'fvcr_select2_front',
        plugin_dir_url(__FILE__) . 'assets/select2.js',
        ['jquery'],
        '2.0.5',
        false
    );
    wp_enqueue_script(
        'fvcr_mask_front',
        plugin_dir_url(__FILE__) . 'assets/mask.js',
        ['jquery'],
        '2.0.5',
        false
    );
}

add_action('wp_enqueue_scripts', 'fvcr_checkout_frontend_scripts');

//Add fields fv in checkout
//Add field checkout
add_action(
    'woocommerce_before_checkout_billing_form',
    'fvcr_checkout_add_fields_fv'
);
function fvcr_checkout_add_fields_fv($checkout)
{
    $options = [
        '01' => __('Cedula Fisica', 'factura-electronica-cr'),
        '02' => __('Cedula Juridica', 'factura-electronica-cr'),
        '03' => __('DIMEX', 'factura-electronica-cr'),
        '04' => __('NITE', 'factura-electronica-cr'),
    ];

    $fv_emitir_fe = get_option('fvcr_emitir_fe');
    $fv_emitir_te = get_option('fvcr_emitir_te');
    if ($fv_emitir_fe) {
        woocommerce_form_field(
            'fvcr_billing_fv_required_fe',
            [
                'type' => 'checkbox',
                'required' => false,
                'class' => ['form-control', !$fv_emitir_te ? 'fvcr_hide_element' : ''],
                'label' => __('Requiere factura electrónica de Costa Rica', 'factura-electronica-cr'),
            ],
            !$fv_emitir_te ? 1 : $checkout->get_value('fvcr_billing_fv_required_fe')
        );

        woocommerce_form_field(
            'fvcr_billing_fv_identification_type',
            [
                'type' => 'select',
                //'required'      => true,
                'class' => ['fvcr_identification_type'],
                'label' => __('Tipo identificación', 'factura-electronica-cr'),
                'options' => $options,
            ],
            $checkout->get_value('fvcr_billing_fv_identification_type')
        );

        woocommerce_form_field(
            'fvcr_billing_fv_identification_number',
            [
                'type' => 'text',
                //'required' => true,
                'class' => ['fvcr_disabled'],
                'label' => __('Número de identificación', 'factura-electronica-cr'),
                'placeholder' => '',
            ],
            $checkout->get_value('fvcr_billing_fv_identification_number')
        );
    }
}

//Validate custom fields checkout
add_action(
    'woocommerce_checkout_process',
    'fvcr_validate_custom_fields_checkout'
);

//validate that 'Cedula' is a valid field.
function fvcr_validate_custom_fields_checkout()
{
    // WooCommerce valida su propio nonce en el proceso de checkout antes de disparar este hook.
    // phpcs:disable WordPress.Security.NonceVerification.Missing
    $fvcr_billing_fv_identification_number = isset($_POST['fvcr_billing_fv_identification_number'])
        ? sanitize_text_field(wp_unslash($_POST['fvcr_billing_fv_identification_number']))
        : '';
    $fvcr_billing_fv_required_fe = isset($_POST['fvcr_billing_fv_required_fe'])
        ? sanitize_text_field(wp_unslash($_POST['fvcr_billing_fv_required_fe']))
        : '';
    // phpcs:enable WordPress.Security.NonceVerification.Missing

    $fvcr_billing_fv_identification_number = is_numeric(
        $fvcr_billing_fv_identification_number
    )
        ? (int)$fvcr_billing_fv_identification_number
        : $fvcr_billing_fv_identification_number;

    if ($fvcr_billing_fv_required_fe) {
        if (
            !$fvcr_billing_fv_identification_number ||
            strlen($fvcr_billing_fv_identification_number) < 9 ||
            strlen($fvcr_billing_fv_identification_number) > 12
        ) {
            wc_add_notice(
                __('Por favor ingrese un número de identificación valido.', 'factura-electronica-cr'),
                'error'
            );
        }
    }
}

//Save custom fields checkout
add_action(
    'woocommerce_checkout_update_order_meta',
    'fvcr_wk_save_custom_field_data'
);
function fvcr_wk_save_custom_field_data($order_id)
{
    // WooCommerce valida su propio nonce en el proceso de checkout antes de disparar este hook.
    // phpcs:disable WordPress.Security.NonceVerification.Missing
    $fvcr_billing_fv_identification_type = isset($_POST['fvcr_billing_fv_identification_type'])
        ? sanitize_text_field(wp_unslash($_POST['fvcr_billing_fv_identification_type']))
        : '';

    if (!empty($fvcr_billing_fv_identification_type)) {
        update_post_meta(
            $order_id,
            'fvcr_billing_fv_identification_type',
            $fvcr_billing_fv_identification_type
        );
    }

    $fvcr_billing_fv_identification_number = isset($_POST['fvcr_billing_fv_identification_number'])
        ? sanitize_text_field(wp_unslash($_POST['fvcr_billing_fv_identification_number']))
        : '';
    if (!empty($fvcr_billing_fv_identification_number)) {
        update_post_meta(
            $order_id,
            'fvcr_billing_fv_identification_number',
            $fvcr_billing_fv_identification_number
        );
    }
    $fvcr_billing_fv_required_fe = isset($_POST['fvcr_billing_fv_required_fe'])
        ? sanitize_text_field(wp_unslash($_POST['fvcr_billing_fv_required_fe']))
        : '';
    if ($fvcr_billing_fv_required_fe) {
        update_post_meta(
            $order_id,
            'fvcr_billing_fv_required_fe',
            $fvcr_billing_fv_required_fe
        );
    }
    // phpcs:enable WordPress.Security.NonceVerification.Missing
}

//Add field custom register product
add_action(
    'woocommerce_product_options_general_product_data',
    'fvcr_product_custom_fields'
);
function fvcr_product_custom_fields()
{
    global $post;
    $unid = get_post_meta($post->ID, 'fvcr_unid_hacienda', true);
    woocommerce_wp_select([
        'id' => 'fvcr_unid_hacienda',
        'label' => __('Unidad Hacienda', 'factura-electronica-cr'),
        'options' => fvcr_getUnidsHacienda(),
        'value' => $unid ? $unid : 'Unid',
    ]);

    $cabys = get_post_meta($post->ID, 'fvcr_cabys', true);

    $api_token = get_option('fvcr_api_token');
    $access_token = get_option('fvcr_access_token');
    if ($api_token && $access_token) {
    ?>
    <p class="form-field">
        <label for=""><?php esc_html_e('Código CAByS', 'factura-electronica-cr'); ?></label>
        <select id="fvcr_select2" name="fvcr_cabys" style="width: 450px" required>
            <?php if ($cabys) { ?>
                <option selected="selected" id="<?php echo esc_attr($cabys); ?>"><?php echo esc_html($cabys); ?></option>
            <?php } ?>
        </select>
    </p>
    <?php
    }
    // Codigo interno producto facturador visrtual para que encuentre el producto
    // y asi poder descontarlo del inventario
    // $codigo_producto = get_post_meta(
    //   $post->ID,
    //   'fvcr_codigo_producto_en_sistema',
    //   true
    // );
    // $afectar_inventario = get_option('fvcr_afectar_inventario') ? 1 : 0;
    // if ($afectar_inventario) {
    //   woocommerce_wp_text_input([
    //     'id' => 'fvcr_codigo_producto_en_sistema',
    //     'label' => __('Código en facturador virtual', 'woocommerce'),
    //     'placeholder' => '',
    //     'desc_tip' => 'true',
    //     'value' => $codigo_producto,
    //   ]);
    // }

    // woocommerce_wp_select(
    //   array(
    //     'id'      => '_fv_product_type',
    //     'label'   => 'Tipo de producto',
    //     'options' =>  array('mercancia' => 'Mercancia', 'servicio' => 'Servicio'),
    //     'value'   => get_post_meta($post->ID, '_fv_product_type', true),
    //   )
    // );

    $genera = get_post_meta($post->ID, 'fvcr_genera_documento', true);
    woocommerce_wp_checkbox([
        'id' => 'fvcr_genera_documento',
        'label' => __('Genera factura electrónica', 'factura-electronica-cr'),
        'description' => __('Si se desmarca, este producto no se incluye en facturas ni en tiquetes electrónicos.', 'factura-electronica-cr'),
        'value' => ($genera === 'no') ? 'no' : 'yes',
    ]);
}

// Save custom Fields
add_action(
    'woocommerce_process_product_meta',
    'fvcr_save_fvcr_product_custom_fields'
);
function fvcr_save_fvcr_product_custom_fields($post_id)
{
    // WooCommerce valida su propio nonce al guardar el producto antes de disparar este hook.
    // phpcs:disable WordPress.Security.NonceVerification.Missing
    $product = wc_get_product($post_id);
    $fv_unid_hacienda = isset($_POST['fvcr_unid_hacienda'])
        ? sanitize_text_field(wp_unslash($_POST['fvcr_unid_hacienda']))
        : '';
    $product->update_meta_data('fvcr_unid_hacienda', $fv_unid_hacienda);

    $fvcr_cabys = isset($_POST['fvcr_cabys'])
        ? sanitize_text_field(wp_unslash($_POST['fvcr_cabys']))
        : '';
    $product->update_meta_data('fvcr_cabys', $fvcr_cabys);

    if (isset($_POST['fvcr_unid_hacienda'])) {
        $genera_documento = isset($_POST['fvcr_genera_documento']) ? 'yes' : 'no';
        $product->update_meta_data('fvcr_genera_documento', $genera_documento);
    }
    // phpcs:enable WordPress.Security.NonceVerification.Missing
    $afectar_inventario = get_option('fvcr_afectar_inventario') ? 1 : 0;
    // if ($afectar_inventario) {
    //   $fvcr_codigo_producto_en_sistema = sanitize_text_field(
    //     $_POST['fvcr_codigo_producto_en_sistema']
    //   );
    //   $fvcr_codigo_producto_en_sistema = isset($fvcr_codigo_producto_en_sistema)
    //     ? $fvcr_codigo_producto_en_sistema
    //     : '';
    //   $product->update_meta_data(
    //     'fvcr_codigo_producto_en_sistema',
    //     $fvcr_codigo_producto_en_sistema
    //   );
    // }
    // $fv_product_type = isset($_POST['_fv_product_type']) ? $_POST['_fv_product_type'] : '';
    // $product->update_meta_data('_fv_product_type', sanitize_text_field($fv_product_type));
    $product->save();
}

//End save custom fields

add_action(
    'woocommerce_admin_order_data_after_billing_address',
    'fvcr_show_fv_hacienda_clave'
);
function fvcr_show_fv_hacienda_clave($order)
{
    $order_id = $order->get_id();
    $key50digits = get_post_meta($order_id, 'fvcr_hacienda_clave', true);
    $fvcr_error = get_post_meta($order_id, 'fvcr_error', true);
    $sin_productos = get_post_meta($order_id, 'fvcr_sin_productos_fe', true);
    $retry_nonce = wp_create_nonce('fvcr_retry_invoice');
    ?>
    <div class="order_data_column" id="fvcr_hacienda_section">
        <h4><?php esc_html_e('HACIENDA', 'factura-electronica-cr'); ?></h4>
        <div id="fvcr_hacienda_result">
            <?php if ($key50digits) { ?>
                <div class="address">
                    <p><strong><?php esc_html_e('Clave:', 'factura-electronica-cr'); ?> </strong> <?php echo esc_html($key50digits); ?></p>
                </div>
            <?php } elseif ($fvcr_error) { ?>
                <p class="fvcr_retry_error"><strong><?php esc_html_e('Ocurrio un problema:', 'factura-electronica-cr'); ?> </strong><?php echo esc_html($fvcr_error); ?></p>
                <button type="button" class="button button-primary fvcr_btn_retry" id="fvcr_btn_retry" style="margin-top: 8px;">
                    <span class="dashicons dashicons-update" style="margin-top: 3px; margin-right: 4px;"></span>
                    <?php esc_html_e('Reintentar envío', 'factura-electronica-cr'); ?>
                </button>
            <?php } elseif ($sin_productos) { ?>
                <p style="color: #999;"><?php esc_html_e('No se emitió porque ningún producto de la orden genera comprobante electrónico.', 'factura-electronica-cr'); ?></p>
            <?php } else { ?>
                <p style="color: #999;"><?php esc_html_e('Sin documento electrónico', 'factura-electronica-cr'); ?></p>
            <?php } ?>
        </div>
    </div>
    <script type="text/javascript">
        (function($) {
            $('#fvcr_hacienda_section').on('click', '#fvcr_btn_retry', function() {
                var btn = $(this);
                var resultDiv = $('#fvcr_hacienda_result');

                btn.prop('disabled', true).html(
                    '<span class="dashicons dashicons-update fvcr_spin" style="margin-top: 3px; margin-right: 4px;"></span> <?php echo esc_js(__('Enviando...', 'factura-electronica-cr')); ?>'
                );

                $.ajax({
                    url: '<?php echo esc_url(admin_url('admin-ajax.php')); ?>',
                    type: 'POST',
                    data: {
                        action: 'fvcr_retry_invoice',
                        order_id: <?php echo absint($order_id); ?>,
                        nonce: '<?php echo esc_js($retry_nonce); ?>'
                    },
                    success: function(response) {
                        if (response.success) {
                            resultDiv.html(
                                '<div class="address"><p><strong><?php echo esc_js(__('Clave:', 'factura-electronica-cr')); ?> </strong>' + response.data.clave + '</p></div>' +
                                '<p class="fvcr_retry_success_msg"><?php echo esc_js(__('Factura enviada correctamente', 'factura-electronica-cr')); ?></p>'
                            );
                        } else {
                            resultDiv.html(
                                '<p class="fvcr_retry_error"><strong><?php echo esc_js(__('Ocurrio un problema:', 'factura-electronica-cr')); ?> </strong>' + response.data.message + '</p>' +
                                '<button type="button" class="button button-primary fvcr_btn_retry" id="fvcr_btn_retry" style="margin-top: 8px;">' +
                                    '<span class="dashicons dashicons-update" style="margin-top: 3px; margin-right: 4px;"></span> <?php echo esc_js(__('Reintentar envío', 'factura-electronica-cr')); ?>' +
                                '</button>'
                            );
                        }
                    },
                    error: function() {
                        btn.prop('disabled', false).html(
                            '<span class="dashicons dashicons-update" style="margin-top: 3px; margin-right: 4px;"></span> <?php echo esc_js(__('Reintentar envío', 'factura-electronica-cr')); ?>'
                        );
                        alert('<?php echo esc_js(__('Error de conexión. Intente de nuevo.', 'factura-electronica-cr')); ?>');
                    }
                });
            });
        })(jQuery);
    </script>
    <?php
}

function fvcr_add_checkout_script()
{
    ?>
    <script type="text/javascript">
        ;(function ($) {

            let mask = '';
            const typeOfID = $('#fvcr_billing_fv_identification_type');
            const idNumberInpt = $('#fvcr_billing_fv_identification_number');

            typeOfID.select2();
            idNumberInpt.addClass('fvcr_disabled')
            $("#fvcr_billing_fv_identification_type").prop("disabled", true);
            $("#fvcr_billing_fv_identification_number").prop("disabled", true);

            function enabledDisabledInvoiceFields() {
                let fv_checked = $('#fvcr_billing_fv_required_fe').is(':checked');

                let identificationTypeLabel = $('label[for="fvcr_billing_fv_identification_type"]');
                let identificationNumberLabel = $('label[for="fvcr_billing_fv_identification_number"]');

                if (fv_checked) {
                    idNumberInpt.removeClass('fvcr_disabled')
                    $("#fvcr_billing_fv_identification_type").prop("disabled", false);
                    $("#fvcr_billing_fv_identification_number").prop("disabled", false);
                    identificationTypeLabel.html('<?php echo esc_js(__('Tipo de identificación', 'factura-electronica-cr')); ?> <abbr class="required" title="<?php echo esc_attr__('obligatorio', 'factura-electronica-cr'); ?>">*</abbr>')
                    identificationNumberLabel.html('<?php echo esc_js(__('Número de identificación', 'factura-electronica-cr')); ?> <abbr class="required" title="<?php echo esc_attr__('obligatorio', 'factura-electronica-cr'); ?>">*</abbr>')

                } else {
                    idNumberInpt.addClass('fvcr_disabled')
                    $("#fvcr_billing_fv_identification_type").prop("disabled", true);
                    $("#fvcr_billing_fv_identification_number").prop("disabled", true);
                    identificationTypeLabel.text('<?php echo esc_js(__('Tipo de identificación (opcional)', 'factura-electronica-cr')); ?>')
                    identificationNumberLabel.text('<?php echo esc_js(__('Número de identificación (opcional)', 'factura-electronica-cr')); ?>')
                }
            }

            $(document.body).on("change", typeOfID, function () {
                mask = identificationFormat();
            });

            idNumberInpt.on("input keypress", function () {
                $(this).mask(mask);
            });

            const identificationFormat = () => {
                let mask = '';
                switch (typeOfID.val()) {
                    case '01':
                        //'Cedula Fisica',
                        mask = '0-0000-0000';
                        break;
                    case '02':
                        //'Cedula Juridica',
                        mask = '0-000-000000';
                        break;
                    case '03':
                        //'DIMEX',
                        mask = '000000000000';
                        break;
                    case '04':
                        //'NITE',
                        mask = '0000000000';
                        break;
                    default:
                        mask = '';
                        break;
                }
                return mask;
            }

            $('#fvcr_billing_fv_required_fe').change(function () {
                enabledDisabledInvoiceFields()
            })

            idNumberInpt.val('');
            enabledDisabledInvoiceFields()

        })(jQuery)

    </script>

    <?php
}

add_action('woocommerce_after_checkout_form', 'fvcr_add_checkout_script');

//Update database when plugin version changed
function fvcr_update_database()
{
    update_option('fvcr_emitir_fe', 1);
    update_option('fvcr_emitir_te', 1);
    update_option('fvcr_afectar_inventario', 0);
}

function fvcr_plugin_update_db_check()
{
    $fvcr_current_version = '1.3.6';
    $fvcr_database_version = get_site_option('fvcr_db_version');
    if (
        !$fvcr_database_version ||
        ($fvcr_database_version && $fvcr_database_version !== $fvcr_current_version)
    ) {
        fvcr_update_database();
        update_option('fvcr_db_version', $fvcr_current_version);
    }

    //Create table for logs if does not exists
    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();
    $fvcr_table_logs = $wpdb->prefix . 'fvcr_logs';
    $sql = "CREATE TABLE $fvcr_table_logs (
    id bigint(255) NOT NULL AUTO_INCREMENT,
    order_id bigint(255) NOT NULL,
    order_number bigint(255) NOT NULL,
    send_data longtext,
    response_data longtext,
    created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY  (id)
  ) $charset_collate;";

    maybe_create_table($fvcr_table_logs, $sql);
    //End create table for logs if does not exists

    //Delete old logs - one week
    // Tabla propia del plugin; el nombre viene de $wpdb->prefix (seguro) y no puede parametrizarse. Log sin caché.
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
    $res = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT id, created_at FROM $fvcr_table_logs ORDER BY id DESC LIMIT 1"
        )
    );
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
    if ($res) {
        $stop_date = gmdate(
            'Y-m-d 23:59:59',
            strtotime($res->created_at . ' -14 day')
        );
        // Tabla propia del plugin; valor parametrizado con %s, nombre de tabla de $wpdb->prefix (seguro). Log sin caché.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM $fvcr_table_logs WHERE created_at < %s",
                $stop_date
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
    }
    //End delete old logs - one week
}

add_action('plugins_loaded', 'fvcr_plugin_update_db_check');
//Update database when plugin version changed

//Get cabys codes
add_action('wp_ajax_get_cabys', 'fvcr_get_cabys');
function fvcr_get_cabys()
{
    check_ajax_referer('fvcr_get_cabys', 'nonce');

    if (!current_user_can('edit_products')) {
        wp_send_json_error(['message' => __('No autorizado.', 'factura-electronica-cr')], 403);
    }

    $args = [
        'headers' => [
            'api-token' => get_option('fvcr_api_token'),
            'access-token' => get_option('fvcr_access_token'),
            'Content-Type' => 'application/json',
            'Accept' => 'application/json'
        ],
    ];
    $term = isset($_POST['term']) ? sanitize_text_field(wp_unslash($_POST['term'])) : '';

    $url_cabys = 'https://dev.facturadorvirtual.com/api/2.0/productos/cabys?term=';
    if (get_option('fvcr_modo_hacienda') === 'production') {
        $url_cabys = 'https://app.facturadorvirtual.com/api/2.0/productos/cabys?term=';
    }

    $response = wp_remote_get($url_cabys . rawurlencode($term), $args);

    if (is_array($response) && !is_wp_error($response) && isset($response['body']) && is_array(json_decode($response['body']))) {
        wp_send_json(json_decode($response['body']));
    } else {
        fvcr_print_to_log(
            'ERROR AL OBTENER CABYS DESDE FV: ' . wp_json_encode($response)
        );
        wp_send_json(['success' => 'error']);
    }
}

//End get cabys codes

//Inicialization plugin
include FVCR_PLUGIN_ROUTE . 'functions.php';
register_activation_hook(__FILE__, 'fvcr_activate_fv_plugin');
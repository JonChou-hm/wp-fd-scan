<?php
if (!defined('ABSPATH')) exit;
require_once FVCR_PLUGIN_ROUTE . 'helpers.php';

//Activate fv_plugin
function fvcr_activate_fv_plugin()
{
    fvcr_AddMenuAdministrator();
    fvcr_createTaxesHaciendaWoocommerce();
}

register_activation_hook(__FILE__, 'fvcr_activate_fv_plugin');

//Add item to menu
add_action('admin_menu', 'fvcr_AddMenuAdministrator');
function fvcr_AddMenuAdministrator()
{
    add_menu_page(
        __('Factura Electrónica', 'factura-electronica-cr'),
        __('Factura Electrónica', 'factura-electronica-cr'),
        'manage_options',
        'facturador_virtual',
        'fvcr_admin_page_html',
        'dashicons-welcome-add-page',
        5
    );
}

function fvcr_createTaxesHaciendaWoocommerce()
{
    //Create taxes in database
    global $wpdb;
    $table_prefix = $wpdb->prefix;
    //Store rate classes
    $rate_classes = [
        [
            'name' => 'iva-tarifa-0-exento',
            'slug' => 'iva-tarifa-0-exento',
        ],
        [
            'name' => 'iva-tarifa-reducida-1',
            'slug' => 'iva-tarifa-reducida-1',
        ],
        [
            'name' => 'iva-tarifa-reducida-2',
            'slug' => 'iva-tarifa-reducida-2',
        ],
        [
            'name' => 'iva-tarifa-reducida-4',
            'slug' => 'iva-tarifa-reducida-4',
        ],
        [
            'name' => 'iva-transitorio-0',
            'slug' => 'iva-transitorio-0',
        ],
        [
            'name' => 'iva-transitorio-4',
            'slug' => 'iva-transitorio-4',
        ],
        [
            'name' => 'iva-transitorio-8',
            'slug' => 'iva-transitorio-8',
        ],
        [
            'name' => 'iva-tarifa-general-13',
            'slug' => 'iva-tarifa-general-13',
        ],
    ];
    foreach ($rate_classes as $rc) {
        $slug = $rc['slug'];
        // Configuración única en la activación; valor parametrizado con %s, prefijo de $wpdb->prefix. Sin caché.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $exists_rc = $wpdb->get_results(
            $wpdb->prepare(
                "select * from {$table_prefix}wc_tax_rate_classes where slug=%s",
                $slug
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if (!count($exists_rc)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->insert("{$table_prefix}wc_tax_rate_classes", $rc);
        }
    }

    //Store tax rates
    $tax_rates = [
        [
            'tax_rate' => '0.0000',
            'tax_rate_name' => 'Tarifa 0% (Exento)',
            'tax_rate_priority' => 1,
            'tax_rate_compound' => 0,
            'tax_rate_shipping' => 0,
            'tax_rate_order' => 0,
            'tax_rate_class' => 'iva-tarifa-0-exento',
        ],
        [
            'tax_rate' => '1.0000',
            'tax_rate_name' => 'Tarifa reducida (1%)',
            'tax_rate_priority' => 1,
            'tax_rate_compound' => 0,
            'tax_rate_shipping' => 0,
            'tax_rate_order' => 0,
            'tax_rate_class' => 'iva-tarifa-reducida-1',
        ],
        [
            'tax_rate' => '2.0000',
            'tax_rate_name' => 'Tarifa reducida (2%)',
            'tax_rate_priority' => 1,
            'tax_rate_compound' => 0,
            'tax_rate_shipping' => 0,
            'tax_rate_order' => 0,
            'tax_rate_class' => 'iva-tarifa-reducida-2',
        ],
        [
            'tax_rate' => '4.0000',
            'tax_rate_name' => 'Tarifa reducida (4%)',
            'tax_rate_priority' => 1,
            'tax_rate_compound' => 0,
            'tax_rate_shipping' => 0,
            'tax_rate_order' => 0,
            'tax_rate_class' => 'iva-tarifa-reducida-4',
        ],
        [
            'tax_rate' => '0.0000',
            'tax_rate_name' => 'Transitorio (0%)',
            'tax_rate_priority' => 1,
            'tax_rate_compound' => 0,
            'tax_rate_shipping' => 0,
            'tax_rate_order' => 0,
            'tax_rate_class' => 'iva-transitorio-0',
        ],
        [
            'tax_rate' => '4.0000',
            'tax_rate_name' => 'Transitorio (4%)',
            'tax_rate_priority' => 1,
            'tax_rate_compound' => 0,
            'tax_rate_shipping' => 0,
            'tax_rate_order' => 0,
            'tax_rate_class' => 'iva-transitorio-4',
        ],
        [
            'tax_rate' => '8.0000',
            'tax_rate_name' => 'Transitorio (8%)',
            'tax_rate_priority' => 1,
            'tax_rate_compound' => 0,
            'tax_rate_shipping' => 0,
            'tax_rate_order' => 0,
            'tax_rate_class' => 'iva-transitorio-8',
        ],
        [
            'tax_rate' => '13.0000',
            'tax_rate_name' => 'Tarifa general (13%)',
            'tax_rate_priority' => 1,
            'tax_rate_compound' => 0,
            'tax_rate_shipping' => 0,
            'tax_rate_order' => 0,
            'tax_rate_class' => 'iva-tarifa-general-13',
        ],
    ];

    foreach ($tax_rates as $tr) {
        $tax_rate_class = $tr['tax_rate_class'];
        $tax_rate_name = $tr['tax_rate_name'];
        // Configuración única en la activación; valores parametrizados con %s, prefijo de $wpdb->prefix. Sin caché.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $exists_tr = $wpdb->get_results(
            $wpdb->prepare(
                "select * from {$table_prefix}woocommerce_tax_rates where tax_rate_class=%s AND tax_rate_name=%s",
                $tax_rate_class,
                $tax_rate_name
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        if (!count($exists_tr)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->insert("{$table_prefix}woocommerce_tax_rates", $tr);
        }
    }
}

//End create taxes

function fvcr_getExchangeRate()
{
    try {
        $user_custom_exchange_rate = get_option('fvcr_exchange_rate');
        if ($user_custom_exchange_rate) {
            return $user_custom_exchange_rate;
        }

        $options = [
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'access-token' => get_option('fvcr_access_token'),
                'api-token' => get_option('fvcr_api_token'),
            ],
            'timeout' => 60,
            'redirection' => 5,
            'blocking' => true,
            'httpversion' => '1.0',
            'sslverify' => false,
            'data_format' => 'body',
        ];

        $response = null;

        $url = 'https://dev.facturadorvirtual.com/api/2.0/indicadores-economicos/tipo-cambio';
        $modo_hacienda = get_option('fvcr_modo_hacienda');
        if ($modo_hacienda === 'production') {
            $url = 'https://app.facturadorvirtual.com/api/2.0/indicadores-economicos/tipo-cambio';
        }

        $response = wp_remote_get($url, $options);
        $body = wp_remote_retrieve_body($response);
        $responseData = !is_wp_error($response) ? json_decode($body, true) : null;

        // save exchange rate to options
        if ($responseData) {
            $exchange_rate = isset($responseData['USD']) && isset($responseData['USD']['compra']) ? $responseData['USD']['compra'] : null;
            if ($exchange_rate) { update_option('last_automatic_fvcr_exchange_rate', $exchange_rate); }
            return $exchange_rate;
        } else {
            fvcr_print_to_log(
                'ERROR AL OBTENER TASA DE CAMBIO DESDE FV: ' . wp_json_encode($response)
            );
            $last_automatic_fvcr_exchange_rate = get_option('last_automatic_fvcr_exchange_rate');
            if ($last_automatic_fvcr_exchange_rate) {
                return $last_automatic_fvcr_exchange_rate;
            }
        }

        return  null;
    } catch (Exception $e) {
        fvcr_print_to_log('ERROR: ' . $e->getMessage());
        return null;
    }
}

//Execute new order
add_action(
    'woocommerce_order_status_processing',
    function ($order_id) {
        fvcr_create_invoice_for_wc_order($order_id, null, 'processing');
    },
    10,
    10
);
//add_action('woocommerce_order_status_changed', 'fvcr_create_invoice_for_wc_order', 10, 3);
add_action(
    'woocommerce_order_status_completed',
    function ($order_id) {
        fvcr_create_invoice_for_wc_order($order_id, null, 'completed');
    },
    10,
    10
);

function fvcr_create_invoice_for_wc_order($order_id, $old_status, $new_status, $is_retry = false)
{
    try {
        global $woocommerce;
        $fv_status = get_option('fvcr_when_send_fe');
        $new_status = strtolower($new_status);

        $fvcr_last_send_date_xml = get_post_meta($order_id, 'fvcr_last_send_date_xml', true);
        $now = gmdate('Y-m-d H:i:s');
        $d = update_post_meta(
            $order_id,
            'fvcr_last_send_date_xml',
            $now
        );

        if (!$is_retry) {
            if ($new_status != 'completed' && $new_status != 'processing') {
                return 0;
            }

            if ($fv_status != $new_status) {
                return 0;
            }
        }

        $order = wc_get_order($order_id);
        //update_post_meta($order_id, 'fvcr_hacienda_clave', null);

        //Comprobar si la orden ya tiene factura electronica
        $exists_key50digits = get_post_meta($order_id, 'fvcr_hacienda_clave', true);

        if ($exists_key50digits) {
            return 0;
        }
        //Fin comprobar si ya tiene factura electronica

        if (!$is_retry) {
            // Validate time to send
            // diff in seconds
            $diff = strtotime($now) - strtotime($fvcr_last_send_date_xml ? $fvcr_last_send_date_xml : '2020-01-01 00:00:00');

            if ($diff < 5) {
                return 0;
            }
        }

        //Get items order
        $items = [];
        foreach ($order->get_items() as $item_id => $item) {
            $product_id = $item['product_id'];

            $genera_documento = get_post_meta($product_id, 'fvcr_genera_documento', true);
            if ($genera_documento === 'no') {
                continue;
            }

            //Ver si es una variacion del producto el item
            $product_variation = null;
            if (isset($item['variation_id']) && $item['variation_id']) {
                $product_variation = new WC_Product_Variation($item['variation_id']);
            }

            // $item = wc_get_product($product_id);

            //Unid hacienda
            $unid = get_post_meta($product_id, 'fvcr_unid_hacienda', true);
            $unid = $unid ? $unid : 'Unid';

            //Cabys
            $cabys = get_post_meta($product_id, 'fvcr_cabys', true);
            $cabys = explode('-', $cabys);
            $cabys = isset($cabys[0]) ? trim($cabys[0]) : '';

            //Codigo interno en facturador virtual para descontar inventario
            // $fvcr_codigo_producto_en_sistema = get_post_meta(
            //   $product_id,
            //   'fvcr_codigo_producto_en_sistema',
            //   true
            // );

            //Product type
            $product_type = get_post_meta($product_id, 'fvcr_product_type', true);

            // $price = $product_variation
            //   ? $product_variation->price
            //   : $item->get_price();
            // $quantity = wc_get_order_item_meta($item_id, '_qty', true);

            $price = $item->get_subtotal() / $item->get_quantity();
            $quantity = $item->get_quantity();

            $line_subtotal = (float) $item->get_subtotal();
            $line_discount = $line_subtotal - (float) $item->get_total();
            if ($line_discount < 0) {
                $line_discount = 0;
            }
            $discount_amount = number_format($line_discount, 5, '.', '');
            $discount_percent = $line_subtotal > 0 ? ($line_discount * 100) / $line_subtotal : 0;

            //Tax
            $tax_class = $item->get_tax_class();
            $tax_array = [
                'iva-tarifa-0-exento' => '01',
                'iva-tarifa-reducida-1' => '02',
                'iva-tarifa-reducida-2' => '03',
                'iva-tarifa-reducida-4' => '04',
                'iva-transitorio-0' => '05',
                'iva-transitorio-4' => '06',
                'iva-transitorio-8' => '07',
                'iva-tarifa-general-13' => '08',
            ];
            $item_tax = '08';
            if (array_key_exists($tax_class, $tax_array)) {
                $item_tax = $tax_array[$tax_class];
            }
            $producto = $item->get_product();
            $sku = $product_variation ? $product_variation->sku : $producto->get_sku();
            $items[] = [
                'codigo' => $sku ? $sku : '00001',
                //'codigo' => !$product_type ? 'servicio' : $product_type,
                'codigoCabys' => $cabys,
                'codigoInternoFV' => $sku ? $sku : null,
                'partidaArancelaria' => null,
                'descripcion' => $item->get_name(),
                'tipo' => null,
                'cantidad' => $quantity,
                'unidad' => $unid,
                'precioUnitario' => $price,
                'descuento' => $discount_amount,
                'naturalezaDescuento' => 'Descuento del ' . $discount_percent . '%',
                'impuestos' => $item_tax
                    ? [
                        '01' => [
                            'tarifa' => $item_tax,
                            'factor' => '0',
                        ],
                    ]
                    : null,
            ];
        }
        //End get items order

        if (count($items) === 0) {
            update_post_meta($order_id, 'fvcr_sin_productos_fe', '1');
            fvcr_print_to_log('ORDEN #' . $order_id . ' sin productos que generen comprobante electronico. No se envia.');
            return 0;
        }
        delete_post_meta($order_id, 'fvcr_sin_productos_fe');

        //Agregar costo de envio a un item de la orden
        $shipping_total = $order->get_shipping_total();
        $shipping_tax = $order->get_shipping_tax();

        // Corregido en versión 1.4.5
        $percentage_tax_shipping = $shipping_total != 0
            ? ($shipping_tax * 100) / $shipping_total
            : '0';

        $tax_array_shipping = [
            '0' => '01',
            '1' => '02',
            '2' => '03',
            '4' => '04',
            //'iva-transitorio-0'     => '05',
            //'iva-transitorio-4'     => '06',
            '8' => '07',
            '13' => '08',
        ];

        if ($shipping_total > 0) {
            $item_tax_shipping = '08';
            if (array_key_exists($percentage_tax_shipping, $tax_array_shipping)) {
                $item_tax_shipping = $tax_array_shipping[$percentage_tax_shipping];
            }
            $items[] = [
                'codigo' => 'servicio',
                'codigoCabys' => '6803000000000',
                'partidaArancelaria' => null,
                'descripcion' => 'Envio',
                'tipo' => null,
                'cantidad' => 1,
                'unidad' => 'Os',
                'precioUnitario' => $shipping_total,
                'descuento' => 0,
                'naturalezaDescuento' => 'Descuento del 0%',
                'impuestos' => [
                    '01' => [
                        'tarifa' => $item_tax_shipping,
                        'factor' => '0',
                    ],
                ],
            ];
        }
        //Fin agregar costo de envio

        //options cedula
        //Get document type 01 or 04
        $required_fe = get_post_meta(
            $order->get_id(),
            'fvcr_billing_fv_required_fe',
            true
        );
        if ($required_fe) {
            $document_type = '01';
            //get identification
            $identification_type = get_post_meta(
                $order->get_id(),
                'fvcr_billing_fv_identification_type',
                true
            );
            $identification_number = get_post_meta(
                $order->get_id(),
                'fvcr_billing_fv_identification_number',
                true
            );

            if ($identification_type == 'Cedula Fisica') {
                $identification_type = '01';
            } elseif ($identification_type == 'Cedula Juridica') {
                $identification_type = '02';
            } elseif ($identification_type == 'DIMEX') {
                $identification_type = '03';
            } elseif ($identification_type == 'NITE') {
                $identification_type = '04';
            } elseif ($identification_type == 'Extranjero') {
                $identification_type = '99';
            }
            //If stranger identification number is void
            if ($identification_type == '99') {
                $identification_number = '';
            }
        } else {
            $document_type = '04';
            //get identification
            $identification_type = '';
            $identification_number = '';
        }

        //VERIFICAR QUE DOCUMENTO SE VA A EMITIR
        //Y SI SE EMITE EL DOCUMENTO
        $fv_emitir_fe = get_option('fvcr_emitir_fe');
        $fv_emitir_te = get_option('fvcr_emitir_te');
        if ($document_type === '04' && !$fv_emitir_te) {
            return;
        }
        if ($document_type === '01' && !$fv_emitir_fe) {
            return;
        }

        //Get url modo hacienda test or production
        $modo_hacienda = get_option('fvcr_modo_hacienda');
        $endpoint = fvcr_getUrlApiFv($modo_hacienda, $document_type);

        $economic_activity = get_option('fvcr_economic_activity_hacienda');

        $sucursal = get_option('fvcr_sucursal');
        $long = 3;
        $sucursal = $sucursal ? sprintf('%0' . $long . 'd', "$sucursal") : '990';

        $punto = get_option('fvcr_punto');
        $punto = $punto ? sprintf('%05d', $punto) : '00001';

        //Obtener si se va a afectar el inventario
        $afectar_inventario = get_option('fvcr_afectar_inventario') ? 1 : 0;

        $body = [
            'afectar_inventario' => $afectar_inventario,
            'wordpress_plugin' => 1,
            'sucursal' => $sucursal,
            'tipo_documento' => $document_type, //cuando se requiere factura 01 // no check no factura 04
            'punto' => $punto,
            'actividad' => $economic_activity,
            'medio_pago' => ['01', '02'],
            'condicion_venta' => '01',
            'moneda' => $order->get_currency(),
            'tipo_cambio' =>
                strtolower($order->get_currency()) === 'crc'
                    ? 1
                    : fvcr_getExchangeRate(),
        ];

        if ($document_type === '01') {
            $body['tipo_cedula'] = $identification_type;
            $body['cedula'] = str_replace('-', '', $identification_number);
            $company_name = $order->get_billing_company();
            $body['nombre'] = $company_name ? $company_name : $order->get_billing_first_name() . ' ' . $order->get_billing_last_name();
            $body['nombre_comercial'] = null;
            $body['correo'] = $order->get_billing_email();
            $body['correo-copia'] = null;
        }

        $body['lineas'] = $items;
        $body['comentarios'] =
            'Factura sobre la orden en tienda: #' . $order->get_id();

        // $body['orden'] = [
        //     'codigo' => $order->get_id(),
        //     'estado' => $order->get_status(),
        //     'proveedor' => 'woocommerce',
        // ];
        // $body['orden'] = $order->get_id();

        $body = wp_json_encode($body);
        fvcr_print_to_log($endpoint);
        fvcr_print_to_log('JSON ENVIADO: ' . $body);

        $options = [
            'body' => $body,
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'access-token' => get_option('fvcr_access_token'),
                'api-token' => get_option('fvcr_api_token'),
            ],
            'timeout' => 120,
            'redirection' => 5,
            'blocking' => true,
            'httpversion' => '1.0',
            'sslverify' => false,
            'data_format' => 'body',
        ];

        $response = wp_remote_post($endpoint, $options);

        //Data send to api facturador virtual
        $send_data = $body;

        // Response body.
        $body = wp_remote_retrieve_body($response);
        $first_response = wp_json_encode($response);
        $responceData = !is_wp_error($response) ? json_decode($body, true) : null;
        fvcr_print_to_log(
            'RESPONSE: ' . wp_json_encode($responceData)
        );
        fvcr_print_to_log(
            'FIRST RESPONSE: ' . wp_json_encode($first_response)
        );

        if ($responceData) {
            if (isset($responceData['errors']) ||
                is_string($responceData) ||
                strpos($first_response, 'Not Found') !== false ||
                strpos($first_response, 'Timeout') !== false
            ) {
                update_post_meta(
                    $order_id,
                    'fvcr_error',
                    sanitize_text_field(is_string($responceData) ? $responceData : wp_json_encode($responceData))
                );
                fvcr_insert_log($order, $send_data, $responceData ? wp_json_encode($responceData) : $first_response);


            } elseif (
                isset($responceData['message']) &&
                strtolower($responceData['message']) == 'unauthenticated.'
            ) {
                update_post_meta(
                    $order_id,
                    'fvcr_error',
                    sanitize_text_field(strtolower($responceData['message']))
                );
                fvcr_insert_log($order, $send_data, wp_json_encode($responceData));

            } else {
                update_post_meta(
                    $order_id,
                    'fvcr_hacienda_clave',
                    sanitize_text_field($responceData['documento']['clave'])
                );

            }
        } else {

            update_post_meta(
                $order_id,
                'fvcr_error',
                sanitize_text_field(wp_json_encode($responceData))
            );
            fvcr_print_to_log(
                'ERROR: ' . wp_json_encode($responceData)
            );
            fvcr_insert_log($order, $send_data, $responceData ? wp_json_encode($responceData) : $first_response);
        }
    } catch (Exception $e) {

        fvcr_print_to_log('ERROR: ' . $e->getMessage());
        fvcr_insert_log(
            $order,
            $send_data,
            wp_json_encode(['Error' => $e->getMessage()])
        );
    }
}

function fvcr_admin_page_html()
{
    // check user capabilities
    if (!current_user_can('manage_options')) {
        return;
    }

    //Get the active tab from the $_GET param
    $default_tab = null;
    // Navegación de pestañas (solo lectura, sin efectos secundarios); no requiere nonce.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $tab = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : $default_tab;
    ?>
    <!-- Our admin page content should all be inside .wrap -->
    <div class="wrap" style="position:relative;z-index: 3 !important;background: #f1f1f1;">
        <!-- Print the page title -->
        <div style="display:flex;align-items:center;justify-content:space-between">
            <div style="width:50%;">
                <img style="width:300px" src="<?php echo esc_url(plugin_dir_url(__FILE__) .
                    'assets/fv_logo_horizontal.png'); ?>" alt="fv_logo">
                <p style="text-align: left;font-weight:bold">&iquest;Necesita Facturaci&oacute;n Electr&oacute;nica en Costa
                    Rica?
                </p>
                <p style="text-align: left;">Integre ya su tienda en l&iacute;nea con Facturador Virtual, para generar
                    facturas electr&oacute;nicas de forma autom&aacute;tica por cada venta que realiza con WooCommerce.
                </p>
                <p style="text-align: left;">Simplemente debe seguir estos pasos:</p>
                <ol>
                    <li style="text-align: left;">Crear una cuenta en Facturador Virtual (en caso de ya tener una cuenta,
                        puede ingresar con la misma sin necesidad de crear una nueva):&nbsp;<a target="_blank" href="https://app.facturadorvirtual.com/plan/registrar">https://app.facturadorvirtual.com/plan/registrar</a>
                    </li>
                    <li style="text-align: left;">Contratar el Plan de Integraci&oacute;n que se ajuste mejor a sus
                        necesidades:&nbsp;<a target="_blank" href="https://app.facturadorvirtual.com/planes/mejorar-otros-api">https://app.facturadorvirtual.com/planes/mejorar-otros-api</a>
                    </li>
                    <li style="text-align: left;">Ingresar al perfil de su cuenta: <a target="_blank"
                        href="https://app.facturadorvirtual.com/perfil/api/detalles">https://app.facturadorvirtual.com/perfil/api/detalles</a>
                    </li>
                    <li style="text-align: left;">Copiar los valores referentes a&nbsp;API Token y Access Token.</li>
                    <li style="text-align: left;">Pegarlos en los campos de Configuraci&oacute;n aqu&iacute; abajo.</li>
                </ol>
            </div>
            <div style="width:50%;height:500px;display:flex;align-items:center;justify-content:center;padding:0 16px">
                <iframe width="80%" height="80%" src="https://www.youtube.com/embed/z5JWg1q-DuY?si=S3pI_tLzgaUB2SaB&amp;controls=0" title="YouTube video player" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
            </div>
        </div>
        <div>
    <p style="font-weight:bold;padding-bottom:12px; line-height: 1.5;">
        Configuraciones requeridas en el WooCommerce:
    </p>
    <div>
        <div style="margin-top: 0.17in; margin-bottom: 0.11in; line-height: 1.5;padding: 8px" class="fvcr-collapse">
            <div>
                Para que se calcule correctamente el IVA de los productos/servicios en las facturas
            </div>
            <svg class="fvcr-collapse-icon" fill="#000000" height="20px" width="20px" version="1.1" id="Layer_1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"
                viewBox="0 0 407.437 407.437" xml:space="preserve">
                <polygon points="386.258,91.567 203.718,273.512 21.179,91.567 0,112.815 203.718,315.87 407.437,112.815 "/>
            </svg>
        </div>
        <ol class="fvcr-collapse-content">
            <li>
                <p style="margin-top: 0.17in; margin-bottom: 0in; line-height: 1.5;">
                    En Ajustes de WooCommerce &gt; pestaña “Impuesto” &gt; “Precios con impuestos incluidos” debe seleccionar “No, introduciré los precios sin impuestos”.
                </p>
            </li>
            <li>
                <p style="margin-bottom: 0in; line-height: 1.5;">
                    Si desea que la tienda muestre el precio final al cliente ya con el IVA: Vaya a Ajustes de WooCommerce &gt; pestaña “Impuesto” tanto en “Mostrar precios en la tienda” como en “Mostrar precios en el carrito y en el pago” seleccione “Impuestos incluidos”.
                </p>
            </li>
            <li>
                <p style="margin-bottom: 0.17in; line-height: 1.5;">
                    Debe colocar el precio sin IVA en cada uno de los productos de su tienda.
                </p>
            </li>
        </ol>
    </div>
    <div>
        <p style="margin-top: 0.17in; margin-bottom: 0.11in; line-height: 1.5;padding: 8px" class="fvcr-collapse">
            Coloque el CAByS a cada uno de sus productos
            <svg class="fvcr-collapse-icon" fill="#000000" height="20px" width="20px" version="1.1" id="Layer_1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"
                viewBox="0 0 407.437 407.437" xml:space="preserve">
                <polygon points="386.258,91.567 203.718,273.512 21.179,91.567 0,112.815 203.718,315.87 407.437,112.815 "/>
            </svg>
        </p>
        <ol class="fvcr-collapse-content">
            <li>
                <p style="margin-top: 0.17in; margin-bottom: 0.17in; line-height: 1.5;">
                    En Productos &gt; seleccione un producto &gt; Datos del producto &gt; “Código cabys” &gt; utilizando palabras clave, busque el código CAByS correspondiente a su producto.
                </p>
            </li>
        </ol>
    </div>
    <div>
        <p style="margin-top: 0.17in; margin-bottom: 0.11in; line-height: 1.5;padding: 8px" class="fvcr-collapse">
            Para que se calcule correctamente el IVA del envío en las facturas
            <svg class="fvcr-collapse-icon" fill="#000000" height="20px" width="20px" version="1.1" id="Layer_1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"
                viewBox="0 0 407.437 407.437" xml:space="preserve">
                <polygon points="386.258,91.567 203.718,273.512 21.179,91.567 0,112.815 203.718,315.87 407.437,112.815 "/>
            </svg>
        </p>
        <ol class="fvcr-collapse-content">
            <li>
                <p style="margin-top: 0.17in; margin-bottom: 0in; line-height: 1.5;">
                    En Ajustes de WooCommerce &gt; pestaña “Envío” &gt; cree o edite su zona con precio fijo &gt; coloque el precio del envío sin IVA.
                </p>
            </li>
            <li>
                <p style="margin-bottom: 0in; line-height: 1.5;">
                    En Ajustes de WooCommerce &gt; pestaña “Impuesto” &gt; "Clase de impuesto por envío” debe seleccionar el IVA que aplique (por ejemplo iva-tarifa-general-13).
                </p>
            </li>
            <li>
                <p style="margin-bottom: 0.17in; line-height: 1.5;">
                    En Ajustes de WooCommerce &gt; pestaña “Impuesto” &gt; seleccione en la parte de arriba el impuesto que va a aplicar al envío (por ejemplo iva-tarifa-general-13) &gt; “Tasas de impuestos” &gt; en la línea de impuesto marque la casilla que dice “Envío”.
                </p>
            </li>
        </ol>
    </div>
    <p style="margin-bottom: 0in"><br/></p>
</div>
    </div>
    <div style="position:relative;z-index: 3 !important;background: #f1f1f1;">
        <!-- Here are our tabs -->
        <nav class="nav-tab-wrapper facturador_virtual_tabs">
            <a href="?page=facturador_virtual" class="nav-tab <?php if (
                $tab === null
            ): ?>nav-tab-active<?php endif; ?>"><?php esc_html_e('CONFIGURACIÓN', 'factura-electronica-cr'); ?></a>
            <a href="?page=facturador_virtual&tab=log" class="nav-tab <?php if (
                $tab === 'log'
            ): ?>nav-tab-active<?php endif; ?>"><?php esc_html_e('LOG TÉCNICO', 'factura-electronica-cr'); ?></a>
        </nav>

        <div class="tab-content">
            <?php switch ($tab):
                case 'log':
                    include FVCR_PLUGIN_ROUTE . 'admin/log_tecnico.php';
                    break;
                default:
                    include FVCR_PLUGIN_ROUTE . 'admin/configuration.php';
                    break;
            endswitch; ?>
        </div>
    </div>
    </div>
    <?php
}

// La descarga debe resolverse en admin_init, ANTES de que el admin imprima nada:
// si se hace durante el render de la página, el HTML ya emitido queda en el buffer
// de salida y se cuela dentro del archivo descargado.
add_action('admin_init', 'fvcr_handle_download_log');
function fvcr_handle_download_log()
{
    if (!isset($_POST['fvcr_download_log'])) {
        return;
    }
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('No tienes suficientes permisos para acceder a esta página.', 'factura-electronica-cr'));
    }
    check_admin_referer('fvcr_download_log', 'fvcr_download_log_nonce');
    fvcr_download_log();
}

function fvcr_download_log()
{
    $file = fvcr_get_log_file();

    if (!file_exists($file)) {
        return;
    }

    require_once ABSPATH . 'wp-admin/includes/file.php';
    global $wp_filesystem;
    WP_Filesystem();
    $contents = $wp_filesystem ? $wp_filesystem->get_contents($file) : '';
    if ($contents === false) {
        $contents = '';
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    nocache_headers();
    header('Content-Description: File Transfer');
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="fvcr_log.txt"');
    header('Content-Length: ' . strlen($contents));
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- descarga de archivo de texto plano (attachment); escaparlo corrompería el log
    echo $contents;
    exit();
}

// AJAX: Reintentar envío de factura
add_action('wp_ajax_fvcr_retry_invoice', 'fvcr_retry_invoice');
function fvcr_retry_invoice()
{
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'fvcr_retry_invoice')) {
        wp_send_json_error(['message' => __('Petición no autorizada.', 'factura-electronica-cr')]);
    }

    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error(['message' => __('No tiene permisos para realizar esta acción.', 'factura-electronica-cr')]);
    }

    $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
    $order = wc_get_order($order_id);

    if (!$order) {
        wp_send_json_error(['message' => __('La orden no existe.', 'factura-electronica-cr')]);
    }

    $exists_key = get_post_meta($order_id, 'fvcr_hacienda_clave', true);
    if ($exists_key) {
        wp_send_json_error(['message' => __('Esta orden ya tiene una factura electrónica emitida.', 'factura-electronica-cr')]);
    }

    // Reintentar envío (no borramos fvcr_error antes, por si el proceso no termina)
    fvcr_create_invoice_for_wc_order($order_id, null, $order->get_status(), true);

    // Verificar resultado
    $new_key = get_post_meta($order_id, 'fvcr_hacienda_clave', true);
    $new_error = get_post_meta($order_id, 'fvcr_error', true);

    if ($new_key) {
        delete_post_meta($order_id, 'fvcr_error');
        wp_send_json_success(['clave' => $new_key]);
    } else {
        if (!$new_error) {
            $new_error = __('Error desconocido al enviar la factura.', 'factura-electronica-cr');
            update_post_meta($order_id, 'fvcr_error', $new_error);
        }
        wp_send_json_error(['message' => $new_error]);
    }
}
<?php

namespace FVCR;
if (!defined('ABSPATH')) exit;
if (!current_user_can('manage_options')) wp_die(esc_html__('No tienes suficientes permisos para acceder a esta página.', 'factura-electronica-cr'));
require_once(FVCR_PLUGIN_ROUTE . 'helpers.php');

//If method is post
$errors = [];
$fvcr_test = false;
$fvcr_test_success = false;
$fvcr_save_success = false;
// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- comparación literal del método HTTP, dato del servidor
if (isset($_SERVER['REQUEST_METHOD']) && 'POST' === $_SERVER['REQUEST_METHOD']) {
    if (isset($_POST['fvcr_access_api_test'])) { //If post is test
        check_admin_referer('fvcr_access_api_test', 'fvcr_test_nonce');
        $fvcr_modo_hacienda = get_option('fvcr_modo_hacienda');
        $fvcr_endpoint = fvcr_getUrlApiFv($fvcr_modo_hacienda, '01');

        $fvcr_body = array(
            'sucursal' => '004',
            'punto' => '00001',
            'actividad' => '014002',
            'comentarios' => 'Pago sin descuento'
        );

        $fvcr_body = wp_json_encode($fvcr_body);
        $fvcr_options = [
            'body' => $fvcr_body,
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'access-token' => get_option('fvcr_access_token'),
                'api-token' => get_option('fvcr_api_token')
            ],
            'timeout' => 60,
            'redirection' => 5,
            'blocking' => true,
            'httpversion' => '1.0',
            'sslverify' => false,
            'data_format' => 'body',
        ];

        $fvcr_response = wp_remote_post($fvcr_endpoint, $fvcr_options);
        $fvcr_body = wp_remote_retrieve_body($fvcr_response);
        $fvcr_responceData = (!is_wp_error($fvcr_response)) ? json_decode($fvcr_body, true) : null;
        $fvcr_test = true;
        if ($fvcr_responceData && isset($fvcr_responceData['errors']['medio_pago'])) {
            $fvcr_test_success = true;
        } else {
            $fvcr_test_success = false;
        }
    } else { //If Not test
        check_admin_referer('fvcr_save_settings', 'fvcr_settings_nonce');
        //Fields
        $fvcr_api_token = isset($_POST['fvcr_api_token']) ? sanitize_text_field(wp_unslash($_POST['fvcr_api_token'])) : '';
        $fvcr_access_token = isset($_POST['fvcr_access_token']) ? sanitize_text_field(wp_unslash($_POST['fvcr_access_token'])) : '';
        $fvcr_economic_activity_hacienda = isset($_POST['fvcr_economic_activity_hacienda']) ? sanitize_text_field(wp_unslash($_POST['fvcr_economic_activity_hacienda'])) : '';
        $fvcr_modo_hacienda = isset($_POST['fvcr_modo_hacienda']) ? sanitize_text_field(wp_unslash($_POST['fvcr_modo_hacienda'])) : null;
        $fvcr_when_send_fe = isset($_POST['fvcr_when_send_fe']) ? sanitize_text_field(wp_unslash($_POST['fvcr_when_send_fe'])) : null;
        $fvcr_sucursal = isset($_POST['fvcr_sucursal']) ? sanitize_text_field(wp_unslash($_POST['fvcr_sucursal'])) : '';
        $fvcr_punto = isset($_POST['fvcr_punto']) ? sanitize_text_field(wp_unslash($_POST['fvcr_punto'])) : null;
        $fvcr_exchange_rate = isset($_POST['fvcr_exchange_rate']) ? sanitize_text_field(wp_unslash($_POST['fvcr_exchange_rate'])) : '';

        $fvcr_emitir_fe = isset($_POST['fvcr_emitir_fe']);
        $fvcr_emitir_te = isset($_POST['fvcr_emitir_te']);
        $fvcr_emitir_fe = $fvcr_emitir_fe ? 1 : null;
        $fvcr_emitir_te = $fvcr_emitir_te ? 1 : null;
        $fvcr_afectar_inventario = isset($_POST['fvcr_afectar_inventario']) ? sanitize_text_field(wp_unslash($_POST['fvcr_afectar_inventario'])) : null;

        $fvcr_sucursal = $fvcr_sucursal ? $fvcr_sucursal : 999;
        $fvcr_punto = $fvcr_punto ? $fvcr_punto : 1;

        //Validate inputs
        $errors = fvcr_validate_field('fvcr_api_token', $fvcr_api_token, ['required'], $errors);
        $errors = fvcr_validate_field('fvcr_access_token', $fvcr_access_token, ['required'], $errors);
        $errors = fvcr_validate_field('fvcr_economic_activity_hacienda', $fvcr_economic_activity_hacienda, ['required'], $errors);
        $errors = fvcr_validate_field('fvcr_modo_hacienda', $fvcr_modo_hacienda, ['required'], $errors);
        $errors = fvcr_validate_field('fvcr_when_send_fe', $fvcr_when_send_fe, ['required'], $errors);
        $errors = fvcr_validate_field('fvcr_sucursal', $fvcr_sucursal, ['sucursal_max'], $errors);
        $errors = fvcr_validate_field('fvcr_punto', $fvcr_punto, ['punto_max'], $errors);
        $errors = fvcr_validate_field('fvcr_afectar_inventario', $fvcr_afectar_inventario, ['required'], $errors);

        //End validate inputs

        // If exchange rate is set, validate it
        if ($fvcr_exchange_rate) {
            $errors = fvcr_validate_field('fvcr_exchange_rate', $fvcr_exchange_rate, ['exchange_rate'], $errors);
        }

        //If not errors
        if (!count($errors)) {
            //Store info
            update_option('fvcr_api_token', $fvcr_api_token);
            update_option('fvcr_access_token', $fvcr_access_token);
            update_option('fvcr_economic_activity_hacienda', $fvcr_economic_activity_hacienda);
            update_option('fvcr_modo_hacienda', $fvcr_modo_hacienda);
            update_option('fvcr_when_send_fe', $fvcr_when_send_fe);
            update_option('fvcr_sucursal', $fvcr_sucursal ? $fvcr_sucursal : null);
            update_option('fvcr_punto', $fvcr_punto ? $fvcr_punto : null);
            update_option('fvcr_emitir_fe', $fvcr_emitir_fe ? $fvcr_emitir_fe : null);
            update_option('fvcr_emitir_te', $fvcr_emitir_te ? $fvcr_emitir_te : null);
            update_option('fvcr_afectar_inventario', $fvcr_afectar_inventario);
            update_option('fvcr_exchange_rate', $fvcr_exchange_rate);
            $fvcr_save_success = true;
        }
    }

}

?>
    </style>
    <div style="position:relative;" class="wrap">
        <div style="display: flex; width: 100%;justify-content: space-between">
            <p style="padding-left: 20px;font-size: 14px"><?php esc_html_e('Ingresa tus datos de acceso y comienza a facturar', 'factura-electronica-cr'); ?></p>

            <?php if (get_option('fvcr_access_token') && get_option('fvcr_api_token')) { ?>
                <form method="post">
                    <?php wp_nonce_field('fvcr_access_api_test', 'fvcr_test_nonce'); ?>
                    <input type="hidden" name="fvcr_access_api_test" value="test">
                    <button type="submit" class="fvcr_btn_access_test">
                        <span class="dashicons dashicons-update"></span>
                        <?php esc_html_e('Probar datos de acceso', 'factura-electronica-cr'); ?>
                    </button>
                </form>
            <?php } ?>

        </div>

        <!-- Alert save success -->
        <?php if ($fvcr_save_success) { ?>
            <div class="fvcr_alert_success" id="fvcr-alert">
                <p><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e('Los datos de acceso se guardaron correctamente', 'factura-electronica-cr'); ?></p>
                <span class="dashicons dashicons-no" id="fvcr-close-alert"></span>
            </div>
        <?php } ?>

        <!-- Alert test -->
        <?php if ($fvcr_test) { ?>
            <div class="<?php echo($fvcr_test_success ? 'fvcr_alert_success' : 'fvcr_alert_error') ?>" id="fvcr-alert-test">
                <?php if ($fvcr_test_success) { ?>
                    <p><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Datos de acceso correctos, conexión exitosa', 'factura-electronica-cr'); ?></p>
                <?php } else { ?>
                    <?php if (isset($fvcr_responceData['error'])) { ?>
                        <p><span class="dashicons dashicons-warning"></span> <?php echo esc_html($fvcr_responceData['error']) ?></p>
                    <?php } else { ?>
                        <p><span class="dashicons dashicons-warning"></span><?php esc_html_e('Datos de acceso incorrectos, conexión fallida', 'factura-electronica-cr'); ?></p>
                    <?php } ?>
                <?php } ?>
                <span class="dashicons dashicons-no" id="fvcr-close-alert-test"></span>
            </div>
        <?php } ?>

        <div>
            <div>
                <form method="post">
                    <?php wp_nonce_field('fvcr_save_settings', 'fvcr_settings_nonce'); ?>

                    <div class="fvcr_item_form">
                        <label><?php esc_html_e('API TOKEN', 'factura-electronica-cr'); ?></label>
                        <input type="text" name="fvcr_api_token"
                               value="<?php echo esc_attr(get_option('fvcr_api_token')); ?>"/>
                        <?php if (isset($errors['fvcr_api_token'])) { ?>
                            <div class="fvcr_text_danger">
                                <?php echo esc_html($errors['fvcr_api_token']); ?>
                            </div>
                        <?php } ?>
                    </div>

                    <div class="fvcr_item_form">
                        <label><?php esc_html_e('ACCESS TOKEN', 'factura-electronica-cr'); ?></label>
                        <input type="text" name="fvcr_access_token"
                               value="<?php echo esc_attr(get_option('fvcr_access_token')); ?>"/>
                        <?php if (isset($errors['fvcr_access_token'])) { ?>
                            <div class="fvcr_text_danger">
                                <?php echo esc_html($errors['fvcr_access_token']); ?>
                            </div>
                        <?php } ?>
                    </div>

                    <div class="fvcr_item_form">
                        <label><?php esc_html_e('ACTIVIDAD ECONÓMICA', 'factura-electronica-cr'); ?></label>

                        <select name="fvcr_economic_activity_hacienda">
                            <?php
                            foreach (fvcr_getEconomicActivitiesHacienda() as $fvcr_eah) {
                                ?>
                                <option <?php if (get_option('fvcr_economic_activity_hacienda') === $fvcr_eah['nuevo_codigo']) { ?> selected <?php } ?>
                                        value="<?php echo esc_attr($fvcr_eah['nuevo_codigo']) ?>"><?php echo esc_html($fvcr_eah['nuevo_codigo'] . ' - ' . $fvcr_eah['nueva_actividad']) ?></option>

                            <?php } ?>
                        </select>

                        <?php if (isset($errors['fvcr_economic_activity_hacienda'])) { ?>
                            <div class="fvcr_text_danger">
                                <?php echo esc_html($errors['fvcr_economic_activity_hacienda']); ?>
                            </div>
                        <?php } ?>
                    </div>
                    <!-- Opciones avanzadas -->
                    <div style="padding: 20px;padding-bottom: 10px" id="fvcr_btn_advance_options">
                        <span style="cursor: pointer;font-size: 15px;font-weight: bold"><?php esc_html_e('OPCIONES AVANZADAS', 'factura-electronica-cr'); ?> <span
                                    class="dashicons dashicons-arrow-down-alt2" style="margin-left:5px"></span></span>
                    </div>
                    <div id="fvcr_advance_options">
                        <div class="fvcr_item_form">
                            <label><?php esc_html_e('ENVIAR FACTURA CUANDO EL ESTADO DE LA ORDEN SEA', 'factura-electronica-cr'); ?></label>

                            <select name="fvcr_when_send_fe">
                                <option value="completed" <?php if (get_option('fvcr_when_send_fe') === 'completed') echo 'selected' ?>>
                                    <?php esc_html_e('Completado', 'factura-electronica-cr'); ?>
                                </option>
                                <option value="processing" <?php if (get_option('fvcr_when_send_fe') === 'processing') echo 'selected' ?>>
                                    <?php esc_html_e('Procesando', 'factura-electronica-cr'); ?>
                                </option>
                            </select>

                            <?php if (isset($errors['fvcr_when_send_fe'])) { ?>
                                <div class="fvcr_text_danger">
                                    <?php echo esc_html($errors['fvcr_when_send_fe']); ?>
                                </div>
                            <?php } ?>
                        </div>


                        <hr/>
                        <div class="fvcr_item_form">
                            <label><?php esc_html_e('AMBIENTE', 'factura-electronica-cr'); ?></label>
                            <label class="input_radio">
                                <?php esc_html_e('Pruebas', 'factura-electronica-cr'); ?>
                                <input type="radio" name="fvcr_modo_hacienda"
                                       value="test" <?php echo (get_option('fvcr_modo_hacienda') == 'test') ? "checked" : ""; ?>>
                            </label>

                            <label class="input_radio">
                                <?php esc_html_e('Producción', 'factura-electronica-cr'); ?>
                                <input type="radio" name="fvcr_modo_hacienda"
                                       value="production" <?php echo (get_option('fvcr_modo_hacienda') == 'production' || !get_option('fvcr_modo_hacienda')) ? "checked" : ""; ?>>
                            </label>
                            <?php if (isset($errors['fvcr_modo_hacienda'])) { ?>
                                <div class="fvcr_text_danger">
                                    <?php echo esc_html($errors['fvcr_modo_hacienda']); ?>
                                </div>
                            <?php } ?>
                        </div>
                        <hr/>
                        <div class="fvcr_item_form">
                            <label><?php esc_html_e('TASA DE CAMBIO (USD)', 'factura-electronica-cr'); ?></label>
                            <div>
                                <small><?php esc_html_e('El plugin consultara la tasa de cambio automaticamente al momento de emitir un documento', 'factura-electronica-cr'); ?></small>
                                <br />
                                <small><?php esc_html_e('Si deseas que se use una tasa de cambio personalizada al momento de emitir los documentos, la puedes registrar en el siguiente campo', 'factura-electronica-cr'); ?></small>
                            </div>
                            <input type="number" name="fvcr_exchange_rate" step="any"
                                   value="<?php echo get_option('fvcr_exchange_rate') ? esc_attr(get_option('fvcr_exchange_rate')) : ''; ?>"/>
                            <?php if (isset($errors['fvcr_exchange_rate'])) { ?>
                                <div class="fvcr_text_danger">
                                    <?php echo esc_html($errors['fvcr_exchange_rate']); ?>
                                </div>
                            <?php } ?>
                        </div>
                        <hr/>
                        <div class="fvcr_item_form">
                            <label><?php esc_html_e('SUCURSAL', 'factura-electronica-cr'); ?></label>
                            <small><?php esc_html_e('La sucursal puede estar entre 1 y 999, si dejas este campo vacio se usara sucursal 999', 'factura-electronica-cr'); ?></small>
                            <input type="text" name="fvcr_sucursal"
                                   value="<?php echo get_option('fvcr_sucursal') ? esc_attr(get_option('fvcr_sucursal')) : 999; ?>"/>
                            <?php if (isset($errors['fvcr_sucursal'])) { ?>
                                <div class="fvcr_text_danger">
                                    <?php echo esc_html($errors['fvcr_sucursal']); ?>
                                </div>
                            <?php } ?>
                        </div>
                        <hr/>
                        <div class="fvcr_item_form">
                            <label><?php esc_html_e('CAJA (PUNTO)', 'factura-electronica-cr'); ?></label>
                            <small><?php esc_html_e('La caja puede estar entre 1 y 99999, si dejas este campo vacio se usara la caja 1', 'factura-electronica-cr'); ?></small>
                            <input type="text" name="fvcr_punto"
                                   value="<?php echo get_option('fvcr_punto') ? esc_attr(get_option('fvcr_punto')) : 1; ?>"/>
                            <?php if (isset($errors['fvcr_punto'])) { ?>
                                <div class="fvcr_text_danger">
                                    <?php echo esc_html($errors['fvcr_punto']); ?>
                                </div>
                            <?php } ?>
                        </div>
                        <hr/>
                        <div class="fvcr_item_form">
                            <label><?php esc_html_e('¿QUE DOCUMENTOS ELECTRONICOS DESEAS EMITIR?', 'factura-electronica-cr'); ?></label>
                            <label class="input_radio">
                                <?php esc_html_e('Facturas (Documento electrónico con receptor)', 'factura-electronica-cr'); ?>
                                <input type="checkbox" name="fvcr_emitir_fe"
                                       value="emitir_fe" <?php echo (get_option('fvcr_emitir_fe')) ? "checked" : ""; ?>>
                            </label>

                            <label class="input_radio">
                                <?php esc_html_e('Tiquetes (Documento electrónico sin receptor)', 'factura-electronica-cr'); ?>
                                <input type="checkbox" name="fvcr_emitir_te"
                                       value="emitir_te" <?php echo (get_option('fvcr_emitir_te')) ? "checked" : ""; ?>>
                            </label>
                        </div>


                        <hr/>
                        <div class="fvcr_item_form">
                            <label><?php esc_html_e('¿DESEAS QUE LAS VENTAS AFECTEN TU INVENTARIO EN FACTURADOR VIRTUAL?', 'factura-electronica-cr'); ?></label>
                            <p style="margin-top: 0"><?php esc_html_e('Requiere tener contratado el complemento Inventario de Facturador Virtual, el cual puedes encontrar', 'factura-electronica-cr'); ?> <a
                                        href="https://app.facturadorvirtual.com/complementos" target="_blank"><?php esc_html_e('Aquí', 'factura-electronica-cr'); ?></a>
                            </p>
                            <label class="input_radio">
                                <?php esc_html_e('Si', 'factura-electronica-cr'); ?>
                                <input type="radio" name="fvcr_afectar_inventario"
                                       value="1" <?php echo (get_option('fvcr_afectar_inventario') == 1) ? "checked" : ""; ?>>
                            </label>
                            <label class="input_radio">
                                <?php esc_html_e('No', 'factura-electronica-cr'); ?>
                                <input type="radio" name="fvcr_afectar_inventario"
                                       value="0" <?php echo (!get_option('fvcr_afectar_inventario') || get_option('fvcr_afectar_inventario') == 0) ? "checked" : ""; ?>>
                            </label>
                        </div>

                    </div>

                    <div class="fvcr_item_form">
                        <button type="submit" class="fvcr_btn_success">
                            <svg style="width:18px;margin-right: 5px;fill:#ffffff; enable-background:new 0 0 30 30;"
                                 id="Layer_1" version="1.1" viewBox="0 0 30 30" xml:space="preserve"
                                 xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"><path
                                        d="M22,4h-2v6c0,0.552-0.448,1-1,1h-9c-0.552,0-1-0.448-1-1V4H6C4.895,4,4,4.895,4,6v18c0,1.105,0.895,2,2,2h18  c1.105,0,2-0.895,2-2V8L22,4z M22,24H8v-6c0-1.105,0.895-2,2-2h10c1.105,0,2,0.895,2,2V24z"/>
                                <rect height="5" width="2" x="16" y="4"/></svg>
                            <?php esc_html_e('Guardar', 'factura-electronica-cr'); ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php
?>
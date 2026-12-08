<?php

if (!\defined('ABSPATH')) {
    exit;
}

?>

<div id="es-login-box" style="display:none;">
    <div class="es-box es-box-primary">
        <h3 class="es-text-center">
            <img src="<?= ESHIPPER_PLUGIN_URL ?>img/eShipper.png " alt="eShipper" border="0" height="30" style="display: inline-block;
                vertical-align: middle;"/>
            <span style="display: inline-block; vertical-align: middle;"> Commerce</span>
        </h3>
        <p class="es-text-bold es-text-center">Please enter login credentials provided by eShipper</p>
        <form id="eshipper_login_form" class="es-form">
            <div class="es-row">
                <div class="es-col-30">
                    <label class="es_input_class_label" for="domain_url">Domain URL</label>
                </div>
                <div class="es-col-70">
                    <input class="es_input_class" type="text" id="domain_url" name="domain_url" placeholder="https://ww2.eshipper.com"
                           value="https://ww2.eshipper.com">
                    <p class="es-text-small" style="margin-top: 0;">This should be a valid eShipper domain.</p>
                </div>
            </div>
            <div class="es-row">
                <div class="es-col-30">
                    <label class="es_input_class_label" for="username">Username</label>
                </div>
                <div class="es-col-70">
                    <input class="es_input_class" type="text" id="username" name="username" placeholder="Username">
                    <p class="es-text-small" style="margin-top: 0;">Enter your eShipper username to connect the plugin to eShipper services.</p>
                </div>
            </div>
            <div class="es-row">
                <div class="es-col-30">
                    <label for="password">Password</label>
                </div>
                <div class="es-col-70">
                    <input class="es_input_class" type="password" id="password" name="password" placeholder="Password">
                    <input type="hidden" name="grant_type" value="password">
                    <input type="hidden" name="client_id" value="web_app">
                    <p class="es-text-small" style="margin-top: 0;">Enter your eShipper password to connect the plugin to eShipper services.</p>
                </div>
            </div>
        </form>
        <div class="panel" data-panel-id="confirm" id="eshipper_message"><span class="msg"></span></div>
        <div style="text-align: center;" class="es-auth-buttons">
            <a href="#" class="es-button es-button-danger button-close tracker-button-close login_cancel_button" rel="modal:close"
               data-redirect-url="<?php echo pluginLifeCycle::getEshipperSettingsLink() ?>">
                Cancel
            </a>
            <a href="#" class="es-button es-button-primary button-deactivate allow-validation" style="margin-left: 1rem"
               data-redirect-url="<?php echo pluginLifeCycle::getEshipperSettingsLink() ?>">
                <span id="es-validate-btn-text">Validate</span>
                <span id='es-validate-btn-loader' style="display: none;">
                    <img src='<?= ESHIPPER_PLUGIN_URL ?>/img/preloader.gif' alt='Please wait...' width="30">
                </span>
            </a>
        </div>
    </div>
</div>
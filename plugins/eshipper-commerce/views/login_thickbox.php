<?php

/* NOTE: This file is deprecated and will be removed in future releases */

if (!\defined('ABSPATH')) {
    exit;
}

?>

<style>
    #TB_ajaxContent {
        overflow: hidden;
        font-family: 'Roboto', sans-serif;
    }

    * {
        box-sizing: border-box;
    }

    #eshipper_message {
        padding: 15px 0;
    }

    .errorMsgEshipper {
        color: #ff1e1e;
        font-weight: bold;
    }

    .successMsgEshipper {
        color: #00a32a;
        font-weight: bold;
    }

    .es_input_class {
        width: 100%;
        padding: 12px;
        border: 1px solid #ccc;
        border-radius: 4px;
        resize: vertical;
    }

    .es_input_class_label {
        padding: 12px 12px 12px 0;
        display: inline-block;
    }

    .col-25 {
        float: left;
        width: 25%;
        margin-top: 6px;
    }

    .col-75 {
        float: left;
        width: 75%;
        margin-top: 6px;
    }

    /* Clear floats after the columns */
    .row:after {
        content: "";
        display: table;
        clear: both;
    }

    .allow-validation {
        background: #472f92;
        border-color: #472f92;
    }

    /* Responsive layout - when the screen is less than 600px wide, make the two columns stack on top of each other instead of next to each other */
    @media screen and (max-width: 600px) {
        .col-25, .col-75 {
            width: 100%;
            margin-top: 0;
        }
    }
</style>
<div id="woocommerce-eshipper-shipping-plugin" style="display:none;">
    <div class="eshipper_activate woocommerce-eshipper-shipping-plugin es-box es-box-primary" style="margin: 0;">
        <div class="eshipper_logo">
            <b>
                <img src="<?= ESHIPPER_PLUGIN_URL ?>img/eShipper.png " alt="eShipper" border="0" height="30" style="display: inline-block;
                vertical-align: middle;"/>
                <span style="display: inline-block; vertical-align: middle;"> Commerce</span>
            </b>
            <br>
        </div>
        <p style="text-align: center; font-weight: bold">Please enter login credentials provided by eShipper</p>
        <div class="body">
            <div class="panel active">
                <form id="eshipper_login_form">
                    <div class="es-row">
                        <div class="col-25">
                            <label class="es_input_class_label" for="domain_url">Domain URL</label>
                        </div>
                        <div class="col-75">
                            <input class="es_input_class" type="text" id="domain_url" name="domain_url" placeholder="https://domain_name.com"
                                   value="https://ww2.eshipper.com">
                            <small>This should be a valid eShipper domain.</small>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-25">
                            <label class="es_input_class_label" for="username">Username</label>
                        </div>
                        <div class="col-75">
                            <input class="es_input_class" type="text" id="username" name="username" placeholder="Username">
                            <small>Enter your eShipper username to connect the plugin to eShipper services.</small>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-25">
                            <label for="password">Password</label>
                        </div>
                        <div class="col-75">
                            <input class="es_input_class" type="password" id="password" name="password" placeholder="Password">
                            <input type="hidden" name="grant_type" value="password">
                            <input type="hidden" name="client_id" value="web_app">
                            <small>Enter your eShipper password to connect the plugin to eShipper services.</small>
                        </div>
                    </div>
                </form>
            </div>
            <div class="panel" data-panel-id="confirm" id="eshipper_message"><span class="msg"></span></div>
        </div>
        <div class="footer">
            <a href="#" class="button button-secondary button-close tracker-button-close login_cancel_button">Cancel</a>
            <a href="#" class="button button-primary button-deactivate allow-validation" style="margin-left: 1%"
               data-redirect-url="<?php echo pluginLifeCycle::getEshipperSettingsLink() ?>">
                Validate
            </a>
        </div>
    </div>
</div>
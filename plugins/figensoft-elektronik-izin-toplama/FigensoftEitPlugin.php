<?php

/**
 * The plugin bootstrap file
 *
 * This file is read by WordPress to generate the plugin information in the
 * plugin admin area. This file also defines a function that starts the plugin.
 *
 * @link              https://www.postaguvercini.com/
 * @since             1.0.0
 * @package           Figensoft.Sms
 *
 * @wordpress-plugin
 * Plugin Name:       Figensoft Elektronik İzin Toplama
 * Plugin URI:        https://www.postaguvercini.com/
 * Description:       Figensoft Elektronik İzin Toplama modülü ile ETK ve KVKK izinlerinizi üyelik sırasında toplayabilirsiniz
 * Version:           1.0.0
 * Author:            Figensoft
 * Author URI:        https://figensoft.com/
 * Requires PHP: 7.0
 * License: GPLv2 or later
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 */

add_action('plugins_loaded', 'figensoft_eit_init', 11);

function figensoft_eit_init()
{

    require_once plugin_dir_path(__FILE__) . '/library/AdminSettings.php';
}

function feit_add_script()
{

    $eit_settings_options = get_option('eit_settings_option_name');
    $form_url = $eit_settings_options['form_url']; // Form Url
    $form_email = $eit_settings_options['form_email']; // Email
    $form_phone = $eit_settings_options['form_phone']; // Email
    $form_button = $eit_settings_options['save_button']; // Form button
    $form_post = $eit_settings_options['form_post']; // Form post
    $form_other_data = $eit_settings_options['other_data']; // Other data

    //parse json data
    $json_data = json_decode($form_other_data);
    //wc_get_logger()->info($form_other_data);
    //wc_get_logger()->info($json_data);

    wp_register_script('my_script', plugins_url('FigensoftEitForm.js', __FILE__), array('jquery'), '1.1', true);

    wp_enqueue_script('my_script');

    wp_localize_script(
        'my_script',
        'eit_settings',
        array(
            'form_button' => $form_button,
            'form_post' => $form_post,
            'form_email' => $form_email,
            'form_phone' => $form_phone,
            'form_url' => $form_url,
            'other_data' => $json_data,
            'home_url' => get_home_url(),
        )
    );
}

function feit_mail_check($data)
{
    $id = email_exists($data['email']);
    if ($id == false) {
        return true;
    }
    return false;
}

add_action('rest_api_init', function () {
    register_rest_route('eit_wordpress/v1', '/email_not_used/(?P<email>.+)', array(
        'methods' => 'GET',
        'callback' => 'feit_mail_check',
    ));
});

add_action('woocommerce_register_form', 'feit_add_form');

function feit_add_form()
{

    woocommerce_form_field(
        'fgn_name_surname',
        array(
            'type'        => 'text',
            'required'    => true, // just adds an "*"
            'label'       => 'Ad Soyad'
        ),
        (sanitize_text_field($_POST['fgn_name_surname']) != null ? sanitize_text_field($_POST['fgn_name_surname']) : '')
    );

    woocommerce_form_field(
        'fgn_firstname',
        array(
            'type'        => 'text',
            'required'    => true, // just adds an "*"
            'label'       => 'Ad'
        ),
        (sanitize_text_field($_POST['fgn_firstname']) != null ? sanitize_text_field($_POST['fgn_firstname']) : '')
    );

    woocommerce_form_field(
        'fgn_surname',
        array(
            'type'        => 'text',
            'required'    => true, // just adds an "*"
            'label'       => 'Soyad'
        ),
        (sanitize_text_field($_POST['fgn_surname']) != null ? sanitize_text_field($_POST['fgn_surname']) : '')
    );

    woocommerce_form_field(
        'fgn_phone_number',
        array(
            'type'        => 'text',
            'required'    => true, // just adds an "*"
            'label'       => 'Telefon'
        ),
        (sanitize_text_field($_POST['fgn_phone_number']) != null ? sanitize_text_field($_POST['fgn_phone_number']) : '')
    );
}

add_action('wp_enqueue_scripts', 'feit_add_script');

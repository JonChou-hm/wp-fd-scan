<?php

/**
 * @package Temple
 */

namespace Inc\Admin;

use Inc\Admin\SettingApi;
use Inc\Admin\AdminCallback;
use Inc\BaseController;

class Settings extends BaseController
{
    public $setting;
    public $callbacks;
    public $manager;
    public $pages = array();
    public $subPages = array();

    public function register()
    {
        $this->setting = new SettingApi();
        $this->callbacks = new AdminCallback();
        $this->setPages();
        $this->setSettings();
        $this->setSections();
        $this->setFields();
        $this->setting->addPages($this->pages)->withSubPage('Settings')->addsubPages($this->subPages)->register();
    }

    public function setPages()
    {
        $this->pages = [
            [
                'page_title' => 'Temple',
                'menu_title' => 'Temple',
                'capability' => 'manage_options',
                'menu_slug' => 'temple',
                'callback' => array($this->callbacks, 'dashboard'),
                'icon_url' => 'dashicons-admin-network',
                'position' => 110
            ]
        ];
    }

    public function setSettings()
    {
        $args = [
            [
                'option_group' => 'setting_options_group',
                'option_name' => 'temple_bearer_token',
                'callback' => array($this->callbacks, 'settingOptionsGroup')
            ]
        ];
        $this->setting->setSettings($args);
    }

    public function setSections()
    {
        $args = [
            [
                'id' => 'setting_temple_bearer_token_section',
                'title' => 'Settings',
                'page' => 'temple'
            ]
        ];
        $this->setting->setSections($args);
    }

    public function setFields()
    {
        $args = [
            [
                'id' => 'temple_bearer_token',
                'title' => 'API Token',
                'callback' => array($this, 'textField'),
                'page' => 'temple',
                'section' => 'setting_temple_bearer_token_section',
                'args' => array(
                    'option_name' => 'temple_bearer_token',
                    'label_for' => 'temple_bearer_token'
                )
            ]
        ];
        $this->setting->setFields($args);
    }

    public function textField($args)
    {
        $name = $args['label_for'];
        $option_name = $args['option_name'];
        $value = esc_attr(get_option($option_name));
        echo '<div><input type="text" class="regular-text" id="' . esc_attr($name) . '" name="' . esc_attr($option_name) . '" value="' . esc_attr($value) . '"></div>';
    }
}

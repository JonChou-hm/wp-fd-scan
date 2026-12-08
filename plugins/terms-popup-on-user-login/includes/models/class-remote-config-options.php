<?php

class TPUL_Remote_Config_Options {

    private $options = false;
    private $options_name = 'tpul_settings_remote_config_options';

    private $defaults = array(
        'enable_remote_config' => false,
        'remote_manifest_url' => '',
    );

    public function __construct() {
        $this->options = get_option($this->options_name);
    }

    public function default_options() {
        return $this->defaults;
    }

    public function get_options() {
        if (false ==  $this->options) {
            return $this->default_options();
        }
        return $this->options;
    }

    public function get_option($option) {
        if (isset($this->options[$option])) {
            return $this->options[$option];
        }
        return $this->defaults[$option];
    }

    public function export_all_settings() {
        // return all the attributes
        $export = $this->options;
        return $export;
    }
}

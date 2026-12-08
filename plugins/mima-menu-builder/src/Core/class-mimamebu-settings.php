<?php

if (!defined('ABSPATH')) exit;

class Mimamebu_Settings {

    private $option_key = 'mimamebu_settings';

    public function get() {
        return get_option($this->option_key, []);
    }

    public function update($data) {
        return update_option($this->option_key, $data);
    }

    public function get_single($key, $default = null) {
        $settings = $this->get();
        return isset($settings[$key]) ? $settings[$key] : $default;
    }

    public function update_single($key, $value) {
        $settings = $this->get();
        $settings[$key] = $value;
        return $this->update($settings);
    }
}

<?php

defined('ABSPATH') || exit;

class WC_PayArc_API_Account_Settings_Response {

    /** @var array */
    protected $data = [];

    /**
     * @param array $response Raw response array from API
     */
    public function __construct(array $response) {
        $this->data = $response['data'][0]['surchargesettings']['data'] ?? [];
    }

    /**
     * Return all settings as an array
     *
     * @return array
     */
    public function get_data() {
        return $this->data;
    }
}

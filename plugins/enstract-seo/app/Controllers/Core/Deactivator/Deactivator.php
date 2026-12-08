<?php

use GuzzleHttp\Client;

class EnstractDeactivator {
    
    public function __construct() {
        // add_action('init', array($this, 'deactivate'));

        $this->client = new Client;

        // $this->api_route = 'http://api.enstract.local:8000/';
        $this->api_route = 'https://enstract.api.adapt.digital/';
    }

    public function deactivate() {
        // Deactive options here
        unregister_taxonomy('entities');
        delete_option('enstractUserToken');
        $this->triggerPluginDeactivateEmail();
    }

    public function triggerPluginDeactivateEmail() {
      try {
            $response = $this->client->post($this->api_route . 'api/emails/plugin-uninstalled', [
                'form_params' => [
                    'email' => get_option('admin_email'),
                    'site_url' => get_option('siteurl'),
                    // 'referrer' => $referrer,
                ],
                'headers' => [
                    'Accept' => 'application/json',
                ]
           ]);

        } catch (Exception $e) {
            print_r('<pre>'.$e.'</');
            die();
        }
    }
}
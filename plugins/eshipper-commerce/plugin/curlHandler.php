<?php

class curlHandler
{
    private $logger;

    public function __construct()
    {
        $this->logger = wc_get_logger();
    }

    public function sendCurlRequest($requestData, $url, $method, $headers)
    {
        // Conceal sensitive request information from logs
        $data = json_decode($requestData, true);
        if (isset($data['password'])) {
            $data['password'] = '*****';
        }
        if (isset($data['consumer_secret'])) {
            $data['consumer_secret'] = '*****';
        }
        if (isset($data['consumer_key'])) {
            $data['consumer_key'] = '*****';
        }
        // Print to logs
        $this->log('EShipper API Request', [
            'url' => $url,
            'headers' => $headers,
            'body' => json_encode($data),
        ]);

        $args = [
            'body' => $method === 'POST' ? $requestData : $data, // Get request needs array instead of json encoded string
            'timeout' => 30,
            'httpversion' => '1.0',
            'headers' => $headers,
        ];

        if ($method === 'GET') {
            // Although GET is not used anywhere yet
            $response = wp_remote_get($url, $args);
        } else {
            $response = wp_remote_post($url, $args);
        }

        if ($response instanceof WP_Error) {
            $this->log('EShipper API Error', [
                'code' => $response->get_error_code(),
                'error' => $response->get_error_message(),
            ]);
        }

        $httpResponseCode = wp_remote_retrieve_response_code($response);
        $response = wp_remote_retrieve_body($response);

        $this->log('EShipper API Response', [
            'code' => $httpResponseCode,
            'response' => $response,
        ]);

        return ['response' => json_decode($response), 'httpResponseCode' => $httpResponseCode];
    }

    /**
     * @param string $message
     * @param mixed $data
     *
     * @return void
     */
    private function log($message, $data)
    {
        $this->logger->debug($message . ' - ' . print_r($data, true), ['source' => 'eshipper']);
    }
}

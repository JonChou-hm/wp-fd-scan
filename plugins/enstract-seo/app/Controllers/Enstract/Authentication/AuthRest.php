<?php

use GuzzleHttp\Client;

class AuthRest {

        protected $client;
        protected $api_route;

        public function __construct() {
            $this->client = new Client;

            // $this->api_route = 'http://api.enstract.local:8000/';
            $this->api_route = 'https://enstract.bluearray.co.uk/';
        }

        public function checkAuth() {
            if(!get_option('enstractUserToken')) {
                // if no option we redirect the user to login page.
                // return new WP_Error( 'no_token', 'No Token Stored', array( 'status' => 403));
                return array('code' => 'invalid_token', 'message' => 'invalid token', 'status' => 403);
            }

            // Now we get that token we can now check our api to see if its
            // Authenticated. 
            try {
                $response = $this->client->get($this->api_route . 'api/users', [
                    'headers' => [
                        'Authorization' => 'Bearer ' . get_option('enstractUserToken'),
                        'Accept' => 'application/json',
                    ]
                ]);
            } catch (Exception $e) {
                return array('code' => 'invalid_token', 'message' => 'invalid token', 'status' => 403);
                // return new WP_Error( 'invalid_token', 'invalid token', array( 'status' => 403));
            }

            $json = $response->getBody();
            $user = json_decode($json, false);


            $return = array('code' => 'valid_token', 'message' => 'valid token', 'status' => 200, 'data' => $user);

            return $return;
     }

    public function logout() {
        delete_option('enstractUserToken');
        
        $return = array('message' => 'success');

        return wp_send_json_success($return);
    }

    public function updateToken($token) {

        update_option('enstractUserToken', $token);

        $return = array('message' => 'success');

        return wp_send_json_success($return);
    }
}
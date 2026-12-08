<?php 

use GuzzleHttp\Client;

class EntitiesCore {

    protected $client;

    public function __construct() {

        $this->client = new Client;
        $this->entity = new Entities;

        // $this->api_route = 'http://api.enstract.local:8000/';
        $this->api_route = 'https://enstract.bluearray.co.uk/';
    }

    public function DeleteEntityPost($post_id) {
      try {
        $response = $this->client->post($this->api_route . 'api/entities/delete-post', [
          'form_params' => [
            'post_id' => $post_id,
          ],
          'headers' => [
            'Authorization' => 'Bearer ' . get_option('enstractUserToken'),
            'Accept' => 'application/json',
          ]
        ]);

        $json = $response->getBody(); 
        $output = json_decode($json, false);

        // get all the term_ids
        foreach($output as $term) {
           $this->entity->removeTerm($post_id, $term->term_id);
        }

      } catch (Exception $e) {
        print_r($e);
      }
    }
}
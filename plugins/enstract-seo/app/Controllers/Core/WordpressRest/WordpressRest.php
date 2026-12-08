<?php

class WordpressRest {

    protected $client;
    protected $auth;
    protected $enstract;

    public function __construct() {

        add_action('rest_api_init', array($this, 'registerRestAPIS'));

        $this->auth = new AuthRest;
        $this->enstract = new Enstractor;
    }

    public function checkAuth() {
      return $this->auth->checkAuth();
    }

    public function logout() {
        return $this->auth->logout();
    }

    public function updateToken($request_data) {
         $data = $request_data->get_params();
         $token = $data['token'];

         $this->auth->updateToken($token);
    }

    public function fetchEntites($request_data) {
       $data = $request_data->get_params();
       return $this->enstract->fetchEntites($data['post_id']);
    }

    public function storeEntity($data) {
        return $this->enstract->storeEntity($data);
    }

    public function enstract($data) {
       return $this->enstract->enstract($data);
    }

    public function sortEntities($data) {
       return $this->enstract->sortEntities($data);
    }

    public function mergeSlugs($data) {
      return $this->enstract->mergeSlugs($data);
    }

    public function updateEntity($data) {
        return $this->enstract->update($data);
    }

    public function deleteEntities($data) {
        return $this->enstract->deleteEntities($data);
    }

    public function registerRestAPIS() {

        register_rest_route('enstract/v1', '/fetch/entites', array(
            'methods' => 'POST',
            'callback' => array($this, 'fetchEntites'),
        ));

        register_rest_route('enstract/v1', '/enstract/add/entity', array(
            'methods' => 'POST',
            'callback' => array($this, 'storeEntity'),
        ));

        register_rest_route( 'enstract/v1', '/logout', array(
            'methods' => 'POST',
            'callback' => array($this, 'logout'),
        ));

        register_rest_route( 'enstract/v1', '/checkauth', array(
            'methods' => 'GET',
            'callback' => array($this, 'checkAuth'),
        ));

        register_rest_route( 'enstract/v1', '/updatetoken', array(
            'methods' => 'POST',
            'callback' => array($this, 'updateToken'),
        ));

        register_rest_route('enstract/v1', '/enstract', array(
            'methods' => 'POST',
            'callback' => array($this, 'enstract'),
        ));

        register_rest_route('enstract/v1', '/enstract/sort/entities', array(
            'methods' => 'POST',
            'callback' => array($this, 'sortEntities'),
        ));

        register_rest_route('enstract/v1', '/enstract/entities/slugs', array(
            'methods' => 'POST',
            'callback' => array($this, 'mergeSlugs'),
        ));

        register_rest_route('enstract/v1', '/enstract/entities/update', array(
            'methods' => 'POST',
            'callback' => array($this, 'updateEntity'),
        ));

        register_rest_route('enstract/v1', '/enstract/entities/delete', array(
            'methods' => 'POST',
            'callback' => array($this, 'deleteEntities'),
        ));

    }
}
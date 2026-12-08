<?php

class Retorik_OpenIDConnectService {
  private $token_endpoint;
  private $client_id;
  private $client_secret;
  public $refresh_token;
  public $access_token;
  public $username;

  public function __construct($refresh_token = null, $access_token = null) {
    $this->token_endpoint = 'https://auth.retorik.ai/oidc/token';
    $this->client_id = 'retorik-wordpress';
    $this->client_secret = defined('RETORIK_CLIENT_SECRET') ? RETORIK_CLIENT_SECRET : '';
    $this->refresh_token = $refresh_token;
    $this->access_token = $access_token;
    $this->username = get_option('retorik_username_option');
  }

  public function authenticate($username, $password) {
    $response = wp_remote_post($this->token_endpoint, [
      'body' => [
        'grant_type'    => 'password',
        'client_id'     => $this->client_id,
        'client_secret' => $this->client_secret,
        'username'      => $username,
        'password'      => $password,
        'scope'         => 'offline_access openid profile email retorik:management:agents',
        'audience'      => 'management'
      ],
    ]);

    if (is_wp_error($response)) {
      return false;
    }

    $status_code = wp_remote_retrieve_response_code($response);
    if ($status_code < 200 || $status_code >= 300) {
      return false;
    }

    $data = json_decode(wp_remote_retrieve_body($response), true);

    if (isset($data['access_token'])) {
      $this->access_token  = $data['access_token'];
      $this->refresh_token = $data['refresh_token'];
      $this->username      = $username;
      $this->_saveTokens();
      return true;
    }

    return false;
  }

  public function logout() {
    $this->access_token  = null;
    $this->refresh_token = null;
    $this->username      = null;
    $this->_saveTokens();
  }

  public function checkAccessToken() {
    if (!$this->isAccessTokenValid()) {
      $this->refreshAccessToken();
    }
  }

  public function isAccessTokenValid() {
    if (empty($this->access_token)) {
      return false;
    }

    $expiration_time = $this->getAccessTokenExpirationTime();
    if ($expiration_time === false) {
      return false;
    }

    return (time() < $expiration_time);
  }

  public function getAccessTokenExpirationTime() {
    $parts = explode('.', $this->access_token);
    if (count($parts) !== 3) {
      return false;
    }

    $payload = base64_decode($parts[1]);
    if (!$payload) {
      return false;
    }

    $token_data = json_decode($payload, true);
    if (!isset($token_data['exp'])) {
      return false;
    }

    return (int)$token_data['exp'];
  }

  public function refreshAccessToken() {
    $response = wp_remote_post($this->token_endpoint, [
      'body' => [
        'grant_type'    => 'refresh_token',
        'client_id'     => $this->client_id,
        'client_secret' => $this->client_secret,
        'refresh_token' => $this->refresh_token,
      ],
    ]);

    if (is_wp_error($response)) {
      throw new Exception( esc_html( $response->get_error_message() ) );
    }

    $data = json_decode(wp_remote_retrieve_body($response), true);

    if (isset($data['access_token'])) {
      $this->access_token = $data['access_token'];
      $this->_saveTokens();
    }
  }

  private function _saveTokens() {
    if (!function_exists('update_option')) {
      return;
    }
    update_option('retorik_access_token_option', $this->access_token);
    update_option('retorik_refresh_token_option', $this->refresh_token);
    update_option('retorik_username_option', $this->username);
  }
}

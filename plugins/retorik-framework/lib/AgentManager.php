<?php

class Retorik_AgentManager {
  private $access_token;
  private $agentsFetchAddress    = "https://management.retorik.ai/v2/agents";
  private $agentDataFetchAddress = "https://management.retorik.ai/v2/agents/by-id-agent";

  public function __construct() {
    $this->access_token = $this->get_stored_access_token();
  }

  private function get_stored_access_token() {
    return get_option('retorik_access_token_option');
  }

  /**
   * Retrieve an array of all available agents for this account
   * @return array[Retorik_Agent]
   */
  public function getAgents(): array {
    $agents = [];

    $response = wp_remote_get($this->agentsFetchAddress, [
      'headers' => [
        'Authorization' => 'Bearer ' . $this->access_token
      ]
    ]);

    if (is_wp_error($response)) {
      retorik_write_log("Error fetching agents: " . $response->get_error_message());
      return $agents;
    }

    $responseBody = json_decode(wp_remote_retrieve_body($response), true);

    if (is_array($responseBody)) {
      foreach ($responseBody as $agentData) {
        $agent = new Retorik_Agent($agentData);
        $agents[] = $agent;
      }
    }

    $filteredArray = array_filter($agents, function ($a) {
      return is_object($a) && !is_null($a->getIdTenant());
    });

    if (count($filteredArray) > 1) {
      usort($filteredArray, function ($a, $b) {
        return strcmp($a->name, $b->name);
      });
    }

    return $filteredArray;
  }

  /**
   * Retrieve the data of the selected agent
   * @return Retorik_PaasAgent|null
   */
  public function getAgentData($idAgent): Retorik_PaasAgent|null {
    $response = wp_remote_get($this->agentDataFetchAddress . '/' . $idAgent, [
      'headers' => [
        'Authorization' => 'Bearer ' . $this->access_token
      ]
    ]);

    if (is_wp_error($response)) {
      retorik_write_log("Error fetching agent data: " . $response->get_error_message());
      return null;
    }

    $data = json_decode(wp_remote_retrieve_body($response), true);
    if ($data) {
      return new Retorik_PaasAgent($data);
    }

    return null;
  }
}

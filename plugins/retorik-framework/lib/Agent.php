<?php

class Retorik_Agent {
  public $idAgent;
  public $idTenant;
  public $name;
  public $idAccount;
  public $capacity;
  public $description;
  public $dateCreated;

  public function __construct($agentData) {
    // Initialisation des propriétés avec les données de l'agent
    foreach ($agentData as $key => $value) {
      $this->{$key} = $value;
    }
  }

  public function getIdAgent(): int {
    return $this->idAgent;
  }

  public function getIdTenant(): string | null {
    return $this->idTenant;
  }

  public function getName(): string | null {
    return $this->name;
  }

  public function getIdAccount(): int {
    return $this->idAccount;
  }

  public function getCapacity(): string | null {
    return $this->capacity;
  }

  public function getDescription(): string | null {
    return $this->description;
  }

  public function getDateCreated(): string | null {
    return $this->dateCreated;
  }
}

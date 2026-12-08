<?php

class Retorik_PaasAgent {
  public $agentIconUri;
  public $agentImg;
  public $agentImgFile;
  public $agentImgType;
  public $agentLogoUri;
  public $agentPackage;
  public $agentZone;
  public $baseUri;
  public $bddServer;
  public $bddLogin;
  public $bddName;
  public $bddPassword;
  public $botKey;
  public $capacity;
  public $dateCreated;
  public $description;
  public $hostIpAdress;
  public $hostDomain;
  public $hostUrls;
  public $idAccount;
  public $idAgent;
  public $idHostingMode;
  public $idTenant;
  public $isFreemium;
  public $keyAccess;
  public $urlAccess;
  public $name;
  public $showOnAskLea;
  public $speechServicesToken;
  public $speechServicesRegion;
  public $urlHosting;

  public $tenantName = "";
  public $prefix = "";
  public $prefixForUrl = "";

  public function __construct($agentData) {
    // Initialisation des propriétés avec les données de l'agent
    foreach ($agentData as $key => $value) {
      $this->{$key} = $value;
    }

    // Set tenantName and prefix values
    if (!empty($this->baseUri)) {
      // tenantName
      $urlPartsName = explode("/", $this->baseUri);
      $this->tenantName = $urlPartsName[1];

      // prefix
      $urlPartsPrefix = explode(".", $this->baseUri);
      if ($urlPartsPrefix[0] == "dev" || $urlPartsPrefix[0] == "preview") {
        $this->prefix = $urlPartsPrefix[0];
        $this->prefixForUrl = $urlPartsPrefix[0] . '.';
      }
    }    
  }
}

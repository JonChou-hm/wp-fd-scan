<?php
// Vérifie si WordPress est initialisé
if (!defined('ABSPATH')) {
  exit; // Quitte si WordPress n'est pas chargé
}

global $retorik_oidcService;

if (empty($retorik_oidcService->access_token) || empty($retorik_oidcService->refresh_token)) {
  // Aucune donnée d'authentification ou de tokens enregistrée, afficher la page de login
  include 'login-form.php';
} else {
  // Vérifier si l'access token est valide
  if ($retorik_oidcService->isAccessTokenValid()) {
    $retorik_username = $retorik_oidcService->username;
    include 'connection-info.php';
  } else {
    try {
      // Tenter de rafraîchir l'access token
      $retorik_oidcService->refreshAccessToken();
      $retorik_username = $retorik_oidcService->username;
      include 'connection-info.php';
    } catch (Exception $e) {
      // Rafraîchissement impossible, afficher la page de login
      include 'login-form.php';
    }
  }
}

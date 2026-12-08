<?php
/**
 * Télécharge le ZIP de sauvegarde depuis Nextcloud par morceaux (Range headers)
 */

if( !defined( 'ABSPATH' ) ){ exit(); }

@set_time_limit(0);

// Relance la restauration avec un plafond de tentatives ; au-delà, on abandonne proprement et on alerte.
if ( !function_exists('stn_restore_retry_or_fail') ) {
	function stn_restore_retry_or_fail($plugin, $table, $message) {
		global $wpdb;
		$retry = (int) get_transient('stn_restore_retry');
		if ( $retry < 5 ) {
			set_transient('stn_restore_retry', $retry + 1, HOUR_IN_SECONDS);
			wp_schedule_single_event(time() + 120, 'stn_RestoreInProgress');
		} else {
			delete_transient('stn_restore_retry');
			$wpdb->update($table, array('finish' => 1), array('finish' => 0));
			$plugin->sendInfo("ERREUR", $message . "<br>La restauration a été interrompue après plusieurs tentatives. Vérifiez que votre instance Nextcloud est accessible, puis relancez la restauration.");
		}
	}
}

$table    = $wpdb->prefix . 'stn_restoreInProgress';
$localFile = ABSPATH . "stnRestore_download.zip";

$backupUrl = get_option('url_dlwcloud') . '/remote.php/dav/files/' . get_option('login_dlwcloud')
           . get_option('folder_dlwcloud') . $restoreInProgress['backup_name'] . '.zip';

$authHeader = 'Basic ' . base64_encode( get_option('login_dlwcloud') . ':' . get_option('pass_dlwcloud') );

// Première fois : récupère la taille totale du fichier via HEAD
$fileSize = (int) $restoreInProgress['file_size'];

if ( $fileSize === 0 ) {

	$headResponse = wp_remote_request($backupUrl, array(
		'method'      => 'HEAD',
		'timeout'     => 30,
		'httpversion' => '1.0',
		'headers'     => array( 'Authorization' => $authHeader ),
	));

	if ( is_wp_error($headResponse) ) {
		stn_restore_retry_or_fail($this, $table, "La connexion à Nextcloud a échoué pendant le téléchargement de la sauvegarde.");
		exit();
	}

	$fileSize = (int) wp_remote_retrieve_header($headResponse, 'content-length');

	if ( $fileSize === 0 ) {
		$this->sendInfo("ERREUR", "Impossible de récupérer la taille de la sauvegarde sur Nextcloud. Vérifiez que le fichier existe.");
		$wpdb->update($table, array('finish' => 1), array('finish' => 0));
		exit();
	}

	$wpdb->update($table, array('file_size' => $fileSize), array('finish' => 0));
}

$offset = (int) $restoreInProgress['fileNumber'];

// Téléchargement terminé
if ( $offset >= $fileSize ) {
	$wpdb->update($table, array('etat' => 1, 'fileNumber' => 0), array('finish' => 0));
	wp_schedule_single_event(time(), 'stn_RestoreInProgress');
	exit();
}

// Calcul de la taille du chunk
$chunkSize = stn_save_to_nextcloud::stn_get_memory();
$end       = min($offset + $chunkSize - 1, $fileSize - 1);

$response = wp_remote_request($backupUrl, array(
	'method'      => 'GET',
	'timeout'     => 60,
	'httpversion' => '1.0',
	'decompress'  => false, // ZIP binaire : surtout pas de décompression auto (fausserait la taille/offset)
	'headers'     => array(
		'Authorization' => $authHeader,
		'Range'         => 'bytes=' . $offset . '-' . $end,
	),
));

if ( is_wp_error($response) ) {
	// Relance sans progresser, avec plafond pour ne pas boucler indéfiniment
	stn_restore_retry_or_fail($this, $table, "La connexion à Nextcloud a été interrompue pendant le téléchargement de la sauvegarde.");
	exit();
}

$code = (int) wp_remote_retrieve_response_code($response);

// On n'accepte que 206 (chunk partiel) ou 200 (fichier complet). Tout autre code = page d'erreur
// Nextcloud (401/404/416…) : ne JAMAIS l'écrire dans le ZIP, sinon archive corrompue silencieusement.
if ( $code !== 200 && $code !== 206 ) {
	stn_restore_retry_or_fail($this, $table, "Réponse inattendue de Nextcloud (HTTP " . $code . ") pendant le téléchargement de la sauvegarde.");
	exit();
}

$body = wp_remote_retrieve_body($response);

// Corps vide alors qu'il reste des octets à télécharger : anomalie → on relance (avec plafond)
if ( $body === '' ) {
	stn_restore_retry_or_fail($this, $table, "Réponse vide de Nextcloud pendant le téléchargement de la sauvegarde.");
	exit();
}

// Chunk valide reçu : on repart d'un compteur de relances propre
delete_transient('stn_restore_retry');

// 200 = le serveur a ignoré le Range et renvoyé tout le fichier → on réécrit depuis le début
$fromStart = ( $code === 200 || $offset === 0 );
$handle    = fopen($localFile, $fromStart ? 'wb' : 'ab');

if ( $handle === false ) {
	$this->sendInfo("ERREUR", "Impossible d'écrire le fichier de restauration sur le serveur. Vérifiez les permissions d'écriture sur " . ABSPATH);
	$wpdb->update($table, array('finish' => 1), array('finish' => 0));
	exit();
}

fwrite($handle, $body);
fclose($handle);

$newOffset = ( $code === 200 ) ? strlen($body) : $offset + strlen($body);
$wpdb->update($table, array('fileNumber' => $newOffset), array('finish' => 0));
wp_schedule_single_event(time(), 'stn_RestoreInProgress');

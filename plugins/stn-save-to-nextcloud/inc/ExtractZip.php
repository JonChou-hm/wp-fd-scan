<?php
/**
 * Extrait le ZIP de sauvegarde dans un dossier temporaire
 */

if( !defined( 'ABSPATH' ) ){ exit(); }

if ( !class_exists('ZipArchive') ) {
	$this->sendInfo("ERREUR", "L'extension PHP ZipArchive est requise pour la restauration.");
	$wpdb->update($wpdb->prefix.'stn_restoreInProgress', array('finish' => 1), array('finish' => 0));
	exit();
}

@set_time_limit(0);

$localFile  = ABSPATH . "stnRestore_download.zip";
$extractDir = ABSPATH . "stnRestore_temp/";

if ( !file_exists($localFile) ) {
	$this->sendInfo("ERREUR", "Le fichier ZIP de restauration est introuvable sur le serveur (" . $localFile . ").");
	$wpdb->update($wpdb->prefix.'stn_restoreInProgress', array('finish' => 1), array('finish' => 0));
	exit();
}

$zip = new ZipArchive();
$result = $zip->open($localFile);

if ( $result !== true ) {
	$this->sendInfo("ERREUR", "Impossible d'ouvrir le ZIP de restauration (code erreur : " . $result . "). Le fichier est peut-être corrompu.");
	$wpdb->update($wpdb->prefix.'stn_restoreInProgress', array('finish' => 1), array('finish' => 0));
	exit();
}

// Repart d'un dossier d'extraction propre (résidu éventuel d'une restauration précédente avortée)
if ( is_dir($extractDir) ) {
	$old = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($extractDir, RecursiveDirectoryIterator::SKIP_DOTS),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $old as $f ) { $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname()); }
} else {
	mkdir($extractDir, 0755, true);
}

if ( ! $zip->extractTo($extractDir) ) {
	$zip->close();
	$this->sendInfo("ERREUR", "L'extraction du ZIP de restauration a échoué (espace disque insuffisant ou archive corrompue).");
	$wpdb->update($wpdb->prefix.'stn_restoreInProgress', array('finish' => 1), array('finish' => 0));
	exit();
}
$zip->close();

// Supprime le ZIP téléchargé pour libérer de l'espace
unlink($localFile);

// Passe à la restauration BDD
$wpdb->update($wpdb->prefix.'stn_restoreInProgress', array('etat' => 2, 'fileNumber' => 0), array('finish' => 0));
wp_schedule_single_event(time(), 'stn_RestoreInProgress');

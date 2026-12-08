<?php
/**
 * Nettoyage des fichiers temporaires de restauration
 */

if( !defined( 'ABSPATH' ) ){ exit(); }

// Supprime le ZIP temporaire si encore présent
$localFile = ABSPATH . "stnRestore_download.zip";
if ( file_exists($localFile) ) {
	unlink($localFile);
}

// Supprime récursivement le dossier d'extraction
$extractDir = ABSPATH . "stnRestore_temp/";
if ( is_dir($extractDir) ) {
	$files = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($extractDir, RecursiveDirectoryIterator::SKIP_DOTS),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $files as $file ) {
		if ( $file->isDir() ) {
			rmdir($file->getPathname());
		} else {
			unlink($file->getPathname());
		}
	}
	rmdir($extractDir);
}

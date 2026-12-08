<?php
/**
 * Restaure wp-content, .htaccess et place wp-config.php pour révision manuelle.
 * Le traitement est découpé selon la mémoire disponible.
 */

if( !defined( 'ABSPATH' ) ){ exit(); }

@set_time_limit(0);

$extractDir       = ABSPATH . "stnRestore_temp/";
$sourceWpContent  = $extractDir . "wordpress/wp-content/";
$destWpContent    = ABSPATH . "wp-content/";

// Restauration de wp-content fichier par fichier avec reprise sur cron
if ( is_dir($sourceWpContent) ) {

	$files = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($sourceWpContent, RecursiveDirectoryIterator::SKIP_DOTS),
		RecursiveIteratorIterator::SELF_FIRST
	);

	$processed     = (int) $restoreInProgress['fileNumber']; // fichiers déjà traités aux passes précédentes
	$numFichier    = 0;
	$sizeProcessed = 0;
	$memoryFree    = stn_save_to_nextcloud::stn_get_memory();

	foreach ( $files as $file ) {

		$numFichier++;

		// Reprend depuis le dernier fichier traité
		if ( $numFichier <= $processed ) {
			continue;
		}

		$relativePath = substr($file->getPathname(), strlen($sourceWpContent));
		$dest         = $destWpContent . $relativePath;

		if ( $file->isDir() ) {
			if ( !is_dir($dest) ) {
				mkdir($dest, 0755, true);
			}
		} else {
			// Crée le répertoire parent si nécessaire
			$destDir = dirname($dest);
			if ( !is_dir($destDir) ) {
				mkdir($destDir, 0755, true);
			}

			if ( ! @copy($file->getPathname(), $dest) ) {
				// Copie échouée : on comptabilise pour le bilan final
				$n = (int) get_transient('stn_restore_fileerr');
				set_transient('stn_restore_fileerr', $n + 1, DAY_IN_SECONDS);
				error_log('[STN restore] copie échouée: ' . $dest);
			}

			$sizeProcessed += $file->getSize();
		}

		// Pause APRÈS avoir traité le fichier courant → progression garantie même si un seul
		// fichier dépasse la mémoire disponible (sinon il serait sauté définitivement).
		if ( $sizeProcessed > $memoryFree ) {
			$wpdb->update($wpdb->prefix.'stn_restoreInProgress', array('fileNumber' => $numFichier), array('finish' => 0));
			wp_schedule_single_event(time(), 'stn_RestoreInProgress');
			exit();
		}
	}
}

// Restauration du .htaccess
$sourceHtaccess = $extractDir . "wordpress/.htaccess";
if ( file_exists($sourceHtaccess) ) {
	copy($sourceHtaccess, ABSPATH . ".htaccess");
}

// wp-config.php : ne jamais écraser automatiquement
// → placé sous wp-config_stn_restore.php pour révision manuelle
$sourceWpConfig = $extractDir . "wordpress/wp-config.php";
$wpConfigNote   = '';
if ( file_exists($sourceWpConfig) ) {
	copy($sourceWpConfig, ABSPATH . "wp-config_stn_restore.php");
	$wpConfigNote = "<br><strong>Important :</strong> Le wp-config.php de la sauvegarde a été placé sous <code>wp-config_stn_restore.php</code> à la racine de votre site. Comparez-le avec votre wp-config.php actuel et remplacez manuellement si nécessaire.";
}

// Restauration terminée
$wpdb->update($wpdb->prefix.'stn_restoreInProgress', array('finish' => 1), array('finish' => 0));

// Nettoyage du dossier temporaire
include ('CleanRestore.php');

// Bilan des éventuelles erreurs rencontrées pendant la restauration (BDD + fichiers)
$sqlErr  = (int) get_transient('stn_restore_sqlerr');
$fileErr = (int) get_transient('stn_restore_fileerr');
$sqlMsg  = get_transient('stn_restore_sqlmsg');
delete_transient('stn_restore_sqlerr');
delete_transient('stn_restore_fileerr');
delete_transient('stn_restore_sqlmsg');
delete_transient('stn_restore_retry');

if ( $sqlErr > 0 || $fileErr > 0 ) {
	$warn = "La restauration est terminée, mais des erreurs ont été rencontrées :<br>";
	if ( $sqlErr > 0 )  { $warn .= "- " . $sqlErr . " requête(s) SQL en échec" . ( $sqlMsg ? " (première : " . esc_html($sqlMsg) . ")" : "" ) . "<br>"; }
	if ( $fileErr > 0 ) { $warn .= "- " . $fileErr . " fichier(s) non restauré(s) — voir le journal d'erreurs du serveur<br>"; }
	$warn .= "Vérifiez votre site et relancez la restauration si nécessaire." . $wpConfigNote;
	$this->sendInfo("RESTAURATION TERMINÉE (AVEC ERREURS)", $warn);
} else {
	$this->sendInfo("RESTAURATION TERMINÉE", "La restauration de votre site est terminée !" . $wpConfigNote);
}

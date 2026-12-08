<?php
/**
 * Restaure la base de données depuis le fichier SQL extrait.
 * Traite le fichier par morceaux pour éviter les timeouts.
 * Seules les tables correspondant au préfixe WordPress sont touchées.
 */

if( !defined( 'ABSPATH' ) ){ exit(); }

if ( !extension_loaded('mysqli') ) {
	$this->sendInfo("ERREUR", "L'extension PHP MySQLi est requise pour la restauration de la base de données.");
	$wpdb->update($wpdb->prefix.'stn_restoreInProgress', array('finish' => 1), array('finish' => 0));
	exit();
}

@set_time_limit(0);

$extractDir = ABSPATH . "stnRestore_temp/";
$sqlFile    = $extractDir . "stnSave_BDD_Wordpress.sql";

// Pas de fichier SQL → passe directement à la restauration des fichiers
if ( !file_exists($sqlFile) ) {
	$wpdb->update($wpdb->prefix.'stn_restoreInProgress', array('etat' => 3, 'fileNumber' => 0), array('finish' => 0));
	wp_schedule_single_event(time(), 'stn_RestoreInProgress');
	exit();
}

$mysqli = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);

if ( $mysqli->connect_error ) {
	$this->sendInfo("ERREUR", "Impossible de se connecter à la base de données lors de la restauration : " . $mysqli->connect_error);
	$wpdb->update($wpdb->prefix.'stn_restoreInProgress', array('finish' => 1), array('finish' => 0));
	exit();
}

$mysqli->set_charset('utf8mb4');
// Évite les échecs d'ordre DROP/CREATE/INSERT si des clés étrangères existent (rare sous WP, mais sûr)
$mysqli->query('SET FOREIGN_KEY_CHECKS=0');

$handle = fopen($sqlFile, 'r');

if ( $handle === false ) {
	$mysqli->close();
	$this->sendInfo("ERREUR", "Impossible de lire le fichier SQL de restauration.");
	$wpdb->update($wpdb->prefix.'stn_restoreInProgress', array('finish' => 1), array('finish' => 0));
	exit();
}

// Reprend là où on s'était arrêté
$offset = (int) $restoreInProgress['fileNumber'];
fseek($handle, $offset);

$memoryFree  = stn_save_to_nextcloud::stn_get_memory();
$prefix      = $wpdb->prefix;
$statement   = '';
$bytesRead   = 0;

// On ne s'arrête JAMAIS au milieu d'un statement : on lit toujours jusqu'au ';',
// et on ne coupe (pour relancer au prochain cron) qu'une fois le statement exécuté.
// Sinon un gros INSERT multi-lignes serait tronqué → perte de données silencieuse.
while ( !feof($handle) ) {

	$line = fgets($handle);
	if ( $line === false ) {
		break;
	}
	$bytesRead += strlen($line);
	$trimmed    = trim($line);

	// Hors statement : ignore les lignes vides et les commentaires
	if ( $statement === '' && ( $trimmed === '' || substr($trimmed, 0, 2) === '--' || substr($trimmed, 0, 2) === '/*' ) ) {
		if ( $bytesRead >= $memoryFree ) {
			break; // frontière propre : aucun statement en cours
		}
		continue;
	}

	$statement .= $line;

	// Fin de statement détectée
	if ( substr(rtrim($line), -1) === ';' ) {

		$upper = strtoupper(ltrim($statement));

		// Exécute les directives SET (charset, etc.)
		$isSetDirective = strpos($upper, 'SET ') === 0;

		// Exécute uniquement les opérations sur les tables du préfixe WP
		$affectsPrefixTable = strpos($statement, '`' . $prefix) !== false || strpos($statement, ' ' . $prefix) !== false;

		$isTableOp = (
			strpos($upper, 'DROP TABLE') !== false ||
			strpos($upper, 'CREATE TABLE') !== false ||
			strpos($upper, 'INSERT INTO') !== false
		);

		if ( $isSetDirective || ( $affectsPrefixTable && $isTableOp ) ) {
			if ( ! $mysqli->query($statement) ) {
				// Requête en échec : on comptabilise pour le bilan final (pas de restauration partielle muette)
				$n = (int) get_transient('stn_restore_sqlerr');
				set_transient('stn_restore_sqlerr', $n + 1, DAY_IN_SECONDS);
				if ( $n === 0 ) { set_transient('stn_restore_sqlmsg', $mysqli->error, DAY_IN_SECONDS); }
				error_log('[STN restore] SQL error: ' . $mysqli->error);
			}
		}

		$statement = '';

		// Budget mémoire atteint : on coupe ici, à une frontière de statement
		if ( $bytesRead >= $memoryFree ) {
			break;
		}
	}
}

fclose($handle);
$mysqli->close();

$currentPos = $offset + $bytesRead;
$fileSize   = filesize($sqlFile);

if ( $currentPos >= $fileSize ) {
	// BDD restaurée → passe à la restauration des fichiers
	$wpdb->update($wpdb->prefix.'stn_restoreInProgress', array('etat' => 3, 'fileNumber' => 0), array('finish' => 0));
} else {
	// Suite au prochain cron
	$wpdb->update($wpdb->prefix.'stn_restoreInProgress', array('fileNumber' => $currentPos), array('finish' => 0));
}

wp_schedule_single_event(time(), 'stn_RestoreInProgress');

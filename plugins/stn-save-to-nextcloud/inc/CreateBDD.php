<?php

/**
	Exporte la base de données WordPress dans un fichier SQL sur le serveur.
**/

if( !defined( 'ABSPATH' ) ){ exit(); }

if ( !extension_loaded('mysqli') ) {
	$this->sendInfo("ERREUR", "L'extension PHP MySQLi est requise par STN mais n'est pas activée sur votre hébergeur. Veuillez contacter votre hébergeur.");
	exit();
}

@set_time_limit(0);

$mysqli = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);

if ( $mysqli->connect_error ) {
	$this->sendInfo("ERREUR", "Impossible de se connecter à la base de données : " . $mysqli->connect_error);
	exit();
}

// Récupération des tables correspondant au préfixe WordPress
// Le préfixe est échappé pour que _ et % ne soient pas interprétés comme wildcards LIKE
$escapedPrefix = str_replace(array('\\', '_', '%'), array('\\\\', '\\_', '\\%'), $wpdb->prefix);
$tables        = array();
$showTables    = $mysqli->query("SHOW TABLES LIKE '" . $escapedPrefix . "%'");

while ($row = $showTables->fetch_array()) {
	$tables[] = $row[0];
}

// Création du fichier SQL
$bddfile = ABSPATH . "stnSave_BDD_Wordpress.sql";
$handle  = fopen($bddfile, "wb");

if ( $handle === false ) {
	$mysqli->close();
	$this->sendInfo("ERREUR", "Impossible de créer le fichier de sauvegarde SQL. Vérifiez les permissions d'écriture sur le serveur.");
	exit();
}

fwrite($handle, "/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;\n/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;\n/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;\n/*!40101 SET NAMES utf8mb4 */;\n\n");

foreach ($tables as $table) {

	fwrite($handle, "DROP TABLE IF EXISTS $table;\n");

	$createTable = $mysqli->query("SHOW CREATE TABLE $table");
	$row2        = $createTable->fetch_row();
	fwrite($handle, $row2[1] . ";\n\n");

	$selectAll = $mysqli->prepare("SELECT * FROM $table");
	$selectAll->execute();
	$result = $selectAll->get_result();

	// On borne la taille de chaque INSERT : ça garde la mémoire sous contrôle à la
	// restauration (lecture statement par statement) et évite de dépasser max_allowed_packet.
	$maxInsertBytes = 500000; // ~0,5 Mo par statement
	$count          = 1;
	$insertBytes    = 0;

	while ($row = $result->fetch_assoc()) {

		$values = array();

		foreach ($row as $columnName => $value) {
			if ( is_null($value) ) {
				$values[] = 'NULL';
			} elseif ( preg_match('/[^\x20-\x7E]/', $value) ) {
				$values[] = "0x" . bin2hex($value);
			} else {
				$values[] = "'" . $mysqli->real_escape_string($value) . "'";
			}
		}

		$rowSql = "(" . implode(", ", $values) . ")";

		if ( $count === 1 ) {
			fwrite($handle, "INSERT INTO $table (" . implode(", ", array_keys($row)) . ") VALUES\n" . $rowSql);
			$insertBytes = strlen($rowSql);
		} else {
			fwrite($handle, ",\n" . $rowSql);
			$insertBytes += strlen($rowSql);
		}

		$count++;

		// Referme le statement courant dès qu'il devient trop gros, puis repart sur un nouvel INSERT
		if ( $insertBytes > $maxInsertBytes ) {
			fwrite($handle, ";\n");
			$count       = 1;
			$insertBytes = 0;
		}
	}

	// Referme le dernier INSERT ouvert (rien si la table est vide)
	if ( $count > 1 ) {
		fwrite($handle, ";\n");
	}
	fwrite($handle, "\n");
}

fclose($handle);
$mysqli->close();

// Passage à l'étape suivante selon le mode de sauvegarde
if ( get_option("bdd_only_dlwcloud") == "true" ) {
	$datafinish = array("etat" => 2, "fileNumber" => 0);
} else {
	$datafinish = array("etat" => 1, "fileNumber" => 0);
}

$wpdb->update($wpdb->prefix.'stn_saveInProgress', $datafinish, array("finish" => 0));
wp_schedule_single_event(time(), 'stn_SaveInProgress');

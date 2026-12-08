<?php
/*
* Fusion des fichiers à sauvegarder dans un Zip global
*
*/
if( !defined( 'ABSPATH' ) ){ exit(); }

// Vérification de l'extension ZipArchive
if ( !class_exists('ZipArchive') ) {
	$this->sendInfo("ERREUR", "L'extension PHP ZipArchive (php-zip) est requise par STN mais n'est pas activée sur votre hébergeur. Veuillez contacter votre hébergeur.");
	exit();
}

@set_time_limit(0);

//création du zip
$zipFusion = new ZipArchive();

if ( !file_exists( ABSPATH . "stnSave_final.zip" ) ){
	
	$zipFusion->open(ABSPATH . "stnSave_final.zip", ZipArchive::CREATE);
	
}else{
	
	$zipFusion->open(ABSPATH . "stnSave_final.zip");

};

//ajout des fichiers complémentaires
$sqlFiles = glob(ABSPATH . "*.sql");

foreach ($sqlFiles as $sqlFile) {
	$sqlFilename = basename($sqlFile);
	$zipFusion->addFile($sqlFile, $sqlFilename);
};

//add config file Wordpress seulement si bdd only n'est pas actif
if( get_option("bdd_only_dlwcloud") !== "true"){
	
	if ( file_exists(ABSPATH . "wp-config.php") ) {
		$zipFusion->addFile(ABSPATH . "wp-config.php", "wordpress/wp-config.php");
	}
	// Certains sites (Nginx, config serveur) n'ont pas de .htaccess
	if ( file_exists(ABSPATH . ".htaccess") ) {
		$zipFusion->addFile(ABSPATH . ".htaccess", "wordpress/.htaccess");
	}

};

$zipFusion->close();

foreach ($sqlFiles as $sqlFile) {
	unlink($sqlFile);
};

//On change l'état de la sauvegarde
$datafinish = array(
				"etat" => 3
			  );
$wherefinish = array( "finish" => 0 );
$wpdb->update( $wpdb->prefix.'stn_saveInProgress' , $datafinish, $wherefinish );

//lancement de la prochaine étape
wp_schedule_single_event(time(),'stn_SaveInProgress');

?>

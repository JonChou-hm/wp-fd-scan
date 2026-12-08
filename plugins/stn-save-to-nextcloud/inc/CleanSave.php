<?php

/**
	Nettoyage des sauvegardes : conserve les 3 dernières présentes physiquement
	sur Nextcloud avec un UUID valide. Supprime tout le reste (BDD + Nextcloud).
**/

if( !defined( 'ABSPATH' ) ){ exit(); }

// Nombre de sauvegardes à conserver (option admin, défaut 3)
$stnMaxSaves = max(1, (int) get_option('nb_save_dlwcloud', 3));

$authHeader = 'Basic ' . base64_encode(get_option('login_dlwcloud') . ':' . get_option('pass_dlwcloud'));

$deleteArgs = array(
	'method'      => 'DELETE',
	'timeout'     => 30,
	'httpversion' => '1.0',
	'blocking'    => true,
	'headers'     => array( 'Authorization' => $authHeader ),
	'body'        => array(),
	'cookies'     => array(),
);

// Toutes les sauvegardes terminées, de la plus récente à la plus ancienne
$allSaves = $wpdb->get_results(
	"SELECT id_zip, name, uuid FROM " . $wpdb->prefix . "stn_saveInProgress WHERE finish = '1' ORDER BY id_zip DESC"
);

$validCount = 0;

foreach ( $allSaves as $save ) {

	// Sauvegarde sans UUID ou sans nom : entrée corrompue → suppression BDD uniquement
	if ( empty($save->uuid) || empty($save->name) ) {
		$wpdb->delete($wpdb->prefix.'stn_saveInProgress', array('id_zip' => $save->id_zip));
		continue;
	}

	$fileUrl = get_option('url_dlwcloud') . '/remote.php/dav/files/'
	         . get_option('login_dlwcloud') . get_option('folder_dlwcloud')
	         . $save->name . '.zip';

	$head = wp_remote_request($fileUrl, array(
		'method'      => 'HEAD',
		'timeout'     => 10,
		'httpversion' => '1.0',
		'blocking'    => true,
		'headers'     => array( 'Authorization' => $authHeader ),
		'body'        => array(),
		'cookies'     => array(),
	));

	// Nextcloud injoignable → on ne touche rien pour cette entrée
	if ( is_wp_error($head) ) {
		continue;
	}

	$code = wp_remote_retrieve_response_code($head);

	if ( $code === 200 ) {

		$validCount++;

		if ( $validCount > $stnMaxSaves ) {
			// Au-delà du quota : suppression sur Nextcloud et en BDD
			wp_remote_request($fileUrl, $deleteArgs);
			wp_remote_request(
				get_option('url_dlwcloud') . '/remote.php/dav/uploads/' . get_option('login_dlwcloud') . '/' . $save->uuid,
				$deleteArgs
			);
			$wpdb->delete($wpdb->prefix.'stn_saveInProgress', array('id_zip' => $save->id_zip));
		}
		// Sinon : dans le quota, on garde

	} else {
		// Fichier absent sur Nextcloud (404 ou autre) → nettoyage BDD uniquement
		$wpdb->delete($wpdb->prefix.'stn_saveInProgress', array('id_zip' => $save->id_zip));
	}
}

// Nettoyage des fichiers temporaires résiduels sur le serveur
$filesInFtp = glob(ABSPATH . 'stnSave_*');
if ( $filesInFtp ) {
	foreach( $filesInFtp as $file ){ unlink($file); }
}

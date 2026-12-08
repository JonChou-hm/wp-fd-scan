<?php 
	
/**
	Ce fichier permet d'envoyer les morceaux de fichiers (chunks) à NextCloud
**/

// Règle un problème de sécurité indiqué dans le mail
if( !defined( 'ABSPATH' ) ){ exit(); }

@set_time_limit(0);

//Ouverture du zip
$handle = fopen(ABSPATH . "stnSave_final.zip", 'rb');

// avancement fread déjà traité
fseek( $handle , intval( $inProgress['fileNumber'] ) );

$memoryFree = stn_save_to_nextcloud::stn_get_memory();

$thisChunk = fread($handle, ( $memoryFree ) );

// Tant que le fichier n'est pas entierement lu
if ( !empty( $thisChunk ) ){

	// Prépare le headers
	$headers = array(
	  'content-type'  => 'application/binary',
	  // Identifiant et mdp de NextCloud
	  'Authorization' => 'Basic ' . base64_encode(get_option("login_dlwcloud") . ":" . get_option("pass_dlwcloud")),
	);
				
	// Prépare les arguments
	$args = array(
	  // Requête de création
	  'method' => 'PUT',
	  'timeout' => 30,
	  'redirection' => 5,
	  'httpversion' => '1.0',
	  'blocking' => true,
	  'headers' => $headers,
	  'body' => $thisChunk,
	  'cookies' => array(),
	);

	// Envoi la requête (créer le morceau chunk dans le dossier uuid)
	$firstBit = str_pad( $inProgress['fileNumber'], 15, '0', STR_PAD_LEFT );
	$lastBit =  str_pad( ( $inProgress['fileNumber'] + $memoryFree ), 15, '0', STR_PAD_LEFT);
	
	$resSendChunk = wp_remote_request(get_option('url_dlwcloud').'/remote.php/dav/uploads/' . get_option('login_dlwcloud'). '/' . $inProgress['uuid'] ."/".$firstBit."-".$lastBit, $args);

	fclose($handle);

	$sendCode = is_wp_error($resSendChunk) ? 0 : (int) wp_remote_retrieve_response_code($resSendChunk);

	// Si l'envoi du chunk a échoué, on ne progresse pas → relance sans incrémenter,
	// mais avec un plafond pour ne pas boucler indéfiniment si Nextcloud reste injoignable.
	if ( $sendCode < 200 || $sendCode >= 300 ) {

		$retry = (int) get_transient('stn_send_retry');

		if ( $retry < 5 ) {
			set_transient('stn_send_retry', $retry + 1, HOUR_IN_SECONDS);
			wp_schedule_single_event(time() + 120, 'stn_SaveInProgress');
		} else {
			delete_transient('stn_send_retry');
			$recoverName = "stn_save_" . stn_save_to_nextcloud::getDomain() . "_" . date('YmdHis');
			if ( file_exists(ABSPATH . "stnSave_final.zip") ) {
				rename(ABSPATH . "stnSave_final.zip", ABSPATH . $recoverName . ".zip");
			}
			$wpdb->update(
				$wpdb->prefix.'stn_saveInProgress',
				array("name" => $recoverName, "finish" => 1),
				array("finish" => 0)
			);
			$info = "L'envoi de votre sauvegarde vers Nextcloud a échoué à plusieurs reprises.<br>"
			      . "Le fichier est disponible sur votre serveur (FTP) sous le nom : <strong>" . $recoverName . ".zip</strong><br>"
			      . "Veuillez vérifier que votre instance Nextcloud est accessible puis relancer une sauvegarde.";
			$this->sendInfo("ERREUR", $info);
		}
		exit();
	}

	// Chunk envoyé : on repart d'un compteur de relances propre
	delete_transient('stn_send_retry');

	// Nouvelles données
	$data = array( "fileNumber"  => ( $inProgress['fileNumber'] + $memoryFree ) );
	$where = array("finish" => 0 );
	$wpdb->update($wpdb->prefix.'stn_saveInProgress', $data, $where);

	//on relance le cron et on sort
	wp_schedule_single_event(time(),'stn_SaveInProgress');

	exit();
		
};

fclose($handle);

//On change l'état de la sauvegarde
$datafinish = array(
				"etat" => 4,
				"fileNumber"  => 0
			  );
$wherefinish = array( "finish" => 0 );
$wpdb->update( $wpdb->prefix.'stn_saveInProgress' , $datafinish, $wherefinish );

//lancement de la prochaine étape
wp_schedule_single_event(time(),'stn_SaveInProgress');

?>

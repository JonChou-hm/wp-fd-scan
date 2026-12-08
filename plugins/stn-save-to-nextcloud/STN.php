<?php 

// Règle un problème de sécurité indiqué dans le mail
if( !defined( 'ABSPATH' ) ){ exit(); }

/**
 * Plugin Name: STN - Save To Nextcloud
 * Plugin URI: https://www.davelopweb.fr/
 * Description: Sauvegarde wordpress + Bdd mensuelle vers votre instance Nextcloud
 * Version: 2.6.2
 * Requires at least: 4.7
 * Requires PHP: 7.4
 * Author: Dave DELALLEAU
 * Author URI: https://www.davelopweb.fr/#contact
 * Network: True
 * Contributors: Lucas BOUTEVIN SANCE <lucas@davelopweb.fr>
 *
 */

// Dossier principal du plugin
define('PLUGIN_PATH_STN', dirname(plugin_dir_path( __FILE__ )) . "/stn-save-to-nextcloud/");

class stn_save_to_nextcloud{	
	
	// activation
	function activate(){
		
		// Création des tables
		global $wpdb;

		// Va chercher la type de la base
		$charset_collate = $wpdb->get_charset_collate();

		// Nom de la table
		$nameTable = $wpdb->prefix.'stn_saveInProgress';
		// Requête la la création de la table
		$sql = "CREATE TABLE IF NOT EXISTS $nameTable ( 
					id_zip int(11) NOT NULL auto_increment,
					name text DEFAULT NULL,
					fileNumber varchar(100) DEFAULT 0,
					etat int(2) DEFAULT 0,
					uuid text,
					finish int(2) DEFAULT 0, 
					PRIMARY KEY (id_zip)
				)$charset_collate;";		
				
		// Table de suivi des restaurations
		$nameTableRestore = $wpdb->prefix.'stn_restoreInProgress';
		$sql2 = "CREATE TABLE IF NOT EXISTS $nameTableRestore (
					id_restore int(11) NOT NULL auto_increment,
					backup_name text DEFAULT NULL,
					source varchar(20) DEFAULT 'nextcloud',
					fileNumber bigint(20) DEFAULT 0,
					file_size bigint(20) DEFAULT 0,
					etat int(2) DEFAULT 0,
					finish int(2) DEFAULT 0,
					PRIMARY KEY (id_restore)
				)$charset_collate;";

		// Va chercher le doc pour modifier la BDD
		require_once(ABSPATH.'wp-admin/includes/upgrade.php');

		// Applique les requêtes
		dbDelta($sql);
		dbDelta($sql2);
	}
		
	//désactivation
	function desactivate(){

		//suppression des crons
		if ( wp_next_scheduled ('stn_Save') ) {
			
			wp_clear_scheduled_hook('stn_Save');
		
		};	
		
		if ( wp_next_scheduled ('stn_Save',array('next')) ) {
			
			wp_clear_scheduled_hook('stn_Save',array('next'));
		
		};
		
		// Supprime les crons de restauration
		if ( wp_next_scheduled('stn_RestoreInProgress') ) {
			wp_clear_scheduled_hook('stn_RestoreInProgress');
		}

		// Nettoyage des fichiers temporaires de restauration
		$filesRestore = glob(ABSPATH . "stnRestore_*");
		if ( $filesRestore ) {
			foreach($filesRestore as $file){ if(is_file($file)) unlink($file); }
		}

		// Supprime les tables
		global $wpdb;
		$nameTable = $wpdb->prefix.'stn_saveInProgress';
		$wpdb->query( "DROP TABLE IF EXISTS $nameTable" );
		$wpdb->query( "DROP TABLE IF EXISTS " . $wpdb->prefix.'stn_restoreInProgress' );
		
		//suppression des options	
		$plugin_options = $wpdb->get_results("SELECT option_name FROM $wpdb->options WHERE option_name LIKE '%dlwcloud'");
		foreach ($plugin_options as $option) {
			delete_option($option->option_name);
		}		
						
		
	}

	//sauvegarde
	function stn_SaveInProgress($NbrRelance = 0){
		
		global $wpdb;

		//stockage de l'état de la sauvegarde
		$table_site=$wpdb->prefix."stn_saveInProgress";
		$rows = $wpdb->get_row("SELECT * from $table_site WHERE finish = 0 ");
		
		//si aucune save n'est en cours, création d'une nouvelle sauvegarde
		if ( empty( $rows->id_zip ) ) {
										
				//création d'un nouvelle sauvegarde
				$nomTable = $wpdb->prefix.'stn_saveInProgress';

				$inProgress = array(
					"fileNumber" => 0,
					"etat" => 0
				);
				
				$wpdb->insert($nomTable, $inProgress);
								
		}else{
			
				$inProgress = array(
					"fileNumber" => $rows->fileNumber ,
					"uuid" => $rows->uuid ,
					"etat" => $rows->etat
				);			
	
		};
				
		//reprise suivant l'état de la sauvegarde
		//switch
		switch ($inProgress['etat']) {  
				          	    
	          	    
			case "0":
			
				//Export de la BDD
				include ('inc/CreateBDD.php');
						
				//fin du script avant relance par cron pour eviter le timeout
				exit();

			
			
			case "1":
			
				//création du Zip
				include ('inc/CreateZip.php');
										
				//fin du script avant relance par cron pour eviter le timeout
				exit();				

			
			case "2":
			
				//Fusion des fichiers à sauvegarder
				include ('inc/FusionZip.php');
						
				//fin du script avant relance par cron pour eviter le timeout
				exit();				

			
			case "3":
			
				// Si la connexion avec NextCloud est correct
				if(stn_save_to_nextcloud::is_NextCloud_good()){
										
					//création de l'uuid sur Nextcloud si inxistant
					if ( empty( $inProgress['uuid'] )){
						
						// Génère un chaine de 16bits aléatoire
						$data = random_bytes(16);
						// Met la version à 0100
						$data[6] = chr(ord($data[6]) & 0x0f | 0x40);
						// Change les 6-7 bits à 10
						$data[8] = chr(ord($data[8]) & 0x3f | 0x80);

						// Prépare le nom du dossier avec un UUID
						$dirChunk = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
						
						// Prépare les arguments de la requête
						$args = array(
						  // Ordre de créer un dossier
						  'method' => 'MKCOL',
						  'timeout' => 30,
						  'redirection' => 5,
						  'httpversion' => '1.0',
						  'blocking' => true,
						  'headers' => array(
							// Identifiant et mdp de NextCloud
							'Authorization' => 'Basic ' . base64_encode(get_option("login_dlwcloud") . ":" . get_option("pass_dlwcloud")),
						   ),
						  'body' => array(),
						  'cookies' => array()
						);

						// Envoi de la requête
						$resCreateFolder = wp_remote_request(get_option('url_dlwcloud').'/remote.php/dav/uploads/' . get_option('login_dlwcloud'). '/' . $dirChunk, $args );
					
						//Stockage de l'UUID en bdd
						$datafinish = array(
										"uuid" => $dirChunk
									  );
						$wherefinish = array( "finish" => 0 );
						$wpdb->update( $wpdb->prefix.'stn_saveInProgress' , $datafinish, $wherefinish );	
						
						//Ajout de l'UUID crée dans le tableau inProgress
						$inProgress['uuid'] = $dirChunk;					
						
					};
					
					//Envoi du fichier Zip par morceau sur Nextcloud (Méthode recommandée Nextcloud)
					include ('inc/SendChunk.php');
		
					
				} else {

					$finalName = "stn_save_" . stn_save_to_nextcloud::getDomain() . "_" . date('YmdHis');
					if ( file_exists(ABSPATH . "stnSave_final.zip") ) {
						rename(ABSPATH . "stnSave_final.zip", ABSPATH . $finalName . ".zip");
					}
					$wpdb->update(
						$wpdb->prefix.'stn_saveInProgress',
						array("name" => $finalName, "finish" => 1),
						array("finish" => 0)
					);
					$info = "La connexion avec votre instance Nextcloud n'a pas été établie, votre sauvegarde n'a pas pu être envoyée.<br>"
					      . "Le fichier est disponible sur votre serveur (FTP) sous le nom : <strong>" . $finalName . ".zip</strong><br>"
					      . "Veuillez vérifier les informations concernant votre instance Nextcloud et que celle-ci est bien accessible en ligne.";
					$this->sendInfo("ERREUR", $info);

				};			
			
			exit();
			
			case "4":
				
				// Si la connexion avec NextCloud est correct
				if(stn_save_to_nextcloud::is_NextCloud_good()){
					
					//Reconstruction des chunks sur Nextcloud
					include ('inc/MergeChunk.php');
					
				} else {
					
					
					//relance dans 10 minutes avec un paramètre de relance pour ne relancer que 3 fois avant d'alerter
 					if ( $NbrRelance < 3 ) {
						
						$NbrRelance++;
						wp_schedule_single_event(time() + 600 ,'stn_SaveInProgress', array($NbrRelance));
					
					} else {

						$finalName = "stn_save_" . stn_save_to_nextcloud::getDomain() . "_" . date('YmdHis');
						if ( file_exists(ABSPATH . "stnSave_final.zip") ) {
							rename(ABSPATH . "stnSave_final.zip", ABSPATH . $finalName . ".zip");
						}
						$wpdb->update(
							$wpdb->prefix.'stn_saveInProgress',
							array("name" => $finalName, "finish" => 1),
							array("finish" => 0)
						);
						$info = "La connexion avec votre instance Nextcloud a été coupée pendant l'envoi de votre sauvegarde.<br>"
						      . "Le fichier est disponible sur votre serveur (FTP) sous le nom : <strong>" . $finalName . ".zip</strong><br>"
						      . "Veuillez vérifier les informations concernant votre instance Nextcloud et que celle-ci est bien accessible en ligne.";
						$this->sendInfo("ERREUR", $info);

					}
					

				};				
						
			exit();					

		};
		
	}
	
	// Programmation de la sauvegarde instantanée
	static function stn_Save($next=null){

		// Vérification du nonce uniquement quand déclenché depuis le formulaire admin
		if ( doing_action('admin_post_saveNow') ) {
			check_admin_referer('stn_save_now', 'stn_save_now_nonce');
		}

		//clean
		global $wpdb;
		$wpdb->delete( $wpdb->prefix.'stn_saveInProgress', array("finish" => "0" ) );
		$filesInFtp = glob(ABSPATH . "stnSave_*");
		foreach($filesInFtp as $file){ 	unlink($file);	};	
		

		//lancement de la sauvegarde
		if (!wp_next_scheduled ('stn_SaveInProgress')) {
			
			wp_schedule_single_event(time(),'stn_SaveInProgress');
			
		};
		
		//lancement direct
		if ( !$next ){

			//redirection page admin
			if(is_multisite()){
				// Redirige vers la page
				wp_redirect('/wp-admin/network/admin.php?page=stn_nextcloud-sauvegarder&save=now');
			}
			// Si on est sur un site classique
			else{
				// Redirige vers la page
				wp_redirect('/wp-admin/admin.php?page=stn_nextcloud-sauvegarder&save=now');

			}
			exit();
			
		//lancement programmé
		}else{
			
			stn_save_to_nextcloud::stn_programSave();
						
		};
		
	}
	
	// Retourne le nom de domain du site WordPress
	static function getDomain(){
	
		// Va chercher le nom de domain du WordPress
		$urlparts = parse_url(home_url());	
		// Va chercher le nom de domain du WordPress
		return $urlparts['host'];
	
	}	
	
	// Envoi des infos de sauvegardes par mail
	static function sendInfo($type,$text){

		// Convertit la liste d'emails séparés par ";" en tableau pour wp_mail()
		$recipients = array_filter( array_map( 'trim', explode( ';', get_option('email_dlwcloud') ) ) );

		$sujet = $type . ' > A propos de la sauvegarde de '. stn_save_to_nextcloud::getDomain();
		$headers[] = 'From: Save to Nextcloud <savetonextcloud@'. stn_save_to_nextcloud::getDomain().'>';
		$headers[] = 'Content-Type: text/html; charset=UTF-8';

		wp_mail( $recipients, $sujet, $text, $headers);

	}
	
	// Fonction qui test la connexion avec NextCloud
	static function is_NextCloud_good(){

		// Lance un test de connexion avec NextCloud
		$headers = array(
			// Login et mot de passe rentrée dans les champs
			'Authorization' => 'Basic ' . base64_encode(get_option("login_dlwcloud") . ":" . get_option("pass_dlwcloud")),
		);

		// Lance la requête de test de connexion
		$nextcloud_response = wp_remote_head(get_option('url_dlwcloud').'/remote.php/dav/files', array('headers' => $headers));	
			
		// Si la connexion est incorrect
		if(is_wp_error($nextcloud_response)){
			return false;
		}
		// Si la connexion est correct
		else{
			return true;
		}
	}
	
	// Sauvegarde programmée
	static function stn_programSave(){
		
		if ( wp_next_scheduled ('stn_Save',array('next')) ) {
			
			wp_clear_scheduled_hook('stn_Save',array('next'));
		
		};		
			
		// Si sauvegarde mensuelle
		if(get_option('frequency_dlwcloud') == "month"){
			$timestamp = strtotime('first '.get_option('day_dlwcloud').' of next month '.get_option('hour_dlwcloud').":00");
		}
		// Si sauvegarde hebdomadaire
		else if(get_option('frequency_dlwcloud') == "week"){
			$timestamp = strtotime('next '.get_option('day_dlwcloud').' '.get_option('hour_dlwcloud').":00");
		}
		// Sinon bi-mensuel
		else{
			switch(true){
				
				// Si on a pas dépassé le premier $jour du mois
				case time() < strtotime('first '.get_option('day_dlwcloud').' of this month '.get_option('hour_dlwcloud').":00"):
					$timestamp = strtotime('first '.get_option('day_dlwcloud').' of this month '.get_option('hour_dlwcloud').":00");
					break;
					
				// Si on a pas dépassé le troisième $jour du mois
				case time() < strtotime('third '.get_option('day_dlwcloud').' of this month '.get_option('hour_dlwcloud').":00"):
					$timestamp = strtotime('third '.get_option('day_dlwcloud').' of this month '.get_option('hour_dlwcloud').":00");
					break;
					
				// Sinon
				default:
					// Le premier $jour du mois suivant
					$timestamp = strtotime('first '.get_option('day_dlwcloud').' of next month '.get_option('hour_dlwcloud').":00");
					break;

			}
		}

		wp_schedule_single_event($timestamp,'stn_Save',array('next'));

	}
	
	static function stn_get_memory() {

		$memoryBefore = memory_get_usage();

		//récupération de la taille de mémoire allouée
		$memoryMax = ini_get('memory_limit');

		// -1 = mémoire illimitée → on retourne directement le plafond
		if ( $memoryMax == -1 ) {
			return 314572800;
		}

		switch ( substr ($memoryMax, -1) ) {
			case 'M': case 'm': $memoryMax = (int)$memoryMax * 1048576;break;
			case 'K': case 'k': $memoryMax = (int)$memoryMax * 1024;break;
			case 'G': case 'g': $memoryMax = (int)$memoryMax * 1073741824;break;
			default: $memoryMax = (int)$memoryMax; break;
		};

		//calcul de la mémoire restante moins 10% pour le reste du script
		$memoryLimit = ( $memoryMax - $memoryBefore ) * 0.9 ;

		//limit max
		if ( $memoryLimit > 314572800 ){ $memoryLimit = 314572800; };

		return (int)$memoryLimit;
	}

	// Lancement de la restauration depuis le formulaire admin (Nextcloud)
	function stn_RestoreFromNextcloud() {
		check_admin_referer('stn_restore_nextcloud', 'stn_restore_nextcloud_nonce');
		if ( !current_user_can('manage_options') ) { wp_die('Non autorisé'); }
		$backup_name = sanitize_text_field($_POST['backup_name']);
		stn_save_to_nextcloud::stn_StartRestore($backup_name, 'nextcloud');
	}

	// Lancement de la restauration depuis le formulaire admin (local)
	function stn_RestoreFromLocal() {
		check_admin_referer('stn_restore_local', 'stn_restore_local_nonce');
		if ( !current_user_can('manage_options') ) { wp_die('Non autorisé'); }
		$local_path = sanitize_text_field($_POST['local_path']);
		if ( empty($local_path) || !file_exists($local_path) ) {
			if ( is_multisite() ) {
				wp_redirect('/wp-admin/network/admin.php?page=stn_nextcloud-restaurer&restore_error=1');
			} else {
				wp_redirect('/wp-admin/admin.php?page=stn_nextcloud-restaurer&restore_error=1');
			}
			exit();
		}
		stn_save_to_nextcloud::stn_StartRestore(basename($local_path, '.zip'), 'local', $local_path);
	}

	// Initialise et programme une restauration
	static function stn_StartRestore($backup_name, $source, $local_path = '') {
		global $wpdb;
		$table = $wpdb->prefix.'stn_restoreInProgress';

		// Annule toute restauration en cours
		$wpdb->delete($table, array('finish' => 0));

		// Repart sur des compteurs propres (relances + bilan d'erreurs d'une restauration précédente)
		delete_transient('stn_restore_retry');
		delete_transient('stn_restore_sqlerr');
		delete_transient('stn_restore_sqlmsg');
		delete_transient('stn_restore_fileerr');

		// Nettoyage des fichiers temporaires
		$files = glob(ABSPATH . "stnRestore_*");
		if ( $files ) {
			foreach($files as $file){ if(is_file($file)) unlink($file); }
		}

		$etat = 0;

		// Si source locale : copie le ZIP et passe directement à l'extraction
		if ( $source == 'local' ) {
			copy($local_path, ABSPATH . "stnRestore_download.zip");
			$etat = 1;
		}

		$wpdb->insert($table, array(
			'backup_name' => $backup_name,
			'source'      => $source,
			'fileNumber'  => 0,
			'file_size'   => 0,
			'etat'        => $etat,
			'finish'      => 0,
		));

		wp_schedule_single_event(time(), 'stn_RestoreInProgress');

		if ( is_multisite() ) {
			wp_redirect('/wp-admin/network/admin.php?page=stn_nextcloud-restaurer&restore=now');
		} else {
			wp_redirect('/wp-admin/admin.php?page=stn_nextcloud-restaurer&restore=now');
		}
		exit();
	}

	// Machine d'état de la restauration (appelée par le cron)
	function stn_RestoreInProgress() {
		global $wpdb;
		$table = $wpdb->prefix.'stn_restoreInProgress';
		$rows = $wpdb->get_row("SELECT * FROM $table WHERE finish = 0");

		if ( empty($rows) ) return;

		$restoreInProgress = array(
			'id_restore'  => $rows->id_restore,
			'backup_name' => $rows->backup_name,
			'source'      => $rows->source,
			'fileNumber'  => $rows->fileNumber,
			'file_size'   => $rows->file_size,
			'etat'        => $rows->etat,
		);

		switch ( $restoreInProgress['etat'] ) {

			case "0":
				// Téléchargement depuis Nextcloud
				include ('inc/DownloadChunk.php');
				exit();

			case "1":
				// Extraction du ZIP
				include ('inc/ExtractZip.php');
				exit();

			case "2":
				// Restauration BDD
				include ('inc/RestoreBDD.php');
				exit();

			case "3":
				// Restauration des fichiers
				include ('inc/RestoreFiles.php');
				exit();
		}
	}

};

//Vue admin
$save_to_nextcloud=new stn_save_to_nextcloud();
register_activation_hook( PLUGIN_PATH_STN . 'STN.php',array($save_to_nextcloud,'activate'));
register_deactivation_hook( PLUGIN_PATH_STN . 'STN.php',array($save_to_nextcloud,'desactivate'));
add_action('stn_Save', array($save_to_nextcloud,'stn_Save'));
add_action('stn_SaveInProgress', array($save_to_nextcloud,'stn_SaveInProgress'));
// (admin_post_ProgramSave supprimé : le formulaire de planification va vers options.php, pas admin-post.php)
add_action('admin_post_saveNow', array($save_to_nextcloud,'stn_Save'));
add_action('stn_RestoreInProgress', array($save_to_nextcloud,'stn_RestoreInProgress'));
add_action('admin_post_restoreFromNextcloud', array($save_to_nextcloud,'stn_RestoreFromNextcloud'));
add_action('admin_post_restoreFromLocal', array($save_to_nextcloud,'stn_RestoreFromLocal'));


//activation des maj auto pour WP
$next_event_timestamp = wp_next_scheduled('stn_SaveInProgress');

// Si on a activer l'option pour gérer les auto update
if ( get_option("auto_update_dlwcloud") == "true" ) {
	
	global $wpdb;

	// date dernière sauvegarde
	$sql = "SELECT name FROM " . $wpdb->prefix . "stn_saveInProgress ORDER BY id_zip DESC LIMIT 1";
	$lastSave = $wpdb->get_results($sql);

	// Check if there are results
	if ($lastSave) {
		// Extract the last saved date from the result
		$date_str = $lastSave[0]->name;
		
        if (!empty($date_str)){
			// Extract the last 14 characters (assuming the date format is consistent)
			$date_substr = substr($date_str, -14, 14);

			// Extract date components
			$year = substr($date_substr, 0, 4);
			$month = substr($date_substr, 4, 2);
			$day = substr($date_substr, 6, 2);
			$hour = substr($date_substr, 8, 2);
			$minute = substr($date_substr, 10, 2);
			$second = substr($date_substr, 12, 2);

			// Calculate the difference between the current date and the last save date
			$last_save_date = new DateTime("$year-$month-$day $hour:$minute:$second");
			$current_date = new DateTime();
			$date_diff = $current_date->diff($last_save_date);
		
			// Check if the difference is less than two days
			if ($date_diff->days < 2) {
				add_filter('auto_update_core', '__return_true');
				add_filter('auto_update_theme', '__return_true');
				add_filter('auto_update_plugin', '__return_true');
				add_filter('auto_update_translation', '__return_true');
			} else {
				add_filter('auto_update_core', '__return_false');
				add_filter('auto_update_theme', '__return_false');
				add_filter('auto_update_plugin', '__return_false');
				add_filter('auto_update_translation', '__return_false');
			}
		}else{
			//sauvegarde en cours, pas d'auto-update
			add_filter('auto_update_core', '__return_false');
			add_filter('auto_update_theme', '__return_false');
			add_filter('auto_update_plugin', '__return_false');
			add_filter('auto_update_translation', '__return_false');			
		}
		
		
	}
};

/*menu administration*/
if (is_admin()){ 
	
	// Si on est sur un multisite
	if(is_multisite()){
		// Ajoute le menu, pas en mode sous-menu
		add_action('network_admin_menu','stn_savetonextcloud_setup_menu');
	}
	// Si on est sur un seul site
	else{
		// Ajoute le menu dans les réglages
		add_action('admin_menu','stn_savetonextcloud_setup_menu');
	}
	
	// Fonction d'ajout du menu
	function stn_savetonextcloud_setup_menu(){
		// Création du menu
		add_menu_page('Save To Nextcloud', 'Save To Nextcloud', 'manage_options', 'stn_nextcloud');
		// Ajoute un sous-menu "Sauvegarder"
		add_submenu_page('stn_nextcloud', 'Sauvegarder', 'Sauvegarder', 'manage_options', 'stn_nextcloud-sauvegarder', 'stn_savetonextcloud_param');
		// Ajoute un sous-menu "Restaurer"
		add_submenu_page('stn_nextcloud', 'Restaurer', 'Restaurer', 'manage_options', 'stn_nextcloud-restaurer', 'stn_savetonextcloud_restore');

		// La méthode "add_menu_page()" créer aussi un sous-menu "Save To NextCloud" alors on le supprime
		remove_submenu_page('stn_nextcloud', 'stn_nextcloud');

	}

	// Déclaration des settings admin
	add_action( 'admin_init', 'stn_savetonextcloud_settings' );	
	
	function stn_savetonextcloud_settings() {

		register_setting( 'nextcloud-group', 'url_dlwcloud',         array( 'sanitize_callback' => 'esc_url_raw' ) );
		register_setting( 'nextcloud-group', 'login_dlwcloud',       array( 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'nextcloud-group', 'pass_dlwcloud',        array( 'sanitize_callback' => 'stn_sanitize_password' ) );
		register_setting( 'nextcloud-group', 'frequency_dlwcloud',   array( 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'nextcloud-group', 'day_dlwcloud',         array( 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'nextcloud-group', 'hour_dlwcloud',        array( 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'nextcloud-group', 'folder_dlwcloud',      array( 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'nextcloud-group', 'email_dlwcloud',       array( 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'nextcloud-group', 'nb_save_dlwcloud',     array( 'sanitize_callback' => 'absint' ) );
		register_setting( 'nextcloud-group', 'auto_update_dlwcloud', array( 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'nextcloud-group', 'bdd_only_dlwcloud',    array( 'sanitize_callback' => 'sanitize_text_field' ) );

	}

	// Mot de passe Nextcloud : champ laissé vide = on conserve l'ancien ; pas de sanitize_text_field
	// (un mot de passe peut contenir des caractères "spéciaux" que le filtre altérerait).
	function stn_sanitize_password( $value ) {
		if ( $value === '' || $value === null ) {
			return get_option('pass_dlwcloud');
		}
		return $value;
	}
	
	
	function stn_notification() {
		if (isset($_GET['settings-updated']) && $_GET['settings-updated'] === 'true') {

			// Programme la prochaine sauvegarde uniquement depuis notre page de réglages
			if ( isset($_GET['page']) && $_GET['page'] === 'stn_nextcloud-sauvegarder' ) {
				stn_save_to_nextcloud::stn_programSave();
			}

			$timestamp = wp_next_scheduled('stn_Save', array('next'));
			$date_format = 'j F Y, H:i';
			$formatted_date = date_i18n($date_format, $timestamp);

			$notif = "Votre prochaine sauvegarde est programmée pour le ".$formatted_date.". Si vous ne l'avez pas encore fait, cliquez sur le bouton \"Faire une sauvegarde maintenant\" pour ne pas attendre";
			add_settings_error('stn', 'stn_success', $notif, 'updated-nag');

		} else if ( isset($_GET['save']) ) {

			$notif = "La sauvegarde est en cours, cela peut prendre quelques minutes. Vous recevrez un mail lorsque celle-ci sera terminée.";
			add_settings_error('stn', 'stn_success', $notif, 'updated-nag');

		}
	}
	//add_action('admin_notices', 'stn_notification');
	add_action('admin_init', 'stn_notification');

	
}

/*
 * API
 *
 */

// Réponse volontairement opaque (clés neutres) pour éviter toute interprétation par un tiers.
// Correspondance connue du superviseur (Yucca) :
//   p1 = fréquence, p2 = jour, p3 = heure, p4 = mise à jour en attente (1 = oui, 0 = non).
function all_user_param() {

	$out = array(
		'p1' => get_option('frequency_dlwcloud'),
		'p2' => get_option('day_dlwcloud'),
		'p3' => get_option('hour_dlwcloud'),
		'p4' => 0,
	);

	// Charger les fichiers d'administration si nécessaire (contexte REST / front-end)
	if ( ! function_exists( 'get_core_updates' ) ) {
		require_once ABSPATH . 'wp-admin/includes/update.php';
	}
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	// Forcer un contrôle frais : en contexte REST (sans admin ni cron récent) les transients
	// de mise à jour peuvent être vides ou périmés, ce qui masquerait des MAJ disponibles.
	if ( function_exists('wp_update_plugins') ) { wp_update_plugins(); }
	if ( function_exists('wp_update_themes') )  { wp_update_themes(); }
	if ( function_exists('wp_version_check') )  { wp_version_check(); }

	// Les données de MAJ sont TOUJOURS stockées en site-transient (single ET multisite) :
	// get_transient() en single-site renvoie vide → aucune détection.
	$plugin_updates = get_site_transient('update_plugins');
	$theme_updates  = get_site_transient('update_themes');
	$core_updates   = get_core_updates();

	if ( ! empty($plugin_updates->response) || ! empty($theme_updates->response) || (!empty($core_updates) && isset($core_updates[0]->response) && $core_updates[0]->response === 'upgrade') ) {
		$out['p4'] = 1;
	}

	return $out;
};

add_action( 'rest_api_init', function () {
	// Créer la route "parametre" dans l'API
	register_rest_route("STN", 'param', array(
	'methods' => 'GET',
	'callback' => 'all_user_param',
	'permission_callback' => '__return_true',
	) );
} );
	

// Réponse volontairement opaque et minimale. Correspondance connue du superviseur (Yucca) :
//   s1 = nombre de sauvegardes, s2 = date de la prochaine sauvegarde,
//   s3 = horodatage (14 chiffres) de la dernière sauvegarde.
// On n'expose ni UUID, ni nom de fichier complet, ni état interne.
function get_all_saves() {

	global $wpdb;

	$result = array();

	$allSaves = $wpdb->get_results("SELECT name FROM " . $wpdb->prefix . "stn_saveInProgress ORDER BY id_zip DESC");

	$result["s1"] = count($allSaves);

	$timestamp    = wp_next_scheduled('stn_Save', array('next'));
	$result["s2"] = $timestamp ? date('Y-m-d H:i:s', $timestamp) : "vide";

	// Horodatage de la dernière sauvegarde nommée (14 derniers chiffres du nom)
	$lastStamp = '';
	foreach ($allSaves as $save) {
		if ( !empty($save->name) ) {
			$lastStamp = substr($save->name, -14);
			break;
		}
	}
	$result["s3"] = $lastStamp;

	return $result;
};
	
// Créer l'action "get_user_param"
add_action( 'rest_api_init', function () {
		// Créer la route "parametre" dans l'API
		register_rest_route("STN", 'saves', array(
		// Méthode GET
		'methods' => 'GET',
		// Appelle la méthode "all_user_param"
		'callback' => 'get_all_saves',
		'permission_callback' => '__return_true',
	) );
} );



/*page admin*/
function stn_savetonextcloud_param(){?>
	
<div class="wrap">
	<h2>"Save To Nextcloud"</h2>
	<h2 style="margin-left:50px;">Sauvegarder</h2>
	<p>Veuillez renseigner vos paramètres</p>
	<form method="post" action="<?php echo admin_url( 'options.php' );?>">
		<?php
		settings_fields( 'nextcloud-group' );
		do_settings_fields( 'nextcloud-group','dlwcloud' );?>

		<table class="form-table">
			<tr valign="top">
			<th scope="row">URL ( https://cloud.domaine.fr )</th>
			<td><input type="text" name="url_dlwcloud" value="<?php echo esc_url(get_option('url_dlwcloud')); ?>" required/></td>
			</tr>

			<tr valign="top">	
			<th scope="row">Identifiant</th>
			<td><input type="text" name="login_dlwcloud" value="<?php echo esc_html(get_option('login_dlwcloud')); ?>" required/></td>
			</tr>

			<tr valign="top">
			<th scope="row">Mot de passe</th>
		        <td><input type="password" name="pass_dlwcloud" value="" autocomplete="new-password" placeholder="<?php echo get_option('pass_dlwcloud') ? '••••••••' : ''; ?>"<?php echo get_option('pass_dlwcloud') ? '' : ' required'; ?>/>
		        <p class="description">Laissez vide pour conserver le mot de passe actuel.</p>
		        </td>
			</tr>

			<tr valign="top">
			<th scope="row">Fréquence de sauvegarde</th>
			<td><select name="frequency_dlwcloud">
			<option value="week" <?php if(get_option('frequency_dlwcloud') == "week"){ ?> selected <?php } ?>>hebdomadaire</option>
			<option value="twicemonth" <?php if(get_option('frequency_dlwcloud') == "twicemonth"){ ?> selected <?php } ?>>bimensuel
			</option>
			<option value="month" <?php if(empty(get_option('frequency_dlwcloud')) || get_option('frequency_dlwcloud') == "month"){ 
			?> selected <?php } ?>>mensuel</option>
			</select>
			</td>
			</tr>

			<tr valign="top">
			<th scope="row">Jour de sauvegarde</th>
			<td><select name="day_dlwcloud">
			<option value="Monday" <?php if(empty(get_option('day_dlwcloud')) || get_option('day_dlwcloud') == "Monday"){ ?> selected <?php } ?>>Lundi</option>
			<option value="Tuesday" <?php if(get_option('day_dlwcloud') == "Tuesday"){ ?> selected <?php } ?>>Mardi</option>
			<option value="Wednesday" <?php if(get_option('day_dlwcloud') == "Wednesday"){ ?> selected <?php } ?>>Mercredi</option>
			<option value="Thursday" <?php if(get_option('day_dlwcloud') == "Thursday"){ ?> selected <?php } ?>>Jeudi</option>
			<option value="Friday" <?php if(get_option('day_dlwcloud') == "Friday"){ ?> selected <?php } ?>>Vendredi</option>
			<option value="Saturday" <?php if(get_option('day_dlwcloud') == "Saturday"){ ?> selected <?php } ?>>Samedi</option>
			<option value="Sunday" <?php if(get_option('day_dlwcloud') == "Sunday"){ ?> selected <?php } ?>>Dimanche</option>
			</select>
			</td>
			</tr>

			<tr valign="top">
			<th scope="row">Heure de sauvegarde</th>
			<td><input type="time" name="hour_dlwcloud" value="<?php echo esc_html(get_option('hour_dlwcloud')); ?>" required/></td>
			</tr> 

			<tr valign="top">
			<th scope="row">Dossier de sauvegarde distant ( /dossier/de/destination/ )</th>
			<td><input type="text" name="folder_dlwcloud" value="<?php if (!empty(get_option('folder_dlwcloud'))){echo 
			esc_html(get_option('folder_dlwcloud'));}else{echo "/save_wordpress/";};?>" required/></td>
			</tr>

			<tr valign="top">
			<th scope="row">Email de notification séparés par ;</th>
			<td><input type="text" name="email_dlwcloud" value="<?php if (!empty(get_option('email_dlwcloud'))){echo 
			esc_html(get_option('email_dlwcloud'));}?>" required/></td>
			</tr>    
		</table>
		
		<table>
			<tr valign="top">
			<th scope="row"></th>
			<td>
			<details>
				<summary>Voir les réglages avancés</summary>
				<table class="form-table"> 

					<th scope="row">Nombre de sauvegardes à conserver sur Nextcloud</th>
					<td>
					<select name="nb_save_dlwcloud">
						<option value="1" <?php if(get_option('nb_save_dlwcloud') == "1"){ ?> selected <?php } ?>>1</option>
						<option value="2" <?php if(get_option('nb_save_dlwcloud') == "2"){ ?> selected <?php } ?>>2</option>
						<option value="3" <?php if(empty(get_option('nb_save_dlwcloud')) || get_option('nb_save_dlwcloud') == "3"){ ?> selected <?php } ?>>3</option>
						<option value="4" <?php if(get_option('nb_save_dlwcloud') == "4"){ ?> selected <?php } ?>>4</option>
						<option value="5" <?php if(get_option('nb_save_dlwcloud') == "5"){ ?> selected <?php } ?>>5</option>
						<option value="6" <?php if(get_option('nb_save_dlwcloud') == "6"){ ?> selected <?php } ?>>6</option>
						<option value="7" <?php if(get_option('nb_save_dlwcloud') == "7"){ ?> selected <?php } ?>>7</option>
						<option value="8" <?php if(get_option('nb_save_dlwcloud') == "8"){ ?> selected <?php } ?>>8</option>
						<option value="9" <?php if(get_option('nb_save_dlwcloud') == "9"){ ?> selected <?php } ?>>9</option>
						<option value="10" <?php if(get_option('nb_save_dlwcloud') == "10"){ ?> selected <?php } ?>>10</option>
					</select>
					<p>Seules les sauvegardes physiquement présentes sur Nextcloud et avec un identifiant valide sont comptabilisées.</p>
					</td>
					</tr>

					<th scope="row">Voulez-vous activez vos mises à jours automatique seulement après une sauvegarde ?</th>
					<td><select name="auto_update_dlwcloud">
					<option value="true" <?php if(get_option('auto_update_dlwcloud') == "true"){ ?> selected <?php } ?>>Oui
					</option>
					<option value="false" <?php if(empty(get_option('auto_update_dlwcloud')) || 
					get_option('auto_update_dlwcloud') == "false"){ ?> selected <?php } ?>>Non</option>					
					</select>
					</br><p>Pour la bonne marche de votre site, les mises à jours ne devraient être effectuées qu'après une sauvegarde complète.
					Si vous activez cette option, les plugins, le core et les thèmes seront mis à jour automatiquement uniquement après la programmation enregistrée.
					En cas de soucis, vous pourrez donc restaurez la dernière sauvegarde de votre site.</p>
					</tr> 

					<th scope="row">Voulez-vous ne sauvegarder que la/les BDD ?</th>
					<td><select name="bdd_only_dlwcloud">
					<option value="true" <?php if(get_option('bdd_only_dlwcloud') == "true"){ ?> selected <?php } ?>>Oui
					</option>
					<option value="false" <?php if(empty(get_option('bdd_only_dlwcloud')) || 
					get_option('bdd_only_dlwcloud') == "false"){ ?> selected <?php } ?>>Non</option>					
					</select>
					</tr> 
				</table>

			</details>
			</td>
			</tr> 

		</table>
		<?php
		submit_button("Enregistrer la planification"); ?>
	</form>
	<form action="<?php echo admin_url('admin-post.php'); ?>" method="post">
		<input type="hidden" name="action" value="saveNow">
		<?php wp_nonce_field('stn_save_now', 'stn_save_now_nonce'); ?>
		<?php submit_button('Faire une sauvegarde maintenant');?>
	</form>		
	<p>Le bouton \"Enregistrer les modifications\" permet d'automatiser le lancement des futurs sauvegardes selon les
		préférences indiquées : </br> - hebdomadaire : Toute les semaines à l'heure et au jour choisis à partir de la semaine prochaine.
		</br> - bimensuel : La première et troisième semaine du mois à l'heure et au jour choisis </br> - mensuel : La première semaine du
		mois à l'heure et au jour choisis à partir du mois prochain</br>Le bouton \"Faire une sauvegarde maintenant\" permet de
		lancer une sauvegarde sans attendre.</br></p>

</div>
<?php settings_errors('stn'); }

/*page restauration*/
function stn_savetonextcloud_restore(){

	global $wpdb;
?>
<div class="wrap">
	<h2>"Save To Nextcloud"</h2>
	<h2 style="margin-left:50px;">Restaurer une sauvegarde</h2>

	<?php

	$restoreRow = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}stn_restoreInProgress WHERE finish = 0");

	if ( isset($_GET['restore_error']) ) {
		echo '<div class="notice notice-error"><p>Fichier local introuvable. Vérifiez le chemin absolu saisi.</p></div>';
	}

	if ( isset($_GET['restore']) ) {
		echo '<div class="notice notice-info"><p>Restauration en cours, cela peut prendre plusieurs minutes. Vous recevrez un mail à la fin.</p></div>';
	}

	if ( $restoreRow ) {

		$etapes     = array('0' => 'Téléchargement', '1' => 'Extraction', '2' => 'Restauration BDD', '3' => 'Restauration fichiers');
		$etapeLabel = isset($etapes[$restoreRow->etat]) ? $etapes[$restoreRow->etat] : 'En cours';
		echo '<div class="notice notice-warning"><p><strong>Restauration en cours</strong> — Étape : ' . esc_html($etapeLabel) . ' (' . ((int)$restoreRow->etat + 1) . '/4)<br>';
		echo 'Sauvegarde : <code>' . esc_html($restoreRow->backup_name) . '</code></p></div>';

	} else {

		// Liste des sauvegardes connues en base, vérifiées une à une sur Nextcloud via HEAD
		$saves = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}stn_saveInProgress WHERE finish = 1 AND name != '' ORDER BY id_zip DESC");

		echo '<h3>Depuis Nextcloud</h3>';

		if ( $saves && !empty(get_option('url_dlwcloud')) ) {

			$authHeader = 'Basic ' . base64_encode(get_option('login_dlwcloud') . ':' . get_option('pass_dlwcloud'));
			$validSaves = array();

			foreach ( $saves as $save ) {
				if ( empty($save->name) ) continue;

				$fileUrl = get_option('url_dlwcloud') . '/remote.php/dav/files/'
				         . get_option('login_dlwcloud') . get_option('folder_dlwcloud')
				         . $save->name . '.zip';

				$head = wp_remote_head($fileUrl, array(
					'headers' => array( 'Authorization' => 'Basic ' . base64_encode(get_option('login_dlwcloud') . ':' . get_option('pass_dlwcloud')) ),
					'timeout' => 10,
				));

				if ( !is_wp_error($head) && wp_remote_retrieve_response_code($head) === 200 ) {
					$contentLength = (int) wp_remote_retrieve_header($head, 'content-length');
					$validSaves[]  = array('save' => $save, 'size' => $contentLength);
				}
			}

			if ( $validSaves ) {
				echo '<table class="widefat striped"><thead><tr><th>Nom de la sauvegarde</th><th>Taille</th><th>Action</th></tr></thead><tbody>';
				foreach ( $validSaves as $entry ) {
					$save      = $entry['save'];
					$sizeLabel = $entry['size'] > 0 ? round($entry['size'] / 1048576, 1) . ' Mo' : '—';
					echo '<tr>';
					echo '<td><code>' . esc_html($save->name) . '</code></td>';
					echo '<td>' . esc_html($sizeLabel) . '</td>';
					echo '<td>';
					echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline">';
					echo '<input type="hidden" name="action" value="restoreFromNextcloud">';
					echo '<input type="hidden" name="backup_name" value="' . esc_attr($save->name) . '">';
					wp_nonce_field('stn_restore_nextcloud', 'stn_restore_nextcloud_nonce');
					echo '<input type="submit" value="Restaurer" class="button button-primary" onclick="return confirm(\'Restaurer ' . esc_js($save->name) . ' ?\nLe site sera momentanément indisponible.\')">';
					echo '</form>';
					echo '</td>';
					echo '</tr>';
				}
				echo '</tbody></table>';
			} else {
				echo '<p><em>Aucune sauvegarde trouvée sur Nextcloud (fichiers introuvables ou connexion impossible). Vérifiez vos paramètres dans l\'onglet Sauvegarder.</em></p>';
			}

		} else {
			echo '<p><em>Aucune sauvegarde en base, ou paramètres Nextcloud non configurés. Lancez au moins une sauvegarde complète depuis l\'onglet Sauvegarder.</em></p>';
		}

		// Restauration depuis un fichier local
		echo '<hr>';
		echo '<h3>Depuis un fichier local (FTP)</h3>';
		echo '<p>Chemin absolu vers un fichier ZIP de sauvegarde STN déjà présent sur le serveur :</p>';
		echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
		echo '<input type="hidden" name="action" value="restoreFromLocal">';
		wp_nonce_field('stn_restore_local', 'stn_restore_local_nonce');
		echo '<input type="text" name="local_path" placeholder="/chemin/absolu/vers/stn_save_xxxx.zip" style="width:450px" required />&nbsp;';
		echo '<input type="submit" value="Restaurer ce fichier" class="button" onclick="return confirm(\'Restaurer ce fichier ZIP ? Le site sera momentanément indisponible.\')">';
		echo '</form>';

		echo '<p style="color:#888;margin-top:15px"><strong>Attention :</strong> La restauration remplace la base de données (tables avec le préfixe <code>' . esc_html($wpdb->prefix) . '</code>) et le .htaccess. Les fichiers de wp-content sont restaurés par-dessus les fichiers existants (écrasement des fichiers de même nom ; les fichiers absents de la sauvegarde ne sont pas supprimés). Le fichier wp-config.php de la sauvegarde sera placé sous le nom <code>wp-config_stn_restore.php</code> pour révision manuelle.</p>';
	}
	?>

</div>
<?php }

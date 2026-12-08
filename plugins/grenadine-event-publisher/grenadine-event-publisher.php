<?php
/**
* Plugin Name: Grenadine Event Publisher
* Plugin URI: https://events.grenadine.co/
* Description: This is a plugin to show your event informations on your website.
* Version: 1.0.7
* Author: Grenadine Technologies
* Author URI: https://events.grenadine.co/
*/

//we get the translation file
$xml = simplexml_load_file(plugins_url( "traduction.xml", __FILE__ ));
require plugin_dir_path( __FILE__ ).'ShortCode.php';

//by default the language will be french
$langage = "fr";
//if the default language of the wordpress is not french, the plugin will be in english
if(substr(get_locale(),0,2) != "fr"){
	$langage = "en";
}

//adding menu in the admin
add_action( 'admin_menu', 'gep_my_plugin_menu' );

function gep_my_plugin_menu() {
	global $langage;
	global $xml;

	add_menu_page( $xml->connexion->$langage, $xml->nom->$langage, 'manage_options', 'menu1', 'gep_menu1_options' );
	add_submenu_page('menu1', $xml->sousmenu->$langage, $xml->sousmenu->$langage, 'manage_options', 'menu2', 'gep_menu2_options' );
}

//all the instructions for the plugin are here
function gep_menu1_options() {
	global $langage;
	global $xml;

	echo '<div class="wrap">';
	echo '<h1>'.$xml->bienvenue->$langage.'</h1>';

	//the prerequisites to use the plugin
	echo "<h2>".$xml->instruction->$langage."</h2>
			<ul class='liste-etapes'>";

	foreach ($xml->etapes->children() as $key) {
		echo "<li>".$key->$langage."</li>";
	}

	echo '</ul></div>';

	//all the instructions on  how to use the shortcodes
	echo "<h2>".$xml->shortcode->$langage."</h2>
			<ul>";

	foreach ($xml->shortcodelist->children() as $key) {
		echo "<li><code>[".$key->nom->$langage."]</code></li>";
		echo "<ul>";
		foreach ($key->parametres->children() as $parametres) {
			echo "<li>".$parametres->nom->$langage."</li>";
			echo "<li>".$parametres->details->$langage."</li>";
		}
		echo "<li><samp>Ex.: [".$key->exemple->$langage."]</samp></li>";
		echo "</ul>";
	}

	echo '</ul></div>';
}

//this is the second menu, it allows the user to set up his event and grenadine code
function gep_menu2_options() {
	global $langage;
	global $xml;
	global $wpdb;
	$sql = "SELECT * FROM ".$wpdb->prefix."grenadine_event_publisher";

	if($wpdb->query($sql) === false){
		echo "<br>".$xml->erreurbdd->$langage;
	} else {
		$result = $wpdb->get_results($sql);
		echo '<div class="wrap">';
		echo '<h1>'.$xml->sousmenu->$langage.'</h1>';
		echo '<h2>'.$xml->infoEvenement->$langage.'</h2>
				<table>
					<tr>
						<td><label for="grenadine-code">'.$xml->greEvenement->$langage.'</label></td>
						<td><input type="text" id="grenadine-code" value="'.$result[0]->grenadine_code.'"></td>
						<td id="error-msg-grenadine-code" class="error-msg"></td>
					</tr>
					<tr>
						<td><label for="event-code">'.$xml->codeEvenement->$langage.'</label></td>
						<td><input type="text" id="event-code" value="'.$result[0]->event_code.'"></td>
						<td id="error-msg-event-code" class="error-msg"></td>
					</tr>
					<tr>
					<td></td>
					<td><button type="button" name="Envoyer" id="envoyer" class="button button-primary button-small" value="Envoyer">'.$xml->envoyer->$langage.'</button></td>
					<td id="feedback-msg"></td>
					<tr>';
		echo '</div>';
	}

}

//this is css file used in the plugin
function gep_loadStyle() {
        wp_register_style( 'mycss', plugins_url( '/css/style.css', __FILE__  ) );
        wp_enqueue_style( 'mycss' );
}

add_action( 'admin_enqueue_scripts', 'gep_loadStyle' );


//we create a table in the database when the plugin is activated
function gep_my_plugin_activate() {
	global $wpdb;

	$table_name = $wpdb->prefix . 'grenadine_event_publisher';

	$charset_collate = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE IF NOT EXISTS $table_name (
		ID int NOT NULL AUTO_INCREMENT,
		event_code VARCHAR(200) DEFAULT NULL,
		grenadine_code VARCHAR(200) DEFAULT NULL,
		PRIMARY KEY (id)
	) $charset_collate;

	TRUNCATE TABLE ".$wpdb->dbname.".".$table_name.";

	INSERT INTO ".$wpdb->dbname.".".$table_name."
			SET event_code = 'not set yet', grenadine_code = 'not set yet';

	";

	require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
	dbDelta( $sql );

}

register_activation_hook( __FILE__, 'gep_my_plugin_activate' );

//we remove the table when the plugin is uninstall
function gep_pluginUninstall() {

    global $wpdb;
    $table = $wpdb->prefix."grenadine_event_publisher";

    //Delete any options thats stored also?
	//delete_option('wp_yourplugin_version');

	$wpdb->query("DROP TABLE IF EXISTS $table");
}

register_deactivation_hook( __FILE__, 'gep_pluginUninstall' );

add_action( 'admin_footer', 'gep_my_action_javascript' );

//this is the javascript used by the plugin
function gep_my_action_javascript() {
	global $langage;
	global $xml; 				?>
	<script type="text/javascript" >
	jQuery( document ).ready(function() {
		//when the used send his data
	    jQuery("#envoyer").click( function(){
	    	//we check is is there any errors in the form
	    	gep_clearErrors();
		    	if(gep_formValidation() == true){
		    		//we collect all the data
		    		var data = {
						'action': 'my_action',
						'event-code': jQuery("#event-code").val(),
						'grenadine-code': jQuery( "#grenadine-code" ).val()
					};

					//we send them by ajax and then refresh the page
					jQuery.post(ajaxurl, data, function(response) {
						responseFormate = JSON.parse(response);
						jQuery("#feedback-msg").html("<span class='"+responseFormate["type"]+"-msg'>"+responseFormate["msg"]["0"]+"</span>");
						if(responseFormate["type"] != "error"){
							setTimeout(function() {
					        				location.reload();
								    	}, 1000);
						}
					});
		    	}
		    } );
	});


//check if the form has the correct data
function gep_formValidation(){
	var errorMsg = "<?php echo $xml->vide->$langage; ?>";
	var emptyEvent = false;
	var emptyGrenadine = false;

	/*
	the event can be empty
	if(gep_isEmpty(jQuery( "#event-code" ).val())){
		jQuery( "#error-msg-event-code" ).html( errorMsg );
		emptyEvent = true;
	}*/

	if (gep_isEmpty(jQuery( "#grenadine-code" ).val())){
		jQuery( "#error-msg-grenadine-code" ).html( errorMsg );
		emptyGrenadine = true;
	}

	if(emptyEvent == true || emptyGrenadine == true){
		return false;
	} else {
		return true
	}

}

//check if the string is empty
function gep_isEmpty(string = ""){
	if(string.length == 0){
		return true;
	} else {
		return false;
	}
}

//clear all the errors
function gep_clearErrors(){
	jQuery( "#error-msg-event-code" ).html("");
	jQuery( "#error-msg-grenadine-code" ).html("");
}

</script>
<?php }

add_action( 'wp_ajax_my_action', 'gep_my_action_callback' );

//this is the function call by ajax, we out the user data in the databse
function gep_my_action_callback() {
	global $wpdb;
	global $xml;
	global $langage;
  $table_name = $wpdb->prefix . 'grenadine_event_publisher';

	$event_code = esc_html($_POST["event-code"]);
	$grenadine_code = esc_html($_POST["grenadine-code"]);

	//if the the event code is empty, we have too make sure that the grenadine code is valid
	$url = 'https://sites.grenadine.co/sites/'.$grenadine_code;

	if ($event_code != "") {
		$url = $url.'/'.$event_code.'/';
	}

	$HTTPresult = get_headers($url, 1)[0];

	//if the http result is 4XX or 5XX
	if(preg_match("/[4-5][0-9][0-9]/",$HTTPresult)){
		echo json_encode(array('type' => 'error', 'msg' => $xml->erreurlink->$langage));
		exit;
	}

	$sql = "UPDATE ".$wpdb->dbname.".".$wpdb->prefix."grenadine_event_publisher
			SET event_code = %s, grenadine_code = %s
			WHERE id=1;";

	$sql = $wpdb->prepare($sql, $event_code, $grenadine_code);

	//verifie le nombre de row affectés
	if($wpdb->query($sql) === false){
		echo json_encode(array('type' => 'error', 'msg' => $xml->erreur->$langage));
	} else {
		echo json_encode(array('type' => 'succes', 'msg' => $xml->enregistrer->$langage));
	}

	wp_die();
}

?>

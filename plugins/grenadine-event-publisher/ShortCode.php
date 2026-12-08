<?php

function gep_listedesparticipants($atts){
	global $wpdb;
	global $xml;
	global $langage;
	$sql = "SELECT * FROM ".$wpdb->prefix."grenadine_event_publisher";

	if($wpdb->query($sql) === false){
		return "participant".$xml->erreurbdd->$langage;
	} else {
		$result = $wpdb->get_results($sql);

		extract(shortcode_atts(array(
	      'lang' => "en",
	   	), $atts));

		//set the default language
		if($atts["lang"] != "en" && $atts["lang"] != "fr"){
			$atts["lang"] = "en";
		}

		//make sure that the link is valid
		$url = 'https://sites.grenadine.co/sites/'.$result[0]->grenadine_code;
		if ($event_code != "") {
			$url = $url.'/'.$event_code.'/';
		}

		//if the link is NOT valid
		if(!linkChecker($url)){
			return $xml->erreurlink->$langage;
		}

		return '<iframe src="'.$url.'/participants-embed" width="100%" frameborder="0" scrolling="no"></iframe>
			<script src="https://sites.grenadine.co/sites/javascripts/iframeResizer.min.js"></script>
			<script type="text/javascript">
			  iFrameResize({autoResize : true, checkOrigin : false});
			</script>';
		}
}

add_shortcode('gep-participants', 'gep_listedesparticipants');

function gep_boutonAchat($atts){
	global $wpdb;
	global $xml;
	global $langage;
	$sql = "SELECT * FROM ".$wpdb->prefix."grenadine_event_publisher";

	if($wpdb->query($sql) === false){
		return "<br>".$xml->erreurbdd->$langage;
	} else {
		$result = $wpdb->get_results($sql);
		extract(shortcode_atts(array(
	      'lang' => "en",
	   	), $atts));

		//set the default language
		if($atts["lang"] != "en" && $atts["lang"] != "fr"){
			$atts["lang"] = "en";
		}

		//make sure that the link is valid
		$url = 'https://sites.grenadine.co/sites/'.$result[0]->grenadine_code;
		if ($event_code != "") {
			$url = $url.'/'.$event_code.'/';
		}

		//if the link is NOT valid
		if(!linkChecker($url)){
			return $xml->erreurlink->$langage;
		}

		return '<iframe src="'.$url.'/register/embed" width="100%" frameborder="0" scrolling="no"></iframe>
		<script src="https://sites.grenadine.co/sites/javascripts/iframeResizer.min.js"></script>
			<script type="text/javascript">
			  iFrameResize({autoResize : true, checkOrigin : false});
			</script>';
	}

}

add_shortcode('gep-shoppingcart', 'gep_boutonAchat');

function gep_boutonparticipation($atts){
	global $wpdb;
	global $xml;
	global $langage;
	$sql = "SELECT * FROM ".$wpdb->prefix."grenadine_event_publisher";


	if($wpdb->query($sql) === false){
		return "<br>".$xml->erreurbdd->$langage;
	} else {
		$result = $wpdb->get_results($sql);
		extract(shortcode_atts(array(
	      'lang' => "en",
	   	), $atts));

		//set the default language
		if($atts["lang"] != "en" && $atts["lang"] != "fr"){
			$atts["lang"] = "en";
		}

		//make sure that the link is valid
		$url = 'https://sites.grenadine.co/sites/'.$result[0]->grenadine_code;
		if ($event_code != "") {
			$url = $url.'/'.$event_code.'/';
		}

		//if the link is NOT valid
		if(!linkChecker($url)){
			return $xml->erreurlink->$langage;
		}

		return '<div><a href="'.$url.'/register" target="_blank"><img src="http://sites.grenadine.co/sites/assets/register-now-'.$atts["lang"].'.png" style="width: 250px; height: auto;" alt="Register Now"></a></div>';
	}

}

add_shortcode('gep-register', 'gep_boutonparticipation');

function gep_calendrierEvenement($atts){
	global $wpdb;
	global $xml;
	global $langage;
	$sql = "SELECT * FROM ".$wpdb->prefix."grenadine_event_publisher";


	if($wpdb->query($sql) === false){
		return "<br>".$xml->erreurbdd->$langage;
	} else {
		$result = $wpdb->get_results($sql);
		extract(shortcode_atts(array(
	      'lang' => "en",
	      'view-type' => "",
	   	), $atts));

		//set the default language
		if($atts["lang"] != "en" && $atts["lang"] != "fr"){
			$atts["lang"] = "en";
		}

		//make sure that the link is valid
		$url = 'https://sites.grenadine.co/sites/'.$result[0]->grenadine_code;
		if ($event_code != "") {
			$url = $url.'/'.$event_code.'/';
		}

		//if the link is NOT valid
		if(!linkChecker($url)){
			return $xml->erreurlink->$langage;
		}

		$type = $atts["view-type"];

		$scheduleOptions = array("card","list","grid");
		for ($i=0; $i <= count($scheduleOptions) -1; $i++) {
			if($type == $scheduleOptions[$i]){
				$atts["view-type"] = $scheduleOptions[$i];
				break;
			} else {
				$atts["view-type"] = "card";//"le-i ".$i." le-array ".($scheduleOptions[$i])." la-valeur ".$atts["view-type"];
			}
		}

		return '<iframe src="'.$url.'/schedule-embed/'.$atts["view-type"].'" width="100%" frameborder="0" scrolling="no"></iframe>
			<script src="https://sites.grenadine.co/sites/javascripts/iframeResizer.min.js"></script>
			<script type="text/javascript">
			  iFrameResize({autoResize : true, checkOrigin : false});
			</script>';
		}

}

add_shortcode('gep-schedule', 'gep_calendrierEvenement');

function linkChecker($pLink){
	$HTTPresult = get_headers($pLink, 1)[0];
	//if the http result is 4XX or 5XX
	if(preg_match("/[4-5][0-9][0-9]/",$HTTPresult)){
		return false;
	} else {
		return true;
	}
}

 ?>

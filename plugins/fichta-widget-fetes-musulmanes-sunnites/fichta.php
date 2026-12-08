<?php
/*
Plugin Name: Fichta	
Plugin URI: http://www.philhadj.com
Description: Ce widget affiche les dates des fêtes musulmanes  et des jours fériés Sunnites Malékites.
Author: Philhadj
Version: 3.1
License: GPLv2 or later
Author URI: http://www.philhadj.com
*/

 class fichta 
	extends WP_Widget
		{
		function fichta()
		{
			$widget_ops = array('classname' => 'fichta', 'description' => 'Fêtes et Jours fériés Musulman.' );
			$this->WP_Widget('fichta', 'Fêtes Musulmanes', $widget_ops);
		}
 
		function form($instance)
		{
			$instance = wp_parse_args( (array) $instance, array( 'Titre' => '' ) );
			$Titre = $instance['Titre'];
?>

	<p id="para">
		<label for="<?php echo $this->get_field_id('Titre'); ?>">
		Titre : <input class="widefat" id="<?php echo $this->get_field_id('Titre'); ?>" name="<?php echo $this->get_field_name('Titre'); ?>" type="text" value="<?php echo esc_attr($Titre); ?>" /></label>
	</p>

<?php
		

	}


		
		function update($new_instance, $old_instance)
		{
			$instance = $old_instance;
			$instance['Titre'] = $new_instance['Titre'];
			return $instance;
		}
 
		function widget($args, $instance)
		{
			extract($args, EXTR_SKIP);
			echo $before_widget;
			$Titre = empty($instance['Titre']) ? ' ' : apply_filters('widget_title', $instance['Titre']);
			
 
			if (!empty($Titre))
			echo $before_title . $Titre . $after_title;;

		
 
		// jours fériés / days off
		echo '<img src="' .  plugins_url('/images/header-background.png', __FILE__) . '" > ';

		$date = date("d,m");
		if($date == "24,01")     { echo '<img src="' . plugins_url( 'images/fete.png "width=120"'  , __FILE__ ) . '"("<div><table><tr><td><td><strong>Mawlid an-Nabi - Sana Saïda !</strong></td></tr></table></div>';}
		else if($date == "04,11"){ echo '<img src="' . plugins_url( 'images/fete.png "width=120"'  , __FILE__ ) . '"("<div><table><tr><td><td><strong>Raas Assana - Nouvel an</strong></td></tr></table></div>';}
		else if($date == "13,11"){ echo '<img src="' . plugins_url( 'images/fete.png "width=120"'  , __FILE__ ) . '"("<div><table><tr><td><td><strong>Achoura - 10 Muharem</strong></td></tr></table></div>';}
		else if($date == "04,06"){ echo '<img src="' . plugins_url( 'images/fete.png "width=120"'  , __FILE__ ) . '"("<div><table><tr><td><td><strong>Al-Isra\' -	26 Rajeb</strong></td></tr></table></div>';}
		else if($date == "09,07"){ echo '<img src="' . plugins_url( 'images/fete.png "width=160"'  , __FILE__ ) . '"("<div><table><tr><td><td><strong>Ramadhan - 1 Ramadan</strong></td></tr></table></div>';}
		else if($date == "02,08"){ echo '<img src="' . plugins_url( 'images/moon.png "width=120"'  , __FILE__ ) . '"("<div><table><tr><td><td><strong>Laylat al-Qadr - 26 Ramadan</strong></td></tr></table></div>';}
		else if($date == "07,08"){ echo '<img src="' . plugins_url( 'images/fete.png "width=120"'  , __FILE__ ) . '"("<div><table><tr><td><td><strong>Aid el Fitr - 1er Chawel<br>Aïdkoum Mabrouk !</strong></td></tr></table></div>")>';}
		else if($date == "14,10"){ echo '<img src="' . plugins_url( 'images/fete.png "width=120"'  , __FILE__ ) . '"("<div><table><tr><td><td><strong>Aid el Kebir - 10 Dhu al Hijja<br></strong></td></tr></table></div>';}
		else if($date == "06,06"){ echo '<img src="' . plugins_url( 'images/moon.png "width=120"'  , __FILE__ ) . '"("<div><table><tr><td><td><strong>Lailat al Miraj</strong></td></tr></table></div>';}
		else if($date == "24,06"){ echo '<img src="' . plugins_url( 'images/moon.png "width=120"'  , __FILE__ ) . '"("<div><table><tr><td><td><strong>Lailat al Barat</strong></td></tr></table></div>';}
		 	 						
 			
	//En cas de vacances rien n'est affiché.
	
	else 
	{ 

	echo '<style type="text/css">

<h1><style type="text/css">
<style>
u {
	text-align: center;
}
#Phadj ul li {
	color: #FFF;
	text-align: center;
	font-weight: bold;
	font-size:11px	
}
u {
	color: #FFFFFF;
}
#Phadj {
	text-align: center;
	height: 798px;
}
</style>
<div style="height: 30px;  font-size: 10px; font-family: Arial, Helvetica, sans-serif; text-decoration: none; z-index: 76; color: #d21034; display: inline; border-style: dashed; font-weight: bold;" onmouseover="document.getElementById(\'Phadj\').style.visibility=\'visible\';"> <u> Fêtes et Jours fériés <br>
</div>
<div style="background: #80ca46; position: absolute; top: 26px; z-index: 76; display: inline-block; margin: 0; padding: 0; visibility: hidden; text-align: left; cursor: pointer; border-radius: 5px 5px 5px 15px; box-shadow: inset 0px 0px 2px #5C982C; background-color: #006233; text-shadow: 1px 1px 1px #060; left: -36px; border: double 3px; width: 287px; margin-top: 5px; margin-left: 20px; height: 804px;" onmouseout="this.style.visibility=\'hidden\';" id="Phadj" >
<div class="header" align="center">
</div>
   <ul type="square">
    <br/>
   	<li>AL MAWLID AL NABI<br>
	  12 Rabi\' I-Awwal 1436<br>
	  14 janvier 2014</li>
	<br/>
	<li> LAYLAT AL MIRAJ<br>
	  (Voyage nocturne)<br>
	  26 Rajeb 1436	  <br>
	  27 Mai 2014</li>
	<br/>
	<li> LAYLA UL BARA\'AH<br/>
	  Nuit de la Purification
	  <br/>
	  14 juin 2014</li><br/>
	<li> RAMADHAN<br>
	  1 Ramadan 1436<br>
	  29 juin 2014 </li><br/>
	<li>LAYLAT AL-QADER<br>
	  26 Ramadan 1436<br>
	  25 juillet 2014 </li>
    <br/>
    <li> AID EL FITR<br>
      (Aid de la rupture)<br>
      1er Chawel 1436<br>
      29 juillet 2014</li><br/>
	<li>AID EL KEBIR<br>
	  (Aïd du sacrifice)<br>
	  10 Dhu al Hijja 1436<br>
	  05 octobre 2014<br/>
	  </li>
	<br/>
	<li>RAAS ASSANA<br>
	  Nouvel an 1436<br>
	  25 octobre 2014
	  </li>
	<br/>
	<li>ACHOURA<br>
	  10 Muharem 1436<br>
	  03 novembre 2014</li></ul></div>
</h1>';

	}
 
    echo $after_widget;
	   	}
 
	}
add_action( 'widgets_init', create_function('', 'return register_widget("fichta");') );
 
?>
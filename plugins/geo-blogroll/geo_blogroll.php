<?php
/*
Plugin Name: Geo Blogroll
Plugin URI: http://anilmakhijani.com/wordpress-dev/geo-blogroll
Description: Create a map of your blogroll
Author: Anil Makhijani
Version: 0.13
Author URI: http://anilmakhijani.com/about

This program is free software; you can redistribute it and/or
modify it under the terms of the GNU General Public License
as published by the Free Software Foundation; either version 2
of the License, or (at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with this program; if not, write to the Free Software
Foundation, Inc., 51 Franklin St - 5th Floor, Boston, MA  02110-1301, USA.
*/


/************************
The following functions
are used by the plugin
and aren't meant to be
called by the theme.
************************/

register_activation_hook(__FILE__,'geo_blogroll_update_db');
function geo_blogroll_update_db(){
	global $wpdb;

    $query = mysql_query("SHOW COLUMNS FROM $wpdb->links LIKE 'link_state'") or die(mysql_error());

    if (mysql_num_rows($query) > 0) {
      return; #already upgraded
    }

 	$wpdb->query("ALTER TABLE $wpdb->links ADD COLUMN link_city varchar(255);");
	$wpdb->query("ALTER TABLE $wpdb->links ADD COLUMN link_state varchar(255);");
	$wpdb->query("ALTER TABLE $wpdb->links ADD COLUMN link_country varchar(255);");
	$wpdb->query("ALTER TABLE $wpdb->links ADD COLUMN link_latitude decimal(11,8);");
	$wpdb->query("ALTER TABLE $wpdb->links ADD COLUMN link_longitude decimal(11,8);");

}

// This adds input fields (for city, state, and country) to the links admin page.

add_action('admin_menu', 'add_geo_meta_to_links');
function add_geo_meta_to_links() {
	add_meta_box ('geo_link', 'Link Geography', 'geo_blogroll_form', 'link');
}

function geo_blogroll_form () {
	global $link;
	?>
	
		<table class="form-table" style="width: 100%;" cellspacing="2" cellpadding="5">
			<tr class="form-field">
				<th value="top" scope="row"><label for="blog_city"><?php _e('City'); ?></label></th>
				<td><input tabindex="11" name="blog_city" type="text" id="blog_city" value="<?php echo $link->link_city; ?>" style="width: 95%" /></td>
			</tr>
			<tr class="form-field">
				<th value="top" scope="row"><label for="blog_state"><?php _e('State'); ?></label></th>
				<td><input tabindex="12" name="blog_state" type="text" id="blog_state" value="<?php echo $link->link_state; ?>" style="width: 95%" /></td>
			</tr>
			<tr class="form-field">
				<th value="top" scope="row"><label for="blog_country"><?php _e('Country'); ?></label></th>
				<td><input tabindex="13" name="blog_country" type="text" id="blog_country" value="<?php echo $link->link_country; ?>" style="width: 95%" /></td>
			</tr>
		</table>

	<?php
}


add_action('edit_link', 'geo_blogroll_save_meta');
add_action('add_link', 'geo_blogroll_save_meta');

// This function saves the city, state, and country information that the
// admin enters on the links page.  It also usses google's geocoder
// to get the latitude and longitude that corresponds to this address

function geo_blogroll_save_meta ($link_id){
	global $wpdb;
	$longitude = "";
	$latitude = "";
	$precision = "";
    	$options = get_option('geo_blogroll');
	$key = $options['google_api_key'];
	$address = $_POST['blog_city'].", ".$_POST['blog_state'].", ".$_POST['blog_country'];
	$address = urlencode($address);
	$url = "http://maps.google.com/maps/geo?q=".$address."&output=csv&key=".$key;
	$ch = curl_init();
	curl_setopt($ch, CURLOPT_URL, $url);
	curl_setopt($ch, CURLOPT_HEADER,0);
	curl_setopt($ch, CURLOPT_USERAGENT, $_SERVER["HTTP_USER_AGENT"]);
	//curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
 
	$data = curl_exec($ch);
	curl_close($ch);
	//Check our Response code to ensure success
	if (substr($data,0,3) == "200") {
		$data = explode(",",$data);
		$precision = $data[1];
		$latitude = $data[2];
		$longitude = $data[3];
 
		$sql_statement =  "UPDATE $wpdb->links SET link_city='".$_POST['blog_city']."', link_state='".
				   $_POST['blog_state']."', link_country='".$_POST['blog_country'].
				   "', link_latitude=$latitude, link_longitude=$longitude WHERE link_id =".$link_id.";";
	}
	else {

		$sql_statement =  "UPDATE $wpdb->links SET link_city='".$_POST['blog_city']."', link_state='".
				   $_POST['blog_state']."', link_country='".$_POST['blog_country'].
				   "' WHERE link_id =".$link_id.";";

	}
	$wpdb->query($sql_statement);
}
add_action('edit_link', 'geo_blogroll_write_kml');
add_action('add_link', 'geo_blogroll_write_kml');

// This function queries the database to construct a KML file which contains geographical
// information about the blogroll

function geo_blogroll_write_kml() {
	global $wpdb;
	$myFile = ABSPATH."blogroll.kml";
    if (is_writable($myFile)) {
	  $fh = fopen($myFile, 'w') or die("can't open file");
      $options = get_option('geo_blogroll');
      $noise = $options['noise'];
	  $content = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<kml xmlns=\"http://earth.google.com/kml/2.2\">\n<Document>\n";
	  fwrite($fh, $content);
	  $links = $wpdb->get_results("SELECT * FROM $wpdb->links where link_state !='' and link_city != '';");
	  foreach ($links as $link) {
		  if ($link->link_longitude && $link->link_latitude) {
			  $lon = $link->link_longitude + rand(-100,100)*$noise;
			  $lat = $link->link_latitude + rand(-100,100)*$noise;
			  fwrite($fh, "\t<Placemark>\n");
			  fwrite($fh, "\t\t<name>\n\t\t\t<![CDATA[<a href=\"$link->link_url\">$link->link_name</a>]]>\n\t\t</name>\n");
			  fwrite($fh, "\t\t<Point>\n\t\t\t<coordinates>$lon, $lat</coordinates>\n\t\t</Point>\n");
			  fwrite($fh, "\t</Placemark>\n");
		  }
	  }
	  fwrite($fh, "</Document>\n</kml>");
	  fclose($fh);
   }
}

// The following function add
// options pages to configure
// the plugin.

add_action('wp_head', 'geo_blogroll_css');

function geo_blogroll_css() {
?>
<style type="text/css">
  #map a.gbr-blog {
    display: block;
    margin-top: 5px;
    margin-bottom: 8px;
    text-decoration: none;
    font-size: 1.4em;
    font-family: 'Trebuchet MS', Arial, sans-serif;
    text-align: center;
    color: #B38900;
  }

 #map .gbr-bloglocation {
   font-size: 10px;
   text-transform: uppercase;
   text-align: center;
   display: block;
 }
</style>
<?php
}

add_action('admin_menu', 'geo_blogroll_admin_menu');

function geo_blogroll_admin_menu() {
  add_options_page('Geo Blogroll', 'Geo Blogroll', 8, __FILE__, 'geo_blogroll_options');
}

function geo_blogroll_options() {

   /*check form submission and update options*/
   if ('process' == $_POST['stage']) {
     if (current_user_can('edit_plugins')) {
       $options = Array();
       $options['google_api_key'] = $_POST['gbr_google_api_key'];
       $options['map_height'] = $_POST['gbr_map_height'];
       $options['map_width'] = $_POST['gbr_map_width'];
       $options['map_zoom'] = $_POST['gbr_map_zoom'];
       $options['map_center'] = $_POST['gbr_map_center'];
       $options['noise'] = $_POST['gbr_noise'];
       $key = $options['google_api_key'];
       $address = urlencode($options['map_center']);
       $url = "http://maps.google.com/maps/geo?q=".$address."&output=csv&key=".$key;
	   $ch = curl_init();
	   curl_setopt($ch, CURLOPT_URL, $url);
	   curl_setopt($ch, CURLOPT_HEADER,0);
	   curl_setopt($ch, CURLOPT_USERAGENT, $_SERVER["HTTP_USER_AGENT"]);
	   //curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
	   curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
 
	   $data = curl_exec($ch);
	   curl_close($ch);
       //Check our Response code to ensure success
	   if (substr($data,0,3) == "200") {
		  $data = explode(",",$data);
		  $precision = $data[1];
          $options['map_center_lat'] = $data[2]; 
          $options['map_center_lng'] = $data[3];
      } 
      update_option('geo_blogroll', $options);
     }
   }

  echo '<div class="wrap">';
  $options = get_option('geo_blogroll');
  $gbr_google_api_key = $options['google_api_key'];
  $gbr_map_height = $options['map_height'];
  $gbr_map_width = $options['map_width'];
  $gbr_map_zoom = $options['map_zoom'];
  $gbr_map_center = $options['map_center'];
  $gbr_map_center_lat = $options['map_center_lat'];
  $gbr_map_center_lng = $options['map_canter_lng'];
  $gbr_noise = $options['noise'];
  $location = get_option('siteurl') . '/wp-admin/options-general.php?page=geo-blogroll/geo_blogroll.php'; // Form Action URI
  ?>
  <h2>Geo Blogroll Options</h2>
  <form name="form1" method="post" action="<?php echo $location ?>">
    <input type="hidden" name="stage" value="process" />
    <table width="100%" cellspacing="2" cellpadding="5" class="editform">
      <tr valign="top">
        <th scope="row"><?php _e('Google API Key:') ?></th>
        <td><input name="gbr_google_api_key" type="text" id="gbr_google_api_key" value="<?php echo $gbr_google_api_key; ?>" size="40" />
      </tr>
       <tr valign="top">
        <th scope="row"><?php _e('Map Width:') ?></th>
        <td><input name="gbr_map_width" type="text" id="gbr_map_width" value="<?php echo $gbr_map_width; ?>" size="40" />
      </tr>
      <tr valign="top">
        <th scope="row"><?php _e('Map Height:') ?></th>
        <td><input name="gbr_map_height" type="text" id="gbr_map_height" value="<?php echo $gbr_map_height; ?>" size="40" />
      </tr>
      <tr valign="top">
        <th scope="row"><?php _e('Map Center Point:') ?></th>
        <td><input name="gbr_map_center" type="text" id="gbr_map_center" value="<?php echo $gbr_map_center; ?>" size="40" />
      </tr>
      <tr valign="top">
        <th scope="row"><?php _e('Map Zoom Level:') ?></th>
        <td><input name="gbr_map_zoom" type="text" id="gbr_map_zoom" value="<?php echo $gbr_map_zoom; ?>" size="40" />
      </tr>
      <tr valign="top">
        <th scope="row"><?php _e('Random Noise on Points:') ?></th>
        <td><input name="gbr_noise" type="text" id="gbr_noise" value="<?php echo $gbr_noise; ?>" size="40" />
      </tr>


     </table>
   </table>
   <input type="hidden" name="stage" value="process" />
   <p class="submit">
        <input type="submit" value="Update Options" name="Submit" />
   </p>
  </form>
  <?php
  echo '</div>';
}


/************************
The following functions
are created to be called 
by a theme.
************************/

//Display a google map with the geocoded blogs overlayed.  This function uses
//the database to get each of the blog's geographical information.
add_action('widgets_init', 'geo_blogroll_setup_widget');

function geo_blogroll_setup_widget () {
  register_sidebar_widget(array("Geo Blogroll", 'widgets'), 'geo_blogroll_widget');
}

function geo_blogroll_widget($args) {
   extract($args, EXTR_SKIP);
   echo $before_title."Blogroll".$after_title;
   geo_blogroll_show_map();
}

function geo_blogroll_show_map() {

    $options = get_option('geo_blogroll');
	$key = $options['google_api_key'];
	$lat = $options['map_center_lat'];
	$lng = $options['map_center_lng'];
	$zoom_level = $options['map_zoom'];
	$height = $options['map_height'];
	$width = $options['map_width'];
    $noise = $options['noise'];
	?>
    <script type="text/javascript"  src="http://www.google.com/jsapi?key=<?php echo $key; ?>"></script>
    <script src="http://maps.google.com/maps?file=api&amp;v=2&amp;key=<?php echo $key; ?>" type="text/javascript"></script>
    <script type="text/javascript">
      google.load("maps", "2.x");

    function createMarker(point,html) {
      var marker = new GMarker(point);
      GEvent.addListener(marker, "click", function() {
        marker.openInfoWindowHtml(html);
      });
      return marker;
    }


    // Call this function when the page has been loaded
    function initialize() {
        var map = new google.maps.Map2(document.getElementById("map"));
        map.setCenter(new google.maps.LatLng(<?php echo $lat; ?>, <?php echo $lng; ?>), <?php echo $zoom_level; ?>);
	    map.addControl(new GSmallZoomControl());
	<?php
	global $wpdb; 
	$links = $wpdb->get_results("SELECT * FROM $wpdb->links where link_state !='' and link_city != '';");
	foreach ($links as $link) {
		if ($link->link_longitude && $link->link_latitude) {
		?>
            var random_number_lng = <?php echo $noise; ?> * 10 * Math.random();
            var random_number_lat = <?php echo $noise; ?> * 10 * Math.random();
			var point = new GLatLng(<?php echo ($link->link_latitude); ?> + random_number_lat , <?php echo $link->link_longitude; ?> + random_number_lng );
			var marker = createMarker(point, "<?php echo "<a class='gbr-blog' href='$link->link_url'>$link->link_name</a><span class='gbr-bloglocation'>$link->link_city, $link->link_state</span>" ?>");
			map.addOverlay(marker);
		<?php
		}
	}
	?>       
      }
      google.setOnLoadCallback(initialize);
    </script>
    <div id="map" style="width: <?php echo $width; ?>; height: <?php echo $height; ?>"></div>
<?php
}

//Display a google map with the geocoded blogs overlayed.  This function uses
//the KML file to get each of the blog's geographical information.

function geo_blogroll_show_map_kml() {

    $options = get_option('geo_blogroll');
	$key = $options['google_api_key'];
	$lat = 37.4419;
	$lng = -95.1419;
	$zoom_level = $options['map_zoom'];
	$height = $options['map_height'];
	$width = $options['map_width'];
	?>
    <script type="text/javascript"  src="http://www.google.com/jsapi?key=<?php echo $key; ?>"></script>
    <script src="http://maps.google.com/maps?file=api&amp;v=2&amp;key=<?php echo $key; ?>" type="text/javascript"></script>

    <script type="text/javascript">
      google.load("maps", "2.x");

      // Call this function when the page has been loaded
      function initialize() {
        var map = new google.maps.Map2(document.getElementById("map"));
        
        map.setCenter(new google.maps.LatLng(<?php echo $lat; ?>, <?php echo $lng; ?>), <?php echo $zoom_level; ?>);
        map.enableScrollWheelZoom();
        //map.addControl(new GLargeMapControl());        
	    map.addControl(new GSmallZoomControl());
        var geoxml = new GGeoXml('<?php bloginfo('siteurl'); ?>/blogroll.kml')
        map.addOverlay(geoxml);

      }
      google.setOnLoadCallback(initialize);
    </script>
    <div id="map" style="width: <?php echo $width; ?>; height: <?php echo $height; ?>"></div>
<?php
}
?>

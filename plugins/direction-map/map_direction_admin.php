<?php 
	if($_POST['map_hidden'] == 'Y') { 
		$dm_address = $_POST['dm_address'];
		update_option('dm_address', $dm_address);
		$dm_zoom = $_POST['dm_zoom'];
		update_option('dm_zoom', $dm_zoom);
		$dm_title = $_POST['dm_title'];
		update_option('dm_title', $dm_title);
		$dm_views = $_POST['dm_views'];
		update_option('dm_views', $dm_views);
		$dm_width = $_POST['dm_width'];
		update_option('dm_width', $dm_width);
		$dm_height = $_POST['dm_height'];
		update_option('dm_height', $dm_height);
?>

<div class="updated">
  <p><strong>
    <?php _e('Options saved.' ); ?>
    </strong></p>
</div>
<?php
	} else {
		//Normal page display
		$dbhost = get_option('dm_address');
		
	}
	
	
?>
<div class="wrap">
  <?php    echo "<center><u><h2>" . __( 'How to Display On Site:') . "</h2></u></center>";
	echo "<p class='info'>This is Google Map Direction plugin used to display direction path in map or way for how you can go from source place to destination place.This will plugin will display dynamic path and user can view any direction by entering just both source place and destination place value.<br/>To display this functionality in your page just write <b>[map-data]</b> shortcode.</p>";
?>
  <?php    echo "<h2>" . __( 'Database Prefix change Display Options', 'map_dom' ) . "</h2>"; ?>
  <form name="map_form" method="post" action="<?php echo str_replace( '%7E', '~', $_SERVER['REQUEST_URI']); ?>" class="map_form">
    <input type="hidden" name="map_hidden" value="Y">
    <?php    echo "<h4>" . __( 'Map Settings', 'map_dom' ) . "</h4>"; ?>
    <p>
      <span class="ttl01"> <?php _e("Center Address : " ); ?></span>
      <input type="text" name="dm_address" value="<?php echo $dm_address; ?>" size="20">
      <?php _e(" ex: Country Name,Zip code" ); ?>
    </p>
    <p>
      <span class="ttl01"><?php _e("Zoom Level : " ); ?></span>
      <select id='wpgmza_start_zoom' name='dm_zoom' >
        <option value="1" <?php if($dm_zoom=='1') echo 'selected="selected"'; ?>>1</option>
        <option value="2" <?php if($dm_zoom=='2') echo 'selected="selected"'; ?>>2</option>
        <option value="3" <?php if($dm_zoom=='3') echo 'selected="selected"'; ?>>3</option>
        <option value="4" <?php if($dm_zoom=='4') echo 'selected="selected"'; ?>>4</option>
        <option value="5" <?php if($dm_zoom=='5') echo 'selected="selected"'; ?>>5</option>
        <option value="6" <?php if($dm_zoom=='6') echo 'selected="selected"'; ?>>6</option>
        <option value="7" <?php if($dm_zoom=='7') echo 'selected="selected"'; ?>>7</option>
        <option value="8" <?php if($dm_zoom=='8') echo 'selected="selected"'; ?>>8</option>
        <option value="9" <?php if($dm_zoom=='9') echo 'selected="selected"'; ?>>9</option>
        <option value="10" <?php if($dm_zoom=='10') echo 'selected="selected"'; ?>>10</option>
        <option value="11" <?php if($dm_zoom=='11') echo 'selected="selected"'; ?>>11</option>
        <option value="12" <?php if($dm_zoom=='12') echo 'selected="selected"'; ?>>12</option>
        <option value="13" <?php if($dm_zoom=='13') echo 'selected="selected"'; ?>>13</option>
        <option value="14" <?php if($dm_zoom=='14') echo 'selected="selected"'; ?>>14</option>
        <option value="15" <?php if($dm_zoom=='15') echo 'selected="selected"'; ?>>15</option>
        <option value="16" <?php if($dm_zoom=='16') echo 'selected="selected"'; ?>>16</option>
        <option value="17" <?php if($dm_zoom=='17') echo 'selected="selected"'; ?>>17</option>
        <option value="18" <?php if($dm_zoom=='18') echo 'selected="selected"'; ?>>18</option>
        <option value="19" <?php if($dm_zoom=='19') echo 'selected="selected"'; ?>>19</option>
        <option value="20" <?php if($dm_zoom=='20') echo 'selected="selected"'; ?>>20</option>
        <option value="21" <?php if($dm_zoom=='21') echo 'selected="selected"'; ?>>21</option>
      </select>
    <p>
      <span class="ttl01"> <?php _e("Title : " ); ?></span>
      <input type="text" name="dm_title" value="<?php echo $dm_title; ?>" size="20">
    </p>
    <p>
      <span class="ttl01"> <?php _e("Default Views : " ); ?></span>
      <select type="text" name="dm_views" >
        <option value="ROADMAP" <?php if($dm_views=='ROADMAP'){ ?> selected="selected" <?php } ?>>ROADMAP</option>
        <option value="HYBRID" <?php if($dm_views=='HYBRID'){ ?> selected="selected" <?php } ?>>HYBRID</option>
      </select>
    <p>
       <span class="ttl01"><?php _e("Width : " ); ?></span>
      <input type="text" name="dm_width" value="<?php echo $dm_width; ?>" size="20">
    </p>
    <p>
       <span class="ttl01"><?php _e("Height : " ); ?></span>
      <input type="text" name="dm_height" value="<?php echo $dm_height; ?>" size="20">
    </p>
    <p class="submit">
      <input type="submit" name="Submit" value="<?php _e('Update Options', 'map_dom' ) ?>" />
    </p>
  </form>
</div>

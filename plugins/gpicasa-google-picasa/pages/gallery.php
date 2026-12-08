<?php
$post_id = isset($_REQUEST['post_id'])?$_REQUEST['post_id']:0;
$db_options = get_option('gp_option');
print "<script type='text/javascript'>";
print "var post_id = ".$post_id.";";
print "var thumbnail_size = '".$db_options['thumbnail_size']."';";
print "var full_size = '".$db_options['full_size']."';";
print "var lightbox = '".$db_options['lightbox']."';";
print "var before_image = '".$db_options['before_image']."';";
print "var after_image = '".$db_options['after_image']."';";
print "var add_caption = '".$db_options['add_caption']."';";
print "var css_class = '".$db_options['css_class']."';";
print "var style = '".$db_options['style']."';";
print "var add_gallery_title = ".$db_options['add_gallery_title'].";";
print "var before_gallery_title = '".$db_options['before_gallery_title']."';";
print "var after_gallery_title = '".$db_options['after_gallery_title']."';";
print "var before_gallery = '".$db_options['before_gallery']."';";
print "var after_gallery = '".$db_options['after_gallery']."';";
print "</script>";
print "<link media='all' type='text/css' href='".GP_PLUGIN_URL."/assets/css/dialog.css' rel='stylesheet'>";
echo "<script type='text/javascript' src='".GP_PLUGIN_URL."/assets/js/gpicasa.js"."'></script>\n";
?>
<div id='navigation' style="display: none;"></div>
<div id='images'></div>
<div id='picasa_accounts'>
<?php
	for ($i=1; $i<=5; $i++){
		if (isset($db_options['user_id_'.$i]) AND !empty($db_options['user_id_'.$i])){
		print "<div class='user_row'>";
		print "<a class='user_link' href='javascript:void(0);' title='".$db_options['user_id_'.$i]."'>".$db_options['user_id_'.$i]."</a>";
		print "</div>";
		}
	}
?>
</div>
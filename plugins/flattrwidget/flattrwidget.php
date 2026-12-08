<?php
/**
 * @package FlattrWidget
 * @author Michael Henke
 * @version 0.9.12
 */
/*
Plugin Name: FlattrWidget
Plugin URI: http://wordpress.org/extend/plugins/flattrwidget/
Description: This plugin is providing a sidebar widget which includes a Flattr button.
Version: 0.9.12
Author: Michael Henke
Author URI: http://www.allesblog.de
*/

function flattrwidget_control() {

    $options = get_option("flattrwidget");

    if (!is_array( $options )) {
        $options = array(
            'title' => 'Flattr',
            'text' => '',
            'above' => true,
            'compact' => false,
            'html' => false
        );
    }

    if ($_POST['flattrwidget-submit']) {
        $options['title'] = htmlspecialchars($_POST['flattrwidget-title']);
        if($options['html']) { 
            $options['text'] = $_POST['flattrwidget-text'];
        } else {
            $options['text'] = htmlspecialchars($_POST['flattrwidget-text']);
        };
        $options['above'] = $_POST['flattrwidget-above'];
        $options['compact'] = $_POST['flattrwidget-compact'];
        $options['html'] = $_POST['flattrwidget-html'];

        update_option("flattrwidget", $options);
    }
?>
<p>
<label for="flattrwidget-title">Title: </label><br />
<input class="widefat" type="text" id="flattrwidget-title" name="flattrwidget-title" value="<?php echo $options['title'];?>" />
<label for="flattrwidget-text">Text: </label><br />
<textarea class="widefat" type="text" id="flattrwidget-text" name="flattrwidget-text"><?php echo stripslashes($options['text']);?></textarea>
<input type="checkbox" id="flattrwidget-above" name="flattrwidget-above"<?php if ($options['above']) { echo " checked"; } ?> />
<label for="flattrwidget-above">Check to display the text above the Flattr button. (leave unchecked to display below)</label><br />
<input type="checkbox" id="flattrwidget-html" name="flattrwidget-html"<?php if ($options['html']) { echo " checked"; } ?> />
<label for="flattrwidget-html">Check to allow HTML in text.</label><br />
<input type="checkbox" id="flattrwidget-compact" name="flattrwidget-compact"<?php if ($options['compact']) { echo " checked"; } ?> />
<label for="flattrwidget-compact">Check to use compact style Flattr button.</label><br />

<input type="hidden" id="flattrwidget-submit" name="flattrwidget-submit" value="1" />
<?php

    if (!get_option('flattr_uid')) {

        $url = get_bloginfo('wpurl') .'/wp-admin/plugin-install.php?tab=plugin-information&plugin=flattr&TB_iframe=true&width=640&height=840';

        echo "<p>You need the <a href=\"$url\">official Flattr plugin</a> installed, activated and configured for the widget to work!</p>";
        echo "<p>Nothing will be displayed in your sidebar right now.</p>";
    }

?>
       <p>You can Flattr this widget here to <a href="http://www.youtube.com/watch?v=9zrMlEEWBgY" title="Flattr pie" target="_blank">share a slice of your pie</a>. The button on your sidebar will of course be your own!</p>

       <p align="center">

<?php
     if (!$_POST['flattrwidget-submit']) {
?>
            <script type="text/javascript">
                var flattr_url = 'http://wordpress.org/extend/plugins/flattrwidget/';
                var flattr_btn='compact';
            </script>
            <script src="http://api.flattr.com/button/load.js" type="text/javascript"></script>
<?php } else { ?>
            <a href="http://flattr.com/thing/385/Wordpress-Flattr-Widget" target="_blank">
            <img src="http://api.flattr.com/button/button-compact-static-100x17.png" title="Flattr this" border="0" /></a>
<?php }
    if (!defined('FLATTRCOMMENTS_PLUGIN_VERSION')) {
?>
       </p><p>
           Did you know, that you can give your comment authors the chance to get flattred?
           Install and activate <a href="plugin-install.php?tab=plugin-information&plugin=flattrcomments&TB_iframe=true&width=640&height=1018" target="_blank">Flattr&nbsp;Comments</a> plugin and see settings to get started.
<?php
    }
?>
    </p>
<?php
}

function flattrwidget_widget($args) {

    if (!get_option('flattr_uid')) { return; }

    extract($args);

    $options = get_option("flattrwidget");

    echo $before_widget;
    echo $before_title;
    echo $options['title'];
    echo $after_title;
    if ($options['above']) { echo "<p>". stripslashes($options['text']) ."</p>"; }
    echo "<p align=\"center\">";
    
    $uid = get_option('flattr_uid');
    $cat = get_option('flattr_cat');
    $lang = get_option('flattr_lng');
    $button = get_option('flattrwidget-compact')? "compact": "default";

    $category = $cat;
    $title = get_bloginfo('name');
    $description = get_bloginfo('description');
    $tags = 'blog,wordpress,widget';
    $url = get_bloginfo('url');
    $language = $lang;

    $output = "<a class=\"FlattrButton\" href=\"$url\" title=\"$title\" lang=\"$language\" rev=\"flattr;button:$button;uid:$uid;tags:$tags;category:$category\">$description</a>";

    echo $output;

    echo "</p>";
    if (!$options['above']) { echo "<p>". stripslashes($options['text']) ."</p>"; }
    echo $after_widget;
}

register_sidebar_widget ( "Flattr Widget", flattrwidget_widget );
register_widget_control ( "Flattr Widget", flattrwidget_control );


?>

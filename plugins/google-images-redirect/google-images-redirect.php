<?php
/*
Plugin Name: Google Images Redirect
Plugin URI: http://www.zambesc.com/google-images-redirect/
Description: Google Images Redirect will add a small javascript code to the head or the footer of your blog that will automaticly redirect Google images users to the page where the image exists.
Version: 1
Author: Andrei Dutu
Author URI: http://www.zambesc.com
Disclaimer: Use at your own risk. No warranty expressed or implied is provided.
*/

function google_images_redirect() {
    
     echo '<script type="text/javascript">var isInIFrame = (window.location != window.top.location) ? true : false; if (isInIFrame) window.top.location = window.location;</script>';
   
}

function google_images_redirect_options_page() {
    if (function_exists('add_options_page')) {
        add_options_page('Google Images Redirect', 'Google Images Redirect', 10, basename(__FILE__), 'google_images_redirect_admin_panel');
    }
}


function  google_images_redirect_admin_panel() 
{
   echo '<p><h2>Select where to place the javascript code</h2></p><br />';
    
  if(isset($_POST['submitted']))
    {
        
        if($_POST["gir_replace"] == "")
            $_POST["gir_replace"] = "footer";
    
        $settings = array (
                "gir_replace"                        => $_POST["gir_replace"],
        );
        update_option('gir_array', $settings);
        
        echo "<div id=\"message\" class=\"updated fade\"><p><strong>Google Images Redirect plugin options updated.</strong></p></div>";
    }

    $settings = get_option('gir_array');
    
    $gir_replace = $settings["gir_replace"];
     
    ?>
<form method="post" name="options" target="_self">
<table style="width:200px;" border="0">
      <tr>
        <td style="width:100px;"><strong>Footer</strong></td>
        <td>
            <input type="radio" name="gir_replace" value="footer" <?php
            if( $gir_replace == "footer" || $gir_replace == "" )
            {
                echo 'checked="checked"';
            }
            ?>/>
        </td>
    </tr>
    <tr>
        <td><strong>Header</strong></td>
        <td>
            <input type="radio" name="gir_replace" value="header" <?php
            if($gir_replace == "header")
            {
                echo 'checked="checked"';
            }
            ?>/>
            
        </td>
    </tr>
</table>
    <p class="submit">
        <input name="submitted" type="hidden" value="yes" />
        <input type="submit" name="Submit" value="Update Settings &raquo;" />
    </p>
</form>
<?php
}

$settings = get_option('gir_array');
$gir_replace = $settings["gir_replace"];

add_action('admin_menu', 'google_images_redirect_options_page');
   
if ($gir_replace == 'header'){
    add_action('wp_head', 'google_images_redirect');   
}
else{
    add_action('get_footer', 'google_images_redirect');     
}
?>
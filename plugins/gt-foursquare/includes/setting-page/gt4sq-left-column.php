<?php
/**
 * @author Global Task
 * Plugin: GT Foursquare
 */
?>

<div id="gt4sqtabs">
    <ul>
    	<li><a href="#gt4sqtabs-1">Main settings</a></li>
        <li><a href="#gt4sqtabs-2">Shortcode Default Settings</a></li>
        <li><a href="#gt4sqtabs-3">Widget Default Settings</a></li>
     </ul>

    <div id="gt4sqtabs-1">
        <?php
        require_once 'gt4sq-left-main.php';
        ?>
    </div>
    
    <div id="gt4sqtabs-2">
        <?php
        require_once 'gt4sq-left-map-post-page.php';
        ?>
    </div>

    <div id="gt4sqtabs-3">
        <?php
        require_once 'gt4sq-left-map-widget.php';
        ?>
    </div>
</div>

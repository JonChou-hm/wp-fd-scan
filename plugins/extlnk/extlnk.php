<?php
/*  
Copyright 2016 Schokokeks

This program is free software; you can redistribute it and/or modify
it under the terms of the GNU General Public License, version 2 or later, 
as published by the Free Software Foundation.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with this program; if not, write to the Free Software
Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA

Plugin Name: extLnk
Plugin URI: https://wordpress.org/plugins/extlnk
Text Domain: extlnk
Domain Path: /languages/
Description: Rewrite your external Links(a-tags) on-the-fly in your posts,pages,and optionally in your comments. Insert `rel=nofollow`, `target`, `title` and more.
Version: 1.3
Author: Schokokeks
Author URI: http://elektronik.skyline-service.de/
License: GPL2 or later
*/
//###########################################################################################################################################################

//define( 'WP_DEBUG', true );

/**
 *  Programmschleife
 */ 
if( !isset($extlnk)  ) {
    $extlnk = new extlnk();
    $extlnk->runningPlugin();
}
/***/



//###########################################################################################################################################################



/**
 * extlnk-Klasse
 */ 
class extlnk {
 
    /**
     *   Initialisiere Konstruktor
     */ 
    public function __construct() {
        global $wp_version;
        
        $this->config['WP']          = $wp_version;     
        $this->config['version']     = '1.0';
        $this->config['name']        = 'extLnk';
        $this->config['shortname']   = 'extlnk';
        $this->config['author']      = 'skyline-service.de';
        $this->config['authorMail']  = 'extLnk@skyline-service.de'; 
        $this->config['authorHP']    = 'http://elektronik.skyline-service.de';
        $this->config['pluginURL']   = 'http://elektronik.skyline-service.de';    		// Eigene Wordpress-Seite eintragen                                               
        $this->config['supportURL']  = 'https://wordpress.org/support/plugin/extlnk';           
        $this->config['addonHP']     = 'http://www.skyline-service.de';
        $this->config['supportpage'] = 'extLnk';
        $this->config['optionname']  = 'extLnk_options';
        $this->config['newoptreq']   = '0.9';                                     		// Bei Veraenderungen in der Tabelle Optionen, Version hochsetzen, damit Optionen neu geschrieben werden koennen
        $this->config['copyright']   = '2016';
        $this->config['minWP']       = '4.4.1';                                   		// Minimum benoetigte WordPress-Version
        $this->config['pluginfile']  = __FILE__;                                  		// Nicht aendern! Vollstaendiger Pfad und Filename des Plugins

        // Voreinstellungen
        $this->optionsDefault['version']                   = '';                  		// Keine Vorgabewerte
        $this->optionsDefault['extlnk_blogurls']           = get_bloginfo('url'); 		//OF
        $this->optionsDefault['extlnk_replace']            = '1';
        $this->optionsDefault['extlnk_target']             = 'all_self';
        $this->optionsDefault['extlnk_cssclass']           = 'replace_class';
        $this->optionsDefault['extlnk_title']              = 'replace_title';               
        $this->optionsDefault['extlnk_sourcecss']          = 'internal';        
        $this->optionsDefault['extlnk_types']              = array('External Link', 'External Link', 'External Link', 'External Link', 'External Link', 'External Link', 'External Link', 'File Extension', 'File Extension', 'Protocol', 'Protocol');      
        $this->optionsDefault['extlnk_searchstrings']      = array('amazon', 'facebook.com', 'google.de', 'plus.google.com', 'twitter.com', 'wikipedia.org', 'wordpress.org', 'zip|rar|tar|lzh|gz|ace|arj', 'pdf', 'mailto:', 'ftp:');
        $this->optionsDefault['extlnk_cssstrings']         = array('extlnkAmazon', 'extlnkFB', 'extlnkGo', 'extlnkGoplus', 'extlnkTW', 'extlnkWIKI', 'extlnkWP', 'extlnkZipped', 'extlnkPDF', 'extlnkMailto', 'extlnkFTP');
        $this->optionsDefault['extlnk_hreftitle']          = array('Zu %TITLE% wechseln', 'Zu %TITLE% wechseln', 'Zu %TITLE% wechseln', 'Zu %TITLE% wechseln', 'Zu %TITLE% wechseln', 'Zu %TITLE% wechseln', 'Zu %TITLE% wechseln', 'Datei herunterladen', 'PDF oeffnen', 'Mail an', 'zu FTP-Server wechseln');
        $this->optionsDefault['extlnk_icontype']           = array('Base64', 'Base64', 'Base64', 'Base64', 'Base64', 'Base64', 'Base64', 'Base64', 'Base64', 'Base64', 'Base64', 'Base64');
        $this->optionsDefault['extlnk_icon']               = array('amazon.png', 'facebook.png', 'google.png', 'googleplus.png', 'twitter.png', 'wikipedia.png', 'wordpress.png', 'zipped.png', 'pdf.png', 'mail.png', 'ftp.png');      
        $this->optionsDefault['extlnk_nofollow']           = '/wp-admin/ wp-login.php wikipedia.org';           
        $this->optionsDefault['extlnk_whitelist']          = get_bloginfo('url');

        $this->optionsDefault['extlnk_standard']           = '1';       
        $this->optionsDefault['extlnk_standardcssstrings'] = 'extlnk_external';     
        $this->optionsDefault['extlnk_standardhreftitle']  = 'In einem neuen Tab oeffnen';
        $this->optionsDefault['extlnk_standardicontype']   = 'Base64';
        $this->optionsDefault['extlnk_standardicon']       = 'standard.png';
                        
        $this->optionsDefault['extlnk_base64iconsnames']   = array('amazon.png', 'facebook.png', 'google.png', 'googleplus.png', 'pdf.png', 'standard.png', 'twitter.png', 'wikipedia.png', 'wordpress.png', 'zipped.png', 'mail.png', 'home.png', 'ftp.png');
        $this->optionsDefault['extlnk_base64iconsvalues']  = array('iVBORw0KGgoAAAANSUhEUgAAAAwAAAAMCAMAAABhq6zVAAAA21BMVEUAAAABAQECAgIEBAQHBwcQEBARERESEhIYGBgdHR0eHh4gICAkJCQlJSUnJyctLS0vLy82NjY4ODg7OztBQUFHR0dKSkpNTU1ZWVldXV1ra2tubm54eHh5eXl+fn6JiYmOjo6UlJSXl5ekpKSmpqa/v7/Hx8fS0tLU1NTY2Nja2trf39/g4ODq6urv7+/w8PDy8vL5+fn9/f3+0pP+3q/+37P+5MD++vP++/b+/fz+/v3+/v7/w2//xXL/xnb/zIP/1Jj/157/2KP/47v/7tf/79n/8d7/8uH///9T0QhHAAAAfklEQVQIHQ3BBQKCAAADwGEXimK3WNiI7ezc/1+kdyDpdZuN9pAipGkCf4YjgaoHc+6oAEsEyaW36JcQFyHNaikDISQlkFlkepMWTBGcAx2yDFOE/DQi1XwAYV+gxsVorDKwbZfgfnsgqd3qSUjv0/l2v14eH4Eiv5v160jxB5iZF8/T3uqaAAAAAElFTkSuQmCC',
                                                                   'iVBORw0KGgoAAAANSUhEUgAAAAwAAAAMCAMAAABhq6zVAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyJpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuMy1jMDExIDY2LjE0NTY2MSwgMjAxMi8wMi8wNi0xNDo1NjoyNyAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENTNiAoV2luZG93cykiIHhtcE1NOkluc3RhbmNlSUQ9InhtcC5paWQ6OEE5RTEyMUJENDE2MTFFNTk1NENFMEUzQTNBNjg1NjkiIHhtcE1NOkRvY3VtZW50SUQ9InhtcC5kaWQ6OEE5RTEyMUNENDE2MTFFNTk1NENFMEUzQTNBNjg1NjkiPiA8eG1wTU06RGVyaXZlZEZyb20gc3RSZWY6aW5zdGFuY2VJRD0ieG1wLmlpZDo4QTlFMTIxOUQ0MTYxMUU1OTU0Q0UwRTNBM0E2ODU2OSIgc3RSZWY6ZG9jdW1lbnRJRD0ieG1wLmRpZDo4QTlFMTIxQUQ0MTYxMUU1OTU0Q0UwRTNBM0E2ODU2OSIvPiA8L3JkZjpEZXNjcmlwdGlvbj4gPC9yZGY6UkRGPiA8L3g6eG1wbWV0YT4gPD94cGFja2V0IGVuZD0iciI/Ppia7B0AAAA5UExURZeszG6MuN3i7klupm2Mt73G2+Xq883Z6V15pElupb3F2/7+/s7Z6W6Mt83Y6Fp7rmyDs////zFcmj1GwCoAAABDSURBVAjXTc5bDsAgCERRtFX7UGHc/2I1pEXu30kmBOJhMQ3XjwA0A/JzbSSbHYRK94cTq7BnxV1DV4iGKGJ4Ff6dCcvVCRFCZWVjAAAAAElFTkSuQmCC',
                                                                   'iVBORw0KGgoAAAANSUhEUgAAAAwAAAAMCAMAAABhq6zVAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyJpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuMy1jMDExIDY2LjE0NTY2MSwgMjAxMi8wMi8wNi0xNDo1NjoyNyAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENTNiAoV2luZG93cykiIHhtcE1NOkluc3RhbmNlSUQ9InhtcC5paWQ6MkU3QUI1RTlEODFBMTFFNUI3NzdGNDIzQkU0NkY2MDciIHhtcE1NOkRvY3VtZW50SUQ9InhtcC5kaWQ6MkU3QUI1RUFEODFBMTFFNUI3NzdGNDIzQkU0NkY2MDciPiA8eG1wTU06RGVyaXZlZEZyb20gc3RSZWY6aW5zdGFuY2VJRD0ieG1wLmlpZDoyRTdBQjVFN0Q4MUExMUU1Qjc3N0Y0MjNCRTQ2RjYwNyIgc3RSZWY6ZG9jdW1lbnRJRD0ieG1wLmRpZDoyRTdBQjVFOEQ4MUExMUU1Qjc3N0Y0MjNCRTQ2RjYwNyIvPiA8L3JkZjpEZXNjcmlwdGlvbj4gPC9yZGY6UkRGPiA8L3g6eG1wbWV0YT4gPD94cGFja2V0IGVuZD0iciI/PqycEMIAAABgUExURbTjtvr5+/duV0uN+fqonv3JM+xRPG7Hjuo6LkqzZS6kT6/O///fY//01tfl+z6D9/6+AHKk+M7e/zOoc/zHwryVkvSBgZq9TTadgCesJ3m2kmemO2KY9+f26QCjXf///3RAeq8AAAAgdFJOU/////////////////////////////////////////8AXFwb7QAAAGlJREFUCB0dwQsCgiAURcH7AAWRAq3o39n/LqNmBJz7PPdgIAjpzxmip+RCcOli6DCnzmCASnOAgZlpagXY/LBpagXwdfAq7Qrs63GrLx2en8hgvq4i5hwl3Wo1YY/8cz/tCFBc8hLf8AXP5AlEcb/KtgAAAABJRU5ErkJggg==',                                                      
                                                                   'iVBORw0KGgoAAAANSUhEUgAAAAwAAAAMBAMAAACkW0HUAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAADBQTFRFAAAAMzEyMzEyMzEyMzEyMzEyMzEyMzEyMzEyMzEyMzEyMzEyMzEyMzEyMzEyMzEyUI95wQAAAA90Uk5TABAgMEBgcICPn6+/z9/vy5tG+wAAAFBJREFUCNdjYD79/ho3A4Ncgd0FIOXvwPl7324G/wb2B0Ae9ze9ACDFEPmdAQRY/igASfZT6x8BqbUCzM+BFFBmO5B6q8D0BEhZ/94bwMAAAPESFvolHgUUAAAAAElFTkSuQmCC',                                                      
                                                                   'iVBORw0KGgoAAAANSUhEUgAAAAwAAAAMCAMAAABhq6zVAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyJpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuMy1jMDExIDY2LjE0NTY2MSwgMjAxMi8wMi8wNi0xNDo1NjoyNyAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENTNiAoV2luZG93cykiIHhtcE1NOkluc3RhbmNlSUQ9InhtcC5paWQ6OEJGOTNDMkFEODE4MTFFNTlEOEJBRjQ4RTkzMDJDNTIiIHhtcE1NOkRvY3VtZW50SUQ9InhtcC5kaWQ6OEJGOTNDMkJEODE4MTFFNTlEOEJBRjQ4RTkzMDJDNTIiPiA8eG1wTU06RGVyaXZlZEZyb20gc3RSZWY6aW5zdGFuY2VJRD0ieG1wLmlpZDo4QkY5M0MyOEQ4MTgxMUU1OUQ4QkFGNDhFOTMwMkM1MiIgc3RSZWY6ZG9jdW1lbnRJRD0ieG1wLmRpZDo4QkY5M0MyOUQ4MTgxMUU1OUQ4QkFGNDhFOTMwMkM1MiIvPiA8L3JkZjpEZXNjcmlwdGlvbj4gPC9yZGY6UkRGPiA8L3g6eG1wbWV0YT4gPD94cGFja2V0IGVuZD0iciI/PpBupz4AAAA2UExURZudnef19P0AAOZycpNlZemiotbV1uLg4dYvLPDP0OpEQcbNzX5+f/7//90AANLi4/7r6gAAAMPrEx8AAAASdFJOU///////////////////////AOK/vxIAAABdSURBVAjXPYxRDsAgCEPpEBVBnfe/7FCTvfDRl7TQWpQ2bpG4PodEtqjtNMZIIKPWao2ryd0pmjanoORMW/IsDORyBcragSudhVn0CIRVheWIxCI294G8HSU48vMBO/ADuhyKYy8AAAAASUVORK5CYII=',
                                                                   'iVBORw0KGgoAAAANSUhEUgAAAAwAAAAMAQMAAABsu86kAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyJpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuMy1jMDExIDY2LjE0NTY2MSwgMjAxMi8wMi8wNi0xNDo1NjoyNyAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENTNiAoV2luZG93cykiIHhtcE1NOkluc3RhbmNlSUQ9InhtcC5paWQ6NEI5MTUzNUFEODFFMTFFNThBMjRFQjU0RkVGMDM5REMiIHhtcE1NOkRvY3VtZW50SUQ9InhtcC5kaWQ6NEI5MTUzNUJEODFFMTFFNThBMjRFQjU0RkVGMDM5REMiPiA8eG1wTU06RGVyaXZlZEZyb20gc3RSZWY6aW5zdGFuY2VJRD0ieG1wLmlpZDo0QjkxNTM1OEQ4MUUxMUU1OEEyNEVCNTRGRUYwMzlEQyIgc3RSZWY6ZG9jdW1lbnRJRD0ieG1wLmRpZDo0QjkxNTM1OUQ4MUUxMUU1OEEyNEVCNTRGRUYwMzlEQyIvPiA8L3JkZjpEZXNjcmlwdGlvbj4gPC9yZGY6UkRGPiA8L3g6eG1wbWV0YT4gPD94cGFja2V0IGVuZD0iciI/PswEOx4AAAAGUExURQAAAP///6XZn90AAAACdFJOU/8A5bcwSgAAACpJREFUCNdjeMDA8P4BwxsFBn4FhrwFDLkLGLIfMOQ/YEhgYKgvACGGAgDdDAtOv4NRrwAAAABJRU5ErkJggg==',
                                                                   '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',
                                                                   'iVBORw0KGgoAAAANSUhEUgAAAAwAAAAMCAMAAABhq6zVAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyJpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuMy1jMDExIDY2LjE0NTY2MSwgMjAxMi8wMi8wNi0xNDo1NjoyNyAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENTNiAoV2luZG93cykiIHhtcE1NOkluc3RhbmNlSUQ9InhtcC5paWQ6QUExRDFGOUJENDE2MTFFNTg4NzRGODBDRTI5NzJDODgiIHhtcE1NOkRvY3VtZW50SUQ9InhtcC5kaWQ6QUExRDFGOUNENDE2MTFFNTg4NzRGODBDRTI5NzJDODgiPiA8eG1wTU06RGVyaXZlZEZyb20gc3RSZWY6aW5zdGFuY2VJRD0ieG1wLmlpZDpBQTFEMUY5OUQ0MTYxMUU1ODg3NEY4MENFMjk3MkM4OCIgc3RSZWY6ZG9jdW1lbnRJRD0ieG1wLmRpZDpBQTFEMUY5QUQ0MTYxMUU1ODg3NEY4MENFMjk3MkM4OCIvPiA8L3JkZjpEZXNjcmlwdGlvbj4gPC9yZGY6UkRGPiA8L3g6eG1wbWV0YT4gPD94cGFja2V0IGVuZD0iciI/PmY1UGsAAAMAUExURQAAAAEBAQICAgMDAwQEBAUFBQYGBgcHBwgICAkJCQoKCgsLCwwMDA0NDQ4ODg8PDxAQEBERERISEhMTExQUFBUVFRYWFhcXFxgYGBkZGRoaGhsbGxwcHB0dHR4eHh8fHyAgICEhISIiIiMjIyQkJCUlJSYmJicnJygoKCkpKSoqKisrKywsLC0tLS4uLi8vLzAwMDExMTIyMjMzMzQ0NDU1NTY2Njc3Nzg4ODk5OTo6Ojs7Ozw8PD09PT4+Pj8/P0BAQEFBQUJCQkNDQ0REREVFRUZGRkdHR0hISElJSUpKSktLS0xMTE1NTU5OTk9PT1BQUFFRUVJSUlNTU1RUVFVVVVZWVldXV1hYWFlZWVpaWltbW1xcXF1dXV5eXl9fX2BgYGFhYWJiYmNjY2RkZGVlZWZmZmdnZ2hoaGlpaWpqamtra2xsbG1tbW5ubm9vb3BwcHFxcXJycnNzc3R0dHV1dXZ2dnd3d3h4eHl5eXp6ent7e3x8fH19fX5+fn9/f4CAgIGBgYKCgoODg4SEhIWFhYaGhoeHh4iIiImJiYqKiouLi4yMjI2NjY6Ojo+Pj5CQkJGRkZKSkpOTk5SUlJWVlZaWlpeXl5iYmJmZmZqampubm5ycnJ2dnZ6enp+fn6CgoKGhoaKioqOjo6SkpKWlpaampqenp6ioqKmpqaqqqqurq6ysrK2tra6urq+vr7CwsLGxsbKysrOzs7S0tLW1tba2tre3t7i4uLm5ubq6uru7u7y8vL29vb6+vr+/v8DAwMHBwcLCwsPDw8TExMXFxcbGxsfHx8jIyMnJycrKysvLy8zMzM3Nzc7Ozs/Pz9DQ0NHR0dLS0tPT09TU1NXV1dbW1tfX19jY2NnZ2dra2tvb29zc3N3d3d7e3t/f3+Dg4OHh4eLi4uPj4+Tk5OXl5ebm5ufn5+jo6Onp6erq6uvr6+zs7O3t7e7u7u/v7/Dw8PHx8fLy8vPz8/T09PX19fb29vf39/j4+Pn5+fr6+vv7+/z8/P39/f///////6wwwA0AAAD/dFJOU///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////AGb8ilkAAACUSURBVAjXY/gHAUenAgmGf/+O/fu3ZP/5XatBnMury7q3HD14ZFP5P4ZMdoaeE2oMPk9WyFkyXE5k2PlkLkPO3536nQyv9jEk/6xilfq71ekQw4tHSgI/3FMZ9lUX32e4fLeAoT9jP0Os/7bDDP+ObmPgOH5flq3mB8ieQ1oK/w9FMFz8COL8i0l8u7Be5CPYBQgAAMgcXl5ppAxoAAAAAElFTkSuQmCC',
                                                                   'iVBORw0KGgoAAAANSUhEUgAAAAwAAAAMCAYAAABWdVznAAAABHNCSVQICAgIfAhkiAAAAgxJREFUKJFNkVtIkwEcR8/3qZtzZngNsWWQSYoGWvphZCSRZCD5ILQegp56KEKToqxIDKxXoSsykC5QEkYXdfUQWahtsyVagnkBU1Fbl22pa5dv/HtR8PdyOHDefgrrVtr08FJj1a59SSZjiQL4/4UGb9jdH1zNx6+vNcoqs+++GewosKRrHY4xRud/oyiQn5lKbWkun6YWneeO7LEC07EArd2OJ/GqaOWtz0g2GfGGwyDw0ePH6/Py6KxViz7ve3yhZm8Zhoa2xrAeFRGR+vZuaX3VL2Fdl0AwJGdsXXL5gV1EREIRXQwNbY2qrbqkYtrjA+DdxAL1b0cZnprDZDTg+O6hxT2Dx7fEgj+ArbqkQk1LStDuvR4A4GTZDohPoNs9DkBNYTYY4vk8MUPfyDgpiSZNjVEVBma9LHr/Ulm0HUJBCrZkEIzoHFr11CQzL4YmiY1RUQMh3ZGXmUGPe5ycrAzKN6oYY1U6+4Yo2mYh1xBBgARzIoGQ7oyZtmiW81W7D5zo7OfiwWIS1SiTP5exj81zrCyfnA1x2L/OUqvl0fzSZQPgTo9z8P77L+L8NiMiIoUtT4UrHTK58EtERNp7h+W23eUCUAFOHdaO+ldWHJvTk5n64cMcF0d5ipmx+T8EI1H8ywHH6apS6/qnAciqv3mtqbJ4/9ZNaTtRYM7jHanrcvYu3aq7utb8Bw/k6bS2gLASAAAAAElFTkSuQmCC',
                                                                   'iVBORw0KGgoAAAANSUhEUgAAAAwAAAAMCAAAAABzHgM7AAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyJpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuMy1jMDExIDY2LjE0NTY2MSwgMjAxMi8wMi8wNi0xNDo1NjoyNyAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENTNiAoV2luZG93cykiIHhtcE1NOkluc3RhbmNlSUQ9InhtcC5paWQ6NTE5M0NENTVEODE4MTFFNUE3M0NGRTAyMUVFNTc2ODIiIHhtcE1NOkRvY3VtZW50SUQ9InhtcC5kaWQ6NTE5M0NENTZEODE4MTFFNUE3M0NGRTAyMUVFNTc2ODIiPiA8eG1wTU06RGVyaXZlZEZyb20gc3RSZWY6aW5zdGFuY2VJRD0ieG1wLmlpZDo1MTkzQ0Q1M0Q4MTgxMUU1QTczQ0ZFMDIxRUU1NzY4MiIgc3RSZWY6ZG9jdW1lbnRJRD0ieG1wLmRpZDo1MTkzQ0Q1NEQ4MTgxMUU1QTczQ0ZFMDIxRUU1NzY4MiIvPiA8L3JkZjpEZXNjcmlwdGlvbj4gPC9yZGY6UkRGPiA8L3g6eG1wbWV0YT4gPD94cGFja2V0IGVuZD0iciI/PszcnB4AAABdSURBVAjXY/gPAucPPgVRDGCOMFcpQc4fB2MuLknjLojMei4g0HsKVbYewv7P8HPFggV71lveWbRgwTGG0yA17cf8gKQ2w0kuCEi0bNdmuCMM4QhziXkzbOeCg1QAfixOdd7pNCAAAAAASUVORK5CYII=',
                                                                   'iVBORw0KGgoAAAANSUhEUgAAAAwAAAAMCAMAAABhq6zVAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyJpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuMy1jMDExIDY2LjE0NTY2MSwgMjAxMi8wMi8wNi0xNDo1NjoyNyAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENTNiAoV2luZG93cykiIHhtcE1NOkluc3RhbmNlSUQ9InhtcC5paWQ6NzA5MzM4NDdEQkYxMTFFNUIwMjBBMzEyRDVFQkM1RTciIHhtcE1NOkRvY3VtZW50SUQ9InhtcC5kaWQ6NzA5MzM4NDhEQkYxMTFFNUIwMjBBMzEyRDVFQkM1RTciPiA8eG1wTU06RGVyaXZlZEZyb20gc3RSZWY6aW5zdGFuY2VJRD0ieG1wLmlpZDo3MDkzMzg0NURCRjExMUU1QjAyMEEzMTJENUVCQzVFNyIgc3RSZWY6ZG9jdW1lbnRJRD0ieG1wLmRpZDo3MDkzMzg0NkRCRjExMUU1QjAyMEEzMTJENUVCQzVFNyIvPiA8L3JkZjpEZXNjcmlwdGlvbj4gPC9yZGY6UkRGPiA8L3g6eG1wbWV0YT4gPD94cGFja2V0IGVuZD0iciI/Ppban+sAAAAGUExURQAAAP///6XZn90AAAACdFJOU/8A5bcwSgAAADJJREFUeNpiYEQCDKgcBiQA5MDEQRyoUrAwA0QjiGKAssAkVBGEYEAyHIODbA8SAAgwAB9yAGTU2JtTAAAAAElFTkSuQmCC',
                                                                   'iVBORw0KGgoAAAANSUhEUgAAAAwAAAAMCAMAAABhq6zVAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyJpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuMy1jMDExIDY2LjE0NTY2MSwgMjAxMi8wMi8wNi0xNDo1NjoyNyAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENTNiAoV2luZG93cykiIHhtcE1NOkluc3RhbmNlSUQ9InhtcC5paWQ6RDE2NjQwNjdEQkYxMTFFNUIyMTZDMzMwQkQ5NjFEODciIHhtcE1NOkRvY3VtZW50SUQ9InhtcC5kaWQ6RDE2NjQwNjhEQkYxMTFFNUIyMTZDMzMwQkQ5NjFEODciPiA8eG1wTU06RGVyaXZlZEZyb20gc3RSZWY6aW5zdGFuY2VJRD0ieG1wLmlpZDpEMTY2NDA2NURCRjExMUU1QjIxNkMzMzBCRDk2MUQ4NyIgc3RSZWY6ZG9jdW1lbnRJRD0ieG1wLmRpZDpEMTY2NDA2NkRCRjExMUU1QjIxNkMzMzBCRDk2MUQ4NyIvPiA8L3JkZjpEZXNjcmlwdGlvbj4gPC9yZGY6UkRGPiA8L3g6eG1wbWV0YT4gPD94cGFja2V0IGVuZD0iciI/Pg5kBhUAAAAGUExURQAAAP///6XZn90AAAACdFJOU/8A5bcwSgAAADJJREFUeNpiYAQBBgYIBSVgNAoDogTCgrLBTDgbbAyyDFgtAwMDggPXjocD0QAiAQIMACNYAGlZYXg1AAAAAElFTkSuQmCC',
                                                                   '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'                                                                
                                                                  );
                                                                  
        $this->optionsDefault['extlnk_cssclassstyle']     = 'padding:11px 15px 0 0; margin:0 2px 0 0;';
        $this->optionsDefault['extlnk_toimages']          = '0';
        $this->optionsDefault['extlnk_cssclassstyleimg']  = 'position:absolute; width:12px; height:12px; margin:0; right:0; bottom:0;';
        $this->optionsDefault['extlnk_cssimgextension']   = '_img';         
        $this->optionsDefault['extlnk_placeholdernames']  = array();                        // Keine Vorgabewerte
        $this->optionsDefault['extlnk_placeholdervalues'] = array();                        // Keine Vorgabewerte    
   
        $this->sumWindows  = 8;                                                             // Bei neu erstellten Formularbereichen die mit 
                                                                                            // $this->AddContentMain() aufgerufen werden, muss der 
                                                                                            // Zaehler hier um eins hochgesetzt werden. 
                                                                                            // Derzeit noch keine elegante Loesung.
        $this->optionsDefault['extlnk_hookprio']          = '20';                           // Standard                                                                                              

        // externe Javascripte einbinden (benoetigen wir fuer das Admin-Cookie)
        add_action('admin_enqueue_scripts', array(&$this, 'enqueue_scripts'));

        // Copy'n'paste-Stylesheet-Ausgabe im Formular
        add_action('wp_ajax_extlnkShowCSS', array(&$this, 'extlnkShowCSS'));
        
        // Pruefen, ob WordPress-Installation kompatibel ist mit extlnk, andernfalls Hinweis zum Deaktivieren
        $this->isPluginCompatible();    
                
        // Initialisiere oder aktualisiere ggf. Konfigurationsaenderungen an extlnk
        $this->buildtheMagic();     

        // Initialisiere die Base64-Icons
        $this->IniBase64Icons();
        
        // Erstelle Menue-Eintrag in der Admin-Sidebar
        if ( method_exists($this, 'PluginOptionsPage') ) {
            $this->buildSidebarMenu();          
        }           

        // passende Sprachdatei laden
        load_plugin_textdomain($this->config['shortname'] . '_plugin', false, trailingslashit(dirname($this->getBaseURI())) . 'languages');        
        load_plugin_textdomain($this->config['shortname'], false, trailingslashit(dirname($this->getBaseURI())) . 'languages');
    }

    
    /** 
     * Aufruf der Stylesheet-Datei-Methode, um sie via AJAX im Formular in eine Textarea zu packen
     */
    function extlnkShowCSS() {
		$response = json_encode( array( 'content' => ltrim($this->addCSS(), "\r\n") ) );    
		exit;
    }
    
    
    
    /**
     * Cookie speichern (30 Tage). Wir brauchen ein Cookie, damit wir die Admin-Ansicht speichern koennen. 
     * Hier speichern wir den Zustand der einzelnen Fenster. 0=geschlossen und 1=geoeffnet
     */
    function setCookie() {
        setcookie($this->config['shortname'], json_encode($this->windows), time() + (86400 * 30), "/"); // 86400 = 1 day
    }   

    
    
    /**
     * Cookie loeschen
     */
    function deleteCookie() {
        setcookie($this->config['shortname'], "", time() - 999999, "/");
    }

    
    
    /**
     * Cookiedaten auslesen
     */
    function getCookie() {
        if (get_magic_quotes_gpc() == true) {
            foreach($_COOKIE as $key => $value) {
                $_COOKIE[$key] = stripslashes($value);
            }
        }
        $this->cookie = json_decode($_COOKIE[$this->config['shortname']], true);     
    }   


    
    /**
     * Cookie-Hauptmethode
     */
    function Cookie($action=null) {
        $this->getWindowConditions();                                           // Versuchen, vorhandene Daten zu laden
        if(empty($this->windows)) {                                             // keine Daten vorhanden, dann neue anlegen
            $this->writeWindowConditions('new');         
        } else {                                                                // sind Daten vorhanden, dann pruefen, ob sie in der Summe mit der Anzahl
            if( (count($this->windows) < $this->sumWindows+1) ||                // der Gesamtfenster uebereinstimmt. Wenn nicht, wird auch neu angelegt.
                (count($this->windows) > $this->sumWindows+1) ) {               // Ist groesser oder kleiner als die bisherige Anzahl an Fenstern
                $this->writeWindowConditions('new');                            // .. dann legen wir ein neues Array an
            }
        }
        
        if(!isset($_COOKIE[$this->config['shortname']])) {                      // Cookie setzen, falls noch keines vorhanden
            $this->setCookie();                                                 // und $this->windows da reinschreiben            
        } else {                                                                
            $this->getCookie();                                                 // Andernfalls Cookie auslesen und
            $this->writeWindowConditions('cookie');                             // $this->windows mit dessen Werten ueberschreiben.
        }
    }


    
   /**
    * Lade die gespeicherten Fensterdaten aus der DB-Tabelle in ein Array
    */
    function getWindowConditions() {
        $this->windows = get_option($this->config['optionname'] . 'Windows');  
    }   

    

    /**
     * Schreibe aktuelle Fensterdaten in das Array
     */
    function writeWindowConditions($action = null) {    
        if ($action == 'new') {
         $this->windows = array();
         for($i=0;$i<=$this->sumWindows;$i++)
            $this->windows[] = 1;
        }
        if ($action == 'cookie') {
            $loopCount=0;         
            foreach($this->windows as $value) {
                $this->windows[$loopCount] = $this->cookie[$loopCount];
                $loopCount++;                
            }         
        }
    }     

    

    /**
     * Wir speichern die Fenstereinstellung in der DB-Tabelle
     */
    function saveorupdateWindows() {
            add_option($this->config['optionname'], $this->options['windows']);     // Fuege Option in Tabelle hinzu, wenn sie noch nicht existiert
            update_option($this->config['optionname'], $this->options['windows']);  // Speichere Option, wenn Option existiert  
            $this->options = $optionsToBeSaved;  
    }
    
    
    
    /**
     * Externe jQuery-Scripte in Wordpress-Admin-Plugin einbinden, damit wir Aenderungen direkt via jquery in das Cookie speichern koennen
     */
    function enqueue_scripts() {
        wp_enqueue_script( 'custom-script', plugins_url( 'js/jquery-cookie/jquery.cookie.js', __FILE__ ), array( 'jquery' ), '1.0' , true );
    }
    
    

    /**
     * Initialisiere oder aktualisiere ggf. extlnk-Konfigurationsaenderungen (buildtheMagic() ist Hauptmethode fuer das Admin-Dashboard) 
     */
    function buildtheMagic() {
         $this->deleteSettings();           // Eintrag aus der Tabelle Options entfernen, wenn delete_extlnk true ist
         $this->getOptions();               // Lade Optionen aus Tabelle in $this->options
         $this->Cookie();                   // Cookie-Informationen verarbeiten
         $this->resetOptions();             // Pruefen, ob die Optionen resettet werden sollen       
         $this->addedordeletedOptions();    // Es wurden neue Optionen angelegt, oder vorhandene Optionen entfernt
         $this->setPluginVersion();         // Pluginversion in die Optionen schreiben, damit sie in der Tabelle Optionen zum Abgleich bei Major-Releases vorhanden ist
         $this->saveorupdateOptions();      // Speichere oder Update neue Optionen, wenn Admin den Button Save/Change drueckt             
    }

    
        
    /**
     * Pruefen, ob die Optionen resettet werden sollen
     */  
    function resetOptions() {         
        $reset = false;
        
        // Reset, wenn noch keine Optionen vorhanden
        if ( (!$reset) && ( !is_array($this->options) || empty($this->options) || $this->options == false ) ) {
            $reset = true;
        }
        
        // In den Optionen ist keine Versionsinfo zum Plugin        
        if ( (!$reset) && ( $this->options['version'] == '') ) {
                $reset = true;
        }
        
        // Pruefen, ob Aenderungen in der Tabelle Optionen gemacht wurden, die ein zuruecksetzen der Daten notwendig machen
        if ( (!$reset) && ($this->options['version'] != '') ) {
            if ( version_compare($this->options['version'], $this->config['newoptreq'], '<' ) ) {           
                $reset = true;
            }
        }
        // Ruecksetzungsbedingungen sind erfuellt ...
        if ($reset) { 
            $this->options = $this->optionsDefault;     // ... Optionen existieren nicht, sind noch nicht geladen, oder zu alt, 
                                                        //     also setzen wir sie zurueck auf Default
        }
    }



    /**
     *  Es wurden neue Optionen angelegt, oder vorhandene Optionen entfernt, daher schreiben wir das Array neu 
     */  
    function addedordeletedOptions() {
        $newarray = array();
        foreach ( $this->optionsDefault as $oDOptionname => $oDOptionValue ) {
            if ( array_key_exists($oDOptionname, $this->options) ) {
                $newarray[$oDOptionname] = $this->options[$oDOptionname];
            } else {
                $newarray[$oDOptionname] = $this->optionsDefault[$oDOptionname];
            }
        }
        $this->options = $newarray;
    }

    
    
    /**
     * Pluginversion in die Optionen schreiben, damit sie in der Tabelle Optionen zum Abgleich bei Major-Releases vorhanden ist
     */  
    function setPluginVersion() {
        $this->options['version'] = $this->config['version'];
    }       

        
    
    /**
     * Speichere oder Update neue Optionen, wenn Admin den Button Save/Change drueckt
     */  
    function saveorupdateOptions() {    
        if ( isset($_POST['update_' . $this->config['shortname']]) ) {
            foreach ($this->options as $lpOptionName => $lpOptionValue) {
                if (method_exists($this, 'convert2Save')) {
                    $optionsToBeSaved[$lpOptionName] = $this->convert2Save($lpOptionName);
                } else {
                    $optionsToBeSaved[$lpOptionName] = $_POST[$lpOptionName];
                }
                $optionsToBeSaved['version'] = $this->config['version'];
            }
            add_option($this->config['optionname'], $optionsToBeSaved);     // Fuege Option in Tabelle hinzu, wenn sie noch nicht existiert
            update_option($this->config['optionname'], $optionsToBeSaved);  // Speichere Option, wenn Option existiert  
            $this->options = $optionsToBeSaved;
        }   
    }   
   
    
    
    /**
     * Tabelleneintrag extlnk_options vollstaendig aus DB-Tabelle Options entfernen
     */  
    function deleteSettings() { 
        $isdeleted = false;
        if ( isset($_POST['delete_' . $this->config['shortname']]) ) {
            delete_option($this->config['optionname']);
            $isdeleted = true;
        }
    }

    
    
    /**
     * Lade Optionen aus DB-Tabelle in $this->options
     */  
    function getOptions() {
        $this->options = get_option($this->config['optionname']);
    }   

        

    /**
     * Rueckgabe des relativen Pfades: extlnk/extlnk.php 
     */
    function getBaseURI() {
        return plugin_basename($this->config['pluginfile']);         
    }

    
    
    /**
     * Rueckgabe URL bspw. wie http://testblog.com/wp-admin/options-general.php?page=myplugin.php
     */
    function GetPluginOptionsURL() {
        $adminurl = trailingslashit(admin_url());           
        return $adminurl . 'options-general.php' . '?page=' . basename($this->config['pluginfile']);        
    }

    
        
    /**
     * Wrapperclass fuer die Admin-Ausgabe (linker Bereich)
     */
    function AddContentMain($header, $content, $window) {

        ($this->windows[$window] == '0') ? $condition = 'display:none' : $condition = 'display:block';  //Fensterzustand     

        $output  = $this->mainContent;
        $output .= "\n\n\t\t" . '<dl>';
        $output .= "\n\t\t\t" . '<dt><div class="folder open"></div><h3>' . $header . '</h3></dt>'; 
        $output .= "\n\t\t\t" . '<dd><div id="folder'.$window.'" style="' . $condition . '">' . $content . '</div></dd>';
        $output .= "\n\n\t\t" . '</dl>';
        $this->mainContent = $output;
    }


    
    /**
     * Wrapperclass fuer die Admin-Ausgabe (rechter Bereich)
     */
    function AddContentSidebar($header, $content) {
        $res = $this->sidebarContent;
        $res .= "\n\n\t\t" . '<dl>';
        $res .= "\n\t\t\t" . '<dt><h4>' . $header . '</h4></dt>'; 
        $res .= "\n\t\t\t" . '<dd>' . $content . '</dd>';
        $res .= "\n\n\t\t" . '</dl>';
        $this->sidebarContent = $res;
    }

        
    
    /**
     * Dashboard -> Einstellen der Optionen von extlnk
     *              Formulare zusammenbauen (linker Teil), Ausgabe rechter Teil zusammenbauen und anschliessend alles ausgeben   
     */
    function PluginOptionsPage() {
        $this->buildFormOptions();
        $this->PreparePersonalSidebar();
        $this->GetGeneratedOptionsPage();
    }


    
    /**
     * Konvertiere in Unicode
     */
    function unicode($ascii){
        $unicode = '';
        for ($x=0;$x<strlen($ascii);$x++){
            $unicode .= '&#' . ord(substr($ascii, $x, 1)) . ';';
        }
        return $unicode;
    }

    
    
    /**
     * Pruefen, ob Plugin mit installierter Wordpress-Version kompatibel ist, wenn nicht, dann Fehlermeldung und Abbruch 
     */
    function isPluginCompatible() {
        if( is_admin() && ($this->config['minWP'] != '' ) ) {
            if ( !version_compare($this->config['WP'], $this->config['minWP'], '>=' ) ) {
                add_action('admin_notices', array(&$this, 'notices_PluginnotCompatible'));
            }
        }
    }
    function notices_PluginnotCompatible() { 
        echo '<div class="error"><p>' . sprintf( __('Das aktivierte Plugin "%s %s" ist nicht kompatibel mit Ihrer WordPress-Installation %s. WordPress-Version %s oder höher ist erforderlich, um dieses Plugin nutzen zu können. Bitte deaktivieren Sie es, aktualisieren Sie zuerst Ihre Wordpress-Version, oder überprüfen Sie die Funktionen von %s in einer Wordpress-Testumgebung.', $this->config['shortname']), /*Fill->*/$this->config['name'], $this->config['version'], $this->config['WP'], $this->config['minWP'],$this->config['name']/*<-Fill*/ ) . '</p></div>';            
    }   



    /**
     * Menue-Eintrag fuer extlnk in den Settings erstellen
     */
    function buildSidebarMenu() {   
        add_action('admin_menu', array(&$this, 'addMenu'));
    }
    function addMenu() {
        add_options_page($this->config['name'], $this->config['name'], 'manage_options', basename($this->config['pluginfile']), array(&$this, 'PluginOptionsPage'));
    }   
   

    
    /**
     * Konvertiere die Einstellungsoptionen vor der Ausgabe in HTML
     */       
    function convert2HTML($optname) {
        //$optval = wp_unslash($this->options[$optname]);
        $optval = $this->options[$optname];     
        switch ($optname) {
            case 'extlnk_nofollow':
                return $this->whitespace2linebreak($optval);
            case 'extlnk_whitelist':
                return $this->whitespace2linebreak($optval);
            case 'extlnk_blogurls':
                return $this->whitespace2linebreak($optval);
            default:
                return $optval;
        }
    }   

    
    
    /**
     * Ersetzt Leerzeichen in ein Newline um sie untereinander in einer Textarea wiederzugeben 
     * (in der DB-Tabelle speichern wir mit Leerzeichen statt Newline)
     */
    function whitespace2linebreak($input) {
        $output = str_replace(' ', "\n", $input);
        return $output;
    }



    /**
     * Konvertiere Textarea-Inhalte die mit einem Linebreak als Separator versehen sind zu einen Leerzeichen-separierten String um sie so in der
     * DB-Tabelle speichern zu koennen (Gegenteil von convert2HTML())
     */
    function LinebreakToWhitespace($input) {
        $input = str_replace(' ', '', $input);                // Entferne zuerst vorhandene Leerzeichen
        $input = preg_replace("/\r|\n/s", ' ', $input);       // Ersetze \n- und \r-Linebreaks mit Whitespaces

        $sourceArray = explode(' ', $input);                  // Erstelle ein Array aus dem Ergebnis und setze zwischen jedem Wert ein Whitespace als Separator
        $loopcount = 0;
        $result = '';
        foreach ($sourceArray as $loopval) {
    
            if ($loopval <> '') {
                // Erstelle Separator
                $sep = '';
                if ($loopcount >= 1) $sep = ' ';
                
                // Fertiger String
                $result .= $sep . $loopval;
            
                $loopcount++;               
            }
        }
        return $result;
    }

    

    /**
     * Konvertiere Linebreaks in Whitespaces und formatiere die mit $input uebergebenen URLs
     * Aufruf bevor wir die Werte in die DB-Tabelle schreiben
     */      
    function linebreak2whitespaceAndFormatURL($input) {
        $input = str_replace(' ', '', $input);          // Entferne zuerst vorhandene Leerzeichen
        $input = preg_replace("/\r|\n/s", ' ', $input); // Ersetze \n- und \r-Linebreaks mit Whitespaces
    
        $sourceArray = explode(' ', $input);            // Erstelle ein Array aus dem Ergebnis und setze zwischen jedem Wert ein Whitespace als Separator
        $loopcount = 0;
        $result = '';
        foreach ($sourceArray as $loopval) {
    
            if ($loopval <> '') {
                // Entferne alles nach der TLD
                $exp1 = '/^(http:\/\/|https:\/\/|ftp:\/\/)?([^\/]+)/i';
                preg_match($exp1, $loopval, $matches);
                if ($matches[1] == '') $matches[1] = 'http://'; // Fuege http:// hinzu wenn noch keins vorhanden ...
                $loopval = $matches[1] . $matches[2];  
                
                // Erstelle Separator
                $sep = '';
                if ($loopcount >= 1) $sep = ' ';
                
                // Fertiger String
                $result .= $sep . $loopval;
            
                $loopcount++;               
            }
        }
        return $result;
    }



    /**
     * Bereinige die Optionen entsprechend, um sie fuer die DB-Tabelle speichertauglich zu machen
     */      
    function convert2Save($optname) {
        if ( ($optname == 'extlnk_searchstrings') || 
             ($optname == 'extlnk_cssstrings') || 
             ($optname == 'extlnk_hreftitle') || 
             ($optname == 'extlnk_types') ||
             ($optname == 'extlnk_icon') || 
             ($optname == 'extlnk_icontype') ) {

            $urlPostArray       = $_POST['extlnk_searchstrings'];
            $cssPostArray       = $_POST['extlnk_cssstrings'];
            $hreftitlePostArray = $_POST['extlnk_hreftitle'];
            $iconPostArray      = $_POST['extlnk_icon'];            
            $iconTypePostArray  = $_POST['extlnk_icontype'];                
            $typePostArray      = $_POST['extlnk_types'];
            $loopCount = 0;
            if (is_array($urlPostArray)) {
                foreach ($urlPostArray as $loopVarURL) {
                    $loopVarURL      = str_replace(' ', '', $loopVarURL);
                    $loopVarCSS      = str_replace(' ', '', $cssPostArray[$loopCount]);
                    $loopVarHREF     = $hreftitlePostArray[$loopCount];
                    $loopVarICON     = str_replace(' ', '', $iconPostArray[$loopCount]);
                    $loopVarICONTYPE = $iconTypePostArray[$loopCount];
                    $loopVarType     = $typePostArray[$loopCount];
                    if ($loopVarURL != '') {
                        $urlResultArray[]      = $loopVarURL;
                        $cssResultArray[]      = $loopVarCSS;
                        $hrefResultArray[]     = $loopVarHREF;              
                        $iconResultArray[]     = $loopVarICON;
                        $iconTypeResultArray[] = $loopVarICONTYPE;      
                        $typeResultArray[]     = $loopVarType;
                    }
                    $loopCount++;
                }
            }
        }
        
        if ( ($optname == 'extlnk_base64iconsnames') ||
             ($optname == 'extlnk_base64iconsvalues') ) {
            $base64IconNamePostArray  = $_POST['extlnk_base64iconsnames'];
            $base64IconValuePostArray = $_POST['extlnk_base64iconsvalues'];                         
                if (is_array($base64IconNamePostArray)) {           
                $loopCount = 0;
                foreach($base64IconNamePostArray as $loopVarURL) {
                    if ($loopVarURL != '') {                    
                        $base64IconsNamesResultArray[]  = $loopVarURL;
                        $base64IconsValuesResultArray[] = $base64IconValuePostArray[$loopCount];                        
                        $loopCount++;
                    }                           
                }           
            }           
        }   
        
        if ( ($optname == 'extlnk_placeholdernames') ||
             ($optname == 'extlnk_placeholdervalues') ) {
            $placeholderNamePostArray  = $_POST['extlnk_placeholdernames'];
            $placeholderValuePostArray = $_POST['extlnk_placeholdervalues'];                         
                if (is_array($placeholderNamePostArray)) {           
                $loopCount = 0;
                foreach($placeholderNamePostArray as $loopVarURL) {
                    if ($loopVarURL != '') {
                        $loopVarURL = str_replace('%', '', $loopVarURL);                // Statt Benutzereingabe zu pruefen,sicherheitshalber alle % loeschen
                        $loopVarURL =strtoupper($loopVarURL);                           // (falls links und/oder rechts das % vergessen wurde). Alles groß
                        $placeholderNamesResultArray[]  = '%' . $loopVarURL . '%';      // und mit % am Anfang und Ende korrekt abspeichern.
                        $placeholderValuesResultArray[] = $placeholderValuePostArray[$loopCount];                        
                        $loopCount++;
                    }                        
                }           
            }           
        }   
        
        switch ($optname) {
            case 'extlnk_blogurls':
                return $this->linebreak2whitespaceAndFormatURL($_POST[$optname]);
            case 'extlnk_nofollow':
                return $this->LinebreakToWhitespace($_POST[$optname]);
            case 'extlnk_whitelist':
                return $this->LinebreakToWhitespace($_POST[$optname]);
            case 'extlnk_searchstrings':
                return $urlResultArray;
            case 'extlnk_cssstrings':
                return $cssResultArray;
            case 'extlnk_hreftitle':
                return $hrefResultArray;
            case 'extlnk_icon':
                return $iconResultArray;
            case 'extlnk_icontype':
                return $iconTypeResultArray;                                        
            case 'extlnk_types':
                return $typeResultArray;
            case 'extlnk_base64iconsnames':
                return $base64IconsNamesResultArray;
            case 'extlnk_base64iconsvalues':
                return $base64IconsValuesResultArray;
            case 'extlnk_placeholdernames':
                return $placeholderNamesResultArray;
            case 'extlnk_placeholdervalues':
                return $placeholderValuesResultArray;
            default:
                if (isset($_POST[$optname])) {          
                    return $_POST[$optname];
                } else {
                    return;
                }
        }
    }


    
    /**
     *   Formularausgabe der Admin-Konfiguration (linker Teil)
     */  
    function buildFormOptions() {   

        $tabflag  = NULL;
        $bgcolor1 = '#f0f0f0;';
        $bgcolor2 = '#ffffff;';     

        
        // Formular: Anzeigebereich festlegen
        $output =
            '<div>'          
            . '<p style="line-height: 2em;">
                <input id="radioa1" type="radio" name="extlnk_replace" value="1" ' . ($this->convert2HTML('extlnk_replace')=='1'?'checked="checked"':'') . ' />
                <label for="radioa1">' . __('Link-Anpassungen im Content und in den Kommentaren vornehmen [default]', $this->config['shortname']) . '</label>
                <br />
                <input id="radioa2" type="radio" name="extlnk_replace" value="2" ' . ($this->convert2HTML('extlnk_replace')=='2'?'checked="checked"':'') . ' />
                <label for="radioa2">' . __('Link-Anpassungen nur im Content vornehmen', $this->config['shortname']) . '</label>
                <br />  
                <input id="radioa3" type="radio" name="extlnk_replace" value="3" ' . ($this->convert2HTML('extlnk_replace')=='3'?'checked="checked"':'') . ' />
                <label for="radioa3">' . __('Link-Anpassungen auf der gesamten Seite vornehmen (Header, Sidebar, Footer, usw.)', $this->config['shortname']) . '</label>
            </p>
            </div><br />';
        $this->AddContentMain( __('Anzeigebereich festlegen', $this->config['shortname']), $output, 0 );    //Zahl+1 hochsetzen, wenn neuer Eintrag     
            
            
        // Formular: Ausgabe der externen Links im gleichen, oder in einem neuen Tab            
        $output =
            '<div>' . 
            '<strong>' . __('Öffne externe Links ...', $this->config['shortname']) . '</strong>:<br /> 
                <select id="extlnk_target" name="extlnk_target">
                    <option value="all_self" ' . ( $this->options['extlnk_target'] == 'all_self' ? ' selected' : '') . '>' . __('... alle im aktuellen Tab (target="_self")', $this->config['shortname']) . '</option>                                           
                    <option value="all_blank" ' . ( $this->options['extlnk_target'] == 'all_blank' ? ' selected' : '') . '>' . __('... alle in einem neuen Tab (target="_blank")', $this->config['shortname']) . '</option>
                    <option value="missing_self" ' . ( $this->options['extlnk_target'] == 'missing_self' ? ' selected' : '') . '>' . __('... Vorhandene target="" beibehalten und alle anderen im aktuellen Tab', $this->config['shortname']) . '</option>                                           
                    <option value="missing_blank" ' . ( $this->options['extlnk_target'] == 'missing_blank' ? ' selected' : '') . '>' . __('... Vorhandene target="" beibehalten und alle anderen in einem neuen Tab', $this->config['shortname']) . '</option>
                    
                </select>
            </div><br />';              
        
        // Formular: Regelung fuer Klassen            
        $output .=
            '<div>' . 
            '<strong>' . __('Bereits bestehende Klassen ...', $this->config['shortname']) . '</strong>:<br /> 
                <select id="extlnk_cssclass" name="extlnk_cssclass">
                    <option value="replace_class" ' . ( $this->options['extlnk_cssclass'] == 'replace_class' ? ' selected' : '') . '>' . __('... sollen ersetzt werden', $this->config['shortname']) . '</option>                                           
                    <option value="keep_class" ' . ( $this->options['extlnk_cssclass'] == 'keep_class' ? ' selected' : '') . '>' . __('... sollen beibehalten werden', $this->config['shortname']) . '</option>
                    <option value="extend_class" ' . ( $this->options['extlnk_cssclass'] == 'extend_class' ? ' selected' : '') . '>' . __('... sollen mit neuer Klasse erweitert werden', $this->config['shortname']) . '</option>
                </select>
            </div><br />';              

        // Formular: Regelung fuer Title-Attribut            
        $output .=
            '<div>' . 
            '<strong>' . __('Bereits bestehende Title-Attribute ...', $this->config['shortname']) . '</strong>:<br /> 
                <select id="extlnk_title" name="extlnk_title">
                    <option value="replace_title" ' . ( $this->options['extlnk_title'] == 'replace_title' ? ' selected' : '') . '>' . __('... sollen ersetzt werden', $this->config['shortname']) . '</option>                                           
                    <option value="keep_title" ' . ( $this->options['extlnk_title'] == 'keep_title' ? ' selected' : '') . '>' . __('... sollen beibehalten werden', $this->config['shortname']) . '</option>
                    <option value="new_title" ' . ( $this->options['extlnk_title'] == 'new_title' ? ' selected' : '') . '>' . __('... sollen beibehalten und bei Nicht-Vorhandenen erstellt werden', $this->config['shortname']) . '</option>
                    <option value="replace_agtitle" ' . ( $this->options['extlnk_title'] == 'replace_agtitle' ? ' selected' : '') . '>' . __('... auto-generierte Title-Attribute sollen ebenfalls ersetzt werden', $this->config['shortname']) . '</option>
                </select>
            </div><br />              
            <small>' . __('Hinweis:<br />Auto-generierte Titles werden beispielsweise von "Auto Affiliate Links" erstellt. Sollten Sie so ein Plugin verwenden, versuchen Sie es mit dem letzten Menüpunkt. Er ersetzt auch die automatisch erstellten Title-Attribute durch Ihre weiteren Vorgaben.', $this->config['shortname']) . '</small>
            <br /><br /><br />';
                      
        // Formular: externe oder interne CSS-Datei
        $output .= 
            '<div>'     
            . '<strong>' . __('CSS-Datei', $this->config['shortname']) . '</strong>:'
            . '<p>' . __('Wo sollen die Klassen-Einträge angelegt werden?', $this->config['shortname']) . '<br /></p>'
            . '<p>' . __('"Internes CSS" heißt, dass die Einträge automatisch generiert in den Head-Bereich der Wordpress-Seite geschrieben werden, während Sie mit "Externes CSS" die Klassen auch - beispielsweise in der CSS-Datei Ihres Themes - selbst anlegen können.', $this->config['shortname']) . '</p>'
            . ' <select id="extlnk_sourcecss" name="extlnk_sourcecss">
                    <option value="internal" ' . ( $this->options['extlnk_sourcecss'] == 'internal' ? ' selected' : '') . '>' . __('Internes CSS', $this->config['shortname']) . '</option>                                            
                    <option value="external" ' . ( $this->options['extlnk_sourcecss'] == 'external' ? ' selected' : '') . '>' . __('Externes CSS', $this->config['shortname']) . '</option>
                </select>'
            . '</div><br />';   
        $this->AddContentMain( __('Globale Einstellungen', $this->config['shortname']), $output, 1 );    //Zahl+1 hochsetzen, wenn neuer Eintrag


        // Formular: nofollow und Whitelist
        $output =
            '<div>'     
            . '<h4>' . __('Zur "Whitelist" hinzufügen', $this->config['shortname']) . ':</h4>'
            . '<p>' . __('Einträge in dieser Liste werden bei der Erstellung zur Kennzeichnung von externen Links vollständig ignoriert (alle Attribute des Original-Links werden unverändert ausgegeben).<br />Die Liste hat die höchste Priorität. Alle folgenden Einstellungen finden für hier eingetragene (Teil-)Links keine Anwendung mehr.<br />Sie können eine vollständige URL, aber auch Teile davon eintragen. Somit werden auch Subdomains, Unterseiten, oder abweichende Top-Level-Domains ausgeschlossen.<br />Eingabe: Ein Eintrag pro Zeile.', $this->config['shortname'])
            . '<textarea name="extlnk_whitelist" id="extlnk_whitelist" cols="100%" rows="2" >' . $this->convert2HTML('extlnk_whitelist') . '</textarea>
            </div><br />
            <small>' . __('Hinweis:<br />Läuft Ihr Blog auf einer Subdomain (http://blogname.Domainname.tld), sollten Sie den "http://blogname."-Teil aus dem Standardeintrag entfernen.', $this->config['shortname']) . '</small>
            <br /><br /><br />';            
        $output .=
            '<div>'         
            . '<h4>' . __('"nofollow"-Attribut hinzufügen', $this->config['shortname']) . ':</h4>'
            . '<p>' . __('Enthält eine URL eine der folgenden Ausdrücke, wird dem Link ein <em><a href="http://en.wikipedia.org/wiki/Nofollow">rel="nofollow"</a></em>-Attribut hinzugefügt. Verwenden Sie einen Ausdruck pro Zeile. Es wird in der gesamten URL nach dem Ausdruck gesucht, so dass <code>wp-admin</code> auch einen Treffer beispielsweise bei <code>http://testblog.com/<strong>wp-admin</strong>/options-general.php</code> findet.', $this->config['shortname']) . '<br /><br /><small>' . __('Beispiel: Wollen Sie ein "nofollow" an alle Wikipedia-Links einfügen, dann schreiben Sie <em>wikipedia.org</em> in das folgende Textfeld. Das setzt ein "nofollow" an alle Links, inklusive der Subdomänen wie bspw. <em>de.wikipedia.org</em>, <em>fr.wikipedia.org</em>, usw. Nebenbei bemerkt, <a href="http://en.wikipedia.org/wiki/Wikipedia:Wikipedia_Signpost/2007-01-22/Nofollow">Wikipedia fügt das "nofollow"-Attribut an alle externen Links ein</a>, daher ist wikipedia als Defaultwert schon in der Liste neben dem Admin-Teil Ihres Blogs, so wie der Login-Seite, eingetragen.', $this->config['shortname']) . '</small>'
            . '<textarea name="extlnk_nofollow" id="extlnk_nofollow" cols="100%" rows="2" >' . $this->convert2HTML('extlnk_nofollow') . '</textarea>'
            . '</div><br />';
        $this->AddContentMain( __('Whitelist und "nofollow"-Attribut', $this->config['shortname']), $output, 2 );    //Zahl+1 hochsetzen, wenn neuer Eintrag


        // Formular: Standard-Externe Links
        $showIcon = '';
        $imgerror = 0;
        if ($this->convert2HTML("extlnk_standardicontype") == 'Image') {
            if ( is_file(plugin_dir_path(  __FILE__ ) . 'icons/' . $this->convert2HTML('extlnk_standardicon')) ) { 
                 $showIconIMG = plugins_url( 'icons/' . $this->convert2HTML('extlnk_standardicon') , __FILE__ );
            } else {
                 $imgerror = 1;                                                                                             // Fehlergrafik 
            }
        } else {
            if ( in_array($this->convert2HTML('extlnk_standardicon'), $this->options['extlnk_base64iconsnames']) ) {
                $key = array_search($this->convert2HTML('extlnk_standardicon'), $this->options['extlnk_base64iconsnames']); // Index fuer values-Array 
                if (!empty($this->options['extlnk_base64iconsvalues'][$key])) {                                             // wenn der nicht leer ist
                    $showIconIMG = home_url() . '/?resource=' . $this->convert2HTML('extlnk_standardicon');                 // dann Grafik anzeigen
                } else {
                    $imgerror = 1;                                                                                          // Falls nicht dann Fehlergrafik                     
                }
            } else {
                $imgerror = 1;                                                                                              // Fehlergrafik                     
            }
        }
        if($imgerror == 1) {
            $showIconIMG = plugins_url( 'images/noimg.png', __FILE__ );             
        }
        $showIcon = '<img src="' . $showIconIMG . '" alt="" width="12" height="12" />';

        $output = 
            '<div>'     
            . '<p>' . __('Es gibt externe Standard-URLs und solche externen URLs, die Sie speziell über eine definierte URL auswählen können (nächster Menüpunkt).<br /><br />Wenn nur ganz spezielle URLs gekennzeichnet werden sollen, dann müssen Sie die folgende Einstellung auf "Nein" setzen. Andernfalls werden alle externen Links (mit Ausnahme der Einträge der Whitelist) gekennzeichnet. Ein gemeinsames Icon für Standardlinks können Sie hier ebenso zuordnen, wie ein Standard-Title-Attribut und eine Standard-Klasse.', $this->config['shortname']) . '</p>'
            . '<div style="float:left;"><br /><strong>' . __('Sollen Standard-Links auch gekennzeichnet werden?', $this->config['shortname']) . '</strong><br />
                    <select name="extlnk_standard" id="extlnk_standard" style="width:90px; padding: 0 0 0 10px; min-height:38px;">
                        <option style="width:60px" value="1"' . ($this->convert2HTML("extlnk_standard")=='1'?' selected':'') . '>' . __('Ja', $this->config['shortname']) . '</option>
                        <option value="0"' . ($this->convert2HTML("extlnk_standard")=='0'?' selected':'') . '>' . __('Nein', $this->config['shortname']) . '</option>
                    </select>
                </div>

                <div style="float:left; width:99%; margin-top:20px;"><strong>' . __('Title-Attribut', $this->config['shortname']) . ':</strong><br />                                   
                    <input name="extlnk_standardhreftitle" type="text" id="extlnk_standardhreftitle" value="' . $this->convert2HTML('extlnk_standardhreftitle') . '" size="15" />
                </div>
                <div class="clear"></div>               

                <div style="float:left; width:50%; min-width:278px; padding:5px 5px 5px 0; margin: 0 10px 0 0 ;"><strong>' . __('CSS-Klasse', $this->config['shortname']) . ':</strong><br />
                    <input name="extlnk_standardcssstrings" type="text" id="extlnk_standardcssstrings" value="' . $this->convert2HTML('extlnk_standardcssstrings') . '" size="15" />
                </div>
                <div style="float:left; padding:5px 5px 5px 0;"><strong>' . __('Icontyp', $this->config['shortname']) . ':</strong><br />
                    <select name="extlnk_standardicontype" id="extlnk_standardicontype" style="width:90px; min-height:38px;">
                        <option style="width:60px" value="Image"' . ($this->convert2HTML("extlnk_standardicontype")=='Image'?' selected':'') . '>' . __('Image', $this->config['shortname']) . '</option>
                        <option value="Base64"' . ($this->convert2HTML("extlnk_standardicontype")=='Base64'?' selected':'') . '>' . __('Base64', $this->config['shortname']) . '</option>
                    </select>
                </div>
                <div style="float:left; width:29%; min-width:160px; padding:5px 5px 5px 0;"><strong>' . __('Icon', $this->config['shortname']) . ':</strong><div style="float:right;">' . $showIcon . '</div><br />
                        <input name="extlnk_standardicon" type="text" id="extlnk_standardicon" value="' . $this->convert2HTML('extlnk_standardicon') . '" size="15" />
                </div>'
            . '<div class="clear"></div>'

            . '<small>' . sprintf( __('Hinweis:<br />Das Icon ist wahlweise als Bilddatei im Unterverzeichnis %s zu hinterlegen, oder aber man kann dieses auch Base64 codieren und als Text direkt im Script hinterlegen. (Online und kostenlos kann man Icons beispielsweise unter <a href="https://www.base64-image.de/" target="_blank">https://www.base64-image.de/</a> zu Base64 konvertieren und das Ergebnis in Form von ASCII-Zeichen im übernächsten Schritt "Base64 Icons" eintragen.)<br />Der Vorteil mit Base64 liegt darin, dass weitere URL-Aufrufe um die Icons nachzuladen entfallen und die Seite schneller geladen wird und sich darüber hinaus auch die Anzahl der Seitenzugriffe verringern. Da die Icons klein sind, sollte man Base64 vorziehen.<br />Wenn Sie "Externes CSS" unter "Globale Einstellungen" ausgewählt haben, müssen Sie in Ihrer CSS-Datei den Zugriff entsprechend setzen. (Beispiel: %s)<br />Hier rot hervorgehoben ist die .class, so wie der Dateiname der zu verwendeten Base64-Grafik. Alle generierten Base64-Grafiken können Sie unter "Base64 Icons" eintragen und/oder auswählen.<br /><br />Das Icon sollte bei einer normalen Schriftgröße ein Format von 12x12 Pixeln haben.', $this->config['shortname']), /*Fill->*/ ('"<code style="font-size: 1em;">' . plugins_url('icons/', __FILE__) . '</code>"'), ('<code style="font-size: 1em;"><span style="color:red;">.extlnk_external</span> { background:url("' . home_url() . '/?resource=<span style="color:red;">standard.png</span>") no-repeat 100% 50%; padding: 8px 15px 0 0; margin: 0 2px 0 0;}</code>') /*<-Fill*/ )               
            . '<br /><br />'
            . __('Im Title-Attribut können Platzhalter verwendet werden. Folgende Standard-Platzhalter stehen zur Verfügung.<br />Sie können aber unter "Eigene Platzhalter" selbst definierte Platzhalter erstellen.<br />Achten Sie darauf, dass die Platzhalter im "Title-Attribut" in Großbuchstaben geschrieben sein müssen, sonst werden sie ignoriert.', $this->config['shortname'])         
            . '<br /><br />'
            . '<table cellpadding="2">'
            . '<tr>'
            . '  <td valign="top"><strong>%TITLE%</strong></td>'
            . '  <td valign="top">=</td>'
            . '  <td valign="top">' . __('Der Name des Links (bspw. <a href="#">Ich bin der Titel</a>)', $this->config['shortname']) . '</td>'            
            . '</tr>'
            . '<tr>'
            . '  <td valign="top"><strong>%URL%</strong></td>'
            . '  <td valign="top">=</td>'
            . '  <td valign="top">' . __('Die gesamte URL ohne http(s), aber mit www und Übergabeparametern (bspw. <em>www.bool.de/index.php?a=1&b=2 usw.</em>)', $this->config['shortname']) . '</td>'
            . '</tr>'
            . '<tr>'
            . '  <td valign="top"><strong>%URL2%</strong></td>'
            . '  <td valign="top">=</td>'
            . '  <td valign="top">' . __('Der Name der URL ohne www und TLD (bspw. <em>wordpress</em>)', $this->config['shortname']) . '</td>'
            . '</tr>'
            . '<tr>'
            . '  <td valign="top"><strong>%URL3%</strong></td>'
            . '  <td valign="top">=</td>'
            . '  <td valign="top">' . __('Die gesamte URL ohne http(s) und www, aber mit Übergabeparametern (bspw. <em>bool.de/index.php?a=1&b=2 usw.</em>)', $this->config['shortname']) . '</td>'
            . '</tr>'
            . '<tr>'
            . '  <td valign="top"><strong>%URL4%</strong></td>'
            . '  <td valign="top">=</td>'
            . '  <td valign="top">' . __('Die gesamte URL mit http(s), www und Übergabeparametern (bspw. <em>https://www.bool.de/index.php?a=1&b=2 usw.</em>)', $this->config['shortname']) . '</td>'
            . '</tr>'
            . '<tr>'
            . '  <td valign="top"><strong>%DAY%</strong></td>'
            . '  <td valign="top">=</td>'
            . '  <td valign="top">' . __('Tag', $this->config['shortname']) . '</td>'
            . '</tr>'
            . '<tr>'
            . '  <td valign="top"><strong>%MONTH%</strong></td>'
            . '  <td valign="top">=</td>'
            . '  <td valign="top">' . __('Monat', $this->config['shortname']) . '</td>'
            . '</tr>'
            . '<tr>'
            . '  <td valign="top"><strong>%YEAR%</strong></td>'
            . '  <td valign="top">=</td>'
            . '  <td valign="top">' . __('Jahr', $this->config['shortname']) . '</td>'
            . '</tr>'
            . '</table>'
            . '</small>'
            . '</div><br />';   
        $this->AddContentMain( __('Externe Standard-URLs', $this->config['shortname']), $output, 3 );    //Zahl+1 hochsetzen, wenn neuer Eintrag


        // Formular: Externe URLs
        $outputloop = '';
            
        // Link-Optionen
        // Hole vorhandnene Daten -> entweder die gespeicherten, oder optionsDefault
        $tmpSearchStringArray = $this->convert2HTML('extlnk_searchstrings');
        $tmpCssArray          = $this->convert2HTML('extlnk_cssstrings');
        $tmphreftitleArray    = $this->convert2HTML('extlnk_hreftitle');
        $tmpiconArray         = $this->convert2HTML('extlnk_icon');
        $tmpiconTypeArray     = $this->convert2HTML('extlnk_icontype');
        $tmpTypeArray         = $this->convert2HTML('extlnk_types');
        // 5 Leereintraege an das Ende setzen fuer Neueingaben
        $tmpTypeArray[] = ''; $tmpSearchStringArray[] = ''; $tmpCssArray[] = ''; $tmphreftitleArray[] = ''; $tmpiconTypeArray[] = ''; $tmpiconArray[] = '';
        $tmpTypeArray[] = ''; $tmpSearchStringArray[] = ''; $tmpCssArray[] = ''; $tmphreftitleArray[] = ''; $tmpiconTypeArray[] = ''; $tmpiconArray[] = '';
        $tmpTypeArray[] = ''; $tmpSearchStringArray[] = ''; $tmpCssArray[] = ''; $tmphreftitleArray[] = ''; $tmpiconTypeArray[] = ''; $tmpiconArray[] = '';
        $tmpTypeArray[] = ''; $tmpSearchStringArray[] = ''; $tmpCssArray[] = ''; $tmphreftitleArray[] = ''; $tmpiconTypeArray[] = ''; $tmpiconArray[] = '';
        $tmpTypeArray[] = ''; $tmpSearchStringArray[] = ''; $tmpCssArray[] = ''; $tmphreftitleArray[] = ''; $tmpiconTypeArray[] = ''; $tmpiconArray[] = '';

        // Wir generieren die Werte fuer die Ausgabe aus den Arrays
        $loopCount = 0;
        foreach($tmpSearchStringArray as $loopVar) {
            if ($tabflag==0) {
                $farbwahl = $bgcolor1;
                $tabflag = 1;
            } else {
                $farbwahl = $bgcolor2;
                $tabflag = 0;
            }
            
            $showIcon = '';
            if( !empty($loopVar)) {
                $imgerror = 0;             
                if ($tmpiconTypeArray[$loopCount] == 'Image') {
                    if ( is_file(plugin_dir_path(  __FILE__ ) . 'icons/' . $tmpiconArray[$loopCount]) ) { 
                        $showIconIMG = plugins_url( 'icons/' . $tmpiconArray[$loopCount] , __FILE__ );
                    } else {
                        $imgerror = 1;                                                                                      // Fehlergrafik
                    }
                } else {
                    if ( in_array($tmpiconArray[$loopCount], $this->options['extlnk_base64iconsnames']) ) {
                        $key = array_search($tmpiconArray[$loopCount], $this->options['extlnk_base64iconsnames']);          // Index fuer values-Array
                        if (!empty($this->options['extlnk_base64iconsvalues'][$key])) {                                     // wenn der nicht leer ist            
                            $showIconIMG = home_url() . '/?resource=' . $tmpiconArray[$loopCount];                          // dann Grafik anzeigen
                        } else {
                            $imgerror = 1;                                                                                  // Falls nicht, dann Fehlergrafik                          
                        }                            
                    } else {
                        $imgerror = 1;                                                                                      // Fehlergrafik                      
                    }
                }
                
                if($imgerror == 1) {
                    $showIconIMG = plugins_url( 'images/noimg.png', __FILE__ );    
                }                
                $showIcon = '<img src="' . $showIconIMG . '" alt="" width="12" height="12" />';
            }               
            
            $outputloop .= '
                <div style="background: ' . $farbwahl . ' border: 1px solid #DFDFDF; margin: 0 0 10px 0;">
                
                    <div style="float:left; width:7%;">
                        <div style="padding:5px;"><strong>' . ($loopCount + 1) . '.</strong></div>              
                    </div>

                    <div style="float:left; width:92%;">
                    
                        <div class="more" id="more' . $loopCount . '" style="width:8%; float:right; margin:16px 5px 0 0; padding:5px;">
                          <div style="float:right">
                              <img src="' . plugins_url('images/unfold.png', __FILE__) . '" alt="' . __('aufklappen', $this->config['shortname']) . '" />
                          </div>
                          <div style="float:right">
                              ' . $showIcon . '
                          </div>    
                        </div>              

                        <div style="float:left; padding:5px;"><strong>' . __('Linktyp', $this->config['shortname']) . ':</strong><br />     
                            <select name="extlnk_types[]" id="extlnk_types[]" class="extlnk_types">
                                <option style="width:100px" value="External Link"' . ($tmpTypeArray[$loopCount]=='External Link'?' selected':'') . '>' . __('Externer Link', $this->config['shortname']) . '</option>
                                <option value="File Extension"' . ($tmpTypeArray[$loopCount]=='File Extension'?' selected':'') . '>' . __('Dateiendung', $this->config['shortname']) . '</option>
                                <option value="Protocol"' . ($tmpTypeArray[$loopCount]=='Protocol'?' selected':'') . '>' . __('Protokoll', $this->config['shortname']) . '</option>                             
                            </select>
                        </div>

                        <div style="width:59%; min-width:200px; float:left; margin:0 0 0 0; padding:5px;"><strong>' . __('URL', $this->config['shortname']) . ':</strong><br />                 
                            <input name="extlnk_searchstrings[]" type="text" id="extlnk_searchstrings[]" class="extlnk_searchstrings" value="' . $loopVar . '" style="" size="20" />
                        </div>

                        <div class="clear"></div>

                        <div id="unfold' . $loopCount . '" class="unfold" style="display:none">

                            <div style="float:left; width:100%; padding:5px 12px 5px 5px;"><strong>' . __('Title-Attribut', $this->config['shortname']) . ':</strong><br />                                 
                                <input name="extlnk_hreftitle[]" type="text" id="extlnk_hreftitle[]" value="' . $tmphreftitleArray[$loopCount] . '" size="15" />
                            </div>
                            <div class="clear"></div>               

                            <div style="float:left; min-width:230px; padding:5px 5px 5px 5px; margin: 0 10px 0 0;"><strong>' . __('CSS-Klasse', $this->config['shortname']) . ':</strong><br />
                                <input name="extlnk_cssstrings[]" type="text" id="extlnk_cssstrings[]" value="' . $tmpCssArray[$loopCount] . '" size="15" style="" />
                            </div>
                            <div style="float:left; padding:5px 5px 15px 5px;"><strong>' . __('Icontyp', $this->config['shortname']) . ':</strong><br />
                                <select name="extlnk_icontype[]" id="extlnk_icontype[]" style="width:90px; min-height:38px;">
                                    <option style="width:60px" value="Image"' . ($tmpiconTypeArray[$loopCount]=='Image'?' selected':'') . '>' . __('Image', $this->config['shortname']) . '</option>
                                    <option value="Base64"' . ($tmpiconTypeArray[$loopCount]=='Base64'?' selected':'') . '>' . __('Base64', $this->config['shortname']) . '</option>
                                </select>
                            </div>
                            <div style="float:left; min-width:160px; padding:5px 5px 15px 5px;"><strong>' . __('Icon', $this->config['shortname']) . ':</strong><br />
                                <input name="extlnk_icon[]" type="text" id="extlnk_icon[]" value="' . $tmpiconArray[$loopCount] . '" size="15" />
                            </div>
                        </div>                  

                    </div>              
                    <div class="clear"></div>
                </div>';
            $loopCount++;
        }       

        // Ausgabe der generierten Daten ...
        $output = 
            '<div>'
            . '<p>' . sprintf( __('Sie können auswählen zwischen "Externer Link", "Dateiendung", oder "Protokoll".<br /><br />Mit "Externer Link" können Sie eine (Teil-)URL eintragen, der dann eine bestimmte Klasse, so wie ein bestimmtes Icon und ein spezielles Title-Attribut zugewiesen werden kann.<br />All diese Einstellungen können Sie hier selbst festlegen.<br /><br />Mit "Dateiendung" können Sie beispielsweise PDF-Dateien, oder gepackte Dateiformate besonders kennzeichnen. Diese können auch mit einem "|" in Gruppen zusammengefasst werden.<br /><br />Mit dem Typ "Protokoll" legen Sie alle vom Anker-Attribut abweichenden Protkolle wie http und https fest. Zum Beispiel wäre mit abweichenden Protokollen "mailto:", "ftp:", "file:", "news:", usw. gemeint.<br /><br />Für Icon, Icontyp so wie Title-Attribut gelten die gleichen Regeln wie für die externen Standard-Links aus dem vorherigen Feld.<br /><br />Das Vorschau-Icon wird erst nach dem Speichern aktualisiert. Sollte an dieser Stelle ein %s erscheinen, ist entweder noch kein Icon zugewiesen, oder ein Fehler in Verbindung mit dem Icon ist aufgetreten.', $this->config['shortname']), /*Fill->*/'<img src="' . plugins_url('images/noimg.png', __FILE__) . '" width="12" height="12" />'/*<-Fill*/ ) . '</p>'
            . '<br /><small>' . sprintf( __('Hinweise und mögliche Fehlerquellen:<br />Iconname korrekt geschrieben? Icon befindet sich im richtigen Ordner?<br />Ein Beispieleintrag in einer externen CSS-Datei mit einem Image würde beispielsweise so aussehen: %s.<br />Verwenden Sie internes CSS müssen die Icons im Verzeichnis %s liegen.)<br />Bei Base64-Auswahl schon das entsprechende Icon angelegt? Möchten Sie eine externe CSS-Datei verwenden mit Base64, dann würde ein Beispieleintrag so aussehen: %s Hier rot hervorgehoben ist die .class, so wie der Dateiname der zu verwendeten Base64-Grafik. Alle generierten Base64-Grafiken können Sie unter "Base64 Icons" eintragen und/oder auswählen.', $this->config['shortname']), /*Fill->*/'<br /><code style="font-size: 1em;">.classname { background:url("' . plugins_url('icons/', __FILE__) . 'iconname.png") no-repeat 100% 50%; padding:11px 15px 0 0; margin:0 2px 0 0;}</code>', '<code style="font-size: 1em;">' . plugins_url('icons/', __FILE__) . '</code>', ('<br /><code style="font-size: 1em;"><span style="color:red;">.classname</span> { background:url("' . home_url() . '/?resource=<span style="color:red;">iconname.png</span>") no-repeat 100% 50%; padding: 8px 15px 0 0; margin: 0 2px 0 0;}</code>')/*<-Fill*/ ) . '</small>'            		
            . '<br /><br /><br />' . $outputloop
            . '<small>' . __('Hinweis:<br />Es sind immer fünf leere Eingabefelder vorhanden. Wenn Sie das letzte der fünf ausfüllen, speichern Sie Ihre Eingabe und es erscheinen fünf neue Felder.', $this->config['shortname']) . '</small>'
            . '</div><br />';   
        $this->AddContentMain( __('Externe URLs', $this->config['shortname']), $output, 4 );    //Zahl+1 hochsetzen, wenn neuer Eintrag

        
        // Formular: Base64-Icons 
        $outputloop = '';
            
        // Optionen zusammenstellen fuer Base64-Icons
        // Hole Optionen
        $tmpBase64NameArray = $this->convert2HTML('extlnk_base64iconsnames');
        $tmpBase64ValueArray = $this->convert2HTML('extlnk_base64iconsvalues');         

        # Addiere ein paar leere Eingabevalues am Ende
        $tmpBase64NameArray[] = ''; $tmpBase64ValueArray[] = ''; 
        $tmpBase64NameArray[] = ''; $tmpBase64ValueArray[] = ''; 
        $tmpBase64NameArray[] = ''; $tmpBase64ValueArray[] = ''; 
        $tmpBase64NameArray[] = ''; $tmpBase64ValueArray[] = ''; 
        $tmpBase64NameArray[] = ''; $tmpBase64ValueArray[] = '';                                                                    
        // Schleife durch die Werte
        $loopCount = 0; 
        foreach($tmpBase64NameArray as $loopVar) {
            if ($tabflag==0) {
                $farbwahl = $bgcolor1;
                $tabflag = 1;
            } else {
                $farbwahl = $bgcolor2;
                $tabflag = 0;
            }       
            
            $showBase64Icon = '';
            if( !empty($loopVar)) {
                    if (!empty($this->options['extlnk_base64iconsvalues'][$loopCount])) {
                        $showIconIMG = home_url() . '/?resource=' . $loopVar;
                    } else {
                        $showIconIMG = plugins_url( 'images/noimg.png', __FILE__ );                     
                    }             
                $showBase64Icon = '<img src="' . $showIconIMG . '" alt="" width="12" height="12" />';             
            }
            
            $outputloop .= '
            <tr valign="center"> 
                <th style="border: 1px solid #DFDFDF; border-right:none; width:7%; background: ' . $farbwahl . '" align=right scope="row">' . ($loopCount + 1) . '.&nbsp;&nbsp;</th>
                <td style="border: 1px solid #DFDFDF; border-left: none; border-right:none; width:30%; min-width:160px; background: ' . $farbwahl . '"><input name="extlnk_base64iconsnames[]" type="text" id=extlnk_base64iconsnames[]" value="' . $loopVar . '" size="20" /></td>
                <td style="border: 1px solid #DFDFDF; border-left: none; border-right:none; width:59%; min-width:320px; background: ' . $farbwahl . '"><input name="extlnk_base64iconsvalues[]" type="text" id="extlnk_base64iconsvalues[]" value="' . $tmpBase64ValueArray[$loopCount] . '" size="15" /></td>
                <td style="border: 1px solid #DFDFDF; border-left:none; width:3%; min-width:16px; background: ' . $farbwahl . '">' . $showBase64Icon . '</td>
            </tr>
            <tr style="height:10px;">
            </tr>';
            $loopCount++;
        }       

        $output =
            '<div>'         
            . '<p>' . sprintf( __('Hier können Sie eigene Base64-Icons eintragen. Der hier eingetragene Dateiname wird dann als Icon-Name unter "Externe Standard-URLs" und "Externe URLs" verwendet. Als "Icontyp" muss dann auch "Base64" ausgewählt werden.<br />Sie können online und kostenlos beispielsweise bei %s Icons konvertieren und das Ergebnis dann hier eintragen.<br /><br />Das Vorschau-Icon wird erst nach dem Speichern aktualisiert. Sollte an dieser Stelle ein %s erscheinen, ist ein Fehler in Verbindung mit dem Icon aufgetreten. (Wurde der ASCII-Text richtig in das Feld kopiert? Den Teil "%s" benötigen wir nicht. Nur der Textteil beginnend ab dem Komma.)', $this->config['shortname']), /*Fill->*/'<a href="https://www.base64-image.de/" target="_blank">https://www.base64-image.de/</a>', '<img src="' . plugins_url('images/noimg.png', __FILE__) . '" width="12" height="12" />', 'data:image/png;base64<span style="color:red; font-weight:bold;">,</span>'/*<-Fill*/ ) . '</p>'          
            . '<table width="100%" cellspacing="0" cellpadding="5" class="editform">
                <tr valign="center"> 
                    <th scope="col">&nbsp;</th>
                    <th style="text-align: left;" scope="col">' . __('Dateiname', $this->config['shortname']) . '</th> 
                    <th style="text-align: left;" scope="col">' . __('Base64-Code', $this->config['shortname']) . '</th>
                    <th style="text-align: left;" scope="col"></th>                 
                </tr>' . 
                    $outputloop
            . '</table>'
            . '<small>' . __('Hinweis:<br />Es sind immer fünf leere Eingabefelder vorhanden. Wenn Sie das letzte der fünf ausfüllen, speichern Sie Ihre Eingabe und es erscheinen fünf neue Felder.', $this->config['shortname']) . '</small>'         
            . '</div><br />';       
        $this->AddContentMain( __('Base64 Icons', $this->config['shortname']), $output, 5 );    //Zahl+1 hochsetzen, wenn neuer Eintrag


        // Formular: Globale Klassenattribute
        $output = 
            '<div>'
            . '<p>' . __('Hier können globale Klassenattribute eingestellt werden, beispielsweise die Position des Icons nach dem Text. Als Vorgabe steht es beispielsweise mit der folgenden Einstellung ein klein wenig höher.', $this->config['shortname']) . '</p>'     
            . ' <div style="float:left; width:100%;">                                   
                    <input name="extlnk_cssclassstyle" type="text" id="extlnk_cssclassstyle" value="' . $this->convert2HTML('extlnk_cssclassstyle') . '" size="15" />
                </div>
                <div class="clear"></div>' 
            . '</div><br />';
        $this->AddContentMain( __('Globale Klassenattribute', $this->config['shortname']), $output, 6 );    //Zahl+1 hochsetzen, wenn neuer Eintrag
    
            
        // Formular: Platzhalter 
        $outputloop = '';
            
        // Optionen zusammenstellen fuer Platzhalter
        // Hole Platzhalter
        $tmpPlaceholderNameArray   = $this->convert2HTML('extlnk_placeholdernames');
        $tmpPlaceholderValuesArray = $this->convert2HTML('extlnk_placeholdervalues');         

        # Addiere ein paar leere Eingabevalues am Ende
        $tmpPlaceholderNameArray[] = ''; $tmpPlaceholderValuesArray[] = ''; 
        $tmpPlaceholderNameArray[] = ''; $tmpPlaceholderValuesArray[] = ''; 
        $tmpPlaceholderNameArray[] = ''; $tmpPlaceholderValuesArray[] = ''; 
        $tmpPlaceholderNameArray[] = ''; $tmpPlaceholderValuesArray[] = ''; 
        $tmpPlaceholderNameArray[] = ''; $tmpPlaceholderValuesArray[] = '';                        
        // Schleife durch die Werte
        $loopCount = 0; 
        foreach($tmpPlaceholderNameArray as $loopVar) {
            if ($tabflag==0) {
                $farbwahl = $bgcolor1;
                $tabflag = 1;
            } else {
                $farbwahl = $bgcolor2;
                $tabflag = 0;
            }       
            
            $outputloop .= '
            <tr valign="center"> 
                <th style="border: 1px solid #DFDFDF; border-right:none; width:7%; background: ' . $farbwahl . '" align=right scope="row">' . ($loopCount + 1) . '.&nbsp;&nbsp;</th>
                <td style="border: 1px solid #DFDFDF; border-left: none; border-right:none; width:30%; min-width:160px; background: ' . $farbwahl . '"><input name="extlnk_placeholdernames[]" type="text" id=extlnk_placeholdernames[]" value="' . $loopVar . '" size="20" /></td>
                <td style="border: 1px solid #DFDFDF; border-left: none; border-right:none; width:59%; min-width:320px; background: ' . $farbwahl . '"><input name="extlnk_placeholdervalues[]" type="text" id="extlnk_placeholdervalues[]" value="' . $tmpPlaceholderValuesArray[$loopCount] . '" size="15" /></td>
            </tr>
            <tr style="height:10px;">
            </tr>';
            $loopCount++;
        }       

        $output =
            '<div>'         
            . '<p>' . sprintf( __('Hier können Sie eigene Platzhalter für die Title-Attribute anlegen.<br />Diese Platzhalter werden dann durch die zugewiesenen Werte ersetzt.<br /><br />Regeln für Platzhalter:<br />Platzhalter beginnen und enden mit einem %% (bspw. %s).<br />Sollten Sie die %%-Zeichen vergessen, werden sie automatisch beim Speichern gesetzt.<br />Platzhalter werden immer in Grossbuchstaben geschrieben. Auch hier erfolgt im Fehlerfall eine Autokorrektur.', $this->config['shortname']), /*Fill->*/'<strong>%TITLE%</strong>'/*<-Fill*/ ) . '</p>'            
            . '<table width="100%" cellspacing="0" cellpadding="5" class="editform">
                <tr valign="center"> 
                    <th scope="col">&nbsp;</th>
                    <th style="text-align: left;" scope="col">' . __('Platzhalter ...', $this->config['shortname']) . '</th> 
                    <th style="text-align: left;" scope="col">' . __('... wird ersetzt durch', $this->config['shortname']) . '</th>
                </tr>' . 
                    $outputloop
            . '</table>'
            . '<small>' . __('Hinweis:<br />Es sind immer fünf leere Eingabefelder vorhanden. Wenn Sie das letzte der fünf ausfüllen, speichern Sie Ihre Eingabe und es erscheinen fünf neue Felder.', $this->config['shortname']) . '</small>'         
            . '</div><br />';       
        $this->AddContentMain( __('Eigene Platzhalter', $this->config['shortname']), $output, 7 );    //Zahl+1 hochsetzen, wenn neuer Eintrag           


        // Formular: Sonstige Einstellungen
        $output = ''; 
        //$output =
        //    '<div>'               
        //    . '<h4>' . __('Blog URLs (Ihre eigenen URLs)', $this->config['shortname']) . '</h4>'
        //    . '<p>' . __('Hier können Sie eine oder mehrere Ihrer Blog-URLs eintragen. Verwenden Sie eine URL pro Zeile. Links, die auf diese URLs basieren, werden als Wordpress-interne Links betrachtet. Alle Eingaben nach der ', $this->config['shortname']) 
        //    .  ' <a href="http://en.wikipedia.org/wiki/Top-level_domain">' 
        //    . __('tld', $this->config['shortname'])
        //    . '</a> '
        //    . __('(bspw. <em>xxx</em> in <em>http://www.test.google.com/xxx</em>) werden entfernt.<br />Ihre Blog-URL lautet: ', $this->config['shortname'])
        //    . '<em>' . get_bloginfo('url') . '</em>'
        //    . '<br />' . __('In der Regel muss hier nichts geändert oder erweitert werden. Sollten Sie aber Subdomains für Ihren Blog verwenden, können Sie diese hier eintragen. Ansonsten ist das Verhalten dieser Liste mit der der Whitelist identisch.', $this->config['shortname'])
        //    . '<textarea name="extlnk_blogurls" id="extlnk_blogurls" cols="100%" rows="2" >' . $this->convert2HTML('extlnk_blogurls') . '</textarea>'
        //    . '</div><br />';

        $output .=
              '<h4>' . __('Ablauf-Priorität setzen', $this->config['shortname']) . ':</h4>
               <div style="float:left; width:15%;">
                    <input name="extlnk_hookprio" type="text" id="extlnk_hookprio" value="' . $this->convert2HTML('extlnk_hookprio') . '" size="15" />
               </div>
			   <div class="clear"></div><br />'
            . '<small>' . sprintf( __('Hinweis:<br />Wordpress verarbeitet mehrere Plugins unter Zuhilfenahme einer numerischen Prioritätenliste. 10 ist der Standardwert, der in der Regel auch ausreichend ist. Voreingestellt sind 20. Sollten vor %s oder danach ablaufende Plugins Probleme verursachen, können Sie hier einen anderen höheren oder niedrigeren Wert ausprobieren.', $this->config['shortname']), /*Fill->*/$this->config['name']/*<-Fill*/ ) . '</small>' 
            . '<br /><br />'; 
        
        $output .=
              '<hr class="hrline">'         
            . '<div>'               
            . '<h4>' . __('CSS-Klasse auch in Images anwenden (experimentell)' , $this->config['shortname']) . '</h4>
               <ul style="list-style: none; padding-top:10px;">
                <li>
                    <input name="extlnk_toimages" type="checkbox" id="extlnk_toimages" value="1" ' . ($this->convert2HTML('extlnk_toimages')=='1'?'checked="checked"':'') . ' /> 
                    <label for="extlnk_toimages">' . __('CSS-Klasse auch in Images anwenden (<em>&lt;img&gt;</em>-Attribut zwischen den <em>&lt;a&gt;</em>-Attributen)', $this->config['shortname']) . '</label>        
                    <div style="padding-left: 20px;"><br /><small>' . __('Hinweis: Der gesamte Teil innerhalb der roten Linien ist noch experimentell. Sollten Fehler oder Probleme auftreten, so wäre eine kurze Info hilfreich.', $this->config['shortname']) . ' </small></div>
                </li>
               </ul>
             </div>
            <br />
            <div>            
            <h4>' . __('CSS-Klassennamen-Erweiterung:' , $this->config['shortname']) . '</h4>
                <div style="padding-left: 20px; float:left; width:20%;">            
                    <input name="extlnk_cssimgextension" type="text" id="extlnk_cssimgextension" value="' . $this->convert2HTML('extlnk_cssimgextension') . '" size="15" />
                </div>
                <div class="clear"></div>
                
                    <div style="padding-left: 20px;"><br /><small>' . sprintf( __('Hinweis:<br />Die für die Textlinks angelegten Klassennamen verwenden wir auch hier, ergänzen die Klasse aber mit einer weiteren, die den gleichen Namen, aber mit der Erweiterung ergänzt wird, bspw. %s.', $this->config['shortname']), /*Fill->*/'<em>extlnk_external<span style="color:red;">' . $this->options['extlnk_cssimgextension'] . '</span></em>'/*<-Fill*/ ) . '</small></div>                    
            <br />
           <div>            
            <h4>' . __('Klassenattribute:' , $this->config['shortname']) . '</h4>           
                <div style="padding-left: 20px; float:left; width:100%;">                                   
                    <input name="extlnk_cssclassstyleimg" type="text" id="extlnk_cssclassstyleimg" value="' . $this->convert2HTML('extlnk_cssclassstyleimg') . '" size="15" />
                </div>
                <div class="clear"></div>                
                    <div style="padding-left: 20px;"><br /><small>' . __('Hier können Klassenattribute eingestellt werden, beispielsweise die Position des Icons. Als Vorgabe befindet sich das zur externen URL passende Icon rechts unten neben dem Image.<br /><br />Der Aufbau ist folgender:<br />Wird ein "&lt;img" zwischen einem Hyperlink gefunden, wird das übergeordnete Element in ein &lt;div&gt;-Container gesteckt, mit dem Attribut "position:relative;". Ein sich darin befindlicher &lt;span&gt;-Container erhält die externe Klasse für das Icon um selbiges anzeigen zu können, so wie eine Klasse gleichens Namens, aber mit der zuvor erstellten Namenserweiterung für Images. Dort haben wir das "position"-Attribut auf "absolute" stehen und können so jetzt das Icon an jede Stelle innerhalb des div-Containers der das Image umgibt, frei positionieren.<br /><br />Screenshot-Beispiel:', $this->config['shortname']) . '</small><div><img src="' . plugins_url('images/imagelink.png', __FILE__) . '" /></div></div>                                       
                <div class="clear"></div><br />
                <br /><hr class="hrline"><br />
             </div>                    		
             <br />        		

			<div>            
	    		<h4>' . __('Stylesheet anzeigen:' , $this->config['shortname']) . '</h4>
				<br /><input type="button" name="buttonShowCSS" class="button-primary" id="buttonShowCSS" value="' . __('Aufklappen', $this->config['shortname']) . '" />
				<div style="margin:20px 0 30px 0;">
                	<textarea name="showCSS" id="showCSS" style="display:none;" cols="100%" rows="20" readonly></textarea>
				</div>
                <div style="margin:0 0 50px 0;">
					<small>' . __('Wenn Sie auf den Button klicken, öffnet sich ein Textfeld, in dem die Klassen für die CSS-Datei zusammengestellt werden. Sollten Sie "Externes CSS" ausgewählt haben, so können Sie diese in Ihre CSS-Datei kopieren.<br />Hinweis: Speichern Sie zuvor gemachte Änderungen in der Konfiguration zuerst ab, damit aus den aktuellen Daten die Ausgabe generiert werden kann.', $this->config['shortname']) . '</small>
				</div>
			</div>							
            <div id="theEnd"></div>';
        $this->AddContentMain( __('Sonstige Einstellungen', $this->config['shortname']), $output, 8 );    //Zahl+1 hochsetzen, wenn neuer Eintrag

    }


    
    /**
     * Vollstaendige Dashboard-Admin-Ausgabe zusammenstellen und ausgeben 
     */
    function GetGeneratedOptionsPage() {

        // Security 
        if ( function_exists('current_user_can') && (!current_user_can('manage_options')) ) {
            wp_die('<p>' . __('Sie haben nicht die notwendigen Rechte um dies durchzuführen.', $this->config['shortname']) . '</p>');
        }
        if ( isset($_POST['delete_' . $this->config['shortname']]) || isset($_POST['update_' . $this->config['shortname']]) ) {
            check_admin_referer($this->config['name']);
        }
        
        // Ausgabe Status
        if ( isset($_POST['delete_' . $this->config['shortname']]) ) {
            echo '<div class="updated"><strong><p>' . __('Einstellungen gelöscht/resettet.', $this->config['shortname']) . '</p></strong></div>';
        } elseif ( isset($_POST['update_' . $this->config['shortname']]) ) {
            echo '<div class="updated"><strong><p>' . __('Einstellungen gespeichert.', $this->config['shortname']) . '</p></strong></div>';
        }    

        ?>
        <script>
            jQuery(document).ready(function($) {
                var arr = $.parseJSON($.cookie("<?php echo $this->config['shortname']; ?>"));

                $('.folder').click(function() { 
                    
                    var index = $( ".folder" ).index( this );
                    var numItems = $('.folder').length;

                    if ($('#folder'+index).css('display') == 'none') {  
                        $('#folder'+index).fadeIn();
                        $(this).addClass( 'close' );
                        $(this).removeClass( 'open' );
                        arr[index] = 1;
                        var winarr = JSON.stringify(arr);                        
                    } else {
                        $('#folder'+index).fadeOut();
                        $(this).addClass( 'open' );
                        $(this).removeClass( 'close' );
                        arr[index] = 0;
                        var winarr = JSON.stringify(arr);
                    }
                    $.cookie('<?php echo $this->config['shortname']; ?>', winarr, { expires: 30, path: '/' });                    
                });
                         
                $('.extlnk_searchstrings').click(function() {
                    var index = $( ".extlnk_searchstrings" ).index( this );
                    if ($('#unfold'+index).css('display') == 'none') {  
                        $('#unfold'+index).fadeIn();    
                    }
                });
    
                $('.more').click(function() {
                    var index = $( ".more" ).index( this );

                    if ($('#unfold'+index).css('display') == 'none') {  
                        $('#unfold'+index).fadeIn();    
                    } else {
                        $('#unfold'+index).fadeOut();
                    }       
                }); 
                
                var theEnd = $('#theEnd'),
                extra = 360;

                theEnd.css({ opacity: '0', display: 'block' });

                $(window).scroll(function() {
                    var scrolledLength = ( $(window).height() + extra ) + $(window).scrollTop(), documentHeight = $(document).height();
        
                    if( scrolledLength >= documentHeight ) {
                        $('.right').css({'padding': '0 0 99px 8px', 'vertical-align': 'bottom'});     
                        theEnd.addClass('bottom').stop();
                    } else if ( scrolledLength <= documentHeight && theEnd.hasClass('bottom') ) {
                            $('.right').css({'padding': '0 0 0 8px', 'vertical-align': 'top'});    
                        theEnd.removeClass('bottom').stop();
                    } 
                });             

                $('.scrollup').hide();   
                $(window).scroll(function(){
                       if ($(this).scrollTop() > 100) {
                            $('.scrollup').fadeIn();
                       } else {
                            $('.scrollup').fadeOut();
                       }
                }); 

                $('.scrollup').click(function(){
                       $("html, body").animate({ scrollTop: 0 }, 600);
                       return false;
                });  


                $(function(){
                    $('#buttonShowCSS').click(function(e){
                            e.preventDefault();
                            
                            if ($('#showCSS').css('display') == 'none') {
                            	$.ajax({
									url : "admin-ajax.php",
                                	type: 'POST',
                            		data : { action : 'extlnkShowCSS' },                                
                                	success: function(msg) {
                                    	if ($('#showCSS').css('display') == 'none') {
                                    		$("#buttonShowCSS").val('<?php echo _e('Zuklappen', $this->config['shortname']); ?>')                                         
                                    		$("#showCSS").val(msg);                                          
                                        	$('#showCSS').fadeIn();
                                        	$('#showCSS').css('display', 'block');
                                    	}
                                	}
                            	});
                            } else {
                            	$("#buttonShowCSS").val('<?php echo _e('Aufklappen', $this->config['shortname']); ?>') 
                            	$("#showCSS").val();                                        
                                $('#showCSS').fadeOut();
                                $('#showCSS').css('display', 'none');
                            }
                            
                        });
                    });
                
            });     
        </script>

        <style type="text/css">
            .myextlnk { 
                border:0;
                padding:0;
                margin:0;
                display: table; 
            }
            .myextlnk fieldset { 
                border:0;
                padding:0;
                margin:0;
                min-width: 600px;
            }
            .myextlnk .left, 
            .myextlnk .right { 
                vertical-align:top; 
            }
            .myextlnk .left {  
                padding:0 8px 0 0; 
            }
            .myextlnk .right { 
                padding:0 0 0 8px; 
                width:210px; 
                display:table-cell; 
                padding:0 0 0 8px;
                vertical-align:top;
                width:210px; 
            }
            .right ul, .right ul li { 
                list-style:none; 
                padding:0;
                margin:0; 
            }
            .right a { 
                text-decoration:none; 
                background-position:0 60%; 
                background-repeat:no-repeat; 
                padding:4px 0 4px 22px;
                border:0; 
                display:block;
            }
            .right ul li { 
                padding:0; 
                margin:0;
            }
            .myextlnk dl { 
                padding:0; 
                margin:10px 0 20px 0;
                background-color:white;
                border:1px solid #0073AA;
            }
            .myextlnk dl { 
                -moz-border-radius:5px;
                -khtml-border-radius:5px;
                -webkit-border-radius:5px;
                border-radius:5px;
            }
            .myextlnk dl h3, .myextlnk .right dl h4 { 
                font-size:10pt; 
                color:#ffffff;
                font-weight:bold;
                margin:0;
                padding:4px 10px 4px 10px;
                background:#0073AA;
            }
            .myextlnk .left dl h4 { 
                font-size:10pt; 
                font-weight:bold;
                margin:0;
                padding:4px 0 4px 0;
            }
            .myextlnk .left dd { 
                margin:0; 
                padding:10px 20px 10px 20px; 
            }
            .myextlnk .right dd { 
                margin:0;
                padding:5px 10px 5px 10px; 
            }
            .myextlnk .info { 
                color:#555555;
                font-size:.85em; 
            }
            .myextlnk p { 
                padding:5px 0 5px 0;
                margin:0;
            }
            input.extlnk_window:hover { 
                background:#ce0000; 
                color:#ffffff; 
            }
            .myextlnk .extlnkfooter {
                text-align:center;
                font-size:.85em;
            }
            .myextlnk .extlnkfooter a, .myextlnk .extlnkfooter a:link { 
                text-decoration:none; 
            }
            .myextlnk small { 
                color:#555555; 
                font-size:.85em; 
            }
            .myextlnk hr { 
                border:0; 
                border-top:1px solid #BBBBBB;
                height:1px; 
            }
            .myextlnk ul { 
                list-style:none;
            }
            .myextlnk ul.mybullet { 
                list-style-type:disc; 
                padding-left:20px; 
            }
            .clear { clear: both; }
            #theEnd { display: none; }
            .scrollup{
                width:40px;
                height:40px;
                opacity:0.7;
                position:fixed;
                bottom:40px;
                right:20px;
                display:none;
                text-indent:-9999px;
                background: url("<?php echo plugins_url('images/icon_arrow_up.png', __FILE__); ?>") no-repeat;
                z-index:1000;
                box-shadow: none !important;
            }
            .scrollup:-moz-any-link:focus {
                outline: none;
            }
            .folder {
                float:right;
                width:17px;
                height:10px; 
                margin:9px 10px 0 0;
            }                
            .folder.open {
                background: url("<?php echo plugins_url('images/open.png', __FILE__); ?>") no-repeat;            
            }
            .folder.close {
                background: url("<?php echo plugins_url('images/close.png', __FILE__); ?>") no-repeat;            
            }

            @media screen and (max-width: 900px) {
                .myextlnk { 
                    display: block; 
                }
                .myextlnk .right { 
                    display:inline-block; 
                    margin-left:34%;
                }
            }           
            
            /* Form und Co. */
            * {
                font-size:1em;
                font-family:Arial, sans-serif;
                line-height:150%;
                box-sizing:border-box;
            }
            .hrline {
                border-color:red !important;
                margin:0 0 15px;
            }
            form {
                max-width:600px;
                margin:0 auto;
            }
            fieldset {
                padding:0;
                border:none;
                margin:1em 0 4em 0;
            }
            legend {
                font-size:1.2em;
                font-weight:bold;
            }
            .box {
                background:#eee;
                padding:1em;
            }
            .box div {
                clear:both; /* fix IE8 */
            }

            /* Labels */
            label {
                /*display: inline-block;*/
                margin:.2em 0;
            }
            
            /* Entferne Standard-Styles */
            input, select, textarea {
                -webkit-appearance:none;
                -moz-appearance:none;
                appearance:none;
                border:none;
                border-radius:0;
                font-size:1em;
                width:100%;
            } 
            input[type='text'], select {
                min-height:38px;
            }               
            /* Input und Textarea */
            input, textarea {
                background-color:#ffffff;
                border:1px solid #bbbbbb;
                padding:.75em 1em .5em 1em;
                box-shadow:inset 0 2px 1px 0 rgba(0,0,0,0.2);
            }
            textarea {
                resize:vertical;
            }
            textarea#extlnk_nofollow,
            textarea#extlnk_whitelist {
                height:100px;
            }
            input:hover,
            input:active,
            textarea:hover,
            textarea:active {
                border:1px solid #666666;
            }
            /* Select */
            select {
                width:100%;
                border:1px solid #bbbbbb;
                padding:.75em 1em .5em 1em;
                background-color:#ffffff;
                background-image:url("<?php echo plugins_url('images/select-arrow.png', __FILE__); ?>");
                background-position:right;
                background-repeat:no-repeat;
            }
            select#extlnk_target {
                min-width:460px;
                width:82%;
            }
            select#extlnk_cssclass {
                min-width:460px;
                width:82%;
            }
            select#extlnk_title {
                min-width:460px;
                width:82%;
            }
            select#extlnk_sourcecss {
                min-width:200px;
                width:35%;
            }
            select#extlnk_standardicontype {
                min-width:100px;
            }             
            /*select#extlnk_types[id*=elements] {*/
            select.extlnk_types {
                min-width:140px;
                width:35%;
            }
            select.extlnk_searchstrings {
                background:#ffffff url("<?php echo plugins_url('images/unfold.png', __FILE__); ?>") no-repeat;
                background-position:right center;
            }
            select:hover {
                box-shadow:0 1px 1px 0 rgba(0,0,0,0.1);
            }
            /* Verstecke Browser-Styling in IE10 */
            select::-ms-expand {
                display:none;
            }
            /* Verstecke Icons in niedrigeren Internet Explorer-Versionen (< IE10). */
            .lt-ie10 select { 
                background-image:none; 
            }
            /* Graceful Degradation for IE8 */
            input[type='checkbox'],
            input[type='radio'] {
                width:auto;
                float:left;
                margin-right:.75em;
                background:transparent;
                border:none;
            }

            /* Besseres Styling in modernen Browsern. Um sie zu finden und zu binden verwenden wir die Psuedoklassen (:checked, :not(:checked)) */

            /* Verstecke Standard-Inputs */
            input[type='checkbox']:checked,
            input[type='checkbox']:not(:checked),
            input[type='radio']:checked,
            input[type='radio']:not(:checked) {
                background:transparent;
                position:relative;
                visibility:hidden;
                margin:0;
                padding:0;
            }
            input[type='checkbox'] + label,
            input[type='radio'] + label {
                cursor:pointer;
            }
            /* Fuege eigene hinzu mit ::before */
            input[type='checkbox']:checked + label::before, 
            input[type='checkbox']:not(:checked) + label::before,
            input[type='radio']:checked + label::before,
            input[type='radio']:not(:checked) + label::before {
                content:' ';
                display:inline-block;
                width:17px;
                height:17px;
                position:relative;
                top:4px;
                border:1px solid #bbbbbb;
                background:#ffffff;
                margin-right:1em;
                box-shadow:inset 0 1px 1px 0 rgba(0,0,0,.1);
            }
            input[type=radio]:checked + label::before,
            input[type=radio]:not(:checked) + label::before {
                border-radius:30px;
            }
            input[type='checkbox']:hover  + label::before,
            input[type='radio']:hover  + label::before {
                background:#ddd;
                box-shadow:inset 0 0 0 2px white;
            }
            input[type='checkbox']:checked  + label::before,
            input[type='radio']:checked  + label::before {
                background:#0073AA;
                box-shadow:inset 0 0 0 2px white;
            }   
            /* Buttons */
            .button-primary { 
                width:35%;
            }  
        </style>

        <div class="wrap myextlnk">
            <h2><?php echo __('Plugin Einstellungen', $this->config['shortname']) . ': ' . $this->config['name'] . ' ' . $this->config['version']; ?></h2>
            <div style="display:table;">
                 <!-- (ANFANG) Linke Spalte //-->
                 <div class="left">
                    <form name="form1" method="post" action="<?php echo $this->GetPluginOptionsURL(); ?>">
                    <?php wp_nonce_field($this->config['name']); ?>
                       <fieldset class="options">
                          <?php echo $this->mainContent; ?>
                          <div class="submit">
                             <?php wp_nonce_field($this->config['name']); ?>
                             <input type="submit" name="delete_<?php echo $this->config['shortname']; ?>" class="button-primary" onclick='return confirm("<?php _e('Wollen Sie wirklich die Plugin-Einstellungen löschen/resetten?', $this->config['shortname']); ?>");' class="extlnk_window" value="<?php _e('Lösche/Resette Einstellungen', $this->config['shortname']) ?>" />
                             <input type="submit" name="update_<?php echo $this->config['shortname']; ?>" class="button-primary" style="float:right;" value="<?php _e('Speichere Änderungen', $this->config['shortname']) ?>" />
                          </div>
                       </fieldset>
                    </form>
                    <p class="extlnkfooter"><a href="<?php echo $this->config['addonHP']; ?>"><?php echo $this->config['name'] . ' ' . $this->config['version']; ?></a> &copy; Copyright <?php echo $this->config['copyright']; ?> <a href="<?php echo $this->config['authorHP']; ?>"><?php echo $this->config['author']; ?></a></p>    
                 </div>
                 <!-- (ENDE) Linke Spalte //-->

                 <!-- (ANFANG) Rechte Spalte //-->
                 <div class="right">
                    <?php echo $this->sidebarContent; ?>
                 </div>
                 <!-- (ENDE) Rechte Spalte //-->
                 
                 <div class="clear"></div>
            </div>          
            <a href="#" class="scrollup">Scroll</a>
        </div> <!-- [wrap] -->
    <?php
    }   
   


    /**
     * Persoenliche Sidebar
     */
    function PreparePersonalSidebar() {
        $this->AddContentSidebar( __('So sieht es aus ...', $this->config['shortname']), '
            <p><img src="' . plugins_url('images/screenshot.png', __FILE__) . '" style="width:90%;" alt="Screenshot" /></p>         
            ');
        $this->AddContentSidebar( __('extLnk-Plugin', $this->config['shortname']), '
            <p style="font-size:8pt;">' . __('extLnk braucht noch Übersetzungen in andere Sprachen. Wenn Sie helfen wollen, dann mailen Sie mir, oder besuchen Sie extLnk auf meinem Blog.', $this->config['shortname']) . '</p>
            <ul>
                <li style="font-size:9pt;"><img src="' . plugins_url('images/zipped.png', __FILE__) . '" align="left" style="margin:8px 0 0 3px;" alt="" /><a href="' . $this->config['authorHP'].'/wp-content/downloads/extLnk_languagepack.zip' . '">' . __('Download Sprachdateien', $this->config['shortname']) . '</a></li>
                <li style="font-size:9pt;"><img src="' . plugins_url('images/home.png', __FILE__) . '" align="left" style="margin:8px 0 0 3px;" alt="" /><a href="' . $this->config['pluginURL'] . '" target="_blank">' . __('extLnk\'s Homepage', $this->config['shortname']) . '</a></li>
                <li style="font-size:9pt;"><img src="' . plugins_url('images/mail.png', __FILE__) . '" align="left" style="margin:8px 0 0 3px;" alt="" /><a href="' . $this->unicode('mailto:'.$this->config['authorMail']) . '">' . $this->unicode($this->config['authorMail']) . '</a></li>
                <li style="font-size:9pt;"><img src="' . plugins_url('images/wordpress.png', __FILE__) . '" align="left" style="margin:8px 0 0 3px;" alt="" /><a href="' . $this->config['supportURL'] . '" target="_blank">' . __('WordPress Support', $this->config['shortname']) . '</a></li>
            </ul>           
            ');
        $this->AddContentSidebar( __('Gefällt Ihnen das Plugin?', $this->config['shortname']), '
            <p style="font-size:8pt;">' . sprintf( __('Dann würde ich mich sehr über eine kleine Spende freuen.<br /><br />Bei Amazon.de können Sie mir einen eMail-Gutschein ausgestellt für %s ab einem Wert von 1 Euro spenden.<br /><br />Oder werfen Sie doch mal einen Blick auf meinen Wunschzettel.', $this->config['shortname']), /*Fill->*/('<strong style="position:relative; background:#EDEDED; padding:2px; color:#000000; display:inline; line-height:1.6;">' . $this->config['authorMail'] . '</strong>')/*<-Fill*/ ) . '</p>
            <ul>
                <li style="font-size:9pt;"><img src="' . plugins_url('images/amazon.png', __FILE__) . '" align="left" style="margin:8px 0 0 3px;" alt="" /><a rel="nofollow" href="http://www.amazon.de/gp/product/B0054PDOV8/ref=as_li_tl?ie=UTF8&camp=1638&creative=19454&creativeASIN=B0054PDOV8&linkCode=as2&tag=elektronikblog-21" target="_blank">' . __('Amazon-Gutschein spenden', $this->config['shortname']) . '</a></li>
                <li style="font-size:9pt;"><img src="' . plugins_url('images/amazon.png', __FILE__) . '" align="left" style="margin:8px 0 0 3px;" alt="" /><a rel="nofollow" href="http://www.amazon.de/registry/wishlist/23JP0GNMC1JWX " target="_blank">' . __('Mein Amazon-Wunschzettel', $this->config['shortname']) . '</a></li>
            </ul>
            <p style="font-size:8pt; text-align:center;">' . __('Dankeschön.', $this->config['shortname']) . ' <img src="' . plugins_url('images/thankyou.png', __FILE__) . '" width="16" height="16" /></p>
            ');
    }

                       

    //
    // (ENDE) Administrationsbereich
    //#########################################################################################################################################################     
    // (ANFANG) Frontend
    //


    
    /**
     * Wir tranchieren alles zwischen <a ... und ... /a> und geben ein Array zur Weiterverarbeitung zurueck
     * 
     * [0] => Vollstaendiger Link => 
     *        <a rel="nofollow" target="_blank" href="http://DOMAIN.TLD/index.php" id="linkid" title="mein Link" class="class">Klick hier</a>
     *        
     * [1] => Linker innerer Teil nach "<a" bis "href" => rel="nofollow" target="_blank"
     * [2] => Linkart (http,https,mailto,ftp,usw.) - Doppelpunkt ist Trennung und wird spaeter wieder hinzugefuegt => http:
     * [3] => komplette URL => DOMAIN.TLD/index.php
     * [4] => Rechter innerer Teil nach "href" bis ">" => id="linkid" title="mein Link" class="class"
     * [5] => Der Teil zwischen "<a....> und </a> = Klick hier
     */
    function parseCopy($text) {
        $pattern = '/<a (.*?)href="(.*?)[:|\/\/](.*?)"(.*?)>(.*?)<\/a>/i';
        $text = preg_replace_callback($pattern, array(&$this,'parseMatches'), $text);
        return $text;
    }
   

    
    /**
     * Den Domainnamen aus der URL extrahieren. Beruecksichtigt werden auch Subdomains
     */  
    function GetDomainnameFromUri($uri) {
        $exp1 = '/^(http|https|ftp)?(:\/\/)?(www.)?([^\/]+)/i';
        preg_match($exp1, $uri, $matches);
        if (isset($matches[4])) {
            return $matches[4];
        } else {
            return '';
        }
    }

    

    /**
     * Standard- und Benutzerdefinierte-Platzhalter aufbereiten und fuer preg_replace zurueckgeben
     */
    function replaceTitlePatterns($value) {
        $value = str_replace('%', '', $value);
        return '/\%(['.$value.'\%]*)\%/';
    }

    

    
    /**
     * title="" unf $fullURL setzen
     * 
     * Alle vorhandenen Title-Attribute beibehalten (keep_title)
     * Alle vorhandenen Title-Attribute ersetzen (replace_title), und ...
     * Vorhandene Title-Attribute beibehalten und falls keines vorhanden, neu einfuegen (new_title)
     * Im Title-Tag koennen Platzhalter verwendet werden. Zur Zeit stehen folgende Standard-Platzhalter zur Verfuegung:
     * %TITLE%  = Der Name des Links (Ich bin der Titel)
     * %URL%    = Die gesamte URL ohne http(s), aber mit www und Uebergabeparametern (www.bool.de/index.php?a=1&b=2 usw.)
     * %URL2%   = Der Name der URL ohne www und TLD (wordpress)
     * %URL3%   = Die gesamte URL ohne http(s) und www, aber mit Uebergabeparametern (bool.de/index.php?a=1&b=2 usw.)
     * %URL4%   = Die gesamte URL mit http(s), www und Uebergabeparametern (https://www.bool.de/index.php?a=1&b=2 usw.)
     * %DAY%      = Tag
     * %MONTH%  = Monat
     * %YEAR%   = Jahr
     */
    function GetLinkTitleAndURL(&$matches, &$fullURL, &$link_title, $key) {

        $showlink   = '';

        $sTitle = strip_tags($matches[5]);                          // Titel ziehen aus <a ...>TITEL</a>

        preg_match('@^(https?://)?([a-z0-9_-]+\.)*([a-z0-9_-]+)\.[a-z]{2,6}(/.*)?$@i',$matches[3], $domain); // Ohne www und TLD 
        $tld = substr($matches[3], strrpos($matches[3], ".")+1);    // .de, .com, usw.
        $withTLD = $domain[3] . '.' . $tld;                         // domain.tld

        $fullURL = $matches[2] . $matches[3];                       // protocol:domain.tld
        if( strpos(strtolower($matches[0]), '://') ) {              // Falls $matches[0] doch ein Link mit :// ist, dann $fullURL anpassen ...
            $fullURL = $matches[2] . '//' . $matches[3];            // ... http://www.domain.tld
        }                
    
        // Alle vorhandenen Title-Attribute beibehalten (keep_title)                
        if ( ($this->options['extlnk_title'] == 'keep_title') ) {
            $link_title = '';
        }
      
        // Alle vorhandenen Title-Attribute ersetzen (replace_title), und ...
        // Vorhandene Title-Attribute beibehalten und falls keines vorhanden, neu einfuegen (new_title)                    
        if ( ($this->options['extlnk_title'] == 'replace_title') || 
             ($this->options['extlnk_title'] == 'new_title') || 
             ($this->options['extlnk_title'] == 'replace_agtitle') ) {  

            if ( ! preg_match("/title=[\"\'].*?.*?[\"\']/i", $matches[0], $val_target) || 
                 ($this->options['extlnk_title'] == 'replace_title') || 
                 ($this->options['extlnk_title'] == 'replace_agtitle') ) {        

                $wildcard    = array("%TITLE%", "%URL%", "%URL2%", "%URL3%", "%URL4%", "%DAY%", "%MONTH%", "%YEAR%");           // Standard-Platzhalter
                $replacement = array($sTitle, $matches[3], $domain[3], $withTLD, $fullURL, date('d'), date('m'), date('Y'));    // und Ersetzung in Array
                
                if(count($this->options['extlnk_placeholdernames']) >= 1) {                                                     // Benutzerspezifische
                    $wildcards    = array_merge($wildcard, $this->options['extlnk_placeholdernames']);                          // Platzhalter an das
                    $replacements = array_merge($replacement, $this->options['extlnk_placeholdervalues']);                      // Array anfuegen
                } else {
                    $wildcards    = $wildcard;                                                                                  // Keine Benutzerspezifischen
                    $replacements = $replacement;                                                                               // Platzhalter, dann nur Std.                   
                }

                $patterns = array_map(array(&$this,'replaceTitlePatterns'), $wildcards);                                        // Gesamte Platzhalter
                if( $key != '-1' ) {
                    $showlink = preg_replace($patterns, $replacements, $this->options['extlnk_hreftitle'][$key]);               // ersetzen
                } else {
                    $showlink = preg_replace($patterns, $replacements, $this->options['extlnk_standardhreftitle']);             // ersetzen (Standardlinks)
                }
              
            } else {
                $showlink = '';
            }
                    
            if (!empty($showlink)) {
                $link_title = ' title="' . $showlink . '"';                                                                     // href-Attribut erstellen
            }

            if ( ($this->options['extlnk_title'] == 'replace_title') || ($this->options['extlnk_title'] == 'replace_agtitle') ) {
                 
                if ( preg_match("/title=[\"\'](.*?.*?)[\"\']/i", $matches[0], $val_title ) ) {
                    $matches[1] = str_replace($val_title[0], '', $matches[1]); // Vorhandenes title-Attribut entfernen
                    $matches[4] = str_replace($val_title[0], '', $matches[4]); // Vorhandenes title-Attribut entfernen
                }                      
                    
            }                                                                    

        }
    
    }
    
    
    
    /**
     * MAIN: Wir durchsuchen nun die Ausgabeseite nach externen Links und behandeln sie nach den benutzdefinierten Vorgaben
     */
    function parseMatches($matches) {  

        // Whitelisteintrag liefert sofort per return Originallink zurueck
        if(!empty($this->options['extlnk_whitelist'])) {
            $whitelistWebsiteArray = explode(' ', $this->options['extlnk_whitelist']);
            foreach ($whitelistWebsiteArray as $loopVar) {
                 if (strpos($matches[3], $loopVar) !== false) {
                    return $matches[0];                  
                 }
            }
        }             
    
        $cssclass   = '';                               // Initialisiere class
        $link_title = '';                               // Initialisiere href-title  
        $fullURL    = '';                               // Initialisiere URL-Pfad
        
        $matches[2] = $matches[2] . ':';                // Einen Doppelpunkt an http(s), mailto, ftp, usw. anfuegen
        $matches[3] = ltrim($matches[3], '/');          // Die fuehrenden doubleslashes entfernen
   
        // Bearbeite eigene Blog-URLs     //OF  
        //$blogurlsArray = explode(' ', $this->options['extlnk_blogurls']);
        //$loopcount = 0;
        //foreach ($blogurlsArray as $loopval) {
        //  $blogurlsArrayClean[$loopcount] = $this->GetDomainnameFromUri($loopval);
        //  $loopcount++;
        //}

        // Domainnamen ermitteln
        $domainname_link = $matches[3];
        if ( strpos($domainname_link, '?')  !== false) {
            $domainname_link = substr($domainname_link, 0, strpos($domainname_link, '?'));
        }

        // Linktyp ermitteln. Zuerst sind alle "internal" (bspw. <a href="index?option=com...) 
        // Erkennt http und https.
        $linktype = 'internal';
        if (substr($matches[2], 0, 4) == 'http') { 
            $linktype = 'external-http';
        }         

        // Der Link wurde als "external-http" zugeordnet, da "http" im Link, aber der Link befindet sich in der Liste der     //OF 
        // Blog URLs, ergo wird er zurueckgesetzt auf "internal.        
        //if ( ($linktype == 'external-http') and ( in_array($this->GetDomainnameFromUri($matches[3]), $blogurlsArrayClean) ) ) {
        //  $linktype = 'internal';
        //}     

        // Pruefen, ob der Link Benutzerdefiniert ist und/oder eine/mehrere Dateiendung(en) ist/sind
        // Der Benutzer kann mehr als einen Wert bei Dateiendungen mittels einem Pipe-Symbol(|), Komma, oder Semikolon als Seperator pro Feld 
        // eintragen. Deshalb brauchen wir ein Array aller Werte und pruefen dann in einem Loop das gesamte Array, ob es mehrere Werte enthaelt.
        // Wir wandeln Komma und Semikolon einheitlich in Pipe um.  
        $loopCount = 0;
        foreach ($this->options['extlnk_searchstrings'] as $loopVar) {

            if ( ($loopVar != '') ) {
                $loopVar = str_replace(';', '|', $loopVar);
                $loopVar = str_replace(',', '|', $loopVar);
                $loopVar = strtolower($loopVar);

                $searchstringArray = explode('|', $loopVar);
                $cssclass = '';
                foreach ($searchstringArray as $loopSearchString) {
                 
                    $loopSearchString = str_replace(' ', '', $loopSearchString);    // Entferne Leerzeichen
                    if ( $loopSearchString != '' ) {
                        // Wenn wir einen Treffer haben ...
                     
                        // ... ist "Protocol" alle Typen ausser Links (http, https) und Dateiendungen jeglicher Art. 
                        //     Hiermit sind mailto, ftp, gopher, file, news, telnet, nttp, usw. gemeint
                        if ( ($this->options['extlnk_types'][$loopCount] == 'Protocol') && (strpos(strtolower($matches[2]), $loopSearchString) !== false) ) {
                            $linktype = 'external-protocol';
                            $cssclass = $this->options['extlnk_cssstrings'][$loopCount];
                            $this->GetLinkTitleAndURL($matches, $fullURL, $link_title, $loopCount);   // title="" und $fullURL setzen                            
                            break;                   
                        }
                        // ... dann ist es eine externe URL ...                        
                        if ( ($linktype == 'external-http') && ($this->options['extlnk_types'][$loopCount] == 'External Link') && (strpos(strtolower($domainname_link), $loopSearchString) !== false) ) {
                           $linktype = 'external-userdefined';
                           $cssclass = $this->options['extlnk_cssstrings'][$loopCount];
                            $this->GetLinkTitleAndURL($matches, $fullURL, $link_title, $loopCount);   // title="" und $fullURL setzen                           
                            break;
                        // ... oder eine Dateiendung ...                            
                        } elseif ((substr(strtolower($matches[3]), -(strlen($loopSearchString) + 1)) === ('.' . $loopSearchString))
                                  && ($this->options['extlnk_types'][$loopCount] == 'File Extension') ) {
                            $linktype = 'filename-extension';
                            $cssclass = $this->options['extlnk_cssstrings'][$loopCount];
                            $this->GetLinkTitleAndURL($matches, $fullURL, $link_title, $loopCount);   // title="" und $fullURL setzen
                            break;
                        }
                    }
                }
            
            }

            if ( $cssclass != '' ) {
                break;  // Beende Schleife, da wir jetzt eine Klasse ($cssclass) haben
            }               

            $loopCount++;
        }

        // Was nach der Sortierung noch uebrigbleibt, sind nicht zugeordnete "external-http"-Typen, die "Standard" sind.
        // Sie bekommen eine Standard-CSS-Klasse und zur weiteren Bearbeitung den Typ "external-standard", so fern
        // Standard-Link-Kennzeichnung gewuenscht. Falls nicht, wird sofort per return der Originallink an WP uebergeben.
        if( ($linktype == 'external-http') && $this->options['extlnk_standard'] == 1) {
            $linktype = 'external-standard'; 
            $cssclass = $this->options['extlnk_standardcssstrings'];
            $this->GetLinkTitleAndURL($matches, $fullURL, $link_title, '-1');                        // title="" und $fullURL setzen
        }
        if( ($linktype == 'external-http') && $this->options['extlnk_standard'] != 1) {
            return $matches[0];
        }                  

        //=============================================================================================================================
        // class="" setzen. Je nach Benutzereinstellung werden vorhandene Klassen ersetzt, beibehalten oder erweitert
        // Im Vorschritt haben wir bereits fuer "Ersetzen (replace_class)" die Klasse in $cssclass geschrieben
        // Fuer "Beibehalten (keep_class)" setzen wir $cssclass einfach wieder zurueck
        // Lediglich "Erweitern" ruft die bereits vorhandenen Klassen auf und fuegt sie an die in $cssclass bereits vorhandene
        // neue Klasse ein. Zum Schluss packen wir sie noch in das class="{$cssclass}"-Attribut
        //
        $finalclass = '';
                
        if (substr_count($matches[0] , '<img ') > 0) {                  // Ist ein "<img" innerhalb von <a>...</a>, und 
            if ($this->options['extlnk_toimages'] == '1') {             // sollen Images auch beruecksichtigt werden, dann
                $cssclassimg = $cssclass;                               // andere Klasse verwenden, damit sie uns nachfolgend 
            }                                                           // nicht moeglicherweise geloescht oder umgeschrieben wird.
                            
        } else {                                                        // Ist es ein Textlink, aendern oder erweitern wir die Klasse

            if ( ($this->options['extlnk_cssclass'] == 'replace_class') ) {  
                if ( preg_match("/class=[\"\'](.*?.*?)[\"\']/i", $matches[0], $val_class ) ) {
                    $matches[1] = str_replace($val_class[0], '', $matches[1]); // Vorhandenes class-Attribut entfernen
                    $matches[4] = str_replace($val_class[0], '', $matches[4]); // Vorhandenes class-Attribut entfernen
                }
            } elseif ( ($this->options['extlnk_cssclass'] == 'keep_class') ) {        
                    $cssclass = '';
                    $finalclass = '';
            } elseif ( ($this->options['extlnk_cssclass'] == 'extend_class') ) {
                if ( preg_match("/class=[\"\'](.*?.*?)[\"\']/i", $matches[0], $val_class ) ) {
                    $cssclass = $cssclass . ' ' . $val_class[1];               // extrahierte Klassen an unsere Klasse haengen
                    $matches[1] = str_replace($val_class[0], '', $matches[1]); // Vorhandenes class-Attribut entfernen
                    $matches[4] = str_replace($val_class[0], '', $matches[4]); // Vorhandenes class-Attribut entfernen
                        
                }          
            }                
            if(!empty($cssclass)) {
                $finalclass = 'class="' . $cssclass . '"'; 
            }
        }            
        //=============================================================================================================================        

        //=============================================================================================================================
        // target="" setzen. Je nach Benutzereinstellung werden alle Links auf "_blank" oder "_self" gesetzt, egal, ob sie bereits
        // ueber ein target-Attribut verfuegen oder nicht, oder aber es werden nur fehlende target-Attribute je nach Einstellung auf
        // "_blank" oder "_self" gesetzt.
        //
        $target = '';         // Init -> Erstmal ist target Nulldefiniert und bleibt es, wenn Link sein target="" beibehaelt
                              // Dann uebernehmen wir das target-Attribut entweder aus $matches[1] oder $matches[4]
        if ( (substr($linktype, 0, 8) == 'external') && ($this->options['extlnk_target'] == 'all_self') ) {
            $target = ' target="_self"';        
            if ( preg_match("/target=[\"\'].*?.*?[\"\']/i", $matches[0], $val_target ) ) {
                $matches[1] = str_replace($val_target[0], '', $matches[1]); // Doppelte target=-Eintraege verhindern durch Entfernen
                $matches[4] = str_replace($val_target[0], '', $matches[4]); // Doppelte target=-Eintraege verhindern durch Entfernen
            }            
        } elseif ( (substr($linktype, 0, 8) == 'external') && ($this->options['extlnk_target'] == 'all_blank') ) {
            $target = ' target="_blank"';       
            if ( preg_match("/target=[\"\'].*?.*?[\"\']/i", $matches[0], $val_target ) ) {
                $matches[1] = str_replace($val_target[0], '', $matches[1]); // Doppelte target=-Eintraege verhindern durch Entfernen
                $matches[4] = str_replace($val_target[0], '', $matches[4]); // Doppelte target=-Eintraege verhindern durch Entfernen
            }            
        } elseif ( (substr($linktype, 0, 8) == 'external') && ($this->options['extlnk_target'] == 'missing_self') ) {
            if ( ! preg_match("/target=[\"\'].*?.*?[\"\']/i", $matches[0], $val_target ) ) {
                $target = ' target="_self"';
            }            
        } elseif ( (substr($linktype, 0, 8) == 'external') && ($this->options['extlnk_target'] == 'missing_blank') ) {
            if ( ! preg_match("/target=[\"\'].*?.*?[\"\']/i", $matches[0], $val_target ) ) {
                $target = ' target="_blank"';
            }            
        }        
        //=============================================================================================================================
        
        //=============================================================================================================================     
        // Ist rel="nofollow" gewuenscht und ist ein rel-Attribut noch nicht vorhanden, dann fuegen wir eines dazu.
        //
        $nofollow = '';       // Init -> Erstmal ist nofollow Nulldefiniert und bleibt es, wenn Link bereits ein rel="nofollow" hat.
                              // Dann uebernehmen wir das rel-Attribut entweder aus $matches[1] oder $matches[4]
        $nofollowWebsiteArray = explode(' ', $this->options['extlnk_nofollow']);
        foreach ($nofollowWebsiteArray as $loopVar) {
            if (strpos($matches[3], $loopVar) !== false) {
                if ( ! preg_match("/rel=[\"\'].*?nofollow.*?[\"\']/i", $matches[0] ) ) {
                    $nofollow = 'rel="nofollow"';
                }               
            }
        }
        //=============================================================================================================================

        // Geschafft. Die (externen) Links wurden entsprechend on-the-fly modifiziert und koennen nun an WP zurueckgegeben werden.
        
        //============================================================================================================================= 
        // Wird zwischen <a></a> ein Image eingebunden, wird per return sofort der Originallink zurueckgegeben
        // Andernfalls wird der Link behandelt wie ein ganz normaler Textlink.
        // Anderer Loesungsvorschlag? Auch wenn extLnk normalerweise nur fuer Textlinks zum Einsatz kommen soll(te).
        // Zusatz 01.03.2016: Wir fuegen der CSS-Klasse ein "_img" an. Somit können wir fuer Image-Links andere Einstellungen vornehmen.
        // Habe festgestellt, dass ein kleines Icon des Herstellers, Haendlers, usw. sich bspw. in einer Ecke recht huebsch macht.
        //
        if (substr_count($matches[0] , '<img ') > 0) {
            if ($this->options['extlnk_toimages'] != '1') {
                return $matches[0];
            } else {
                $final = $this->buildLink($matches[1], $target, $nofollow, $matches[4]);
                return '<div style="position:relative;"><a href="' . $fullURL . '" ' . $final . '>' . $matches[5] . '<span class="' . $cssclassimg . $this->options['extlnk_cssimgextension'] . ' ' . $cssclassimg . '"></span></a></div>';         
            }           
        }
        //============================================================================================================================= 

        //=============================================================================================================================         
        // Rueckgabe-URL fuer normale Textlinks zusammenbauen und zurueckgeben ...
        $final = $this->buildLink($matches[1], $link_title, $target, $nofollow, $finalclass, $matches[4]);
        return '<a href="' . $fullURL . '" ' . $final . '>' . $matches[5] . '</a>';               
        //=============================================================================================================================         
      
    }


 
    /**
     * Wir fuegen, falls gewuenscht, anhand der Benutzereinstellungen CSS-Klassen im Head der Wordpress-Ausgabeseite ein
     * Falls das nicht gewuenscht ist, muessen entsprechende Klassen in einer anderen CSS-Datei erfolgen.
     * Sollen Base64-Icons dafuer verwendet werden, dann hier ein Beispieleintrag fuer eine Klasse "extlnkAmazon" mit dem Base64-Icon "amazon.png":
     * .extlnkAmazon { background:url("http://DOMAINNAME_DES_BLOGS.TLD/wordpress/?resource=amazon.png") no-repeat 100% 50%; padding: 8px 15px 0 0; margin: 0 2px 0 0;}           
     */   
    function addCSS() { 
        echo "\r\n<!-- extlnk CSS-->\r\n";
        echo "<style type=\"text/css\">\r\n";

        // Alle aus der Liste "Externe URLs"
        foreach($this->options['extlnk_searchstrings'] as $key => $value) {
            if ($this->options['extlnk_icontype'][$key] == 'Base64') {
                echo '.' . $this->options['extlnk_cssstrings'][$key] . ' { background:url("' . $this->GetBase64IconURL($this->options['extlnk_icon'][$key]) . '") no-repeat 100% 50%; ' . $this->options['extlnk_cssclassstyle'] . '}' . "\r\n";
            }               
            if ($this->options['extlnk_icontype'][$key] == 'Image') {
                    echo '.' . $this->options['extlnk_cssstrings'][$key] . ' { background:url("' . plugins_url( 'icons/' . $this->options['extlnk_icon'][$key] , __FILE__ ) . '") no-repeat 100% 50%; ' . $this->options['extlnk_cssclassstyle'] . '}' . "\r\n";
            }               
        }
            
        // Standard-Klasse, wenn aktiviert
        if ( $this->options['extlnk_standard'] == 1) {
          if ($this->options['extlnk_standardicontype'] == 'Base64') {
                echo '.' . $this->options['extlnk_standardcssstrings'] . ' { background:url("' . $this->GetBase64IconURL($this->options['extlnk_standardicon']) . '") no-repeat 100% 50%; ' . $this->options['extlnk_cssclassstyle'] . '}' . "\r\n";
          }
          if ($this->options['extlnk_standardicontype'] == 'Image') {
                echo '.' . $this->options['extlnk_standardcssstrings'] . ' { background:url("' . plugins_url( 'icons/' . $this->options['extlnk_standardicon'] , __FILE__ ) . '") no-repeat 100% 50%; ' . $this->options['extlnk_cssclassstyle'] . '}' . "\r\n";
          }                                 
        }

        // Image-Klassenerweiterung, wenn aktiviert        
        if ($this->options['extlnk_toimages'] == '1') {
            foreach($this->options['extlnk_searchstrings'] as $key => $value) {
                echo '.' . $this->options['extlnk_cssstrings'][$key] . $this->options['extlnk_cssimgextension'] . ' { ' . $this->options['extlnk_cssclassstyleimg'] . '}' . "\r\n";
            }               
        }        

        echo "</style>";
        echo "\r\n<!-- extlnk CSS-->\r\n\n";
        
    } 


    
    /**
     * Baue restlichen Teil des Ausgabelinks zusammen
     */ 
    function buildLink() {
        $values = func_num_args();
        if ($values > 0){
            $linkValues = func_get_args();
            $result = '';
            foreach($linkValues as $link){
                //$result = $matches[1] . ' ' . $link_title . ' ' . $target . ' ' . ($nofollow) . ' ' . ($finalclass) . ' ' . $matches[4]; //Klammern nicht in img
                $result .= $link . ' ';
            }
            $result = preg_replace('/[[:space:]]+/', ' ', $result);
            $result = trim($result);           
        }
        return $result;
    }   



    /**
     * Erhalte Base64-Icon URL 
     */
    function GetBase64IconURL($resourceID) {
        return trailingslashit(get_bloginfo('siteurl')) . '?resource=' . $resourceID;
    }

    
    
    /**
     * Lade Icon-Dateinamen in ein Array und zeige das entsprechende decodierte Base64-Icon an 
     */  
    function IniBase64Icons() {

        if( isset($_GET['resource']) && !empty($_GET['resource'])) {

            foreach($this->options['extlnk_base64iconsnames'] as $key => $value) {
                $resources[$value] = $this->options['extlnk_base64iconsvalues'][$key];
            }

            if(array_key_exists($_GET['resource'], $resources)) {

                $content = base64_decode($resources[ $_GET['resource'] ]);
        
                $lastMod = filemtime(__FILE__);
                $client = ( isset($_SERVER['HTTP_IF_MODIFIED_SINCE']) ? $_SERVER['HTTP_IF_MODIFIED_SINCE'] : false );
                // Pruefen, ob Cache aktiv ist und das dortige Image aktuell ist, oder nicht
                if (isset($client) && (strtotime($client) == $lastMod)) {
                    // Das Image im Cache ist das Gleiche und wir erhalten eine'304 Not Modified'-Antwort vom Client
                    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $lastMod) . ' GMT', true, 304);
                    exit;
                } else {
                    // Das Image ist nicht im Cache, oder es ist zu alt. Wir bekommen eine '200 OK'-Antwort und geben das aktuelle Image aus
                    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $lastMod) . ' GMT', true, 200);
                    header('Content-Length: ' . strlen($content));
                    header('Content-Type: image/' . substr(strrchr($_GET['resource'], '.'), 1) );
                    echo $content;
                    exit;
                }   
            }
        
        }
    }

    
    
    /**
     * Wir starten hier und fuer das Frontend beginnt hier die ganze Show
     * Je nach Einstellung bei "Anzeigebereich festlegen", wird mittels Filter entweder im Content und den Kommentaren, nur im Content,
     * oder auf dem gesamten Blog (Ausnahme Admin-Bereich) nach Links gesucht und on-the-fly ersetzt.        
     */     
    function runningPlugin() {
       ( empty($this->options['extlnk_hookprio']) ) ? $hookprio = 10: $hookprio = (int) $this->options['extlnk_hookprio'];
       
        switch ($this->options['extlnk_replace']) {
            case '1':   // Aenderungen im Inhalt und den Kommentaren
                add_filter('the_content', array(&$this, 'parseCopy'), $hookprio);
                add_filter('the_excerpt', array(&$this, 'parseCopy'), $hookprio);               
                add_filter('comment_text', array(&$this, 'parseCopy'), $hookprio);
                break;
            case '2':   // Aenderungen nur im Inhalt
                add_filter('the_content', array(&$this, 'parseCopy'), $hookprio);
                add_filter('the_excerpt', array(&$this, 'parseCopy'), $hookprio);               
                break;
            case '3':   // Aenderungen im gesamten Blog mit Ausnahme des Adminbereichs
                if ( strpos($_SERVER['REQUEST_URI'], 'wp-admin') === false ) {
                    add_action('template_redirect', array(&$this, 'ForAddAction_template_redirect_ob_start'));
                }
                break;  
        }

        // CSS-Klassen intern (Im Head-Sektor der WP-Seite) oder als externes File? Internal == Standard        
        if ($this->options['extlnk_sourcecss'] == 'internal') {
            add_action('wp_head', array(&$this, 'addCSS'));
        }
        
    }               



    /**
     *  Hook fuer "runningPlugin()->case"3"(Aenderungen im gesamten Blog mit Ausnahme des Adminbereichs)
     */  
    function ForAddAction_template_redirect_ob_start() {
        ob_start(array(&$this, 'parseCopy'));
    }
    
}

//###########################################################################################################################################################

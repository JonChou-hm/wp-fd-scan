<?php
/*
Plugin Name: Einsatzverwaltung 2.0
Plugin URI: https://einsatzverwaltung.eu
Description: Plugin zur Einbindung Ihrer unter www.einsatzverwaltung.eu veröffentlichten Einsätzen. Die Einsätze werden hiermit mittels Shortcode eingebunden..
Version: 2.3
Author: Nicolas Glatz
Author URI: https://einsatzverwaltung.eu/
License: GPL2
*/


    function einsatzverwaltung_func_neu( $atts ) {
         extract( shortcode_atts( array(
            'key' => '',
            'year' => '',
         ), $atts ) );
    
        $bericht= isset($_GET["eid"]) ? intval($_GET['eid']) : 0;
        
        $link = "https://einsatzverwaltung.eu/einsatz_anzeigen/index.php?id=$key&year=$year";
            
        if($bericht != 0) {
            $link = "https://einsatzverwaltung.eu/einsatz_anzeigen/linkbericht.php?id=$key&eid=$bericht";
        }
          
        $result = einsatzverwaltung_get_web_page($link);
        
        if ( $result['errno'] != 0 )
            return '... error: bad url, timeout, redirect loop ...';
        
        if ( $result['http_code'] != 200 )
            return '... error: no page, no permissions, no service ...';
        
        $return_value = $result['content'];
    
    	return $return_value;
    }
    add_shortcode( 'einsatzverwaltung_neu', 'einsatzverwaltung_func_neu' );
    
    /**
     * Get a web file (HTML, XHTML, XML, image, etc.) from a URL.  Return an
     * array containing the HTTP server response header fields and content.
     */
    function einsatzverwaltung_get_web_page( $url )
    {
        $user_agent='Mozilla/5.0 (Windows NT 6.1; rv:8.0) Gecko/20100101 Firefox/8.0';

        $options = array(

            CURLOPT_CUSTOMREQUEST  =>"GET",        //set request type post or get
            CURLOPT_POST           =>false,        //set to GET
            CURLOPT_USERAGENT      => $user_agent, //set user agent
            CURLOPT_COOKIEFILE     =>"cookie.txt", //set cookie file
            CURLOPT_COOKIEJAR      =>"cookie.txt", //set cookie jar
            CURLOPT_RETURNTRANSFER => true,     // return web page
            CURLOPT_HEADER         => false,    // don't return headers
            CURLOPT_FOLLOWLOCATION => true,     // follow redirects
            CURLOPT_ENCODING       => "",       // handle all encodings
            CURLOPT_AUTOREFERER    => true,     // set referer on redirect
            CURLOPT_CONNECTTIMEOUT => 120,      // timeout on connect
            CURLOPT_TIMEOUT        => 120,      // timeout on response
            CURLOPT_MAXREDIRS      => 10,       // stop after 10 redirects
        );

        $ch      = curl_init( $url );
        curl_setopt_array( $ch, $options );
        $content = curl_exec( $ch );
        $err     = curl_errno( $ch );
        $errmsg  = curl_error( $ch );
        $header  = curl_getinfo( $ch );
        curl_close( $ch );

        $header['errno']   = $err;
        $header['errmsg']  = $errmsg;
        $header['content'] = $content;
        return $header;
    }

function einsatzverwaltung_func_letzter_neu( $atts ) {
 extract( shortcode_atts( array(
  'key' => '',
  'anzahl' => '',
 ), $atts ) );


 $link = "https://einsatzverwaltung.eu/einsatz_anzeigen/letztereinsatz$anzahl.php?id=$key";
        

$result = einsatzverwaltung_get_web_page($link);
        
        if ( $result['errno'] != 0 )
            return '... error: bad url, timeout, redirect loop ...';
        
        if ( $result['http_code'] != 200 )
            return '... error: no page, no permissions, no service ...';
        
        $return_value = $result['content'];



	return $return_value;
}
add_shortcode( 'einsatzverwaltung_letzter', 'einsatzverwaltung_func_letzter_neu' );




        ?>
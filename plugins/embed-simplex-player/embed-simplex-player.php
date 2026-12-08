<?php
/**
 * @package embed-simplex-player
 * @version 1.0.5
 */
/*
Plugin Name:    Embed Simplex Player
Plugin URI:     https://wordpress.org/plugins/embed-simplex-player/
Description:    Integrate the xtendx simplex player with a shortcode. Generates an embed code and displays the simplex player in a responsive iframe.
Version:        1.0.5
Author:         Reto Kuhn
Author URI:     https://retokuhn.ch
License:        GPL2
License URI:    https://www.gnu.org/licenses/gpl-2.0.html
Text Domain:    embed-simplex-player

"Embed Simplex Player" is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, either version 2 of the License, or
any later version.
 
"Embed Simplex Player" is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
GNU General Public License for more details.
 
You should have received a copy of the GNU General Public License
along with "Embed Simplex Player". If not, see https://www.gnu.org/licenses/gpl-2.0.html
*/

defined( 'ABSPATH' ) or die(); // block direct access

function embed_simplex_player($atts = [], $content = null, $tag = '') {
    // attributes 
    $atts = shortcode_atts(
        array(
            'url' => 'https://media10.simplex.tv/',
            'cid' => '',
            'aid' => '',
            'pid' => '',
            'embed' => '1',
            'width' => '',
            'height' => '',
            'get' => '',
            'style_wrapper' => '',
            'style_iframe' => '',
            'thumbnail' => '',
            'style_thumbnail' => '',
        ), $atts, $tag );

    // sanitize attributes
    $url = esc_url_raw( $atts['url'] );
    if ( !empty($url )) {
        $url = str_replace("http://", "https://", $url); // replace http with https
        $url = rtrim($url, '/') . '/'; // add trailing slash
    }
    $cid = sanitize_key( $atts['cid'] );
    $aid = sanitize_key( $atts['aid'] );
    $pid = sanitize_key( $atts['pid'] );
    $embed = sanitize_key( $atts['embed'] );
    $width = sanitize_key( $atts['width'] );
    $height = sanitize_key( $atts['height'] );
    $get = $atts['get'];
    if ( !empty($get) ) {
        $get = ltrim($get, '?'); // remove ?
        $get = '&' . ltrim($get, '&'); // add &
    }
    $style_wrapper = sanitize_text_field( $atts['style_wrapper'] );
    $style_iframe = sanitize_text_field( $atts['style_iframe'] );
    $thumbnail = sanitize_text_field( $atts['thumbnail'] );
    $style_thumbnail = sanitize_text_field( $atts['style_thumbnail'] );

    // create iframe url
    $iframe_url = $url . 'content/' . $cid . '/' . $aid . '/' . $pid . '/?embed=' . $embed . $get;
    $iframe_url_headers = @get_headers($iframe_url);
    if( strpos($iframe_url_headers[0],'200') ) { // check if status is 200 => 'OK'

        // iframe
        $iframe_code = '<iframe style="position:absolute;top:0;left:0;width:100%;height:100%;' . $style_iframe . '"';
        $iframe_code .= 'src="' . $iframe_url . '" ';
        $iframe_code .= 'frameborder="0" allowfullscreen="true" webkitallowfullscreen="true" mozallowfullscreen="true" scrolling="no">';
        $iframe_code .= '</iframe>';

        // output start
        if ( !empty($width) && !empty($height) ) {
            $content_wrapper = 1;
            $ratio = ($height / $width) * 100;
            $style_size = "padding-bottom:" . round($ratio, 2) . "%;";
        }else{
            $content_wrapper = 0;
            $width = 1280;
            $height = 720;
            $ratio = ($height / $width) * 100;
            $style_size = "padding-bottom:" . round($ratio, 2) . "%;";
        }

        // output start
        if ($content_wrapper == 1) {
            $output = '<div style="max-width:' . $width . 'px;max-height:' . $height . 'px;">';
        }else{
            $output = '';
        }

        // thumbnail
        if ($thumbnail == 1) {
            $output .= '<div>';
            $thumbnail_url = $url . 'content/' . $cid . '/' . $aid . '/' . $pid . '/simvid_1.jpg';
            $thumbnail_code = '<img src="'.$thumbnail_url.'" data-iframe-code="'.str_replace('"', "'", $iframe_code).'" data-wrapper-style="position:relative;overflow:hidden;' . $style_size . $style_wrapper . '" onclick="loadIframe(this);">';
            $output .= $thumbnail_code;
        }else{
            $output .= '<div style="position:relative;overflow:hidden;' . $style_size . $style_wrapper . '">';
            $output .= $iframe_code;
        }

        // output end
        if ($content_wrapper == 1) {
            $output .= '</div></div>';
        }else{
            $output .= '</div>';
        }

    } else {
      $output = "<p><strong>Error: </strong>url does not exist " . $iframe_url . "</p>";
    }

    // return output
    return $output;
}

function embed_simplex_player_script() {
    wp_register_script('embed-simplex-player', plugins_url('embed-simplex-player/js/script.js'));
    wp_enqueue_script('embed-simplex-player');
}
add_action( 'wp_enqueue_scripts', 'embed_simplex_player_script' );

function embed_simplex_player_init() {
    add_shortcode('embed-simplex-player', 'embed_simplex_player');
}
add_action('init', 'embed_simplex_player_init');

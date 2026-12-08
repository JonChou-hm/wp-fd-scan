<?php
/*
Plugin Name: Smooth Scroll To Top
Plugin URI: http://madebyguerrilla.com
Description: This is a plugin that adds a clickable arrow to your page, letting the user easily scroll to the top of the page.
Version: 1.0
Author: Mike Smith
Author URI: http://www.madebyguerrilla.com
*/

/*  Copyright 2014  Mike Smith (email : hi@madebyguerrilla.com)

    This program is free software; you can redistribute it and/or modify
    it under the terms of the GNU General Public License, version 2, as 
    published by the Free Software Foundation.

    This program is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
    GNU General Public License for more details.

    You should have received a copy of the GNU General Public License
    along with this program; if not, write to the Free Software
    Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA
*/

function guerrilla_smoothscroll() {

	wp_enqueue_script(
		'guerrilla-smooth-scroll',
		plugins_url( '/script.js' , __FILE__ )
	);

}

add_action( 'wp_enqueue_scripts', 'guerrilla_smoothscroll' );

function guerrilla_smoothscroll_style()
{
	wp_register_style( 'guerrilla-smooth-scroll', plugins_url( '/style.css', __FILE__ ), array(), '20140908', 'all' );
	wp_enqueue_style( 'guerrilla-smooth-scroll' );
}
add_action( 'wp_enqueue_scripts', 'guerrilla_smoothscroll_style' );

// Add the html to the footer
function guerrilla_smoothscroll_button() {
    echo '<a href="#" class="scrollToTop"></a><!-- Scroll to Top -->';
}
add_action('wp_footer', 'guerrilla_smoothscroll_button', 100);

?>
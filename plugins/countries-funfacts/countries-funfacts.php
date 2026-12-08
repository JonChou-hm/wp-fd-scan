<?php
/**
 * @package Countries_Funfacts
 * @version 1.0.2
 */
/*
Plugin Name: Countries FunFacts
Description: This plugin will simply display a random funfact about a country, you can choose to display both name of country and it's funfact or just funcfact
of the country without country name. Short code to display funfact is [countryff-funfact] and to display country name is [countryff-name].
Author: Shehzad Nizamani
Version: 1.0.2
Author URI: https://www.upwork.com/freelancers/~01c658391ac8d56596
License: GPL
*/

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

function countryff_get_random_country() {
    $countries = array(
        "Pakistan",
        "Mexico",
        "Costa Rica",
        "Cuba",
        "Dominican Republic",
        "El Salvador",
        "Guatemala",
        "Honduras",
        "Nicaragua",
        "Panama",
        "Puerto Rico",
        "Argentina",
        "Bolivia",
        "Chile",
        "Colombia",
        "Ecuador",
        "Paraguay",
        "Peru",
        "Uruguay",
        "Venezuela",
        "Spain",
        "Equatorial Guinea",
        "France",
        "Belgium",
        "Monaco",
        "Benin",
        "Democratic Republic of the Congo",
        "Gabon",
        "Senegal",
        "Canada",
        "Germany",
        "Austria",
        "Liechtenstein",
        "Switzerland",
        "Italy",
        "San Marino",
        "Portugal",
        "Angola",
        "Brazil",
        "China",
        "Japan",
        "Saudia Arabia",
        "Jordan",
        "Iraq",
        "Oman",
        "Sudan",
        "Egypt",
        "Russia",
    );

    // get random country for which funfacts will be displayed
	return $countries[ mt_rand( 0, count( $countries ) - 1 ) ];
}

// get a random country for which we will be displaying funfact
$countryff_rand_country = countryff_get_random_country();

/**
 * function that takes in a country name as an example and returns funfact about that country
 */
function countryff_get_funfact($mycountry) {
    $file_name = str_replace(' ', '_', $mycountry);
    $file_path = plugin_dir_path(__FILE__)."funfact_json/{$file_name}.json";

    // read json file for this country
    // Get the file contents
    $json_content = file_get_contents($file_path);
    
    // Decode the JSON into a PHP array
    $data = json_decode($json_content);
    
    // Ensure the data is an array
    if (is_array($data) && !empty($data)) {
        // Select a random element and display it
        $random_element = wp_rand(0, count($data) - 1);
        return esc_html($data[$random_element]);
    }
}

// get random funfact about the country
function countryff_getfunfact_shortcode() {
    global $countryff_rand_country;
    $funfact = countryff_get_funfact($countryff_rand_country);
    return esc_html($funfact);
}

// get name of the country for which we have randomly chosen fun fact
function countryff_getname_shortcode() {
    global $countryff_rand_country;
    return $countryff_rand_country;
}

add_shortcode('countryff-funfact', 'countryff_getfunfact_shortcode');
add_shortcode('countryff-name', 'countryff_getname_shortcode');
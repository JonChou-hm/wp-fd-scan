<?php
/*
Plugin Name: German Posting Filter
Description: Zeigt Beiträge für Besuchende aus ausgewählten Ländern nicht an.
Version: 3.0
Author: Dr. Dominic Lindner
License: GPL-2.0+
License URI: http://www.gnu.org/licenses/gpl-2.0.html
Text Domain: german-posting-filter
Domain Path: /languages
*/
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly  
$country_code = "";
$allowed_countries = array('DE', 'AT', 'CH', 'BE', 'LUX', 'LIE');

load_plugin_textdomain('german-posting-filter', false, dirname(plugin_basename(__FILE__)) . '/languages/'); // Deutsch
load_plugin_textdomain('german-posting-filter', false, 'german-posting-filter/languages/'); // Englisch

// Funktion zur Überprüfung des Ländercodes
function GPF_check_country($country_code) {
    global $allowed_countries;
    $allowed_countries1 = $allowed_countries;
    $allowed_countries1[] = 'ERROR';
    $selected_countries = get_option('german_posting_selected_countries', array());
    // Wenn $selected_countries leer ist
    if (empty($selected_countries)) {
        return in_array($country_code, $allowed_countries1);
    } else {
        $allowed_countries2 = array_diff($allowed_countries1, $selected_countries);
        return in_array($country_code, $allowed_countries2);
    }
}

// Füge die Einstellungen zur WordPress-Seite hinzu
function GPF_add_german_posting_settings() {
    add_options_page(__('German Posting Settings', 'german-posting-filter'), __('German Posting Filter', 'german-posting-filter'), 'manage_options', 'german_posting_settings', 'GPF_render_german_posting_settings');
}
add_action('admin_menu', 'GPF_add_german_posting_settings');

// Funktion zur Anzeige der Einstellungsseite
function GPF_render_german_posting_settings() {
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('German Posting Settings', 'german-posting-filter'); ?></h1>
        <form method="post" action="options.php">
            <?php
                settings_fields('german_posting_settings_group');
                do_settings_sections('german_posting_settings_group');
            ?>
            <div>
                <?php submit_button(); ?>
            </div>
        </form>
    </div>
    <?php
}

// Füge Einstellungen hinzu und registriere die Einstellungsgruppe
function GPF_register_german_posting_settings() {
    register_setting('german_posting_settings_group', 'german_posting_api_key');
    register_setting('german_posting_settings_group', 'german_posting_content');
    register_setting('german_posting_settings_group', 'german_image_content');
    register_setting('german_posting_settings_group', 'german_posting_selected_countries');

    add_settings_section('german_posting_api_section', __('API Einstellungen', 'german-posting-filter'), 'GPF_render_api_section', 'german_posting_settings_group');
    add_settings_field('german_posting_api_key', __('API Schlüssel', 'german-posting-filter'), 'GPF_render_api_key_field', 'german_posting_settings_group', 'german_posting_api_section');

    add_settings_section('german_posting_content_section', __('Angezeigter Text', 'german-posting-filter'), 'GPF_render_content_section', 'german_posting_settings_group');
    add_settings_field('german_posting_content', __('Inhalt', 'german-posting-filter'), 'GPF_render_content_field', 'german_posting_settings_group', 'german_posting_content_section');
    add_settings_section('german_image_content_section', __('Beitragsbild', 'german-posting-filter'), 'GPF_render_image_section', 'german_posting_settings_group');
    add_settings_field('german_image_content', __('Bildurl', 'german-posting-filter'), 'GPF_render_image_field', 'german_posting_settings_group', 'german_image_content_section');
    add_settings_section('german_posting_country_section', __('Ausnahmen bei der Länderauswahl', 'german-posting-filter'), 'GPF_render_country_settings', 'german_posting_settings_group');
    
    // Hier die Logik zum Speichern der ausgewählten Länder einfügen
    if (isset($_POST['german_posting_selected_countries'])) {
        $selected_countries = $_POST['german_posting_selected_countries'];
        update_option('german_posting_selected_countries', $selected_countries);
    }
    add_settings_section('german_posting_cache_section', '', 'GPF_render_cache_section', 'german_posting_settings_group');
}
add_action('admin_init', 'GPF_register_german_posting_settings');



// Funktion zur Anzeige der API-Sektion
function GPF_render_api_section() {
    echo esc_html__('Gib deinen API-Schlüssel von IPinfo.io ein. Wenn du noch keinen API-Schlüssel hast, gehe zu <a href="https://ipinfo.io/" target="_blank">IPinfo.io</a> und folge den Anweisungen, um einen zu erhalten. Dieser ist kostenlos (Stand Oktober 2023) bis 50.000 Aufrufe pro Monat.', 'german-posting-filter');
}

function GPF_render_cache_section() {
    echo '<br>' . esc_html__('Hinweis: Falls du Cache Plugin installiert hast kann es sein, dass dir Blogartikel trotzdem angezeigt werden. Leere deswegen den Cache des Plugins und lade die Seite nochmal. Weiterhin werden eingeloggten User*innen alle Blogartikel angezeigt. Der Filter gilt nur für Lesende des Blogs.', 'german-posting-filter');
}

// Funktion zur Anzeige des API-Schlüssel-Felds
function GPF_render_api_key_field() {
    $api_key = get_option('german_posting_api_key');
    echo "<input type='text' name='german_posting_api_key' value='" . esc_attr($api_key) . "' />";
}

// Verwende den API-Schlüssel aus den Einstellungen im Code
function GPF_get_access_token() {
    return get_option('german_posting_api_key', 'default_api_key');
}

// Funktion zur Anzeige der German Posting Content Sektion
function GPF_render_content_section() {
    echo esc_html_e('Gib den alternativen Text ein, welche Menschen gezeigt wird, welche aus dem DACH-Raum stammen. Beispiel: Diese Seite ist von Ihrem Land nicht erreichbar! ODER Es tut uns leid, aber aus bestimmten Gründen ist der Zugriff von Ihrem Land aus nicht möglich.', 'german-posting-filter');
}

// Funktion zur Anzeige des German Posting Content Felds
function GPF_render_content_field() {
    $content = get_option('german_posting_content', '<h2> Leider nicht erreichbar! </h2><p>Diese Seite ist von Ihrem Land aus nicht erreichbar. Es tut uns leid, aufgrund bestimmter Einschränkungen ist der Zugriff von Ihrem aktuellen Standort aus nicht möglich.</p>');
    echo "<textarea name='german_posting_content' rows='5' cols='50'>" . esc_textarea($content) . "</textarea>";
}

// Funktion zur Anzeige der German Image Content Sektion
function GPF_render_image_section() {
    echo esc_html_e('Gib hier den vollständigen Pfad mit Domain für ein Bild an. Gibst du keinen Pfad an wird das Standard-Bild des Plugins verwendet.', 'german-posting-filter');
}

// Funktion zur Anzeige des German Posting Image Felds als Textfeld
function GPF_render_image_field() {
    $content = get_option('german_image_content');
    echo "<input type='text' size='70' name='german_image_content' value='" . esc_attr($content) . "' />";
}

function GPF_add_german_posting_scripts() {
    wp_enqueue_script('german-posting-script', plugins_url('german-posting-filter.js', __FILE__), array('jquery'), '1.0.0', true);
    wp_enqueue_style('german-posting-style', plugins_url('german-posting-filter.css', __FILE__), array(), '1.0.0', 'all');
}
add_action('admin_enqueue_scripts', 'GPF_add_german_posting_scripts');

function GPF_add_german_posting_meta_box() {
    add_meta_box('german-posting-meta-box', 'German Posting Filter', 'GPF_render_german_posting_meta_box', 'post', 'normal', 'high');
}
add_action('add_meta_boxes', 'GPF_add_german_posting_meta_box');

function GPF_render_german_posting_meta_box($post) {
    $german_post = get_post_meta($post->ID, '_german_post', true);
    ?>
    <label for="german_post"><?php esc_html_e('German Posting Filter', 'german-posting-filter'); ?></label>
    <input type="checkbox" id="german_post" name="german_post" <?php checked($german_post, 1); ?>>
    <br>
    <?php
}

function GPF_save_german_posting_data($post_id) {
    if (isset($_POST['german_post'])) {
        update_post_meta($post_id, '_german_post', 1);
    } else {
        delete_post_meta($post_id, '_german_post');
    }
}
add_action('save_post', 'GPF_save_german_posting_data');

function GPF_get_country_from_ip($ip) {
    global $country_code;

    if ($country_code != "") {
        return $country_code;
    }

    $access_token = GPF_get_access_token(); // Setze hier deinen API-Schlüssel von IPinfo.io ein
    $url = "http://ipinfo.io/{$ip}/country?token={$access_token}";

    // Verwendung der WordPress HTTP-API statt cURL
    $response = wp_remote_get($url);

    if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
        $body = wp_remote_retrieve_body($response);
        $country_code = trim($body);
    } else {
        // Im Fehlerfall Standardwert "DE" setzen
        $country_code = "DE";
    }

    return $country_code;
}

function GPF_modify_article_title($title) {
    if (is_single() && !is_user_logged_in()) {
        $post_id = get_the_ID();
        $german_post = get_post_meta($post_id, '_german_post', true);

        if ($german_post) {
            $user_ip = sanitize_text_field( $_SERVER['REMOTE_ADDR'] );
            if ( filter_var($user_ip, FILTER_VALIDATE_IP) ) {
                $country_code = GPF_get_country_from_ip($user_ip);
            } else {
                $country_code = "ERROR";
            }

            if (GPF_check_country($country_code)) {
                $title = "";
            }
        }
    }
    return $title;
}
add_filter('the_title', 'GPF_modify_article_title');

function GPF_modify_article_content($content) {
    if (is_single() && !is_user_logged_in()) {
        $post_id = get_the_ID();
        $german_post = get_post_meta($post_id, '_german_post', true);

        if ($german_post) {
            $user_ip = sanitize_text_field( $_SERVER['REMOTE_ADDR'] );
            if ( filter_var($user_ip, FILTER_VALIDATE_IP) ) {
                $country_code = GPF_get_country_from_ip($user_ip);
            } else {
                $country_code = "ERROR";
            }

            if (GPF_check_country($country_code)) {
                $custom_content = get_option('german_posting_content');
                $content = $custom_content;
            }
        }
    }

    return $content;
}
add_filter('the_content', 'GPF_modify_article_content');
function GPF_replace_post_thumbnail($content) {
    $user_image = get_option('german_image_content');
    $replacement_image_url = "";
    if ($user_image == "") {
        $replacement_image_url = plugins_url('german-post.jpg', __FILE__);
    } else {
        $replacement_image_url = $user_image;
    }
    
    if (is_single() && !is_user_logged_in()) {
        $post_id = get_the_ID();
        $german_post = get_post_meta($post_id, '_german_post', true);
        if ($german_post) {
            $user_ip = sanitize_text_field($_SERVER['REMOTE_ADDR']);
            if (filter_var($user_ip, FILTER_VALIDATE_IP)) {
                $country_code = GPF_get_country_from_ip($user_ip);
            } else {
                $country_code = "ERROR";
            }
            if (GPF_check_country($country_code)) {
                // Escape Alt-Text für Sicherheit
                $escaped_alt = esc_attr('German Filter Picture');
                // Ersetze das Thumbnail mit dem Ersatzbild
                $content = '<img src="' . $replacement_image_url . '" alt="' . $escaped_alt . '">';
            }
        }
    }
    return $content;
}
add_filter('post_thumbnail_html', 'GPF_replace_post_thumbnail');

// Funktion zur Anzeige der Einstellungen für die ausgewählten Länder
function GPF_render_country_settings() {
    ?>
    <p><?php esc_html_e('Wähle die Länder aus, für die das trotzdem erreichbar sein sollen:', 'german-posting-filter'); ?></p>
    <?php GPF_render_country_checkboxes(); ?>
    <?php
}

function GPF_render_country_checkboxes() {
    global $allowed_countries;
    $selected_countries = get_option('german_posting_selected_countries', array());

    // Wenn $selected_countries nicht leer ist, führe die foreach-Schleife durch
    if (!empty($selected_countries)) {
        foreach ($allowed_countries as $country) {
            $checked = in_array($country, $selected_countries) ? 'checked' : '';
            echo "<label><input type='checkbox' name='german_posting_selected_countries[]' value='$country' $checked> $country</label><br>";
        }
    } else {
     foreach ($allowed_countries as $country) { echo "<label><input type='checkbox' name='german_posting_selected_countries[]' value='$country'> $country</label><br>";}}
}

?>
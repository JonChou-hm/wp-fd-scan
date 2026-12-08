<?php
/**
   Plugin Name: Easy Custom 404 Page
   Description: Allows you to select a custom page to display instead of the default 404 error.
   Version: 1.1
   Author: ReorMadrid
   Author URI: https://www.reormadrid.com
   License: GPLv2 or later
   License URI: http://www.gnu.org/licenses/gpl-2.0.html
   Text Domain: easy-custom-404
   Domain Path: /languages
 */

// No se permite cargar directamente. 
// Direct access is not allowed.
if ( ! defined( 'ABSPATH' ) ) {
    die( '-1' );
}

// Menú en administración.
// Administration menu.
function easy_custom_404_settings() {
    add_options_page(
        'Easy Custom 404 Error Page', 
        'Easy Custom 404 Error Page', 
        'manage_options', 
        'easy_custom-404-page', 
        'easy_custom_404_settings_page'
    );
}
add_action('admin_menu', 'easy_custom_404_settings');

// Configuración de la página 404 en la administración.
// 404 Page configuration in the administration panel.
function easy_custom_404_settings_page() {
    if (isset($_POST['easy_custom_404'])) {
        check_admin_referer('easy_custom_404_nonce'); // Seguridad
        update_option('easy_custom_404', intval($_POST['easy_custom_404']));
        echo '<div class="updated"><p>' . esc_html__('Configuración guardada.', 'easy-custom-404') . '</p></div>';
    }
    $selected_page = get_option('easy_custom_404');
    $pages = get_pages();
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Configurar Página 404 Personalizada', 'easy-custom-404'); ?></h1>
        <form method="post">
            <?php wp_nonce_field('easy_custom_404_nonce'); ?>
            <label for="easy_custom_404"><?php esc_html_e('Selecciona una página:', 'easy-custom-404'); ?></label>
            <select name="easy_custom_404" id="easy_custom_404_page">
                <option value="">-- <?php esc_html_e('Seleccionar página', 'easy-custom-404'); ?> --</option>
                <?php foreach ($pages as $page) { ?>
                    <option value="<?php echo esc_attr($page->ID); ?>" <?php selected($selected_page, $page->ID); ?>>
                        <?php echo esc_html($page->post_title); ?>
                    </option>
                <?php } ?>
            </select>
            <br><br>
            <input type="submit" value="<?php esc_attr_e('Guardar Cambios', 'easy-custom-404'); ?>" class="button button-primary">
        </form>
    </div>
<?php
}

function easy_custom_404_template() {
    if (is_404()) {
        $custom_404_page_id = get_option('easy_custom_404');
        if ($custom_404_page_id) {
            // Marcamos la cabecera de la página como 404 para que Google y demás buscadores lo reconozan bien.
	    // We mark the page header as 404 so that Google and other search engines recognize it correctly.
            status_header(404);
            nocache_headers();
            // Cargamos la pagina seleccionada.
	    // We load the selected page.
            global $wp_query;
            $wp_query->query([
                'page_id' => $custom_404_page_id,
                'post_type' => 'page'
            ]);
            // Cargamos la plantilla estándar del tema.
	    // We load the theme's standard template.
            include get_page_template();
            exit();
        }
    }
}
add_action('template_redirect', 'easy_custom_404_template');
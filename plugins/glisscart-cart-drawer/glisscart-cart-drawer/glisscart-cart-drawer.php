<?php
/**
 * Plugin Name: GlissCart — Cart Drawer & Side Cart
 * Description: Adds a slide-out WooCommerce cart drawer with Elementor integration, live cart controls, cart count, add-to-cart notices and checkout access.
 * Version: 0.4.4
 * Author: MarkjnrStudio
 * Author URI: https://markjnr.com/
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: glisscart-cart-drawer
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'GLISSCART_VERSION', '0.4.4' );
define( 'GLISSCART_FILE', __FILE__ );
define( 'GLISSCART_DIR', plugin_dir_path( __FILE__ ) );

/**
 * Enqueue local GlissCart styles and scripts through WordPress.
 * The original cart behaviour is retained; executable code and styles are
 * served from local assets, with dynamic URLs passed through WordPress' inline
 * script API instead of raw script tags printed in page output.
 */
function glisscart_enqueue_frontend_assets() {
    if ( is_admin() || ( ! class_exists( 'WooCommerce' ) && ! function_exists( 'WC' ) ) ) {
        return;
    }

    $version = GLISSCART_VERSION;

    // Load the isolation layer first, followed by the original cart component styles.
    wp_enqueue_style(
        'glisscart-isolation',
        plugins_url( 'assets/glisscart-isolation.css', __FILE__ ),
        array(),
        $version
    );

    $styles = array(
        'glisscart-notification'  => 'assets/glisscart-notification.css',
        'glisscart-integration'   => 'assets/glisscart-integration.css',
        'glisscart-cart-renderer' => 'assets/glisscart-cart-renderer.css',
        'glisscart-checkout'      => 'assets/glisscart-checkout.css',
    );

    $previous_style = 'glisscart-isolation';
    foreach ( $styles as $handle => $relative_path ) {
        wp_enqueue_style(
            $handle,
            plugins_url( $relative_path, __FILE__ ),
            array( $previous_style ),
            $version
        );
        $previous_style = $handle;
    }

    wp_register_script(
        'glisscart-runtime-config',
        plugins_url( 'assets/glisscart-runtime-config.js', __FILE__ ),
        array(),
        $version,
        true
    );
    wp_enqueue_script( 'glisscart-runtime-config' );

    $runtime_config = array(
        'cartApiUrl'    => rest_url( 'wc/store/v1/cart' ),
        'updateItemUrl' => rest_url( 'wc/store/v1/cart/update-item' ),
        'removeItemUrl' => rest_url( 'wc/store/v1/cart/remove-item' ),
        'checkoutUrl'   => function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : '',
        'shopUrl'       => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ),
    );

    wp_add_inline_script(
        'glisscart-runtime-config',
        'window.GlissCartSettings = ' . wp_json_encode( $runtime_config ) . ';',
        'before'
    );

    $scripts = array(
        'glisscart-cart-renderer' => 'assets/glisscart-cart-renderer.js',
        'glisscart-notification'  => 'assets/glisscart-notification.js',
        'glisscart-integration'   => 'assets/glisscart-integration.js',
        'glisscart-checkout'      => 'assets/glisscart-checkout.js',
        'glisscart-quantity'      => 'assets/glisscart-quantity.js',
        'glisscart-remove-item'   => 'assets/glisscart-remove-item.js',
        'glisscart-isolation'     => 'assets/glisscart-isolation.js',
    );

    foreach ( $scripts as $handle => $relative_path ) {
        wp_enqueue_script(
            $handle,
            plugins_url( $relative_path, __FILE__ ),
            array( 'glisscart-runtime-config' ),
            $version,
            true
        );
    }
}
add_action( 'wp_enqueue_scripts', 'glisscart_enqueue_frontend_assets', 100 );

/** Enqueue dashboard styles only on the GlissCart settings screen. */
function glisscart_enqueue_admin_styles( $hook_suffix ) {
    if ( 'toplevel_page_glisscart-cart-drawer' !== $hook_suffix ) {
        return;
    }

    wp_enqueue_style(
        'glisscart-admin',
        plugins_url( 'assets/glisscart-admin.css', __FILE__ ),
        array(),
        GLISSCART_VERSION
    );
}
add_action( 'admin_enqueue_scripts', 'glisscart_enqueue_admin_styles' );

/**
 * Load the server-side integration logic needed by GlissCart.
 * Front-end JavaScript and CSS are stored in local assets and enqueued above.
 * Do not activate separate Code Snippets copies of the original snippets.
 */
function glisscart_load_original_php() {
    if ( ! class_exists( 'WooCommerce' ) && ! function_exists( 'WC' ) ) {
        return;
    }

    // Avoid a fatal error if the same source snippets are still enabled elsewhere.
    $source_functions = array(
        'ecommercecart_store_pending_notification',
        'glisscart_store_pending_notification',
        'ecommercecart_add_notification_script',
        'ecommercecart_cart_count_badge_script',
        'ecommercecart_modern_cart_shortcode',
        'glisscart_modern_cart_shortcode',
        'ecommercecart_cart_summary_shortcode',
        'glisscart_cart_summary_shortcode',
        'ecommercecart_cart_checkout_script',
        'ecommercecart_cart_quantity_script',
        'ecommercecart_cart_remove_script',
    );

    foreach ( $source_functions as $source_function ) {
        if ( function_exists( $source_function ) ) {
            $GLOBALS['glisscart_duplicate_source_functions'] = true;
            return;
        }
    }

    require_once GLISSCART_DIR . 'includes/ecommercecart-add-to-cart-notification.code-snippets.php';
    require_once GLISSCART_DIR . 'includes/ecommercecart-core.code-snippets.php';
}
add_action( 'plugins_loaded', 'glisscart_load_original_php', 20 );

/** Warn administrators when matching snippets are already loaded elsewhere. */
function glisscart_duplicate_source_notice() {
    if ( empty( $GLOBALS['glisscart_duplicate_source_functions'] ) || ! current_user_can( 'manage_options' ) ) {
        return;
    }
    ?>
    <div class="notice notice-error"><p><?php esc_html_e( 'GlissCart did not load its bundled cart integration because matching EcommerceCart functions are already active. Disable the duplicate snippets in Code Snippets or your custom code, then reload the page.', 'glisscart-cart-drawer' ); ?></p></div>
    <?php
}
add_action( 'admin_notices', 'glisscart_duplicate_source_notice' );

function glisscart_is_elementor_pro_active() {
    return defined( 'ELEMENTOR_PRO_VERSION' ) || class_exists( '\ElementorPro\Plugin' );
}

function glisscart_find_template_id() {
    $stored = absint( get_option( 'glisscart_template_id', 0 ) );
    if (
        $stored &&
        get_post( $stored ) &&
        'elementor_library' === get_post_type( $stored ) &&
        'popup' === get_post_meta( $stored, '_elementor_template_type', true )
    ) {
        return $stored;
    }

    $posts = get_posts(
        array(
            'post_type'      => 'elementor_library',
            'post_status'    => array( 'publish', 'draft', 'private' ),
            'posts_per_page' => 100,
            'meta_query'     => array(
                array(
                    'key'   => '_elementor_template_type',
                    'value' => 'popup',
                ),
            ),
            'orderby'        => 'date',
            'order'          => 'DESC',
        )
    );

    foreach ( $posts as $post ) {
        $data = get_post_meta( $post->ID, '_elementor_data', true );
        if ( is_string( $data ) && false !== strpos( $data, 'ecommercecart-cart-products' ) ) {
            $id = (int) $post->ID;
            update_option( 'glisscart_template_id', $id );
            return $id;
        }
    }

    return 0;
}

/**
 * Mark the imported popup as the active GlissCart drawer and remove the
 * previous tracked GlissCart drawer only after a valid new popup exists.
 * Other Elementor popups are left alone.
 */
function glisscart_finalize_imported_template( $new_id, $previous_id = 0 ) {
    $new_id = absint( $new_id );
    $new_post = get_post( $new_id );

    if (
        ! $new_post ||
        'elementor_library' !== $new_post->post_type ||
        'popup' !== get_post_meta( $new_id, '_elementor_template_type', true )
    ) {
        return 0;
    }

    if ( 'publish' !== $new_post->post_status ) {
        wp_update_post( array( 'ID' => $new_id, 'post_status' => 'publish' ) );
    }

    update_option( 'glisscart_template_id', $new_id );

    $previous_id = absint( $previous_id );
    if ( $previous_id && $previous_id !== $new_id ) {
        $previous_post = get_post( $previous_id );
        $previous_data = get_post_meta( $previous_id, '_elementor_data', true );
        $previous_type = get_post_meta( $previous_id, '_elementor_template_type', true );

        if (
            $previous_post &&
            'elementor_library' === $previous_post->post_type &&
            'popup' === $previous_type &&
            is_string( $previous_data ) &&
            false !== strpos( $previous_data, 'ecommercecart-cart-products' )
        ) {
            wp_delete_post( $previous_id, true );
        }
    }

    return $new_id;
}

/** Locate a newly imported GlissCart popup when Elementor returns no usable ID. */
function glisscart_find_new_imported_template_id( $exclude_id = 0 ) {
    $exclude_id = absint( $exclude_id );
    $posts = get_posts(
        array(
            'post_type'      => 'elementor_library',
            'post_status'    => array( 'publish', 'draft', 'private' ),
            'posts_per_page' => 100,
            'meta_query'     => array(
                array(
                    'key'   => '_elementor_template_type',
                    'value' => 'popup',
                ),
            ),
            'orderby'        => 'date',
            'order'          => 'DESC',
        )
    );

    foreach ( $posts as $post ) {
        if ( (int) $post->ID === $exclude_id ) {
            continue;
        }
        $data = get_post_meta( $post->ID, '_elementor_data', true );
        if ( is_string( $data ) && false !== strpos( $data, 'ecommercecart-cart-products' ) ) {
            return (int) $post->ID;
        }
    }

    return 0;
}

/**
 * Set the bundled local close-icon URL on the custom SVG icon in the template.
 * The distributed JSON stores an empty URL so it has no external asset dependency.
 *
 * @param array  $elements Elementor template element tree, passed by reference.
 * @param string $icon_url Local URL for the bundled SVG asset.
 * @return bool Whether the close icon element was updated.
 */
function glisscart_set_bundled_close_icon_url( &$elements, $icon_url ) {
    $updated = false;

    foreach ( $elements as &$element ) {
        if ( ! is_array( $element ) ) {
            continue;
        }

        $classes = '';
        if ( isset( $element['settings']['_css_classes'] ) && is_string( $element['settings']['_css_classes'] ) ) {
            $classes = $element['settings']['_css_classes'];
        }

        $is_close_icon = isset( $element['widgetType'] )
            && 'icon' === $element['widgetType']
            && in_array( 'custom-close-btn', preg_split( '/\s+/', trim( $classes ) ), true )
            && isset( $element['settings']['selected_icon']['library'] )
            && 'svg' === $element['settings']['selected_icon']['library']
            && isset( $element['settings']['selected_icon']['value'] )
            && is_array( $element['settings']['selected_icon']['value'] );

        if ( $is_close_icon ) {
            $element['settings']['selected_icon']['value']['url'] = $icon_url;
            $updated = true;
        }

        if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) {
            if ( glisscart_set_bundled_close_icon_url( $element['elements'], $icon_url ) ) {
                $updated = true;
            }
        }
    }
    unset( $element );

    return $updated;
}

/**
 * Import the Elementor JSON after injecting the bundled SVG URL into the
 * in-memory template data. The package itself contains no remote icon URL.
 */
function glisscart_import_original_template() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return new WP_Error( 'glisscart_forbidden', __( 'You do not have permission to install the GlissCart Cart Drawer template.', 'glisscart-cart-drawer' ) );
    }

    if ( ! class_exists( '\Elementor\Plugin' ) || ! glisscart_is_elementor_pro_active() ) {
        return new WP_Error( 'glisscart_elementor_required', __( 'Elementor and Elementor Pro must both be active before installing the original popup template.', 'glisscart-cart-drawer' ) );
    }

    $path = GLISSCART_DIR . 'templates/glisscart-cart-drawer.json';
    if ( ! file_exists( $path ) || ! is_readable( $path ) ) {
        return new WP_Error( 'glisscart_template_missing', __( 'The GlissCart Cart Drawer template JSON could not be found.', 'glisscart-cart-drawer' ) );
    }

    $json = file_get_contents( $path );
    $template_data = ( false !== $json ) ? json_decode( $json, true ) : null;
    if ( ! is_array( $template_data ) ) {
        return new WP_Error( 'glisscart_template_invalid', __( 'The original Elementor Cart Drawer JSON could not be read or parsed.', 'glisscart-cart-drawer' ) );
    }

    $bundled_icon_path = GLISSCART_DIR . 'assets/close-circle-svgrepo-com.svg';
    if ( ! file_exists( $bundled_icon_path ) || ! is_readable( $bundled_icon_path ) ) {
        return new WP_Error( 'glisscart_icon_missing', __( 'The bundled close-icon SVG could not be found.', 'glisscart-cart-drawer' ) );
    }

    $bundled_icon_url = esc_url_raw( plugins_url( 'assets/close-circle-svgrepo-com.svg', __FILE__ ) );
    if (
        empty( $template_data['content'] ) ||
        ! is_array( $template_data['content'] ) ||
        ! glisscart_set_bundled_close_icon_url( $template_data['content'], $bundled_icon_url )
    ) {
        return new WP_Error( 'glisscart_close_icon_not_found', __( 'The bundled close icon could not be assigned to the template. Please check the GlissCart template file.', 'glisscart-cart-drawer' ) );
    }

    $json = wp_json_encode( $template_data );
    if ( false === $json ) {
        return new WP_Error( 'glisscart_template_encode_failed', __( 'The GlissCart Cart Drawer template could not be prepared for import.', 'glisscart-cart-drawer' ) );
    }

    // Remember the previous tracked popup so it can be replaced after import succeeds.
    $previous_template_id = glisscart_find_template_id();

    $manager = \Elementor\Plugin::instance()->templates_manager;
    if ( ! is_object( $manager ) || ! method_exists( $manager, 'import_template' ) ) {
        return new WP_Error( 'glisscart_import_api', __( 'This Elementor version does not expose the expected template import API.', 'glisscart-cart-drawer' ) );
    }

    try {
        $result = $manager->import_template(
            array(
                'fileData' => base64_encode( $json ),
                'fileName' => 'glisscart-cart-drawer.json',
            )
        );
    } catch ( \Throwable $e ) {
        return new WP_Error(
            'glisscart_import_exception',
            sprintf(
                /* translators: %s: Error message returned by Elementor. */
                __( 'Elementor could not import the template: %s', 'glisscart-cart-drawer' ),
                $e->getMessage()
            )
        );
    }

    $ids = array();
    if ( is_numeric( $result ) ) {
        $ids[] = (int) $result;
    } elseif ( is_array( $result ) ) {
        array_walk_recursive(
            $result,
            function ( $value ) use ( &$ids ) {
                if ( is_numeric( $value ) && (int) $value > 0 ) {
                    $ids[] = (int) $value;
                }
            }
        );
    }

    foreach ( array_unique( $ids ) as $id ) {
        $finalized_id = glisscart_finalize_imported_template( $id, $previous_template_id );
        if ( $finalized_id ) {
            return $finalized_id;
        }
    }

    // Fallback: find the new popup by its cart product class, excluding the previous one.
    $found = glisscart_find_new_imported_template_id( $previous_template_id );
    if ( $found ) {
        return glisscart_finalize_imported_template( $found, $previous_template_id );
    }

    return new WP_Error( 'glisscart_import_result_unknown', __( 'Elementor returned from the import, but GlissCart could not identify the imported template. Check Templates > Saved Templates in WordPress.', 'glisscart-cart-drawer' ) );
}

function glisscart_handle_admin_action() {
    if ( ! is_admin() || ! isset( $_GET['page'] ) || 'glisscart-cart-drawer' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
        return;
    }

    if ( ! isset( $_POST['glisscart_action'] ) || 'import_original_template' !== sanitize_key( wp_unslash( $_POST['glisscart_action'] ) ) ) {
        return;
    }

    check_admin_referer( 'glisscart_import_original_template' );

    $result = glisscart_import_original_template();
    if ( is_wp_error( $result ) ) {
        set_transient(
            'glisscart_admin_notice_' . get_current_user_id(),
            array( 'type' => 'error', 'message' => $result->get_error_message() ),
            60
        );
    } else {
        set_transient(
            'glisscart_admin_notice_' . get_current_user_id(),
            array( 'type' => 'success', 'message' => __( 'The GlissCart Cart Drawer template was imported with its bundled close icon linked locally. The previous tracked GlissCart popup was replaced after successful import.', 'glisscart-cart-drawer' ) ),
            60
        );
    }

    wp_safe_redirect( admin_url( 'admin.php?page=glisscart-cart-drawer' ) );
    exit;
}
add_action( 'admin_init', 'glisscart_handle_admin_action' );

function glisscart_admin_menu() {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none"><path d="M8.8 8V6.5a3.2 3.2 0 0 1 6.4 0V8" stroke="#ffffff" stroke-width="1.35" stroke-linecap="round"/><path d="M6.7 9.4h10.6l1.2 9.4a1.5 1.5 0 0 1-1.5 1.7H7a1.5 1.5 0 0 1-1.5-1.7l1.2-9.4Z" fill="none" stroke="#ffffff" stroke-width="1.35" stroke-linejoin="round"/></svg>';
    $icon = 'data:image/svg+xml;base64,' . base64_encode( $svg );

    add_menu_page(
        __( 'GlissCart', 'glisscart-cart-drawer' ),
        __( 'GlissCart', 'glisscart-cart-drawer' ),
        'manage_options',
        'glisscart-cart-drawer',
        'glisscart_render_admin_page',
        $icon,
        58
    );
}
add_action( 'admin_menu', 'glisscart_admin_menu' );

function glisscart_render_admin_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $woo_ok       = class_exists( 'WooCommerce' ) || function_exists( 'WC' );
    $elementor_ok = class_exists( '\Elementor\Plugin' );
    $pro_ok       = glisscart_is_elementor_pro_active();
    $template_id  = glisscart_find_template_id();
    $notice       = get_transient( 'glisscart_admin_notice_' . get_current_user_id() );
    if ( $notice ) {
        delete_transient( 'glisscart_admin_notice_' . get_current_user_id() );
    }
    ?>
    <div class="wrap glisscart-cart-drawer-admin">
        

        <div class="glisscart-cart-drawer-brand">
            <span class="glisscart-cart-drawer-brand-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M8.8 8V6.5a3.2 3.2 0 0 1 6.4 0V8" stroke="currentColor" stroke-width="1.35" stroke-linecap="round"/>
                    <path d="M6.7 9.4h10.6l1.2 9.4a1.5 1.5 0 0 1-1.5 1.7H7a1.5 1.5 0 0 1-1.5-1.7l1.2-9.4Z" stroke="currentColor" stroke-width="1.35" stroke-linejoin="round"/>
                </svg>
            </span>
            <div>
                <h1><?php esc_html_e( 'GlissCart', 'glisscart-cart-drawer' ); ?> <span class="glisscart-cart-drawer-code">v<?php echo esc_html( GLISSCART_VERSION ); ?></span></h1>
                <p><?php esc_html_e( 'Built by MarkjnrStudio', 'glisscart-cart-drawer' ); ?></p>
            </div>
        </div>

        <?php if ( $notice && is_array( $notice ) ) : ?>
            <div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> is-dismissible"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
        <?php endif; ?>

        <div class="glisscart-cart-drawer-grid">
            <section class="glisscart-cart-drawer-panel">
                <h2><?php esc_html_e( 'Overview', 'glisscart-cart-drawer' ); ?></h2>
                <p class="glisscart-cart-drawer-muted"><?php esc_html_e( 'Product status and setup requirements.', 'glisscart-cart-drawer' ); ?></p>
                <p class="glisscart-cart-drawer-status <?php echo $woo_ok ? 'glisscart-cart-drawer-ok' : 'glisscart-cart-drawer-missing'; ?>"><?php esc_html_e( 'WooCommerce:', 'glisscart-cart-drawer' ); ?> <?php echo esc_html( $woo_ok ? __( 'Active', 'glisscart-cart-drawer' ) : __( 'Required', 'glisscart-cart-drawer' ) ); ?></p>
                <p class="glisscart-cart-drawer-status <?php echo $elementor_ok ? 'glisscart-cart-drawer-ok' : 'glisscart-cart-drawer-missing'; ?>"><?php esc_html_e( 'Elementor:', 'glisscart-cart-drawer' ); ?> <?php echo esc_html( $elementor_ok ? __( 'Active', 'glisscart-cart-drawer' ) : __( 'Required', 'glisscart-cart-drawer' ) ); ?></p>
                <p class="glisscart-cart-drawer-status <?php echo $pro_ok ? 'glisscart-cart-drawer-ok' : 'glisscart-cart-drawer-missing'; ?>"><?php esc_html_e( 'Elementor Pro:', 'glisscart-cart-drawer' ); ?> <?php echo esc_html( $pro_ok ? __( 'Active', 'glisscart-cart-drawer' ) : __( 'Required', 'glisscart-cart-drawer' ) ); ?></p>
                <p class="glisscart-cart-drawer-muted"><?php esc_html_e( 'GlissCart preserves the supplied cart layout and integration logic, uses a bundled close-icon asset, and adds scoped CSS isolation to reduce conflicts with global theme and Elementor styles.', 'glisscart-cart-drawer' ); ?></p>
            </section>

            <section class="glisscart-cart-drawer-panel" id="cart-drawer">
                <h2><?php esc_html_e( 'Cart Drawer', 'glisscart-cart-drawer' ); ?></h2>
                <?php if ( $template_id ) : ?>
                    <p class="glisscart-cart-drawer-status glisscart-cart-drawer-ok"><?php
                        printf(
                            /* translators: %s: Elementor template ID. */
                            esc_html__( 'Template detected (ID %s).', 'glisscart-cart-drawer' ),
                            esc_html( (string) absint( $template_id ) )
                        );
                    ?></p>
                    <p><a class="button button-primary" href="<?php echo esc_url( get_edit_post_link( $template_id, '' ) ); ?>"><?php esc_html_e( 'Edit Cart Drawer in Elementor', 'glisscart-cart-drawer' ); ?></a></p>
                    <p class="glisscart-cart-drawer-muted"><?php esc_html_e( 'Installing the supplied JSON replaces the previously tracked GlissCart popup after the new template imports successfully.', 'glisscart-cart-drawer' ); ?></p>
                <?php else : ?>
                    <p class="glisscart-cart-drawer-muted"><?php esc_html_e( 'Import the Elementor Cart Drawer popup JSON into the Elementor template library.', 'glisscart-cart-drawer' ); ?></p>
                <?php endif; ?>
                <form method="post">
                    <?php wp_nonce_field( 'glisscart_import_original_template' ); ?>
                    <input type="hidden" name="glisscart_action" value="import_original_template">
                    <button class="button <?php echo $template_id ? '' : 'button-primary'; ?>" type="submit" <?php disabled( ! $elementor_ok || ! $pro_ok ); ?>>
                        <?php echo esc_html( $template_id ? __( 'Replace Cart Drawer Template', 'glisscart-cart-drawer' ) : __( 'Install GlissCart Cart Drawer Template', 'glisscart-cart-drawer' ) ); ?>
                    </button>
                </form>
                <?php if ( ! $elementor_ok || ! $pro_ok ) : ?>
                    <p class="glisscart-cart-drawer-muted"><?php esc_html_e( 'Activate Elementor and Elementor Pro before installing the popup template.', 'glisscart-cart-drawer' ); ?></p>
                <?php endif; ?>
            </section>

            <section class="glisscart-cart-drawer-panel" id="settings">
                <h2><?php esc_html_e( 'Settings & Integrations', 'glisscart-cart-drawer' ); ?></h2>
                <p><?php esc_html_e( 'Use Elementor’s Popup dynamic action on your header cart icon to open the imported Cart Drawer template.', 'glisscart-cart-drawer' ); ?></p>
                <div class="glisscart-cart-drawer-step"><span class="glisscart-cart-drawer-step-num">1</span><div><strong><?php esc_html_e( 'Open your header in Elementor.', 'glisscart-cart-drawer' ); ?></strong><br><?php esc_html_e( 'Choose the icon widget in your header.', 'glisscart-cart-drawer' ); ?></div></div>
                <div class="glisscart-cart-drawer-step"><span class="glisscart-cart-drawer-step-num">2</span><div><strong><?php esc_html_e( 'Add the counter CSS class to your cart icon widget.', 'glisscart-cart-drawer' ); ?></strong><br><?php esc_html_e( 'Add this class so the supplied PHP can attach the cart count badge:', 'glisscart-cart-drawer' ); ?> <span class="glisscart-cart-drawer-code">ecommercecart-cart-icon</span></div></div>
                <div class="glisscart-cart-drawer-step"><span class="glisscart-cart-drawer-step-num">3</span><div><strong><?php esc_html_e( 'Connect the click action.', 'glisscart-cart-drawer' ); ?></strong><br><?php esc_html_e( 'Use Elementor’s Popup dynamic action to open the imported Cart Drawer popup.', 'glisscart-cart-drawer' ); ?></div></div>
            </section>
        </div>

        <section class="glisscart-cart-drawer-panel glisscart-cart-drawer-panel-spaced">
            <h2><?php esc_html_e( 'Setup Checklist', 'glisscart-cart-drawer' ); ?></h2>
            <div class="glisscart-cart-drawer-step"><span class="glisscart-cart-drawer-step-num">1</span><div><?php esc_html_e( 'Install and activate WooCommerce, Elementor and Elementor Pro.', 'glisscart-cart-drawer' ); ?></div></div>
            <div class="glisscart-cart-drawer-step"><span class="glisscart-cart-drawer-step-num">2</span><div><?php esc_html_e( 'Install the GlissCart Cart Drawer template above.', 'glisscart-cart-drawer' ); ?></div></div>
            <div class="glisscart-cart-drawer-step"><span class="glisscart-cart-drawer-step-num">3</span><div><?php esc_html_e( 'Add the ecommercecart-cart-icon CSS class to your header cart icon and connect it to the imported popup using Elementor’s Popup dynamic action.', 'glisscart-cart-drawer' ); ?></div></div>
            <div class="glisscart-cart-drawer-step"><span class="glisscart-cart-drawer-step-num">4</span><div><?php esc_html_e( 'Test adding a product, opening the drawer, changing quantity, removing an item and proceeding to checkout.', 'glisscart-cart-drawer' ); ?></div></div>
            <p class="glisscart-cart-drawer-muted"><strong><?php esc_html_e( 'Previously used the manual EcommerceCart snippets?', 'glisscart-cart-drawer' ); ?></strong> <?php esc_html_e( 'Disable separately enabled Code Snippets copies of those snippets before using GlissCart. This is only necessary if you previously installed them manually.', 'glisscart-cart-drawer' ); ?></p>
        </section>

        <section class="glisscart-cart-drawer-panel glisscart-cart-drawer-panel-spaced" id="troubleshooting">
            <h2><?php esc_html_e( 'Cache Troubleshooting', 'glisscart-cart-drawer' ); ?></h2>
            <p><?php esc_html_e( 'If cart contents, the header counter or quantity updates appear stale while using LiteSpeed Cache, exclude the WooCommerce Store API cart route from caching.', 'glisscart-cart-drawer' ); ?></p>
            <p><?php esc_html_e( 'Go to LiteSpeed Cache → Cache → Excludes → Do Not Cache URIs, add this path on a new line, save, and purge the cache once:', 'glisscart-cart-drawer' ); ?></p>
            <p><code class="glisscart-cart-drawer-code">^/wp-json/wc/store/v1/cart</code></p>
            <p class="glisscart-cart-drawer-muted"><?php esc_html_e( 'This is a site or host caching setting. Test the cart on desktop and mobile after applying the exclusion.', 'glisscart-cart-drawer' ); ?></p>
        </section>
    </div>
    <?php
}

register_activation_hook(
    __FILE__,
    function () {
        update_option( 'glisscart_version', GLISSCART_VERSION );
    }
);

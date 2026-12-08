<?php
defined( 'ABSPATH' ) || exit;

add_action( 'admin_enqueue_scripts', static function ( $hook ) {
    if ( 'toplevel_page_clavyz-easy-mobile-menu' !== $hook ) {
        return;
    }
    wp_enqueue_style( 'clavyz-easy-mobile-menu-setup', CLAVYZ_EASY_MOBILE_MENU_URL . 'assets/css/setup.css', array(), CLAVYZ_EASY_MOBILE_MENU_VERSION . '.promo.2' );
    wp_enqueue_script( 'clavyz-easy-mobile-menu-setup', CLAVYZ_EASY_MOBILE_MENU_URL . 'assets/js/setup.js', array(), CLAVYZ_EASY_MOBILE_MENU_VERSION . '.backend.5', true );
} );

function clavyz_easy_mobile_menu_verify_setup_request(): void {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You are not allowed to perform this action.', 'clavyz-easy-mobile-menu-lite' ), '', array( 'response' => 403 ) );
    }
    check_admin_referer( 'clavyz_easy_mobile_menu_setup', 'vmm_setup_nonce' );
}

function clavyz_easy_mobile_menu_setup_input(): array {
    // Nonce and capability checks are also required in the input helper, so every caller is covered.
    clavyz_easy_mobile_menu_verify_setup_request();
    return clavyz_easy_mobile_menu_clean_settings( isset( $_POST['vmm'] ) && is_array( $_POST['vmm'] ) ? wp_unslash( $_POST['vmm'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- The helper verifies capability and nonce; clean_settings validates known fields.
}

add_action( 'admin_post_clavyz_easy_mobile_menu_save_setup', static function () {
    clavyz_easy_mobile_menu_verify_setup_request();
    if ( 'post' !== sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
        wp_die( esc_html__( 'Invalid request.', 'clavyz-easy-mobile-menu-lite' ), '', array( 'response' => 405 ) );
    }
    $settings = array_diff_key( clavyz_easy_mobile_menu_saved_settings(), clavyz_easy_mobile_menu_fields() ) + clavyz_easy_mobile_menu_setup_input();
    update_option( 'clavyz_easy_mobile_menu_settings', $settings, false );
    wp_safe_redirect( admin_url( 'admin.php?page=clavyz-easy-mobile-menu&vmm-saved=1#vmm-setup' ) );
    exit;
} );

add_action( 'admin_post_clavyz_easy_mobile_menu_preview_setup', static function () {
    clavyz_easy_mobile_menu_verify_setup_request();
    $settings = 'post' === sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ? clavyz_easy_mobile_menu_setup_input() : clavyz_easy_mobile_menu_settings();
    nocache_headers();
    clavyz_easy_mobile_menu_enqueue_frontend();
    ?>
    <!doctype html>
    <html <?php language_attributes(); ?>>
    <head>
        <meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?php esc_html_e( 'Menu preview', 'clavyz-easy-mobile-menu-lite' ); ?></title>
        <?php
        wp_register_style( 'clavyz-easy-mobile-menu-demo', CLAVYZ_EASY_MOBILE_MENU_URL . 'assets/css/preview-demo.css', array( 'clavyz-easy-mobile-menu-public' ), CLAVYZ_EASY_MOBILE_MENU_VERSION );
        wp_print_styles( array( 'clavyz-easy-mobile-menu-public', 'clavyz-easy-mobile-menu-demo' ) );
        ?>

    </head>
    <body data-vmm-preview-open="<?php echo esc_attr( 'post' === sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) && '1' === sanitize_text_field( wp_unslash( $_POST['vmm_preview_open'] ?? '' ) ) ? '1' : '0' );  /* phpcs:ignore WordPress.Security.NonceVerification -- The preview action verifies its nonce before rendering. */ ?>">
        <?php
        $markup = new WP_HTML_Tag_Processor( clavyz_easy_mobile_menu_render( $settings, true ) );
        while ( $markup->next_tag( 'A' ) ) {
            $markup->remove_attribute( 'href' );
            $markup->remove_attribute( 'target' );
            $markup->set_attribute( 'aria-disabled', 'true' );
        }
        $menu = $markup->get_updated_html();
        ?>
        <header class="vmm-preview-page-header">
            <strong><?php echo esc_html( get_bloginfo( 'name' ) ); ?></strong>
            <?php echo $menu; /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer output uses escaped attributes; preview links are disabled. */ ?>
        </header>
        <main class="vmm-preview-page-content"><?php esc_html_e( 'Open the menu button to preview the layout and design.', 'clavyz-easy-mobile-menu-lite' ); ?></main>
        <?php
        wp_register_script( 'clavyz-easy-mobile-menu-demo', CLAVYZ_EASY_MOBILE_MENU_URL . 'assets/js/preview-demo.js', array( 'clavyz-easy-mobile-menu-public' ), CLAVYZ_EASY_MOBILE_MENU_VERSION, true );
        wp_scripts()->do_items( array( 'clavyz-easy-mobile-menu-public', 'clavyz-easy-mobile-menu-demo' ) );
        ?>

    </body>
    </html>
    <?php
    exit;
} );

function clavyz_easy_mobile_menu_setup_field( string $key, array $field, array $settings ): void {
    $value = $settings[$key] ?? ( $field['default'] ?? '' );
    $id = 'vmm-field-' . $key;
    $name = 'vmm[' . $key . ']';
    $condition = wp_json_encode( 'opening_direction' === $key ? array( 'layout_preset' => 'drawer' ) : new stdClass() );
    if ( 'layout_preset' === $key ) :
        ?>
        <fieldset class="vmm-setup-field vmm-layout-field" data-vmm-field="layout_preset">
            <legend><?php echo esc_html( $field['label'] ); ?></legend>
            <div class="vmm-layout-options">
                <?php foreach ( $field['options'] as $option => $label ) : ?>
                    <label class="vmm-layout-option">
                        <input type="radio" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $option ); ?>" <?php checked( $value, $option ); ?>>
                        <span class="vmm-layout-art" data-layout="<?php echo esc_attr( $option ); ?>" aria-hidden="true"><span></span></span>
                        <span><?php echo esc_html( $label ); ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <?php
        return;
    endif;
    if ( in_array( $key, array( 'menu_button_type' ), true ) ) :
        ?>
        <fieldset class="vmm-setup-field vmm-layout-field vmm-button-field" data-vmm-field="<?php echo esc_attr( $key ); ?>" data-vmm-condition="<?php echo esc_attr( $condition ); ?>">
            <legend><?php echo esc_html( $field['label'] ); ?></legend>
            <div class="vmm-layout-options">
                <?php foreach ( $field['options'] as $option => $label ) : ?>
                    <label class="vmm-layout-option">
                        <input type="radio" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $option ); ?>" <?php checked( (string) $value, (string) $option ); ?>>
                        <span class="vmm-button-art" data-kind="<?php echo esc_attr( $key ); ?>" data-option="<?php echo esc_attr( $option ); ?>" aria-hidden="true"><span class="vmm-button-mini"><i></i><?php if ( 'menu_button_type' === $key && in_array( $option, array( 'text', 'capsule', 'rail' ), true ) ) : ?><span><?php esc_html_e( 'Menu', 'clavyz-easy-mobile-menu-lite' ); ?></span><?php endif; ?></span></span>
                        <span><?php echo esc_html( is_array( $label ) ? $label['title'] : $label ); ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <?php if ( ! empty( $field['description'] ) ) : ?><p class="description"><?php echo esc_html( $field['description'] ); ?></p><?php endif; ?>
        </fieldset>
        <?php
        return;
    endif;
    if ( 'show_site_logo' === $key ) :
        ?>
        <div class="vmm-setup-field vmm-switch-field" data-vmm-field="<?php echo esc_attr( $key ); ?>" data-vmm-condition="<?php echo esc_attr( $condition ); ?>">
            <input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="no">
            <label>
                <input type="checkbox" role="switch" name="<?php echo esc_attr( $name ); ?>" value="yes" <?php checked( $value, 'yes' ); ?>>
                <span><?php echo esc_html( $field['label'] ); ?></span>
            </label>
            <?php if ( ! empty( $field['description'] ) ) : ?><p class="description"><?php echo esc_html( $field['description'] ); ?></p><?php endif; ?>
        </div>
        <?php
        return;
    endif;
    ?>
    <div class="vmm-setup-field<?php echo "menu_id" === $key ? " vmm-menu-required-field" : ""; ?>" data-vmm-field="<?php echo esc_attr( $key ); ?>" data-vmm-condition="<?php echo esc_attr( $condition ); ?>">
        <label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $field['label'] ); ?><?php if ( "menu_id" === $key ) : ?><span class="vmm-field-required" aria-hidden="true">*</span><?php endif; ?></label>
        <select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( 'vmm[' . $key . ']' ); ?>" <?php echo "menu_id" === $key ? "required aria-required=\"true\"" : ""; ?>>
            <?php foreach ( $field['options'] as $option => $label ) : ?>
                <option value="<?php echo esc_attr( $option ); ?>" <?php selected( (string) $value, (string) $option ); ?>><?php echo esc_html( $label ); ?></option>
            <?php endforeach; ?>
        </select>
        <?php if ( 'menu_id' === $key ) : ?>
            <p class="description vmm-menu-required-help"><?php esc_html_e( 'Wähle zuerst ein WordPress-Menü. Die übrigen Bereiche bleiben bis dahin deaktiviert.', 'clavyz-easy-mobile-menu-lite' ); ?></p>
            <p class="description"><a href="<?php echo esc_url( admin_url( 'nav-menus.php' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Manage WordPress menus (opens in a new tab)', 'clavyz-easy-mobile-menu-lite' ); ?></a></p>
        <?php endif; ?>
    </div>
    <?php
}

function clavyz_easy_mobile_menu_render_section_fields( array $fields, array $settings ): void {
    $previous_group = '';
    foreach ( $fields as $key => $field ) {
        $group = $field['group'] ?? '';
        if ( $group && $group !== $previous_group ) {
            echo '<h4 class="vmm-setup-heading">' . esc_html( $group ) . '</h4>';
        }
        clavyz_easy_mobile_menu_setup_field( $key, $field, $settings );
        $previous_group = $group;
    }
}

function clavyz_easy_mobile_menu_render_setup(): void {
    $settings = clavyz_easy_mobile_menu_settings();
    $sections = clavyz_easy_mobile_menu_sections();
    $layout = $sections['base']['fields'];
    $button = $sections['button'];
    $design = $sections['design']['fields'];
    $content = array( 'menu_id' => $layout['menu_id'] );
    $layout = array_diff_key( $layout, $content, $design );
    $panels = array(
        'layout' => __( 'Layout', 'clavyz-easy-mobile-menu-lite' ),
        'design' => __( 'Design', 'clavyz-easy-mobile-menu-lite' ),
        'content' => __( 'Menu content', 'clavyz-easy-mobile-menu-lite' ),
    );
    $endpoint = admin_url( 'admin-post.php' );
    $preview = add_query_arg( array(
        'action' => 'clavyz_easy_mobile_menu_preview_setup',
        'vmm_setup_nonce' => wp_create_nonce( 'clavyz_easy_mobile_menu_setup' ),
    ), $endpoint );
    ?>
    <form method="post" action="<?php echo esc_url( $endpoint ); ?>" class="vmm-setup-form" id="vmm-setup">
        <?php wp_nonce_field( 'clavyz_easy_mobile_menu_setup', 'vmm_setup_nonce' ); ?>
        <input type="hidden" name="vmm_preview_open" value="0">
        <?php if ( '1' === sanitize_text_field( wp_unslash( $_GET['vmm-saved'] ?? '' ) ) ) :  /* phpcs:ignore WordPress.Security.NonceVerification -- Display-only save confirmation. */ ?>
            <p class="vmm-setup-saved" role="status"><?php esc_html_e( 'Settings saved.', 'clavyz-easy-mobile-menu-lite' ); ?></p>
        <?php endif; ?>
        <section class="vmm-setup" aria-labelledby="vmm-setup-title">
            <h2 id="vmm-setup-title"><?php esc_html_e( 'Set up your mobile menu', 'clavyz-easy-mobile-menu-lite' ); ?></h2>
            <div class="vmm-menu-required-notice" data-vmm-menu-notice hidden><strong><?php esc_html_e( "Pflicht", "clavyz-easy-mobile-menu-lite" ); ?>:</strong> <?php esc_html_e( "Wähle im Bereich Menüinhalte zuerst ein WordPress-Menü aus, um die restlichen Einstellungen freizuschalten.", "clavyz-easy-mobile-menu-lite" ); ?></div>
            <div class="vmm-setup-grid">
                <div class="vmm-config-controls">
                    <div class="vmm-config-nav" role="group" aria-labelledby="vmm-setup-title" hidden>
                        <?php foreach ( $panels as $slug => $label ) : ?>
                            <button type="button" aria-controls="<?php echo esc_attr( 'vmm-config-' . $slug ); ?>" aria-pressed="false"><?php echo esc_html( $label ); ?></button>
                        <?php endforeach; ?>
                    </div>
                    <section class="vmm-admin-panel vmm-config-panel" id="vmm-config-layout" aria-labelledby="vmm-config-title-layout">
                        <h3 id="vmm-config-title-layout"><?php echo esc_html( $panels['layout'] ); ?></h3>
                        <div class="vmm-setup-fields">
                            <?php clavyz_easy_mobile_menu_render_section_fields( $layout, $settings ); ?>
                        </div>
                        <h4><?php echo esc_html( $button['label'] ); ?></h4>
                        <div class="vmm-setup-fields">
                            <?php clavyz_easy_mobile_menu_render_section_fields( $button['fields'], $settings ); ?>
                        </div>
                        <p data-vmm-placement="inline"><?php esc_html_e( 'Clavyz can take over the mobile button from the WordPress Navigation block or Elementor Nav Menu widget. To choose a custom position, use the Clavyz block, Clavyz widget, or shortcode.', 'clavyz-easy-mobile-menu-lite' ); ?> <code>[clavyz_easy_mobile_menu]</code>.</p>
                    </section>
                    <section class="vmm-admin-panel vmm-config-panel" id="vmm-config-design" aria-labelledby="vmm-config-title-design">
                        <h3 id="vmm-config-title-design"><?php echo esc_html( $panels['design'] ); ?></h3>
                        <div class="vmm-setup-fields">
                            <?php clavyz_easy_mobile_menu_render_section_fields( $design, $settings ); ?>
                        </div>
                    </section>
                    <section class="vmm-admin-panel vmm-config-panel" id="vmm-config-content" aria-labelledby="vmm-config-title-content">
                        <h3 id="vmm-config-title-content"><?php echo esc_html( $panels['content'] ); ?></h3>
                        <div class="vmm-setup-fields">
                            <?php clavyz_easy_mobile_menu_render_section_fields( $content, $settings ); ?>
                        </div>
                    </section>
                    <details class="vmm-setup-guide">
                        <summary><?php esc_html_e( 'Quick start guide', 'clavyz-easy-mobile-menu-lite' ); ?></summary>
                        <ol>
                            <li><?php esc_html_e( 'Choose a WordPress menu and the desired layout.', 'clavyz-easy-mobile-menu-lite' ); ?></li>
                            <li><?php esc_html_e( 'Place the menu button using the WordPress block, Elementor widget, or shortcode.', 'clavyz-easy-mobile-menu-lite' ); ?></li>
                            <li><?php esc_html_e( 'Open the menu in the preview and save your settings.', 'clavyz-easy-mobile-menu-lite' ); ?></li>
                        </ol>
                    </details>
                    <details class="vmm-setup-guide">
                        <summary><?php esc_html_e( 'Additional Pro options', 'clavyz-easy-mobile-menu-lite' ); ?></summary>
                        <p><?php echo esc_html( implode( ', ', array(
                            __( 'Compact Panel', 'clavyz-easy-mobile-menu-lite' ),
                            __( 'Editorial', 'clavyz-easy-mobile-menu-lite' ),
                            __( 'App Navigation', 'clavyz-easy-mobile-menu-lite' ),
                            __( 'Slide-up', 'clavyz-easy-mobile-menu-lite' ),
                            __( 'Menu capsule', 'clavyz-easy-mobile-menu-lite' ),
                            __( 'Icon button', 'clavyz-easy-mobile-menu-lite' ),
                            __( 'Menu bar', 'clavyz-easy-mobile-menu-lite' ),
                            __( 'Advanced button placement', 'clavyz-easy-mobile-menu-lite' ),
                            __( 'Glass appearance', 'clavyz-easy-mobile-menu-lite' ),
                            __( 'Matte appearance', 'clavyz-easy-mobile-menu-lite' ),
                            __( 'Custom colors', 'clavyz-easy-mobile-menu-lite' ),
                            __( 'Custom menu title', 'clavyz-easy-mobile-menu-lite' ),
                            __( 'Panel size and spacing', 'clavyz-easy-mobile-menu-lite' ),
                            __( 'Submenu behavior', 'clavyz-easy-mobile-menu-lite' ),
                            __( 'Backdrop interaction', 'clavyz-easy-mobile-menu-lite' )
                        ) ) ); ?></p>
                    </details>
                </div>
                <section class="vmm-config-preview" aria-labelledby="vmm-config-preview-title">
                    <h3 id="vmm-config-preview-title"><?php esc_html_e( 'Mobile menu preview', 'clavyz-easy-mobile-menu-lite' ); ?></h3>
                    <div class="vmm-config-preview-lock" data-vmm-preview-lock hidden><?php esc_html_e( 'Die Vorschau wird nach Auswahl eines WordPress-Menüs freigeschaltet.', 'clavyz-easy-mobile-menu-lite' ); ?></div>
                    <iframe class="vmm-setup-preview" name="vmm-setup-preview" title="<?php esc_attr_e( 'Mobile menu preview', 'clavyz-easy-mobile-menu-lite' ); ?>" src="<?php echo esc_url( $preview ); ?>"></iframe>
                </section>
            </div>
            <div class="vmm-setup-actions">
                <button type="submit" name="action" value="clavyz_easy_mobile_menu_save_setup" class="button button-primary"><?php esc_html_e( 'Save settings', 'clavyz-easy-mobile-menu-lite' ); ?></button>
                <button type="submit" name="action" value="clavyz_easy_mobile_menu_preview_setup" formtarget="vmm-setup-preview" formnovalidate data-vmm-auto-preview hidden></button>
            </div>
        </section>
    </form>
    <?php
}

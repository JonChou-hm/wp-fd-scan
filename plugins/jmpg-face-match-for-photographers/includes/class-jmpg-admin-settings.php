<?php
/**
 * class-jmpg-admin-settings.php
 * Gerencia a página de opções e a lista de produtos globais do WooCommerce (Core).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class JMPG_Admin_Settings {
    private $plugin_name;
    private $version;
    private $global_products_option_key = 'jmpg_global_predefined_product_ids';
    private $global_category_slug_key  = 'jmpg_global_product_category_slug';

    public function __construct( $plugin_name, $version ) {
        $this->plugin_name = $plugin_name;
        $this->version     = $version;

        add_action( 'admin_menu', array( $this, 'add_plugin_menu' ), 20 );
        add_action( 'admin_init', array( $this, 'settings_init' ) );
        add_action( 'wp_ajax_jmpg_get_category_products', array( $this, 'ajax_get_products_by_category' ) );
    }

    public function get_plugin_name() {
        return $this->plugin_name;
    }

    public function add_plugin_menu() {
        if ( ! empty( $GLOBALS['admin_page_hooks']['jmpg-face-match-for-photographers'] ) ) {
            foreach ( $GLOBALS['submenu']['jmpg-face-match-for-photographers'] as $submenu_item ) {
                if ( isset( $submenu_item[2] ) && $submenu_item[2] === $this->plugin_name . '-settings' ) {
                    return;
                }
            }
        }

        $hook_suffix = add_submenu_page(
            'jmpg-face-match-for-photographers',
            __( 'Configurações Face Match', 'jmpg-face-match-for-photographers' ),
            __( 'Configurações', 'jmpg-face-match-for-photographers' ),
            'manage_options',
            $this->plugin_name . '-settings',
            array( $this, 'settings_page' ) 
        );
        
        if ( $hook_suffix ) {
            add_action( 'admin_print_scripts-' . $hook_suffix, array( $this, 'enqueue_scripts_callback' ) );
        }
    }

    public function enqueue_scripts_callback() {
        $current_screen = get_current_screen();
        if ( $current_screen ) {
            $this->enqueue_scripts( $current_screen->id );
        }
    }

    public function settings_init() {
        $option_group = 'jmpg_settings_group';

        // Secção 0: Configurações Gerais
        add_settings_section(
            'jmpg_general_section',
            __( 'Configurações Gerais', 'jmpg-face-match-for-photographers' ),
            '__return_empty_string',
            $this->plugin_name . '-settings'
        );

        add_settings_field(
            'jmpg_gallery_view_page_id',
            __( 'Página de Visualização da Galeria', 'jmpg-face-match-for-photographers' ),
            array( $this, 'render_view_page_field' ),
            $this->plugin_name . '-settings',
            'jmpg_general_section'
        );

        add_settings_field(
            'jmpg_auto_delete_settings',
            __( 'Auto-Eliminação de Galerias', 'jmpg-face-match-for-photographers' ),
            array( $this, 'render_auto_delete_field' ),
            $this->plugin_name . '-settings',
            'jmpg_general_section'
        );

        // Secção 1: Configurações WooCommerce
        add_settings_section(
            'jmpg_woocommerce_section',
            __( 'Integração WooCommerce', 'jmpg-face-match-for-photographers' ),
            array( $this, 'woocommerce_section_callback' ),
            $this->plugin_name . '-settings'
        );

        add_settings_field(
            'jmpg_global_products',
            __( 'Produtos Globais Pré-Definidos (por Categoria)', 'jmpg-face-match-for-photographers' ),
            array( $this, 'render_global_products_field' ),
            $this->plugin_name . '-settings',
            'jmpg_woocommerce_section'
        );

        // Secção 2: Configurações de IA
        add_settings_section(
            'jmpg_ai_settings_section',
            __( 'Configurações de Inteligência Artificial', 'jmpg-face-match-for-photographers' ),
            array( $this, 'ai_settings_section_callback' ),
            $this->plugin_name . '-settings'
        );

        add_settings_field(
            'jmpg_ai_detection_model',
            __( 'Precisão da Deteção Facial', 'jmpg-face-match-for-photographers' ),
            array( $this, 'render_ai_model_field' ),
            $this->plugin_name . '-settings',
            'jmpg_ai_settings_section'
        );

        // Registos de Opções Core
        register_setting( $option_group, 'jmpg_gallery_view_page_id', 'absint' );
        register_setting( $option_group, 'jmpg_auto_delete_expired', 'sanitize_text_field' );
        register_setting( $option_group, 'jmpg_auto_delete_delay', 'sanitize_text_field' );
        register_setting( $option_group, $this->global_products_option_key, array( $this, 'sanitize_global_products_field' ) );
        register_setting( $option_group, $this->global_category_slug_key, 'sanitize_text_field' );
        register_setting( $option_group, 'jmpg_ai_detection_model', 'sanitize_text_field' );

        // Delegação para a Extensão Premium
        if ( class_exists( 'JMPG_Admin_Settings_Premium_Only' ) ) {
            JMPG_Admin_Settings_Premium_Only::register_general_fields( $this, $option_group );
            JMPG_Admin_Settings_Premium_Only::register_ai_fields( $this, $option_group );
            JMPG_Admin_Settings_Premium_Only::register_watermark_section( $this, $option_group );
        }
    }

    public function render_view_page_field() {
        $view_page_id = get_option( 'jmpg_gallery_view_page_id', 0 );
        wp_dropdown_pages( array(
            'name'              => 'jmpg_gallery_view_page_id',
            'echo'              => 1,
            'show_option_none'  => esc_html__( '— Selecione a Página —', 'jmpg-face-match-for-photographers' ),
            'option_none_value' => '0',
            'selected'          => absint( $view_page_id ),
        ) );
        ?>
        <p class="description">
            <?php echo wp_kses( __( 'Selecione a página que contém o shortcode <code>[face_match_gallery]</code>.', 'jmpg-face-match-for-photographers' ), array( 'code' => array() ) ); ?>
        </p>
        <?php
    }

    public function render_auto_delete_field() {
        $enabled = get_option( 'jmpg_auto_delete_expired', '0' );
        $delay   = get_option( 'jmpg_auto_delete_delay', '1week' );
        ?>
        <label>
            <input type="checkbox" name="jmpg_auto_delete_expired" value="1" <?php checked( $enabled, '1' ); ?> />
            <?php esc_html_e( 'Ativar eliminação automática de galerias expiradas', 'jmpg-face-match-for-photographers' ); ?>
        </label>
        <div style="margin-top: 10px;">
            <label for="jmpg_auto_delete_delay"><?php esc_html_e( 'Eliminar permanentemente após:', 'jmpg-face-match-for-photographers' ); ?></label>
            <select name="jmpg_auto_delete_delay" id="jmpg_auto_delete_delay">
                <option value="1day" <?php selected( $delay, '1day' ); ?>><?php esc_html_e( '1 Dia', 'jmpg-face-match-for-photographers' ); ?></option>
                <option value="1week" <?php selected( $delay, '1week' ); ?>><?php esc_html_e( '1 Semana', 'jmpg-face-match-for-photographers' ); ?></option>
                <option value="1month" <?php selected( $delay, '1month' ); ?>><?php esc_html_e( '1 Mês', 'jmpg-face-match-for-photographers' ); ?></option>
                <option value="1year" <?php selected( $delay, '1year' ); ?>><?php esc_html_e( '1 Ano', 'jmpg-face-match-for-photographers' ); ?></option>
            </select>
        </div>
        <?php
    }

    public function woocommerce_section_callback() {
        echo '<p>' . esc_html__( 'Configure aqui a lista fixa de produtos associada a galerias.', 'jmpg-face-match-for-photographers' ) . '</p>';
    }

    public function ai_settings_section_callback() {
        echo '<p>' . esc_html__( 'Ajuste o comportamento do motor de reconhecimento facial.', 'jmpg-face-match-for-photographers' ) . '</p>';
    }

    public function render_ai_model_field() {
        $current_model = get_option( 'jmpg_ai_detection_model', 'tiny' );
        ?>
        <select name="jmpg_ai_detection_model" id="jmpg_ai_detection_model">
            <option value="tiny" <?php selected( $current_model, 'tiny' ); ?>><?php esc_html_e( 'Rápida (Padrão)', 'jmpg-face-match-for-photographers' ); ?></option>
            <option value="ssd" <?php selected( $current_model, 'ssd' ); ?>><?php esc_html_e( 'Alta Precisão', 'jmpg-face-match-for-photographers' ); ?></option>
        </select>
        <?php
    }

    public function render_global_products_field() {
        if ( ! class_exists( 'WooCommerce' ) ) {
            echo '<p style="color:red;">' . esc_html__( 'O plugin WooCommerce não está ativo.', 'jmpg-face-match-for-photographers' ) . '</p>';
            return;
        }
        
        $associated_ids      = get_option( $this->global_products_option_key, array() );
        $associated_ids      = is_array( $associated_ids ) ? array_map( 'intval', $associated_ids ) : array();
        $saved_category_slug = get_option( $this->global_category_slug_key, '' );

        $product_categories = get_terms( array(
            'taxonomy'   => 'product_cat',
            'hide_empty' => false,
        ) );
        ?>
        <div id="jmpg-category-selection-wrapper">
            <h4><?php esc_html_e( '1. Selecione a Categoria de Produtos Fonte', 'jmpg-face-match-for-photographers' ); ?></h4>
            <select id="jmpg_product_category_slug" name="<?php echo esc_attr( $this->global_category_slug_key ); ?>">
                <option value=""><?php esc_html_e( '— Selecione uma Categoria —', 'jmpg-face-match-for-photographers' ); ?></option>
                <?php
                if ( ! empty( $product_categories ) && ! is_wp_error( $product_categories ) ) {
                    foreach ( $product_categories as $category ) {
                        echo '<option value="' . esc_attr( $category->slug ) . '" ' . selected( $category->slug, $saved_category_slug, false ) . '>' . esc_html( $category->name ) . '</option>';
                    }
                }
                ?>
            </select>
        </div>
        <hr/>
        <h4><?php esc_html_e( '2. Escolha os Produtos Globais', 'jmpg-face-match-for-photographers' ); ?></h4>
        <div id="jmpg-products-list-container" style="max-height: 300px; overflow-y: auto; border: 1px solid #ddd; padding: 10px; background: #f9f9f9;">
            <?php 
            if ( ! empty( $saved_category_slug ) ) {
                echo '<p>' . esc_html__( 'A carregar produtos da categoria...', 'jmpg-face-match-for-photographers' ) . '</p>';
            } else {
                echo '<p>' . esc_html__( 'Selecione uma categoria válida para ver a lista de produtos.', 'jmpg-face-match-for-photographers' ) . '</p>';
            }
            ?>
        </div>
        <input type="hidden" id="jmpg_initial_product_ids" value="<?php echo esc_attr( implode( ',', $associated_ids ) ); ?>" />
        <?php
    }

    public function sanitize_global_products_field( $input ) {
        if ( ! is_array( $input ) ) {
            return array();
        }
        return array_unique( array_filter( array_map( 'intval', $input ) ) );
    }

    public function enqueue_scripts( $hook ) {
        wp_enqueue_media();
        $saved_category_slug = get_option( $this->global_category_slug_key, '' );

        wp_enqueue_script(
            $this->plugin_name . '-admin-settings-js',
            JMPG_PLUGIN_URL . 'assets/js/jmpg-admin-settings.js',
            array( 'jquery', 'wp-backbone', 'media-editor', 'media-upload', 'media-views' ),
            $this->version,
            true
        );

        $ajax_url = admin_url( 'admin-ajax.php' );
        if ( is_ssl() && substr( $ajax_url, 0, 5 ) === 'http:' ) {
            $ajax_url = str_replace( 'http:', 'https:', $ajax_url );
        }

        wp_localize_script(
            $this->plugin_name . '-admin-settings-js',
            'jmpg_settings_vars',
            array(
                'ajax_url'              => $ajax_url,
                'nonce'                 => wp_create_nonce( 'jmpg_settings_nonce' ),
                'nonce_sync'            => wp_create_nonce( 'jmpg_sync_nonce' ),
                'action'                => 'jmpg_get_category_products',
                'loading_text'          => __( 'A carregar produtos...', 'jmpg-face-match-for-photographers' ),
                'error_text'            => __( 'Ocorreu um erro ao carregar a lista de produtos', 'jmpg-face-match-for-photographers' ),
                'initial_category_slug' => $saved_category_slug
            )
        );
    }

    public function ajax_get_products_by_category() {
        if ( ! current_user_can( 'manage_options' ) || ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nonce'] ) ), 'jmpg_settings_nonce' ) ) {
            wp_send_json_error( array( 'html' => __( 'Segurança inválida.', 'jmpg-face-match-for-photographers' ) ) );
        }
        
        if ( ! class_exists( 'WooCommerce' ) ) {
            wp_send_json_error( array( 'html' => __( 'WooCommerce não está ativo.', 'jmpg-face-match-for-photographers' ) ) );
        }
        
        $category_slug = isset( $_POST['category_slug'] ) ? sanitize_text_field( wp_unslash( $_POST['category_slug'] ) ) : '';
        if ( empty( $category_slug ) ) {
            wp_send_json_error( array( 'html' => __( 'Slug de categoria em falta.', 'jmpg-face-match-for-photographers' ) ) );
        }
        
        $args = array(
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
            'tax_query'      => array(
                array(
                    'taxonomy' => 'product_cat',
                    'field'    => 'slug',
                    'terms'    => $category_slug,
                ),
            ),
        );
        
        $products_query      = new WP_Query( $args );
        $initial_product_ids = get_option( $this->global_products_option_key, array() );
        $initial_product_ids = is_array( $initial_product_ids ) ? array_map( 'intval', $initial_product_ids ) : array();
        
        if ( $products_query->have_posts() ) {
            ob_start();
            echo '<p><strong>' . esc_html( sprintf(
                /* translators: %d: Number of products found. */
                _n( '%d produto encontrado', '%d produtos encontrados', $products_query->found_posts, 'jmpg-face-match-for-photographers' ),
                $products_query->found_posts
            ) ) . ':</strong></p>';
            
            while ( $products_query->have_posts() ) {
                $products_query->the_post();
                $product_id = get_the_ID();
                $product    = wc_get_product( $product_id );
                if ( ! $product ) {
                    continue;
                }
                ?>
                <label style="display: block; margin-bottom: 5px; font-size: 13px;">
                    <input type="checkbox" name="<?php echo esc_attr( $this->global_products_option_key ); ?>[]" value="<?php echo esc_attr( $product_id ); ?>" <?php checked( in_array( $product_id, $initial_product_ids, true ), true ); ?> />
                    <?php echo esc_html( $product->get_formatted_name() ); ?>
                </label>
                <?php
            }
            wp_reset_postdata();
            $html = ob_get_clean();
        } else {
            $html = '<p>' . esc_html__( 'Nenhum produto encontrado nesta categoria.', 'jmpg-face-match-for-photographers' ) . '</p>';
        }

        wp_send_json_success( array( 'html' => $html ) );
    }

    public function settings_page() {
        ?>
        <div class="wrap jmpg-settings-page">
            <div class="jmpg-settings-container">
                <div class="jmpg-settings-header">
                    <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
                </div>
                
                <form action="options.php" method="post">
                    <?php
                    settings_fields( 'jmpg_settings_group' );
                    do_settings_sections( $this->plugin_name . '-settings' );
                    submit_button();
                    ?>
                </form>
            </div>
        </div>
        <?php
    }
}
<?php

/**
 * A classe para registar e renderizar o shortcode de frontend (galeria de correspondência facial).
 */
if ( ! defined( 'WPINC' ) ) {
    die;
}

class JMPG_Shortcode {

    private $plugin_name;
    private $version;
    private $is_shortcode_rendered = false;
    private $current_gallery_id = 0; 

    public function __construct( $plugin_name, $version ) {
        $this->plugin_name = $plugin_name;
        $this->version = $version;

        // Regista o shortcode principal para exibir a galeria.
        add_shortcode( 'face_match_gallery', array( $this, 'render_shortcode' ) );

        // Adiciona o hook para enfileirar os scripts no rodapé, garantindo que o shortcode já foi renderizado.
        add_action( 'wp_footer', array( $this, 'enqueue_scripts' ) );
    }

    /**
     * Regista os scripts e estilos apenas na página que contém o shortcode.
     */
    public function enqueue_scripts() {
        // Usa uma variável de estado para garantir que os scripts são registados apenas uma vez
        if ( $this->is_shortcode_rendered ) {

            $plugin_url = JMPG_PLUGIN_URL;
            if ( is_ssl() && substr( $plugin_url, 0, 5 ) === 'http:' ) {
                $plugin_url = str_replace( 'http:', 'https:', $plugin_url );
            }

            // Enqueue Styles
            wp_enqueue_style( 
                $this->plugin_name . '-frontend-style', 
                $plugin_url . 'assets/css/jmpg-frontend.css', 
                array(), 
                $this->version, 
                'all' 
            );

            wp_enqueue_style(
                'font-awesome',
                $plugin_url . 'assets/css/font-awesome.min.css',
                array(),
                '6.5.2'
            );
            
            // Enqueue Scripts
            wp_enqueue_script(
                $this->plugin_name . '-face-api',
                $plugin_url . 'assets/js/faceapi.js',
                array(), 
                $this->version,
                true 
            );

            wp_enqueue_script( 
                $this->plugin_name . '-frontend-script', 
                $plugin_url . 'assets/js/jmpg-frontend.js', 
                array( 'jquery', $this->plugin_name . '-face-api' ), 
                $this->version, 
                true 
            );

            $ajax_url = admin_url( 'admin-ajax.php' );
            if ( is_ssl() && substr( $ajax_url, 0, 5 ) === 'http:' ) {
                $ajax_url = str_replace( 'http:', 'https:', $ajax_url );
            }

            // Dependência e extensão de URL S3 (Tratado via método auxiliar/filtro ou premium)
            $s3_bucket_url = '';
            if ( function_exists( 'jmpg_is_pro' ) && jmpg_is_pro() && method_exists( 'JMPG_Shortcode_Premium_Only', 'get_s3_bucket_url' ) ) {
                $s3_bucket_url = JMPG_Shortcode_Premium_Only::get_s3_bucket_url();
            }

            // Determinar dinamicamente se esta galeria utiliza o Amazon Rekognition
            $use_rekognition = false;
            if ( $this->current_gallery_id > 0 && function_exists( 'jmpg_is_pro' ) && jmpg_is_pro() && class_exists( 'JMPG_Shortcode_Premium_Only' ) ) {
                $use_rekognition = JMPG_Shortcode_Premium_Only::use_rekognition( $this->current_gallery_id );
            }

            // Atribuir a ação AJAX correta dependendo do motor configurado
            $compare_action = $use_rekognition ? 'jmpg_rekognition_search' : 'jmpg_compare_faces';

            // Localize Script (Passar dados PHP para JS)
            wp_localize_script(
                $this->plugin_name . '-frontend-script',
                'jmpg_ajax_object',
                array(
                    'ajax_url'              => $ajax_url,
                    'nonce'                 => wp_create_nonce( 'jmpg_frontend_nonce' ),
                    'plugin_url'            => $plugin_url,
                    's3_bucket_url'         => $s3_bucket_url,
                    'compare_action'        => $compare_action,     
                    'add_to_cart_action'    => 'jmpg_add_to_cart', 
                    'cart_url'              => function_exists('wc_get_cart_url') ? wc_get_cart_url() : '', 
                    'track_download_action' => 'jmpg_track_download',
                    'ai_model'              => get_option( 'jmpg_ai_detection_model', 'tiny' ),

                    'i18n'     => array(
                        'face_not_detected'    => __( 'Nenhum rosto detetado na imagem. Por favor, tente outra foto.', 'jmpg-face-match-for-photographers' ),
                        'no_matches'           => __( 'Nenhuma correspondência encontrada.', 'jmpg-face-match-for-photographers' ),
                        'face_detected_ok'     => __( 'Rosto detetado com sucesso! Pronto a pesquisar.', 'jmpg-face-match-for-photographers' ),
                        'add_to_cart_success'  => __( 'Item adicionado ao carrinho com sucesso!', 'jmpg-face-match-for-photographers' ),
                        'select_product_first' => __( 'Por favor, selecione primeiro uma opção de produto.', 'jmpg-face-match-for-photographers' ),
                        'product_label'        => __( 'Opção de Produto:', 'jmpg-face-match-for-photographers' ),
                        'search_button_text'   => __( '3. Procurar as Minhas Fotos', 'jmpg-face-match-for-photographers' ),
                        'download_button_text' => __( 'Descarregar Foto', 'jmpg-face-match-for-photographers' ),
                    ),
                )
            );
        }
    }

    private function get_product_options_html( $gallery_id ) {
        $options_html = '<option value="0">' . esc_html__( 'Selecione o Produto', 'jmpg-face-match-for-photographers' ) . '</option>';

        if ( ! class_exists( 'WooCommerce' ) || $gallery_id === 0 ) {
            return $options_html;
        }

        $gallery_specific_products = get_post_meta( $gallery_id, '_jmpg_associated_product_ids', true ) ?: array();
        $gallery_specific_products = is_array( $gallery_specific_products ) ? $gallery_specific_products : array();

        $use_global_products = get_post_meta( $gallery_id, '_jmpg_use_global_products', true );
        
        $global_products = array();
        if ( $use_global_products === '1' ) {
            $global_products = get_option( 'jmpg_global_predefined_product_ids', array() );
            $global_products = is_array( $global_products ) ? $global_products : array();
        }

        $product_ids = array_map( 'intval', array_unique( array_merge( $gallery_specific_products, $global_products ) ) );

        if ( ! empty( $product_ids ) ) {
            foreach ( $product_ids as $product_id ) {
                $product = wc_get_product( $product_id );
                if ( $product && $product->is_in_stock() && $product->get_price() !== '' ) {
                    $options_html .= sprintf(
                        '<option value="%d">%s (%s)</option>',
                        esc_attr( $product->get_id() ),
                        esc_html( $product->get_name() ),
                        wp_kses_post( $product->get_price_html() )
                    );
                }
            }
        }
        
        return $options_html;
    }

    public function render_shortcode( $atts ) {
        $this->is_shortcode_rendered = true;

        $atts = shortcode_atts( array( 'id' => 0 ), $atts, 'face_match_gallery' );

        $gallery_id = isset( $_GET['galeria'] ) ? absint( wp_unslash( $_GET['galeria'] ) ) : 0;

        if ( $gallery_id === 0 ) {
            $gallery_id = get_query_var( 'galeria' ); 
        }

        if ( $gallery_id === 0 ) {
            $gallery_id = intval( $atts['id'] );
        }

        // Guardar o ID da galeria atual na propriedade da classe
        $this->current_gallery_id = $gallery_id;

        $post = get_post( $gallery_id );
        if ( $gallery_id === 0 || $post === null || get_post_type( $gallery_id ) !== 'jmpg_gallery' ) {
            if ( current_user_can( 'manage_options' ) ) {
                return '<div class="jmpg-status-message error">' . 
                    esc_html__( 'AVISO: ID de galeria não encontrado, inválido ou não é uma galeria do Face Match.', 'jmpg-face-match-for-photographers' ) . 
                    '</div>';
            }
            return ''; 
        }
        
        // PASSO 1: VERIFICAÇÃO DE LIMITE DE TRÁFEGO (EXTENSÃO PREMIUM)
        if ( function_exists( 'jmpg_is_pro' ) && jmpg_is_pro() && class_exists( 'JMPG_Shortcode_Premium_Only' ) ) {
            $traffic_check = JMPG_Shortcode_Premium_Only::check_traffic_limit( $gallery_id );
            if ( is_string( $traffic_check ) ) {
                return $traffic_check; 
            }
        }

        $expiration_date_str = get_post_meta( $gallery_id, '_jmpg_expiration_date', true );
        $expiration_html = ''; 
        $is_expired = false;

        if ( ! empty( $expiration_date_str ) ) {
            try {
                $now = new DateTime();
                $expiration_date = new DateTime( $expiration_date_str );
                $expiration_date->setTime( 23, 59, 59 );

                if ( $expiration_date < $now ) {
                    $is_expired = true;
                    $expiration_html = '<p class="jmpg-gallery-expiration expired">' . esc_html__( 'Galeria Expirada', 'jmpg-face-match-for-photographers' ) . '</p>';
                } else {
                    $expiration_html = '<p class="jmpg-gallery-expiration">' . esc_html__( 'Válida até: ', 'jmpg-face-match-for-photographers' ) . '<strong>' . esc_html( date_i18n( get_option( 'date_format' ), $expiration_date->getTimestamp() ) ) . '</strong></p>';
                }
            } catch ( Exception $e ) { }
        }

        if ( $is_expired ) {
            return '<div class="jmpg-gallery-container"><div class="jmpg-search-area"><p class="jmpg-status-message error" style="display: block; text-align: center;">' . esc_html__( 'Esta galeria expirou e não está mais disponível.', 'jmpg-face-match-for-photographers' ) . '</p></div></div>';
        }

        $product_options_html = $this->get_product_options_html( $gallery_id );
        
        $gallery_title = esc_html( $post->post_title );
        $cover_image_url = get_the_post_thumbnail_url( $gallery_id, 'medium' );
        if ( ! $cover_image_url ) {
            $cover_image_url = JMPG_PLUGIN_URL . 'assets/img/default-cover.png'; 
        }
        
        $downloads_enabled = get_post_meta( $gallery_id, '_jmpg_allow_free_downloads', true ) === '1';

        $match_threshold        = 0.55;
        $is_pro_feature_enabled = false;
        $use_rekognition        = false;

        if ( function_exists( 'jmpg_is_pro' ) && jmpg_is_pro() && class_exists( 'JMPG_Shortcode_Premium_Only' ) ) {
            $match_threshold        = JMPG_Shortcode_Premium_Only::get_match_threshold();
            $is_pro_feature_enabled = JMPG_Shortcode_Premium_Only::is_pro_feature_enabled();
            $use_rekognition        = JMPG_Shortcode_Premium_Only::use_rekognition( $gallery_id );
        }

        ob_start();
        
        $cookie_key = 'jmpg_gallery_access_' . $gallery_id;
        $has_access = isset( $_COOKIE[ $cookie_key ] ) && intval( $_COOKIE[ $cookie_key ] ) > 0;

        if ( isset( $_POST['jmpg_customer_email'], $_POST['jmpg_register_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['jmpg_register_nonce'] ) ), 'jmpg_register_gallery_' . $gallery_id ) ) {
            $customer_name  = isset( $_POST['jmpg_customer_name'] ) ? sanitize_text_field( wp_unslash( $_POST['jmpg_customer_name'] ) ) : '';
            $customer_email = sanitize_email( wp_unslash( $_POST['jmpg_customer_email'] ) );

            if ( ! empty( $customer_name ) && is_email( $customer_email ) ) {
                global $wpdb;
                $table_name = $wpdb->prefix . 'jmpg_gallery_leads';
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
                $wpdb->insert( 
                    $table_name,
                    array(
                        'gallery_id'     => $gallery_id,
                        'customer_name'  => $customer_name,
                        'customer_email' => $customer_email,
                        'access_date'    => current_time( 'mysql' ),
                    )
                );
                $lead_id = $wpdb->insert_id;

                if ( ! headers_sent() ) {
                    setcookie( $cookie_key, $lead_id, time() + ( 7 * DAY_IN_SECONDS ), COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );
                }

                $current_views = (int) get_post_meta( $gallery_id, '_jmpg_gallery_views', true );
                update_post_meta( $gallery_id, '_jmpg_gallery_views', $current_views + 1 );
            }
            $has_access = true;
        }

        if ( ! $has_access ) : ?>
            <div class="jmpg-registration-gate">
                <div class="jmpg-gallery-header">
                     <div class="jmpg-cover-image-wrap">
                        <img src="<?php echo esc_url( $cover_image_url ); ?>" alt="<?php echo esc_attr( $gallery_title ); ?>" class="jmpg-cover-image" />
                    </div>
                    <div class="jmpg-gallery-header-info">
                        <h1 class="jmpg-gallery-title"><?php echo esc_html( $gallery_title ); ?></h1>
                        <?php echo wp_kses( $expiration_html, array( 'p' => array( 'class' => array() ), 'strong' => array() ) ); ?>
                    </div>
                </div>
                <h3><?php esc_html_e( 'Aceda à sua Galeria', 'jmpg-face-match-for-photographers' ); ?></h3>
                <p><?php esc_html_e( 'Para ver as suas fotos, por favor, introduza o seu nome e e-mail.', 'jmpg-face-match-for-photographers' ); ?></p>
                <form method="POST" class="jmpg-registration-form">
                    <?php wp_nonce_field( 'jmpg_register_gallery_' . $gallery_id, 'jmpg_register_nonce' ); ?>
                    <div class="jmpg-form-field">
                        <label for="jmpg_customer_name"><?php esc_html_e( 'Nome', 'jmpg-face-match-for-photographers' ); ?></label>
                        <input type="text" id="jmpg_customer_name" name="jmpg_customer_name" required>
                    </div>
                    <div class="jmpg-form-field">
                        <label for="jmpg_customer_email"><?php esc_html_e( 'E-mail', 'jmpg-face-match-for-photographers' ); ?></label>
                        <input type="email" id="jmpg_customer_email" name="jmpg_customer_email" required>
                    </div>
                    <button type="submit" class="jmpg-button-primary"><?php esc_html_e( 'Ver as Minhas Fotos', 'jmpg-face-match-for-photographers' ); ?></button>
                </form>
            </div>
        <?php else : ?>
        <div class="jmpg-gallery-container" id="jmpg-finder-container" data-gallery-id="<?php echo esc_attr( $gallery_id ); ?>" data-downloads-enabled="<?php echo $downloads_enabled ? 'true' : 'false'; ?>" data-use-rekognition="<?php echo $use_rekognition ? 'true' : 'false'; ?>"> 

            <select id="jmpg-product-select-template" style="display: none;">
                <?php echo wp_kses( $product_options_html, array( 'option' => array( 'value' => array(), 'selected' => array() ) ) ); ?> 
            </select>
            
            <div class="jmpg-gallery-header">
                <div class="jmpg-cover-image-wrap">
                    <img src="<?php echo esc_url( $cover_image_url ); ?>" alt="<?php echo esc_attr( $gallery_title ); ?>" class="jmpg-cover-image" />
                </div>
                <div class="jmpg-gallery-header-info">
                    <h1 class="jmpg-gallery-title"><?php echo esc_html( $gallery_title ); ?></h1>
                    <?php echo wp_kses( $expiration_html, array( 'p' => array( 'class' => array() ), 'strong' => array() ) ); ?>
                </div>
            </div>

            <div class="jmpg-results-header" style="display: none;">
                <h3 id="jmpg-results-count"></h3>
                <a href="<?php echo esc_url( function_exists('wc_get_cart_url') ? wc_get_cart_url() : '#' ); ?>" class="jmpg-cart-button">
                    <i class="fa-solid fa-shopping-cart"></i>
                    <span id="jmpg-cart-item-count">0</span>
                </a>
            </div>

            <div class="jmpg-search-area">
                <h2><?php esc_html_e( 'Encontre as Suas Fotos Pelo Seu Rosto', 'jmpg-face-match-for-photographers' ); ?></h2>
                <p><?php esc_html_e( 'Carregue uma selfie ou foto onde o seu rosto esteja bem visível para encontrarmos as suas fotos.', 'jmpg-face-match-for-photographers' ); ?></p>

                <div id="jmpg-loading-message" class="jmpg-message-box jmpg-info-box">
                    <?php esc_html_e( 'A carregar componentes de Inteligência Artificial...', 'jmpg-face-match-for-photographers' ); ?>
                </div>

                <div id="jmpg-upload-section" class="jmpg-upload-section" style="display: none;"> 
                    <p class="jmpg-step-title"><?php esc_html_e( '1. Envie a sua foto de referência', 'jmpg-face-match-for-photographers' ); ?></p>
                    
                    <div class="jmpg-upload-controls">
                        <button type="button" id="jmpg-upload-button" class="jmpg-button jmpg-button-upload">
                            <i class="jmpg-icon-upload"></i> <?php esc_html_e( 'Fazer Upload de Foto', 'jmpg-face-match-for-photographers' ); ?>
                        </button>
                        <input type="file" id="jmpg_face_image_upload" accept="image/*" class="jmpg-upload-input" style="display: none;" />
                        
                        <button type="button" id="jmpg-capture-button" class="jmpg-button jmpg-button-capture">
                            <i class="jmpg-icon-camera"></i> <?php esc_html_e( 'Capturar com Webcam', 'jmpg-face-match-for-photographers' ); ?>
                        </button>
                    </div>

                    <div id="jmpg-webcam-container" style="display: none;">
                        <video id="jmpg-webcam-video" autoplay playsinline></video>
                        <div class="jmpg-webcam-controls">
                            <button type="button" id="jmpg-take-picture-button" class="jmpg-button jmpg-button-primary"><?php esc_html_e( 'Tirar Foto', 'jmpg-face-match-for-photographers' ); ?></button>
                            <button type="button" id="jmpg-close-webcam-button" class="jmpg-button jmpg-button-secondary"><?php esc_html_e( 'Fechar Webcam', 'jmpg-face-match-for-photographers' ); ?></button>
                        </div>
                    </div>

                    <div id="jmpg-preview-container" class="jmpg-preview-container" style="display: none;">
                        <p id="jmpg-preview-status" class="jmpg-status-text"></p>
                        <img id="jmpg-preview-image" src="" alt="<?php esc_attr_e( 'Imagem de Referência', 'jmpg-face-match-for-photographers' ); ?>" />
                        <canvas id="jmpg-face-canvas"></canvas>
                    </div>
                </div>
                
                <?php if ( $is_pro_feature_enabled && ! $use_rekognition ) : ?>
                    <div id="jmpg-threshold-section" class="jmpg-threshold-section" style="display: none;">
                        <p class="jmpg-step-title"><?php esc_html_e( 'Ajuste Fino (Opcional)', 'jmpg-face-match-for-photographers' ); ?></p>
                        <div class="jmpg-threshold-slider">
                            <label for="jmpg_match_threshold_slider"><?php esc_html_e( 'Rigor da Pesquisa:', 'jmpg-face-match-for-photographers' ); ?></label>
                            <div class="jmpg-slider-labels">
                                <span><?php esc_html_e( 'Mais Restrito', 'jmpg-face-match-for-photographers' ); ?></span>
                                <input type="range" id="jmpg_match_threshold_slider" name="jmpg_match_threshold_slider" min="0.38" max="0.60" step="0.01" value="<?php echo esc_attr( $match_threshold ); ?>">
                                <span><?php esc_html_e( 'Mais Flexível', 'jmpg-face-match-for-photographers' ); ?></span>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <div id="jmpg-rgpd-section" class="jmpg-rgpd-section" style="display: none;">
                    <p class="jmpg-step-title"><?php esc_html_e( '2. Consentimento RGPD', 'jmpg-face-match-for-photographers' ); ?></p>
                    
                    <div class="jmpg-rgpd-checkbox">
                        <label for="jmpg_rgpd_consent">
                            <input type="checkbox" id="jmpg_rgpd_consent" name="jmpg_rgpd_consent" value="1" />
                            <?php esc_html_e( 'Autorizo o processamento da minha foto para a pesquisa.', 'jmpg-face-match-for-photographers' ); ?>
                        </label>
                        <div class="jmpg_rgpd_consent_text">
                            <?php 
                            $terms_page_id = function_exists('wc_get_page_id') ? wc_get_page_id( 'terms' ) : 0;
                            $terms_link = ($terms_page_id > 0) ? get_permalink( $terms_page_id ) : false;
                            if ( ! $terms_link ) {
                                $terms_link = '#';
                            }
                            
                            echo sprintf(
                                wp_kses( 
                                    /* translators: %s: Link to the site's terms and conditions. */
                                    __( 'Li e aceito que a imagem carregada será processada por IA unicamente para fins de pesquisa, e que o seu descritor facial será <strong style="color:red;">eliminado após a pesquisa</strong>. Concordo com os <a href="%s" target="_blank">Termos e Condições</a>.', 'jmpg-face-match-for-photographers' ),
                                    array(
                                        'strong' => array( 'style' => array() ),
                                        'a'      => array( 'href' => array(), 'target' => array() ),
                                    )
                                ),
                                esc_url( $terms_link )
                            );
                            ?>
                        </div>
                    </div>
                </div>
                
                <button type="button" id="jmpg-search-button" class="jmpg-button-primary jmpg-search-button" disabled>
                    <?php esc_html_e( '3. Procurar as Minhas Fotos', 'jmpg-face-match-for-photographers' ); ?>
                </button>

                <div id="jmpg-status-message" class="jmpg-status-message" style="display: none;"></div>
            </div>
            
            <div class="jmpg-results-grid" id="jmpg-image-results" style="display: none;">
                <p id="jmpg-placeholder-msg">
                    <?php esc_html_e( 'Os resultados da sua pesquisa aparecerão aqui. Selecione uma foto e o RGPD para pesquisar.', 'jmpg-face-match-for-photographers' ); ?>
                </p>
            </div>
        </div>

        
        <?php endif; ?>
        <?php
        return ob_get_clean();
    }
}
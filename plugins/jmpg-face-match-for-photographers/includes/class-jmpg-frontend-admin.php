<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Gestão de Funções de Admin no Frontend para o Fotógrafo.
 *
 * Inclui o shortcode para a criação rápida de galerias.
 */
class JMPG_Frontend_Admin {

    private $is_shortcode_rendered = false;
    private $premium = null;

    public function __construct() {
        // Regista o Shortcode [jmpg_create_gallery]
        add_shortcode( 'jmpg_create_gallery', array( $this, 'render_creation_form' ) );
        add_shortcode( 'f' . 'fp_create_gallery', array( $this, 'render_creation_form' ) );
        
        // Regista os handlers de submissão do formulário via admin-post.php
        add_action( 'admin_post_jmpg_create_gallery', array( $this, 'process_gallery_creation' ) );
        add_action( 'admin_post_nopriv_jmpg_create_gallery', array( $this, 'process_gallery_creation' ) );

        // Enqueue scripts for the frontend admin shortcode
        add_action( 'wp_footer', array( $this, 'enqueue_styles_and_scripts' ) );

        // Hook para garantir que os templates do media uploader são impressos no frontend.
        add_action( 'wp_footer', array( $this, 'print_media_templates' ) );

        // Carregar extensão premium se disponível
        if ( function_exists( 'jmpg_fs' ) && jmpg_fs()->can_use_premium_code() ) {
            if ( class_exists( 'JMPG_Frontend_Admin_Premium_Only' ) ) {
                $this->premium = new JMPG_Frontend_Admin_Premium_Only( $this );
            }
        }
    }

    /**
     * Renderiza o formulário de criação de galeria no frontend.
     * @return string HTML output.
     */
    public function render_creation_form( $atts ) {
        $this->is_shortcode_rendered = true;

        // 1. Verificação de Permissões
        if ( ! current_user_can( 'manage_options' ) ) {
            return '<p>' . esc_html__( 'Não tem permissão para aceder a esta funcionalidade.', 'jmpg-face-match-for-photographers' ) . '</p>';
        }

        ob_start();
        
        echo '<div class="jmpg-frontend-editor">';

        $message = ( isset( $_GET['jmpg_message'] ) && isset( $_GET['jmpg_frontend_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['jmpg_frontend_nonce'] ) ), 'jmpg_frontend_gallery_creation' ) ) ? sanitize_text_field( wp_unslash( $_GET['jmpg_message'] ) ) : ''; 
        $gallery_id = ( isset( $_GET['gallery_id'] ) && isset( $_GET['jmpg_frontend_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['jmpg_frontend_nonce'] ) ), 'jmpg_frontend_gallery_creation' ) ) ? absint( wp_unslash( $_GET['gallery_id'] ) ) : 0; 
        
        // Vista de Sucesso Final
        if ( $message === 'success' && $gallery_id > 0 ) {
            $view_page_id = get_option( 'jmpg_gallery_view_page_id', 0 );
            $gallery_url = '';

            if ( $view_page_id ) {
                $base_permalink = get_permalink( $view_page_id );
                if ( $base_permalink ) {
                    $gallery_url = add_query_arg( 'galeria', $gallery_id, $base_permalink );
                }
            }
            if ( empty( $gallery_url ) ) {
                $gallery_url = add_query_arg( 'galeria', $gallery_id, home_url( '/' ) );
            }

            $gallery_url = esc_url( $gallery_url );
            $edit_url = get_edit_post_link( $gallery_id, 'raw' );
            $share_text = rawurlencode( 'Veja as fotos da galeria: ' . get_the_title( $gallery_id ) );
            
            ?>
            <div id="jmpg-success-view">
                <h3 class="gallery-title-display"><?php echo esc_html( get_the_title( $gallery_id ) ); ?></h3>
                <h4><?php esc_html_e( 'Galeria Pronta para Partilhar!', 'jmpg-face-match-for-photographers' ); ?></h4>
                
                <div class="jmpg-share-options">
                    <div class="jmpg-share-url">
                        <label for="jmpg_gallery_url_output"><?php esc_html_e( 'URL de Partilha', 'jmpg-face-match-for-photographers' ); ?></label>
                        <div class="jmpg-input-group">
                            <input type="text" id="jmpg_gallery_url_output" value="<?php echo esc_url( $gallery_url ); ?>" readonly="readonly" />
                            <button type="button" class="button" id="jmpg-copy-url-btn" data-copied-text="<?php esc_attr_e( 'Copiado!', 'jmpg-face-match-for-photographers' ); ?>"><?php esc_html_e( 'Copiar', 'jmpg-face-match-for-photographers' ); ?></button>
                        </div>
                    </div>
                    <div class="jmpg-share-qr">
                        <label><?php esc_html_e( 'Código QR', 'jmpg-face-match-for-photographers' ); ?></label>
                        <div id="jmpg-qrcode-container" data-url="<?php echo esc_url( $gallery_url ); ?>"></div>
                    </div>
                </div>

                <div class="jmpg-quick-share">
                    <h4><?php esc_html_e( 'Partilha Rápida', 'jmpg-face-match-for-photographers' ); ?></h4>
                    <div class="jmpg-social-buttons">
                        <a href="https://api.whatsapp.com/send?text=<?php echo esc_attr( $share_text . '%20' . $gallery_url ); ?>" target="_blank" class="jmpg-social-btn whatsapp" title="Partilhar no WhatsApp"><i class="fa-brands fa-whatsapp"></i></a>
                        <a href="https://www.facebook.com/sharer/sharer.php?u=<?php echo esc_url( $gallery_url ); ?>" target="_blank" class="jmpg-social-btn facebook" title="Partilhar no Facebook"><i class="fa-brands fa-facebook-f"></i></a>
                        <a href="https://twitter.com/intent/tweet?url=<?php echo esc_url( $gallery_url ); ?>&text=<?php echo esc_attr( $share_text ); ?>" target="_blank" class="jmpg-social-btn twitter" title="Partilhar no X (Twitter)"><i class="fa-brands fa-x-twitter"></i></a>
                    </div>
                    <p class="description"><?php esc_html_e( 'Para o Instagram, copie o link acima e cole na sua bio ou numa mensagem.', 'jmpg-face-match-for-photographers' ); ?></p>
                </div>
                
                <div class="jmpg-next-actions">
                    <a href="<?php echo esc_url( remove_query_arg( array( 'jmpg_message', 'gallery_id' ) ) ); ?>" class="button button-primary"><?php esc_html_e( 'Criar Nova Galeria', 'jmpg-face-match-for-photographers' ); ?></a>
                    <a href="<?php echo esc_url( $edit_url ); ?>" class="button button-secondary"><?php esc_html_e( 'Editar Galeria no Admin', 'jmpg-face-match-for-photographers' ); ?></a>
                </div>
            </div>
            <?php
        
        // Uploader de imagens (Passo 2)
        } else if ( $message === 'upload' && $gallery_id > 0 ) {
            
            $gallery = get_post($gallery_id);
            if (!$gallery || $gallery->post_type !== 'jmpg_gallery') {
                echo '<p>' . esc_html__( 'Galeria não encontrada.', 'jmpg-face-match-for-photographers' ) . '</p>';
                echo '</div>'; 
                return ob_get_clean();
            } 
            
            $is_s3_enabled = false;
            if ( $this->premium && method_exists( $this->premium, 'is_s3_enabled' ) ) {
                $is_s3_enabled = $this->premium->is_s3_enabled();
            }
            ?>
            <div id="jmpg-uploader-container" data-gallery-id="<?php echo esc_attr( $gallery_id ); ?>" data-s3-enabled="<?php echo $is_s3_enabled ? 'true' : 'false'; ?>">
                <h3><?php 
                    printf( 
                        /* translators: %s: Gallery title. */
                        esc_html__( 'Passo 2: Adicionar Imagens à Galeria "%s"', 'jmpg-face-match-for-photographers' ), 
                        esc_html( $gallery->post_title ) 
                    ); 
                ?></h3>

                <div class="jmpg-upload-actions">
                    <button type="button" id="jmpg-frontend-upload-button" class="button button-primary button-large"><?php esc_html_e( 'Adicionar Imagens', 'jmpg-face-match-for-photographers' ); ?></button>
                </div>
                
                <p id="jmpg-upload-status" class="jmpg-status-message" style="display:none;"></p>

                <h4><?php esc_html_e( 'Imagens Carregadas:', 'jmpg-face-match-for-photographers' ); ?></h4>
                <ul id="jmpg-uploaded-images-grid" style="display: flex; flex-wrap: wrap; list-style: none; padding: 0; margin: 0; min-height: 120px; background: #f0f0f1; border: 1px solid #ddd; padding: 10px;">
                    <?php
                    $images = get_posts(array(
                        'post_type' => 'attachment', 'post_status' => 'inherit', 'post_parent' => $gallery_id,
                        'post_mime_type' => 'image', 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'DESC'
                    ));
                    foreach ($images as $image) {
                        echo '<li id="jmpg-thumb-' . esc_attr( $image->ID ) . '" class="jmpg-thumb-item">' . wp_kses_post( wp_get_attachment_image( $image->ID, 'thumbnail' ) ) . '</li>';
                    }
                    ?>
                </ul>
                
                <div class="actions">
                    <a href="<?php echo esc_url(add_query_arg(array('jmpg_message' => 'success', 'gallery_id' => $gallery_id), remove_query_arg('jmpg_message'))); ?>" class="button button-primary button-large"><?php esc_html_e( 'Concluir e Ver Link de Partilha', 'jmpg-face-match-for-photographers' ); ?></a>
                </div>
            </div>
            <?php

        // Formulário de Criação (Passo 1)
        } else {
            if ( $message === 'error' ) {
                ?>
                <div class="jmpg-error-message">
                    <?php esc_html_e( 'Ocorreu um erro. Por favor, certifique-se de que preencheu o título da galeria.', 'jmpg-face-match-for-photographers' ); ?>
                </div>
                <?php
            }
            ?>
            <form id="jmpg-frontend-gallery-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
                
                <input type="hidden" name="action" value="jmpg_create_gallery" />
                <?php wp_nonce_field( 'jmpg_frontend_gallery_creation', 'jmpg_frontend_nonce' ); ?>
                
                <h3><?php esc_html_e( 'Passo 1: Criar a Galeria', 'jmpg-face-match-for-photographers' ); ?></h3>

                <div class="form-field">
                    <label for="gallery_title">
                        <?php esc_html_e( 'Nome da Galeria:', 'jmpg-face-match-for-photographers' ); ?> <span style="color: red;">*</span>
                    </label>
                    <input type="text" id="gallery_title" name="gallery_title" required />
                </div>

                <div class="form-field">
                    <label for="cover_image">
                        <?php esc_html_e( 'Imagem de Capa (Opcional):', 'jmpg-face-match-for-photographers' ); ?>
                    </label>
                    <input type="file" id="cover_image" name="cover_image" accept="image/*" />
                    <p class="description"><?php esc_html_e( 'Esta será a imagem de destaque da galeria. Se não for fornecida, a primeira imagem que carregar será usada como capa.', 'jmpg-face-match-for-photographers' ); ?></p>
                </div>
                
                <?php
                if ( $this->premium && method_exists( $this->premium, 'render_rekognition_checkbox' ) ) {
                    $this->premium->render_rekognition_checkbox();
                }
                ?>

                <button type="submit" class="button button-primary button-large"><?php esc_html_e( 'Criar Galeria e Adicionar Fotos', 'jmpg-face-match-for-photographers' ); ?></button>

            </form>
            <?php
        }

        echo '</div>'; 
        return ob_get_clean();
    }

    /**
     * Processa a submissão do formulário (admin-post.php).
     */
    public function process_gallery_creation() {
        if ( ! isset( $_POST['jmpg_frontend_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['jmpg_frontend_nonce'] ) ), 'jmpg_frontend_gallery_creation' ) ) {
            wp_die( esc_html__( 'Falha na verificação de segurança. Não autorizado.', 'jmpg-face-match-for-photographers' ), 403 );
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Não tem permissão para realizar esta ação.', 'jmpg-face-match-for-photographers' ), 403 );
        }

        $gallery_title = isset( $_POST['gallery_title'] ) ? sanitize_text_field( wp_unslash( $_POST['gallery_title'] ) ) : '';
        $redirect_url = esc_url_raw( wp_get_referer() );
        
        if ( empty( $gallery_title ) ) {
            wp_safe_redirect( add_query_arg( 'jmpg_message', 'error', $redirect_url ) );
            exit;
        }

        if ( ! post_type_exists( 'jmpg_gallery' ) ) {
            if ( class_exists( 'JMPG_Admin' ) ) {
                $jmpg_admin = new JMPG_Admin( 'jmpg-face-match-for-photographers', JMPG_VERSION );
                add_action( 'init', array( $jmpg_admin, 'register_gallery_cpt' ), 0 );
            }
        }

        $new_gallery_id = wp_insert_post( array(
            'post_title'    => $gallery_title,
            'post_type'     => 'jmpg_gallery',
            'post_status'   => 'publish', 
            'post_author'   => get_current_user_id(),
        ) );

        if ( is_wp_error( $new_gallery_id ) || $new_gallery_id === 0 ) {
            wp_safe_redirect( add_query_arg( 'jmpg_message', 'error', $redirect_url ) );
            exit;
        }

        if ( $this->premium && method_exists( $this->premium, 'maybe_save_rekognition_meta' ) ) {
            $use_rekognition = isset( $_POST['use_rekognition'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['use_rekognition'] ) );
            $this->premium->maybe_save_rekognition_meta( $new_gallery_id, $use_rekognition );
        }

        if ( isset( $_FILES['cover_image'] ) && isset( $_FILES['cover_image']['name'] ) && isset( $_FILES['cover_image']['error'] ) && $_FILES['cover_image']['error'] === UPLOAD_ERR_OK ) {
            $overrides = array( 'test_form' => false );
            $cover_image_data = wp_handle_upload( $_FILES['cover_image'], $overrides );
            
            if ( isset( $cover_image_data['file'] ) ) {
                $attachment_id = wp_insert_attachment( array(
                    'post_title'     => sanitize_file_name( $_FILES['cover_image']['name'] ),
                    'post_content'   => '',
                    'post_status'    => 'inherit',
                    'post_mime_type' => $cover_image_data['type'],
                ), $cover_image_data['file'], $new_gallery_id );

                if ( ! is_wp_error( $attachment_id ) ) {
                    require_once( ABSPATH . 'wp-admin/includes/image.php' );
                    wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $cover_image_data['file'] ) );
                    set_post_thumbnail( $new_gallery_id, $attachment_id );
                    update_post_meta( $new_gallery_id, '_jmpg_gallery_cover_id', $attachment_id );
                }
            }
        }

        wp_safe_redirect( add_query_arg( array(
            'jmpg_message' => 'upload',
            'gallery_id'  => $new_gallery_id,
        ), remove_query_arg( 'jmpg_message', $redirect_url ) ) ); 
        exit;
    }
    
    private function handle_upload_single( $file_data, $post_id ) {
        if ( function_exists('jmpg_fs') ) {
            $check_file = array( 'name' => $file_data['name'], 'type' => $file_data['type'] );
            $_POST['post_id'] = $post_id; 
            // Core upload hook is required to let WordPress and integrations validate the file.
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
            $pre_filtered_file = apply_filters( 'wp_handle_upload_prefilter', $check_file );
            unset( $_POST['post_id'] );
            
            if ( is_wp_error( $pre_filtered_file ) ) {
                 return $pre_filtered_file;
            }
        }
        
        $file_return = wp_handle_upload( $file_data, array( 'test_form' => false, 'action' => 'jmpg_create_gallery' ) );

        if ( ! empty( $file_return['file'] ) && class_exists( 'JMPG_Image_Utils' ) ) {
            $optimized_path = JMPG_Image_Utils::optimize_for_gallery( $file_return['file'] );
            if ( ! is_wp_error( $optimized_path ) ) $file_return['file'] = $optimized_path;
        }

        if ( empty( $file_return['error'] ) ) {
            $attachment_data = array(
                'post_mime_type' => $file_return['type'],
                'post_title'     => sanitize_file_name( $file_data['name'] ),
                'post_content'   => '',
                'post_status'    => 'inherit',
                'post_parent'    => $post_id,
            );

            $attachment_id = wp_insert_attachment( $attachment_data, $file_return['file'], $post_id );
            if ( ! is_wp_error( $attachment_id ) ) {
                wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $file_return['file'] ) );
                return $attachment_id;
            }
        }
        
        return new WP_Error( 'upload_failed', $file_return['error'] ?? __( 'Falha desconhecida no upload.', 'jmpg-face-match-for-photographers' ) );
    }

    public function enqueue_scripts_and_styles() {
        // Mantém compatibilidade se chamado diretamente
        $this->enqueue_styles_and_scripts();
    }

    public function enqueue_styles_and_scripts() {
        if ( ! $this->is_shortcode_rendered ) {
            return;
        }
        
        wp_enqueue_style(
            'jmpg-frontend-admin-style',
            JMPG_PLUGIN_URL . 'assets/css/jmpg-frontend-admin.css',
            array(),
            '1.0.0',
            'all'
        );

        wp_enqueue_script( 'jmpg-qrcode-lib', JMPG_PLUGIN_URL . 'assets/js/qrcode.min.js', array(), '1.0.0', true );

        wp_enqueue_media();
        wp_enqueue_script( 'jmpg-faceapi-js', JMPG_PLUGIN_URL . 'assets/js/faceapi.js', array(), '0.22.2', true );
        
        $uploader_handle = 'jmpg-frontend-uploader-script';
        wp_register_script(
            $uploader_handle,
            '', 
            array( 'jquery', 'wp-backbone', 'media-editor', 'jmpg-faceapi-js', 'jmpg-qrcode-lib' ), 
            JMPG_VERSION, 
            true 
        );
        wp_enqueue_script( $uploader_handle );

        $ajax_url = admin_url( 'admin-ajax.php' );
        if ( is_ssl() && substr( $ajax_url, 0, 5 ) === 'http:' ) {
            $ajax_url = str_replace( 'http:', 'https:', $ajax_url );
        }

        wp_localize_script(
            $uploader_handle,
            'jmpg_uploader_vars',
            array(
                'ajax_url' => $ajax_url,
                'nonce'    => wp_create_nonce( 'jmpg_admin_nonce' ),
                'face_api_models' => JMPG_PLUGIN_URL . 'assets/js/models/',
                'save_descriptor_action' => 'jmpg_save_face_descriptor',
                'get_image_url_action' => 'jmpg_get_image_url',
                'set_image_parent_action' => 'jmpg_set_image_parent',
                'ai_model' => get_option( 'jmpg_ai_detection_model', 'tiny' ),
                'i18n'     => array(
                    'getting_presigned_url' => __( 'A obter autorização de upload...', 'jmpg-face-match-for-photographers' ),
                    'uploading_to_s3' => __( 'A enviar para o S3...', 'jmpg-face-match-for-photographers' ),
                    'registering_file' => __( 'A registar no WordPress...', 'jmpg-face-match-for-photographers' ),
                    's3_upload_complete' => __( 'Upload para S3 concluído!', 'jmpg-face-match-for-photographers' ),
                    'uploading' => __( 'A carregar...', 'jmpg-face-match-for-photographers' ),
                    'upload_error' => __( 'Erro no upload:', 'jmpg-face-match-for-photographers' ),
                )
            )
        );
        
        if ( $this->premium && method_exists( $this->premium, 'maybe_add_s3_vars' ) ) {
            $this->premium->maybe_add_s3_vars( $uploader_handle );
        }

        $this->add_inline_uploader_script( $uploader_handle );
        
        $custom_css = "
            .jmpg-upload-actions { text-align: center; }
            .jmpg-social-buttons a i { font-family: 'Font Awesome 6 Brands'; }
        ";
        wp_add_inline_style( 'jmpg-frontend-admin-style', $custom_css );

        wp_enqueue_style( 'font-awesome-brands', JMPG_PLUGIN_URL . 'assets/css/font-awesome.min.css', array(), '6.5.2' );
    }

    /**
     * Adiciona o JavaScript para o uploader diretamente na página.
     */
    private function add_inline_uploader_script( $handle = 'jquery' ) {
        $script = <<<'JS'
(function($) {
    'use strict';

    var vars = window.jmpg_uploader_vars || {};
    var $container = $('#jmpg-uploader-container');
    var galleryId = parseInt($container.data('gallery-id'), 10) || 0;
    var uploader;

    $('#jmpg-frontend-upload-button').on('click', function(event) {
        event.preventDefault();

        if (uploader) {
            uploader.open();
            return;
        }

        uploader = wp.media({
            title: 'Selecionar imagens para a galeria',
            button: { text: 'Adicionar imagens' },
            multiple: true,
            library: { type: 'image' }
        });

        uploader.on('select', function() {
            var attachments = uploader.state().get('selection').toJSON();
            var $status = $('#jmpg-upload-status');
            var index = 0;

            function attachNext() {
                if (index >= attachments.length) {
                    $status.text('Imagens adicionadas com sucesso.').css('color', 'green').show();
                    return;
                }

                var attachment = attachments[index++];
                $status.text('A adicionar imagem ' + index + ' de ' + attachments.length + '...').css('color', '#0073aa').show();

                $.post(vars.ajax_url, {
                    action: vars.set_image_parent_action,
                    nonce: vars.nonce,
                    image_id: attachment.id,
                    gallery_id: galleryId
                }).done(function(response) {
                    if (response.success) {
                        $('#jmpg-uploaded-images-grid').append(
                            '<li class="jmpg-thumb-item" id="jmpg-thumb-' + attachment.id + '">' +
                            '<img src="' + (attachment.url || '') + '" alt="" />' +
                            '</li>'
                        );
                    }
                    attachNext();
                }).fail(function() {
                    $status.text('Falha ao adicionar uma das imagens.').css('color', 'red').show();
                });
            }

            attachNext();
        });

        uploader.open();
    });
}(jQuery));
JS;

        wp_add_inline_script( $handle, $script );
    }

    public function print_media_templates() {
        if ( function_exists( 'wp_print_media_templates' ) ) {
            wp_print_media_templates();
        }
    }
}
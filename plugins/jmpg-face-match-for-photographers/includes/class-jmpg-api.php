<?php
/**
 * A classe responsável por gerir a API e lógica AJAX do Frontend (Face Matching e Carrinho).
 *
 * @package JMPG_Face_Match_For_Photographers
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Segurança: Bloqueia acesso direto ao ficheiro
}

class JMPG_API {

    public function __construct() {
        
        // 1. Hooks AJAX para Face Matching Local (FaceAPI)
        add_action( 'wp_ajax_jmpg_compare_faces', array( $this, 'ajax_compare_face_descriptors' ) );
        add_action( 'wp_ajax_nopriv_jmpg_compare_faces', array( $this, 'ajax_compare_face_descriptors' ) );
        
        // Endpoint para traduzir o URL do S3 para o ID do anexo do WordPress.
        add_action( 'wp_ajax_jmpg_get_attachment_id_from_s3_url', array( $this, 'ajax_get_attachment_id_from_s3_url' ) );
        add_action( 'wp_ajax_nopriv_jmpg_get_attachment_id_from_s3_url', array( $this, 'ajax_get_attachment_id_from_s3_url' ) );

        // 2. Hooks AJAX do Carrinho e Downloads
        add_action( 'wp_ajax_jmpg_add_to_cart', array( $this, 'ajax_add_to_cart' ) );
        add_action( 'wp_ajax_nopriv_jmpg_add_to_cart', array( $this, 'ajax_add_to_cart' ) );

        add_action( 'wp_ajax_jmpg_track_download', array( $this, 'ajax_track_download' ) );
        add_action( 'wp_ajax_nopriv_jmpg_track_download', array( $this, 'ajax_track_download' ) );

        add_action( 'wp_ajax_jmpg_download_photo', array( $this, 'ajax_download_photo' ) );
        add_action( 'wp_ajax_nopriv_jmpg_download_photo', array( $this, 'ajax_download_photo' ) );
        
        // 3. Hooks de Integração com WooCommerce
        if ( class_exists( 'WooCommerce' ) ) {
            add_filter( 'woocommerce_cart_item_thumbnail', array( $this, 'display_photo_thumbnail' ), 10, 3 );
            add_filter( 'woocommerce_get_item_data', array( $this, 'display_photo_id_in_cart' ), 10, 2 );
            add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'save_gallery_data_to_order_item' ), 20, 4 );
            add_filter( 'woocommerce_order_item_name', array( $this, 'display_photo_in_order' ), 10, 2 );
            add_filter( 'woocommerce_downloadable_file_url', array( $this, 'get_custom_download_file_url' ), 10, 5 );
            add_filter( 'woocommerce_hidden_order_item_meta', array( $this, 'hide_order_item_meta' ) );
        }

        // 4. Carregar sub-classe de API Premium se disponível
        if ( function_exists( 'jmpg_fs' ) && jmpg_fs()->can_use_premium_code() ) {
            if ( class_exists( 'JMPG_API_Premium_Only' ) ) {
                $premium_api = new JMPG_API_Premium_Only( $this );
                $premium_api->register_premium_hooks();
            }
        }
    }
    
    /**
     * Helper function to normalize S3 URLs for consistent storage and lookup.
     *
     * @param string $url The S3 URL to normalize.
     * @return string The normalized S3 URL.
     */
    public function normalize_s3_url( $url ) {
        if ( empty( $url ) ) {
            return '';
        }
        $url_parts = wp_parse_url( $url );
        if ( ! $url_parts || ! isset( $url_parts['scheme'], $url_parts['host'], $url_parts['path'] ) ) {
            return $url; 
        }
        return rtrim( $url_parts['scheme'] . '://' . $url_parts['host'] . $url_parts['path'], '/' );
    }

    public function get_custom_download_file_url( $file_url, $product_id, $order_id, $product_download_id, $item_id ) {
        if ( ! $order_id || ! $item_id ) {
            return $file_url;
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return $file_url;
        }

        $item = $order->get_item( $item_id );
        if ( ! $item || ! is_a( $item, 'WC_Order_Item_Product' ) ) {
            return $file_url;
        }

        $s3_url = wc_get_order_item_meta( $item->get_id(), 'jmpg_s3_photo_url', true );
        if ( ! empty( $s3_url ) ) {
            return $s3_url;
        }

        return $file_url;
    }

    public function hide_order_item_meta( $hidden_meta ) {
        $hidden_meta[] = 'jmpg_gallery_id';
        $hidden_meta[] = 'jmpg_photo_id';
        $hidden_meta[] = 'jmpg_s3_photo_url';
        return $hidden_meta;
    }

    //----------------------------------------------------------------------
    // LÓGICA AJAX: PESQUISA FACE-API (LOCAL)
    //----------------------------------------------------------------------

    public function ajax_compare_face_descriptors() {
        if ( ! defined( 'DOING_AJAX' ) || ! DOING_AJAX ) {
            wp_die();
        }

        try {
            if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nonce'] ) ), 'jmpg_frontend_nonce' ) ) {
                wp_send_json_error( array( 'message' => __( 'Segurança Inválida ou Permissão Negada.', 'jmpg-face-match-for-photographers' ) ), 403 ); 
            }

            $gallery_id = isset( $_POST['gallery_id'] ) ? absint( $_POST['gallery_id'] ) : 0;
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            $client_descriptor_string = isset( $_POST['descriptor'] ) ? wp_unslash( $_POST['descriptor'] ) : ( isset( $_POST['face_descriptor'] ) ? wp_unslash( $_POST['face_descriptor'] ) : null );

            if ( $gallery_id === 0 || empty( $client_descriptor_string ) ) {
                wp_send_json_error( array( 'message' => __( 'Galeria ID ou descritor do cliente em falta.', 'jmpg-face-match-for-photographers' ) ), 400 ); 
            }

            $client_descriptor_array = json_decode( $client_descriptor_string, true );
            if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $client_descriptor_array ) || count( $client_descriptor_array ) !== 128 ) {
                wp_send_json_error( array( 'message' => __( 'Descritor de cliente inválido ou corrompido.', 'jmpg-face-match-for-photographers' ) ), 400 );
            }

            $client_threshold = isset( $_POST['threshold'] ) ? floatval( $_POST['threshold'] ) : 0;
            $threshold = ( $client_threshold >= 0.1 && $client_threshold <= 0.9 )
                ? $client_threshold
                : (float) get_option( 'jmpg_face_match_threshold', 0.45 );
            
            $gallery_images = get_posts( array(
                'post_type'      => 'attachment',
                'post_status'    => 'inherit',
                'post_parent'    => $gallery_id,
                'posts_per_page' => -1,
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                'meta_query'     => array(
                    array(
                        'key'     => '_jmpg_face_descriptor',
                        'compare' => 'EXISTS',
                    ),
                ),
                'fields'         => 'ids',
                'orderby'        => 'ID',
                'order'          => 'ASC',
            ) );

            $matched_image_ids = array();
            
            foreach ( $gallery_images as $image_id ) {
                $gallery_descriptor_string = get_post_meta( $image_id, '_jmpg_face_descriptor', true );
                
                if ( $gallery_descriptor_string ) {
                    $gallery_descriptor_array = json_decode( $gallery_descriptor_string, true );
                    
                    if ( is_array( $gallery_descriptor_array ) && ! empty( $gallery_descriptor_array ) && ! is_array( $gallery_descriptor_array[0] ) ) {
                        $gallery_descriptor_array = array( $gallery_descriptor_array );
                    }

                    if ( is_array( $gallery_descriptor_array ) ) {
                        foreach ( $gallery_descriptor_array as $single_gallery_descriptor ) {
                            $distance = $this->calculate_euclidean_distance( $client_descriptor_array, $single_gallery_descriptor );
                            
                            if ( $distance <= $threshold ) {
                                $full_file_path = get_attached_file( $image_id );
                                $file_name = $full_file_path ? basename( $full_file_path ) : 'ID_' . $image_id;

                                $display_url = get_post_meta( $image_id, '_jmpg_s3_thumb_url', true );
                                if ( empty( $display_url ) ) {
                                    $display_url = wp_get_attachment_image_url( $image_id, 'medium_large' );
                                }
                                if ( ! $display_url ) {
                                    $display_url = wp_get_attachment_url( $image_id );
                                }
                                
                                $matched_image_ids[] = array(
                                    'id'        => $image_id,
                                    'url'       => $display_url, 
                                    'file_name' => $file_name,
                                    'distance'  => round( (float) $distance, 4 ),
                                );
                                break; 
                            }
                        }
                    }
                }
            }
            
            if ( empty( $matched_image_ids ) ) {
                wp_send_json_success( array( 
                    'message' => __( 'Nenhuma foto encontrada para o seu rosto nesta galeria.', 'jmpg-face-match-for-photographers' ),
                    'matches' => array(),
                ) );
            } else {
                usort( $matched_image_ids, function( $a, $b ) {
                    if ( $a['distance'] == $b['distance'] ) {
                        return 0;
                    }
                    return ( $a['distance'] < $b['distance'] ) ? -1 : 1;
                } );

                /* translators: %d: Number of photos found. */
                $message = sprintf( __( '%d fotos encontradas!', 'jmpg-face-match-for-photographers' ), number_format_i18n( count( $matched_image_ids ) ) );
                wp_send_json_success( array( 
                    'message' => $message,
                    'matches' => $matched_image_ids,
                ) );
            }

        } catch ( \Throwable $th ) {
            wp_send_json_error( array( 
                'message' => __( 'ERRO CRÍTICO INTERNO: Falha no processamento. Verifique logs do servidor.', 'jmpg-face-match-for-photographers' ), 
                'debug'   => $th->getMessage() . ' na linha ' . $th->getLine(),
            ), 500 ); 
        }
    }

    public function ajax_get_attachment_id_from_s3_url() {
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nonce'] ) ), 'jmpg_frontend_nonce' ) ) {
            wp_send_json_error( array( 'message' => 'Nonce inválido.' ), 403 );
        }

        $raw_s3_url = isset( $_POST['s3_url'] ) ? esc_url_raw( wp_unslash( $_POST['s3_url'] ) ) : '';

        if ( empty( $raw_s3_url ) ) {
            wp_send_json_error( array( 'message' => 'URL do S3 em falta.' ), 400 );
        }

        $normalized_s3_url = $this->normalize_s3_url( $raw_s3_url );
        $transient_key     = 'jmpg_s3_url_to_id_' . md5( $normalized_s3_url );
        $attachment_id     = get_transient( $transient_key );

        if ( false === $attachment_id ) {
            global $wpdb;

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $attachment_id = $wpdb->get_var( $wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta} 
                 WHERE meta_key IN ('_jmpg_s3_original_url', '_jmpg_s3_url') 
                   AND meta_value = %s
                 LIMIT 1",
                $normalized_s3_url
            ) );

            if ( ! $attachment_id ) {
                $url_path = ltrim( wp_parse_url( $normalized_s3_url, PHP_URL_PATH ), '/' );

                if ( ! empty( $url_path ) ) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                    $attachment_id = $wpdb->get_var( $wpdb->prepare(
                        "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ('_jmpg_s3_original_url', '_jmpg_s3_key') AND meta_value LIKE %s LIMIT 1",
                        '%' . $wpdb->esc_like( $url_path )
                    ) );
                }
            }

            if ( ! $attachment_id ) {
                $filename = basename( $normalized_s3_url );
                if ( ! empty( $filename ) ) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                    $attachment_id = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s LIMIT 1", '%' . $wpdb->esc_like( $filename ) ) );
                }
            }

            set_transient( $transient_key, (int) $attachment_id, HOUR_IN_SECONDS );
        }

        $attachment_id = (int) $attachment_id;

        if ( $attachment_id ) {
            wp_send_json_success( array( 'attachment_id' => (int) $attachment_id ) );
        } else {
            wp_send_json_error( array( 'message' => 'Anexo não encontrado na base de dados.' ), 404 );
        }
    }

    //----------------------------------------------------------------------
    // AUXILIARES E OUTROS ENDPOINTS AJAX (DOWNLOADS E CARRINHO)
    //----------------------------------------------------------------------

    private function calculate_euclidean_distance( $v1, $v2 ) {
        $v1_float = array_map( 'floatval', $v1 );
        $v2_float = array_map( 'floatval', $v2 );

        if ( count( $v1_float ) !== count( $v2_float ) ) {
            return 999999.0;
        }

        $sum_of_squares = 0.0;
        for ( $i = 0; $i < count( $v1_float ); $i++ ) {
            $diff = $v1_float[ $i ] - $v2_float[ $i ];
            $sum_of_squares += $diff * $diff;
        }

        return sqrt( $sum_of_squares );
    }

    public function ajax_track_download() {
        if ( ! session_id() && ! headers_sent() ) {
            session_start();
        }

        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nonce'] ) ), 'jmpg_frontend_nonce' ) ) {
            wp_send_json_error( 'Nonce inválido.', 403 );
        }

        $gallery_id  = isset( $_POST['gallery_id'] ) ? absint( $_POST['gallery_id'] ) : 0;
        $session_key = 'jmpg_gallery_access_' . $gallery_id;

        if ( isset( $_SESSION[ $session_key ] ) && (int) $_SESSION[ $session_key ] > 0 ) {
            $lead_id = absint( $_SESSION[ $session_key ] );

            global $wpdb;
            $table_name = $wpdb->prefix . 'jmpg_gallery_leads';
            
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->query( $wpdb->prepare(
                "UPDATE `{$table_name}` SET download_count = download_count + 1 WHERE id = %d",
                $lead_id
            ) );

            session_write_close();
        }

        wp_send_json_success();
    }

    public function ajax_download_photo() {
        while ( ob_get_level() ) {
            ob_end_clean();
        }

        if ( ! isset( $_GET['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['nonce'] ) ), 'jmpg_frontend_nonce' ) ) {
            status_header( 403 );
            wp_die( 'Sessão expirada ou download não autorizado.', 'Erro 403', array( 'response' => 403 ) );
        }
    
        $photo_id_or_url = isset( $_GET['photo_id'] ) ? sanitize_text_field( wp_unslash( $_GET['photo_id'] ) ) : '';
        $gallery_id      = isset( $_GET['gallery_id'] ) ? absint( wp_unslash( $_GET['gallery_id'] ) ) : 0;

        if ( empty( $photo_id_or_url ) ) {
            status_header( 400 );
            wp_die( 'Foto inválida ou em falta.', 'Erro 400', array( 'response' => 400 ) );
        }

        if ( $gallery_id > 0 ) {
            if ( 'jmpg_gallery' !== get_post_type( $gallery_id ) || '1' !== get_post_meta( $gallery_id, '_jmpg_allow_free_downloads', true ) ) {
                status_header( 403 );
                wp_die( 'Download não autorizado para esta galeria.', 'Erro 403', array( 'response' => 403 ) );
            }
        }

        $file_data     = '';
        $filename      = 'download.jpg';
        $attachment_id = 0;
    
        if ( is_numeric( $photo_id_or_url ) ) {
            $attachment_id = (int) $photo_id_or_url;
            $file_path     = get_attached_file( $attachment_id );
            
            if ( $file_path && file_exists( $file_path ) ) {
                $filename  = basename( $file_path );
                $file_data = file_get_contents( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
            }
        } else {
            $s3_url   = esc_url_raw( $photo_id_or_url );
            $filename = basename( wp_parse_url( $s3_url, PHP_URL_PATH ) );
            $response = wp_safe_remote_get( $s3_url, array( 'timeout' => 60 ) );
            
            if ( ! is_wp_error( $response ) && wp_remote_retrieve_response_code( $response ) === 200 ) {
                $file_data = wp_remote_retrieve_body( $response );
            }
        }

        if ( $attachment_id > 0 ) {
            $attachment_gallery_id = (int) get_post_field( 'post_parent', $attachment_id );

            if ( 0 === $gallery_id ) {
                $gallery_id = $attachment_gallery_id;
            }

            if ( $attachment_gallery_id !== $gallery_id ) {
                status_header( 403 );
                wp_die( 'Foto não autorizada para esta galeria.', 'Erro 403', array( 'response' => 403 ) );
            }

            if ( 'jmpg_gallery' !== get_post_type( $gallery_id ) || '1' !== get_post_meta( $gallery_id, '_jmpg_allow_free_downloads', true ) ) {
                status_header( 403 );
                wp_die( 'Download não autorizado para esta galeria.', 'Erro 403', array( 'response' => 403 ) );
            }
        }
    
        $watermark_enabled = true; 

        if ( $watermark_enabled && class_exists( 'JMPG_Watermark' ) ) {
            if ( $attachment_id > 0 ) {
                JMPG_Watermark::apply_and_output( $attachment_id, null, $filename );
            }

            if ( ! empty( $file_data ) ) {
                JMPG_Watermark::apply_and_output( 0, $file_data, $filename );
            }
        }

        if ( empty( $file_data ) ) {
            status_header( 404 );
            wp_die( 'Erro ao obter o conteúdo da imagem para download.', 'Erro 404', array( 'response' => 404 ) );
        } 
    
        header( 'Content-Description: File Transfer' );
        header( 'Content-Type: application/octet-stream' );
        header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
        header( 'Expires: 0' );
        header( 'Cache-Control: must-revalidate' );
        header( 'Pragma: public' );
        header( 'Content-Length: ' . strlen( $file_data ) );
    
        echo $file_data; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        exit;
    }

    //----------------------------------------------------------------------
    // LÓGICA WOOCOMMERCE
    //----------------------------------------------------------------------

    public function ajax_add_to_cart() {
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nonce'] ) ), 'jmpg_frontend_nonce' ) ) {
            wp_send_json_error( 'Nonce inválido.', 403 );
        }

        if ( ! class_exists( 'WooCommerce' ) || ! WC()->cart ) {
            wp_send_json_error( array( 'message' => 'WooCommerce não está ativo ou carrinho não inicializado.' ), 500 );
        }
        
        $gallery_id      = isset( $_POST['gallery_id'] ) ? absint( wp_unslash( $_POST['gallery_id'] ) ) : 0;
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $raw_images      = isset( $_POST['selected_images'] ) ? (array) wp_unslash( $_POST['selected_images'] ) : array(); 
        $selected_images = array_map( 'sanitize_text_field', $raw_images );

        if ( empty( $selected_images ) || $gallery_id === 0 ) {
            wp_send_json_error( 'Parâmetros de carrinho inválidos.', 400 );
        }

        $gallery_specific_products = get_post_meta( $gallery_id, '_jmpg_associated_product_ids', true );
        $gallery_specific_products = is_array( $gallery_specific_products ) ? $gallery_specific_products : array();

        $use_global_products = get_post_meta( $gallery_id, '_jmpg_use_global_products', true );
        $global_products     = array();
        
        if ( $use_global_products === '1' ) {
            $global_products = get_option( 'jmpg_global_predefined_product_ids', array() );
            $global_products = is_array( $global_products ) ? $global_products : array();
        }
        
        $allowed_products = array_map( 'intval', array_unique( array_merge( $gallery_specific_products, $global_products ) ) );
        $items_added      = 0;

        foreach ( $selected_images as $photo_id ) {
            if ( empty( $photo_id ) ) {
                continue;
            }

            $product_field_name = 'jmpg_product_' . $photo_id; 
            $product_id_to_buy  = isset( $_POST[ $product_field_name ] ) ? absint( wp_unslash( $_POST[ $product_field_name ] ) ) : 0; 

            if ( $product_id_to_buy > 0 && in_array( $product_id_to_buy, $allowed_products, true ) ) {
                
                $cart_item_data = array(
                    'jmpg_gallery_id' => $gallery_id,
                );

                $s3_url = '';
                if ( is_numeric( $photo_id ) && intval( $photo_id ) > 0 ) {
                    $cart_item_data['jmpg_photo_id'] = intval( $photo_id );
                    
                    $s3_url = get_post_meta( intval( $photo_id ), '_jmpg_s3_original_url', true );
                    if ( empty( $s3_url ) ) {
                        $s3_url = get_post_meta( intval( $photo_id ), '_jmpg_s3_url', true );
                    }
                }

                if ( empty( $s3_url ) ) {
                    $s3_url_field_name = 'jmpg_s3_url_' . $photo_id;
                    $s3_url = isset( $_POST[ $s3_url_field_name ] ) ? esc_url_raw( wp_unslash( $_POST[ $s3_url_field_name ] ) ) : '';
                }

                if ( ! empty( $s3_url ) ) {
                    $parsed_url = wp_parse_url( $s3_url );
                    if ( isset( $parsed_url['path'] ) && strpos( basename( $parsed_url['path'] ), 'thumb-' ) === 0 ) {
                        $new_path = str_replace( '/thumb-', '/', $parsed_url['path'] );
                        $s3_url   = $parsed_url['scheme'] . '://' . $parsed_url['host'] . $new_path;
                    }
                    $cart_item_data['jmpg_s3_photo_url'] = $s3_url;
                }

                if ( WC()->cart->add_to_cart( $product_id_to_buy, 1, 0, array(), $cart_item_data ) ) {
                    $items_added++;
                }
            }
        }

        if ( $items_added > 0 ) {
            /* translators: %d: Number of photos added to the cart. */
            $message = sprintf( _n( '%d foto adicionada ao carrinho.', '%d fotos adicionadas ao carrinho.', $items_added, 'jmpg-face-match-for-photographers' ), number_format_i18n( $items_added ) );
            wp_send_json_success( array( 'message' => $message, 'cart_url' => wc_get_cart_url() ) );
        } else {
            wp_send_json_error( array( 'message' => 'Falha ao adicionar fotos ao carrinho.' ), 500 );
        }
    }

    public function display_photo_thumbnail( $image_html, $cart_item, $cart_item_key ) {
        if ( isset( $cart_item['jmpg_photo_id'] ) ) {
            $photo_id      = intval( $cart_item['jmpg_photo_id'] );
            $original_link = get_permalink( $cart_item['product_id'] );
            
            $thumbnail_html = wp_get_attachment_image( $photo_id, 'thumbnail', false, array(
                'style' => 'width: 60px; height: 60px; border: 1px solid #eee; object-fit: cover;',
                'alt'   => get_the_title( $photo_id ),
            ) );
            
            if ( $thumbnail_html ) {
                return '<a href="' . esc_url( $original_link ) . '">' . wp_kses_post( $thumbnail_html ) . '</a>';
            }
        } 
        elseif ( isset( $cart_item['jmpg_s3_photo_url'] ) ) {
            $s3_url = esc_url( $cart_item['jmpg_s3_photo_url'] );
            return '<img src="' . $s3_url . '" style="width: 60px; height: 60px; border: 1px solid #eee; object-fit: cover;" alt="Foto S3" />';
        }

        return $image_html;
    }
    
    public function display_photo_in_order( $name, $item ) {
        if ( is_a( $item, 'WC_Order_Item_Product' ) ) {
            $photo_id = wc_get_order_item_meta( $item->get_id(), 'jmpg_photo_id', true );
            if ( $photo_id ) {
                $thumbnail = wp_get_attachment_image( intval( $photo_id ), 'thumbnail', false, array(
                    'style' => 'width: 50px; height: 50px; margin-right: 10px; border: 1px solid #eee; float: left; object-fit: cover;',
                ) );
                $name = wp_kses_post( $thumbnail ) . $name;
            }
            $s3_url = wc_get_order_item_meta( $item->get_id(), 'jmpg_s3_photo_url', true );
            if ( $s3_url ) {
                $thumbnail = '<img src="' . esc_url( $s3_url ) . '" style="width: 50px; height: 50px; margin-right: 10px; border: 1px solid #eee; float: left; object-fit: cover;" alt="Foto S3" />';
                $name = $thumbnail . $name;
            }
        }
        return $name;
    }
    
    public function display_photo_id_in_cart( $item_data, $cart_item ) {
        $file_name = '';

        if ( isset( $cart_item['jmpg_photo_id'] ) ) {
            $photo_id       = intval( $cart_item['jmpg_photo_id'] );
            $full_file_path = get_attached_file( $photo_id );
            $file_name      = $full_file_path ? basename( $full_file_path ) : '#' . $photo_id;
        } 
        elseif ( isset( $cart_item['jmpg_s3_photo_url'] ) ) {
            $s3_url        = $cart_item['jmpg_s3_photo_url'];
            $transient_key = 'jmpg_s3_url_to_id_' . md5( $s3_url );
            $attachment_id = get_transient( $transient_key );

            if ( false === $attachment_id ) {
                global $wpdb;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $attachment_id = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_jmpg_s3_original_url' AND meta_value = %s", $s3_url ) );
                set_transient( $transient_key, (int) $attachment_id, HOUR_IN_SECONDS );
            }
            $attachment_id = (int) $attachment_id;
            $file_name     = $attachment_id > 0 ? basename( get_attached_file( $attachment_id ) ) : '';

            if ( empty( $file_name ) ) {
                $file_name = basename( wp_parse_url( $s3_url, PHP_URL_PATH ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
            }
        }

        if ( ! empty( $file_name ) ) {
            $item_data[] = array(
                'key'     => __( 'Referência da Foto', 'jmpg-face-match-for-photographers' ),
                'value'   => esc_html( $file_name ),
                'display' => '',
            );
        }

        return $item_data;
    }

    public function save_gallery_data_to_order_item( $item, $cart_item_key, $values, $order ) {
        if ( isset( $values['jmpg_gallery_id'] ) ) {
            $item->add_meta_data( 'jmpg_gallery_id', $values['jmpg_gallery_id'], true );
        }
        if ( isset( $values['jmpg_photo_id'] ) ) {
            $item->add_meta_data( 'jmpg_photo_id', $values['jmpg_photo_id'], true );
        }

        $s3_url = '';
        if ( isset( $values['jmpg_s3_photo_url'] ) ) {
            $s3_url = $values['jmpg_s3_photo_url'];
        } elseif ( isset( $values['jmpg_photo_id'] ) ) {
            $photo_id = intval( $values['jmpg_photo_id'] );
            $s3_url = get_post_meta( $photo_id, '_jmpg_s3_original_url', true );
            if ( empty( $s3_url ) ) {
                $s3_url = get_post_meta( $photo_id, '_jmpg_s3_url', true );
            }
        }

        if ( ! empty( $s3_url ) ) {
            $item->add_meta_data( 'jmpg_s3_photo_url', $s3_url, true );
        }
    }
}
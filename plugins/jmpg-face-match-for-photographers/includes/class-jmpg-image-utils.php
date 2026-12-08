<?php
/**
 * class-jmpg-image-utils.php
 *
 * Classe de utilitários para manipulação de imagens no plugin Face Match Photo.
 * Contém métodos estáticos para otimização e redimensionamento de imagens.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Sair se for acedido diretamente
}

class JMPG_Image_Utils {
    /**
     * Otimiza e redimensiona uma imagem para uso na galeria.
     *
     * @param string $file_path O caminho completo para o ficheiro de imagem.
     * @return string|WP_Error O caminho do ficheiro otimizado, ou WP_Error em caso de falha.
     */
    public static function optimize_for_gallery( $file_path ) {
        if ( ! class_exists( 'WP_Image_Editor' ) ) {
             require_once( ABSPATH . 'wp-admin/includes/image.php' );
        }

        // Tenta aumentar o limite de memória dinamicamente antes de processar a imagem
        if ( function_exists( 'wp_raise_memory_limit' ) ) {
            wp_raise_memory_limit( 'image' );
        }

        $max_width  = 1920; // Largura máxima para a imagem da galeria (Full HD)
        $quality    = 85;   // Qualidade da compressão (85 é um bom compromisso, 60 pode ser muito agressivo para IA)

        $editor = wp_get_image_editor( $file_path );

        if ( is_wp_error( $editor ) ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( 'JMPG Image Optimization Error: Failed to create image editor: ' . $editor->get_error_message() );
            return $file_path; // Retorna o caminho original, não impede o upload
        }

        $size = $editor->get_size();
        if ( $size['width'] > $max_width ) {
            $editor->resize( $max_width, null, false );
        }
        
        $editor->set_quality( $quality );

        $saved = $editor->save( $file_path );
        
        return is_wp_error( $saved ) ? $file_path : $saved['path'];
    }
}

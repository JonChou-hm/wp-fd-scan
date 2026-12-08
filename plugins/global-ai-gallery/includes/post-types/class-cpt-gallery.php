<?php
namespace GrowthAIWPGallery\CPT;

defined('ABSPATH') || exit;

final class Gallery {

    public const POST_TYPE = 'gawpg_gallery';

    public static function register(): void {
        $labels = [
            'name'                  => _x('Galerias', 'post type general name', 'global-ai-gallery'),
            'singular_name'         => _x('Galeria', 'post type singular name', 'global-ai-gallery'),
            'menu_name'             => _x('Global AI Gallery', 'admin menu', 'global-ai-gallery'),
            'name_admin_bar'        => _x('Galeria', 'add new on admin bar', 'global-ai-gallery'),
            'add_new'               => _x('Adicionar nova', 'gallery', 'global-ai-gallery'),
            'add_new_item'          => __('Adicionar nova galeria', 'global-ai-gallery'),
            'new_item'              => __('Nova galeria', 'global-ai-gallery'),
            'edit_item'             => __('Editar galeria', 'global-ai-gallery'),
            'view_item'             => __('Ver galeria', 'global-ai-gallery'),
            'all_items'             => __('Todas as galerias', 'global-ai-gallery'),
            'search_items'          => __('Pesquisar galerias', 'global-ai-gallery'),
            'not_found'             => __('Nenhuma galeria encontrada.', 'global-ai-gallery'),
            'not_found_in_trash'    => __('Nenhuma galeria no lixo.', 'global-ai-gallery'),
        ];

        $args = [
            'labels'             => $labels,
            'description'        => __('Galerias de imagens e vídeos.', 'global-ai-gallery'),
            'public'             => true,
            'publicly_queryable' => true,
            'show_ui'            => true,
            'show_in_menu'       => true,
            'show_in_rest'       => true,
            'query_var'          => true,
            'rewrite'            => ['slug' => 'galeria'],
            'capability_type'    => 'post',
            'has_archive'        => false,
            'hierarchical'       => false,
            'menu_position'      => 25,
            'menu_icon'          => 'dashicons-format-gallery',
            'supports'           => ['title', 'thumbnail', 'excerpt'],
        ];

        register_post_type(self::POST_TYPE, $args);
    }
}

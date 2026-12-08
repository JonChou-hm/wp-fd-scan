<?php
namespace GrowthAIWPGallery;

use GrowthAIWPGallery\CPT\Gallery;
use GrowthAIWPGallery\CPT\Album;

defined('ABSPATH') || exit;

final class Taxonomies {

    public const TAX_CATEGORY = 'gawpg_category';
    public const TAX_TAG      = 'gawpg_tag';

    public static function register(): void {
        register_taxonomy(self::TAX_CATEGORY, [Gallery::POST_TYPE, Album::POST_TYPE], [
            'labels' => [
                'name'              => _x('Categorias', 'taxonomy general name', 'global-ai-gallery'),
                'singular_name'     => _x('Categoria', 'taxonomy singular name', 'global-ai-gallery'),
                'menu_name'         => __('Categorias', 'global-ai-gallery'),
            ],
            'hierarchical'      => true,
            'show_ui'           => true,
            'show_in_rest'      => true,
            'show_admin_column' => true,
            'rewrite'           => ['slug' => 'galeria-categoria'],
        ]);

        register_taxonomy(self::TAX_TAG, [Gallery::POST_TYPE, Album::POST_TYPE], [
            'labels' => [
                'name'              => _x('Tags', 'taxonomy general name', 'global-ai-gallery'),
                'singular_name'     => _x('Tag', 'taxonomy singular name', 'global-ai-gallery'),
            ],
            'hierarchical'      => false,
            'show_ui'           => true,
            'show_in_rest'      => true,
            'show_admin_column' => true,
            'rewrite'           => ['slug' => 'galeria-tag'],
        ]);
    }
}

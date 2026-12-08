<?php
namespace GrowthAIWPGallery\CPT;

defined('ABSPATH') || exit;

final class Album {

    public const POST_TYPE = 'gawpg_album';

    public static function register(): void {
        $labels = [
            'name'                  => _x('Álbuns', 'post type general name', 'global-ai-gallery'),
            'singular_name'         => _x('Álbum', 'post type singular name', 'global-ai-gallery'),
            'menu_name'             => _x('Álbuns', 'admin menu', 'global-ai-gallery'),
            'add_new'               => _x('Adicionar novo', 'album', 'global-ai-gallery'),
            'add_new_item'          => __('Adicionar novo álbum', 'global-ai-gallery'),
            'edit_item'             => __('Editar álbum', 'global-ai-gallery'),
            'view_item'             => __('Ver álbum', 'global-ai-gallery'),
            'all_items'             => __('Todos os álbuns', 'global-ai-gallery'),
            'search_items'          => __('Pesquisar álbuns', 'global-ai-gallery'),
            'not_found'             => __('Nenhum álbum encontrado.', 'global-ai-gallery'),
        ];

        register_post_type(self::POST_TYPE, [
            'labels'             => $labels,
            'public'             => true,
            'show_ui'            => true,
            'show_in_menu'       => 'edit.php?post_type=' . Gallery::POST_TYPE,
            'show_in_rest'       => true,
            'rewrite'            => ['slug' => 'album'],
            'capability_type'    => 'post',
            'has_archive'        => false,
            'menu_icon'          => 'dashicons-format-gallery',
            'supports'           => ['title', 'thumbnail', 'excerpt'],
        ]);
    }
}

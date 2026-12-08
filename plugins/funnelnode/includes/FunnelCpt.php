<?php
declare(strict_types=1);

namespace FunnelNode;

defined('ABSPATH') || exit;

final class FunnelCpt
{
    public const POST_TYPE = 'funnelnode';

    public const META_GRAPH       = '_funnelnode_graph';
    public const META_GRAPH_DRAFT = '_funnelnode_graph_draft';
    public const META_SETTINGS    = '_funnelnode_settings';
    public const META_VERSION     = '_funnelnode_version';

    public function register(): void
    {
        add_action('init', [$this, 'register_post_type']);
        add_action('init', [$this, 'register_meta']);
    }

    public function register_post_type(): void
    {
        $labels = [
            'name'               => __('Funnels', 'funnelnode'),
            'singular_name'      => __('Funnel', 'funnelnode'),
            'add_new'            => __('Add Funnel', 'funnelnode'),
            'add_new_item'       => __('Add New Funnel', 'funnelnode'),
            'edit_item'          => __('Edit Funnel', 'funnelnode'),
            'new_item'           => __('New Funnel', 'funnelnode'),
            'view_item'          => __('View Funnel', 'funnelnode'),
            'search_items'       => __('Search Funnels', 'funnelnode'),
            'not_found'          => __('No funnels found', 'funnelnode'),
            'not_found_in_trash' => __('No funnels found in Trash', 'funnelnode'),
            'menu_name'          => __('Funnels', 'funnelnode'),
        ];

        register_post_type(self::POST_TYPE, [
            'labels'              => $labels,
            'public'              => false,
            'show_ui'             => false,
            'show_in_menu'        => false,
            'show_in_rest'        => false,
            'hierarchical'        => false,
            'supports'            => ['title', 'revisions', 'author'],
            'capability_type'     => 'post',
            'map_meta_cap'        => true,
            'has_archive'         => false,
            'rewrite'             => false,
            'query_var'           => false,
            'exclude_from_search' => true,
        ]);
    }

    public function register_meta(): void
    {
        $json_meta = [
            self::META_GRAPH,
            self::META_GRAPH_DRAFT,
            self::META_SETTINGS,
        ];

        foreach ($json_meta as $key) {
            register_post_meta(self::POST_TYPE, $key, [
                'type'          => 'string',
                'single'        => true,
                'default'       => '',
                'show_in_rest'  => false,
                'auth_callback' => static fn (): bool => current_user_can(Plugin::capability()),
            ]);
        }

        register_post_meta(self::POST_TYPE, self::META_VERSION, [
            'type'          => 'string',
            'single'        => true,
            'default'       => FUNNELNODE_VERSION,
            'show_in_rest'  => false,
            'auth_callback' => static fn (): bool => current_user_can(Plugin::capability()),
        ]);
    }
}

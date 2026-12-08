<?php
declare(strict_types=1);

namespace FunnelNode;

defined('ABSPATH') || exit;

final class Block
{
    public function register(): void
    {
        add_action('init', [$this, 'register_block']);
        add_action('enqueue_block_editor_assets', [$this, 'editor_data']);
    }

    public function register_block(): void
    {
        register_block_type(FUNNELNODE_DIR . 'blocks/funnel', [
            'render_callback' => [$this, 'render'],
        ]);
    }

    public function render(array $attributes): string
    {
        $id = absint($attributes['id'] ?? 0);
        if (! $id) {
            return '';
        }

        $renderer = Plugin::instance()->get(Renderer::class);

        return $renderer instanceof Renderer ? $renderer->render_shortcode(['id' => $id]) : '';
    }

    public function editor_data(): void
    {
        $funnels = [];
        foreach (get_posts([
            'post_type'      => FunnelCpt::POST_TYPE,
            'post_status'    => 'publish',
            'posts_per_page' => 200,
            'orderby'        => 'title',
            'order'          => 'ASC',
        ]) as $post) {
            $funnels[] = [
                'id'    => (int) $post->ID,
                'title' => wp_specialchars_decode(get_the_title($post), ENT_QUOTES) ?: ('#' . $post->ID),
            ];
        }

        $data = [
            'funnels' => $funnels,
            'newUrl'  => current_user_can(Plugin::capability())
                ? admin_url('admin.php?page=' . Admin::MENU_SLUG)
                : '',
        ];

        wp_add_inline_script(
            'funnelnode-funnel-editor-script',
            'window.funnelnodeBlock = ' . wp_json_encode($data) . ';',
            'before'
        );
    }
}

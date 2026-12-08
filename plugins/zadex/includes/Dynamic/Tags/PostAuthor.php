<?php
namespace Zadex\Dynamic\Tags;

defined('ABSPATH') || exit;

use Zadex\Dynamic\Context;
use Zadex\Dynamic\Tag;

final class PostAuthor extends Tag
{
    public function name(): string
    {
        return 'post-author';
    }

    public function title(): string
    {
        return __('Post author', 'zadex');
    }

    public function categories(): array
    {
        return ['text', 'url', 'image'];
    }

    public function controls(): array
    {
        return [
            ['id' => 'field', 'type' => 'select', 'label' => __('Field', 'zadex'), 'default' => 'name', 'options' => [
                ['value' => 'name', 'label' => __('Name', 'zadex')],
                ['value' => 'url', 'label' => __('Archive URL', 'zadex')],
                ['value' => 'avatar', 'label' => __('Avatar', 'zadex')],
                ['value' => 'bio', 'label' => __('Biography', 'zadex')],
            ]],
        ];
    }

    public function render(array $settings, Context $ctx)
    {
        $post = $ctx->post();
        $author = $post ? (int) ($post->post_author ?? 0) : 0;
        if ($author <= 0) {
            return '';
        }
        switch ($settings['field'] ?? 'name') {
            case 'url':
                return (string) get_author_posts_url($author);
            case 'avatar':
                $url = (string) get_avatar_url($author, ['size' => 192]);
                return ['id' => 0, 'url' => $url, 'alt' => (string) get_the_author_meta('display_name', $author)];
            case 'bio':
                return (string) get_the_author_meta('description', $author);
            default:
                return (string) get_the_author_meta('display_name', $author);
        }
    }
}
